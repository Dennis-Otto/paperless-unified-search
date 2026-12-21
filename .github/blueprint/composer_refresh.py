"""The weekly refresh of the lock files of Composer, built again from those of main.

Renovate refreshes a composer.lock with `composer update`, which moves every package to
the newest version of its range, also each package that composer.json names. Renovate's
own update of such a package brings it as well, a week after its release, in a pull
request of its own: its rangeStrategy "auto" moves it within its range as an update of
the lock file, unless its range has several parts joined by ` || `, which it widens.
Composer has no week (decision 0174), so the refresh took the newest release of Psalm
first, of any age, and the update of Psalm itself never came: a release of Psalm that
reports something new in the code held the whole refresh, as it held
paperless-sync#560, #614, #644 and #674 and paperless-unified-search#534, and a release
of a formatter would change the code on its branch, which the check of its age holds.

So after Renovate, `blueprint.py locks --refresh` builds each composer.lock that the
refresh changed again, from that of main. It keeps as main has them each package that
composer.json names and that Renovate's own update moves within its range, and lets
Composer move every other package of the lock file of main, by naming them to
`composer update`: Composer keeps each package that the command doesn't name as the lock
file has it, as long as the others allow, and takes for each named one the newest
version that fits. It writes only the lock file and runs no script or plugin, as Renovate
runs Composer (decision 1399)."""

from __future__ import annotations

import json
import subprocess
from collections.abc import Callable, Sequence
from dataclasses import dataclass
from pathlib import Path, PurePosixPath
from typing import Any

from blueprint.diagrams import git
from blueprint.npm_overrides import kept as in_head

LOCK = "composer.lock"
MANIFEST = "composer.json"
# The lists of a composer.lock with the packages that it locks.
LISTS = ("packages", "packages-dev")
# The maps of a composer.json that name the packages of the project.
NEEDS = ("require", "require-dev")
# The type of a composer.json whose ranges Renovate's rangeStrategy "auto" widens.
WIDENED = "typo3-cms-extension"
# composer update writes the lock file alone, as Renovate runs it: no package in
# vendor/, no script and no plugin of a package, and the extensions and libraries of
# the PHP that runs it don't count.
UPDATE = (
    "update",
    "--no-install",
    "--no-scripts",
    "--no-plugins",
    "--no-interaction",
    "--no-ansi",
    "--ignore-platform-req=ext-*",
    "--ignore-platform-req=lib-*",
)
NO_LOCK = "no lock file of Composer with its packages, beside a composer.json"
# composer update in a folder for the packages that it names, as composer_update()
# runs it.
Composer = Callable[[Path, Sequence[str]], "subprocess.CompletedProcess[str]"]


@dataclass(frozen=True)
class Rebuilt:
    """A lock file of the refresh built again from that of main: what Composer wrote,
    the versions of main that it keeps because composer.json names them, as
    name@version, and how many packages it let Composer move; or why it wasn't built."""

    name: str
    content: bytes = b""
    kept: tuple[str, ...] = ()
    moved: int = 0
    failure: str = ""
    note: str = ""


def refreshed(root: Path) -> list[str]:
    """Each composer.lock beside a composer.json that differs from HEAD: in Renovate's
    checkout of the branch of the refresh, those that it wrote anew."""
    changed = git(root, "diff", "--name-only", "-z", "HEAD", "--").split("\0")
    return sorted(
        name
        for name in filter(None, changed)
        if PurePosixPath(name).name == LOCK
        and "vendor" not in PurePosixPath(name).parts
        and (root / name).is_file()
        and (root / name).with_name(MANIFEST).is_file()
    )


def versions_of(content: bytes | None) -> dict[str, str] | None:
    """The version of each package of a composer.lock, by its name; none for a file
    that is missing or no lock file of Composer."""
    try:
        lock = json.loads(content or b"")
    except ValueError:
        return None
    if not isinstance(lock, dict):
        return None
    lists = [lock.get(key) or [] for key in LISTS]
    if not all(isinstance(packages, list) for packages in lists):
        return None
    entries = [entry for packages in lists for entry in packages]
    if not all(
        isinstance(entry, dict) and isinstance(entry.get("name"), str)
        for entry in entries
    ):
        return None
    return {entry["name"]: str(entry.get("version", "")) for entry in entries}


def own_updates(manifest: dict[str, Any]) -> set[str]:
    """Each package that a composer.json names and that Renovate's own update moves
    within its range: one of a vendor, not PHP or an extension, whose range has no
    parts joined by ` || `, in a project that isn't an extension of TYPO3."""
    if manifest.get("type") == WIDENED:
        return set()
    return {
        name
        for key in NEEDS
        if isinstance(manifest.get(key), dict)
        for name, value in manifest[key].items()
        if "/" in name and isinstance(value, str) and " || " not in value
    }


def rebuild(root: Path, name: str, composer: Composer) -> Rebuilt:
    """Builds the lock file root/name that Renovate's refresh wrote again from that of
    HEAD, main in Renovate's checkout: Composer moves every package of HEAD but those
    that composer.json names and their own updates move. The file stays as Renovate
    wrote it."""
    path = root / name
    written = path.read_bytes()
    head = in_head(root, name)
    old = versions_of(head)
    new = versions_of(written)
    try:
        manifest = json.loads(path.with_name(MANIFEST).read_bytes())
    except ValueError:
        manifest = None
    if head is None or old is None or new is None or not isinstance(manifest, dict):
        return Rebuilt(name, note=NO_LOCK)
    named = own_updates(manifest) & set(old)
    kept = tuple(
        f"{package}@{old[package]}"
        for package in sorted(named)
        if new.get(package) != old[package]
    )
    if not kept:
        # The refresh moved no package that composer.json names: it stays.
        return Rebuilt(name, written, moved=len(set(old) - named))
    others = sorted(set(old) - named)
    if not others:
        return Rebuilt(name, head, kept)
    path.write_bytes(head)
    try:
        answer = composer(path.parent, others)
        content = path.read_bytes()
    finally:
        path.write_bytes(written)
    if answer.returncode:
        return Rebuilt(name, failure=(answer.stderr or answer.stdout).rstrip())
    return Rebuilt(name, content, kept, len(others))


def write(root: Path, rebuilt: Rebuilt) -> None:
    """Writes the lock file built again into Renovate's checkout, after Renovate's
    refresh went into the index, so that git names the file as changed also when it
    equals HEAD and Renovate takes what Composer wrote, as npm_refresh.write() does."""
    git(root, "add", "--", rebuilt.name)
    (root / rebuilt.name).write_bytes(rebuilt.content)


def composer_update(composer: str) -> Composer:
    """Composer, which writes the lock file of a folder anew for the packages that it
    names, without running any code of a package."""

    def run(folder: Path, packages: Sequence[str]) -> subprocess.CompletedProcess[str]:
        return subprocess.run(
            [composer, UPDATE[0], *packages, *UPDATE[1:]],
            cwd=folder,
            capture_output=True,
            check=False,
            text=True,
            encoding="utf-8",
            errors="replace",
        )

    return run
