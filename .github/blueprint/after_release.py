"""Whether what follows a release ran: blueprint.py bot-health after-release.

The Release workflow hands a public release over to its verification, which starts what
brings it on: the Rollout of the blueprint, or the delivery of an extension to the Chrome
Web Store. Each link is an event or a start by the token of a job, and when one is never
sent, no run fails and nobody hears of it: v1.36.0 and v1.37.0 were public and verified,
and no Rollout ever started, as GitHub starts nothing by workflow_run after a run that
such a token started (decision 1485).

So the bot-health bot asks what is there, not what each link said: two hours after a
release that the release bot published, its verification has to have a run, and once that
one passed, so has what comes after it. The first link that is missing gets an issue, and
the bot starts it. The issue closes once everything ran. A verification or a Rollout that
failed is no broken chain: it has a run, and an issue of its own.
"""

from __future__ import annotations

import base64
from dataclasses import dataclass
from datetime import UTC, datetime, timedelta
from pathlib import Path
from typing import Any

from blueprint.bot_health import (
    LABEL,
    TYPE,
    Issue,
    close_issue,
    code,
    default_branch,
    marker,
    moment,
    open_issue,
    open_issues,
    told_by_itself,
)
from blueprint.github import Api, Json

KEY = "after-release"
TITLE = "What follows a release didn't start"
# How long after its publication a release has every run behind it: the verification takes
# two jobs, each of which waits for a runner first. And how long the bot looks back, so
# that it starts nothing for a release that a person has taken care of since.
WAITS = timedelta(hours=2)
LOOKS_BACK = timedelta(days=3)
WORKFLOWS = ".github/workflows"


@dataclass(frozen=True)
class Follower:
    """A workflow that a release needs a run of, and what it does for it."""

    file: str
    name: str
    does: str

    def inputs(self, tag: str) -> dict[str, str]:
        if self == VERIFICATION:
            return {"tag": tag, "released": "release"}
        # The store takes the latest release: a tag by hand goes there again.
        return {"tag": tag} if self == ROLLOUT else {}


VERIFICATION = Follower(
    "verify-release.yml",
    "Release verification",
    "checks the release as its users can, and starts everything after it",
)
ROLLOUT = Follower(
    "rollout.yml",
    "Rollout",
    "brings the release to every repository that takes the blueprint",
)
STORE = Follower(
    "publish-store.yml", "Chrome Web Store", "delivers the release to the store"
)


def runs_since(api: Api, repo: str, file: str, since: datetime) -> list[Json]:
    """The runs of a workflow that started since then, the newest first."""
    listed = api.get(
        f"repos/{repo}/actions/workflows/{file}/runs"
        f"?created=%3E%3D{since.astimezone(UTC):%Y-%m-%dT%H:%M:%SZ}"
        "&exclude_pull_requests=true&per_page=100"
    )
    return list((listed or {}).get("workflow_runs", []))


def starts_what_follows(api: Api, repo: str, tag: str) -> bool:
    """Whether the verification of the release starts what comes after it, by its file at
    the tag, which names the Rollout in every repository since it does: a release from
    before went another way, and has no such run."""
    path = f"{WORKFLOWS}/{VERIFICATION.file}"
    found = api.get(f"repos/{repo}/contents/{path}?ref={tag}") or {}
    text = base64.b64decode(str(found.get("content") or "")).decode()
    return ROLLOUT.file in text


def next_after(root: Path) -> Follower | None:
    """What the verification starts in the repository, by its files: the blueprint has
    every workflow, and rolls out."""
    for follower in (ROLLOUT, STORE):
        if (root / WORKFLOWS / follower.file).is_file():
            return follower
    return None


def missing(
    api: Api, repo: str, root: Path, published: datetime
) -> tuple[Follower | None, bool]:
    """The first workflow without a run for the release, and whether nothing is left to
    wait for: a verification that runs or failed starts nothing after it yet."""
    # Those that the release workflow handed over: after that of the week, of a person or
    # of a release that somebody published, nothing starts.
    verified = [
        run
        for run in runs_since(api, repo, VERIFICATION.file, published)
        if told_by_itself(run)
    ]
    if not verified:
        return VERIFICATION, False
    if verified[0]["conclusion"] != "success":
        return None, False
    follower = next_after(root)
    if follower is None:
        return None, True
    since = datetime.fromisoformat(verified[0]["created_at"])
    ran = any(
        run["conclusion"] != "skipped"
        for run in runs_since(api, repo, follower.file, since)
    )
    return (None, True) if ran else (follower, False)


def body_of(repo: str, tag: str, published: datetime, follower: Follower) -> str:
    state = marker({"key": KEY, "release": tag, "missing": follower.file})
    return (
        f"{state}\n"
        f"The release `{tag}` is public since {moment(published)}, and the workflow "
        f"**{follower.name}** has had no run for it. It {follower.does}.\n\n"
        "No run failed: a workflow should have started this one and didn't, or GitHub "
        "lost the start. The bot starts it now, so this release goes on its way. When it "
        "happens again with the next release, look at the run before it in the chain, "
        f"[Release](https://github.com/{repo}/actions/workflows/release.yml) and "
        f"[{VERIFICATION.name}](https://github.com/{repo}/actions/workflows/"
        f"{VERIFICATION.file}), and at the step of its last job that starts the next "
        "one.\n\n"
        "The bot-health bot closes this issue once everything that follows the latest "
        "release ran.\n"
    )


def tell(
    api: Api, repo: str, issue: Issue | None, body: str, tag: str, name: str
) -> int:
    """Opens the issue, or names the next release in the one that is open."""
    if issue is None:
        return open_issue(api, repo, TITLE, body, [TYPE], LABEL)
    api.patch(f"repos/{repo}/issues/{issue.number}", {"body": body})
    api.post(
        f"repos/{repo}/issues/{issue.number}/comments",
        {"body": f"{name} had no run after `{tag}` either; the bot starts it."},
    )
    return issue.number


def look(api: Api, repo: str, root: Path, now: datetime) -> str:
    """Starts the workflow that the latest release waits for in vain and keeps the issue
    about it; what the look found, or nothing where there is nothing to look at."""
    release: dict[str, Any] = api.get(f"repos/{repo}/releases/latest") or {}
    tag = str(release.get("tag_name") or "")
    author = str((release.get("author") or {}).get("login") or "")
    # A release that a person published starts its verification alone, on purpose.
    if not tag or not author.endswith("[bot]"):
        return ""
    published = datetime.fromisoformat(release["published_at"])
    if not WAITS <= now - published <= LOOKS_BACK:
        return ""
    if not starts_what_follows(api, repo, tag):
        return ""
    issue = open_issues(api, repo).get(KEY)
    follower, everything = missing(api, repo, root, published)
    if follower is None:
        if everything and issue is not None:
            close_issue(
                api, repo, issue.number, f"Everything that follows `{tag}` ran."
            )
            return f"Everything that follows {code(tag)} ran: closed #{issue.number}."
        state = "ran" if everything else "waits for its verification to pass"
        return f"Everything that follows {code(tag)} {state}."
    if issue is not None and (
        issue.state.get("release"),
        issue.state.get("missing"),
    ) == (
        tag,
        follower.file,
    ):
        return (
            f"{follower.name} still has no run after {code(tag)}, though the bot started "
            f"it: #{issue.number} is open."
        )
    body = body_of(repo, tag, published, follower)
    number = tell(api, repo, issue, body, tag, follower.name)
    # After the issue, so that a start that GitHub refuses doesn't stay unsaid.
    api.post(
        f"repos/{repo}/actions/workflows/{follower.file}/dispatches",
        {"ref": default_branch(api, repo), "inputs": follower.inputs(tag)},
    )
    return (
        f"{follower.name} had no run after {code(tag)}, so the bot started it, and "
        f"#{number} says so."
    )
