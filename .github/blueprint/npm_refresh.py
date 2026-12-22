"""The weekly refresh of the lock files of npm, built again from those of main.

Renovate refreshes a package-lock.json by letting npm resolve every range of its
package.json anew, with --before= a week ago (decision 0137). That broke the refresh in
three ways:

- It takes back a version that main got less than a week ago, such as playwright-core,
  which comes without the week (decision 0168), or the fix of a vulnerability: no
  version that new is a week old, so npm takes the one before it, and the check of the
  age of the refresh holds it until Renovate builds it anew (decision 0172), as it held
  repo-blueprint#1358 and promptline#23.
- When a package.json asks for such a version exactly, npm finds none at all, and
  Renovate tries again without --before=, which brings the newest version of every
  package, also one of the last days, as in player-switch-for-autodarts#383.
- It moves each package that a package.json names, which Renovate's update of that
  package brings as well, a week after its release, in a pull request of its own:
  Renovate's rangeStrategy "auto" moves such a package within its range as an update
  of the lock file, unless it is a peer dependency or its range a complex one, which
  it widens. A new release of a formatter such as Biome formats the code anew: the fix
  bot commits that format onto the branch of the refresh too, and the check of its age
  holds a refresh that changes a file that is no lock file, as it held
  player-switch-for-autodarts#383 and repo-pager#337.

So after Renovate, `blueprint.py locks --refresh` builds each package-lock.json that the
refresh changed again, from that of main. It keeps as main has them each package that a
package.json of the lock file names and that Renovate's own update moves within its
range, where the fix bot may adapt the code to it; each version of main that the refresh replaced and that came out
after the cutoff of the day, or that the registry can't date, with every package of
main that it needs; and each version that the refresh left as main has it. npm then
resolves every other package anew, with --before= the cutoff: it keeps what the lock
file holds without asking the registry, also a version younger than that, and takes for
each other package the newest version of its range that is a week old, which is no older
than that of main, a week old as well. A package below another one stays only where that
one stays, and npm runs again on what it wrote until it writes the same, so that every
package finds what it needs. npm writes only the lock file and runs no script of a
package (decision 1399)."""

from __future__ import annotations

import json
import re
import subprocess
from collections.abc import Callable
from concurrent.futures import ThreadPoolExecutor
from dataclasses import dataclass
from datetime import datetime
from pathlib import Path, PurePosixPath
from typing import Any

from blueprint.diagrams import git
from blueprint.lock_age import NPM_REGISTRY, Unanswered, Undated
from blueprint.locks import cutoff, stamp
from blueprint.npm_overrides import INSTALL, LOCK, MANIFEST
from blueprint.npm_overrides import kept as in_head

# What a lock file of npm 7 or newer holds for each folder: the project's own, such as
# its root "" and its workspaces, and below node_modules/ each package.
Packages = dict[str, dict[str, Any]]
# npm in a folder, with --before= a moment, as npm_before() runs it.
Npm = Callable[[Path, datetime], "subprocess.CompletedProcess[str]"]
# When the registry of npm received a version; Undated when it can't tell, Unanswered
# when it gave no answer (decision 1130).
Released = Callable[[str, str], datetime]
# The maps of a package that name the packages it needs, as the lock file holds them.
NEEDS = ("dependencies", "optionalDependencies", "peerDependencies")
# The maps of a package.json whose packages Renovate's own updates move within their
# range, as updates of the lock file: rangeStrategy "auto" widens a peer dependency.
OWN_UPDATES = ("dependencies", "devDependencies", "optionalDependencies")
# The space after an operator of a range, such as in ">= 1.2.0", which ends no part.
OPERATOR = re.compile(r"([<>]=?|=|~|\^)\s+")
NO_LOCK = "no lock file of npm 7 or newer, with its packages"
# How often npm writes the lock file at most: once from what the refresh keeps of main,
# once more for what the first run left out, and once to find it the same (settled()).
RUNS = 3


@dataclass(frozen=True)
class Rebuilt:
    """A lock file of the refresh built again from that of main: what npm wrote, the
    packages of main that it keeps because a package.json names them, the versions of
    main younger than the week that stay, as name@version, and the versions that the
    registry gave no answer about, which stay as well; or why it wasn't built."""

    name: str
    content: bytes = b""
    named: int = 0
    young: tuple[str, ...] = ()
    unanswered: tuple[str, ...] = ()
    failure: str = ""
    note: str = ""


def refreshed(root: Path) -> list[str]:
    """Each package-lock.json beside a package.json that differs from HEAD: in
    Renovate's checkout of a branch of the refresh, those that it wrote anew."""
    changed = git(root, "diff", "--name-only", "-z", "HEAD", "--").split("\0")
    return sorted(
        name
        for name in filter(None, changed)
        if PurePosixPath(name).name == LOCK
        and "node_modules" not in PurePosixPath(name).parts
        and (root / name).is_file()
        and (root / name).with_name(MANIFEST).is_file()
    )


def packages_of(content: bytes | None) -> tuple[dict[str, Any], Packages] | None:
    """A lock file and its packages; none for one that is missing or no lock file of
    npm 7 or newer."""
    try:
        lock = json.loads(content or b"")
    except ValueError:
        return None
    packages = lock.get("packages") if isinstance(lock, dict) else None
    if not isinstance(packages, dict) or not all(
        isinstance(entry, dict) for entry in packages.values()
    ):
        return None
    return lock, packages


def is_package(folder: str) -> bool:
    """Whether a folder of the lock file is a package below node_modules/, not one of
    the project, such as its root or a workspace."""
    return "node_modules/" in folder


def identity(folder: str, entry: dict[str, Any]) -> tuple[str, str]:
    """The name and the version of the package in a folder, by the name that an alias
    gives in its entry."""
    name = entry.get("name") or folder.rpartition("node_modules/")[2]
    return str(name), str(entry.get("version", ""))


def resolved(packages: Packages, folder: str, name: str) -> str | None:
    """The folder that the package name resolves to from folder, as Node looks for it:
    in the node_modules/ of folder, then in that of each package above it, last in that
    of the root; none when the lock file has it nowhere."""
    while True:
        here = f"{folder}/node_modules/{name}" if folder else f"node_modules/{name}"
        if here in packages:
            return here
        if not folder:
            return None
        folder = holder(folder)


def simple(value: object) -> bool:
    """Whether a range of a package.json is one that Renovate's rangeStrategy "auto"
    moves within itself, as an update of the lock file: a single one, such as ^2.5.15,
    not one of several parts, such as >=1.0.0 <2.0.0 or 1.x || 2.x, which it widens."""
    return isinstance(value, str) and len(OPERATOR.sub(r"\1", value).split()) <= 1


def named(packages: Packages) -> set[str]:
    """The folder of each package that a package.json of the project names, its root or
    a workspace, and that Renovate's own update moves within its range, as the lock
    file holds their maps."""
    found = set()
    for folder, entry in packages.items():
        if is_package(folder):
            continue
        for key in OWN_UPDATES:
            for name, value in (entry.get(key) or {}).items():
                there = resolved(packages, folder, name)
                if there and simple(value):
                    found.add(there)
    return found


def holder(folder: str) -> str:
    """The folder whose node_modules/ holds a folder of the lock file: a package for one
    below another package, the root or a workspace for one at their top."""
    return folder.rpartition("/node_modules/")[0]


def held(folder: str) -> set[str]:
    """A folder and each package that holds it, in turn: where it stays, they stay."""
    found = {folder}
    while is_package(folder := holder(folder)):
        found.add(folder)
    return found


def needed(packages: Packages, folder: str) -> set[str]:
    """The folder of a package and of every package that it needs, in turn, as the
    lock file resolves them."""
    found: set[str] = set()
    todo = [folder]
    while todo:
        here = todo.pop()
        if here in found:
            continue
        found.add(here)
        for key in NEEDS:
            for name in packages[here].get(key) or {}:
                there = resolved(packages, here, name)
                if there:
                    todo.append(there)
    return found


def dated(entry: dict[str, Any]) -> bool:
    """Whether the registry of npm can date the package of an entry: one that it
    serves, not a link to a folder or one from an address of its own."""
    resolved_from = str(entry.get("resolved") or NPM_REGISTRY)
    return bool(entry.get("version")) and resolved_from.startswith(NPM_REGISTRY)


def keep(
    old: Packages, new: Packages, week: datetime, released: Released
) -> tuple[set[str], set[str], tuple[str, ...]]:
    """The folders of main to keep as they are; among them the packages of main younger
    than the week, with every package that they need; and the versions that the
    registry gave no answer about, which stay too."""
    brought = {
        identity(folder, entry) for folder, entry in new.items() if is_package(folder)
    }
    gone = {
        folder: identity(folder, entry)
        for folder, entry in old.items()
        if is_package(folder) and identity(folder, entry) not in brought
    }
    asked = sorted({gone[folder] for folder in gone if dated(old[folder])})

    def when(version: tuple[str, str]) -> datetime | Exception:
        try:
            return released(*version)
        except Undated as error:
            return error

    with ThreadPoolExecutor(max_workers=8) as pool:
        dates = dict(zip(asked, pool.map(when, asked), strict=True))

    def is_young(version: tuple[str, str]) -> bool:
        date = dates.get(version)
        return not isinstance(date, datetime) or date >= week

    young = {folder for folder, version in gone.items() if is_young(version)}
    unanswered = tuple(
        f"{name}@{version}"
        for (name, version), date in dates.items()
        if isinstance(date, Unanswered)
    )
    folders = {folder for folder in old if folder not in gone} | named(old)
    for folder in young:
        for there in needed(old, folder):
            folders |= held(there)
    # A package in the node_modules/ of another one is there for that one, so it stays
    # only where that one stays; npm places anew what a package that it resolves anew
    # needs. Left behind without it, as the refresh left rolldown 1.4.0 with its bindings
    # below vite 8.4.2, npm kept some of them and dropped the others, and wrote a lock
    # file that the CI's npm ci --ignore-scripts refuses (repo-blueprint#1418). A
    # package that another one bundles comes in the tarball of that one, so it stays
    # where that one stays, and nowhere else.
    for folder in sorted(old, key=len):
        if is_package(holder(folder)) and holder(folder) not in folders:
            folders.discard(folder)
        elif old[folder].get("inBundle"):
            folders.add(folder)
    return folders, young, unanswered


def rebuild(
    root: Path, name: str, npm: Npm, now: datetime, released: Released
) -> Rebuilt:
    """Builds the lock file root/name that Renovate's refresh wrote again from that of
    HEAD, main in Renovate's checkout: npm resolves anew, from versions released
    before the cutoff of the day of now, every package of HEAD but those that keep()
    keeps. The file stays as Renovate wrote it."""
    path = root / name
    written = path.read_bytes()
    head = packages_of(in_head(root, name))
    refresh = packages_of(written)
    if head is None or refresh is None:
        return Rebuilt(name, note=NO_LOCK)
    lock, old = head
    week = cutoff(now)
    folders, young, unanswered = keep(old, refresh[1], week, released)
    start = {
        **lock,
        "packages": {
            folder: entry for folder, entry in old.items() if folder in folders
        },
    }
    path.write_text(json.dumps(start, indent=2) + "\n", encoding="utf-8", newline="\n")
    try:
        content, failure = settled(path, npm, week)
    finally:
        path.write_bytes(written)
    if failure:
        return Rebuilt(name, failure=failure)
    return Rebuilt(
        name,
        content,
        named=len(named(old)),
        young=tuple(sorted({"@".join(identity(f, old[f])) for f in young})),
        unanswered=unanswered,
    )


def settled(path: Path, npm: Npm, week: datetime) -> tuple[bytes, str]:
    """The lock file that npm writes at path, from versions released before week, run
    again on what it wrote until it writes the same; or why it wrote none.

    npm checks what a package of the lock file needs only for those that it reaches from
    the root and those that it places itself; one that it takes from the lock file for a
    package that it places anew, it takes as it is. When the refresh moved
    @vitest/mocker and @types/estree, npm placed @vitest/mocker anew, took the
    estree-walker that it needs as main had it, and left out the @types/estree that
    estree-walker needs, as the worker of the blueprint of 30 November 2026 showed. In
    what npm wrote, it reaches every package, so its next run places each one that is
    missing."""
    content = b""
    for _ in range(RUNS):
        answer = npm(path.parent, week)
        if answer.returncode:
            return b"", (answer.stderr or answer.stdout).rstrip()
        content, last = path.read_bytes(), content
        if content == last:
            return content, ""
    return b"", f"npm wrote another lock file on each of its {RUNS} runs."


def write(root: Path, rebuilt: Rebuilt) -> None:
    """Writes the lock file built again into Renovate's checkout. Renovate reads after
    its command only the files that git names as changed, and keeps its own refresh of
    every other one: when the refresh brings nothing a week old, the file equals HEAD,
    and git would name it no more. Renovate's refresh goes into the index first, so
    that git names the file in either case and Renovate takes what npm wrote."""
    git(root, "add", "--", rebuilt.name)
    (root / rebuilt.name).write_bytes(rebuilt.content)


def npm_before(npm: str) -> Npm:
    """npm, which writes the lock file of a folder anew from versions released before a
    moment, without running any code of a package."""

    def run(folder: Path, before: datetime) -> subprocess.CompletedProcess[str]:
        return subprocess.run(
            [npm, *INSTALL, f"--before={stamp(before)}"],
            cwd=folder,
            capture_output=True,
            check=False,
            text=True,
            encoding="utf-8",
            errors="replace",
        )

    return run
