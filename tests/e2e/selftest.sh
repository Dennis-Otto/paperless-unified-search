#!/usr/bin/env bash

# SPDX-FileCopyrightText: 2026 Dennis Otto
# SPDX-License-Identifier: AGPL-3.0-or-later

# The tests of the scripts around the end-to-end tests, in a few seconds and without
# Docker; scripts/check-project.sh runs them.
#
# - scope.sh, which decides whether the required checks "nextcloud", "paperless (2)"
#   and "paperless (3)" run their tests at all: in throwaway Git repositories, with real
#   merge commits and pushes. A mistake there would let every pull request pass the
#   check without the tests, and the pull request that makes it would still run them,
#   as it changes tests/e2e/.
# - run-all.sh, with a fake docker and a fake run.sh: a version that passes, one that
#   fails and one that hangs, each in a group of its own, the table of the summary,
#   the versions that broke as an output of the step, one download of the browser, the
#   sizes of the search dialog of each version, and the exit status; and with a fake
#   upgrade.sh, the upgrade from the last release beside the tests of the versions that
#   E2E_UPGRADE names, one that passes, fails, hangs or is skipped; and the image of each
#   version that E2E_IMAGES names: the pin of nextcloud-images.txt, the floating tag, and
#   the floating tag with a notice for a version without a pin; and the free space of
#   the disk of Docker, with a warning or an error below E2E_LOW_SPACE_MB; and a version
#   that passes near its deadline, with a warning.
# - pin-images.sh, with a fake docker: the check names what is wrong with
#   nextcloud-images.txt, without Docker, and the fix adds the pin of a new max-version,
#   removes that of an old min-version and leaves every other pin alone; and, when Python
#   is installed, that the manager of Renovate in .github/renovate.json5 reads each pin.
# - canary.sh, with fakes of curl, gpg and Docker: it takes the newest beta or release
#   candidate of a major version above the newest release, or else the daily build of
#   master, builds and tests it only with a valid signature of the release key, and names it
#   for the issue.
# - package.sh, in a repository of its own: the files that Git tracks, without what a
#   .nextcloudignore leaves out, in its folder and below it, with the content of the
#   checkout and the version given.
# - upgrade.sh up to the start of Nextcloud, with fakes of curl, gh and Docker and a
#   release that openssl signs: the last release, its signature and provenance, a
#   certificate of another app, a release that its signature doesn't match, one without
#   its signature or provenance, and the notice without any release, before Docker; the
#   same through the API of GitHub with a token, and an error of the API; the cache of
#   gh of its own, and its containers removed also on a runner of GitHub.
# - assert_upgrade.py, with answers of its own, when Python is installed: the results
#   of a search, the settings of the page of the administration settings and the keys
#   of the configuration of the app, which upgrade.sh compares before and after.
# - the Harden-Runner of the workflows of the project itself, those that
#   .github/blueprint/owned.txt doesn't list: each pins the version of after-checks.yml,
#   and each job that may write or holds a secret blocks every host it doesn't need, with
#   the steps of the blueprint's jobs that block: the four below, the one that keeps the
#   pull request of the animation of the demo and the one that comments the visual check.
# - the four jobs that write the issues of the weekly runs, three of
#   .github/workflows/e2e.yml and the one of .github/workflows/demo.yml, with a fake gh:
#   each opens its issue for a run that fails or runs out of time, adds a further such
#   run to it and closes it once a run passes, and leaves it alone in a pull request,
#   by the if: of the job as GitHub evaluates it. The one about the supported Nextcloud
#   versions names the versions that broke.
# - mock_server.py, with requests of its own, when Python is installed: its journal
#   holds each request right after its answer, and run.sh reads that journal; and it
#   answers /api/ui_settings/ for the token of a view-only account and of a superuser
#   as Paperless does.
# - parity.py, which compares the mock with a real Paperless in the contract tests, when
#   Python is installed, with the mock on both sides, one of them changed: a field of
#   another type, a renamed one, other links, markup, status, headers and words each fail,
#   by the name of the point, and what a document merely lacks doesn't. The known
#   differences of Paperless-ngx 2 pass, and one that no longer holds fails. And its check of
#   the journal of the mock, which names each request that it doesn't compare.
# - the bulk edits of assert_contract.py, when Python is installed, against a server of
#   its own: an edit that Paperless-ngx 2 fails while its worker writes is sent again
#   after 1, 2, 4 and 8 s, and a refusal in JSON or another error fails at once.
# - assert_log.py, with records of the log of Nextcloud of its own, when Python is
#   installed: it fails on an error of the app, also one that Nextcloud logs for core
#   with a trace through lib/, on a deprecation, notice or warning of PHP in a file of
#   the app and on a warning of the app that no test provokes, and passes the rest; at the
#   end of run.sh it also fails on a log without what run.sh provokes, and after a step
#   that failed it prints the last errors.
# - assert_response.py on a search without results, when Python is installed: an answer of
#   another shape is none.
# - that no script here pipes a command into grep --quiet, which fails the pipe now
#   and then under set -o pipefail.
# - scripts/screenshots.sh --demo, with a fake docker: it records the animation of the
#   running demo of demo/seed.sh as jamie, with the password of demo/.env in the
#   environment of the browser, never on a command line, and leaves the demo and every
#   other picture alone; without the demo it says how to start it.
# - scripts/screenshot-media.sh, with a fake docker: it makes the video and the first
#   frame beside each animation and shrinks each PNG, in the image of
#   .github/screenshots/, with the same bytes in every run; it says so when that image
#   can't be built.
# - demo/seed.sh, with a fake docker that plays the containers of the demo: Paperless
#   Sync runs with occ, which waits until the archive is written, and only then the
#   archive is shared; it waits for a run of the background jobs that is working, gives
#   up after five minutes, and stops at a run with errors; it installs the release of
#   Paperless Sync through the API of GitHub with a token, else in the container. With
#   --check-access, it saves each case of the fixture of the settings of Paperless Sync,
#   compares what was stored with the fixture and what each user finds with seed.py, each
#   step with the accounts that it needs alone, and puts the single archive back.
#
#   bash tests/e2e/selftest.sh

set -euo pipefail

SCRIPT_DIR="$(cd -- "$(dirname -- "${BASH_SOURCE[0]}")" && pwd)"
WORK="$(mktemp -d)"
trap 'rm -rf "${WORK}"' EXIT
failures=0
checks=0

# Git of these tests alone, without the configuration of the machine, such as signed
# commits or hooks.
export GIT_CONFIG_GLOBAL=/dev/null GIT_CONFIG_NOSYSTEM=1
# Nor the repository that runs them: Git hands GIT_DIR to its hooks, such as the one
# before a push in a worktree, and an agent sets GIT_DIR and GIT_WORK_TREE for a worktree
# in a container. Every git below would follow them, so that git init rewrote the
# configuration of that repository and the commits of the tests landed on its branch.
# shellcheck disable=SC2046 # Git prints one name of a variable per line.
unset $(git rev-parse --local-env-vars)
export GIT_AUTHOR_NAME=E2E GIT_AUTHOR_EMAIL=e2e@example.com
export GIT_COMMITTER_NAME=E2E GIT_COMMITTER_EMAIL=e2e@example.com
# Not the variables of the run of GitHub Actions that may run these tests.
unset GITHUB_ACTIONS GITHUB_EVENT_NAME GITHUB_OUTPUT GITHUB_STEP_SUMMARY

expect() {
	local what="$1" expected="$2" actual="$3"
	checks=$((checks + 1))
	if [[ "${actual}" != "${expected}" ]]; then
		echo "FAIL: ${what}: expected ${expected}, got ${actual:-nothing}" >&2
		failures=$((failures + 1))
	fi
}

expect_in() {
	local what="$1" text="$2" file="$3"
	checks=$((checks + 1))
	if ! grep --fixed-strings --quiet -- "${text}" "${file}"; then
		echo "FAIL: ${what}: no line with \"${text}\" in:" >&2
		sed 's/^/  | /' "${file}" >&2
		failures=$((failures + 1))
	fi
}

## scope.sh

upstream="${WORK}/upstream"
clone="${WORK}/clone"
git init --quiet --initial-branch=main "${upstream}"
for file in lib/Search.php docs/roadmap.md docs/lib/notes.md tests/e2e/README.md README.md \
	composer.json .github/workflows/e2e.yml .github/workflows/lint.yml; do
	mkdir -p "${upstream}/$(dirname "${file}")"
	echo "first" >"${upstream}/${file}"
done
git -C "${upstream}" add --all
git -C "${upstream}" commit --quiet --message "The base branch"
git clone --quiet "${upstream}" "${clone}"
main="$(git -C "${clone}" rev-parse HEAD)"

# Runs scope.sh in the clone and prints what it decided: true, false or error.
scope() {
	: >"${WORK}/output"
	: >"${WORK}/summary"
	if ! (cd "${clone}" && EVENT="$1" BEFORE="${2-}" GITHUB_OUTPUT="${WORK}/output" \
		GITHUB_STEP_SUMMARY="${WORK}/summary" bash "${SCRIPT_DIR}/scope.sh" >"${WORK}/log" 2>&1); then
		echo error
		return
	fi
	sed -n 's/^run=//p' "${WORK}/output"
}

# A pull request that runs the given command on a branch of the base branch: the
# checkout of GitHub is the merge commit of the branch into the base branch.
pull_request() {
	git -C "${clone}" checkout --quiet -B change "${main}"
	(cd "${clone}" && eval "$1")
	git -C "${clone}" add --all
	git -C "${clone}" commit --quiet --message "The change"
	git -C "${clone}" checkout --quiet --detach "${main}"
	git -C "${clone}" merge --quiet --no-ff --no-edit change
	scope pull_request
}

expect "a pull request of the documentation only" false "$(pull_request 'echo second >docs/roadmap.md')"
expect_in "the notice of a skipped run" "::notice title=End-to-end tests skipped::" "${WORK}/log"
expect_in "the summary of a skipped run" "The check passes without running them." "${WORK}/summary"
expect "a pull request of the app" true "$(pull_request 'echo second >lib/Search.php')"
expect "a pull request of a new file of the app" true "$(pull_request 'mkdir -p templates && echo new >templates/settings.php')"
expect "a pull request of the end-to-end tests" true "$(pull_request 'echo second >tests/e2e/README.md')"
expect "a pull request of composer.json" true "$(pull_request 'echo second >composer.json')"
expect "a pull request of a new composer.lock" true "$(pull_request 'echo new >composer.lock')"
expect "a pull request of the files that the package leaves out" true "$(pull_request 'echo new >.nextcloudignore')"
expect "a pull request of the rules of krankerl" true "$(pull_request 'echo new >krankerl.toml')"
expect "a pull request of a .nextcloudignore in another folder" false "$(pull_request 'mkdir -p docs && echo new >docs/.nextcloudignore')"
expect "a pull request of the workflow of the tests" true "$(pull_request 'echo second >.github/workflows/e2e.yml')"
expect "a pull request of another workflow" false "$(pull_request 'echo second >.github/workflows/lint.yml')"
expect "a pull request of a path that only looks like the app" false "$(pull_request 'echo second >docs/lib/notes.md')"
expect "a pull request that moves a file out of the app" true "$(pull_request 'git mv lib/Search.php docs/Search.php')"
expect "a pull request of the README and the roadmap" false "$(pull_request 'echo second >README.md && echo second >docs/roadmap.md')"

# The contract tests against a real Paperless-ngx cover the code of the app, which
# talks to Paperless and reads its answers in many places, the mock of Paperless, in
# whose container they run, and their own files.
export SCOPE=paperless
expect "a contract run for the requests to Paperless" true "$(pull_request 'mkdir -p lib/Service && echo new >lib/Service/PaperlessApiService.php')"
expect "a contract run for the search" true "$(pull_request 'mkdir -p lib/Search && echo new >lib/Search/Provider.php')"
expect "a contract run for the reading of what the token may do" true "$(pull_request 'mkdir -p lib/Model && echo new >lib/Model/TokenWarning.php')"
expect "a contract run for the names of correspondents, types and tags" true "$(pull_request 'mkdir -p lib/Service && echo new >lib/Service/PaperlessNames.php')"
expect "a contract run for the newest documents of the dashboard" true "$(pull_request 'mkdir -p lib/Service && echo new >lib/Service/RecentDocuments.php')"
expect "a contract run for the test of the connection in the settings" true "$(pull_request 'mkdir -p lib/Controller && echo new >lib/Controller/SettingsController.php')"
expect "a contract run for the commands of occ" true "$(pull_request 'mkdir -p lib/Command && echo new >lib/Command/Check.php')"
expect "a contract run for another file of the app" true "$(pull_request 'echo second >lib/Search.php')"
expect "a contract run for the metadata of the app" true "$(pull_request 'mkdir -p appinfo && echo new >appinfo/info.xml')"
expect "a contract run for the mock of Paperless" true "$(pull_request 'mkdir -p tests/e2e && echo new >tests/e2e/mock_server.py')"
expect "a contract run for the comparison with the mock" true "$(pull_request 'mkdir -p tests/e2e && echo new >tests/e2e/parity.py')"
expect "a contract run for a document of the contract" true "$(pull_request 'mkdir -p tests/e2e/contract && echo new >tests/e2e/contract/letter.txt')"
expect "a contract run for the workflow of the tests" true "$(pull_request 'echo second >.github/workflows/e2e.yml')"
expect "a contract run that moves a file out of the app" true "$(pull_request 'git mv lib/Search.php docs/Search.php')"
expect "no contract run for the pages of the app" false "$(pull_request 'mkdir -p templates && echo new >templates/settings.php')"
expect_in "the notice of a skipped contract run" "::notice title=Contract tests skipped::" "${WORK}/log"
expect_in "the summary of a skipped contract run" "The check passes without running them." "${WORK}/summary"
expect "no contract run for the other end-to-end tests" false "$(pull_request 'echo second >tests/e2e/README.md')"
expect "no contract run for composer.json" false "$(pull_request 'echo second >composer.json')"
expect "no contract run for the documentation" false "$(pull_request 'echo second >docs/roadmap.md')"
expect "no contract run for a path that only looks like the app" false "$(pull_request 'echo second >docs/lib/notes.md')"
expect "no contract run for another workflow" false "$(pull_request 'echo second >.github/workflows/lint.yml')"
export SCOPE=unknown
expect "an unknown scope" error "$(pull_request 'echo second >lib/Search.php')"
unset SCOPE

# A push to main: the commit before it is one the remote has.
git -C "${clone}" checkout --quiet --detach "${main}"
echo second >"${clone}/docs/roadmap.md"
git -C "${clone}" commit --quiet --all --message "The documentation"
echo third >"${clone}/README.md"
git -C "${clone}" commit --quiet --all --message "The README"
expect "a push of two commits of the documentation" false "$(scope push "${main}")"
echo second >"${clone}/lib/Search.php"
git -C "${clone}" commit --quiet --all --message "The app"
expect "a push with a commit of the app" true "$(scope push "${main}")"
expect "a push that creates a branch" true "$(scope push 0000000000000000000000000000000000000000)"
expect "a push after a commit that a force push removed" true "$(scope push 1111111111111111111111111111111111111111)"
expect "a push without the commit before it" true "$(scope push "")"
expect "the weekly run" true "$(scope schedule "${main}")"
expect "a run started by hand" true "$(scope workflow_dispatch "${main}")"

## run-all.sh

fake="${WORK}/repository"
mkdir -p "${fake}/appinfo" "${fake}/tests/e2e" "${fake}/bin"
cp "${SCRIPT_DIR}/run-all.sh" "${fake}/tests/e2e/run-all.sh"
cat >"${fake}/appinfo/info.xml" <<'XML'
<info><dependencies><nextcloud min-version="33" max-version="35"/></dependencies></info>
XML
# run-all.sh finds the image of the browser in run.sh.
cat >"${fake}/tests/e2e/run.sh" <<'SCRIPT'
# A fake of run.sh, with PLAYWRIGHT_IMAGE=mcr.microsoft.com/playwright:v1.0.0-noble
version="${NEXTCLOUD_IMAGE#nextcloud:}"
version="${version%%[.-]*}"
echo "Image of ${version}: ${NEXTCLOUD_IMAGE}"
echo "Database of ${version}: ${E2E_DATABASE}"
case "${version}" in
	33)
		echo "Log of 33 on port ${E2E_PORT}, project ${E2E_PROJECT_NAME}, sizes ${E2E_FLOW_SIZES}"
		sleep "${FAKE_SECONDS:-0}"
		;;
	34) echo "Log of 34, sizes ${E2E_FLOW_SIZES}" && exit 1 ;;
	36) echo "Log of 36, sizes ${E2E_FLOW_SIZES}" ;;
	*)
		trap 'echo "Log of 35: stopped" && exit 143' TERM
		echo "Log of 35: hangs"
		sleep 60 &
		wait
		;;
esac
SCRIPT
# A fake of upgrade.sh, which passes from the release v9.8.7, or fails, hangs or skips
# for the versions of FAKE_UPGRADE_FAIL, FAKE_UPGRADE_HANG and FAKE_UPGRADE_SKIP.
cat >"${fake}/tests/e2e/upgrade.sh" <<'SCRIPT'
version="${NEXTCLOUD_IMAGE#nextcloud:}"
version="${version%%[.-]*}"
echo "Upgrade image of ${version}: ${NEXTCLOUD_IMAGE}"
echo "Upgrade log of ${version} on port ${E2E_PORT}, project ${E2E_PROJECT_NAME}"
if [[ " ${FAKE_UPGRADE_SKIP:-} " == *" ${version} "* ]]; then
	echo "The upgrade test is skipped: o/r has no release yet to upgrade from."
	exit 0
fi
echo "The release to upgrade from: v9.8.7"
if [[ " ${FAKE_UPGRADE_FAIL:-} " == *" ${version} "* ]]; then
	exit 1
fi
if [[ " ${FAKE_UPGRADE_HANG:-} " == *" ${version} "* ]]; then
	trap 'echo "Upgrade log of ${version}: stopped" && exit 143' TERM
	sleep 60 &
	wait
fi
SCRIPT
cat >"${fake}/bin/docker" <<'SCRIPT'
#!/usr/bin/env bash
echo "$*" >>"${FAKE_DOCKER_LOG}"
if [[ "$1" == compose ]]; then
	echo "The image of the download: ${NEXTCLOUD_IMAGE}" >>"${FAKE_DOCKER_LOG}"
fi
# The place of the images and volumes of Docker, FAKE_DOCKER_ROOT; without it, one that
# isn't on this machine, as with Docker Desktop, whose disk is in its virtual machine.
if [[ "$1" == info ]]; then
	echo "${FAKE_DOCKER_ROOT:-/the/disk/of/a/virtual/machine}"
fi
if [[ "$1 $2" == "image inspect" ]]; then
	image="${*: -1}"
	tag="${image#nextcloud:}"
	version="${tag%%[.-]*}"
	# As when the download of the image of a version failed.
	if [[ " ${FAKE_NO_IMAGE:-} " == *" ${version} "* ]]; then
		echo "Error: No such image: ${image}" >&2
		exit 1
	fi
	# A pin names its release; behind a floating tag is the release <version>.0.1.
	release="${tag%%-*}"
	if [[ "${release}" == "${version}" ]]; then
		release="${version}.0.1"
	fi
	echo "NEXTCLOUD_VERSION=${release}"
	echo "REPO_DIGEST=nextcloud@sha256:digest-of-${release}"
fi
SCRIPT
chmod +x "${fake}/bin/docker"

# Runs run-all.sh as in the CI and prints its exit status.
run_all() {
	local status=0
	: >"${WORK}/docker.log"
	: >"${WORK}/summary"
	: >"${WORK}/output"
	(cd "${fake}" && GITHUB_ACTIONS=true GITHUB_STEP_SUMMARY="${WORK}/summary" GITHUB_OUTPUT="${WORK}/output" \
		DOCKER_BIN="${fake}/bin/docker" FAKE_DOCKER_LOG="${WORK}/docker.log" \
		E2E_VERSION_TIMEOUT=2 "$@" bash tests/e2e/run-all.sh >"${WORK}/log" 2>&1) || status=$?
	echo "${status}"
}

if timeout --version >/dev/null 2>&1; then
	expect "run-all.sh with a version that fails and one that hangs" 1 "$(run_all env)"
	expect_in "the group of the version that hangs" "::group::Nextcloud 35 (timed out, " "${WORK}/log"
	expect_in "the log of the version that hangs" "Log of 35: stopped" "${WORK}/log"
	expect_in "the error of the version that hangs" "::error title=Nextcloud 35::The end-to-end tests against Nextcloud 35 took longer than 2 s" "${WORK}/log"
	expect_in "the summary of the version that hangs" "| 35 | 35.0.1 | timed out |" "${WORK}/summary"
	expect "the versions that broke" "failed=Nextcloud 34 (34.0.1, failed), Nextcloud 35 (35.0.1, timed out)|versions=34 35" \
		"$(paste -s -d "|" "${WORK}/output")"
else
	echo "timeout of GNU coreutils is not installed here; the CI tests a version that hangs."
	expect "run-all.sh with a version that fails" 1 "$(run_all env E2E_VERSIONS="33 34")"
	expect "the versions that broke" "failed=Nextcloud 34 (34.0.1, failed)|versions=34" "$(paste -s -d "|" "${WORK}/output")"
fi
expect_in "the group of the version that passes" "::group::Nextcloud 33 (passed, " "${WORK}/log"
expect_in "the log of the version that passes" "Log of 33 on port 18033, project pus_e2e_33, sizes laptop phone" "${WORK}/log"
expect_in "the sizes of the search dialog without E2E_PHONE" " s | laptop, phone |" "${WORK}/summary"
expect "the sizes of every version without E2E_PHONE" 0 "$(grep --count --fixed-strings '| laptop |' "${WORK}/summary" || true)"
expect_in "the group of the version that fails" "::group::Nextcloud 34 (failed, " "${WORK}/log"
expect_in "the error of the version that fails" "::error title=Nextcloud 34::The end-to-end tests failed against Nextcloud 34" "${WORK}/log"
expect_in "the summary of the version that passes" "| 33 | 33.0.1 | passed |" "${WORK}/summary"
expect_in "the summary of the version that fails" "| 34 | 34.0.1 | failed |" "${WORK}/summary"
expect "the downloads of the browser" 1 "$(grep --count --fixed-strings 'pull --quiet mcr.microsoft.com/playwright:v1.0.0-noble' "${WORK}/docker.log")"
expect "the download of the browser after those of Nextcloud" "pull --quiet mcr.microsoft.com/playwright:v1.0.0-noble" \
	"$(grep --fixed-strings 'pull --quiet' "${WORK}/docker.log" | tail -n 1)"

expect "run-all.sh with one version that passes" 0 "$(run_all env E2E_VERSIONS=33)"
expect_in "the result of one version" "The end-to-end tests passed against Nextcloud 33 in " "${WORK}/log"
expect "the versions that broke when none did" "failed=|versions=" "$(paste -s -d "|" "${WORK}/output")"
# A pull request: the phone only with the newest version, whatever the order of the versions.
expect "run-all.sh with the phone of the newest version" 1 "$(run_all env E2E_VERSIONS="34 33" E2E_PHONE=newest)"
expect_in "the sizes of an older version with E2E_PHONE=newest" "Log of 33 on port 18033, project pus_e2e_33, sizes laptop" "${WORK}/log"
expect "the phone of an older version with E2E_PHONE=newest" 0 "$(grep --count --fixed-strings 'Log of 33 on port 18033, project pus_e2e_33, sizes laptop phone' "${WORK}/log" || true)"
expect_in "the sizes of the newest version with E2E_PHONE=newest" "Log of 34, sizes laptop phone" "${WORK}/log"
expect_in "the note about the phone" "The search dialog runs on a phone only against Nextcloud 34" "${WORK}/log"
expect_in "the summary of an older version with E2E_PHONE=newest" " s | laptop |" "${WORK}/summary"
expect_in "the summary of the newest version with E2E_PHONE=newest" " s | laptop, phone |" "${WORK}/summary"
expect "run-all.sh with the phone of the only version" 0 "$(run_all env E2E_VERSIONS=33 E2E_PHONE=newest)"
expect_in "the sizes of the only version with E2E_PHONE=newest" "sizes laptop phone" "${WORK}/log"
expect "run-all.sh with the phone of every version" 0 "$(run_all env E2E_VERSIONS=33 E2E_PHONE=all)"
expect_in "the sizes with E2E_PHONE=all" "sizes laptop phone" "${WORK}/log"
# The oldest of several versions on MariaDB, whatever their order, and one alone on SQLite.
expect "run-all.sh with the databases of two versions" 0 "$(run_all env E2E_VERSIONS="36 33")"
expect_in "the database of the oldest version" "Database of 33: mysql" "${WORK}/log"
expect_in "the database of another version" "Database of 36: sqlite" "${WORK}/log"
expect_in "the note about the databases" "Nextcloud 33 keeps its data in MariaDB (E2E_DATABASE=mixed)." "${WORK}/log"
expect "the downloads with the MariaDB of the oldest version" 1 "$(grep --count --fixed-strings -- 'pus_e2e_33 --file' "${WORK}/docker.log" || true)"
expect "the downloads of MariaDB" 1 "$(grep --count --fixed-strings -- '--profile mysql pull' "${WORK}/docker.log" || true)"
expect "run-all.sh with MariaDB for every version" 0 "$(run_all env E2E_VERSIONS=36 E2E_DATABASE=mysql)"
expect_in "the database of the only version with E2E_DATABASE=mysql" "Database of 36: mysql" "${WORK}/log"
expect "run-all.sh with one version" 0 "$(run_all env E2E_VERSIONS=33)"
expect_in "the database of the only version" "Database of 33: sqlite" "${WORK}/log"
expect "run-all.sh with an E2E_DATABASE that isn't one" 1 "$(run_all env E2E_VERSIONS=33 E2E_DATABASE=oracle)"
expect_in "the message about an E2E_DATABASE that isn't one" "E2E_DATABASE is oracle, but must be mixed" "${WORK}/log"
expect "run-all.sh with an E2E_PHONE that isn't one" 1 "$(run_all env E2E_VERSIONS=33 E2E_PHONE=oldest)"
expect_in "the message about an E2E_PHONE that isn't one" "E2E_PHONE is oldest, but must be all" "${WORK}/log"
# The required check sets E2E_PHONE=newest for a pull request alone.
expect "E2E_PHONE of the required check" 1 \
	"$(grep --count --fixed-strings "E2E_PHONE: \${{ github.event_name == 'pull_request' && 'newest' || 'all' }}" "${SCRIPT_DIR}/../../.github/workflows/e2e.yml")"
expect "run-all.sh with a version whose image is missing" 1 "$(run_all env E2E_VERSIONS="33 34" FAKE_NO_IMAGE=34)"
expect_in "the summary of a version whose image is missing" "| 34 | unknown | failed |" "${WORK}/summary"
expect "the version that broke, whose image is missing" "failed=Nextcloud 34 (unknown release, failed)|versions=34" \
	"$(paste -s -d "|" "${WORK}/output")"
expect "run-all.sh with a version that isn't one" 1 "$(run_all env E2E_VERSIONS="33,next")"
expect_in "the message about a version that isn't one" "next is no major version of Nextcloud" "${WORK}/log"
expect "the versions that broke when the tests didn't start" "" "$(cat "${WORK}/output")"
expect "run-all.sh with a deadline that isn't one" 1 "$(run_all env E2E_VERSIONS=33 E2E_VERSION_TIMEOUT=0)"
# A version that passes near its deadline warns. A fake of timeout stops nothing, so that the
# version and its deadline don't race here.
mkdir "${fake}/patient"
cat >"${fake}/patient/timeout" <<'SCRIPT'
#!/usr/bin/env bash
[[ "$1" == --version ]] || "${@:3}"
SCRIPT
chmod +x "${fake}/patient/timeout"
expect "run-all.sh with a version near its deadline" 0 "$(run_all env PATH="${fake}/patient:${PATH}" E2E_VERSIONS=33 FAKE_SECONDS=2)"
expect_in "the warning about a version near its deadline" "::warning title=Nextcloud 33 is slow::The end-to-end tests against Nextcloud 33 passed, but took " "${WORK}/log"
expect "run-all.sh with a version far from its deadline" 0 "$(run_all env E2E_VERSIONS=33 E2E_VERSION_TIMEOUT=600)"
expect "the warnings about a version far from its deadline" 0 "$(grep --count --fixed-strings 'is slow' "${WORK}/log" || true)"

# The upgrade from the last release (upgrade.sh), beside the tests of each version: with
# every version by default, in a project and on a port of its own, in a group of its own.
expect "run-all.sh with the upgrade of every version" 0 "$(run_all env E2E_VERSIONS="33 36")"
expect_in "the upgrade of a version" "Upgrade log of 33 on port 19033, project pus_upgrade_33" "${WORK}/log"
expect_in "the upgrade of the other version" "Upgrade log of 36 on port 19036, project pus_upgrade_36" "${WORK}/log"
expect_in "the group of an upgrade" "::group::Upgrade on Nextcloud 33 (passed, " "${WORK}/log"
expect_in "the summary of an upgrade" "| 33 | 33.0.1 | passed | " "${WORK}/summary"
expect_in "the upgrade in the summary" " s | laptop, phone | passed, from v9.8.7, " "${WORK}/summary"
expect_in "the result of the upgrade" "and so did the upgrade from v9.8.7 on Nextcloud 33 36." "${WORK}/log"
# A pull request: the upgrade only with the newest version.
expect "run-all.sh with the upgrade of the newest version" 0 "$(run_all env E2E_VERSIONS="36 33" E2E_UPGRADE=newest)"
expect_in "the upgrade of the newest version with E2E_UPGRADE=newest" "Upgrade log of 36 on port 19036" "${WORK}/log"
expect "the upgrade of an older version with E2E_UPGRADE=newest" 0 "$(grep --count --fixed-strings 'Upgrade log of 33' "${WORK}/log" || true)"
expect_in "the note about the upgrade" "The upgrade from the last release runs only against Nextcloud 36 (E2E_UPGRADE=newest)." "${WORK}/log"
expect_in "the summary of a version without the upgrade" "| 33 | 33.0.1 | passed | " "${WORK}/summary"
expect_in "the upgrade that doesn't run in the summary" " | not run |" "${WORK}/summary"
expect "run-all.sh without the upgrade" 0 "$(run_all env E2E_VERSIONS=33 E2E_UPGRADE=none)"
expect "the upgrades with E2E_UPGRADE=none" 0 "$(grep --count --fixed-strings 'Upgrade log of' "${WORK}/log" || true)"
expect_in "the result without the upgrade" "The end-to-end tests passed against Nextcloud 33 in " "${WORK}/log"
expect "run-all.sh with an E2E_UPGRADE that isn't one" 1 "$(run_all env E2E_VERSIONS=33 E2E_UPGRADE=oldest)"
expect_in "the message about an E2E_UPGRADE that isn't one" "E2E_UPGRADE is oldest, but must be all" "${WORK}/log"
# A failed upgrade fails its version, also when its tests pass.
expect "run-all.sh with an upgrade that fails" 1 "$(run_all env E2E_VERSIONS="33 36" FAKE_UPGRADE_FAIL=33)"
expect_in "the error of the upgrade that fails" "::error title=Upgrade on Nextcloud 33::The upgrade from the last release failed on Nextcloud 33" "${WORK}/log"
expect_in "the summary of the upgrade that fails" " | failed, from v9.8.7, " "${WORK}/summary"
expect "the version whose upgrade broke" "failed=Nextcloud 33 (33.0.1, upgrade failed)|versions=33" "$(paste -s -d "|" "${WORK}/output")"
# Before the first release, upgrade.sh skips the upgrade, which passes.
expect "run-all.sh with an upgrade that upgrade.sh skips" 0 "$(run_all env E2E_VERSIONS=33 FAKE_UPGRADE_SKIP=33)"
expect_in "the summary of the upgrade that upgrade.sh skips" " | skipped, " "${WORK}/summary"
expect "the result of the upgrade that upgrade.sh skips" 0 "$(grep --count --fixed-strings 'and so did the upgrade' "${WORK}/log" || true)"
if timeout --version >/dev/null 2>&1; then
	expect "run-all.sh with an upgrade that hangs" 1 "$(run_all env E2E_VERSIONS="33 34" FAKE_UPGRADE_HANG=33)"
	expect_in "the log of the upgrade that hangs" "Upgrade log of 33: stopped" "${WORK}/log"
	expect_in "the error of the upgrade that hangs" "::error title=Upgrade on Nextcloud 33::The upgrade from the last release on Nextcloud 33 took longer than 2 s" "${WORK}/log"
	expect "the versions whose tests or upgrade broke" "failed=Nextcloud 33 (33.0.1, upgrade timed out), Nextcloud 34 (34.0.1, failed)|versions=33 34" \
		"$(paste -s -d "|" "${WORK}/output")"
fi
# The required check sets E2E_UPGRADE=newest for a pull request alone.
expect "E2E_UPGRADE of the required check" 1 \
	"$(grep --count --fixed-strings "E2E_UPGRADE: \${{ github.event_name == 'pull_request' && 'newest' || 'all' }}" "${SCRIPT_DIR}/../../.github/workflows/e2e.yml")"

# The free space of the disk of Docker, at the start and the least while the tests run,
# which a full disk would fail with errors of its own, such as HTTP 507 of Nextcloud
# (#290). In the runs above the disk of Docker isn't on this machine, so they leave it out.
expect "the disk of Docker on another machine" 0 "$(grep --count --fixed-strings 'The disk of Docker' "${WORK}/log" || true)"
expect "run-all.sh with the disk of Docker" 0 "$(run_all env E2E_VERSIONS=33 FAKE_DOCKER_ROOT="${WORK}")"
expect_in "the free space at the start" "The disk of Docker has " "${WORK}/log"
expect_in "the least free space while the tests ran" " GB free at the least while the tests ran, of " "${WORK}/log"
expect_in "the free space in the summary" "The disk of Docker had " "${WORK}/summary"
expect "the warning about the disk with enough space" 0 "$(grep --count --fixed-strings 'title=Disk space' "${WORK}/log" || true)"
expect "run-all.sh with a disk that ran low" 0 "$(run_all env E2E_VERSIONS=33 FAKE_DOCKER_ROOT="${WORK}" E2E_LOW_SPACE_MB=999999999)"
expect_in "the warning about the disk that ran low" "::warning title=Disk space::The disk of Docker had only " "${WORK}/log"
expect_in "the threshold in the warning" "below E2E_LOW_SPACE_MB, 999999999 MB" "${WORK}/log"
expect "run-all.sh with a disk that ran low and a version that failed" 1 \
	"$(run_all env E2E_VERSIONS="33 34" FAKE_DOCKER_ROOT="${WORK}" E2E_LOW_SPACE_MB=999999999)"
expect_in "the error about the disk that ran low" "::error title=Disk space::The disk of Docker had only " "${WORK}/log"
expect_in "the cause in the error about the disk" "such as HTTP 507 of Nextcloud" "${WORK}/log"
expect "run-all.sh with a disk that ran low, outside of GitHub Actions" 0 \
	"$(run_all env GITHUB_ACTIONS=false E2E_VERSIONS=33 FAKE_DOCKER_ROOT="${WORK}" E2E_LOW_SPACE_MB=999999999)"
expect_in "the plain line about the disk that ran low" "The disk of Docker had only " "${WORK}/log"
expect "the warning outside of GitHub Actions" 0 "$(grep --count --fixed-strings '::warning' "${WORK}/log" || true)"
expect "run-all.sh with an E2E_LOW_SPACE_MB that isn't one" 1 "$(run_all env E2E_VERSIONS=33 E2E_LOW_SPACE_MB=lots)"
expect_in "the message about an E2E_LOW_SPACE_MB that isn't one" "E2E_LOW_SPACE_MB is lots, but must be a number of MB" "${WORK}/log"
expect "run-all.sh with an E2E_LOW_SPACE_MB with a leading zero" 1 "$(run_all env E2E_VERSIONS=33 E2E_LOW_SPACE_MB=08)"
expect_in "the message about an E2E_LOW_SPACE_MB with a leading zero" "E2E_LOW_SPACE_MB is 08, but must be a number of MB" "${WORK}/log"

# The image of each version. Without a pin, as in every run above, the floating tag, with
# a notice; the summary names the release behind it and its digest, which finds the same
# image once the tag has moved on.
expect "run-all.sh without a pin" 0 "$(run_all env E2E_VERSIONS=33)"
expect_in "the notice about a version without a pin" "::notice title=Nextcloud 33 has no pin::tests/e2e/nextcloud-images.txt pins no image of Nextcloud 33, so its tests run against the floating tag nextcloud:33-apache; bash tests/e2e/pin-images.sh adds the pin." "${WORK}/log"
expect_in "the floating tag without a pin" "Image of 33: nextcloud:33-apache" "${WORK}/log"
expect_in "the kind of image in the log" "Nextcloud 33 runs from the floating image nextcloud:33-apache." "${WORK}/log"
expect_in "the release of a floating tag in the summary" "| 33 | 33.0.1 | passed |" "${WORK}/summary"
expect_in "the digest of a floating tag in the summary" "| floating \`nextcloud:33-apache@sha256:digest-of-33.0.1\` |" "${WORK}/summary"
expect_in "how to run an image of the summary again" 'NEXTCLOUD_IMAGE=<image> bash tests/e2e/run.sh' "${WORK}/summary"
expect "run-all.sh without a pin and outside of GitHub Actions" 0 "$(run_all env GITHUB_ACTIONS=false E2E_VERSIONS=33)"
expect_in "the plain line about a version without a pin" "tests/e2e/nextcloud-images.txt pins no image of Nextcloud 33" "${WORK}/log"
expect "the notice outside of GitHub Actions" 0 "$(grep --count --fixed-strings '::notice' "${WORK}/log" || true)"
# With a pin, the default: the tests, the upgrade and the download take the image with
# its digest, and the summary names it. A comment that names an image pins nothing.
pin33="nextcloud:33.0.7-apache@sha256:$(printf '%064d' 33)"
pin36="nextcloud:36.1.2-apache@sha256:$(printf '%064d' 36)"
printf '# Not a pin:\n# nextcloud:34.0.1-apache@sha256:%064d\n%s\n%s\n' 34 "${pin33}" "${pin36}" >"${fake}/tests/e2e/nextcloud-images.txt"
expect "run-all.sh with pins" 0 "$(run_all env E2E_VERSIONS="33 36")"
expect_in "the pin in the tests of a version" "Image of 33: ${pin33}" "${WORK}/log"
expect_in "the pin in the tests of the other version" "Image of 36: ${pin36}" "${WORK}/log"
expect_in "the pin in the upgrade" "Upgrade image of 33: ${pin33}" "${WORK}/log"
expect_in "the pin in the download" "The image of the download: ${pin33}" "${WORK}/docker.log"
expect_in "the kind of a pin in the log" "Nextcloud 33 runs from the pinned image ${pin33}." "${WORK}/log"
expect_in "the release of a pin in the summary" "| 33 | 33.0.7 | passed |" "${WORK}/summary"
expect_in "the release of a pin of another minor version" "| 36 | 36.1.2 | passed |" "${WORK}/summary"
expect_in "the digest of a pin in the summary" "| pinned \`${pin33}\` |" "${WORK}/summary"
expect "the notice when every version has a pin" 0 "$(grep --count --fixed-strings '::notice' "${WORK}/log" || true)"
expect "run-all.sh with E2E_IMAGES=pinned" 0 "$(run_all env E2E_VERSIONS=33 E2E_IMAGES=pinned)"
expect_in "the pin with E2E_IMAGES=pinned" "Image of 33: ${pin33}" "${WORK}/log"
# The weekly run: the floating tags, without a notice, whatever the file pins.
expect "run-all.sh with E2E_IMAGES=floating" 0 "$(run_all env E2E_VERSIONS="33 36" E2E_IMAGES=floating)"
expect_in "the floating tag in the tests" "Image of 33: nextcloud:33-apache" "${WORK}/log"
expect_in "the floating tag in the upgrade" "Upgrade image of 36: nextcloud:36-apache" "${WORK}/log"
expect_in "the floating tag in the download" "The image of the download: nextcloud:36-apache" "${WORK}/docker.log"
expect_in "the floating release in the summary" "| 36 | 36.0.1 | passed |" "${WORK}/summary"
expect_in "the floating tag in the summary" "| floating \`nextcloud:36-apache@sha256:digest-of-36.0.1\` |" "${WORK}/summary"
expect "the pins with E2E_IMAGES=floating" 0 "$(grep --count --fixed-strings '@sha256:0000' "${WORK}/log" || true)"
expect "the notice with E2E_IMAGES=floating" 0 "$(grep --count --fixed-strings '::notice' "${WORK}/log" || true)"
# Right after the upstream bot raised max-version: the pins, and the floating tag of the
# version without one, whose tests still decide the run.
expect "run-all.sh with a pin and a version without one" 1 "$(run_all env E2E_VERSIONS="33 34")"
expect_in "the pin beside a version without one" "Image of 33: ${pin33}" "${WORK}/log"
expect_in "the floating tag beside a pin" "Image of 34: nextcloud:34-apache" "${WORK}/log"
expect_in "the notice beside a pin" "::notice title=Nextcloud 34 has no pin::" "${WORK}/log"
expect "the version that broke beside a pin" "failed=Nextcloud 34 (34.0.1, failed)|versions=34" "$(paste -s -d "|" "${WORK}/output")"
# A line without a digest, or of a version that starts alike, is no pin of a version.
printf 'nextcloud:36-apache\nnextcloud:36.1.2-apache\nnextcloud:360.0.1-apache@sha256:%064d\n' 36 >"${fake}/tests/e2e/nextcloud-images.txt"
expect "run-all.sh with lines that are no pins" 0 "$(run_all env E2E_VERSIONS=36)"
expect_in "the floating tag for lines that are no pins" "Image of 36: nextcloud:36-apache" "${WORK}/log"
rm "${fake}/tests/e2e/nextcloud-images.txt"
expect "run-all.sh with an E2E_IMAGES that isn't one" 1 "$(run_all env E2E_VERSIONS=33 E2E_IMAGES=newest)"
expect_in "the message about an E2E_IMAGES that isn't one" "E2E_IMAGES is newest, but must be pinned" "${WORK}/log"
# The required check tests the pins in a pull request and a push, and the floating tags
# in the weekly run and a start by hand.
expect "E2E_IMAGES of the required check" 1 \
	"$(grep --count --fixed-strings "E2E_IMAGES: \${{ (github.event_name == 'pull_request' || github.event_name == 'push') && 'pinned' || 'floating' }}" "${SCRIPT_DIR}/../../.github/workflows/e2e.yml")"

## pin-images.sh

# In a copy of the script, with a fake of docker buildx imagetools inspect, which notes
# each call: behind the floating tag of a version is its release <version>.0.4, or
# FAKE_RELEASE, and the digest of a release is the number of its version, or FAKE_DIGEST;
# Docker Hub has no versions of FAKE_NO_TAG.
pinning="${WORK}/pinning"
pins="${pinning}/tests/e2e/nextcloud-images.txt"
mkdir -p "${pinning}/appinfo" "${pinning}/tests/e2e" "${pinning}/bin"
cp "${SCRIPT_DIR}/pin-images.sh" "${pinning}/tests/e2e/pin-images.sh"
cat >"${pinning}/bin/docker" <<'SCRIPT'
#!/usr/bin/env bash
echo "$*" >>"${FAKE_DOCKER_LOG}"
tag="${4#nextcloud:}"
version="${tag%%[.-]*}"
if [[ " ${FAKE_NO_TAG:-} " == *" ${version} "* ]]; then
	echo "ERROR: $4: not found" >&2
	exit 1
fi
if [[ "${tag}" == "${version}-apache" ]]; then
	printf 'PATH=/usr/bin\nNEXTCLOUD_VERSION=%s\nPHP_VERSION=8.4.1\n' "${FAKE_RELEASE-${version}.0.4}"
else
	printf '%s\n' "${FAKE_DIGEST-sha256:$(printf '%064d' "${version}")}"
fi
SCRIPT
chmod +x "${pinning}/bin/docker"

# Sets the versions that appinfo/info.xml supports.
supports() {
	printf '<info><dependencies><nextcloud min-version="%s" max-version="%s"/></dependencies></info>\n' "$1" "$2" >"${pinning}/appinfo/info.xml"
}

# The line of a pin: its release and the digest of the fake.
pin_of() {
	printf 'nextcloud:%s-apache@sha256:%064d\n' "$1" "${1%%.*}"
}

# Runs pin-images.sh with the arguments given and prints its exit status. env and
# variables before it reach the script, as for run_all.
pin_images() {
	local status=0
	: >"${WORK}/docker.log"
	(cd "${pinning}" && DOCKER_BIN="${pinning}/bin/docker" FAKE_DOCKER_LOG="${WORK}/docker.log" \
		"$@" >"${WORK}/log" 2>&1) || status=$?
	echo "${status}"
}
pin_check=(bash tests/e2e/pin-images.sh --check)
pin_fix=(bash tests/e2e/pin-images.sh)

# A file in sync: the check and the fix pass, without Docker, and the file stays.
supports 33 35
in_sync="$(printf '# The comment of the file.\n'; pin_of 33.0.9; pin_of 34.0.5; pin_of 35.1.2)"
printf '%s\n' "${in_sync}" >"${pins}"
expect "the check of a file in sync" 0 "$(pin_images "${pin_check[@]}")"
expect_in "the message of a file in sync" "tests/e2e/nextcloud-images.txt pins one image for each of Nextcloud 33 to 35" "${WORK}/log"
expect "Docker in the check of a file in sync" "" "$(cat "${WORK}/docker.log")"
expect "the fix of a file in sync" 0 "$(pin_images "${pin_fix[@]}")"
expect "Docker in the fix of a file in sync" "" "$(cat "${WORK}/docker.log")"
expect "the file in sync after the fix" "${in_sync}" "$(cat "${pins}")"
# The upstream bot raised max-version. The check names the version, still without Docker.
# The fix asks Docker for it and adds its line in the order of the versions, with the
# comment and every other pin as they were, and then the check passes.
supports 33 36
expect "the check of a new max-version" 1 "$(pin_images "${pin_check[@]}")"
expect_in "the version without a pin" "tests/e2e/nextcloud-images.txt: Nextcloud 36, which appinfo/info.xml supports, has no pin." "${WORK}/log"
expect_in "the command that fixes the check" "Write them there with: bash tests/e2e/pin-images.sh" "${WORK}/log"
expect "Docker in the check of a new max-version" "" "$(cat "${WORK}/docker.log")"
expect "the fix of a new max-version" 0 "$(pin_images "${pin_fix[@]}")"
expect_in "the floating tag in the fix" "buildx imagetools inspect nextcloud:36-apache --format" "${WORK}/docker.log"
expect_in "the tag of the release in the fix" "buildx imagetools inspect nextcloud:36.0.4-apache --format {{.Manifest.Digest}}" "${WORK}/docker.log"
expect_in "the pin that the fix names" "Pinned Nextcloud 36: $(pin_of 36.0.4)" "${WORK}/log"
expect "the file after a new max-version" "$(printf '%s\n' "${in_sync}"; pin_of 36.0.4)" "$(cat "${pins}")"
expect "the check after a new max-version" 0 "$(pin_images "${pin_check[@]}")"
# A new min-version: the check names the old line, and the fix removes it without Docker.
supports 34 36
expect "the check of a new min-version" 1 "$(pin_images "${pin_check[@]}")"
expect_in "the old line" "tests/e2e/nextcloud-images.txt: Line 2 pins Nextcloud 33, which appinfo/info.xml no longer supports; it names 34 to 36." "${WORK}/log"
expect "the fix of a new min-version" 0 "$(pin_images "${pin_fix[@]}")"
expect "Docker in the fix of a new min-version" "" "$(cat "${WORK}/docker.log")"
expect "the old line after the fix" 0 "$(grep --count '^nextcloud:33' "${pins}" || true)"
expect "the check after a new min-version" 0 "$(pin_images "${pin_check[@]}")"
# A line without a digest, and a second pin of a version: the check names them, and the
# fix resolves the version that then has no pin and keeps the first pin of the other.
supports 34 35
printf 'nextcloud:34-apache\n%s\n%s\n' "$(pin_of 35.0.1)" "$(pin_of 35.0.2)" >"${pins}"
expect "the check of lines that are wrong" 1 "$(pin_images "${pin_check[@]}")"
expect_in "the line that is no pin" "Line 1, \"nextcloud:34-apache\", is no pin, such as nextcloud:35.0.1-apache@sha256:" "${WORK}/log"
expect_in "the second pin of a version" "Line 3 pins Nextcloud 35 a second time." "${WORK}/log"
expect_in "the version that then has no pin" "Nextcloud 34, which appinfo/info.xml supports, has no pin." "${WORK}/log"
expect "the fix of lines that are wrong" 0 "$(pin_images "${pin_fix[@]}")"
expect "the file after the fix of lines that are wrong" "$(pin_of 34.0.4)|$(pin_of 35.0.1)" "$(paste -s -d "|" "${pins}")"
# No file at all: the fix writes it.
rm "${pins}"
expect "the check without the file" 1 "$(pin_images "${pin_check[@]}")"
expect "the fix without the file" 0 "$(pin_images "${pin_fix[@]}")"
expect "the file that the fix wrote" "$(pin_of 34.0.4)|$(pin_of 35.0.4)" "$(paste -s -d "|" "${pins}")"
# Docker Hub doesn't have a version yet, or answers with what is no pin: the fix fails for
# that version, says so and writes the others, and the check stays red until a later run.
rm "${pins}"
expect "the fix of a version that Docker Hub doesn't have" 1 "$(pin_images env FAKE_NO_TAG=35 "${pin_fix[@]}")"
expect_in "the message about a version that Docker Hub doesn't have" "Nextcloud 35 stays without a pin: Docker couldn't resolve its image nextcloud:35-apache." "${WORK}/log"
expect "the file without that version" "$(pin_of 34.0.4)" "$(cat "${pins}")"
expect "the check without that version" 1 "$(pin_images "${pin_check[@]}")"
expect "the fix of a floating tag of another major version" 1 "$(pin_images env FAKE_RELEASE=34.0.9 "${pin_fix[@]}")"
expect_in "the message about a floating tag of another major version" "The image nextcloud:35-apache names the release \"34.0.9\", which is no release of Nextcloud 35." "${WORK}/log"
expect "the fix of a floating tag without a release" 1 "$(pin_images env FAKE_RELEASE= "${pin_fix[@]}")"
expect "the fix of a tag without a digest" 1 "$(pin_images env FAKE_DIGEST= "${pin_fix[@]}")"
expect_in "the message about a tag without a digest" "The tag nextcloud:35.0.4-apache has no digest to pin" "${WORK}/log"
expect "the file after every fix that failed" "$(pin_of 34.0.4)" "$(cat "${pins}")"
# The script says what it can't work with.
expect "pin-images.sh with an argument that isn't one" 2 "$(pin_images bash tests/e2e/pin-images.sh --write)"
expect_in "the usage of pin-images.sh" "Usage: bash tests/e2e/pin-images.sh [--check]" "${WORK}/log"
printf '<info></info>\n' >"${pinning}/appinfo/info.xml"
expect "pin-images.sh without a range of versions" 1 "$(pin_images "${pin_check[@]}")"
expect_in "the message without a range of versions" "appinfo/info.xml names no range of Nextcloud versions" "${WORK}/log"

## canary.sh

# In a copy of the script, with a fake of run.sh and fakes of curl, gpg and Docker in front
# of PATH: the newest release is 35.0.4, or FAKE_RELEASED, and the image that canary.sh
# builds holds 36.0.0. FAKE_PRERELEASES names the packages of the folder of prereleases, and
# FAKE_SIGNATURE the key that signed the package, none for a signature that isn't valid.
canary="${WORK}/canary"
mkdir -p "${canary}/tests/e2e" "${canary}/bin"
cp "${SCRIPT_DIR}/canary.sh" "${canary}/tests/e2e/canary.sh"
# shellcheck disable=SC2016 # the fake expands them, not this script
echo 'echo "Tested ${NEXTCLOUD_IMAGE}, ignoring max-version: ${E2E_IGNORE_MAX_VERSION:-0}"' >"${canary}/tests/e2e/run.sh"
cat >"${canary}/bin/curl" <<'SCRIPT'
#!/usr/bin/env bash
url="${*: -1}"
while [[ "$1" != --output ]]; do shift; done
echo "curl ${url}" >>"${FAKE_DOCKER_LOG}"
if [[ "${url}" == */prereleases/ ]]; then
	for package in ${FAKE_PRERELEASES}; do
		printf '<a href="nextcloud-%s.tar.bz2">nextcloud-%s.tar.bz2</a> <a href="nextcloud-%s.tar.bz2.asc">asc</a>\n' "${package}" "${package}" "${package}"
	done >"$2"
else
	echo "${url}" >"$2"
	touch -d 2026-12-18T00:00:00Z "$2"
fi
SCRIPT
cat >"${canary}/bin/gpg" <<'SCRIPT'
#!/usr/bin/env bash
if [[ " $* " == *" --verify "* && -n "${FAKE_SIGNATURE}" ]]; then
	echo "[GNUPG:] VALIDSIG ${FAKE_SIGNATURE} 2026-12-18 1797552000 0 4 0 1 10 00 ${FAKE_SIGNATURE}"
fi
SCRIPT
printf '#!/usr/bin/env bash\n' >"${canary}/bin/gpgconf"
cat >"${canary}/bin/docker" <<'SCRIPT'
#!/usr/bin/env bash
echo "docker $1 $2" >>"${FAKE_DOCKER_LOG}"
case "$1" in
	build) cat >/dev/null ;;
	run) [[ " $* " == *" coming:test "* ]] && echo 36.0.0 || echo "${FAKE_RELEASED:-35.0.4}" ;;
esac
SCRIPT
chmod +x "${canary}/bin/"*
release_key="$(sed -n 's/^RELEASE_KEY="\(.*\)"$/\1/p' "${SCRIPT_DIR}/canary.sh")"

# Runs canary.sh with the fakes and the variables given, and prints its exit status.
run_canary() {
	local status=0
	: >"${WORK}/docker.log"
	: >"${WORK}/output"
	(PATH="${canary}/bin:${PATH}" FAKE_DOCKER_LOG="${WORK}/docker.log" GITHUB_OUTPUT="${WORK}/output" CANARY_IMAGE=coming:test \
		FAKE_PRERELEASES="" FAKE_SIGNATURE="${release_key}" env "$@" bash "${canary}/tests/e2e/canary.sh" >"${WORK}/log" 2>&1) || status=$?
	echo "${status}"
}
# The package that canary.sh downloaded.
coming_package() {
	sed -n 's/^curl .*\/\(.*\)\.tar\.bz2$/\1/p' "${WORK}/docker.log"
}

expect "canary.sh with prereleases of the next major version" 0 \
	"$(run_canary FAKE_PRERELEASES="36.0.0rc1 36.0.0beta12 36.0.0rc2 35.0.5rc3 36.0.0beta2")"
expect "the newest release candidate, before every beta" nextcloud-36.0.0rc2 "$(coming_package)"
expect_in "the test of the coming Nextcloud" "Tested coming:test, ignoring max-version: 1" "${WORK}/log"
expect "the coming version for the issue" "version=Nextcloud 36.0.0 (nextcloud-36.0.0rc2.tar.bz2 of 2026-12-18)" "$(cat "${WORK}/output")"
expect "canary.sh with betas alone" 0 "$(run_canary FAKE_PRERELEASES="36.0.0beta2 36.0.0beta12")"
expect "the newest beta, by its number" nextcloud-36.0.0beta12 "$(coming_package)"
expect "canary.sh with prereleases of the released version alone" 0 "$(run_canary FAKE_PRERELEASES="35.0.0rc1 35.0.5rc3")"
expect "the daily build without a prerelease of a newer version" latest-master "$(coming_package)"
expect "canary.sh once the next major version is out" 0 "$(run_canary FAKE_RELEASED=36.0.0 FAKE_PRERELEASES="36.0.0rc2")"
expect "the daily build once the next major version is out" latest-master "$(coming_package)"
for signature in "" 0000000000000000000000000000000000000000; do
	expect "canary.sh with a package signed by ${signature:-nobody}" 1 "$(run_canary FAKE_SIGNATURE="${signature}")"
	expect_in "the message about the signature of the package" "carries no valid signature of the release key ${release_key}." "${WORK}/log"
	expect "the image of a package signed by ${signature:-nobody}" 0 "$(grep --count '^docker build ' "${WORK}/docker.log" || true)"
	expect "the test of a package signed by ${signature:-nobody}" 0 "$(grep --count '^Tested ' "${WORK}/log" || true)"
done

## package.sh and upgrade.sh up to Docker

# package.sh packs the files that Git tracks, without what a .nextcloudignore leaves
# out, in its folder and below it, as krankerl does, with the content of the checkout,
# and the version that upgrade.sh gives it.
app="${WORK}/app"
mkdir -p "${app}/appinfo" "${app}/lib" "${app}/docs" "${app}/demo" "${app}/tests/e2e"
cp "${SCRIPT_DIR}/package.sh" "${SCRIPT_DIR}/upgrade.sh" "${app}/tests/e2e/"
cat >"${app}/appinfo/info.xml" <<'XML'
<info>
	<id>paperless_unified_search</id>
	<version>1.0.0</version>
	<repository type="git">https://github.com/o/r.git</repository>
</info>
XML
printf '<?php\n' >"${app}/lib/Kept.php"
printf '<?php\n' >"${app}/lib/Left.php"
printf 'Committed.\n' >"${app}/lib/changed.txt"
printf 'Deleted.\n' >"${app}/lib/deleted.txt"
printf '# The documentation.\n' >"${app}/docs/index.md"
printf '*\n' >"${app}/demo/.nextcloudignore"
printf 'services: {}\n' >"${app}/demo/compose.yaml"
printf '/docs\n/tests\n/lib/Left.php\n.nextcloudignore\n' >"${app}/.nextcloudignore"
git init --quiet "${app}"
git -C "${app}" add --all
git -C "${app}" commit --quiet --message "The app"
printf 'Not yet committed.\n' >"${app}/lib/changed.txt"
rm "${app}/lib/deleted.txt"
printf 'Untracked.\n' >"${app}/lib/untracked.txt"
package_status=0
bash "${app}/tests/e2e/package.sh" "${WORK}/package.tar.gz" 1.0.1 >"${WORK}/package.log" 2>&1 || package_status=$?
expect "package.sh" 0 "${package_status}"
expect "the files of the package" "paperless_unified_search/appinfo/info.xml paperless_unified_search/lib/Kept.php paperless_unified_search/lib/changed.txt" \
	"$(tar -tzf "${WORK}/package.tar.gz" | grep --invert-match '/$' | LC_ALL=C sort | paste -s -d ' ')"
expect "a change not yet committed in the package" "Not yet committed." \
	"$(tar -xzOf "${WORK}/package.tar.gz" paperless_unified_search/lib/changed.txt)"
tar -xzOf "${WORK}/package.tar.gz" paperless_unified_search/appinfo/info.xml >"${WORK}/info.xml"
expect_in "the version of the package" "<version>1.0.1</version>" "${WORK}/info.xml"
expect_in "the files that package.sh names" "Packed 3 files of the checkout as version 1.0.1 into " "${WORK}/package.log"
package_status=0
bash "${app}/tests/e2e/package.sh" "${WORK}/package.tar.gz" next >"${WORK}/package.log" 2>&1 || package_status=$?
expect "package.sh with a version that isn't one" 2 "${package_status}"
expect_in "the message about a version that isn't one" "next is no version of the app" "${WORK}/package.log"

# upgrade.sh up to Docker, with fakes of curl and gh in front of PATH: a release whose
# signature openssl makes with a certificate of its own, served for every URL by the end
# of the URL, and through the API of GitHub with a token by .github/download.sh, and a
# fake Docker that stops it at the start of Nextcloud.
if command -v openssl >/dev/null 2>&1; then
	release="${WORK}/release"
	fakes="${WORK}/upgrade-bin"
	mkdir -p "${release}" "${fakes}" "${app}/.github"
	# Untracked, so that the package of the checkout leaves it out.
	cp "${SCRIPT_DIR}/../../.github/download.sh" "${app}/.github/download.sh"
	cat >"${fakes}/curl" <<'SCRIPT'
#!/usr/bin/env bash
url="${*: -1}"
output=""
redirect=0
while (($# > 0)); do
	case "$1" in
		--output) output="$2" && shift ;;
		--write-out) redirect=1 && shift ;;
	esac
	shift
done
echo "curl ${url}" >>"${FAKE_DOCKER_LOG}"
if ((redirect == 1)); then
	printf '%s %s' "${FAKE_LATEST_STATUS:-302}" "${FAKE_LATEST:-}"
	exit 0
fi
# FAKE_DOWNLOAD_FAIL names an asset whose download GitHub fails with a 504.
if [[ "${url##*/}" == "${FAKE_DOWNLOAD_FAIL:-}" ]]; then
	echo "curl: (22) The requested URL returned error: 504" >&2
	exit 22
fi
if [[ ! -f "${FAKE_RELEASE}/${url##*/}" ]]; then
	echo "curl: (22) The requested URL returned error: 404" >&2
	exit 22
fi
cp "${FAKE_RELEASE}/${url##*/}" "${output}"
SCRIPT
	# The API of GitHub answers the last release as FAKE_LATEST names it, or with the
	# status FAKE_LATEST_STATUS; the assets and their digests are the files of the
	# release, and FAKE_API_STATUS fails every other call of the API.
	cat >"${fakes}/gh" <<'SCRIPT'
#!/usr/bin/env bash
echo "gh $*" >>"${FAKE_DOCKER_LOG}"
# A passing error of GitHub: while FAKE_API_FLAKY names a file, the first call of the API
# whose arguments hold the text of the file fails, with the body of the error on stdout as
# gh writes it.
if [[ "$1" == api && -n "${FAKE_API_FLAKY:-}" && -f "${FAKE_API_FLAKY}" && "$*" == *"$(cat "${FAKE_API_FLAKY}")"* ]]; then
	rm -f "${FAKE_API_FLAKY}"
	echo '{"message": "Bad Gateway"}'
	echo "gh: Server Error (HTTP 502)" >&2
	exit 1
fi
case "$1 $2" in
	"api repos/o/r/releases/latest")
		if [[ "${FAKE_LATEST_STATUS:-302}" != 302 ]]; then
			echo "gh: Server Error (HTTP ${FAKE_LATEST_STATUS})" >&2
			exit 1
		elif [[ "${FAKE_LATEST:-}" != */releases/tag/* ]]; then
			echo "gh: Not Found (HTTP 404)" >&2
			exit 1
		fi
		echo "${FAKE_LATEST##*/releases/tag/}"
		exit 0
		;;
	"api "*)
		if [[ -n "${FAKE_API_STATUS:-}" ]]; then
			echo "gh: Server Error (HTTP ${FAKE_API_STATUS})" >&2
			exit 1
		fi
		filter="${*: -1}"
		if [[ "${filter}" == *'select(.name == "'* ]]; then
			name="${filter#*select(.name == \"}"
			name="${name%%\"*}"
			if [[ -f "${FAKE_RELEASE}/${name}" ]]; then
				echo "sha256:$(sha256sum "${FAKE_RELEASE}/${name}" | cut -d ' ' -f 1)"
			fi
		else
			ls "${FAKE_RELEASE}"
		fi
		exit 0
		;;
	"release download")
		while (($# > 0)); do
			case "$1" in
				--pattern) name="$2" && shift ;;
				--output) output="$2" && shift ;;
			esac
			shift
		done
		# FAKE_DOWNLOAD_FAIL names an asset whose download GitHub refuses the token for.
		if [[ "${name}" == "${FAKE_DOWNLOAD_FAIL:-}" ]]; then
			echo "HTTP 401: Bad credentials (https://api.github.com/repos/o/r/releases/assets/1)" >&2
			exit 1
		fi
		cp "${FAKE_RELEASE}/${name}" "${output}"
		exit 0
		;;
esac
echo "gh cache ${XDG_CACHE_HOME:-}" >>"${FAKE_DOCKER_LOG}"
exit "${FAKE_GH_STATUS:-0}"
SCRIPT
	# The pauses between the tries of the API take no time here, and show in the log.
	cat >"${fakes}/sleep" <<'SCRIPT'
#!/usr/bin/env bash
echo "sleep $*" >>"${FAKE_DOCKER_LOG}"
SCRIPT
	cat >"${fakes}/docker" <<'SCRIPT'
#!/usr/bin/env bash
echo "docker $*" >>"${FAKE_DOCKER_LOG}"
if [[ " $* " == *" up "* ]]; then
	echo "The fake Docker starts no Nextcloud." >&2
	exit 1
fi
SCRIPT
	chmod +x "${fakes}/curl" "${fakes}/gh" "${fakes}/docker" "${fakes}/sleep"
	# The certificate of the app, and one of another app; Git Bash would take /CN= for a path.
	certificate() {
		MSYS2_ARG_CONV_EXCL='/CN=' openssl req -x509 -newkey rsa:2048 -nodes -days 1 -subj "/CN=$1" \
			-keyout "${WORK}/$1.key" -out "${WORK}/$1.crt" >/dev/null 2>&1
	}
	certificate paperless_unified_search
	certificate another_app
	# The release, which supports Nextcloud 33 to 35.
	mkdir -p "${WORK}/packed/paperless_unified_search/appinfo"
	printf '<info>\n\t<dependencies>\n\t\t<nextcloud min-version="33" max-version="35"/>\n\t</dependencies>\n</info>\n' \
		>"${WORK}/packed/paperless_unified_search/appinfo/info.xml"
	tar -C "${WORK}/packed" -czf - paperless_unified_search >"${release}/paperless_unified_search.tar.gz"
	openssl dgst -sha512 -sign "${WORK}/paperless_unified_search.key" \
		-out "${release}/paperless_unified_search.tar.gz.sig" "${release}/paperless_unified_search.tar.gz"
	cp "${WORK}/paperless_unified_search.crt" "${release}/paperless_unified_search.crt"
	printf '{}\n' >"${release}/provenance.sigstore.json"
	# Runs upgrade.sh with the fakes and prints its exit status.
	upgrade() {
		local status=0
		: >"${WORK}/docker.log"
		(cd "${app}" && PATH="${fakes}:${PATH}" DOCKER_BIN="${fakes}/docker" FAKE_DOCKER_LOG="${WORK}/docker.log" \
			FAKE_RELEASE="${release}" FAKE_LATEST="https://github.com/o/r/releases/tag/v1.0.0" GH_TOKEN='' \
			NEXTCLOUD_IMAGE=nextcloud:35-apache "$@" bash tests/e2e/upgrade.sh >"${WORK}/log" 2>&1) || status=$?
		echo "${status}"
	}

	expect "upgrade.sh up to Docker" 1 "$(upgrade env XDG_CACHE_HOME="${WORK}/shared-cache")"
	expect_in "the release that upgrade.sh upgrades from" "The release to upgrade from: v1.0.0" "${WORK}/log"
	expect_in "the next patch version, as the checkout names the version of the release" "its package upgrades the release to 1.0.1." "${WORK}/log"
	expect_in "the signature of the release" "The signature of paperless_unified_search.tar.gz matches the certificate of the app at the App Store." "${WORK}/log"
	expect_in "the provenance of the release" "/paperless_unified_search.tar.gz --repo o/r --signer-workflow o/r/.github/workflows/build-release.yml --bundle " "${WORK}/docker.log"
	# gh keeps the trusted root of Sigstore in a cache, which the upgrades that run-all.sh
	# starts at the same time would share otherwise; there gh attestation verify fails at
	# random, as the flaky-test bot found (#290). Each upgrade takes a cache of its own.
	gh_cache="$(sed -n 's/^gh cache //p' "${WORK}/docker.log")"
	expect "the cache of gh of the upgrade alone" gh-cache "${gh_cache##*/}"
	expect "the cache of gh that the upgrades share" "" "$(grep --fixed-strings "${WORK}/shared-cache" <<<"${gh_cache}" || true)"
	expect "the cache of gh after the upgrade" absent "$([[ -e "${gh_cache}" ]] && echo present || echo absent)"
	# Beside the upgrade, the tests of the versions run on for minutes and need the disk
	# that the files of its Nextcloud take, also on a runner of GitHub (#290).
	expect "upgrade.sh on a runner of GitHub" 1 "$(upgrade env RUNNER_ENVIRONMENT=github-hosted)"
	expect "the containers of the upgrade removed on a runner of GitHub" \
		"docker compose --project-name paperless_unified_search_upgrade --file ${app}/tests/e2e/compose.yaml down --volumes --remove-orphans --timeout 0" \
		"$(tail -n 1 "${WORK}/docker.log")"
	# With a token, as in the CI, the lookup and the downloads go through the API of
	# GitHub, which kept working when its pages of the releases failed requests without a
	# token (#346).
	expect "upgrade.sh with a token" 1 "$(upgrade env GITHUB_ACTIONS=true GH_TOKEN=e2e-only-token)"
	expect_in "the release that the API names" "The release to upgrade from: v1.0.0" "${WORK}/log"
	expect_in "the download through the API" "gh release download v1.0.0 --repo o/r --pattern paperless_unified_search.tar.gz --output " "${WORK}/docker.log"
	expect_in "the digest of the download" "paperless_unified_search.tar.gz of o/r v1.0.0 is downloaded and has its sha256." "${WORK}/log"
	expect_in "the provenance through the API" "gh release download v1.0.0 --repo o/r --pattern provenance.sigstore.json --output " "${WORK}/docker.log"
	expect_in "the signature of the release through the API" "The signature of paperless_unified_search.tar.gz matches the certificate of the app at the App Store." "${WORK}/log"
	expect "the pages of the release with a token" 0 "$(grep --count --fixed-strings 'curl https://github.com/o/r/releases' "${WORK}/docker.log" || true)"
	expect_in "the start of Nextcloud with a token" "docker compose --project-name paperless_unified_search_upgrade --file ${app}/tests/e2e/compose.yaml up " "${WORK}/docker.log"
	expect "upgrade.sh with a token and without a release" 0 "$(upgrade env GITHUB_ACTIONS=true GH_TOKEN=e2e-only-token FAKE_LATEST=https://github.com/o/r/releases)"
	expect_in "the notice of the API without a release" "The upgrade test is skipped: o/r has no release yet to upgrade from." "${WORK}/log"
	expect "a second try after the 404 of a repository without a release" 0 "$(grep --count '^sleep ' "${WORK}/docker.log" || true)"
	expect "upgrade.sh when the API fails the lookup" 1 "$(upgrade env GITHUB_ACTIONS=true GH_TOKEN=e2e-only-token FAKE_LATEST_STATUS=502)"
	expect_in "the message about the failed lookup" "GitHub's API answered the request for the last release of o/r with: gh: Server Error (HTTP 502); run the test again later." "${WORK}/log"
	expect "the tries of the lookup that fails" 3 "$(grep --count --fixed-strings 'gh api repos/o/r/releases/latest' "${WORK}/docker.log" || true)"
	expect "the pauses between the tries of the lookup" "sleep 5 sleep 10" "$(grep '^sleep ' "${WORK}/docker.log" | paste -s -d ' ')"
	# A passing 502 of the API, as on the day of an outage, costs a second try, not the run.
	echo releases/latest >"${WORK}/flaky"
	expect "upgrade.sh after a passing error of the API" 1 "$(upgrade env GITHUB_ACTIONS=true GH_TOKEN=e2e-only-token FAKE_API_FLAKY="${WORK}/flaky")"
	expect_in "the release after a second try of the lookup" "The release to upgrade from: v1.0.0" "${WORK}/log"
	expect_in "the start of Nextcloud after a passing error of the API" "docker compose --project-name paperless_unified_search_upgrade --file ${app}/tests/e2e/compose.yaml up " "${WORK}/docker.log"
	expect "the pause before the second try" "sleep 5" "$(grep '^sleep ' "${WORK}/docker.log" | paste -s -d ' ')"
	echo '.assets[].name' >"${WORK}/flaky"
	expect "upgrade.sh after a passing error of the API for the assets" 1 "$(upgrade env GITHUB_ACTIONS=true GH_TOKEN=e2e-only-token E2E_UPGRADE_FROM=v1.0.0 FAKE_API_FLAKY="${WORK}/flaky")"
	expect "the tries of the assets" 2 "$(grep --count --fixed-strings 'gh api repos/o/r/releases/tags/v1.0.0 --jq .assets[].name' "${WORK}/docker.log" || true)"
	expect_in "the provenance after a passing error of the API" "gh release download v1.0.0 --repo o/r --pattern provenance.sigstore.json --output " "${WORK}/docker.log"
	# A token outside of GitHub Actions, as many a developer exports one, leaves the
	# download to curl, which needs no gh, timeout or sha256sum.
	expect "upgrade.sh with a token outside of GitHub Actions" 1 "$(upgrade env GH_TOKEN=e2e-only-token)"
	expect_in "the pages of the release outside of GitHub Actions" "curl https://github.com/o/r/releases" "${WORK}/docker.log"
	expect "the API outside of GitHub Actions" 0 "$(grep --count --fixed-strings 'gh api ' "${WORK}/docker.log" || true)"
	expect "upgrade.sh with a token, when the API fails the release" 1 "$(upgrade env GITHUB_ACTIONS=true GH_TOKEN=e2e-only-token E2E_UPGRADE_FROM=v1.0.0 FAKE_API_STATUS=404)"
	expect_in "the message about the release that the API fails" "GitHub's API knows no release v1.0.0 of o/r." "${WORK}/log"
	expect "Docker when the API fails the release" 0 "$(grep --count '^docker ' "${WORK}/docker.log" || true)"
	expect "upgrade.sh with a token, when the API fails the assets" 1 "$(upgrade env GITHUB_ACTIONS=true GH_TOKEN=e2e-only-token E2E_UPGRADE_FROM=v1.0.0 FAKE_API_STATUS=502)"
	expect_in "the message about the assets that the API fails" "GitHub's API didn't name the assets of the release v1.0.0 of o/r: gh: Server Error (HTTP 502); run the test again later." "${WORK}/log"
	# A download that fails says why, and that the asset could not be downloaded: only a
	# release without the asset has none.
	expect "upgrade.sh when GitHub fails the download of the release" 1 "$(upgrade env FAKE_DOWNLOAD_FAIL=paperless_unified_search.tar.gz)"
	expect_in "the message about the failed download" "The asset paperless_unified_search.tar.gz of the release v1.0.0 of o/r could not be downloaded: curl: (22) The requested URL returned error: 504; run the test again later." "${WORK}/log"
	expect "a missing asset after a failed download" 0 "$(grep --count --fixed-strings 'has no asset' "${WORK}/log" || true)"
	expect "upgrade.sh with a token, when GitHub refuses the download of the signature" 1 \
		"$(upgrade env GITHUB_ACTIONS=true GH_TOKEN=e2e-only-token FAKE_DOWNLOAD_FAIL=paperless_unified_search.tar.gz.sig)"
	expect_in "the message about the refused download" "The asset paperless_unified_search.tar.gz.sig of the release v1.0.0 of o/r could not be downloaded: paperless_unified_search.tar.gz.sig of o/r v1.0.0 can't be downloaded: HTTP 401: Bad credentials" "${WORK}/log"
	expect "a missing asset after a refused download" 0 "$(grep --count --fixed-strings 'has no asset' "${WORK}/log" || true)"
	expect "upgrade.sh when GitHub fails the download of the provenance" 1 "$(upgrade env FAKE_DOWNLOAD_FAIL=provenance.sigstore.json)"
	expect_in "the message about the failed download of the provenance" "The provenance.sigstore.json of v1.0.0 could not be downloaded: curl: (22) The requested URL returned error: 504; run the test again later." "${WORK}/log"
	expect "Docker when GitHub fails the download of the provenance" 0 "$(grep --count '^docker ' "${WORK}/docker.log" || true)"
	expect "upgrade.sh with a token, when GitHub refuses the download of the provenance" 1 \
		"$(upgrade env GITHUB_ACTIONS=true GH_TOKEN=e2e-only-token FAKE_DOWNLOAD_FAIL=provenance.sigstore.json)"
	expect_in "the message about the refused download of the provenance" "The provenance.sigstore.json of v1.0.0 could not be downloaded: provenance.sigstore.json of o/r v1.0.0 can't be downloaded: HTTP 401: Bad credentials" "${WORK}/log"
	expect "upgrade.sh with KEEP_E2E=1" 1 "$(upgrade env KEEP_E2E=1)"
	expect_in "the containers of the upgrade kept with KEEP_E2E=1" "Upgrade environment kept at http://127.0.0.1:18182" "${WORK}/log"
	expect "the removal of the containers with KEEP_E2E=1" 1 "$(grep --count --fixed-strings ' down --volumes ' "${WORK}/docker.log" || true)"
	expect_in "the package of the checkout" "Packed 3 files of the checkout as version 1.0.1 into " "${WORK}/log"
	expect_in "the start of Nextcloud after the checks" "docker compose --project-name paperless_unified_search_upgrade --file ${app}/tests/e2e/compose.yaml up " "${WORK}/docker.log"
	expect "upgrade.sh with a checkout newer than the release" 1 "$(upgrade env E2E_UPGRADE_FROM=v0.9.0)"
	expect_in "the version of the checkout, newer than the release" "its package upgrades the release to 1.0.0." "${WORK}/log"
	expect "the lookup of the last release with E2E_UPGRADE_FROM" 0 "$(grep --count --fixed-strings 'releases/latest' "${WORK}/docker.log" || true)"
	expect "upgrade.sh without a release" 0 "$(upgrade env FAKE_LATEST=https://github.com/o/r/releases)"
	expect_in "the notice without a release" "The upgrade test is skipped: o/r has no release yet to upgrade from." "${WORK}/log"
	expect "Docker without a release" 0 "$(grep --count '^docker ' "${WORK}/docker.log" || true)"
	# A lookup that GitHub refuses, such as with a 429, fails rather than skip the test.
	expect "upgrade.sh when GitHub refuses the lookup of the last release" 1 "$(upgrade env FAKE_LATEST_STATUS=429 FAKE_LATEST=)"
	expect_in "the message about the refused lookup" "GitHub answered the request for the last release of o/r with HTTP 429, not with a redirect" "${WORK}/log"
	expect "upgrade.sh with a redirect elsewhere" 1 "$(upgrade env FAKE_LATEST=https://github.com/login)"
	expect "Docker when GitHub refuses the lookup" 0 "$(grep --count '^docker ' "${WORK}/docker.log" || true)"
	# A Nextcloud that the release doesn't support, as the pull request of the upstream
	# bot for a new version meets: app:enable would refuse the release, so the test skips.
	expect "upgrade.sh on a Nextcloud newer than the release supports" 0 "$(upgrade env NEXTCLOUD_IMAGE=nextcloud:36-apache)"
	expect_in "the notice about a newer Nextcloud" "The upgrade test is skipped: v1.0.0 supports Nextcloud 33 to 35, not 36." "${WORK}/log"
	expect "Docker on a Nextcloud newer than the release supports" 0 "$(grep --count '^docker ' "${WORK}/docker.log" || true)"
	expect "upgrade.sh on a Nextcloud older than the release supports" 0 "$(upgrade env NEXTCLOUD_IMAGE=nextcloud:32.0.1-apache)"
	expect_in "the notice about an older Nextcloud" "supports Nextcloud 33 to 35, not 32." "${WORK}/log"
	expect "upgrade.sh with an image without a version" 1 "$(upgrade env NEXTCLOUD_IMAGE=nextcloud:apache)"
	expect_in "the message about an image without a version" "The image nextcloud:apache names no major version of Nextcloud" "${WORK}/log"
	# Without NEXTCLOUD_IMAGE, the image of compose.yaml, pinned by its digest.
	# shellcheck disable=SC2016 # the text of compose.yaml, with its variable unexpanded
	printf 'services:\n  nextcloud:\n    image: ${NEXTCLOUD_IMAGE:-nextcloud:34.0.2-apache@sha256:0123}\n' >"${app}/tests/e2e/compose.yaml"
	expect "upgrade.sh with the image of compose.yaml" 1 "$(upgrade env NEXTCLOUD_IMAGE=)"
	expect_in "the major version of the image of compose.yaml" "v1.0.0 supports Nextcloud 33 to 35, 34 among them." "${WORK}/log"
	rm "${app}/tests/e2e/compose.yaml"
	expect "upgrade.sh with a tag that isn't one" 1 "$(upgrade env E2E_UPGRADE_FROM=latest)"
	expect_in "the message about a tag that isn't one" "latest is no tag of a release, such as v1.1.1." "${WORK}/log"
	expect "upgrade.sh with the provenance refused" 1 "$(upgrade env FAKE_GH_STATUS=1)"
	expect_in "the message about the provenance" "paperless_unified_search.tar.gz of v1.0.0 has no valid provenance of build-release.yml of o/r." "${WORK}/log"
	expect "Docker with the provenance refused" 0 "$(grep --count '^docker ' "${WORK}/docker.log" || true)"
	mv "${release}/provenance.sigstore.json" "${WORK}/provenance.sigstore.json"
	expect "upgrade.sh with a release without provenance" 1 "$(upgrade env)"
	expect_in "the notice about a release without provenance" "The release v1.0.0 has no provenance.sigstore.json" "${WORK}/log"
	expect "upgrade.sh with a token and a release without provenance" 1 "$(upgrade env GITHUB_ACTIONS=true GH_TOKEN=e2e-only-token)"
	expect_in "the notice of the API about a release without provenance" "The release v1.0.0 has no provenance.sigstore.json" "${WORK}/log"
	expect "the download of a provenance that the release lacks" 0 "$(grep --count --fixed-strings -- '--pattern provenance.sigstore.json' "${WORK}/docker.log" || true)"
	mv "${WORK}/provenance.sigstore.json" "${release}/provenance.sigstore.json"
	cp "${WORK}/another_app.crt" "${release}/paperless_unified_search.crt"
	expect "upgrade.sh with the certificate of another app" 1 "$(upgrade env)"
	expect_in "the message about the certificate of another app" "is not the one of the app paperless_unified_search" "${WORK}/log"
	cp "${WORK}/paperless_unified_search.crt" "${release}/paperless_unified_search.crt"
	printf 'Changed.\n' >>"${release}/paperless_unified_search.tar.gz"
	expect "upgrade.sh with a release that its signature doesn't match" 1 "$(upgrade env)"
	expect_in "the message about the signature" "The signature of paperless_unified_search.tar.gz of v1.0.0 doesn't match the certificate of the app at the App Store." "${WORK}/log"
	expect "Docker with a release that its signature doesn't match" 0 "$(grep --count '^docker ' "${WORK}/docker.log" || true)"
	rm "${release}/paperless_unified_search.tar.gz.sig"
	expect "upgrade.sh with a release without its signature" 1 "$(upgrade env)"
	expect_in "the message about the missing signature" "The release v1.0.0 of o/r has no asset paperless_unified_search.tar.gz.sig" "${WORK}/log"
	expect "upgrade.sh with a token and a release without its signature" 1 "$(upgrade env GITHUB_ACTIONS=true GH_TOKEN=e2e-only-token)"
	expect_in "the message of the API about the missing signature" "The release v1.0.0 of o/r has no asset paperless_unified_search.tar.gz.sig" "${WORK}/log"
	expect "the download of a signature that the release lacks" 0 "$(grep --count --fixed-strings -- '--pattern paperless_unified_search.tar.gz.sig' "${WORK}/docker.log" || true)"
else
	echo "openssl is not installed here; the CI tests upgrade.sh up to Docker."
fi

## The issues of the weekly runs

# The lines of a job of a workflow, into job.yml.
workflow_job() {
	awk -v job="  $2:" '
		$0 == job { inside = 1; next }
		inside && /^  [^ #]/ { exit }
		inside
	' "${SCRIPT_DIR}/../../.github/workflows/$1" >"${WORK}/job.yml"
}

# The script of the step of a job by its name, in job.yml or in the file that the second
# argument names, as GitHub runs it: the lines of the block of its run:, without the
# indentation of the block and without the empty lines after it, before the next job.
step_script() {
	awk -v step="      - name: $1" '
		$0 == step { inside = 1; next }
		inside && !block && /^      - / { exit }
		inside && !block && /^ +run: \|$/ { block = 1; next }
		block {
			if ($0 ~ /^ *$/) { blank = blank "\n"; next }
			match($0, /^ */)
			if (!indent) { indent = RLENGTH }
			if (RLENGTH < indent) { exit }
			printf "%s%s\n", blank, substr($0, indent + 1)
			blank = ""
		}
	' "${2:-${WORK}/job.yml}"
}

# The script of the step "Open, update or close the issue" of the job in job.yml.
job_script() {
	step_script "Open, update or close the issue"
}

# The items of the first folded value of a key in job.yml, such as the hosts of
# allowed-endpoints: >-, on one line.
folded_value() {
	awk -v key="$1:" '
		!inside && $1 == key && $2 == ">-" { inside = 1; match($0, /^ */); indent = RLENGTH; next }
		inside {
			match($0, /^ */)
			if (RLENGTH <= indent || $0 ~ /^ *$/) { exit }
			printf "%s%s", separator, $1
			separator = " "
		}
		END { print "" }
	' "${WORK}/job.yml"
}

# The value of a key of the step of a job by its name, in job.yml or in the file that the
# third argument names, such as its id: or its timeout-minutes:.
step_value() {
	awk -v step="      - name: $1" -v key="        $2: " '
		$0 == step { inside = 1; next }
		inside && /^      - / { exit }
		inside && index($0, key) == 1 { print substr($0, length(key) + 1); exit }
	' "${3:-${WORK}/job.yml}"
}

# The steps of the job in job.yml, on one line: the name of each, or the action of one
# without a name, without its version.
job_steps() {
	sed -n -e 's/^      - name: //p' -e 's/^      - uses: \([^@]*\)@.*/\1/p' "${WORK}/job.yml" |
		awk '{ printf "%s%s", separator, $0; separator = "; " } END { print "" }'
}

# The steps of the job in job.yml that run on always(), failure() or cancelled() without
# asking that the step "Make sure that Harden-Runner blocks" didn't stop the job, on one
# line, besides the wait for Docker, which reaches no host. An if: that folds over lines
# counts with all of them.
unguarded_steps() {
	awk '
		function check() {
			if (name != "Wait until Harden-Runner has removed Docker" &&
				condition ~ /always\(\)|failure\(\)|cancelled\(\)/ &&
				index(condition, "steps.blocks.outcome != \047failure\047") == 0) {
				printf "%s%s", separator, name
				separator = "; "
			}
			condition = ""
		}
		/^      - / { check(); name = $0; sub(/^      - (name|uses): /, "", name); folded = 0; next }
		/^        if: / { condition = substr($0, 13); folded = 1; next }
		folded && /^          / { condition = condition " " $0; next }
		{ folded = 0 }
		END { check(); print "" }
	' "${WORK}/job.yml"
}

# The jobs of a workflow that may write issues, on one line.
issue_jobs() {
	awk '
		/^  [a-z][a-z-]*:$/ { job = substr($1, 1, length($1) - 1) }
		/^      issues: write$/ { printf "%s%s", separator, job; separator = " " }
		END { print "" }
	' "${SCRIPT_DIR}/../../.github/workflows/$1"
}

# The jobs of a workflow that use a secret, such as the private key of the release app,
# on one line.
secret_jobs() {
	awk '
		/^  [a-z][a-z-]*:$/ { job = substr($1, 1, length($1) - 1) }
		/\$\{\{ *secrets\./ && job != last { printf "%s%s", separator, job; separator = " "; last = job }
		END { print "" }
	' "${SCRIPT_DIR}/../../.github/workflows/$1"
}

# The jobs of a workflow whose token may write anything, such as issues or pull
# requests, on one line.
write_jobs() {
	awk '
		/^  [a-z][a-z-]*:$/ { job = substr($1, 1, length($1) - 1) }
		/^      [a-z-]+: write( |$)/ && job != last { printf "%s%s", separator, job; separator = " "; last = job }
		END { print "" }
	' "${SCRIPT_DIR}/../../.github/workflows/$1"
}

# The jobs of a workflow whose Harden-Runner blocks, on one line.
blocking_jobs() {
	awk '
		/^  [a-z][a-z-]*:$/ { job = substr($1, 1, length($1) - 1) }
		/^          egress-policy: block$/ { printf "%s%s", separator, job; separator = " " }
		END { print "" }
	' "${SCRIPT_DIR}/../../.github/workflows/$1"
}

# The workflows of the project itself, which .github/blueprint/owned.txt doesn't list, as
# the blueprint doesn't keep them current, on one line.
project_workflows() {
	local workflow
	for workflow in "${SCRIPT_DIR}/../../.github/workflows/"*.yml; do
		if ! grep --quiet --fixed-strings --line-regexp ".github/workflows/${workflow##*/}" \
			"${SCRIPT_DIR}/../../.github/blueprint/owned.txt"; then
			printf '%s\n' "${workflow##*/}"
		fi
	done | awk '{ printf "%s%s", separator, $0; separator = " " } END { print "" }'
}

# The versions of Harden-Runner of a workflow that differ from the one given, on one line.
other_harden_runners() {
	awk -v pin="$2" '
		sub(/^ *uses: step-security\/harden-runner@/, "") && $0 != pin && !seen[$0]++ {
			printf "%s%s", separator, $0
			separator = "; "
		}
		END { print "" }
	' "${SCRIPT_DIR}/../../.github/workflows/$1"
}

# A job that holds a token that may write, of the workflow and by the name of the first
# two arguments: Harden-Runner blocks every host but those of the third, and the job has
# no sudo and no Docker that could take the block away. It stops when Harden-Runner
# doesn't block, as in an outage of GitHub, and then waits until Harden-Runner lets its
# hosts through, with the same scripts as the jobs of the blueprint that block, so that
# a fix of them reaches this job as well; the fourth argument names its steps. The job
# ends within seconds, before Harden-Runner has removed Docker with apt-get in the
# background, and would then hang until its time limit: it waits for that last, as the
# jobs of the blueprint do.
expect_blocks() {
	local workflow="$1" job="$2" hosts="$3" steps="$4"
	workflow_job "${workflow}" "${job}"
	expect "${job}: its steps" "${steps}" "$(job_steps)"
	expect "${job}: the policy of Harden-Runner" block "$(sed -n 's/^          egress-policy: //p' "${WORK}/job.yml")"
	expect "${job}: without sudo and Docker" true "$(sed -n 's/^          disable-sudo-and-containers: //p' "${WORK}/job.yml")"
	expect "${job}: the hosts that Harden-Runner lets through" "${hosts}" "$(folded_value allowed-endpoints)"
	expect "${job}: the hosts that it waits for" "$(folded_value allowed-endpoints)" "$(folded_value HOSTS)"
	expect "${job}: the id of its step \"Make sure that Harden-Runner blocks\"" blocks \
		"$(step_value "Make sure that Harden-Runner blocks" id)"
	expect "${job}: the time limit of its step \"Make sure that Harden-Runner blocks\", the same as in after-checks.yml" \
		"$(step_value "Make sure that Harden-Runner blocks" timeout-minutes "${SCRIPT_DIR}/../../.github/workflows/after-checks.yml")" \
		"$(step_value "Make sure that Harden-Runner blocks" timeout-minutes)"
	step_script "Make sure that Harden-Runner blocks" >"${WORK}/blocks.sh"
	expect "${job}: the script of its step \"Make sure that Harden-Runner blocks\", the same as in after-checks.yml (copy it from there)" \
		true "$(cmp -s "${WORK}/blocks.sh" "${WORK}/blueprint-blocks.sh" && echo true || echo false)"
	expect "${job}: the time limit of the wait" 4 "$(step_value "Wait until Harden-Runner lets the hosts through" timeout-minutes)"
	step_script "Wait until Harden-Runner lets the hosts through" >"${WORK}/wait.sh"
	expect "${job}: the script of its step \"Wait until Harden-Runner lets the hosts through\", the same as in after-checks.yml (copy it from there)" \
		true "$(cmp -s "${WORK}/wait.sh" "${WORK}/blueprint-wait.sh" && echo true || echo false)"
	step_script "Wait until Harden-Runner has removed Docker" >"${WORK}/docker.sh"
	expect "${job}: the script of its step \"Wait until Harden-Runner has removed Docker\", the same as in after-checks.yml (copy it from there)" \
		true "$(cmp -s "${WORK}/docker.sh" "${WORK}/blueprint-docker.sh" && echo true || echo false)"
	expect "${job}: its step \"Wait until Harden-Runner has removed Docker\" runs always" "always()" \
		"$(step_value "Wait until Harden-Runner has removed Docker" if)"
	# A step that runs after a failure would run with every host open once the step
	# "Make sure that Harden-Runner blocks" stopped the job, so it asks
	# steps.blocks.outcome != 'failure' as well, as the jobs of the blueprint do.
	expect "${job}: its steps that run after a failure without asking whether Harden-Runner blocks" "" \
		"$(unguarded_steps)"
	expect "${job}: the version of Harden-Runner, the same as in after-checks.yml" \
		"$(sed -n 's/^ *uses: step-security\/harden-runner@//p' "${SCRIPT_DIR}/../../.github/workflows/after-checks.yml" | head -n 1)" \
		"$(sed -n 's/^ *uses: step-security\/harden-runner@//p' "${WORK}/job.yml")"
	expect "${workflow}: the telemetry of gh" '"false"' "$(sed -n 's/^  *GH_TELEMETRY: //p' "${SCRIPT_DIR}/../../.github/workflows/${workflow}")"
}

# Whether GitHub runs the job in job.yml, by the if: of the job, for an event, the
# result of the job that it needs and a branch: true or false. GitHub reports a job
# that reaches its time limit as cancelled.
job_runs() {
	local event="$1" result="$2" branch="$3" condition
	condition="$(sed -n -E "/^    if: >-\$/,/^    [^ ]/ {
		/^      / {
			s|always\(\)|'always' == 'always'|
			s|github\.event_name|'${event}'|g
			s|github\.ref_name|'${branch}'|g
			s|github\.event\.repository\.default_branch|'main'|g
			s|needs\.[a-z]+\.result|'${result}'|g
			p
		}
	}" "${WORK}/job.yml")"
	if eval "[[ ${condition//$'\n'/ } ]]"; then
		echo true
	else
		echo false
	fi
}

mkdir -p "${WORK}/runner"
cat >"${fake}/bin/gh" <<'SCRIPT'
#!/usr/bin/env bash
# A fake of the GitHub CLI: it notes each call and lists FAKE_ISSUE as the open issue.
echo "$*" >>"${FAKE_GH_LOG}"
if [[ "$1 $2" == "issue list" ]]; then
	echo "${FAKE_ISSUE:-}"
fi
SCRIPT
chmod +x "${fake}/bin/gh"

run_url=https://github.com/run/7
issue_md="${WORK}/runner/issue.md"

# Runs the script of the job with a fake gh, with the environment that the job gives
# it and the result of the job that it needs as the arguments, and prints its exit
# status.
report() {
	local status=0
	: >"${WORK}/gh.log"
	rm -f "${issue_md}"
	(PATH="${fake}/bin:${PATH}" FAKE_GH_LOG="${WORK}/gh.log" RUNNER_TEMP="${WORK}/runner" \
		GH_TOKEN=fake GH_REPO=Dennis-Otto/paperless-unified-search \
		TITLE="${title}" RUN_URL="${run_url}" FAILED="" VERSIONS="" VERSION="" \
		"$@" bash "${WORK}/issue.sh" >"${WORK}/log" 2>&1) || status=$?
	echo "${status}"
}

# What each of the four jobs does, in its own words: the workflow and the job; the title
# of its issue; the comment that closes it; how a comment on it and a new issue start;
# and what they then say about a run that fails and one that runs out of time.
expect_issue_job() {
	local workflow="$1" job="$2" closed="$4" still="$5" weekly="$6" failed="$7" out_of_time="$8"
	local event result branch runs
	title="$3"
	workflow_job "${workflow}" "${job}"
	job_script >"${WORK}/issue.sh"
	expect "the script of the job ${job} of ${workflow}" true \
		"$(grep --quiet --fixed-strings 'gh issue create' "${WORK}/issue.sh" && echo true || echo false)"
	expect "the title of the issue of ${job}" "${title}" "$(sed -n 's/^ *TITLE: //p' "${WORK}/job.yml")"

	# The job holds a token that may write issues and reaches the API of GitHub alone,
	# with gh, as Harden-Runner recorded it in the weekly runs.
	expect_blocks "${workflow}" "${job}" api.github.com:443 \
		"Block every host that the job doesn't need; Make sure that Harden-Runner blocks; Wait until Harden-Runner lets the hosts through; Open, update or close the issue; Wait until Harden-Runner has removed Docker"

	expect "${job}: a failed run without an open issue" 0 "$(report env RESULT=failure)"
	expect_in "${job}: the search for the open issue" \
		"issue list --state open --search in:title \"${title}\"" "${WORK}/gh.log"
	expect "${job}: the new issue" "issue create --title ${title} --body-file ${issue_md}" "$(tail -n 1 "${WORK}/gh.log")"
	expect "${job}: the first line of the new issue" "${weekly} ${failed}: ${run_url}" "$(head -n 1 "${issue_md}")"
	expect_in "${job}: the last paragraph of the new issue" "closes this issue once" "${issue_md}"
	expect "${job}: a failed run with an open issue" 0 "$(report env RESULT=failure FAKE_ISSUE=12)"
	expect "${job}: the comment about a failed run" "issue comment 12 --body ${still} ${failed}: ${run_url}" \
		"$(tail -n 1 "${WORK}/gh.log")"

	expect "${job}: a run out of time without an open issue" 0 "$(report env RESULT=cancelled)"
	expect "${job}: the new issue about a run out of time" "issue create --title ${title} --body-file ${issue_md}" \
		"$(tail -n 1 "${WORK}/gh.log")"
	expect "${job}: the first line of the new issue about a run out of time" "${weekly} ${out_of_time}: ${run_url}" \
		"$(head -n 1 "${issue_md}")"
	expect "${job}: a run out of time with an open issue" 0 "$(report env RESULT=cancelled FAKE_ISSUE=12)"
	expect "${job}: the comment about a run out of time" "issue comment 12 --body ${still} ${out_of_time}: ${run_url}" \
		"$(tail -n 1 "${WORK}/gh.log")"

	expect "${job}: a run that passes with an open issue" 0 "$(report env RESULT=success FAKE_ISSUE=12)"
	expect "${job}: the issue closed by a run that passes" \
		"issue close 12 --reason completed --comment ${closed}: ${run_url}" "$(tail -n 1 "${WORK}/gh.log")"
	expect "${job}: a run that passes without an open issue" 0 "$(report env RESULT=success)"
	expect "${job}: the calls of gh of a run that passes without an open issue" 1 "$(wc -l <"${WORK}/gh.log" | tr -d ' ')"

	# Only the weekly run takes a cancelled job for its time limit: whoever starts a run
	# by hand may cancel it. A pull request and a push never report.
	while read -r event result branch runs; do
		expect "${job}: whether it runs after ${result} in a ${event} on ${branch}" "${runs}" \
			"$(job_runs "${event}" "${result}" "${branch}")"
	done <<'CASES'
schedule success main true
schedule failure main true
schedule cancelled main true
schedule skipped main false
workflow_dispatch success main true
workflow_dispatch failure main true
workflow_dispatch cancelled main false
workflow_dispatch skipped main false
workflow_dispatch success other false
workflow_dispatch failure other false
pull_request success 12/merge false
pull_request failure 12/merge false
pull_request cancelled 12/merge false
pull_request skipped 12/merge false
push success main false
push failure main false
push cancelled main false
CASES
}

# The steps of the jobs of the blueprint that block, which the jobs here repeat.
step_script "Make sure that Harden-Runner blocks" \
	"${SCRIPT_DIR}/../../.github/workflows/after-checks.yml" >"${WORK}/blueprint-blocks.sh"
expect "the step \"Make sure that Harden-Runner blocks\" in after-checks.yml" true \
	"$(grep --quiet --fixed-strings '/home/agent/agent.status' "${WORK}/blueprint-blocks.sh" && echo true || echo false)"
step_script "Wait until Harden-Runner lets the hosts through" \
	"${SCRIPT_DIR}/../../.github/workflows/after-checks.yml" >"${WORK}/blueprint-wait.sh"
expect "the step \"Wait until Harden-Runner lets the hosts through\" in after-checks.yml" true \
	"$(grep --quiet --fixed-strings 'curl' "${WORK}/blueprint-wait.sh" && echo true || echo false)"
step_script "Wait until Harden-Runner has removed Docker" \
	"${SCRIPT_DIR}/../../.github/workflows/after-checks.yml" >"${WORK}/blueprint-docker.sh"
expect "the step \"Wait until Harden-Runner has removed Docker\" in after-checks.yml" true \
	"$(grep --quiet --fixed-strings 'pgrep' "${WORK}/blueprint-docker.sh" && echo true || echo false)"
# Every job that may write issues is one of those that expect_issue_job checks.
expect "the jobs of e2e.yml that may write issues" "nextcloud-issue paperless-issue coming-issue" "$(issue_jobs e2e.yml)"
expect "the jobs of demo.yml that may write issues" demo-issue "$(issue_jobs demo.yml)"
# Every job that uses a secret is one of those that expect_blocks checks.
expect "the jobs of e2e.yml that use a secret" "" "$(secret_jobs e2e.yml)"
expect "the jobs of demo.yml that use a secret" animation-pull-request "$(secret_jobs demo.yml)"
# The jobs of the visual check: the check itself runs the code of the pull request with
# Docker, so it may only read and only records its traffic; the job that comments is the
# one that may write.
expect "the jobs of visual.yml that may write" "" "$(write_jobs visual.yml)"
expect "the jobs of visual.yml that use a secret" "" "$(secret_jobs visual.yml)"
expect "the jobs of visual-comment.yml that may write" comment "$(write_jobs visual-comment.yml)"
expect "the jobs of visual-comment.yml that use a secret" "" "$(secret_jobs visual-comment.yml)"
# Every job of the project's own workflows that blocks is one of those that expect_blocks
# checks, and every such workflow is one of these.
expect "the workflows of the project itself" "demo.yml e2e.yml visual-comment.yml visual.yml" "$(project_workflows)"
expect "the jobs of e2e.yml that block" "nextcloud-issue paperless-issue coming-issue" "$(blocking_jobs e2e.yml)"
expect "the jobs of demo.yml that block" "animation-pull-request demo-issue" "$(blocking_jobs demo.yml)"
expect "the jobs of visual.yml that block" "" "$(blocking_jobs visual.yml)"
expect "the jobs of visual-comment.yml that block" comment "$(blocking_jobs visual-comment.yml)"
# Every Harden-Runner of the project's own workflows is the one of after-checks.yml. The
# blueprint moves it ahead of Renovate when a release fixes a hang (its decisions 0088 and
# 0123): v2.22.3 left GitHub's DNS experiment in place when StepSecurity answered with
# 429, and a job that blocked without sudo hung until its time limit. Renovate moves
# every workflow at once, an update of the blueprint only its own.
harden_runner="$(awk 'sub(/^ *uses: step-security\/harden-runner@/, "") { print; exit }' \
	"${SCRIPT_DIR}/../../.github/workflows/after-checks.yml")"
expect "the Harden-Runner of after-checks.yml, by the commit of its tag" true \
	"$([[ "${harden_runner}" =~ ^[0-9a-f]{40}\ \#\ v[0-9] ]] && echo true || echo false)"
for workflow in $(project_workflows); do
	expect "${workflow}: the versions of Harden-Runner other than the one of after-checks.yml (${harden_runner})" "" \
		"$(other_harden_runners "${workflow}" "${harden_runner}")"
done
# other_harden_runners names each other version once.
expect "the other versions of Harden-Runner of after-checks.yml" "" \
	"$(other_harden_runners after-checks.yml "${harden_runner}")"
expect "the other versions of Harden-Runner, each once" "${harden_runner}" \
	"$(other_harden_runners after-checks.yml "0000000000000000000000000000000000000000 # v0.0.0")"
# unguarded_steps finds a step that runs after a failure without asking whether
# Harden-Runner blocks, with its if: on one line or folded, and by its action when it has
# no name.
cat >"${WORK}/job.yml" <<'YAML'
    steps:
      - name: Make sure that Harden-Runner blocks
        id: blocks
      - name: Explain the failure
        if: failure()
      - name: Report the result
        if: >-
          always() &&
          steps.blocks.outcome != 'failure'
      - name: Tell the maintainers
        if: >-
          !cancelled() &&
          github.event_name == 'schedule'
      - uses: actions/upload-artifact@0000000000000000000000000000000000000000 # v7.0.2
        if: ${{ always() }}
      - name: Upload the logs
        if: always() && steps.blocks.outcome != 'failure'
      - name: Wait until Harden-Runner has removed Docker
        if: always()
YAML
expect "the steps that run after a failure without asking whether Harden-Runner blocks" \
	"Explain the failure; Tell the maintainers; actions/upload-artifact@0000000000000000000000000000000000000000 # v7.0.2" \
	"$(unguarded_steps)"

expect_issue_job e2e.yml nextcloud-issue "A supported Nextcloud release breaks the app" \
	"The end-to-end tests pass again against every supported Nextcloud version" \
	"The end-to-end tests still" "The weekly end-to-end tests" \
	"stop before they test a version of Nextcloud" \
	"run out of time or are cancelled before they end"
# The versions that broke, from the outputs of run-all.sh.
broken="Nextcloud 34 (34.0.1, failed), Nextcloud 35 (35.0.1, timed out)"
expect "a failed run with versions that broke" 0 "$(report env RESULT=failure FAILED="${broken}" VERSIONS="34 35")"
expect_in "the run and the versions that broke in the new issue" \
	"The weekly end-to-end tests fail against ${broken}: ${run_url}" "${issue_md}"
expect_in "the command for the versions in the new issue" 'E2E_IMAGES=floating E2E_VERSIONS="34 35" bash tests/e2e/run-all.sh' "${issue_md}"
expect_in "the paragraph after the command in the new issue" "The job adds every further failed run here" "${issue_md}"
expect "a failed run with versions that broke and an open issue" 0 \
	"$(report env RESULT=failure FAILED="${broken}" FAKE_ISSUE=12)"
expect "the comment with the versions that broke" \
	"issue comment 12 --body The end-to-end tests still fail against ${broken}: ${run_url}" \
	"$(tail -n 1 "${WORK}/gh.log")"
expect "a failed run without versions that broke" 0 "$(report env RESULT=failure)"
expect_in "the command without versions in the new issue" "\`E2E_IMAGES=floating bash tests/e2e/run-all.sh\` runs the same tests locally" "${issue_md}"

expect_issue_job e2e.yml paperless-issue "Paperless-ngx breaks the app" \
	"The contract tests pass again against every line of Paperless-ngx" \
	"The contract tests still" "The weekly contract tests" \
	"fail against a real Paperless-ngx" \
	"run out of time against a real Paperless-ngx or are cancelled before they end"

expect_issue_job e2e.yml coming-issue "The coming Nextcloud breaks the app" \
	"The end-to-end tests pass again against the coming Nextcloud" \
	"The end-to-end tests still" "The weekly end-to-end tests" \
	"fail against the coming Nextcloud, which the job could not set up" \
	"run out of time against the coming Nextcloud or are cancelled before they end"
# The version that the canary found, an output of canary.sh, once it got that far.
coming="Nextcloud 35.0.0 RC1"
expect "a failed run with the coming version" 0 "$(report env RESULT=failure VERSION="${coming}")"
expect "the first line of the new issue with the coming version" \
	"The weekly end-to-end tests fail against ${coming}: ${run_url}" "$(head -n 1 "${issue_md}")"
expect "a run out of time with the coming version" 0 "$(report env RESULT=cancelled VERSION="${coming}" FAKE_ISSUE=12)"
expect "the comment about a run out of time with the coming version" \
	"issue comment 12 --body The end-to-end tests still run out of time against ${coming} or are cancelled before they end: ${run_url}" \
	"$(tail -n 1 "${WORK}/gh.log")"
expect "a run that passes with the coming version" 0 "$(report env RESULT=success VERSION="${coming}" FAKE_ISSUE=12)"
expect "the issue closed with the coming version" \
	"issue close 12 --reason completed --comment The end-to-end tests pass again against ${coming}: ${run_url}" \
	"$(tail -n 1 "${WORK}/gh.log")"

expect_issue_job demo.yml demo-issue "The demo breaks" \
	"The demo runs again" \
	"The demo still" "The weekly run of the demo" \
	"fails" \
	"runs out of time or is cancelled before it ends"

# The job that keeps the pull request of the animation of the demo holds the private key
# of the release app, whose token may write the contents of the repository. It reaches
# GitHub alone, as Harden-Runner recorded it in the runs of 2 and 9 November 2026: the
# API, with gh and the token, github.com, with the checkout, and the receiver of the
# results, with the artifact, whose file comes from GitHub's blob storage, which
# Harden-Runner lets through from GitHub's meta whatever a job names.
expect_blocks demo.yml animation-pull-request \
	"api.github.com:443 github.com:443 results-receiver.actions.githubusercontent.com:443" \
	"Block every host that the job doesn't need; Make sure that Harden-Runner blocks; Wait until Harden-Runner lets the hosts through; actions/checkout; Fetch the animation that the job demo kept; Create a token of the release app; Open, update or close the pull request of the animation; Wait until Harden-Runner has removed Docker"

# The job that writes the comment of the visual check holds a token that may write pull
# requests. It reaches the API of GitHub alone, with gh, for the pull request, the
# artifact of the check and the comment, as Harden-Runner recorded it in its runs of 9
# November 2026, whose artifact came from GitHub's blob storage, which Harden-Runner lets
# through from GitHub's meta whatever a job names.
expect_blocks visual-comment.yml comment api.github.com:443 \
	"Block every host that the job doesn't need; Make sure that Harden-Runner blocks; Wait until Harden-Runner lets the hosts through; Write the comment from the report of the check; Wait until Harden-Runner has removed Docker"

## The room on the disk of a runner

# The step of the job nextcloud that makes room before the tests, as GitHub runs it, with
# fakes of df and sudo: it deletes the toolchains that the job doesn't use only on a disk
# with less than 20 GB free, where the tests ran out of space (#290).
workflow_job e2e.yml nextcloud
awk '
	/^      - name: Make room on a runner with a small disk$/ { step = 1; next }
	step && !block && /^ +run: \|$/ { block = 1; next }
	block {
		if ($0 ~ /^ *$/) { print ""; next }
		match($0, /^ */)
		if (!indent) { indent = RLENGTH }
		if (RLENGTH < indent) { exit }
		print substr($0, indent + 1)
	}
' "${WORK}/job.yml" >"${WORK}/room.sh"
room="${WORK}/room-bin"
mkdir -p "${room}"
cat >"${room}/df" <<'SCRIPT'
#!/usr/bin/env bash
echo "Filesystem 1048576-blocks Used Available Capacity Mounted on"
echo "/dev/root 74000 0 ${FAKE_FREE} 50% /"
SCRIPT
cat >"${room}/sudo" <<'SCRIPT'
#!/usr/bin/env bash
echo "sudo $*" >>"${FAKE_SUDO_LOG}"
SCRIPT
chmod +x "${room}/df" "${room}/sudo"
# Runs the step with FAKE_FREE MB free on the disk and prints its exit status.
make_room() {
	local status=0
	: >"${WORK}/sudo.log"
	(PATH="${room}:${PATH}" FAKE_SUDO_LOG="${WORK}/sudo.log" FAKE_FREE="$1" \
		bash -e "${WORK}/room.sh" >"${WORK}/log" 2>&1) || status=$?
	echo "${status}"
}
expect "the step that makes room on a small disk" 0 "$(make_room 15000)"
expect "the toolchains removed on a small disk" \
	"sudo rm -rf /usr/local/lib/android /usr/share/dotnet /opt/ghc /usr/local/.ghcup /opt/hostedtoolcache/CodeQL" \
	"$(cat "${WORK}/sudo.log")"
expect_in "the free space before and after on a small disk" "The disk had 14 GB free, and has 14 GB without the toolchains that the job doesn't use." "${WORK}/log"
expect "the step on a large disk" 0 "$(make_room 80000)"
expect "the toolchains on a large disk" "" "$(cat "${WORK}/sudo.log")"
expect_in "the free space on a large disk" "The disk has 78 GB free, enough for the tests." "${WORK}/log"
expect "the step on a disk of exactly 20 GB" 0 "$(make_room 20480)"
expect "the toolchains on a disk of exactly 20 GB" "" "$(cat "${WORK}/sudo.log")"
expect "the step when df names no free space" 0 "$(make_room "")"
expect "the toolchains when df names no free space" "" "$(cat "${WORK}/sudo.log")"
expect_in "the message when df names no free space" "df names no free space of the disk, so the step leaves it as it is." "${WORK}/log"

## The journal of the mock

# run.sh checks which requests reached the mock right after the answer of Nextcloud,
# such as the date filter of a search. Docker copies the output of a container into its
# log a moment later, and the mock writes each request into its journal before its
# answer leaves, so the journal already holds the request that the answer is for (#94).
python=""
for candidate in python3 python py; do
	if "${candidate}" -c 'import sys; sys.exit(sys.version_info < (3, 9))' >/dev/null 2>&1; then
		python="${candidate}"
		break
	fi
done
if [[ -n "${python}" ]]; then
	# Prints the file that the mock writes its journal to, and then the journal right
	# after each answer: one with documents and one to a wrong token; then what the mock
	# says of the account of each of its tokens. Python on Windows ends its lines with
	# CR LF. -B leaves the checkout without a cache of bytecode.
	"${python}" -B - "${SCRIPT_DIR}" "${WORK}/requests.log" 2>&1 <<'PYTHON' | tr -d '\r' >"${WORK}/journal" || true
import json
import sys
import threading
import urllib.error
import urllib.request
from http.server import ThreadingHTTPServer

sys.path.insert(0, sys.argv[1])
import mock_server  # noqa: E402

print(mock_server.REQUESTS)
mock_server.REQUESTS = sys.argv[2]
open(mock_server.REQUESTS, "w").close()


class Quiet(mock_server.Handler):
    def log_message(self, message, *args):
        pass


server = ThreadingHTTPServer(("127.0.0.1", 0), Quiet)
threading.Thread(target=server.serve_forever, daemon=True).start()
opener = urllib.request.build_opener(urllib.request.ProxyHandler({}))
for path, token in (
    ("/api/documents/?query=mobiletest&fields=id&created__date__gte=2026-08-01", mock_server.TOKEN),
    ("/api/documents/?query=mobiletest&fields=id", "wrong"),
):
    request = urllib.request.Request(
        f"http://127.0.0.1:{server.server_port}{path}", headers={"Authorization": f"Token {token}"}
    )
    try:
        opener.open(request).read()
    except urllib.error.HTTPError as error:
        error.read()
    with open(mock_server.REQUESTS, encoding="utf-8") as journal:
        print(journal.read(), end="")
for token in (mock_server.TOKEN, mock_server.DETAILS_TOKEN, mock_server.SUPERUSER_TOKEN):
    request = urllib.request.Request(
        f"http://127.0.0.1:{server.server_port}/api/ui_settings/", headers={"Authorization": f"Token {token}"}
    )
    answer = json.loads(opener.open(request).read())
    print(f"account superuser={answer['user']['is_superuser']} staff={answer['user']['is_staff']} {','.join(answer['permissions'])}")
server.shutdown()
PYTHON
	journal="$(head -n 1 "${WORK}/journal")"
	expect "the journal of the mock in its tmpfs" /tmp/requests.log "${journal}"
	expect "run.sh reads the journal of the mock" 1 "$(grep --count --fixed-strings "cat ${journal}" "${SCRIPT_DIR}/run.sh")"
	expect "the journal of the mock right after each answer" \
		"GET /api/documents/?query=mobiletest&fields=id&created__date__gte=2026-08-01 HTTP/1.1 200|GET /api/documents/?query=mobiletest&fields=id&created__date__gte=2026-08-01 HTTP/1.1 200|GET /api/documents/?query=mobiletest&fields=id HTTP/1.1 401" \
		"$(tail -n +2 "${WORK}/journal" | grep --invert-match '^account ' | paste -s -d "|")"
	expect "the accounts of the tokens of the mock, as /api/ui_settings/ names them" \
		"account superuser=False staff=False view_document,view_correspondent,view_documenttype,view_tag,view_note,view_user,view_uisettings|account superuser=False staff=False view_document,view_correspondent,view_documenttype,view_tag,view_note,view_user,view_uisettings,view_customfield|account superuser=True staff=True add_document,change_document,delete_document,view_document,view_correspondent,view_documenttype,view_tag,view_user,view_uisettings,view_customfield" \
		"$(grep '^account ' "${WORK}/journal" | paste -s -d "|")"
else
	echo "Python 3.9 or newer is not installed here; the CI tests the journal of the mock."
fi

## The manager of Renovate for the pins

# Renovate moves the lines of nextcloud-images.txt only while its manager finds them, and
# no check fails when it stops: the pins would just stay old. So the pattern of the
# manager must find each pin of the file, with its release and digest, and nothing else.
if [[ -n "${python}" ]]; then
	"${python}" -B - "${SCRIPT_DIR}/../../.github/renovate.json5" "${SCRIPT_DIR}/nextcloud-images.txt" >"${WORK}/renovate" 2>&1 <<'PYTHON' || true
import json
import re
import sys

config = open(sys.argv[1], encoding="utf-8").read()
pattern = re.search(
    r'managerFilePatterns: \["/\^tests/e2e/nextcloud-images\\\\\.txt\$/"\],\s+matchStrings: \[\s+("[^\n]+"),', config
)
# JavaScript names a group (?<name>...). Renovate takes the pattern with the flag g alone,
# so ^ holds only at the start of the file, as here without re.MULTILINE.
expression = json.loads(pattern.group(1)).replace("(?<", "(?P<")
text = open(sys.argv[2], encoding="utf-8").read()
pins = [line for line in text.splitlines() if line and not line.startswith("#")]
found = [
    f"{match['depName']}:{match['currentValue']}@{match['currentDigest']}"
    for match in re.finditer(expression, text)
]
print("same" if found == pins and pins else f"the file pins {pins}, but Renovate finds {found}")
PYTHON
	expect "the pins that the manager of Renovate finds" same "$(tr -d '\r' <"${WORK}/renovate")"
else
	echo "Python 3.9 or newer is not installed here; the CI tests the manager of Renovate."
fi

## The comparison of the mock with Paperless

# The contract tests send the requests of the app to a real Paperless and to the mock, and
# parity.py fails on each difference in the form of their answers. Here the mock plays both,
# and one of them is changed in the way that Paperless or the mock could drift: each line
# names the points that the comparison finds. Prints a line "name: points" per change.
if [[ -n "${python}" ]]; then
	"${python}" -B - "${SCRIPT_DIR}" "${WORK}/requests.log" 2>&1 <<'PYTHON' | tr -d '\r' >"${WORK}/parity" || true
import dataclasses
import json
import sys
import threading
from http.server import ThreadingHTTPServer

sys.path.insert(0, sys.argv[1])
import mock_server  # noqa: E402
import parity  # noqa: E402

mock_server.REQUESTS = sys.argv[2]
ACCEPT = "application/json; version=9"
FIELDS = {
    "SEARCH_FIELDS": "id,title,created,correspondent,document_type,tags,owner,__search_hit__",
    "RECENT_FIELDS": "id,title,added,correspondent,document_type,tags,owner",
    "OWNER_FIELDS": "id,owner,tags",
    "LISTED_FIELDS": "id,title,created,correspondent,document_type,tags,owner",
    "DETAILS_FIELDS": "id,title,created,correspondent,document_type,tags,owner,archive_serial_number,custom_fields",
    "NUMBERED_FIELDS": "id,title,created,correspondent,document_type,tags,owner,archive_serial_number",
    "LINKED_FIELDS": "id,title,owner,tags",
    "NEW_FIELDS": "id,title,owner,added",
    "MATCH_FIELDS": "id",
    "NAMES_CHECK_FIELDS": "id,correspondent,document_type,tags",
}


class Quiet(mock_server.Handler):
    def log_message(self, message, *args):
        pass


class Changed(Quiet):
    """The mock with the changes of the current line of this test."""

    answer = staticmethod(lambda status, payload: (status, payload))
    text = staticmethod(lambda body: body)
    headers = {}

    def _json(self, status, payload):
        super()._json(*Changed.answer(status, payload))

    def _send(self, status, content_type, body):
        super()._send(status, content_type, Changed.text(body) if status == 403 and content_type.startswith("text/html") else body)

    def send_header(self, name, value):
        value = Changed.headers.get(name, value)
        if value is not None:
            super().send_header(name, value)


def serve(handler):
    server = ThreadingHTTPServer(("127.0.0.1", 0), handler)
    threading.Thread(target=server.serve_forever, daemon=True).start()
    return dataclasses.replace(parity.MOCK, origin=f"http://127.0.0.1:{server.server_port}")


MOCK, CHANGED = serve(Quiet), serve(Changed)


def compare(line="3"):
    return parity.compare(line, CHANGED, MOCK, ACCEPT, FIELDS)


def results(change):
    """An answer with this change of each result."""

    def answer(status, payload):
        for result in payload.get("results", []):
            change(result)
        return status, payload

    return answer


def excerpts(change):
    """An answer with this change of the excerpt of each result."""

    def on_result(result):
        if "__search_hit__" in result:
            result["__search_hit__"]["highlights"] = change(result["__search_hit__"]["highlights"])

    return results(on_result)


def renamed(result):
    if "title" in result:
        result["subject"] = result.pop("title")


def moved(status, payload):
    if payload.get("next"):
        payload["next"] = "/api/documents/?page=2"
    return status, payload


def uncorrected(status, payload):
    payload.pop("corrected_query", None)
    return status, payload


def emptied(status, payload):
    if "results" in payload:
        payload["results"] = []
    return status, payload


def refused(status, payload):
    return (403 if status == 401 else status), payload


def report(name, *, answer=None, text=None, headers=None):
    Changed.answer = staticmethod(answer or (lambda status, payload: (status, payload)))
    Changed.text = staticmethod(text or (lambda body: body))
    Changed.headers = headers or {}
    points = sorted({found.point for found in compare().differences})
    print(f"{name}: {','.join(points) or 'none'}")


report("same")
report("type", answer=results(lambda result: result.update(id=str(result["id"]))))
report("paged", answer=results(lambda result: result.get("title", "").startswith("Page test") and result.update(id=str(result["id"]))))
report("date", answer=results(lambda result: "created" in result and result.update(created="2026-08-12T00:00:00+02:00")))
report("rename", answer=results(renamed))
report("users", answer=results(lambda result: result.pop("is_staff", None)))
report("removed", answer=uncorrected)
report("link", answer=moved)
report("markup", answer=excerpts(lambda text: text.replace("<b>", "<mark>").replace("</b>", "</mark>")))
report("entity", answer=excerpts(lambda text: text.replace("&#x27;", "&apos;")))
report("status", answer=refused)
report("words", text=lambda body: b"Forbidden")
report("media", headers={"Content-Type": "application/problem+json"})
report("no version", headers={"X-Version": None})
report("new line", headers={"X-Version": "4.0.0"})
report("new release", headers={"X-Version": "3.4.2"})
report("new api", headers={"X-Api-Version": "11"})
# What a document lacks, in the one server or the other, is no difference.
report("no tags", answer=results(lambda result: "tags" in result and result.update(tags=[])))
report("no correspondent", answer=results(lambda result: "correspondent" in result and result.update(correspondent=None)))
report("nothing found", answer=emptied)


# Paperless-ngx 2, as it differs from the mock.
def line_two(status, payload):
    payload.pop("display_count", None)
    # It scores no document of a search that it orders by a field; here none at all.
    for result in payload.get("results", []):
        if "__search_hit__" in result:
            result["__search_hit__"]["score"] = None
        # As a copy: both servers of this test send the notes of the same documents.
        if "notes" in result:
            result["notes"] = [{name: value for name, value in note.items() if name != "format"} for note in result["notes"]]
    return excerpts(lambda text: text.replace("<b>", '<span class="match term0">').replace("</b>", "</span>").replace("&quot;", '"').replace("&#x27;", "'"))(status, payload)


Changed.answer = staticmethod(line_two)
Changed.text = staticmethod(lambda body: body)
Changed.headers = {"X-Version": "2.20.15", "X-Api-Version": "9"}
comparison = compare("2")
print(f"line 2 known: {len(comparison.known)} of {len(parity.KNOWN['2'])}")
print(f"line 2 differences: {len(comparison.differences)}")
print(f"line 2 requests: {comparison.asked}")

# A list of known differences can't go stale: the same comparison with the mock on both sides.
Changed.answer = staticmethod(lambda status, payload: (status, payload))
Changed.headers = {}
comparison = compare("2")
print("stale: " + ",".join(sorted(found.point for found in comparison.differences)))

# The table of the differences in the summary of the job.
Changed.answer = staticmethod(refused)
print("first row: " + compare().table().splitlines()[4])
Changed.answer = staticmethod(lambda status, payload: (status, payload))
print(f"no table: [{compare().table()}]")

# null stands for a value that a document lacks, but only where it may lack one.
print(f"null beside a value: {parity.agree({'a whole number'}, {parity.NULL}, True)}")
print(f"null beside no field: {parity.agree({parity.ABSENT}, {parity.NULL}, True)}")
print(f"another type beside null: {parity.agree({'a text', parity.NULL}, {'a whole number'}, True)}")
print(f"null in a field that has to have a value: {parity.agree({'a whole number'}, {parity.NULL}, False)}")

# What the mock answers now, as Paperless does: a version of the API that it doesn't know,
# without naming its own, whatever the token, and an excerpt only in a search.
status, headers, _ = parity.send(parity.Ask("", "/api/documents/", {"fields": "id"}, token="wrong"), MOCK, parity.NEWER_ACCEPT)
print(f"unknown version: {status} {headers.get('X-Version')}")
status, _, body = parity.send(parity.Ask("", "/api/documents/", {"fields": "id,__search_hit__", "page_size": 1}), MOCK, ACCEPT)
print(f"excerpt of a list: {'__search_hit__' in json.loads(body)['results'][0]}")

# The journal of the mock at the end of run.sh: every request of the app is one that the
# comparison sends as well, or a part of one, whatever its values and the order of its
# parameters. Not what the set-up of the search account changes, nor what the tests ask.
JOURNAL = [
    "GET /health HTTP/1.1 200",
    "GET /api/documents/?query=mobiletest&page=1&page_size=25&fields=id HTTP/1.1 200",
    "GET /api/documents/?fields=id&page_size=25&page=2&tags__id__in=8&query=pagetest HTTP/1.1 200",
    "GET /api/documents/?query=mobiletest&created__date__gte=2026-08-27&page=1&page_size=25&fields=id HTTP/1.1 200",
    "GET /api/tags/?id__in=1%2C4&page_size=2 HTTP/1.1 200",
    "GET /api/ui_settings/ HTTP/1.1 200",
    "POST /api/bulk_edit_objects/ HTTP/1.1 200",
    "POST /e2e/documents HTTP/1.1 201",
    "DELETE /api/users/5/ HTTP/1.1 204",
]
print(f"journal of compared requests: {parity.uncompared(JOURNAL)}")
UNCOMPARED = [
    "GET /api/documents/?query=a&archived=1&page=1 HTTP/1.1 200",
    "GET /api/documents/?query=b&archived=0&page=2 HTTP/1.1 200",
    "GET /api/documents/?text=a&more_like_id=1 HTTP/1.1 400",
    "GET /api/storage_paths/ HTTP/1.1 404",
]
print(f"journal of other requests: {'|'.join(parity.uncompared(JOURNAL + UNCOMPARED))}")
PYTHON
	parity_says() {
		sed -n "s/^$1: //p" "${WORK}/parity"
	}
	expect "the mock and itself" none "$(parity_says same)"
	expect "a field of another type" "results[].id" "$(parity_says type)"
	expect "a field of another type in the documents of the paging checks" "results[].id" "$(parity_says paged)"
	expect "a date that became a moment" "results[].created" "$(parity_says date)"
	expect "a renamed field" "results[].subject,results[].title" "$(parity_says rename)"
	expect "a field that a user of Paperless lost" "results[].is_staff" "$(parity_says users)"
	expect "a field that a search no longer sends" corrected_query "$(parity_says removed)"
	expect "another form of the link to the next page" next "$(parity_says link)"
	expect "other markup of an excerpt" "results[].__search_hit__.highlights, its markup" "$(parity_says markup)"
	expect "another entity in an excerpt" "results[].__search_hit__.highlights, its entities" "$(parity_says entity)"
	expect "another status for a wrong token" status "$(parity_says status)"
	expect "other words for a refused document" body "$(parity_says words)"
	expect "another media type" "media type" "$(parity_says media)"
	expect "an answer that names no version" "header X-Version" "$(parity_says 'no version')"
	expect "a new line of Paperless" "header X-Version" "$(parity_says 'new line')"
	expect "a new release of the same line, which is no difference" none "$(parity_says 'new release')"
	expect "a new version of the API" "header X-Api-Version" "$(parity_says 'new api')"
	expect "documents without tags, which is no difference" none "$(parity_says 'no tags')"
	expect "documents without a correspondent, which is no difference" none "$(parity_says 'no correspondent')"
	expect "no results, which say nothing about their form" none "$(parity_says 'nothing found')"
	expect "every known difference of Paperless-ngx 2 seen" "7 of 7" "$(parity_says 'line 2 known')"
	expect "no other difference of Paperless-ngx 2" 0 "$(parity_says 'line 2 differences')"
	expect "the requests that the app sends to Paperless-ngx 2" 60 "$(parity_says 'line 2 requests')"
	expect "known differences that no longer hold" "display_count,header X-Api-Version,header X-Version,results[].__search_hit__.highlights, its entities,results[].__search_hit__.highlights, its markup,results[].__search_hit__.score,results[].notes[].format" "$(parity_says stale)"
	# shellcheck disable=SC2016 # The backticks are Markdown of the table, not a command.
	expect "the row of a difference in the summary" '| `status` | `403` | `401` | A wrong token, No token |' "$(parity_says 'first row')"
	expect "no table without a difference" "[]" "$(parity_says 'no table')"
	expect "null beside a value" True "$(parity_says 'null beside a value')"
	expect "null beside no field" False "$(parity_says 'null beside no field')"
	expect "another type beside null" False "$(parity_says 'another type beside null')"
	expect "null in a field that has to have a value" False "$(parity_says 'null in a field that has to have a value')"
	expect "the mock on a version of the API that it doesn't know" "406 None" "$(parity_says 'unknown version')"
	expect "the mock on the excerpt of a list without a search" False "$(parity_says 'excerpt of a list')"
	expect "a journal of requests that the comparison sends as well" "[]" "$(parity_says 'journal of compared requests')"
	expect "the requests of a journal that nobody compares, each kind once" \
		"GET /api/documents/?query=a&archived=1&page=1 HTTP/1.1 200|GET /api/documents/?text=a&more_like_id=1 HTTP/1.1 400|GET /api/storage_paths/ HTTP/1.1 404" \
		"$(parity_says 'journal of other requests')"
	# As run.sh pipes the journal into it: it names the requests, and an empty journal fails.
	journal_check() {
		local status=0
		printf '%s' "$1" | "${python}" -B "${SCRIPT_DIR}/parity.py" journal 2>&1 | tr -d '\r' >"${WORK}/journal-check" || status=$?
		echo "${status}"
	}
	expect "the check of a journal" 0 "$(journal_check 'GET /api/ui_settings/ HTTP/1.1 200')"
	expect "the check of a journal with a request that nobody compares" 1 "$(journal_check 'GET /api/storage_paths/ HTTP/1.1 404')"
	expect_in "the request that nobody compares" "- GET /api/storage_paths/ HTTP/1.1 404" "${WORK}/journal-check"
	expect "the check of an empty journal" 1 "$(journal_check '')"
	expect "run.sh checks the journal of the mock" 1 "$(grep --count --fixed-strings 'python /mock/parity.py journal' "${SCRIPT_DIR}/run.sh")"
else
	echo "Python 3.9 or newer is not installed here; the CI tests the comparison of the mock with Paperless."
fi

## The bulk edits of the contract tests

# Paperless-ngx 2 on SQLite updates the documents of a bulk edit in a task of its worker,
# and an edit that comes while the task writes fails with "database is locked", which
# Paperless answers with HTTP 400 and the text "Error performing bulk …" (#346). The
# contract sends such an edit again after 1, 2, 4 and 8 s, as the one-click search account
# of the app does, and fails at once on a refusal, whose reason Paperless gives in JSON,
# and on any other error. Here a server of its own plays Paperless, and the pauses are
# recorded, not waited for. Prints a line "name: path requests, pauses, outcome" per case.
if [[ -n "${python}" ]]; then
	"${python}" -B - "${SCRIPT_DIR}" 2>&1 <<'PYTHON' | tr -d '\r' >"${WORK}/edits" || true
import sys
import threading
import types
from http.server import BaseHTTPRequestHandler, ThreadingHTTPServer

sys.path.insert(0, sys.argv[1])
import assert_contract  # noqa: E402

TEXT = "text/html; charset=utf-8"
LOCKED = (400, TEXT, b"Error performing bulk edit, check logs for more detail.")
LOCKED_NAMES = (400, TEXT, b"Error performing bulk permissions edit, check logs for more detail.")
REFUSED = (400, "application/json", b'{"documents": ["Some documents don\'t exist."]}')
BROKEN = (500, TEXT, b"Error performing bulk edit, check logs for more detail.")
DONE = (200, "application/json", b'{"result": "OK"}')
ANSWERS = []
PATHS = []


class Paperless(BaseHTTPRequestHandler):
    def do_POST(self):
        self.rfile.read(int(self.headers.get("Content-Length", 0)))
        PATHS.append(self.path)
        status, content_type, body = ANSWERS.pop(0) if ANSWERS else DONE
        self.send_response(status)
        self.send_header("Content-Type", content_type)
        self.send_header("Content-Length", str(len(body)))
        self.end_headers()
        self.wfile.write(body)

    def log_message(self, message, *args):
        pass


server = ThreadingHTTPServer(("127.0.0.1", 0), Paperless)
threading.Thread(target=server.serve_forever, daemon=True).start()
assert_contract.PAPERLESS = f"http://127.0.0.1:{server.server_port}"
PAUSES = []
assert_contract.time = types.SimpleNamespace(sleep=PAUSES.append, monotonic=lambda: 0)
paperless = assert_contract.Paperless("application/json; version=9", {})
paperless.token = "contract-token"


def case(name, answers, edit):
    ANSWERS[:] = answers
    PATHS.clear()
    PAUSES.clear()
    try:
        edit()
        outcome = "made"
    except assert_contract.Broken as broken:
        outcome = f"broken, {str(broken).split(':')[0]}"
    print(f"{name}: {' '.join(sorted(set(PATHS)))} {len(PATHS)}, pauses {PAUSES}, {outcome}")


def documents():
    paperless.bulk_edit([1], "set_permissions", {"set_permissions": {}, "merge": True})


case("made at once", [], documents)
case("locked twice", [LOCKED, LOCKED], documents)
case("locked throughout", [LOCKED] * 9, documents)
case("refused", [REFUSED], documents)
case("broken", [BROKEN], documents)
case("names locked once", [LOCKED_NAMES], lambda: paperless.let_view([4], objects=("tags", [1, 2])))
case("names refused", [REFUSED], lambda: paperless.let_view([4], objects=("tags", [1, 2])))
case("documents locked once", [LOCKED], lambda: paperless.let_view([4], documents=[1, 2]))
PYTHON
	edits_say() {
		sed -n "s/^$1: //p" "${WORK}/edits"
	}
	expect "a bulk edit that Paperless makes at once" "/api/documents/bulk_edit/ 1, pauses [], made" "$(edits_say 'made at once')"
	expect "a bulk edit that Paperless fails twice while its worker writes, sent again after 1 and 2 s" "/api/documents/bulk_edit/ 3, pauses [1, 2], made" "$(edits_say 'locked twice')"
	expect "a bulk edit that Paperless keeps failing, given up after five tries within 15 s" "/api/documents/bulk_edit/ 5, pauses [1, 2, 4, 8], broken, The bulk editor of Paperless refused set_permissions (HTTP 400)" "$(edits_say 'locked throughout')"
	expect "a bulk edit that Paperless refuses in JSON, which fails at once" "/api/documents/bulk_edit/ 1, pauses [], broken, The bulk editor of Paperless refused set_permissions (HTTP 400)" "$(edits_say refused)"
	expect "a bulk edit that Paperless answers with HTTP 500, which fails at once" "/api/documents/bulk_edit/ 1, pauses [], broken, The bulk editor of Paperless refused set_permissions (HTTP 500)" "$(edits_say broken)"
	expect "a permission on names that Paperless fails once while its worker writes" "/api/bulk_edit_objects/ 2, pauses [1], made" "$(edits_say 'names locked once')"
	expect "a permission on names that Paperless refuses in JSON, which fails at once" "/api/bulk_edit_objects/ 1, pauses [], broken, Paperless didn't let [4] view the tags [1, 2] (HTTP 400)" "$(edits_say 'names refused')"
	expect "a permission on documents that Paperless fails once while its worker writes" "/api/documents/bulk_edit/ 2, pauses [1], made" "$(edits_say 'documents locked once')"
else
	echo "Python 3.9 or newer is not installed here; the CI tests the bulk edits of the contract."
fi

## The check of the log of Nextcloud

# run.sh sets log.condition of Nextcloud to {"apps":["PHP","paperless_unified_search"]},
# so that Nextcloud logs every record of PHP and of the app at debug and everything else
# at its default level, warning, and pipes the log into assert_log.py at its end, which fails on an error of the app, a deprecation, notice or warning of PHP in
# a file of the app, and a warning of the app that no test provokes. A record of the app
# is one that the app wrote or whose message, exception or data names a file of the app
# or its namespace: Nextcloud logs an uncaught exception for the app index, core or PHP,
# with the trace through lib/ (#237). The records below are as Nextcloud writes them.
# Runs assert_log.py on the records given, one per line, in the mode of LOG_MODE when that
# is set, prints its exit status, and keeps its output in ${WORK}/log-check.
log_check() {
	local status=0
	printf '%s\n' "$@" | "${python}" -B "${SCRIPT_DIR}/assert_log.py" ${LOG_MODE:+"${LOG_MODE}"} 2>&1 | tr -d '\r' >"${WORK}/log-check" || status=$?
	echo "${status}"
}
if [[ -n "${python}" ]]; then
	app_dir=/var/www/html/custom_apps/paperless_unified_search
	# What passes: an error of core whose arguments, but no frame, name a file of the app,
	# a deprecation of PHP in core, a warning of core during a request to a route of the
	# app, an info and a debug message of the app, the two warnings that run.sh provokes,
	# one of them the warning of the cache of AppConfig that core writes for the app, and
	# lines that hold no record.
	fine=(
		'{"level":3,"app":"core","message":"The database went away","method":"GET","url":"/index.php/apps/files","exception":{"Exception":"RuntimeException","Message":"The database went away","Code":0,"File":"/var/www/html/lib/private/DB/Connection.php","Line":12,"Trace":[{"file":"/var/www/html/lib/private/AppFramework/App.php","line":3,"function":"run","args":["'"${app_dir}"'/appinfo/info.xml"]}]}}'
		'{"level":0,"app":"PHP","message":"Constant E_STRICT is deprecated at /var/www/html/lib/base.php#12"}'
		'{"level":2,"app":"core","message":"Login failed: e2e-other","url":"/index.php/apps/paperless_unified_search/settings"}'
		'{"level":1,"app":"paperless_unified_search","message":"e2e-admin tried a search as e2e-other"}'
		'{"level":0,"app":"paperless_unified_search","message":"Paperless rejected the query of a search with HTTP 400"}'
		'{"level":2,"app":"paperless_unified_search","message":"Paperless unified search failed (OCA\\PaperlessUnifiedSearch\\Exception\\PaperlessRequestException)"}'
		'{"level":2,"app":"paperless_unified_search","message":"Value type is set to zero (0) in database. This is fine only during the upgrade process from 28 to 29.","data":{"app":"paperless_unified_search","key":"archive_owner"},"method":"POST","url":"/apps/paperless_unified_search/settings"}'
		''
		'PHP Warning: not a record'
		'[]'
	)
	expect "the check of a log without a finding" 0 "$(log_check "${fine[@]}")"
	expect_in "the levels of the whole log" "The log of Nextcloud holds 7 records: 2 debug, 1 info, 3 warning, 1 error, 0 fatal." "${WORK}/log-check"
	expect_in "the levels of the app" "Of them, 4 records of the app: 1 debug, 1 info, 2 warning, 0 error, 0 fatal." "${WORK}/log-check"
	expect_in "the lines that hold no record" "Lines of the log that hold no record in JSON, which the check leaves out: 2." "${WORK}/log-check"
	expect_in "the count of an expected warning" "Seen 1 time: the expected warning /Paperless unified search failed \(OCA" "${WORK}/log-check"
	expect_in "the count of the warning of the cache of AppConfig" "Seen 1 time: the expected warning /Value type is set to zero" "${WORK}/log-check"

	# Each finding fails the check, among the records that pass, with its kind, its place
	# in the files of the app and its request: kind|place|record.
	# shellcheck disable=SC2016 # $term and $token are parameters of PHP in the messages.
	findings=(
		'an error of the app, for the app '"'"'index'"'"'|at lib/Search/PaperlessSearchProvider.php:42, during GET /ocs/v2.php/search/providers/paperless_unified_search/search|{"level":3,"app":"index","message":"Argument #1 ($term) must be of type string, null given","method":"GET","url":"/ocs/v2.php/search/providers/paperless_unified_search/search","exception":{"Exception":"TypeError","Message":"Argument #1 ($term) must be of type string, null given","Code":0,"File":"/var/www/html/lib/private/Search/SearchComposer.php","Line":20,"Trace":[{"file":"/var/www/html/lib/private/Search/SearchComposer.php","line":20,"function":"search","class":"OC\\Search\\SearchComposer","type":"->","args":[]},{"file":"'"${app_dir}"'/lib/Search/PaperlessSearchProvider.php","line":42,"function":"names","class":"OCA\\PaperlessUnifiedSearch\\Search\\PaperlessSearchProvider","type":"->","args":["secret argument"]}]}}'
		'a deprecation of PHP in a file of the app, for the app '"'"'PHP'"'"'|at lib/Service/ConfigService.php:77, during occ paperless_unified_search:check|{"level":0,"app":"PHP","method":"","url":"--","occ_command":["occ","paperless_unified_search:check"],"message":"Implicitly marking parameter $token as nullable is deprecated at '"${app_dir}"'/lib/Service/ConfigService.php#77"}'
		'a notice of PHP in a file of the app|at lib/Command/Check.php:9|{"level":1,"app":"PHP","message":"Only variables should be assigned by reference at '"${app_dir}"'/lib/Command/Check.php#9"}'
		'a warning of PHP in a file of the app|at lib/Dashboard/RecentDocumentsWidget.php:5|{"level":2,"app":"PHP","message":"Undefined array key \"id\" at '"${app_dir}"'/lib/Dashboard/RecentDocumentsWidget.php#5"}'
		'a warning of the app that no test expects, for the app '"'"'paperless_unified_search'"'"'|at no file of the app, during GET /ocs/v2.php/apps/dashboard/api/v2/widget-items|{"level":2,"app":"paperless_unified_search","method":"GET","url":"/ocs/v2.php/apps/dashboard/api/v2/widget-items","message":"The dashboard could not show the newest Paperless documents (RuntimeException)"}'
		'a warning of the app that no test expects, for the app '"'"'paperless_unified_search'"'"'|at no file of the app|{"level":2,"app":"paperless_unified_search","message":"Paperless unified search failed (TypeError)"}'
		'an error of the app, for the app '"'"'paperless_unified_search'"'"'|at lib/Controller/SettingsController.php:9|{"level":3,"app":"paperless_unified_search","message":"The settings of Paperless Unified Search could not be saved","exception":{"Exception":"RuntimeException","Message":"Saving failed","File":"/var/www/html/lib/private/AppConfig.php","Line":1,"Trace":[],"Previous":{"Exception":"TypeError","Message":"Wrong type","File":"'"${app_dir}"'/lib/Controller/SettingsController.php","Line":9,"Trace":[]}}}'
		'a fatal error of the app, for the app '"'"'PHP'"'"'|at lib/Service/PaperlessClient.php:5|{"level":4,"app":"PHP","message":"Allowed memory size exhausted at '"${app_dir}"'/lib/Service/PaperlessClient.php#5"}'
		'an error of the app, for the app '"'"'core'"'"'|at no file of the app|{"level":3,"app":"core","message":"Could not load a search provider","data":{"class":"OCA\\PaperlessUnifiedSearch\\Search\\PaperlessSearchProvider"}}'
		'a record of the app at the level '"'"'3'"'"', which Nextcloud never writes|at no file of the app, during no request that the record names|{"level":"3","app":"paperless_unified_search","message":"A level as text"}'
	)
	for sample in "${findings[@]}"; do
		IFS='|' read -r kind where record <<<"${sample}"
		expect "the check of a log with ${kind}" 1 "$(log_check "${fine[@]}" "${record}")"
		expect_in "the finding ${kind}" "- ${kind}" "${WORK}/log-check"
		expect_in "the place of ${kind}" "  ${where}" "${WORK}/log-check"
		expect_in "the headline of ${kind}" "holds 1 record of the app that no test expects:" "${WORK}/log-check"
	done
	expect "the arguments of a trace in a finding" 0 \
		"$(log_check "${fine[@]}" "${findings[0]##*|}" >/dev/null; grep --count --fixed-strings 'secret argument' "${WORK}/log-check" || true)"
	expect_in "a frame of the trace in a finding" "${app_dir}/lib/Search/PaperlessSearchProvider.php:42 OCA\\\\PaperlessUnifiedSearch\\\\Search\\\\PaperlessSearchProvider->names" "${WORK}/log-check"
	expect "the check of an empty log" 0 "$(log_check)"
	expect_in "the levels of an empty log" "The log of Nextcloud holds 0 records: 0 debug, 0 info, 0 warning, 0 error, 0 fatal." "${WORK}/log-check"

	# At the end of run.sh, the log has to hold the warnings that its steps provoke, and a
	# record of the app below a warning: an empty log, one that Nextcloud writes elsewhere
	# and one without log.condition hold no finding either.
	provoked=()
	for reason in local_address unknown_host unreachable unauthorized; do
		provoked+=('{"level":2,"app":"paperless_unified_search","message":"The test of the connection to Paperless failed: '"${reason}"' (…)"}')
	done
	provoked+=('{"level":2,"app":"paperless_unified_search","message":"Paperless did not answer for the tab in the sidebar of Files or the preview of a link (GuzzleHttp\\Exception\\ConnectException)"}')
	expect "the log of run.sh" 0 "$(LOG_MODE=provoked log_check "${fine[@]}" "${provoked[@]}")"
	expect "the log of run.sh without a warning that it provokes" 1 "$(LOG_MODE=provoked log_check "${fine[@]}" "${provoked[@]:1}")"
	expect_in "the missing warning" "- no warning /The test of the connection to Paperless failed: local_address /, from the saves of the mock" "${WORK}/log-check"
	expect "the missing warnings that it names" 1 "$(grep --count '^- no ' "${WORK}/log-check")"
	expect "the log of run.sh without log.condition" 1 "$(LOG_MODE=provoked log_check "${fine[5]}" "${provoked[@]}")"
	expect_in "the missing records below a warning" "- no record of the app below a warning, which only log.condition of run.sh lets in" "${WORK}/log-check"
	expect "an empty log at the end of run.sh" 1 "$(LOG_MODE=provoked log_check)"
	expect "the log of run.sh with a finding" 1 "$(LOG_MODE=provoked log_check "${fine[@]}" "${provoked[@]}" "${findings[0]##*|}")"
	expect "run.sh asks for the warnings that it provokes" 1 "$(grep --count --fixed-strings 'python /mock/assert_log.py provoked' "${SCRIPT_DIR}/run.sh")"

	# After a step that failed, run.sh prints the last errors of the log, also of another app,
	# such as that of a full disk, and nothing below an error.
	expect "the errors of a log" 0 "$(LOG_MODE=errors log_check "${fine[@]}" "${findings[0]##*|}")"
	expect_in "the count of the errors of a log" "The log of Nextcloud holds 2 errors, of any app." "${WORK}/log-check"
	expect_in "an error of core" "for the app 'core': The database went away" "${WORK}/log-check"
	expect_in "an error of the app with its place" "  at lib/Search/PaperlessSearchProvider.php:42, during GET " "${WORK}/log-check"
	expect "a warning among the errors of a log" 0 "$(grep --count --fixed-strings 'Login failed' "${WORK}/log-check" || true)"
	many=()
	for ((number = 1; number <= 12; number++)); do
		many+=('{"level":3,"app":"core","time":"T'"${number}"'","message":"Error '"${number}"'"}')
	done
	expect "the errors of a long log" 0 "$(LOG_MODE=errors log_check "${many[@]}")"
	expect_in "the count of the errors of a long log" "holds 12 errors, of any app, the last 10 of them:" "${WORK}/log-check"
	expect "the last errors of a long log" "3 12" "$(sed -n 's/^- error at T\([0-9]*\), .*/\1/p' "${WORK}/log-check" | sed -n '1p;$p' | paste -s -d ' ')"
	expect "assert_log.py with a mode that isn't one" 2 "$(LOG_MODE=warnings log_check "${fine[@]}")"
else
	echo "Python 3.9 or newer is not installed here; the CI tests the check of the log of Nextcloud."
fi

## The answer of a search without results

# assert_response.py no-results, which run.sh asks wherever a user may find nothing: an
# answer of another shape holds no result either, but doesn't show that the search ran.
if [[ -n "${python}" ]]; then
	nothing_found() {
		local status=0
		printf '%s' "$1" | "${python}" -B "${SCRIPT_DIR}/assert_response.py" no-results >/dev/null 2>&1 || status=$?
		echo "${status}"
	}
	expect "a search without results" 0 "$(nothing_found '{"ocs":{"data":{"name":"Paperless documents","isPaginated":false,"entries":[],"cursor":null}}}')"
	expect "a search with a result" 1 "$(nothing_found '{"ocs":{"data":{"name":"Paperless documents","isPaginated":false,"entries":[{"title":"Mobile viewer test"}],"cursor":null}}}')"
	expect "a search without results on this page alone" 1 "$(nothing_found '{"ocs":{"data":{"name":"Paperless documents","isPaginated":true,"entries":[],"cursor":"2"}}}')"
	expect "an answer without data" 1 "$(nothing_found '{"ocs":{"meta":{"status":"failure"},"data":[]}}')"
	expect "an answer that is no search" 1 "$(nothing_found '{"ocs":{"data":{"entries":[]}}}')"
else
	echo "Python 3.9 or newer is not installed here; the CI tests the answer of a search without results."
fi

## What upgrade.sh compares before and after the upgrade

# assert_upgrade.py turns the answer of the search, the page of the administration
# settings and the keys of occ config:list into lines that upgrade.sh compares; the
# answers below are as Nextcloud writes them.
if [[ -n "${python}" ]]; then
	# Runs assert_upgrade.py on the text $1, with the rest as its mode and arguments,
	# prints its exit status, and keeps its output in ${WORK}/upgrade-check. Git Bash
	# would take the paths of the files in Nextcloud for paths of Windows.
	upgrade_check() {
		local status=0 text="$1"
		shift
		printf '%s' "${text}" | MSYS2_ARG_CONV_EXCL='/Documents/;/Elsewhere' \
			"${python}" -B "${SCRIPT_DIR}/assert_upgrade.py" "$@" 2>&1 | tr -d '\r' >"${WORK}/upgrade-check" || status=$?
		echo "${status}"
	}
	answer='{"ocs":{"data":{"entries":[{"title":"Mobile viewer test","attributes":{"fileId":"42","path":"/Documents/Mobile viewer test [P123].pdf"}},{"title":"Other","attributes":{"fileId":"7","path":"/Other [P999].pdf"}}]}}}'
	expect "the results of a search" 0 "$(upgrade_check "${answer}" results '/Documents/Mobile viewer test [P123].pdf')"
	expect "the results of a search at another path" 1 "$(upgrade_check "${answer}" results /Elsewhere.pdf)"
	expect "the results of a search, sorted" "42 /Documents/Mobile viewer test [P123].pdf Mobile viewer test|7 /Other [P999].pdf Other" \
		"$(upgrade_check "${answer}" results >/dev/null; paste -s -d '|' "${WORK}/upgrade-check")"
	expect "a search without results" 1 "$(upgrade_check '{"ocs":{"data":{"entries":[]}}}' results)"
	expect_in "the message of a search without results" "The search found nothing" "${WORK}/upgrade-check"
	page='<div id="paperless-unified-search-settings" data-token-configured="true"><form>
<input id="paperless-unified-search-url" name="url" type="url" value="http://paperless-mock:8080" required>
<input name="allowLocal" type="checkbox" checked>
<input name="token" type="password" value="">
<input name="archiveOwner" type="text" value="e2e-user">
<input name="alwaysSearch" type="checkbox">
<input name="personalAlwaysSearch" type="checkbox"
	checked></form></div>'
	expect "the settings of the page" 0 "$(upgrade_check "${page}" settings)"
	expect "the settings that the page shows" "allowLocal=on|alwaysSearch=off|archiveOwner=e2e-user|personalAlwaysSearch=on|token=stored|url=http://paperless-mock:8080" \
		"$(paste -s -d '|' "${WORK}/upgrade-check")"
	expect "the settings without a URL or a token" "token=missing|url=" \
		"$(upgrade_check '<div id="paperless-unified-search-settings" data-token-configured="false"><input name="url" value=""></div>' settings >/dev/null; paste -s -d '|' "${WORK}/upgrade-check")"
	expect "a page without the settings of the app" 1 "$(upgrade_check '<html><body>Update needed</body></html>' settings)"
	expect "the keys of the app" "always_search|paperless_url" \
		"$(upgrade_check '{"system":{},"apps":{"paperless_unified_search":{"paperless_url":"http://x","always_search":"1"}}}' keys >/dev/null; paste -s -d '|' "${WORK}/upgrade-check")"
	expect "occ config:list without the app" 1 "$(upgrade_check '{"apps":{}}' keys)"
	expect "assert_upgrade.py without a mode" 1 "$(upgrade_check '{}')"
else
	echo "Python 3.9 or newer is not installed here; the CI tests what upgrade.sh compares."
fi

## The initial states of a page

# initial_state.py reads an initial state of a page of Nextcloud, for the check of the
# navigation of the administration settings in run.sh: up to Nextcloud 35 a hidden input of
# Base64 for each state, from Nextcloud 36 on one JSON document of every app, whose < and >
# Nextcloud writes as \u003C and \u003E. It prints compact JSON, as run.sh looks for
# "id":"paperless_unified_search" in it.
if [[ -n "${python}" ]]; then
	# Runs initial_state.py on the page $1 for the app $2 and the key $3, and prints its exit
	# status and then its output.
	initial_state() {
		local status=0 output
		output="$(printf '%s' "$1" | "${python}" -B "${SCRIPT_DIR}/initial_state.py" "${@:2}" 2>&1 | tr -d '\r')" || status=$?
		printf '%s %s' "${status}" "${output}"
	}
	sections='[{"id":"paperless_unified_search","name":"Paperless Unified Search"}]'
	hidden="<input type=\"hidden\" id=\"initial-state-settings-sections\" value=\"$(printf '%s' "${sections}" | base64 | tr -d '\n')\">"
	document='<script type="application/json" id="initial-state">{"core":{"config":"\u003C/script\u003E"},"settings":{"sections":'"${sections}"',"empty":null}}</script>'
	expect "a state of the hidden inputs up to Nextcloud 35" "0 ${sections}" "$(initial_state "${hidden}" settings sections)"
	expect "a state of the one document of Nextcloud 36" "0 ${sections}" "$(initial_state "${document}" settings sections)"
	expect "a state of the one document with < and >" '0 "</script>"' "$(initial_state "${document}" core config)"
	expect "a state that is null" "0 null" "$(initial_state "${document}" settings empty)"
	expect "a missing state of the one document" "1 " "$(initial_state "${document}" settings missing)"
	expect "a missing app of the one document" "1 " "$(initial_state "${document}" paperless_unified_search sections)"
	expect "a missing state of the hidden inputs" "1 " "$(initial_state "${hidden}" settings missing)"
	expect "a page without initial states" "1 " "$(initial_state '<html></html>' settings sections)"
	expect "a document that is no JSON" "1 " "$(initial_state '<script type="application/json" id="initial-state">{"settings":</script>' settings sections)"
	expect "a document that is no object" "1 " "$(initial_state '<script type="application/json" id="initial-state">[1]</script>' settings sections)"
	expect "a hidden input that is no Base64" "1 " "$(initial_state '<input type="hidden" id="initial-state-settings-sections" value="%%%">' settings sections)"
	expect "initial_state.py without its key" 2 "$(initial_state '' settings | cut -d ' ' -f 1)"
else
	echo "Python 3.9 or newer is not installed here; the CI tests initial_state.py."
fi

## Pipes into grep --quiet

# grep --quiet stops reading at its first match, and the command that writes into the
# pipe dies of SIGPIPE when it writes the rest. With set -o pipefail, as in each of these
# scripts, the pipe then fails although grep found the text: the logs of Docker piped so
# into grep failed the check of the date filter now and then (#94). Read the output into
# a variable first and search that, as with grep --quiet ... <<<"${output}".
# The samples build their pipe with printf, so that this guard does not find itself.
# A single | only: the || of "cmd || grep --quiet ..." runs grep after cmd, not on its output.
pipe_into_quiet_grep='(^|[^|])\|[[:space:]]*grep[^|]*[[:space:]](--quiet|--silent|-[[:alpha:]]*q[[:alpha:]]*)([[:space:]]|$)'
expect "the guard finds a pipe into grep --quiet" 1 \
	"$(printf 'docker compose logs %s grep --quiet x\n' '|' | grep --count --extended-regexp "${pipe_into_quiet_grep}")"
expect "the guard finds a pipe into grep -Fq" 1 \
	"$(printf 'cat f%sgrep -Fq x\n' '|' | grep --count --extended-regexp "${pipe_into_quiet_grep}")"
expect "the guard ignores grep --quiet after ||" 0 \
	"$(printf '%s\n' 'true || grep --quiet x f' '[[ -n x ]] || grep -Fxq x f' | grep --count --extended-regexp "${pipe_into_quiet_grep}" || true)"
grep --line-number --extended-regexp "${pipe_into_quiet_grep}" \
	"${SCRIPT_DIR}"/*.sh | grep --invert-match --extended-regexp '^[^:]+:[0-9]+:[[:space:]]*#' >"${WORK}/pipes" || true
expect "the pipes into grep --quiet in the scripts of the end-to-end tests" "" "$(cat "${WORK}/pipes")"

# run.sh hands the sizes of the search dialog to flow.mjs in the container of the browser,
# with sizes.mjs, which tests/js/sizes.test.mjs tests.
# shellcheck disable=SC2016 # the text of run.sh, with its variable unexpanded
expect "run.sh passes E2E_FLOW_SIZES into the container of the browser" 1 \
	"$(grep --count --fixed-strings -- '--env "E2E_FLOW_SIZES=${FLOW_SIZES}"' "${SCRIPT_DIR}/run.sh")"
expect "run.sh copies sizes.mjs into the container of the browser" 1 \
	"$(grep --count --extended-regexp '^[[:space:]]*tar .* sizes\.mjs .*flow\.mjs' "${SCRIPT_DIR}/run.sh")"

## The animation of the demo: scripts/screenshots.sh --demo

# In a copy of the repository with the script alone, a fake docker and a fake social
# preview: the script records from the demo of demo/seed.sh, which must run already, and
# must neither stop that demo nor change any other picture.
shots="${WORK}/shots"
mkdir -p "${shots}/scripts" "${shots}/tests/e2e" "${shots}/screenshots" "${shots}/demo" "${shots}/bin"
cp "${SCRIPT_DIR}/../../scripts/screenshots.sh" "${shots}/scripts/screenshots.sh"
# shellcheck disable=SC2016 # the fake expands it, not this script
echo 'echo "social preview" >>"${FAKE_DOCKER_LOG}"' >"${shots}/scripts/social-preview.sh"
# The script finds the image of the browser in run.sh.
echo 'PLAYWRIGHT_IMAGE=mcr.microsoft.com/playwright:v1.0.0-noble' >"${shots}/tests/e2e/run.sh"
for file in package.json package-lock.json ui.mjs demo.mjs gif-frames.mjs search-picture.mjs screenshots.mjs; do
	echo "${file}" >"${shots}/tests/e2e/${file}"
done
echo "the committed picture" >"${shots}/screenshots/01-unified-search.png"
cat >"${shots}/bin/docker" <<'SCRIPT'
#!/usr/bin/env bash
# A fake of Docker: it notes each call, lists FAKE_RUNNING as the running services of
# Compose and, as the browser, notes its environment and the files that it gets, and
# answers with an animation.
echo "$*" >>"${FAKE_DOCKER_LOG}"
case "$1" in
	compose)
		if [[ " $* " == *" ps "* ]]; then
			printf '%s\n' ${FAKE_RUNNING:-}
		fi
		;;
	run)
		echo "browser environment: E2E_PASSWORD=${E2E_PASSWORD:-}" >>"${FAKE_DOCKER_LOG}"
		echo "browser files: $(tar -tf - | sort | paste -s -d ' ')" >>"${FAKE_DOCKER_LOG}"
		out="$(mktemp -d)"
		printf 'GIF89a of the demo' >"${out}/demo-search-and-open.gif"
		tar -C "${out}" -cf - .
		rm -rf "${out}"
		;;
esac
SCRIPT
chmod +x "${shots}/bin/docker"

# Runs the script in the copy with the arguments and prints its exit status.
screenshots() {
	local status=0
	: >"${WORK}/docker.log"
	(PATH="${shots}/bin:${PATH}" FAKE_DOCKER_LOG="${WORK}/docker.log" \
		bash "${shots}/scripts/screenshots.sh" "$@" >"${WORK}/log" 2>&1) || status=$?
	echo "${status}"
}

expect "screenshots.sh with an unknown argument" 2 "$(FAKE_RUNNING=nextcloud screenshots --demos)"
expect_in "the usage of screenshots.sh" "Usage: bash scripts/screenshots.sh [--demo]" "${WORK}/log"
expect "screenshots.sh --demo before demo/seed.sh" 1 "$(FAKE_RUNNING=nextcloud screenshots --demo)"
expect_in "the way to a demo that isn't set up" "The demo isn't set up: start it with bash demo/seed.sh" "${WORK}/log"
cat >"${shots}/demo/.env" <<'ENV'
NEXTCLOUD_ADMIN_PASSWORD=fake-admin-password
DEMO_PASSWORD=fake-demo-password
ENV
expect "screenshots.sh --demo while the demo doesn't run" 1 "$(FAKE_RUNNING="postgres paperless" screenshots --demo)"
expect_in "the way to a demo that doesn't run" "The Nextcloud of the demo doesn't run: start the demo with bash demo/seed.sh" "${WORK}/log"
expect "the browser of a demo that doesn't run" 0 "$(grep --count '^run ' "${WORK}/docker.log" || true)"
expect "screenshots.sh --demo" 0 "$(FAKE_RUNNING="postgres nextcloud paperless" screenshots --demo)"
expect "the animation of the demo" "GIF89a of the demo" "$(cat "${shots}/screenshots/demo-search-and-open.gif")"
expect "the other pictures after screenshots.sh --demo" "the committed picture" "$(cat "${shots}/screenshots/01-unified-search.png")"
expect_in "the browser in the network of the demo" "--network paperless-unified-search-demo_default" "${WORK}/docker.log"
expect_in "the mode of the browser" "--env SCREENSHOTS_DEMO=1" "${WORK}/docker.log"
expect_in "the password of jamie, from demo/.env, in the environment of the browser" \
	"browser environment: E2E_PASSWORD=fake-demo-password" "${WORK}/docker.log"
expect "the password of jamie on a command line" 0 \
	"$(grep --invert-match '^browser environment: ' "${WORK}/docker.log" | grep --count --fixed-strings fake-demo-password || true)"
expect_in "the files of the browser" "browser files: demo.mjs gif-frames.mjs package-lock.json package.json screenshots.mjs search-picture.mjs ui.mjs" "${WORK}/docker.log"
expect "the demo after screenshots.sh --demo" 0 "$(grep --count --extended-regexp '^compose .*(down|stop|rm)( |$)' "${WORK}/docker.log" || true)"
expect "the social preview after screenshots.sh --demo" 0 "$(grep --count --fixed-strings 'social preview' "${WORK}/docker.log" || true)"
expect "the videos after screenshots.sh --demo" 0 "$(grep --count '^build ' "${WORK}/docker.log" || true)"
echo 'NEXTCLOUD_ADMIN_PASSWORD=fake-admin-password' >"${shots}/demo/.env"
expect "screenshots.sh --demo without the password of jamie" 1 "$(FAKE_RUNNING=nextcloud screenshots --demo)"
expect_in "the way to the password of jamie" "demo/.env holds no DEMO_PASSWORD, the password of jamie" "${WORK}/log"

## The videos of the animations and the PNGs at their smallest: scripts/screenshot-media.sh

# In a copy of the repository with the script alone and a fake docker, which builds the
# image of .github/screenshots/ and, as the container, makes NAME.mp4 and NAME-poster.webp of
# each NAME.gif that it gets on standard input, the poster from NAME-poster.png when it
# came along, which it removes, shrinks each PNG and answers with all of them on standard
# output.
media="${WORK}/media"
mkdir -p "${media}/scripts" "${media}/bin" "${media}/pictures"
cp "${SCRIPT_DIR}/../../scripts/screenshot-media.sh" "${media}/scripts/screenshot-media.sh"
cat >"${media}/bin/docker" <<'SCRIPT'
#!/usr/bin/env bash
# A fake of Docker: it notes each call with the command of the container, fails to
# build with FAKE_BUILD_FAILS, and finishes the pictures as the container does.
echo "$*" >>"${FAKE_DOCKER_LOG}"
case "$1" in
	build)
		if [[ -n "${FAKE_BUILD_FAILS:-}" ]]; then
			echo "ERROR: failed to build" >&2
			exit 1
		fi
		echo "sha256:fake-media-image"
		;;
	run)
		out="$(mktemp -d)"
		tar -C "${out}" -xf -
		for gif in "${out}"/*.gif; do
			[[ -e "${gif}" ]] || continue
			echo "video of $(cat "${gif}")" >"${gif%.gif}.mp4"
			first="${gif}"
			if [[ -e "${gif%.gif}-poster.png" ]]; then
				first="${gif%.gif}-poster.png"
			fi
			echo "first frame of $(cat "${first}")" >"${gif%.gif}-poster.webp"
			rm -f "${gif%.gif}-poster.png"
		done
		for png in "${out}"/*.png; do
			[[ -e "${png}" ]] || continue
			echo "smaller $(cat "${png}")" >"${png}"
		done
		tar -C "${out}" -cf - .
		rm -rf "${out}"
		;;
esac
SCRIPT
chmod +x "${media}/bin/docker"

# Runs the script in the copy with the arguments, from the folder of these tests, and
# prints its exit status.
finish() {
	local status=0
	: >"${WORK}/docker.log"
	(cd "${WORK}" && PATH="${media}/bin:${PATH}" FAKE_DOCKER_LOG="${WORK}/docker.log" \
		bash "${media}/scripts/screenshot-media.sh" "$@" >"${WORK}/log" 2>&1) || status=$?
	echo "${status}"
}

expect "screenshot-media.sh without a folder" 2 "$(finish)"
expect_in "the usage of screenshot-media.sh" "Usage: bash scripts/screenshot-media.sh FOLDER" "${WORK}/log"
expect "screenshot-media.sh with a folder that isn't there" 2 "$(finish media/none)"
echo "the search" >"${media}/pictures/search-and-open.gif"
echo "the settings" >"${media}/pictures/03-admin-settings.png"
expect "screenshot-media.sh when the image can't be built" 1 "$(FAKE_BUILD_FAILS=1 finish media/pictures)"
expect_in "the reason when the image can't be built" "Building the image of .github/screenshots/Dockerfile failed." "${WORK}/log"
expect "the container when the image can't be built" 0 "$(grep --count '^run ' "${WORK}/docker.log" || true)"
expect "the PNG when the image can't be built" "the settings" "$(cat "${media}/pictures/03-admin-settings.png")"
# A folder named from another one than the root of the repository, as screenshots.sh
# names one of mktemp.
expect "screenshot-media.sh" 0 "$(finish media/pictures)"
expect_in "the image of .github/screenshots" "build --quiet .github/screenshots" "${WORK}/docker.log"
expect_in "the container of that image" "run --rm --interactive sha256:fake-media-image" "${WORK}/docker.log"
expect "the video beside the animation" "video of the search" "$(cat "${media}/pictures/search-and-open.mp4")"
expect "the first frame beside the animation" "first frame of the search" "$(cat "${media}/pictures/search-and-open-poster.webp")"
expect "the animation itself" "the search" "$(cat "${media}/pictures/search-and-open.gif")"
expect "the smaller PNG" "smaller the settings" "$(cat "${media}/pictures/03-admin-settings.png")"
# The poster from the first frame in full colour that screenshots.mjs writes beside the
# animation, which leaves the folder with the screenshots alone.
echo "the setup in full colour" >"${media}/pictures/setup-poster.png"
echo "the setup" >"${media}/pictures/setup.gif"
expect "screenshot-media.sh with a first frame in full colour" 0 "$(finish media/pictures)"
expect "the poster from the first frame in full colour" "first frame of the setup in full colour" "$(cat "${media}/pictures/setup-poster.webp")"
expect "the first frame in full colour after its poster" absent "$([[ -e "${media}/pictures/setup-poster.png" ]] && echo present || echo absent)"
expect "the poster without a first frame in full colour" "first frame of the search" "$(cat "${media}/pictures/search-and-open-poster.webp")"
# shellcheck disable=SC2016 # the text of the script of the container, with its variable unexpanded
expect_in "the poster from the first frame in full colour in the container" 'first="$name-poster.png"' "${WORK}/docker.log"
# shellcheck disable=SC2016 # the text of the script of the container, with its variable unexpanded
expect_in "the first frame in full colour removed in the container" 'rm -f "$name-poster.png"' "${WORK}/docker.log"
# The same bytes in every run: one thread, and no version of the encoder in the file.
expect_in "the video with one thread" "-threads 1" "${WORK}/docker.log"
expect_in "the video without the version of its encoder" "-fflags +bitexact -flags:v +bitexact -map_metadata -1" "${WORK}/docker.log"
expect_in "the PNGs without a changed pixel" "oxipng --quiet --opt 4 --strip safe" "${WORK}/docker.log"

## The demo: demo/seed.sh

# In a copy of the demo, with a fake docker that plays its containers, up to the search
# as jamie: Paperless Sync must have written the archive before it can be shared, as
# Nextcloud answers 404 for a folder that doesn't exist yet. The button "Synchronize now"
# of Paperless Sync and its route, POST /sync/run, only queue a run since v0.4.0, for the
# background jobs up to five minutes later, which stopped the demo right here.
seeding="${WORK}/seeding"
mkdir -p "${seeding}/demo" "${seeding}/bin" "${seeding}/state"
cp "${SCRIPT_DIR}/../../demo/seed.sh" "${seeding}/demo/seed.sh"
cat >"${seeding}/bin/docker" <<'SCRIPT'
#!/usr/bin/env bash
# A fake of Docker and of the containers of the demo. It notes each call. occ
# paperless_sync:run needs the settings of the step connect of seed.py and ends with the
# next status in the file sync-status, and with the last one again and again; its status 0 or 1
# leaves the archive, which the step share of seed.py needs.
echo "$*" >>"${FAKE_DOCKER_LOG}"
case " $* " in
	*" occ paperless_sync:run "*)
		[[ -f "${FAKE_STATE}/connected" ]] || exit 2
		read -r status rest <"${FAKE_STATE}/sync-status"
		[[ -z "${rest}" ]] || echo "${rest}" >"${FAKE_STATE}/sync-status"
		if [[ "${status}" -le 1 ]]; then
			touch "${FAKE_STATE}/archive"
		fi
		exit "${status}"
		;;
	*"/seed.py connect "*) touch "${FAKE_STATE}/connected" ;;
	*"/seed.py share "*)
		[[ -f "${FAKE_STATE}/archive" ]] && exit 0
		echo "Nextcloud answered the shares with HTTP 404: Wrong path, file/folder does not exist" >&2
		exit 1
		;;
	*"/seed.py documents "*) ;;
	*"/seed.py token "*) echo "fake-token" ;;
	*"/seed.py users "* | *"/seed.py owners "* | *"/seed.py unshare "*) ;;
	*"/seed.py settings "*) cat >"${FAKE_STATE}/settings-input" ;;
	*"/seed.py stored "*) cat >"${FAKE_STATE}/stored-input" ;;
	*"/seed.py expect "*) cat >/dev/null ;;
	*"/seed.py "*)
		echo "Usage: python3 seed.py documents|token|connect|share" >&2
		exit 2
		;;
	*" config:app:get paperless_sync installed_version "*) echo "${FAKE_INSTALLED:-${PAPERLESS_SYNC_VERSION#v}}" ;;
	*" config:app:get paperless_sync "*" --details "*) echo "details of ${*: -3:1}" ;;
	*" config:app:get "*" enabled "*) echo "yes" ;;
	*" --token-stdin "*) cat >/dev/null ;;
	*" paperless_unified_search:search "*" --json "*) printf '"verdict": "shown"\n"verdict": "shown"\n"verdict": "shown"\n' ;;
esac
SCRIPT
chmod +x "${seeding}/bin/docker"
# The waits of the script take no time here.
printf '#!/usr/bin/env bash\n' >"${seeding}/bin/sleep"
chmod +x "${seeding}/bin/sleep"
# A fake of the download through the API of GitHub, which notes its call and writes the
# file; the blueprint tests the real one.
mkdir -p "${seeding}/.github"
cat >"${seeding}/.github/download.sh" <<'SCRIPT'
#!/usr/bin/env bash
echo "download.sh $*" >>"${FAKE_DOCKER_LOG}"
printf 'The package.\n' >"$4"
SCRIPT

# Runs the script in the copy, with a new demo and the given statuses of the runs of Paperless
# Sync, and the arguments after them, and prints its exit status.
seeded() {
	local status=0
	: >"${WORK}/docker.log"
	rm -f "${seeding}/state/"*
	echo "$1" >"${seeding}/state/sync-status"
	(PATH="${seeding}/bin:${PATH}" FAKE_DOCKER_LOG="${WORK}/docker.log" FAKE_STATE="${seeding}/state" \
		bash "${seeding}/demo/seed.sh" "${@:2}" >"${WORK}/log" 2>&1) || status=$?
	echo "${status}"
}

# A demo with an older Paperless Sync installs its release: with a token, as in the CI,
# downloaded through the API of GitHub, which kept working when the pages of the releases
# failed requests without a token for hours (#346); without one, in the container of
# Nextcloud from the page of the release.
expect "seed.sh with an older Paperless Sync and a token" 0 "$(FAKE_INSTALLED=1.0.0 GITHUB_ACTIONS=true GH_TOKEN=e2e-only-token seeded 0)"
expect_in "the download of Paperless Sync through the API" "download.sh Dennis-Otto/paperless-sync v" "${WORK}/docker.log"
expect_in "the package of Paperless Sync in the container" "exec -T --user www-data nextcloud sh -c cat >/tmp/paperless_sync.tar.gz" "${WORK}/docker.log"
expect "the download in the container with a token" 0 "$(grep --count --fixed-strings ' php -r ' "${WORK}/docker.log" || true)"
expect "seed.sh with an older Paperless Sync" 0 "$(FAKE_INSTALLED=1.0.0 GH_TOKEN='' seeded 0)"
expect_in "the download of Paperless Sync in the container" "nextcloud php -r " "${WORK}/docker.log"
expect "the download through the API without a token" 0 "$(grep --count --fixed-strings 'download.sh' "${WORK}/docker.log" || true)"
# A developer's token outside of GitHub Actions leaves the download in the container, so
# the demo needs no gh, timeout or sha256sum on the computer.
expect "seed.sh with a token outside of GitHub Actions" 0 "$(FAKE_INSTALLED=1.0.0 GH_TOKEN=e2e-only-token seeded 0)"
expect_in "the download in the container outside of GitHub Actions" "nextcloud php -r " "${WORK}/docker.log"
expect "the API outside of GitHub Actions" 0 "$(grep --count --fixed-strings 'download.sh' "${WORK}/docker.log" || true)"
expect "seed.sh" 0 "$(seeded 0)"
expect_in "the end of the demo" "The demo is ready after" "${WORK}/log"
expect "the steps of Paperless Sync, one after the other" "connect run share token" \
	"$(sed -n -E 's/.*(seed\.py (connect|share|token)|occ paperless_sync:(run)).*/\2\3/p' "${WORK}/docker.log" | paste -s -d ' ')"
expect "the accounts in the environment of the step connect, and not more" 1 \
	"$(grep --count -- '--env NEXTCLOUD_ADMIN_USER --env NEXTCLOUD_ADMIN_PASSWORD --env ARCHIVE_USER paperless python3 /demo/seed.py connect' "${WORK}/docker.log" || true)"
expect "the accounts in the environment of the step share, and not more" 1 \
	"$(grep --count -- '--env ARCHIVE_USER --env ARCHIVE_PASSWORD --env DEMO_USER paperless python3 /demo/seed.py share' "${WORK}/docker.log" || true)"
expect "seed.py and the route that only queues a run" 0 \
	"$(grep --count 'sync/run' "${SCRIPT_DIR}/../../demo/seed.py" || true)"

# A run of the background jobs may just be working: occ says so with the status 3.
expect "seed.sh while the background jobs run Paperless Sync" 0 "$(seeded "3 3 0")"
expect "the runs until the one of the background jobs has ended" 3 "$(grep --count 'occ paperless_sync:run' "${WORK}/docker.log" || true)"
expect_in "the end of the demo after the wait" "The demo is ready after" "${WORK}/log"

expect "seed.sh when the background jobs never end" 3 "$(seeded 3)"
expect "the runs before it gives up" 60 "$(grep --count 'occ paperless_sync:run' "${WORK}/docker.log" || true)"
expect_in "the way out when the background jobs never end" "occ paperless_sync:status" "${WORK}/log"
expect_in "the end of the logs when the background jobs never end" "The demo stopped after" "${WORK}/log"
expect "the share of an archive that isn't complete" 0 "$(grep --count 'seed.py share' "${WORK}/docker.log" || true)"

expect "seed.sh when a document fails" 1 "$(seeded 1)"
expect_in "the end of the logs when a document fails" "The demo stopped after" "${WORK}/log"
expect "the share after a run with errors" 0 "$(grep --count 'seed.py share' "${WORK}/docker.log" || true)"

expect "seed.sh when the run fails" 2 "$(seeded 2)"
expect "the share after a failed run" 0 "$(grep --count 'seed.py share' "${WORK}/docker.log" || true)"

# With --check-access, the demo then checks who finds what with the settings of Paperless
# Sync that decide it (#405): its settings route saves each case of the fixture, which
# reaches seed.py on its standard input, a run follows, seed.py compares what occ says
# that Paperless Sync stored with the fixture, and what the search shows each user with
# ACCESS. The tags of robin come with a share of the archive, a saved view in the place of the
# tags without another run, the archives of each owner without the share, and the single
# archive comes back at the end.
mkdir -p "${seeding}/tests/Unit/fixtures"
fixture="${SCRIPT_DIR}/../Unit/fixtures/paperless-sync-settings.json"
cp "${fixture}" "${seeding}/tests/Unit/fixtures/"
expect "seed.sh with an unknown argument" 2 "$(seeded 0 --check)"
expect_in "the usage of seed.sh" "Usage: bash demo/seed.sh [--check-access]" "${WORK}/log"
expect "the demo after an unknown argument" 0 "$(grep --count . "${WORK}/docker.log" || true)"
expect "seed.sh --check-access" 0 "$(seeded 0 --check-access)"
expect_in "the end of the demo after the check" "The demo is ready after" "${WORK}/log"
expect "the steps of the demo and of the check, one after the other" \
	"run,share,users,owners uploader,share robin,settings tags-per-user,run,stored tags-per-user,expect tags-per-user robin,expect tags-per-user jamie,expect tags-per-user sam,expect view-per-user robin,expect view-per-user jamie,expect view-per-user sam,unshare robin,owners per-user,settings per-user-archives,run,stored per-user-archives,expect per-user-archives robin,expect per-user-archives sam,expect per-user-archives jamie,owners uploader,settings single-archive,run,stored single-archive,expect single-archive jamie" \
	"$(sed -n -E -e 's/.*\/seed\.py ((users|owners|settings|stored|expect|unshare|share).*)$/\1/p' -e 's/.* occ paperless_sync:run$/run/p' "${WORK}/docker.log" | paste -s -d ,)"
expect "the fixture on the standard input of the step settings" "$(cat "${fixture}")" "$(cat "${seeding}/state/settings-input")"
expect "the fixture and the settings that occ read, on the standard input of the step stored" \
	"$({
		cat "${fixture}"
		printf 'details of %s\n' target_user paperless_url paperless_local_network ownership user_map user_group user_tags
	} | paste -s -d ' ')" \
	"$(paste -s -d ' ' "${seeding}/state/stored-input")"
expect "the accounts in the environment of the step settings, and not more" 3 \
	"$(grep --count -- 'exec -T --env NEXTCLOUD_ADMIN_USER --env NEXTCLOUD_ADMIN_PASSWORD paperless python3 /demo/seed.py settings ' "${WORK}/docker.log" || true)"
expect "the accounts in the environment of the steps share and unshare of the check, and not more" 2 \
	"$(grep --count --extended-regexp -- 'exec -T --env ARCHIVE_USER --env ARCHIVE_PASSWORD paperless python3 /demo/seed.py (share|unshare) robin$' "${WORK}/docker.log" || true)"
expect "the steps of the check without an account of Nextcloud" 14 \
	"$(grep --count --extended-regexp -- 'exec -T paperless python3 /demo/seed.py (users|owners|expect)( |$)' "${WORK}/docker.log" || true)"
expect "the release of Paperless Sync, and no account, in the environment of the step stored" 3 \
	"$(grep --count -- 'exec -T --env PAPERLESS_SYNC_VERSION paperless python3 /demo/seed.py stored ' "${WORK}/docker.log" || true)"

if ((failures > 0)); then
	echo "${failures} of ${checks} checks of the scripts of the end-to-end tests failed." >&2
	exit 1
fi
echo "The ${checks} checks of the scripts around the end-to-end tests pass."
