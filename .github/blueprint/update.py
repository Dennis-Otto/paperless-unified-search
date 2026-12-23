"""The pull request of the blueprint bot.

After `copier update` and `git add --all`, it commits what the update staged as the
release app, through GitHub's API, so that GitHub signs the commit, and keeps one pull
request for it open on the branch blueprint/update. A newer release moves that branch
on to a new commit on main, so the pull request stays the same one; a branch with
commits of anyone else stays as it is. Its description shows the notes of every
release that the update brings, the releases it skipped too, the files it changes and
what to do about a conflict and about a change of the repository that the update
drops.
"""

from __future__ import annotations

import base64
import itertools
import re
import shlex
import subprocess
import urllib.parse
from collections.abc import Iterator, Sequence
from dataclasses import dataclass
from pathlib import Path

from blueprint import github
from blueprint.changelog import PULL_REQUESTS
from blueprint.github import Api, GitHubError, Json

BRANCH = "blueprint/update"
# The blueprint on GitHub, unless the answers name a fork of it.
SOURCE = "Dennis-Otto/repo-blueprint"
ANSWERS = ".copier-answers.yml"
# The label of the branch bot for a pull request that conflicts with main, which a
# person merges unless the bot that made it builds it anew.
LABEL = "merge-conflict"
# The first line of the one comment on a pull request that the bot leaves alone.
NOTICE = "<!-- blueprint-bot: newer release -->"
# The first line of the description of a pull request whose auto-merge the bot means
# to turn on and hasn't yet: a later run tells it from one whose auto-merge somebody
# turned off, and tries again.
PENDING = "<!-- blueprint-bot: auto-merge to turn on -->"
# The seconds that the bot waits before it asks for auto-merge again: GitHub refuses
# it for a moment after a pull request opens or its branch moves.
MERGE_WAITS = (5, 15)
# The lines that start and end a conflict of `copier update --conflict inline`.
MARKERS = re.compile(rb"^(?:<{7}|>{7}) ", re.MULTILINE)
# The three lines of such a conflict, as `git merge-file` writes them for Copier: the
# lines of this repository come first, those of the blueprint after the divider.
OURS = b"<<<<<<< before updating"
DIVIDER = b"======="
THEIRS = b">>>>>>> after updating"
# An action pinned to a commit, with its version in a comment, as the blueprint and
# Renovate write it: `uses: owner/repo/path@<sha> # v1.2.3`.
ACTION_PIN = re.compile(
    r"(?P<head>.*\buses: (?P<name>[^\s@]+)@)(?P<sha>[0-9a-f]{40})"
    r"(?P<mark> # (?P<v>v?))(?P<version>\d+(?:\.\d+)*)(?P<tail>\s*)"
)
# An image pinned to its digest, with its version as its tag, or such a version alone
# behind a key: `name:v1.2.3@sha256:<digest>`, `renovate-version: 45.47.0@sha256:…`. A
# tag with more around its version, such as ubuntu-24.04, names no version here.
IMAGE_PIN = re.compile(
    r"(?P<head>.*[: ])(?P<version>v?\d+(?:\.\d+)*)(?P<suffix>-[0-9A-Za-z.]+)?"
    r"@sha256:(?P<sha>[0-9a-f]{64})(?P<tail>.*)"
)
# The modes of git: no file, a file, an executable file.
ABSENT = "000000"
REGULAR = "100644"
EXECUTABLE = "100755"
# GitHub gives up on a tree whose files come inline when they are too much to take in
# time, and answers 422 "request timed out" (#931): the bot makes the tree of an update
# in steps, each on the tree of the step before, with up to this many bytes of files,
# and a larger file goes as a blob of its own.
TREE_BYTES = 100_000
# The seconds that the bot waits before it asks again for a tree that GitHub timed out.
TREE_WAITS = (10, 30)
TIMED_OUT = "timed out"
# Items per page of a list of GitHub.
PAGE = 100
# GitHub takes up to 65536 characters for the description of a pull request; the notes
# of the releases make way for the rest, and a description longer still is cut.
BODY_LIMIT = 65536
BODY_LENGTH = 60000
CUT = "\n\n…\n"
# The files that the description lists at most; the tab *Files changed* has them all.
FILES = 200
# A version as a release tag names it, v1.2.0 or 1.2.0, and a prerelease of one.
VERSION = re.compile(r"v?(\d+)\.(\d+)\.(\d+)(-[0-9A-Za-z.-]+)?")
# A version as git describe names a commit past a release: v1.2.0-3-gabc1234.
DESCRIBED = re.compile(r"-\d+-g([0-9a-f]+)$")
CREATE_COMMIT = (
    "mutation($input: CreateCommitOnBranchInput!) "
    "{ createCommitOnBranch(input: $input) { commit { oid } } }"
)


def git(root: Path, *arguments: str) -> bytes:
    result = subprocess.run(
        ["git", *arguments], cwd=root, capture_output=True, check=False
    )
    if result.returncode != 0:
        message = result.stderr.decode(errors="replace").strip()
        raise OSError(f"git {arguments[0]}: {message}")
    return result.stdout


def blob(root: Path, sha: str) -> bytes:
    return git(root, "cat-file", "blob", sha)


def answered_release(text: str) -> str:
    """The release of the blueprint that a .copier-answers.yml names."""
    match = re.search(r"^_commit: *(\S+)", text, re.MULTILINE)
    return match.group(1) if match else ""


def answered_source(text: str) -> str:
    """The repository on GitHub of the blueprint that a .copier-answers.yml updates
    from, as owner/name, such as a fork, or "" for a blueprint elsewhere."""
    match = re.search(r"^_src_path: *(\S+)", text, re.MULTILINE)
    path = match.group(1) if match else ""
    for prefix in ("gh:", "https://github.com/", "git@github.com:"):
        path = path.removeprefix(prefix)
    path = path.removesuffix(".git")
    return path if re.fullmatch(r"[A-Za-z0-9_.-]+/[A-Za-z0-9_.-]+", path) else ""


@dataclass(frozen=True)
class Change:
    """A file that the update staged, with its mode in HEAD and in the index: a new
    file has the mode 000000 before, and a deleted one after. Original is its blob in
    HEAD, and binary says that Git diffs it as binary, not line by line."""

    path: str
    before: str
    mode: str
    blob: str
    original: str = ""
    binary: bool = False

    @property
    def deleted(self) -> bool:
        return self.mode == ABSENT


def binary_paths(root: Path) -> set[str]:
    """The staged files that Git diffs as binary, by its own rules and those of the
    repository's .gitattributes: --numstat counts their lines as -."""
    output = git(
        root, "diff-index", "--cached", "--no-renames", "--numstat", "-z", "HEAD"
    )
    entries = (entry.split("\t", 2) for entry in output.decode().split("\0")[:-1])
    return {path for added, deleted, path in entries if added == deleted == "-"}


def staged_changes(root: Path) -> list[Change]:
    """Every file whose index differs from HEAD."""
    output = git(root, "diff-index", "--cached", "--no-renames", "-z", "HEAD")
    fields = output.decode().split("\0")[:-1]
    binary = binary_paths(root)
    changes = []
    for meta, path in zip(fields[0::2], fields[1::2], strict=True):
        before, mode, original, sha, _ = meta.removeprefix(":").split(" ")
        changes.append(Change(path, before, mode, sha, original, path in binary))
    return changes


def rendered_alike(root: Path, change: Change, rendered: Path) -> bool:
    """Whether the file in HEAD is the one that the blueprint rendered before, in the
    folder rendered: the blob that `git add` makes of the rendered file, with the
    filters of the repository for its path, is the one in HEAD."""
    copy = rendered / change.path
    if not copy.is_file():
        return False
    sha = git(root, "hash-object", f"--path={change.path}", "--", str(copy))
    return sha.decode().strip() == change.original


def dropped_changes(
    root: Path, changes: Sequence[Change], rendered: Path | None
) -> tuple[str, ...]:
    """The files of the blueprint that the update deletes, or replaces as binary,
    which this repository had changed. `copier update` merges a change of the
    repository line by line into a text file that the release keeps; every other file
    it takes from the release as it is, without a marker. A renamed file is a deleted
    one under its old name. Without the rendering of the version before, the bot can't
    tell a changed file from one as the blueprint made it, so every such file counts."""
    return tuple(
        change.path
        for change in changes
        if change.before != ABSENT
        and (change.deleted or change.binary)
        and (rendered is None or not rendered_alike(root, change, rendered))
    )


@dataclass(frozen=True)
class Pin:
    """A conflict whose two sides pin the same action or image at different versions,
    such as after this repository's own Renovate moved past the blueprint: the update
    keeps the higher one, which the checks of its pull request check as any change."""

    path: str
    name: str
    # The version that this repository had, and the one that the blueprint brings, as
    # each side writes it.
    ours: str
    theirs: str
    # Whether the version of this repository is the higher one.
    ours_kept: bool

    @property
    def kept(self) -> str:
        return self.ours if self.ours_kept else self.theirs

    def describe(self) -> str:
        return (
            f"`{self.path}`: `{self.name}` {self.ours} (repository) vs {self.theirs}"
            f" (blueprint) -> kept {self.kept}"
        )


def pin_of(line: str) -> tuple[str, str, str, tuple[int, ...]] | None:
    """What a line pins: the line without its version and its commit or digest, which
    names the same thing at the same place, the name of the thing, the version as the
    line writes it and its order; None for any other line."""
    if match := ACTION_PIN.fullmatch(line):
        return (
            f"{match['head']}{match['mark']}{match['tail']}",
            match["name"],
            f"{match['v']}{match['version']}",
            version_order(match["version"]),
        )
    if match := IMAGE_PIN.fullmatch(line):
        suffix = match["suffix"] or ""
        head = match["head"]
        return (
            f"{head}\0{suffix}\0{match['tail']}",
            re.split(r"[\s\"'=]", head.rstrip().rstrip(":"))[-1],
            f"{match['version']}{suffix}",
            version_order(match["version"]),
        )
    return None


def version_order(version: str) -> tuple[int, ...]:
    """The order of a version, part by part as numbers, so that 4.39.10 comes after
    4.39.9; the zeros at its end count as left out, so that v4 is v4.0.0."""
    parts = [int(part) for part in version.removeprefix("v").split(".")]
    while len(parts) > 1 and parts[-1] == 0:
        parts.pop()
    return tuple(parts)


def higher_pin(path: str, ours: bytes, theirs: bytes) -> Pin | None:
    """The pin of two lines of a conflict, one of each side, when both pin the same
    thing at the same place and their versions differ; None for any other lines, such
    as two commits of the same version."""
    try:
        mine, other = ours.decode("utf-8"), theirs.decode("utf-8")
    except UnicodeDecodeError:
        return None
    first, second = pin_of(mine.rstrip("\r\n")), pin_of(other.rstrip("\r\n"))
    if first is None or second is None or first[:2] != second[:2]:
        return None
    if first[3] == second[3]:
        return None
    return Pin(path, first[1], first[2], second[2], first[3] > second[3])


def settled_hunk(
    path: str, ours: Sequence[bytes], theirs: Sequence[bytes]
) -> tuple[list[bytes], list[Pin]] | None:
    """The lines of a conflict whose two sides differ only in the versions of pins,
    each pin at its higher version, and those pins; None for any other conflict. Git
    joins two conflicts fewer than three lines apart into one, such as the pins of
    Harden-Runner and of the checkout at the start of a job, with the lines between
    them on both sides."""
    if len(ours) != len(theirs):
        return None
    lines: list[bytes] = []
    pins: list[Pin] = []
    for mine, other in zip(ours, theirs, strict=True):
        if mine == other:
            lines.append(mine)
            continue
        pin = higher_pin(path, mine, other)
        if pin is None:
            return None
        lines.append(mine if pin.ours_kept else other)
        pins.append(pin)
    return (lines, pins) if pins else None


def conflict_at(bare: Sequence[bytes], index: int) -> tuple[int, int] | None:
    """The divider and the end of the conflict that starts at the line index: the
    next two marker lines after its start; None where none starts there."""
    if bare[index] != OURS:
        return None
    following = (
        (at, bare[at])
        for at in range(index + 1, len(bare))
        if bare[at] in (OURS, DIVIDER, THEIRS)
    )
    (divider, first), (end, second) = itertools.islice(
        itertools.chain(following, [(0, b""), (0, b"")]), 2
    )
    return (divider, end) if (first, second) == (DIVIDER, THEIRS) else None


def settle_pins(path: str, content: bytes) -> tuple[bytes, list[Pin]]:
    """The file with each conflict of pins resolved to their higher versions, and
    those pins; every other conflict stays as it is."""
    lines = content.splitlines(keepends=True)
    bare = [line.rstrip(b"\r\n") for line in lines]
    settled: list[bytes] = []
    pins: list[Pin] = []
    index = 0
    while index < len(lines):
        conflict = conflict_at(bare, index)
        found = conflict and settled_hunk(
            path,
            lines[index + 1 : conflict[0]],
            lines[conflict[0] + 1 : conflict[1]],
        )
        if not conflict or not found:
            settled.append(lines[index])
            index += 1
            continue
        settled += found[0]
        pins += found[1]
        index = conflict[1] + 1
    return b"".join(settled), pins


def leave_deleted(root: Path, rendered: Path | None) -> tuple[str, ...]:
    """Take the files out of the update that this repository deleted: a new file for
    main that the blueprint had rendered for the version before too. `copier update`
    leaves a deleted file of the blueprint away, but writes one of _skip_if_exists,
    such as a file of the sample code, anew whenever it is missing. Without the
    rendering of the version before, the bot can't tell such a file from a new one."""
    if rendered is None:
        return ()
    deleted = tuple(
        change.path
        for change in staged_changes(root)
        if change.before == ABSENT and (rendered / change.path).is_file()
    )
    for path in deleted:
        git(root, "rm", "--quiet", "--force", "--", f":(literal){path}")
    return deleted


def resolve_pins(root: Path) -> tuple[Pin, ...]:
    """Resolve the conflicts of pins in each text file that `copier update` staged in
    the checkout at root, in the file and in the index: the update then waits for a
    person only for the conflicts that are left."""
    pins: list[Pin] = []
    for change in staged_changes(root):
        if change.deleted or change.binary:
            continue
        content = blob(root, change.blob)
        if not MARKERS.search(content):
            continue
        settled, found = settle_pins(change.path, content)
        if found:
            (root / change.path).write_bytes(settled)
            git(root, "add", "--", change.path)
            pins += found
    return tuple(pins)


@dataclass(frozen=True)
class Update:
    """What `copier update` staged in the checkout of main."""

    source: str
    base: str
    base_tree: str
    tree: str
    before: str
    after: str
    changes: tuple[Change, ...]
    # The files with conflict markers, among those the update touched: others may
    # hold such lines on purpose.
    conflicts: tuple[str, ...]
    # The files that the update deletes or replaces, which this repository had
    # changed: no marker shows that the change is gone.
    dropped: tuple[str, ...] = ()
    # The conflicts of pins that resolve_pins resolved to the higher version.
    pins: tuple[Pin, ...] = ()
    # The files that this repository deleted, which leave_deleted took out.
    deleted: tuple[str, ...] = ()

    @classmethod
    def read(
        cls,
        root: Path,
        source: str = SOURCE,
        rendered: Path | None = None,
        pins: tuple[Pin, ...] = (),
        deleted: tuple[str, ...] = (),
    ) -> Update:
        """What is staged in the checkout at root; rendered is a folder with what the
        blueprint rendered for the version before, with the answers of the repository,
        pins the conflicts of pins that the bot resolved there, and deleted the files
        that it took out of the update."""
        changes = staged_changes(root)
        return cls(
            source=source,
            base=git(root, "rev-parse", "HEAD").decode().strip(),
            base_tree=git(root, "rev-parse", "HEAD^{tree}").decode().strip(),
            tree=git(root, "write-tree").decode().strip(),
            before=answered_release(git(root, "show", f"HEAD:{ANSWERS}").decode()),
            after=answered_release(git(root, "show", f":{ANSWERS}").decode()),
            changes=tuple(changes),
            conflicts=tuple(
                change.path
                for change in changes
                if not change.deleted and MARKERS.search(blob(root, change.blob))
            ),
            dropped=dropped_changes(root, changes, rendered),
            pins=pins,
            deleted=deleted,
        )

    @property
    def waits(self) -> bool:
        """Whether the update waits for a person: for a conflict, or for a change of
        this repository that it drops."""
        return bool(self.conflicts or self.dropped)

    @property
    def title(self) -> str:
        return f"chore: update to the blueprint {self.after}"

    @property
    def release(self) -> str:
        return f"https://github.com/{self.source}/releases/tag/{self.after}"

    @property
    def summary(self) -> str:
        return f"The changes of the blueprint from {self.before} to {self.after}: {self.release}"


# --------------------------------------------------------------------------- GitHub


def post(api: Api, path: str, body: Json) -> dict[str, Json]:
    response = api.request("POST", path, body, missing_ok=True)
    if response.status == 404 or not isinstance(response.data, dict):
        raise GitHubError(response.status, f"no answer to POST {path}")
    return response.data


def graphql(api: Api, query: str, variables: Json) -> Json:
    """A GraphQL request whose variables are too large for the command line."""
    data = post(api, "graphql", {"query": query, "variables": variables})
    if data.get("errors") or not isinstance(data.get("data"), dict):
        raise GitHubError(0, f"GraphQL answered {data.get('errors') or data}")
    return data["data"]


def gh(api: Api, *arguments: str) -> None:
    result = api.runner(arguments, None)
    if result.returncode != 0:
        raise GitHubError(0, (result.stderr or result.stdout).strip())


def pages(api: Api, path: str) -> Iterator[Json]:
    page = 1
    while True:
        items = api.get(f"{path}?per_page={PAGE}&page={page}") or []
        yield from items
        if len(items) < PAGE:
            return
        page += 1


def open_pull(api: Api, repo: str) -> Json | None:
    owner = repo.split("/", 1)[0]
    pulls = api.get(f"repos/{repo}/pulls?state=open&head={owner}:{BRANCH}") or []
    return pulls[0] if pulls else None


def branch_head(api: Api, repo: str) -> str | None:
    ref = api.get(f"repos/{repo}/git/ref/heads/{BRANCH}")
    return str(ref["object"]["sha"]) if ref else None


def clean_merge(root: Path, commit: Json) -> bool:
    """A merge that only brings main into the branch, as the button *Update branch*
    of a pull request makes one: its tree is the one that Git merges by itself. A merge
    with a resolution or a change of its own, or one that the checkout doesn't have
    yet, is a maintainer's."""
    parents = [str(parent["sha"]) for parent in commit.get("parents") or []]
    if len(parents) != 2:
        return False
    try:
        merged = git(root, "merge-tree", "--write-tree", *parents).split()[0]
        made = git(root, "rev-parse", f"{commit['sha']}^{{tree}}").strip()
    except OSError:
        return False
    return merged == made


def strangers(api: Api, repo: str, root: Path, pull: Json, app: str) -> list[Json]:
    """The commits of the pull request that the release app didn't make: those of a
    maintainer, which the bot never overwrites. The merges of the branch bot are the
    app's, and a merge of main that changes nothing else holds nothing to keep: the
    bot makes the update on the newest main anyway."""
    commits = pages(api, f"repos/{repo}/pulls/{pull['number']}/commits")
    return [
        commit
        for commit in commits
        if (commit.get("author") or {}).get("login") != app
        and not clean_merge(root, commit)
    ]


def changed_paths(root: Path, before: str, after: str) -> set[str]:
    """The files that differ between two commits or trees."""
    output = git(
        root, "diff-tree", "-r", "-z", "--name-only", "--no-renames", before, after
    )
    return set(output.decode().split("\0")[:-1])


def fixed_since(api: Api, repo: str, root: Path, pull: Json, update: Update) -> bool:
    """Whether the head of the pull request is this update with nothing but commits of
    the other bots on top, such as a fix of the fix bot or a picture of the diagram
    bot: the head differs from the update only in files that these commits changed. A
    new commit of the update would drop them, and the checks would fail and the bots
    commit once more. A commit that the checkout lacks says nothing, so the update is
    made anew."""
    commits = list(pages(api, f"repos/{repo}/pulls/{pull['number']}/commits"))
    titles = [str(item["commit"]["message"]).partition("\n")[0] for item in commits]
    if titles[:1] != [update.title]:
        return False
    fixed: set[str] = set()
    try:
        for commit in commits[1:]:
            parents = [str(parent["sha"]) for parent in commit["parents"]]
            # A merge of the branch bot only brings main into the branch.
            if len(parents) == 1:
                fixed |= changed_paths(root, parents[0], str(commit["sha"]))
        head = str(pull["head"]["sha"])
        return changed_paths(root, head, update.tree) <= fixed
    except OSError:
        return False


def head_tree(api: Api, repo: str, pull: Json) -> str:
    commit = api.get(f"repos/{repo}/git/commits/{pull['head']['sha']}") or {}
    return str(commit.get("tree", {}).get("sha", ""))


# --------------------------------------------------------------------------- the commit


def text_of(content: bytes) -> str | None:
    """The content as text for a tree, or None when it goes as a blob of its own: one
    that isn't text, or is too large for a step of the tree."""
    if len(content) > TREE_BYTES:
        return None
    try:
        return content.decode("utf-8")
    except UnicodeDecodeError:
        return None


def tree_steps(api: Api, repo: str, root: Path, update: Update) -> list[list[Json]]:
    """The entries of the tree of the update, in steps of up to TREE_BYTES of files
    each; a file that goes as a blob of its own adds nothing to a step."""
    steps: list[list[Json]] = [[]]
    size = 0
    for change in update.changes:
        entry: dict[str, Json] = {"path": change.path, "type": "blob"}
        length = 0
        if change.deleted:
            entry |= {"mode": change.before, "sha": None}
        else:
            entry["mode"] = change.mode
            content = blob(root, change.blob)
            text = text_of(content)
            if text is None:
                encoded = base64.b64encode(content).decode()
                created = post(
                    api,
                    f"repos/{repo}/git/blobs",
                    {"content": encoded, "encoding": "base64"},
                )
                entry["sha"] = created["sha"]
            else:
                entry["content"] = text
                length = len(content)
        if steps[-1] and size + length > TREE_BYTES:
            steps.append([])
            size = 0
        steps[-1].append(entry)
        size += length
    return steps


def make_tree(api: Api, repo: str, base: str, entries: list[Json]) -> str:
    """The tree of the entries on the tree base. One that GitHub timed out is asked
    again after a wait: the same entries make the same tree, so asking twice does no
    harm, and GitHub took the second try both times that the first one timed out."""
    body: Json = {"base_tree": base, "tree": entries}
    for wait in TREE_WAITS:
        try:
            return str(post(api, f"repos/{repo}/git/trees", body)["sha"])
        except GitHubError as error:
            if error.status != 422 or TIMED_OUT not in error.message:
                raise
            print(
                "::warning::GitHub timed out on a tree of the update; the bot asks"
                f" again in {wait} seconds."
            )
            github.sleep(wait)
    return str(post(api, f"repos/{repo}/git/trees", body)["sha"])


def commit_with_modes(api: Api, repo: str, root: Path, update: Update) -> str | None:
    """The commit of the update through the Git Data API, which carries the mode of
    every file; GitHub signs it, as it does every commit of an app without an author
    of its own. None when GitHub didn't sign it, or its tree isn't that of the index."""
    tree = update.base_tree
    for entries in tree_steps(api, repo, root, update):
        tree = make_tree(api, repo, tree, entries)
    if tree != update.tree:
        print(
            f"::warning::GitHub made the tree {tree} of the update, not the {update.tree}"
            " of the checkout; the bot commits it without the modes of the files."
        )
        return None
    message = f"{update.title}\n\n{update.summary}"
    commit = post(
        api,
        f"repos/{repo}/git/commits",
        {"message": message, "tree": tree, "parents": [update.base]},
    )
    if not (commit.get("verification") or {}).get("verified"):
        print(
            "::warning::GitHub didn't sign the commit of the Git Data API; the bot"
            " commits the update without the modes of the files."
        )
        return None
    return str(commit["sha"])


def commit_on_scratch_branch(
    api: Api, repo: str, root: Path, update: Update, scratch: str
) -> str:
    """The commit of the update with createCommitOnBranch, which GitHub signs, but
    which keeps the mode of a changed file and gives a new one 100644. It needs a
    branch, so it gets one at main, which goes again right after."""
    additions = [
        {
            "path": change.path,
            "contents": base64.b64encode(blob(root, change.blob)).decode(),
        }
        for change in update.changes
        if not change.deleted
    ]
    deletions = [{"path": change.path} for change in update.changes if change.deleted]
    post(
        api,
        f"repos/{repo}/git/refs",
        {"ref": f"refs/heads/{scratch}", "sha": update.base},
    )
    try:
        data = graphql(
            api,
            CREATE_COMMIT,
            {
                "input": {
                    "branch": {"repositoryNameWithOwner": repo, "branchName": scratch},
                    "expectedHeadOid": update.base,
                    "message": {"headline": update.title, "body": update.summary},
                    "fileChanges": {"additions": additions, "deletions": deletions},
                }
            },
        )
    finally:
        api.delete(f"repos/{repo}/git/refs/heads/{scratch}")
    return str(data["createCommitOnBranch"]["commit"]["oid"])


def lost_modes(changes: Sequence[Change]) -> list[Change]:
    """The files whose mode createCommitOnBranch doesn't give them."""
    return [
        change
        for change in changes
        if not change.deleted
        and change.mode != (REGULAR if change.before == ABSENT else change.before)
    ]


def mode_command(change: Change) -> str:
    path = shlex.quote(change.path)
    if change.mode == EXECUTABLE:
        return f"git update-index --chmod=+x -- {path}"
    if change.mode == REGULAR:
        return f"git update-index --chmod=-x -- {path}"
    return f"# {path} needs the mode {change.mode}"


def make_commit(
    api: Api, repo: str, root: Path, update: Update, run_id: str
) -> tuple[str, list[Change]]:
    """The commit of the update on main, and the files whose mode it lacks. When the
    Git Data API fails, createCommitOnBranch makes it, as when the tree or the
    signature is wrong: a tree or a commit that the failed try made leaves nothing
    behind, since no branch points at it."""
    try:
        commit = commit_with_modes(api, repo, root, update)
    except GitHubError as error:
        print(
            f"::warning::The Git Data API failed on the commit of the update ({error});"
            " the bot commits it without the modes of the files."
        )
        commit = None
    if commit is not None:
        return commit, []
    scratch = f"{BRANCH}-{run_id}"
    commit = commit_on_scratch_branch(api, repo, root, update, scratch)
    return commit, lost_modes(update.changes)


class Outdated(Exception):
    """Main or the pull request changed while the bot worked, so that its commit,
    made on the main before, no longer fits: a new run makes it again."""


def check_main(api: Api, repo: str, update: Update) -> None:
    """Main still has the release that the update started from: an update merged
    meanwhile, such as the one of the open pull request, would conflict with the
    commit, which brings the same changes on the main before it."""
    answers = api.get(f"repos/{repo}/contents/{ANSWERS}?ref=main") or {}
    now = answered_release(base64.b64decode(answers.get("content", "")).decode())
    if now != update.before:
        raise Outdated(
            f"main moved from the blueprint's {update.before} to {now or 'none'} while"
            f" the bot worked; start it again to bring {update.after}."
        )


def move_branch(api: Api, repo: str, commit: str, exists: bool) -> None:
    """Point blueprint/update at the commit. From the update before, the branch moves
    straight to the new one: a pull request whose branch is main for a moment closes."""
    if exists:
        api.patch(
            f"repos/{repo}/git/refs/heads/{BRANCH}", {"sha": commit, "force": True}
        )
    else:
        post(
            api,
            f"repos/{repo}/git/refs",
            {"ref": f"refs/heads/{BRANCH}", "sha": commit},
        )


# --------------------------------------------------------------------------- the releases


@dataclass(frozen=True)
class Release:
    """A published release of the blueprint, with its notes."""

    tag: str
    url: str
    date: str
    notes: str


def version_key(tag: str) -> tuple[int, int, int, int] | None:
    """The order of a version: a prerelease, such as v1.2.0-beta.1, comes before its
    release. None for a tag that names no version."""
    match = VERSION.fullmatch(tag)
    if match is None:
        return None
    major, minor, patch, prerelease = match.groups()
    return int(major), int(minor), int(patch), 0 if prerelease else 1


def released_tag(described: str) -> str:
    """The release that a version of git describe comes from: v1.2.0 for
    v1.2.0-3-gabc1234, three commits past it."""
    return DESCRIBED.sub("", described)


def compare_ref(described: str) -> str:
    """What GitHub compares for a version of git describe: the commit past a release,
    or the release itself."""
    match = DESCRIBED.search(described)
    return match.group(1) if match else described


def releases_between(api: Api, source: str, before: str, after: str) -> list[Release]:
    """The published releases of the blueprint after the version before, up to and
    with after, the newest first: an update may skip releases, whose notes count as
    much as those of the last one. Only after itself when before names no version;
    drafts and prereleases are no update."""
    high = version_key(after)
    if high is None:
        return []
    low = version_key(released_tag(before))
    found: list[tuple[tuple[int, int, int, int], Release]] = []
    for item in pages(api, f"repos/{source}/releases"):
        tag = str(item.get("tag_name") or "")
        key = version_key(tag)
        published = not (item.get("draft") or item.get("prerelease"))
        if key and key <= high and (key > low if low else key == high) and published:
            url = f"https://github.com/{source}/releases/tag/{tag}"
            release = Release(
                tag=tag,
                url=str(item.get("html_url") or url),
                date=str(item.get("published_at") or "")[:10],
                notes=str(item.get("body") or ""),
            )
            found.append((key, release))
        # GitHub lists the newest release first, so every one after this is older.
        if low and tag == released_tag(before):
            break
    found.sort(key=lambda pair: pair[0], reverse=True)
    return [release for _, release in found]


# A line that opens or closes a block of code, the inline code of a line, a heading,
# and the heading of a version that release-please writes above its notes.
FENCE = re.compile(r" {0,3}(?P<fence>`{3,}(?=[^`]*$)|~{3,})(?P<rest>.*)")
INLINE_CODE = re.compile(r"(`+).+?\1")
HEADING = re.compile(r" {0,3}(#{1,5}) ")
VERSION_HEADING = re.compile(r" {0,3}#{1,3} \[?v?\d+\.\d+\.\d+")
# A reference such as #183 means an issue of the blueprint, but would name one of this
# repository here; a mention would notify someone of every update of every repository.
REFERENCE = re.compile(r"(?<![\w/&#\[])#(\d+)(?![\w-])")
MENTION = re.compile(r"(?<![\w/@])@(?=[A-Za-z0-9])")
# The words at which GitHub starts no workflow for the push of a commit that holds them,
# also as code. The description of an update becomes the message of its commit on main.
STARTS_NO_RUN = re.compile(
    r"\[(skip ci|ci skip|no ci|skip actions|actions skip)\]", re.IGNORECASE
)


def foreign(text: str, source: str) -> str:
    """Text of the blueprint as it reads in another repository: #183 as
    OWNER/NAME#183, and a mention as a name that notifies nobody."""
    text = REFERENCE.sub(lambda match: f"{source}#{match.group(1)}", text)
    return MENTION.sub("@&#8203;", text)


def outside_code(line: str, source: str) -> str:
    """The line with the references and mentions of all of it but its inline code
    made foreign; code shows them as they are."""
    parts = []
    start = 0
    for match in INLINE_CODE.finditer(line):
        parts += [foreign(line[start : match.start()], source), match.group(0)]
        start = match.end()
    return "".join([*parts, foreign(line[start:], source)])


def curated(notes: str, source: str) -> str:
    """The part of the notes of a release that people wrote, for the description: not
    the list of every pull request after it, nor the heading of the version, which the
    summary shows, and each heading a level below those of the description. Notes of
    release-please alone stay whole, and no word of them keeps the workflows of a
    repository from starting for the merge."""
    text = STARTS_NO_RUN.sub(r"\1", notes.replace("\r\n", "\n"))
    written, cut, _ = text.partition(f"\n{PULL_REQUESTS}")
    if cut and written.strip():
        text = written
    lines: list[str] = []
    opened = ""
    for line in text.strip("\n").split("\n"):
        fence = FENCE.match(line)
        if fence and not opened:
            opened = fence["fence"]
        elif opened:
            # A block ends at a line of nothing but its own fence, at least as long: a
            # longer one may show a shorter one as code.
            if (
                fence
                and fence["fence"].startswith(opened)
                and not fence["rest"].strip()
            ):
                opened = ""
        else:
            if not lines and VERSION_HEADING.match(line):
                continue
            heading = HEADING.match(line)
            if heading:
                level = heading.start(1)
                line = f"{line[:level]}#{line[level:]}"
            line = outside_code(line, source)
        lines.append(line)
    return "\n".join(lines).strip("\n")


def release_block(release: Release, source: str) -> str:
    """A release that opens to its notes."""
    summary = f"{release.tag} · {release.date}" if release.date else release.tag
    notes = curated(release.notes, source) or "The release has no notes."
    return "\n".join(
        [
            "<details>",
            f"<summary>{summary}</summary>",
            "",
            notes,
            "",
            f"[The release {release.tag}]({release.url})",
            "",
            "</details>",
        ]
    )


TOO_LONG = (
    "These releases have more notes than the description of a pull request holds;"
    " their pages show them:"
)


def releases_section(
    update: Update, releases: Sequence[Release] | None, room: int
) -> list[str]:
    """The notes of every release that the update brings, the newest first, as many
    as fit into room characters; a link to each of the others."""
    heading = ["", "### What the blueprint brings", ""]
    if releases is None:
        return [
            *heading,
            f"GitHub didn't list the releases of {update.source} to the bot, so their"
            f" notes are missing here: [its releases](https://github.com/{update.source}"
            "/releases) show them.",
        ]
    if not releases:
        return []
    if len(releases) == 1:
        lines = [*heading, f"The notes of {releases[0].tag}:"]
    else:
        lines = [
            *heading,
            f"The notes of the {len(releases)} releases since {update.before},"
            " the newest first:",
        ]
    links = [f"- [{release.tag}]({release.url})" for release in releases]
    # The lines so far, and the links with the line above them, should none fit.
    left = room - sum(len(line) + 1 for line in lines) - len(TOO_LONG) - 3
    left -= sum(len(link) + 1 for link in links)
    rest: list[str] = []
    for release, link in zip(releases, links, strict=True):
        block = release_block(release, update.source)
        cost = len(block) + 2 - len(link) - 1
        if cost <= left:
            lines += ["", block]
            left -= cost
        else:
            rest.append(link)
    if rest:
        lines += ["", TOO_LONG, "", *rest]
    return lines


def listed_releases(api: Api, update: Update) -> list[Release] | None:
    """The releases that the update brings, or None when GitHub didn't list them: the
    description links them then, and the update goes on."""
    try:
        return releases_between(api, update.source, update.before, update.after)
    except GitHubError as error:
        print(
            f"::warning::GitHub didn't list the releases of {update.source} ({error});"
            " the description of the pull request links them instead of showing their"
            " notes."
        )
        return None


# --------------------------------------------------------------------------- the pull request


def files_section(changes: Sequence[Change]) -> list[str]:
    """The files that the update changes, closed: the tab *Files changed* shows how."""
    count = len(changes)
    lines = [
        "",
        "### The files it changes",
        "",
        "<details>",
        f"<summary>{count} file{'' if count == 1 else 's'}</summary>",
        "",
    ]
    for change in changes[:FILES]:
        what = " (new)" if change.before == ABSENT else ""
        lines.append(f"- `{change.path}`{' (deleted)' if change.deleted else what}")
    if count > FILES:
        lines.append(f"- and {count - FILES} more, in the tab *Files changed*")
    return [*lines, "", "</details>"]


def merge_note(update: Update, merges: bool, automerge: bool) -> str:
    """What happens to the pull request once its checks pass."""
    if update.waits:
        return "It waits for you to merge it."
    if merges and not automerge:
        return (
            "Its auto-merge is on, so it merges itself once every check passes,"
            " although the repository variable `BLUEPRINT_AUTOMERGE` is `off`; turn"
            " its auto-merge off to review it."
        )
    if merges:
        return (
            "It merges itself once every check passes. To review every update before"
            " it merges, set the repository variable `BLUEPRINT_AUTOMERGE` to `off`."
        )
    if not automerge:
        return (
            "It waits for you to merge it, as the repository variable"
            " `BLUEPRINT_AUTOMERGE` is `off`; delete the variable, and updates merge"
            " themselves once every check passes."
        )
    return "Its auto-merge is off, so it waits for you to merge it."


def describe(
    update: Update,
    modes: Sequence[Change],
    releases: Sequence[Release] | None = (),
    *,
    merges: bool = True,
    automerge: bool = True,
    pending: bool = False,
) -> str:
    """The description of the pull request: what it brings, with the notes of every
    release since the version before, what to do with conflicts and lost modes, the
    files that it changes and whether it merges itself; pending, it starts with the
    mark of the auto-merge that the bot is to turn on."""
    lines = [
        *([PENDING] if pending else []),
        f"Brings the repository from the blueprint's {update.before} to"
        f" [{update.after}]({update.release}) with `copier update`.",
    ]
    if update.before and update.before != update.after:
        compare = (
            f"https://github.com/{update.source}/compare/"
            f"{compare_ref(update.before)}...{update.after}"
        )
        lines += [
            "",
            f"[Every change of the blueprint from {update.before} to {update.after}]"
            f"({compare})",
        ]
    if [change.path for change in update.changes] == [ANSWERS]:
        lines += [
            "",
            "The release changes no other file of this repository; merging records it"
            f" in `{ANSWERS}`, so that the next update starts from it.",
        ]
    if update.conflicts:
        lines += [
            "",
            "### Conflicts",
            "",
            "The update conflicts with changes of this repository in these files, so"
            " auto-merge is off. In each one, keep what the repository needs of the"
            " lines between `<<<<<<< before updating`, which this repository had, and"
            " `>>>>>>> after updating`, which the blueprint brings, delete the three"
            " marker lines, then commit and push to this branch and merge. Tick each"
            " file once it is resolved:",
            "",
            *(f"- [ ] `{path}`" for path in update.conflicts),
        ]
    if update.pins:
        lines += [
            "",
            "### Pins kept at the higher version",
            "",
            "This repository moved these pins as well, such as by its own Renovate, so"
            " the update conflicted only in their versions: the bot kept the higher"
            " version of each, and the checks of this pull request check it like every"
            " other change.",
            "",
            *(f"- {pin.describe()}" for pin in update.pins),
        ]
    if update.dropped:
        deleted = {change.path for change in update.changes if change.deleted}
        lines += [
            "",
            "### Changes of this repository that the update drops",
            "",
            "The release removes or replaces these files, which this repository had"
            " changed. `copier update` merges such a change line by line only into a"
            " text file that the release keeps: these files it takes from the release"
            " as they are, without markers, so auto-merge is off. For each one, bring"
            " what this repository needs of its own version, which `git show"
            " main:<path>` shows, to the file that takes its place, or propose the"
            " change to the blueprint; then commit and push to this branch and merge."
            " Tick each file once its change is safe:",
            "",
            *(
                f"- [ ] `{path}` ({'deleted' if path in deleted else 'replaced'})"
                for path in update.dropped
            ),
        ]
    if modes:
        lines += [
            "",
            "GitHub's API couldn't give these files their mode. Set it in a checkout"
            " of this branch, then commit and push:",
            "",
            "```sh",
            *(mode_command(change) for change in modes),
            "```",
        ]
    tail = [
        *files_section(update.changes),
        "",
        "---",
        "",
        f"{merge_note(update, merges, automerge)} A newer release of the blueprint"
        " moves this pull request on. Once you commit to its branch, the bot leaves it"
        " to you.",
    ]
    room = BODY_LENGTH - len("\n".join([*lines, *tail])) - 1
    notes = releases_section(update, releases, room)
    body = "\n".join([*lines, *notes, *tail]) + "\n"
    if len(body) > BODY_LIMIT:
        body = body[: BODY_LIMIT - len(CUT)] + CUT
    return body


def leave_alone(api: Api, repo: str, pull: Json, update: Update) -> str:
    """Leave a pull request with commits of a maintainer as it is; say once, in one
    comment kept current, that a newer release is out."""
    number = pull["number"]
    answers = api.get(f"repos/{repo}/contents/{ANSWERS}?ref={pull['head']['sha']}")
    encoded = (answers or {}).get("content", "")
    if answered_release(base64.b64decode(encoded).decode()) == update.after:
        return (
            f"#{number} brings {update.after} already, with commits of its own;"
            " the bot leaves it as it is."
        )
    body = (
        f"{NOTICE}\nThe blueprint's [{update.after}]({update.release}) is out. This"
        " pull request has commits of its own, so the blueprint bot leaves its branch"
        " as it is: merge or close it, and the bot brings the rest with its next run,"
        " or at once when you start it under *Actions → Blueprint update*.\n"
    )
    comments = pages(api, f"repos/{repo}/issues/{number}/comments")
    earlier = next(
        (item for item in comments if str(item.get("body", "")).startswith(NOTICE)),
        None,
    )
    if earlier is None:
        api.post(f"repos/{repo}/issues/{number}/comments", {"body": body})
    elif earlier["body"] != body:
        api.patch(f"repos/{repo}/issues/comments/{earlier['id']}", {"body": body})
    return (
        f"#{number} has commits of its own; the bot leaves its branch as it is and"
        f" says that {update.after} is out."
    )


def merges_itself(pull: Json | None, update: Update, automerge: bool) -> bool:
    """Whether the pull request merges itself once its checks pass: never with
    conflicts; with the auto-merge that it has, or that the bot turns on for a new pull
    request, for one that waited for conflicts and for one whose description still
    has the mark of a run that didn't get to turn it on. Whoever else turned it off
    decides."""
    if update.waits:
        return False
    merging = bool(pull and pull.get("auto_merge"))
    labels = {label["name"] for label in (pull or {}).get("labels", [])}
    pending = str((pull or {}).get("body") or "").startswith(PENDING)
    return merging or (automerge and (pull is None or LABEL in labels or pending))


def write_pull(
    api: Api,
    repo: str,
    pull: Json | None,
    update: Update,
    modes: Sequence[Change],
    automerge: bool,
) -> tuple[int, str]:
    """Write the title and the description of the pull request, or open it; the
    answer is its number and its description, which has the mark of the auto-merge
    that the bot is to turn on until settle has."""
    merges = merges_itself(pull, update, automerge)
    body = describe(
        update,
        modes,
        listed_releases(api, update),
        merges=merges,
        automerge=automerge,
        pending=merges and not (pull and pull.get("auto_merge")),
    )
    fields = {"title": update.title, "body": body}
    if pull is not None:
        api.patch(f"repos/{repo}/pulls/{pull['number']}", fields)
        return int(pull["number"]), body
    created = post(
        api, f"repos/{repo}/pulls", {**fields, "head": BRANCH, "base": "main"}
    )
    return int(created["number"]), body


def hold(api: Api, repo: str, pull: Json) -> Json:
    """Turn the auto-merge of the pull request off; the answer is the pull request
    without it."""
    gh(api, "pr", "merge", str(pull["number"]), "--repo", repo, "--disable-auto")
    return {**pull, "auto_merge": None}


def turn_on_auto_merge(api: Api, repo: str, number: int) -> None:
    """Turn auto-merge on, asking again after a wait while GitHub refuses it; the
    last refusal is the error."""
    arguments = ("pr", "merge", str(number), "--repo", repo, "--auto", "--squash")
    for wait in MERGE_WAITS:
        try:
            gh(api, *arguments)
            return
        except GitHubError:
            github.sleep(wait)
    gh(api, *arguments)


def settle(
    api: Api,
    repo: str,
    number: int,
    body: str,
    pull: Json | None,
    update: Update,
    automerge: bool,
) -> None:
    """Conflicts, and changes of the repository that the update drops, turn auto-merge
    off before they label the pull request: no check reads every file, and markers in
    one of them would merge, as would a lost change that no marker shows. Without
    them, the pull request merges itself as merges_itself says, which its description
    says too; once auto-merge is on, the description loses the mark that the bot was
    to turn it on, so that a later run leaves it off when somebody turns it off."""
    merging = bool(pull and pull.get("auto_merge"))
    labels = {label["name"] for label in (pull or {}).get("labels", [])}
    if update.waits:
        if merging:
            hold(api, repo, pull)
        if LABEL not in labels:
            api.post(f"repos/{repo}/issues/{number}/labels", {"labels": [LABEL]})
        return
    if LABEL in labels:
        label = urllib.parse.quote(LABEL, safe="")
        # Someone may have taken it off a moment ago.
        api.delete(f"repos/{repo}/issues/{number}/labels/{label}", missing_ok=True)
    if not merging and merges_itself(pull, update, automerge):
        turn_on_auto_merge(api, repo, number)
        api.patch(
            f"repos/{repo}/pulls/{number}", {"body": body.removeprefix(f"{PENDING}\n")}
        )


def update_pull_request(
    api: Api,
    repo: str,
    root: Path,
    *,
    app: str,
    automerge: bool,
    run_id: str,
    source: str = SOURCE,
    rendered: Path | None = None,
) -> str:
    """Commit what `copier update` staged in the checkout at root and bring its pull
    request to it; the answer says what happened. Rendered is the folder with what the
    blueprint rendered for the version before, which tells the changes of the
    repository that the update drops."""
    deleted = leave_deleted(root, rendered)
    update = Update.read(root, source, rendered, resolve_pins(root), deleted)
    if not update.changes:
        return f"The blueprint's {update.after} changes nothing in this repository."
    pull = open_pull(api, repo)
    modes: list[Change] = []
    if pull is None:
        commit, modes = make_commit(api, repo, root, update, run_id)
        check_main(api, repo, update)
        move_branch(api, repo, commit, branch_head(api, repo) is not None)
        done = "Opened"
    elif strangers(api, repo, root, pull, app):
        return leave_alone(api, repo, pull, update)
    elif head_tree(api, repo, pull) == update.tree or fixed_since(
        api, repo, root, pull, update
    ):
        done = "Kept"
    else:
        number = pull["number"]
        commit, modes = make_commit(api, repo, root, update, run_id)
        # Meanwhile the pull request may have merged or closed, the branch bot may
        # have brought its branch up to date, or a maintainer may have pushed to it.
        check_main(api, repo, update)
        head = branch_head(api, repo)
        state = (api.get(f"repos/{repo}/pulls/{number}") or {}).get("state")
        if head is None or state != "open":
            raise Outdated(
                f"#{number} closed while the bot worked; start it again to bring"
                f" {update.after}."
            )
        if head != pull["head"]["sha"] and strangers(api, repo, root, pull, app):
            return leave_alone(api, repo, pull, update)
        # New changes wait with conflicts or dropped changes of the repository, and
        # with BLUEPRINT_AUTOMERGE set to off, whoever switched auto-merge on for the
        # update before. It goes before the branch moves, so that nothing merges
        # should the bot stop after the move.
        if pull.get("auto_merge") and (update.waits or not automerge):
            pull = hold(api, repo, pull)
        move_branch(api, repo, commit, exists=True)
        done = "Moved on"
    number, body = write_pull(api, repo, pull, update, modes, automerge)
    settle(api, repo, number, body, pull, update, automerge)
    text = f"{done} #{number}: the blueprint's {update.before} to {update.after}"
    if update.conflicts:
        text += f", with conflicts in {len(update.conflicts)} file(s)"
    if update.dropped:
        text += (
            f", dropping changes of this repository in {len(update.dropped)} file(s)"
        )
    if update.waits:
        text += ", auto-merge off"
    return text + "." + pins_note(update.pins) + deleted_note(update.deleted)


def deleted_note(paths: Sequence[str]) -> str:
    """The files that the update left deleted, for the log and the summary of the
    job."""
    if not paths:
        return ""
    return (
        "\nThe update left these files of the project away, which this repository had"
        " deleted:\n" + "\n".join(f"- `{path}`" for path in paths)
    )


def pins_note(pins: Sequence[Pin]) -> str:
    """The pins that the update kept at the higher version, for the log and the
    summary of the job."""
    if not pins:
        return ""
    return (
        "\nThe update kept the higher version of each pin that this repository and the"
        " blueprint had moved apart:\n"
        + "\n".join(f"- {pin.describe()}" for pin in pins)
    )
