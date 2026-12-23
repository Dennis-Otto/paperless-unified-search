"""Whether the checks of the release pull request run in this run of the release bot, or
wait until the release is about to merge (decision 1472).

release-please builds the release pull request anew with every merge that changes its
notes, and each time all its checks ran, for a head that the next merge replaced. It
merges once a day, or when somebody wants it to, so its checks run then: when auto-merge
is on for it, in the run that merges it, in the daily run and in one that a person starts,
or an app for them, such as the pager, with the input wanted, which merges nothing itself.

Until then, its last commit ends with the words at which GitHub starts no run of the
events push and pull_request. The required checks stay missing, and GitHub merges nothing
without them, neither by auto-merge nor by a person or the API. So this holds only where
the rules of the default branch require checks that such a run reports; everywhere else
the checks run at once, as before, and so they do when GitHub gives no answer.

A pull request whose checks wait looks finished in a list, as the few checks of the event
pull_request_target pass. A commit status of its own says on its head why the others are
missing and what starts them.
"""

from __future__ import annotations

from dataclasses import dataclass

from blueprint.bot_health import default_branch
from blueprint.branches import RELEASE_BRANCH, checks_wait, rules_of
from blueprint.coach import paged
from blueprint.dependency_release import BOT_ACTOR, DAILY, MERGE
from blueprint.github import Api, GitHubError, Json

# The checks of the event pull_request_target, which GitHub starts whatever the commit
# says: a rule that requires only these keeps nothing from merging without the others.
ALWAYS_REPORTED = frozenset({"area labels", "conventional title", "signed commits"})
# The commit status on the head of a release pull request whose checks wait, and what it
# says, in the 140 characters that GitHub takes.
CONTEXT = "checks of the release"
WHY = (
    "They run once, before it merges: with auto-merge on, in the daily run of Release"
    " or in one that you start"
)
# The part of the documentation that the status leads to.
DOCS = (
    "https://dennis-otto.github.io/repo-blueprint/features/releases/"
    "#the-checks-run-once-before-it-merges"
)

NO_PULL = "No release pull request is open."
MERGES = "The checks of #{number} run now, as the release merges once they pass."
AUTO_MERGE = "The checks of #{number} run now, as auto-merge is on for it."
BY_HAND = "The checks of #{number} run now, as a person started this run."
ASKED = (
    "The checks of #{number} run now, as {actor} asked for them with this run, which"
    " merges nothing."
)
ONCE_A_DAY = (
    "The checks of #{number} run now, in the daily run, so that whoever merges the"
    " release finds them."
)
NOT_REQUIRED = (
    "The checks of #{number} run now, as no rule of {base} would keep it from merging"
    " without them."
)
UNKNOWN = (
    "The checks of #{number} run now, as GitHub didn't say whether the rules of {base}"
    " require them ({error})."
)
WAITS = (
    "The checks of #{number} wait until it is about to merge: they run once auto-merge"
    " is on for it, in the daily run and in one that a person starts. Until then, the"
    " required checks are missing, and GitHub merges nothing without them."
)


@dataclass(frozen=True)
class Verdict:
    """Whether the checks run now, and why."""

    run: bool
    text: str


def release_pull(api: Api, repo: str) -> Json | None:
    """The open release pull request: one from the branch that release-please makes in
    this repository, which no fork can."""
    for pull in paged(api, f"repos/{repo}/pulls?state=open"):
        head = pull.get("head") or {}
        same = (head.get("repo") or {}).get("full_name") == repo
        if same and str(head.get("ref") or "").startswith(RELEASE_BRANCH):
            return pull
    return None


def head_of(api: Api, repo: str, pull: Json) -> str:
    """The last commit of the branch of the pull request. The release bot pushed it
    seconds ago, and GitHub's list of the pull requests may still name the one before."""
    ref = api.get(f"repos/{repo}/git/ref/heads/{pull['head']['ref']}") or {}
    return str((ref.get("object") or {}).get("sha") or pull["head"]["sha"])


def message_of_head(api: Api, repo: str, sha: str) -> str:
    """The message of the last commit of the pull request."""
    commit = api.get(f"repos/{repo}/git/commits/{sha}") or {}
    return str(commit.get("message") or "")


def wanted(event: str, actor: str, merge: str, merges: bool, auto_merge: bool) -> str:
    """Why the checks run in this run of the release bot, or nothing while they wait. The
    daily run of a repository whose variable RELEASE_MERGE is daily either merges the
    release or leaves it to the next day; elsewhere a person merges it, and once a day
    its checks show whether it may."""
    if merges:
        return MERGES
    if auto_merge:
        return AUTO_MERGE
    if event == MERGE:
        return ""
    if event == "workflow_dispatch" and not actor.endswith(BOT_ACTOR):
        return BY_HAND
    return "" if merge.strip() == DAILY else ONCE_A_DAY


def decide(
    api: Api,
    repo: str,
    event: str,
    actor: str,
    merge: str,
    merges: bool,
    asked: bool = False,
) -> Verdict:
    """Whether the checks of the open release pull request run in this run. Asked is the
    input with which an app starts it for somebody who wants the release."""
    pull = release_pull(api, repo)
    if pull is None:
        return Verdict(True, NO_PULL)
    number = pull["number"]
    auto_merge = pull.get("auto_merge") is not None
    why = ASKED if asked else wanted(event, actor, merge, merges, auto_merge)
    base = default_branch(api, repo)
    try:
        required = rules_of(api, repo, base).checks - ALWAYS_REPORTED
    except GitHubError as error:
        # Never silence where a rule could be missing: the checks run once too often.
        return Verdict(
            True, UNKNOWN.format(number=number, base=base, error=error.message)
        )
    if why:
        return Verdict(True, why.format(number=number, actor=actor))
    if not required:
        return Verdict(True, NOT_REQUIRED.format(number=number, base=base))
    return Verdict(False, WAITS.format(number=number))


def explain(api: Api, repo: str) -> str:
    """Sets the commit status on the head of the release pull request whose checks wait,
    once for each head, and says what it did."""
    pull = release_pull(api, repo)
    if pull is None:
        return NO_PULL
    sha = head_of(api, repo, pull)
    if not checks_wait(message_of_head(api, repo, sha)):
        return f"The checks of #{pull['number']} don't wait."
    have = api.get(f"repos/{repo}/commits/{sha}/status?per_page=100") or {}
    if any(each.get("context") == CONTEXT for each in have.get("statuses") or []):
        return f"#{pull['number']} says already why its checks wait."
    api.post(
        f"repos/{repo}/statuses/{sha}",
        {
            "state": "pending",
            "context": CONTEXT,
            "description": WHY,
            "target_url": DOCS,
        },
    )
    return f"#{pull['number']} says why its checks wait: {WHY}."
