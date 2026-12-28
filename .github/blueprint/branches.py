"""The branch bot: of the pull requests that wait for auto-merge, it brings one at a
time up to date with the default branch.

The rules of the default branch take a pull request only when it is up to date with
it, and auto-merge doesn't update a branch by itself. So only one pull request can
merge next, and each merge leaves every other one behind again. Bringing every
waiting pull request up to date after each merge ran the checks of all of them for the
one that merged: about n²/2 runs of every check for n pull requests, which competed
for the runners of the account and made each of them slower. The bot keeps a line
instead, as Kodiak and Bulldozer do: the pull requests that wait for auto-merge, in the
order in which their auto-merge was turned on, of which only the first one that can
merge is brought up to date. While its checks run, the others wait; its merge, or a
required check that fails, starts the next run of the bot. That delays no merge, since
each pull request has to run its checks again after the merge before it anyway.

A pull request whose required check failed waits for a fix and leaves its place to the
next one. One that conflicts with the default branch gets the label merge-conflict and
one comment, which stays for the history; the label goes once it no longer conflicts.
Renovate builds a branch of its own that conflicts anew, and so does a bot of the
blueprint that builds its branch from the default branch, such as the screenshot bot,
whose workflow the branch bot starts once for each conflict (decision 0118). One that
waits for a review, or for its conversations to be resolved, can't merge whatever its
checks say, so the bot doesn't bring it up to date either. A request that GitHub
refuses is a warning about that pull request, and the bot goes on with the next one.
An update that GitHub refuses since it would write a change of a workflow into the
branch, which the token of an app may not do in a fork, also gets one comment, which
the bot updates for each new head: a maintainer brings it up to date with a token that
may change workflows.

A pull request from a fork takes its place as well, once its author allows edits by
maintainers. GitHub holds the runs of each new head of a fork until they are approved,
so such a head isn't in flight: it waits for a person and leaves its place to the next
one, and the bot doesn't bring it up to date again until someone has approved, or every
merge would start its runs anew for nothing. The one exception is a head that the bot
made itself on top of commits that a person approved: nothing new from the fork runs,
so the bot approves those runs (decision 0099). Anything unclear means no approval.

Where the settings want an approving review of every change, in the ruleset *Reviews of
main*, a pull request of the bots waits for none: auto-merge would wait for a review
that no person gives to an update. The release app may merge past that ruleset alone,
so the bot merges such a pull request itself once it is up to date and its required
checks passed, as long as the bots made it and every commit of it; the rules of *Protect
main* still hold for that merge (decision 0157).

The release pull request takes no place in the line, as only the release bot builds
its branch: a merge that changes nothing that it releases, such as docs or chore,
leaves it behind until auto-merge is turned on for it, and then the bot starts the
release bot, which builds it anew on the default branch (decision 0175). Its checks wait
until then as well, also where it is up to date: the last commit says so, and the release
bot starts them with a new one (decision 1472). While its checks run on the current
default branch, it is the one in flight all the same, as its merge leaves every other one
behind, and a merge before it has it built anew.

A pull request of Renovate whose rule turns GitHub's auto-merge off with
platformAutomerge: false, such as an image whose test is no required check, Renovate
merges itself, once every check of its last commit is green: its description says
that its automerge is enabled, and GitHub's auto-merge is off. Renovate merged it only
when one of its runs, every two hours, found it up to date as well, and every other
merge left it behind again, so it waited for days. It takes its place in the line too,
by the time when it was opened, and the bot brings it up to date like any other. Then
the bot merges it itself, as the release app, but only once every check of its head
passed, those that no rule requires too, every required one among them, no run of its
head still runs, none of them kept fixes that a bot is to commit onto its branch, and
the bots made every commit of it, each signed, as Renovate merges no branch that
someone else changed (decision 1400).

A pull request that only brings new pictures, that of the screenshot bot or of the
picture bot, gives way for a day: nobody waits for its merge, but it would leave behind
whatever is about to merge, for another round of every check. It stands at the end of the
line, and since its bot builds its branch on the current default branch, where it could
overtake the one in flight, the bot turns its auto-merge off while another pull request
is in flight or the release is being rebuilt, and on again when its turn comes. After a
day it takes its place like any other, by the time when it was opened. A person decides
more than that: one whose auto-merge a person turned on doesn't give way, and one whose
auto-merge a person turned off stays off (decision 1476).

The release goes first: from the moment when auto-merge is turned on for its pull
request, also while the release bot still builds it, no other one is brought up to date,
but for the fix of a vulnerability, and an update of Renovate that could overtake it
gives way like the pictures, unless a person turned its auto-merge on after that of the
release. With the first run of the bot after RELEASE_FIRST, or once the release waits for
a person, such as for a check that failed, the line goes on. A person who turns the auto-merge of an update of
Renovate off has the last word there as well: the update stays out of the line until a
person turns it on again. Renovate would turn it on with the next version, and would
merge a green one itself, so the bot gives an update that waits, for a person or for the
release, the label at which Renovate leaves it alone, and takes only its own label off
(decision 1518).
"""

from __future__ import annotations

import json
import re
import time
import urllib.parse
from collections.abc import Iterable, Mapping
from dataclasses import dataclass, field, replace
from datetime import UTC, datetime, timedelta
from enum import Enum
from pathlib import Path

from blueprint.adopt import LABELS
from blueprint.auto_merge import STOP_UPDATING, Switch, switch_of, turn_off
from blueprint.bot_health import code, default_branch
from blueprint.coach import escape_data
from blueprint.github import PAGE, Api, GitHubError, Json, run_gh_as
from blueprint.outage import catches_up, notice
from blueprint.stale_runs import cancel_stale_runs
from blueprint.update import LABEL, pages, turn_on_auto_merge

# The first line of the one comment of the bot on a pull request that conflicts.
MARKER = "<!-- branch-bot: merge-conflict -->"
CONFLICT_COMMENT = (
    "This pull request conflicts with `{base}`, so the branch bot can't bring it up to"
    " date. Merge `{base}` into the branch and resolve the conflict; the bot takes over"
    " again afterwards."
)
# How GitHub refuses an app the update of a branch that would bring in a change of a
# workflow, as on the branch of a fork, which the token of no app may write a workflow
# into; and the first line of the one comment of the bot about it, which names the head.
WORKFLOWS_MESSAGE = "without `workflows` permission"
WORKFLOW_NAMED = re.compile(r"workflow `([^`\n]+)`")
WORKFLOWS_MARKER = "<!-- branch-bot: workflows permission -->"
WORKFLOWS_COMMENT = (
    "The branch bot can't bring this pull request up to date with `{base}`: the update"
    " would bring a change of {workflow} from `{base}` into its branch, and GitHub"
    " doesn't let the app of the bot write a workflow there. A maintainer brings it up"
    " to date with the button *Update branch* or with `gh pr update-branch {number}`;"
    "{after}\n\n<sub>Head `{head}`.</sub>"
)
WORKFLOWS_AFTER_FORK = (
    " as for every new head of a fork, its runs then wait for an approval."
)
WORKFLOWS_AFTER = " its checks then run, and auto-merge merges it once they pass."
# The release bot builds its own pull request, on the default branch, by its workflow:
# for every merge that changes its notes, and once auto-merge is on for it for every
# other one, which the bot starts when auto-merge is turned on (decision 0175).
RELEASE_BRANCH = "release-please--"
RELEASE_WORKFLOW = "release.yml"
# How long the release goes before every other pull request once auto-merge is on for it:
# enough for its rebuild and a round of its checks on a busy day. The updates go on
# then, whatever became of the release, such as one whose rebuild failed.
RELEASE_FIRST = timedelta(hours=3)
# How long after a merge the release bot must have a run for it: GitHub makes the run of
# a push at once, or never.
MISSED = timedelta(minutes=10)
# The words at which GitHub starts no run of the events push and pull_request for a
# commit. The release bot ends the last commit of its pull request with them until the
# release is about to merge, so that its checks run once (decision 1472).
NO_RUNS = "[skip ci]"
# Renovate builds a branch of its own that conflicts with the default branch anew.
RENOVATE_BRANCH = "renovate/"
# How Renovate ends the title of an update that fixes a vulnerability.
SECURITY = "[security]"
# What the description of a pull request of Renovate says of its automerge, in the
# part about its configuration, which comes after the notes of the releases: the last
# such line is Renovate's own. Enabled with GitHub's auto-merge off means that Renovate
# merges it itself, as a rule with platformAutomerge: false wants.
AUTOMERGE = re.compile(r"\*\*Automerge\*\*: ([^\n]*)")
AUTOMERGE_ON = "Enabled."
# The artifacts in which a check keeps fixes that a bot commits onto the branch of its
# pull request, such as the fix bot, or the fixture bot of a project after a test that
# passed: the pull request merges once the checks of that commit passed.
FIXES_ARTIFACT = "fixes-"
# The bots that build the branch of their pull request anew from the default branch
# whenever their workflow runs, by that workflow, but run only now and then: after a
# release, every week or every day. A conflict starts the workflow at once, rather than
# leave the pull request to a person or to the next run (decision 0118). The diagram
# bot and the fix bot need no start: every change of the default branch that can
# conflict with their pull request starts them anyway.
REBUILT_BY = {
    "bot/screenshots": "screenshot-bot.yml",
    "bot/pictures": "docs-pictures.yml",
    "bot/issue-assistant": "sync-issue-assistant.yml",
}
# The branches of the pull requests that only bring new pictures, of the screenshot bot
# and the picture bot, and how long they give way to every other one. That of the diagram
# bot is none of them: until it merges, the check diagrams of another one can fail.
PICTURES = frozenset({"bot/screenshots", "bot/pictures"})
GIVES_WAY = timedelta(days=1)
# What the bot needs of each open pull request, in one request.
FIELDS = (
    "number,title,headRefName,headRefOid,autoMergeRequest,isCrossRepository,"
    "maintainerCanModify,mergeable,labels,reviewDecision,statusCheckRollup,author,"
    "body,createdAt"
)
# The review decision of a pull request that no approving review holds up but the one
# that the rules want.
REVIEW_REQUIRED = "REVIEW_REQUIRED"
# The other bots whose pull requests merge by themselves: Dependabot, and Renovate where
# the app of Mend runs it; elsewhere Renovate and every bot of the blueprint open theirs
# and commit as the release app.
OTHER_BOTS = frozenset({"dependabot[bot]", "renovate[bot]"})
# The account of the commits that GitHub makes and signs itself, such as the merge of
# an update and the commits of Dependabot: nobody else can get a commit verified with it
# as the committer.
GITHUB_COMMITTER = "web-flow"
# What a review decision that holds up the merge says about the pull request.
REVIEWS = {
    "CHANGES_REQUESTED": "changes were requested in a review",
    "REVIEW_REQUIRED": "it waits for an approving review",
}
# How GitHub refuses the update of a branch that conflicts, and one whose head moved.
CONFLICT_MESSAGE = "merge conflict"
MOVED_MESSAGE = "expected head sha"
# The conversations of a pull request; one page is plenty for those of a bot's line.
THREADS_QUERY = (
    "query {{ repository(owner: {owner}, name: {name}) {{ pullRequest(number: {number})"
    " {{ reviewThreads(first: 100) {{ nodes {{ isResolved }} }} }} }} }}"
)
# The most pull requests that the bot looks at, as many as one page of GitHub's list.
LIMIT = 100
# What the summary says of the one in flight.
MERGES_NEXT = "up to date with {base}, and its checks run: it merges next."
# GitHub's time of a check run that hasn't started yet.
NO_TIME = "0001-01-01T00:00:00Z"
# The workflow of the bot, which starts the next run of the bot.
WORKFLOW = "update-branches.yml"
# How often the bot looks at the head of a fork after an update, and the seconds between.
HEAD_LOOKS = 5
HEAD_PAUSE = 3
# The most files of a comparison that GitHub lists without pages.
COMPARED_FILES = 300
# A run that GitHub held for an approval runs as its second attempt; of those, what
# shows that it really ran. A run that is queued may not have left the wait yet, and one
# that was cancelled may never have started, so neither shows anything.
RAN_CONCLUSIONS = frozenset({"success", "failure", "neutral", "timed_out"})
# What decides what a workflow of a pull request runs, besides the code that it tests:
# the workflows and the actions, the scripts they call, and the files that name commands
# or what a job installs. A person approves the runs of a pull request that changes one.
WORKFLOW_FOLDERS = frozenset({".github", ".githooks", "scripts"})
WORKFLOW_FILES = frozenset(
    {
        ".npmrc",
        ".pre-commit-config.yaml",
        ".yarnrc.yml",
        "action.yaml",
        "action.yml",
        "compose.yaml",
        "compose.yml",
        "composer.json",
        "composer.lock",
        "copier.yml",
        "docker-compose.yaml",
        "docker-compose.yml",
        # The commands of the build of an Electron app, of the package of a Nextcloud
        # app and of the deployment of a Worker, which run in a release.
        "electron-builder.json",
        "electron-builder.yaml",
        "electron-builder.yml",
        "justfile",
        "krankerl.toml",
        "makefile",
        "mkdocs.yml",
        "noxfile.py",
        "package-lock.json",
        "package.json",
        "pnpm-lock.yaml",
        "poetry.lock",
        "pyproject.toml",
        "setup.py",
        "tox.ini",
        "uv.lock",
        "wrangler.json",
        "wrangler.jsonc",
        "wrangler.toml",
        "yarn.lock",
    }
)
WORKFLOW_FILE_PREFIXES = ("dockerfile", "requirements")


class State(Enum):
    """Where a check stands, for the merge of its pull request."""

    PASSED = "passed"
    PENDING = "pending"
    FAILED = "failed"
    # Cancelled or stale: it hasn't passed, and a new run of it may pass.
    STOPPED = "stopped"


# Of two checks of one name, the state that decides: the first of these.
WORST_FIRST = (State.FAILED, State.PENDING, State.STOPPED, State.PASSED)
PASSED_CONCLUSIONS = {"SUCCESS", "NEUTRAL", "SKIPPED"}
FAILED_CONCLUSIONS = {"FAILURE", "TIMED_OUT", "ACTION_REQUIRED", "STARTUP_FAILURE"}
STATUS_STATES = {
    "SUCCESS": State.PASSED,
    "PENDING": State.PENDING,
    "EXPECTED": State.PENDING,
    "FAILURE": State.FAILED,
    "ERROR": State.FAILED,
}


def checks_wait(message: str) -> bool:
    """Whether GitHub starts no check for a commit with this message."""
    return NO_RUNS in message


def state_of(entry: Mapping[str, Json]) -> State:
    """The state of a check run or of a commit status, as the rollup of the head of a
    pull request lists them."""
    if entry.get("__typename") == "StatusContext":
        return STATUS_STATES.get(str(entry.get("state") or ""), State.STOPPED)
    if entry.get("status") != "COMPLETED":
        return State.PENDING
    conclusion = str(entry.get("conclusion") or "")
    if conclusion in PASSED_CONCLUSIONS:
        return State.PASSED
    if conclusion in FAILED_CONCLUSIONS:
        return State.FAILED
    return State.STOPPED


def latest_checks(rollup: Iterable[Mapping[str, Json]]) -> dict[str, State]:
    """The state of each check by its name, from its latest run: a run of the check
    that an edit of the pull request started again replaces the one before it. A check
    of another workflow, or of no workflow, is another check of that name, such as the
    job zizmor and the check zizmor of code scanning: of those, the worst state counts,
    so that none hides the failure of the other."""
    latest: dict[tuple[str, str], tuple[str, State]] = {}
    for entry in rollup:
        name = str(entry.get("name") or entry.get("context") or "")
        check = (name, str(entry.get("workflowName") or ""))
        started = str(entry.get("startedAt") or NO_TIME)
        # A run that hasn't started is the latest of all.
        when = "~" if started == NO_TIME else started
        if check not in latest or when >= latest[check][0]:
            latest[check] = (when, state_of(entry))
    states: dict[str, State] = {}
    for (name, _), (_, state) in latest.items():
        states[name] = min(states.get(name, state), state, key=WORST_FIRST.index)
    return states


@dataclass(frozen=True)
class Pull:
    """An open pull request of the repository that waits for auto-merge."""

    number: int
    branch: str
    head: str
    enabled_at: str
    mergeable: str
    labelled: bool
    review: str = ""
    checks: Mapping[str, State] = field(default_factory=dict)
    # Whether it comes from a fork, and whether its author allows edits by maintainers.
    fork: bool = False
    editable: bool = False
    # Who opened it, as GitHub names the account in a commit, such as name[bot].
    author: str = ""
    # Whether Renovate merges it itself, with GitHub's auto-merge off: every check of
    # it counts then, not only the required ones.
    every_check: bool = False
    # Whether it only brings new pictures and gives way to every other one, and whether
    # its auto-merge is off, as the bot turns it off while another one is in flight.
    gives_way: bool = False
    off: bool = False
    # Whether it brings the fix of a vulnerability, which goes before every other one.
    security: bool = False
    # Whether its auto-merge is on, and whether a person turned it on.
    on: bool = False
    by_a_person: bool = False
    # Whether it is an update of Renovate, which merges it itself unless something holds
    # it.
    renovate: bool = False
    # Whether it has the label at which Renovate leaves it alone, and whether that is the
    # one of the bot.
    stopped: bool = False
    stopped_by_the_bot: bool = False
    # Whether its auto-merge was turned on so recently that a release goes first.
    recent: bool = False

    @classmethod
    def of(cls, data: Mapping[str, Json], now: datetime) -> Pull:
        auto_merge = data.get("autoMergeRequest") or {}
        itself = renovate_merges(data)
        pictures = only_pictures(data)
        created = str(data.get("createdAt") or "")
        enabled = str(auto_merge.get("enabledAt") or "")
        security = fixes_a_vulnerability(data)
        labels = labels_of(data)
        return cls(
            number=int(data["number"]),
            branch=str(data["headRefName"]),
            head=str(data["headRefOid"]),
            # One that Renovate merges itself takes its place from when it was opened,
            # and so do one with pictures, whose auto-merge the bot turns off and on,
            # and one whose auto-merge the bot turned off.
            enabled_at=created if pictures or not enabled else enabled,
            mergeable=str(data.get("mergeable") or "UNKNOWN"),
            labelled=LABEL in labels,
            review=str(data.get("reviewDecision") or ""),
            checks=latest_checks(data.get("statusCheckRollup") or []),
            fork=bool(data.get("isCrossRepository")),
            editable=bool(data.get("maintainerCanModify")),
            author=login_of(data.get("author") or {}),
            every_check=itself,
            gives_way=pictures and now - datetime.fromisoformat(created) < GIVES_WAY,
            off=pictures and not auto_merge,
            security=security,
            on=bool(auto_merge),
            by_a_person=turned_on_by_a_person(data),
            renovate=of_renovate(data),
            stopped=STOP_UPDATING in labels,
            recent=bool(enabled)
            and now - datetime.fromisoformat(enabled) < RELEASE_FIRST,
        )

    def counted(self, required: frozenset[str]) -> dict[str, State]:
        """The checks that decide its merge: the required ones, or every check where
        the rules of the branch require none or Renovate merges it itself."""
        return {
            name: state
            for name, state in self.checks.items()
            if self.every_check or not required or name in required
        }

    @property
    def is_release(self) -> bool:
        """Whether it is the release pull request: the name of a fork's branch says
        nothing about who made it."""
        return self.branch.startswith(RELEASE_BRANCH) and not self.fork

    def failed(self, required: frozenset[str]) -> list[str]:
        """The names of the checks that decide its merge that failed for its head."""
        counted = self.counted(required)
        return sorted(name for name, state in counted.items() if state is State.FAILED)

    def passed(self, required: frozenset[str]) -> bool:
        """Whether every check that decides its merge passed, each required one
        among them."""
        counted = self.counted(required)
        return (
            bool(counted)
            and required <= set(counted)
            and all(state is State.PASSED for state in counted.values())
        )

    def pending(self, required: frozenset[str]) -> bool:
        """Whether its checks still run: a required one runs, or none has started yet,
        as for a head that the bot has just made."""
        counted = self.counted(required).values()
        return not self.checks or State.PENDING in counted

    def unreported(self, required: frozenset[str]) -> list[str]:
        """The names of the required checks that GitHub doesn't list for its head."""
        return sorted(required - set(self.checks))


def login_of(author: Mapping[str, Json]) -> str:
    """The account of the author of a pull request, as a commit names it: gh lists an
    app as app/name, whose commits GitHub names name[bot]."""
    login = str(author.get("login") or "")
    if login.startswith("app/"):
        return f"{login.removeprefix('app/')}[bot]"
    return login


def labels_of(data: Mapping[str, Json]) -> set[str]:
    """The names of the labels of a pull request, as gh lists it."""
    return {str(label.get("name")) for label in data.get("labels") or []}


def of_renovate(data: Mapping[str, Json]) -> bool:
    """Whether a pull request, as gh lists it, is an update of Renovate: one that a bot
    opened from one of its branches of this repository."""
    return (
        not data.get("isCrossRepository")
        and login_of(data.get("author") or {}).endswith("[bot]")
        and str(data.get("headRefName") or "").startswith(RENOVATE_BRANCH)
    )


def fixes_a_vulnerability(data: Mapping[str, Json]) -> bool:
    """Whether a pull request, as gh lists it, is an update of Renovate that fixes a
    vulnerability, whose title it ends with [security]. A title of anyone else says
    nothing, as it would move them up the line."""
    return of_renovate(data) and str(data.get("title") or "").endswith(SECURITY)


def turned_on_by_a_person(data: Mapping[str, Json]) -> bool:
    """Whether the auto-merge of a pull request, as gh lists it, is on by a person."""
    auto_merge = data.get("autoMergeRequest") or {}
    by = login_of(auto_merge.get("enabledBy") or {})
    return bool(auto_merge) and not by.endswith("[bot]")


def renovate_merges(data: Mapping[str, Json]) -> bool:
    """Whether Renovate merges a pull request itself, as gh lists it: one of its own
    branches of this repository, whose description says that its automerge is enabled,
    with GitHub's auto-merge off, as a rule with platformAutomerge: false leaves it.
    Renovate then merges it once every check of its last commit is green."""
    said = AUTOMERGE.findall(str(data.get("body") or ""))
    return (
        not data.get("autoMergeRequest")
        and not data.get("isCrossRepository")
        and str(data.get("headRefName") or "").startswith(RENOVATE_BRANCH)
        and bool(said)
        and said[-1].strip() == AUTOMERGE_ON
    )


def only_pictures(data: Mapping[str, Json]) -> bool:
    """Whether a pull request, as gh lists it, only brings new pictures and the bots
    decide when it merges: one that a bot opened from a branch of PICTURES of this
    repository, whose auto-merge no person turned on."""
    return (
        not data.get("isCrossRepository")
        and data.get("headRefName") in PICTURES
        and login_of(data.get("author") or {}).endswith("[bot]")
        and not turned_on_by_a_person(data)
    )


def waiting(api: Api, repo: str, base: str, now: datetime) -> list[Pull]:
    """The pull requests of the repository into base that wait for auto-merge, those
    that Renovate merges itself and those whose auto-merge the bot may have turned off,
    which are those with pictures and the updates of Renovate with STOP_UPDATING,
    whatever their description says, in the order in which their auto-merge was turned
    on or they were opened, the fixes of vulnerabilities at the front and those that
    give way at the end: the line."""
    listed = api.command(
        [
            "pr",
            "list",
            "--repo",
            repo,
            "--state",
            "open",
            "--base",
            base,
            "--limit",
            str(LIMIT),
            "--json",
            FIELDS,
        ]
    )
    pulls = [
        Pull.of(data, now)
        for data in json.loads(listed)
        if data.get("autoMergeRequest")
        or renovate_merges(data)
        or only_pictures(data)
        or (of_renovate(data) and STOP_UPDATING in labels_of(data))
    ]
    return sorted(
        pulls,
        key=lambda pull: (
            not pull.security,
            pull.gives_way,
            pull.enabled_at,
            pull.number,
        ),
    )


@dataclass(frozen=True)
class Rules:
    """What the rules of base require of a pull request before it merges."""

    checks: frozenset[str]
    threads: bool
    signatures: bool


def rules_of(api: Api, repo: str, base: str) -> Rules:
    """The names of the checks that the rules of base require, and whether they want
    every conversation resolved and every commit signed."""
    rules = api.get(f"repos/{repo}/rules/branches/{quoted(base)}?per_page=100") or []
    return Rules(
        checks=frozenset(
            str(check["context"])
            for rule in rules
            if rule.get("type") == "required_status_checks"
            for check in (rule.get("parameters") or {}).get(
                "required_status_checks", []
            )
        ),
        threads=any(
            rule.get("type") == "pull_request"
            and (rule.get("parameters") or {}).get("required_review_thread_resolution")
            for rule in rules
        ),
        signatures=any(rule.get("type") == "required_signatures" for rule in rules),
    )


def quoted(branch: str) -> str:
    return urllib.parse.quote(branch, safe="/")


def plural(count: int, word: str) -> str:
    return f"{count} {word}" + ("" if count == 1 else "s")


def verified(commit: Mapping[str, Json]) -> bool:
    """Whether GitHub verified the signature of a commit of a list of commits."""
    verification = (commit.get("commit") or {}).get("verification") or {}
    return verification.get("verified") is True


def account(commit: Mapping[str, Json], role: str) -> str:
    """The account of the author or the committer of a commit, if GitHub knows one."""
    return str((commit.get(role) or {}).get("login") or "")


def parents(commit: Mapping[str, Json]) -> list[str]:
    return [str(parent.get("sha")) for parent in commit.get("parents") or []]


def decides_what_runs(path: str) -> bool:
    """Whether a file of a pull request decides what a workflow runs; in small letters,
    since a file of another spelling may be the same one on another system."""
    *folders, name = path.lower().split("/")
    return (
        not WORKFLOW_FOLDERS.isdisjoint(folders)
        or name in WORKFLOW_FILES
        or name.startswith(WORKFLOW_FILE_PREFIXES)
    )


def ran_after_a_wait(run: Mapping[str, Json], sha: str) -> bool:
    """Whether a run of this commit left its wait for an approval and ran: GitHub keeps
    the wait as its first attempt, whose conclusion is action_required, and runs the
    second attempt once someone approved it."""
    return (
        run.get("head_sha") == sha
        and run.get("event") == "pull_request"
        and int(run.get("run_attempt") or 0) > 1
        and (
            run.get("status") == "in_progress"
            or run.get("conclusion") in RAN_CONCLUSIONS
        )
    )


@dataclass(frozen=True)
class Job:
    """What the workflow gives the bot for the runs of the pull requests from forks: the
    token of its job, which may read, approve and start runs where the token of the
    release app may not, and the account of the release app, whose token makes the
    merges of an update, and whether the settings want reviews of main, in the ruleset
    that the release app may pass."""

    api: Api
    login: str
    reviews: bool = False


def job_from(environment: Mapping[str, str]) -> Job | None:
    """The job that runs the bot, or None outside of one, such as on the computer of a
    person: then the bot approves nothing and starts no further run."""
    token = environment.get("ACTIONS_TOKEN", "")
    login = environment.get("BOT_ACCOUNT", "")
    if not token or not login:
        return None
    reviews = environment.get("REVIEWS_OF_MAIN", "") == "on"
    return Job(Api(run_gh_as(token)), login, reviews)


@dataclass
class Line:
    """One run of the bot along the line, with what it found for each pull request."""

    api: Api
    repo: str
    base: str
    required: frozenset[str]
    threads: bool = False
    signatures: bool = False
    job: Job | None = None
    notes: dict[int, list[str]] = field(default_factory=dict)
    warnings: list[str] = field(default_factory=list)
    # Warnings about a pull request from a fork, which fail no run: a refusal can last as
    # long as the pull request waits, and it is about that pull request alone.
    notices: list[str] = field(default_factory=list)
    compared: dict[int, Mapping[str, Json]] = field(default_factory=dict)
    # The runs of the head of each pull request from a fork that the bot may approve.
    approvable: dict[int, list[Mapping[str, Json]]] = field(default_factory=dict)
    # The workflow runs of the head of each pull request that Renovate merges itself, or
    # that a required check hasn't reported for.
    runs_of_heads: dict[int, list[Mapping[str, Json]]] = field(default_factory=dict)
    # The release pull request on the current base, which the release bot built and which
    # merges once its checks pass.
    releases: list[Pull] = field(default_factory=list)
    # The release pull request that the release bot builds anew or whose checks it starts:
    # it is about to be the one in flight.
    rebuilt: list[Pull] = field(default_factory=list)
    # The releases that are about to merge, to which pictures give way, and the one that
    # goes before every other pull request, whose auto-merge is on for less than
    # RELEASE_FIRST.
    coming: list[Pull] = field(default_factory=list)
    first: Pull | None = None
    # Whether the repository has the label STOP_UPDATING, once the bot asked.
    has_the_label: bool = False
    # Whether each pull request that the bot asked about has a conversation to resolve.
    conversations: dict[int, bool] = field(default_factory=dict)
    # Whether this run made new runs of a fork's head likely, for the next run to find.
    look_again_wanted: bool = False

    @property
    def actions(self) -> Api:
        """Who reads and approves runs: the token of the job, or outside of a job the
        account of the person who runs the bot, which approves nothing."""
        return self.job.api if self.job else self.api

    def note(self, pull: Pull, text: str) -> None:
        self.notes.setdefault(pull.number, []).append(text)

    def refused(self, pull: Pull, error: GitHubError) -> None:
        if catches_up(error):
            # GitHub failed, not the request, as in an outage, or the rate limit of a run
            # of the schedule is used up: the next run of the bot tries again, and a
            # person has nothing to do (decisions 0136 and 1471).
            self.note(
                pull, f"GitHub failed: {code(str(error))}; the next run tries again."
            )
            self.notices.append(
                notice(
                    f"The branch bot couldn't handle #{pull.number}, as GitHub failed: "
                    + escape_data(str(error))
                )
            )
            return
        self.note(pull, f"GitHub refused a request: {code(str(error))}.")
        (self.notices if pull.fork else self.warnings).append(
            f"::warning::The branch bot couldn't handle #{pull.number}: "
            + escape_data(str(error))
        )

    def comparison(self, pull: Pull) -> Mapping[str, Json]:
        """Its head against base, once per run: how far it is behind, and for a head of
        a fork also its commits with their signatures and its files, at this very head,
        which no later push of the contributor can change."""
        if pull.number not in self.compared:
            compared = self.api.get(
                f"repos/{self.repo}/compare/{quoted(self.base)}...{pull.head}"
            )
            if not isinstance(compared, dict):
                raise GitHubError(404, f"no comparison of {pull.head} with the base")
            self.compared[pull.number] = compared
        return self.compared[pull.number]

    def commits_behind(self, pull: Pull) -> int:
        return int(self.comparison(pull)["behind_by"])

    def held(self, pull: Pull) -> str:
        """What holds up its merge besides its checks, or nothing: a review that the
        rules want, or a conversation to resolve."""
        reason = REVIEWS.get(pull.review, "")
        if (
            pull.review == REVIEW_REQUIRED
            and not pull.is_release
            and self.made_by_the_bots(pull)
        ):
            # The bot merges it past the review itself, but never the release, which
            # waits for a person then (decision 0157).
            reason = ""
        if not reason and self.threads and self.unresolved(pull):
            reason = "it has a conversation to resolve"
        return reason

    def made_by_the_bots(self, pull: Pull) -> bool:
        """Whether the bots made the pull request, as bots_made says, where the
        settings made the ruleset of the reviews, which the release app passes: a review
        that another ruleset wants binds the bots too."""
        return (
            self.job is not None
            and self.job.reviews
            and not pull.fork
            and self.bots_made(pull, self.job.login)
        )

    def bots_made(self, pull: Pull, login: str) -> bool:
        """Whether the bots opened the pull request and made every commit of it, each
        signed: the release app of login, whose token the bot has, which only a job
        names, Dependabot or Renovate. A commit of anyone else waits for a person, and
        so does one that a bot didn't commit, whose author anyone can write: GitHub
        checks the signature against the committer."""
        bots = {login, *OTHER_BOTS}
        if pull.author not in bots:
            return False
        compared = self.comparison(pull)
        commits = compared.get("commits") or []
        # GitHub lists 250 commits at most: with more, the newest are missing.
        listed = compared.get("total_commits", len(commits)) == len(commits)
        return (
            listed
            and bool(commits)
            and all(
                account(commit, "author") in bots
                and account(commit, "committer") in {*bots, GITHUB_COMMITTER}
                and verified(commit)
                for commit in commits
            )
        )

    def mergeable_past_the_review(self, pull: Pull) -> bool:
        """Whether the pull request of the bots would merge but for the review that the
        rules want: up to date, with its required checks passed. One that Renovate
        merges itself waits for more, which renovate_merge looks at."""
        return (
            not pull.every_check
            and pull.review == REVIEW_REQUIRED
            and pull.passed(self.required)
            and self.made_by_the_bots(pull)
            and self.commits_behind(pull) == 0
        )

    def merge_past_the_review(self, pull: Pull) -> None:
        """Merge a pull request of the bots that waits only for the review that the
        rules want, as the release app, which the ruleset of the reviews lets past it.
        GitHub still refuses the merge for every other rule of the branch, such as a
        required check, and for a head that moved since the list."""
        refusal = self.squash(pull)
        if refusal is not None:
            # GitHub didn't take it, as when the release app may not merge past the
            # review: it waits for a person, and the next one takes its place.
            self.wait(
                pull,
                f"it waits for an approving review, and GitHub didn't merge it as the "
                f"release app: {code(refusal)}",
            )
            return
        self.note(
            pull,
            f"up to date with {code(self.base)}, and its required checks passed: the "
            "bots made it, so the bot merged it past the review that the rules want.",
        )

    def squash(self, pull: Pull) -> str | None:
        """Merge its head as the release app, squashed under its title and description,
        as the settings name a squash merge: nothing once GitHub merged it, or what
        GitHub said when it didn't take the merge, as for a rule of the branch or a
        head that moved since the list."""
        data = self.api.get(f"repos/{self.repo}/pulls/{pull.number}") or {}
        try:
            self.api.request(
                "PUT",
                f"repos/{self.repo}/pulls/{pull.number}/merge",
                {
                    "merge_method": "squash",
                    "sha": pull.head,
                    "commit_title": f"{data.get('title') or ''} (#{pull.number})",
                    "commit_message": str(data.get("body") or ""),
                },
                retry=False,
            )
        except GitHubError as error:
            if error.unavailable or error.status not in (405, 409, 422):
                raise
            return error.message
        return None

    def runs_of_head(self, pull: Pull) -> list[Mapping[str, Json]]:
        """The workflow runs of exactly its head, once per run of the bot."""
        if pull.number not in self.runs_of_heads:
            data = self.actions.get(
                f"repos/{self.repo}/actions/runs?head_sha={pull.head}&per_page={PAGE}"
            )
            self.runs_of_heads[pull.number] = [
                run
                for run in (data or {}).get("workflow_runs") or []
                if run.get("head_sha") == pull.head
            ]
        return self.runs_of_heads[pull.number]

    def still_runs(self, pull: Pull) -> str:
        """The name of a workflow of its head that hasn't ended, or nothing: a job of it
        may not have reported its check yet, such as one that waits for another."""
        return next(
            (
                str(run.get("name") or run.get("id"))
                for run in self.runs_of_head(pull)
                if run.get("status") != "completed"
            ),
            "",
        )

    def checks_run(self, pull: Pull) -> bool:
        """Whether the checks of its head still run: one that decides its merge does,
        or a workflow of its head does while a required check hasn't reported. GitHub
        lists the check of a job only once the jobs that it needs ended, so the gate
        behind a matrix is missing until then, however long the matrix takes. One that
        Renovate merges itself waits for every workflow of its head."""
        if pull.pending(self.required):
            return True
        if pull.every_check or pull.unreported(self.required):
            return bool(self.still_runs(pull))
        return False

    def fixes_kept(self, pull: Pull) -> str:
        """The name of an artifact of fixes that a run of its head kept in its latest
        attempt, or nothing: a bot commits them onto the branch, such as the fixture
        bot of a project after its contract tests passed, and the checks of that
        commit decide the merge."""
        for run in self.runs_of_head(pull):
            since = str(run.get("run_started_at") or NO_TIME)
            data = self.actions.get(
                f"repos/{self.repo}/actions/runs/{run.get('id')}/artifacts"
                f"?per_page={PAGE}"
            )
            for artifact in (data or {}).get("artifacts") or []:
                name = str(artifact.get("name") or "")
                if (
                    name.startswith(FIXES_ARTIFACT)
                    and not artifact.get("expired")
                    and str(artifact.get("created_at") or NO_TIME) >= since
                ):
                    return name
        return ""

    def renovate_merge(self, pull: Pull) -> bool:
        """A pull request that Renovate merges itself, up to date with base and whose
        checks ended: the bot merges it, or says why not, which leaves its place to the
        next one; False while it is behind, which the line brings up to date, or while
        its checks run behind the one in flight. It merges only once every check of its
        head passed, the required ones among them, no run of its head still runs and
        none of them kept fixes for a bot, and the bots made every commit of it, as
        Renovate merges no branch that someone else changed."""
        if self.commits_behind(pull):
            return False
        base = code(self.base)
        reason = self.held(pull)
        if reason:
            self.wait(pull, reason)
            return True
        if self.checks_run(pull):
            # They run behind the one in flight.
            return False
        if not pull.passed(self.required):
            self.note(
                pull,
                f"up to date with {base}, and its checks ended, but not every one "
                "passed, such as one that was cancelled or one that the rules require "
                "and that never reported: the bot merges it once every check of its "
                "head passed, and the next one takes its place.",
            )
            return True
        if self.job is None:
            self.note(
                pull,
                f"up to date with {base}, and every check of its head passed: Renovate "
                "merges it itself, or the next run of the workflow of the bot.",
            )
            return True
        if not self.bots_made(pull, self.job.login):
            self.note(
                pull,
                f"up to date with {base}, and every check of its head passed, but not "
                "every commit of it is a signed commit of the bots: Renovate merges no "
                "branch that someone else changed, and nor does the bot, so it waits "
                "for a person, and the next one takes its place.",
            )
            return True
        kept = self.fixes_kept(pull)
        if kept:
            self.note(
                pull,
                f"up to date with {base}, and every check of its head passed, but a run "
                f"of it kept {code(kept)}, fixes that a bot commits onto its branch: "
                "the bot merges it once the checks of that commit passed, and the next "
                "one takes its place.",
            )
            return True
        refusal = self.squash(pull)
        if refusal is not None:
            self.wait(pull, f"GitHub didn't merge it: {code(refusal)}")
            return True
        self.note(
            pull,
            f"up to date with {base}, and every check of its head passed, also those "
            "that no rule requires: Renovate merges it itself, rather than GitHub's "
            "auto-merge, so the bot merged it.",
        )
        return True

    def unresolved(self, pull: Pull) -> bool:
        """Whether it has a conversation to resolve, asked once per run."""
        if pull.number not in self.conversations:
            self.conversations[pull.number] = self.has_open_thread(pull)
        return self.conversations[pull.number]

    def has_open_thread(self, pull: Pull) -> bool:
        owner, _, name = self.repo.partition("/")
        data = self.api.graphql(
            THREADS_QUERY.format(
                owner=json.dumps(owner), name=json.dumps(name), number=pull.number
            )
        )
        found = (((data or {}).get("repository") or {}).get("pullRequest")) or {}
        threads = (found.get("reviewThreads") or {}).get("nodes") or []
        return any(not thread.get("isResolved") for thread in threads)

    def wait(self, pull: Pull, reason: str) -> None:
        self.note(
            pull,
            f"{reason}, so it can't merge yet: the bot leaves it as it is, and the "
            "next one takes its place.",
        )

    def conflict(self, pull: Pull) -> None:
        """A pull request that conflicts with base: the label and one comment, which a
        person resolves; Renovate and the bots of REBUILT_BY build a branch of their own
        anew."""
        base = code(self.base)
        if pull.branch.startswith(RENOVATE_BRANCH) and not pull.fork:
            self.note(pull, f"conflicts with {base}; Renovate builds its branch anew.")
            return
        workflow = REBUILT_BY.get(pull.branch)
        if workflow and not pull.fork:
            self.rebuild(pull, workflow)
            return
        issue = f"repos/{self.repo}/issues/{pull.number}"
        if not pull.labelled:
            self.api.post(f"{issue}/labels", {"labels": [LABEL]})
            if not any(
                MARKER in str(comment.get("body") or "")
                for comment in pages(self.api, f"{issue}/comments")
            ):
                body = CONFLICT_COMMENT.format(base=self.base)
                self.api.post(f"{issue}/comments", {"body": f"{MARKER}\n{body}"})
        self.note(
            pull,
            f"conflicts with {base}: it has the label {LABEL} and waits for a person "
            f"to merge {base} into it.",
        )

    def rebuild(self, pull: Pull, workflow: str) -> None:
        """A pull request of a bot that builds its branch anew from base, by workflow:
        the token of the job starts the workflow once for each conflict, and the label
        says that it did, with no comment, as nobody has to act. The new branch doesn't
        conflict, and the label goes once GitHub finds that; a new conflict starts the
        workflow again. Outside of a job, a person starts it."""
        base = code(self.base)
        started = f"{code(workflow)} builds its branch anew from {base}"
        if pull.labelled:
            self.note(pull, f"conflicts with {base}: {started}.")
            return
        if self.job is None:
            self.note(
                pull,
                f"conflicts with {base}: start {code(workflow)} on {base}, which "
                "builds its branch anew.",
            )
            return
        self.job.api.post(
            f"repos/{self.repo}/actions/workflows/{workflow}/dispatches",
            {"ref": self.base},
        )
        self.api.post(
            f"repos/{self.repo}/issues/{pull.number}/labels", {"labels": [LABEL]}
        )
        self.note(
            pull,
            f"conflicts with {base}: the bot started {code(workflow)}, which builds "
            f"its branch anew from {base}; it has the label {LABEL} until then.",
        )

    def release(self, pull: Pull) -> None:
        """The release pull request, which takes no place in the line: only the release
        bot builds its branch, anew on base, and the bot never updates it, which would
        bring in changes that its notes don't list. A merge that changes its notes
        rebuilds it at once; for any other, every run of the release bot rebuilds it
        once auto-merge is on for it (decision 0175), and gives one that is up to date
        the commit that starts its checks, if they waited (decision 1472). Turning
        auto-merge on starts no such run, so the bot starts one with the token of the
        job, unless one that was created since then hasn't ended yet, such as the run
        for a merge. It counts with the line all the same: behind base, it can't merge,
        and once rebuilt, its checks run and it merges like any other, so it is in
        flight while they do. Outside of a job, a person starts it."""
        base = code(self.base)
        behind = self.commits_behind(pull)
        if behind == 0 and not self.waits_for_checks(pull):
            self.releases.append(pull)
            self.note(
                pull,
                f"up to date with {base}, and the release bot keeps it so: auto-merge "
                "merges it once its checks pass.",
            )
            return
        was, does, then = "its checks waited for auto-merge", "starts them", ""
        if behind:
            was = f"{plural(behind, 'commit')} behind {base}"
            does, then = f"builds it anew on {base}", ", and its checks run then"
        workflow = code(RELEASE_WORKFLOW)
        if self.job is None:
            self.note(pull, f"{was}: start {workflow} on {base}, which {does}.")
            return
        self.rebuilt.append(pull)
        if self.release_running_since(pull.enabled_at or NO_TIME):
            self.note(
                pull,
                f"{was}: the run of {workflow} that started since auto-merge was "
                f"turned on {does}.",
            )
            return
        self.job.api.post(
            f"repos/{self.repo}/actions/workflows/{RELEASE_WORKFLOW}/dispatches",
            {"ref": self.base},
        )
        self.note(pull, f"{was}: the bot started {workflow}, which {does}{then}.")

    def waits_for_checks(self, pull: Pull) -> bool:
        """Whether the last commit of the release pull request starts no check."""
        commit = self.api.get(f"repos/{self.repo}/git/commits/{pull.head}") or {}
        return checks_wait(str(commit.get("message") or ""))

    def release_running_since(self, since: str) -> bool:
        """Whether a run of the release bot that was created at since or later hasn't
        ended yet: once auto-merge is on, each run rebuilds the release pull request. A
        run that is older may have passed that step before auto-merge was turned on."""
        created = urllib.parse.quote(f">={since}")
        data = self.actions.get(
            f"repos/{self.repo}/actions/workflows/{RELEASE_WORKFLOW}/runs"
            f"?created={created}&per_page={PAGE}"
        )
        return any(
            run.get("status") != "completed"
            for run in (data or {}).get("workflow_runs") or []
        )

    def missed_push(self, now: datetime) -> str:
        """Starts the release bot for the last commit of base when it never had a run
        for it, and says so. GitHub starts no workflow for the push of a commit whose
        message holds certain words, as for the release 1.36.0, and now and then it
        loses one: a release then stays unpublished, and nobody hears of it (decision
        1482). The bot looks in each of its runs, which start anyway: at the latest with
        the next one of its schedule, every six hours."""
        if self.job is None:
            return ""
        path = f"repos/{self.repo}/actions/workflows/{RELEASE_WORKFLOW}"
        try:
            last = self.api.get(f"repos/{self.repo}/commits/{quoted(self.base)}")
            merged = datetime.fromisoformat(last["commit"]["committer"]["date"])
            if now - merged < MISSED:
                return ""
            runs = self.actions.get(f"{path}/runs?head_sha={last['sha']}&per_page=1")
            if runs is None or runs["total_count"]:
                return ""
            self.job.api.post(f"{path}/dispatches", {"ref": self.base})
        except GitHubError as error:
            self.notices.append(f"No look for a release that was missed: {error}")
            return ""
        return (
            f"\nGitHub started no run of {code(RELEASE_WORKFLOW)} for the last commit of "
            f"{code(self.base)}, {last['sha'][:7]}, so the bot started it.\n"
        )

    def sort_out(self, pulls: list[Pull]) -> list[Pull]:
        """The labels of the pull requests that conflict, or no longer do; the release
        pull request, which its own bot builds; the others are in the line."""
        line = []
        for pull in pulls:
            if pull.fork and not pull.editable:
                self.note(
                    pull,
                    "its author doesn't allow edits by maintainers, so the bot can't "
                    "bring it up to date: it stays out of the line until they do, and "
                    "the next one takes its place.",
                )
                continue
            try:
                if pull.renovate:
                    pull = self.decided(pull)
                    if pull.number in self.notes:
                        continue
                if pull.off and not pull.renovate and not self.turned_off(pull):
                    self.note(
                        pull,
                        "its auto-merge is off, so it stays out of the line until it "
                        "is on again.",
                    )
                    continue
                if pull.is_release:
                    self.release(pull)
                    continue
                if pull.mergeable == "CONFLICTING":
                    # Renovate builds its branch anew, unless the label keeps it away,
                    # and turns its auto-merge on then.
                    self.let_go(pull)
                    self.conflict(pull)
                    continue
                if pull.labelled and pull.mergeable == "MERGEABLE":
                    # Someone may have taken it off a moment ago.
                    self.api.delete(
                        f"repos/{self.repo}/issues/{pull.number}/labels/{LABEL}",
                        missing_ok=True,
                    )
                # Any request that fails here leaves it out of the line: no update and
                # no approval.
                if pull.fork and self.fork_waits(pull):
                    continue
            except GitHubError as error:
                self.refused(pull, error)
                continue
            line.append(pull)
        return line

    def turned_off(self, pull: Pull) -> bool:
        """Whether the bot itself turned the auto-merge of a pull request with pictures
        off, which it turns on again: the release app did it last. Outside of a job,
        which names the app, nothing is the bot's."""
        return (
            self.job is not None
            and (switch := self.switch(pull, self.job)).off_by == self.job.login
            and not switch.held_by
        )

    def switch(self, pull: Pull, job: Job) -> Switch:
        return switch_of(self.api, self.repo, pull.number, job.login)

    def decided(self, pull: Pull) -> Pull:
        """An update of Renovate with what became of its auto-merge, asked of its events:
        one that a person turned off stays out of the line, which its note says, and so
        does one that a person gave the label, unless its auto-merge is on; one that the
        bot turned off waits for its turn, and is no longer one that Renovate merges
        itself. Outside of a job, which names the app, nothing is anybody's, so one with
        the label stays as it is."""
        label = f"the label {code(STOP_UPDATING)}"
        if self.job is None:
            if pull.stopped:
                self.note(
                    pull,
                    f"has {label}, and only a run of the bot's workflow knows whom it "
                    "waits for: it stays as it is.",
                )
            return pull
        switch = self.switch(pull, self.job)
        pull = replace(
            pull,
            by_a_person=switch.on_by_a_person,
            stopped_by_the_bot=pull.stopped and switch.stopped_by == self.job.login,
        )
        if switch.held_by:
            if self.hold_back(pull, on=switch.on):
                self.note(
                    pull,
                    f"{code(switch.held_by)} turned its auto-merge off, so it stays out "
                    f"of the line until a person turns it on again, and {label} keeps "
                    "Renovate from merging it.",
                )
            return pull
        # Without the label, the app turned it off as Renovate, for a rule of its own.
        off = pull.stopped and switch.off_by == self.job.login
        if pull.stopped and not (pull.stopped_by_the_bot or off or switch.on):
            self.note(
                pull,
                f"has {label} from a person, at which Renovate leaves it alone, so it "
                "stays out of the line until they take it off.",
            )
        return replace(pull, off=off, every_check=pull.every_check and not off)

    def hold_back(self, pull: Pull, *, on: bool) -> bool:
        """Keep GitHub's auto-merge, if it is on, and Renovate from merging a pull
        request. False for one that merged or closed since the list, which its note
        says."""
        try:
            if pull.renovate and not pull.stopped:
                self.make_the_label()
                self.api.post(
                    f"repos/{self.repo}/issues/{pull.number}/labels",
                    {"labels": [STOP_UPDATING]},
                )
            if on:
                turn_off(self.api, self.repo, pull.number)
        except GitHubError:
            data = self.api.get(f"repos/{self.repo}/pulls/{pull.number}") or {}
            if data.get("state") != "closed":
                raise
            self.note(pull, "merged or closed since the list.")
            return False
        return True

    def make_the_label(self) -> None:
        """The label STOP_UPDATING in the repository, which an existing one may lack:
        GitHub documents that the permission Pull requests creates a label, and not that
        one comes to be when a pull request gets it."""
        labels = f"repos/{self.repo}/labels"
        if not self.has_the_label and not self.api.exists(f"{labels}/{STOP_UPDATING}"):
            [label] = [each for each in LABELS if each["name"] == STOP_UPDATING]
            self.api.post(
                labels, {key: label[key] for key in ("name", "color", "description")}
            )
        self.has_the_label = True

    def let_go(self, pull: Pull) -> None:
        """Leave a pull request to Renovate again, unless a person gave it the label."""
        if pull.stopped_by_the_bot:
            self.api.delete(
                f"repos/{self.repo}/issues/{pull.number}/labels/{STOP_UPDATING}",
                missing_ok=True,
            )

    def fork_waits(self, pull: Pull) -> bool:
        """Whether a pull request from a fork waits outside the line: for its commits
        to be signed, which the rules of base want, or for a person to approve the runs
        of its head."""
        compared = self.comparison(pull)
        if self.signatures:
            unsigned = [
                commit
                for commit in compared.get("commits") or []
                if not verified(commit)
            ]
            if unsigned:
                first = code(str(unsigned[0].get("sha"))[:7])
                self.note(
                    pull,
                    f"{plural(len(unsigned), 'commit')} of it, such as {first}, "
                    f"{'has' if len(unsigned) == 1 else 'have'} no verified signature, "
                    f"which the rules of {code(self.base)} require: it can't merge, so "
                    "it stays out of the line until they are signed.",
                )
                return True
        runs = self.waiting_runs(pull)
        if not runs:
            return False
        reason = self.why_a_person(pull, compared, runs)
        if reason:
            self.note(
                pull,
                f"{plural(len(runs), 'run')} of its head {'waits' if len(runs) == 1 else 'wait'} "
                f"for a person to approve, since {reason}: the bot doesn't bring it up "
                "to date until then, and the next one takes its place.",
            )
            return True
        self.approvable[pull.number] = runs
        return False

    def waiting_runs(self, pull: Pull) -> list[Mapping[str, Json]]:
        """The runs of exactly its head that GitHub holds for an approval."""
        data = self.actions.get(
            f"repos/{self.repo}/actions/runs?head_sha={pull.head}"
            f"&status=action_required&per_page={PAGE}"
        )
        return [
            run
            for run in (data or {}).get("workflow_runs") or []
            if run.get("head_sha") == pull.head
            and run.get("conclusion") == "action_required"
        ]

    def why_a_person(
        self,
        pull: Pull,
        compared: Mapping[str, Json],
        runs: list[Mapping[str, Json]],
    ) -> str:
        """Why a person has to approve the runs of this head, or nothing when the bot
        may: it made the head itself, a person approved every commit of the pull request
        below it, and the pull request changes nothing that decides what a workflow
        runs (decision 0099). All of it comes from the API each time, so that a run of
        the bot needs no memory, and whatever is unclear is a reason."""
        if self.job is None:
            return "only a run of the workflow may approve them"
        if any(run.get("event") != "pull_request" for run in runs):
            return "a run of another event than a pull request waits as well"
        commits = compared.get("commits") or []
        if compared.get("total_commits") != len(commits):
            return "GitHub doesn't list all of its commits"
        return self.changed_files_reason(compared) or self.history_reason(
            pull, commits, self.job.login
        )

    def changed_files_reason(self, compared: Mapping[str, Json]) -> str:
        """What a person has to look at among the files of the pull request, or nothing.
        A renamed file counts by its old name as well."""
        files = compared.get("files") or []
        if not files or len(files) >= COMPARED_FILES:
            return "GitHub doesn't list all of its files"
        paths = sorted(
            str(path)
            for changed in files
            for path in (changed.get("filename"), changed.get("previous_filename"))
            if path
        )
        for path in paths:
            if decides_what_runs(path):
                return f"it changes {code(path)}, which decides what a workflow runs"
        return ""

    def history_reason(
        self, pull: Pull, commits: list[Mapping[str, Json]], login: str
    ) -> str:
        """What a person has to look at among the commits of the pull request, or
        nothing. From the head down, each commit is a merge of the bot until one of them
        ran: that one has every commit below it in it, and what ran of it was approved
        before. A commit that is no merge of the bot and that never ran is new."""
        by_sha = {str(commit.get("sha")): commit for commit in commits}
        commit = by_sha.get(pull.head)
        if commit is None or not self.merge_of_the_bot(commit, login):
            return "its head isn't a merge that the bot made"
        while True:
            below = by_sha.get(parents(commit)[0])
            if below is None:
                return "GitHub doesn't show a commit of it below a merge of the bot"
            if self.ran(str(below.get("sha"))):
                return ""
            if not self.merge_of_the_bot(below, login):
                return "nobody has approved its newest commit yet"
            commit = below

    def merge_of_the_bot(self, commit: Mapping[str, Json], login: str) -> bool:
        """Whether the bot made this commit by bringing a branch up to date: a merge of
        base into it, by the account of the bot, which GitHub made and signed itself. A
        contributor can name the bot as the author of a commit, but not get it verified
        with GitHub as its committer, and pressing *Update branch* or pushing a merge
        makes them the author."""
        merged = parents(commit)
        return (
            len(merged) == 2
            and account(commit, "author") == login
            and account(commit, "committer") == GITHUB_COMMITTER
            and verified(commit)
            and self.on_base(merged[1])
        )

    def on_base(self, sha: str) -> bool:
        """Whether a commit is on base: it has nothing that base hasn't."""
        compared = self.api.get(
            f"repos/{self.repo}/compare/{quoted(self.base)}...{sha}"
        )
        return isinstance(compared, dict) and compared.get("ahead_by") == 0

    def ran(self, sha: str) -> bool:
        """Whether runs of this commit left their wait for an approval and ran."""
        data = self.actions.get(
            f"repos/{self.repo}/actions/runs?head_sha={sha}"
            f"&event=pull_request&per_page={PAGE}"
        )
        return any(
            ran_after_a_wait(run, sha)
            for run in (data or {}).get("workflow_runs") or []
        )

    def approve(self, pull: Pull) -> None:
        """Approve the runs of its head, each of which the summary names."""
        for run in self.approvable[pull.number]:
            self.actions.request(
                "POST", f"repos/{self.repo}/actions/runs/{run['id']}/approve"
            )
            self.note(
                pull, f"approved [run {run['id']}]({run.get('html_url')}) of its head."
            )
        self.note(
            pull,
            "Its head is a merge of the bot on top of commits that a person approved, "
            "so nothing new from the fork runs: its checks run now, and it merges next.",
        )
        # GitHub may make further runs of this head a moment later. The next run approves
        # them, and one with nothing to approve starts no further run.
        self.look_again_wanted = True

    def about_to_merge(self) -> list[Pull]:
        """The releases that merge in a while: the release bot still builds them or starts
        their checks, they run, or they passed and GitHub merges in a moment. One that
        waits for a person is none: a required check of it failed, was cancelled or never
        reported, or it has a review to get or a conversation to resolve."""
        found = []
        for pull in (*self.rebuilt, *self.releases):
            try:
                merges = pull in self.rebuilt or (
                    not pull.failed(self.required)
                    and (pull.passed(self.required) or self.checks_run(pull))
                )
                if merges and not self.held(pull):
                    found.append(pull)
            except GitHubError as error:
                self.refused(pull, error)
        return found

    def ahead_of(self, pull: Pull) -> Pull | None:
        """The release that an update of Renovate gives way to, if one goes first: not
        the fix of a vulnerability, nor one whose auto-merge a person turned on after
        that of the release, which is the later word of the two."""
        first = self.first
        if first is None or not pull.renovate or pull.security:
            return None
        later = pull.by_a_person and pull.enabled_at > first.enabled_at
        return None if later else first

    def in_flight(self, line: list[Pull]) -> Pull | None:
        """The pull request whose checks run while it is up to date: it merges next,
        and its merge starts the next run of the bot. The release pull request is one as
        well, though it takes no place in the line: a merge before its own would have it
        built anew, and its merge leaves behind whatever the bot brought up to date; one
        whose time to go first is over holds up only pictures. One that gives way is one
        only when no other is and no release is about to merge, an update of Renovate only
        when no release goes before it, and one without auto-merge is none."""
        releases = [pull for pull in self.releases if pull.recent]
        for pull in sorted((*line, *releases), key=lambda pull: pull.gives_way):
            if (
                pull.off
                or (pull.gives_way and self.coming)
                or self.ahead_of(pull) is not None
            ):
                continue
            try:
                if self.merges_next(pull):
                    return pull
            except GitHubError as error:
                self.refused(pull, error)
        return None

    def merges_next(self, pull: Pull) -> bool:
        """Whether the checks of a pull request run that is up to date with base, and
        nothing else holds it up."""
        # What waits for an approval doesn't run yet, whatever else has reported.
        if pull.number in self.approvable or pull.failed(self.required):
            return False
        # What passed is done, but for the workflows of what Renovate merges itself.
        if pull.passed(self.required) and not pull.every_check:
            return False
        return (
            not self.commits_behind(pull)
            and self.checks_run(pull)
            and not self.held(pull)
        )

    def give_way(self, pull: Pull, ahead: Pull) -> None:
        """A pull request with pictures while another one is about to merge, or an update
        of Renovate while the release is: up to date with base, it could merge first, so
        its auto-merge goes off until its turn, and Renovate leaves it alone. Outside of
        a job, whose account the next run knows, it stays on."""
        said = (
            f"brings only new pictures, so it gives way to #{ahead.number}, whose "
            "merge it would delay by a round of every check, for a day at most"
            if pull.gives_way
            else f"waits for the release #{ahead.number}, whose merge it would delay by a "
            "round of every check, until the first run of the bot that finds it merged, "
            "closed or held up, or its auto-merge on for "
            f"{RELEASE_FIRST // timedelta(hours=1)} hours"
        )
        # Without GitHub's auto-merge, only the label holds what Renovate merges itself.
        off = not pull.on
        waits = off and (pull.stopped or not pull.renovate)
        if waits or self.job is None or self.commits_behind(pull):
            self.note(pull, f"{said}.")
            return
        if self.hold_back(pull, on=not off):
            how = (
                f"the label {code(STOP_UPDATING)} keeps Renovate from merging it"
                if off
                else "the bot turned its auto-merge off"
            )
            self.note(pull, f"{said}: {how} until its turn comes.")

    def take_its_turn(self, pull: Pull) -> bool:
        """Give a pull request that gave way back what it had, and whether it has a
        place in the line then. First its auto-merge, and then Renovate: a run that
        stops in between leaves the label, at which the next one finds it."""
        try:
            if pull.off:
                turn_on_auto_merge(self.api, self.repo, pull.number)
            self.let_go(pull)
        except GitHubError as error:
            self.refused(pull, error)
            return False
        if not (pull.off or pull.on or pull.every_check):
            # Such as one whose rule no longer merges it, which had only the label.
            self.note(pull, "no longer gives way, and waits for a person to merge it.")
            return False
        if pull.off:
            self.note(
                pull, "no longer gives way, so the bot turned its auto-merge on again:"
            )
        return True

    def update(self, pull: Pull) -> None:
        """Merge base into the branch of the pull request, as the button *Update
        branch* does, unless someone pushed to it since the list."""
        response = self.api.request(
            "PUT",
            f"repos/{self.repo}/pulls/{pull.number}/update-branch",
            {"expected_head_sha": pull.head},
            missing_ok=True,
        )
        if response.status == 404:
            raise GitHubError(404, f"no pull request #{pull.number} to update")

    def conflicts_now(self, pull: Pull) -> bool:
        """Whether GitHub, asked again, finds a conflict that its list didn't know of
        yet."""
        data = self.api.get(f"repos/{self.repo}/pulls/{pull.number}")
        return isinstance(data, dict) and data.get("mergeable") is False

    def move_on(self, line: list[Pull]) -> None:
        """Bring the first pull request of the line up to date that can merge, unless
        one is in flight."""
        self.coming = self.about_to_merge()
        self.first = next((pull for pull in self.coming if pull.recent), None)
        front = self.in_flight(line)
        base = code(self.base)
        for pull in line:
            if pull.number in self.notes:
                continue
            if pull is front:
                if self.take_its_turn(pull):
                    self.note(pull, MERGES_NEXT.format(base=base))
                continue
            # What one that only brings pictures gives way to, or an update of Renovate,
            # or nothing.
            ahead = self.ahead_of(pull)
            if pull.gives_way:
                ahead = front or next(iter(self.coming), None)
            if ahead is None and not self.take_its_turn(pull):
                continue
            failed = pull.failed(self.required)
            if failed:
                names = ", ".join(code(name) for name in failed)
                kind = "check" if pull.every_check else "required check"
                kind += "" if len(failed) == 1 else "s"
                self.note(
                    pull,
                    f"the {kind} {names} failed: it waits for a fix, and the next one "
                    "takes its place.",
                )
                continue
            try:
                if ahead is not None:
                    self.give_way(pull, ahead)
                    continue
                if pull.off and front is None and self.merges_next(pull):
                    front = pull
                    self.note(pull, MERGES_NEXT.format(base=base))
                    continue
                if self.mergeable_past_the_review(pull):
                    # As auto-merge would, also while another one is in flight.
                    self.merge_past_the_review(pull)
                    continue
                # As Renovate would, also while another one is in flight.
                if pull.every_check and self.renovate_merge(pull):
                    continue
            except GitHubError as error:
                self.refused(pull, error)
                continue
            if front is not None or (self.first is not None and not pull.security):
                self.note(pull, "waits in line.")
                continue
            try:
                behind = self.commits_behind(pull)
                if behind == 0 and pull.number not in self.approvable:
                    # One whose checks run is in flight but for what holds it up.
                    if self.checks_run(pull) and (reason := self.held(pull)):
                        self.wait(pull, reason)
                    else:
                        self.note(pull, self.ended(pull))
                    continue
                reason = self.held(pull)
                if reason:
                    self.wait(pull, reason)
                    continue
                if behind == 0:
                    self.approve(pull)
                    front = pull
                    continue
                try:
                    self.update(pull)
                except GitHubError as error:
                    message = str(error).lower()
                    if CONFLICT_MESSAGE in message or (
                        pull.mergeable == "UNKNOWN" and self.conflicts_now(pull)
                    ):
                        self.conflict(pull)
                        continue
                    if error.status == 403 and WORKFLOWS_MESSAGE in error.message:
                        self.workflows_refused(pull, error)
                        continue
                    if MOVED_MESSAGE not in message:
                        raise
                    if pull.fork:
                        # The runs of a contributor's new commit wait for a person.
                        self.note(
                            pull,
                            "got a new commit since the list, so the bot leaves it as "
                            "it is, and the next one takes its place.",
                        )
                        continue
                    # Someone pushed to it since the list: its checks run anyway.
                    front = pull
                    self.note(
                        pull,
                        "got a new commit since the list, so its checks run now: it "
                        "merges next.",
                    )
                    continue
            except GitHubError as error:
                self.refused(pull, error)
                continue
            front = pull
            if pull.fork:
                self.note(
                    pull,
                    f"was {plural(behind, 'commit')} behind {base}: brought up to date.",
                )
                self.follow_update(pull)
                continue
            self.note(
                pull,
                f"was {plural(behind, 'commit')} behind {base}: brought up to date, "
                "its checks run now.",
            )

    def ended(self, pull: Pull) -> str:
        """What holds up a pull request that is up to date and whose checks ended, as
        far as the bot knows: a required check that never reported, such as one whose
        workflow has another name now, keeps it from merging for good."""
        unreported = pull.unreported(self.required)
        if unreported:
            names = ", ".join(code(name) for name in unreported)
            return (
                f"up to date with {code(self.base)}, and its workflows ended, but the "
                f"required {'check' if len(unreported) == 1 else 'checks'} {names} never "
                "reported: it merges once they pass, so run their workflow again, or "
                "correct their names in the rules of the branch, and the next one takes "
                "its place."
            )
        return (
            f"up to date with {code(self.base)}, and its checks ended: auto-merge merges "
            "it once nothing else holds it up, such as a conversation to resolve or a "
            "check that was cancelled."
        )

    def workflows_refused(self, pull: Pull, error: GitHubError) -> None:
        """GitHub refused the update, since it would write a change of a workflow into
        the branch, which the token of an app may not do in a fork: a warning, as for
        every refusal, and one comment for the people of the pull request, which says
        it once for each head and that a maintainer brings it up to date."""
        self.refused(pull, error)
        try:
            said = self.tell_about_workflows(pull, error)
        except GitHubError as failed:
            self.refused(pull, failed)
            return
        self.note(
            pull,
            f"The comment on it {said} that a maintainer brings it up to date, which "
            "GitHub takes from a person's token that may change workflows.",
        )

    def tell_about_workflows(self, pull: Pull, error: GitHubError) -> str:
        """Post the comment about the update that GitHub refused, or update the one of
        the bot for an earlier head, and say what happened to it."""
        named = WORKFLOW_NAMED.search(error.message)
        body = WORKFLOWS_COMMENT.format(
            base=self.base,
            workflow=f"`{named[1]}`" if named else "a workflow",
            number=pull.number,
            after=WORKFLOWS_AFTER_FORK if pull.fork else WORKFLOWS_AFTER,
            head=pull.head[:7],
        )
        body = f"{WORKFLOWS_MARKER}\n{body}"
        issue = f"repos/{self.repo}/issues/{pull.number}"
        # Only a comment of the bot itself, which it may edit; outside of a job, which
        # names no account, any with the marker.
        author = self.job.login if self.job else ""
        comment = next(
            (
                comment
                for comment in pages(self.api, f"{issue}/comments")
                if str(comment.get("body") or "").startswith(WORKFLOWS_MARKER)
                and (not author or (comment.get("user") or {}).get("login") == author)
            ),
            None,
        )
        if comment is None:
            self.api.post(f"{issue}/comments", {"body": body})
            return "says"
        if comment.get("body") == body:
            return "already says"
        self.api.patch(
            f"repos/{self.repo}/issues/comments/{comment['id']}", {"body": body}
        )
        return "now says for its new head"

    def follow_update(self, pull: Pull) -> None:
        """Have the next run of the bot look at the new head of a fork, once there is
        one: GitHub answers an update before it makes the merge, and a run that starts
        again for a head that stays would update it again, without end."""
        try:
            moved = self.head_moved(pull)
        except GitHubError as error:
            self.refused(pull, error)
            return
        if moved:
            self.look_again_wanted = True
            self.note(
                pull,
                "GitHub may hold its runs for an approval, which the next run of the "
                "bot looks at.",
            )
            return
        self.note(
            pull,
            "Its head hasn't moved yet, so the next merge or the schedule looks at it "
            "again.",
        )
        self.notices.append(
            f"::warning::GitHub took the update of #{pull.number}, but its head hasn't "
            "moved, so the bot starts no further run for it."
        )

    def head_moved(self, pull: Pull) -> bool:
        """Whether its head is another one than in the list, within a few seconds."""
        for _ in range(HEAD_LOOKS):
            data = self.api.get(f"repos/{self.repo}/pulls/{pull.number}")
            head = (data.get("head") or {}) if isinstance(data, dict) else {}
            if head.get("sha") not in (None, pull.head):
                return True
            time.sleep(HEAD_PAUSE)
        return False

    def look_again(self) -> None:
        """Start the next run of the bot after an update of a fork's branch or an
        approval: the runs of a new head wait for an approval, and a run that GitHub
        holds doesn't report as completed, so no event tells the bot of them. A run of
        the workflow starts late enough to find them, and the token of a job may start
        one by hand."""
        if not self.look_again_wanted or self.job is None:
            return
        try:
            self.job.api.post(
                f"repos/{self.repo}/actions/workflows/{WORKFLOW}/dispatches",
                {"ref": self.base},
            )
        except GitHubError as error:
            self.notices.append(
                "::warning::The branch bot couldn't start its next run, so the next "
                "merge or its schedule looks at the runs of the pull request from a "
                "fork: " + escape_data(str(error))
            )

    def summary(self, pulls: list[Pull]) -> str:
        lines = ["### Branch bot", ""]
        if not pulls:
            lines.append("No pull request waits for auto-merge.")
            return "\n".join(lines) + "\n"
        lines += [
            f"{code(self.base)} takes a pull request only when it is up to date with "
            "it, so the bot brings one at a time up to date, in the order in which "
            "auto-merge was turned on, or in which one that Renovate merges itself was "
            "opened:",
            "",
        ]
        lines += [
            f"- #{pull.number} {code(pull.branch)}: "
            + " ".join(self.notes.get(pull.number, []))
            for pull in pulls
        ]
        return "\n".join(lines) + "\n"


@dataclass(frozen=True)
class Outcome:
    summary: str
    # What fails the run.
    warnings: list[str]
    # What only shows as an annotation.
    notices: list[str]


def next_branch(
    api: Api,
    repo: str,
    job: Job | None = None,
    root: Path | None = None,
    now: datetime | None = None,
) -> Outcome:
    """One run of the branch bot: the labels of the conflicts, the next pull request of
    the line brought up to date, unless one is in flight, and in a job with the checkout
    in root, the runs of the commits that a merge or an update replaced cancelled, with
    no runner of its own: every merge starts this job anyway."""
    base = default_branch(api, repo)
    rules = rules_of(api, repo, base)
    line = Line(api, repo, base, rules.checks, rules.threads, rules.signatures, job)
    now = now or datetime.now(UTC)
    pulls = waiting(api, repo, base, now)
    line.move_on(line.sort_out(pulls))
    line.look_again()
    summary = line.summary(pulls) + line.missed_push(now)
    if job is None or root is None:
        return Outcome(summary, line.warnings, line.notices)
    stale = cancel_stale_runs(job.api, repo, root)
    return Outcome(
        f"{summary}\n{stale.summary}", line.warnings, [*line.notices, *stale.warnings]
    )
