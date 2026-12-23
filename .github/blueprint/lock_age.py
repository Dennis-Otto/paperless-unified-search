"""The age of the versions that the weekly refresh of the lock files brings.

The refresh merges by itself only from versions at least a week old, as old as every
other update of Renovate waits for (decision 0137): Renovate gives npm `--before=` a
week ago, and `blueprint.py locks --refresh` compiles the lock files of pip-compile
again from uploads at least a week old. This check, a step of the check
dependency-review of each pull request of the refresh, holds the pull request when a
younger version comes anyway: one that npm kept because the project asks for a version
that new, a compile that failed, or a lock file of another package manager. It asks
the registry when each version that the pull request adds was released, PyPI for the
lock files of pip-compile and the registry of npm for package-lock.json, whose dates
the registries set and no author can choose; a version that it can't date, or a
changed file whose versions it can't read, holds the refresh as well. A package.json
from which the refresh only takes out entries of its overrides, as `blueprint.py
npm-overrides --fix` does with those that the refresh made needless (decision 1112),
passes when a package-lock.json is beside it: each version that npm takes without them
is in that lock file, whose versions the check dates (decision 1297). Any other change
of a package.json holds the refresh. A version of main that the refresh replaces only
with versions released before it, such as the fix of a vulnerability that npm's
refresh resolves back when `blueprint.py locks --refresh` can't build it again from
main (decision 1399), holds it for as long as it does, however old that version is.

The refresh of Composer merges by itself with versions of any age (decision 0174):
Composer has no cooldown, and the time of a version in composer.lock comes from
whoever published it, so nothing dates it. The check reads the versions that it adds
to composer.lock and names them as versions that nothing dates, and lets them pass,
on the branch of that refresh alone: a composer.lock that another refresh changes
holds it, as a lock file whose versions the check can't date."""

from __future__ import annotations

import json
import re
import subprocess
import urllib.error
import urllib.parse
import urllib.request
from collections.abc import Callable, Iterable, Mapping
from concurrent.futures import ThreadPoolExecutor
from dataclasses import dataclass
from datetime import UTC, datetime, timedelta
from http.client import HTTPException
from pathlib import Path, PurePosixPath
from typing import Any

from blueprint import github
from blueprint.diagrams import git
from blueprint.locks import AGE, NoAnswer, lock_files, read_pins

NPM_LOCK = "package-lock.json"
NPM_MANIFEST = "package.json"
COMPOSER_LOCK = "composer.lock"
# The branch of the refresh of Composer, by the rule of .github/renovate-blueprint.json5.
COMPOSER_BRANCH = "renovate/composer-lock-file-maintenance"
NPM_REGISTRY = "https://registry.npmjs.org/"
PYPI = "https://pypi.org/pypi/"
TIMEOUT = 30
ATTEMPTS = 3
PAUSE = 5
# The notice of the check that says from when on each version that holds the refresh
# is a week old, which the bot-health bot reads from the annotations of the check
# (decision 1398).
READY = "When the refresh may pass"
READY_FORMAT = "%Y-%m-%d %H:%M"
READY_AT = re.compile(r"is a week old from (\d{4}-\d{2}-\d{2} \d{2}:\d{2}) UTC")


@dataclass(frozen=True, order=True)
class Added:
    """A version that the refresh adds to a lock file, by its package manager; or,
    replaced, a version of base that the refresh takes out while the package stays."""

    file: str
    manager: str
    name: str
    version: str
    replaced: bool = False

    def __str__(self) -> str:
        return f"{self.file}: {self.name} {self.version}"


class Undated(Exception):
    """The registry names no release date of a version."""


class Unanswered(Undated, NoAnswer):
    """The registry gave no answer about a version, also at the last attempt: an
    OSError, an answer that broke off or is no JSON, or a 5xx, which a later run may not
    get, unlike a refusal such as a 404 or an answer without a date (decision 1130)."""


def show(root: Path, revision: str, name: str) -> str | None:
    """The file root/name in revision; none when revision doesn't have it."""
    try:
        return git(root, "show", f"{revision}:{name}")
    except subprocess.CalledProcessError:
        return None


def pip_versions(text: str | None) -> set[tuple[str, str]] | None:
    """The packages and versions that a lock file of pip-compile pins, a pin by
    address with no version; none for a file with a line that is no pin."""
    if text is None:
        return set()
    pins = read_pins(text)
    if pins is None:
        return None
    return {
        (name.removesuffix(" @"), version)
        for name, _, version in (pin.partition("==") for pin in pins.pinned)
    }


def npm_versions(text: str | None) -> set[tuple[str, str]] | None:
    """The packages and versions in package-lock.json, as npm installs them from its
    registry, a version from elsewhere, such as a tarball or git, with no version;
    none for a file that is no lock file of npm 7 or newer. The project's own folders,
    such as its workspaces, are no versions of a registry."""
    if text is None:
        return set()
    try:
        data = json.loads(text)
    except ValueError:
        return None
    packages = data.get("packages") if isinstance(data, dict) else None
    if not isinstance(packages, dict):
        return None
    found = set()
    for path, entry in packages.items():
        if "node_modules/" not in path or not isinstance(entry, dict):
            continue
        if entry.get("link"):
            continue
        name = str(entry.get("name") or path.rpartition("node_modules/")[2])
        version = str(entry.get("version") or "")
        resolved = str(entry.get("resolved") or NPM_REGISTRY)
        found.add((name, version if resolved.startswith(NPM_REGISTRY) else ""))
    return found


def composer_versions(text: str | None) -> set[tuple[str, str]] | None:
    """The packages and versions in composer.lock, those of the tests too; none for a
    file that is no lock file of Composer."""
    if text is None:
        return set()
    try:
        data = json.loads(text)
    except ValueError:
        return None
    if not isinstance(data, dict):
        return None
    found = set()
    for section in ("packages", "packages-dev"):
        entries = data.get(section, [])
        if not isinstance(entries, list):
            return None
        for entry in entries:
            if not isinstance(entry, dict):
                return None
            name, version = entry.get("name"), entry.get("version")
            if not isinstance(name, str) or not isinstance(version, str):
                return None
            found.add((name, version))
    return found


READERS: dict[str, Callable[[str | None], set[tuple[str, str]] | None]] = {
    "pip": pip_versions,
    "npm": npm_versions,
    "composer": composer_versions,
}


def manifest(text: str | None) -> dict[str, Any] | None:
    """A package.json as an object of JSON; none for a file that is missing, that is
    no JSON or whose JSON is no object."""
    if text is None:
        return None
    try:
        data = json.loads(text)
    except ValueError:
        return None
    return data if isinstance(data, dict) else None


def same(old: object, new: object) -> bool:
    """Whether two values of JSON are the same, as JSON: true is no 1, unlike in
    Python, while the order of the keys of an object doesn't count."""
    return json.dumps(old, sort_keys=True) == json.dumps(new, sort_keys=True)


def fewer(old: object, new: object) -> bool:
    """Whether new is old, or old with entries taken out at any depth: an object of
    JSON with no key that old lacks, and no value that differs from that of old but
    by entries taken out."""
    if same(old, new):
        return True
    if not isinstance(old, dict) or not isinstance(new, dict):
        return False
    return all(key in old and fewer(old[key], value) for key, value in new.items())


def overrides_removed(root: Path, base: str, name: str) -> bool:
    """Whether HEAD changes the package.json name of base only by taking out entries of
    its overrides, the whole object or some of its entries, nested ones too, with a
    package-lock.json beside it in HEAD: npm takes nothing then that the lock file
    doesn't show, and the check dates the versions of the lock file. A file that the
    check can't read, an entry that comes or changes, and any other change don't
    count."""
    old = manifest(show(root, base, name))
    new = manifest(show(root, "HEAD", name))
    lock = PurePosixPath(name).with_name(NPM_LOCK).as_posix()
    if old is None or new is None or same(old, new):
        return False
    if show(root, "HEAD", lock) is None or not isinstance(old.get("overrides"), dict):
        return False
    rest = [
        {key: value for key, value in data.items() if key != "overrides"}
        for data in (old, new)
    ]
    return same(*rest) and fewer(old["overrides"], new.get("overrides", {}))


def added(
    root: Path, base: str, composer: bool = False
) -> tuple[list[Added], list[str]]:
    """The versions that HEAD adds to the lock files of base, those of base that it
    replaces with another version of the same package, and the problems of the files
    whose versions the check can't read: each file that the refresh changes is a lock
    file of pip-compile, of npm or, in the refresh of Composer, of Composer, or a
    package.json beside a package-lock.json from which the refresh only takes out
    entries of its overrides, or the check can't tell what it brings."""
    changed = sorted(
        filter(None, git(root, "diff", "--name-only", "-z", base, "HEAD").split("\0"))
    )
    pip = set(lock_files(root))
    versions: list[Added] = []
    problems: list[str] = []
    for name in changed:
        if name in pip:
            manager = "pip"
        elif PurePosixPath(name).name == NPM_LOCK:
            manager = "npm"
        elif composer and PurePosixPath(name).name == COMPOSER_LOCK:
            manager = "composer"
        elif PurePosixPath(name).name == NPM_MANIFEST and overrides_removed(
            root, base, name
        ):
            # Renovate's task takes out an override that the refresh made needless
            # (decision 1112): what npm takes without it is in the lock file beside it.
            continue
        else:
            problems.append(
                f"{name}: the refresh changes it, and the check can't date the "
                "versions of such a file."
            )
            continue
        new = READERS[manager](show(root, "HEAD", name))
        old = READERS[manager](show(root, base, name))
        if new is None or old is None:
            problems.append(f"{name}: the check can't read its versions.")
            continue
        versions += [
            Added(name, manager, package, version)
            for package, version in sorted(new - old)
        ]
        if manager not in REGISTRIES:
            continue
        # npm's refresh resolves each range anew from the versions a week old, and
        # takes back a young version that main got within the range, such as the fix
        # of a vulnerability, when locks --refresh can't build it again from main: the
        # refresh holds for as long as it does, also once that version is a week old,
        # until Renovate builds the refresh anew. Nothing
        # dates a version of Composer, so nothing tells whether its refresh takes one
        # back.
        staying = {package for package, _ in new}
        versions += [
            Added(name, manager, package, version, replaced=True)
            for package, version in sorted(old - new)
            if package in staying and version
        ]
    return versions, problems


def ask(url: str, opener: Callable[..., Any] | None = None) -> Any:
    """The answer of a registry in JSON, asked again after a failure that may pass."""
    attempt = 1
    while True:
        try:
            # The opener of urllib unless a test names another, at the time of the call.
            with (opener or urllib.request.urlopen)(url, timeout=TIMEOUT) as response:
                return json.load(response)
        except (OSError, HTTPException, ValueError) as error:
            # A connection can break off in the middle of an answer, which is no OSError,
            # and a gateway can answer with a page of its own instead of the JSON.
            # A refusal of the registry, such as 404, stays the same when asked again;
            # a timeout (408) or a limit of the rate (429) passes like an error of 5xx.
            passing = True
            if isinstance(error, urllib.error.HTTPError):
                passing = error.code >= 500 or error.code in (408, 429)
                # The error is the answer too, and holds its body until it is closed.
                error.close()
            if not passing:
                raise Undated(f"{url}: {error}") from error
            if attempt >= ATTEMPTS:
                raise Unanswered(f"{url}: {error}") from error
        attempt += 1
        github.sleep(PAUSE)


def moment(text: object) -> datetime:
    """A date of a registry, in UTC."""
    if not isinstance(text, str):
        raise Undated(f"the registry names no date but {text!r}")
    try:
        found = datetime.fromisoformat(text)
    except ValueError as error:
        raise Undated(f"the registry names {text!r} as its date") from error
    return found if found.tzinfo else found.replace(tzinfo=UTC)


def pypi_address(name: str, version: str) -> str:
    """Where PyPI names the files of a version."""
    return f"{PYPI}{urllib.parse.quote(name)}/{urllib.parse.quote(version)}/json"


def uploads(answer: Any) -> list[datetime]:
    """When PyPI received each file of a version, by its answer about it."""
    files = answer.get("urls") if isinstance(answer, dict) else None
    if not files:
        raise Undated("PyPI names no file of it")
    return [moment(file.get("upload_time_iso_8601")) for file in files]


def pypi_uploaded(
    name: str, version: str, opener: Callable[..., Any] | None = None
) -> datetime | None:
    """When PyPI received the last file of a version; none when PyPI can't date it,
    as one that it doesn't know or that has no file; Unanswered when PyPI gave no
    answer, which the refresh tells apart (decision 1130). uv's cutoff judges each
    file on its own: a version whose wheels came after the cutoff, hours after its
    sdist, would reach the lock with its sdist alone, so the refresh takes it as young
    as its last file."""
    try:
        return max(uploads(ask(pypi_address(name, version), opener)))
    except Unanswered:
        raise
    except Undated:
        return None


def npm_address(name: str, _version: str = "") -> str:
    """Where the registry of npm names the times of every version of a package."""
    return NPM_REGISTRY + urllib.parse.quote(name, safe="@")


def npm_time(answer: Any, version: str) -> datetime:
    """When the registry of npm received a version, by its answer about the package."""
    times = answer.get("time") if isinstance(answer, dict) else None
    if not isinstance(times, dict) or version not in times:
        raise Undated("the registry of npm names no time of it")
    return moment(times[version])


def npm_released(
    name: str, version: str, opener: Callable[..., Any] | None
) -> datetime:
    """When the registry of npm received a version, by the times of its package."""
    return npm_time(ask(npm_address(name), opener), version)


@dataclass(frozen=True)
class Registry:
    """A registry that dates the versions of a package manager: the address at which it
    tells of a version, and when that version came out, by its answer there. A version
    counts from its first file."""

    address: Callable[[str, str], str]
    released: Callable[[Any, str], datetime]


REGISTRIES = {
    "pip": Registry(pypi_address, lambda answer, _: min(uploads(answer))),
    "npm": Registry(npm_address, npm_time),
}


def releases(
    versions: Iterable[Added], opener: Callable[..., Any] | None = None
) -> dict[Added, datetime | Undated]:
    """When the registry of each version received it, or why the check can't learn it.
    Each address is asked once: npm answers with the times of every version of a
    package, in an answer of up to tens of megabytes, and a refresh moves a package
    from one version to another, often in several lock files."""
    found: dict[Added, datetime | Undated] = {}
    places: dict[str, list[Added]] = {}
    for version in versions:
        if version.version:
            place = REGISTRIES[version.manager].address(version.name, version.version)
            places.setdefault(place, []).append(version)
        else:
            found[version] = Undated(
                "it comes from no registry but by an address of its own"
            )

    def dated(place: str) -> dict[Added, datetime | Undated]:
        dates: dict[Added, datetime | Undated] = {}
        try:
            answer = ask(place, opener)
        except Undated as error:
            return dict.fromkeys(places[place], error)
        for version in places[place]:
            try:
                dates[version] = REGISTRIES[version.manager].released(
                    answer, version.version
                )
            except Undated as error:
                dates[version] = error
        return dates

    with ThreadPoolExecutor(max_workers=8) as pool:
        for dates in pool.map(dated, places):
            found |= dates
    return found


def major(version: str) -> str:
    """The major line of a version: its first number, such as 3 of 3.0.0."""
    return re.split(r"[^0-9]", version, maxsplit=1)[0]


@dataclass(frozen=True)
class Hold:
    """What holds the refresh, in one sentence, and when the version that it names is
    a week old, from which a new build of the refresh may pass; none for a version
    whose release the check can't learn."""

    text: str
    old: datetime | None


def young(
    versions: Iterable[Added],
    now: datetime,
    opener: Callable[..., Any] | None = None,
) -> list[str]:
    """What holds the refresh, one sentence each, as holds() finds it."""
    return [hold.text for hold in holds(versions, now, opener)]


def holds(
    versions: Iterable[Added],
    now: datetime,
    opener: Callable[..., Any] | None = None,
) -> list[Hold]:
    """What holds the refresh: each version released less than a week before now, or
    whose release the check can't learn; and each version of main that the refresh
    replaces only with versions released before it, however old it is, since the
    refresh would take it back, such as the fix of a vulnerability."""

    unique = sorted(set(versions))
    dates = releases(unique, opener)

    def judge(version: Added) -> Hold | None:
        found = dates[version]
        if isinstance(found, Undated):
            return Hold(f"{version}: the check can't learn its release: {found}.", None)
        when = f"{found.astimezone(UTC):%Y-%m-%d %H:%M} UTC"
        # A new build of the refresh, from the versions a week old by then, keeps a
        # version of main from its week on.
        old = found + AGE
        if version.replaced and taken_back(version, found):
            return Hold(
                f"{version.file}: the refresh replaces {version.name} "
                f"{version.version}, which main has and which came out {when}, with "
                "a version released before it, and so would take back what main got, "
                "such as the fix of a vulnerability; the refresh holds until Renovate "
                "builds it anew.",
                old,
            )
        if now - found >= AGE:
            return None
        if version.replaced:
            return Hold(
                f"{version.file}: the refresh replaces {version.name} "
                f"{version.version}, which main has and which came out {when}, less "
                "than a week ago, such as the fix of a vulnerability; the refresh "
                "waits until it is a week old.",
                old,
            )
        return Hold(f"{version}: released {when}, less than a week ago.", old)

    def taken_back(version: Added, came: datetime) -> bool:
        """Whether the refresh replaces version, of main, only with versions of the
        same package that came out before it: a refresh that moves it up, or that
        brings a version that the check can't date, is judged by the age of what it
        brings, and one that only takes out a version while another version of the
        package stays, by the age of the one that it takes out. Only a version of the
        same major line replaces it: package-lock.json keeps several lines of a
        package side by side, and a refresh that drops the line 3 while it moves the
        line 2 to an older backport takes nothing back."""
        replacements = [
            dates[other]
            for other in unique
            if not other.replaced
            and (other.file, other.name) == (version.file, version.name)
            and major(other.version) == major(version.version)
        ]
        return bool(replacements) and all(
            isinstance(other, datetime) and other < came for other in replacements
        )

    return [found for found in map(judge, unique) if found is not None]


@dataclass(frozen=True)
class Found:
    """What the check found in a refresh: how many versions that a registry dates it
    adds, what holds it, the versions that nothing dates, those of Composer, and when
    each version that holds it is a week old, if the check can date every one."""

    dated: int
    problems: list[str]
    undated: list[Added]
    ready: datetime | None = None


def check(
    root: Path,
    base: str,
    now: datetime,
    opener: Callable[..., Any] | None = None,
    branch: str = "",
) -> Found:
    """What the refresh in HEAD, on this branch, adds to base: the versions that a
    registry dates, what holds the refresh, and the versions that nothing dates, which
    only the refresh of Composer, on a branch of its own, may bring."""
    versions, problems = added(root, base, branch.startswith(COMPOSER_BRANCH))
    dated = [version for version in versions if version.manager in REGISTRIES]
    held = holds(dated, now, opener)
    old = [hold.old for hold in held if hold.old is not None]
    return Found(
        dated=sum(not version.replaced for version in dated),
        problems=problems + [hold.text for hold in held],
        undated=[version for version in versions if version.manager not in REGISTRIES],
        # A file that the check can't read, and a version that it can't date, hold
        # the refresh for as long as they are there.
        ready=max(old) if held and not problems and len(old) == len(held) else None,
    )


def ready_note(when: datetime) -> str:
    """The notice of the check that each version that holds the refresh is a week
    old from when on, to the minute after it, from which the bot-health bot asks
    Renovate for a new build of the refresh (decision 1398)."""
    minute = when.astimezone(UTC).replace(second=0, microsecond=0)
    if minute < when:
        minute += timedelta(minutes=1)
    return (
        f"::notice title={READY}::Each version that holds the refresh is a week old "
        f"from {minute:{READY_FORMAT}} UTC: a new build of the refresh may pass from "
        "then, and the nightly look of the bot-health bot then ticks the box for a "
        "rebase of its pull request, so that Renovate builds it anew."
    )


def ready_of(annotation: Mapping[str, Any]) -> datetime | None:
    """From when on the notice of ready_note(), an annotation of the check as
    GitHub's API gives it, says that each version that holds the refresh is a week old;
    none for any other annotation."""
    if annotation.get("title") != READY:
        return None
    found = READY_AT.search(str(annotation.get("message") or ""))
    if found is None:
        return None
    return datetime.strptime(found[1], READY_FORMAT).replace(tzinfo=UTC)
