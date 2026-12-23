"""The steps of a website that need no generator: the page of the automation, which
is written before the build, and the pages, the sitemaps and the map of the website
for AI assistants, llms.txt, which are finished after it.

The hooks of .github/mkdocs_blueprint.py take these steps in every build of MkDocs,
with what the build knows; blueprint.py website takes them for a build with another
generator, such as Zensical, which runs no hooks of MkDocs (decision 0166):

    python3 blueprint.py website automation DIR --site-name NAME ...
                                            the page of the automation into DIR
    python3 blueprint.py website pages SITE --site-url URL --repository URL
                                            fit every page of SITE, as the hooks do
    python3 blueprint.py website finish SITE --site-url URL [--menu FILE]
                                            the sitemaps and llms.txt of SITE
"""

from __future__ import annotations

import gzip
import hashlib
import html
import json
import os
import posixpath
import re
import shutil
import struct
import subprocess
import tomllib
from collections.abc import Callable, Sequence
from dataclasses import dataclass, field
from itertools import islice
from pathlib import Path
from typing import Any, BinaryIO, NamedTuple
from urllib.parse import quote, unquote, urljoin, urlparse, urlsplit

# ---------------------------------------------------------- the page of the automation


# The page of every website that shows how its repository looks after itself: each
# workflow of .github/workflows/ with the comment at its top, what starts it, which
# of its checks main requires, and the environments and secrets that it uses. The
# hooks write it at every build, so it changes with the workflows. A page of the
# project by the same name, docs/automation.md, takes its place, and
# docs/automation.de.md that of the German version.
AUTOMATION = "automation.md"
# The settings as code, whose required_checks of [branch] main requires.
SETTINGS = ("repository.toml", "repository.project.toml")
# The workflows of the blueprint that only it runs: every job of them asks for
# another repository than the one of the website.
GUARD = re.compile(
    r"\s*(?:\$\{\{\s*)?github\.repository\s*!=\s*'(?P<repository>[^']+)'\s*(?:\}\}\s*)?"
)
# The secrets that a workflow uses; GitHub gives every run GITHUB_TOKEN.
SECRET = re.compile(r"\bsecrets\.(?P<name>[A-Za-z_]\w*)")
GIVEN = frozenset({"GITHUB_TOKEN"})
# The address with which the comment of a workflow of the blueprint ends, which the
# page shows as the origin of the workflow on the websites of other repositories.
BLUEPRINT = "https://github.com/Dennis-Otto/repo-blueprint"
# The marks of Markdown in code that is written as HTML in a line of text. An _ stays:
# it formats nothing inside a word, as in the name of a secret.
MARKS = re.compile(r"[\\`*\[\]|~]")
# What the comment at the top of a workflow names as code, or as an address.
CODE_OR_ADDRESS = re.compile(
    r"(?<!`)`(?P<code>[^`]+)`(?!`)"
    r"|(?P<address>https?://[^\s<>\"'`]*[^\s<>\"'`.,;:!?)])"
)
# The groups of the page, in its order, and the words of the file names of the
# workflows that put one into its group: the first group with such a word, in the
# order of KEYWORDS, takes it. A workflow without one is a check when a push or a
# pull request starts it, maintenance when a schedule does, and a bot otherwise.
GROUPS = ("checks", "releases", "bots", "security", "maintenance")
KEYWORDS = (
    ("security", {"codeql", "dependency", "findings", "fuzz", "osv", "scorecard"}),
    ("security", {"secret", "security", "zizmor"}),
    ("releases", {"deploy", "publish", "register", "release", "rollout", "sbom"}),
    ("bots", {"after", "area", "automerge", "branches", "issue", "pictures"}),
    ("bots", {"renovate", "screenshot", "screenshots", "update", "welcome"}),
    ("maintenance", {"cleanup", "dashboard", "health", "labels", "report"}),
    ("maintenance", {"settings", "translations", "upstream"}),
    ("checks", {"ci", "diagrams", "docs", "downstream", "e2e", "lint", "links"}),
    ("checks", {"mutation", "newest", "properties", "runner", "test", "title"}),
    ("checks", {"variants", "visual", "windows"}),
)
CHANGES = frozenset({"push", "pull_request", "pull_request_target", "merge_group"})
# The headings of the page that are not those of a workflow, by their anchors, the
# same in every language.
SECTIONS = ("required-checks", "at-a-glance", *GROUPS)
# The attribute of the heading of the table of the workflows by which blueprint.py
# site-check knows the page of the hooks from a page of the project with such a heading.
AUTOMATION_MARK = 'data-blueprint-automation="true"'
# The words of the page in each language that it has. The comments of the
# workflows are English on every page.
WORDS: dict[str, dict[str, str]] = {
    "en": {
        "title": "Automation",
        "description": (
            "How {site} looks after itself: its {count} workflows of GitHub Actions, "
            "what starts each one, which checks a pull request needs and which "
            "workflows hold secrets."
        ),
        "intro": (
            "How this repository looks after itself: its {count} workflows of GitHub "
            "Actions, in `.github/workflows/`, check every change, make a release of "
            "what reaches `main`, answer issues and pull requests, look for "
            "vulnerabilities and keep the repository current. The website writes "
            "this page from the workflows at every build, with the comment at the "
            "top of each, so it is always as current as they are."
        ),
        "required-checks": "What a pull request needs",
        "required intro": (
            "A pull request merges into `main` once each of these checks passes, as "
            "the settings in {files} require:"
        ),
        "check of": "{check} of {workflow}",
        "at-a-glance": "At a glance",
        "glance intro": (
            "The times are UTC unless a time zone stands beside one. GitHub starts a "
            "scheduled run when it can: at present "
            "usually hours late, and at busy times not at all."
        ),
        "workflow": "Workflow",
        "when": "When",
        "required": "Required checks",
        "environments": "Environments",
        "secrets": "Secrets",
        "source": "Source",
        "from": "{source}, from the [Repo Blueprint]({blueprint})",
        "checks": "Checks",
        "checks intro": "They check every change before it reaches `main`.",
        "releases": "Releases",
        "releases intro": (
            "They make a signed release of what reaches `main`, deliver it and "
            "verify it as its users can."
        ),
        "bots": "Bots",
        "bots intro": (
            "They answer issues and pull requests, fix what a command can fix and "
            "keep the pull requests moving."
        ),
        "security": "Security",
        "security intro": (
            "They look for vulnerabilities, leaked secrets and risky dependencies."
        ),
        "maintenance": "Maintenance",
        "maintenance intro": (
            "They keep the repository, its settings, its labels and its reports "
            "current."
        ),
        "push": "every push",
        "push to": "every push to {branches}",
        "tags": "every new tag",
        "paths": " that changes certain files",
        "pull request": "every pull request",
        "after": "after a run of {workflows}",
        "after many": "after {count} workflows",
        "on merge_group": "the merge queue",
        "on workflow_dispatch": "by hand",
        "on workflow_call": "when another workflow calls it",
        "on repository_dispatch": "an event that another workflow or an app sends",
        "on issues": "new and changed issues",
        "on issue_comment": "comments",
        "on release": "a release",
        "event": "the event {event}",
        "hourly": "every hour at :{minute}",
        "hours": "every {step} hours at :{minute}",
        "daily": "every day at {time}",
        "weekly": "every {days} at {time}",
        "monthly": "on day {day} of every month at {time}",
        "schedule": "on the schedule {cron}",
        "and": "and",
        "or": "or",
    },
    "de": {
        "title": "Automatisierung",
        "description": (
            "Wie sich {site} selbst pflegt: seine {count} Workflows von GitHub "
            "Actions, was jeden startet, welche Prüfungen ein Pull Request braucht "
            "und welche Workflows Secrets halten."
        ),
        "intro": (
            "Wie sich dieses Repository selbst pflegt: seine {count} Workflows von "
            "GitHub Actions in `.github/workflows/` prüfen jede Änderung, machen ein "
            "Release aus dem, was `main` erreicht, beantworten Issues und Pull "
            "Requests, suchen nach Schwachstellen und halten das Repository aktuell. "
            "Die Website schreibt diese Seite bei jedem Build aus den Workflows, mit "
            "dem englischen Kommentar am Anfang jedes Workflows, und bleibt so immer "
            "auf ihrem Stand."
        ),
        "required-checks": "Was ein Pull Request braucht",
        "required intro": (
            "Ein Pull Request kommt nach `main`, sobald jede dieser Prüfungen "
            "besteht, wie es die Einstellungen in {files} verlangen:"
        ),
        "check of": "{check} aus {workflow}",
        "at-a-glance": "Auf einen Blick",
        "glance intro": (
            "Die Zeiten sind UTC, solange keine Zeitzone daneben steht. GitHub startet "
            "einen geplanten Lauf, wenn es kann: "
            "derzeit meist Stunden später und zu Spitzenzeiten auch gar nicht."
        ),
        "workflow": "Workflow",
        "when": "Wann",
        "required": "Pflichtprüfungen",
        "environments": "Umgebungen",
        "secrets": "Secrets",
        "source": "Quelle",
        "from": "{source}, aus dem [Repo Blueprint]({blueprint})",
        "checks": "Prüfungen",
        "checks intro": "Sie prüfen jede Änderung, bevor sie `main` erreicht.",
        "releases": "Releases",
        "releases intro": (
            "Sie machen aus dem, was `main` erreicht, ein signiertes Release, liefern "
            "es aus und prüfen es so, wie seine Nutzer es können."
        ),
        "bots": "Bots",
        "bots intro": (
            "Sie beantworten Issues und Pull Requests, beheben, was ein Befehl "
            "beheben kann, und bringen die Pull Requests voran."
        ),
        "security": "Sicherheit",
        "security intro": (
            "Sie suchen nach Schwachstellen, verratenen Secrets und riskanten "
            "Abhängigkeiten."
        ),
        "maintenance": "Pflege",
        "maintenance intro": (
            "Sie halten das Repository, seine Einstellungen, seine Labels und seine "
            "Berichte aktuell."
        ),
        "push": "jeder Push",
        "push to": "jeder Push auf {branches}",
        "tags": "jedes neue Tag",
        "paths": ", der bestimmte Dateien ändert",
        "pull request": "jeder Pull Request",
        "after": "nach einem Lauf von {workflows}",
        "after many": "nach {count} Workflows",
        "on merge_group": "die Merge-Queue",
        "on workflow_dispatch": "von Hand",
        "on workflow_call": "wenn ein anderer Workflow ihn aufruft",
        "on repository_dispatch": (
            "ein Ereignis, das ein anderer Workflow oder eine App sendet"
        ),
        "on issues": "neue und geänderte Issues",
        "on issue_comment": "Kommentare",
        "on release": "ein Release",
        "event": "das Ereignis {event}",
        "hourly": "jede Stunde um :{minute}",
        "hours": "alle {step} Stunden um :{minute}",
        "daily": "jeden Tag um {time}",
        "weekly": "jeden {days} um {time}",
        "monthly": "am {day}. jedes Monats um {time}",
        "schedule": "nach dem Zeitplan {cron}",
        "and": "und",
        "or": "oder",
    },
}
# The days of the week as cron counts them, from Sunday.
WEEKDAYS = {
    "en": (
        "Sunday",
        "Monday",
        "Tuesday",
        "Wednesday",
        "Thursday",
        "Friday",
        "Saturday",
    ),
    "de": (
        "Sonntag",
        "Montag",
        "Dienstag",
        "Mittwoch",
        "Donnerstag",
        "Freitag",
        "Samstag",
    ),
}
# The diagrams of the page, which the blueprint shows in its README and on its page of
# the releases: how a repository looks after itself, and from a change to a release. The page shows the pictures that
# scripts/diagrams.sh draws of them, NAME.svg and NAME.dark.svg, NAME.de.svg and
# NAME.de.dark.svg in German, which every repository gets in PICTURES beside this
# file and the website serves in SERVED; the blueprint itself has them in
# docs/images/diagrams/.
DIAGRAMS = ("how-a-repository-looks-after-itself", "from-a-change-to-a-release")
PICTURES = "mkdocs-blueprint-diagrams"
SERVED = "assets/images/automation"
# The title and the description of a diagram in its picture, from its accTitle and
# accDescr, which the text of the picture repeats.
TITLE = re.compile(r"<title\b[^>]*>(?P<text>[^<]*)</title>")
DESC = re.compile(r"<desc\b[^>]*>(?P<text>[^<]*)</desc>")


class Workflow(NamedTuple):
    """A workflow of .github/workflows/, as the page of the automation shows it: its
    file, its name, the paragraphs of the comment at its top, its events with their
    settings, the names of its jobs, which are those of their checks, the
    environments and secrets that it uses, and whether it comes from the blueprint."""

    file: str
    name: str
    about: tuple[str, ...]
    events: dict[str, Any]
    jobs: tuple[str, ...]
    environments: tuple[str, ...]
    secrets: tuple[str, ...]
    blueprint: bool = False

    @property
    def anchor(self) -> str:
        """The anchor of its heading on the page, from the name of its file."""
        slug = re.sub(r"[^a-z0-9]+", "-", Path(self.file).stem.lower()).strip("-")
        return f"{slug}-workflow" if slug in SECTIONS or not slug else slug

    @property
    def group(self) -> str:
        """The group of the page that shows it, one of GROUPS."""
        words = set(re.split(r"[^a-z0-9]+", Path(self.file).stem.lower()))
        for group, keywords in KEYWORDS:
            if words & keywords:
                return group
        if CHANGES & set(self.events):
            return "checks"
        return "maintenance" if "schedule" in self.events else "bots"

    def when(
        self, language: str, anchors: dict[str, str], brief: bool = False
    ) -> list[str]:
        """What starts it, in words: each event once, the workflows after whose run
        it runs linked to their headings, or only counted when brief."""
        words = WORDS[language]
        found: list[str] = []
        for event, value in self.events.items():
            settings = value if isinstance(value, dict) else {}
            changes = settings.get("paths") or settings.get("paths-ignore")
            if event == "schedule":
                phrases = [
                    cron(
                        str(entry.get("cron", "")),
                        language,
                        str(entry.get("timezone") or "UTC"),
                    )
                    for entry in (value if isinstance(value, list) else [])
                    if isinstance(entry, dict)
                ]
            elif event == "push":
                phrases = [
                    pushed(settings, words) + (words["paths"] if changes else "")
                ]
            elif event in ("pull_request", "pull_request_target"):
                phrases = [words["pull request"] + (words["paths"] if changes else "")]
            elif event == "workflow_run" and settings.get("workflows"):
                names = [str(name) for name in settings["workflows"]]
                phrases = [after(names, words, anchors, brief)]
            else:
                phrases = [
                    words.get(f"on {event}") or words["event"].format(event=code(event))
                ]
            for phrase in phrases:
                if phrase not in found:
                    found.append(phrase)
        return found


def after(
    names: list[str], words: dict[str, str], anchors: dict[str, str], brief: bool
) -> str:
    """The workflows after whose run a workflow runs, in words: each linked to its
    heading on the page, or only counted when brief."""
    if brief and len(names) > 1:
        return words["after many"].format(count=len(names))
    linked = [
        f"[{plain(name)}](#{anchors[name]})" if name in anchors else plain(name)
        for name in names
    ]
    return words["after"].format(workflows=listing(linked, words["or"]))


@dataclass
class Automation:
    """The page of the automation in each language, by its path in docs/; the files
    that it is made of, the workflows and the settings, by which the website dates
    it; the pictures of its diagrams that the website serves in SERVED, since they
    are no files of docs/; and the names of the pictures of each diagram that is
    missing, which a page shows without them."""

    pages: dict[str, str] = field(default_factory=dict)
    sources: list[Path] = field(default_factory=list)
    pictures: list[Path] = field(default_factory=list)
    missing: list[list[str]] = field(default_factory=list)


def automation(
    folder: Path,
    docs: Path,
    pictures: Path,
    *,
    site_name: str,
    repository: str,
    default: str,
    further: Sequence[str] = (),
) -> Automation:
    """The page of the automation of the workflows in folder, in default, the
    language of the website, and in each language of further that has WORDS and no
    page of the project in docs. site_name is the name of the website, repository
    the address of its repository, such as https://github.com/owner/name, or "", and
    pictures the folder PICTURES, whose pictures of the diagrams come before those
    of docs/images/diagrams/."""
    root = folder.parent.parent
    settings = [root / ".github" / name for name in SETTINGS]
    settings = [path for path in settings if path.is_file()]
    required: list[str] = []
    for path in settings:
        data = tomllib.loads(path.read_text(encoding="utf-8"))
        required += data.get("branch", {}).get("required_checks", [])
    required = list(dict.fromkeys(required))
    made = Automation(sources=[folder, *settings])
    flows = workflows(folder, urlparse(repository).path.strip("/"))
    names = [path.name for path in settings]
    shown = default if default in WORDS else "en"
    languages = [(AUTOMATION, shown)] + [
        (AUTOMATION.replace(".md", f".{language}.md"), language) for language in further
    ]
    for name, language in languages:
        if language in WORDS and (name == AUTOMATION or not (docs / name).exists()):
            made.pages[name] = automation_page(
                flows,
                required,
                names,
                site_name,
                repository,
                language,
                diagrams(made, docs, pictures, language),
            )
    return made


def diagrams(made: Automation, docs: Path, pictures: Path, language: str) -> list[str]:
    """The diagrams of the page of the automation in language, each as the
    <picture> of its pictures for the light and the dark scheme, as a page of docs/
    shows one, with its title and its description as the text of the picture, or
    "" for one whose pictures are missing, which go into made.missing.

    Those in pictures go into made.pictures, which the website serves in SERVED;
    in the blueprint, which has no such folder, those of docs/images/diagrams/ are
    files of the website already.
    """
    folders = (pictures, docs / "images/diagrams")
    suffix = "" if language == "en" else f".{language}"
    shown = []
    for diagram in DIAGRAMS:
        names = [f"{diagram}{suffix}{scheme}.svg" for scheme in ("", ".dark")]
        folder = next(
            (
                folder
                for folder in folders
                if all((folder / n).is_file() for n in names)
            ),
            None,
        )
        if folder is None:
            made.missing.append(names)
            shown.append("")
            continue
        light, dark = (folder / name for name in names)
        if folder.is_relative_to(docs):
            sources = [path.relative_to(docs).as_posix() for path in (light, dark)]
        else:
            made.pictures += [light, dark]
            sources = [f"{SERVED}/{path.name}" for path in (light, dark)]
        shown.append(picture_of(light, *sources))
    return shown


def picture_of(light: Path, src: str, dark: str) -> str:
    """The <picture> of a diagram, as scripts/diagrams.sh --extract writes it, whose
    text is the title and the description in the picture light."""
    svg = light.read_text(encoding="utf-8")
    parts = [found["text"] for found in (TITLE.search(svg), DESC.search(svg)) if found]
    alt = html.escape(": ".join(html.unescape(part).strip() for part in parts))
    return (
        "<picture>\n"
        f'  <source media="(prefers-color-scheme: dark)" srcset="{dark}">\n'
        f'  <img src="{src}" alt="{alt}">\n'
        "</picture>"
    )


def workflows(folder: Path, repository: str) -> list[Workflow]:
    """The workflows in folder, by the names of their files, without those of which
    no job runs in repository, the owner/name of the website's, such as the checks
    of the kinds of projects in the blueprint itself. A file that is no workflow
    shows by its name alone."""
    # PyYAML, which only this step needs: the others run with Python alone, as
    # blueprint.py does.
    import yaml

    found = []
    for path in sorted(folder.glob("*.y*ml")):
        text = path.read_text(encoding="utf-8")
        try:
            data = yaml.load(text, Loader=getattr(yaml, "CSafeLoader", yaml.SafeLoader))
        except yaml.YAMLError:
            data = None
        data = data if isinstance(data, dict) else {}
        jobs = data.get("jobs")
        jobs = {
            str(key): job
            for key, job in (jobs.items() if isinstance(jobs, dict) else ())
            if isinstance(job, dict)
        }
        if jobs and idle(jobs, repository):
            continue
        # YAML 1.1 reads the key on as true.
        events = data.get(True, data.get("on"))
        if isinstance(events, str):
            events = {events: None}
        elif isinstance(events, list):
            events = dict.fromkeys(map(str, events))
        about = header(text)
        blueprint = bool(about) and about[-1].endswith(BLUEPRINT)
        if blueprint:
            about[-1] = about[-1].removesuffix(BLUEPRINT).rstrip()
        found.append(
            Workflow(
                file=path.name,
                name=str(data.get("name") or path.stem),
                about=tuple(paragraph for paragraph in about if paragraph),
                events=events if isinstance(events, dict) else {},
                jobs=tuple(str(job.get("name") or key) for key, job in jobs.items()),
                environments=tuple(
                    sorted(
                        {name for job in jobs.values() if (name := environment(job))}
                    )
                ),
                secrets=tuple(sorted(set(SECRET.findall(text)) - GIVEN)),
                blueprint=blueprint,
            )
        )
    return found


def idle(jobs: dict[str, dict[str, Any]], repository: str) -> bool:
    """Whether no job of a workflow runs in repository: each asks for another
    repository, or waits only for jobs that don't run."""
    skipped = {key for key, job in jobs.items() if elsewhere(job.get("if"), repository)}
    waiting = True
    while waiting:
        waiting = False
        for key, job in jobs.items():
            needs = job.get("needs") or []
            needs = [needs] if isinstance(needs, str) else list(needs)
            if key not in skipped and needs and set(needs) <= skipped:
                skipped.add(key)
                waiting = True
    return skipped == set(jobs)


def elsewhere(condition: Any, repository: str) -> bool:
    """Whether the condition if: of a job asks for another repository than this
    one, github.repository != 'owner/name' with the name of this one, alone or beside
    others that have to hold as well."""
    text = str(condition or "")
    parts = [text] if "||" in text else text.split("&&")
    return any(
        match["repository"].lower() == repository.lower()
        for part in parts
        if (match := GUARD.fullmatch(part))
    )


def environment(job: dict[str, Any]) -> str:
    """The name of the environment of a job, or an empty one."""
    value = job.get("environment")
    if isinstance(value, dict):
        value = value.get("name")
    return str(value or "")


def header(text: str) -> list[str]:
    """The paragraphs of the comment at the top of a workflow, before its first key
    other than its name; an empty line of the comment ends a paragraph, and the
    lines of its license, SPDX-…, are none."""
    paragraphs: list[str] = []
    lines: list[str] = []
    for line in text.splitlines():
        if line.startswith("#"):
            words = line[1:].strip()
            if words.startswith("SPDX-"):
                continue
            if words:
                lines.append(words)
                continue
        elif line.strip() and not line.startswith("name:"):
            break
        if lines:
            paragraphs.append(" ".join(lines))
            lines = []
    if lines:
        paragraphs.append(" ".join(lines))
    return paragraphs


def pushed(settings: dict[str, Any], words: dict[str, str]) -> str:
    """A push that starts a workflow, in words: to its branches, of a tag, or any."""
    branches = [code(str(branch)) for branch in settings.get("branches") or []]
    if branches:
        return words["push to"].format(branches=listing(branches, words["or"]))
    return words["tags"] if settings.get("tags") else words["push"]


def cron(expression: str, language: str, zone: str = "UTC") -> str:
    """A schedule of cron in the time zone, such as Europe/Berlin, in words, such as
    every Tuesday at 04:40 UTC, or as it is when it says more than its minute, its
    hour and a day of the week or month."""
    words = WORDS[language]
    fields = expression.split()
    if len(fields) == 5 and fields[0].isdigit() and fields[3] == "*":
        minute, hour, day, _, weekday = fields
        at = f"{int(minute):02d}"
        step = re.fullmatch(r"\*/(\d+)", hour)
        every = day == "*" and weekday == "*"
        if hour == "*" and every:
            return words["hourly"].format(minute=at)
        if step and every:
            return words["hours"].format(step=step[1], minute=at)
        time = f"{int(hour):02d}:{at} {plain(zone)}" if hour.isdigit() else ""
        days = weekdays(weekday, language) if weekday != "*" else None
        if time and every:
            return words["daily"].format(time=time)
        if time and day == "*" and days:
            return words["weekly"].format(days=listing(days, words["and"]), time=time)
        if time and day.isdigit() and weekday == "*":
            return words["monthly"].format(day=int(day), time=time)
    named = "" if zone == "UTC" else f" ({plain(zone)})"
    return words["schedule"].format(cron=code(expression)) + named


def weekdays(field: str, language: str) -> list[str]:
    """The days of the week of cron in the field of a schedule, such as 1,3 or 1-5,
    by their names, each once, since 0 and 7 are both Sunday; none for a field that
    names them otherwise, such as MON."""
    days: list[int] = []
    for part in field.split(","):
        bounds = part.split("-")
        if len(bounds) > 2 or not all(b.isdigit() and int(b) <= 7 for b in bounds):
            return []
        days += range(int(bounds[0]), int(bounds[-1]) + 1)
    return [WEEKDAYS[language][day] for day in dict.fromkeys(day % 7 for day in days)]


def listing(items: list[str], conjunction: str) -> str:
    """items in a sentence: A, B or C."""
    if len(items) < 2:
        return "".join(items)
    return f"{', '.join(items[:-1])} {conjunction} {items[-1]}"


def code(value: str) -> str:
    """value as code, in HTML, without a mark that Markdown would format: it reads the
    text between two tags in a line, such as the ** of release/** and v**, and a | in
    a table starts the next cell."""
    return f"<code>{MARKS.sub(entity, html.escape(value, quote=False))}</code>"


def plain(value: str) -> str:
    """value as text of Markdown, without a mark that would format it, and without a |
    that would start the next cell of a table."""
    text = re.sub(r"([\\`*_{}\[\]#])", r"\\\1", html.escape(value, quote=False))
    return text.replace("|", "&#124;")


def entity(match: re.Match[str]) -> str:
    """A mark of Markdown as an entity of HTML, which shows it as it is."""
    return f"&#{ord(match[0])};"


def prose(text: str, language: str) -> str:
    """A paragraph of the comment of a workflow as a paragraph of HTML, with its
    `code` as code and its addresses as links, and in English on a page of another
    language (WCAG 3.1.2). The comment is no Markdown: a ```mermaid at the start of
    a line of it would start a block of code."""
    parts = []
    last = 0
    for match in CODE_OR_ADDRESS.finditer(text):
        parts.append(html.escape(text[last : match.start()], quote=False))
        if match["code"] is not None:
            parts.append(code(match["code"]))
        else:
            address = match["address"]
            parts.append(f'<a href="{html.escape(address)}">{html.escape(address)}</a>')
        last = match.end()
    parts.append(html.escape(text[last:], quote=False))
    english = "" if language == "en" else ' lang="en"'
    return f"<p{english}>{''.join(parts)}</p>"


def automation_page(
    flows: list[Workflow],
    required: list[str],
    settings: list[str],
    site_name: str,
    repository: str,
    language: str,
    shown: list[str],
) -> str:
    """The page of the automation in language, as Markdown, of the website site_name
    of the repository at the address repository: what the workflows do, with the
    diagrams shown, what a pull request needs by the files of settings in
    .github/ that require it, a table of what starts each, and each workflow in its
    group."""
    words = WORDS[language]
    overview, release = shown
    count = len(flows)
    anchors = {flow.name: flow.anchor for flow in flows}
    providers: dict[str, Workflow] = {}
    for flow in flows:
        for job in flow.jobs:
            providers.setdefault(job, flow)
    description = words["description"].format(site=site_name, count=count)
    lines = [
        "---",
        f"description: {json.dumps(description, ensure_ascii=False)}",
        "---",
        "",
        f"# {words['title']}",
        "",
        words["intro"].format(count=count),
        "",
    ]
    if overview:
        lines += [overview, ""]
    if required:
        lines += [f"## {words['required-checks']} {{#required-checks}}", ""]
        files = listing([f"`.github/{name}`" for name in settings], words["and"])
        lines += [words["required intro"].format(files=files), ""]
        for check in required:
            provider = providers.get(check)
            lines.append(
                "- "
                + (
                    words["check of"].format(
                        check=code(check),
                        workflow=f"[{plain(provider.name)}](#{provider.anchor})",
                    )
                    if provider
                    else code(check)
                )
            )
        lines.append("")
    groups = {
        group: [flow for flow in flows if flow.group == group] for group in GROUPS
    }
    lines += [f"## {words['at-a-glance']} {{#at-a-glance {AUTOMATION_MARK}}}", ""]
    lines += [words["glance intro"], ""]
    lines += [f"| {words['workflow']} | {words['when']} |", "| --- | --- |"]
    for flow in (flow for group in GROUPS for flow in groups[group]):
        when = ", ".join(flow.when(language, anchors, brief=True))
        lines.append(f"| [{plain(flow.name)}](#{flow.anchor}) | {when} |")
    lines.append("")
    for group in GROUPS:
        if not groups[group]:
            continue
        lines += [f"## {words[group]} {{#{group}}}", "", words[f"{group} intro"], ""]
        if group == "releases" and release:
            lines += [release, ""]
        for flow in groups[group]:
            lines += [f"### {plain(flow.name)} {{#{flow.anchor}}}", ""]
            for paragraph in flow.about:
                lines += [prose(paragraph, language), ""]
            path = f".github/workflows/{flow.file}"
            source = (
                f"[`{path}`]({repository}/blob/HEAD/{path})"
                if repository
                else f"`{path}`"
            )
            if flow.blueprint and repository != BLUEPRINT:
                source = words["from"].format(source=source, blueprint=BLUEPRINT)
            facts = (
                ("when", ", ".join(flow.when(language, anchors))),
                (
                    "required",
                    ", ".join(code(job) for job in flow.jobs if job in required),
                ),
                ("environments", ", ".join(map(code, flow.environments))),
                ("secrets", ", ".join(map(code, flow.secrets))),
                ("source", source),
            )
            lines += [f"- **{words[key]}:** {value}" for key, value in facts if value]
            lines.append("")
    return "\n".join(lines)


# ------------------------------------------------------------- the pages of the website

# The steps that fit each page of the website once the generator wrote its HTML: the
# diagrams of its ```mermaid blocks, which the search leaves out, the pictures that it
# shows from main of its own repository from the checkout, pictures that follow the
# scheme the reader picks, videos in place of GIFs, pictures that load as the reader
# comes to them, no badges, a description of its own, the full addresses of its
# versions in other languages, the preview of the repository on its home page and the
# version of the latest release in the link to the repository. The hooks of MkDocs take
# them while MkDocs writes each page; `blueprint.py website pages` takes them over the
# pages of site/ for a generator that runs no hooks of MkDocs (decision 0166).

# The tags of HTML that the steps read; a value in quotes may hold a >.
TAG = r"(?:[^>\"']|\"[^\"]*\"|'[^']*')*"
IMAGE = re.compile(rf"<img\b{TAG}>", re.I)
SOURCE = re.compile(rf"<source\b{TAG}>", re.I)
PICTURE = re.compile(
    rf"<picture\b{TAG}>(?P<inside>(?:(?!</picture>).)*?)</picture>", re.S | re.I
)
ATTRIBUTE = re.compile(
    r"(?P<name>[^\s=/>\"']+)"
    r"(?:\s*=\s*(?:\"(?P<double>[^\"]*)\"|'(?P<single>[^']*)'|(?P<bare>[^\s>\"']+)))?"
)
# The endings of the address of a picture that Material shows in one scheme alone.
SCHEMES = ("#only-light", "#only-dark")
# A file of docs/ in a further language, such as images/diagrams/NAME.de.svg, which
# the i18n plugin serves for the pages of that language without its suffix, at
# de/images/diagrams/NAME.svg.
LOCALIZED = re.compile(
    r"(?P<path>.+)\.(?P<language>[a-z]{2}(?:[-_][A-Za-z]{2,4})*)(?P<ending>\.[^./]+)"
)
# The start of an SVG, whose root names its width and height, in the bytes that are
# read of it.
SVG_HEAD = 1024
SVG_ROOT = re.compile(rb"\s*(?:<\?xml[^>]*>\s*)?<svg\s[^>]*")
SVG_LENGTHS = tuple(
    re.compile(rb"\s" + name + rb"\s*=\s*([\"'])(?P<length>\d+(?:\.\d+)?)(?:px)?\1")
    for name in (b"width", b"height")
)
# The markers of the header of the frame of a JPEG, which holds its size: C0 to CF,
# without those for its tables (C4, CC) and C8, which none has.
JPEG_FRAMES = frozenset(range(0xC0, 0xD0)) - {0xC4, 0xC8, 0xCC}
# The pictures beside a video, NAME.webp or NAME.png, that show until it plays.
POSTERS = (".webp", ".png")
# A screenshot as a WebP without any loss is half as large as its PNG, which GitHub
# shows and the screenshot bot renews. The website shows that WebP in place of a PNG
# from HEAVY bytes on, as LIGHTER beside it, in the modes of Pillow that a WebP holds
# without a loss, and up to the longest side that it can have.
HEAVY = 10_000
LIGHTER = ".webp"
LOSSLESS_MODES = frozenset({"1", "L", "LA", "P", "RGB", "RGBA"})
LONGEST_WEBP = 16_383
# The width that an <img> names, as a browser reads it: a number, which with a % is a
# part of the column, and nothing of what follows, such as the px of 396px.
NAMED_WIDTH = re.compile(r"\s*(?P<number>\d+(?:\.\d+)?)(?P<percent>%?)")
# A picture of the repository that a page shows from main, as a README names it so
# that it shows wherever the README does, such as on PyPI or in the store of an app:
# github.com/OWNER/NAME/raw/main/PATH, its blob/main/PATH?raw=true, and
# raw.githubusercontent.com/OWNER/NAME/main/PATH, also from HEAD or refs/heads/main.
# The website serves it from the checkout, in this folder, so that a pull request
# that adds a screenshot shows it on the website too: the privacy plugin would
# download it from main, which doesn't have it before the merge.
CHECKOUT = "assets/images/repository"
BRANCHES = ("main", "HEAD")
# Whether git tracks a file, which main then has once the change is merged: git
# lists the path that follows, as it is, or nothing.
TRACKED = ("git", "--literal-pathspecs", "ls-files", "-z", "--")
# The characters of a path that its address on the website keeps as they are.
UNQUOTED = "/@+:"
# The diagrams that a page still draws live, from a ```mermaid block, whose sources
# the search leaves out: a search for "token" would show "flowchart LR admin([..."
# as its text.
MERMAID_BLOCK = re.compile(r'<pre class="mermaid"(?=>)')
# The badges of a README, such as those of shields.io, of a workflow or of the
# Scorecard: the website shows none. The privacy plugin would download each once,
# as the build sees it, so the website would show a status that is long gone. A
# button whose address names badges, such as those of My Home Assistant at
# .../badges/hacs_repository.svg, shows no status and stays.
BADGE = re.compile(
    r"https?://(?:img\.shields\.io/|api\.reuse\.software/badge/"
    r"|[^\s\"'<>]*/badge(?:\.svg)?(?=$|[?#]))",
    re.I,
)
LINKED_IMAGE = re.compile(rf"<a\b{TAG}>\s*(?P<image><img\b{TAG}>)\s*</a>", re.I)
EMPTY = re.compile(rf"<p\b{TAG}>\s*</p>\n?")
# The first paragraph of a page, from which a page without a description in its
# front matter takes the description that search engines and preview cards show, of
# DESCRIPTION characters at most. A paragraph of links alone, such as the line that
# leads to the version in another language, describes nothing.
LINK = re.compile(r"<a\b[^>]*>.*?</a>", re.S)
PARAGRAPH = re.compile(r"<p>(?P<inside>(?:(?!</p>).)*?)</p>", re.S)
DESCRIPTION = 160
# The designed preview of the repository, which GitHub shows for a link to it, where
# the website serves it, and the tags of the head that name the picture of a preview
# card, which the home page of each language takes from it instead of the card that
# the social plugin drew: that one shows the name of the website twice and cuts its
# description. The inner pages keep their cards, whose titles are their own, and the
# home page keeps the text of its picture (og:image:alt and twitter:image:alt), which
# names the project as the preview does.
PREVIEW = ".github/social-preview.png"
SERVED_PREVIEW = "assets/images/social-preview.png"
PREVIEW_TAG = re.compile(
    rf'<meta\b(?={TAG}\bproperty="(?:og:image(?::(?!alt")\w+)?|twitter:image)")'
    rf"{TAG}>\n?",
    re.I,
)
TWITTER_CARD = 'property="twitter:card"'
# The tag that keeps a page out of search engines, which the steps give the head of a
# page that no search engine lists.
UNLISTED = '<meta name="robots" content="noindex, follow">'
# The links in the head of a page, such as those to its versions in other languages.
HEAD_LINK = re.compile(rf"<link\b{TAG}>", re.I)
# The search index of every language, which the search plugin writes, and beside it
# that of each language, which the hooks write: search/search_index.de.json.
SEARCH_INDEX = "search/search_index.json"
# The script in the head of a page that decides over two requests of Material, before
# the scripts of the website run, and leaves every other request as it is (decision
# 1475).
#
# Material asks for the search index of every language, every, as soon as its script
# runs. That is the largest file of a page, up to 720 KB, and few readers search, so
# the request waits until the reader goes to the search: with the keyboard, with a
# finger or with the pointer, or at once on a page that a search led to, whose address
# has the words to mark (h) or to search for (q). It then asks for own, the index of
# the language of the page.
#
# Material also asks for the sitemap of each language, to lead its language switch to
# the same page; the switch names that page already, so nobody needs the answer and
# the request never leaves, except with navigation.instant, which reads the sitemap.
SEARCH_SCRIPT = (
    "<script>(function(){{"
    "var a=new URL({every},location.href).href,b=new URL({own},location.href).href,"
    "p=XMLHttpRequest.prototype,o=p.open,s=p.send,"
    "w=/[?&][hq]=/.test(location.search),q=[];"
    "p.open=function(m,u){{"
    "var r=[].slice.call(arguments),h=new URL(String(u),location.href).href,"
    'c=document.getElementById("__config");'
    "this.asks=h===a?1:/\\/sitemap\\.xml$/.test(h)&&c&&"
    '!/"navigation\\.instant/.test(c.textContent)?2:0;'
    "if(h===a)r[1]=b;return o.apply(this,r)}};"
    "p.send=function(){{var t=this,r=arguments;"
    "if(t.asks===1&&!w)q.push(function(){{s.apply(t,r)}});"
    "else if(t.asks!==2)return s.apply(t,r)}};"
    '["focusin","pointerdown","pointerover"].forEach(function(n){{'
    "document.addEventListener(n,function(e){{"
    'if(!w&&e.target.closest&&e.target.closest(".md-search,[for=__search]")){{'
    "w=true;q.forEach(function(f){{f()}})}}}})}})"
    "}})()</script>"
)
# What a page is worth to the search follows from the last part of its path: the search
# of Material counts a word of a title a thousand times that of a text, so that a search
# for "install" found the titles of three decision records before the guide. The pages
# that a reader needs first come before the others, and what is for the maintainers, the
# decision records among them, comes after every other page, also with its titles.
FIRST_PAGES = frozenset(
    {"getting-started", "install", "installation", "setup", "guide", "help"}
    | {"how-it-works", "shared-display", "usage", "faq", "troubleshooting"}
)
LAST_PAGES = frozenset({"automation", "changelog", "development", "roadmap"})
FIRST, LAST = 2, 0.0003
# The dialog of the search in the header of Material, which has no name of its own, so
# that a screen reader announces a dialog and not which one (WCAG 4.1.2); the name of
# its input is that of the search in the language of the page.
SEARCH_DIALOG = re.compile(
    r'(?P<dialog><div class="md-search" data-md-component="search" role="dialog")>'
    r'(?=(?:(?!</form>).)*?<input\b[^>]*\baria-label="(?P<name>[^"]*)")',
    re.S,
)
# The pictures and the videos of a page, and how many of them, from its top, may show
# before a reader scrolls: a logo and the pair of pictures for the two schemes.
MEDIA = re.compile(
    rf"<picture\b{TAG}>.*?</picture>|<(?P<name>img|video)\b{TAG}>", re.S | re.I
)
AHEAD = 3
# What the plugin glightbox writes into the head of every page, in which its script
# holds up the first paint: its stylesheet, its script and its rules, and at the end of
# the page the script that starts it. LIGHTBOX is a picture that it opens enlarged.
LIGHTBOX_STYLESHEET = re.compile(
    rf'<link\b(?={TAG}\bhref="[^"]*/glightbox\.min\.css"){TAG}>', re.I
)
LIGHTBOX_SCRIPT = re.compile(
    rf'<script\b(?={TAG}\bsrc="[^"]*/glightbox\.min\.js"){TAG}></script>', re.I
)
LIGHTBOX_RULES = re.compile(r'<style id="glightbox-style">.*?</style>', re.S)
LIGHTBOX_START = re.compile(r'<script id="init-glightbox">.*?</script>', re.S)
LIGHTBOX = re.compile(
    rf'<\w+\b(?={TAG}\bclass="(?:[^"]*\s)?glightbox[\s"]){TAG}>', re.I
)
# The link to the repository in the header of Material, whose attribute
# data-md-component="source" has the script of Material ask the API of GitHub for the
# numbers of the repository, once in each session: that failed on a website without a
# release, and a network that many share hit the limit of the API. The steps take the
# attribute away and write the version of the latest release into the link, read from
# git at the build.
SOURCE_LINK = re.compile(
    r'(?P<link><a\b[^>]*?\bclass="md-source")\s+data-md-component="source"'
    r'(?P<name>[^>]*>.*?<div class="md-source__repository">.*?)(?=\s*</div>)',
    re.S,
)
# A stable version as release-please writes it, such as 1.2.0 and not 1.3.0-beta.1.
STABLE = re.compile(r"\d+\.\d+\.\d+")
# The newest stable release before the commit of the build, such as v1.2.0 and not
# v1.3.0-beta.1, by the tag that git describes it with.
NEWEST_RELEASE = (
    "git",
    "describe",
    "--tags",
    "--abbrev=0",
    "--match",
    "v[0-9]*",
    "--exclude",
    "*-*",
)
# The content of a page in the theme of Material, which the steps over site/ fit, and
# the description in the head of a page.
ARTICLE = '<article class="md-content__inner'
ARTICLE_END = "</article>"
HTML_TAG = re.compile(rf"<html\b{TAG}>", re.I)
META_DESCRIPTION = re.compile(rf'<meta\b(?={TAG}\bname="description"){TAG}>', re.I)
# The front matter of a page in docs/, whose description and robots the steps over
# site/ read.
FRONT_MATTER = re.compile(r"\A-{3}[ \t]*\n(?P<yaml>.*?)\n(?:\.{3}|-{3})[ \t]*\n", re.S)


@dataclass
class Where:
    """Where a page is: its folder on the website and that of its source, the name
    of the folder of the sources, and the files of the website by their paths on it,
    each with the path of the file that it is made from.

    For the pictures from the checkout: the repository of the website on GitHub,
    OWNER/NAME or "", the folder of its checkout, None where nothing may serve from
    it, and the path of the page's source, which a warning names. What the steps take
    from the checkout goes into served, by its path on the website, with the path of
    its file, and what they warn about into warnings, which fail a strict build.
    """

    folder: str
    source: str
    docs: str
    found: dict[str, str]
    repository: str = ""
    root: Path | None = None
    page: str = ""
    served: dict[str, str] = field(default_factory=dict)
    warnings: list[str] = field(default_factory=list)
    # Makes the WebP of the PNG at a path and tells its path, or None for one that stays
    # as it is; None where nothing can make one, such as without Pillow.
    lighter: Callable[[str], str | None] | None = None

    def find(self, src: str) -> str | None:
        """The path on the website of the file that src names, when the website has
        that file.

        MkDocs leads the path of a picture of Markdown from the page on the website,
        but leaves that of HTML as the source names it: from the folder of its
        source, which for guide.de.md in de/ is not the folder of the page, or from
        the root of the repository, as a README names docs/images/NAME.png. A
        picture in a further language, docs/images/NAME.de.png, is the one that the
        i18n plugin serves for the pages of that language, at de/images/NAME.png.
        """
        bases = [(src, self.folder), (src, self.source)]
        if src.startswith(f"{self.docs}/"):
            bases.append((src.removeprefix(f"{self.docs}/"), ""))
        for moved in (False, True):
            for path, folder in bases:
                target = local(path, folder, self.found, moved=moved)
                if target is not None:
                    return target
        return None

    def address(self, src: str) -> str:
        """src as the page on the website reaches its file, with its ending such as
        #only-dark; src as it is when the website lacks that file."""
        target = self.find(src)
        if target is None or local(src, self.folder, self.found) is not None:
            return src
        ending = re.search(r"[?#].*", src)
        return relative(target, self.folder) + (ending[0] if ending else "")


def fit_content(html_text: str, where: Where) -> tuple[str, int]:
    """Fit the content of a page to the website: the diagrams of its ```mermaid
    blocks, which the search leaves out, no badges, the pictures that it shows from
    main of its own repository from the checkout, pictures that follow the scheme
    the reader picks, such as those of its diagrams, videos in place of GIFs, a WebP
    without a loss in place of a large PNG, and pictures that load as the reader comes
    to them. The content, and the number of the ```mermaid blocks that it draws live."""
    html_text, diagrams = MERMAID_BLOCK.subn(r"\g<0> data-search-exclude", html_text)
    html_text = without_badges(html_text)
    html_text = from_checkout(html_text, where)
    html_text = PICTURE.sub(lambda m: themed(m, where), html_text)
    html_text = IMAGE.sub(lambda m: video(m[0], where), html_text)
    html_text = lazy(html_text, where)
    return IMAGE.sub(lambda m: lighter(m[0], where), html_text), diagrams


def attributes(tag: str) -> dict[str, str | None]:
    """The attributes of a tag of HTML by their names, each with its value as the
    tag has it; None for one without a value, such as controls."""
    inside = re.sub(r"^<[\w-]+|/?>$", "", tag)
    found: dict[str, str | None] = {}
    for match in ATTRIBUTE.finditer(inside):
        values = (match["double"], match["single"], match["bare"])
        found[match["name"].lower()] = next((v for v in values if v is not None), None)
    return found


def element(name: str, attrs: dict[str, str | None]) -> str:
    """The opening tag of an element of HTML with these attributes."""
    parts = [name]
    for key, value in attrs.items():
        parts.append(
            key if value is None else f'{key}="{value.replace(chr(34), "&quot;")}"'
        )
    return f"<{' '.join(parts)}>"


def local(
    src: str, folder: str, found: dict[str, str], *, moved: bool = False
) -> str | None:
    """The path on the website of the file that src names from a page in folder,
    when the website has that file; with moved, of the file in a further language
    that the i18n plugin serves without its suffix, such as images/NAME.de.svg at
    de/images/NAME.svg."""
    path = src.split("#")[0].split("?")[0]
    if not path or re.match(r"[a-z][a-z0-9+.-]*:|/", path, re.I):
        return None
    target = posixpath.normpath(posixpath.join(folder, path))
    localized = LOCALIZED.fullmatch(target) if moved else None
    if localized is not None:
        target = f"{localized['language']}/{localized['path']}{localized['ending']}"
    return target if target in found else None


def relative(target: str, folder: str) -> str:
    """The address of a file of the website from a page in folder."""
    return posixpath.relpath(target, folder or ".")


def repository_of(repo_url: str) -> str:
    """The repository of the website on GitHub, OWNER/NAME, from its repo_url; ""
    for a repository elsewhere or none."""
    address = urlsplit(repo_url)
    name = address.path.strip("/").removesuffix(".git")
    if address.scheme in ("http", "https") and address.hostname == "github.com":
        return name if name.count("/") == 1 else ""
    return ""


def path_on_main(url: str, repository: str) -> str | None:
    """The path in the repository of the file that url shows from main of the
    website's own repository on GitHub, OWNER/NAME, such as screenshots/settings.png;
    None for any other address, and for a path out of the repository. url is as the
    tag of HTML has it, such as with &amp; for &."""
    address = urlsplit(html.unescape(url))
    segments = address.path.split("/")[1:]
    if address.scheme != "https":
        return None
    if address.hostname == "github.com" and segments[2:3] == ["raw"]:
        rest = segments[3:]
    elif address.hostname == "github.com" and segments[2:3] == ["blob"]:
        rest = segments[3:] if "raw=true" in address.query.split("&") else []
    elif address.hostname == "raw.githubusercontent.com":
        rest = segments[2:]
    else:
        return None
    if not repository or "/".join(segments[:2]).lower() != repository.lower():
        return None
    if rest[:2] == ["refs", "heads"]:
        rest = rest[2:]
    if len(rest) < 2 or rest[0] not in BRANCHES:
        return None
    path = posixpath.normpath(unquote("/".join(rest[1:])))
    return None if path in (".", "..") or path.startswith(("../", "/")) else path


def tracked(root: Path, path: str) -> bool | None:
    """Whether git tracks the file at path in the repository at root, so that main
    has it once the change is merged; None without git or outside a repository,
    where nothing can tell."""
    try:
        listed = subprocess.run(
            (*TRACKED, path),
            cwd=root,
            capture_output=True,
            check=False,
            text=True,
            encoding="utf-8",
        )
    except OSError:
        return None
    return bool(listed.stdout) if listed.returncode == 0 else None


def servable(root: Path, path: str) -> tuple[bool | None, bool]:
    """Whether git tracks path in the repository at root, as tracked() tells, and
    whether the website may serve it: a file that git tracks, inside the
    repository, so that no symbolic link publishes a file from outside it."""
    known = tracked(root, path)
    source = (root / path).resolve()
    inside = source.is_file() and source.is_relative_to(root.resolve())
    return known, bool(known) and inside


def serve(path: str, root: Path, where: Where) -> None:
    """Serve the file at path in the repository at root on the website, in CHECKOUT,
    with the video and the posters beside a GIF that git tracks, which the website
    shows in its place.

    Each file of the website is named by its path there, so that it takes the
    place of no file of docs/, whose path in docs/ may be the same.
    """
    names = [path]
    if path.lower().endswith(".gif"):
        stem = path[: -len(".gif")]
        beside = (f"{stem}{ending}" for ending in (".mp4", *POSTERS))
        names += [name for name in beside if servable(root, name)[1]]
    for name in names:
        where.served[f"{CHECKOUT}/{name}"] = str(root / name)
        where.found[f"{CHECKOUT}/{name}"] = str(root / name)


def checked_out(url: str, where: Where) -> str:
    """The address from the page of the picture that url shows from main of the
    website's own repository, as the website serves it from the checkout: a file
    of docs/ as the website has it, any other one in CHECKOUT, once git tracks it.

    url stays as it is for any other picture, and without git or a checkout, which
    the privacy plugin then downloads; one that git doesn't track warns, which fails
    a strict build, as main would lack it once the change is merged.
    """
    path = path_on_main(url, where.repository)
    if path is None or where.root is None:
        return url
    target = where.find(path) if path.startswith(f"{where.docs}/") else None
    if target is None:
        target = f"{CHECKOUT}/{path}"
    if target not in where.found:
        known, allowed = servable(where.root, path)
        if known is None:
            return url
        if not allowed:
            where.warnings.append(
                f"{where.page} shows {url}, a file that git doesn't track in "
                "the repository, so that the picture would be missing on main: add "
                "it with git add, or correct its address."
            )
            return url
        serve(path, where.root, where)
    fragment = urlsplit(url).fragment
    address = quote(relative(target, where.folder), safe=UNQUOTED)
    return address + (f"#{fragment}" if fragment else "")


def from_checkout(html_text: str, where: Where) -> str:
    """Show the pictures that the page shows from main of its own repository, in
    <img> and in each candidate of the srcset of a <source>, from the checkout."""

    def candidates(srcset: str) -> str:
        shown = []
        for candidate in srcset.split(","):
            words = candidate.split()
            if words:
                words[0] = checked_out(words[0], where)
            shown.append(" ".join(words))
        return ", ".join(shown)

    def tag(match: re.Match[str], name: str, key: str) -> str:
        attrs = attributes(match[0])
        value = attrs.get(key)
        if not value:
            return match[0]
        changed = candidates(value) if key == "srcset" else checked_out(value, where)
        if changed == value:
            return match[0]
        return element(name, {**attrs, key: changed})

    html_text = IMAGE.sub(lambda m: tag(m, "img", "src"), html_text)
    return SOURCE.sub(lambda m: tag(m, "source", "srcset"), html_text)


def themed(match: re.Match[str], where: Where) -> str:
    """Show a <picture> with a picture for each scheme as two pictures.

    GitHub picks the picture of <source media="(prefers-color-scheme: dark)"> by the
    scheme of the reader's system, but the reader of the website can switch it, which
    a <picture> doesn't follow. The website shows each picture with #only-light or
    #only-dark, which Material shows in that scheme alone, and the other one never
    loads. A path from the source of the page, or from the root of the repository
    as a README names docs/images/NAME.png, leads to the same picture on the
    website. Any other <picture> stays as it is.
    """
    image = IMAGE.search(match["inside"])
    if image is None:
        return match[0]
    attrs = attributes(image[0])
    chosen = {"light": attrs.get("src"), "dark": None}
    for source in SOURCE.finditer(match["inside"]):
        source_attrs = attributes(source[0])
        media = re.sub(r"\s+", "", source_attrs.get("media") or "")
        named = re.fullmatch(r"\(prefers-color-scheme:(light|dark)\)", media)
        srcset = (source_attrs.get("srcset") or "").split(",")[0].split()
        if named and srcset:
            chosen[named[1]] = srcset[0]
    if not chosen["light"] or not chosen["dark"]:
        return match[0]
    pictures = []
    for scheme, ending in zip(("light", "dark"), SCHEMES, strict=True):
        src = where.address(str(chosen[scheme]).split("#")[0])
        pictures.append(element("img", {**attrs, "src": src.split("#")[0] + ending}))
    return "".join(pictures)


def size(path: str) -> tuple[int, int] | None:
    """The width and the height of a PNG, a GIF, a WebP or a JPEG, from its first
    bytes, or of an SVG that names them in pixels at the start of its root, as the
    pictures of the diagrams do."""
    with open(path, "rb") as file:
        head = file.read(SVG_HEAD)
        if head.startswith(b"\xff\xd8"):
            return jpeg_size(file)
    root = SVG_ROOT.match(head)
    if root is not None:
        return svg_size(root[0])
    head = head[:30]
    if head.startswith(b"\x89PNG\r\n\x1a\n") and head[12:16] == b"IHDR":
        width, height = struct.unpack(">II", head[16:24])
        return width, height
    if head[:6] in (b"GIF87a", b"GIF89a"):
        width, height = struct.unpack("<HH", head[6:10])
        return width, height
    if head[:4] != b"RIFF" or head[8:12] != b"WEBP" or len(head) < 30:
        return None
    # The three kinds of WebP: lossy, lossless, and extended, such as an animation.
    chunk = head[12:16]
    if chunk == b"VP8 ":
        width, height = struct.unpack("<HH", head[26:30])
        return width & 0x3FFF, height & 0x3FFF
    if chunk == b"VP8L":
        bits = int.from_bytes(head[21:25], "little")
        return (bits & 0x3FFF) + 1, (bits >> 14 & 0x3FFF) + 1
    if chunk == b"VP8X":
        width = int.from_bytes(head[24:27], "little") + 1
        return width, int.from_bytes(head[27:30], "little") + 1
    return None


def jpeg_size(file: BinaryIO) -> tuple[int, int] | None:
    """The width and the height of an open JPEG, from the header of its frame, before
    which it may hold others of any length, such as a small preview; None for one that
    ends before it."""
    file.seek(2)
    while len(start := file.read(9)) == 9:
        marker, length, height, width = struct.unpack(">2sHxHH", start)
        if marker[0] == 0xFF and marker[1] in JPEG_FRAMES:
            return width, height
        file.seek(length + 2 - len(start), os.SEEK_CUR)
    return None


def svg_size(root: bytes) -> tuple[int, int] | None:
    """The width and the height that the root of an SVG names in pixels."""
    lengths = [length.search(root) for length in SVG_LENGTHS]
    if lengths[0] is None or lengths[1] is None:
        return None
    return round(float(lengths[0]["length"])), round(float(lengths[1]["length"]))


def video(tag: str, where: Where) -> str:
    """Show a GIF with a video beside it, NAME.mp4, as that video.

    GitHub shows the GIF, the website the video, which is a third of its size and
    loads only once the reader scrolls to it: the script of the blueprint plays it
    while it is in view, muted and in a loop as the GIF, and the reader can pause it.
    NAME.webp or NAME.png beside it shows until it plays, and the text of the GIF
    names it.

    The video stands where the GIF stood: in the scheme alone that its address names,
    which the stylesheet of the blueprint hides in the other one, and as wide as the
    width that its <img> names; the size of the file gives its shape until it loads.
    """
    attrs = attributes(tag)
    src = attrs.get("src") or ""
    target = where.find(src)
    folder, found = where.folder, where.found
    if target is None or not target.lower().endswith(".gif"):
        return tag
    stem = target[: -len(".gif")]
    if f"{stem}.mp4" not in found:
        return tag
    only = next((ending[1:] for ending in SCHEMES if src.endswith(ending)), None)
    shown: dict[str, str | None] = {
        "class": f"blueprint-video blueprint-{only}" if only else "blueprint-video",
        "src": relative(f"{stem}.mp4", folder),
    }
    poster = next((f"{stem}{end}" for end in POSTERS if f"{stem}{end}" in found), None)
    if poster is not None:
        shown["poster"] = relative(poster, folder)
    dimensions = size(found[target])
    if dimensions is not None:
        shown["width"], shown["height"] = map(str, dimensions)
    named = NAMED_WIDTH.match(attrs.get("width") or "")
    if named is not None:
        shown["style"] = f"width:{named['number']}{named['percent'] or 'px'}"
    for flag in ("controls", "muted", "loop", "playsinline"):
        shown[flag] = None
    # The poster waits as well, in a browser that knows it for a video.
    shown["preload"], shown["loading"] = "none", "lazy"
    for name, shown_as in (("alt", "aria-label"), ("title", "title")):
        if attrs.get(name):
            shown[shown_as] = attrs[name]
    return f"{element('video', shown)}</video>"


def lazy(html_text: str, where: Where) -> str:
    """Load the pictures of a page as the reader comes to them.

    The first picture loads first, as the largest part of the page that a reader
    sees at once; every other one waits until it comes near the screen, and one for
    the other scheme never comes. A picture of the website gets its width and height,
    as shaped() names them, and so does each <source> of a <picture>, so that the page
    doesn't shift while it loads. A picture that says how it loads stays as it is.
    """
    first = True

    def load(match: re.Match[str]) -> str:
        nonlocal first
        attrs = attributes(match[0])
        was_first, first = first, False
        if "loading" in attrs:
            return match[0]
        src = attrs.get("src") or ""
        target = where.find(src)
        if target is not None:
            attrs["src"] = src = where.address(src)
        shaped(attrs, target, where)
        if was_first and not src.endswith(SCHEMES):
            attrs["fetchpriority"] = "high"
        else:
            attrs["loading"] = "lazy"
            attrs["decoding"] = "async"
        return element("img", attrs)

    def named(match: re.Match[str]) -> str:
        # A browser takes the shape of the picture from the <source> that it picks,
        # such as the tall one for a phone, before the picture is there.
        attrs = attributes(match[0])
        chosen = (attrs.get("srcset") or "").split(",")[0].split()
        shaped(attrs, where.find(chosen[0]) if chosen else None, where)
        return element("source", attrs)

    html_text = IMAGE.sub(load, html_text)
    return SOURCE.sub(named, html_text)


def shaped(attrs: dict[str, str | None], target: str | None, where: Where) -> None:
    """Give a picture whose file the website has at target the attributes width and
    height, so that the page keeps its place while it loads: those of the file, or
    with the width in pixels that the page names the height that belongs to it."""
    if target is None or "height" in attrs:
        return
    dimensions = size(where.found[target])
    if dimensions is None or 0 in dimensions:
        return
    width, height = dimensions
    if "width" in attrs:
        named = NAMED_WIDTH.match(attrs["width"] or "")
        if named is None or named["percent"]:
            return
        attrs["height"] = str(round(float(named["number"]) * height / width))
    else:
        attrs["width"], attrs["height"] = str(width), str(height)


def lighter(tag: str, where: Where) -> str:
    """Show the WebP of a PNG of the website in its place, at NAME.png.webp beside it,
    when where can make one; the PNG stays on the website for every link to it."""
    attrs = attributes(tag)
    src = attrs.get("src") or ""
    target = where.find(src)
    if where.lighter is None or target is None or not target.lower().endswith(".png"):
        return tag
    shown = f"{target}{LIGHTER}"
    if shown not in where.found:
        made = where.lighter(where.found[target])
        if made is None:
            return tag
        where.served[shown] = where.found[shown] = made
    address, mark, ending = where.address(src).partition("#")
    return element("img", {**attrs, "src": f"{address}{LIGHTER}{mark}{ending}"})


def copy_of(source: str, cache: Path) -> Path | None:
    """Where the WebP of the PNG at source belongs in cache, by the digest of the PNG,
    or None for one that stays a PNG: a small one, one that moves, and one whose colours
    or size a WebP can't hold without a loss."""
    from PIL import Image

    data = Path(source).read_bytes()
    if len(data) < HEAVY:
        return None
    with Image.open(source) as image:
        if (
            image.mode not in LOSSLESS_MODES
            or max(image.size) > LONGEST_WEBP
            or getattr(image, "is_animated", False)
        ):
            return None
    return cache / f"{hashlib.sha256(data).hexdigest()}{LIGHTER}"


def make_copy(source: str, copy: Path) -> None:
    """Write the PNG at source as a WebP with the same pixels to copy, unless it is
    there; under another name until it is whole, as an end in between would leave a part
    of it in the cache for ever."""
    from PIL import Image

    if copy.is_file():
        return
    copy.parent.mkdir(parents=True, exist_ok=True)
    part = copy.with_suffix(f".{os.getpid()}.part")
    with Image.open(source) as image:
        # With the colours under what is transparent as well (exact), and with the
        # profile of the colours. The method in the middle: a slower one takes three
        # times as long for the last two percent.
        image.save(
            part,
            "WEBP",
            lossless=True,
            exact=True,
            method=4,
            quality=60,
            icc_profile=image.info.get("icc_profile"),
        )
    part.replace(copy)


def without_badges(html_text: str) -> str:
    """Take the badges of a README out of the page, with their links, and the
    paragraph that held nothing else.

    GitHub shows them as they are now; the website would show each as the build
    downloaded it, a release or a result of the checks that is long gone.
    """

    def badge(tag: str) -> bool:
        return bool(BADGE.match(attributes(tag).get("src") or ""))

    html_text = LINKED_IMAGE.sub(lambda m: "" if badge(m["image"]) else m[0], html_text)
    html_text = IMAGE.sub(lambda m: "" if badge(m[0]) else m[0], html_text)
    return EMPTY.sub("", html_text)


def description_of(html_text: str) -> str:
    """The description of a page that search engines and preview cards show: the
    start of its first paragraph with words, or "" for a page without one.

    Every page had the description of the website, so search engines saw the same
    text for each; the home page of each language keeps it.
    """
    for paragraph in PARAGRAPH.finditer(html_text):
        # A paragraph of pictures or of links alone describes nothing.
        words = re.sub(r"<[^>]*>", "", LINK.sub("", paragraph["inside"]))
        if re.search(r"\w", words):
            text = " ".join(
                html.unescape(re.sub(r"<[^>]*>", "", paragraph["inside"])).split()
            )
            # MkDocs writes it into an attribute as it is.
            return shorten(text.replace('"', "'"), DESCRIPTION)
    return ""


def shorten(text: str, limit: int) -> str:
    """text, or as many of its words as fit into limit characters with an ellipsis."""
    if len(text) <= limit:
        return text
    words = text[:limit].rsplit(" ", 1)[0].rstrip(",;:")
    return f"{words}…"


def picture_files(html_text: str) -> list[str]:
    """The pictures of html_text, each by the name of its file, such as
    analysis-light.webp for images/analysis-light.webp#only-light."""
    names = []
    for match in IMAGE.finditer(html_text):
        src = attributes(match[0]).get("src") or ""
        names.append(posixpath.basename(re.split(r"[?#]", src, maxsplit=1)[0]))
    return names


def article(output: str) -> str:
    """The content of a page in its theme, without the pictures of the theme around
    it, such as the logo in the header and in the drawer; the whole page when the
    theme puts its content in no article of Material."""
    start = output.find(ARTICLE)
    end = output.rfind(ARTICLE_END)
    return output[start:end] if -1 < start < end else output


def unlisted_head(output: str) -> str:
    """The page with the tag in its head that keeps it out of search engines, which
    it gets once."""
    if UNLISTED in output.partition("</head>")[0]:
        return output
    return output.replace("</head>", f"{UNLISTED}</head>", 1)


def previewed(output: str, address: str, dimensions: tuple[int, int]) -> str:
    """A home page whose link shows the preview of the repository at the full
    address, of these dimensions, in place of the picture of the card that the
    social plugin drew.

    A link preview needs the full address of the picture. Without the plugin, as
    in a preview on a computer without Cairo or on a website that turned it off,
    the page gets the tags of the picture alone, and the card of Twitter that
    shows it large.
    """
    width, height = dimensions
    tags = {
        "og:image": address,
        "og:image:type": "image/png",
        "og:image:width": str(width),
        "og:image:height": str(height),
        "twitter:image": address,
    }
    if TWITTER_CARD not in output:
        tags["twitter:card"] = "summary_large_image"
    head = "".join(
        f'<meta property="{name}" content="{html.escape(value)}" />\n'
        for name, value in tags.items()
    )
    return PREVIEW_TAG.sub("", output).replace("</head>", f"{head}</head>", 1)


def at_folder(address: str) -> str:
    """The address of a page, and for the index.html of a folder that of the folder:
    a web server answers at both, people link to the shorter one, and a search engine
    shows the one that the page names as its canonical address."""
    folder, slash, name = address.rpartition("/")
    return f"{folder}{slash}" if slash and name == INDEX else address


def versions(
    output: str,
    here: str,
    translated: set[str],
    default: str,
    copy: str | None = None,
) -> str:
    """Name the versions in other languages of the page at the full address here
    with their full addresses, and the version of default, the default language,
    once more for every other language.

    Search engines take only a full address, and x-default for the readers of a
    language that the website lacks. Only a language of translated has a version of
    its own: one that shows the page of the default language, untranslated, is no
    version. A page with no other version names none. copy is the full address of
    the page of the default language, or "" when the website lacks it, for a page
    that only shows that one untranslated: such a page names no versions, even when
    another further language has translated the page, and names that address as its
    canonical one. A page index.html is at the address of its folder, also as the
    canonical one, which people share and link to.
    """
    named = {}
    for match in HEAD_LINK.finditer(output):
        attrs = attributes(match[0])
        language = attrs.get("hreflang")
        if attrs.get("rel") == "alternate" and language in translated:
            named[str(language)] = at_folder(urljoin(here, attrs.get("href") or ""))
    if default in named and len(named) > 1 and copy is None:
        named["x-default"] = named[default]
    else:
        named = {}
    tags = "".join(
        f'<link rel="alternate" href="{href}" hreflang="{language}">'
        for language, href in named.items()
    )

    def replace(match: re.Match[str]) -> str:
        nonlocal tags
        attrs = attributes(match[0])
        if attrs.get("rel") == "alternate" and attrs.get("hreflang"):
            # The links of the languages, all in place of the first one.
            written, tags = tags, ""
            return written
        # A project may have named another page as canonical, such as the one that
        # replaced a page that moved; only the page itself becomes the original.
        if attrs.get("rel") != "canonical":
            return match[0]
        address = at_folder(urljoin(here, attrs.get("href") or ""))
        if copy and address == at_folder(here):
            address = at_folder(copy)
        if address == attrs.get("href"):
            return match[0]
        return element("link", {**attrs, "href": address})

    return HEAD_LINK.sub(replace, output)


def search_in_language(output: str, folder: str, language: str = "") -> str:
    """Let the search of a page in folder load once the reader goes to it, and find the
    pages of its language: the script of SEARCH_SCRIPT gives it the index of that
    language, which the hooks write, or the only one of a website in one language, "".

    One index held every language: an English search found the German pages too,
    often first, and the German one the English pages that have a German version.
    """
    every = relative(SEARCH_INDEX, folder)
    named = f".{language}.json" if language else ".json"
    own = relative(SEARCH_INDEX.replace(".json", named), folder)
    script = SEARCH_SCRIPT.format(every=json.dumps(every), own=json.dumps(own))
    return output.replace("</head>", f"{script}</head>", 1)


def worth(path: str) -> float | None:
    """What the page at path, such as decisions/0001-names.md, is worth to the search, as
    the boost of its entries in the index; None for a page that it ranks as it is."""
    folder, _, name = path.rpartition("/")
    if DECISIONS in folder.split("/"):
        return LAST
    name = name.split(".")[0]
    return FIRST if name in FIRST_PAGES else LAST if name in LAST_PAGES else None


def named_search(output: str) -> str:
    """The page with a name for the dialog of its search, that of its input."""
    return SEARCH_DIALOG.sub(
        lambda match: f'{match["dialog"]} aria-label="{match["name"]}">', output, 1
    )


def seen_first(output: str) -> dict[str, str]:
    """The pictures that a reader most likely sees first, by the scheme in which each
    shows, or by "" for the first picture of a video in both: the first pair for the
    two schemes, or the first video, among the first AHEAD pictures of the page, such
    as below a logo. None without such a pair or a video with a picture, and none past
    a <picture>, of which only the browser knows what it shows, such as on a phone."""
    found: dict[str, str] = {}
    for match in islice(MEDIA.finditer(article(output)), AHEAD):
        if match["name"] is None:
            return {}
        attrs = attributes(match[0])
        film = match["name"].lower() == "video"
        address = attrs.get("poster" if film else "src") or ""
        named = f"{attrs.get('src')} {attrs.get('class')}"
        scheme = next(
            (name for name in ("light", "dark") if f"only-{name}" in named), ""
        )
        if film and not address:
            return {}
        if film and not scheme:
            return {"": address}
        if scheme:
            found.setdefault(scheme, address.partition("#")[0])
        if len(found) == 2:
            return found
    return {}


def ahead(output: str) -> str:
    """The page whose head names what seen_first() finds, so that the picture comes
    beside the stylesheets and not after them.

    A picture of a pair waits until the browser knows which one shows, since the reader
    may switch the scheme: on a slow phone, that was a second after the text. The head
    names each for the scheme of the system, which most readers keep; one who switched
    loads both. The very first picture of a page loads first already.
    """
    tags = ""
    for scheme, address in seen_first(output).items():
        attrs: dict[str, str | None] = {"rel": "preload", "as": "image"}
        attrs["href"] = address
        if scheme:
            attrs["media"] = f"(prefers-color-scheme: {scheme})"
        tags += element("link", attrs)
    return output.replace("</head>", f"{tags}</head>", 1)


def light_lightbox(output: str) -> str:
    """The page without what holds up its first paint for the pictures that open
    enlarged: a page without such a picture loads nothing of the plugin glightbox, and
    any other its script right before the one that starts it, at the end of the page,
    and its stylesheet while the page shows already, as nothing needs it before the
    first click."""
    start = LIGHTBOX_START.search(output)
    if start is None:
        return output
    if LIGHTBOX.search(article(output)) is None:
        for part in (LIGHTBOX_START, LIGHTBOX_SCRIPT, LIGHTBOX_STYLESHEET):
            output = part.sub("", output)
        return LIGHTBOX_RULES.sub("", output)
    script = LIGHTBOX_SCRIPT.search(output)
    if script is None or script.start() > start.start():
        return output
    output = output.replace(start[0], script[0] + start[0], 1)
    output = output.replace(script[0], "", 1)
    return LIGHTBOX_STYLESHEET.sub(
        lambda match: element(
            "link",
            {**attributes(match[0]), "media": "print", "onload": "this.media='all'"},
        ),
        output,
    )


def source_facts(output: str, version: str) -> str:
    """The link to the repository in the header and in the menu of a phone, without
    the attribute that has the script of Material ask GitHub for its numbers, and
    with version, that of the latest release, as that script would show it."""
    facts = ""
    if version:
        facts = (
            '<ul class="md-source__facts">'
            '<li class="md-source__fact md-source__fact--version">'
            f"{html.escape(version)}</li></ul>"
        )
    return SOURCE_LINK.sub(lambda match: match["link"] + match["name"] + facts, output)


def released(root: Path) -> str:
    """The tag of the stable version that release-please wrote to the manifest at
    root, such as v1.2.0, or "" for none, the first 0.0.0 or one it can't read.

    The commit of a release already has its version there, while the workflow
    of the release only signs and pushes its tag a while after the build starts.
    """
    try:
        manifest = json.loads(
            (root / ".release-please-manifest.json").read_text(encoding="utf-8")
        )
    except OSError:
        return ""
    except ValueError:
        return ""
    version = manifest.get(".") if isinstance(manifest, dict) else None
    if isinstance(version, str) and STABLE.fullmatch(version) and version != "0.0.0":
        return f"v{version}"
    return ""


def newest_release(root: Path) -> str:
    """The tag of the newest stable release in the repository at root, such as
    v1.2.0, or "" without one, without the history or without git: the version
    of release-please's manifest, else the newest stable tag.

    The Docs workflow checks the repository out with its whole history and tags.
    """
    manifested = released(root)
    if manifested:
        return manifested
    try:
        described = subprocess.run(
            NEWEST_RELEASE,
            cwd=root,
            capture_output=True,
            check=False,
            text=True,
            encoding="utf-8",
        )
    except OSError:
        return ""
    return described.stdout.strip() if described.returncode == 0 else ""


# ------------------------------------------------------ the pages of site/, after a build


def front_matter(path: Path) -> dict[str, Any]:
    """The front matter of the page of Markdown at path, {} for a page without one,
    without its file or with one that is no mapping of YAML."""
    try:
        text = path.read_text(encoding="utf-8")
    except OSError:
        return {}
    match = FRONT_MATTER.match(text)
    if match is None:
        return {}
    # PyYAML, as for the workflows.
    import yaml

    try:
        data = yaml.load(
            match["yaml"], Loader=getattr(yaml, "CSafeLoader", yaml.SafeLoader)
        )
    except yaml.YAMLError:
        return {}
    return data if isinstance(data, dict) else {}


def source_of(page: str, docs: Path) -> Path:
    """The page of Markdown in docs that the page of the website at the path page,
    such as guide.html or decisions/index.html, is made from: guide.md, and
    decisions/index.md or the decisions/README.md that stands in its place."""
    stem = page.removesuffix(".html")
    if posixpath.basename(stem) == "index":
        readme = docs / posixpath.dirname(stem) / "README.md"
        index = docs / f"{stem}.md"
        return readme if readme.is_file() and not index.is_file() else index
    return docs / f"{stem}.md"


def language_of(path: Path) -> str:
    """The language of the page at path, from the lang of its <html>; "" without
    the page or without its language."""
    try:
        text = path.read_text(encoding="utf-8")
    except OSError:
        return ""
    match = HTML_TAG.search(text)
    return (attributes(match[0]).get("lang") or "") if match else ""


def fit_pages(
    site: Path, root: Path, docs: Path, repo_url: str = "", site_url: str = ""
) -> list[str]:
    """Fit every page of the website in site, after a build with a generator that
    runs no hooks of MkDocs, as the hooks fit each page while MkDocs writes it: the
    steps of fit_content in its content, the description from its first paragraph
    unless its front matter in docs has one, the tag that keeps a page out of search
    engines when its front matter says noindex, the full addresses of its versions
    in other languages, the preview of the repository in root on the home page and
    the version of its latest release in the link to the repository. The pictures
    that the pages show from the checkout are copied from root into site.

    The repository is the one of repo_url on GitHub, and site_url the address of
    the website, without which the head of a page names no full address. It reads
    only site, the front matter in docs and the files of root, and a second run
    changes nothing. What it did, one step on each line, and each warning on a line
    of its own that starts with WARNING.
    """
    fitting = Fitting(
        site,
        root,
        docs,
        repository_of(repo_url),
        site_url,
        language_of(site / INDEX),
        newest_release(root),
    )
    preview = root / PREVIEW
    if site_url and preview.is_file():
        fitting.preview = size(str(preview))
        (site / SERVED_PREVIEW).parent.mkdir(parents=True, exist_ok=True)
        shutil.copyfile(preview, site / SERVED_PREVIEW)
    fitted = [name for name in fitting.pages() if fit_page(name, fitting)]
    done = [f"{len(fitted)} page(s) of the website fitted"]
    if fitting.diagrams:
        done.append(f"{fitting.diagrams} diagram(s) drawn live left out of the search")
    if fitting.served:
        done.append(f"{fitting.served} picture(s) served from the checkout")
    return done + [f"WARNING {warning}" for warning in fitting.warnings]


@dataclass
class Fitting:
    """What fit_pages knows of the website: its folder, the checkout, the folder of
    the pages of Markdown, its repository on GitHub, its address, its default
    language, the version of its latest release, and the dimensions of the preview
    of the repository that it serves; and what the steps did so far."""

    site: Path
    root: Path
    docs: Path
    repository: str
    site_url: str
    language: str
    version: str
    preview: tuple[int, int] | None = None
    found: dict[str, str] = field(default_factory=dict)
    diagrams: int = 0
    served: int = 0
    warnings: list[str] = field(default_factory=list)

    def pages(self) -> list[str]:
        """The pages of the website by their paths on it, after every file of it
        has its place in found."""
        self.found = {
            path.relative_to(self.site).as_posix(): str(path)
            for path in sorted(self.site.rglob("*"))
            if path.is_file()
        }
        return [name for name in self.found if name.endswith(".html")]


def fit_page(name: str, fitting: Fitting) -> bool:
    """Fit the page of the website at the path name, as fit_pages describes;
    whether it is a page of the theme, with an article, which the steps fit."""
    path = fitting.site / name
    output = path.read_text(encoding="utf-8")
    start = output.find(ARTICLE)
    end = output.rfind(ARTICLE_END)
    if not -1 < start < end:
        return False
    source = source_of(name, fitting.docs).relative_to(fitting.docs).as_posix()
    meta = front_matter(fitting.docs / source)
    where = Where(
        posixpath.dirname(name),
        posixpath.dirname(source),
        fitting.docs.name,
        fitting.found,
        fitting.repository,
        fitting.root,
        source,
    )
    content, drawn = fit_content(output[start:end], where)
    fitting.diagrams += drawn
    fitting.warnings += where.warnings
    for target, file in where.served.items():
        (fitting.site / target).parent.mkdir(parents=True, exist_ok=True)
        shutil.copyfile(file, fitting.site / target)
    fitting.served += len(where.served)
    output = output[:start] + content + output[end:]
    head, closing, body = output.partition("</head>")
    description = "" if name == INDEX else str(meta.get("description") or "")
    description = description or ("" if name == INDEX else description_of(content))
    if description:
        head = META_DESCRIPTION.sub(
            lambda m: element("meta", {**attributes(m[0]), "content": description}),
            head,
            count=1,
        )
    output = head + closing + body
    if "noindex" in str(meta.get("robots", "")).lower():
        output = unlisted_head(output)
    if fitting.site_url and fitting.language:
        named = {
            str(attrs.get("hreflang"))
            for attrs in map(attributes, HEAD_LINK.findall(head))
            if attrs.get("rel") == "alternate" and attrs.get("hreflang")
        }
        here = urljoin(fitting.site_url, name)
        output = versions(output, here, named, fitting.language)
    address = urljoin(fitting.site_url, SERVED_PREVIEW)
    # A home page that shows the preview already keeps the order of its tags.
    shown = f'property="og:image" content="{html.escape(address)}"' in head
    if name == INDEX and fitting.preview is not None and not shown:
        output = previewed(output, address, fitting.preview)
    output = source_facts(output, fitting.version)
    path.write_text(output, encoding="utf-8", newline="\n")
    return True


# ------------------------------------------------ the sitemaps and the map of the website

# The sitemap that the website hands to search engines, with an entry for each page.
SITEMAP_ENTRY = re.compile(r"\s*<url>\s*<loc>(?P<loc>[^<]*)</loc>.*?</url>", re.S)
SITEMAP_LINK = re.compile(r'\s*<xhtml:link\b[^>]*?\bhref="(?P<href>[^"]*)"[^>]*/>')
# The index.html of a folder in a sitemap, whose page names the address of its folder.
SITEMAP_INDEX = re.compile(r'(?P<folder>(?:<loc>|\bhref=")[^<"]*/)index\.html(?=[<"])')
# The map of the website for AI assistants (https://llmstxt.org/), at its root; the
# section of the pages at the top of the menu; the folder of the decision records, at
# any depth, which are for maintainers and stay out of it; and what a link of the map
# can't hold, as its parsers take the first ] for the end of the name and the first )
# for the end of the address.
LLMS_TXT = "llms.txt"
LLMS_PAGES = "Pages"
DECISIONS = "decisions"
LINK_NAME = str.maketrans("[]", "()")
LINK_ADDRESS = str.maketrans({"(": "%28", ")": "%29"})
SENTENCE_ENDS = ".…!?"
# The sitemaps of the website: the plain one and the packed one.
SITEMAPS = ("sitemap.xml", "sitemap.xml.gz")
# The tag of the head of a page that no search engine lists.
NOINDEX = re.compile(
    r"<meta\b(?=[^>]*\bname=[\"']robots[\"'])[^>]*\bcontent=[\"'][^\"']*\bnoindex\b",
    re.I,
)
# The file that a folder of the website serves at its own address.
INDEX = "index.html"


@dataclass(frozen=True)
class Entry:
    """A page of a menu: its title, its path on the website, such as guide.html or
    de/guide.html, its full address and its description."""

    title: str
    url: str
    address: str
    description: str = ""


@dataclass(frozen=True)
class Section:
    """A section of a menu, with its pages and its sections."""

    title: str
    children: tuple[Item, ...] = ()


Item = Entry | Section


class Menu(NamedTuple):
    """The menu of the website in a language: the name and the description of the
    website in that language, and the items of its menu."""

    name: str
    summary: str | None
    items: tuple[Item, ...]


def map_of_website(
    menus: dict[str, Menu], default: str, further: dict[str, str], unlisted: set[str]
) -> str:
    """llms.txt (https://llmstxt.org/) of the website, in default, its language: its
    name, its description and a section for each part of its menu in menus, with the
    pages of that part. A link names the page of each language of further, by its
    name, that has a version of its own. A page at an address of unlisted, which no
    search engine lists, stays out."""
    menu = menus[default]
    lines = [f"# {one_line(menu.name)}", ""]
    if menu.summary:
        lines += [f"> {one_line(menu.summary)}", ""]
    translated = (
        f", each with its page in {' and '.join(further.values())} where there is one"
        if further
        else ""
    )
    lines += [f"The pages of this website, in the order of its menu{translated}.", ""]
    versions = {
        language: {page.url: page for page in pages_in(menus[language].items)}
        for language in further
    }
    for heading, pages in parts_of(menu.items):
        items = [
            map_item(page, further, versions, unlisted)
            for page in pages
            if page.address not in unlisted and DECISIONS not in page.url.split("/")
        ]
        if items:
            lines += [f"## {one_line(heading)}", "", *items, ""]
    return "\n".join(lines)


def parts_of(items: Sequence[Item]) -> list[tuple[str, list[Entry]]]:
    """The parts of a menu, each with its pages in the order of the menu: the pages at
    its top under LLMS_PAGES, and then each of its sections, with the pages of the
    sections inside it."""
    top = [item for item in items if isinstance(item, Entry)]
    sections = [item for item in items if isinstance(item, Section)]
    return [
        (LLMS_PAGES, top),
        *((section.title, pages_in(section.children)) for section in sections),
    ]


def pages_in(items: Sequence[Item]) -> list[Entry]:
    """The pages among items of a menu, and inside its sections, in the order of the
    menu."""
    pages: list[Entry] = []
    for item in items:
        if isinstance(item, Section):
            pages += pages_in(item.children)
        else:
            pages.append(item)
    return pages


def map_item(
    page: Entry,
    further: dict[str, str],
    versions: dict[str, dict[str, Entry]],
    unlisted: set[str],
) -> str:
    """The item of the map for page: its title, which links it, and after it its
    description and its version in each language of further, in versions by its path
    on the website, unless no search engine may list that version, by its address in
    unlisted: it shows the page untranslated, or its own front matter says noindex."""
    description = one_line(page.description)
    if description and description[-1] not in SENTENCE_ENDS:
        description += "."
    links = []
    for language, name in further.items():
        version = versions[language].get(f"{language}/{page.url}")
        if version is not None and version.address not in unlisted:
            links.append(f"{name}: {map_link(version)}")
    notes = " ".join(filter(None, (description, ". ".join(links))))
    return f"- {map_link(page)}: {notes}" if notes else f"- {map_link(page)}"


def map_link(page: Entry) -> str:
    """A link of the map to page, by its title and its full address."""
    address = page.address.translate(LINK_ADDRESS)
    return f"[{one_line(page.title)}]({address})"


def one_line(text: str) -> str:
    """text for the map: on one line, with a space between two words, and with
    parentheses for its brackets."""
    return " ".join(text.split()).translate(LINK_NAME)


def unlist_pages(site: Path, addresses: set[str]) -> None:
    """Take the pages at addresses out of both sitemaps of the website in site, which
    name the index.html of a folder by the address of the folder, as at_folder()."""
    for name in SITEMAPS:
        unlist(site / name, addresses)


def unlist(path: Path, addresses: set[str]) -> None:
    """Take the pages at addresses out of a sitemap, sitemap.xml or the packed
    sitemap.xml.gz, and the links to them out of its other pages."""
    if not path.is_file():
        return

    def listed(address: str) -> bool:
        # A generator writes an address with a space or a letter beyond ASCII
        # percent-encoded, and noindexed reads it from the name of the file.
        address = html.unescape(address)
        return address in addresses or unquote(address) in addresses

    def keep(text: str) -> str:
        text = SITEMAP_INDEX.sub(r"\g<folder>", text)
        text = SITEMAP_ENTRY.sub(lambda m: "" if listed(m["loc"]) else m[0], text)
        return SITEMAP_LINK.sub(lambda m: "" if listed(m["href"]) else m[0], text)

    if path.suffix != ".gz":
        text = path.read_text(encoding="utf-8")
        path.write_text(keep(text), encoding="utf-8", newline="\n")
        return
    with gzip.GzipFile(path) as reader:
        text = reader.read().decode("utf-8")
        built = reader.mtime
    with gzip.GzipFile(path, "wb", mtime=built) as writer:
        writer.write(keep(text).encode("utf-8"))


def copy_sitemap(site: Path) -> None:
    """Copy the sitemap of a website in several languages into every folder of its
    pages, in which the language switch of Material asks for it, as
    decisions/sitemap.xml and de/decisions/sitemap.xml on
    decisions/0006-beta-channel.html."""
    sitemap = site / SITEMAPS[0]
    if not sitemap.is_file():
        return
    for folder in {page.parent for page in site.rglob("*.html")} - {site}:
        shutil.copyfile(sitemap, folder / SITEMAPS[0])


def noindexed(site: Path, base: str) -> set[str]:
    """The addresses of the pages of the website in site, whose address is base,
    that no search engine lists, by the tag robots with noindex in their head: a
    folder's index.html by both of its addresses, with and without its name."""
    base = base if base.endswith("/") else f"{base}/"
    found = set()
    for page in site.rglob("*.html"):
        head = page.read_text(encoding="utf-8").partition("</head>")[0]
        if NOINDEX.search(head):
            path = page.relative_to(site).as_posix()
            found.add(base + path)
            if path == INDEX or path.endswith(f"/{INDEX}"):
                found.add(base + path.removesuffix(INDEX))
    return found


def several_languages(site: Path) -> bool:
    """Whether the sitemap of the website in site names the versions of its pages in
    other languages, as that of a website in several languages does."""
    sitemap = site / SITEMAPS[0]
    return sitemap.is_file() and "hreflang=" in sitemap.read_text(encoding="utf-8")


# The menus of a website by their languages, its default language, and the names
# of its further languages, as read_menus reads them.
Menus = tuple[dict[str, Menu], str, dict[str, str]]


def read_menus(path: Path) -> Menus:
    """The menus of the website in the file path, by their languages, its default
    language, and the names of its further languages, from JSON such as

        {"default": "en", "languages": {"en": {"name": "Website", "summary": "…",
         "label": "English", "items": [{"title": "Home", "url": "index.html",
         "address": "https://…/index.html", "description": "…"},
         {"title": "Guides", "children": […]}]}}}
    """
    data = json.loads(path.read_text(encoding="utf-8"))
    default = str(data["default"])
    menus = {}
    further = {}
    for language, menu in data["languages"].items():
        summary = menu.get("summary")
        menus[language] = Menu(
            str(menu["name"]),
            None if summary is None else str(summary),
            items_of(menu.get("items", [])),
        )
        if language != default:
            further[language] = str(menu.get("label") or language)
    return menus, default, further


def items_of(items: list[dict[str, Any]]) -> tuple[Item, ...]:
    """The items of a menu in JSON: a section has children, a page an address."""
    return tuple(
        Section(str(item["title"]), items_of(item["children"]))
        if "children" in item
        else Entry(
            str(item["title"]),
            str(item["url"]),
            str(item["address"]),
            str(item.get("description") or ""),
        )
        for item in items
    )


# The page after which the page of the automation joins a menu that doesn't name it,
# wherever the menu has it, or the end of the menu.
SECURITY = "security.md"
# The title of a page that the menu names without one: its first heading.
HEADING = re.compile(r"<h1\b[^>]*>(?P<text>.*?)</h1>", re.S | re.I)


def listed_in(nav: Any, page: str) -> bool:
    """Whether the menu nav, or an entry of it, names page."""
    if isinstance(nav, dict):
        return any(listed_in(entry, page) for entry in nav.values())
    if isinstance(nav, list):
        return any(listed_in(entry, page) for entry in nav)
    return bool(nav == page)


def add_to_menu(nav: list[Any], page: str) -> None:
    """Put page into the menu nav after the security design, wherever the menu has
    it, or at its end. The entry is the page alone, so that the menu shows its
    title in the language of each website."""
    items, index = place(nav, SECURITY) or (nav, len(nav) - 1)
    items.insert(index + 1, page)


def place(nav: list[Any], page: str) -> tuple[list[Any], int] | None:
    """The list of the menu nav that names page as an entry of its own, and where."""
    for index, entry in enumerate(nav):
        if entry == page or (isinstance(entry, dict) and page in entry.values()):
            return nav, index
        for value in entry.values() if isinstance(entry, dict) else ():
            found = place(value, page) if isinstance(value, list) else None
            if found:
                return found
    return None


def read_config(path: Path) -> dict[str, Any]:
    """The configuration of MkDocs in the file path, with the one that its INHERIT
    names beneath it, as MkDocs merges them: a mapping key by key, any other value
    in place of the one beneath. A tag of YAML, such as !ENV, which only the
    generator resolves, reads as nothing."""
    # PyYAML, as for the workflows.
    import yaml

    class Loader(getattr(yaml, "CSafeLoader", yaml.SafeLoader)):  # type: ignore[misc]
        """A loader that reads every tag as nothing."""

    Loader.add_multi_constructor("", lambda loader, suffix, node: None)
    data = yaml.load(path.read_text(encoding="utf-8"), Loader=Loader)
    config = data if isinstance(data, dict) else {}
    parent = config.pop("INHERIT", None)
    if not isinstance(parent, str):
        return config
    return merged(read_config(path.parent / parent), config)


def merged(below: dict[str, Any], above: dict[str, Any]) -> dict[str, Any]:
    """above over below, a mapping key by key, as INHERIT of MkDocs merges them."""
    result = dict(below)
    for key, value in above.items():
        if isinstance(value, dict) and isinstance(result.get(key), dict):
            result[key] = merged(result[key], value)
        else:
            result[key] = value
    return result


def plugin_of(config: dict[str, Any], name: str) -> dict[str, Any] | None:
    """The settings of the plugin name in the configuration, {} for one without,
    None when it doesn't name the plugin or turns it off."""
    plugins = config.get("plugins")
    entries = plugins.items() if isinstance(plugins, dict) else []
    if isinstance(plugins, list):
        entries = [
            next(iter(entry.items())) if isinstance(entry, dict) else (entry, {})
            for entry in plugins
        ]
    for key, value in entries:
        if key == name:
            settings = value if isinstance(value, dict) else {}
            return None if settings.get("enabled") is False else settings
    return None


def menus_of(config: dict[str, Any], site: Path, base: str) -> Menus | None:
    """The menus of the website in site, whose address is base, as read_menus reads
    them, from the nav of its configuration: the title of each entry, in a further
    language as nav_translations of the i18n plugin translates it, or the first
    heading of the page that the entry names alone; its path, as the website has
    it in each language; and the description in the head of the page. A page that
    the website lacks, and a link to another website, stays out, and the page of
    the automation joins it as the hooks add it. None without a nav."""
    nav = config.get("nav")
    if not isinstance(nav, list):
        return None
    nav = json.loads(json.dumps(nav))
    if (site / AUTOMATION.replace(".md", ".html")).is_file() and not listed_in(
        nav, AUTOMATION
    ):
        add_to_menu(nav, AUTOMATION)
    name = str(config.get("site_name") or "")
    summary = config.get("site_description")
    i18n = plugin_of(config, "i18n")
    languages = [
        language
        for language in (i18n or {}).get("languages") or []
        if isinstance(language, dict) and language.get("build", True)
    ]
    default = next(
        (str(one["locale"]) for one in languages if one.get("default")),
        str((config.get("theme") or {}).get("language") or "en"),
    )
    items = nav_items(nav, site, base, "", {}, str(summary or ""))
    menus = {default: Menu(name, summary, items)}
    further = {}
    for language in languages:
        locale = str(language.get("locale"))
        if locale == default:
            continue
        words = language.get("nav_translations") or {}
        described = language.get("site_description", summary)
        menus[locale] = Menu(
            str(language.get("site_name") or name),
            described,
            nav_items(nav, site, base, f"{locale}/", words, str(described or "")),
        )
        further[locale] = str(language.get("name") or locale)
    return menus, default, further


def nav_items(
    nav: list[Any],
    site: Path,
    base: str,
    folder: str,
    words: dict[str, str],
    summary: str,
) -> tuple[Item, ...]:
    """The items of a menu of the language whose pages are in folder, from the
    entries of nav, with their titles translated by words. A page whose head
    describes it with summary, the description of the website, as a home page does,
    has none of its own."""
    found: list[Item] = []
    for entry in nav:
        title, target = (
            next(iter(entry.items())) if isinstance(entry, dict) else (None, entry)
        )
        title = None if title is None else str(words.get(str(title), title))
        if isinstance(target, list):
            children = nav_items(target, site, base, folder, words, summary)
            found.append(Section(str(title), children))
            continue
        if not isinstance(target, str) or re.match(r"[a-z][a-z0-9+.-]*:", target):
            continue
        url = folder + page_of(target)
        page = site / url
        if not page.is_file():
            continue
        text = page.read_text(encoding="utf-8")
        head = text.partition("</head>")[0]
        meta = META_DESCRIPTION.search(head)
        description = (attributes(meta[0]).get("content") or "") if meta else ""
        description = "" if html.unescape(description) == summary else description
        heading = HEADING.search(text)
        shown = title or (
            html.unescape(re.sub(r"<[^>]*>", "", heading["text"])).strip()
            if heading
            else url
        )
        found.append(Entry(shown, url, urljoin(base, url), html.unescape(description)))
    return tuple(found)


def page_of(source: str) -> str:
    """The path on the website of the page of Markdown at source in docs/, as MkDocs
    writes it without addresses in the style of folders: guide.html for guide.md,
    and decisions/index.html for decisions/README.md."""
    stem = source.removesuffix(".md")
    if posixpath.basename(stem) == "README":
        stem = posixpath.join(posixpath.dirname(stem), "index")
    return f"{stem}.html"


def finish(site: Path, base: str, menus: Menus | None = None) -> list[str]:
    """Finish the website in site, whose address is base, after its build: take the
    pages that no search engine lists out of its sitemaps, copy the sitemap of a
    website in several languages into every folder of its pages, and write llms.txt
    from menus, as read_menus reads them, unless the website has one. What it did,
    one step on each line."""
    unlisted = noindexed(site, base)
    unlist_pages(site, unlisted)
    done = [
        f"{len(unlisted)} address(es) that no search engine lists left the sitemaps"
    ]
    if several_languages(site):
        copy_sitemap(site)
        done.append("the sitemap of a website in several languages is in every folder")
    target = site / LLMS_TXT
    if menus is not None and not target.exists():
        languages, default, further = menus
        target.write_text(
            map_of_website(languages, default, further, unlisted),
            encoding="utf-8",
            newline="\n",
        )
        done.append(f"{LLMS_TXT} maps the menu of {', '.join(languages)}")
    return done
