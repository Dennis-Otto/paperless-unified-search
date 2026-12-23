"""Which changed files of a pull request belong to the blueprint, and where the change
belongs instead.

The next update of the blueprint merges each of its files with the changes of the
repository, line by line, and marks a conflict where both changed the same lines; an
update with conflicts then waits for a person, and the Rollout stops at that repository.
AGENTS.md says so, but only coding agents read it, so a pull request hears it here:
the step of the check lint annotates each such file, as a notice, or as a failure with
the repository variable BLUEPRINT_OWNERSHIP set to fail, and the one report of the PR
coach names them with their way out and adds a label, also on a pull request from a
fork.

.github/blueprint/owned.txt lists the files, exactly: those that the blueprint renders
for this kind of project, without those of the project and without a workflow of this
project alone. reference.py of the blueprint writes the template of the list. The
blueprint itself has no list, so it gets no notice. The bots that bring these files
get none either: the blueprint bot's update and the pull requests of the other bots.

Some files of the list have lines of the project, those of PARTS, such as
CONTRIBUTING.md: an update keeps the text between each pair of their marked lines, so a
change that stays between the lines of a pair gets no notice.
"""

from __future__ import annotations

import base64
import re
import sys
from collections.abc import Iterable, Iterator, Sequence
from pathlib import Path
from urllib.parse import urlencode

from blueprint.coach import Part, code, escape_data, escape_property
from blueprint.github import Api, GitHubError, Json
from blueprint.update import BRANCH as UPDATE_BRANCH
from blueprint.update import SOURCE

LIST = Path(".github/blueprint/owned.txt")
# The bot that brings the updates. A repository that deleted it has left the blueprint,
# so nothing conflicts with a change of these files any more, and they are its own.
UPDATES = Path(".github/workflows/blueprint-update.yml")


def marks(about: str, opens: str = "<!-- ", closes: str = " -->") -> tuple[str, str]:
    """The two lines around the part of the project about something, as the template
    writes them: comments of Markdown, or of a file with another sign for a comment."""
    text = f"The text of this project about its {about}"
    return (
        f"{opens}{text} starts below this line, and every update of the blueprint "
        f"keeps it.{closes}",
        f"{opens}{text} ends above this line.{closes}",
    )


# The parts of the project in the files of the blueprint, each in its section, as the
# templates of these files write them: about its requirements for changes, at the end of
# their list; about its checks, in ## Checks before the paragraph about the dev
# container; about its website, at the end of ## Website; about its releases, in
# ## Releases; about its support, below the first paragraphs of SUPPORT.md; about its
# issues, above the list of what happens with an issue; about its security, such as what
# a report is about, below what a report of a vulnerability holds; about its maintainers
# beside the owner, below their table in GOVERNANCE.md, and about its decisions, in
# ## Decisions there; and about the files that git ignores, above what only its kind of
# project ignores.
CONTRIBUTING = "CONTRIBUTING.md"
SUPPORT = "SUPPORT.md"
SECURITY = "SECURITY.md"
GOVERNANCE = "GOVERNANCE.md"
IGNORED = ".gitignore"
REQUIREMENTS_START, REQUIREMENTS_END = marks("requirements for changes")
CHECKS_START, CHECKS_END = marks("checks")
WEBSITE_START, WEBSITE_END = marks("website")
RELEASES_START, RELEASES_END = marks("releases")
SUPPORT_START, SUPPORT_END = marks("support")
ISSUES_START, ISSUES_END = marks("issues")
SECURITY_START, SECURITY_END = marks("security")
MAINTAINERS_START, MAINTAINERS_END = marks("maintainers")
DECISIONS_START, DECISIONS_END = marks("decisions")
IGNORED_START, IGNORED_END = marks("ignored files", "# ", "")
# The pairs of each file, in their order in it.
PARTS: dict[str, tuple[tuple[str, str], ...]] = {
    CONTRIBUTING: (
        (REQUIREMENTS_START, REQUIREMENTS_END),
        (CHECKS_START, CHECKS_END),
        (WEBSITE_START, WEBSITE_END),
        (RELEASES_START, RELEASES_END),
    ),
    SUPPORT: ((SUPPORT_START, SUPPORT_END), (ISSUES_START, ISSUES_END)),
    SECURITY: ((SECURITY_START, SECURITY_END),),
    GOVERNANCE: (
        (MAINTAINERS_START, MAINTAINERS_END),
        (DECISIONS_START, DECISIONS_END),
    ),
    IGNORED: ((IGNORED_START, IGNORED_END),),
}
# The line of a diff that starts a hunk, with the number of its first line in the new
# file.
HUNK = re.compile(r"@@ -\S+ \+(\d+)")
# The branches of the bots in this repository: the fix bot's bot/self-heal, those of the
# diagrams and of the pictures. A fork may name a branch the same, and gets the notice.
BOT_BRANCHES = "bot/"
# The type of the account of a GitHub App, on a pull request of such a bot.
BOT = "Bot"
# The only value of the variable that does anything: every other one leaves a notice.
FAIL = "fail"
LABEL = "blueprint-file"
LABEL_COLOR = "c5def5"
LABEL_DESCRIPTION = "Changes a file of the blueprint, with which an update can conflict"
# The files that the report names and that the link to a new issue carries, at most:
# a link of a few kilobytes is all that a browser and GitHub take.
MOST_NAMED = 15
ANNOTATION_TITLE = "A file of the blueprint"
ANNOTATION = (
    "The blueprint keeps this file current, and the next update that changes the same "
    "lines conflicts with this change. See the report of the PR coach for where the "
    "change belongs instead."
)
# Where a change belongs instead of a file of the blueprint, as the FAQ says.
INSTEAD = (
    "**Settings** of this repository go into `.github/repository.project.toml`.",
    "**A check** goes into `scripts/check-project.sh`, and that of the website into "
    "`scripts/check-site.sh`; their explanations go into "
    "`.github/checks.project.toml`.",
    "**Notes for coding agents** go into `.github/agents.project.md`.",
    "**Answers on bestpractices.dev** of this repository alone go into "
    "`.github/bestpractices.project.toml`, not into `.bestpractices.json`.",
    "**Hosts and files of the issue assistant** go into "
    "`.github/issue-assistant/config.project.toml`.",
    "**Text about the requirements for changes, the checks, the website or the "
    "releases of this project** goes between the two marked lines of its part: at "
    "the end of `## Requirements for changes`, in `## Checks`, at the end of "
    f"`## Website` or in `## Releases` of `{CONTRIBUTING}`. Text about its support "
    "or its issues goes between those below the first paragraphs or above the list "
    f"of `{SUPPORT}`, text about its security, such as the scope of a report, between "
    f"those of `## Reporting a vulnerability` of `{SECURITY}`, and further maintainers "
    f"and text about its decisions between those of `## Maintainers and access` and "
    f"`## Decisions` of `{GOVERNANCE}`. An update keeps them.",
    f"**Files that git ignores** in this project alone go between the two marked lines "
    f"of `{IGNORED}`, which an update keeps as well.",
    "**A workflow** of this project alone goes into a file of its own in "
    "`.github/workflows/`.",
)


def load(root: Path) -> frozenset[str] | None:
    """The files of the blueprint of the repository in root, or None where no list
    says so, such as in the blueprint itself."""
    try:
        text = (root / LIST).read_text(encoding="utf-8")
    except FileNotFoundError:
        return None
    lines = (line.strip() for line in text.splitlines())
    return frozenset(line for line in lines if line and not line.startswith("#"))


def left(root: Path) -> bool:
    """Whether the repository in root has left the blueprint, as the FAQ says how."""
    return not (root / UPDATES).is_file()


def exempt(branch: str, head_repo: str, repo: str, author_type: str) -> bool:
    """Whether a bot brings the change of this pull request, which no notice can
    help: an account of a GitHub App, or a branch of a bot in this repository."""
    if author_type == BOT:
        return True
    return head_repo == repo and (
        branch == UPDATE_BRANCH or branch.startswith(BOT_BRANCHES)
    )


def of_the_blueprint(paths: Iterable[str], owned: frozenset[str]) -> list[str]:
    """The paths that the list names, each once, in their order on a page."""
    return sorted(set(paths) & owned)


def changed_lines(diff: str) -> Iterator[tuple[str, int]]:
    """Each line that a diff adds or removes: its sign, and its place in the new file,
    for a removed line that of the line after it."""
    place = 0
    for row in diff.split("\n"):
        if hunk := HUNK.match(row):
            place = int(hunk[1])
        elif not place:
            # The lines above the first hunk, which name the file, and a hunk of a file
            # that the diff deletes, which leaves no place.
            continue
        elif row.startswith("+"):
            yield "+", place
            place += 1
        elif row.startswith("-"):
            yield "-", place
        elif row.startswith(" "):
            place += 1


def diffs_by_file(diff: str) -> dict[str, str]:
    """The diff of each file in a diff of several, as git diff writes it, by the path
    of the file: each starts with a line diff --git a/<path> b/<path>, the same path
    twice without renames."""
    return {
        chunk.split("\n", 1)[0].rpartition(" b/")[2]: chunk
        for chunk in re.split(r"^(?=diff --git )", diff, flags=re.MULTILINE)
        if chunk.startswith("diff --git ")
    }


def places_of_the_parts(name: str, text: str) -> list[tuple[int, int]]:
    """The numbers of the two marked lines of each part in text, the file name,
    counted from 1, for each part whose two lines are both there."""
    lines = [line.rstrip("\r") for line in text.split("\n")]
    return [
        (lines.index(start) + 1, lines.index(end) + 1)
        for start, end in PARTS.get(name, ())
        if start in lines and end in lines
    ]


def stays_in_the_part(name: str, text: str, diff: str) -> bool:
    """Whether each line that a diff of the file name adds or removes lies between the
    two marked lines of one of its parts, in text, the file as the diff leaves it. A
    diff may change several parts, but a line of the blueprint between them counts as
    outside, and so does a marked line that the diff changes, and a diff without a
    line, such as one that GitHub finds too long to show."""
    parts = places_of_the_parts(name, text)
    changes = list(changed_lines(diff))
    return bool(changes) and all(
        any(
            start < place < end or (sign == "-" and place == end)
            for start, end in parts
        )
        for sign, place in changes
    )


def part_on_github(api: Api, repo: str, sha: str, item: Json) -> bool:
    """Whether the change of a file of a pull request stays in the parts of the
    project, by the file at the head of the pull request. A file that GitHub doesn't
    give counts as changed: the report then names one file too many."""
    name = str(item.get("filename") or "")
    if name not in PARTS or item.get("status") != "modified":
        return False
    try:
        answer = api.get(f"repos/{repo}/contents/{name}?ref={sha}") or {}
    except GitHubError:
        return False
    text = base64.b64decode(answer.get("content") or "").decode(errors="replace")
    return stays_in_the_part(name, text, str(item.get("patch") or ""))


def workflow_commands(changed: Sequence[str], fail: bool) -> list[str]:
    """The workflow command for each file, which the files of the pull request show."""
    level = "error" if fail else "notice"
    title = escape_property(ANNOTATION_TITLE)
    message = escape_data(ANNOTATION)
    return [
        f"::{level} file={escape_property(path)},title={title}::{message}"
        for path in changed
    ]


def part_stays(root: Path, name: str, diff: str) -> bool:
    """Whether the diff of the file name stays in its parts, in the checkout at root,
    where a pull request may have deleted the file."""
    try:
        text = (root / name).read_text(encoding="utf-8", errors="replace")
    except FileNotFoundError:
        return False
    return stays_in_the_part(name, text, diff)


def check(
    root: Path,
    listing: bytes,
    *,
    branch: str,
    head_repo: str,
    repo: str,
    author_type: str,
    mode: str,
    part_diff: str = "",
) -> int:
    """The step of the check lint: listing holds the paths that the pull request
    changes, each ending with a NUL byte, as git diff -z writes them, and part_diff
    the diff of the files with parts of the project, as git diff writes it. The exit
    code fails only in the mode fail."""
    owned = load(root)
    if owned is None:
        print(f"No {LIST.as_posix()} here, so no file belongs to a blueprint.")
        return 0
    if left(root):
        print(
            f"No {UPDATES.as_posix()} here: this repository has left the blueprint, so"
            " every file is its own."
        )
        return 0
    if exempt(branch, head_repo, repo, author_type):
        print("A bot brings this change, so no file needs a notice.")
        return 0
    paths = listing.decode(errors="replace").split("\0")
    diffs = diffs_by_file(part_diff)
    changed = [
        path
        for path in of_the_blueprint(paths, owned)
        if path not in PARTS or not part_stays(root, path, diffs.get(path, ""))
    ]
    if not changed:
        print("This pull request changes no file of the blueprint.")
        return 0
    fail = mode == FAIL
    print("\n".join(workflow_commands(changed, fail)))
    return 1 if fail else 0


def proposal_link(repo: str, changed: Sequence[str]) -> str:
    """A new issue of the blueprint, filled in through the fields of its form, whose
    author only says what the repository needs."""
    named = "\n".join(f"- `{path}`" for path in changed[:MOST_NAMED])
    query = urlencode(
        {
            "template": "feature_request.yml",
            "title": f"Change a file of the blueprint for {repo}",
            "problem": f"{repo} needs a change of these files of the blueprint:"
            f"\n\n{named}\n\nWhat it needs, and why:",
            "proposal": "What every repository made from the blueprint would get:",
        }
    )
    return f"https://github.com/{SOURCE}/issues/new?{query}"


def report_text(repo: str, changed: Sequence[str]) -> str:
    """The part of the report: which files, what follows from that, and the way out."""
    lines = [
        "#### Files of the blueprint",
        "",
        "📌 This pull request changes files that the blueprint keeps current. The next "
        "update of the blueprint that changes the same lines conflicts with this "
        "change, and that update then waits for a person:",
        "",
    ]
    lines += [f"- {code(path)}" for path in changed[:MOST_NAMED]]
    if len(changed) > MOST_NAMED:
        lines.append(f"- … and {len(changed) - MOST_NAMED} more")
    lines += ["", "Where the change belongs instead:", ""]
    lines += [f"- {line}" for line in INSTEAD]
    lines += [
        "",
        f"And what every repository needs belongs in the blueprint: [propose the "
        f"change there]({proposal_link(repo, changed)}), and its next release brings "
        "it to all of them.",
    ]
    return "\n".join(lines)


def keep_label(api: Api, repo: str, pull: Json, wanted: bool) -> None:
    """Keeps the label in step with what the head of the pull request changes. The
    label is a help: when GitHub refuses it, the report still follows."""
    number = pull["number"]
    labels = {str(label.get("name")) for label in pull.get("labels") or ()}
    if wanted == (LABEL in labels):
        return
    try:
        if not wanted:
            # Someone may have taken it off a moment ago.
            path = f"repos/{repo}/issues/{number}/labels/{LABEL}"
            api.delete(path, missing_ok=True)
            return
        # The label of a repository whose .github/labels.toml, its own, lacks it.
        if not api.exists(f"repos/{repo}/labels/{LABEL}"):
            api.post(
                f"repos/{repo}/labels",
                {"name": LABEL, "color": LABEL_COLOR, "description": LABEL_DESCRIPTION},
            )
        api.post(f"repos/{repo}/issues/{number}/labels", {"labels": [LABEL]})
    except GitHubError as error:
        print(
            f"The label {LABEL} of #{number} stays as it is: {error}", file=sys.stderr
        )


def changed_names(files: Iterable[Json]) -> list[str]:
    """Every path of the files of a pull request, the old one of a rename as well: the
    next update misses that file just the same."""
    names: list[str] = []
    for item in files:
        names += [str(item.get(key) or "") for key in ("filename", "previous_filename")]
    return names


def report_part(
    api: Api, repo: str, pull: Json, files: Iterable[Json], root: Path
) -> Part | None:
    """The part of the report, news for a pull request whose checks all pass, from the
    list of the default branch that the coach runs on, which no pull request controls."""
    owned = load(root)
    if owned is None or left(root):
        return None
    head = pull["head"]
    # A pull request from a fork that its owner deleted has no repository.
    head_repo = str((head.get("repo") or {}).get("full_name") or "")
    author_type = str((pull.get("user") or {}).get("type") or "")
    changed = (
        []
        if exempt(str(head["ref"]), head_repo, repo, author_type)
        else of_the_blueprint(
            changed_names(
                item
                for item in files
                if not part_on_github(api, repo, str(head["sha"]), item)
            ),
            owned,
        )
    )
    keep_label(api, repo, pull, bool(changed))
    return Part(report_text(repo, changed), news=True) if changed else None
