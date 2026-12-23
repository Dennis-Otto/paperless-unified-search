"""The PR coach: a check that fails says what it found, why that matters and how to fix
it, in the summary of the check and in one comment on the pull request, also on a pull
request from a fork. It also asks GitHub itself whether the commits of the pull request
block its merge, so that it never gives the all-clear to one that can't merge.

The explanations are tables of .github/checks.toml, which the blueprint keeps, and of
.github/checks.project.toml, which belongs to the project: one for each check, by the
name that GitHub shows, and one for each step of scripts/check.sh. A job that fails runs
`blueprint.py coach explain`, and scripts/check.sh does so for the step that stopped
it. After the checks of a pull request, `blueprint.py coach report` reads its check runs
from the API and keeps the one comment up to date. It runs no code of the pull request,
and shows its text, such as the messages of the annotations, only as code.
"""

from __future__ import annotations

import fnmatch
import html
import re
import shlex
import textwrap
import time
import tomllib
import urllib.parse
from collections.abc import Callable, Iterable, Iterator, Sequence
from dataclasses import dataclass, field, replace
from itertools import chain
from pathlib import Path
from typing import Any

from blueprint.github import Api, GitHubError, Json

CATALOG = Path(".github/checks.toml")
PROJECT_CATALOG = Path(".github/checks.project.toml")
MARKER = "<!-- pr-coach -->"
# Each annotation of the coach has a title with this prefix; that of a step of
# scripts/check.sh ends with the suffix, by which the report finds the step.
PREFIX = "PR coach: "
STEP_SUFFIX = " (scripts/check.sh)"
# The account of the token of the workflows, which writes the comment; a comment of
# anyone else stays as it is, even with the marker.
BOT = "github-actions[bot]"
# The markers of the comments of retired bots whose place the report took, such as
# that of the coverage bot: the coach deletes them on every pull request, also on one
# that gets no report, as no job updates them any more.
RETIRED = ("<!-- coverage-bot -->",)
# The check of the title of a pull request; its section suggests a title that passes.
TITLE_CHECK = "conventional title"
# The first line of each commit of the fix bot, by which the report names its fixes.
FIX_HEADLINE = "style: apply the automatic fixes"
# The first line of the commit of the fix bot with a draft of the entry of the changelog.
# It is no fix of a check: it comes once for each pull request, and the bot counts it
# as neither a round of its fixes nor by the name of a fix in the report.
DRAFT_HEADLINE = "docs: draft the entry of the changelog from the title"
TYPES = (
    "feat",
    "fix",
    "docs",
    "perf",
    "refactor",
    "test",
    "ci",
    "build",
    "chore",
    "style",
    "revert",
)
# Words that begin as words in an entry of the changelog: with a letter, a number that is
# no mark of a list, code, a quote, a bracket, or a dot, a slash or a dash right before a
# letter or a digit, as in .gitattributes, /fix or --repo. A mark of a block of Markdown,
# such as #, "- ", > or 1., would make the entry that block, as a number alone would with
# the full stop of the entry, and other punctuation is no start of a sentence.
BEGINS_AS_WORDS = re.compile(
    r"""^(?!\d+(?:[.)](?:\s|$)|$))[^\W_]|^[`"'\u201c\u2018\u201e(]"""
    r"""|^(?:[./]|--?)(?=[^\W_])"""
)
# A title that passes the check of the title, whose pattern this is.
PASSING_TITLE = re.compile(rf"^({'|'.join(TYPES)})(\([a-z0-9._/-]+\))?(!)?: .+")
# The parts of a title that is no Conventional Commit yet: its first word, a scope, a
# breaking mark, what follows them, and the words. A dash marks a type only with a space
# before it: "test-driven development" is a sentence.
TITLE_PARTS = re.compile(
    r"^\[?([A-Za-z]+)(?:\(([^)]*)\))?\]?(!)?(\s*[:\]]\s*|\s+-\s*|\s+)(.*)$"
)
# A bracket at the start of a title that closes right after its first word, a scope and
# a breaking mark. Any other holds a tag of its own, such as "[Test PR] feat: x".
BRACKETED = re.compile(r"\[[A-Za-z]+(?:\([^)]*\))?!?\]")
# How much of a title the coach shows; the bot never sets one that this cuts.
TITLE_LENGTH = 200
# The words that people use for a type instead of its name.
ALIASES = {
    "feature": "feat",
    "features": "feat",
    "add": "feat",
    "new": "feat",
    "bugfix": "fix",
    "bug": "fix",
    "hotfix": "fix",
    "doc": "docs",
    "documentation": "docs",
    "tests": "test",
    "chores": "chore",
    "deps": "build",
    "dependencies": "build",
}
# The types that stand for themselves without a colon, as in "fix the crash": a title
# that starts with one of them names its type. Others, such as add or test, may be the
# first word of a sentence.
BARE = frozenset(
    {"feat", "fix", "docs", "perf", "refactor", "ci", "chore", "feature", "bugfix"}
)
# Those of them that may also be a noun of the sentence, as in "Feature flags for the
# API": with no colon, brackets, scope or "!", it names the type and stays in place.
NOUNS = frozenset({"docs", "perf", "ci", "feature", "bugfix"})
FAILED = frozenset({"failure", "timed_out", "startup_failure"})
# A check that ended before it finished, such as a job that ran out of time, which
# GitHub reports as cancelled, or one that waits for a person: it hasn't passed.
STOPPED = frozenset({"cancelled", "action_required", "stale"})
# The checks that run scripts/check.sh of this repository, whose step explains them.
OWN_CHECKS = "check (*)"
# The app of the jobs of the workflows, which start the coach when they end; the check
# runs of other apps, such as the alerts of code scanning, may end after the last one.
ACTIONS = "github-actions"
WAIT = 20
WAITS = 9
# What a command of an explanation writes for the repository, as OWNER/NAME, and for
# the branch that the pull request goes into.
REPO = "{repo}"
BASE = "{base}"
# The check of the signatures of the commits of a pull request, the rule of the base
# branch that makes GitHub block the merge without them, and what stands for the run of
# the check in the report while the check hasn't ended: the ids of real runs are larger.
SIGNATURE_CHECK = "signed commits"
SIGNATURE_RULE = "required_signatures"
SIGNATURE_RUN = 0
# What GitHub answers for the rules of a private repository on a plan without rulesets,
# which so has none: it names the plan to upgrade to, Pro or Team, by the owner's kind.
NO_RULESETS = "upgrade to github"
# The annotation that GitHub adds to every job that fails, which says nothing more.
GENERIC = re.compile(r"Process completed with exit code \d+\.")
# What the report shows of a pull request at most: GitHub takes 65536 characters.
FINDINGS = 10
# The checks that failed which the report explains, each one with what it found.
SECTIONS = 20
FINDING_LENGTH = 300
NAME_LENGTH = 100
BODY_LENGTH = 60000
PAGE = 100
# How many of the pull requests that closed last may hold the head of a fork's one that
# is merged: the coach starts within minutes of the merge.
CLOSED = 30
FIELDS = ("title", "problem", "why", "fix")
CONTROL = re.compile(r"[\x00-\x1f\x7f-\x9f\u2028\u2029]")
# A link to a page of GitHub, without a character that could end it in Markdown.
GITHUB_PAGE = re.compile(r"https://github\.com/[A-Za-z0-9._~%/-]+")
# The name of a part of the report that a workflow adds, as [report.<name>] declares it
# and the artifact pr-report-<name> brings it, and the marker of an older comment of a
# bot that the part takes the place of: its words between the marks of a comment of
# HTML, which the coach finds at the start of the comment.
REPORT_NAME = re.compile(r"[a-z0-9](?:[a-z0-9-]{0,38}[a-z0-9])?")
MARKER_WORDS = re.compile(r"[A-Za-z0-9._:-]+(?: [A-Za-z0-9._:-]+)*")


def is_marker(text: str) -> bool:
    """Whether text is the marker of a comment, such as <!-- visual-check -->: words
    between the marks, none of which can end the comment early."""
    words = text[5:-4]
    return (
        text.startswith("<!-- ")
        and text.endswith(" -->")
        and len(text) > 9
        and "--" not in words
        and MARKER_WORDS.fullmatch(words) is not None
    )


class CatalogError(ValueError):
    """An explanation of .github/checks.toml or checks.project.toml is incomplete."""


@dataclass(frozen=True)
class Entry:
    """The explanation of a check or of a step: what it found, why that matters, how
    to fix it, with the commands to run and a link to read more."""

    key: str
    title: str
    problem: str
    why: str
    fix: str
    commands: tuple[str, ...] = ()
    docs: str = ""
    # The commands that fix what the check finds, which the fix bot runs, or, where
    # no command can, the reason why not; an explanation without either has yet to
    # answer the question.
    autofix: tuple[str, ...] = ()
    manual: str = ""
    # The globs of the paths that its fixes may write, which the fix bot keeps alone of
    # what the job of the check kept; None where the explanation names none.
    writes: tuple[str, ...] | None = None
    # Whether a step of scripts/check.sh can pass when it runs again without a change,
    # as one that downloads or runs tests can: the flaky-test bot runs a job once more
    # only then. None where the explanation doesn't say, as one of a project may leave
    # out, and such a step runs again.
    rerun: bool | None = None

    @property
    def declared(self) -> bool:
        """Whether the explanation says how the fix bot fixes it, or why it can't."""
        return bool(self.autofix or self.manual)

    @classmethod
    def parse(cls, kind: str, key: str, table: Json, source: str) -> Entry:
        where = f"{source}: [{kind}.{key!r}]"
        if not isinstance(table, dict):
            raise CatalogError(f"{where} is no table")
        unknown = sorted(
            set(table) - {*FIELDS, "commands", "docs", "autofix", "writes", "rerun"}
        )
        if unknown:
            raise CatalogError(f"{where} has unknown keys: {', '.join(unknown)}")
        # A step is named by its line in scripts/check.sh, which is its title.
        texts = {"title": key} if kind == "step" else {}
        texts |= table
        for name in FIELDS:
            if not isinstance(texts.get(name), str) or not texts[name].strip():
                raise CatalogError(f"{where} needs the text {name}")
        commands = table.get("commands", [])
        if not isinstance(commands, list) or not all(
            isinstance(command, str) for command in commands
        ):
            raise CatalogError(f"{where} has commands that are no list of lines")
        docs = table.get("docs", "")
        if not isinstance(docs, str):
            raise CatalogError(f"{where} has docs that are no link")
        autofix, manual = parse_autofix(table.get("autofix"), where)
        writes = parse_writes(table.get("writes"), where)
        rerun = table.get("rerun")
        if rerun is not None and (kind != "step" or not isinstance(rerun, bool)):
            raise CatalogError(
                f"{where} has a rerun that is not true or false of a step of "
                "scripts/check.sh: only a step says whether it can pass when it runs "
                "again"
            )
        title, problem, why, fix = (flowing(texts[name]) for name in FIELDS)
        return cls(
            key,
            title,
            problem,
            why,
            fix,
            tuple(commands),
            docs,
            autofix,
            manual,
            writes,
            rerun,
        )

    def within(self, repo: str | None, base: str | None = None) -> Entry:
        """The explanation for a repository: {repo} in a command becomes its name, so
        that a fork rebases onto the main of this repository, not onto its own, and
        {base} the branch that the pull request goes into, as one word of the shell."""
        name = repo or "OWNER/NAME"
        branch = shlex.quote(base or "main")
        commands = tuple(
            command.replace(REPO, name).replace(BASE, branch)
            for command in self.commands
        )
        return replace(self, commands=commands)


def parse_autofix(value: Json, where: str) -> tuple[tuple[str, ...], str]:
    """The commands of autofix, a list, or the reason why no command fixes the check,
    a sentence; nothing when the explanation doesn't say yet."""
    if value is None:
        return (), ""
    if isinstance(value, str) and value.strip():
        return (), " ".join(value.split())
    if (
        isinstance(value, list)
        and value
        and all(isinstance(command, str) and command.strip() for command in value)
    ):
        return tuple(value), ""
    raise CatalogError(
        f"{where} has an autofix that is neither a list of commands nor the reason "
        "why no command fixes it"
    )


# A glob of writes: a path from the root of the repository, of names and the
# wildcards ** for any folders, * for any part of a name and ? for one character of it.
GLOB_PART = re.compile(r"[^/\\\x00-\x1f\x7f]+")


def parse_writes(value: Json, where: str) -> tuple[str, ...] | None:
    """The globs of the paths that the fixes of a check may write; None when the
    explanation names none."""
    if value is None:
        return None
    if (
        isinstance(value, list)
        and value
        and all(
            isinstance(glob, str)
            and all(
                GLOB_PART.fullmatch(part) and part not in (".", "..")
                for part in glob.split("/")
            )
            for glob in value
        )
    ):
        return tuple(value)
    raise CatalogError(
        f"{where} has a writes that is no list of globs of paths from the root of the "
        "repository, such as **/*.md"
    )


# How many parts of the report the workflows may declare, in both catalogs together:
# the coach asks for the artifact of each one, and the comment holds so many beside the
# others.
MOST_REPORTS = 4


@dataclass(frozen=True)
class ReportEntry:
    """A part of the report that a workflow adds, such as the size of a module or the
    pictures of visual tests: the workflow keeps it as the artifact pr-report-<key> for
    the head of the pull request, and the coach shows it under its title, after the
    text of about, both from the catalog of the default branch. replaces is the marker
    of an older comment of the bot whose place the part takes."""

    key: str
    title: str
    about: str = ""
    replaces: str = ""

    @classmethod
    def parse(cls, key: str, table: Json, source: str) -> ReportEntry:
        where = f"{source}: [report.{key!r}]"
        if not isinstance(table, dict):
            raise CatalogError(f"{where} is no table")
        if not REPORT_NAME.fullmatch(key):
            raise CatalogError(
                f"{where} needs a name of lowercase letters, digits and hyphens, at "
                "most 40, which begins and ends with a letter or a digit"
            )
        unknown = sorted(set(table) - {"title", "about", "replaces"})
        if unknown:
            raise CatalogError(f"{where} has unknown keys: {', '.join(unknown)}")
        title, about = table.get("title"), table.get("about", "")
        if not isinstance(title, str) or not title.strip():
            raise CatalogError(f"{where} needs the text title")
        if not isinstance(about, str):
            raise CatalogError(f"{where} has an about that is no text")
        replaces = table.get("replaces", "")
        # The coach's own marker would make it delete its own comment.
        if not isinstance(replaces, str) or (
            replaces and (not is_marker(replaces) or replaces == MARKER)
        ):
            raise CatalogError(
                f"{where} replaces no marker of a comment such as <!-- visual-check -->"
            )
        return cls(key, " ".join(title.split()), " ".join(about.split()), replaces)


def tables_of(data: Json, kind: str, source: str) -> dict[str, Json]:
    """The tables of a kind of a catalog, such as [check.docs] of check."""
    tables = data.get(kind, {})
    if not isinstance(tables, dict):
        raise CatalogError(f"{source}: {kind} is no table of tables")
    return tables


@dataclass(frozen=True)
class Catalog:
    """The explanations of the checks, by their names, and of the steps of
    scripts/check.sh, and the parts of the report that workflows add; those of the
    project win over those of the blueprint."""

    checks: dict[str, Entry]
    steps: dict[str, Entry]
    reports: dict[str, ReportEntry] = field(default_factory=dict)
    # The steps of the blueprint's catalog that don't say whether they can pass when
    # they run again: each of its steps says so, so that a new one can't slip past the
    # flaky-test bot.
    unmarked: tuple[str, ...] = ()

    @classmethod
    def load(cls, root: Path) -> Catalog:
        checks: dict[str, Entry] = {}
        steps: dict[str, Entry] = {}
        reports: dict[str, ReportEntry] = {}
        unmarked: list[str] = []
        # The project's first, so that its patterns match before the blueprint's.
        for path in (root / PROJECT_CATALOG, root / CATALOG):
            if not path.is_file():
                continue
            source = path.relative_to(root).as_posix()
            try:
                data = tomllib.loads(path.read_text(encoding="utf-8"))
            except tomllib.TOMLDecodeError as error:
                raise CatalogError(f"{source}: {error}") from None
            unknown = sorted(set(data) - {"check", "step", "report"})
            if unknown:
                raise CatalogError(f"{source} has unknown tables: {', '.join(unknown)}")
            for kind, entries in (("check", checks), ("step", steps)):
                for key, table in tables_of(data, kind, source).items():
                    entry = Entry.parse(kind, key, table, source)
                    entries.setdefault(key, entry)
                    blueprints = path == root / CATALOG
                    if kind == "step" and blueprints and entry.rerun is None:
                        unmarked.append(key)
            for key, table in tables_of(data, "report", source).items():
                reports.setdefault(key, ReportEntry.parse(key, table, source))
        if len(reports) > MOST_REPORTS:
            raise CatalogError(
                f"The catalogs declare {len(reports)} parts of the report, more than "
                f"the {MOST_REPORTS} that the PR coach shows: [report.*]"
            )
        return cls(checks, steps, reports, tuple(unmarked))

    def check(self, name: str) -> Entry | None:
        """The explanation of a check, by its name; a key with a * stands for every
        name that it matches, as check (*) for check (python)."""
        if name in self.checks:
            return self.checks[name]
        for key, entry in self.checks.items():
            if "*" in key and fnmatch.fnmatchcase(name, key):
                return entry
        return None

    def step(self, name: str) -> Entry | None:
        return self.steps.get(name)


# ---------------------------------------------------------------- the text of the coach


# Where a text of the catalog starts a new block: after an empty line, and at each item
# of a list.
BLOCK = re.compile(r"\n[ \t]*\n\s*|\n(?=- )")


def flowing(text: str) -> str:
    """A text of the catalog, which may wrap over several lines of its file, with each
    paragraph and each item of a list on one line, as GitHub shows a comment. An empty
    line stays between two paragraphs and before and after a list."""
    flowed = ""
    for block in BLOCK.split(text.strip()):
        line = " ".join(block.split())
        items = line.startswith("- ") and flowed.rpartition("\n")[2].startswith("- ")
        flowed += ("\n" if items else "\n\n") * bool(flowed) + line
    return flowed


def heading(entry: Entry, step: bool, within: str = "") -> str:
    """The title of the annotation and of the summary of a check or a step; that of a
    check that the job of another one runs, as lint runs markdown, names that one."""
    if step:
        return f"{PREFIX}{entry.key}{STEP_SUFFIX}"
    if within and within != entry.key:
        return f"{PREFIX}{entry.title} (in {within})"
    return f"{PREFIX}{entry.title}"


def link(docs: str, repo: str | None, server: str = "https://github.com") -> str:
    """Where to read more: a link as it is, a file of the repository on GitHub."""
    if not docs or docs.startswith("https://") or repo is None:
        return docs
    return f"{server}/{repo}/blob/HEAD/{docs}"


def fence(language: str, lines: Iterable[str]) -> str:
    """A block of code that no line of it can close."""
    text = "\n".join(lines)
    longest = max((len(run) for run in re.findall(r"`+", text)), default=0)
    mark = "`" * max(3, longest + 1)
    return f"{mark}{language}\n{text}\n{mark}"


# What the summary and the report say of a check whose findings a command fixes.
FIXES_ITSELF = (
    "**It fixes itself:** after the checks, the fix bot commits the fix onto a branch "
    "of this repository, and suggests it at its lines on a pull request from a fork."
)


def details(entry: Entry, url: str) -> list[str]:
    """The explanation as Markdown, for the summary of a check and for the report."""
    lines = [
        f"**What is wrong:** {entry.problem}",
        "",
        f"**Why it matters:** {entry.why}",
        "",
    ]
    if entry.autofix:
        lines += [FIXES_ITSELF, ""]
    lines += [f"**How to fix it:** {entry.fix}", ""]
    if entry.commands:
        lines += [fence("sh", entry.commands), ""]
    if url:
        lines += [f"More: [{entry.docs}]({url})", ""]
    return lines


def summary(entry: Entry, step: bool, url: str, within: str = "") -> str:
    """The explanation in the summary of a job that failed."""
    return "\n".join([f"### {heading(entry, step, within)}", "", *details(entry, url)])


def plain(entry: Entry, step: bool, within: str = "") -> str:
    """The explanation in the log, and in the terminal of a person."""

    def wrap(label: str, text: str) -> str:
        # Only at a space: a name such as osv-scanner.toml or an option stays whole.
        return textwrap.fill(
            f"{label} {text}",
            width=88,
            initial_indent="  ",
            subsequent_indent="    ",
            break_long_words=False,
            break_on_hyphens=False,
        )

    def blocks(label: str, text: str) -> Iterator[str]:
        """The text below its label, each paragraph and item of a list by itself."""
        for line in f"{label} {text}".split("\n"):
            first, _, rest = line.partition(" ")
            yield wrap(first, rest) if line else ""

    lines = [
        heading(entry, step, within),
        *blocks("What is wrong:", entry.problem),
        *blocks("Why it matters:", entry.why),
        *blocks("How to fix it:", entry.fix),
        *(f"      {command}" for command in entry.commands),
    ]
    if entry.docs:
        lines.append(f"  More: {entry.docs}")
    return "\n".join([*lines, ""])


def escape_data(text: str) -> str:
    """The message of a workflow command, as the runner reads it back."""
    return text.replace("%", "%25").replace("\r", "%0D").replace("\n", "%0A")


def escape_property(text: str) -> str:
    """A property of a workflow command, such as its title."""
    return escape_data(text).replace(":", "%3A").replace(",", "%2C")


def annotation(entry: Entry, step: bool, within: str = "") -> str:
    """The annotation of the check, which GitHub shows with its log and in the files of
    the pull request. That of a step of scripts/check.sh is a notice: GitHub keeps only
    the first 10 errors of a step, which the tools of the step may have written."""
    message = "\n".join([entry.problem, f"How to fix it: {entry.fix}", *entry.commands])
    title = escape_property(heading(entry, step, within))
    level = "notice" if step else "error"
    return f"::{level} title={title}::{escape_data(message)}"


def unknown(name: str, step: bool) -> str:
    """What a check or a step without an explanation says."""
    where = f"the step {name} of scripts/check.sh" if step else f"the check {name}"
    return (
        f"The PR coach has no explanation of {where} yet; its log says what it found. "
        f"Explain it in {PROJECT_CATALOG.as_posix()}, so that the next person sees "
        "how to fix it.\n"
    )


# ---------------------------------------------------------------- untrusted text


def clean(text: str, limit: int) -> str:
    """Text of a pull request on one line, without control characters, cut at limit."""
    text = " ".join(CONTROL.sub(" ", text).split())
    return text if len(text) <= limit else text[: limit - 1].rstrip() + "…"


def code(text: str, limit: int = FINDING_LENGTH) -> str:
    """Untrusted text as inline code, which shows it as it is: no Markdown, HTML,
    mention or link of it takes effect."""
    text = clean(text, limit)
    if not text:
        return ""
    longest = max((len(run) for run in re.findall(r"`+", text)), default=0)
    mark = "`" * (longest + 1)
    pad = " " if text.startswith("`") or text.endswith("`") else ""
    return f"{mark}{pad}{text}{pad}{mark}"


def html_code(text: str) -> str:
    """Untrusted text as code inside HTML, as in the summary of a section."""
    return f"<code>{html.escape(clean(text, NAME_LENGTH))}</code>"


def title_parts(text: str) -> re.Match[str] | None:
    """The parts of a title, or nothing for one whose bracket is more than its type."""
    if text[:1] == "[" and not BRACKETED.match(text):
        return None
    return TITLE_PARTS.match(text)


def names_its_type(text: str, match: re.Match[str]) -> bool:
    """Whether the first word of a title is marked as its type, by a colon or a dash
    after it, brackets around it, a scope or a breaking mark: a sentence has none."""
    return bool(match[4].strip() or text[:1] == "[" or match[2] is not None or match[3])


def begins_as_words(text: str) -> bool:
    """Whether the words of a title begin as an entry of the changelog may, and not
    with a mark of a block of Markdown or other punctuation."""
    return BEGINS_AS_WORDS.match(text) is not None


def marks_a_type(text: str) -> bool:
    """Whether a text starts with the name of a type that it marks as its type."""
    match = title_parts(text)
    return bool(match and match[1].lower() in TYPES and names_its_type(text, match))


def lowered(text: str) -> str:
    """Words with a lower first letter, but not those of a name: a first word with other
    capitals, as README or GitHub, or a next word with a capital, as Home Assistant."""
    words = text.split()
    first = words[0] if words else ""
    if not first[:1].isupper() or not (len(first) == 1 or first[1:].islower()):
        return text
    if len(words) > 1 and words[1].istitle():
        return text
    return text[0].lower() + text[1:]


def suggest_title(title: str, branch: str) -> str:
    """A Conventional Commit title from a title that isn't one: the type from the title
    or the name of the branch, as feat/dark-mode, or from its words."""
    text = clean(title, TITLE_LENGTH)
    kind = scope = bang = ""
    match = title_parts(text)
    word = match[1].lower() if match else ""
    # A type that the title marks as one, a word for a type with a colon, or one that is
    # no word of a sentence without it.
    typed = match is not None and (
        (word in TYPES and names_its_type(text, match))
        or (word in ALIASES and bool(match[4].strip()))
    )
    if match and (typed or word in BARE):
        kind = ALIASES.get(word, word)
        scope = re.sub(r"[^a-z0-9._/-]+", "-", (match[2] or "").lower()).strip("-")
        bang = match[3] or ""
        if typed or scope or bang or text[:1] == "[" or word not in NOUNS:
            text = match[5]
    if not kind:
        prefix = re.split(r"[/_-]", branch.lower(), maxsplit=1)[0]
        if prefix in (*TYPES, *ALIASES):
            kind = ALIASES.get(prefix, prefix)
    if not kind:
        repair = re.search(r"\b(fix|fixes|fixed|bug|repair|crash|error)\b", text, re.I)
        kind = "fix" if repair else "feat"
    text = lowered(text.rstrip(". "))
    return (
        f"{kind}{f'({scope})' if scope else ''}{bang}: {text or 'describe the change'}"
    )


def corrected_title(title: str, branch: str) -> str:
    """The title that the fix bot may set by itself, or nothing: the one that the coach
    suggests, for a title that names its type itself and differs only in its form. The
    type and the breaking mark decide the version, so the bot takes them from the title
    as they stand. A word for a type, a type that the branch or the words would choose,
    a title that names a second type, a title without words and one whose words begin
    with a second colon, as "fix:: double" does, stay suggestions for a person."""
    # Its full length: clean with a limit may cut it to just that limit.
    text = clean(title, len(title))
    match = title_parts(text)
    if (
        match is None
        or PASSING_TITLE.match(title)
        or len(text) > TITLE_LENGTH
        or not marks_a_type(text)
        or marks_a_type(match[5])
        or not match[5].rstrip(". ")
        or match[5].startswith(":")
    ):
        return ""
    return suggest_title(title, branch)


# ---------------------------------------------------------------- the report


@dataclass(frozen=True)
class Run:
    """A check run of the head of a pull request."""

    id: int
    name: str
    status: str
    conclusion: str
    url: str
    annotations: int
    app: str = ACTIONS

    @classmethod
    def parse(cls, data: Json) -> Run:
        url = str(data.get("html_url") or "")
        output = data.get("output") or {}
        return cls(
            id=int(data["id"]),
            name=str(data.get("name") or ""),
            status=str(data.get("status") or ""),
            conclusion=str(data.get("conclusion") or ""),
            # Only a link to GitHub itself; an app may set any other.
            url=url if GITHUB_PAGE.fullmatch(url) else "",
            annotations=int(output.get("annotations_count") or 0),
            app=str((data.get("app") or {}).get("slug") or ""),
        )

    @property
    def failed(self) -> bool:
        return self.status == "completed" and self.conclusion in FAILED

    @property
    def stopped(self) -> bool:
        return self.status == "completed" and self.conclusion in STOPPED

    @property
    def pending(self) -> bool:
        return self.status != "completed"


@dataclass(frozen=True)
class Finding:
    """An annotation of a check that failed."""

    path: str
    line: int
    title: str
    message: str

    @classmethod
    def parse(cls, data: Json) -> Finding:
        return cls(
            path=str(data.get("path") or ""),
            line=int(data.get("start_line") or 0),
            title=str(data.get("title") or ""),
            message=str(data.get("message") or ""),
        )

    @property
    def step(self) -> str | None:
        """The step of scripts/check.sh that the coach explained in this annotation."""
        if self.title.startswith(PREFIX) and self.title.endswith(STEP_SUFFIX):
            return self.title.removeprefix(PREFIX).removesuffix(STEP_SUFFIX)
        return None

    @property
    def coach(self) -> bool:
        return self.title.startswith(PREFIX)

    def markdown(self) -> str:
        text = f"{self.title}: {self.message}" if self.title else self.message
        # Annotations without a file are GitHub's own, at the folder .github.
        where = "" if self.path in ("", ".github") else self.path
        if where and self.line:
            where += f":{self.line}"
        return " ".join(part for part in ("-", code(where, 160), code(text)) if part)


@dataclass(frozen=True)
class Unverified:
    """A commit of a pull request without a signature that GitHub verified, and the
    reason that GitHub gives, such as unsigned or unknown_key. A pull request from a
    fork writes its commits, so the report shows both only as code."""

    sha: str
    reason: str

    def finding(self) -> Finding:
        """The commit as what the check found, by its short name."""
        return Finding("", 0, self.sha[:7], self.reason)

    def annotation(self) -> str:
        """The commit as an annotation of the check."""
        message = escape_data(f"{self.sha[:7]}: {self.reason}")
        return f"::error title=No verified signature::{message}"


@dataclass(frozen=True)
class Part:
    """A part of the report about the pull request itself, after the checks, such as
    the release that it makes: its Markdown, whether it is worth a comment on a pull
    request whose checks pass, the marker of an older comment of a bot that it takes
    the place of, and whether it says what the merge does, which it doesn't say of a
    pull request that GitHub won't merge."""

    text: str
    news: bool = False
    replaces: str = ""
    after_merge: bool = False


def paged(api: Api, path: str) -> Iterator[Json]:
    """Every item of a list of the API, one page after the other."""
    page = 1
    while True:
        separator = "&" if "?" in path else "?"
        items = api.get(f"{path}{separator}per_page={PAGE}&page={page}") or []
        yield from items
        if len(items) < PAGE:
            return
        page += 1


def merged(pull: Json) -> bool:
    """Whether a pull request is merged, and not only closed."""
    return bool(pull.get("merged_at"))


def find_pull(
    api: Api, repo: str, sha: str, number: int | None, *, or_merged: bool = False
) -> Json | None:
    """The open pull request whose head is sha, or with or_merged also a merged one,
    which only the report takes: a bot that commits never works on a merged one. A
    workflow run names a pull request of the same repository; one from a fork only its
    commit finds, among the open ones and those that closed last."""
    if number is not None:
        pull = api.get(f"repos/{repo}/pulls/{number}")
        candidates: Iterable[Json] = [pull] if pull else []
    else:
        candidates = paged(api, f"repos/{repo}/pulls?state=open")
        if or_merged:
            candidates = chain(candidates, just_closed(api, repo))
    for pull in candidates:
        if pull.get("head", {}).get("sha") == sha and (
            pull.get("state") == "open" or (or_merged and merged(pull))
        ):
            return pull
    return None


def just_closed(api: Api, repo: str) -> Iterator[Json]:
    """The pull requests that closed last, which it asks for only when it is read."""
    newest = f"state=closed&sort=updated&direction=desc&per_page={CLOSED}"
    yield from api.get(f"repos/{repo}/pulls?{newest}") or []


def check_runs(api: Api, repo: str, sha: str) -> list[Run]:
    """The latest check run of each check of a commit. Each run of a workflow is a
    check suite of its own, and the API lists the runs of every suite: a check that ran
    again, as the title check does after an edit of the title, counts with its newest
    run alone. Two apps may name a check alike, so the app is part of the check."""
    latest: dict[tuple[str, str], Run] = {}
    page = 1
    while True:
        data = api.get(
            f"repos/{repo}/commits/{sha}/check-runs?per_page={PAGE}&page={page}"
        ) or {"check_runs": []}
        for item in data["check_runs"]:
            run = Run.parse(item)
            key = (run.app, run.name)
            # The ids of check runs grow, so the highest is the newest.
            if key not in latest or run.id > latest[key].id:
                latest[key] = run
        if len(data["check_runs"]) < PAGE:
            return sorted(latest.values(), key=lambda run: (run.name, run.id))
        page += 1


def signatures_required(api: Api, repo: str, base: str) -> bool:
    """Whether a rule of a branch requires signed commits. Any other refusal than that
    of a plan without rulesets is an error: the coach then gives no all-clear."""
    branch = urllib.parse.quote(base, safe="/")
    try:
        rules = list(paged(api, f"repos/{repo}/rules/branches/{branch}"))
    except GitHubError as error:
        if error.status == 403 and NO_RULESETS in error.message.lower():
            return False
        raise
    return any(rule.get("type") == SIGNATURE_RULE for rule in rules)


def unverified_commits(api: Api, repo: str, number: int, base: str) -> list[Unverified]:
    """The commits of a pull request that block its merge: those without a signature
    that GitHub verified, when a rule of the branch that it goes into requires one. A
    merge of "Update branch" and a commit of a bot through the API are verified, and a
    repository without the rule has none, whatever its commits are."""
    if not signatures_required(api, repo, base):
        return []
    unverified = []
    for item in paged(api, f"repos/{repo}/pulls/{number}/commits"):
        verification = (item.get("commit") or {}).get("verification") or {}
        if not verification.get("verified"):
            reason = str(verification.get("reason") or "unknown")
            unverified.append(Unverified(str(item.get("sha") or ""), reason))
    return unverified


def blocked_by_commits(runs: list[Run]) -> list[Run]:
    """The check runs of a head whose commits block its merge: the check of the
    signatures comes first and has failed, whatever GitHub shows of it. It may not have
    ended or even started when the coach runs, and a run that passed, which GitHub
    started late, doesn't turn it back. Its section links to its log, if it has run."""
    own = [run for run in runs if run.app == ACTIONS and run.name == SIGNATURE_CHECK]
    url = own[0].url if own else ""
    failed = Run(SIGNATURE_RUN, SIGNATURE_CHECK, "completed", "failure", url, 0)
    return [failed, *(run for run in runs if run not in own)]


def findings(api: Api, repo: str, run: Run) -> list[Finding]:
    """The errors that a check run reports as annotations, without GitHub's own, and
    the explanations of the coach."""
    if not run.annotations:
        return []
    items = paged(api, f"repos/{repo}/check-runs/{run.id}/annotations")
    found = [
        Finding.parse(item)
        for item in items
        if item.get("annotation_level") == "failure"
        or str(item.get("title") or "").startswith(PREFIX)
    ]
    return [finding for finding in found if not GENERIC.fullmatch(finding.message)]


def parts_of(found: Iterable[Finding], catalog: Catalog, check: str) -> list[Entry]:
    """The checks that the job of a check runs and that the coach explained in its
    annotations, such as each linter that failed in lint."""
    titles = {finding.title for finding in found if finding.coach}
    return [
        entry
        for entry in catalog.checks.values()
        if heading(entry, False, check) in titles
    ]


def section(
    run: Run,
    found: list[Finding],
    catalog: Catalog,
    pull: Json,
    repo: str,
    expanded: bool,
) -> str:
    """The part of the report about one check that failed."""
    base = str(pull["base"]["ref"])
    entry = catalog.check(run.name)
    if entry:
        entry = entry.within(repo, base)
    name = html_code(run.name)
    title = f"<b>{html.escape(entry.title)}</b> · {name}" if entry else name
    lines = [
        f"<details{' open' if expanded else ''}>",
        f"<summary>❌ {title}</summary>",
        "",
    ]
    steps = [
        catalog.steps[step]
        for step in dict.fromkeys(finding.step for finding in found)
        if step in catalog.steps
    ]
    # A check that runs several others, as lint runs every linter, is explained by
    # each of them that failed, and by its own explanation only when it gave that too.
    explained = parts_of(found, catalog, run.name)
    parts = [part for part in explained if entry is None or part.key != entry.key]
    itself = len(parts) < len(explained) or not parts
    # A check that runs scripts/check.sh of this repository is explained by the step
    # that stopped it. Another one that runs a scripts/check.sh, as a variant runs that
    # of the project that it made, keeps its own explanation and names the step.
    own = entry is None or fnmatch.fnmatchcase(run.name, OWN_CHECKS)
    for step in steps:
        lines += [f"It stopped at the step **{step.key}** of `scripts/check.sh`.", ""]
        if not own:
            continue
        lines += details(step.within(repo, base), link(step.docs, repo))
        lines += [
            "Then run every check on your machine with `bash scripts/check.sh`, which "
            "explains each step that fails as well.",
            "",
        ]
    if entry and itself and not (own and steps):
        lines += details(entry, link(entry.docs, repo))
    if not entry and not steps and not parts:
        lines += [
            "The PR coach has no explanation of this check yet; its log says what it "
            f"found. Maintainers explain it in `{PROJECT_CATALOG.as_posix()}`.",
            "",
        ]
    if entry and itself and entry.key == TITLE_CHECK:
        suggestion = suggest_title(
            str(pull.get("title") or ""), str(pull["head"]["ref"])
        )
        lines += ["**A title that passes:**", "", fence("text", [suggestion]), ""]
    for part in parts:
        lines += [f"**{html.escape(part.title)}** · {html_code(part.key)}", ""]
        lines += details(part.within(repo, base), link(part.docs, repo))
    others = [finding for finding in found if not finding.coach]
    if others:
        lines += ["**What the check found:**", ""]
        lines += [finding.markdown() for finding in others[:FINDINGS]]
        if len(others) > FINDINGS:
            lines.append(
                f"- … and {len(others) - FINDINGS} more in the log of the check"
            )
        lines.append("")
    if run.url:
        lines += [f"[The log of the check]({run.url})", ""]
    return "\n".join([*lines, "</details>", ""])


def halted(stopped: list[Run]) -> list[str]:
    """The checks that stopped before the end, which haven't passed."""
    one = len(stopped) == 1
    count = "1 check" if one else f"{len(stopped)} checks"
    lines = [
        f"\u26a0\ufe0f **{count} stopped before the end**, cancelled or held, and "
        f"{'hasn' if one else 'haven'}'t passed until {'it runs' if one else 'they run'} "
        "again. A push runs every check again, and a maintainer can run one again "
        "from its log:",
        "",
    ]
    for run in stopped[:FINDINGS]:
        log = f" · [its log]({run.url})" if run.url else ""
        lines.append(f"- {code(run.name, NAME_LENGTH)}{log}")
    if len(stopped) > FINDINGS:
        lines.append(f"- … and {len(stopped) - FINDINGS} more")
    return lines


def merge_blocked(unverified: int) -> str:
    """What the report says first of commits that block the merge."""
    commits = "1 commit of this pull request has"
    if unverified > 1:
        commits = f"{unverified} commits of this pull request have"
    return (
        "\u26d4 **GitHub blocks the merge until every commit is signed:** "
        f"{commits} no verified signature."
    )


def last_word(failed: int, unfinished: bool) -> str:
    """What the report says first of a pull request that is merged: the last word on
    its checks, some of which may not have ended."""
    if failed:
        count = f"{failed} check{'s' if failed > 1 else ''}"
        return (
            f"**Merged, although {count} failed.** Each one below says what it found, "
            "why it matters and how to fix it. The fix goes into a new pull request."
        )
    if unfinished:
        return "✅ **Merged.** No check had failed. Thank you!"
    return "✅ **Merged.** Every check passed. Thank you!"


def fix_note(sha: str, fixed: Sequence[str]) -> str:
    """What the report says of a head that is a commit of the fix bot."""
    shown = ", ".join(code(path, NAME_LENGTH) for path in fixed[:FINDINGS])
    more = f" and {len(fixed) - FINDINGS} more" if len(fixed) > FINDINGS else ""
    files = f": {shown}{more}" if shown else ""
    return (
        f"🔧 **The fix bot committed the automatic fixes** in {sha[:7]}{files}. They "
        "are what the commands of the checks make; pull the branch before you push "
        "again."
    )


def draft_note(sha: str, drafted: Sequence[str]) -> str:
    """What the report says of a head that is the draft of the fix bot."""
    shown = ", ".join(code(path, NAME_LENGTH) for path in drafted)
    return (
        f"📝 **The fix bot drafted the entry of the changelog** in {sha[:7]}: {shown}, "
        "from the title. Read it, and say in the words of a user what changes for them; "
        "pull the branch before you push again."
    )


def footer(repo: str, sha: str) -> str:
    guide = link("CONTRIBUTING.md#when-a-check-fails", repo)
    return (
        f"<sub>For {sha[:7]}. The PR coach updates this comment after every run of the "
        f"checks. [How it works]({guide})</sub>\n"
    )


def parts_text(parts: Sequence[Part], room: int) -> str:
    """The parts about the pull request, in their order, as many as fit into room, so
    that the comment always fits, however many parts its workflows add."""
    text = ""
    for count, part in enumerate(parts):
        shown = f"{part.text.rstrip()}\n\n"
        if len(text) + len(shown) > room:
            more = len(parts) - count
            return text + f"… and {more} more part{'s' if more > 1 else ''}.\n\n"
        text += shown
    return text


def render(
    repo: str,
    sha: str,
    pull: Json,
    runs: list[Run],
    found: dict[int, list[Finding]],
    catalog: Catalog,
    fixed: Sequence[str] | None = None,
    parts: Sequence[Part] = (),
    unverified: int = 0,
    drafted: Sequence[str] = (),
) -> str:
    """The comment of the PR coach on a pull request; fixed holds the files of the
    head when the fix bot made it, drafted those when the head is its draft of the
    changelog, parts what the report says of the pull request itself, after the checks,
    and unverified how many of its commits block its merge."""
    failed = [run for run in runs if run.failed]
    stopped = [run for run in runs if run.stopped]
    pending = sum(1 for run in runs if run.pending)
    lines = [MARKER, "### PR coach", ""]
    if unverified:
        lines += [merge_blocked(unverified), ""]
    if merged(pull):
        lines += [last_word(len(failed), bool(pending or stopped)), ""]
        # No run of the coach may follow, so it names none that still runs, such as
        # the clean-up that the merge started, and none to start again.
        pending, stopped = 0, []
    elif failed:
        count = f"{len(failed)} check{'s' if len(failed) > 1 else ''}"
        lines += [
            f"**{count} failed.** Each one below says what it found, why it matters "
            "and how to fix it. Push the fix to this branch, and this comment "
            "follows.",
            "",
        ]
    elif pending or stopped:
        lines += ["⏳ No check has failed so far.", ""]
    else:
        lines += ["✅ **Every check passed.** Thank you!", ""]
    # No promise that the comment follows: the coach starts only after the workflows
    # that it watches, and a check may belong to another one or to an app.
    if pending:
        running = "1 check is" if pending == 1 else f"{pending} checks are"
        lines += [f"{running} still running.", ""]
    if stopped:
        lines += [*halted(stopped), ""]
    if fixed is not None:
        lines += [fix_note(sha, fixed), ""]
    if drafted:
        lines += [draft_note(sha, drafted), ""]
    body = "\n".join([*lines, ""])
    about = parts_text(parts, BODY_LENGTH - len(body))
    shown = 0
    for run in failed[:SECTIONS]:
        part = section(
            run, found.get(run.id, []), catalog, pull, repo, len(failed) <= 3
        )
        if len(body) + len(part) + len(about) > BODY_LENGTH:
            break
        body += part + "\n"
        shown += 1
    if shown < len(failed):
        body += f"… and {len(failed) - shown} more; their logs say what they found.\n\n"
    return body + about + footer(repo, sha)


def commit_of_bot(api: Api, repo: str, sha: str) -> tuple[str, list[str]]:
    """The headline and the files of sha when an app made it; nothing for a person."""
    commit = api.get(f"repos/{repo}/commits/{sha}") or {}
    if (commit.get("author") or {}).get("type") != "Bot":
        return "", []
    message = str((commit.get("commit") or {}).get("message") or "")
    files = [str(item.get("filename") or "") for item in commit.get("files") or []]
    return message.partition("\n")[0], files


def fixed_by_bot(api: Api, repo: str, sha: str) -> list[str] | None:
    """The files of sha when it is a commit of the fix bot, an app with its headline."""
    headline, files = commit_of_bot(api, repo, sha)
    return files if headline == FIX_HEADLINE else None


def bot_comments(api: Api, repo: str, number: int) -> list[Json]:
    """The comments of the bot on a pull request; those of anyone else stay as they
    are, even with a marker."""
    return [
        comment
        for comment in paged(api, f"repos/{repo}/issues/{number}/comments")
        if (comment.get("user") or {}).get("login") == BOT
    ]


def marked(comments: Iterable[Json], marker: str) -> list[Json]:
    """The comments whose body starts with marker."""
    return [
        comment
        for comment in comments
        if str(comment.get("body") or "").startswith(marker)
    ]


def apps_only(runs: list[Run]) -> bool:
    """Whether only checks of apps other than the workflows still run: none of the
    workflows that start the coach ends after them."""
    pending = [run for run in runs if run.pending]
    return bool(pending) and all(run.app != ACTIONS for run in pending)


def report(
    api: Api,
    repo: str,
    sha: str,
    number: int | None,
    catalog: Catalog,
    wait: Callable[[float], None] = time.sleep,
    about: Callable[[Json], Sequence[Part]] | None = None,
) -> str:
    """Keeps the one comment of the PR coach on the pull request of sha up to date,
    and says what it did, for the summary of the job. about gives the parts of the
    report about the pull request of a person, such as the release that it makes; a
    pull request of a bot gets none. A pull request whose checks never failed gets no
    comment, unless one of its parts is news or its commits block its merge, which the
    coach asks GitHub itself each time: the report may come before their check ended.
    Auto-merge merges a pull request at the end of its last required check, before the
    coach that this end starts reads it: a merged one so gets the last word in the
    comment that it has, which would else speak of checks that still run for ever."""
    pull = find_pull(api, repo, sha, number, or_merged=True)
    if pull is None:
        return (
            f"{sha[:7]} is no longer the head of an open or merged pull request; no "
            "report.\n"
        )
    number = int(pull["number"])
    runs = check_runs(api, repo, sha)
    unverified: list[Unverified] = []
    if not merged(pull):
        # The checks of other apps start no coach when they end; it waits a little for
        # them.
        for _ in range(WAITS):
            if not apps_only(runs):
                break
            wait(WAIT)
            runs = check_runs(api, repo, sha)
        unverified = unverified_commits(api, repo, number, str(pull["base"]["ref"]))
    if unverified:
        runs = blocked_by_commits(runs)
    comments = bot_comments(api, repo, number)
    comment = next(iter(marked(comments, MARKER)), None)
    if merged(pull) and comment is None:
        return f"#{number} is merged and has no report to end.\n"
    failed = [run for run in runs if run.failed]
    person = (pull.get("user") or {}).get("type") != "Bot"
    parts = list(about(pull)) if about is not None and person else []
    if unverified:
        parts = [part for part in parts if not part.after_merge]
    if comment is None and not failed and not any(part.news for part in parts):
        retire(api, repo, comments, parts)
        return f"No check of #{number} failed; it needs no report.\n"
    # What the checks found, only of those that the report can show: each check that
    # failed has one annotation at least, and the API takes only so many requests.
    found = {run.id: findings(api, repo, run) for run in failed[:SECTIONS]}
    if unverified:
        found[SIGNATURE_RUN] = [commit.finding() for commit in unverified]
    # After the merge, nobody pulls the commit of the fix bot any more.
    headline, files = ("", []) if merged(pull) else commit_of_bot(api, repo, sha)
    body = render(
        repo,
        sha,
        pull,
        runs,
        found,
        catalog,
        files if headline == FIX_HEADLINE else None,
        parts,
        len(unverified),
        files if headline == DRAFT_HEADLINE else (),
    )
    if comment is not None and comment.get("body") == body:
        said = f"The report of #{number} is up to date:\n\n{body}"
    # A push while the coach read the checks: the report of the new head follows, and
    # this one neither overwrites it nor adds a second comment next to it.
    elif find_pull(api, repo, sha, number, or_merged=True) is None:
        return f"{sha[:7]} is no longer the head of #{number}; no report.\n"
    elif comment is None:
        api.post(f"repos/{repo}/issues/{number}/comments", {"body": body})
        said = f"The report of #{number}:\n\n{body}"
    else:
        api.patch(f"repos/{repo}/issues/comments/{comment['id']}", {"body": body})
        said = f"The report of #{number}, updated:\n\n{body}"
    # A part that found no room in the comment replaces no older one yet.
    retire(api, repo, comments, [part for part in parts if part.text.rstrip() in body])
    return said


def retire(api: Api, repo: str, comments: list[Json], parts: Sequence[Part]) -> None:
    """Deletes the comments of the bot whose place the report took: those of the
    retired bots, and those that a part replaces, as the report says what they said."""
    replaced = [part.replaces for part in parts if part.replaces]
    for marker in dict.fromkeys([*RETIRED, *replaced]):
        for old in marked(comments, marker):
            # Someone may have deleted it a moment ago.
            api.delete(f"repos/{repo}/issues/comments/{old['id']}", missing_ok=True)


# ---------------------------------------------------------------- what needs explaining


def required_checks(root: Path) -> list[str]:
    """The checks that the rules of main require, of the blueprint and the project."""
    names: list[str] = []
    for name in ("repository.toml", "repository.project.toml"):
        path = root / ".github" / name
        if path.is_file():
            config: dict[str, Any] = tomllib.loads(path.read_text(encoding="utf-8"))
            names += config.get("branch", {}).get("required_checks", [])
    return list(dict.fromkeys(names))


def check_steps(root: Path) -> list[str]:
    """The steps of scripts/check.sh, by the names that its function step prints: also
    one indented within an if, as the step Checks of this project, which runs only where
    scripts/check-project.sh is."""
    path = root / "scripts/check.sh"
    text = path.read_text(encoding="utf-8") if path.is_file() else ""
    return re.findall(r'^[ \t]*step "([^"$`\\]+)"$', text, re.M)


def undeclared(catalog: Catalog) -> list[str]:
    """The explanations that say neither how the fix bot fixes their check nor why no
    command can."""
    return [
        *(
            f"the check {key}"
            for key, entry in catalog.checks.items()
            if not entry.declared
        ),
        *(
            f"the step {key} of scripts/check.sh"
            for key, entry in catalog.steps.items()
            if not entry.declared
        ),
    ]


def final_steps(catalog: Catalog) -> list[str]:
    """The steps of scripts/check.sh that can't pass when they run again without a
    change, such as the format of the code or Psalm: the flaky-test bot doesn't run a
    job again that failed in one of them. An explanation of the project wins, and one
    that doesn't say runs again."""
    return [key for key, entry in catalog.steps.items() if entry.rerun is False]


def missing(catalog: Catalog, checks: Iterable[str], steps: Iterable[str]) -> list[str]:
    """The checks and the steps that the catalog doesn't explain."""
    return [
        *(f"the check {name}" for name in checks if catalog.check(name) is None),
        *(
            f"the step {name} of scripts/check.sh"
            for name in steps
            if catalog.step(name) is None
        ),
    ]
