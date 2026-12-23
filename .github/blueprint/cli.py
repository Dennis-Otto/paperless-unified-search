"""The command line of blueprint.py."""

from __future__ import annotations

import argparse
import contextlib
import importlib.metadata
import json
import os
import re
import shutil
import subprocess
import sys
import textwrap
import tomllib
import webbrowser
from collections.abc import Callable, Sequence
from concurrent.futures import ThreadPoolExecutor
from datetime import UTC, datetime
from pathlib import Path
from typing import Any
from xml.etree import ElementTree

import blueprint
from blueprint import (
    advisories,
    after_checks,
    after_release,
    annotate,
    best_practices,
    composer_refresh,
    decisions,
    dependabot,
    ending,
    lock_age,
    locks,
    mutation,
    npm_overrides,
    npm_refresh,
    release_checks,
    release_commit,
    renovate_fix,
    same_files,
    screenshots,
    translations,
    versions,
    website,
)
from blueprint.adopt import AdoptError, adopt
from blueprint.answers import change
from blueprint.app import TIMEOUT, connect, register
from blueprint.auto_merge import turn_on
from blueprint.binaries import binaries
from blueprint.bootstrap import CreateError, create, doctor
from blueprint.bot_health import renovate_report, sweep, watch_run, watch_stop
from blueprint.branches import job_from, next_branch
from blueprint.changelog import (
    FRAGMENTS,
    FragmentError,
    beta_notes,
    fragment_problems,
    heal,
    read_fragments,
    release_changelog,
    release_notes,
    released_fragments,
)
from blueprint.checklist import SETTINGS_APPLY, checklist, describe_steps
from blueprint.coach import (
    CATALOG,
    PROJECT_CATALOG,
    Catalog,
    CatalogError,
    Part,
    check_steps,
    escape_data,
    escape_property,
    final_steps,
    link,
    missing,
    plain,
    required_checks,
    summary,
    undeclared,
    unknown,
    unverified_commits,
)
from blueprint.coach import annotation as coach_annotation
from blueprint.coach import report as coach_report
from blueprint.coverage_comment import Coverage, coverage_comment
from blueprint.dependency_release import DAILY, dependency_release, schedule_time
from blueprint.dependency_release import notice as release_notice
from blueprint.dependency_review import dependency_review_command
from blueprint.diagrams import (
    SOURCES,
    commit_request,
    extract,
    follow,
    keep,
    listing,
    report,
)
from blueprint.fixes import (
    MAIN_EVENTS,
    Fixes,
    FixLoop,
    NoList,
    acknowledge,
    collect,
    commander,
    commit_on_command,
    commit_onto_branch,
    decide_command,
    downloader,
    fix_own,
    fix_text,
    fixers,
    heal_main,
    load,
    own_fix,
    plan,
    report_kept,
    run_until_done,
    suggest,
    waits_for,
    watched,
    writes_in,
)
from blueprint.fixes import keep as keep_fixes
from blueprint.github import Api, GitHubError, Json, current_repo
from blueprint.migrate import (
    BY_HAND,
    KEEP,
    Migration,
    Move,
    migrate,
    move_lines,
    moved_lines,
    unlisted,
)
from blueprint.notices import third_party_notices
from blueprint.outage import (
    catches_up,
    check_unavailable,
    couldnt_start,
    failed_unstarted,
    sit_out,
    unreachable,
)
from blueprint.overrides import unexpected_version, write_overrides
from blueprint.ownership import check as ownership_check
from blueprint.pages import (
    BLOCK_WORDS,
    CELL_WORDS,
    RECORDS,
    Layout,
    annotation,
    command,
    fixed,
    layouts,
    long_blocks,
    long_cells,
    pages,
)
from blueprint.pr_report import about as pr_parts
from blueprint.settings import (
    CONFIG,
    TARGET,
    ConfigError,
    Settings,
    apply,
    check,
    describe,
    fitted,
    kept,
    line_of,
    offered_only,
    read_plan,
    unlisted_actions,
    unlisted_targets,
    widen_selected_actions,
)
from blueprint.site_check import annotation as site_annotation
from blueprint.site_check import check as check_site
from blueprint.site_check import map_rule
from blueprint.stale_runs import cancel_stale_runs
from blueprint.unreleased import close_unreleased
from blueprint.update import SOURCE, Outdated, gh, update_pull_request
from blueprint.vex import openvex
from blueprint.workflows import COMMAND as REGISTER_COMMAND
from blueprint.workflows import (
    known_text,
    local_workflows,
    register_workflows,
    wait_until_known,
)


def text_of(path: Path) -> str:
    """The text of a file that a command names; an error with its name when it is no
    UTF-8, such as what > of PowerShell 5 wrote."""
    try:
        return path.read_text(encoding="utf-8")
    except UnicodeDecodeError as error:
        raise ValueError(f"{path} is no text in UTF-8") from error


def changelog_command(arguments: argparse.Namespace) -> int:
    if arguments.command == "beta":
        text = text_of(Path(arguments.file))
        fragments = read_fragments(Path(arguments.fragments))
        sys.stdout.write(beta_notes(arguments.version, text, fragments))
        return 0
    if arguments.command == "fragments":
        return fragments_command(arguments)
    if arguments.command == "vex":
        accepted = Path(arguments.file)
        text = text_of(accepted) if accepted.is_file() else ""
        document = openvex(
            arguments.repo, arguments.tag, arguments.timestamp, text, arguments.version
        )
        if document is not None:
            sys.stdout.write(document)
        return 0
    if arguments.command == "notices":
        sbom = json.loads(text_of(Path(arguments.sbom)))
        sys.stdout.write(third_party_notices(arguments.version, sbom))
        return 0
    read = [text_of(Path(name)) for name in arguments.files]
    if arguments.action == "notes":
        sys.stdout.write(release_notes(arguments.version, *read))
        return 0
    main, branch = read
    fragments = read_fragments(Path(arguments.fragments))
    sys.stdout.write(release_changelog(arguments.version, main, branch, fragments))
    if arguments.taken:
        taken = released_fragments(arguments.version, branch, fragments)
        Path(arguments.taken).write_text(
            "".join(f"{path}\n" for path in taken), encoding="utf-8", newline="\n"
        )
    return 0


def fragments_command(arguments: argparse.Namespace) -> int:
    """Checks the fragments as the release takes them in: the problems on stdout, one
    on each line, for the check of a pull request to show. With --fix, it renames each
    heading that surely means a kind of change first, and names each renaming."""
    folder = Path(arguments.folder)
    changelog = Path(arguments.file)
    text = text_of(changelog) if changelog.is_file() else ""
    if arguments.fix:
        for said in heal(folder, text):
            print(said)
    fragments = read_fragments(folder)
    problems = fragment_problems(fragments, text)
    for problem in problems:
        print(problem)
    if not problems:
        print(f"The {len(fragments)} fragment(s) in {folder.name}/ are fine.")
    return 1 if problems else 0


def coverage_command(arguments: argparse.Namespace) -> int:
    # The coverage bot runs in the checkout at the path where the checks ran.
    root = Path.cwd()
    head = Coverage.read(Path(arguments.head), root)
    base_file = Path(arguments.base)
    base = Coverage.read(base_file, root) if base_file.is_file() else None
    sys.stdout.write(coverage_comment(head, base))
    return 0


def annotate_command(arguments: argparse.Namespace, root: Path) -> int:
    """The annotations of a tool of scripts/check.sh, after what it wrote: it reads
    that from its input and passes it on as it is."""
    found = annotate.annotations_of(
        arguments.tool,
        arguments.report,
        root.resolve(),
        sys.stdin.buffer,
        sys.stdout.buffer,
    )
    sys.stdout.flush()
    for line in found:
        print(line)
    return 0


def read_coverage(head: str, base: str) -> tuple[Coverage, Coverage | None] | None:
    """The coverage reports of a pull request and of main for its report, none when
    the tests kept none. A pull request from a fork writes its report as it likes, and
    one that can't be read leaves the coverage out of the report."""
    root = Path.cwd()
    try:
        found = Coverage.read(Path(head), root)
        base_file = Path(base)
        before = (
            Coverage.read(base_file, root) if base and base_file.is_file() else None
        )
    except (OSError, ElementTree.ParseError, ValueError):
        return None
    return found, before


def ownership_command(arguments: argparse.Namespace, root: Path) -> int:
    """The step of the check lint, which needs neither the API nor the settings."""
    try:
        listing = arguments.changed.read_bytes()
        part_diff = (
            arguments.parts_diff.read_text(encoding="utf-8", errors="replace")
            if arguments.parts_diff
            else ""
        )
    except OSError as error:
        print(f"blueprint.py: {error}", file=sys.stderr)
        return 2
    return ownership_check(
        root,
        listing,
        part_diff=part_diff,
        branch=arguments.branch,
        head_repo=arguments.head_repo,
        repo=arguments.repo or "",
        author_type=arguments.author_type,
        mode=arguments.mode,
    )


def explain_command(arguments: argparse.Namespace, root: Path) -> int:
    """What failed and how to fix it: in the log, and in the CI also in the summary
    of the job and as an annotation, from the variables that GitHub sets."""
    catalog = Catalog.load(root)
    if arguments.action == "verify":
        gaps = missing(catalog, required_checks(root), check_steps(root))
        for gap in gaps:
            print(
                f"blueprint.py: {gap} has no explanation; add it to "
                f"{PROJECT_CATALOG.as_posix()}",
                file=sys.stderr,
            )
        silent = undeclared(catalog)
        for gap in silent:
            print(
                f"blueprint.py: the explanation of {gap} has no autofix: the commands "
                "that fix what it finds, or the reason why no command can",
                file=sys.stderr,
            )
        for step in catalog.unmarked:
            print(
                f"blueprint.py: the step {step} of {CATALOG.as_posix()} doesn't say in "
                "rerun whether it can pass when it runs again without a change: true "
                "for one that downloads or runs tests, false for one that can't",
                file=sys.stderr,
            )
        if gaps or silent or catalog.unmarked:
            return 1
        print(
            "Every required check and every step of scripts/check.sh is explained, "
            "every explanation says how it fixes itself or why it can't, and every "
            "step whether it can pass when it runs again."
        )
        return 0
    if arguments.action == "final-steps":
        # For the flaky-test bot, from the catalog of the default branch.
        for step in final_steps(catalog):
            print(step)
        return 0
    # A check that runs several others, as lint runs every linter, explains each of
    # them that failed, and itself only when none did.
    if not arguments.parts:
        explain(catalog, arguments.name, arguments.step)
    for part in arguments.parts:
        explain(catalog, part, arguments.step, within=arguments.name)
    return 0


def explain(catalog: Catalog, name: str, step: bool, within: str = "") -> None:
    """What a check or a step found and how to fix it: in the log, and in the CI also
    in the summary of the job and as its annotation; within names the check whose job
    ran it, if another one."""
    entry = catalog.step(name) if step else catalog.check(name)
    if entry is None:
        text = unknown(name, step)
        sys.stdout.write(text)
    else:
        repo = os.environ.get("GITHUB_REPOSITORY") or None
        # The branch that a pull request goes into, which the runner names for it.
        entry = entry.within(repo, os.environ.get("GITHUB_BASE_REF") or None)
        sys.stdout.write(plain(entry, step, within))
        if os.environ.get("GITHUB_ACTIONS") == "true":
            print(coach_annotation(entry, step, within))
        url = link(
            entry.docs,
            repo,
            os.environ.get("GITHUB_SERVER_URL") or "https://github.com",
        )
        text = summary(entry, step, url, within)
    to_summary(text)


def to_summary(text: str) -> None:
    """Text at the end of the summary of the job, in the CI."""
    target = os.environ.get("GITHUB_STEP_SUMMARY")
    if target:
        with Path(target).open("a", encoding="utf-8") as file:
            file.write(text + "\n")


def signatures_command(api: Api, repo: str, arguments: argparse.Namespace) -> int:
    """The check signed commits: each commit of the pull request that blocks its merge,
    as an annotation and in the summary. It fails as GitHub's rule blocks the merge."""
    unverified = unverified_commits(api, repo, arguments.pull, arguments.base)
    if not unverified:
        print(f"No commit of #{arguments.pull} blocks its merge.")
        return 0
    for commit in unverified:
        print(commit.annotation())
    to_summary("\n".join(commit.finding().markdown() for commit in unverified))
    return 1


NO_RELEASE_TO_FOLLOW = (
    "No release of the last days, older than two hours, starts anything after it."
)


def bot_health_command(
    api: Api, repo: str, arguments: argparse.Namespace, root: Path
) -> int:
    now = datetime.now(UTC)
    notices: list[str] = []
    if arguments.action == "run":
        print(watch_run(api, repo, arguments.run_id, now, notices))
        for notice in notices:
            print(notice, file=sys.stderr)
        return 0
    if arguments.action == "stopped":
        text, done = watch_stop(api, repo, arguments.run_id)
        print(text)
        return 0 if done else 1
    if arguments.action == "after-release":
        print(after_release.look(api, repo, root, now) or NO_RELEASE_TO_FOLLOW)
        return 0
    if arguments.action == "sweep":
        summary, healthy = sweep(api, repo, root, now, notices=notices)
        print(summary, end="")
        try:
            followed = after_release.look(api, repo, root, now)
        except GitHubError as error:
            followed = f"Couldn't look: {error}"
            healthy = healthy and catches_up(error)
        if followed:
            print(f"\n#### What follows a release\n\n{followed}")
        for notice in notices:
            print(notice, file=sys.stderr)
        return 0 if healthy else 1
    complete = arguments.result == "success"
    logs = map(Path, arguments.log)
    print(renovate_report(api, repo, logs, arguments.run, complete=complete), end="")
    return 0


def show_mutant(name: str) -> str:
    """The change of a mutant, as mutmut show prints it: mutmut of this Python, which
    the step installed, without the folder of the project ahead of its modules."""
    return subprocess.run(
        [sys.executable, "-X", "utf8", "-P", "-m", "mutmut", "show", name],
        capture_output=True,
        encoding="utf-8",
        errors="replace",
        check=False,
    ).stdout


def read_output(path: Path) -> str:
    """What a tool printed, with the carriage returns of its spinner."""
    if not path.is_file():
        return ""
    with path.open(encoding="utf-8", errors="replace", newline="") as file:
        return file.read()


def parts_count(text: str) -> int | None:
    """The number of parts of a run: auto, or none, for the estimate."""
    if text in ("", "auto"):
        return None
    if not text.isdigit() or int(text) < 1:
        raise ValueError(f"the parts of a run are a number or auto, not {text!r}")
    return int(text)


def keep_run(
    now: dict[str, Any], last: dict[str, Any] | None, out: Path
) -> dict[str, Any] | None:
    """Writes mutation.json of a run into out, with the high-water mark and the
    baseline that the next run compares with, and previous.json, what the run compared
    with, for the job that keeps the issue of a drop; that run, if there is one."""
    previous = mutation.baseline_of(last)
    # The high-water mark, which the next run compares with, so that a fall of less
    # than the tolerance each week still adds up to a drop.
    best = mutation.raised(mutation.best_of(last), now)
    # An incomplete run keeps the last complete one, so that the next run compares
    # with that, and a drop past an incomplete run still shows.
    if not now["complete"] and previous is not None:
        now["baseline"] = previous
    if best is not None:
        now["best"] = best
    out.mkdir(parents=True, exist_ok=True)
    (out / "mutation.json").write_text(
        json.dumps(now, ensure_ascii=False, indent=1) + "\n", encoding="utf-8"
    )
    if previous is not None:
        (out / "previous.json").write_text(
            json.dumps(previous, ensure_ascii=False, indent=1) + "\n", encoding="utf-8"
        )
    return previous


def infection_report(arguments: argparse.Namespace) -> int:
    """The report of a run of Infection from the logs that its job handed on: its
    score, compared with the run before, mutation.json for the issue of a drop and the
    next run, and the logs, which the dashboard reads; it fails without a score."""
    logs = Path(arguments.logs_folder)
    out = Path(arguments.out)

    def read(name: str) -> str:
        path = logs / name
        if not path.is_file():
            return ""
        return path.read_text(encoding="utf-8", errors="replace")

    output = read("infection-output.log")
    now = mutation.infection_data(
        output,
        read("infection.log"),
        root=arguments.root,
        run=arguments.run,
        now=datetime.now(UTC),
        sample=arguments.sample,
    )
    previous = keep_run(now, mutation.read_previous(arguments.previous), out)
    for path in sorted(logs.glob("infection*.log")):
        shutil.copyfile(path, out / path.name)
    measured = mutation.infection_score(output) is not None
    sys.stdout.write(
        mutation.infection_summary(
            now, previous, measured=measured, sample=arguments.sample
        )
    )
    return 0 if measured else 1


def listed_files(path: str | None) -> list[str] | None:
    """The paths of a file, one on each line, as git diff --name-only writes them; None
    without a file."""
    if path is None:
        return None
    text = Path(path).read_text(encoding="utf-8")
    return [line.strip() for line in text.splitlines() if line.strip()]


def mutation_changes(arguments: argparse.Namespace, root: Path) -> int:
    """What the job mutation mutants checks: none, unchanged, every or files, whose
    list goes into the file of --out."""
    what, files = mutation.changes(root, listed_files(arguments.changed))
    if arguments.out:
        text = "".join(f"{path}\n" for path in files)
        Path(arguments.out).write_text(text, encoding="utf-8", newline="\n")
    print(what)
    return 0


def mutation_mutants(arguments: argparse.Namespace, root: Path) -> int:
    """The files for which mutmut writes invalid Python, each with an annotation on
    the def of its function; the summary goes to the output."""
    try:
        with contextlib.chdir(root):
            files = mutation.mutated_files(listed_files(arguments.files))
            invalid = mutation.mutants(files, os.cpu_count() or 1)
    except mutation.Unusable as error:
        try:
            version = importlib.metadata.version("mutmut")
        except importlib.metadata.PackageNotFoundError:
            version = "(not installed)"
        print(mutation.unusable_error(error, version), file=sys.stderr)
        return 1
    for each in invalid:
        print(each.annotation(), file=sys.stderr)
    print(mutation.mutants_summary(files, invalid), end="")
    return 1 if invalid else 0


def mutation_command(
    arguments: argparse.Namespace,
    root: Path,
    api: Api | None,
) -> int:
    if arguments.action == "plan":
        kind, parts = mutation.plan(
            root, parts_count(arguments.parts), arguments.sample
        )
        print(f"kind={kind}")
        print(f"parts={json.dumps(parts, ensure_ascii=False)}")
        for part in parts:
            if kind == "php":
                # Infection counts its mutants itself, as it makes them.
                sample = part["patterns"].splitlines()
                what = f"the sample: {', '.join(sample)}" if sample else "every file"
                print(f"Infection changes {what}.", file=sys.stderr)
                continue
            print(
                f"Part {part['part']} of {part['parts']}: about {part['mutants']} "
                "mutants",
                file=sys.stderr,
            )
        return 0
    if arguments.action == "changes":
        return mutation_changes(arguments, root)
    if arguments.action == "mutants":
        return mutation_mutants(arguments, root)
    if arguments.action == "configure":
        section = mutation.configure(root)
        if section is None:
            print("The project configures mutmut itself; setup.cfg stays as it is.")
            return 0
        setup = root / "setup.cfg"
        before = setup.read_text(encoding="utf-8") if setup.is_file() else ""
        if before and not before.endswith("\n"):
            before += "\n"
        setup.write_text(before + section, encoding="utf-8", newline="\n")
        print(section, end="")
        return 0
    if arguments.action == "stats":
        printed = read_output(Path(arguments.output))
        stats = mutation.read_stats(root / arguments.stats)
        print(mutation.stats_summary(stats, printed), end="")
        if stats is None:
            print(
                mutation.no_mutant_ran_error(mutation.stopped(printed)), file=sys.stderr
            )
            return 1
        return 0
    if arguments.action == "collect":
        number, _, total = arguments.part.partition("/")
        output = Path(arguments.output)
        part = mutation.collect(
            Path(arguments.results).read_text(encoding="utf-8", errors="replace"),
            read_output(output),
            arguments.patterns.split(),
            arguments.status,
            (int(number), int(total or 1)),
            show_mutant,
            os.cpu_count() or 4,
        )
        Path(arguments.out).write_text(
            json.dumps(part, ensure_ascii=False, indent=1) + "\n", encoding="utf-8"
        )
        silent = mutation.Report.of([part]).silent
        if silent:
            # The reason in the summary, and the annotation, which names the test that
            # failed, in the log.
            print(mutation.no_mutant_ran(part))
            print(mutation.no_mutant_ran_error(part), file=sys.stderr)
        return 1 if silent else 0
    if arguments.action == "issue":
        folder = Path(arguments.folder)
        now = mutation.read_previous(folder / "mutation.json")
        if now is None:
            print(f"No mutation.json in {folder}: the issue stays as it is.")
            return 1
        previous = mutation.read_previous(folder / "previous.json")
        api = api or Api()
        repo = arguments.repo or current_repo(api)
        print(mutation.keep_issue(api, repo, now, previous))
        return 0
    if arguments.action == "infection":
        return infection_report(arguments)
    report = mutation.Report.of(mutation.read_parts(Path(arguments.parts_folder)))
    now = report.data(arguments.run, datetime.now(UTC))
    out = Path(arguments.out)
    previous = keep_run(now, mutation.read_previous(arguments.previous), out)
    (out / "results.txt").write_text(report.results_text(), encoding="utf-8")
    (out / "survivors.md").write_text(mutation.survivors_text(report), encoding="utf-8")
    sys.stdout.write(mutation.summary(report, now, previous))
    return 0 if report.measured and not report.silent and not report.missing else 1


def diagrams_command(arguments: argparse.Namespace, root: Path) -> int:
    if arguments.action == "keep":
        print(listing(keep(root, arguments.folder)), end="")
        return 0
    if arguments.action == "commit":
        if not arguments.repo:
            print("blueprint.py: diagrams commit needs --repo", file=sys.stderr)
            return 2
        request = commit_request(
            arguments.folder,
            arguments.repo,
            arguments.branch,
            arguments.head,
            arguments.headline,
            arguments.body,
        )
        print(json.dumps(request))
        return 0
    if arguments.action == "report":
        print(report(arguments.folder, arguments.kind), end="")
        return 0
    if arguments.action == "check":
        stale = [found for found in follow(root, write=False) if found.line]
        for found in stale:
            print(
                f"{found.path.as_posix()}:{found.line}: the alt of the picture of "
                f"{found.source.as_posix()} isn't its accTitle and accDescr; bash "
                "scripts/diagrams.sh --extract writes them into it"
            )
        return 1 if stale else 0
    for found in follow(root):
        if found.line:
            print(
                f"{found.path.as_posix()}:{found.line}: the alt of the picture repeats "
                f"{found.source.as_posix()} again"
            )
        else:
            print(
                f"{found.path.as_posix()}: its labels lost their HTML, which the "
                "pictures show as text"
            )
    extracted = extract(root)
    for diagram in extracted:
        known = "" if diagram.new else ", which was there already"
        print(f"{diagram.page.as_posix()}: {diagram.source.as_posix()}{known}")
    if extracted:
        print(
            f"{len(extracted)} diagram(s) became pictures of their sources in "
            f"{SOURCES.as_posix()}/."
        )
    else:
        print("No ```mermaid block in the Markdown.")
    return 0


def screenshots_command(arguments: argparse.Namespace, root: Path) -> int:
    if arguments.action == "due":
        ready, reason = screenshots.due(
            root, arguments.since, arguments.until, arguments.paths, arguments.script
        )
        print(reason)
        return 0 if ready else 1
    # The settings of the checkout: in the job with the release app, those of main.
    found_settings = screenshots.settings(root)
    if arguments.action == "plan":
        print(screenshots.plan(found_settings), end="")
        return 0
    files = found_settings.files
    if arguments.action == "collect":
        collected = screenshots.collect(arguments.folder, arguments.shards, files)
        print(screenshots.summary(collected), end="")
        return 0
    if arguments.action in ("keep", "restore"):
        folder = arguments.folder if arguments.action == "keep" else None
        try:
            found = screenshots.keep(root, folder, files)
        except ModuleNotFoundError as error:
            # Pillow compares the pixels; a project's own tools may not have it.
            wanted = ".github/screenshots-requirements.txt"
            if not (root / wanted).is_file():
                wanted = "stacks/screenshots/requirements.txt"
            print(
                f"blueprint.py: screenshots {arguments.action} needs {error.name}:"
                f" python3 -m pip install --require-hashes -r {wanted}",
                file=sys.stderr,
            )
            return 2
        print(screenshots.summary(found), end="")
        if arguments.action == "restore":
            repository = arguments.repo or screenshots.repository_of(root)
            pages = screenshots.correct_work_tree(root, found, repository)
            corrected = screenshots.corrections(pages)
            if corrected:
                print(f"\n{corrected}", end="")
        return 0
    if arguments.action == "commit" and not arguments.repo:
        print("blueprint.py: screenshots commit needs --repo", file=sys.stderr)
        return 2
    repository = arguments.repo or screenshots.repository_of(root)
    pages = screenshots.pages_of_folder(root, arguments.folder, repository, files)
    if arguments.action == "parts":
        print(len(screenshots.parts(arguments.folder, pages=pages, files=files)))
        return 0
    if arguments.action == "overtaken":
        moved, reason = screenshots.overtaken(
            screenshots.written(arguments.folder, pages, files),
            json.loads(arguments.compared.read_text(encoding="utf-8")),
            arguments.base,
        )
        print(reason)
        # Not 1, which an error that the command does not catch returns as well.
        return 0 if moved else 3
    if arguments.action == "commit":
        request = screenshots.commit_request(
            arguments.folder,
            arguments.repo,
            arguments.branch,
            arguments.head,
            arguments.headline,
            arguments.body,
            arguments.part,
            pages,
            files,
        )
        print(json.dumps(request))
        return 0
    text = screenshots.report(
        arguments.folder, arguments.sha, arguments.run, arguments.script, pages, files
    )
    print(text, end="")
    return 0


def fix_command(arguments: argparse.Namespace, root: Path) -> int:
    """The fixes that a command makes, on your machine and in the check that failed."""
    if arguments.action == "text":
        fixed = fix_text(root)
        for path in fixed:
            print(
                f"{path}: LF line endings, no trailing whitespace, a line break at its end"
            )
        print(
            f"{len(fixed)} text file(s) fixed."
            if fixed
            else "Every text file is clean."
        )
        return 0
    if arguments.action == "version":
        return fix_version(root, arguments.base or os.environ.get(versions.BASE))
    if arguments.action == "keep":
        print("\n".join(report_kept(keep_fixes(root, arguments.folder), kept=True)))
        return 0
    catalog = Catalog.load(root)
    commands = fixers(catalog, root, arguments.check)
    what = arguments.check or "the steps of scripts/check.sh"
    if not commands:
        print(f"No command of the explanations fixes what {what} found.")
        return 0
    lines = [
        "### Fixed by a command",
        "",
        f"The commands that fix what {what} found, from `autofix` of the explanations:",
        "",
        *run_until_done(commands, root),
        "",
    ]
    if arguments.keep is None:
        lines.append("`git diff` shows what they changed; commit it.")
    else:
        lines += report_kept(keep_fixes(root, arguments.keep), kept=True)
    print("\n".join(lines))
    return 0


def fix_version(root: Path, base: str | None = None) -> int:
    """Writes the version of the manifest of the release bot back into each file that
    has another one; a file without a version at the place of the step Version stays
    for a person, and so does every file where the manifest names another version than
    on the base of the pull request."""
    done = versions.fix(root, base or None)
    if done.version is None:
        print(f"{versions.MANIFEST} names no version, so there is none to write.")
        return 0
    if done.changed:
        for file in done.left:
            print(
                f"{file.path}: has version {file.found}, and the manifest {done.version}"
                if file.found is not None
                else f"{file.path}: has no version where the step Version reads it"
            )
        print(
            f"{versions.MANIFEST} names version {done.version}, but "
            f"{done.released or 'no version'} on the base of the pull request. Only "
            "the release bot changes it, so the fix writes no version: "
            + (
                f"set it back to {done.released}, or bring the branch up to date with "
                "the base if a release came since."
                if done.released is not None
                else "give each file its version by hand."
            )
        )
        return 1
    for file in done.fixed:
        print(
            f"{file.path}: version {done.version} of the release bot, "
            f"in place of {file.found}"
        )
    for file in done.left:
        print(
            f"{file.path}: has no version where the step Version reads it; "
            f"give it version {done.version}"
        )
    if done.fixed:
        print(f"{len(done.fixed)} file(s) have the version of the release bot again.")
    elif not done.left:
        print(f"Every file has the version of the release bot, {done.version}.")
    return 1 if done.left else 0


def kept_fixes(folder: Path, root: Path) -> Fixes:
    """The fixes that fix collect downloaded into folder, one folder for each check,
    each file where the catalog of main in root lets its check write it."""
    if not folder.is_dir():
        return Fixes({})
    folders = sorted(path for path in folder.iterdir() if path.is_dir())
    return load(folders, writes_in(root))


def fix_own_command(api: Api, repo: str, arguments: argparse.Namespace) -> int:
    """The title and the entry of a pull request from a branch of this repository: what
    the bot fixes of them, and with --app also the fixes, as that app."""
    number = int(arguments.pull) if arguments.pull else None
    if arguments.app:
        sys.stdout.write(
            fix_own(api, repo, arguments.sha, number, arguments.app, arguments.url)
        )
        return 0
    found = own_fix(api, repo, arguments.sha, number)
    to_fix = found.title or found.path
    job_output(
        arguments.output,
        f"action={'fix' if to_fix else ''}\npull={found.number or ''}\n",
    )
    sys.stdout.write(found.text)
    return 0


def job_output(output: str | Path | None, lines: str) -> None:
    """Adds lines to the outputs of the step, when the job asks for them."""
    if output:
        with Path(output).open("a", encoding="utf-8") as file:
            file.write(lines)


def look_command(api: Api, repo: str, arguments: argparse.Namespace, root: Path) -> int:
    """What the other bots after the checks have to do for the head of a pull request,
    as outputs of the job of the coach, which starts their jobs only then."""
    number = int(arguments.pull) if arguments.pull else None
    found, unknown = after_checks.look(
        api, repo, arguments.sha, number, arguments.failed, root
    )
    job_output(arguments.output, after_checks.outputs(found))
    sys.stdout.write(after_checks.summary(unknown))
    return 0


def renovate_fix_command(
    api: Api, repo: str, arguments: argparse.Namespace, root: Path
) -> int:
    """The fix of a Renovate update: decide after a run of a check of a pull request
    of Renovate whether the engine writes a fix, with its context, or commit the fix
    that the engine wrote and open its pull request."""
    if arguments.action == "decide":
        decision = renovate_fix.decide(
            api,
            repo,
            root,
            arguments.run,
            attempt=arguments.attempt,
            own=arguments.own_run,
            now=datetime.now(UTC),
        )
        if decision.go:
            renovate_fix.write_context(api, repo, decision, arguments.folder)
        values = renovate_fix.outputs(decision)
        job_output(
            arguments.output,
            "".join(f"{key}={value}\n" for key, value in values.items()),
        )
        sys.stdout.write(renovate_fix.summary_of(decision))
        return 0
    sys.stdout.write(
        renovate_fix.apply_fix(
            api,
            repo,
            root,
            arguments.folder,
            number=arguments.pull,
            head=arguments.head,
            app=arguments.app,
            engine=arguments.engine,
            url=arguments.url,
        )
    )
    return 0


def fix_command_command(
    api: Api, repo: str, arguments: argparse.Namespace, root: Path
) -> int:
    """The command /fix in a comment on a pull request: who gave it, what the bot does,
    and the fixes of its head downloaded into the folder."""
    user = commander(api, repo, arguments.comment)
    if not user:
        print(f"Comment {arguments.comment} is no command of the fix bot.")
        return 0
    job_output(arguments.output, "command=true\n")
    acknowledge(api, repo, arguments.comment)
    try:
        decided = decide_command(
            api,
            repo,
            arguments.pull,
            user,
            arguments.folder,
            downloader(api, repo),
            watched(root),
            writes=writes_in(root),
        )
    except NoList as error:
        print(f"::error::{error}", file=sys.stderr)
        print(error)
        return 1
    fork = bool(decided.repository) and decided.repository != repo
    job_output(
        arguments.output,
        f"action={decided.action}\nsha={decided.sha}\n"
        f"repository={decided.repository}\nbranch={decided.branch}\n"
        f"fork={str(fork).lower()}\n",
    )
    sys.stdout.write(decided.text)
    return 0


def fix_bot_command(
    api: Api, repo: str, arguments: argparse.Namespace, root: Path
) -> int:
    """The fix bot after the checks: collect the fixes of a commit and decide, then
    commit them, suggest them or keep the pull request of main."""
    if arguments.action == "own":
        return fix_own_command(api, repo, arguments)
    if arguments.action == "command":
        return fix_command_command(api, repo, arguments, root)
    if arguments.action == "collect":
        number = int(arguments.pull) if arguments.pull else None
        try:
            workflows = watched(root)
            found = collect(
                api,
                repo,
                arguments.run,
                arguments.sha,
                arguments.event,
                arguments.branch,
                arguments.folder,
                downloader(api, repo),
                workflows,
                waits=waits_for(arguments.event, number),
            )
            decided = plan(
                api,
                repo,
                arguments.sha,
                arguments.event,
                arguments.branch,
                number,
                load(found.folders, writes_in(root)),
                workflows.listed,
                found.late,
            )
        except (FixLoop, NoList) as error:
            # The annotation in the log, the reason in the summary as well.
            print(f"::error::{error}", file=sys.stderr)
            print(error)
            job_output(arguments.output, "stopped=true\n")
            return 1
        job_output(
            arguments.output,
            f"action={decided.action}\npull={decided.number or ''}\n"
            + (f"unread={decided.unread}\n" if decided.unread else ""),
        )
        sys.stdout.write(decided.text)
        return 0
    fixes = kept_fixes(arguments.folder, root)
    if arguments.action == "commit" and arguments.pull:
        pushed = commit_on_command(
            api,
            repo,
            int(arguments.pull),
            arguments.repository or repo,
            arguments.branch,
            arguments.sha,
            fixes,
            arguments.app,
            arguments.url,
        )
        job_output(arguments.output, f"suggest={str(pushed.to_suggest).lower()}\n")
        said = pushed.text
    elif arguments.action == "commit":
        said = commit_onto_branch(
            api,
            repo,
            arguments.branch,
            arguments.sha,
            fixes,
            arguments.app,
            arguments.url,
            arguments.unread,
        )
    elif arguments.action == "suggest":
        said = suggest(api, repo, int(arguments.pull), arguments.sha, fixes)
    else:
        said = heal_main(
            api,
            repo,
            arguments.sha,
            arguments.base,
            fixes,
            arguments.app,
            arguments.url,
        )
    sys.stdout.write(said)
    return 0


def binaries_command(root: Path) -> int:
    """The binary files of Git that nobody can review, one on each line, and in the CI
    also as annotations of those files."""
    found = binaries(root)
    for binary in found:
        print(f"{binary.path}: {binary.problem}")
    if not found:
        print(
            "Every binary file is a picture, a video, a sound, a font, a document or an "
            "input of the fuzz tests."
        )
        return 0
    if os.environ.get("GITHUB_ACTIONS") == "true":
        for binary in found:
            print(
                annotate.Annotation(
                    "Binary files", f"{binary.path} {binary.problem}", binary.path
                ).command()
            )
    print(
        f"Remove the {len(found)} file(s) from Git: a release builds what it ships from "
        "the sources, and a tool that a check needs comes from its package manager or a "
        "download pinned by its checksum, as the OSPS Baseline of OpenSSF asks "
        "(OSPS-QA-05.01 and 05.02). Delete a file that isn't in Git yet, or ignore it "
        "in .gitignore when a tool writes it."
    )
    return 1


def decisions_command(arguments: argparse.Namespace, root: Path) -> int:
    """What is wrong with the numbers of the records of the decisions and with their
    index, one on each line, and in the CI also as annotations of the index; with
    --fix, the index first, where only it is wrong, and with --complete, as the
    release writes it, with the row and the status of every record. In the CI of a
    pull request, a record that main doesn't have takes the number of the pull
    request or of an issue that it fixes (decision 1033)."""
    folder = decisions.FOLDER
    names = decisions.names_of(root, folder)
    if not names:
        print(f"{folder}/ holds no records of decisions, so nothing to check.")
        return 0
    path = root / folder / decisions.INDEX
    index = path.read_text(encoding="utf-8") if decisions.INDEX in names else None
    complete = arguments.complete
    if (
        (arguments.fix or complete)
        and index is not None
        and (complete or decisions.index_findings(names, index))
    ):
        new = decisions.fixed(
            index,
            names,
            lambda name: (root / folder / name).read_text(encoding="utf-8"),
            complete=complete,
        )
        # A fix that changes nothing, such as of a row whose file is gone, says nothing.
        if new != index:
            path.write_text(new, encoding="utf-8", newline="\n")
            print(f"{folder}/{decisions.INDEX}: the rows of the index are fixed")
            index = new
    records, strays = decisions.numbered(names)
    pull = decisions.pull_request_of(root, os.environ, folder)
    numbers = strays + decisions.number_findings(records)
    if pull is not None:
        numbers += decisions.pull_request_findings(records, pull)
        if pull.main is None:
            print(
                f"The records of main aren't in this checkout of pull request "
                f"#{pull.number}, which the merge of fetch-depth 2 brings, so the step "
                "checks only that each number is a record's own."
            )
    rows = [] if index is None else decisions.index_findings(names, index)
    if not numbers and not rows:
        count = sum(len(files) for files in records.values())
        print(
            f"Each of the {count} record(s) of {folder}/ has a number of its own"
            + (
                ", and its index lists each once, in order."
                if index is not None
                else f"; the folder has no index, {decisions.INDEX}."
            )
        )
        return 0
    for finding in numbers + rows:
        print(f"{folder}: {finding}")
    if os.environ.get("GITHUB_ACTIONS") == "true":
        place = f"{folder}/{decisions.INDEX}" if index is not None else ""
        for finding in numbers + rows:
            # A finding of one record starts with its file, which the pull request has.
            name = finding.partition(" ")[0]
            file = f"{folder}/{name}" if name in names else place
            print(annotate.Annotation("Records of decisions", finding, file).command())
    if numbers:
        own = (
            f", {decisions.own_number(pull.main, pull.number):04d},"
            if pull is not None and pull.main is not None
            else ""
        )
        print(
            "Another pull request took the number first, or a file is no record: a new "
            f"record takes the number of its pull request{own} or that of an issue that "
            "the pull request fixes, which its description names as Fixes #…, in the "
            "name of its file and in each link to it. Only you can choose which record "
            "moves, so no command renames one."
        )
    if rows and (arguments.fix or complete):
        print(
            "The rows that these lines name need you: a row of a file that the folder "
            "doesn't have, or two rows of one record that say different things."
        )
    elif rows:
        print(
            f"{command(root)} decisions --fix fixes what only the index gets wrong: "
            "the number of a row, the row of a renamed record, a row twice and the "
            "order of the rows."
        )
    return 1


def translations_command(arguments: argparse.Namespace, root: Path) -> int:
    """What is wrong with the catalogs of the translations, one on each line, and in
    the CI also as annotations at their lines; with --fix, what a command can fix
    first."""
    result = translations.check(root, arguments.fix)
    for path in result.fixed:
        print(f"{path}: in step with its source now")
    found = result.findings
    if not result.catalogs:
        print("No catalogs of translations, so nothing to check.")
        return 0
    if not found:
        print(
            f"Each of the {result.catalogs} catalog(s) of translations has the texts "
            "of its source, with their placeholders, and no other."
        )
        return 0
    for finding in found:
        print(finding.text())
    if os.environ.get("GITHUB_ACTIONS") == "true":
        for finding in found:
            print(
                annotate.Annotation(
                    "Translations", finding.message, finding.path, finding.line
                ).command()
            )
    if any(finding.fixable for finding in found):
        print(
            f"{command(root)} translations --fix brings the order of the texts, the "
            "stale ones and the copies in step with their source."
        )
    if not all(finding.fixable for finding in found):
        print(
            "A text without words or with other placeholders needs words in its "
            "language, which only a person can write: write them, or ask in the pull "
            "request for a maintainer or a native speaker to add them."
        )
    return 1


def file_of_the_project(level: str, path: str, message: str, line: int = 0) -> str:
    """The annotation of a file of the project that a release moves, or of its line that
    names a removed file."""
    place = f"file={escape_property(path)}" + (f",line={line}" if line else "")
    return f"::{level} {place},title=Files of the project::{escape_data(message)}"


def migrate_command(arguments: argparse.Namespace, root: Path) -> int:
    """What the releases of the blueprint move in the files of the project, one on each
    line, and in the CI also as annotations of those files; with --fix, it moves them.
    The lines of the project that name a file that a release removed count too: a page
    of Markdown moves to the file that took its place, and every other line is a
    warning for a person, which fails nothing (decision 1051)."""
    if arguments.since is not None:
        return removed_command(arguments.since, root)
    ci = os.environ.get("GITHUB_ACTIONS") == "true"
    found = migrate(root, arguments.fix)
    by_hand = migrate(root, arguments.fix and arguments.by_hand, BY_HAND)
    left = [] if arguments.fix and arguments.by_hand else by_hand
    named = moved_lines(root)
    pages = [item for item in named if item.fixable]
    if arguments.fix:
        move_lines(root, pages)
    for migration in [*found, *by_hand]:
        print(f"{migration.path}: {migration.summary}")
    for item in named:
        print(item.describe())
        if ci and not item.fixable:
            print(file_of_the_project("warning", item.path, item.describe(), item.line))
    if len(pages) < len(named):
        print(
            "A person changes the other lines that name a removed file, as no bot "
            "changes a workflow, a file under .github/, a file that isn't a page of "
            "Markdown or a name that nothing replaces. A line that stays as it is, "
            f"such as one about the history of the project, says `{KEEP}` in a "
            "comment; `blueprint.py checklist` lists the lines until then."
        )
    moves = len(found) + len(pages) + len(by_hand) - len(left)
    if arguments.fix or not moves:
        if moves or not left:
            print(
                f"{moves} move(s) of a release done in the files of the project."
                if moves
                else "The files of the project have what the releases of the blueprint "
                "moved."
            )
        return by_hand_left(left, root, ci)
    if ci:
        for migration in found:
            print(file_of_the_project("error", migration.path, migration.summary))
        for item in pages:
            print(file_of_the_project("error", item.path, item.describe(), item.line))
    print(
        f"{command(root)} migrate --fix moves what these lines name: an update of the "
        "blueprint leaves the files of the project alone, so a release moves them "
        "through this check. How a project declines: "
        "https://github.com/Dennis-Otto/repo-blueprint/blob/main/docs/"
        "troubleshooting.md#a-release-moves-a-file-of-the-project"
    )
    by_hand_left(left, root, ci)
    return 1


def by_hand_left(left: list[Migration | Move], root: Path, ci: bool) -> int:
    """1 when a move of a file that runs code is left, with the command that makes it
    and in the CI an annotation of the file; 0 when none is left. No bot commits such
    a file unread (decision 0142), so a person runs the command and reads what it
    wrote before they commit it (decision 0143)."""
    if not left:
        return 0
    paths = ", ".join(dict.fromkeys(migration.path for migration in left))
    for migration in left if ci else ():
        print(file_of_the_project("error", migration.path, migration.summary))
    print(
        f"{command(root)} migrate --fix --by-hand moves {paths} as well, which runs "
        "code at every build, so no bot commits it: read what the command wrote "
        "before you commit it."
    )
    return 1


def removed_command(before: Path, root: Path) -> int:
    """The guard of the Variants workflow on the update of a project: each file of the
    blueprint that the owned.txt of the release before lists and that the update
    removed needs its entry in MOVED of blueprint/migrate.py, or no release finds
    the lines of the projects that still name it."""
    missing = unlisted(before.read_text(encoding="utf-8"), root)
    for path in missing:
        print(
            f"::error title=A removed file without its entry::The update removes {path}, "
            "a file of the blueprint, which MOVED of blueprint/migrate.py doesn't name."
        )
    if not missing:
        print(
            "Each file of the blueprint that the update removes has its entry in MOVED "
            "of blueprint/migrate.py."
        )
        return 0
    print(
        "Name each in MOVED of blueprint/migrate.py with the file that takes its place, "
        "or with None when nothing does: the update deletes it, and only then does "
        "migrate find the lines of a project that still name it (decision 1051)."
    )
    return 1


def pages_command(arguments: argparse.Namespace, root: Path) -> int:
    """The layouts of the pages that GitHub shows, one on each line, and in the CI also
    as annotations at their lines; with --fix, the pages in one column first, where
    there is a safe way to. The cells of Markdown tables that hold a paragraph, and
    the paragraphs and the items of lists that hold a wall of text, come first, as
    warnings, which fail nothing."""
    shown = pages(root)
    left: list[tuple[Path, Layout]] = []
    long: list[tuple[Path, Layout]] = []
    walls: list[tuple[Path, Layout]] = []
    fixable = 0
    for page in shown:
        path = root / page
        text = path.read_text(encoding="utf-8")
        found = layouts(text)
        editable = sum(1 for layout in found if layout.edits)
        fixable += editable
        if arguments.fix and editable:
            text = fixed(text, found)
            path.write_text(text, encoding="utf-8", newline="\n")
            found = layouts(text)
            print(f"{page.as_posix()}: {editable} layout(s) in one column now")
        left += [(page, layout) for layout in found]
        long += [(page, cell) for cell in long_cells(text)]
        if RECORDS not in page.parts[:-1]:
            walls += [(page, block) for block in long_blocks(text)]
    ci = os.environ.get("GITHUB_ACTIONS") == "true"
    for warnings, said in (
        (
            long,
            f"{len(long)} cell(s) of Markdown tables hold more than {CELL_WORDS} "
            "words, a paragraph that the GitHub app and phones squeeze: make the rows "
            "a list, or move the detail to a page of its own, as CONTRIBUTING.md "
            "describes. They are warnings for now.",
        ),
        (
            walls,
            f"{len(walls)} paragraph(s) or item(s) of lists hold more than "
            f"{BLOCK_WORDS} words, a wall of text on a phone: give each a short lead "
            "sentence and a list or headings below it, as CONTRIBUTING.md describes. "
            "They are warnings, which fail nothing.",
        ),
    ):
        for page, warning in warnings:
            print(f"{page.as_posix()}:{warning.line}: {warning.message}")
        if warnings:
            if ci:
                for page, warning in warnings:
                    print(annotation(page, warning))
            print(said)
    if not left:
        print(f"The {len(shown)} page(s) that GitHub shows have one column.")
        return 0
    for page, layout in left:
        print(f"{page.as_posix()}:{layout.line}: {layout.message}")
    if ci:
        for page, layout in left:
            print(annotation(page, layout))
    print(
        f"{len(left)} layout(s) set columns side by side, which the GitHub app and "
        "phones squeeze. A page has one column, so that it reads well everywhere: the "
        "text, and below it each picture at full width; a table is for tabular data, "
        "as CONTRIBUTING.md describes."
    )
    if arguments.fix:
        print(
            "These are left to you: a table inside another one, a table without its "
            "end, or one with content outside of its cells or on its lines."
        )
    elif fixable:
        print(
            f"{command(root)} pages --fix puts {fixable} of them in one column: the "
            "cells of a layout table one below the other, the text before its picture, "
            "and cells without their width."
        )
    return 1


def advisories_command(arguments: argparse.Namespace, root: Path) -> int:
    """The versions that the osv-scanner.toml files accept with every advisory, and
    whether .github/renovate-accepted.json5 has the rules of Renovate for them; with
    --fix, it writes them first."""
    outcome = advisories.check(root)
    if arguments.fix and not outcome.in_step:
        advisories.write(root, outcome)
        print(
            f"{advisories.PRESET}: the rules of Renovate are those of osv-scanner.toml now"
        )
        outcome = advisories.check(root)
    for problem in outcome.problems:
        print(problem)
    if not outcome.in_step:
        state = "differs from" if outcome.current is not None else "is missing for"
        print(
            f"{advisories.PRESET} {state} the versions that osv-scanner.toml accepts "
            "with every advisory, so Renovate would go on trying to fix them, which "
            f"no lock file can take. {command(root)} advisories --fix writes it; "
            "commit it with the change of osv-scanner.toml."
        )
    if outcome.problems or not outcome.in_step:
        return 1
    if outcome.accepted:
        print(
            f"The {len(outcome.accepted)} version(s) that osv-scanner.toml accepts with "
            f"every advisory have their rules of Renovate in {advisories.PRESET}."
        )
    else:
        print(
            "No osv-scanner.toml accepts a version with every advisory, and "
            f"{advisories.PRESET} has no rule."
        )
    # Only a note: the job dependabot alerts of the Release workflow warns and opens
    # the issue.
    for soon in ending.lines(root, dependabot.today()):
        print(f"Ends soon: {soon}")
    return 0


def dependabot_command(
    api: Api, repo: str, arguments: argparse.Namespace, root: Path
) -> int:
    """Closes the Dependabot alerts that an osv-scanner.toml accepts and opens again
    those that it closed once the acceptance ends; with --dry-run, only says so."""
    try:
        outcome = dependabot.sync(api, repo, root, dry_run=arguments.dry_run)
    except GitHubError as error:
        if error.status == 403 and "disabled" in error.message.lower():
            print(
                f"Dependabot alerts are off in {repo}, so no alert is there to close "
                "or to open again."
            )
            return 0
        if error.status not in (401, 403, 404):
            raise
        print(
            f"blueprint.py: GitHub refused the Dependabot alerts of {repo} ({error}). "
            "The token needs the permission Dependabot alerts (read and write) of an "
            "app installed on the repository: grant it on the settings page of the "
            "app, under Permissions & events, accept it on the installation, and run "
            "it again. The PR coach explains the check dependabot alerts.",
            file=sys.stderr,
        )
        return 1
    for line in outcome.report(repo, arguments.dry_run):
        print(line)
    return 0


def same_files_command(
    api: Api, repo: str, arguments: argparse.Namespace, _root: Path
) -> int:
    """Whether the pull request of a commit of main passed a check for the very same
    files, and the artifacts of its run that others read, into the folder."""
    proof = same_files.look(
        api,
        repo,
        arguments.sha,
        arguments.workflow,
        arguments.check,
        arguments.branch,
        arguments.artifacts.split(),
        Path(arguments.folder),
        downloader(api, repo),
    )
    with Path(arguments.output).open("a", encoding="utf-8") as output:
        output.write(same_files.outputs(proof))
    print(proof.text)
    return 0


def auto_merge_command(
    api: Api, repo: str, arguments: argparse.Namespace, _root: Path
) -> int:
    """Turn the auto-merge of a pull request of a bot on, once, and say how it merges."""
    print(turn_on(api, repo, arguments.number, f"{arguments.app}[bot]"))
    return 0


def release_command(
    api: Api, repo: str, arguments: argparse.Namespace, root: Path
) -> int:
    """Whether the release pull request merges itself in this run of the release bot,
    into the file of the step, with the notice of the daily release (decision 0180);
    whether its checks run in it, or why they wait, as a commit status on its head
    (decision 1472); the one commit of its branch (decision 1482); or whether its
    version is one that a release may have, before anything else happens."""
    if arguments.action == "waiting":
        print(release_checks.explain(api, repo))
        return 0
    if arguments.action == "write":
        named = [each.partition("=") for each in arguments.file]
        said = release_commit.write(
            api,
            repo,
            arguments.branch,
            arguments.head,
            arguments.version,
            {path: Path(file).read_bytes() for path, _, file in named},
            json.loads(arguments.deletions),
            arguments.checks != "false",
        )
        print(said)
        return 0
    if arguments.action == "checks":
        verdict = release_checks.decide(
            api,
            repo,
            arguments.event,
            arguments.actor,
            arguments.merge,
            arguments.merges == "true",
            asked=arguments.wanted == "true",
        )
        with Path(arguments.output).open("a", encoding="utf-8") as output:
            output.write(f"run={'true' if verdict.run else 'false'}\n")
        print(verdict.text)
        return 0
    if arguments.action == "version":
        pull, problem = unexpected_version(api, repo, root)
        if pull is None:
            print("The version of the release pull request follows from the last one.")
            return 0
        if pull.get("auto_merge") is not None:
            number = str(pull["number"])
            gh(api, "pr", "merge", number, "--repo", repo, "--disable-auto")
        print(f"::error title=The version of the release::{escape_data(problem)}")
        return 1
    workflow = root / ".github/workflows/release.yml"
    time = schedule_time(
        workflow.read_text(encoding="utf-8") if workflow.is_file() else ""
    )
    decision = dependency_release(
        api,
        repo,
        arguments.event,
        arguments.merge,
        actor=arguments.actor,
        time=time,
    )
    Path(arguments.output).write_text(
        f"merge={'true' if decision.merge else 'false'}\n", encoding="utf-8"
    )
    if arguments.notice:
        daily = arguments.merge.strip() == DAILY
        Path(arguments.notice).write_text(
            f"{release_notice(time)}\n" if daily else "", encoding="utf-8"
        )
    print(decision.text)
    return 0


def ending_command(
    api: Api, repo: str, arguments: argparse.Namespace, root: Path
) -> int:
    """Warns of each acceptance of an osv-scanner.toml that ends within two weeks,
    and keeps the one issue that names them; with --dry-run, only says so."""
    outcome = ending.keep_issue(api, repo, root, dry_run=arguments.dry_run)
    for warning in outcome.warnings:
        print(warning, file=sys.stderr)
    print(
        f"The acceptances of the osv-scanner.toml files of {repo} that end within "
        f"{ending.WINDOW.days} days"
        + (" (a dry run: nothing changed):" if arguments.dry_run else ":")
    )
    for line in outcome.summary:
        print(line)
    return 0


def best_practices_command(
    api: Api, repo: str, arguments: argparse.Namespace, root: Path
) -> int:
    """Compares the entry of the project on bestpractices.dev with
    .bestpractices.json, and keeps the one issue of the answers that differ; with
    --dry-run, only says so. A site that doesn't answer is a warning, not a failure:
    the next weekly run reads it again."""
    outcome = best_practices.keep_issue(api, repo, root, dry_run=arguments.dry_run)
    for warning in outcome.warnings:
        print(warning, file=sys.stderr)
    print(
        f"The entry of {repo} on bestpractices.dev"
        + (" (a dry run: nothing changed):" if arguments.dry_run else ":")
    )
    for line in outcome.summary:
        print(line)
    return 0


def best_practices_verify_command(arguments: argparse.Namespace, root: Path) -> int:
    """Whether .github/bestpractices.project.toml gives only answers that
    bestpractices.dev takes and the repository shows, without the network; with
    --fix, it first removes what only repeats .bestpractices.json."""
    if not arguments.verify or arguments.dry_run:
        print(
            "blueprint.py: --fix goes with --verify, and --dry-run without it: "
            "--verify checks the project file, the command without it compares the "
            "entry on bestpractices.dev",
            file=sys.stderr,
        )
        return 2
    outcome = best_practices.verify(root, fix=arguments.fix)
    project = best_practices.PROJECT_ANSWERS
    for removed in outcome.removed:
        print(f"{project}: removed the {removed}, which only repeated the blueprint's.")
    for problem in outcome.problems:
        print(problem)
    if outcome.problems:
        print(
            f"{command(root)} best-practices --verify --fix removes a status Met and a "
            f"justification that only repeat {best_practices.ANSWERS}; the rest needs "
            "a person, who knows what holds for this repository."
        )
        return 1
    if not outcome.answered:
        print(
            f"{project} gives no answer of its own: the answers are those of "
            f"{best_practices.ANSWERS}."
        )
    else:
        print(
            f"{project} answers {outcome.answered} criterion(s) as this repository "
            "alone can."
        )
    return 0


def locks_command(arguments: argparse.Namespace, root: Path) -> int:
    """Whether Renovate can compile each lock file of pip-compile again with the
    command in its header; with --fix, it puts the = between each option and its
    value first. With --compile, whether each one still pins what its sources ask for;
    --refresh and --age keep the weekly refresh to versions at least a week old."""
    if arguments.refresh:
        return locks_refresh_command(root)
    if arguments.age:
        return locks_age_command(arguments.age, root)
    if arguments.compile:
        return locks_compile_command(arguments, root)
    names, skipped = locks.check(root)
    if arguments.fix and skipped:
        for name in locks.fix(root, skipped):
            print(f"{name}: the = stands between each option and its value now")
        names, skipped = locks.check(root)
    for lock in skipped:
        print(lock)
    if skipped:
        print(
            "Renovate compiles each lock file again with the command in its header, "
            "and skips one whose command it can't read, in every run and with no more "
            "than a warning in its log: the file gets no update, not even one that "
            f"fixes a vulnerability. {command(root)} locks --fix puts the = between "
            "each option and its value; for the rest, compile the file again with the "
            "options that Renovate knows, such as uv pip compile --generate-hashes "
            "--python-version=3.12 --output-file=requirements.txt requirements.in."
        )
        return 1
    if names:
        print(
            f"Renovate can compile each of the {len(names)} lock file(s) of pip-compile "
            "again with the command in its header."
        )
    else:
        print("No file here is a lock file of pip-compile, which Renovate compiles.")
    return 0


def npm_overrides_command(arguments: argparse.Namespace, root: Path) -> int:
    """Which override of npm in each package.json npm no longer needs; with --fix,
    each one leaves with the lock file that npm writes without it. Renovate runs it
    after an update of npm, in its checkout, so that the update that makes an
    override needless removes it (decision 1112). Before that, with --fix, each
    package.json whose updates in Renovate's data file all only move its lock file
    goes back to what Git keeps, and after it npm writes each lock file anew whose
    root differs from its package.json."""
    data = os.environ.get(npm_overrides.DATA_FILE)
    try:
        updates = (
            npm_overrides.updates_of(Path(data).read_text(encoding="utf-8"))
            if data
            else []
        )
    except (OSError, ValueError) as error:
        print(f"Renovate's data file of the updates, {data}: {error}", file=sys.stderr)
        return 1
    packages = npm_overrides.packages(root)
    # The lock files as Renovate wrote them, against which npm's calls here may bring
    # no version.
    written = {
        name: (root / name).parent.joinpath(npm_overrides.LOCK).read_bytes()
        for name in packages
    }
    if arguments.fix:
        for name, updated in npm_overrides.put_back(root, packages, updates):
            print(
                f"{name}: put back as Git keeps it: its updates of "
                f"{', '.join(updated)} only move the lock file, and npm saved them "
                "into it."
            )
    names = npm_overrides.manifests(root)
    if not names and not npm_overrides.unaligned(root, packages):
        print(
            "No package.json here has overrides or a package-lock.json beside it "
            "whose root differs from it."
        )
        return 0
    npm = shutil.which("npm")
    if npm is None:
        print(
            "npm is not installed here, so every override and every lock file stays; "
            "Renovate installs Node with npm for this command by its rule for npm."
        )
        return 1
    found = npm_overrides_needless(arguments, root, names, npm)
    failed = False
    for name, maps in npm_overrides.unaligned(root, packages):
        what = f"the root of its {npm_overrides.LOCK} differs in {', '.join(maps)}"
        if not arguments.fix:
            found = True
            print(f"{name}: {what}.")
            continue
        ok, reason = npm_overrides.align(
            root, name, npm_overrides.npm_in(npm), written[name]
        )
        if ok:
            print(f"{name}: {what}, so {reason}.")
        else:
            failed = True
            print(f"{name}: {what}, and it stays so: {reason}.", file=sys.stderr)
    if found and not arguments.fix:
        print(
            f"{command(root)} npm-overrides --fix removes each override that npm no "
            "longer needs and lets npm write each lock file anew whose root differs, "
            "as Renovate does after an update of npm."
        )
        return 1
    return 1 if failed else 0


def npm_overrides_needless(
    arguments: argparse.Namespace, root: Path, names: list[str], npm: str
) -> bool:
    """Tries each override of each package.json of names without it and says what
    npm still needs; with --fix, the others leave. Whether npm no longer needs one."""
    found = False
    for name in names:
        # A package.json or a lock file that isn't JSON it can write back.
        try:
            outcomes = npm_overrides.needless(
                root, name, npm_overrides.npm_in(npm), fix=arguments.fix
            )
        except ValueError as error:
            # Left alone, so that the other files and Renovate's update go on.
            print(f"{name}: left alone: {error}", file=sys.stderr)
            continue
        for outcome in outcomes:
            label = outcome.override.label()
            if not outcome.needless:
                print(f"{name}: kept the override of {label}: {outcome.reason}.")
                continue
            found = True
            if arguments.fix:
                print(f"{name}: removed the override of {label}: {outcome.reason}.")
            else:
                print(
                    f"{name}: npm no longer needs the override of {label}: "
                    f"{outcome.reason}."
                )
            if outcome.note:
                print(
                    f'{name}: the note "{npm_overrides.NOTE}" beside overrides may '
                    "speak of it and stays as it is; remove it if it does."
                )
    return found


def locks_refresh_command(root: Path) -> int:
    """The lock files of pip-compile, npm and Composer that Renovate's weekly refresh
    wrote anew, again from versions at least a week old, and from main as far as
    another update moves a package: Renovate runs it in the branch of the refresh,
    after it wrote them (decisions 0137 and 1399)."""
    npm_names = npm_refresh.refreshed(root)
    composer_names = composer_refresh.refreshed(root)
    results = []
    if locks.refreshed(root) or not (npm_names or composer_names):
        results.append(pip_refresh_command(root))
    if npm_names:
        results.append(npm_refresh_command(root, npm_names))
    if composer_names:
        results.append(composer_refresh_command(root, composer_names))
    return max(results)


def pip_refresh_command(root: Path) -> int:
    """The lock files of pip-compile that Renovate's weekly refresh moved to the newest
    versions, compiled again from versions at least a week old (decision 0137)."""
    names = locks.refreshed(root)
    if not names:
        print("No lock file of pip-compile differs from HEAD: the refresh moved none.")
        return 0
    uv = shutil.which("uv")
    if uv is None:
        print(
            "uv is not installed here, so the refresh keeps the newest versions; "
            "Renovate installs it for this command by the rule of the refresh."
        )
        return 1
    now = datetime.now(UTC)
    failed = False
    unanswered: list[str] = []
    for name in names:
        found = locks.refresh(root, name, uv, now, lock_age.pypi_uploaded)
        unanswered += found.unanswered
        if found.note:
            print(f"{name}: left as Renovate refreshed it, for {found.note}.")
        elif found.failure:
            failed = True
            print(f"{name}: uv can't compile it from versions a week old:")
            print(found.failure)
        elif found.differences:
            locks.write_refresh(root, found)
            print(
                f"{name}: compiled again from versions at least a week old, without "
                f"{', '.join(found.differences)}."
            )
        else:
            print(f"{name}: every version of the refresh is at least a week old.")
    if failed:
        print(
            "The refresh keeps the newest versions of these files, and the check "
            "dependency-review holds its pull request for the maintainer while one of "
            "them is younger than a week."
        )
        return 1
    if not unanswered:
        return 0
    versions = ", ".join(sorted(set(unanswered)))
    if locks.refreshed(root):
        print(f"PyPI gave no answer about {versions}, which stays as HEAD has it.")
        return 0
    # The commit of the refresh would be empty, of which Renovate only warns. A failure
    # is an artifact error of a branch that it doesn't create, which the bot-health bot
    # reports, and Renovate's next run of the day tries again (decision 1130).
    print(
        f"PyPI gave no answer about {versions}, so the refresh kept it as HEAD has it, "
        "and no lock file differs from HEAD any more. The refresh fails, so that "
        "Renovate reports it instead of an empty commit, and its next run tries again."
    )
    return 1


def npm_refresh_command(root: Path, names: list[str]) -> int:
    """The lock files of npm of names, which Renovate's weekly refresh wrote anew, built
    again from those of HEAD: what a package.json names and the versions of HEAD
    younger than a week stay, and npm takes every other package from versions at least
    a week old (decision 1399)."""
    npm = shutil.which("npm")
    if npm is None:
        print(
            "npm is not installed here, so the refresh of npm stays as Renovate wrote "
            "it; Renovate installs Node with npm for this command by the rule of the "
            "refresh."
        )
        return 1
    now = datetime.now(UTC)
    failed = False
    unanswered: list[str] = []
    for name in names:
        found = npm_refresh.rebuild(
            root,
            name,
            npm_refresh.npm_before(npm),
            now,
            lambda package, version: lock_age.npm_released(package, version, None),
        )
        unanswered += found.unanswered
        if found.note:
            print(f"{name}: left as Renovate refreshed it, for {found.note}.")
            continue
        if found.failure:
            failed = True
            print(f"{name}: npm can't build it again from versions a week old:")
            print(found.failure)
            continue
        young = (
            f", and {', '.join(found.young)} of main, which is younger than a week "
            "or which the registry can't date"
            if found.young
            else ""
        )
        print(
            f"{name}: built again from main, from versions at least a week old; it "
            f"keeps the {found.named} package(s) that a package.json names as main "
            f"has them{young}."
        )
        if found.content != (root / name).read_bytes():
            npm_refresh.write(root, found)
    if failed:
        print(
            "The refresh keeps these lock files as Renovate wrote them, and the check "
            "dependency-review holds its pull request while one of them takes back a "
            "version of main or brings one younger than a week."
        )
        return 1
    if not unanswered:
        return 0
    versions = ", ".join(sorted(set(unanswered)))
    if npm_refresh.refreshed(root):
        print(
            f"The registry of npm gave no answer about {versions}, which stays as "
            "HEAD has it."
        )
        return 0
    # As for pip-compile, a failure instead of an empty commit (decision 1130).
    print(
        f"The registry of npm gave no answer about {versions}, so the refresh kept it "
        "as HEAD has it, and no lock file differs from HEAD any more. The refresh "
        "fails, so that Renovate reports it instead of an empty commit, and its next "
        "run tries again."
    )
    return 1


def composer_refresh_command(root: Path, names: list[str]) -> int:
    """The lock files of Composer of names, which Renovate's weekly refresh wrote anew,
    built again from those of HEAD: each package that composer.json names and its own
    update moves stays, and Composer moves every other one (decision 1399)."""
    composer = shutil.which("composer")
    if composer is None:
        print(
            "Composer is not installed here, so the refresh of Composer stays as "
            "Renovate wrote it; Renovate installs PHP with Composer for this command "
            "by the rule of the refresh."
        )
        return 1
    failed = False
    for name in names:
        found = composer_refresh.rebuild(
            root, name, composer_refresh.composer_update(composer)
        )
        if found.note:
            print(f"{name}: left as Renovate refreshed it, for {found.note}.")
            continue
        if found.failure:
            failed = True
            print(f"{name}: Composer can't build it again from main:")
            print(found.failure)
            continue
        if not found.kept:
            print(
                f"{name}: the refresh moves no package that composer.json names, so "
                "it stays as Renovate wrote it."
            )
            continue
        print(
            f"{name}: built again from main; it keeps {', '.join(found.kept)}, which "
            "composer.json names and its own update moves, and lets Composer move the "
            f"{found.moved} other package(s)."
        )
        if found.content != (root / name).read_bytes():
            composer_refresh.write(root, found)
    if failed:
        print(
            "The refresh keeps these lock files as Renovate wrote them, with the "
            "newest version of each package that composer.json names."
        )
        return 1
    return 0


def locks_age_command(base: str, root: Path) -> int:
    """Whether each version that the refresh in HEAD adds to the lock files of base
    is at least a week old, as the refresh merges by itself only then; the versions
    of Composer, which nothing dates, pass on the branch of its refresh, and the
    summary names them."""
    found = lock_age.check(
        root, base, datetime.now(UTC), branch=os.environ.get("GITHUB_HEAD_REF", "")
    )
    if found.undated:
        undated = [f"{version}: nothing dates it." for version in found.undated]
        note = (
            f"Nothing dates the {len(found.undated)} version(s) of Composer that the "
            "refresh adds: Composer has no cooldown, and whoever publishes a version "
            "sets its time in composer.lock. So the refresh of Composer brings "
            "versions of any age, also one published minutes before, and merges by "
            "itself once every check passes, as decision 0174 of the blueprint "
            "accepts."
        )
        print("\n".join([*undated, note]))
        to_summary(
            "### Versions that nothing dates\n\n"
            + "".join(f"- `{version}`\n" for version in found.undated)
            + f"\n{note}\n"
        )
    for problem in found.problems:
        print(problem)
    if found.problems:
        print(
            "The weekly refresh of the lock files merges by itself only from versions "
            "at least a week old, as every other update waits a week, so this one "
            "waits: run the check again once each version that it adds is a week "
            "old. A refresh that takes back a version of main holds for as long as "
            "it does, however old that version is, so that it can't take back the "
            "fix of a vulnerability: Renovate builds it anew, from the versions a "
            "week old by then, once the nightly look of the bot-health bot ticks "
            "the box for a rebase when that version is a week old or main moved on, "
            "or else in its next weekly window. A lock file "
            "that the check can't date, such as a yarn.lock, needs a rule in "
            ".github/renovate.json5 with matchFileNames for its name and "
            'matchUpdateTypes ["lockFileMaintenance"] that gives its refresh '
            'additionalBranchPrefix "review-" and automerge false, so that it waits '
            "for the maintainer on a branch of its own."
        )
        # The bot-health bot reads it from the annotations of the check (decision
        # 1398).
        if found.ready is not None:
            print(lock_age.ready_note(found.ready))
        return 1
    if found.dated or not found.undated:
        print(
            f"Each of the {found.dated} version(s) that the refresh adds is at least "
            "a week old."
        )
    return 0


def locks_compile_command(arguments: argparse.Namespace, root: Path) -> int:
    """Whether each lock file of pip-compile, compiled again with the command in its
    header, keeps its pins; with --fix, it keeps the result of those that don't."""
    names = locks.lock_files(root)
    if not names:
        print("No file here is a lock file of pip-compile.")
        return 0
    uv = shutil.which("uv")
    if uv is None:
        print(
            "uv is not installed here, so nothing compiled the lock files of "
            "pip-compile again; the CI does."
        )
        return 0
    failed = False
    compared = 0
    written = 0
    # Each compile asks uv about the Python that it names, and uv keeps the answer in
    # its cache. Compiles that start together on a fresh runner race to write it there,
    # and one of them fails (repo-blueprint#894): the first file compiles alone, so
    # that the others, side by side, find the answer in the cache. A file with a note
    # may not have run uv at all, so the files compile one after the other until one
    # without a note has.
    results: list[locks.Compared] = []
    others = list(names)
    while others and all(found.note for found in results):
        results.append(locks.compare(root, others.pop(0), uv))
    with ThreadPoolExecutor() as pool:
        results += pool.map(lambda name: locks.compare(root, name, uv), others)
    for found in results:
        if found.note:
            print(f"{found.name}: not compared, for {found.note}.")
            continue
        compared += 1
        if found.failure:
            failed = True
            print(f"{found.name}: uv can't compile its sources:\n{found.failure}")
        elif found.differences and arguments.fix:
            (root / found.name).write_bytes(found.content)
            written += 1
            print(f"{found.name}: compiled again with the command in its header.")
        elif found.differences:
            failed = True
            print(
                f"{found.name}: no longer matches its sources: "
                f"{'; '.join(found.differences)}."
            )
    if failed:
        print(
            "pip installs a lock file as it is: what its sources ask for reaches no "
            f"install until the file is compiled again. {command(root)} locks --compile "
            "--fix compiles each one with the command in its header, on the versions "
            "that it pins; sources that uv can't compile need a fix of their own."
        )
        return 1
    if written:
        print(
            f"Compiled {written} of the {compared} compared lock file(s) of pip-compile "
            "again; the others keep their pins."
        )
        return 0
    print(
        "Compiled again with the command in its header, each of the "
        f"{compared} compared lock file(s) of pip-compile keeps its pins."
    )
    return 0


def site_check_command(arguments: argparse.Namespace, root: Path) -> int:
    """What the website that MkDocs built promises, one broken promise on each line,
    and in the CI also as annotations; with --output, the further languages, the
    path of the address and the rule that checks the links of its map for the steps
    that follow."""
    folder = Path(arguments.site).as_posix().rstrip("/") or "."
    site = check_site(root / arguments.site, root, arguments.docs)
    if arguments.output:
        job_output(
            arguments.output,
            f"languages={' '.join(site.further)}\nroot={site.root}\n"
            f"map={map_rule(site, root / arguments.site)}\n",
        )
    if not site.findings:
        languages = " ".join((site.default, *site.further)).strip() or "one language"
        print(f"The website in {folder} keeps what its hooks promise ({languages}).")
        return 0
    for finding in site.findings:
        print(f"{folder}/{finding.path}: {finding.message}")
    if os.environ.get("GITHUB_ACTIONS") == "true":
        for finding in site.findings:
            print(site_annotation(finding, folder))
    print(
        f"{len(site.findings)} file(s) of the website break what the hooks of "
        ".github/mkdocs_blueprint.py promise. A new version of Material or of "
        "mkdocs-static-i18n that writes its pages differently, or a hook of the "
        "project, changed them: build the website, compare the files named above "
        "with what the hooks write, and report it to the blueprint if its hooks "
        "need to change. A page that loads more than it may at once names what it "
        "loads the most: a picture that is too large, or Mermaid, which a "
        "```mermaid block loads and the pictures of scripts/diagrams.sh don't. "
        "llms.txt, the map of the website that the hooks write from its menu, leads "
        "to the pages that the menu lists; a file of the project's own in its place "
        "follows https://llmstxt.org/ and links the pages of the website. A "
        "page that lacks a picture of its Markdown, or has an empty paragraph where "
        "one was, lost it in the build: build the website with the lock of its "
        "tools, .github/docs-requirements.txt (stacks/docs/requirements-docs.txt in "
        "the blueprint itself), and look for the plugin or the hook "
        "that takes it out."
    )
    return 1


def website_command(arguments: argparse.Namespace, root: Path) -> int:
    """A step of the website that needs no generator: the page of the automation
    before the build, or the pages, the sitemaps and llms.txt after it (decision
    0166)."""
    if arguments.action == "pages":
        done = website.fit_pages(
            root / arguments.site,
            root,
            root / arguments.docs,
            arguments.repository,
            arguments.site_url,
        )
        for step in done:
            print(step if step.startswith("WARNING ") else f"{step}.")
        return 1 if any(step.startswith("WARNING ") for step in done) else 0
    if arguments.action == "finish":
        try:
            menus = (
                website.read_menus(root / arguments.menu) if arguments.menu else None
            )
        except (OSError, ValueError, KeyError, TypeError, AttributeError) as error:
            print(
                f"blueprint.py: {arguments.menu} holds no menus of the website, as "
                f"read_menus of blueprint/website.py reads them "
                f"({type(error).__name__}: {error}).",
                file=sys.stderr,
            )
            return 2
        if menus is None and arguments.nav:
            config = website.read_config(root / arguments.nav)
            menus = website.menus_of(config, root / arguments.site, arguments.site_url)
        done = website.finish(root / arguments.site, arguments.site_url, menus)
        for step in done:
            print(f"{step}.")
        return 0
    into = root / arguments.into
    docs = root / arguments.docs
    folder = root / ".github/workflows"
    if into.resolve() == docs.resolve():
        print(
            "blueprint.py: write the page of the automation into a copy of "
            f"{arguments.docs}/, which the generator builds: in {arguments.docs}/ "
            "itself, the next run would take it for the project's own page.",
            file=sys.stderr,
        )
        return 2
    if (docs / website.AUTOMATION).exists() or not any(folder.glob("*.y*ml")):
        print(
            f"The website shows {arguments.docs}/{website.AUTOMATION} of the project, "
            "or the repository has no workflows: no page of the automation to write."
        )
        return 0
    languages = arguments.languages or ["en"]
    made = website.automation(
        folder,
        docs,
        root / ".github" / website.PICTURES,
        site_name=arguments.site_name,
        repository=arguments.repository,
        default=languages[0],
        further=languages[1:],
    )
    for name, text in made.pages.items():
        (into / name).parent.mkdir(parents=True, exist_ok=True)
        (into / name).write_text(text, encoding="utf-8", newline="\n")
        print(f"{Path(arguments.into).as_posix().rstrip('/')}/{name}")
    served = into / website.SERVED
    for picture in made.pictures:
        served.mkdir(parents=True, exist_ok=True)
        shutil.copyfile(picture, served / picture.name)
    for names in made.missing:
        print(
            f"The page of the automation lacks the pictures {', '.join(names)}, "
            f"which copier update brings into .github/{website.PICTURES}/.",
            file=sys.stderr,
        )
    return 1 if made.missing else 0


def settings_command(
    api: Api, repo: str, settings: Settings, action: str, path: Path
) -> int:
    """settings check or apply: 0 when GitHub matches the settings, 1 when it differs,
    2 when GitHub refused a part of them. What GitHub doesn't do for the repository,
    such as a switch that its plan lacks, is named after them and fails nothing, and
    what a private repository lacks on its plan the settings leave to the workflows,
    by the variables of PLAN_VARIABLES."""
    plan = read_plan(api, repo)
    settings = fitted(api, repo, settings, plan)
    drift = check(api, repo, settings, plan.private)
    refused: dict[str, str] = {}
    if action == "apply" and drift:
        refused, unoffered = apply(api, repo, settings, drift, plan.private)
        after = check(api, repo, settings, plan.private)
        # A refused write shows nothing about what GitHub keeps.
        if "security" not in {*refused, *unoffered}:
            after = kept(repo, drift, after, plan.private)
        drift = offered_only(repo, after, unoffered)
    for reason in refused.values():
        print(f"blueprint.py: {reason}", file=sys.stderr)
    # The path as the documentation writes it, with slashes on Windows too.
    config = path.as_posix()
    notices = [item for item in drift if item.notice]
    drift = [item for item in drift if not item.notice]
    if drift:
        print(f"The settings of {repo} differ from {config}:")
        print(describe(drift))
        if action == "check":
            print(f"{SETTINGS_APPLY} sets what the API can set.")
    else:
        print(f"The settings of {repo} match {config}.")
    if notices:
        print("GitHub doesn't do this for the repository, which fails nothing:")
        print(describe(notices))
    if not drift:
        return 0
    return 2 if refused else 1


def actions_command(api: Api, root: Path, path: Path) -> int:
    """settings actions: 0 when the list of the allowed actions in the settings as code
    lets every action and reusable workflow that the workflows run start, also those
    that these run in turn, and the event policy every workflow that starts on
    pull_request_target; 1 when a list lacks one, GitHub refused the file of an
    action, or GitHub kept failing, in one error that says so. The check of the Lint
    workflow: it reads the public files of the actions and none of the settings on
    GitHub, which the token of a pull request may not read."""
    settings = Settings.load(root / path, root)
    # The blueprint renders the lists of every repository from its template.
    listed_in = (
        "template/.github/repository.toml.jinja and .github/repository.toml"
        if (root / "copier.yml").is_file() and (root / "template").is_dir()
        else ".github/repository.project.toml"
    )
    found, unavailable = unlisted_actions(
        api, settings.actions, settings.workflows, listed_in
    )
    # The path as the documentation writes it, with slashes on Windows too.
    config = path.as_posix()
    blocked = target_annotations(root, settings, listed_in)
    if not found and not blocked and not unavailable:
        print(
            "GitHub starts every action that the workflows run, also those that"
            f" these run in turn, by [actions] of {config}, and every workflow that"
            f" starts on {TARGET}."
        )
        return 0
    if found:
        print(
            f"GitHub won't start a workflow that runs these, by [actions] of {config}:"
        )
    annotations = []
    for item in found:
        file = settings.workflows[item.via]
        how = (
            f"{file} names it"
            if item.reference == item.via
            else f"{item.where} runs it in turn, from {item.via} that {file} names"
        )
        message = f"{item.reference}: {how}; {item.fix}"
        print(f"- {message}")
        text = (root / file).read_text(encoding="utf-8")
        annotations.append(
            annotate.Annotation(
                "Allowed actions", message, file, line_of(text, item.via)
            )
        )
    if unavailable:
        # One error for all, not one for each action that GitHub didn't read, nor a
        # claim that GitHub won't start them: nothing in the repository caused it.
        message = check_unavailable(
            unavailable, "read what the actions of the workflows run in turn"
        )
        print(message)
        annotations.append(annotate.Annotation("Allowed actions", message, config))
    if blocked:
        print(
            "GitHub blocks these workflows in a public repository from 2 December"
            f" 2026, as {TARGET} of [actions] of {config} lacks them:"
        )
        for stopped in blocked:
            print(f"- {stopped.message}")
    if os.environ.get("GITHUB_ACTIONS") == "true":
        print("\n".join(annotate.commands(annotations + blocked)))
    return 1


def target_annotations(
    root: Path, settings: Settings, listed_in: str
) -> list[annotate.Annotation]:
    """An annotation at its event for each workflow that starts on
    pull_request_target but that the list of the event policy lacks: GitHub blocks it
    in a public repository, and a person decides whether it may start on the event or
    moves it to pull_request."""
    annotations = []
    for file in unlisted_targets(settings.actions.get(TARGET, []), settings.triggers):
        lines = (root / file).read_text(encoding="utf-8").splitlines()
        # The event below on, the first line outside a comment that names it.
        line = next(
            (
                number
                for number, content in enumerate(lines, 1)
                if TARGET in content.split("#", 1)[0]
            ),
            0,
        )
        message = (
            f"{file} starts on {TARGET}, which GitHub blocks in a public repository"
            " from 2 December 2026 unless a policy allows it: start it on pull_request"
            " where it needs neither a token that writes nor a secret for a pull"
            f" request of a fork, or add {json.dumps(file)} to {TARGET} of [actions]"
            f" in {listed_in}"
        )
        annotations.append(annotate.Annotation("Allowed events", message, file, line))
    return annotations


def widen_command(api: Api, repo: str, settings: Settings, path: Path) -> int:
    """settings widen: the list of the allowed actions on GitHub gets every pattern of
    [actions.selected] that it lacks, and loses none, where GitHub uses the list. The
    blueprint bot runs it with the settings of an update before it pushes the update,
    so that the checks of its pull request can start the actions that the release
    adds; the settings bot narrows the list to the settings after the merge. A list
    that only grows stops no workflow, so the command changes nothing else."""
    # The path as the documentation writes it, with slashes on Windows too.
    config = path.as_posix()
    selected = settings.actions.get("selected")
    if settings.actions.get("allowed_actions") != "selected" or not isinstance(
        selected, dict
    ):
        print(f"[actions] of {config} lists no selected actions to add to GitHub's.")
        return 0
    added = widen_selected_actions(api, repo, selected)
    if not added:
        print(
            f"GitHub lets {repo} start every pattern of [actions.selected] of {config}."
        )
        return 0
    print(f"GitHub now lets {repo} start these patterns of {config} as well:")
    for pattern in added:
        print(f"- {pattern}")
    return 0


def checklist_command(api: Api, repo: str, settings: Settings, root: Path) -> int:
    print(f"The set-up of {repo}:")
    steps = checklist(api, repo, settings, root)
    print(describe_steps(steps))
    return 0 if all(step.done is not False for step in steps) else 1


# What a person does in a new repository, once create has made it.
FIRST_CHANGE = (
    "https://dennis-otto.github.io/repo-blueprint/own-account.html"
    "#9-the-first-change-and-the-first-release"
)


def create_command(api: Api, arguments: argparse.Namespace, root: Path) -> int:
    """blueprint.py create: the repository on GitHub of a new copy, then its settings
    and its checklist. The settings load first, so that a configuration that can't be
    right stops it before anything is made, as the preflight of create does for the
    rest; a run that goes on where an earlier one stopped applies the settings again,
    which changes only what differs. What only a person can do, such as the
    secrets, the checklist names, so only a part of the settings that GitHub refused
    fails it, or the pull request that registers the workflows.

    GitHub may leave the workflows that the first push brought unregistered (#652),
    and then starts none that only a schedule, a release or a person starts: create
    waits a moment for GitHub to know each, and opens the pull request of workflows
    register for those that it still doesn't."""
    settings = Settings.load(root / arguments.config, root)
    repo = create(
        root,
        str(settings.repository.get("description", "")),
        repo=arguments.repo,
        private=arguments.private,
        dry_run=arguments.dry_run,
    )
    if repo is None:
        return 0
    workflows = local_workflows(root)
    registering = 0
    try:
        missing = wait_until_known(api, repo, workflows)
    except GitHubError as error:
        # The settings still follow the push, so that main isn't left unprotected.
        print(
            "blueprint.py: GitHub couldn't be asked which workflows it knows:"
            f" {error}. Run {REGISTER_COMMAND} once that is fixed.",
            file=sys.stderr,
        )
        missing = []
        registering = 2
    else:
        if workflows:
            print(known_text(workflows, missing))
    if missing:
        try:
            print(register_workflows(api, repo))
        except GitHubError as error:
            print(
                "blueprint.py: the pull request that registers the workflows could"
                f" not be opened: {error}. Run {REGISTER_COMMAND} once that is fixed.",
                file=sys.stderr,
            )
            registering = 2
    applied = settings_command(api, repo, settings, "apply", arguments.config)
    checklist_command(api, repo, settings, root)
    print(f"None of it holds up your first change: {FIRST_CHANGE}")
    return 2 if 2 in (applied, registering) else 0


def answer_command(arguments: argparse.Namespace, root: Path) -> int:
    """blueprint.py answer: another answer of Copier, in a pull request. Git, gh and
    Copier do the work, and the settings play no part in it."""
    try:
        change(root, arguments.data, dry_run=arguments.dry_run)
    except (CreateError, OSError) as error:
        print(f"blueprint.py: {error}", file=sys.stderr)
        return 2
    return 0


def app_command(arguments: argparse.Namespace, root: Path) -> int:
    """blueprint.py app: the release app of the owner, from its manifest or as one that
    exists. Git and gh do the work, and the settings play no part in it."""
    try:
        if arguments.action == "register":
            register(
                root,
                repo=arguments.repo,
                org=arguments.org,
                update=not arguments.no_update,
                browser=None if arguments.no_browser else webbrowser.open,
                timeout=arguments.timeout,
            )
        else:
            connect(
                root,
                arguments.key_file,
                repo=arguments.repo,
                name=arguments.name,
                client_id=arguments.client_id,
                app_id=arguments.app_id,
                update=not arguments.no_update,
            )
    except (CreateError, OSError) as error:
        print(f"blueprint.py: {error}", file=sys.stderr)
        return 2
    return 0


def utf8_output() -> None:
    """Windows consoles default to a code page without the marks of the checklist, and
    to CRLF, which a file of the repository written from the output must not get."""
    for stream in (sys.stdout, sys.stderr):
        reconfigure = getattr(stream, "reconfigure", None)
        if reconfigure is not None:
            reconfigure(encoding="utf-8", newline="\n")


def add_settings_parsers(
    commands: argparse._SubParsersAction[argparse.ArgumentParser],
) -> None:
    """The settings as code, the checklist and a new repository."""
    settings_parser = commands.add_parser(
        "settings", help="compare or apply the settings as code"
    )
    settings_parser.add_argument(
        "action",
        choices=["check", "apply", "actions", "widen"],
        help="check: compare with GitHub; apply: make GitHub match; actions: whether "
        "the list of the allowed actions lets every action that the workflows run "
        "start, also in turn, from the files alone (the check of the Lint workflow); "
        "widen: only add the patterns of the selected actions that GitHub's list "
        "lacks (the blueprint bot, before it pushes an update)",
    )
    commands.add_parser(
        "checklist", help="the steps outside the API, and which are done"
    )
    answer_parser = commands.add_parser(
        "answer",
        help="another answer of Copier, such as topics or the owner after a move, in "
        "a pull request of its own",
    )
    answer_parser.add_argument(
        "data",
        nargs="+",
        metavar="NAME=VALUE",
        help="an answer of .copier-answers.yml, such as 'topics=python, pypi, cli'",
    )
    answer_parser.add_argument(
        "--dry-run",
        action="store_true",
        help="print the commands, and run none of them",
    )
    app_parser = commands.add_parser(
        "app",
        help="the release app of the owner: register one from GitHub's manifest, or "
        "connect one that exists",
    )
    app_actions = app_parser.add_subparsers(dest="action", required=True)
    register_parser = app_actions.add_parser(
        "register",
        help="register the app on one page of GitHub, set its private key without "
        "a file, and open the pull request that names it",
    )
    register_parser.add_argument(
        "--org",
        metavar="ORG",
        help="the organization that owns the repository, which GitHub otherwise tells",
    )
    register_parser.add_argument(
        "--no-browser",
        action="store_true",
        help="only print the address of the page",
    )
    register_parser.add_argument(
        "--timeout",
        type=int,
        default=TIMEOUT,
        metavar="SECONDS",
        help=f"how long to wait for the page of GitHub; {TIMEOUT} by default",
    )
    connect_parser = app_actions.add_parser(
        "connect",
        help="set the private key of an app that exists from a file, and name the app "
        "unless the answers of the blueprint do",
    )
    connect_parser.add_argument(
        "--key-file",
        type=Path,
        required=True,
        metavar="PATH",
        help="the private key that GitHub gave you",
    )
    connect_parser.add_argument(
        "--name", default="", help="the name in the address of the app"
    )
    connect_parser.add_argument(
        "--client-id", default="", help="the Client ID on the settings page of the app"
    )
    connect_parser.add_argument(
        "--app-id", default="", help="the App ID on the settings page of the app"
    )
    for action_parser in (register_parser, connect_parser):
        action_parser.add_argument(
            "--no-update",
            action="store_true",
            help="print the commands that name the app, and run none of them",
        )
    create_parser = commands.add_parser(
        "create",
        help="the repository on GitHub of a new copy: git init, the first commit, "
        "gh repo create, the settings and the checklist",
    )
    create_parser.add_argument(
        "--private", action="store_true", help="a private repository; public by default"
    )
    create_parser.add_argument(
        "--dry-run",
        action="store_true",
        help="print the preflight and the commands, and run none",
    )
    commands.add_parser(
        "doctor",
        help="the preflight of create alone: whether Python, Git, the GitHub CLI, "
        "its sign-in, the owner and the name let create run, with what fixes each",
    )
    adopt_parser = commands.add_parser(
        "adopt",
        help="what an existing repository lacks after copier copy: the version of "
        "its latest release, the heading Unreleased and the labels of the bots",
    )
    adopt_parser.add_argument(
        "--version",
        metavar="X.Y.Z",
        help="the version of the latest release, for one that GitHub doesn't have; "
        "by default the tag of the latest release on GitHub",
    )
    adopt_parser.add_argument(
        "--dry-run",
        action="store_true",
        help="print the preflight and what it would write, and write nothing",
    )
    workflows_parser = commands.add_parser(
        "workflows",
        help="the workflows of .github/workflows/ that GitHub hasn't registered, "
        "which it starts not even on a schedule",
    )
    workflows_parser.add_argument(
        "action",
        choices=["register"],
        help="register: open the pull request that changes each of them by a "
        "comment, which registers it; after its merge, the one that takes the "
        "comments out again",
    )


def add_same_files_parser(
    commands: argparse._SubParsersAction[argparse.ArgumentParser],
) -> None:
    """What the checks that run on main ask after a merge."""
    parser = commands.add_parser(
        "same-files",
        help="whether the pull request of a commit of main passed a check for the very "
        "same files, so that nothing has to repeat it",
    )
    parser.add_argument("--sha", required=True, help="the commit of main")
    parser.add_argument("--branch", required=True, help="the default branch")
    parser.add_argument(
        "--workflow",
        required=True,
        help="the workflow of the check, GITHUB_WORKFLOW_REF",
    )
    parser.add_argument(
        "--check", required=True, help="the name of the check, such as check (python)"
    )
    parser.add_argument(
        "--artifacts",
        default="",
        help="the artifacts of its run that others read, apart by blanks",
    )
    parser.add_argument(
        "--folder", required=True, help="the folder to download the artifacts into"
    )
    parser.add_argument(
        "--output",
        required=True,
        help="the file to add passed=true or passed=false to, and a line for each "
        "artifact",
    )


def add_release_parsers(
    commands: argparse._SubParsersAction[argparse.ArgumentParser],
) -> None:
    """What the release bot asks about the release pull request."""
    release_parser = commands.add_parser(
        "release", help="the release pull request, for the release bot"
    )
    release_actions = release_parser.add_subparsers(dest="action", required=True)
    dependency_parser = release_actions.add_parser(
        "dependency-only",
        help="whether the release pull request merges itself as a release of "
        "dependency updates, by the commits since the last release (decision 0087)",
    )
    dependency_parser.add_argument(
        "--event",
        required=True,
        help="the event of the run of the release bot, such as schedule or push",
    )
    dependency_parser.add_argument(
        "--output",
        required=True,
        help="the file to write merge=true or merge=false into",
    )
    dependency_parser.add_argument(
        "--merge",
        default="",
        help="the variable RELEASE_MERGE: daily merges every release once a day "
        "(decision 0180); any other value leaves it to the maintainer",
    )
    dependency_parser.add_argument(
        "--actor",
        default="",
        help="who started the run, GITHUB_TRIGGERING_ACTOR: a run that a bot started "
        "by hand keeps to the day, as the daily run does",
    )
    dependency_parser.add_argument(
        "--notice",
        help="the file to write the comment into that says in the release pull "
        "request when it goes, with RELEASE_MERGE daily; empty otherwise",
    )
    checks_parser = release_actions.add_parser(
        "checks",
        help="whether the checks of the release pull request run in this run, or wait "
        "until it is about to merge",
    )
    checks_parser.add_argument(
        "--event", required=True, help="the event of the run of the release bot"
    )
    checks_parser.add_argument(
        "--actor", default="", help="who started the run, GITHUB_TRIGGERING_ACTOR"
    )
    checks_parser.add_argument(
        "--merge", default="", help="the variable RELEASE_MERGE, such as daily"
    )
    checks_parser.add_argument(
        "--merges", default="", help="true when this run merges the release"
    )
    checks_parser.add_argument(
        "--wanted", default="", help="true when the run only asks for them"
    )
    checks_parser.add_argument(
        "--output",
        required=True,
        help="the file to add run=true or run=false to",
    )
    write_parser = release_actions.add_parser(
        "write",
        help="make the branch of the release pull request one commit of the bot, with "
        "nothing in it that would keep GitHub from starting the workflows of its merge",
    )
    write_parser.add_argument("--branch", required=True, help="the branch")
    write_parser.add_argument(
        "--head", required=True, help="its last commit, as the files were read"
    )
    write_parser.add_argument("--version", required=True, help="the version")
    write_parser.add_argument(
        "--checks", default="", help="false while the checks of the release wait"
    )
    write_parser.add_argument(
        "--file",
        action="append",
        default=[],
        metavar="PATH=FILE",
        help="a file of the branch and the one that has its new content",
    )
    write_parser.add_argument(
        "--deletions",
        default="[]",
        help="the files that leave the branch, as a list of JSON",
    )
    release_actions.add_parser(
        "waiting",
        help="say on the head of a release pull request whose checks wait, as a commit "
        "status, what starts them",
    )
    release_actions.add_parser(
        "version",
        help="fail when the version of the release pull request neither follows from the "
        "last one nor was set by someone who belongs to the repository",
    )


def add_changelog_parsers(
    commands: argparse._SubParsersAction[argparse.ArgumentParser],
) -> None:
    """The changelog and the notes of a release, its fragments, the coverage comment,
    the VEX document and the notices."""
    changelog_parser = commands.add_parser(
        "changelog",
        help="the changelog and the notes of a release, for the release bot",
    )
    changelog_parser.add_argument(
        "action",
        choices=["release", "notes"],
        help="release: the changelog of the release pull request; notes: the release notes",
    )
    changelog_parser.add_argument("version")
    changelog_parser.add_argument(
        "files",
        nargs=2,
        metavar="FILE",
        help="release: the changelog of main and that of the release branch; "
        "notes: the changelog of the release and the notes of release-please",
    )
    changelog_parser.add_argument(
        "--fragments",
        default=FRAGMENTS,
        help="release: the folder of the fragments, by default %(default)s",
    )
    changelog_parser.add_argument(
        "--taken",
        help="release: the file to write the paths of the fragments into that the "
        "release takes in, one on each line, for the release bot to delete",
    )
    commands.add_parser(
        "commit-overrides",
        help="write the title of each merged pull request since the last release "
        "into its description, for release-please, which might not parse its squash "
        "commit (the release bot)",
    )
    unreleased_parser = commands.add_parser(
        "unreleased-fixes",
        help="close each issue labeled fixed-in-next-release whose every fix makes no "
        "release, such as a docs or chore change, after the issue lifecycle",
    )
    unreleased_parser.add_argument(
        "--dry-run",
        action="store_true",
        help="only say which issues the bot would close",
    )
    beta_parser = commands.add_parser(
        "beta", help="the notes of a beta of the next release, for the release bot"
    )
    beta_parser.add_argument(
        "version", help="the version of the beta, such as 1.3.0-beta.2"
    )
    beta_parser.add_argument("--file", default="CHANGELOG.md")
    beta_parser.add_argument("--fragments", default=FRAGMENTS)
    fragments_parser = commands.add_parser(
        "fragments",
        help="check the fragments of the changelog as a release takes them in, for "
        "the changelog check",
    )
    fragments_parser.add_argument(
        "--folder", default=FRAGMENTS, help="by default %(default)s"
    )
    fragments_parser.add_argument(
        "--file",
        default="CHANGELOG.md",
        help="the changelog, whose headings a fragment may use too",
    )
    fragments_parser.add_argument(
        "--fix",
        action="store_true",
        help="first rename each heading that surely means a kind of change, such as "
        "### Fixes to ### Fixed, as the fix bot does",
    )
    coverage_parser = commands.add_parser(
        "coverage",
        help="the comment of the coverage bot: a Cobertura or LCOV report against that "
        "of main",
    )
    coverage_parser.add_argument("head", help="the report of the pull request")
    coverage_parser.add_argument(
        "base", nargs="?", default="", help="the report of main, if there is one"
    )
    vex_parser = commands.add_parser(
        "vex",
        help="the OpenVEX document of a release from osv-scanner.toml, for the release "
        "bot; nothing when it accepts no advisory",
    )
    vex_parser.add_argument("repo", help="owner/name")
    vex_parser.add_argument("tag", help="the tag of the release")
    vex_parser.add_argument("timestamp", help="when the release is made, RFC 3339")
    vex_parser.add_argument("--file", default="osv-scanner.toml")
    vex_parser.add_argument(
        "--version",
        help="the version of the release, which its SBOMs name; the tag without its v "
        "by default",
    )
    notices_parser = commands.add_parser(
        "notices", help="the third-party components and their licenses, for releases"
    )
    notices_parser.add_argument("version", help="the tag of the release")
    notices_parser.add_argument("sbom", help="the SBOM of GitHub's dependency graph")


def add_update_parsers(
    commands: argparse._SubParsersAction[argparse.ArgumentParser],
) -> None:
    """The commit of a blueprint update and the next branch to bring up to date."""
    update_parser = commands.add_parser(
        "update-commit",
        help="commit what copier update staged and keep its one pull request, for the "
        "blueprint bot",
    )
    update_parser.add_argument(
        "--app",
        required=True,
        help="the login of the release app, such as name[bot]; the branch of a pull "
        "request with commits of anyone else stays as it is",
    )
    update_parser.add_argument(
        "--automerge", default="on", help="off leaves the merge to the maintainer"
    )
    update_parser.add_argument(
        "--run-id",
        default="manual",
        help="names the branch that a commit without the modes of the files needs",
    )
    update_parser.add_argument(
        "--source",
        default=SOURCE,
        help="the blueprint on GitHub as OWNER/NAME, a fork perhaps, whose release the "
        "pull request links",
    )
    update_parser.add_argument(
        "--rendered",
        type=Path,
        help="a folder with what the blueprint rendered for the version before, which "
        "tells the changes of the repository that the update drops; without it, every "
        "file that the update deletes or replaces as binary waits for a person",
    )
    auto_merge_parser = commands.add_parser(
        "auto-merge",
        help="turn the auto-merge of a pull request of a bot on, unless a person turned "
        "it off, and say how it merges",
    )
    auto_merge_parser.add_argument(
        "number", type=int, help="the number of the pull request"
    )
    auto_merge_parser.add_argument(
        "--app",
        required=True,
        metavar="SLUG",
        help="the name of the release app in its links, which opens the pull requests "
        "of the bots",
    )
    next_branch_parser = commands.add_parser(
        "next-branch",
        help="bring the next pull request that waits for auto-merge up to date, one "
        "at a time, for the branch bot",
    )
    next_branch_parser.add_argument(
        "--warnings-only",
        action="store_true",
        help="pass even when GitHub refused a request, with the warnings alone, as "
        "in a run that shows as a check of a pull request",
    )
    next_branch_parser.add_argument(
        "--after",
        type=int,
        metavar="RUN",
        help="the run of a check whose end started the bot: when GitHub couldn't "
        "start it, the line stays as it is",
    )
    next_branch_parser.add_argument(
        "--attempt",
        type=int,
        default=1,
        help="the attempt of that run (default: 1)",
    )
    stale_runs_parser = commands.add_parser(
        "stale-runs",
        help="cancel the runs of the checks of commits that no open pull request has "
        "as its head any more",
    )
    stale_runs_parser.add_argument(
        "--dry-run",
        action="store_true",
        help="only say which runs the bot would cancel",
    )


def add_ownership_parser(
    commands: argparse._SubParsersAction[argparse.ArgumentParser],
) -> None:
    """The notice for a pull request that changes a file of the blueprint."""
    parser = commands.add_parser(
        "ownership",
        help="annotate each changed file of a pull request that belongs to the "
        "blueprint, for the check lint",
    )
    parser.add_argument(
        "changed", type=Path, help="the file with the output of git diff -z --name-only"
    )
    parser.add_argument(
        "--parts-diff",
        type=Path,
        help="the file with the git diff of the files with parts of the project, "
        "such as CONTRIBUTING.md: a change that stays between the two marked lines of "
        "one of their parts belongs to the project",
    )
    parser.add_argument("--branch", default="", help="the head branch")
    parser.add_argument("--head-repo", default="", help="the repository of the branch")
    parser.add_argument("--author-type", default="", help="the type of the author")
    parser.add_argument(
        "--mode",
        default="",
        help="fail makes each file a failure; anything else leaves a notice",
    )


def add_coach_parsers(
    commands: argparse._SubParsersAction[argparse.ArgumentParser],
) -> None:
    """The PR coach."""
    coach_parser = commands.add_parser(
        "coach",
        help="the PR coach: how to fix a check that failed, in its summary and in one "
        "comment on the pull request",
    )
    coach_actions = coach_parser.add_subparsers(dest="action", required=True)
    explain_parser = coach_actions.add_parser(
        "explain",
        help="what a check or a step of scripts/check.sh found and how to fix it; in "
        "the CI also in the summary and as an annotation of the job",
    )
    explain_parser.add_argument(
        "name", help="the name of the check, such as markdown, or of the step"
    )
    explain_parser.add_argument(
        "--step", action="store_true", help="the name is a step of scripts/check.sh"
    )
    explain_parser.add_argument(
        "--parts",
        nargs="*",
        default=[],
        metavar="PART",
        help="the checks that the job of the check runs and that failed, such as "
        "markdown in lint; the coach explains each of them instead of the check",
    )
    coach_report_parser = coach_actions.add_parser(
        "report",
        help="keep the one comment of the PR coach on the pull request of a commit up "
        "to date, for the bots after the checks",
    )
    coach_report_parser.add_argument("sha", help="the head of the pull request")
    coach_report_parser.add_argument(
        "--pull", default="", help="its number, when the run of the checks names it"
    )
    coach_report_parser.add_argument(
        "--coverage", default="", help="the coverage report of its tests, if any"
    )
    coach_report_parser.add_argument(
        "--coverage-base", default="", help="the coverage report of main, if any"
    )
    look_parser = coach_actions.add_parser(
        "look",
        help="whether a check of the head of a pull request kept a fix and whether an "
        "alert of it is open, for the jobs of the other bots after the checks, which "
        "take a runner only then",
    )
    look_parser.add_argument("sha", help="the head of the pull request")
    look_parser.add_argument(
        "--pull", default="", help="its number, when the run of the checks names it"
    )
    look_parser.add_argument(
        "--failed", type=int, help="the run that started the look, when it failed"
    )
    look_parser.add_argument(
        "--output", help="the file of the outputs of the step, $GITHUB_OUTPUT"
    )
    signatures_parser = coach_actions.add_parser(
        "signatures",
        help="whether a commit of a pull request lacks the verified signature that the "
        "rules of the branch that it goes into require, which blocks its merge",
    )
    signatures_parser.add_argument(
        "pull", type=int, help="the number of the pull request"
    )
    signatures_parser.add_argument(
        "--base", required=True, help="the branch that it goes into"
    )
    coach_actions.add_parser(
        "verify",
        help="whether every required check and every step of scripts/check.sh has "
        "its explanation",
    )
    coach_actions.add_parser(
        "final-steps",
        help="the steps of scripts/check.sh that can't pass when they run again "
        "without a change, one on each line, which the flaky-test bot doesn't run again",
    )
    annotate_parser = commands.add_parser(
        "annotate",
        help="each finding of a tool of scripts/check.sh as an annotation of the CI, "
        "which the files of a pull request show at its line and the PR coach lists",
    )
    annotate_parser.add_argument(
        "tool",
        choices=annotate.TOOLS,
        help="the tool: one whose output comes in on the input and goes on as it is, "
        "or pytest and phpunit, whose report of JUnit is the second argument",
    )
    annotate_parser.add_argument(
        "report", nargs="?", default="", help="the report of JUnit of the tests"
    )


def add_bot_health_parsers(
    commands: argparse._SubParsersAction[argparse.ArgumentParser],
) -> None:
    """The bot-health bot."""
    health_parser = commands.add_parser(
        "bot-health",
        help="one issue for each bot that fails on the default branch, for the "
        "bot-health bot",
    )
    health = health_parser.add_subparsers(dest="action", required=True)
    run_parser = health.add_parser(
        "run",
        help="the end of a run of a watched workflow: run its failed jobs once more, "
        "or keep its issue current",
    )
    run_parser.add_argument("run_id", type=int, metavar="RUN", help="the id of the run")
    stopped_parser = health.add_parser(
        "stopped",
        help="a run of a bot of events or of a workflow that keeps an issue of its "
        "own whose last job started this bot: once it has ended, run its failed jobs "
        "once more when Harden-Runner stopped one",
    )
    stopped_parser.add_argument(
        "run_id", type=int, metavar="RUN", help="the id of the run"
    )
    health.add_parser(
        "after-release",
        help="whether what follows the last release ran, such as its verification and "
        "the Rollout; start what is missing and keep an issue",
    )
    health.add_parser(
        "sweep",
        help="the latest run of every workflow, and the workflows whose schedule "
        "GitHub missed, once a day",
    )
    renovate_parser = health.add_parser(
        "renovate", help="the warnings and errors of a run of Renovate, in one issue"
    )
    renovate_parser.add_argument(
        "log", nargs="+", help="the logs of Renovate in JSON, of one run"
    )
    renovate_parser.add_argument(
        "--run", required=True, help="the link of the run of Renovate"
    )
    renovate_parser.add_argument(
        "--result",
        default="success",
        help="how the runs ended, as GitHub says it; without success, the run doesn't "
        "count as one without problems",
    )


def add_diagrams_parsers(
    commands: argparse._SubParsersAction[argparse.ArgumentParser],
) -> None:
    """The pictures of the diagrams."""
    diagrams_parser = commands.add_parser(
        "diagrams",
        help="the ```mermaid blocks of the Markdown as sources in docs/diagrams/ and "
        "their pictures, for scripts/diagrams.sh",
    )
    diagrams_actions = diagrams_parser.add_subparsers(dest="action", required=True)
    diagrams_actions.add_parser(
        "extract",
        help="every ```mermaid block as a source and the <picture> of it, the labels "
        "of the sources without HTML, and the alt of each picture as its source says",
    )
    diagrams_actions.add_parser(
        "check",
        help="whether the alt of each picture repeats the accTitle and accDescr of "
        "its source, for scripts/diagrams.sh --check",
    )
    keep_parser = diagrams_actions.add_parser(
        "keep",
        help="copy the sources, pictures and pages that scripts/diagrams.sh changed "
        "into a folder, for the diagram bot",
    )
    keep_parser.add_argument("folder", type=Path)
    commit_parser = diagrams_actions.add_parser(
        "commit",
        help="the request to GitHub's GraphQL API that commits what a folder of keep "
        "holds onto a branch of --repo, once it is checked",
    )
    commit_parser.add_argument("folder", type=Path)
    commit_parser.add_argument("--branch", required=True)
    commit_parser.add_argument(
        "--head", required=True, help="the commit that the branch must still be at"
    )
    commit_parser.add_argument("--headline", required=True)
    commit_parser.add_argument("--body", default="")
    report_parser = diagrams_actions.add_parser(
        "report", help="what the diagram bot says about what a folder of keep holds"
    )
    report_parser.add_argument("folder", type=Path)
    report_parser.add_argument(
        "--for",
        dest="kind",
        choices=["comment", "pull-request"],
        default="comment",
        help="comment: on the pull request whose blocks became pictures; "
        "pull-request: the description of the bot's pull request for main",
    )


def add_screenshots_parsers(
    commands: argparse._SubParsersAction[argparse.ArgumentParser],
) -> None:
    """The screenshot bot."""
    screenshots_parser = commands.add_parser(
        "screenshots",
        help="the pictures that scripts/screenshots.sh renders, renewed by the "
        "screenshot bot only when a change shows",
    )
    screenshots_actions = screenshots_parser.add_subparsers(
        dest="action", required=True
    )
    due_parser = screenshots_actions.add_parser(
        "due",
        help="whether the bot renders: with the script, and after a change only when "
        "it touches a file of the list; exits 1 when not, and says why",
    )
    due_parser.add_argument(
        "--since", default="", help="the commit before the change; empty for always"
    )
    due_parser.add_argument("--until", default="HEAD", help="the commit of the change")
    due_parser.add_argument(
        "--paths",
        type=Path,
        default=screenshots.PATHS,
        help="the list of the files whose change can change the pictures",
    )
    due_parser.add_argument(
        "--script",
        type=Path,
        default=screenshots.SCRIPT,
        help="the script that renders",
    )
    screenshots_actions.add_parser(
        "restore",
        help="give each picture whose pixels the script didn't change its committed "
        "file back, list the others, and correct the width and height that the pages "
        "name for one of another size",
    )
    shots_keep_parser = screenshots_actions.add_parser(
        "keep",
        help="restore, then copy the pictures that look different into a folder, "
        "for the screenshot bot",
    )
    shots_keep_parser.add_argument("folder", type=Path)
    screenshots_actions.add_parser(
        "plan",
        help="the shards of .github/screenshots.toml as the matrix of the job render, "
        "whether Harden-Runner blocks every host but those it names, the hosts that "
        "the jobs don't wait for, the time limit of the script and the folder that a "
        "failed render keeps, as lines of $GITHUB_OUTPUT; exits 2 for settings that "
        "the bot can't take",
    )
    collect_parser = screenshots_actions.add_parser(
        "collect",
        help="put the folders of keep of the shards together into one folder, each "
        "checked, for the job that opens the pull request",
    )
    collect_parser.add_argument("folder", type=Path)
    collect_parser.add_argument(
        "shards", type=Path, nargs="*", help="the folder of keep of each shard"
    )
    parts_parser = screenshots_actions.add_parser(
        "parts",
        help="how many commits carry the pictures of a folder of keep and the pages "
        "that they correct",
    )
    parts_parser.add_argument("folder", type=Path)
    overtaken_parser = screenshots_actions.add_parser(
        "overtaken",
        help="whether the default branch changed a picture or a page of the commits of "
        "a folder of keep since the commit that was rendered, so that their pull "
        "request would conflict; exits 3 when not, and says why",
    )
    overtaken_parser.add_argument("folder", type=Path)
    overtaken_parser.add_argument(
        "--compared",
        type=Path,
        required=True,
        help="GitHub's comparison of the commit that was rendered with the default "
        "branch, as JSON with behind_by and files",
    )
    overtaken_parser.add_argument(
        "--base", default="main", help="the default branch, for what the bot says"
    )
    shots_commit_parser = screenshots_actions.add_parser(
        "commit",
        help="the request to GitHub's GraphQL API that commits a part of what a "
        "folder of keep holds, once it is checked, and of the pages that it corrects "
        "onto a branch of --repo",
    )
    shots_commit_parser.add_argument("folder", type=Path)
    shots_commit_parser.add_argument("--branch", required=True)
    shots_commit_parser.add_argument(
        "--head", required=True, help="the commit that the branch must still be at"
    )
    shots_commit_parser.add_argument("--headline", required=True)
    shots_commit_parser.add_argument("--body", default="")
    shots_commit_parser.add_argument(
        "--part", type=int, default=1, help="which of the parts, from 1"
    )
    shots_report_parser = screenshots_actions.add_parser(
        "report", help="the description of the bot's pull request"
    )
    shots_report_parser.add_argument("folder", type=Path)
    shots_report_parser.add_argument(
        "--sha", required=True, help="the commit that was rendered"
    )
    shots_report_parser.add_argument(
        "--run", required=True, help="the link of the run of the workflow"
    )
    shots_report_parser.add_argument(
        "--script",
        type=Path,
        default=screenshots.SCRIPT,
        help="the script that rendered",
    )


def add_fix_parsers(
    commands: argparse._SubParsersAction[argparse.ArgumentParser],
) -> None:
    """The fix bot."""
    fix_parser = commands.add_parser(
        "fix",
        help="the fix bot: the commands that fix what a check found, and the commits "
        "and suggestions of their fixes after the checks",
    )
    fix_actions = fix_parser.add_subparsers(dest="action", required=True)
    fix_run_parser = fix_actions.add_parser(
        "run",
        help="run the commands of autofix that fix what a check found, by default "
        "those of each step of scripts/check.sh",
    )
    fix_run_parser.add_argument(
        "check", nargs="?", help="the name of the check that failed, such as markdown"
    )
    fix_run_parser.add_argument(
        "--keep",
        type=Path,
        help="a folder to copy the files that they changed into, for the fix bot",
    )
    fix_keep_parser = fix_actions.add_parser(
        "keep",
        help="copy the files of the commit that a fix changed into a folder, for the "
        "fix bot",
    )
    fix_keep_parser.add_argument("folder", type=Path)
    fix_actions.add_parser(
        "text",
        help="give every text file LF line endings, no trailing whitespace and a line "
        "break at its end",
    )
    fix_version_parser = fix_actions.add_parser(
        "version",
        help="write the version of .release-please-manifest.json back into each file "
        "that the release bot writes it into, where a hand changed it",
    )
    fix_version_parser.add_argument(
        "--base",
        help="the commit that the pull request goes into, such as origin/main: where "
        "the manifest names another version than there, write nothing (default: "
        f"${versions.BASE}, which the fix step of the CI sets)",
    )
    collect_parser = fix_actions.add_parser(
        "collect",
        help="download the fixes of the checks of a commit once they ended, and "
        "decide what the fix bot does with them",
    )
    collect_parser.add_argument("run", type=int, help="the run that ended")
    own_parser = fix_actions.add_parser(
        "own",
        help="say what the bot fixes of the title and the entry of the changelog of a "
        "pull request from a branch of this repository, and with --app fix them",
    )
    own_parser.add_argument("--sha", required=True, help="the commit of the checks")
    own_parser.add_argument("--pull", default="", help="the pull request, if named")
    own_parser.add_argument(
        "--output", help="the file of the outputs of the step, $GITHUB_OUTPUT"
    )
    own_parser.add_argument("--app", help="the slug of the release app, which fixes")
    own_parser.add_argument("--url", default="", help="the run of the checks")
    commit_fixes_parser = fix_actions.add_parser(
        "commit",
        help="commit the fixes onto the branch of a pull request, as the release app",
    )
    suggest_parser = fix_actions.add_parser(
        "suggest",
        help="suggest the fixes at their lines of a pull request from a fork",
    )
    main_parser = fix_actions.add_parser(
        "main",
        help="keep the one pull request from bot/self-heal with the fixes of main",
    )
    for bot_parser in (
        collect_parser,
        commit_fixes_parser,
        suggest_parser,
        main_parser,
    ):
        bot_parser.add_argument("--sha", required=True, help="the commit of the checks")
        bot_parser.add_argument(
            "--folder", type=Path, required=True, help="the fixes, one folder per check"
        )
    collect_parser.add_argument(
        "--event", required=True, choices=["pull_request", *MAIN_EVENTS]
    )
    collect_parser.add_argument("--branch", required=True, help="the branch of the run")
    collect_parser.add_argument("--pull", default="", help="the pull request, if named")
    collect_parser.add_argument(
        "--output", help="the file of the outputs of the step, $GITHUB_OUTPUT"
    )
    commit_fixes_parser.add_argument("--branch", required=True)
    commit_fixes_parser.add_argument(
        "--unread",
        help="why nobody reads the commit before the merge, as fix collect said: "
        "bot, auto-merge, update, or empty when its author does; without it, the bot commits "
        "no file that decides what a workflow runs",
    )
    suggest_parser.add_argument("--pull", required=True)
    main_parser.add_argument("--base", required=True, help="the default branch")
    for bot_parser in (commit_fixes_parser, main_parser):
        bot_parser.add_argument(
            "--app", required=True, help="the slug of the release app, which commits"
        )
        bot_parser.add_argument("--url", required=True, help="the run of the checks")
    add_fix_command_parsers(fix_actions, commit_fixes_parser)


def add_fix_command_parsers(
    fix_actions: argparse._SubParsersAction[argparse.ArgumentParser],
    commit_fixes_parser: argparse.ArgumentParser,
) -> None:
    """The command /fix: what the bot does at it, and its commit, which may go onto the
    branch of a fork. A function of its own, as each copy of mutmut repeats the whole."""
    command_parser = fix_actions.add_parser(
        "command",
        help="take the command /fix of a person with write access in a comment on a "
        "pull request: download the fixes of its head and decide what the bot does",
    )
    command_parser.add_argument(
        "--pull", type=int, required=True, help="the pull request of the comment"
    )
    command_parser.add_argument(
        "--comment", type=int, required=True, help="the id of the comment"
    )
    command_parser.add_argument(
        "--folder", type=Path, required=True, help="the fixes, one folder per check"
    )
    commit_fixes_parser.add_argument(
        "--pull",
        default="",
        help="the pull request whose command /fix asked for the commit",
    )
    commit_fixes_parser.add_argument(
        "--repository",
        default="",
        help="at a command, the repository of the branch, a fork's or this one",
    )
    for parser in (command_parser, commit_fixes_parser):
        parser.add_argument(
            "--output", help="the file of the outputs of the step, $GITHUB_OUTPUT"
        )


def add_renovate_fix_parsers(
    commands: argparse._SubParsersAction[argparse.ArgumentParser],
) -> None:
    """The fix of a Renovate update that fails in the code of the project."""
    renovate_parser = commands.add_parser(
        "renovate-fix",
        help="the fix of a Renovate update that fails in the code: decide whether the "
        "engine writes one, and commit it as a pull request of its own",
    )
    actions = renovate_parser.add_subparsers(dest="action", required=True)
    decide_parser = actions.add_parser(
        "decide",
        help="judge the failed jobs of a run of a check of a pull request of Renovate, "
        "and write the context of the engine when one failed in the code",
    )
    decide_parser.add_argument("run", type=int, help="the run of the check that failed")
    decide_parser.add_argument(
        "--attempt", type=int, default=1, help="the attempt of that run that failed"
    )
    decide_parser.add_argument(
        "--own-run",
        type=int,
        default=0,
        help="the run of this workflow, which counts no try",
    )
    decide_parser.add_argument(
        "--output", help="the file of the outputs of the step, $GITHUB_OUTPUT"
    )
    apply_parser = actions.add_parser(
        "apply",
        help="commit the files that the engine changed onto a branch of the fix, as the "
        "release app, when the guard takes them, and open its pull request",
    )
    apply_parser.add_argument("--pull", type=int, required=True)
    apply_parser.add_argument(
        "--head", required=True, help="the head that the fix fixes"
    )
    apply_parser.add_argument(
        "--app", required=True, help="the slug of the release app, which commits"
    )
    apply_parser.add_argument(
        "--engine", required=True, help="the engine that wrote it"
    )
    apply_parser.add_argument("--url", required=True, help="the run of the fix")
    for each in (decide_parser, apply_parser):
        each.add_argument(
            "--folder",
            type=Path,
            required=True,
            help="the context of the engine, or the files that it changed",
        )


def add_mutation_parsers(
    commands: argparse._SubParsersAction[argparse.ArgumentParser],
) -> None:
    """The parts, the results and the report of the mutation tests."""
    mutation_parser = commands.add_parser(
        "mutation",
        help="the parts of a run of the mutation tests, the results of each and the "
        "report of the run, for the Mutation workflow",
    )
    mutation_actions = mutation_parser.add_subparsers(dest="action", required=True)
    plan_parser = mutation_actions.add_parser(
        "plan",
        help="the tool and the parts of the run, as lines for $GITHUB_OUTPUT",
    )
    plan_parser.add_argument(
        "--parts",
        default="auto",
        help="the number of parts, or auto for the estimate of the mutants",
    )
    plan_parser.add_argument(
        "--sample",
        action="store_true",
        help="one part with a sample of the functions, or of the PHP files, as a pull "
        "request tries them",
    )
    changes_parser = mutation_actions.add_parser(
        "changes",
        help="what the check of the mutants takes of the changes of a pull request: "
        "none, unchanged, every or files",
    )
    changes_parser.add_argument(
        "--changed",
        help="the changed files, one on each line; without it, every file",
    )
    changes_parser.add_argument(
        "--out", help="the file for the changed files of the code, one on each line"
    )
    mutants_parser = mutation_actions.add_parser(
        "mutants",
        help="generate the mutants of mutmut and name each file for which they are "
        "no valid Python, with its function and its mutant",
    )
    mutants_parser.add_argument(
        "--files",
        help="the files to check, one on each line; without it, every file that "
        "mutmut mutates",
    )
    mutation_actions.add_parser(
        "configure",
        help="the configuration of mutmut in setup.cfg, unless the project has one",
    )
    stats_parser = mutation_actions.add_parser(
        "stats",
        help="the summary of the stats of mutmut, or the tests that fail without any "
        "mutant",
    )
    stats_parser.add_argument("output", help="what mutmut run printed")
    stats_parser.add_argument(
        "--stats",
        default="mutants/mutmut-stats.json",
        help="the stats that mutmut saved",
    )
    collect_mutants_parser = mutation_actions.add_parser(
        "collect",
        help="the results of one part, with the change and the kind of each survivor",
    )
    collect_mutants_parser.add_argument("results", help="what mutmut results printed")
    collect_mutants_parser.add_argument("output", help="what mutmut run printed")
    collect_mutants_parser.add_argument(
        "--part", required=True, help="the part and the parts, such as 1/3"
    )
    collect_mutants_parser.add_argument(
        "--patterns", default="", help="the names of the mutants of the part"
    )
    collect_mutants_parser.add_argument(
        "--status", type=int, default=0, help="the exit code of mutmut run"
    )
    collect_mutants_parser.add_argument(
        "--out", required=True, help="the results of the part, in JSON"
    )
    mutation_report_parser = mutation_actions.add_parser(
        "report",
        help="the score of the run and its survivors, the logic first, and the issue "
        "when the score drops",
    )
    mutation_report_parser.add_argument(
        "parts_folder", metavar="PARTS", help="the folder with the results of the parts"
    )
    mutation_report_parser.add_argument(
        "--out", required=True, help="the folder for the artifact of the run"
    )
    mutation_report_parser.add_argument(
        "--previous", type=Path, help="mutation.json of the run before"
    )
    mutation_report_parser.add_argument("--run", default="", help="the link of the run")
    infection_parser = mutation_actions.add_parser(
        "infection",
        help="the score of a run of Infection, compared with the run before, and "
        "mutation.json for the issue when the score drops",
    )
    infection_parser.add_argument(
        "logs_folder",
        metavar="LOGS",
        help="the folder with infection-output.log and infection.log of the run",
    )
    infection_parser.add_argument(
        "--out", required=True, help="the folder for the artifact of the run"
    )
    infection_parser.add_argument(
        "--previous", type=Path, help="mutation.json of the run before"
    )
    infection_parser.add_argument("--run", default="", help="the link of the run")
    infection_parser.add_argument(
        "--root",
        default="",
        help="the folder in which Infection ran, which the paths of its log start with",
    )
    infection_parser.add_argument(
        "--sample",
        action="store_true",
        help="the run tried the sample of a pull request, which no run compares with",
    )
    mutation_issue_parser = mutation_actions.add_parser(
        "issue",
        help="open, keep or close the one issue of a dropped score, from the report",
    )
    mutation_issue_parser.add_argument(
        "folder",
        help="the folder of the report, with mutation.json and previous.json",
    )


def add_advisories_parsers(
    commands: argparse._SubParsersAction[argparse.ArgumentParser],
) -> None:
    """The rules of Renovate for the versions that osv-scanner.toml accepts."""
    advisories_parser = commands.add_parser(
        "advisories",
        help="the versions that each osv-scanner.toml accepts with every advisory, as "
        f"rules of Renovate in {advisories.PRESET}, which open no branch to fix them",
    )
    advisories_parser.add_argument(
        "--fix",
        action="store_true",
        help=f"write {advisories.PRESET} from the osv-scanner.toml files first",
    )
    advisories_parser.add_argument(
        "--dependabot",
        action="store_true",
        help="close the Dependabot alerts that an osv-scanner.toml accepts, with its "
        "reason, and open again those that it closed once the acceptance ends",
    )
    advisories_parser.add_argument(
        "--ending",
        action="store_true",
        help=f"warn of each acceptance that ends within {ending.WINDOW.days} days, and "
        "keep one issue that names them, which closes once none ends that soon",
    )
    advisories_parser.add_argument(
        "--dry-run",
        action="store_true",
        help="with --dependabot or --ending: only say what it would change",
    )


def add_best_practices_parser(
    commands: argparse._SubParsersAction[argparse.ArgumentParser],
) -> None:
    """Whether the entry on bestpractices.dev gives the answers of the file."""
    best_practices_parser = commands.add_parser(
        "best-practices",
        help="read the public entry of the project on bestpractices.dev once, and keep "
        f"one issue with the answers of {best_practices.ANSWERS} and of "
        f"{best_practices.PROJECT_ANSWERS}, the project's own, that it doesn't give "
        "and the links of the edit pages that take them in; it closes once none differs",
    )
    best_practices_parser.add_argument(
        "--dry-run",
        action="store_true",
        help="only say what it would change",
    )
    best_practices_parser.add_argument(
        "--verify",
        action="store_true",
        help=f"check {best_practices.PROJECT_ANSWERS} without the network: criteria "
        "that the site knows, a status only where the blueprint's file gives none, the "
        "files and headings of its links, and no copy of the blueprint's words",
    )
    best_practices_parser.add_argument(
        "--fix",
        action="store_true",
        help="with --verify: first remove a status Met and a justification that only "
        f"repeat {best_practices.ANSWERS}",
    )


def add_locks_parsers(
    commands: argparse._SubParsersAction[argparse.ArgumentParser],
) -> None:
    """Whether Renovate reads the header of each lock file of pip-compile."""
    locks_parser = commands.add_parser(
        "locks",
        help="whether Renovate can compile each lock file of pip-compile again with "
        "the command in its header, which it skips with no more than a warning",
    )
    locks_parser.add_argument(
        "--fix",
        action="store_true",
        help="put the = between each option of the command and its value first; "
        "with --compile, keep the result of the compile",
    )
    locks_parser.add_argument(
        "--compile",
        action="store_true",
        help="compile each lock file again with the command in its header, for its "
        "Python and on the versions that it pins, and say which no longer matches "
        "its sources",
    )
    locks_parser.add_argument(
        "--refresh",
        action="store_true",
        help="compile the lock files of pip-compile and build those of npm that "
        "differ from HEAD again from versions at least a week old, and those of npm "
        "and Composer from HEAD as far as another update moves a package, as "
        "Renovate runs it after its weekly refresh",
    )
    locks_parser.add_argument(
        "--age",
        metavar="BASE",
        help="whether each version that HEAD adds to the lock files of BASE is at "
        "least a week old, as the weekly refresh merges by itself only then",
    )


def add_npm_overrides_parser(
    commands: argparse._SubParsersAction[argparse.ArgumentParser],
) -> None:
    """Which override of npm an update has made needless, which Renovate removes."""
    overrides_parser = commands.add_parser(
        "npm-overrides",
        help="which entry of overrides of each package.json npm no longer needs, and "
        "which lock file has a root that differs from its package.json, as Renovate "
        "runs it after an update of npm",
    )
    overrides_parser.add_argument(
        "--fix",
        action="store_true",
        help="put back each package.json whose updates in Renovate's data file only "
        "move its lock file, remove each override that npm no longer needs, with the "
        "lock file that npm writes without it, and let npm write each lock file anew "
        "whose root differs",
    )


def add_pages_parsers(
    commands: argparse._SubParsersAction[argparse.ArgumentParser],
) -> None:
    """The pages of the website and the check of the published site."""
    pages_parser = commands.add_parser(
        "pages",
        help="the READMEs, CONTRIBUTING files and pages of docs/ in one column, for "
        "the GitHub app and phones: no table that sets a picture beside text, no cell "
        "with a width",
    )
    pages_parser.add_argument(
        "--fix",
        action="store_true",
        help="put the cells of a layout table one below the other, the text before "
        "its picture, and leave out the widths of cells, first",
    )
    commands.add_parser(
        "binaries",
        help="the binary files of Git that nobody can review: programs, libraries, "
        "compiled code, archives and every other one but pictures, videos, sounds, "
        "fonts, documents and the inputs of the fuzz tests",
    )
    review_parser = commands.add_parser(
        "dependency-review",
        help="the packages whose license the dependency review doesn't check: those "
        "of allow-dependencies-licenses in .github/dependency-review.yml, and the "
        "blueprint's own action and reusable workflows",
    )
    review_parser.add_argument(
        "--output",
        help="the file of the outputs of the step, $GITHUB_OUTPUT: the packages as "
        "allow-dependencies-licenses, separated by commas, the input of the review",
    )
    decisions_parser = commands.add_parser(
        "decisions",
        help="the records of docs/decisions/: a number of its own for each, in the CI "
        "of a pull request that of the pull request or of an issue that it fixes for "
        "a new one, and at most one row for each in the index, in order",
    )
    decisions_actions = decisions_parser.add_mutually_exclusive_group()
    decisions_actions.add_argument(
        "--fix",
        action="store_true",
        help="fix what only the index gets wrong first: the number of a row, the row "
        "of a renamed record, a row twice and the order of the rows",
    )
    decisions_actions.add_argument(
        "--complete",
        action="store_true",
        help="write the index as the release does: fixed, with a row for each record "
        "that it misses and the status of each record in its row",
    )
    migrate_parser = commands.add_parser(
        "migrate",
        help="what the releases of the blueprint move in the files of the project, "
        "which an update leaves alone",
    )
    migrate_parser.add_argument(
        "--fix",
        action="store_true",
        help="move it in those files",
    )
    migrate_parser.add_argument(
        "--by-hand",
        action="store_true",
        help="with --fix, also move the files that run code, such as mkdocs.yml, which "
        "no bot commits: read what it wrote before you commit it",
    )
    migrate_parser.add_argument(
        "--since",
        type=Path,
        metavar="OWNED",
        help="instead: fail for each file of the blueprint that OWNED, the owned.txt "
        "of an earlier release, lists and the update removed without its entry in "
        "MOVED (the Variants workflow)",
    )
    translations_parser = commands.add_parser(
        "translations",
        help="the catalogs of the translations of a Home Assistant integration, a "
        "Nextcloud app or a Chrome extension: every language with the texts of its "
        "source and no other, each with its words and the placeholders of the source",
    )
    translations_parser.add_argument(
        "--fix",
        action="store_true",
        help="first bring the order of the texts, the stale ones and the copies, such "
        "as en.json of strings.json and l10n/*.js of l10n/*.json, in step",
    )
    site_check_parser = commands.add_parser(
        "site-check",
        help="what the website that MkDocs built promises: a sitemap in every folder "
        "of pages, the 404 page in the default language, one canonical address and "
        "full addresses of the other languages on every page, every picture of "
        "the Markdown of a page on it, and a map of the website, llms.txt",
    )
    site_check_parser.add_argument(
        "site", help="the folder that MkDocs built the website into, such as site"
    )
    site_check_parser.add_argument(
        "--docs",
        help="the folder of the Markdown of the pages (default: docs_dir of "
        "mkdocs.yml, or docs)",
    )
    site_check_parser.add_argument(
        "--output",
        help="the file of the outputs of the step, $GITHUB_OUTPUT: the further "
        "languages, the path of the address, and the rule of lychee for the links of "
        "llms.txt",
    )
    add_website_parser(commands)


def add_website_parser(
    commands: argparse._SubParsersAction[argparse.ArgumentParser],
) -> None:
    """The steps of a website that need no generator, which the hooks of MkDocs take
    in every build, for a build with another generator."""
    website_parser = commands.add_parser(
        "website",
        help="the steps of the website that need no generator, which the hooks of "
        "MkDocs take in every build: the page of the automation before the build, "
        "the pages, the sitemaps and llms.txt after it",
    )
    website_actions = website_parser.add_subparsers(dest="action", required=True)
    automation_parser = website_actions.add_parser(
        "automation",
        help="write the page of the automation of .github/workflows/ in each language, "
        "and the pictures of its diagrams, into the folder that the generator builds",
    )
    automation_parser.add_argument(
        "into",
        help="the folder of the pages that the generator builds, a copy of docs/",
    )
    automation_parser.add_argument(
        "--site-name", required=True, help="the name of the website"
    )
    automation_parser.add_argument(
        "--repository",
        default="",
        help="the address of the repository, such as https://github.com/owner/name",
    )
    automation_parser.add_argument(
        "--language",
        action="append",
        dest="languages",
        help="a language of the website, the default one first (default: en)",
    )
    automation_parser.add_argument(
        "--docs",
        default="docs",
        help="the folder of the project's pages, whose own page of the automation "
        "takes the place of the one of the workflows (default: docs)",
    )
    pages_parser = website_actions.add_parser(
        "pages",
        help="fit every page of the built website as the hooks of MkDocs fit them: "
        "pictures from the checkout, for each scheme, videos for GIFs, lazy loading, "
        "no badges, descriptions, the addresses of the languages, the preview and "
        "the version of the latest release; fails on a picture that git doesn't track",
    )
    pages_parser.add_argument(
        "site", help="the folder that the generator built the website into"
    )
    pages_parser.add_argument(
        "--site-url", default="", help="the address of the website"
    )
    pages_parser.add_argument(
        "--repository",
        default="",
        help="the address of the repository, such as https://github.com/owner/name",
    )
    pages_parser.add_argument(
        "--docs",
        default="docs",
        help="the folder of the pages of Markdown, whose front matter the steps read "
        "(default: docs)",
    )
    finish_parser = website_actions.add_parser(
        "finish",
        help="take the pages with robots noindex out of the sitemaps, copy the sitemap "
        "of a website in several languages into every folder of pages, and write "
        "llms.txt from the menus",
    )
    finish_parser.add_argument(
        "site", help="the folder that the generator built the website into"
    )
    finish_parser.add_argument(
        "--site-url", required=True, help="the address of the website"
    )
    finish_parser.add_argument(
        "--menu",
        help="a file of JSON with the menu of each language, from which llms.txt "
        "comes, unless the website has one",
    )
    finish_parser.add_argument(
        "--nav",
        help="the configuration of MkDocs, such as mkdocs.yml, whose nav gives the "
        "menu of each language instead of --menu",
    )


def parser() -> argparse.ArgumentParser:
    """The command line of blueprint.py, each group of its commands from a function
    of its own. mutmut writes a whole copy of a function for each of its mutants:
    one function with every command made 1,800 copies of its 640 lines, 51 MB of
    code that the Mutation workflow and its tests compiled for minutes."""
    parser = argparse.ArgumentParser(
        prog="blueprint.py",
        description=blueprint.__doc__.split("\n\n")[0],
        # The epilog lists the commands in groups of its own, line by line.
        formatter_class=argparse.RawDescriptionHelpFormatter,
    )
    parser.add_argument(
        "--repo",
        metavar="OWNER/NAME",
        help="the repository; by default the repository of this folder",
    )
    parser.add_argument(
        "--config",
        type=Path,
        default=CONFIG,
        help="the settings, by default %(default)s",
    )
    commands = parser.add_subparsers(
        dest="command",
        required=True,
        metavar="COMMAND",
        help="one of the commands below; COMMAND --help shows its own help",
    )
    for add in (
        add_settings_parsers,
        add_changelog_parsers,
        add_release_parsers,
        add_same_files_parser,
        add_update_parsers,
        add_coach_parsers,
        add_ownership_parser,
        add_bot_health_parsers,
        add_diagrams_parsers,
        add_screenshots_parsers,
        add_fix_parsers,
        add_renovate_fix_parsers,
        add_mutation_parsers,
        add_pages_parsers,
        add_advisories_parsers,
        add_best_practices_parser,
        add_locks_parsers,
        add_npm_overrides_parser,
    ):
        add(commands)
    parser.epilog = command_groups(commands)
    return parser


# The commands that a person runs; every other one is a step of a bot or a workflow,
# which a person seldom needs.
PERSON_COMMANDS = (
    "create",
    "doctor",
    "adopt",
    "checklist",
    "settings",
    "app",
    "answer",
    "workflows",
    "fragments",
    "fix",
    "locks",
    "advisories",
    "pages",
    "binaries",
    "decisions",
    "translations",
    "migrate",
)
HELP_COLUMN = 24
HELP_WIDTH = 79


def command_groups(
    commands: argparse._SubParsersAction[argparse.ArgumentParser],
) -> str:
    """The commands of a person and the steps of the bots, as two groups of the help.
    argparse lists the commands of one subparser in one flat block, so the help shows
    them here instead, and the block keeps only the line of COMMAND."""
    helps = {str(action.dest): str(action.help) for action in commands._choices_actions}
    commands._choices_actions.clear()
    bots = [name for name in helps if name not in PERSON_COMMANDS]
    groups = [
        ("commands for a person", PERSON_COMMANDS),
        ("steps of the bots and the workflows", bots),
    ]
    return "\n\n".join(
        f"{title}:\n" + "\n".join(command_line(name, helps[name]) for name in names)
        for title, names in groups
    )


def command_line(name: str, help_text: str) -> str:
    """One command of the help, its words beside it in the column where argparse sets
    them; a test keeps every name short enough for it."""
    first, *rest = textwrap.wrap(help_text, HELP_WIDTH - HELP_COLUMN)
    indent = " " * HELP_COLUMN
    return "\n".join(
        [f"  {name:<{HELP_COLUMN - 2}}{first}", *(indent + line for line in rest)]
    )


def files_command(arguments: argparse.Namespace, root: Path) -> int | None:
    """A command that checks the files of the repository, as steps of scripts/check.sh
    run them, and fixes them with --fix where it has one: its exit code, or None for
    another command. A file that can't be read, or git that fails, is its error."""
    commands: dict[str, Callable[[], int]] = {
        "binaries": lambda: binaries_command(root),
        "decisions": lambda: decisions_command(arguments, root),
        "dependency-review": lambda: dependency_review_command(root, arguments.output),
        "migrate": lambda: migrate_command(arguments, root),
        "npm-overrides": lambda: npm_overrides_command(arguments, root),
        "pages": lambda: pages_command(arguments, root),
        "translations": lambda: translations_command(arguments, root),
        "website": lambda: website_command(arguments, root),
    }
    # Without --verify, best-practices compares the entry on bestpractices.dev.
    if arguments.command == "best-practices" and (arguments.verify or arguments.fix):
        commands["best-practices"] = lambda: best_practices_verify_command(
            arguments, root
        )
    run = commands.get(arguments.command)
    if run is None:
        return None
    try:
        return run()
    except (OSError, UnicodeDecodeError, subprocess.CalledProcessError) as error:
        print(f"blueprint.py: {error}", file=sys.stderr)
        return 2


def standalone_command(
    arguments: argparse.Namespace, root: Path, api: Api | None
) -> int | None:
    """A command that needs neither the settings nor the repository of the folder:
    its exit code, or None for one that does."""
    if arguments.command == "coverage":
        # A report that isn't there, isn't XML or isn't text of UTF-8.
        try:
            return coverage_command(arguments)
        except (OSError, ElementTree.ParseError, ValueError) as error:
            print(f"blueprint.py: {error}", file=sys.stderr)
            return 2
    local = {
        "annotate": annotate_command,
        "answer": answer_command,
        "app": app_command,
        "ownership": ownership_command,
    }
    if arguments.command in local:
        return local[arguments.command](arguments, root)
    if arguments.command == "doctor":
        # Git and gh only answer, and the settings play no part in it.
        try:
            return 0 if doctor(root, repo=arguments.repo) else 1
        except CreateError as error:
            print(f"blueprint.py: {error}", file=sys.stderr)
            return 2
    if arguments.command == "adopt":
        # Git and gh only answer; it writes files of the folder, not of GitHub.
        try:
            done = adopt(
                root,
                repo=arguments.repo,
                version=arguments.version,
                dry_run=arguments.dry_run,
            )
        except (AdoptError, CreateError, OSError) as error:
            print(f"blueprint.py: {error}", file=sys.stderr)
            return 2
        return 0 if done else 1
    if arguments.command == "coach" and arguments.action in (
        "explain",
        "verify",
        "final-steps",
    ):
        try:
            return explain_command(arguments, root)
        except (OSError, CatalogError) as error:
            print(f"blueprint.py: {error}", file=sys.stderr)
            return 2
    if (
        arguments.command == "coach"
        and arguments.action in ("report", "look")
        and not (
            re.fullmatch(r"[0-9a-f]{40}", arguments.sha)
            and re.fullmatch(r"[0-9]*", arguments.pull)
        )
    ):
        print(
            "blueprint.py: a commit is 40 hex digits, a pull request a number",
            file=sys.stderr,
        )
        return 2
    if arguments.command == "diagrams":
        try:
            return diagrams_command(arguments, root)
        except (OSError, ValueError, subprocess.CalledProcessError) as error:
            print(f"blueprint.py: {error}", file=sys.stderr)
            return 2
    if arguments.command == "screenshots":
        try:
            return screenshots_command(arguments, root)
        except (OSError, ValueError, subprocess.CalledProcessError) as error:
            print(f"blueprint.py: {error}", file=sys.stderr)
            return 2
    if arguments.command == "fix" and arguments.action in (
        "run",
        "keep",
        "text",
        "version",
    ):
        try:
            return fix_command(arguments, root)
        # A file of the release bot that isn't JSON, or isn't UTF-8, is a ValueError.
        except (
            OSError,
            ValueError,
            CatalogError,
            subprocess.CalledProcessError,
        ) as error:
            print(f"blueprint.py: {error}", file=sys.stderr)
            return 2
    # The command names its pull request and comment as numbers, which argparse checks.
    if (
        arguments.command == "fix"
        and arguments.action != "command"
        and not (
            re.fullmatch(r"[0-9a-f]{40}", arguments.sha)
            and re.fullmatch(r"[0-9]*", getattr(arguments, "pull", ""))
        )
    ):
        print(
            "blueprint.py: a commit is 40 hex digits, a pull request a number",
            file=sys.stderr,
        )
        return 2
    if arguments.command == "mutation":
        try:
            return mutation_command(arguments, root, api)
        except (OSError, ValueError, GitHubError) as error:
            print(f"blueprint.py: {error}", file=sys.stderr)
            return 2
    if arguments.command == "site-check":
        try:
            return site_check_command(arguments, root)
        except OSError as error:
            print(f"blueprint.py: {error}", file=sys.stderr)
            return 2
    if arguments.command == "advisories" and (
        sum((arguments.fix, arguments.dependabot, arguments.ending)) > 1
        or (arguments.dry_run and not (arguments.dependabot or arguments.ending))
    ):
        print(
            "blueprint.py: --fix, --dependabot and --ending go one at a time, and "
            "--dry-run with --dependabot or --ending: --fix writes the rules of "
            "Renovate, --dependabot closes Dependabot alerts, --ending keeps the issue "
            "of the acceptances that end soon",
            file=sys.stderr,
        )
        return 2
    if arguments.command == "advisories" and not (
        arguments.dependabot or arguments.ending
    ):
        try:
            return advisories_command(arguments, root)
        except (OSError, UnicodeDecodeError, subprocess.CalledProcessError) as error:
            print(f"blueprint.py: {error}", file=sys.stderr)
            return 2
    if arguments.command == "locks":
        try:
            return locks_command(arguments, root)
        except (OSError, UnicodeDecodeError, subprocess.CalledProcessError) as error:
            print(f"blueprint.py: {error}", file=sys.stderr)
            return 2
    code = files_command(arguments, root)
    if code is not None:
        return code
    if arguments.command in (
        "changelog",
        "beta",
        "fragments",
        "vex",
        "notices",
    ):
        try:
            return changelog_command(arguments)
        except FragmentError as error:
            for problem in error.problems:
                print(f"blueprint.py: {problem}", file=sys.stderr)
            return 1
        except (OSError, ValueError) as error:
            print(f"blueprint.py: {error}", file=sys.stderr)
            return 2
    return None


def waits_out_an_outage(arguments: argparse.Namespace) -> bool:
    """Whether the command is a bot that ends with a notice, not a failure, when GitHub
    keeps failing, or when a run of the schedule has used up its rate limit: its next
    event or run does what it couldn't (decisions 0136 and 1471). A
    check, such as that of the signatures, still fails, as it must not pass unseen.
    So does the fix bot after the checks, but not its command on a comment, whose
    failure tells the person who asked (decision 0155)."""
    return (
        arguments.command in ("bot-health", "next-branch", "renovate-fix")
        or (arguments.command == "coach" and arguments.action == "report")
        or (arguments.command == "fix" and arguments.action != "command")
    )


# The commands of a repository that take its arguments and the root alone, by name: a
# table, so that main() stays small enough for the copies of mutmut (#219).
REPOSITORY_COMMANDS: dict[str, Callable[[Api, str, argparse.Namespace, Path], int]] = {
    "auto-merge": auto_merge_command,
    "best-practices": best_practices_command,
    "bot-health": bot_health_command,
    "fix": fix_bot_command,
    "release": release_command,
    "same-files": same_files_command,
    "renovate-fix": renovate_fix_command,
}


def main(
    argv: Sequence[str] | None = None, api: Api | None = None, root: Path = Path()
) -> int:
    utf8_output()
    arguments = parser().parse_args(argv)
    code = standalone_command(arguments, root, api)
    if code is not None:
        return code
    api = api or Api()
    try:
        if arguments.command == "create":
            return create_command(api, arguments, root)
        if arguments.command == "settings" and arguments.action == "actions":
            return actions_command(api, root, arguments.config)
        repo = arguments.repo or current_repo(api)
        if arguments.command == "coach" and arguments.action == "signatures":
            return signatures_command(api, repo, arguments)
        if arguments.command == "coach" and arguments.action == "look":
            return look_command(api, repo, arguments, root)
        if arguments.command == "coach":
            number = int(arguments.pull) if arguments.pull else None
            catalog = Catalog.load(root)
            coverage = (
                read_coverage(arguments.coverage, arguments.coverage_base)
                if arguments.coverage
                else None
            )
            client = api

            def parts(pull: Json) -> list[Part]:
                reports = catalog.reports.values()
                return pr_parts(client, repo, pull, root, coverage, reports)

            sys.stdout.write(
                coach_report(api, repo, arguments.sha, number, catalog, about=parts)
            )
            return 0
        if arguments.command == "update-commit":
            done = update_pull_request(
                api,
                repo,
                root,
                app=arguments.app,
                automerge=arguments.automerge != "off",
                run_id=arguments.run_id,
                source=arguments.source,
                rendered=arguments.rendered,
            )
            print(done)
            # The summary of the job says what the update did, and which pins it kept.
            to_summary(done)
            return 0
        if arguments.command in REPOSITORY_COMMANDS:
            return REPOSITORY_COMMANDS[arguments.command](api, repo, arguments, root)
        if arguments.command == "next-branch":
            job = job_from(os.environ)
            # The token of the release app may not read runs, which a private
            # repository refuses: the token of the job reads the run and its jobs,
            # and the app's the annotations, which the job's may not read.
            reader = job.api if job else api
            if arguments.after and failed_unstarted(
                reader, repo, arguments.after, arguments.attempt, checks=api
            ):
                # The failure of a check that GitHub never started says nothing about
                # the pull request: the line stays as it is until the next event.
                print(couldnt_start(f"the run {arguments.after}"), file=sys.stderr)
                print(
                    f"GitHub couldn't start the run {arguments.after}, so the line "
                    "stays as it is.\n"
                )
                return 0
            outcome = next_branch(api, repo, job, root)
            for warning in (*outcome.warnings, *outcome.notices):
                print(warning, file=sys.stderr)
            print(outcome.summary, end="")
            return 1 if outcome.warnings and not arguments.warnings_only else 0
        if arguments.command == "stale-runs":
            stale = cancel_stale_runs(
                api,
                repo,
                root,
                own_run=os.environ.get("GITHUB_RUN_ID", ""),
                dry_run=arguments.dry_run,
            )
            for warning in stale.warnings:
                print(warning, file=sys.stderr)
            print(stale.summary, end="")
            return 0
        if arguments.command == "advisories" and arguments.ending:
            return ending_command(api, repo, arguments, root)
        if arguments.command == "advisories":
            return dependabot_command(api, repo, arguments, root)
        if arguments.command == "commit-overrides":
            print(write_overrides(api, repo), end="")
            return 0
        if arguments.command == "unreleased-fixes":
            closing = close_unreleased(api, repo, root, dry_run=arguments.dry_run)
            for warning in closing.warnings:
                print(warning, file=sys.stderr)
            print("\n".join(closing.summary))
            return 1 if closing.warnings else 0
        if arguments.command == "workflows":
            print(register_workflows(api, repo))
            return 0
        settings = Settings.load(root / arguments.config, root)
        if arguments.command == "checklist":
            return checklist_command(api, repo, settings, root)
        if arguments.action == "widen":
            return widen_command(api, repo, settings, arguments.config)
        return settings_command(api, repo, settings, arguments.action, arguments.config)
    except (
        GitHubError,
        OSError,
        tomllib.TOMLDecodeError,
        ConfigError,
        Outdated,
        CatalogError,
        CreateError,
    ) as error:
        if (
            isinstance(error, GitHubError)
            and catches_up(error)
            and waits_out_an_outage(arguments)
        ):
            print(unreachable(error), file=sys.stderr)
            sit_out()
            return 0
        print(f"blueprint.py: {error}", file=sys.stderr)
        return 2
