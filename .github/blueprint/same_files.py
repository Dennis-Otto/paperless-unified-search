"""Whether a check has to run on the default branch for a commit whose very files it
passed in the pull request (decision 1472).

The default branch takes only a pull request that is up to date with it, so the squashed
commit of a merge has the files of the last commit of the pull request, which the checks
tested minutes before. A push of a merge then repeats the check on the same files. This
proves that it would, from GitHub's own records, and in any doubt the check runs:

- The commit has one parent, the default branch before the merge, and one merged pull
  request, whose merge made it.
- The tree of the commit is that of the head of the pull request, by its hash, and the
  head holds the parent. So what the check tested, the merge of the head into the default
  branch, was the head itself. The pull request never had another base, and no other one
  has the same head, whose checks would have tested another merge.
- The newest run of this workflow for that head ran and passed the check itself. A check
  that was skipped or cancelled hasn't passed. It is no older than a week, as the check
  runs on the default branch once a week anyway, for what no commit changes.
- The last run on the default branch didn't fail. One that did found something that the
  files alone don't show, such as a new rule of a tool, and only a run that passes says
  that it is over.
- The commit changes nothing that a cache of the default branch goes by, such as a lock
  file: only a run of the default branch fills the caches that every pull request reads.

What the run would have kept for others comes along from the run of the pull request, such
as the report of the coverage that the next pull requests compare theirs with. Where that
has none and the default branch had one, the check runs.
"""

from __future__ import annotations

import fnmatch
import re
from collections.abc import Callable, Iterable, Sequence
from dataclasses import dataclass, field
from datetime import UTC, datetime, timedelta
from pathlib import Path, PurePosixPath

from blueprint.github import PAGE, Api, GitHubError, Json

# How old the check of the pull request may be: the schedule runs it once a week.
AGE = timedelta(days=7)
# The files that the caches of the checks go by, by their names in any folder: what the
# tools install, the version of the language, and the rules that a tool caches under.
CACHED = (
    ".nvmrc",
    ".php-cs-fixer.dist.php",
    ".python-version",
    "composer.lock",
    "package-lock.json",
    "requirements*.txt",
    "uv.lock",
)
# The most files of a commit that GitHub lists on a page: one with more counts as unknown.
MOST_FILES = 300
# How many of the last runs of the default branch the look goes through for one that
# ended by itself: a newer push cancels the one before.
LAST_RUNS = 20
# The path of the workflow in GITHUB_WORKFLOW_REF, owner/repo/path@ref.
WORKFLOW_REF = re.compile(r"^[^/]+/[^/]+/(\.github/workflows/[^@/]+)@")
SKIPPED = "skipped"
SUCCESS = "success"
CANCELLED = "cancelled"

Download = Callable[[int, str, Path], None]


@dataclass(frozen=True)
class Proof:
    """Whether the pull request of a commit passed the check for the very same files, and
    why not, or where; run is its run of the workflow."""

    passed: bool
    text: str
    run: int = 0
    artifacts: tuple[str, ...] = field(default=())


class NotProven(Exception):
    """Why the check has to run."""


def path_of(workflow_ref: str) -> str:
    """The file of the workflow that runs, as GITHUB_WORKFLOW_REF names it."""
    found = WORKFLOW_REF.match(workflow_ref)
    if found is None:
        raise NotProven(f"{workflow_ref or 'nothing'} names no workflow")
    return PurePosixPath(found[1]).name


def fills_a_cache(files: Iterable[str], workflow: str) -> str:
    """The first of the files that a cache of the checks goes by, if any: a lock file, or
    the workflow itself, which pins what it installs."""
    for path in files:
        name = PurePosixPath(path).name
        if path == f".github/workflows/{workflow}" or any(
            fnmatch.fnmatchcase(name, pattern) for pattern in CACHED
        ):
            return path
    return ""


def changed(commit: Json) -> list[str]:
    """The files that the commit changes, a renamed one by both its names."""
    files = commit.get("files") or []
    if len(files) >= MOST_FILES:
        raise NotProven(f"it changes {MOST_FILES} files or more")
    return [
        str(name)
        for each in files
        for name in (each.get("filename"), each.get("previous_filename"))
        if name
    ]


def merged_pull(api: Api, repo: str, sha: str) -> Json:
    """The one pull request whose merge made the commit."""
    pulls = [
        pull
        for pull in api.get(f"repos/{repo}/commits/{sha}/pulls?per_page={PAGE}") or []
        if pull.get("merged_at") and pull.get("merge_commit_sha") == sha
    ]
    if len(pulls) != 1:
        raise NotProven("no single pull request made it")
    return pulls[0]


def same_files(api: Api, repo: str, sha: str, workflow: str) -> tuple[int, str]:
    """The number and the head of the pull request whose checks tested the files of the
    commit, and nothing else."""
    commit = api.get(f"repos/{repo}/commits/{sha}") or {}
    parents = [str(each["sha"]) for each in commit.get("parents") or []]
    if len(parents) != 1:
        raise NotProven("it has no single parent")
    cached = fills_a_cache(changed(commit), workflow)
    if cached:
        raise NotProven(
            f"it changes {cached}, so this run fills the caches of the pull requests"
        )
    pull = merged_pull(api, repo, sha)
    number, head = int(pull["number"]), str(pull["head"]["sha"])
    tree = commit["commit"]["tree"]["sha"]
    if (api.get(f"repos/{repo}/git/commits/{head}") or {}).get("tree", {}).get(
        "sha"
    ) != tree:
        raise NotProven(f"its files are not those of the last commit of #{number}")
    compared = api.get(f"repos/{repo}/compare/{parents[0]}...{head}?per_page=1") or {}
    if compared.get("behind_by") != 0:
        raise NotProven(f"#{number} was not up to date when it merged")
    others = api.get(f"repos/{repo}/commits/{head}/pulls?per_page={PAGE}") or []
    if any(
        other["number"] != number and (other.get("head") or {}).get("sha") == head
        for other in others
    ):
        raise NotProven(f"another pull request has the last commit of #{number} too")
    events = api.get_all(
        f"repos/{repo}/issues/{number}/events?per_page={PAGE}", missing_ok=False
    )
    if any(each.get("event") == "base_ref_changed" for each in events):
        raise NotProven(f"#{number} had another base before")
    return number, head


def when(time: object) -> datetime:
    return datetime.fromisoformat(str(time).replace("Z", "+00:00"))


def passed_run(
    api: Api, repo: str, workflow: str, check: str, head: str, now: datetime
) -> Json:
    """The newest run of the workflow for the head of a pull request, whose check ran and
    passed."""
    data = api.get(
        f"repos/{repo}/actions/workflows/{workflow}/runs"
        f"?head_sha={head}&event=pull_request&per_page={PAGE}"
    )
    runs = (data or {}).get("workflow_runs") or []
    if not runs:
        raise NotProven("its pull request has no run of this workflow")
    newest: Json = max(runs, key=lambda run: int(run["id"]))
    jobs = api.get(
        f"repos/{repo}/actions/runs/{newest['id']}/jobs?filter=latest&per_page={PAGE}"
    )
    found = [job for job in (jobs or {}).get("jobs") or [] if job.get("name") == check]
    if len(found) != 1 or found[0].get("conclusion") != SUCCESS:
        ended = ", ".join(str(job.get("conclusion")) for job in found) or "not listed"
        raise NotProven(f"{check} of its pull request is {ended}")
    if now - when(found[0]["completed_at"]) > AGE:
        raise NotProven(f"{check} of its pull request is older than {AGE.days} days")
    return newest


def last_run_of_main(api: Api, repo: str, workflow: str, branch: str) -> Json | None:
    """The last run of the workflow on the default branch that ended by itself; a pull
    request from the main of a fork, whose branch has that name too, is none."""
    data = api.get(
        f"repos/{repo}/actions/workflows/{workflow}/runs"
        f"?branch={branch}&status=completed&per_page={LAST_RUNS}"
        "&exclude_pull_requests=true"
    )
    for run in (data or {}).get("workflow_runs") or []:
        if str(run.get("event") or "").startswith("pull_request"):
            continue
        if run.get("conclusion") not in (CANCELLED, SKIPPED):
            return dict(run)
    return None


def artifacts_of(api: Api, repo: str, run: int) -> dict[str, bool]:
    """The artifacts of a run by name, each with whether GitHub still has it."""
    data = api.get(f"repos/{repo}/actions/runs/{run}/artifacts?per_page={PAGE}") or {}
    return {
        str(item["name"]): not item.get("expired") for item in data.get("artifacts", [])
    }


def to_carry(
    api: Api, repo: str, run: int, before: Json | None, names: Sequence[str]
) -> tuple[str, ...]:
    """Which of the artifacts come along from the run of the pull request: those that it
    kept. One that it lacks while the default branch has it is a reason to run."""
    if not names:
        return ()
    kept = artifacts_of(api, repo, run)
    had = artifacts_of(api, repo, int(before["id"])) if before else {}
    for name in names:
        if not kept.get(name, False) and (name in kept or name in had):
            raise NotProven(f"its pull request has no artifact {name} any more")
    return tuple(name for name in names if name in kept)


def prove(
    api: Api,
    repo: str,
    sha: str,
    workflow: str,
    check: str,
    branch: str,
    names: Sequence[str],
    now: datetime,
) -> Proof:
    """The run of the pull request that passed the check for the very files of the commit,
    or why the check has to run."""
    number, head = same_files(api, repo, sha, workflow)
    run = passed_run(api, repo, workflow, check, head, now)
    before = last_run_of_main(api, repo, workflow, branch)
    if before is not None and before.get("conclusion") != SUCCESS:
        raise NotProven(f"the last run of this workflow on {branch} didn't pass")
    artifacts = to_carry(api, repo, int(run["id"]), before, names)
    return Proof(
        True,
        f"{check} is not repeated: it passed for the very files of {sha[:7]} in the run"
        f" of #{number}, {run.get('html_url', '')}",
        int(run["id"]),
        artifacts,
    )


def look(
    api: Api,
    repo: str,
    sha: str,
    workflow_ref: str,
    check: str,
    branch: str,
    names: Sequence[str],
    folder: Path,
    download: Download,
    now: datetime | None = None,
) -> Proof:
    """Whether nothing has to repeat the check for the commit, with the artifacts of the
    run of the pull request, each in a folder of its name. An answer that GitHub doesn't
    give, or gives in another form, proves nothing."""
    try:
        proof = prove(
            api,
            repo,
            sha,
            path_of(workflow_ref),
            check,
            branch,
            names,
            now or datetime.now(UTC),
        )
        for name in proof.artifacts:
            download(proof.run, name, folder / name)
    except NotProven as reason:
        return Proof(False, f"{check} runs for {sha[:7]}: {reason}.")
    except (GitHubError, KeyError, TypeError, ValueError) as error:
        return Proof(
            False, f"{check} runs for {sha[:7]}, as GitHub gave no answer: {error}"
        )
    return proof


def outputs(proof: Proof) -> str:
    """The answers as lines of $GITHUB_OUTPUT."""
    lines = [f"passed={str(proof.passed).lower()}\n"]
    return "".join(lines + [f"{name}=true\n" for name in proof.artifacts])
