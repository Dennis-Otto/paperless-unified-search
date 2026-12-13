"""Close an issue whose fix makes no release.

When a merged pull request fixes an issue, the issue assistant labels it
fixed-in-next-release, and a published release that ships the fix closes it with a
link (close_with_release of its config). release-please makes no release of a change
whose title is of a type that its notes hide, such as docs, chore or ci, so such an
issue would wait until some unrelated feat or fix comes along, and the release that
closes it would ship nothing for it.

The command unreleased-fixes closes it at once instead, in the workflow Unreleased
fixes, which starts after each run of Issue lifecycle (decision 1234): an open issue
with the label whose every fix, each merged pull request of this repository into its
default branch that no closing by a release came after before the issue was last
reopened, makes no release, while no open pull request names it as fixed. A fix makes
no release when the message that release-please reads, the override of its
description that the release bot writes or else its merge commit, has a title that
parses, of a type that the release hides, without `!` and without the lines
BREAKING CHANGE or Release-As, while no line below it reads as a commit that
release-please makes a release of, of a type that its notes show or with `!`. A
title that doesn't parse, and any doubt, leave the issue waiting as before. A Copier
template, such as the blueprint itself, closes none this way: its files reach other
repositories only with a release (decision 1234).
"""

from __future__ import annotations

import json
import re
import tomllib
from dataclasses import dataclass, field
from pathlib import Path
from typing import Any, Protocol

from blueprint.coach import escape_data
from blueprint.github import GitHubError, Json
from blueprint.overrides import END, START, matters
from blueprint.pr_report import TITLE

# The label that the issue assistant gives an issue whose fix is on the default
# branch, and that a release closes.
FIXED = "fixed-in-next-release"
CONFIG = ".github/issue-assistant/config.toml"
PROJECT_CONFIG = ".github/issue-assistant/config.project.toml"
# The types of Conventional Commits that release-please makes no release of, as the
# hidden sections of release-please-config.json.
HIDDEN = frozenset({"build", "chore", "ci", "docs", "refactor", "style", "test"})
OVERRIDE = re.compile(rf"{START}(.*?){END}", re.DOTALL)
# A closing keyword of GitHub that names an issue: #12, owner/name#12 or its link.
KEYWORD = re.compile(
    r"\b(?:close[sd]?|fix(?:e[sd])?|resolve[sd]?)\b:?\s+"
    r"(?:(?P<repo>[\w.-]+/[\w.-]+)#|https://github\.com/(?P<link>[\w.-]+/[\w.-]+)"
    r"/issues/|#)(?P<number>\d+)\b",
    re.IGNORECASE,
)
# The words before a keyword that may say that the pull request doesn't fix the
# issue, as in "doesn't fix #12" or "partly fixes #12". The issue assistant reads them
# more finely; here one of them in the clause before the keyword is a doubt, and a
# doubt leaves the issue waiting.
AGAINST = re.compile(
    r"\b(?:not|no|never|without|partly|partially|part|half|almost|nearly|towards?"
    r"|cannot|\w+n['\u2019]t)\b",
    re.IGNORECASE,
)
# How far before a keyword the clause that may deny it reaches.
REACH = 80
CLAUSE_END = re.compile(r"[.,!?;\n]")
# The fixing pull requests of an issue that one query reads; an issue with more
# waits, as one beyond them could be releasable.
PULLS = 50
# The latest closings and reopenings of an issue that the query reads, the most that
# GitHub gives at once: the last reopening and the closing before it are among them.
EVENTS = 100
QUERY = """{
  repository(owner: %(owner)s, name: %(name)s) {
    defaultBranchRef { name }
    issue(number: %(number)d) {
      state
      timelineItems(itemTypes: [CLOSED_EVENT, REOPENED_EVENT], last: %(events)d) {
        nodes {
          __typename
          ... on ClosedEvent { createdAt closer { __typename } }
          ... on ReopenedEvent { createdAt }
        }
      }
      closedByPullRequestsReferences(first: %(pulls)d, includeClosedPrs: true) {
        totalCount
        nodes {
          number
          state
          mergedAt
          baseRefName
          body
          repository { nameWithOwner }
          mergeCommit { message }
        }
      }
    }
  }
}"""


class Client(Protocol):
    """The parts of the API of GitHub that the command uses."""

    def get_all(self, path: str, *, missing_ok: bool = True) -> list[Json]: ...

    def graphql(self, query: str) -> Json: ...

    def patch(self, path: str, body: Json) -> None: ...

    def post(self, path: str, body: Json) -> None: ...

    def delete(self, path: str, *, missing_ok: bool = False) -> None: ...


@dataclass(frozen=True)
class Outcome:
    """What the command found and did, as lines of the summary of its run."""

    summary: list[str] = field(default_factory=list)
    closed: list[int] = field(default_factory=list)
    warnings: list[str] = field(default_factory=list)


def closes_with_release(root: Path) -> bool:
    """Whether the issue assistant closes a fixed issue with a release, by
    close_with_release under [releases] of its config.toml, and not off in the
    project's config.project.toml either. Without config.toml, nothing says so."""
    path = root / CONFIG
    if not path.is_file():
        return False
    found = [tomllib.loads(path.read_text(encoding="utf-8"))]
    project = root / PROJECT_CONFIG
    if project.is_file():
        found.append(tomllib.loads(project.read_text(encoding="utf-8")))
    settings = [
        config.get("releases", {}).get("close_with_release") for config in found
    ]
    return settings[0] is True and False not in settings


def hidden_type(message: str) -> str | None:
    """The type of a change that release-please makes no release of, by the message
    that it reads, or None for one that it releases, or whose title doesn't parse."""
    match = TITLE.match(message)
    if match is None or match["kind"] not in HIDDEN or matters(message):
        return None
    return match["kind"]


def read_by_release(pull: dict[str, Any]) -> str | None:
    """The message of the pull request that release-please reads: the override of its
    description, or else the message of its merge commit."""
    override = OVERRIDE.search(pull.get("body") or "")
    if override:
        return override[1].strip()
    commit = pull.get("mergeCommit")
    return str(commit["message"]).replace("\r\n", "\n") if commit else None


def unreleased_type(pull: dict[str, Any]) -> str | None:
    """The hidden type of the fix, when release-please makes no release of it. An
    override may give several commits, each with a title on a line of its own, and
    release-please reads a line below the title of a merge commit the same way, such
    as a wrapped line of its description that starts with a word and a colon. Such a
    line keeps the fix only when release-please makes a release of it: a type that
    its notes show, or a `!`. Any other type, known or not, makes none."""
    message = read_by_release(pull)
    if message is None:
        return None
    if any(matters(line) for line in message.splitlines()[1:]):
        return None
    return hidden_type(message)


def doubts_the_fix(text: str, repo: str, number: int) -> bool:
    """Whether a word before a closing keyword that names the issue may say that the
    pull request doesn't fix it."""
    for match in KEYWORD.finditer(text):
        named = (match["repo"] or match["link"] or repo).lower()
        if named != repo.lower() or int(match["number"]) != number:
            continue
        before = text[max(0, match.start() - REACH) : match.start()]
        if AGAINST.search(CLAUSE_END.split(before)[-1]):
            return True
    return False


@dataclass(frozen=True)
class Closing:
    """The fixes of an issue that make no release, by their numbers, their hidden
    types and the default branch that they are on."""

    pulls: list[int]
    kinds: list[str]
    branch: str

    def line(self) -> str:
        """The comment that closes the issue."""
        named = " and ".join(f"#{pull}" for pull in self.pulls)
        whole = (
            "is the whole fix and is"
            if len(self.pulls) == 1
            else ("are the whole fix and are")
        )
        kinds = " and ".join(f"`{kind}`" for kind in self.kinds)
        change = (
            f"A {kinds} change makes"
            if len(self.kinds) == 1
            else f"{kinds} changes make"
        )
        return (
            f"{named} {whole} on `{self.branch}`. {change} no release, so this issue "
            "closes now."
        )


def decide(repo: str, number: int, data: Json) -> Closing | str:
    """The fixes when the issue closes now, or why it waits."""
    repository = data["repository"]
    issue = repository["issue"]
    if issue["state"] != "OPEN":
        return "is no longer open"
    branch = repository["defaultBranchRef"]["name"]
    references = issue["closedByPullRequestsReferences"]
    if references["totalCount"] > len(references["nodes"]):
        return f"has more than {PULLS} fixing pull requests"
    events = issue["timelineItems"]["nodes"]
    reopened = max(
        (
            event["createdAt"]
            for event in events
            if event["__typename"] == "ReopenedEvent"
        ),
        default="",
    )
    # A fix that a closing by a release, or by this command, came after before the
    # issue was last reopened didn't help: such a closing has no closer, as one by
    # hand. A reopening after GitHub closed the issue at the merge of its fix, whose
    # closer is that pull request, leaves the fixes as they are, as the issue
    # assistant does.
    spent = max(
        (
            event["createdAt"]
            for event in events
            if event["__typename"] == "ClosedEvent"
            and event["closer"] is None
            and event["createdAt"] <= reopened
        ),
        default="",
    )
    fixes: list[dict[str, Any]] = []
    for pull in references["nodes"]:
        if pull["repository"]["nameWithOwner"].lower() != repo.lower():
            continue
        if pull["state"] == "OPEN":
            return f"waits for #{pull['number']}, which is open"
        if (
            pull["mergedAt"]
            and pull["baseRefName"] == branch
            and (pull["mergedAt"] > spent)
        ):
            fixes.append(pull)
    if not fixes:
        return "has no merged fix that still counts"
    kinds: list[str] = []
    for pull in fixes:
        if doubts_the_fix(pull["body"] or "", repo, number):
            return f"is named by #{pull['number']} after words that may deny the fix"
        kind = unreleased_type(pull)
        if kind is None:
            return f"waits for the release of #{pull['number']}"
        if kind not in kinds:
            kinds.append(kind)
    return Closing([pull["number"] for pull in fixes], kinds, branch)


def close_unreleased(
    client: Client, repo: str, root: Path, *, dry_run: bool = False
) -> Outcome:
    """Close each open issue with the label whose every fix makes no release, with a
    line that says so; with dry_run, only say which. An error of GitHub with one
    issue is a warning, and the others go on."""
    if (root / "copier.yml").is_file():
        return Outcome(
            [
                "This repository is a Copier template: its changes reach other "
                "repositories only with a release, so every fixed issue waits for it."
            ]
        )
    if not closes_with_release(root):
        return Outcome(
            [
                "The issue assistant doesn't close fixed issues with a release here "
                f"(close_with_release of {CONFIG}): nothing waits for one."
            ]
        )
    owner, name = repo.split("/", 1)
    outcome = Outcome()
    for issue in client.get_all(f"repos/{repo}/issues?state=open&labels={FIXED}"):
        if "pull_request" in issue:
            continue
        number = int(issue["number"])
        try:
            data = client.graphql(
                QUERY
                % {
                    "owner": json.dumps(owner),
                    "name": json.dumps(name),
                    "number": number,
                    "pulls": PULLS,
                    "events": EVENTS,
                }
            )
            decided = decide(repo, number, data)
            if isinstance(decided, str):
                outcome.summary.append(f"- #{number} {decided}.")
                continue
            text = decided.line()
            if not dry_run:
                client.post(f"repos/{repo}/issues/{number}/comments", {"body": text})
                client.patch(
                    f"repos/{repo}/issues/{number}",
                    {"state": "closed", "state_reason": "completed"},
                )
                client.delete(
                    f"repos/{repo}/issues/{number}/labels/{FIXED}", missing_ok=True
                )
        except GitHubError as error:
            outcome.warnings.append(
                f"::warning title=An issue whose fix makes no release::#{number}: "
                f"{escape_data(str(error))}"
            )
            outcome.summary.append(f"- #{number}: GitHub failed: {error}")
            continue
        outcome.closed.append(number)
        verb = "Would close" if dry_run else "Closed"
        outcome.summary.append(f"- {verb} #{number}: {text}")
    if not outcome.summary:
        outcome.summary.append(f"No open issue has the label {FIXED}.")
    return outcome
