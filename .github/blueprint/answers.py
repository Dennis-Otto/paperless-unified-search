"""blueprint.py answer: another answer of Copier, in a pull request, with one command.

The answers of .copier-answers.yml change only through copier update, on the release that
the repository is on, and main takes a pull request of signed commits only: seven commands
with a branch of their own, which the FAQ of the blueprint and --dry-run show. The command
runs them, and does between Copier and the commit what a person would have to see in the
diff, by blueprint/project_files.py:

- A file of the project that the repository had deleted, such as one of the sample code,
  stays deleted, though Copier writes it anew.
- With sample_code=false, the files that the sample brought stay, though Copier deletes
  them: they are the code of the project by then.
- On Windows, a repository with hundreds of files of its own is too large for one
  command of Copier: those files stay aside while Copier runs.
- With another owner or project_slug, the website and the addresses in the files of the
  project follow, such as the badges of the README. A release app stays with its owner,
  since a private app installs only on the account that owns it.

A conflict stops it before the commit, with the files to resolve and the commands that
are left. The branch starts at the main of GitHub, and the folder ends on the branch that
it was on before.
"""

from __future__ import annotations

import contextlib
import os
import re
import shlex
from collections.abc import Iterator, Sequence
from pathlib import Path

from blueprint import ownership, project_files
from blueprint.app import (
    COPIERS,
    TOOL,
    Runner,
    clean_finding,
    copier_command,
    copier_finding,
    github_findings,
    run_command,
)
from blueprint.bootstrap import (
    ANSWERS,
    CreateError,
    Finding,
    checked_repo,
    describe,
    problem,
    signing_finding,
    stops,
)
from blueprint.checklist import answer_steps

DATA = re.compile(r"([a-z][a-z0-9_]*)=(.*)", re.DOTALL)
# The questions that an answers file names, at the start of their lines; what Copier
# itself writes there starts with an underscore.
QUESTION = re.compile(r"^([a-z][a-z0-9_]*): *(.*)$", re.MULTILINE)
# Copier names each file of the project that its template doesn't render on one command
# line of git, as --exclude="path". Windows takes 32,767 characters, some 600 files; the
# rest is for the files that git ignores, which are on it as well.
WINDOWS = os.name == "nt"
LONGEST = 20_000
EACH = len('--exclude="" ')
ASIDE = "The files of the project stay aside while Copier runs"
# What Copier writes beside the files of the blueprint, which its list leaves out.
WRITTEN = frozenset({ANSWERS, ".vale.ini"})
OWNER, NAME, HOMEPAGE, APP = "owner", "project_slug", "homepage", "release_app"


class AnswerError(CreateError):
    """What stops the change of an answer."""


def answered(root: Path) -> dict[str, str]:
    """The answers of the repository, each as its line has it, without quotes."""
    path = root / ANSWERS
    if not path.is_file():
        raise AnswerError(
            f"{ANSWERS} isn't here: run this in the folder of a repository made from the"
            " blueprint"
        )
    text = path.read_text(encoding="utf-8")
    return {name: value.strip("'\"") for name, value in QUESTION.findall(text)}


def parsed(words: Sequence[str], known: dict[str, str]) -> dict[str, str]:
    """The new answers of the command line, by the name of their question."""
    data = {}
    for word in words:
        found = DATA.fullmatch(word)
        if found is None:
            raise AnswerError(f"{word} is no answer: write it as name=value")
        if found[1] not in known:
            raise AnswerError(
                f"{ANSWERS} has no answer {found[1]}; it has {', '.join(sorted(known))}"
            )
        data[found[1]] = found[2]
    return data


def repo_of(answers: dict[str, str]) -> str:
    return f"{answers.get(OWNER, '')}/{answers.get(NAME, '')}"


def follow_the_move(data: dict[str, str], known: dict[str, str]) -> dict[str, str]:
    """The answers that another owner or name brings along, unless the command line gives
    them: the website on GitHub Pages, and no release app of the owner before."""
    old, new = repo_of(known), repo_of({**known, **data})
    if old == new:
        return data
    follows = {}
    if known.get(HOMEPAGE, "").rstrip("/") == f"https://{project_files.pages_of(old)}":
        follows[HOMEPAGE] = f"https://{project_files.pages_of(new)}/"
    if known.get(APP) and old.split("/")[0].lower() != new.split("/")[0].lower():
        follows[APP] = ""
    return {**follows, **data}


def findings_of(run: Runner, root: Path) -> tuple[list[Finding], list[str]]:
    """What the steps need, checked before the first of them."""
    copier = copier_command(run, root)
    return [
        *github_findings(run, root)[0],
        clean_finding(run, root),
        copier_finding(copier),
        signing_finding(run, root),
    ], copier


def settle(
    run: Runner, root: Path, data: dict[str, str], known: dict[str, str]
) -> list[str]:
    """What Copier leaves to a person, between its update and the commit; the answer
    says what was done."""
    said = []
    sample = data.get(project_files.SAMPLE, "").lower()
    if sample in ("false", "no", "n"):
        kept = project_files.keep_own(run, root)
        if kept:
            said.append(f"Kept as yours, as Copier deleted them: {', '.join(kept)}")
    if project_files.SAMPLE not in data:
        gone = project_files.leave_deleted(run, root)
        if gone:
            said.append(
                f"Left away, as this repository had deleted them: {', '.join(gone)}"
            )
    old, new = repo_of(known), repo_of({**known, **data})
    if old != new:
        moved = project_files.move_addresses(run, root, old, new)
        if moved:
            said.append(f"Moved the addresses of {old} to {new} in: {', '.join(moved)}")
    return said


def too_many(run: Runner, root: Path) -> list[str]:
    """The files of the project, when Copier couldn't name them all on Windows: those
    that git tracks and the list of the blueprint leaves out; none otherwise."""
    owned = ownership.load(root) if WINDOWS else None
    if owned is None:
        return []
    tracked = project_files.names(run, root, ["ls-files", "-z"])
    own = [path for path in tracked if path not in owned | WRITTEN]
    return own if sum(len(path) + EACH for path in own) > LONGEST else []


@contextlib.contextmanager
def aside(run: Runner, root: Path, own: Sequence[str]) -> Iterator[None]:
    """Keep files of the project out of the commit and the folder while Copier runs, and
    bring them back however it ends. Copier changes none of them: the answers file and
    the files of the blueprint are what an answer changes, and a file of the project that
    it writes because it is missing gives way to the one of the project."""
    if not own:
        yield
        return
    listed = "".join(f"{path}\0" for path in own)
    from_stdin = ["--pathspec-from-file=-", "--pathspec-file-nul"]
    literal = ["git", "--literal-pathspecs"]

    def do(step: Sequence[str], stdin: str = "") -> str:
        result = run(step, root, stdin)
        if result.returncode != 0:
            raise AnswerError(f"{shlex.join(step)} failed: {problem(result)}")
        return result.stdout.strip()

    before = do(["git", "rev-parse", "HEAD"])
    try:
        do([*literal, "rm", "--quiet", *from_stdin], listed)
        do(["git", "commit", "--quiet", "--no-verify", "--no-gpg-sign", "-m", ASIDE])
        yield
    finally:
        # Not git reset, which refuses while Copier's conflicts are in the index.
        do(["git", "update-ref", "HEAD", before])
        do([*literal, "checkout", "--quiet", before, *from_stdin], listed)


def branch_of(words: Sequence[str]) -> str:
    """The branch of the pull request, by the answers that the command line names, so
    that one that is still open doesn't keep another answer from its own."""
    names = "-".join(word.partition("=")[0] for word in words)
    return f"answer-{names.replace('_', '-')}"


def left(steps: Sequence[Sequence[str]]) -> str:
    return "\n".join(f"  {shlex.join(step)}" for step in steps)


def change(
    root: Path,
    words: Sequence[str],
    *,
    dry_run: bool = False,
    run: Runner | None = None,
) -> str:
    """Change answers of Copier in a pull request, and return its address; with dry_run,
    print the commands and run none of them."""
    # Looked up at the call, so that a test can replace it.
    runner = run or run_command
    known = answered(root)
    data = follow_the_move(parsed(words, known), known)
    options = [
        word for name, value in data.items() for word in ("--data", f"{name}={value}")
    ]
    if dry_run:
        print("The commands that change the answers, in a pull request:")
        print(left(answer_steps(shlex.split(COPIERS[0]), options, branch_of(words))))
        return ""
    findings, copier = findings_of(runner, root)
    print(describe(checked_repo(root, None), findings), flush=True)
    count = stops(findings)
    if count:
        raise AnswerError(
            f"The preflight found {count} {'problem' if count == 1 else 'problems'}, and"
            " nothing is changed: fix what is marked with ✘, then run it again."
        )
    branch = runner(["git", "branch", "--show-current"], root).stdout.strip()
    steps = answer_steps(copier, options, branch_of(words))
    pull = ""
    print("Changing the answers of the blueprint, in a pull request:")
    for place, step in enumerate(steps):
        print(f"  {shlex.join(step)}", flush=True)
        updates = step[: len(copier)] == copier
        with aside(runner, root, too_many(runner, root) if updates else []):
            result = runner(step, root)
        if result.returncode != 0:
            raise AnswerError(
                f"{shlex.join(step)} failed: {problem(result)}\n"
                f"Fix that, and go on with:\n{left(steps[place:])}"
            )
        pull = result.stdout.strip()
        if not updates:
            continue
        for line in settle(runner, root, data, known):
            print(f"    {line}")
        marked = project_files.conflicts(runner, root)
        if marked:
            raise AnswerError(
                "Copier left a conflict in "
                f"{', '.join(marked)}: keep the lines that belong between <<<<<<< and"
                f" >>>>>>>, delete the markers, and go on with:\n{left(steps[place + 1 :])}"
            )
        if not runner(["git", "status", "--porcelain"], root).stdout.strip():
            go_back(runner, root, branch)
            raise AnswerError(
                "The answers say so already, so nothing changes and no pull request opens"
            )
    go_back(runner, root, branch)
    print(f"The pull request with the new answers: {pull}")
    print(
        "Merge it once its checks are green. The settings bot then applies what it changes"
        f" in the settings; without a release app, run git pull and {TOOL} settings apply"
        " on main."
    )
    return pull


def go_back(run: Runner, root: Path, branch: str) -> None:
    """The branch that the folder was on, which none is with a detached HEAD."""
    if branch:
        run(["git", "switch", branch], root)
