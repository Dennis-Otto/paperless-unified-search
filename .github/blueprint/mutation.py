"""The weekly mutation tests of mutmut: the plan that splits the code into parts, the
results of each part, and the report of the whole run.

One job can't run every mutant of a large project within the six hours of GitHub:
the plan estimates the mutants of each module and splits the modules into parts of
about the same size, each a job of its own that runs only the mutants of its modules.
Each part keeps its results and the change of each mutant that survived, which mutmut
shows only where its copy of the repository, mutants/, is. The report of the run puts
the parts together into one score, lists first the survivors that change what the
code does, which a test should notice, and opens one issue when the score of main
drops below that of the run before; the issue closes once a run is back at that score.

Before any part, one job runs the stats of mutmut: the whole suite once, with the
trampolines that record which tests reach each function. It takes ten times as long
as the tests, so the job hands its stats to every part, which loads them and runs
only its mutants, and a test that fails without any mutant stops the run there.

A pull request that changes how the mutants run tries a sample in one part: for
mutmut a few of the functions, for Infection, which changes the PHP of a Nextcloud
app in one part, a few of the files.

Every pull request also checks that mutmut writes valid Python for the mutants of the
files that it changes, of every file after a change of what mutmut reads besides the
code: mutmut stops a run at the first file whose mutants don't parse, so the weekly run
would measure nothing. The check calls mutmut's generator as `mutmut run` does, without
the tools of the tests, and names every such file, its function and its mutant.
"""

from __future__ import annotations

import ast
import configparser
import difflib
import fnmatch
import hashlib
import importlib
import inspect
import json
import math
import re
import sys
import tomllib
from collections import Counter
from collections.abc import Callable, Iterable, Mapping, Sequence
from concurrent.futures import Executor, ProcessPoolExecutor, ThreadPoolExecutor
from dataclasses import dataclass
from datetime import datetime
from pathlib import Path
from typing import Any

from blueprint.coach import code, escape_data, escape_property, fence, html_code
from blueprint.github import Api

# A part of the run gets about so many mutants: at the half a mutant a second of a slow
# test suite on the four cores of a runner, as in the integration of
# homedarts-for-autodarts, that is under two hours, and a quick suite needs only one
# part.
PART_MUTANTS = 3000
MOST_PARTS = 8
# A pull request that changes how the mutants run tries a sample of about so many, in
# one part: enough to show a defect of the run within minutes, while the schedule runs
# every part.
SAMPLE_MUTANTS = 200
# Infection, which mutates the PHP of a Nextcloud app, tries the files of a sample of
# about so many lines in a pull request: all of the 17,000 lines of paperless-sync take
# half an hour, a sample of these a minute or two, after the tests have run once.
SAMPLE_LINES = 600
# The files in which Infection looks for the code to change: the configuration that
# Infection reads first, and lib/ without one, as the workflow writes it then.
INFECTION_CONFIGURATIONS = (
    "infection.json5",
    "infection.json",
    "infection.json5.dist",
    "infection.json.dist",
)
PHP_SOURCE = "lib"
# The score and the score of the logic count as dropped when they fall by more than
# so many points: a run measures the same code a little differently at times, as when
# a mutant hits its time limit.
TOLERANCE = 0.5
# The scores of a drop. Each is compared with the highest of the complete runs before,
# not only with the run before: a fall of less than the tolerance each week adds up.
SCORES = ("score", "logic_score")
# The summary shows the changes of so many survivors of the logic and so many rows of
# each table; GitHub takes a summary of up to a MiB. The artifact keeps every one.
MOST_DIFFS = 100
MOST_ROWS = 20
MOST_FAILING = 30
# The functions of the run before a drop that its issue keeps, the most survivors first.
MOST_KEPT = 300
LAST_WORDS = 20
TITLE = "Mutation score dropped"
LABELS = ["maintenance"]
# Greedy: the state holds objects of its own, on the one line of the marker.
MARKER = re.compile(r"<!-- mutation-score (\{.*\}) -->")

# The tool of the PHP of a Nextcloud app, as mutation.json names it, and what its output
# and its text log say: a count with its words, such as "35 mutants were killed by Test
# Framework", the score, a heading of the log, such as "Escaped mutants:", and a mutant
# below it, "1) /home/runner/work/app/app/lib/Sync.php:42    [M] GreaterThan [ID] 1a2b".
INFECTION = "infection"
INFECTION_COUNT = re.compile(r"^ *(\d+) (\S.*?):? *$", re.MULTILINE)
INFECTION_GENERATED = "mutations were generated"
INFECTION_ESCAPED = "covered mutants were not detected"
# What a test or the static analysis caught, as the Covered Code MSI counts it.
INFECTION_CAUGHT = (
    "mutants were killed",
    "mutants were caught",
    "errors were encountered",
    "syntax errors were encountered",
    "time outs were encountered",
)
INFECTION_SCORE = re.compile(r"Covered Code MSI: (\d+(?:\.\d+)?)%")
INFECTION_SECTION = re.compile(r"(\w[\w ]*) mutants:")
INFECTION_MUTANT = re.compile(
    r"\d+\) (?P<path>.+?):(?P<line>\d+) +\[M\] (?P<mutator>\S+)"
)

# The kinds of survivors, in the order in which the summary lists them.
LOGIC = "logic"
VALUE = "value"
TEXT = "text"
KINDS = (LOGIC, VALUE, TEXT)

# ---------------------------------------------------------------- the plan


def kind_of(root: Path) -> str:
    """The tool of the mutation tests: Infection for the PHP of a Nextcloud app, mutmut
    for Python with its pinned requirements, or none."""
    if (root / "appinfo/info.xml").is_file():
        return "php"
    mutmut = (root / ".github/mutation-requirements.txt").is_file() or (
        root / "stacks/mutation/requirements.txt"
    ).is_file()
    if (root / ".python-version").is_file() and mutmut:
        return "python"
    return ""


def default_paths(root: Path) -> list[str]:
    """What the workflow mutates without a configuration of the project, as its step
    writes it into setup.cfg: custom_components/, src/, or the modules of the root and
    its packages without the tests."""
    for folder in ("custom_components", "src"):
        if (root / folder).is_dir():
            return [folder]
    modules = [
        path.name
        for path in root.glob("*.py")
        if path.is_file() and path.name != "conftest.py"
    ]
    packages = [
        path.parent.name
        for path in root.glob("*/__init__.py")
        if path.parent.name != "tests"
    ]
    return sorted(modules + packages)


def configuration(root: Path) -> tuple[list[str], list[str], list[str]] | None:
    """The source paths and the patterns of only_mutate and do_not_mutate of the
    project's own configuration of mutmut, which reads pyproject.toml first."""
    pyproject = root / "pyproject.toml"
    if pyproject.is_file():
        table = tomllib.loads(pyproject.read_text(encoding="utf-8"))
        mutmut = table.get("tool", {}).get("mutmut")
        if isinstance(mutmut, dict):

            def items(key: str) -> list[str]:
                value = mutmut.get(key, [])
                return [value] if isinstance(value, str) else [str(x) for x in value]

            return (
                items("source_paths") or items("paths_to_mutate"),
                items("only_mutate"),
                items("do_not_mutate"),
            )
    parser = configparser.ConfigParser()
    parser.read(root / "setup.cfg", encoding="utf-8")
    if not parser.has_section("mutmut"):
        return None

    def listed(key: str) -> list[str]:
        value = parser.get("mutmut", key, fallback="")
        return [item.strip() for item in value.split("\n") if item.strip()]

    return (
        listed("source_paths") or listed("paths_to_mutate"),
        listed("only_mutate"),
        listed("do_not_mutate"),
    )


def module_name(path: str) -> str:
    """The name under which mutmut names the mutants of a file: blueprint/cli.py has
    blueprint.cli.x_main__mutmut_1, src/ and __init__ leave no trace."""
    name = path.removesuffix(".py").replace("/", ".").removeprefix("src.")
    return name.removesuffix(".__init__")


def mutated(node: ast.FunctionDef | ast.AsyncFunctionDef) -> bool:
    """Whether mutmut changes a function: not one with a decorator other than a lone
    staticmethod or classmethod, which runs as the module loads."""
    if not node.decorator_list:
        return True
    only = node.decorator_list[0]
    return (
        len(node.decorator_list) == 1
        and isinstance(only, ast.Name)
        and only.id in ("staticmethod", "classmethod")
    )


def functions(
    tree: ast.Module,
) -> Iterable[tuple[str, ast.FunctionDef | ast.AsyncFunctionDef]]:
    """The functions of a module and the methods of its classes that mutmut changes,
    each with the name of its mutants, such as x_main or xǁRunǁof; a function within
    one is part of it."""
    for node in tree.body:
        members = node.body if isinstance(node, ast.ClassDef) else [node]
        prefix = f"xǁ{node.name}ǁ" if isinstance(node, ast.ClassDef) else "x_"
        for member in members:
            if isinstance(member, ast.FunctionDef | ast.AsyncFunctionDef) and mutated(
                member
            ):
                yield f"{prefix}{member.name}", member


# mutmut changes no type, no decorator and no text of an f-string, only the code in
# its braces.
SKIPPED = frozenset({"annotation", "returns", "decorator_list", "type_params"})
SWAPPED = frozenset(
    {"lower", "upper", "lstrip", "rstrip", "find", "rfind", "ljust", "rjust", "index"}
    | {"rindex", "removeprefix", "removesuffix", "partition", "rpartition"}
)


def parts_of(function: ast.AST) -> Iterable[ast.AST]:
    stack = [function]
    while stack:
        node = stack.pop()
        yield node
        if isinstance(node, ast.JoinedStr):
            stack += [
                child
                for value in node.values
                if isinstance(value, ast.FormattedValue)
                for child in (value.value, value.format_spec)
                if child is not None
            ]
            continue
        for field, value in ast.iter_fields(node):
            if field not in SKIPPED:
                children = value if isinstance(value, list) else [value]
                stack += [child for child in children if isinstance(child, ast.AST)]


def mutants_of(node: ast.AST, lines: Sequence[bytes]) -> int:
    """The mutants that mutmut 3 makes of one node, about."""
    if isinstance(node, ast.Constant):
        value = node.value
        if isinstance(value, str | bytes):
            # The offset counts the bytes of the line in UTF-8.
            start = lines[node.lineno - 1][node.col_offset :].lstrip(b"rbuRBU")
            if start.startswith((b'"""', b"'''")):
                return 0
            return 1 + (value != value.lower()) + (value != value.upper())
        return int(isinstance(value, bool | int | float | complex))
    if isinstance(node, ast.Call):
        values = [*node.args, *(keyword.value for keyword in node.keywords)]
        # An argument that is None already doesn't become None.
        nones = sum(
            isinstance(value, ast.Constant) and value.value is None for value in values
        )
        arguments = len(values)
        swapped = isinstance(node.func, ast.Attribute) and node.func.attr in SWAPPED
        return arguments - nones + (arguments if arguments > 1 else 0) + swapped
    if isinstance(node, ast.AugAssign | ast.IfExp):
        return 2
    if isinstance(node, ast.BoolOp):
        return len(node.values) - 1
    if isinstance(node, ast.Compare):
        return len(node.ops)
    if isinstance(node, ast.Match):
        return len(node.cases) if len(node.cases) > 1 else 0
    if isinstance(node, ast.AnnAssign):
        return int(node.value is not None)
    return int(
        isinstance(
            node,
            ast.BinOp
            | ast.UnaryOp
            | ast.Assign
            | ast.Lambda
            | ast.Break
            | ast.Continue,
        )
    )


def estimate(source: str) -> dict[str, int] | None:
    """About as many mutants as mutmut 3 makes of each function of a module: of each
    text up to three, of each number, operator, comparison, assignment and condition
    one or two, of each argument of a call one, and one more for leaving it out where
    a call has several. None for code that doesn't parse here, as of a newer Python."""
    try:
        tree = ast.parse(source)
    except SyntaxError:
        return None
    lines = source.encode("utf-8").splitlines()
    found: dict[str, int] = {}
    for name, function in functions(tree):
        found[name] = found.get(name, 0) + sum(
            mutants_of(node, lines) for node in parts_of(function)
        )
    return found


@dataclass(frozen=True)
class Unit:
    """Code that one part runs whole: a module, or a function of a large one, with
    the names of its mutants for mutmut run and the estimate of their number."""

    name: str
    patterns: tuple[str, ...]
    mutants: int


@dataclass(frozen=True)
class Module:
    """A module of mutmut, with the estimate of the mutants of each function."""

    name: str
    functions: dict[str, int]
    # The estimate of code that doesn't parse here, for the whole module.
    lines: int = 0

    @property
    def mutants(self) -> int:
        return sum(self.functions.values()) + self.lines

    def whole(self) -> Unit:
        """The module in one part: its functions start with x_, its methods with xǁ
        and the name of their class."""
        return Unit(self.name, (f"{self.name}.x_*", f"{self.name}.xǁ*"), self.mutants)

    def split(self) -> list[Unit]:
        """Each function in a part of its own. The name of a function that starts the
        name of another, as run does run_all, takes only its own mutants; the others
        also match the tests that cover them, which mutmut runs first."""
        if self.lines:
            return [self.whole()]
        units = []
        for function, count in self.functions.items():
            longer = any(
                other != function and other.startswith(function)
                for other in self.functions
            )
            pattern = f"{self.name}.{function}{'__mutmut_*' if longer else '*'}"
            units.append(Unit(f"{self.name}.{function}", (pattern,), count))
        return units


def modules(root: Path) -> list[Module]:
    """The modules that mutmut mutates, with the estimates of their functions."""
    paths, only, never = configuration(root) or ([], [], [])
    paths = paths or default_paths(root)
    files: set[str] = set()
    for item in paths:
        path = root / item
        if path.is_file():
            files.add(item)
        elif path.is_dir():
            files.update(
                child.relative_to(root).as_posix() for child in path.rglob("*.py")
            )
    found: dict[str, Module] = {}
    for name in sorted(files):
        if only and not any(fnmatch.fnmatchcase(name, pattern) for pattern in only):
            continue
        if any(fnmatch.fnmatchcase(name, pattern) for pattern in never):
            continue
        text = (root / name).read_text(encoding="utf-8", errors="replace")
        estimated = estimate(text)
        # blueprint.py and blueprint/__init__.py name their mutants alike.
        have = found.get(module_name(name), Module(module_name(name), {}))
        if estimated is None:
            have = Module(
                have.name, have.functions, have.lines + len(text.splitlines())
            )
        else:
            merged = dict(have.functions)
            for function, count in estimated.items():
                merged[function] = merged.get(function, 0) + count
            have = Module(have.name, merged, have.lines)
        found[have.name] = have
    # A module whose functions the estimate puts at none may still have mutants, as of
    # code that the estimate misses: only one without a function has none.
    return [module for module in found.values() if module.functions or module.lines]


def split(found: Sequence[Module], parts: int | None) -> list[list[Unit]]:
    """The code in parts of about the same number of mutants, each of which runs in
    one job: so many parts, or as many as the estimate asks for. A module larger than
    a part splits into its functions. Every unit is in a part, also one that the
    estimate puts at no mutant, so that every mutant belongs to a part: such units
    come last, into the smallest parts."""
    total = sum(module.mutants for module in found)
    if parts is None:
        parts = math.ceil(total / PART_MUTANTS)
    parts = max(1, min(parts, MOST_PARTS))
    share = total / parts
    units = [
        unit
        for module in found
        for unit in (module.split() if module.mutants > share else [module.whole()])
    ]
    counted = sum(1 for unit in units if unit.mutants)
    buckets: list[list[Unit]] = [[] for _ in range(min(parts, max(counted, 1)))]
    sizes = [0] * len(buckets)
    for unit in sorted(units, key=lambda unit: (-unit.mutants, unit.name)):
        smallest = sizes.index(min(sizes))
        buckets[smallest].append(unit)
        sizes[smallest] += unit.mutants
    return buckets


def sampled(found: Sequence[Module], mutants: int) -> list[Unit]:
    """The functions of a sample of about so many mutants, for one part, or none when
    the code has no more, which the part then runs whole. The order of a hash of their
    names picks them: a pull request tries the same ones each time, and a new function
    changes the sample by itself only. A function larger than the sample stays out,
    unless every one is."""
    if sum(module.mutants for module in found) <= mutants:
        return []
    units = sorted(
        (unit for module in found for unit in module.split() if unit.mutants),
        key=lambda unit: hashlib.sha256(unit.name.encode()).hexdigest(),
    )
    chosen: list[Unit] = []
    count = 0
    for unit in units:
        if count + unit.mutants <= mutants:
            chosen.append(unit)
            count += unit.mutants
    return chosen or [min(units, key=lambda unit: (unit.mutants, unit.name))]


# A comment of JSON5 on a line of its own; one after a value, such as the // of a URL,
# stays, which the names of the directories don't need.
COMMENT_LINE = re.compile(r"^\s*//.*$", re.MULTILINE)
DIRECTORIES = re.compile(r"""["']?directories["']?\s*:\s*\[([^\]]*)\]""")
EXCLUDES = re.compile(r"""["']?excludes["']?\s*:\s*\[([^\]]*)\]""")
QUOTED = re.compile(r""""([^"\\]*)"|'([^'\\]*)'""")
# A function with a body that does something: an interface, an abstract method or a
# constructor that only promotes its parameters has no code that Infection changes.
PHP_CODE = re.compile(r"\bfunction\b[^;{]*\{\s*[^\s}]")


def infection_configuration(root: Path) -> str:
    """The text of the configuration that Infection reads first, without the comments
    of JSON5 on lines of their own, or nothing without one."""
    for name in INFECTION_CONFIGURATIONS:
        path = root / name
        if path.is_file():
            return COMMENT_LINE.sub("", path.read_text(encoding="utf-8"))
    return ""


def quoted_list(pattern: re.Pattern[str], text: str) -> list[str]:
    """The strings of a list that the pattern finds, read leniently: JSON5 has quotes
    of its own."""
    found = pattern.search(text)
    if not found:
        return []
    return [a or b for a, b in QUOTED.findall(found[1])]


def php_sources(root: Path) -> list[str]:
    """The directories of the code that Infection changes: source.directories of the
    configuration that it reads, of JSON5 or JSON, or lib/, as the workflow writes it
    without one."""
    names = quoted_list(DIRECTORIES, infection_configuration(root))
    return [name.strip("/") for name in names if name.strip("/")] or [PHP_SOURCE]


def php_excluded(path: str, excludes: list[str]) -> bool:
    """Whether source.excludes of Infection leaves out a file, by its path relative to
    its source directory: an entry is a folder or a file there, or a regular
    expression between slashes or hashes, as Infection takes it."""
    for exclude in excludes:
        if len(exclude) > 2 and exclude[0] == exclude[-1] and exclude[0] in "/#":
            if re.search(exclude[1:-1], path):
                return True
        elif exclude.strip("/") and (path + "/").startswith(exclude.strip("/") + "/"):
            return True
    return False


def php_files(root: Path) -> dict[str, int]:
    """The PHP files of the source that have code to change, with their lines; a file
    that source.excludes leaves out has none that Infection changes."""
    excludes = quoted_list(EXCLUDES, infection_configuration(root))
    found: dict[str, int] = {}
    for directory in php_sources(root):
        for path in sorted((root / directory).rglob("*.php")):
            if not path.is_file() or php_excluded(
                path.relative_to(root / directory).as_posix(), excludes
            ):
                continue
            text = path.read_text(encoding="utf-8", errors="replace")
            if PHP_CODE.search(text):
                found[path.relative_to(root).as_posix()] = len(text.splitlines())
    return found


def sampled_files(found: Mapping[str, int], lines: int) -> list[str]:
    """The files of a sample of about so many lines for Infection, or none when the
    code has no more, which the part then runs whole. As sampled() picks functions:
    in the order of a hash of their paths, so that a pull request tries the same ones
    each time; a file larger than the sample stays out, unless every one is."""
    if sum(found.values()) <= lines:
        return []
    paths = sorted(found, key=lambda path: hashlib.sha256(path.encode()).hexdigest())
    chosen: list[str] = []
    count = 0
    for path in paths:
        if count + found[path] <= lines:
            chosen.append(path)
            count += found[path]
    return sorted(chosen) or [min(paths, key=lambda path: (found[path], path))]


def plan(
    root: Path, parts: int | None, sample: bool = False
) -> tuple[str, list[dict[str, Any]]]:
    """The tool and the parts of the run, as the matrix of the workflow takes them.
    One part runs every mutant; several each run those of their code, and the sample
    of a pull request those of its functions, or for Infection those of its files."""
    kind = kind_of(root)
    if not kind:
        return "", []
    if kind != "python":
        # Infection runs in one part; its sample is a few files, one on each line.
        files = sampled_files(php_files(root), SAMPLE_LINES) if sample else []
        return kind, [
            {"part": 1, "parts": 1, "patterns": "\n".join(files), "mutants": 0}
        ]
    if sample:
        found = modules(root)
        chosen = sampled(found, SAMPLE_MUTANTS)
        buckets: list[list[Unit]] = [chosen or [module.whole() for module in found]]
        every = not chosen
    else:
        buckets = split(modules(root), parts)
        every = len(buckets) == 1
    return kind, [
        {
            "part": number,
            "parts": len(buckets),
            # One on each line, for the shell of the step.
            "patterns": ""
            if every
            else "\n".join(pattern for unit in bucket for pattern in unit.patterns),
            "mutants": sum(unit.mutants for unit in bucket),
        }
        for number, bucket in enumerate(buckets, 1)
    ]


def configure(root: Path) -> str | None:
    """The section [mutmut] of setup.cfg for a project without a configuration of
    mutmut of its own, or None: the code that the plan splits, every file of the
    repository, which the tests may read, and no test marked mutation_unsafe, which
    needs the repository itself rather than mutmut's copy. The stats and every part
    write the same one, or mutmut would collect the stats again in each part.
    mutmut reads a list of setup.cfg as one item on each line."""
    if configuration(root) is not None:
        return None
    copied = sorted(
        path.name
        for path in root.iterdir()
        if path.name not in (".git", "mutants", "setup.cfg")
    )

    def listed(key: str, items: Iterable[str]) -> list[str]:
        return [f"{key}=", *(f"    {item}" for item in items)]

    return "\n".join(
        [
            "[mutmut]",
            *listed("source_paths", default_paths(root)),
            *listed("also_copy", copied),
            *listed("pytest_add_cli_args", ["-m", "not mutation_unsafe"]),
            "",
        ]
    )


# ---------------------------------------------------------------- the kinds of survivors

TOKEN = re.compile(
    r"""(?P<comment>\#.*)
    | (?P<string>[A-Za-z]{0,3}(?:"(?:[^"\\\n]|\\.)*"|'(?:[^'\\\n]|\\.)*'))
    | (?P<name>[^\W\d]\w*)
    | (?P<number>\d[\w.]*)
    | (?P<operator>\*\*=?|//=?|<<=?|>>=?|[-+*/%@&|^<>!=:]=|->|\S)""",
    re.VERBOSE,
)
# A text compared with another decides a branch, as in `if kind == "php"`.
COMPARING = frozenset({"==", "!=", "in", "not", "is"})
# So does a text that the code looks up: the key of `data.get("score")`, of
# `os.getenv("CI")`, or the name of `getattr(item, "name")`.
KEY_FIRST = frozenset({"get", "pop", "setdefault", "getenv"})
KEY_SECOND = frozenset({"getattr", "hasattr", "setattr", "delattr"})
OPENING = frozenset({"(", ","})
CLOSING = frozenset({")", ","})
BRACKETS = {")": "(", "]": "[", "}": "{"}


def tokens(line: str) -> list[tuple[str, str]]:
    """The tokens of a line of Python, without comments: enough of a lexer for the
    lines of a change, which may begin or end within a statement. The code in the
    braces of an f-string is code, as mutmut changes it."""
    found = []
    for match in TOKEN.finditer(line):
        kind = str(match.lastgroup)
        text = match[0]
        if kind == "string" and "f" in text[: text.index(text[-1])].lower():
            found += formatted(text)
        elif kind != "comment":
            found.append((kind, text))
    return found


def formatted(text: str) -> list[tuple[str, str]]:
    """The tokens of an f-string: its texts, which mutmut leaves alone, and the
    tokens of the code in its braces."""
    quote = text[-1]
    prefix, _, body = text.partition(quote)
    body = body.removesuffix(quote)
    found: list[tuple[str, str]] = []
    literal = prefix + quote
    depth = start = index = 0
    while index < len(body):
        char = body[index]
        if not depth and body[index : index + 2] in ("{{", "}}"):
            literal += body[index : index + 2]
            index += 1
        elif not depth and char == "{":
            found.append(("string", literal))
            literal = ""
            depth, start = 1, index + 1
        elif not depth:
            literal += char
        elif char in "{}":
            depth += 1 if char == "{" else -1
            if not depth:
                found += tokens(body[start:index])
        index += 1
    if depth:
        found += tokens(body[start:])
    found.append(("string", literal + quote))
    return found


def enclosing(before: Sequence[str]) -> tuple[int, int]:
    """The place of the bracket that is still open before a span of a change, -1 for
    none, and how many commas lie between it and the span."""
    depth = commas = 0
    for index in range(len(before) - 1, -1, -1):
        text = before[index]
        if text in BRACKETS:
            depth += 1
        elif text in BRACKETS.values():
            if not depth:
                return index, commas
            depth -= 1
        elif text == "," and not depth:
            commas += 1
    return -1, commas


def decides(before: Sequence[str], after: Sequence[str]) -> bool:
    """Whether a text at this place decides what the code does: one that it compares,
    a key, as of `now["score"]`, `{"score": …}` or `.get("score")`, the name of
    getattr, or one of the texts after in, as in `state in ("killed", "survived")`."""
    previous = before[-1] if before else ""
    following = after[0] if after else ""
    if previous in COMPARING or following in COMPARING or following == ":":
        return True
    if previous == "[" and following == "]":
        return True
    index, commas = enclosing(before)
    if index < 0:
        return False
    name = before[index - 1] if index else ""
    if before[index] == "(" and (
        (name in KEY_FIRST and not commas) or (name in KEY_SECOND and commas == 1)
    ):
        return True
    return name == "in"


def kind_of_change(
    removed: Sequence[tuple[str, str]],
    added: Sequence[tuple[str, str]],
    before: Sequence[str],
    after: Sequence[str],
) -> str:
    """The kind of one span of a change, with the tokens before and after it."""
    if (
        removed
        and added
        and all(kind == "string" for kind, _ in [*removed, *added])
        and not decides(before, after)
    ):
        return TEXT
    texts = [text for _, text in added]
    if removed and texts == ["None"]:
        return VALUE
    if [text for _, text in removed] == ["None"] and added and added[0][0] == "string":
        return VALUE
    # An argument left out of a call: "a," after "(" or ",", "a" between them and
    # ")" or ",", or ",a" before ")".
    if removed and not added:
        previous = before[-1] if before else ""
        following = after[0] if after else ""
        first, last = removed[0][1], removed[-1][1]
        if (previous in OPENING and (following in CLOSING or last == ",")) or (
            first == "," and following == ")"
        ):
            return VALUE
    return LOGIC


def classify(diff: str) -> str:
    """What a mutant changes, from the diff of mutmut show: only a text, such as a
    message or a help; a value, which it sets to None or leaves out of a call; or the
    logic, such as an operator, a comparison, a number or a condition."""
    old: list[tuple[str, str]] = []
    new: list[tuple[str, str]] = []
    for line in diff.splitlines():
        if line.startswith(("---", "+++", "@@", "#")):
            continue
        if line.startswith(("-", " ")):
            old += tokens(line[1:])
        if line.startswith(("+", " ")):
            new += tokens(line[1:])
    texts = [text for _, text in old]
    matcher = difflib.SequenceMatcher(
        None, texts, [text for _, text in new], autojunk=False
    )
    kinds = set()
    for tag, i1, i2, j1, j2 in matcher.get_opcodes():
        if tag == "equal":
            continue
        # A deletion between equal tokens can sit one place further, as "a," for
        # ",a" of "f(x, a)": the kind of the change is that of any of its places.
        spans = [(i1, i2)]
        if tag == "delete":
            start, end = i1, i2
            while start and texts[start - 1] == texts[end - 1]:
                start, end = start - 1, end - 1
                spans.append((start, end))
            start, end = i1, i2
            while end < len(texts) and texts[start] == texts[end]:
                start, end = start + 1, end + 1
                spans.append((start, end))
        found = {
            kind_of_change(
                old[start:end],
                new[j1:j2],
                texts[:start],
                texts[end:],
            )
            for start, end in spans
        }
        # The mildest kind of its places, since all of them are the same change.
        kinds.add(next(kind for kind in reversed(KINDS) if kind in found))
    return next((kind for kind in KINDS if kind in kinds), LOGIC)


def function_of(name: str) -> str:
    """The function of a mutant as its code names it: blueprint.cli.x_main__mutmut_3
    is blueprint.cli.main, a.b.xǁRunǁof__mutmut_1 is a.b.Run.of."""
    mangled = name.partition("__mutmut_")[0]
    module, _, function = mangled.rpartition(".")
    if function.startswith("xǁ"):
        function = function.removeprefix("xǁ").replace("ǁ", ".")
    else:
        function = function.removeprefix("x_")
    return f"{module}.{function}" if module else function


# ---------------------------------------------------------------- one part

# A line of mutmut results, such as "    a.x_f__mutmut_1: survived".
RESULT = re.compile(r"^\s*(\S+__mutmut_\S+): (.+?)\s*$")
# A line of the short summary of pytest, "FAILED <test> - <message>".
FAILING = ("FAILED ", "ERROR ")
NOTHING_MATCHES = "Filtered for specific mutants, but nothing matches"

Shower = Callable[[str], str]


def last_words(output: str) -> list[str]:
    """The output of mutmut as the log shows it: the last state of each line that its
    spinner redraws with a carriage return."""
    lines = output.removesuffix("\n").split("\n") if output else []
    return [line.rsplit("\r", 1)[-1] for line in lines]


def id_of_test(text: str) -> str:
    """The id of a test at the start of text, up to the first space outside of its
    parameters, which may hold spaces and brackets, as `test[a - b]`."""
    depth = 0
    for index, char in enumerate(text):
        if char == "[":
            depth += 1
        elif char == "]" and depth:
            depth -= 1
        elif char == " " and not depth:
            return text[:index]
    return text


def failing_tests(output: str) -> list[str]:
    """The tests that pytest reports as failed or in error, once each, or else those
    of the tracebacks: pytest may print no short summary, as with -q twice, of the
    project's addopts and of mutmut."""
    found: list[str] = []
    for line in last_words(output):
        line = line.strip()
        prefix = next((start for start in FAILING if line.startswith(start)), "")
        test = id_of_test(line.removeprefix(prefix)) if prefix else ""
        if ("::" in test or test.endswith(".py")) and test not in found:
            found.append(test)
    return found or traceback_tests(output)


# A frame of a traceback of --tb=native, which mutmut asks pytest for, in a test:
# '  File "/home/runner/work/a/a/mutants/tests/test_a.py", line 7, in test_one'.
FRAME = re.compile(r'^\s*File "(?P<path>[^"]+)", line \d+, in (?P<test>test\w*)\s*$')


def traceback_tests(output: str) -> list[str]:
    """The tests of the frames of the tracebacks of pytest, once each, by their path
    in the repository: mutmut runs them in its copy, mutants/."""
    found: list[str] = []
    for line in last_words(output):
        match = FRAME.match(line)
        if not match:
            continue
        path = match["path"].replace("\\", "/").rpartition("/mutants/")[2]
        test = f"{path}::{match['test']}"
        if test not in found:
            found.append(test)
    return found


def collect(
    results: str,
    output: str,
    patterns: Sequence[str],
    status: int,
    part: tuple[int, int],
    show: Shower,
    workers: int = 4,
) -> dict[str, Any]:
    """The results of one part: the status of each of its mutants, the change and the
    kind of each survivor, and the tests that failed without any mutant."""
    statuses: dict[str, str] = {}
    generated = 0
    for line in results.splitlines():
        match = RESULT.match(line)
        if not match:
            continue
        generated += 1
        name, state = match[1], match[2]
        if not patterns or any(fnmatch.fnmatchcase(name, p) for p in patterns):
            statuses[name] = state
    survivors = sorted(name for name, state in statuses.items() if state == "survived")
    with ThreadPoolExecutor(max_workers=max(1, workers)) as pool:
        diffs = list(pool.map(show, survivors))
    measured = any(state in ("killed", "survived") for state in statuses.values())
    return {
        "part": part[0],
        "parts": part[1],
        "status": status,
        # A part whose modules have no mutant at all, which mutmut refuses to run.
        "empty": NOTHING_MATCHES in output,
        "generated": generated,
        "results": statuses,
        "survivors": [
            {"name": name, "kind": classify(diff), "diff": diff_of(diff)}
            for name, diff in zip(survivors, diffs, strict=True)
        ],
        "failing": [] if measured else failing_tests(output),
        "last_words": [] if measured else last_words(output)[-LAST_WORDS:],
    }


def diff_of(shown: str) -> str:
    """The lines of the change from the output of mutmut show, without its headers."""
    lines = shown.splitlines()
    start = next((i for i, line in enumerate(lines) if line.startswith("@@")), 0)
    return "\n".join(line for line in lines[start:] if not line.startswith("@@"))


def no_mutant_ran(part: Mapping[str, Any]) -> str:
    """Why a part measured nothing, for its summary and that of the run."""
    lines = []
    failing = list(part.get("failing") or [])
    if failing:
        lines += [
            "**The tests fail without any mutant.** mutmut first runs the tests once "
            "in its copy of the repository, `mutants/`, which has no Git and holds the "
            "code with every mutant, and these failed there:",
            "",
            *(f"- {code(test)}" for test in failing[:MOST_FAILING]),
        ]
        if len(failing) > MOST_FAILING:
            lines.append(f"- and {len(failing) - MOST_FAILING} more")
        lines += [
            "",
            "A test that can't pass in that copy, because it reads the code as text, "
            "asks Git, starts the tool or runs a copy of it in a folder of its own, "
            "gets the marker "
            "`@pytest.mark.mutation_unsafe`; a test that runs under a cache of "
            "`functools` clears it with `cache_clear()`, since the stats of mutmut run "
            "every test in one process. mutmut stops at the first test that fails: "
            'after `mutmut run` on your machine, `python -m pytest -m "not '
            'mutation_unsafe"` in `mutants/` lists every one.',
            "",
        ]
    lines += [
        "No mutant ran. The end of the output of mutmut:",
        "",
        fence("text", part.get("last_words") or []),
    ]
    return "\n".join(lines)


def no_mutant_ran_error(part: Mapping[str, Any]) -> str:
    """The annotation of a part in which no mutant ran, with the test that failed
    without any: GitHub shows it with the run, and the bot-health bot quotes it in its
    issue, where the exit code of the step would say nothing."""
    failing = list(part.get("failing") or [])
    if failing:
        more = f" and {len(failing) - 1} more" if len(failing) > 1 else ""
        message = (
            f"The tests fail without any mutant: {failing[0]}{more}. A test that can't "
            "pass in the copy of mutmut, mutants/, gets the marker "
            "@pytest.mark.mutation_unsafe; the summary of the job says why."
        )
    else:
        message = (
            "No mutant ran; the summary of the job has the end of the output of mutmut."
        )
    return f"::error title=No mutant ran::{escape_data(message)}"


# ---------------------------------------------------------------- the stats


def read_stats(path: Path) -> dict[str, Any] | None:
    """The stats that mutmut saved in mutants/mutmut-stats.json, which it does only
    once every test passed, or None."""
    try:
        data = json.loads(path.read_text(encoding="utf-8"))
    except (OSError, ValueError):
        return None
    return data if isinstance(data, dict) and "duration_by_test" in data else None


def stopped(output: str) -> dict[str, Any]:
    """The stats that mutmut didn't save, as a part that measured nothing has them:
    the tests that failed without any mutant and the end of its output."""
    return {
        "failing": failing_tests(output),
        "last_words": last_words(output)[-LAST_WORDS:],
    }


def stats_summary(stats: Mapping[str, Any] | None, output: str) -> str:
    """The summary of the job of the stats: what they found, or why mutmut saved
    none, in which case no part starts."""
    lines = ["### The stats of mutmut", ""]
    if stats is not None:
        tests = len(stats.get("duration_by_test") or {})
        functions = len(stats.get("tests_by_mangled_function_name") or {})
        lines.append(
            "The tests ran once in mutmut's copy of the repository, which records the "
            f"tests that reach each function: {tests} tests reach {functions} "
            "functions. Every part loads these stats and runs only its mutants."
        )
    else:
        if NOTHING_MATCHES in output:
            lines += [
                "**mutmut looked for its mutants before it saved its stats.** This "
                "version of mutmut no longer collects them first, so the job of the "
                "stats needs a change before the parts can load them.",
                "",
            ]
        lines += ["No part runs.", "", no_mutant_ran(stopped(output))]
    return "\n".join(lines) + "\n"


# ---------------------------------------------------------------- the whole run


@dataclass(frozen=True)
class Report:
    """The parts of a run put together."""

    parts: int
    reported: list[dict[str, Any]]
    results: dict[str, str]
    survivors: list[dict[str, Any]]
    generated: int

    @classmethod
    def of(cls, found: Iterable[dict[str, Any]]) -> Report:
        reported = sorted(found, key=lambda part: int(part["part"]))
        results: dict[str, str] = {}
        survivors: dict[str, dict[str, Any]] = {}
        for part in reported:
            for name, state in part["results"].items():
                results.setdefault(name, state)
            for survivor in part["survivors"]:
                survivors.setdefault(survivor["name"], survivor)
        return cls(
            parts=max((int(part["parts"]) for part in reported), default=0),
            reported=reported,
            results=results,
            survivors=sorted(survivors.values(), key=lambda item: item["name"]),
            generated=max((int(part["generated"]) for part in reported), default=0),
        )

    def count(self, state: str) -> int:
        return sum(1 for value in self.results.values() if value == state)

    @property
    def killed(self) -> int:
        return self.count("killed")

    @property
    def survived(self) -> int:
        return self.count("survived")

    @property
    def other(self) -> int:
        return len(self.results) - self.killed - self.survived

    def of_kind(self, kind: str) -> list[dict[str, Any]]:
        return [survivor for survivor in self.survivors if survivor["kind"] == kind]

    @property
    def measured(self) -> bool:
        return self.killed + self.survived > 0

    @property
    def missing(self) -> list[int]:
        """The parts of the plan that sent no results, such as one whose job failed
        before its end."""
        have = {int(part["part"]) for part in self.reported}
        return [number for number in range(1, self.parts + 1) if number not in have]

    @property
    def silent(self) -> list[dict[str, Any]]:
        """The parts in which no mutant ran, other than one without mutants."""
        return [
            part
            for part in self.reported
            if not part.get("empty")
            and not any(
                state in ("killed", "survived") for state in part["results"].values()
            )
        ]

    @property
    def stopped(self) -> bool:
        return any(int(part["status"]) == 124 for part in self.reported)

    @property
    def unmatched(self) -> int:
        """The mutants that no part ran, of a module that the plan didn't know."""
        return 0 if self.missing else max(0, self.generated - len(self.results))

    @property
    def complete(self) -> bool:
        return (
            self.measured
            and not self.missing
            and not self.silent
            and not self.stopped
            and not self.unmatched
        )

    @property
    def score(self) -> float:
        return score(self.killed, self.survived)

    @property
    def logic_score(self) -> float:
        return score(self.killed, len(self.of_kind(LOGIC)))

    def by_function(self, kind: str) -> dict[str, int]:
        counts = Counter(function_of(item["name"]) for item in self.of_kind(kind))
        return dict(sorted(counts.items(), key=lambda item: (-item[1], item[0])))

    def data(self, run: str, now: datetime) -> dict[str, Any]:
        """What the next run compares with: mutation.json of the artifact."""
        return {
            "tool": "mutmut",
            "run": run,
            "date": now.isoformat(timespec="seconds"),
            "complete": self.complete,
            "parts": self.parts,
            "killed": self.killed,
            "survived": self.survived,
            "other": self.other,
            "score": round(self.score, 1),
            "logic_score": round(self.logic_score, 1),
            "kinds": {kind: len(self.of_kind(kind)) for kind in KINDS},
            "logic_by_function": self.by_function(LOGIC),
        }

    def results_text(self) -> str:
        """The results as mutmut results writes them, which the dashboard reads."""
        return "".join(
            f"    {name}: {state}\n" for name, state in sorted(self.results.items())
        )


def score(killed: int, survived: int) -> float:
    return 100 * killed / (killed + survived) if killed + survived else 0.0


def percent(value: float) -> str:
    return f"{value:.1f} %"


def dropped(now: Mapping[str, Any], before: Mapping[str, Any]) -> bool:
    """Whether the score or the score of the logic fell since before."""
    return any(float(now[key]) < float(before[key]) - TOLERANCE for key in SCORES)


def comparable(data: Mapping[str, Any] | None) -> bool:
    return bool(
        data
        and data.get("complete")
        and isinstance(data.get("score"), int | float)
        and isinstance(data.get("logic_score"), int | float)
    )


def baseline_of(data: Mapping[str, Any] | None) -> dict[str, Any] | None:
    """What a run compares with: the run before, or, when that was incomplete, the
    last complete run, which an incomplete run keeps as its baseline."""
    if comparable(data):
        assert data is not None
        return dict(data)
    kept = data.get("baseline") if data else None
    return dict(kept) if isinstance(kept, dict) and comparable(kept) else None


def snapshot(data: Mapping[str, Any]) -> dict[str, Any]:
    """A run as a mark or a baseline keeps it, without the runs that it keeps itself."""
    return {
        key: value for key, value in data.items() if key not in ("baseline", "best")
    }


def mark_in(data: Mapping[str, Any] | None) -> dict[str, dict[str, Any]] | None:
    """The high-water mark that a run carries: for the score and for the score of the
    logic, the complete run with the highest since the mark began."""
    best = data.get("best") if data else None
    if isinstance(best, dict) and all(comparable(best.get(key)) for key in SCORES):
        return {key: dict(best[key]) for key in SCORES}
    return None


def best_of(data: Mapping[str, Any] | None) -> dict[str, dict[str, Any]] | None:
    """The high-water mark up to a run, which the next run compares with: the mark of
    the run, or, for a run from before the mark, its baseline as its own mark."""
    found = mark_in(data)
    if found is not None:
        return found
    base = baseline_of(data)
    return {key: snapshot(base) for key in SCORES} if base is not None else None


def raised(
    best: Mapping[str, Mapping[str, Any]] | None, now: Mapping[str, Any]
) -> dict[str, dict[str, Any]] | None:
    """The mark after a run: a complete run that reaches a score of the mark takes its
    place for that score; an incomplete one leaves the mark as it is."""
    if not comparable(now):
        return {key: dict(run) for key, run in best.items()} if best else None
    return {
        key: snapshot(now)
        if best is None or float(now[key]) >= float(best[key][key])
        else dict(best[key])
        for key in SCORES
    }


def run_link(data: Mapping[str, Any], words: str) -> str:
    run = str(data.get("run") or "")
    day = str(data.get("date") or "")[:10]
    text = f"{words} of {day}" if day else words
    return f"[{text}]({run})" if run.startswith("https://") else text


def survivor_details(report: Report, kind: str, most_diffs: int) -> list[str]:
    """The survivors of one kind by function, the most first, each with its change
    while the summary has room for it."""
    lines: list[str] = []
    shown = 0
    by_function: dict[str, list[dict[str, Any]]] = {}
    for survivor in report.of_kind(kind):
        by_function.setdefault(function_of(survivor["name"]), []).append(survivor)
    for function, count in report.by_function(kind).items():
        lines += [f"<details><summary>{html_code(function)}: {count}</summary>", ""]
        for survivor in by_function[function]:
            lines += [code(survivor["name"]), ""]
            if shown < most_diffs:
                lines += [fence("diff", survivor["diff"].splitlines()), ""]
                shown += 1
        lines += ["</details>", ""]
    if shown < len(report.of_kind(kind)):
        lines.append(
            f"The changes of the other {len(report.of_kind(kind)) - shown} are in "
            "`survivors.md` of the artifact *mutation*."
        )
    return lines


def table(counts: Mapping[str, int], most: int) -> list[str]:
    lines = ["| Function | Survivors |", "| --- | --- |"]
    rows = list(counts.items())
    lines += [f"| {code(function)} | {count} |" for function, count in rows[:most]]
    if len(rows) > most:
        rest = sum(count for _, count in rows[most:])
        lines.append(f"| {len(rows) - most} more functions | {rest} |")
    return lines


def summary(
    report: Report,
    now: Mapping[str, Any],
    previous: Mapping[str, Any] | None,
    *,
    most_diffs: int = MOST_DIFFS,
    most_rows: int = MOST_ROWS,
) -> str:
    """The summary of the run in Markdown: the score, the comparison with the run
    before, the survivors of the logic first with their changes, then the others."""
    lines = ["### Mutation tests (mutmut)", ""]
    parts = f", in {report.parts} parts" if report.parts > 1 else ""
    if report.measured:
        lines.append(
            f"**{percent(report.score)}** of the mutants were noticed by a test: "
            f"{report.killed} killed, {report.survived} survived, "
            f"{report.other} other{parts}."
        )
    else:
        lines.append(f"No mutant ran{parts}.")
    for number in report.missing:
        lines += [
            "",
            f"Part {number} of {report.parts} sent no results: its job failed.",
        ]
    if report.stopped:
        lines += [
            "",
            "The run stopped at its time limit; these are the mutants it reached.",
        ]
    if report.unmatched:
        lines += [
            "",
            f"{report.unmatched} mutants belong to no part of the plan, so none of "
            "them ran: the plan didn't know their function.",
        ]
    for part in report.silent:
        heading = (
            f"Part {part['part']} of {part['parts']}: " if report.parts > 1 else ""
        )
        lines += ["", f"{heading}{no_mutant_ran(part)}"]
    if not report.measured:
        return "\n".join(lines) + "\n"
    logic, value, text = (len(report.of_kind(kind)) for kind in KINDS)
    lines += [
        "",
        f"The score of the logic is **{percent(report.logic_score)}**: {logic} of the "
        f"survivors change what the code does, {value} pass None or leave out an "
        f"argument, and {text} change only a text.",
        "",
        comparison(now, previous),
    ]
    if logic:
        lines += [
            "",
            f"#### {logic} survivors change the logic",
            "",
            "Kill these first: each changes an operator, a comparison, a number or a "
            "condition, and no test noticed. A test that fails with the change kills "
            "its mutant; `mutmut show <name>` shows the change, and "
            '`mutmut run "<name>"` tries it again.',
            "",
            *survivor_details(report, LOGIC, most_diffs),
        ]
    if value:
        lines += [
            "",
            f"#### {value} survivors pass None or leave out an argument",
            "",
            "A test that checks what the call gets kills these; often it is a default "
            "that no test needs.",
            "",
            *table(report.by_function(VALUE), most_rows),
        ]
    if text:
        lines += [
            "",
            f"#### {text} survivors change only a text",
            "",
            "Mostly messages, help and log lines. A line whose text no test needs to "
            "check gets `# pragma: no mutate`, and mutmut leaves it alone.",
            "",
            *table(report.by_function(TEXT), most_rows),
        ]
    return "\n".join(lines).rstrip("\n") + "\n"


def comparison(now: Mapping[str, Any], previous: Mapping[str, Any] | None) -> str:
    if not comparable(now):
        return "The run is incomplete, so it is compared with no other."
    if not comparable(previous):
        return "No complete run before this one to compare with."
    assert previous is not None
    if now.get("tool") == INFECTION:
        # Infection sorts no mutants by kind: its score of the logic is its score.
        return (
            f"Since {run_link(previous, 'the run')}: the score "
            f"{percent(float(previous['score']))} → {percent(float(now['score']))}."
        )
    return (
        f"Since {run_link(previous, 'the run')}: the score "
        f"{percent(float(previous['score']))} → {percent(float(now['score']))}, the "
        f"score of the logic {percent(float(previous['logic_score']))} → "
        f"{percent(float(now['logic_score']))}."
    )


# ---------------------------------------------------------------- Infection


def infection_counts(output: str) -> dict[str, int]:
    """The counts of the output of Infection by their words, such as
    "covered mutants were not detected" for "5 covered mutants were not detected"."""
    return {words: int(number) for number, words in INFECTION_COUNT.findall(output)}


def infection_score(output: str) -> float | None:
    """The Covered Code MSI of the output of Infection, the share of the mutants of the
    code that the tests run which they caught; None when it has none, such as after an
    error, or when Infection generated no mutant."""
    found = INFECTION_SCORE.search(output)
    if found is None or not infection_counts(output).get(INFECTION_GENERATED):
        return None
    return float(found[1])


def escaped_mutants(log: str, root: str) -> list[dict[str, str]]:
    """The escaped mutants of the text log of Infection, each with its file from the
    root of the repository, its line and its mutator."""
    prefix = root.replace("\\", "/").rstrip("/") + "/" if root else ""
    found: list[dict[str, str]] = []
    section = ""
    for line in log.splitlines():
        heading = INFECTION_SECTION.fullmatch(line)
        if heading:
            section = heading[1]
            continue
        mutant = INFECTION_MUTANT.match(line)
        if mutant is None or section != "Escaped":
            continue
        path = mutant["path"].replace("\\", "/")
        if prefix and path.startswith(prefix):
            path = path[len(prefix) :]
        found.append(
            {"name": f"{path}:{mutant['line']} {mutant['mutator']}", "file": path}
        )
    return found


def infection_data(
    output: str, log: str, *, root: str, run: str, now: datetime, sample: bool
) -> dict[str, Any]:
    """What the next run compares with, of a run of Infection: mutation.json in the form
    of mutmut, with the Covered Code MSI as the score and as the score of the logic,
    since Infection sorts no mutants by kind, and the files with escaped mutants in
    place of the functions. The sample of a pull request is incomplete."""
    counts = infection_counts(output)
    found = infection_score(output)
    caught = sum(
        number for words, number in counts.items() if words.startswith(INFECTION_CAUGHT)
    )
    escaped = counts.get(INFECTION_ESCAPED, 0)
    by_file = Counter(mutant["file"] for mutant in escaped_mutants(log, root))
    return {
        "tool": INFECTION,
        "run": run,
        "date": now.isoformat(timespec="seconds"),
        "complete": found is not None and not sample,
        "parts": 1,
        "killed": caught,
        "survived": escaped,
        "other": max(0, counts.get(INFECTION_GENERATED, 0) - caught - escaped),
        "score": found or 0.0,
        "logic_score": found or 0.0,
        "kinds": {LOGIC: escaped, VALUE: 0, TEXT: 0},
        "logic_by_function": dict(
            sorted(by_file.items(), key=lambda item: (-item[1], item[0]))
        ),
    }


def infection_summary(
    now: Mapping[str, Any],
    previous: Mapping[str, Any] | None,
    *,
    measured: bool,
    sample: bool,
) -> str:
    """The summary of the report of Infection: its score and the comparison with the
    run before, which the job of the mutants doesn't have."""
    lines = ["### The score of Infection", ""]
    if not measured:
        lines.append(
            "Infection reported no score, so the run is compared with no other; the "
            "summary of the job of the mutants says why."
        )
        return "\n".join(lines) + "\n"
    lines += [
        f"**{percent(float(now['score']))}** of the mutants of the code that the tests "
        f"run were caught: {now['killed']} caught, {now['survived']} escaped, "
        f"{now['other']} other.",
        "",
        "A pull request tries a sample of the files, which is compared with no other "
        "run."
        if sample
        else comparison(now, previous),
    ]
    return "\n".join(lines) + "\n"


# ---------------------------------------------------------------- the issue


@dataclass(frozen=True)
class Issue:
    number: int
    baseline: dict[str, Any]
    # The runs of the marks that the run fell below, which closing it accepts.
    marks: tuple[dict[str, str], ...] = ()


def open_issue_of(api: Api, repo: str) -> Issue | None:
    """The open issue of a drop, with the run before the drop in its marker."""
    listed = api.get(f"repos/{repo}/issues?labels={LABELS[0]}&state=open&per_page=100")
    for item in listed or []:
        match = MARKER.search(str(item.get("body") or ""))
        if "pull_request" in item or not match:
            continue
        try:
            state = json.loads(match[1])
            baseline = state.get("baseline")
        except (ValueError, AttributeError):
            continue
        if comparable(baseline):
            return Issue(int(item["number"]), dict(baseline), marks_in(state))
    return None


def marks_in(state: Mapping[str, Any]) -> tuple[dict[str, str], ...]:
    """The runs of the marks in the marker of an issue, which closing it accepts."""
    marks = state.get("marks")
    return tuple(
        {"run": str(mark.get("run") or ""), "date": str(mark.get("date") or "")}
        for mark in (marks if isinstance(marks, list) else [])
        if isinstance(mark, dict)
    )


def run_of(data: Mapping[str, Any]) -> tuple[str, str]:
    return str(data.get("run") or ""), str(data.get("date") or "")


def accepted_levels(api: Api, repo: str) -> dict[tuple[str, str], dict[str, Any]]:
    """The scores that a maintainer accepted, by the run before each drop and the run of
    each mark that it fell below: an issue of a drop closed as not planned keeps the
    latest run that it showed, which later runs compare with in place of those runs.
    The newest issue counts for a run. Every closed issue of the label counts, however
    many the other bots closed since: only a run below the mark asks for them."""
    levels: dict[tuple[str, str], dict[str, Any]] = {}
    for item in api.get_all(f"repos/{repo}/issues?labels={LABELS[0]}&state=closed"):
        match = MARKER.search(str(item.get("body") or ""))
        if (
            "pull_request" in item
            or item.get("state_reason") != "not_planned"
            or not match
        ):
            continue
        try:
            state = json.loads(match[1])
            baseline, latest = state.get("baseline"), state.get("latest")
        except (ValueError, AttributeError):
            continue
        if comparable(baseline) and comparable(latest):
            for run in (baseline, *marks_in(state)):
                levels.setdefault(run_of(run), dict(latest))
    return levels


def fallen_from(
    api: Api,
    repo: str,
    now: Mapping[str, Any],
    best: Mapping[str, Mapping[str, Any]] | None,
) -> dict[str, Any] | None:
    """The run that a complete run fell furthest below, for the score or the score of
    the logic: the run of the mark of that score, or the score that a maintainer
    accepted below it; None without a drop."""
    if best is None or not any(
        float(now[key]) < float(best[key][key]) - TOLERANCE for key in SCORES
    ):
        return None
    levels = accepted_levels(api, repo)
    falls: list[tuple[float, dict[str, Any]]] = []
    for key in SCORES:
        before = levels.get(run_of(best[key]), best[key])
        fall = float(before[key]) - float(now[key])
        if fall > TOLERANCE:
            falls.append((fall, dict(before)))
    return max(falls, key=lambda item: item[0])[1] if falls else None


def logic_count(data: Mapping[str, Any]) -> int:
    kinds = data.get("kinds")
    return int(kinds.get(LOGIC, 0)) if isinstance(kinds, dict) else 0


def fallen_marks(
    now: Mapping[str, Any], best: Mapping[str, Mapping[str, Any]] | None
) -> tuple[dict[str, str], ...]:
    """The runs of the marks that a run fell below, for the score or the score of the
    logic: the issue keeps them, so that closing it accepts the fall of both."""
    if best is None:
        return ()
    return tuple(
        dict(zip(("run", "date"), run_of(best[key]), strict=True))
        for key in SCORES
        if float(now[key]) < float(best[key][key]) - TOLERANCE
    )


def issue_body(
    now: Mapping[str, Any],
    baseline: Mapping[str, Any],
    marks: Iterable[Mapping[str, str]] = (),
) -> str:
    """The text of the issue: the scores before and now, and the functions with more
    survivors of the logic than before."""

    def kept(data: Mapping[str, Any]) -> dict[str, Any]:
        return {
            **snapshot(data),
            "logic_by_function": dict(
                list(dict(data.get("logic_by_function") or {}).items())[:MOST_KEPT]
            ),
        }

    # The latest run, which later runs compare with once a maintainer accepts it.
    state = json.dumps(
        {
            "baseline": kept(baseline),
            "latest": kept(now),
            "marks": [dict(mark) for mark in marks],
        },
        sort_keys=True,
    ).replace("--", "-\\u002d")
    before = dict(baseline.get("logic_by_function") or {})
    # The marker of an issue keeps the first MOST_KEPT functions of its baseline alone,
    # the most survivors first: one that they lack had as many as the last at most.
    lacking = min(map(int, before.values())) if len(before) == MOST_KEPT else 0
    grown = {
        function: int(count) - int(before.get(function, lacking))
        for function, count in dict(now.get("logic_by_function") or {}).items()
        if int(count) > int(before.get(function, lacking))
    }
    rows = sorted(grown.items(), key=lambda item: (-item[1], item[0]))[:MOST_ROWS]
    infection = now.get("tool") == INFECTION
    lines = [
        f"<!-- mutation-score {state} -->",
        f"The mutation score of the default branch dropped in {run_link(now, 'the run')}"
        f", below that of {run_link(baseline, 'the run')}: more mutants of the code "
        + ("escape" if infection else "survive")
        + ", changes that the tests run but don't check.",
        "",
        "| | Before | Now |",
        "| --- | --- | --- |",
        f"| Score | {percent(float(baseline['score']))} | {percent(float(now['score']))} |",
    ]
    if infection:
        # Infection sorts no mutants by kind: its score of the logic is its score.
        lines.append(
            f"| Escaped mutants | {logic_count(baseline)} | {logic_count(now)} |"
        )
    else:
        lines += [
            f"| Score of the logic | {percent(float(baseline['logic_score']))} | "
            f"{percent(float(now['logic_score']))} |",
            f"| Survivors that change the logic | {logic_count(baseline)} | "
            f"{logic_count(now)} |",
        ]
    if rows:
        lines += [
            "",
            "The files with more escaped mutants than before:"
            if infection
            else "The functions with more survivors of the logic than before:",
            "",
            "| File | More escaped mutants |"
            if infection
            else "| Function | More survivors |",
            "| --- | --- |",
            *(f"| {code(function)} | {count} |" for function, count in rows),
        ]
    kill = (
        "`infection.log` in the artifact *mutation* of the run lists each escaped "
        "mutant with its change. Kill them with a test; a mutant that no test needs to "
        "catch goes into the `ignore` of its mutator in `infection.json5`."
        if infection
        else "The summary of the run lists each survivor with its change. Kill those "
        "of the logic with a test; a text that no test needs to check gets "
        "`# pragma: no mutate`."
    )
    lines += [
        "",
        f"{kill} This issue closes by itself once a weekly run is back at the score "
        "before. To accept the lower score, close it as not planned: later runs "
        "compare with the score of its latest run.",
    ]
    return "\n".join(lines) + "\n"


def keep_issue(
    api: Api, repo: str, now: Mapping[str, Any], previous: Mapping[str, Any] | None
) -> str:
    """Opens the one issue when the score of a complete run dropped below the
    high-water mark of the runs before, keeps it current while it stays below, and
    closes it once a run is back; a line for the summary. A run without a mark
    compares with the run before."""
    if not comparable(now):
        return "An incomplete run leaves the issue of the score as it is."
    issue = open_issue_of(api, repo)
    if issue is not None:
        if dropped(now, issue.baseline):
            api.patch(
                f"repos/{repo}/issues/{issue.number}",
                {"body": issue_body(now, issue.baseline, issue.marks)},
            )
            return f"The score is still below that before the drop: updated #{issue.number}."
        api.post(
            f"repos/{repo}/issues/{issue.number}/comments",
            {
                "body": f"{run_link(now, 'The run')} is back at the score of "
                f"{run_link(issue.baseline, 'the run')} before the drop: "
                f"{percent(float(now['score']))}."
            },
        )
        api.patch(
            f"repos/{repo}/issues/{issue.number}",
            {"state": "closed", "state_reason": "completed"},
        )
        return f"The score is back: closed #{issue.number}."
    best = mark_in(now) or best_of(previous)
    baseline = fallen_from(api, repo, now, best)
    if baseline is None:
        return "The score didn't drop."
    body = issue_body(now, baseline, fallen_marks(now, best))
    response = api.request(
        "POST",
        f"repos/{repo}/issues",
        {"title": TITLE, "body": body, "labels": LABELS},
    )
    return f"The score dropped: opened #{response.data['number']}."


def read_parts(folder: Path) -> list[dict[str, Any]]:
    """The results of the parts that the jobs of the run kept."""
    found = []
    for path in sorted(folder.rglob("part-*.json")):
        data = json.loads(path.read_text(encoding="utf-8"))
        if isinstance(data, dict) and isinstance(data.get("results"), dict):
            found.append(data)
    return found


def read_previous(path: Path | None) -> dict[str, Any] | None:
    """mutation.json of the run before, if its artifact had one."""
    if path is None or not path.is_file():
        return None
    try:
        data = json.loads(path.read_text(encoding="utf-8"))
    except ValueError:
        return None
    return data if isinstance(data, dict) else None


def survivors_text(report: Report) -> str:
    """Every survivor with its change, for the artifact."""
    lines = ["# The surviving mutants", ""]
    for kind, heading in (
        (LOGIC, "Survivors that change the logic"),
        (VALUE, "Survivors that pass None or leave out an argument"),
        (TEXT, "Survivors that change only a text"),
    ):
        found = report.of_kind(kind)
        lines += [f"## {heading}: {len(found)}", ""]
        for survivor in found:
            lines += [
                f"### {code(survivor['name'])}",
                "",
                fence("diff", survivor["diff"].splitlines()),
                "",
            ]
    return "\n".join(lines).rstrip("\n") + "\n"


# ---------------------------------------------------------------- the mutants of a pull request

# What mutmut reads besides the code: a change of one of them checks every file, as
# does a change of how the check itself runs, whose commands are in cli.py.
EVERY_FILE = frozenset(
    {
        ".github/mutation-requirements.txt",
        "stacks/mutation/requirements.txt",
        "pyproject.toml",
        "setup.cfg",
        ".python-version",
        ".github/workflows/mutation.yml",
        ".github/blueprint/mutation.py",
        "blueprint/mutation.py",
        ".github/blueprint/cli.py",
        "blueprint/cli.py",
    }
)
# The most processes that ProcessPoolExecutor takes on Windows, where it raises a
# ValueError above it.
WINDOWS_WORKERS = 61
# The generated lines before and after the error that the summary shows.
AROUND = 3
# mutmut's own generator, which `mutmut run` calls for each file. mutmut has no
# command that only generates the mutants: `mutmut run` collects its stats as well,
# which needs the tools of the tests, so the check calls the generator itself.
GENERATOR = "mutmut.mutation.file_mutation"
# A function whose first mutant the probe knows by its name.
PROBE = "def probe(a):\n    return a + 1\n"
PROBE_MUTANT = "x_probe__mutmut_1"


class Unusable(Exception):
    """mutmut's generator can't be called the way this check calls it: an update of
    mutmut moved or changed what isn't its public interface."""


@dataclass(frozen=True)
class Generator:
    """mutmut's generator of the mutants of a file, and the error of libcst for a file
    whose syntax it can't read, which mutmut copies without any mutant."""

    mutate: Callable[..., Any]
    rejected: type[Exception]

    @classmethod
    def load(cls) -> Generator:
        """The generator of the installed mutmut, which the check calls as `mutmut
        run` does, or Unusable. It never imports mutmut.__main__, which mutmut 3.8
        refuses to load on Windows."""
        try:
            mutate = importlib.import_module(GENERATOR).mutate_file_contents
            rejected = importlib.import_module("libcst").ParserSyntaxError
            inspect.signature(mutate).bind("probe.py", PROBE, None, set())
        except (ImportError, AttributeError, TypeError, ValueError) as error:
            raise Unusable(f"{type(error).__name__}: {error}") from error
        return cls(mutate, rejected)

    def generate(
        self, path: str, source: str
    ) -> tuple[str, dict[str, tuple[int, int]]]:
        """The code with every mutant of a file and the lines of each generated
        function, 1-based and inclusive; no code for a file that libcst can't read.
        No line is covered or excluded, as mutmut has them without
        mutate_only_covered_lines."""
        try:
            mutated = self.mutate(path, source, None, set())
        except self.rejected:
            return "", {}
        try:
            spans = {
                str(name): (int(span.start), int(span.end))
                for name, span in mutated.line_span_by_function_name.items()
            }
            return str(mutated.code), spans
        except (AttributeError, TypeError, ValueError) as error:
            raise Unusable(f"{type(error).__name__}: {error}") from error

    def probe(self) -> None:
        """Makes sure that the generator still answers as this check reads it: the
        first mutant of a known function on the lines that its span names. An update
        of mutmut that changes it fails here, rather than name the wrong function."""
        code, spans = self.generate("probe.py", PROBE)
        lines = code.splitlines()
        start = spans.get(PROBE_MUTANT, (0, 0))[0]
        found = lines[start - 1] if 0 < start <= len(lines) else ""
        if not found.lstrip().startswith(f"def {PROBE_MUTANT}("):
            raise Unusable(
                f"the generated function {PROBE_MUTANT} is not on the lines that "
                f"line_span_by_function_name names, {sorted(spans)[:3]}"
            )


@dataclass(frozen=True)
class Invalid:
    """A file for which mutmut writes code that isn't Python: the first mutant that
    the parser stops at, and the line of the def of its function."""

    path: str
    line: int
    module: str
    function: str
    mutant: str
    message: str
    excerpt: tuple[str, ...]

    @classmethod
    def of(
        cls,
        path: str,
        source: str,
        code: str,
        spans: Mapping[str, tuple[int, int]],
        error: SyntaxError,
    ) -> Invalid:
        """The mutant whose generated lines hold the error of the parser."""
        at = error.lineno or 1
        name = next(
            (name for name, (start, end) in spans.items() if start <= at <= end), ""
        )
        module = module_name(path)
        mutant = f"{module}.{name}" if name else ""
        function = function_of(mutant).removeprefix(f"{module}.") if name else ""
        defs = dict(functions(ast.parse(source)))
        mangled = name.partition("__mutmut_")[0]
        line = defs[mangled].lineno if mangled in defs else 1
        lines = code.splitlines()
        last = min(len(lines), at + AROUND)
        width = len(str(last))
        excerpt = tuple(
            f"{'>' if number == at else ' '} {number:>{width}} | {lines[number - 1]}".rstrip()
            for number in range(max(1, at - AROUND), last + 1)
        )
        return cls(path, line, module, function, mutant, error.msg, excerpt)

    def annotation(self) -> str:
        """The error on the line of the def of the function, which GitHub shows in
        the files of the pull request."""
        where = f"{self.function} of {self.module}" if self.function else self.module
        mutant = f"its mutant {self.mutant}" if self.mutant else "its code with mutants"
        message = (
            f"mutmut writes invalid Python for {where}: {mutant} doesn't parse "
            f"({self.message}), so the weekly run of the mutation tests would stop "
            "before any mutant. Write the construct another way that means the same; "
            "the summary of the job shows the generated lines."
        )
        place = f"file={escape_property(self.path)},line={self.line}"
        title = "title=mutmut writes invalid Python"
        return f"::error {place},{title}::{escape_data(message)}"

    def summary(self) -> list[str]:
        """The file, the function, the mutant, the message and the generated lines."""
        where = code(self.path)
        if self.function:
            where = f"{code(self.function)} in {where}"
        mutant = (
            f"the mutant {code(self.mutant)}"
            if self.mutant
            else "the code with mutants"
        )
        return [
            f"- {where}: {mutant} doesn't parse, {code(self.message)}.",
            "",
            fence("text", self.excerpt),
            "",
        ]


def source_paths(root: Path) -> list[str]:
    """The paths that mutmut mutates: those of the project's own configuration, or
    those that the workflow writes into setup.cfg. Empty when the configuration names
    none, as mutmut then guesses them."""
    configured = configuration(root)
    if configured is not None:
        return [path.removeprefix("./").strip("/") for path in configured[0]]
    return default_paths(root)


def changes(root: Path, changed: Sequence[str] | None) -> tuple[str, list[str]]:
    """What the job mutation mutants checks: none in a project without mutmut; every
    file without a list of the changes, as on a schedule, or after a change of what
    mutmut reads besides the code; else the changed files of the code that are still
    there, or none of them, unchanged: a file that the pull request deletes, or
    renames away, has no mutants left to check."""
    if kind_of(root) != "python":
        return "none", []
    if changed is None or EVERY_FILE & set(changed):
        return "every", []
    paths = source_paths(root)
    files = sorted(
        path
        for path in set(changed)
        if path.endswith(".py")
        and (root / path).is_file()
        and (
            not paths
            or any(path == each or path.startswith(f"{each}/") for each in paths)
        )
    )
    return ("files", files) if files else ("unchanged", [])


def mutated_files(only: Sequence[str] | None) -> list[str]:
    """The files that `mutmut run` mutates, from the folder that mutmut runs in: those
    of its source paths that its should_mutate() takes, by only_mutate and
    do_not_mutate; of them only those in the list, if there is one."""
    try:
        settings = importlib.import_module("mutmut.configuration").config()
        walk = importlib.import_module("mutmut.utils.file_utils").walk_source_files
        found = [
            Path(path).as_posix() for path in walk() if settings.should_mutate(path)
        ]
    except (ImportError, AttributeError, TypeError) as error:
        raise Unusable(f"{type(error).__name__}: {error}") from error
    wanted = None if only is None else set(only)
    return sorted(path for path in found if wanted is None or path in wanted)


def invalid_in(path: str) -> Invalid | None:
    """The first invalid mutant of one file, in a process of its own: what
    create_mutants_for_file of mutmut checks before it stops a run."""
    source = Path(path).read_text(encoding="utf-8")
    code, spans = Generator.load().generate(path, source)
    try:
        ast.parse(code)
    except SyntaxError as error:
        return Invalid.of(path, source, code, spans, error)
    return None


def pool(workers: int) -> Executor:
    """One process for each CPU: the mutants of a large project take minutes of CPU."""
    if sys.platform == "win32":
        workers = min(workers, WINDOWS_WORKERS)
    return ProcessPoolExecutor(max_workers=workers)


def mutants(files: Sequence[str], workers: int) -> list[Invalid]:
    """Every file for which mutmut writes invalid Python: unlike `mutmut run`, which
    stops at the first one, the check goes on, so that one run names all of them."""
    Generator.load().probe()
    if not files:
        return []
    with pool(max(1, min(workers, len(files)))) as running:
        found = list(running.map(invalid_in, files))
    return [invalid for invalid in found if invalid is not None]


def mutants_summary(checked: Sequence[str], invalid: Sequence[Invalid]) -> str:
    """The summary of the job: the files whose mutants don't parse, or how many do."""
    if not invalid:
        if not checked:
            return "mutmut mutates none of the files that the pull request changes.\n"
        files = "1 file" if len(checked) == 1 else f"{len(checked)} files"
        return f"mutmut writes valid Python for every mutant of {files}.\n"
    lines = [
        "### mutmut writes invalid Python",
        "",
        "The weekly run of the mutation tests would stop before any mutant, as mutmut "
        "stops at the first file whose mutants don't parse. Write each construct "
        "another way that means the same, such as `not (a <= b)` in place of a `not` "
        "whose condition a formatter wraps in parentheses of its own, or take the fix "
        "of mutmut once Renovate brings it; never take the function out of the "
        "mutation tests.",
        "",
    ]
    for each in invalid:
        lines += each.summary()
    return "\n".join(lines)


def unusable_error(error: Unusable, version: str) -> str:
    """The annotation of a generator that can't be called, which is no fault of the
    code."""
    message = (
        f"The check calls the generator of mutmut {version}, mutate_file_contents of "
        f"{GENERATOR}, which isn't mutmut's public interface, and can't call it as it "
        f"did: {error}. That is no fault of the code: mutation mutants in "
        "blueprint/mutation.py of the blueprint must follow the new version of mutmut."
    )
    return f"::error title=mutmut's generator can't be called::{escape_data(message)}"
