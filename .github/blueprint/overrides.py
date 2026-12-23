"""The release bot's override of each merged pull request that release-please may
fail to parse: the title of its squash commit and the lines that release-please reads
of its description, which every parser takes.

A squash commit carries the description of its pull request, and release-please
parses the whole message with a strict parser of Conventional Commits. A line of the
description that the parser takes for the start of a footer, such as `**[(Full` of the
release notes that Renovate quotes, or `print("a" % (b, c))` of an advisory, makes it
give up on the commit, title included: the commit is left out of the release, with a
line in the log of a run that passes, and the fix waits for an unrelated release that
doesn't list it. release-please reads the text between BEGIN_COMMIT_OVERRIDE and
END_COMMIT_OVERRIDE in the description of the pull request of a commit instead of
the message. So, before release-please runs, the release bot writes such an override
into each merged pull request since the last release that can change the release: its
title, and the lines `Release-As:` and `BREAKING CHANGE:` of its description, each a
line of its own, in an HTML comment that the page doesn't show. A description with an
override of its author stays as it is; one that only names the first marker in a
sentence gets its override in front of it, as release-please takes what follows the
first one, whatever it is.

That holds for a person who belongs to the repository. Of a pull request of anyone else,
and of a bot, whose description quotes the release notes of others, only the title of
the commit counts: its author may change the description at any time, also after the
merge, and nobody looks at it again before the release. The override says so in front of
whatever the description holds, and unexpected_version() looks at the result, as a
description may change again before release-please reads it.
"""

from __future__ import annotations

import base64
import binascii
import json
import re
import sys
import urllib.parse
from collections.abc import Iterator
from pathlib import Path

from blueprint.bot_health import code, default_branch
from blueprint.coach import escape_data, paged
from blueprint.github import Api, GitHubError, Json
from blueprint.pr_report import (
    BREAKING,
    CONFIG,
    END,
    LEVELS,
    MANIFEST,
    SHOWN,
    START,
    TITLE,
    belongs,
    bump,
    override_of,
)

# The lines of a message that release-please reads besides the title, as the report
# of a pull request reads them in its description.
FOOTER = re.compile(r"^(?:BREAKING[ -]CHANGE: |(?i:release-as): *v?\d).*$", re.M)
# The start of a footer of Conventional Commits, which ends the note of a breaking
# change before it, as a blank line does.
TOKEN = re.compile(r"^(?:BREAKING[ -]CHANGE|[\w-]+)(?:: | #)")
# A line that sets the version of the next release.
RELEASE_AS = re.compile(r"^release-as: *v?(\d\S*)[ \t]*$", re.M | re.I)
# A version, with what makes it a prerelease, such as 2.0.0-beta.1.
NUMBERS = re.compile(r"v?(\d+)\.(\d+)\.(\d+)(-\S+)?")
# The branches of release-please, which no fork can make in this repository.
RELEASE_BRANCH = "release-please--"
# The commits on a page of GitHub's compare, which with paging lists every commit.
PAGE = 100


def matters(message: str) -> bool:
    """Whether release-please makes something of the commit: a kind of change that
    the notes show, a breaking change or a version of its own."""
    match = TITLE.match(message)
    if match is None:
        return False
    return (
        match["kind"] in SHOWN
        or bool(match["bang"])
        or bool(BREAKING.search(message))
        or bool(FOOTER.search(message))
    )


def override(message: str) -> str:
    """What release-please reads instead of the message: its title, and its lines of
    Release-As and BREAKING CHANGE below it."""
    title = message.split("\n", 1)[0].strip()
    footers: list[list[str]] = []
    # Whether the line goes on with the note of a breaking change above it.
    note = False
    for line in message.split("\n")[1:]:
        if FOOTER.fullmatch(line):
            footers.append([line.strip()])
            note = line.startswith("BREAKING")
        elif note and line.strip() and not TOKEN.match(line):
            footers[-1].append(line.rstrip())
        else:
            note = False
    if not footers:
        return title
    return "\n".join([title, "", *("\n".join(footer) for footer in footers)])


def as_written(message: str, body: str) -> str:
    """The message with the lines of the description as its author wrote them: GitHub
    breaks them at 72 columns for the squash commit, so that a footer goes on below its
    first line, and a word such as BREAKING CHANGE: in the middle of a sentence can come
    to the start of a line. A message whose footers are others than those of the
    description, as after an edit at the merge, stays as it is."""
    title, _, rest = message.partition("\n")
    lines = [line.strip() for line in rest.split("\n") if line.strip()]
    rows = [row.strip() for row in body.split("\n")]
    known = all(
        any(line in row for row in rows) for line in lines if FOOTER.fullmatch(line)
    )
    kept = all(
        any(row.startswith(line) for line in lines)
        for row in rows
        if FOOTER.fullmatch(row)
    )
    return f"{title}\n\n{body}" if known and kept else message


def with_override(body: str, text: str) -> str:
    """The description of the pull request with the override at its end. release-please
    takes what follows the first marker, so the override comes first where the text of
    the description names the marker itself."""
    block = f"<!-- {START}\n{text}\n{END} -->"
    # One of an earlier run that no longer comes first makes room.
    body = body.replace(block, "").strip() if block in body else body
    if START in body:
        return f"{block}\n\n{body.rstrip()}"
    return f"{body.rstrip()}\n\n{block}" if body.strip() else block


def since_last_release(api: Api, repo: str, branch: str) -> Iterator[Json]:
    """The commits of the branch since the latest release, oldest first; the latest
    commits of the branch, before the first release."""
    latest = api.get(f"repos/{repo}/releases/latest")
    if isinstance(latest, dict):
        span = urllib.parse.quote(f"{latest['tag_name']}...{branch}", safe=".")
        read = 0
        page = 0
        while True:
            page += 1
            compared = api.get(
                f"repos/{repo}/compare/{span}?per_page={PAGE}&page={page}"
            )
            if not isinstance(compared, dict):
                break
            yield from compared["commits"]
            read += len(compared["commits"])
            if not compared["commits"] or read >= compared["total_commits"]:
                return
        if read:
            return
    recent = api.get(f"repos/{repo}/commits?sha={branch}&per_page={PAGE}")
    yield from recent if isinstance(recent, list) else []


def pull_of(api: Api, repo: str, sha: str) -> Json:
    """The pull request whose merge made the commit, as release-please finds it, or
    None for a commit pushed without one."""
    pulls = api.get(f"repos/{repo}/commits/{sha}/pulls") or []
    for pull in pulls:
        if pull.get("merge_commit_sha") == sha and pull.get("merged_at"):
            return pull
    return None


def message_of(commit: Json) -> str:
    return str(commit["commit"]["message"]).replace("\r\n", "\n")


def read_of(message: str, body: str) -> str:
    """What release-please reads of a merged pull request, as its preprocessCommitMessage
    takes it: the text behind the first marker of the description, else the message."""
    marked = body.split(START)[1:2]
    return (marked[0].split(END)[0].strip() if marked else "") or message.strip()


def may_differ(commit: Json, message: str, owner: str) -> bool:
    """Whether the description of the pull request of a commit may say something else
    than its title to release-please: by the message, or as someone may have changed it
    since the merge, which is worth a question for each commit but those of the owner
    and of the bots."""
    if START in message or (matters(message) and message.strip() != override(message)):
        return True
    author = commit.get("author") or {}
    return author.get("login") != owner and author.get("type") != "Bot"


def text_for(message: str, pull: Json) -> str:
    """The override that the pull request of a commit needs, or nothing."""
    body = str(pull.get("body") or "").replace("\r\n", "\n")
    if not belongs(pull):
        title = message.split("\n", 1)[0].strip()
        return "" if read_of(message, body) == title else title
    if not matters(message) or message.strip() == override(message):
        return ""
    if override_of(body) is not None:
        return ""
    text = override(as_written(message, body))
    # Only the break of a line made a footer, as in the header of each release pull
    # request, when nothing of the text matters.
    return text if matters(text) else ""


def write_overrides(api: Api, repo: str) -> str:
    """Write the override into each merged pull request since the last release whose
    description says more than release-please should read of it; the summary of the run,
    in Markdown."""
    branch = default_branch(api, repo)
    owner = repo.split("/", 1)[0]
    lines = []
    for commit in since_last_release(api, repo, branch):
        message = message_of(commit)
        if not may_differ(commit, message, owner):
            continue
        pull = pull_of(api, repo, commit["sha"])
        text = text_for(message, pull) if pull is not None else ""
        if pull is None or not text:
            continue
        body = pull.get("body") or ""
        try:
            api.patch(
                f"repos/{repo}/pulls/{pull['number']}",
                {"body": with_override(body, text)},
            )
        except GitHubError as error:
            # One refused edit, such as of a description near GitHub's limit, leaves
            # that commit as it was and lets release-please still run.
            print(
                f"::warning::The release bot couldn't write the override of"
                f" #{pull['number']}: {escape_data(str(error))}",
                file=sys.stderr,
            )
            lines.append(
                f"- #{pull['number']}: GitHub refused the edit: {code(str(error))}"
            )
            continue
        title = text.split("\n", 1)[0].replace("`", "'")
        lines.append(f"- #{pull['number']}: release-please reads `{title}`")
    if not lines:
        return "No merged pull request since the last release needs an override.\n"
    return (
        "release-please reads the title of these pull requests instead of their"
        " description, which its parser might not take:\n\n" + "\n".join(lines) + "\n"
    )


# ---------------------------------------------------------------- the version


def version_at(api: Api, repo: str, ref: str) -> str:
    """The version in the manifest of release-please at a commit, or nothing."""
    data = api.get(f"repos/{repo}/contents/{MANIFEST.as_posix()}?ref={ref}") or {}
    try:
        versions = json.loads(base64.b64decode(str(data.get("content") or "")))
    except (binascii.Error, ValueError):
        return ""
    return str(versions.get(".") or "") if isinstance(versions, dict) else ""


def follows(version: str, last: str) -> bool:
    """Whether a version comes after the last one by a patch, a minor or a major step,
    or is the release, or the next prerelease, of a prerelease."""
    new, old = NUMBERS.fullmatch(version), NUMBERS.fullmatch(last)
    if new is None or old is None:
        return False
    numbers = (int(new[1]), int(new[2]), int(new[3]))
    before = (int(old[1]), int(old[2]), int(old[3]))
    if old[4] and numbers == before:
        return True
    return not new[4] and numbers in {bump(before, level) for level in LEVELS}


def was_set(api: Api, repo: str, version: str) -> bool:
    """Whether someone who belongs to the repository set the version with a line
    Release-As since the last release, in the description of a pull request or in a
    commit without one."""
    for commit in since_last_release(api, repo, default_branch(api, repo)):
        message = message_of(commit)
        pull = pull_of(api, repo, commit["sha"])
        if pull is not None and not belongs(pull):
            continue
        body = str((pull or {}).get("body") or "").replace("\r\n", "\n")
        if any(
            line[1] == version for line in RELEASE_AS.finditer(read_of(message, body))
        ):
            return True
    return False


def unexpected_version(api: Api, repo: str, root: Path) -> tuple[Json, str]:
    """The open release pull request whose version neither follows from the last one,
    the manifest of the checkout at root, nor was set by someone who belongs to the
    repository or by the config of release-please, and why; no text when all is well."""
    for pull in paged(api, f"repos/{repo}/pulls?state=open"):
        head = pull.get("head") or {}
        if (head.get("repo") or {}).get("full_name") != repo:
            continue
        if not str(head.get("ref") or "").startswith(RELEASE_BRANCH):
            continue
        version = version_at(api, repo, str(head["sha"])).removeprefix("v")
        versions = json.loads((root / MANIFEST).read_text(encoding="utf-8"))
        # A project before its first release has none yet, and its config names one.
        last = str(versions.get(".") or "0.0.0")
        config = json.loads((root / CONFIG).read_text(encoding="utf-8"))
        package = {**config, **config.get("packages", {}).get(".", {})}
        own = {package.get("release-as")}
        if last == "0.0.0":
            own.add(package.get("initial-version"))
        if (
            follows(version, last)
            or (version and version in own)
            or (version and was_set(api, repo, version))
        ):
            continue
        return pull, (
            f"The release pull request #{pull['number']} has the version "
            f"{version or 'none'}, which is no patch, minor or major step after {last}, "
            "and nobody who belongs to the repository set it with a line Release-As. "
            "The bot turned its auto-merge off and publishes nothing: look at the "
            "descriptions of the pull requests merged since the last release."
        )
    return None, ""
