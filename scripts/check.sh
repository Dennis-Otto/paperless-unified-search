#!/usr/bin/env bash
# The checks of Paperless Unified Search, the same ones its CI runs. Run them before every
# push:  bash scripts/check.sh
# The tools come from:  composer install
#
# The blueprint keeps this file current: https://github.com/Dennis-Otto/repo-blueprint
# Checks of this project alone belong in scripts/check-project.sh, which runs last.
set -euo pipefail
cd "$(dirname "${BASH_SOURCE[0]}")/.."

step() {
  current="$1"
  printf '\n== %s\n' "$1"
}

# When a step fails, the PR coach says what it found and how to fix it, from
# .github/checks.toml: here, and in the CI also in the summary of the check, as its
# annotation and on the pull request. It needs a Python 3.12 or newer, if there is one.
coach() {
  local status=$? script=.github/blueprint.py python
  [[ -f "$script" ]] || script=blueprint.py
  if ((status != 0)) && [[ -n "${current:-}" && -f "$script" ]]; then
    for python in python3 python py; do
      if "$python" "$script" coach explain --step "$current" 2>/dev/null; then
        break
      fi
    done
  fi
}
trap coach EXIT

# The files of git, tracked or new, each once: during a merge, git lists a file with
# a conflict once for each side otherwise.
files() {
  git ls-files -z --cached --others --exclude-standard --deduplicate "$@"
}

# What a tool finds, in the CI also as annotations at its lines, which the files of a
# pull request show and the PR coach lists: blueprint.py annotate passes on what the
# tool writes and adds one for each finding, or reads the report of JUnit of the tests.
# The Python and blueprint.py of the step Pages in one column, which the CI never skips;
# without them, what the tool writes passes on as it is.
annotate() {
  if [[ -n "${python:-}" && -f "${tool:-}" ]]; then
    "$python" "$tool" annotate "$@"
  elif (($# == 1)); then
    cat
  fi
}

step "Tools"
# What the checks of this kind can't do without, before the first of them: otherwise
# they would stop at the first step that needs a missing tool, with the explanation of a
# problem of the code. Every other tool that is missing, such as ShellCheck, only leaves
# its step to the CI.
missing=()
for program in php composer; do
  command -v "$program" >/dev/null 2>&1 || missing+=("$program")
done
if ((${#missing[@]} > 0)); then
  printf -v names '%s, ' "${missing[@]}"
  echo "Not installed here: ${names%, }."
  # The PHP of config.platform.php in composer.json, the oldest that every tool takes.
  oldest="$(grep -oE '"php": *"[0-9.]+"' composer.json | grep -oE '[0-9.]+' | tail -n 1 || true)"
  echo "Install PHP${oldest:+ $oldest or newer} and Composer, https://getcomposer.org, or run the checks in"
  echo "the dev container of .devcontainer/, which has both, as CONTRIBUTING.md#checks shows."
  exit 1
fi
if [[ ! -f vendor/autoload.php ]]; then
  echo "The packages of composer.lock are not installed here, Psalm and PHPUnit among them:"
  echo "  composer install"
  exit 1
fi
echo "PHP $(php -r 'echo PHP_VERSION;'), Composer and the packages of composer.lock are here."

step "Text files"
# --deduplicate is new in Git 2.31; an older git would list no files, and every step
# would pass without checking anything. The coach has nothing to add to that.
if ! git ls-files --deduplicate >/dev/null 2>&1; then
  echo "scripts/check.sh needs Git 2.31 or newer." >&2
  current=""
  exit 1
fi
problems=0
# A problem of a file: in the log, and in the CI also as an annotation at the first
# line that matches the pattern, or at the end of the file, which the files of a pull
# request show at their place.
problem() {
  local line name shown
  # The name on one line of the log, where no name can start a command of the runner:
  # its line breaks as \r and \n, and ./ before a name that starts with a blank, a
  # colon or another sign.
  shown="${1//$'\r'/\\r}"
  shown="${shown//$'\n'/\\n}"
  if [[ "$shown" != [[:alnum:]._-]* ]]; then
    shown="./$shown"
  fi
  printf '%s: %s\n' "$shown" "$2"
  problems=$((problems + 1))
  if [[ "${GITHUB_ACTIONS:-}" == true ]]; then
    if [[ -n "${3:-}" ]]; then
      line="$(grep -nU -m 1 -E -- "$3" "$1")"
      line="${line%%:*}"
    else
      line="$(($(wc -l <"$1") + 1))"
    fi
    # The name as a property of a command of the runner, which no name can end.
    name="${1//%/%25}"
    name="${name//$'\r'/%0D}"
    name="${name//$'\n'/%0A}"
    name="${name//:/%3A}"
    name="${name//,/%2C}"
    echo "::error file=$name,line=$line,title=Text files::$2"
  fi
}
# The files of git other than the licenses, and of those the text files: the ones
# with a character other than a line break and without the NUL of a binary file, as
# grep -I sees them, so neither deleted, empty nor binary ones.
names=()
while IFS= read -r -d '' file; do
  case "$file" in
    LICENSE | LICENSES/*) ;;
    *) names+=("$file") ;;
  esac
done < <(files)
text=()
if ((${#names[@]} > 0)); then
  mapfile -d '' text < <(printf '%s\0' "${names[@]}" | xargs -0 grep -Ils --null . --)
fi
# The text files that a command lists, each with a NUL at its end, as the keys of the
# array named first: one command for all the files, or a few for a long list, rather
# than a few for each file, which took half a minute on Windows.
listed_by() {
  local -n found="$1"
  local file
  shift
  while IFS= read -r -d '' file; do
    found["$file"]=1
  done < <(printf '%s\0' "${text[@]}" | xargs -0 "$@" --)
}
declare -A crlf=() blanks=() unended=() markers=()
# A line that git writes around a conflict that a merge leaves to a person: alone,
# with the CR of a CRLF line ending, or before a blank and the name of a side.
marker=$'^(<{7}|>{7})( |\r|$)'
if ((${#text[@]} > 0)); then
  # -U reads the bytes as they are: the grep of Git for Windows drops the CR at the
  # end of a line otherwise, and found no CRLF line endings there.
  listed_by crlf grep -lU --null $'\r'
  listed_by blanks grep -lUE --null '[[:blank:]]$'
  listed_by markers grep -lUE --null "$marker"
  # The files whose last byte is no line break. Perl, which comes with Git for
  # Windows, macOS and Linux, reads the last byte of every file; tail, without it,
  # that of one file at a time.
  if command -v perl >/dev/null 2>&1; then
    # shellcheck disable=SC2016 # The variables are those of the program of Perl.
    listed_by unended perl -e 'for my $name (@ARGV) {
      my $last = "\n";
      open(my $file, "<:raw", $name) or next;
      seek($file, -1, 2) and read($file, $last, 1);
      print "$name\0" if $last ne "\n";
    }'
  else
    for file in "${text[@]}"; do
      if [[ -n "$(tail -c 1 "$file")" ]]; then
        unended["$file"]=1
      fi
    done
  fi
fi
for file in "${text[@]}"; do
  if [[ -n "${crlf[$file]:-}" ]]; then
    problem "$file" "has CRLF line endings" $'\r'
  fi
  if [[ -n "${blanks[$file]:-}" ]]; then
    problem "$file" "has trailing whitespace" '[[:blank:]]$'
  fi
  if [[ -n "${unended[$file]:-}" ]]; then
    problem "$file" "lacks the line break at its end"
  fi
  if [[ -n "${markers[$file]:-}" ]]; then
    problem "$file" "has conflict markers" "$marker"
  fi
done
if ((problems > 0)); then
  echo "Fix the $problems problem(s) above; .editorconfig sets up most editors for it."
  if ((${#markers[@]} > 0)); then
    echo "A conflict needs a person: keep the lines that belong, and delete the markers."
  fi
  exit 1
fi
echo "Every text file is clean."

step "Diagrams"
# Pictures drawn from the sources in docs/diagrams/, which the GitHub app shows too;
# scripts/diagrams.sh draws them, with Docker.
bash scripts/diagrams.sh --check

step "Pages in one column"
# The READMEs, CONTRIBUTING.md and the pages of docs/ without columns side by side,
# which the GitHub app and phones squeeze: no <table> that sets a picture beside text,
# no cell with a width. Each finding says how to fix it; pages --fix fixes what it can.
tool=.github/blueprint.py
[[ -f "$tool" ]] || tool=blueprint.py
# A Python 3.12 or newer with its standard library, which every later step takes:
# python3-minimal of Debian, the only Python of the dev container of PHP until its
# setup.sh has run, passes the version but lacks shutil and tomllib (issue 1109).
python=""
for candidate in python3 python py; do
  if "$candidate" -c 'import shutil, sys, tomllib; sys.exit(sys.version_info < (3, 12))' >/dev/null 2>&1; then
    python="$candidate"
    break
  fi
done
if [[ -n "$python" ]]; then
  "$python" "$tool" pages
elif [[ -n "${CI:-}" ]]; then
  echo "Checking the pages needs Python 3.12 or newer with its standard library, which this runner lacks."
  exit 1
else
  echo "Python 3.12 or newer with its standard library is not installed here; the CI checks the pages."
fi

step "Markdown"
# The rules of markdownlint in .markdownlint.jsonc, with the version and the files of
# the check lint, which lints the Markdown in the CI; with Node or Docker, and the
# network only until the tool is there. bash scripts/markdownlint.sh --fix fixes what
# it can.
bash scripts/markdownlint.sh

step "Files of the project"
# What a release of the blueprint moves in a file that an update leaves as it is, such
# as the group of a label in .github/labels.toml, or a page that names a file that a
# release removed. migrate --fix moves it, and the fix bot commits that onto the pull
# request of the update; any other line that names a removed file is a warning. The
# Python and blueprint.py of the step Pages in one column.
if [[ -n "$python" ]]; then
  "$python" "$tool" migrate
elif [[ -n "${CI:-}" ]]; then
  echo "Checking the files of the project needs Python 3.12 or newer with its standard library, which this runner lacks."
  exit 1
else
  echo "Python 3.12 or newer with its standard library is not installed here; the CI checks the files of the project."
fi

step "Binary files"
# No program, library, compiled code or archive in Git, whatever the name of its file,
# and no other binary file that nobody can review, as the OSPS Baseline of OpenSSF asks:
# a release builds what it ships from the sources. Pictures, videos, sounds, fonts,
# documents and the inputs of the fuzz tests in fuzz/ pass. The Python and blueprint.py
# of the step Pages in one column.
if [[ -n "$python" ]]; then
  "$python" "$tool" binaries
elif [[ -n "${CI:-}" ]]; then
  echo "Checking the binary files needs Python 3.12 or newer with its standard library, which this runner lacks."
  exit 1
else
  echo "Python 3.12 or newer with its standard library is not installed here; the CI checks the binary files."
fi

step "Changelog fragments"
# Every fragment of changelog.d/ as the release takes it in, those that wait on main
# for the next release too: rules that get stricter, in blueprint.py or in an update
# of the blueprint, meet them here, before the release does. The check of the title
# checks only the fragments of a pull request, with the code of main. Each problem
# names its fragment and the fix. The Python and blueprint.py of the step before.
if [[ -n "$python" ]]; then
  "$python" "$tool" fragments
elif [[ -n "${CI:-}" ]]; then
  echo "Checking the fragments needs Python 3.12 or newer with its standard library, which this runner lacks."
  exit 1
else
  echo "Python 3.12 or newer with its standard library is not installed here; the CI checks the fragments."
fi

step "Records of decisions"
# Each record of docs/decisions/ with a number of its own, a new one that of its pull
# request or of an issue that it fixes, which the CI of the pull request checks, and
# at most one row for each in its index, in order. Pull requests leave the index to
# the release, so two that each add a record merge without a conflict of git, and a
# clash of numbers fails here once main is merged. decisions --fix fixes the index;
# the fix bot commits that. The Python and blueprint.py of the step Pages in one
# column.
if [[ -n "$python" ]]; then
  "$python" "$tool" decisions
elif [[ -n "${CI:-}" ]]; then
  echo "Checking the records of decisions needs Python 3.12 or newer with its standard library, which this runner lacks."
  exit 1
else
  echo "Python 3.12 or newer with its standard library is not installed here; the CI checks the records of decisions."
fi

step "Accepted advisories"
# The versions that an osv-scanner.toml accepts with every advisory, such as one that
# another package pins exactly, need a rule of Renovate in
# .github/renovate-accepted.json5, or Renovate tries a fix in every run that the lock
# file can't take. The step checks that the rules are those of the files, and that
# OSV-Scanner can read each file, which it ignores whole for an unknown key; advisories
# --fix writes the rules. The Python and blueprint.py of the step before.
if [[ -n "$python" ]]; then
  "$python" "$tool" advisories
elif [[ -n "${CI:-}" ]]; then
  echo "Checking the accepted advisories needs Python 3.12 or newer with its standard library, which this runner lacks."
  exit 1
else
  echo "Python 3.12 or newer with its standard library is not installed here; the CI checks the accepted advisories."
fi

step "Answers for bestpractices.dev"
# The answers of OpenSSF Best Practices that only this repository can give are in
# .github/bestpractices.project.toml, which the weekly run of Links compares with the
# public entry and forces onto it with the links of its issue. The step checks the file
# without the network: criteria that bestpractices.dev knows, a status only where
# .bestpractices.json gives none, the files and headings of its links, a length that
# fits into one link, and no copy of the words of .bestpractices.json, which
# best-practices --verify --fix removes. A missing file passes. The Python and
# blueprint.py of the step before.
if [[ -n "$python" ]]; then
  "$python" "$tool" best-practices --verify
elif [[ -n "${CI:-}" ]]; then
  echo "Checking the answers for bestpractices.dev needs Python 3.12 or newer with its standard library, which this runner lacks."
  exit 1
else
  echo "Python 3.12 or newer with its standard library is not installed here; the CI checks the answers for bestpractices.dev."
fi

step "Lock files"
# Renovate compiles each lock file of pip-compile, such as requirements-dev.txt, again
# with the command in its header, and skips one whose command it can't read, in every
# run and with no more than a warning in its log: the file gets no update, not even
# one that fixes a vulnerability. The step reads each header as Renovate does; locks
# --fix puts the = between an option and its value. The Python and blueprint.py of the
# step before.
if [[ -n "$python" ]]; then
  "$python" "$tool" locks
elif [[ -n "${CI:-}" ]]; then
  echo "Checking the lock files needs Python 3.12 or newer with its standard library, which this runner lacks."
  exit 1
else
  echo "Python 3.12 or newer with its standard library is not installed here; the CI checks the lock files."
fi

step "Lock files match their sources"
# pip installs a lock file as it is, so a change of its source, such as
# requirements-dev.in, reaches no install until the file is compiled again. The step
# compiles each lock file again with the command in its header, for its Python and on
# the versions that it pins, so that a new release upstream changes nothing, and
# compares the pins; locks --compile --fix keeps the result. It needs uv, without which
# it says so and passes: the CI has it. The Python and blueprint.py of the step before.
if [[ -n "$python" ]]; then
  "$python" "$tool" locks --compile
elif [[ -n "${CI:-}" ]]; then
  echo "Comparing the lock files needs Python 3.12 or newer with its standard library, which this runner lacks."
  exit 1
else
  echo "Python 3.12 or newer with its standard library is not installed here; the CI compares the lock files."
fi

step "Explanations of the checks"
# Every required check of .github/repository.toml and .github/repository.project.toml
# and every step of this file has its explanation in .github/checks.toml or
# .github/checks.project.toml, which the PR coach shows when it fails, with the
# commands that fix what it finds or the reason why none can. The Python and
# blueprint.py of the step Pages in one column.
if [[ -n "$python" ]]; then
  "$python" "$tool" coach verify
elif [[ -n "${CI:-}" ]]; then
  echo "Checking the explanations needs Python 3.12 or newer with its standard library, which this runner lacks."
  exit 1
else
  echo "Python 3.12 or newer with its standard library is not installed here; the CI checks the explanations."
fi

step "Translations"
# Every language has the texts of its source and no other, each with its words and
# the placeholders of the source, such as {name}, %s or $NAME$:
# the catalogs of l10n/ against each other, with as many forms of a plural as their
# pluralForm names, and each l10n/<language>.js with the texts of its .json.
# translations --fix brings the order, the stale texts and the copies in step; a text
# that a language lacks needs a person. The Python and blueprint.py of the step Pages
# in one column.
if [[ -n "$python" ]]; then
  "$python" "$tool" translations
elif [[ -n "${CI:-}" ]]; then
  echo "Checking the translations needs Python 3.12 or newer with its standard library, which this runner lacks."
  exit 1
else
  echo "Python 3.12 or newer with its standard library is not installed here; the CI checks the translations."
fi

step "Version"
# The release bot writes the version of each release into these files.
release="$(grep -oE '"\.": *"[^"]+"' .release-please-manifest.json | grep -oE '[0-9][^"]*')"
version_in() {
  local found
  found="$(grep -oE -m 1 "$2" "$1" | grep -oE '[0-9]+\.[0-9]+\.[0-9]+[^"<]*' | head -n 1 || true)"
  if [[ "$found" != "$release" ]]; then
    echo "$1 has version ${found:-none}; the manifest of the release bot has $release."
    exit 1
  fi
}
version_in version.txt '^[0-9][^[:space:]]*'
version_in appinfo/info.xml '<version>[^<]+</version>'
echo "Every file has version $release."

step "Git hooks"
# Git runs a hook only when its file is executable, which git records as the mode
# 100755. A file added on Windows, which has no such mode, gets 100644, and git on
# Linux and macOS, in the dev container and in Codespaces then skips the hook.
mapfile -t hooks < <(git ls-files --stage -- .githooks | grep -v '^100755 ' | cut -f 2-)
if ((${#hooks[@]} > 0)); then
  printf '%s: is not executable, so git skips it\n' "${hooks[@]}"
  echo "Make it executable and commit that: git update-index --chmod=+x ${hooks[*]}"
  exit 1
fi
echo "Every hook in .githooks/ is executable."

step "Shell scripts"
mapfile -d '' scripts < <(files '*.sh')
# ShellCheck, which the CI never skips: a runner without it fails here, as one whose
# image no longer has it. The runners of Linux have it; pip installs it from the
# package shellcheck-py.
if ! command -v shellcheck >/dev/null 2>&1; then
  if [[ -n "${CI:-}" ]]; then
    echo "Checking the shell scripts needs ShellCheck, which this runner lacks."
    exit 1
  fi
  echo "shellcheck is not installed here; the CI runs it."
elif ((${#scripts[@]} > 0)); then
  # In the CI one line for each finding, in the format of gcc, as its annotation.
  if [[ "${GITHUB_ACTIONS:-}" == true ]]; then
    shellcheck --format=gcc "${scripts[@]}" 2>&1 | annotate shellcheck
  else
    shellcheck "${scripts[@]}"
  fi
  echo "shellcheck found nothing in ${#scripts[@]} script(s)."
fi

step "Composer"
composer validate --strict
# Again after a passing error of the network, such as a timeout of the advisories of
# Packagist, 5, 15, 30 and then 60 seconds later: pauses of nearly two minutes in all
# sit out an outage of the advisories that lasts a minute or two, which pauses of 15
# seconds didn't. The audit stays as strict: when Packagist stays out of reach even
# longer, the step fails, as the audit never ran. Composer ends with 100 only when it
# can't reach a repository: a vulnerable or abandoned package fails at once, as does
# any other error. In the CI, Composer writes an error of the network as an annotation of
# the check, which would stay even after the next try passes and then read as the cause
# of a later failure: the runner takes no command of a try that goes again.
audit_log="$(mktemp)"
for pause in 5 15 30 60 ""; do
  audit=0
  if [[ "${GITHUB_ACTIONS:-}" == true ]]; then
    composer audit >"$audit_log" 2>&1 || audit=$?
    if ((audit == 100)) && [[ -n "$pause" ]]; then
      token="composer-audit-$RANDOM$RANDOM$RANDOM"
      echo "::stop-commands::$token"
      cat "$audit_log"
      echo "::$token::"
    else
      cat "$audit_log"
    fi
  else
    composer audit || audit=$?
  fi
  if ((audit != 100)) || [[ -z "$pause" ]]; then
    break
  fi
  echo "Packagist didn't answer; composer audit tries again in $pause seconds."
  sleep "$pause"
done
rm -f "$audit_log"
if ((audit == 100)); then
  echo "Packagist stayed out of reach for about two minutes, and composer audit can't check the packages without its advisories; run the checks again once packagist.org answers." >&2
fi
if ((audit != 0)); then
  exit "$audit"
fi

step "App metadata"
xsd="$(mktemp)"
schema=https://apps.nextcloud.com/schema/apps/info.xsd
# Again after a passing error of the network or of the App Store. Only the CI can't do
# without it, because no other check of info.xml follows there.
if curl --fail --location --silent --show-error --retry 3 --retry-all-errors \
  --connect-timeout 10 --max-time 30 --output "$xsd" "$schema"; then
  # This is PHP code, not a shell expression.
  # shellcheck disable=SC2016
  php -r '$info = new DOMDocument(); $info->load("appinfo/info.xml"); exit($info->schemaValidate($argv[1]) ? 0 : 1);' "$xsd"
  echo "appinfo/info.xml follows the schema of the App Store."
elif [[ -n "${CI:-}" ]]; then
  rm -f "$xsd"
  echo "The schema of the App Store is out of reach, and the CI checks appinfo/info.xml against it; run the checks again once apps.nextcloud.com answers."
  exit 1
else
  echo "The schema of the App Store is out of reach here; the CI checks it."
fi
rm -f "$xsd"

step "PHP syntax"
mapfile -t folders < <(find appinfo lib templates tests -maxdepth 0 -type d 2>/dev/null)
# One PHP for each file, as many at once as there are processors; getconf counts them
# on Linux, on macOS and in Git Bash. Only the errors show, wherever PHP writes them.
find "${folders[@]}" -name '*.php' -print0 |
  xargs -0 -n 1 -P "$(getconf _NPROCESSORS_ONLN)" php --syntax-check |
  { grep -v '^No syntax errors detected in ' || true; }
echo "Every PHP file parses."

step "Oldest PHP"
# The app runs on the oldest PHP of appinfo/info.xml and on every newer one, its tools on
# the PHP of config.platform.php in composer.json, which may be newer: the code that the
# app ships has to parse on the oldest PHP, and the packages that it ships have to
# install there. The CI sets up that PHP beside the one of the tools, as php8.2 or the
# like. This is PHP code, not a shell expression.
# shellcheck disable=SC2016
oldest="$(php -r '$php = simplexml_load_file("appinfo/info.xml")->dependencies->php;
echo implode(".", array_slice(explode(".", (string) ($php["min-version"] ?? "")), 0, 2));')"
tools="$(php -r 'echo PHP_MAJOR_VERSION, ".", PHP_MINOR_VERSION;')"
if [[ -z "$oldest" || "$oldest" == "$tools" ]]; then
  echo "The tools run on PHP $tools, the oldest PHP of the app."
elif command -v "php$oldest" >/dev/null 2>&1; then
  mapfile -t shipped < <(find appinfo lib templates -maxdepth 0 -type d 2>/dev/null)
  find "${shipped[@]}" -name '*.php' -print0 |
    xargs -0 -n 1 -P "$(getconf _NPROCESSORS_ONLN)" "php$oldest" --syntax-check |
    { grep -v '^No syntax errors detected in ' || true; }
  "php$oldest" "$(command -v composer)" check-platform-reqs --lock --no-dev
  echo "The code of the app parses on PHP $oldest, and the packages that it ships install there."
elif [[ -n "${CI:-}" ]]; then
  echo "PHP $oldest, the oldest PHP of appinfo/info.xml, is missing: the CI needs it as php$oldest beside PHP $tools, the PHP of the tools." >&2
  exit 1
else
  echo "PHP $oldest, the oldest PHP of appinfo/info.xml, is not installed here as php$oldest; the CI checks the code on it."
fi

step "Coding standard"
# In the CI, each change of the diff is an annotation at its lines as well.
if [[ "${GITHUB_ACTIONS:-}" == true ]]; then
  vendor/bin/php-cs-fixer fix --dry-run --diff 2>&1 | annotate php-cs-fixer
else
  vendor/bin/php-cs-fixer fix --dry-run --diff
fi

step "Psalm"
# In the CI, Psalm writes each finding as an annotation at its line on its own. The
# canary of the taint analysis runs on another processor meanwhile; its step reads
# what it found, never the report of a run before.
# Psalm refuses a PHP older than the one that it names, such as the 8.3.6 of Ubuntu 24.04,
# whatever composer.json says: such a machine leaves its three steps to the CI.
psalm_waits=""
if [[ -z "${CI:-}" ]]; then
  psalm_waits="$(vendor/bin/psalm --version 2>&1 | grep -o 'Psalm requires a PHP version .*' || true)"
fi
if [[ -n "$psalm_waits" ]]; then
  echo "$psalm_waits"
  echo "The CI runs Psalm, and so does the dev container of .devcontainer/."
else
  mkdir -p build
  rm -f build/psalm-canary.json
  vendor/bin/psalm --config=.github/psalm/canary.xml --taint-analysis --threads=1 --no-cache \
    --no-progress --monochrome --report=build/psalm-canary.json >build/psalm-canary.log 2>&1 &
  canary=$!
  if ! vendor/bin/psalm --threads=1 --no-cache; then
    # A check that stops here leaves no canary running behind it.
    kill "$canary" 2>/dev/null || true
    exit 1
  fi
fi

step "Psalm taint canary"
# The controller of .github/psalm/canary/ lets the input of a request reach each kind of
# sink: the analysis has to find every path that it expects, and no other, or it has
# gone blind and would pass the code of every app in silence.
if [[ -n "${psalm_waits:-}" ]]; then
  echo "Psalm doesn't run on this PHP; the CI looks at its canary."
else
  wait "$canary" || true
  if ! php .github/psalm/check-canary.php build/psalm-canary.json; then
    cat build/psalm-canary.log
    exit 1
  fi
fi

step "Psalm taint analysis"
# Untrusted input that reaches HTML, SQL, a shell, a file, a request to another server
# or a header unescaped: the parameters of a request to a controller, the term of a
# search and the answers of other servers, as .github/psalm/NextcloudTaintPlugin.php
# teaches Psalm. The CI shows each path in code scanning too, from the SARIF report.
# Psalm passes a taint analysis that writes a report in a workflow of GitHub, which
# it tells by GITHUB_WORKFLOW, whatever the analysis finds: without the variable, a
# path fails the step there as well.
if [[ -n "${psalm_waits:-}" ]]; then
  echo "Psalm doesn't run on this PHP; the CI follows the untrusted input."
else
  env -u GITHUB_WORKFLOW vendor/bin/psalm --taint-analysis --threads=1 --no-cache --report=build/psalm-taint.sarif
fi

step "Tests, with every line covered"
# pcov measures the coverage in the CI, Xdebug in the dev container.
if ! php -r 'exit(extension_loaded("pcov") || extension_loaded("xdebug") ? 0 : 1);'; then
  echo "The tests need pcov or Xdebug to measure their coverage: pecl install pcov" >&2
  exit 1
fi
# PHPUnit writes a report of JUnit too, of which in the CI each test that fails becomes
# an annotation at the line where it failed.
if ! XDEBUG_MODE=coverage vendor/bin/phpunit --log-junit build/phpunit.xml \
  --coverage-text --coverage-cobertura build/coverage.xml; then
  if [[ "${GITHUB_ACTIONS:-}" == true ]]; then
    annotate phpunit build/phpunit.xml
  fi
  exit 1
fi
# This is PHP code, not a shell expression.
# shellcheck disable=SC2016
php -r '$rate = (float) simplexml_load_file($argv[1])["line-rate"];
if ($rate < 1) {
    fwrite(STDERR, sprintf("%.2f %% of the lines are covered; every line needs a test.\n", 100 * $rate));
    exit(1);
}' build/coverage.xml
echo "Every line of lib/ is covered."

step "Package"
if command -v krankerl >/dev/null 2>&1; then
  krankerl package
  # This is PHP code, not a shell expression.
  # shellcheck disable=SC2016
  app_id="$(php -r 'echo simplexml_load_file("appinfo/info.xml")->id;')"
  # The project's own checks of what its package holds, if it has them.
  if [[ -f scripts/check-package.sh ]]; then
    bash scripts/check-package.sh "build/artifacts/$app_id.tar.gz" unsigned
  fi
  echo "The package build/artifacts/$app_id.tar.gz builds."
else
  echo "krankerl is not installed here; the CI builds the package."
fi

# The tests of the accessibility check of the website, which the blueprint alone keeps:
# .github/a11y/check.mjs in a real Chrome, with every line and branch of it covered. They
# need Node 24, as the check docs has it, for the limits of the coverage; check (python)
# sets it up.
if [[ -f .github/a11y/check.test.mjs ]]; then
  step "Accessibility check"
  node_major="$(node -p 'process.versions.node.split(".")[0]' 2>/dev/null || true)"
  if ((${node_major:-0} < 24)); then
    echo "Node 24 or newer is not installed here; the CI tests the accessibility check."
  else
    # A download that stalls ends after 30 seconds, not after the five minutes of npm's
    # own limit, and npm that gives up on it gets a second try (decision 1440).
    export NPM_CONFIG_FETCH_TIMEOUT=30000
    npm ci --prefix .github/a11y --ignore-scripts --no-audit --no-fund --loglevel=error ||
      npm ci --prefix .github/a11y --ignore-scripts --no-audit --no-fund --loglevel=error
    if node --input-type=module -e 'const { launch } = await import("./.github/a11y/check.mjs"); await (await launch()).close();' 2>/dev/null; then
      node --test --experimental-test-coverage \
        --test-coverage-include=.github/a11y/check.mjs \
        --test-coverage-lines=100 --test-coverage-branches=100 \
        .github/a11y/check.test.mjs
    elif [[ -n "${CI:-}" ]]; then
      echo "The tests of the accessibility check need a Chrome, which doesn't start on this runner."
      exit 1
    else
      echo "Chrome doesn't start here; the CI tests the accessibility check."
    fi
  fi
fi

step "Website"
# The website of the Docs workflow, built strictly as the check docs builds it, so
# that a link or an anchor that leads nowhere fails here already. Its tools are those
# of the preview in .venv-docs, which CONTRIBUTING.md sets up, or those of an activated
# virtual environment. A MkDocs from elsewhere on the PATH lacks the theme and the
# plugins of the website as a rule, so the step leaves it alone.
if [[ ! -f mkdocs.yml ]] || [[ ! -f docs/index.md && ! -f docs/README.md ]]; then
  echo "No website here: it needs mkdocs.yml and a home page, docs/index.md."
else
  candidates=(.venv-docs/bin/mkdocs .venv-docs/Scripts/mkdocs.exe)
  if [[ -n "${VIRTUAL_ENV:-}" ]]; then
    candidates+=("$VIRTUAL_ENV/bin/mkdocs" "$VIRTUAL_ENV/Scripts/mkdocs.exe")
  fi
  mkdocs=""
  for candidate in "${candidates[@]}"; do
    if [[ -x "$candidate" ]]; then
      mkdocs="$candidate"
      break
    fi
  done
  if [[ -z "$mkdocs" ]]; then
    echo "MkDocs is not installed here; the CI builds the website."
  else
    # Into a folder of its own, which goes in any case, and with the log only when
    # the build fails. Without the warning about MkDocs 2.0, as in the Docs workflow.
    (
      site="$(mktemp -d)"
      trap 'rm -rf "$site"' EXIT
      if ! log="$(NO_MKDOCS_2_WARNING=true "$mkdocs" build --strict --site-dir "$site" 2>&1)"; then
        printf '%s\n' "$log"
        echo "The website fails to build strictly with $mkdocs; the log above says why."
        echo "Tools that are out of date or incomplete install again as CONTRIBUTING.md shows."
        exit 1
      fi
      echo "The website builds strictly."
      # What the hooks of the website promise, as the check docs checks it after the
      # build, with the Python and blueprint.py of the step Pages in one column.
      if [[ -n "${python:-}" && -f "${tool:-}" ]] && ! "$python" "$tool" site-check "$site"; then
        echo "The website breaks what its hooks promise; the lines above name each file."
        exit 1
      fi
      # The checks of this project alone on its website, as the check docs runs them
      # after the build, here with the folder of this build.
      if [[ -f scripts/check-site.sh ]] && ! bash scripts/check-site.sh "$site"; then
        echo "The website fails the checks of this project in scripts/check-site.sh; the lines above say which."
        exit 1
      fi
    )
  fi
fi

if [[ -f scripts/check-project.sh ]]; then
  step "Checks of this project"
  bash scripts/check-project.sh
fi

printf '\nEvery check passed.\n'
