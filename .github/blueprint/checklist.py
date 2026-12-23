"""The checklist of a repository: the steps outside the API, and which are done."""

from __future__ import annotations

import contextlib
import json
import re
import shlex
import urllib.error
import urllib.request
from collections.abc import Callable, Iterable, Sequence
from dataclasses import dataclass, replace
from pathlib import Path
from typing import Any

from blueprint import workflows
from blueprint.best_practices import BADGE, PROJECT_ANSWERS, SAVE, TITLE
from blueprint.best_practices import SITE as BEST_PRACTICES
from blueprint.bootstrap import PUSH_AS_GH, SIGNING
from blueprint.github import Api, GitHubError
from blueprint.migrate import KEEP, moved_lines
from blueprint.renovate_fix import ENGINE_CONFIG, ENGINE_SECRETS, ENGINES, engine_of
from blueprint.settings import (
    BRANCH,
    CLASSIC_PROTECTION,
    Drift,
    Plan,
    Settings,
    check,
    fitted,
    gated,
    no_release_app_by_choice,
    read_plan,
)
from blueprint.social_preview import (
    DEFAULT_PANEL,
    PICTURE,
    PRIVATE,
    SOURCE,
    Unreadable,
    preview,
    settings_page,
    shows_the_project,
)

# The permissions of the release app, as its settings page names them and as its
# manifest does, with the access that the bots need and no more, since whoever has the
# private key of the app has all of it: the settings bot, Renovate, the release bot, the
# blueprint bot and the others.
RELEASE_APP_PERMISSIONS = (
    ("Actions", "actions", "write"),
    ("Administration", "administration", "write"),
    ("Commit statuses", "statuses", "write"),
    ("Contents", "contents", "write"),
    # The Release workflow closes the alerts of the accepted advisories with it.
    ("Dependabot alerts", "vulnerability_alerts", "write"),
    ("Issues", "issues", "write"),
    ("Pages", "pages", "write"),
    ("Pull requests", "pull_requests", "write"),
    ("Variables", "actions_variables", "write"),
    ("Workflows", "workflows", "write"),
    ("Checks", "checks", "read"),
    ("Environments", "environments", "read"),
)
RELEASE_APP_DESCRIPTION = (
    "Opens the release and update pull requests of the repositories made from Repo"
    " Blueprint, so that their checks run, and runs their bots."
)
REUSE_API = "https://api.reuse.software/status/github.com/"
# How long the checklist waits for that API, in seconds, before it leaves its step open.
REUSE_TIMEOUT = 30


# What hangs on a step, in the order in which the checklist shows them: without a step
# of the first group, a bot or a release doesn't work; one of the second is due once,
# and only a person can take it; the last are badges and extras.
NEEDED = "Needed for the bots and the releases"
ONCE = "Once, as only a person can"
NICE = "Nice to have"
GROUPS = (NEEDED, ONCE, NICE)
# The steps of a delivery that no release waits for; those of the others come before the
# first one that is to reach its users.
AFTER_THE_RELEASE = {"ghcr": ONCE, "installers": ONCE, "hacs": NICE}


@dataclass(frozen=True)
class Step:
    """A step of the set-up; done is None when no API can tell. The group says how much
    hangs on it, so that a new repository shows what comes first."""

    text: str
    done: bool | None
    how: str = ""
    group: str = NEEDED


def in_group(group: str, steps: Iterable[Step]) -> list[Step]:
    return [replace(step, group=group) for step in steps]


def reuse_compliant(
    repo: str, opener: Callable[..., Any] = urllib.request.urlopen
) -> bool | None:
    """Whether the REUSE API knows the repository as compliant; None when it can't tell,
    as while the site is down."""
    try:
        with opener(REUSE_API + repo, timeout=REUSE_TIMEOUT) as response:
            return bool(json.load(response).get("status") == "compliant")
    except urllib.error.HTTPError as error:
        # The error is the answer too, and holds its body until it is closed.
        error.close()
        return False if error.code == 404 else None
    except (ValueError, OSError):
        return None


def social_preview(root: Path) -> Step:
    """The social preview of a new repository shows a drawing of its kind of project,
    since the template knows no more of it: the project replaces it with itself."""
    return Step(
        "Social preview shows the project",
        shows_the_project(root),
        f"{SOURCE} still shows the blueprint's default panel, the same in"
        " every project of its kind. Replace it with the project itself: a screenshot"
        " of what it shows, such as one that scripts/screenshots.sh takes, or a"
        f" faithful drawing of what it produces, without {DEFAULT_PANEL}. Then render"
        " the picture with bash scripts/social-preview.sh and upload it.",
    )


def social_preview_uploaded(
    api: Api,
    repo: str,
    root: Path,
    opener: Callable[..., Any] | None = None,
) -> Step:
    """GitHub shows the uploaded picture, which only a person can upload: once the
    repository holds one, the step compares the upload with it, so that a picture that
    changed after its upload shows as well. Without one, an upload is enough. A
    private repository shows no social preview: its step waits until it is public."""
    page = settings_page(repo)
    upload = f"upload {PICTURE} under Settings → General → Social preview: {page}"
    try:
        found = preview(api, repo, root, opener)
    except Unreadable as error:
        return Step(
            "Social preview uploaded and current",
            None,
            f"Couldn't read the uploaded picture ({error}). Compare it with {PICTURE},"
            f" or {upload}",
        )
    title = "Social preview uploaded and current"
    if not found.picture:
        title = "Social preview uploaded (bash scripts/social-preview.sh renders it)"
    if not found.public:
        return Step(title, None, f"{PRIVATE}: once it is public, {upload}")
    if not found.picture:
        return Step(title, found.uploaded, page)
    how = ""
    if not found.fits:
        how = (
            f"{PICTURE} is larger than the 1 MB that GitHub takes for an upload:"
            " render a smaller one, with fewer colors or a simpler screenshot, with"
            f" bash scripts/social-preview.sh, then {upload}"
        )
    elif not found.uploaded:
        how = f"GitHub shows a card of its own: {upload}"
    elif not found.current:
        how = f"The uploaded picture is not {PICTURE} of this checkout: {upload}"
    return Step(title, found.current, how)


def best_practices(readme: str) -> list[Step]:
    """The badges of OpenSSF Best Practices and of the OSPS Baseline in the README.
    The form of each level proposes the answers of .bestpractices.json for the
    questions that are still open, and a project that shows one badge has its number
    for the other. A changed answer of the file reaches an answered question only
    through the links of the issue that the weekly run of Links keeps, as does each
    answer of the project file, which Save doesn't read."""
    badges = {series: number for number, series in BADGE.findall(readme)}
    number = badges.get("badge") or badges.get("baseline")
    take = (
        f"On each level, press '{SAVE}' to take in the answers that"
        " .bestpractices.json proposes for the questions still open, and answer the"
        " rest. Save never replaces an answer that the entry gives: once the README"
        " shows a badge, the weekly run of Links opens the issue"
        f" '{TITLE}' when an answer of the file changes, with the links that take it in."
        f" An answer that only this repository can give goes into {PROJECT_ANSWERS},"
        " not into .bestpractices.json: Save doesn't read it, and the links of that"
        " issue take it in and force it back over an edit on the site."
    )
    steps: list[Step] = []
    for series, name, level in (
        ("badge", "Best Practices", "passing"),
        ("baseline", "Baseline", "baseline-1"),
    ):
        if number:
            how = (
                f"{BEST_PRACTICES}/en/projects/{number}/{level}/edit\n{take}\n"
                f"Then add its badge to the README: [![OpenSSF {name}]"
                f"({BEST_PRACTICES}/projects/{number}/{series})]"
                f"({BEST_PRACTICES}/projects/{number})"
            )
        else:
            how = (
                "Add the project with the URL of the repository: "
                f"{BEST_PRACTICES}/en/projects/new\n{take}\n"
                "Then add its badges to the README, as the project page shows them."
            )
        steps.append(Step(f"OpenSSF {name} badge in the README", series in badges, how))
    return steps


APP_NAME_LIMIT = 34
"""GitHub allows at most 34 characters in the name of an app."""


def release_app_name(owner: str) -> str:
    """The suggested name of the owner's release app, within GitHub's limit: the
    owner and "-release-automation", or "-release" and as much of the owner as
    fits when the owner's name is long."""
    name = f"{owner.lower()}-release-automation"
    if len(name) <= APP_NAME_LIMIT:
        return name
    suffix = "-release"
    return owner.lower()[: APP_NAME_LIMIT - len(suffix)].rstrip("-") + suffix


def installed_on(api: Api, repo: str, app_id: str) -> bool | None:
    """Whether the app shows as installed on the repository: GitHub opens a check suite
    of every installed app with Checks for each push, so one on the head of main tells.
    No API tells the opposite to the owner: an app may have come after that push, so
    None and never False."""
    if not app_id:
        return None
    try:
        suites = api.get(f"repos/{repo}/commits/{BRANCH}/check-suites?app_id={app_id}")
    except GitHubError:
        return None
    return True if isinstance(suites, dict) and suites.get("total_count") else None


# The step of a repository that says in its settings that it has no release app,
# which leaves the release pull requests, the release tags and the bots to the
# GITHUB_TOKEN and to a person.
NO_RELEASE_APP = (
    "No release app, by choice: RELEASE_AUTOMATION_CLIENT_ID is empty in the"
    " settings as code"
)


def release_app(api: Api, repo: str, settings: Settings) -> tuple[Step, Step | None]:
    """The release app: registered by the owner and named in the settings, then
    installed on the repository. Every owner registers their own, since only the
    owner of an app has its private key. A repository that says in its settings
    that it has none, with RELEASE_AUTOMATION_CLIENT_ID = "", has nothing to
    register or install."""
    if no_release_app_by_choice(settings.variables):
        return Step(NO_RELEASE_APP, True), None
    name = str(settings.variables.get("RELEASE_APP", "")).strip()
    client = str(settings.variables.get("RELEASE_AUTOMATION_CLIENT_ID", "")).strip()
    app_id = str(settings.variables.get("RELEASE_AUTOMATION_APP_ID", "")).strip()
    installed = Step(
        "Release app installed on the repository",
        installed_on(api, repo, app_id),
        f"https://github.com/apps/{name}/installations/new"
        if name
        else "Install App on the settings page of the app, for this repository",
    )
    if client:
        named = f"Release app {name or client} named in .github/repository.toml"
        return Step(named, True), installed
    how = [
        "Register it with one command: you confirm one page on GitHub, and it sets the"
        " private key and opens the pull request that names the app. Turn"
        " commit.gpgsign on first, with a key that GitHub verifies, as"
        f" {SIGNING} sets it up: main takes signed commits only, also this one:",
        "python3 .github/blueprint.py app register",
        f"The app gets read and write access to {listed('write')}, read access to"
        f" {listed('read')}, and no webhook. For an app that exists, such as for a"
        " further repository: python3 .github/blueprint.py app connect --key-file FILE",
    ]
    registered = Step(
        "Release app registered and named in .github/repository.toml",
        False,
        "\n".join(how),
    )
    return registered, installed


# Who runs Renovate, by the answer renovate_runner of the blueprint in
# .copier-answers.yml: the Renovate workflow of the blueprint for the repositories of
# its owner, which was the only one before the answer; the Renovate workflow of the
# repository itself; or the Mend Renovate app.
RENOVATE_RUNNERS = ("hub", "self", "mend")
MEND_APP = "https://github.com/apps/renovate"
# The branches of Renovate, whose pull requests show that it runs: by the rules of
# the blueprint, it keeps no issue open.
BRANCHES = "renovate/"
# The latest pull requests, newest first, among which one of Renovate shows that it
# runs; the checklist reads no older ones.
LATEST = 100


def answer(root: Path, name: str) -> str:
    """An answer of Copier for the repository in root, empty without one."""
    answers = root / ".copier-answers.yml"
    text = answers.read_text(encoding="utf-8") if answers.exists() else ""
    match = re.search(rf"^{name}: *['\"]?([\w-]+)", text, re.MULTILINE)
    return match.group(1) if match else ""


def renovate_runner(root: Path) -> str:
    """Who runs Renovate for the repository in root."""
    runner = answer(root, "renovate_runner")
    return runner if runner in RENOVATE_RUNNERS else "hub"


# Copier of the quick start, which puts no copier on the PATH. A manager in
# .github/renovate.json5 moves the version with the pages.
PINNED = "copier==9.19.1 copier update"
ANSWER_BRANCH = "change-the-answers"
ANSWER_MESSAGE = "chore: change the answers of the blueprint"
SETTINGS_APPLY = "python3 .github/blueprint.py settings apply"


def answer_steps(
    copier: Sequence[str],
    data: Sequence[str],
    branch: str = ANSWER_BRANCH,
    message: str = ANSWER_MESSAGE,
) -> list[list[str]]:
    """The steps that change answers of Copier, on a branch of their own: Copier writes
    .github/repository.toml from them, and main takes pull requests only. The branch
    starts at the main of GitHub, so that the pull request holds this one commit, also
    when a merged branch of the same name is left, or another branch is checked out."""
    return [
        ["git", "fetch", "origin", "main"],
        ["git", "switch", "--force-create", branch, "FETCH_HEAD"],
        [*copier, "--defaults", "--vcs-ref=:current:", *data],
        ["git", "add", "--all"],
        ["git", "commit", "--signoff", "--message", message],
        [*PUSH_AS_GH, "push", "--set-upstream", "origin", "HEAD"],
        ["gh", "pr", "create", "--fill"],
    ]


def answer_commands(data: str) -> list[str]:
    """The steps as a person runs them, who has the copier of the quick start."""
    copier = shlex.split(f"uvx --from {PINNED}")
    return [shlex.join(step) for step in answer_steps(copier, ["--data", data])]


def change_answer(data: str) -> list[str]:
    """What to run for another answer: main takes only pull requests, and the command
    opens one."""
    return [
        "main takes only pull requests, so this command opens one; its commit needs a"
        f" signature, with a key as {SIGNING} sets it up:",
        f"python3 .github/blueprint.py answer {shlex.quote(data)}",
    ]


def unanswered_app(app: str, root: Path) -> list[str]:
    """What to do when the settings as code name a release app that the answers of
    Copier don't: the rule that lets the Mend Renovate app take its commits for its own
    follows the answer alone."""
    if not app or app == answer(root, "release_app"):
        return []
    return [
        f"The settings as code name the release app {app} and the answers of Copier"
        " don't, whose name the rule gitIgnoredAuthors comes from; so that Renovate"
        " goes on rebasing the branches that its bots commit to, change the answer."
        " Then merge the pull request.",
        *change_answer(f"release_app={app}"),
    ]


def renovate(
    api: Api, repo: str, root: Path, app: str = "", no_app: bool = False
) -> Step:
    """Renovate, which runs once it has opened a pull request, and how it comes to
    run; app is the release app by the settings as code, and no_app says that the
    settings leave it out by choice, which leaves Renovate to the Mend Renovate app."""
    pulls = api.get(f"repos/{repo}/pulls?state=all&per_page={LATEST}")
    running = isinstance(pulls, list) and any(
        isinstance(pull, dict)
        and isinstance(head := pull.get("head"), dict)
        and str(head.get("ref", "")).startswith(BRANCHES)
        for pull in pulls
    )
    runner = renovate_runner(root)
    if no_app and runner != "mend":
        how = [
            "Renovate runs here as the release app, which the settings as code leave"
            " out by choice; without it, the Mend Renovate app runs it, which needs"
            " none. Install it on this repository:",
            f"{MEND_APP}/installations/new",
            *change_answer("renovate_runner=mend"),
        ]
    elif runner == "self":
        how = [
            "The Renovate workflow of this repository runs it every two hours as the"
            " release app, once the app is installed; start its first run:",
            f"https://github.com/{repo}/actions/workflows/renovate.yml",
        ]
    elif runner == "mend":
        how = [
            "Install the Mend Renovate app on this repository; it reads"
            " .github/renovate.json5 and opens its pull requests from its first run:",
            f"{MEND_APP}/installations/new",
            *unanswered_app(app, root),
        ]
    else:
        how = [
            "The Renovate workflow of the blueprint runs it every two hours for each"
            " repository of its owner on which the release app is installed; its next"
            " run after the installation opens its pull requests."
        ]
    return Step("Renovate runs: it has opened a pull request", running, "\n".join(how))


def listed(access: str) -> str:
    """The permissions of the release app with that access, as a sentence lists them."""
    names = [name for name, _, need in RELEASE_APP_PERMISSIONS if need == access]
    return ", ".join(names[:-1]) + " and " + names[-1]


# The parts that GitHub offers a private repository only on a paid plan, by the
# prefix of their differences: the rulesets and the website.
PAID_PARTS = ("ruleset", "pages")


def applied_step(drift: list[Drift], private: bool = False) -> Step:
    """Whether the settings as code are applied; neutral when only a switch that
    depends on the plan is off, which GitHub may keep off on any write, or when a
    private repository lacks only what GitHub may not offer it on its plan."""
    open_items = [item for item in drift if not item.manual]
    only_plan = all(
        (
            item.setting.removeprefix("security.") in gated(private)
            and item.want is True
            and item.have is False
        )
        or (private and item.setting.startswith(PAID_PARTS))
        for item in open_items
    )
    if open_items and only_plan:
        return Step(
            "Settings as code applied",
            None,
            f"{SETTINGS_APPLY}; it tells whether GitHub keeps "
            + ", ".join(item.setting for item in open_items)
            + " off for the plan of the repository",
        )
    return Step(
        "Settings as code applied",
        not open_items,
        SETTINGS_APPLY,
    )


def code_security_step(repo: str, plan: Plan) -> Step:
    """On a private repository: whether it has GitHub Code Security, without which the
    settings switch the workflows to what they do without code scanning (decision
    0082); neutral without it, since the plan of the owner may not offer it."""
    return Step(
        "Private repository: GitHub Code Security on, for code scanning and the"
        " dependency review",
        True if plan.code_security else None,
        "Without it, the settings set CODE_SCANNING and DEPENDENCY_REVIEW to off:"
        " CodeQL, zizmor, OSV-Scanner and the Scorecard keep what they find in their"
        " checks and artifacts, and OSV-Scanner checks the lock files of every pull"
        " request. Turn it on where the plan of the owner offers it, or make the"
        f" repository public: https://github.com/{repo}/settings/security_analysis",
    )


# The Release workflow closes the Dependabot alerts that an osv-scanner.toml
# accepts as the settings app, or as the release app without one; no API tells the
# permissions of an app to its repository (decision 0086).
DEPENDABOT_ALERTS = Step(
    "The settings app, or the release app without one, may write the Dependabot alerts,"
    " so that the Release workflow closes those that osv-scanner.toml accepts",
    None,
    "On the settings page of the app, under Permissions & events -> Repository"
    " permissions, set Dependabot alerts to Read and write and save; then accept the new"
    " permission on its installation: Settings -> Applications -> Installed GitHub Apps,"
    " Configure, Review request.\n"
    "https://github.com/Dennis-Otto/repo-blueprint/blob/main/docs/own-account.md"
    "#8-the-settings-app-optional",
    ONCE,
)
DEPENDENCY_REVIEW = ".github/dependency-review.yml"
# The tools of the blueprint bot (.github/copier-requirements.txt) whose license the
# dependency review reads wrongly or doesn't know, as a new repository allows them in
# template/.github/dependency-review.yml.jinja. The project owns its file, so an entry
# that a release adds there reaches an existing repository only through this step: the
# file decides which licenses and advisories pass, and no bot changes it where nobody
# reads the change (decision 0143).
BOT_TOOLS = (
    "pkg:pypi/jinja2-ansible-filters",
    "pkg:pypi/typing-extensions",
    "pkg:pypi/wcwidth",
)


def bot_tools_allowed(root: Path) -> Step:
    """The dependency review of a pull request of the blueprint bot, whose tools come
    with each update, passes their licenses, as it does in a new repository."""
    path = root / DEPENDENCY_REVIEW
    text = path.read_text(encoding="utf-8") if path.is_file() else ""
    # The items of the file as YAML writes them, in a block or a flow list, quoted or
    # not, without its comments.
    items = set(
        re.findall(r"""["']?([^\s"',\[\]]+)["']?""", re.sub(r"(?:^|\s)#.*", "", text))
    )
    missing = [tool for tool in BOT_TOOLS if tool not in items]
    return Step(
        "The dependency review allows the licenses of the blueprint bot's tools",
        not missing,
        f"Add {', '.join(missing)} under allow-dependencies-licenses in"
        f" {DEPENDENCY_REVIEW}, as a new repository has them: the review otherwise"
        " stops the update of the blueprint that brings a new version of one."
        if missing
        else "",
    )


def moved_step(root: Path) -> list[Step]:
    """The lines of the project that still name a file that a release of the blueprint
    removed, which `migrate --fix` doesn't change: a workflow, a file under .github/,
    a file that isn't a page of Markdown, or a name that nothing replaces. They fail no
    check, so that no update waits for a person over a comment (decision 1051); the
    step stays open until a person changes each or keeps it."""
    found = [item for item in moved_lines(root) if not item.fixable]
    if not found:
        return []
    return [
        Step(
            "No file of the project names a file that a release of the blueprint"
            " removed",
            False,
            "\n".join(item.describe() for item in found)
            + f"\nChange each line, or keep it with `{KEEP}` in a comment.",
        )
    ]


def workflows_step(api: Api, repo: str, root: Path) -> list[Step]:
    """Whether GitHub knows each workflow, which it starts only then, and whether the
    comments that registered some are out again (#652). Both are of main as GitHub
    has it, so that a pull request merged on GitHub counts before a pull; the
    checkout stands in only when GitHub can't answer for main."""
    texts = workflows.local_workflows(root)
    if not texts:
        return []
    with contextlib.suppress(GitHubError):
        texts = workflows.read_main(api, repo).texts
    missing = workflows.unknown(texts, workflows.registered(api, repo))
    marked = workflows.marked(texts)
    how: list[str] = []
    if missing:
        how.append(
            f"GitHub hasn't registered {workflows.names(missing)}: it starts none of"
            " them, not even on a schedule, and gh workflow run answers 404"
            f" ({workflows.ISSUE}). {workflows.COMMAND} opens the pull request that"
            " registers them, or names the one that is open; once it has merged, run"
            " it again, and it opens the one that takes its comments out."
        )
    if marked:
        how.append(
            f"The comments that registered {workflows.names(marked)} are still in"
            f" them: {workflows.COMMAND} opens the pull request that takes them out,"
            " or names the one that is open."
        )
    return [
        Step(
            f"GitHub knows every workflow of {workflows.FOLDER}/, so that it starts"
            " each",
            not how,
            "\n".join(how),
        )
    ]


RENOVATE_FIX = "The fix of Renovate updates has its AI engine"


def renovate_fix_step(
    root: Path, variables: dict[str, str], secrets_missing: Sequence[Drift]
) -> list[Step]:
    """Whether the fix of Renovate updates can write a fix: with the engine of the
    issue assistant that has a step in renovate-fix.yml, and its key. None where the
    variables turn it off, or where the repository has no issue assistant."""
    off = [
        name
        for name in ("RENOVATE_FIX", "ISSUE_ASSISTANT_AI")
        if variables.get(name) == "off"
    ]
    if off or not (root / ENGINE_CONFIG).is_file():
        return []
    engine, _ = engine_of(root)
    turn_off = (
        'or set RENOVATE_FIX = "off" under [variables] of'
        " .github/repository.project.toml, so that a person fixes each update"
    )
    if engine not in ENGINES:
        return [
            Step(
                RENOVATE_FIX,
                False,
                f"The engine {engine or 'none'} of {ENGINE_CONFIG} writes no fix of a"
                f" Renovate update, only {', '.join(sorted(ENGINES))} does: name it under"
                f" [engine], {turn_off}.",
            )
        ]
    missing = [
        item.manual
        for item in secrets_missing
        if item.setting.split(" ")[1] in ENGINE_SECRETS
    ]
    how = (
        f"The engine {engine} needs its key in the environment issue-assistant, as the"
        f" issue assistant does: {'; '.join(missing)}; {turn_off}."
    )
    return [Step(RENOVATE_FIX, not missing, how if missing else "")]


def checklist(
    api: Api,
    repo: str,
    settings: Settings,
    root: Path,
    reuse: Callable[[str], bool | None] | None = None,
    opener: Callable[..., Any] | None = None,
) -> list[Step]:
    name = repo.split("/", 1)[1]
    readme = (
        (root / "README.md").read_text(encoding="utf-8")
        if (root / "README.md").exists()
        else ""
    )
    plan = read_plan(api, repo)
    settings = fitted(api, repo, settings, plan)
    drift = check(api, repo, settings, plan.private)
    # What a person sets, which the API can't: the secrets, the files that the
    # community profile counts and the removal of a classic branch protection, which
    # an existing repository may still have, each a step of its own.
    secrets_missing = [item for item in drift if item.setting.startswith("secret ")]
    community = [item for item in drift if item.setting == "community profile"]
    classic = [item for item in drift if item.setting == CLASSIC_PROTECTION]
    target = settings.variables.get("PUBLISH_TO", "none")
    # The app first: the settings and the secrets that follow name it.
    registered, installed = release_app(api, repo, settings)
    steps = [
        registered,
        applied_step(drift, plan.private),
        *(in_group(ONCE, [code_security_step(repo, plan)]) if plan.private else []),
        *workflows_step(api, repo, root),
        Step(
            "Secrets of the environments set",
            not secrets_missing,
            "\n".join(item.manual for item in secrets_missing),
        ),
        Step(
            "Community profile complete (100 %)",
            not community,
            "\n".join(item.manual for item in community),
            ONCE,
        ),
        Step(
            f"No classic branch protection of {BRANCH}, only the rulesets",
            not classic,
            "\n".join(
                # A protection whose switches are all off requires nothing in words.
                ("it exists" if item.have == "present" else f"it requires {item.have}")
                + f": {item.manual}"
                for item in classic
            ),
        ),
        *([installed] if installed else []),
        DEPENDABOT_ALERTS,
        renovate(
            api,
            repo,
            root,
            str(settings.variables.get("RELEASE_APP", "")).strip(),
            no_release_app_by_choice(settings.variables),
        ),
        *in_group(ONCE, renovate_fix_step(root, settings.variables, secrets_missing)),
        bot_tools_allowed(root),
        *in_group(ONCE, moved_step(root)),
        Step(
            "Settings → General → Issues: 'Auto-close issues with merged linked pull requests' off "
            "(the issue assistant closes them with the release)",
            None,
            f"https://github.com/{repo}/settings",
            ONCE,
        ),
    ]
    if (root / ".github/FUNDING.yml").exists():
        steps.append(
            Step(
                "Settings → General → Features: Sponsorships on",
                None,
                f"https://github.com/{repo}/settings",
                NICE,
            )
        )
    steps += [
        *in_group(
            ONCE,
            [social_preview(root), social_preview_uploaded(api, repo, root, opener)],
        ),
        *in_group(NICE, best_practices(readme)),
        Step(
            "Registered with the REUSE API, for its badge",
            (reuse or reuse_compliant)(repo),
            "https://api.reuse.software/register",
            NICE,
        ),
    ]
    delivery = {
        "pypi": (
            "Trusted publisher on PyPI: workflow release.yml, environment pypi",
            "https://pypi.org/manage/account/publishing/",
        ),
        "npm": (
            "Trusted publisher on npm: workflow release.yml, environment npm",
            "https://www.npmjs.com/settings/~/packages",
        ),
        "ghcr": (
            "After the first release: the package of the image is public",
            f"https://github.com/{repo}/pkgs/container/{name}",
        ),
        "hacs": (
            "Submitted to the HACS default repositories",
            "https://github.com/hacs/default",
        ),
        "nextcloud-appstore": (
            "App certificate requested and the app registered in the App Store",
            "Request the certificate: "
            "https://nextcloudappstore.readthedocs.io/en/latest/developer.html\n"
            "then run Actions -> Register the app with the id of the app.",
        ),
        "cloudflare-workers": (
            "Cloudflare: the Worker created with a first npx wrangler deploy, and the"
            " repository connected with Workers Builds (build command"
            " `npm ci --ignore-scripts`, SKIP_DEPENDENCY_INSTALL=1, deploy"
            " command npm run deploy)",
            f"https://github.com/{repo}/blob/main/docs/releases.md"
            "#set-up-cloudflare-once",
        ),
        "installers": (
            "After the first release: an installer tried by hand on each system that"
            " the app is for, unsigned until the secrets of a signature are set",
            f"https://github.com/{repo}/blob/main/docs/releases.md"
            "#try-the-installers-once",
        ),
    }
    if target == "hacs":
        steps.append(listing(settings, drift))
    if target in delivery:
        text, how = delivery[target]
        steps.append(Step(text, None, how, AFTER_THE_RELEASE.get(target, NEEDED)))
    if target == "chrome-web-store":
        steps += chrome_web_store(api, repo)
    return steps


# The variables of the workflow Chrome Web Store, publish-store.yml, which only a
# person can find (decision 0085): the IDs of the item and of its publisher in the
# Developer Dashboard, and the provider of the workload identity pool and the service
# account of the sign-in without a stored secret.
CHROME_WEB_STORE_ITEM = ("CWS_EXTENSION_ID", "CWS_PUBLISHER_ID")
CHROME_WEB_STORE_SIGN_IN = ("CWS_WORKLOAD_IDENTITY_PROVIDER", "CWS_SERVICE_ACCOUNT")


def chrome_web_store(api: Api, repo: str) -> list[Step]:
    """The Chrome Web Store creates an item only from a first upload by hand, and
    Google trusts the OIDC token of GitHub only after the one-time set-up of
    docs/releases.md; each is done once its variables are set."""

    def named(variables: tuple[str, ...]) -> bool:
        return all(
            api.get(f"repos/{repo}/actions/variables/{name}") for name in variables
        )

    docs = f"https://github.com/{repo}/blob/main/docs/releases.md"
    return [
        Step(
            "Chrome Web Store: the first version uploaded by hand in the Developer"
            " Dashboard, its listing and privacy practices filled in, and the variables"
            " CWS_EXTENSION_ID and CWS_PUBLISHER_ID set",
            named(CHROME_WEB_STORE_ITEM),
            f"{docs}#the-first-listing",
        ),
        Step(
            "Chrome Web Store: the sign-in without a stored secret set up, with the"
            " variables CWS_WORKLOAD_IDENTITY_PROVIDER and CWS_SERVICE_ACCOUNT",
            named(CHROME_WEB_STORE_SIGN_IN),
            f"{docs}#sign-in-without-a-stored-secret",
            ONCE,
        ),
    ]


def listing(settings: Settings, drift: list[Drift]) -> Step:
    """HACS lists an integration by the description and the topics of its repository,
    and its check fails without topics: the settings as code name both, and settings
    apply sets them on GitHub."""
    named = all(settings.repository.get(key) for key in ("description", "topics"))
    applied = not any(
        item.setting in ("repository.description", "repository.topics")
        for item in drift
    )
    how = SETTINGS_APPLY
    if not named:
        how = "\n".join(
            [
                "The answer topics names them in .github/repository.toml. Merge the"
                f" pull request, then run {how}.",
                *change_answer("topics=home-assistant, hacs"),
            ]
        )
    return Step("Description and topics set (HACS lists them)", named and applied, how)


def tally(steps: Sequence[Step]) -> str:
    """How many of the steps are left, and how many no API can tell."""
    left = sum(step.done is False for step in steps)
    unknown = sum(step.done is None for step in steps)
    said = [f"{left} of {len(steps)} left"] if left else []
    if unknown:
        said.append(f"{unknown} to check yourself")
    return ", ".join(said) or "all done"


def describe_steps(steps: Sequence[Step]) -> str:
    """The steps by what hangs on them, each group with a line that says what is left of
    it, and a last line that says whether the first release can go out."""
    marks = {True: "✔", False: "✘", None: "·"}
    lines = []
    for group in GROUPS:
        members = [step for step in steps if step.group == group]
        if not members:
            continue
        lines += ["", f"{group}: {tally(members)}"]
        for step in members:
            lines.append(f"  {marks[step.done]} {step.text}")
            if step.done is not True and step.how:
                lines += [f"      {line}" for line in step.how.splitlines()]
    return "\n".join([*lines, "", what_comes_next(steps)])


def what_comes_next(steps: Sequence[Step]) -> str:
    """The step of a new repository that everything after it waits for, or that nothing
    keeps its first change and its first release any more."""
    needed = [step for step in steps if step.group == NEEDED]
    for step in needed:
        if step.done is False:
            return f"Next: {step.text}"
    if any(step.done is None for step in needed):
        return (
            "What the bots and the releases need is done, as far as GitHub can tell; look"
            " at the steps of the first group marked with · yourself."
        )
    return "What the bots and the releases need is done."
