"""The one commit of the release pull request, which the release bot writes itself
(decision 1482).

release-please pushes a commit of its own with every rebuild, and its sign-off holds the
words at which GitHub starts no run, so that this push starts no check (decision 1472).
GitHub's squash takes the lines Signed-off-by and Co-authored-by of every commit of a
pull request into the message of the commit on the default branch, whatever the settings
say of the description. So those words came to the default branch with the release 1.36.0,
and no workflow started for it, not even the one that publishes the release.

So no commit of release-please stays: the release bot puts one of its own in its place
right after it, on the same commit of the default branch, with the files of the branch,
the changelog and the index of the records of decisions. While the checks wait, its body
holds the words, which no squash takes along; the commit with which they start holds
none. What merges is that commit alone, so there is nothing to take along but the account
of the release app, whoever merges and however.
"""

from __future__ import annotations

import base64
import re
from collections.abc import Iterable, Mapping, Sequence
from dataclasses import dataclass
from urllib.parse import quote

from blueprint.bot_health import default_branch
from blueprint.branches import NO_RUNS
from blueprint.github import PAGE, Api, GitHubError, Json
from blueprint.update import STARTS_NO_RUN

# The lines of the message of a commit that GitHub's squash takes along.
TAKEN_ALONG = re.compile(r"^(?:signed-off-by|co-authored-by):.*$", re.M | re.I)
WAITING = f"The checks run once the release is about to merge. {NO_RUNS}"
# A file of Git that is no script and no link.
FILE = "100644"


def taken_along(messages: Iterable[str]) -> list[str]:
    """The lines of these commits that end the message of their squash on the default
    branch, each once, as GitHub writes them."""
    found = [line for message in messages for line in TAKEN_ALONG.findall(message)]
    return list(dict.fromkeys(line.strip() for line in found))


def starts_nothing(messages: Iterable[str]) -> bool:
    """Whether GitHub would start no workflow for the squash of these commits."""
    return any(STARTS_NO_RUN.search(line) for line in taken_along(messages))


@dataclass(frozen=True)
class Branch:
    """The branch of the release pull request: its last commit with its files, the
    commit of the default branch that it starts from, and what its own commits say."""

    name: str
    head: str
    tree: str
    start: str
    messages: tuple[str, ...]


def read(api: Api, repo: str, name: str, head: str) -> Branch:
    """The branch as it is at head."""
    base = default_branch(api, repo)
    compared = api.get(f"repos/{repo}/compare/{base}...{head}?per_page={PAGE}")
    last = api.get(f"repos/{repo}/git/commits/{head}")
    if not compared or not last:
        raise GitHubError(404, f"no commit {head[:7]} of {name}")
    return Branch(
        name,
        head,
        str(last["tree"]["sha"]),
        str(compared["merge_base_commit"]["sha"]),
        tuple(str(each["commit"]["message"]) for each in compared["commits"]),
    )


def why_write(branch: Branch, changes: bool, checks: bool) -> str:
    """Why the branch needs a new commit, or nothing when it is as it should be: other
    files, the commit of release-please, or checks that a commit still holds back."""
    if changes:
        return "it takes in the changelog"
    if starts_nothing(branch.messages):
        return "it takes the place of the commit of release-please"
    if checks and any(STARTS_NO_RUN.search(each) for each in branch.messages):
        return "it starts the checks"
    return ""


def tree_with(
    api: Api, repo: str, tree: str, files: Mapping[str, bytes], gone: Sequence[str]
) -> str:
    """The files of a tree with these ones written and those gone. Sent twice, each part
    gives the same object of Git, so an error of GitHub is asked again."""
    if not files and not gone:
        return tree
    entries: list[Json] = [
        {"path": path, "mode": FILE, "type": "blob", "sha": None} for path in gone
    ]
    for path, data in files.items():
        body = {"content": base64.b64encode(data).decode(), "encoding": "base64"}
        blob = api.request("POST", f"repos/{repo}/git/blobs", body, retry=True)
        entries.append(
            {"path": path, "mode": FILE, "type": "blob", "sha": blob.data["sha"]}
        )
    made = api.request(
        "POST",
        f"repos/{repo}/git/trees",
        {"base_tree": tree, "tree": entries},
        retry=True,
    )
    return str(made.data["sha"])


def write(
    api: Api,
    repo: str,
    name: str,
    head: str,
    version: str,
    files: Mapping[str, bytes],
    gone: Sequence[str],
    checks: bool,
) -> str:
    """Makes the branch the one commit that it should be, unless it is, and says what it
    did. GitHub signs a commit that names no author, as the one of release-please."""
    branch = read(api, repo, name, head)
    why = why_write(branch, bool(files or gone), checks)
    if not why:
        return f"The commit of {version} on {name} stays."
    message = f"chore: release {version}" + ("" if checks else f"\n\n{WAITING}")
    commit = api.request(
        "POST",
        f"repos/{repo}/git/commits",
        {
            "message": message,
            "tree": tree_with(api, repo, branch.tree, files, gone),
            "parents": [branch.start],
        },
        retry=True,
    )
    sha = str(commit.data["sha"])
    # Somebody may have pushed to the branch since the bot read it: the next run takes
    # that in, where this commit would throw it away.
    ref = f"repos/{repo}/git/ref/heads/{quote(name)}"
    now = str(((api.get(ref) or {}).get("object") or {}).get("sha") or "")
    if now != head:
        raise GitHubError(409, f"{name} moved from {head[:7]} to {now[:7] or 'none'}")
    api.patch(f"repos/{repo}/git/refs/heads/{quote(name)}", {"sha": sha, "force": True})
    runs = "starts its checks" if checks else "starts no check"
    return f"The commit {sha[:7]} of {version} on {name} {runs}: {why}."
