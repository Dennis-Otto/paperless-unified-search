"""The packages whose license the dependency review doesn't check: the entries of the
project under allow-dependencies-licenses in .github/dependency-review.yml, and the
blueprint's own action and reusable workflows. The job dependency-review of
.github/workflows/quick-checks.yml hands both to the review as its input
allow-dependencies-licenses, which takes the place of that one key of the file and
leaves every other one, such as allow-licenses, to the project (decision 1201)."""

import re
from itertools import takewhile
from pathlib import Path

DEPENDENCY_REVIEW = ".github/dependency-review.yml"
KEY = "allow-dependencies-licenses"

# The action and the reusable workflows of the issue assistant, which the workflows of
# the blueprint run in every repository. The dependency graph gives an action no
# license, so the review asks GitHub for the license of the default branch of its
# repository, whatever commit the pin names: a new license there would stop every
# update of the blueprint wherever the project doesn't allow it. The update rewrites
# these workflows anyway, and the project's file stays the project's (decision 0143).
# Each package on its own, as the review compares the namespace and the name exactly,
# without a prefix; a test keeps the list equal to the uses: lines of the workflows.
BLUEPRINT_ACTIONS = (
    "pkg:githubactions/Dennis-Otto/issue-assistant",
    "pkg:githubactions/Dennis-Otto/issue-assistant/.github/workflows/"
    "reusable-findings.yml",
    "pkg:githubactions/Dennis-Otto/issue-assistant/.github/workflows/"
    "reusable-issue-assistant.yml",
    "pkg:githubactions/Dennis-Otto/issue-assistant/.github/workflows/"
    "reusable-issue-lifecycle.yml",
    "pkg:githubactions/Dennis-Otto/issue-assistant/.github/workflows/"
    "reusable-labels.yml",
)


def uncommented(line: str) -> str:
    """The line of YAML without its comment, which starts at a # at its beginning or
    after a space; a # in a package URL, before its subpath, follows no space."""
    return re.sub(r"(?:^|\s)#.*", "", line)


def items(values: list[str]) -> list[str]:
    """The items of a list, without the spaces and the quotes around each, and without
    an empty one, such as after the last comma of a flow list."""
    found = []
    for value in values:
        item = value.strip()
        if len(item) > 1 and item[0] == item[-1] and item[0] in "\"'":
            item = item[1:-1].strip()
        if item:
            found.append(item)
    return found


def project_entries(text: str) -> list[str]:
    """The items under allow-dependencies-licenses of the file, in their order: a block
    list, a flow list on one line or more, or a string of items separated by commas,
    quoted or not or as a block of its own after > or |, as the review reads one. Only
    that key: never a license of allow-licenses or an item of another key. A form that
    it doesn't read gives fewer items, and the review with fewer exceptions only fails
    where the project's file would let it pass."""
    lines = iter(text.splitlines())
    for line in lines:
        # The review reads the key with dashes or underscores, quoted or not.
        key = re.match(
            r"""(["']?)allow[-_]dependencies[-_]licenses\1\s*:(.*)""",
            uncommented(line),
        )
        if key:
            break
    else:
        return []
    rest = key[2].strip()
    # The lines after the key, from where the search stopped.
    following = (uncommented(line) for line in lines)
    if rest.startswith("["):
        flow = rest[1:]
        while "]" not in flow:
            flow += " " + next(following, "]")
        return items(flow[: flow.index("]")].split(","))
    if re.fullmatch(r"[>|][-+0-9]*", rest):
        # The lines of the string, which end at the next key of the file.
        block = takewhile(lambda line: not line.strip() or line[0].isspace(), following)
        return items(",".join(block).split(","))
    if len(rest) > 1 and rest[0] == rest[-1] and rest[0] not in rest[1:-1]:
        # One string in quotes, which hold every item; else each has its own.
        rest = rest.strip("\"'")
    if rest:
        return items(rest.split(","))
    listed = []
    for line in following:
        if not line.strip():
            continue
        item = re.match(r"\s*-(?:\s(.*)|$)", line)
        if not item:
            break
        listed.append(item[1] or "")
    return items(listed)


def allowed(root: Path) -> list[str]:
    """The entries of the project, then those of the blueprint that it doesn't have,
    each once; the review compares them without regard to case."""
    path = root / DEPENDENCY_REVIEW
    text = path.read_text(encoding="utf-8") if path.is_file() else ""
    union: list[str] = []
    seen = set()
    for entry in (*project_entries(text), *BLUEPRINT_ACTIONS):
        if entry.casefold() not in seen:
            seen.add(entry.casefold())
            union.append(entry)
    return union


def dependency_review_command(root: Path, output: str | None) -> int:
    """The packages whose license the review doesn't check, one on each line, and with
    an output file of the step, $GITHUB_OUTPUT, also as its output
    allow-dependencies-licenses, separated by commas as the review splits it."""
    union = allowed(root)
    print(
        "The dependency review doesn't check the licenses of the packages of"
        f" {KEY} in {DEPENDENCY_REVIEW} and of the blueprint's own action and"
        " reusable workflows:"
    )
    for entry in union:
        print(f"  {entry}")
    if output:
        with Path(output).open("a", encoding="utf-8") as file:
            file.write(f"{KEY}={','.join(union)}\n")
    return 0
