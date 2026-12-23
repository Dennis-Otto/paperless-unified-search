"""What copier update does to the files of the project when a person runs it, and what
takes it back.

An update of Copier never overwrites a file of the project, those of _skip_if_exists,
but it writes each one that is missing: a file of the sample code that the repository
deleted long ago comes back with the change of any answer. The blueprint bot takes such
a file out again by what the release before had rendered (blueprint/update.py); a person
has no such rendering, but the history of the repository, which knows each file that it
deleted. With sample_code=false it is the other way round: Copier deletes the files that
only the sample brought, the code of the project among them, and they stay.

The files of the project name their repository too, such as the badges of the README and
the addresses of pyproject.toml, which no update changes. So another owner or another
name of the repository moves these addresses as well.
"""

from __future__ import annotations

import re
import subprocess
from collections.abc import Callable, Iterable, Sequence
from pathlib import Path

from blueprint import ownership

Runner = Callable[[Sequence[str], Path], subprocess.CompletedProcess[str]]

SAMPLE = "sample_code"
# What stays as it was written: the past, which GitHub leads to the new address anyway.
PAST = ("CHANGELOG.md", "changelog.d/", "docs/decisions/")


def names(run: Runner, root: Path, arguments: Sequence[str]) -> list[str]:
    """The paths that a command of git prints, each ending with a NUL byte."""
    result = run(["git", *arguments], root)
    if result.returncode != 0:
        raise OSError(f"git {arguments[0]}: {result.stderr.strip()}")
    return [name for name in result.stdout.split("\0") if name]


def leave_deleted(run: Runner, root: Path) -> list[str]:
    """Delete the files that Copier wrote anew although this repository had deleted
    them, by its history; a file of the blueprint, which another answer brings back, such
    as the Renovate workflow, stays."""
    owned = ownership.load(root) or frozenset()
    gone = [
        path
        for path in names(
            run, root, ["ls-files", "--others", "--exclude-standard", "-z"]
        )
        if path not in owned
        and names(
            run,
            root,
            [
                "log",
                "-1",
                "--diff-filter=D",
                "--format=%H",
                "-z",
                "--",
                f":(literal){path}",
            ],
        )
    ]
    for path in gone:
        (root / path).unlink(missing_ok=True)
    return gone


def keep_own(run: Runner, root: Path) -> list[str]:
    """Take back the deletion of the files that the sample had brought, which are the
    project's own by now."""
    deleted = names(run, root, ["diff", "--name-only", "--diff-filter=D", "-z"])
    if deleted:
        names(run, root, ["restore", "--", *(f":(literal){path}" for path in deleted)])
    return deleted


def conflicts(run: Runner, root: Path) -> list[str]:
    """The files in which Copier left the markers of a conflict."""
    return names(run, root, ["diff", "--name-only", "--diff-filter=U", "-z"])


def pages_of(repo: str) -> str:
    """The address of the website of a repository on GitHub Pages, without its https://
    and the slash at its end, as the question homepage of Copier has it."""
    owner, name = repo.lower().split("/")
    host = f"{owner}.github.io"
    return host if name == host else f"{host}/{name}"


def moved(text: str, old: str, new: str) -> str:
    """The text with the addresses of the repository old, OWNER/NAME, as those of new:
    on GitHub, in a registry of images, which takes small letters only, and on GitHub
    Pages. Another repository whose name only starts the same keeps its address."""

    def replaced(found: re.Match[str]) -> str:
        small = found[0].islower() and not old.islower()
        return new.lower() if small else new

    ends = r"(?![\w-]|\.(?!git\b)\w)"
    # The repository first: the website of an owner is named as its repository is.
    text = re.sub(
        rf"(?<![\w.-]){re.escape(old)}{ends}", replaced, text, flags=re.IGNORECASE
    )
    return re.sub(
        rf"(?<![\w.-]){re.escape(pages_of(old))}{ends}",
        lambda _: pages_of(new),
        text,
        flags=re.IGNORECASE,
    )


def move_addresses(run: Runner, root: Path, old: str, new: str) -> list[str]:
    """Write the addresses of the new repository into the text files of the project,
    and return the files that changed. Those of the blueprint come from the answers."""
    owned = ownership.load(root) or frozenset()
    changed = []
    for path in of_the_project(names(run, root, ["ls-files", "-z"]), owned):
        file = root / path
        if file.is_symlink() or not file.is_file():
            continue
        try:
            text = file.read_bytes().decode()
        except UnicodeDecodeError:
            continue
        written = moved(text, old, new)
        if written != text:
            file.write_bytes(written.encode())
            changed.append(path)
    return changed


def of_the_project(paths: Iterable[str], owned: frozenset[str]) -> list[str]:
    """The files of the project that may name the address of its repository."""
    return [path for path in paths if path not in owned and not path.startswith(PAST)]
