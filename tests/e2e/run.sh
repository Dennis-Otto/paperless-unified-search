#!/usr/bin/env bash

# SPDX-FileCopyrightText: 2026 Dennis Otto
# SPDX-License-Identifier: AGPL-3.0-or-later

set -euo pipefail

SCRIPT_DIR="$(cd -- "$(dirname -- "${BASH_SOURCE[0]}")" && pwd)"
REPOSITORY_ROOT="$(cd -- "${SCRIPT_DIR}/../.." && pwd)"
DOCKER_BIN="${DOCKER_BIN:-docker}"
E2E_PORT="${E2E_PORT:-18082}"
PROJECT_NAME="${E2E_PROJECT_NAME:-paperless_unified_search_e2e}"
PASSWORD="e2e-only-password"
BASE_URL="http://127.0.0.1:${E2E_PORT}"
TMP_DIR="$(mktemp -d)"
COMPOSE=("${DOCKER_BIN}" compose --project-name "${PROJECT_NAME}" --file "${SCRIPT_DIR}/compose.yaml")
# The containers, as Compose names them. The tests run some hundred commands in them, with
# docker exec: docker compose exec reads compose.yaml and looks for the container anew each
# time, which costs more than many of the commands.
MOCK="${PROJECT_NAME}-paperless-mock-1"
NEXTCLOUD="${PROJECT_NAME}-nextcloud-1"
# PHP on the command line compiles the files of Nextcloud anew at each start. With the
# compiled files kept in the container, a call of occ takes a quarter to a third less time.
OCC_CACHE=/tmp/occ-cache
# The browser of the checks in Chromium. Keep its version equal to playwright-core in
# package.json: Renovate updates both together, and scripts/check-project.sh compares
# them. The name stays on one line without quotes, where that check, run-all.sh and
# scripts/screenshots.sh find it.
PLAYWRIGHT_IMAGE=mcr.microsoft.com/playwright:v1.66.1-noble@sha256:6e51ecafc37cbc4a35e851b5610767561f89e7f0de7d2e91032b74a24f854199
PLAYWRIGHT_PULL=""
# The database of Nextcloud: sqlite, the default, or mysql for the MariaDB of compose.yaml.
DATABASE="${E2E_DATABASE:-sqlite}"
database_options=(--database=sqlite)
case "${DATABASE}" in
	sqlite) ;;
	mysql)
		COMPOSE+=(--profile mysql)
		database_options=(--database=mysql --database-host=mariadb --database-name=nextcloud --database-user=nextcloud "--database-pass=${PASSWORD}")
		;;
	*)
		echo "E2E_DATABASE is ${DATABASE}, but must be sqlite, or mysql for MariaDB." >&2
		exit 1
		;;
esac
# The sizes of the search dialog in flow.mjs, every one by default.
FLOW_SIZES="${E2E_FLOW_SIZES:-laptop phone}"

export E2E_PORT
# Git Bash on Windows: keep the paths in the container of the mock and the paths of the
# shares in Nextcloud as they are.
export MSYS2_ARG_CONV_EXCL="/mock/;/Base/;/Archive;datadir=/;opcache.file_cache=/;--path=/;path=/${MSYS2_ARG_CONV_EXCL:+;${MSYS2_ARG_CONV_EXCL}}"

# The log of Nextcloud, or nothing while it hasn't written one.
nextcloud_log() {
	"${DOCKER_BIN}" exec --interactive "${NEXTCLOUD}" sh -c 'test ! -f /var/www/html/data/nextcloud.log || cat /var/www/html/data/nextcloud.log'
}

cleanup() {
	status=$?
	trap - EXIT
	if [[ "${status}" -ne 0 ]]; then
		"${COMPOSE[@]}" ps || true
		"${COMPOSE[@]}" logs --no-color --tail 200 || true
		# Why Nextcloud answered with an error is in its own log alone.
		nextcloud_log | "${DOCKER_BIN}" exec --interactive "${MOCK}" python /mock/assert_log.py errors || true
	fi
	rm -rf "${TMP_DIR}"
	if [[ -n "${PLAYWRIGHT_PULL}" ]]; then
		kill "${PLAYWRIGHT_PULL}" >/dev/null 2>&1 || true
	fi
	if [[ "${KEEP_E2E:-0}" == "1" ]]; then
		echo "E2E environment kept at ${BASE_URL} (project ${PROJECT_NAME})."
	elif [[ "${RUNNER_ENVIRONMENT:-}" != "github-hosted" ]]; then
		# The containers hold nothing worth a graceful stop. A runner of GitHub is
		# thrown away after the job, so there the files of Nextcloud aren't deleted.
		"${COMPOSE[@]}" down --volumes --remove-orphans --timeout 0 >/dev/null 2>&1 || true
	fi
	exit "${status}"
}
trap cleanup EXIT
# Stopped by the deadline of run-all.sh: the log shows the state of the containers.
trap 'exit 143' TERM

# A heading with the seconds since the start, so that the log shows where the time goes.
phase() {
	printf '\n== %s s: %s\n' "${SECONDS}" "$1"
}

occ() {
	"${DOCKER_BIN}" exec --interactive --user www-data "${NEXTCLOUD}" \
		php -d opcache.enable_cli=1 -d opcache.jit=disable -d "opcache.file_cache=${OCC_CACHE}" occ "$@"
}

# Checks the answer of Nextcloud in the file $2 in the mode $1 of assert_response.py,
# with the rest as the arguments of the mode.
assert_response() {
	mode="$1"
	file="$2"
	shift 2
	"${DOCKER_BIN}" exec --interactive "${MOCK}" python /mock/assert_response.py "${mode}" "$@" < "${file}"
}

# Checks the answer of the API of the dashboard in the file $2 in the mode $1 of
# assert_dashboard.py, with the rest as the arguments of the mode.
assert_dashboard() {
	mode="$1"
	file="$2"
	shift 2
	"${DOCKER_BIN}" exec --interactive "${MOCK}" python /mock/assert_dashboard.py "${mode}" "$@" < "${file}"
}

# Checks what a command of occ wrote as JSON into the file $2, in the mode $1 of
# assert_occ.py, with the rest as the arguments of the mode.
assert_occ() {
	mode="$1"
	file="$2"
	shift 2
	"${DOCKER_BIN}" exec --interactive "${MOCK}" python /mock/assert_occ.py "${mode}" "$@" < "${file}"
}

# Checks the history of the problems of the search on the page of the administration
# settings in the file $2 in the mode $1 of assert_history.py, with the rest as the
# arguments of the mode.
assert_history() {
	mode="$1"
	file="$2"
	shift 2
	"${DOCKER_BIN}" exec --interactive "${MOCK}" python /mock/assert_history.py "${mode}" "$@" < "${file}"
}

# The ID of the file $2 of the user $1, a path of WebDAV with its special characters encoded.
file_id() {
	curl --fail-with-body --silent --show-error \
		--user "$1:${PASSWORD}" \
		--request PROPFIND \
		--header 'Depth: 0' \
		--data '<?xml version="1.0"?><d:propfind xmlns:d="DAV:" xmlns:oc="http://owncloud.org/ns"><d:prop><oc:fileid/></d:prop></d:propfind>' \
		"${BASE_URL}/remote.php/dav/files/$1/$2" \
		| sed -n 's/.*<oc:fileid>\([0-9]*\)<.*/\1/p'
}

# Checks what the tab in the sidebar of Files says as the user $1 about the file with the ID
# $2, in the mode $3 of assert_tab.py, with the rest as the arguments of the mode: each answer
# is for this user alone, and forbids every cache to keep it.
assert_tab() {
	user="$1"
	file="$2"
	shift 2
	expect_status 200 "The tab of ${user} about the file ${file}" \
		--user "${user}:${PASSWORD}" \
		--dump-header "${TMP_DIR}/tab-headers.txt" \
		"${BASE_URL}/apps/paperless_unified_search/files/${file}/document"
	if ! grep --quiet --ignore-case '^cache-control:.*no-store' "${TMP_DIR}/tab-headers.txt"; then
		echo "A cache may keep what the tab says to ${user}: $(cat "${TMP_DIR}/tab-headers.txt")" >&2
		exit 1
	fi
	"${DOCKER_BIN}" exec --interactive "${MOCK}" python /mock/assert_tab.py "$@" < "${TMP_DIR}/answer.json"
}

# Checks that the tab shows the user $1 the document with the title $3 for the file with the ID
# $2, and no value that the result of the search for mobiletest, or $4, lacks for this user.
assert_tab_as_search() {
	search "$1" 'Mozilla/5.0 (Macintosh) AppleWebKit/605.1.15 Safari/605.1.15' "${TMP_DIR}/tab-search.json" "${4:-mobiletest}"
	expect_status 200 "The tab of $1 about the file $2" --user "$1:${PASSWORD}" \
		"${BASE_URL}/apps/paperless_unified_search/files/$2/document"
	cat "${TMP_DIR}/tab-search.json" "${TMP_DIR}/answer.json" \
		| "${DOCKER_BIN}" exec --interactive "${MOCK}" python /mock/assert_tab.py as-search "$3"
}

# Uploads a PDF of one page with the line $3 as the file $2 of the user $1, a path of
# WebDAV with its special characters encoded.
upload_pdf() {
	"${DOCKER_BIN}" exec --interactive "${MOCK}" python /mock/pdf.py "$3" \
		| curl --fail-with-body --silent --show-error \
			--user "$1:${PASSWORD}" \
			--upload-file - \
			"${BASE_URL}/remote.php/dav/files/$1/$2" >/dev/null
}

# The checks in Chromium, inside the network of the Compose project: axe-core (axe.mjs)
# checks the pages of the app (accessibility.mjs), which also checks what the settings page
# does, flow.mjs goes through the search dialog as a person does, and settings.mjs
# checks the messages of the settings page and Disconnect, last, as it disconnects. The
# files of the checks reach the browser through standard input, so that npm leaves
# nothing in the checkout. E2E_FLOW_SIZES picks the sizes of flow.mjs, such as
# "laptop", which run-all.sh sets for all but the newest version in a pull request.
browser_checks() {
	# The image has been loading since the start; a failed pull leaves it to docker run.
	if [[ -n "${PLAYWRIGHT_PULL}" ]]; then
		wait "${PLAYWRIGHT_PULL}" || true
		PLAYWRIGHT_PULL=""
	fi
	tar -C "${SCRIPT_DIR}" -cf - package.json package-lock.json ui.mjs sizes.mjs axe.mjs accessibility.mjs flow.mjs settings.mjs \
		| "${DOCKER_BIN}" run --rm --interactive \
			--network "${PROJECT_NAME}_default" \
			--env NPM_CONFIG_UPDATE_NOTIFIER=false \
			--env E2E_USER=e2e-admin \
			--env E2E_SEARCH_USER=e2e-user \
			--env "E2E_PASSWORD=${PASSWORD}" \
			--env "E2E_FLOW_SIZES=${FLOW_SIZES}" \
			"${PLAYWRIGHT_IMAGE}" \
			sh -c 'mkdir /tmp/browser && cd /tmp/browser && tar -xf - && npm ci --ignore-scripts --no-audit --no-fund --loglevel=error && node accessibility.mjs && node flow.mjs && node settings.mjs'
}

# Sends a request and expects the HTTP status $1. $2 says what the request does, for the
# message of a failure; the rest are its options of curl. The answer lands in
# ${TMP_DIR}/answer.json.
expect_status() {
	expected="$1"
	request="$2"
	shift 2
	status="$(curl --silent --show-error \
		--header 'Accept: application/json' \
		--header 'OCS-APIRequest: true' \
		--output "${TMP_DIR}/answer.json" \
		--write-out '%{http_code}' \
		"$@")"
	if [[ "${status}" != "${expected}" ]]; then
		echo "${request} answered HTTP ${status} instead of ${expected}." >&2
		exit 1
	fi
}

# Sets the language of the user $2, e2e-admin by default, to $1 through the provisioning
# API, which needs no occ, as the menu of the account does.
language() {
	account="${2:-e2e-admin}"
	expect_status 200 "Setting the language of ${account} to $1" \
		--user "e2e-admin:${PASSWORD}" \
		--request PUT \
		--data-urlencode 'key=language' \
		--data-urlencode "value=$1" \
		"${BASE_URL}/ocs/v2.php/cloud/users/${account}"
}

# Fetches the administration settings of the app as e2e-admin into the file $1.
admin_settings() {
	curl --fail-with-body --silent --show-error \
		--user "e2e-admin:${PASSWORD}" \
		--output "$1" \
		"${BASE_URL}/index.php/settings/admin/paperless_unified_search"
}

# Fails with the message $3 unless the file $2 contains the text $1.
expect_text() {
	if ! grep --fixed-strings -- "$1" "$2" >/dev/null; then
		echo "$3" >&2
		exit 1
	fi
}

# The requests that the mock of Paperless has answered so far, one line each, from the
# journal that mock_server.py writes before each answer: it holds the request of an
# answer that Nextcloud just got, which the log of Docker may still lack (#94).
mock_journal() {
	"${DOCKER_BIN}" exec --interactive "${MOCK}" sh -c 'cat /tmp/requests.log'
}

# The number of requests for documents that have reached the mock of Paperless so far.
mock_requests() {
	mock_journal | grep --count --fixed-strings 'GET /api/documents/' || true
}

# Searches as the user $1 with the user agent $2 for the term $4, mobiletest by default,
# from the cursor $5, 0 by default, 5 results as Nextcloud's web search asks for them.
# Any further argument is a parameter of the search, such as since=2026-08-01T00:00:00Z
# of the date filter. The answer lands in the file $3.
search() {
	user="$1"
	user_agent="$2"
	output="$3"
	term="${4:-mobiletest}"
	cursor="${5:-0}"
	parameters=()
	for parameter in "${@:6}"; do
		parameters+=(--data-urlencode "${parameter}")
	done
	curl --fail-with-body --silent --show-error \
		--user "${user}:${PASSWORD}" \
		--user-agent "${user_agent}" \
		--header 'Accept: application/json' \
		--header 'OCS-APIRequest: true' \
		--get \
		--data-urlencode "term=${term}" \
		--data-urlencode 'limit=5' \
		--data-urlencode "cursor=${cursor}" \
		"${parameters[@]}" \
		--output "${output}" \
		"${BASE_URL}/ocs/v2.php/search/providers/paperless_unified_search_documents/search"
}

# Resolves the link $2 as the user $1 into $3, as Talk, Text and the other apps of the
# smart picker do to render a link that someone inserted.
resolve() {
	user="$1"
	link="$2"
	output="$3"
	curl --fail-with-body --silent --show-error \
		--user "${user}:${PASSWORD}" \
		--header 'Accept: application/json' \
		--header 'OCS-APIRequest: true' \
		--get \
		--data-urlencode "reference=${link}" \
		--output "${output}" \
		"${BASE_URL}/ocs/v2.php/references/resolve"
}

# Checks what the user $1 sees of a link to the document $2 in Paperless that somebody pasted,
# in the mode $3 of assert_response.py: document-link with the ID of the file that it shows, or
# other-link for the link as it is without the app.
assert_link() {
	resolve "$1" "https://paperless.example.com/documents/$2/details" "${TMP_DIR}/document-link.json"
	assert_response "$3" "${TMP_DIR}/document-link.json" "${@:4}"
}

# The same for a link to the document with the archive serial number $2.
assert_number_link() {
	resolve "$1" "https://paperless.example.com/asn/$2" "${TMP_DIR}/number-link.json"
	assert_response "$3" "${TMP_DIR}/number-link.json" "${@:4}"
}

# Asks the API of Nextcloud's dashboard as the user $1 for the widgets that it offers,
# for $2 widgets, as the apps for phones do, or for the items of a widget of the app, for
# $2 items of the newest documents and for $2 own of the user's own search and $2 second of
# their second one, as its web page does. The answer lands in the file $3.
dashboard() {
	user="$1"
	output="$3"
	case "$2" in
		widgets) path='api/v1/widgets' ;;
		items) path='api/v2/widget-items?widgets%5B%5D=paperless_unified_search-recent' ;;
		own) path='api/v2/widget-items?widgets%5B%5D=paperless_unified_search-search' ;;
		second) path='api/v2/widget-items?widgets%5B%5D=paperless_unified_search-search-2' ;;
	esac
	curl --fail-with-body --silent --show-error \
		--user "${user}:${PASSWORD}" \
		--header 'Accept: application/json' \
		--header 'OCS-APIRequest: true' \
		--output "${output}" \
		"${BASE_URL}/ocs/v2.php/apps/dashboard/${path}"
}

cd "${REPOSITORY_ROOT}"
"${COMPOSE[@]}" down --volumes --remove-orphans --timeout 0 >/dev/null 2>&1 || true
# The browser is needed only at the end: its image loads while Nextcloud sets itself up.
# run-all.sh loads it once for all versions and sets E2E_SKIP_PLAYWRIGHT_PULL=1.
if [[ "${E2E_SKIP_PLAYWRIGHT_PULL:-0}" != "1" ]]; then
	"${DOCKER_BIN}" pull --quiet "${PLAYWRIGHT_IMAGE}" >/dev/null 2>&1 &
	PLAYWRIGHT_PULL=$!
fi
phase "Start Nextcloud and the mock of Paperless"
"${COMPOSE[@]}" up --detach --wait --wait-timeout 240 --quiet-pull
"${DOCKER_BIN}" exec --user www-data "${NEXTCLOUD}" sh -c "mkdir -p ${OCC_CACHE}"

phase "Set up Nextcloud and the app"
# Each call of occ starts PHP and Nextcloud anew, which takes a few seconds while
# run-all.sh tests three versions at once. So occ does only what needs it, and the rest
# comes from the web server, which runs anyway. Nextcloud keeps its protection against
# addresses of the local network: the app reaches the mock only through its own switch.
# Nearly every request of these tests signs in with a password, and Nextcloud checks each with
# Argon2id, which is slow on purpose: about half the time of the CPU that a search takes. The
# passwords of the tests are no secret, so their hashes take the least that PHP allows.
"${DOCKER_BIN}" exec --interactive --user www-data "${NEXTCLOUD}" sh -c 'cat > config/hashing.config.php' <<'PHP'
<?php
$CONFIG = ['hashingMemoryCost' => 8, 'hashingTimeCost' => 1];
PHP
if ! curl --silent "${BASE_URL}/status.php" | grep --fixed-strings '"installed":true' >/dev/null; then
	occ maintenance:install \
		"${database_options[@]}" \
		--admin-user=e2e-admin \
		--admin-pass="${PASSWORD}" >/dev/null
fi
if [[ "$(occ config:system:get dbtype)" != "${DATABASE/sqlite/sqlite3}" ]]; then
	echo "Nextcloud runs on $(occ config:system:get dbtype), not on ${DATABASE}, as E2E_DATABASE asks." >&2
	exit 1
fi
# Nextcloud always trusts 127.0.0.1, where the tests reach it. The browser of the
# accessibility check reaches it by its name in the network of the project.
occ config:system:set trusted_domains 1 --value=nextcloud >/dev/null
# Nextcloud logs a deprecation of PHP at debug and a notice at info, below its log level,
# warning, so that the log would hold neither. The condition logs every record of PHP
# and of the app at debug, and assert_log.py fails at the end on each deprecation,
# notice and warning raised in a file of the app: the images run a newer PHP than the
# unit tests, so only these tests see what it deprecates. The log level debug for all
# would do the same, with a trace for each query of the database that reads a table
# that the request wrote, 100 MB within the first minute. Set before the app is
# enabled, so that the log holds its first run too.
occ config:system:set log.condition --type=json --value='{"apps":["PHP","paperless_unified_search"]}' >/dev/null
# PHP hands Nextcloud only the errors that error_reporting names. The images have no
# php.ini and so name all, E_ALL; php.ini-production would leave out the deprecations.
if ! "${DOCKER_BIN}" exec --interactive "${NEXTCLOUD}" php -r 'exit(error_reporting() === E_ALL ? 0 : 1);'; then
	echo "PHP of the image of Nextcloud reports not every error, as error_reporting leaves some out, so the check of the log would miss them: set error_reporting = E_ALL." >&2
	exit 1
fi
# The coming Nextcloud of canary.sh is newer than max-version of appinfo/info.xml:
# --force enables the app there anyway, without making it compatible.
enable_options=()
if [[ "${E2E_IGNORE_MAX_VERSION:-0}" == "1" ]]; then
	enable_options+=(--force)
fi
occ app:enable "${enable_options[@]}" paperless_unified_search >/dev/null
occ router:list \
	| grep --fixed-strings 'paperless_unified_search.settings.save' \
	| grep --fixed-strings '/apps/paperless_unified_search/settings' >/dev/null
# Every update of the app runs its repair step, and so does maintenance:repair, which
# removes the last failed search that version 0.3.0 kept and the history replaced.
# 0.3.0 stored both keys as lazy values, which a plain read of the app config skips.
occ config:app:set paperless_unified_search last_failure --value='{"time":1791500000}' --type=array --lazy >/dev/null
occ config:app:set paperless_unified_search last_recovery --value=1791500060 --type=integer --lazy >/dev/null
occ maintenance:repair >"${TMP_DIR}/repair.log"
if ! grep --fixed-strings 'Remove the last failed search that Paperless Unified Search 0.3.0 kept' \
	"${TMP_DIR}/repair.log" >/dev/null; then
	echo "occ maintenance:repair didn't run the repair step of the app." >&2
	exit 1
fi
for key in last_failure last_recovery; do
	if occ config:app:get paperless_unified_search "${key}" >/dev/null; then
		echo "The repair step left ${key} of version 0.3.0." >&2
		exit 1
	fi
done

# The password policy would check every new password against the public list of
# Have I Been Pwned, and no test may depend on a service outside the runner. The
# first-run wizard would cover the pages that the accessibility check opens. The web
# server turns both off itself: after occ, it would go on seeing them for up to three
# seconds, as long as it caches the settings of the apps, and check the passwords of
# the users below.
for app in password_policy firstrunwizard; do
	expect_status 200 "Turning off ${app}" \
		--user "e2e-admin:${PASSWORD}" \
		--request DELETE \
		"${BASE_URL}/ocs/v2.php/cloud/apps/${app}"
done
for user in e2e-user e2e-other e2e-writer; do
	expect_status 200 "Creating the user ${user}" \
		--user "e2e-admin:${PASSWORD}" \
		--data-urlencode "userid=${user}" \
		--data-urlencode "password=${PASSWORD}" \
		"${BASE_URL}/ocs/v2.php/cloud/users"
done
# Previews of PDF files, which Nextcloud draws with Imagick once enabledPreviewProviders
# names them, so that a result links the preview of its file. The image has no
# Ghostscript, so Nextcloud answers such a preview with the icon of PDF files. A file in
# config/, which Nextcloud adds to config.php, costs no start of occ.
"${DOCKER_BIN}" exec --interactive --user www-data "${NEXTCLOUD}" sh -c 'cat > config/previews.config.php' <<'PHP'
<?php
$CONFIG = ['enabledPreviewProviders' => ['OC\\Preview\\PNG', 'OC\\Preview\\JPEG', 'OC\\Preview\\PDF']];
PHP
phase "Restart Nextcloud"
"${COMPOSE[@]}" restart nextcloud >/dev/null
"${COMPOSE[@]}" up --detach --wait --wait-timeout 120 >/dev/null

phase "Check the settings, the routes and the search"
# The administration settings render the form with its save and reset routes (#25).
admin_settings "${TMP_DIR}/admin-settings.html"
for attribute in data-save-url data-reset-url; do
	if ! grep --fixed-strings "${attribute}=\"/apps/paperless_unified_search/settings\"" \
		"${TMP_DIR}/admin-settings.html" >/dev/null; then
		echo "The administration settings render no ${attribute}." >&2
		exit 1
	fi
done

# The navigation of the administration settings lists the app's own section on
# every page (#25): Nextcloud 33 as links, Nextcloud 34 and newer in the initial state
# sections of the app settings, which initial_state.py reads in either form: a hidden
# input of Base64 up to Nextcloud 35, and one JSON document of every app from 36 on.
curl --fail-with-body --silent --show-error \
	--user "e2e-admin:${PASSWORD}" \
	--output "${TMP_DIR}/admin-overview.html" \
	"${BASE_URL}/index.php/settings/admin/overview"
SECTIONS="$("${DOCKER_BIN}" exec --interactive "${MOCK}" python /mock/initial_state.py settings sections \
	<"${TMP_DIR}/admin-overview.html" || true)"
if ! grep --fixed-strings '/settings/admin/paperless_unified_search"' "${TMP_DIR}/admin-overview.html" >/dev/null &&
	! grep --fixed-strings '"id":"paperless_unified_search"' <<<"${SECTIONS}" >/dev/null; then
	echo "The navigation of the administration settings lists no Paperless Unified Search section." >&2
	exit 1
fi

# Nextcloud loads the routes of appinfo/routes.php only for apps that are already
# loaded. The app's attribute routes exist without that, as in a PHP script (#25).
# shellcheck disable=SC2016
ROUTE="$("${DOCKER_BIN}" exec --interactive --user www-data "${NEXTCLOUD}" php -r '
	require "/var/www/html/lib/base.php";
	echo "route=", \OCP\Server::get(\OCP\IURLGenerator::class)->linkToRoute("paperless_unified_search.settings.save"), "\n";
' 2>/dev/null | grep '^route=')"
if [[ "${ROUTE}" != *"/apps/paperless_unified_search/settings" ]]; then
	echo "The settings route is missing before the app is loaded: ${ROUTE}" >&2
	exit 1
fi

SETTINGS_URL="${BASE_URL}/apps/paperless_unified_search/settings"
# Nextcloud refuses addresses of the local network, such as the one of the mock, to
# every request that doesn't allow them, and config.php allows them to none here
# (#117). Without the switch of the app, the test of the connection fails before any
# request leaves Nextcloud, and the answer names the switch; with it, the app reaches
# the mock, for that test and for every search below.
requests="$(mock_requests)"
expect_status 400 'Saving the mock without the switch for the local network' \
	--user "e2e-admin:${PASSWORD}" \
	--request POST \
	--data-urlencode 'url=http://paperless-mock:8080' \
	--data-urlencode 'token=e2e-only-token' \
	--data-urlencode 'allowLocal=0' \
	--data-urlencode 'archiveOwner=e2e-user' \
	"${SETTINGS_URL}"
if ! grep --fixed-strings 'Paperless runs in my local network' "${TMP_DIR}/answer.json" >/dev/null; then
	echo "The refused save of an address of the local network doesn't name the switch: $(cat "${TMP_DIR}/answer.json")" >&2
	exit 1
fi
expect_text '"code":"local_address"' "${TMP_DIR}/answer.json" \
	"The refused save of an address of the local network has the wrong code: $(cat "${TMP_DIR}/answer.json")"
if [[ "$(mock_requests)" != "${requests}" ]]; then
	echo "The save without the switch for the local network reached the mock." >&2
	exit 1
fi

# Without the switch, the DNS pinning of Nextcloud, on by default, resolves the name
# itself and reports a name without a record as a refused local address. The answer
# names the misspelled host instead of the switch, which would lift the protection for
# a URL that can't work anyway (#120).
expect_status 400 'Saving a host that does not resolve, without the switch for the local network' \
	--user "e2e-admin:${PASSWORD}" \
	--request POST \
	--data-urlencode 'url=https://paperless.invalid' \
	--data-urlencode 'token=e2e-only-token' \
	--data-urlencode 'allowLocal=0' \
	--data-urlencode 'archiveOwner=e2e-user' \
	"${SETTINGS_URL}"
expect_text '"code":"unknown_host"' "${TMP_DIR}/answer.json" \
	"A host that does not resolve isn't named as one: $(cat "${TMP_DIR}/answer.json")"

# Until the app is set up, the dashboard doesn't offer its widget (#167).
dashboard e2e-user widgets "${TMP_DIR}/widgets-unconfigured.json"
assert_dashboard unlisted "${TMP_DIR}/widgets-unconfigured.json"

# occ sets the app up as the settings page does, for Ansible, Docker and other scripts,
# with the token from the standard input instead of the command line (#136). It saves
# the settings once the mock answers, and says so without the token; the test command
# then tests them and exits with 0.
printf '%s\n' 'e2e-only-token' \
	| occ paperless_unified_search:setup --url=http://paperless-mock:8080 \
		--archive-account=e2e-user --allow-local --no-always-search --token-stdin \
		>"${TMP_DIR}/setup.txt"
expect_text 'Paperless 3.3.0 (API 10) answers at http://paperless-mock:8080. The settings are saved.' \
	"${TMP_DIR}/setup.txt" "occ didn't set the app up: $(cat "${TMP_DIR}/setup.txt")"
occ paperless_unified_search:test >"${TMP_DIR}/test.txt"
if grep --fixed-strings 'e2e-only-token' "${TMP_DIR}/setup.txt" "${TMP_DIR}/test.txt" >/dev/null; then
	echo "occ showed the Paperless API token." >&2
	exit 1
fi

# Without an archive account of its own, the app takes the one of Paperless Sync, which
# stores it as a lazy value since its version 0.3.0 (#166). Then back to e2e-user, which
# the tests below expect, without Paperless Sync.
occ config:app:set paperless_sync target_user --value=e2e-user --lazy >/dev/null
occ paperless_unified_search:setup --url=http://paperless-mock:8080 --archive-account= \
	>"${TMP_DIR}/setup-sync.txt"
expect_text 'Archive account: e2e-user, the account of Paperless Sync' "${TMP_DIR}/setup-sync.txt" \
	"occ didn't take the archive account of Paperless Sync: $(cat "${TMP_DIR}/setup-sync.txt")"
occ paperless_unified_search:setup --url=http://paperless-mock:8080 --archive-account=e2e-user >/dev/null
occ config:app:delete paperless_sync target_user >/dev/null

# Only administrators may change the settings (#99). Nextcloud answers a user who isn't
# one with 403 and a request without a login with 401, and the settings stay as they are.
for login in e2e-user anonymous; do
	credentials=()
	expected=401
	if [[ "${login}" == e2e-user ]]; then
		credentials=(--user "e2e-user:${PASSWORD}")
		expected=403
	fi
	expect_status "${expected}" "Saving the settings as ${login}" "${credentials[@]}" \
		--request POST \
		--data-urlencode 'url=http://other-host:8080' \
		--data-urlencode 'token=' \
		"${SETTINGS_URL}"
	expect_status "${expected}" "Disconnect as ${login}" "${credentials[@]}" \
		--request DELETE \
		"${SETTINGS_URL}"
	expect_status "${expected}" "Clear history as ${login}" "${credentials[@]}" \
		--request DELETE \
		"${SETTINGS_URL}/diagnostics"
	expect_status "${expected}" "Try a search as ${login}" "${credentials[@]}" \
		--request POST \
		--data-urlencode 'term=mobiletest' \
		--data-urlencode 'user=e2e-admin' \
		"${SETTINGS_URL}/try"
done
# Nor may another site do it with the browser of an administrator: a request with neither
# the request token of the page nor the header OCS-APIRequest, which no other site can send,
# gets 412.
for method in POST DELETE; do
	status="$(curl --silent --show-error \
		--user "e2e-admin:${PASSWORD}" \
		--header 'Accept: application/json' \
		--request "${method}" \
		--data-urlencode 'url=http://other-host:8080' \
		--output "${TMP_DIR}/answer.json" \
		--write-out '%{http_code}' \
		"${SETTINGS_URL}")"
	if [[ "${status}" != 412 ]]; then
		echo "Nextcloud answered a ${method} of the settings from another site with HTTP ${status} instead of 412." >&2
		exit 1
	fi
done
if [[ "$(occ config:app:get paperless_unified_search paperless_url)" != 'http://paperless-mock:8080' ]]; then
	echo "A request of a user who isn't an administrator, or of another site, changed the settings." >&2
	exit 1
fi

# A blank token keeps the stored one only for the server it was saved for (#99). The
# mock answers as other-host too, so a test of the connection there would reach it: the
# refused save sends it nothing, while a save with a token does, and so does the one
# that returns to the mock's own name.
requests="$(mock_requests)"
expect_status 400 'Saving another server without a token' \
	--user "e2e-admin:${PASSWORD}" \
	--request POST \
	--data-urlencode 'url=http://other-host:8080' \
	--data-urlencode 'token=' \
	--data-urlencode 'archiveOwner=e2e-user' \
	"${SETTINGS_URL}"
if ! grep --fixed-strings 'Enter the API token again' "${TMP_DIR}/answer.json" >/dev/null; then
	echo "The refused save of another server doesn't ask for the token: $(cat "${TMP_DIR}/answer.json")" >&2
	exit 1
fi
for url in http://other-host:8080 http://paperless-mock:8080; do
	expect_status 200 "Saving ${url} with a token" \
		--user "e2e-admin:${PASSWORD}" \
		--request POST \
		--data-urlencode "url=${url}" \
		--data-urlencode 'allowLocal=1' \
		--data-urlencode 'token=e2e-only-token' \
		--data-urlencode 'archiveOwner=e2e-user' \
		"${SETTINGS_URL}"
done
# Each save asks for the first document, and for the newest ones for the warning about
# names that the account of the token can't see.
received=$(($(mock_requests) - requests))
if [[ "${received}" -ne 4 ]]; then
	echo "The mock received ${received} request(s) instead of the 4 of the 2 saves with a token." >&2
	exit 1
fi
# The test of the connection stores the version that the answer of Paperless names, which
# decides whether a query goes to the simple mode of its search (#128).
if ! grep --fixed-strings '"paperlessVersion":"3.3.0","paperlessApiVersion":"10"' "${TMP_DIR}/answer.json" >/dev/null; then
	echo "The save doesn't name the version of Paperless: $(cat "${TMP_DIR}/answer.json")" >&2
	exit 1
fi

# A failed test of the connection names its cause in the language of the administrator,
# with a code that says what failed (#120). An account set to Deutsch (Förmlich: Sie) has
# the language de_DE, which the app brings as well: without it, Nextcloud would show the
# app in English there. While a connection is stored, the save still stores the options
# that don't depend on Paperless, here another archive account and the global search,
# and keeps the URL, the token and the switch for the local network (#410); the answer
# holds the settings as stored and connectionFailure. A save with a blank token then puts
# the options back, which only works while the token that the mock accepts is stored.
stored_settings() {
	local key
	for key in "$@"; do
		printf '%s=%s\n' "${key}" "$(occ config:app:get paperless_unified_search "${key}")"
	done
}
connection_before="$(stored_settings paperless_url allow_local)"
options_before="$(stored_settings archive_owner always_search)"
language de
expect_status 200 'Saving a token that Paperless refuses, in German' \
	--user "e2e-admin:${PASSWORD}" \
	--request POST \
	--data-urlencode 'url=http://paperless-mock:8080' \
	--data-urlencode 'allowLocal=1' \
	--data-urlencode 'token=e2e-wrong-token' \
	--data-urlencode 'alwaysSearch=1' \
	--data-urlencode 'archiveOwner=e2e-admin' \
	"${SETTINGS_URL}"
expect_text 'Paperless hat das API-Token abgelehnt (HTTP 401)' "${TMP_DIR}/answer.json" \
	"The refused token isn't named in German: $(cat "${TMP_DIR}/answer.json")"
expect_text 'bis ein Test der Verbindung gelingt' "${TMP_DIR}/answer.json" \
	"The refused save doesn't say in German that it saved the other settings: $(cat "${TMP_DIR}/answer.json")"
expect_text '"code":"unauthorized"' "${TMP_DIR}/answer.json" \
	"The refused token has no code: $(cat "${TMP_DIR}/answer.json")"
expect_text '"archiveOwner":"e2e-admin"' "${TMP_DIR}/answer.json" \
	"The refused save doesn't answer the options as stored: $(cat "${TMP_DIR}/answer.json")"
admin_settings "${TMP_DIR}/admin-settings-de.html"
expect_text 'Verbindung testen und speichern' "${TMP_DIR}/admin-settings-de.html" \
	'The settings page of an administrator who speaks German is not in German.'
expect_text 'Verwende ein eigenes Paperless-Konto' "${TMP_DIR}/admin-settings-de.html" \
	'The settings page in German does not address the administrator informally.'
language de_DE
admin_settings "${TMP_DIR}/admin-settings-de-formal.html"
expect_text 'Verwenden Sie ein eigenes Paperless-Konto' "${TMP_DIR}/admin-settings-de-formal.html" \
	'The settings page of an administrator set to Deutsch (Förmlich: Sie) is not in formal German.'
language en
connection_after="$(stored_settings paperless_url allow_local)"
if [[ "${connection_after}" != "${connection_before}" ]]; then
	printf 'The refused save changed the connection from\n%s\nto\n%s\n' "${connection_before}" "${connection_after}" >&2
	exit 1
fi
options_after="$(stored_settings archive_owner always_search)"
if [[ "${options_after}" == "${options_before}" || "$(occ config:app:get paperless_unified_search archive_owner)" != e2e-admin ]]; then
	printf 'The refused save did not store the options: before\n%s\nafter\n%s\n' "${options_before}" "${options_after}" >&2
	exit 1
fi
expect_status 200 'Saving the options back with the stored token' \
	--user "e2e-admin:${PASSWORD}" \
	--request POST \
	--data-urlencode 'url=http://paperless-mock:8080' \
	--data-urlencode 'allowLocal=1' \
	--data-urlencode 'token=' \
	--data-urlencode 'alwaysSearch=0' \
	--data-urlencode 'archiveOwner=e2e-user' \
	"${SETTINGS_URL}"
if grep --quiet --fixed-strings 'connectionFailure' "${TMP_DIR}/answer.json"; then
	echo "The stored token no longer reaches the mock after the refused save: $(cat "${TMP_DIR}/answer.json")" >&2
	exit 1
fi
options_restored="$(stored_settings archive_owner always_search)"
if [[ "${options_restored}" != "${options_before}" ]]; then
	printf 'The options did not go back from\n%s\nto\n%s\n' "${options_restored}" "${options_before}" >&2
	exit 1
fi

MKCOL_STATUS="$(curl --silent --output /dev/null --write-out '%{http_code}' \
	--user "e2e-user:${PASSWORD}" \
	--request MKCOL \
	"${BASE_URL}/remote.php/dav/files/e2e-user/Documents")"
if [[ "${MKCOL_STATUS}" != "201" && "${MKCOL_STATUS}" != "405" ]]; then
	echo "Unexpected WebDAV MKCOL status: ${MKCOL_STATUS}" >&2
	exit 1
fi

# A real PDF, which the Viewer draws when the search dialog opens it.
upload_pdf e2e-user 'Documents/Mobile%20viewer%20test%20%5BP123%5D.pdf' 'Synthetic PDF fixture for Paperless Unified Search E2E.'

curl --fail-with-body --silent --show-error \
	--user "e2e-user:${PASSWORD}" \
	--header 'Accept: application/json' \
	--header 'OCS-APIRequest: true' \
	--output "${TMP_DIR}/providers-external.json" \
	"${BASE_URL}/ocs/v2.php/search/providers"
assert_response external "${TMP_DIR}/providers-external.json"

# A user may include Paperless in every search of their own, in the personal settings,
# so that Nextcloud no longer counts it among the connected services for that user
# alone: e2e-user then finds it without the switch, e2e-admin still needs it, and
# nobody does while the administrators don't let users choose it (#220). The route
# takes only a user who signed in.
providers_of() {
	curl --fail-with-body --silent --show-error \
		--user "$1:${PASSWORD}" \
		--header 'Accept: application/json' \
		--header 'OCS-APIRequest: true' \
		--output "$2" \
		"${BASE_URL}/ocs/v2.php/search/providers"
}
choose_always_search() {
	expect_status "$1" "$2" \
		--user "e2e-user:${PASSWORD}" \
		--request POST \
		--data-urlencode "alwaysSearch=$3" \
		"${PERSONAL_URL}"
}
let_users_always_search() {
	expect_status 200 "$1" \
		--user "e2e-admin:${PASSWORD}" \
		--request POST \
		--data-urlencode 'url=http://paperless-mock:8080' \
		--data-urlencode 'allowLocal=1' \
		--data-urlencode 'token=' \
		--data-urlencode 'alwaysSearch=0' \
		--data-urlencode "personalAlwaysSearch=$2" \
		--data-urlencode 'archiveOwner=e2e-user' \
		"${SETTINGS_URL}"
}
PERSONAL_URL="${BASE_URL}/apps/paperless_unified_search/personal"
expect_status 401 'Choosing to always search Paperless without a login' \
	--request POST \
	--data-urlencode 'alwaysSearch=1' \
	"${PERSONAL_URL}"
choose_always_search 200 'Choosing to always search Paperless' 1
expect_text '{"alwaysSearch":true}' "${TMP_DIR}/answer.json" \
	"The choice to always search Paperless isn't stored: $(cat "${TMP_DIR}/answer.json")"
if [[ "$(occ user:setting e2e-user paperless_unified_search always_search)" != 1 ]]; then
	echo "The choice of e2e-user isn't its user preference always_search." >&2
	exit 1
fi
providers_of e2e-user "${TMP_DIR}/providers-personal.json"
assert_response trusted "${TMP_DIR}/providers-personal.json"
providers_of e2e-admin "${TMP_DIR}/providers-personal-admin.json"
assert_response external "${TMP_DIR}/providers-personal-admin.json"
let_users_always_search 'Not letting users always search Paperless' 0
expect_text '"personalAlwaysSearch":false' "${TMP_DIR}/answer.json" \
	"The settings don't say that users may not always search Paperless: $(cat "${TMP_DIR}/answer.json")"
providers_of e2e-user "${TMP_DIR}/providers-personal-off.json"
assert_response external "${TMP_DIR}/providers-personal-off.json"
choose_always_search 403 'Choosing to always search Paperless while users may not' 0
expect_text '"code":"not_allowed"' "${TMP_DIR}/answer.json" \
	"The refused choice has no code: $(cat "${TMP_DIR}/answer.json")"
let_users_always_search 'Letting users always search Paperless again' 1
providers_of e2e-user "${TMP_DIR}/providers-personal-again.json"
assert_response trusted "${TMP_DIR}/providers-personal-again.json"
choose_always_search 200 'Taking back the choice to always search Paperless' 0
providers_of e2e-user "${TMP_DIR}/providers-personal-back.json"
assert_response external "${TMP_DIR}/providers-personal-back.json"

# The smart picker offers Paperless documents with an icon that Nextcloud serves, and
# searches through the search provider (#110).
curl --fail-with-body --silent --show-error \
	--user "e2e-user:${PASSWORD}" \
	--header 'Accept: application/json' \
	--header 'OCS-APIRequest: true' \
	--output "${TMP_DIR}/picker.json" \
	"${BASE_URL}/ocs/v2.php/references/providers"
ICON="$(assert_response picker "${TMP_DIR}/picker.json")"
curl --fail --silent --show-error --output /dev/null "${BASE_URL}${ICON}"

search e2e-user 'Mozilla/5.0 (Macintosh) AppleWebKit/605.1.15 Safari/605.1.15' "${TMP_DIR}/browser.json"
assert_response browser "${TMP_DIR}/browser.json"
# The preview of the result: an image for the user, who can open its file, and nothing
# for anyone else.
PREVIEW="$(assert_response preview "${TMP_DIR}/browser.json")"
PREVIEW_TYPE="$(curl --fail --silent --show-error --location \
	--user "e2e-user:${PASSWORD}" \
	--output /dev/null \
	--write-out '%{content_type}' \
	"${PREVIEW}")"
if [[ "${PREVIEW_TYPE}" != image/* ]]; then
	echo "The preview of the result is no image, but ${PREVIEW_TYPE}: ${PREVIEW}" >&2
	exit 1
fi
expect_status 404 "The preview of the result for e2e-other" --user "e2e-other:${PASSWORD}" "${PREVIEW}"
# The date of the result and the name of the provider in the language of the user, also
# in one of the languages that came after German, French (#228).
language de e2e-user
search e2e-user 'Mozilla/5.0 (Macintosh) AppleWebKit/605.1.15 Safari/605.1.15' "${TMP_DIR}/german.json"
assert_response german "${TMP_DIR}/german.json"
language fr e2e-user
search e2e-user 'Mozilla/5.0 (Macintosh) AppleWebKit/605.1.15 Safari/605.1.15' "${TMP_DIR}/french.json"
assert_response french "${TMP_DIR}/french.json"
language en e2e-user
# The link that the smart picker inserts for this result, which Nextcloud renders as the
# preview of the file for whoever can open it, and as a bare link for anyone else.
LINK="$(assert_response link "${TMP_DIR}/browser.json")"
resolve e2e-user "${LINK}" "${TMP_DIR}/link-owner.json"
assert_response file-link "${TMP_DIR}/link-owner.json"

search e2e-user 'Mozilla/5.0 (iOS) Nextcloud-iOS/7.1.0' "${TMP_DIR}/ios.json"
assert_response ios "${TMP_DIR}/ios.json"

search e2e-user 'Mozilla/5.0 (Android) Nextcloud-android/20260390' "${TMP_DIR}/android.json"
assert_response android "${TMP_DIR}/android.json"

search e2e-other 'Mozilla/5.0 (Android) Nextcloud-android/20260390' "${TMP_DIR}/inaccessible.json"
assert_response no-results "${TMP_DIR}/inaccessible.json"

# The dashboard lists the documents that Paperless added last, newest first, which the
# user can open (#167): the mock added 999 after 123, but no file stands for it, and the
# documents of the demo are no files of the archive account here. e2e-other, whom the
# archive account shares no file with yet, sees a widget that says so, with a link to
# the files shared with it, which the archive account doesn't get. The newest documents
# are the same for every user: the dashboards of a minute cost Paperless one request.
requests="$(mock_requests)"
dashboard e2e-user widgets "${TMP_DIR}/widgets-owner.json"
assert_dashboard listed "${TMP_DIR}/widgets-owner.json" owner
dashboard e2e-user items "${TMP_DIR}/widget-owner.json"
assert_dashboard items "${TMP_DIR}/widget-owner.json" 'Mobile viewer test'
dashboard e2e-other widgets "${TMP_DIR}/widgets-reader.json"
SHARED_WITH_YOU="$(assert_dashboard listed "${TMP_DIR}/widgets-reader.json" reader)"
expect_status 200 'The files shared with e2e-other' --user "e2e-other:${PASSWORD}" "${SHARED_WITH_YOU}"
dashboard e2e-other items "${TMP_DIR}/widget-unshared.json"
assert_dashboard empty "${TMP_DIR}/widget-unshared.json" 'None of the newest Paperless documents has a file that you can open.'
dashboard e2e-user items "${TMP_DIR}/widget-owner-again.json"
assert_dashboard items "${TMP_DIR}/widget-owner-again.json" 'Mobile viewer test'
if (($(mock_requests) - requests != 1)); then
	echo "The dashboards of a minute asked Paperless $(($(mock_requests) - requests)) times for its newest documents instead of once." >&2
	exit 1
fi
# The own search of e2e-other on the dashboard: without one, the widget leads to the
# personal settings, which then store it with its title. A document that no file of the
# archive account shows to e2e-other stays out of it, as out of the search, and a search
# that Paperless can't read is refused.
DASHBOARD_URL="${BASE_URL}/apps/paperless_unified_search/personal/dashboard"
save_dashboard_search() {
	expect_status "$1" "Saving the search $2 of the dashboard" \
		--user "e2e-other:${PASSWORD}" \
		--request POST \
		--data-urlencode "term=$2" \
		--data-urlencode "title=${3:-}" \
		"${DASHBOARD_URL}"
}
assert_dashboard own "${TMP_DIR}/widgets-reader.json" setup 'My Paperless search' 'Choose a search'
save_dashboard_search 400 'created:[2026 to'
expect_text '"code":"query_rejected"' "${TMP_DIR}/answer.json" \
	"The dashboard took a search that Paperless can't read: $(cat "${TMP_DIR}/answer.json")"
save_dashboard_search 200 mobiletest 'Mobile letters'
expect_text '{"term":"mobiletest","title":"Mobile letters","searches":[{"term":"mobiletest","title":"Mobile letters"}],"checked":true}' "${TMP_DIR}/answer.json" \
	"The search of the dashboard wasn't stored: $(cat "${TMP_DIR}/answer.json")"
dashboard e2e-other widgets "${TMP_DIR}/widgets-own.json"
assert_dashboard own "${TMP_DIR}/widgets-own.json" setup 'Mobile letters' 'Change the search'
dashboard e2e-other own "${TMP_DIR}/widget-own-unshared.json"
assert_dashboard own "${TMP_DIR}/widget-own-unshared.json" empty 'Your search finds no document that you can open.'
# A second search is a list of its own beside the first, which the dashboard offers to nobody
# else, and it shows as little of a document that e2e-other can't open.
assert_dashboard second "${TMP_DIR}/widgets-own.json" unlisted
expect_status 200 'Saving two searches of the dashboard' \
	--user "e2e-other:${PASSWORD}" \
	--request POST \
	--data-urlencode 'searches[0][term]=mobiletest' \
	--data-urlencode 'searches[0][title]=Mobile letters' \
	--data-urlencode 'searches[1][term]=tag:paid' \
	--data-urlencode 'searches[1][title]=Paid' \
	"${DASHBOARD_URL}"
dashboard e2e-other widgets "${TMP_DIR}/widgets-second.json"
assert_dashboard own "${TMP_DIR}/widgets-second.json" setup 'Mobile letters' 'Change the search'
assert_dashboard second "${TMP_DIR}/widgets-second.json" setup 'Paid' 'Change the search'
dashboard e2e-user widgets "${TMP_DIR}/widgets-second-owner.json"
assert_dashboard second "${TMP_DIR}/widgets-second-owner.json" unlisted
dashboard e2e-other second "${TMP_DIR}/widget-second-unshared.json"
assert_dashboard second "${TMP_DIR}/widget-second-unshared.json" empty 'Your search finds no document that you can open.'
# The widget speaks the language of the user, such as French (#228): its title, its link
# to the files shared with the user and its message without documents.
language fr e2e-other
dashboard e2e-other widgets "${TMP_DIR}/widgets-french.json"
assert_dashboard translated "${TMP_DIR}/widgets-french.json" 'Nouveau dans Paperless' 'Fichiers partagés avec vous'
dashboard e2e-other items "${TMP_DIR}/widget-french.json"
# The apostrophe of the French message is the typographic one that the catalog has.
# shellcheck disable=SC1112
assert_dashboard empty "${TMP_DIR}/widget-french.json" 'Aucun des documents Paperless les plus récents n’a de fichier que vous pouvez ouvrir.'
language en e2e-other
# occ names the reason of each document that the search leaves out (#136): the archive
# account hasn't shared the file of 123 with e2e-other, and no file stands for 999.
occ paperless_unified_search:search e2e-other mobiletest --explain --json >"${TMP_DIR}/explain-unshared.json"
assert_occ verdicts "${TMP_DIR}/explain-unshared.json" '123=not_shared=/Documents/Mobile viewer test [P123].pdf' 999=no_file
# Try a search of the settings page gives administrators the same answer without a
# shell, with the IDs, titles and tags alone, and refuses an account that doesn't exist.
# $3 is the term, mobiletest unless given.
try_search() {
	expect_status "$1" "Trying a search as $2" \
		--user "e2e-admin:${PASSWORD}" \
		--request POST \
		--data-urlencode "term=${3:-mobiletest}" \
		--data-urlencode "user=$2" \
		"${SETTINGS_URL}/try"
}
try_search 200 e2e-other
assert_occ try "${TMP_DIR}/answer.json" e2e-other 123=not_shared 999=no_file
try_search 400 nobody
expect_text '"code":"unknown_user"' "${TMP_DIR}/answer.json" \
	"Try a search accepted an account that doesn't exist: $(cat "${TMP_DIR}/answer.json")"
resolve e2e-other "${LINK}" "${TMP_DIR}/link-inaccessible.json"
assert_response no-file-link "${TMP_DIR}/link-inaccessible.json"

# A file whose name only carries the marker, here in the folder of e2e-other, stands for
# no document: only the files of the archive account e2e-user count.
printf '%s\n' 'Not the archived document.' \
	| curl --fail-with-body --silent --show-error \
		--user "e2e-other:${PASSWORD}" \
		--upload-file - \
		"${BASE_URL}/remote.php/dav/files/e2e-other/Copy%20%5BP123%5D.txt" >/dev/null
search e2e-other 'Mozilla/5.0 (Macintosh) AppleWebKit/605.1.15 Safari/605.1.15' "${TMP_DIR}/forged.json"
assert_response no-results "${TMP_DIR}/forged.json"
# Nor does the tab in the sidebar of Files say anything about it: neither for the copy of
# e2e-other, nor for the file of the archive account, whose ID e2e-other may guess, and Paperless
# isn't even asked. The archive account sees the document of its file, as the search shows it.
ARCHIVED_FILE="$(file_id e2e-user 'Documents/Mobile%20viewer%20test%20%5BP123%5D.pdf')"
FORGED_FILE="$(file_id e2e-other 'Copy%20%5BP123%5D.txt')"
requests="$(mock_requests)"
assert_tab e2e-other "${FORGED_FILE}" nothing
assert_tab e2e-other "${ARCHIVED_FILE}" nothing
if (($(mock_requests) != requests)); then
	echo "The tab asked Paperless about a file that stands for no document." >&2
	exit 1
fi
expect_status 401 'The tab without a login' "${BASE_URL}/apps/paperless_unified_search/files/${ARCHIVED_FILE}/document"
assert_tab_as_search e2e-user "${ARCHIVED_FILE}" 'Mobile viewer test'

# Shared by the archive account, its file shows the document to e2e-other as well.
curl --fail-with-body --silent --show-error \
	--user "e2e-user:${PASSWORD}" \
	--header 'Accept: application/json' \
	--header 'OCS-APIRequest: true' \
	--request POST \
	--data-urlencode 'path=/Documents/Mobile viewer test [P123].pdf' \
	--data-urlencode 'shareType=0' \
	--data-urlencode 'shareWith=e2e-other' \
	--data-urlencode 'permissions=1' \
	--output "${TMP_DIR}/share.json" \
	"${BASE_URL}/ocs/v2.php/apps/files_sharing/api/v1/shares"
search e2e-other 'Mozilla/5.0 (Macintosh) AppleWebKit/605.1.15 Safari/605.1.15' "${TMP_DIR}/shared.json"
assert_response shared "${TMP_DIR}/shared.json"
# So does the tab, with what the search shows e2e-other of it, while the copy still says nothing.
assert_tab_as_search e2e-other "${ARCHIVED_FILE}" 'Mobile viewer test'
assert_tab e2e-other "${FORGED_FILE}" nothing
# The dashboard of e2e-other shows it at once: the cache keeps only the newest documents
# of Paperless, not what a user may open.
dashboard e2e-other items "${TMP_DIR}/widget-shared.json"
assert_dashboard items "${TMP_DIR}/widget-shared.json" 'Mobile viewer test'
# So does the own search, and the marker of the document finds it in the search, which it
# doesn't for one that e2e-other can't open.
dashboard e2e-other own "${TMP_DIR}/widget-own-shared.json"
assert_dashboard own "${TMP_DIR}/widget-own-shared.json" items 'Mobile viewer test'
dashboard e2e-other second "${TMP_DIR}/widget-second-shared.json"
assert_dashboard second "${TMP_DIR}/widget-second-shared.json" items 'Mobile viewer test'
search e2e-other 'Mozilla/5.0 (Android) Nextcloud-android/20260390' "${TMP_DIR}/marker.json" '[P123]'
assert_response marker "${TMP_DIR}/marker.json"
# A word that is still being typed finds the document of the longer one that begins with it,
# once Paperless has named its version 3, and nothing for a user who can't open its file.
search e2e-other 'Mozilla/5.0 (Android) Nextcloud-android/20260390' "${TMP_DIR}/inside.json" 'mobilete'
assert_response inside "${TMP_DIR}/inside.json"
search e2e-admin 'Mozilla/5.0 (Android) Nextcloud-android/20260390' "${TMP_DIR}/inside-hidden.json" 'mobilete'
assert_response no-results "${TMP_DIR}/inside-hidden.json"
if ! mock_journal | grep --fixed-strings 'text=mobilete&' >/dev/null; then
	echo "The search didn't look for a word inside longer ones: $(mock_journal | tail -n 20)" >&2
	exit 1
fi
search e2e-other 'Mozilla/5.0 (Android) Nextcloud-android/20260390' "${TMP_DIR}/marker-hidden.json" '[P999]'
assert_response no-results "${TMP_DIR}/marker-hidden.json"
try_search 200 e2e-other '[P999]'
assert_occ try "${TMP_DIR}/answer.json" e2e-other 999=no_file
occ paperless_unified_search:search e2e-other mobiletest --explain --json >"${TMP_DIR}/explain-shared.json"
assert_occ verdicts "${TMP_DIR}/explain-shared.json" '123=shown=/Mobile viewer test [P123].pdf' 999=no_file
try_search 200 e2e-other
assert_occ try "${TMP_DIR}/answer.json" e2e-other 123=shown 999=no_file
# The check of occ compares the documents of Paperless with the files of the archive
# account: the mock lists 123, 999 and the five documents of the demo, and only 123 has
# a file. The mock speaks version 10 of the API, as Paperless-ngx 3 does, whose lists
# have no field all: the check reads the IDs from the pages of the documents, by ID.
occ paperless_unified_search:check >"${TMP_DIR}/check.txt"
expect_text 'Coverage: 1 of 7 Paperless document(s) have a file of the archive account. Without one: 356, 371, 389, 402, 412, 999.' \
	"${TMP_DIR}/check.txt" "occ checked the coverage wrongly: $(cat "${TMP_DIR}/check.txt")"
occ paperless_unified_search:check --json >"${TMP_DIR}/check.json"
assert_occ check "${TMP_DIR}/check.json" 7 1 356 371 389 402 412 999
# The check also says what the account of the API token may do, as /api/ui_settings/ of
# the mock names it: the token of the mock may view documents, correspondents, types and
# tags and change nothing. A token of a superuser works as well, with a warning in occ and
# in the overview of the administration settings; then back to the token of the mock.
assert_occ token "${TMP_DIR}/check.txt"
printf '%s\n' 'e2e-superuser-token' \
	| occ paperless_unified_search:setup --url=http://paperless-mock:8080 --token-stdin >"${TMP_DIR}/setup-superuser.txt"
expect_text 'Warning: The API token belongs to a Superuser of Paperless' "${TMP_DIR}/setup-superuser.txt" \
	"occ saved the token of a superuser without a warning: $(cat "${TMP_DIR}/setup-superuser.txt")"
occ paperless_unified_search:check >"${TMP_DIR}/check-superuser.txt"
assert_occ token "${TMP_DIR}/check-superuser.txt" superuser
occ setupchecks --output=json >"${TMP_DIR}/setupchecks-superuser.json" || true
assert_occ setupcheck "${TMP_DIR}/setupchecks-superuser.json" warning 'The API token belongs to a Superuser of Paperless'
printf '%s\n' 'e2e-only-token' \
	| occ paperless_unified_search:setup --url=http://paperless-mock:8080 --token-stdin >/dev/null
occ paperless_unified_search:check >"${TMP_DIR}/check-viewer.txt"
assert_occ token "${TMP_DIR}/check-viewer.txt"
resolve e2e-other "${LINK}" "${TMP_DIR}/link-shared.json"
assert_response file-link "${TMP_DIR}/link-shared.json"

# Whoever may write into a folder of the archive account can give a file of that account
# the marker of any document (#222). The archive account shares its folder Base with
# e2e-writer read-only and the folder Inbox in it with write permission, as Paperless Sync
# lays out its base folder, and e2e-writer names a file in Inbox after document 999. It
# reaches that one file through both shares: the search leaves it out for e2e-writer
# through either, occ and Try a search name the share with write permission, e2e-other
# still finds 123 in its share that allows only reading, and the check of occ and the
# overview warn about the share until it is gone.
BASE="${BASE_URL}/remote.php/dav/files/e2e-user/Base"
INBOX="${BASE}/Inbox"
expect_status 201 'Creating the folder Base' --user "e2e-user:${PASSWORD}" --request MKCOL "${BASE}"
expect_status 201 'Creating the folder Base/Inbox' --user "e2e-user:${PASSWORD}" --request MKCOL "${INBOX}"
# The ID of the share that Nextcloud answered in the file $1 with.
share_id() {
	"${DOCKER_BIN}" exec --interactive "${MOCK}" python -c 'import json, sys; print(json.load(sys.stdin)["ocs"]["data"]["id"])' <"$1"
}
expect_status 200 'Sharing the folder Base with e2e-writer read-only' \
	--user "e2e-user:${PASSWORD}" \
	--request POST \
	--data-urlencode 'path=/Base' \
	--data-urlencode 'shareType=0' \
	--data-urlencode 'shareWith=e2e-writer' \
	--data-urlencode 'permissions=1' \
	"${BASE_URL}/ocs/v2.php/apps/files_sharing/api/v1/shares"
BASE_SHARE="$(share_id "${TMP_DIR}/answer.json")"
expect_status 200 'Sharing the folder Base/Inbox with e2e-writer with write permission' \
	--user "e2e-user:${PASSWORD}" \
	--request POST \
	--data-urlencode 'path=/Base/Inbox' \
	--data-urlencode 'shareType=0' \
	--data-urlencode 'shareWith=e2e-writer' \
	--data-urlencode 'permissions=15' \
	"${BASE_URL}/ocs/v2.php/apps/files_sharing/api/v1/shares"
WRITER_SHARE="$(share_id "${TMP_DIR}/answer.json")"
printf '%s\n' 'Not document 999.' \
	| curl --fail-with-body --silent --show-error \
		--user "e2e-writer:${PASSWORD}" \
		--upload-file - \
		"${BASE_URL}/remote.php/dav/files/e2e-writer/Inbox/Forged%20%5BP999%5D.txt" >/dev/null
search e2e-writer 'Mozilla/5.0 (Macintosh) AppleWebKit/605.1.15 Safari/605.1.15' "${TMP_DIR}/writable.json"
assert_response no-results "${TMP_DIR}/writable.json"
assert_tab e2e-writer "$(file_id e2e-writer 'Inbox/Forged%20%5BP999%5D.txt')" nothing
occ paperless_unified_search:search e2e-writer mobiletest --explain --json >"${TMP_DIR}/explain-writable.json"
assert_occ verdicts "${TMP_DIR}/explain-writable.json" '123=not_shared=/Documents/Mobile viewer test [P123].pdf' '999=writable'
try_search 200 e2e-writer
assert_occ try "${TMP_DIR}/answer.json" e2e-writer 123=not_shared 999=writable
search e2e-other 'Mozilla/5.0 (Macintosh) AppleWebKit/605.1.15 Safari/605.1.15' "${TMP_DIR}/still-shared.json"
assert_response shared "${TMP_DIR}/still-shared.json"
occ paperless_unified_search:check >"${TMP_DIR}/check-writable.txt"
assert_occ shares "${TMP_DIR}/check-writable.txt" '! Shared: 2 users.' \
	'/Base/Inbox is shared with the user e2e-writer with write permission, so the search shows e2e-writer none of the documents in it. Share it read-only.'
occ setupchecks --output=json >"${TMP_DIR}/setupchecks-writable.json" || true
assert_occ setupcheck "${TMP_DIR}/setupchecks-writable.json" warning 'The archive account e2e-user shares /Base/Inbox with write permission'
for share in "${WRITER_SHARE}" "${BASE_SHARE}"; do
	expect_status 200 "Removing the share ${share} with e2e-writer" \
		--user "e2e-user:${PASSWORD}" \
		--request DELETE \
		"${BASE_URL}/ocs/v2.php/apps/files_sharing/api/v1/shares/${share}"
done
expect_status 204 'Deleting the forged file' --user "e2e-user:${PASSWORD}" --request DELETE "${INBOX}/Forged%20%5BP999%5D.txt"
occ paperless_unified_search:check >"${TMP_DIR}/check-read-only.txt"
assert_occ shares "${TMP_DIR}/check-read-only.txt" '✓ Shared read-only: 1 user.'
occ setupchecks --output=json >"${TMP_DIR}/setupchecks-read-only.json" || true
assert_occ setupcheck "${TMP_DIR}/setupchecks-read-only.json" success 'with the archive account e2e-user. Shared read-only: 1 user.'

# A Team folder, or an external storage that is mounted for several users, has no account
# of its own: Nextcloud names each user who sees a file there as its owner (#408, decision
# 0019). Two external storages of the administrator on one folder, mounted read-only for
# e2e-other and with write permission for e2e-writer, hold a file of document 999: it is a
# file of no trusted account until occ trusts both mounts, then it stands for 999 for
# e2e-other, who may only read it, and occ and Try a search name it writable_mount for
# e2e-writer, who could have named it so.
occ app:enable files_external >/dev/null
"${DOCKER_BIN}" exec --interactive --user www-data "${NEXTCLOUD}" sh -c 'mkdir -p /tmp/e2e-archive && printf "%s\n" "Document 999 in a shared storage." >"/tmp/e2e-archive/Shared storage [P999].txt"'
storage_id() {
	occ files_external:create "$@" | grep --only-matching --extended-regexp '[0-9]+$'
}
READ_ONLY_STORAGE="$(storage_id --applicable-user=e2e-other /Archive local null::null --config datadir=/tmp/e2e-archive)"
occ files_external:option "${READ_ONLY_STORAGE}" readonly true >/dev/null
WRITABLE_STORAGE="$(storage_id --applicable-user=e2e-writer /Archive local null::null --config datadir=/tmp/e2e-archive)"
occ files:scan --path=/e2e-other/files/Archive >/dev/null
occ files:scan --path=/e2e-writer/files/Archive >/dev/null
occ paperless_unified_search:search e2e-other mobiletest --explain --json >"${TMP_DIR}/explain-untrusted.json"
assert_occ verdicts "${TMP_DIR}/explain-untrusted.json" '123=shown' '999=not_owned=/Archive/Shared storage [P999].txt'
# The archive account e2e-user sees neither storage, which the command says, and after it
# sees one, names the other alone.
occ paperless_unified_search:trusted-mounts "external:${READ_ONLY_STORAGE}" "external:${WRITABLE_STORAGE}" >"${TMP_DIR}/trusted-mounts.txt" 2>&1
expect_text "The archive account e2e-user sees nothing of external:${READ_ONLY_STORAGE}, external:${WRITABLE_STORAGE}." "${TMP_DIR}/trusted-mounts.txt" \
	"occ doesn't warn about mounts that the archive account doesn't see: $(cat "${TMP_DIR}/trusted-mounts.txt")"
occ files_external:applicable "${READ_ONLY_STORAGE}" --add-user=e2e-user >/dev/null
occ paperless_unified_search:trusted-mounts >"${TMP_DIR}/trusted-mounts-seen.txt" 2>&1
expect_text "The archive account e2e-user sees nothing of external:${WRITABLE_STORAGE}." "${TMP_DIR}/trusted-mounts-seen.txt" \
	"occ warns about a mount that the archive account sees: $(cat "${TMP_DIR}/trusted-mounts-seen.txt")"
occ files_external:applicable "${READ_ONLY_STORAGE}" --remove-user=e2e-user >/dev/null
occ paperless_unified_search:search e2e-other mobiletest --explain --json >"${TMP_DIR}/explain-trusted.json"
assert_occ verdicts "${TMP_DIR}/explain-trusted.json" '123=shown' '999=shown=/Archive/Shared storage [P999].txt'
occ paperless_unified_search:search e2e-writer mobiletest --explain --json >"${TMP_DIR}/explain-trusted-writable.json"
assert_occ verdicts "${TMP_DIR}/explain-trusted-writable.json" '123=not_shared' '999=writable_mount=/Archive/Shared storage [P999].txt'
# Apache caches the configuration of the apps for up to 3 seconds, so right after occ
# trusted the mounts, Try a search may still answer as before: it asks again for up to 10.
for _ in {1..10}; do
	try_search 200 e2e-writer
	if assert_occ try "${TMP_DIR}/answer.json" e2e-writer 123=not_shared 999=writable_mount >/dev/null 2>&1; then
		break
	fi
	sleep 1
done
assert_occ try "${TMP_DIR}/answer.json" e2e-writer 123=not_shared 999=writable_mount
# The tab follows the same rule: the document for whoever may only read the file there.
assert_tab_as_search e2e-other "$(file_id e2e-other 'Archive/Shared%20storage%20%5BP999%5D.txt')" 'Inaccessible document'
assert_tab e2e-writer "$(file_id e2e-writer 'Archive/Shared%20storage%20%5BP999%5D.txt')" nothing
occ paperless_unified_search:trusted-mounts --none >/dev/null
for storage in "${READ_ONLY_STORAGE}" "${WRITABLE_STORAGE}"; do
	occ files_external:delete --yes "${storage}" >/dev/null
done
occ app:disable files_external >/dev/null

# Since its version 1.1.0, Paperless Sync can give each user the documents that their user
# of Paperless owns as files of their own, and the search shows them (#342, decision 0013):
# with its setting ownership on per-user and e2e-user, the archive account, as its target
# user, the own file of e2e-writer stands for document 999, which the mock names e2e-writer
# the owner of, through the users of Paperless that the account of the token may view.
# e2e-other's file renamed after 999 stands for nothing: occ and Try a search name the file
# of e2e-writer, which isn't shared with e2e-other, and once it is gone, the file of another
# user than the owner. The check passes, counts the file of e2e-writer, as the owner's, and
# not the renamed one, which reads the owners of the documents page by page, and warns of
# nothing.
PER_USER='Paperless Sync also puts copies of the documents that each user may view in Paperless into their own files'
PER_USER_HELP='https://dennis-otto.github.io/paperless-unified-search/troubleshooting.html#paperless-sync-gives-each-user-their-own-archive'
occ config:app:set paperless_sync target_user --value=e2e-user --lazy >/dev/null
occ config:app:set paperless_sync ownership --value=per-user --lazy >/dev/null
# With the address of Paperless in the browser, for the links below, and a group for the link of
# the tab that nobody is in, so that the tab shows what it does without the address.
occ config:app:set paperless_unified_search paperless_public_url --value=https://paperless.example.com >/dev/null
occ config:app:set paperless_unified_search paperless_link_group --value=e2e-nobody >/dev/null
OWN="${BASE_URL}/remote.php/dav/files/e2e-writer/Own%20%5BP999%5D.txt"
RENAMED="${BASE_URL}/remote.php/dav/files/e2e-other/Renamed%20%5BP999%5D.txt"
printf '%s\n' 'Document 999 in the own files of e2e-writer.' \
	| curl --fail-with-body --silent --show-error --user "e2e-writer:${PASSWORD}" --upload-file - "${OWN}" >/dev/null
printf '%s\n' 'Not document 999.' \
	| curl --fail-with-body --silent --show-error --user "e2e-other:${PASSWORD}" --upload-file - "${RENAMED}" >/dev/null
occ paperless_unified_search:search e2e-other mobiletest --explain --json >"${TMP_DIR}/explain-own.json"
assert_occ verdicts "${TMP_DIR}/explain-own.json" '123=shown=/Mobile viewer test [P123].pdf' '999=not_shared=/Own [P999].txt'
occ paperless_unified_search:check >"${TMP_DIR}/check-own.txt"
expect_text 'Coverage: 2 of 7 Paperless document(s) have a file of the archive account or of the user of their owner. Without one: 356, 371, 389, 402, 412.' \
	"${TMP_DIR}/check-own.txt" "occ check didn't count the own file of the owner's user alone: $(cat "${TMP_DIR}/check-own.txt")"
if grep --fixed-strings "! ${PER_USER}" "${TMP_DIR}/check-own.txt" >/dev/null; then
	echo "occ check warned about the archives of each owner, which the search shows: $(cat "${TMP_DIR}/check-own.txt")" >&2
	exit 1
fi
occ setupchecks --output=json >"${TMP_DIR}/setupchecks-own.json" || true
assert_occ setupcheck "${TMP_DIR}/setupchecks-own.json" success 'with the archive account e2e-user. Shared read-only: 1 user.'
# Apache caches the configuration of the apps for up to 3 seconds, so right after occ
# set the ownership, the search may still answer as before: it asks again for up to 10.
for _ in {1..10}; do
	search e2e-writer 'Mozilla/5.0 (Macintosh) AppleWebKit/605.1.15 Safari/605.1.15' "${TMP_DIR}/own.json"
	if assert_response own "${TMP_DIR}/own.json" >/dev/null 2>&1; then
		break
	fi
	sleep 1
done
assert_response own "${TMP_DIR}/own.json"
search e2e-other 'Mozilla/5.0 (Macintosh) AppleWebKit/605.1.15 Safari/605.1.15' "${TMP_DIR}/renamed.json"
assert_response shared "${TMP_DIR}/renamed.json"
# The tab shows e2e-writer their own document, and e2e-other as little about the file renamed
# after it as about one renamed after a document that Paperless doesn't have.
assert_tab_as_search e2e-writer "$(file_id e2e-writer 'Own%20%5BP999%5D.txt')" 'Inaccessible document'
assert_tab e2e-other "$(file_id e2e-other 'Renamed%20%5BP999%5D.txt')" nothing
printf '%s\n' 'No document at all.' \
	| curl --fail-with-body --silent --show-error --user "e2e-other:${PASSWORD}" --upload-file - "${BASE_URL}/remote.php/dav/files/e2e-other/Unknown%20%5BP998%5D.txt" >/dev/null
assert_tab e2e-other "$(file_id e2e-other 'Unknown%20%5BP998%5D.txt')" nothing
# A pasted link says the same as the tab: it shows e2e-other neither the document of e2e-writer
# nor that Paperless has it, although Paperless had to say whose document it is.
assert_link e2e-other 999 other-link
assert_link e2e-other 998 other-link
assert_link e2e-other 123 document-link "${ARCHIVED_FILE}"
occ config:app:delete paperless_unified_search paperless_public_url >/dev/null
occ config:app:delete paperless_unified_search paperless_link_group >/dev/null
expect_status 204 'Deleting the file of no document' --user "e2e-other:${PASSWORD}" --request DELETE "${BASE_URL}/remote.php/dav/files/e2e-other/Unknown%20%5BP998%5D.txt"
expect_status 204 'Deleting the own file of e2e-writer' --user "e2e-writer:${PASSWORD}" --request DELETE "${OWN}"
occ paperless_unified_search:search e2e-other mobiletest --explain --json >"${TMP_DIR}/explain-renamed.json"
assert_occ verdicts "${TMP_DIR}/explain-renamed.json" '123=shown=/Mobile viewer test [P123].pdf' '999=other_owner=/Renamed [P999].txt'
try_search 200 e2e-other
assert_occ try "${TMP_DIR}/answer.json" e2e-other 123=shown 999=other_owner
expect_status 204 'Deleting the renamed file of e2e-other' --user "e2e-other:${PASSWORD}" --request DELETE "${RENAMED}"

# With the documents that each user may view as well, the search shows the copies of the
# owners, but not those of the users who may only view a document, and nothing said so
# (#338): with ownership on per-user-shared, occ check and the overview of the
# administration settings say what the search still shows and link what to do, and Try a
# search tells the page to say so. The check still passes: the search shows the documents
# of the archive account. Without the setting, as before Paperless Sync 1.1.0, the warning
# is gone again.
occ config:app:set paperless_sync ownership --value=per-user-shared --lazy >/dev/null
occ paperless_unified_search:check >"${TMP_DIR}/check-per-user.txt"
expect_text "! ${PER_USER}" "${TMP_DIR}/check-per-user.txt" "occ check didn't warn about the archives for each user: $(cat "${TMP_DIR}/check-per-user.txt")"
expect_text "See ${PER_USER_HELP}" "${TMP_DIR}/check-per-user.txt" "occ check didn't link what to do: $(cat "${TMP_DIR}/check-per-user.txt")"
occ setupchecks --output=json >"${TMP_DIR}/setupchecks-per-user.json" || true
assert_occ setupcheck "${TMP_DIR}/setupchecks-per-user.json" warning "${PER_USER}" "${PER_USER_HELP}"
# The page asked as before a moment ago, so Apache may still hold the ownership of then.
for _ in {1..10}; do
	try_search 200 e2e-other
	if grep --fixed-strings '"perUserArchives":true' "${TMP_DIR}/answer.json" >/dev/null; then
		break
	fi
	sleep 1
done
expect_text '"perUserArchives":true' "${TMP_DIR}/answer.json" "Try a search didn't say that Paperless Sync gives each user an archive: $(cat "${TMP_DIR}/answer.json")"
occ config:app:delete paperless_sync ownership >/dev/null
occ config:app:delete paperless_sync target_user >/dev/null
occ setupchecks --output=json >"${TMP_DIR}/setupchecks-single.json" || true
assert_occ setupcheck "${TMP_DIR}/setupchecks-single.json" success 'with the archive account e2e-user. Shared read-only: 1 user.'

# Paperless ranks 40 documents for "pagetest", more than one page of 25 of the requests
# of the app. The archive account shares the files of seven of them with e2e-other, in
# one folder, none of the first 19 among them, and keeps the file of document 610 to
# itself. A page of 5 results takes them from both pages of Paperless, and the next page
# goes on with the cursor of the first, without repeating or leaving out a document. The
# cursor is sealed for e2e-other and the term: the archive account, who may open every
# document, finds nothing with it, and neither does e2e-other with it for another term.
PAGES="${BASE_URL}/remote.php/dav/files/e2e-user/Pages"
expect_status 201 'Creating the folder Pages' --user "e2e-user:${PASSWORD}" --request MKCOL "${PAGES}"
for document in 620 624 626 627 630 635 640; do
	printf 'Synthetic page test document %s.\n' "${document}" \
		| curl --fail-with-body --silent --show-error \
			--user "e2e-user:${PASSWORD}" \
			--upload-file - \
			"${PAGES}/Page%20test%20%5BP${document}%5D.pdf" >/dev/null
done
printf '%s\n' 'Synthetic page test document 610.' \
	| curl --fail-with-body --silent --show-error \
		--user "e2e-user:${PASSWORD}" \
		--upload-file - \
		"${BASE_URL}/remote.php/dav/files/e2e-user/Documents/Page%20test%20%5BP610%5D.pdf" >/dev/null
expect_status 200 'Sharing the folder Pages with e2e-other' \
	--user "e2e-user:${PASSWORD}" \
	--request POST \
	--data-urlencode 'path=/Pages' \
	--data-urlencode 'shareType=0' \
	--data-urlencode 'shareWith=e2e-other' \
	--data-urlencode 'permissions=1' \
	"${BASE_URL}/ocs/v2.php/apps/files_sharing/api/v1/shares"
search e2e-other 'Mozilla/5.0 (Android) Nextcloud-android/20260390' "${TMP_DIR}/page-1.json" pagetest
cursor="$(assert_response page "${TMP_DIR}/page-1.json" more 620 624 626 627 630)"
search e2e-other 'Mozilla/5.0 (Android) Nextcloud-android/20260390' "${TMP_DIR}/page-2.json" pagetest "${cursor}"
assert_response page "${TMP_DIR}/page-2.json" last 635 640 >/dev/null
search e2e-user 'Mozilla/5.0 (Android) Nextcloud-android/20260390' "${TMP_DIR}/page-2-of-another-user.json" pagetest "${cursor}"
assert_response no-results "${TMP_DIR}/page-2-of-another-user.json"
search e2e-other 'Mozilla/5.0 (Android) Nextcloud-android/20260390' "${TMP_DIR}/page-2-of-another-term.json" mobiletest "${cursor}"
assert_response no-results "${TMP_DIR}/page-2-of-another-term.json"

# Paperless Sync can let a user see only the documents with some tags (#391, decision
# 0015). e2e-other sees every document of the folder Pages through the share above, made by
# hand, until the line of Paperless Sync gives e2e-other the tag Robin, which the mock gives
# 610, 624 and 635, in another case than Paperless writes it. Then the search asks Paperless
# for the documents with that tag alone and shows 624 and 635, whose files the share holds,
# and 610 through the copy of e2e-other's own, as Paperless Sync writes it while the archive
# account e2e-user is its target user; a file of e2e-other renamed after 620, which has no
# such tag, stays hidden. occ and Try a search name the documents without the tag. Without
# the line, e2e-other sees the folder again, and the own files stand for nothing.
occ config:app:set paperless_sync target_user --value=e2e-user --lazy >/dev/null
occ config:app:set paperless_sync user_tags --value='e2e-other = robin' --lazy >/dev/null
OWN_COPY="${BASE_URL}/remote.php/dav/files/e2e-other/Page%20test%20%5BP610%5D.txt"
RENAMED_PAGE="${BASE_URL}/remote.php/dav/files/e2e-other/Renamed%20%5BP620%5D.txt"
printf '%s\n' 'The copy of document 610 that Paperless Sync writes for e2e-other.' \
	| curl --fail-with-body --silent --show-error --user "e2e-other:${PASSWORD}" --upload-file - "${OWN_COPY}" >/dev/null
printf '%s\n' 'Not document 620.' \
	| curl --fail-with-body --silent --show-error --user "e2e-other:${PASSWORD}" --upload-file - "${RENAMED_PAGE}" >/dev/null
# Apache caches the configuration of the apps for up to 3 seconds: the search may still
# answer without the line, so it asks again for up to 10.
for _ in {1..10}; do
	search e2e-other 'Mozilla/5.0 (Android) Nextcloud-android/20260390' "${TMP_DIR}/tagged.json" pagetest
	if assert_response page "${TMP_DIR}/tagged.json" last 610 624 635 >/dev/null 2>&1; then
		break
	fi
	sleep 1
done
assert_response page "${TMP_DIR}/tagged.json" last 610 624 635 >/dev/null
# In the tab as well: the own copy of 610 with the tag, not the file renamed after 620, and no
# longer the shared file of 123, which has another tag.
assert_tab_as_search e2e-other "$(file_id e2e-other 'Page%20test%20%5BP610%5D.txt')" 'Page test 610' pagetest
assert_tab e2e-other "$(file_id e2e-other 'Renamed%20%5BP620%5D.txt')" nothing
assert_tab e2e-other "${ARCHIVED_FILE}" nothing
journal="$(mock_journal)"
if ! grep --quiet --fixed-strings 'tags__id__in=8' <<<"${journal}"; then
	echo 'The search of a user with a tag reached Paperless without tags__id__in=8.' >&2
	exit 1
fi
verdicts=()
for document in {601..621}; do
	case "${document}" in
	610) verdicts+=('610=shown=/Page test [P610].txt') ;;
	620) verdicts+=('620=not_tagged') ;;
	*) verdicts+=("${document}=not_tagged") ;;
	esac
done
occ paperless_unified_search:search e2e-other pagetest --limit=21 --explain --json >"${TMP_DIR}/explain-tagged.json"
assert_occ verdicts "${TMP_DIR}/explain-tagged.json" "${verdicts[@]}"
try_search 200 e2e-other
assert_occ try "${TMP_DIR}/answer.json" e2e-other 123=not_tagged 999=not_tagged
# e2e-other reads the tag in the section Paperless of the personal settings (#412).
curl --fail-with-body --silent --show-error \
	--user "e2e-other:${PASSWORD}" \
	--output "${TMP_DIR}/personal-tagged.html" \
	"${BASE_URL}/index.php/settings/user/paperless_unified_search"
expect_text 'the documents that have one of these tags in Paperless: robin.' "${TMP_DIR}/personal-tagged.html" \
	"The personal settings of e2e-other don't name the tag robin that Paperless Sync lets it see."

# The line can name a saved view of Paperless as well, beside the tag or alone (decision 0646).
# Paperless Sync notes the copies that it puts into the files of each user, and the search asks
# Paperless for these documents alone. e2e-other got 610, which has the tag, and 626, which only
# the view shows, so 624 and 635 stay hidden, although they have the tag and the folder Pages
# holds their files: Paperless Sync kept them back, as for an excluded tag. The file renamed after
# 620 stands for nothing, neither in the search nor on the dashboard, in the tab or behind a
# link. e2e-writer has the same view and finds the one document of their own copies.
sync_copies() {
	# shellcheck disable=SC2016 # The variables are those of PHP, not of the shell.
	"${DOCKER_BIN}" exec --interactive --user www-data "${NEXTCLOUD}" php -r '
		require "/var/www/html/lib/base.php";
		// The columns that the search reads, of the table of Paperless Sync; the demo reads the real one.
		$database = \OCP\Server::get(\OCP\IDBConnection::class);
		$database->executeStatement("CREATE TABLE IF NOT EXISTS *PREFIX*paperless_sync_export (owner_uid VARCHAR(64) NOT NULL, document_id BIGINT NOT NULL, path VARCHAR(1024) NOT NULL)");
		foreach (array_slice($argv, 2) as $id) {
			$database->executeStatement("INSERT INTO *PREFIX*paperless_sync_export (owner_uid, document_id, path) VALUES (?, ?, ?)", [$argv[1], (int)$id, "Paperless/Archive/Page test [P$id].pdf"]);
		}' "$@"
}
sync_copies e2e-other 610 626
sync_copies e2e-writer 624
VIEWED="${BASE_URL}/remote.php/dav/files/e2e-writer/Page%20test%20%5BP624%5D.txt"
RENAMED_VIEW="${BASE_URL}/remote.php/dav/files/e2e-writer/Renamed%20%5BP610%5D.txt"
for file in "${VIEWED}" "${RENAMED_VIEW}"; do
	printf '%s\n' 'A file of e2e-writer.' \
		| curl --fail-with-body --silent --show-error --user "e2e-writer:${PASSWORD}" --upload-file - "${file}" >/dev/null
done
occ config:app:set paperless_sync known_user_views --value='{"3":{"id":3,"name":"Tax return","other":false}}' --lazy >/dev/null
occ config:app:set paperless_sync user_tags --value=$'e2e-other = robin, view:3\ne2e-writer = view:3' --lazy >/dev/null
for _ in {1..10}; do
	search e2e-other 'Mozilla/5.0 (Android) Nextcloud-android/20260390' "${TMP_DIR}/viewed.json" pagetest
	if assert_response page "${TMP_DIR}/viewed.json" last 610 626 >/dev/null 2>&1; then
		break
	fi
	sleep 1
done
assert_response page "${TMP_DIR}/viewed.json" last 610 626 >/dev/null
search e2e-writer 'Mozilla/5.0 (Android) Nextcloud-android/20260390' "${TMP_DIR}/viewed-writer.json" pagetest
assert_response page "${TMP_DIR}/viewed-writer.json" last 624 >/dev/null
journal="$(mock_journal)"
for asked in 'id__in=626%2C610' 'id__in=624'; do
	if ! grep --quiet --fixed-strings "${asked}" <<<"${journal}"; then
		echo "The search of a user with a saved view reached Paperless without ${asked}." >&2
		exit 1
	fi
done
dashboard e2e-other items "${TMP_DIR}/widget-viewed.json"
assert_dashboard items "${TMP_DIR}/widget-viewed.json" 'Page test 610' 'Page test 626'
assert_tab_as_search e2e-other "$(file_id e2e-other 'Page%20test%20%5BP610%5D.txt')" 'Page test 610' pagetest
assert_tab e2e-other "$(file_id e2e-other 'Renamed%20%5BP620%5D.txt')" nothing
assert_tab e2e-writer "$(file_id e2e-writer 'Renamed%20%5BP610%5D.txt')" nothing
occ config:app:set paperless_unified_search paperless_public_url --value=https://paperless.example.com >/dev/null
for document in 620 624; do
	assert_link e2e-other "${document}" other-link
done
occ config:app:delete paperless_unified_search paperless_public_url >/dev/null
verdicts=()
for document in {601..635}; do
	case "${document}" in
	610) verdicts+=('610=shown=/Page test [P610].txt') ;;
	626) verdicts+=('626=shown=/Pages/Page test [P626].pdf') ;;
	*) verdicts+=("${document}=not_given") ;;
	esac
done
occ paperless_unified_search:search e2e-other pagetest --limit=35 --explain --json >"${TMP_DIR}/explain-viewed.json"
assert_occ verdicts "${TMP_DIR}/explain-viewed.json" "${verdicts[@]}"
curl --fail-with-body --silent --show-error \
	--user "e2e-other:${PASSWORD}" \
	--output "${TMP_DIR}/personal-viewed.html" \
	"${BASE_URL}/index.php/settings/user/paperless_unified_search"
expect_text 'once Paperless Sync has put them into your files: robin, saved view Tax return.' "${TMP_DIR}/personal-viewed.html" \
	"The personal settings of e2e-other don't name the saved view that Paperless Sync lets it see."
occ config:app:delete paperless_sync known_user_views >/dev/null
expect_status 204 'Deleting the copy of e2e-writer' --user "e2e-writer:${PASSWORD}" --request DELETE "${VIEWED}"
expect_status 204 'Deleting the renamed file of e2e-writer' --user "e2e-writer:${PASSWORD}" --request DELETE "${RENAMED_VIEW}"

occ config:app:delete paperless_sync user_tags >/dev/null
occ config:app:delete paperless_sync target_user >/dev/null
for _ in {1..10}; do
	search e2e-other 'Mozilla/5.0 (Android) Nextcloud-android/20260390' "${TMP_DIR}/untagged.json" pagetest
	if assert_response page "${TMP_DIR}/untagged.json" more 620 624 626 627 630 >/dev/null 2>&1; then
		break
	fi
	sleep 1
done
assert_response page "${TMP_DIR}/untagged.json" more 620 624 626 627 630 >/dev/null
expect_status 204 'Deleting the copy of e2e-other' --user "e2e-other:${PASSWORD}" --request DELETE "${OWN_COPY}"
expect_status 204 'Deleting the renamed file of e2e-other' --user "e2e-other:${PASSWORD}" --request DELETE "${RENAMED_PAGE}"

# Paperless 3 refuses a query of its advanced syntax that is still being typed with
# HTTP 400, and the app finds the documents of its words in the simple mode of the
# search instead. A cursor that the app didn't hand out, such as an offset past the last
# page, finds nothing and asks Paperless nothing (decision 0016). Neither is a problem of
# the search: the history below counts only the failure and the retry that follow them
# (#128).
search e2e-user 'Mozilla/5.0 (Macintosh) AppleWebKit/605.1.15 Safari/605.1.15' "${TMP_DIR}/typing.json" 'mobiletest created:[2026 to'
assert_response browser "${TMP_DIR}/typing.json"
search e2e-other 'Mozilla/5.0 (Android) Nextcloud-android/20260390' "${TMP_DIR}/past-the-end.json" pagetest 100
assert_response no-results "${TMP_DIR}/past-the-end.json"

# A term like:[P620] asks Paperless for the documents similar to that one instead of
# searching for words: they fill the pages of results across the pages of Paperless, with
# the cursor and the date filter of any search, and without the document itself, for a
# user with a file of it, as e2e-other has through the share of the folder Pages. A
# marker that is wrong, of a document that the account of the token may not view, or of
# one that the user has no file of, such as 610, which e2e-user keeps to itself, finds
# nothing, and the history below doesn't count it either (#403).
search e2e-other 'Mozilla/5.0 (Android) Nextcloud-android/20260390' "${TMP_DIR}/similar-1.json" 'like:[P620]'
cursor="$(assert_response page "${TMP_DIR}/similar-1.json" more 624 626 627 630 635)"
search e2e-other 'Mozilla/5.0 (Android) Nextcloud-android/20260390' "${TMP_DIR}/similar-2.json" 'like:[P620]' "${cursor}"
assert_response page "${TMP_DIR}/similar-2.json" last 640 >/dev/null
search e2e-other 'Mozilla/5.0 (Android) Nextcloud-android/20260390' "${TMP_DIR}/similar-later.json" 'LIKE:p620' 0 'since=2026-10-01T00:00:00Z'
assert_response no-results "${TMP_DIR}/similar-later.json"
journal="$(mock_journal)"
if ! grep --quiet --fixed-strings 'more_like_id=620&page=1&page_size=25&fields=' <<<"${journal}"; then
	echo 'The search for like:[P620] reached Paperless without more_like_id=620.' >&2
	exit 1
fi
for term in 'like:2147483647' 'like:[P777]' 'like:abc' 'like:[P012]' 'like:[P610]'; do
	search e2e-other 'Mozilla/5.0 (Android) Nextcloud-android/20260390' "${TMP_DIR}/similar-none.json" "${term}"
	assert_response no-results "${TMP_DIR}/similar-none.json"
done
# occ and Try a search follow the same rule: instead of the documents similar to 610, they
# say why 610 doesn't show to e2e-other, and for 620, which does, they list them.
occ paperless_unified_search:search e2e-other 'like:[P610]' --explain --json >"${TMP_DIR}/explain-hidden-source.json"
assert_occ hidden-source "${TMP_DIR}/explain-hidden-source.json" 610=not_shared
try_search 200 e2e-other 'like:[P610]'
assert_occ hidden-source "${TMP_DIR}/answer.json" 610=not_shared
occ paperless_unified_search:search e2e-other 'like:[P620]' --limit=1 --json >"${TMP_DIR}/explain-similar.json"
expect_text '"verdict": "' "${TMP_DIR}/explain-similar.json" 'occ lists no documents similar to 620.'
if grep --quiet --fixed-strings 'hiddenSource' "${TMP_DIR}/explain-similar.json"; then
	echo "occ calls document 620 hidden from e2e-other: $(cat "${TMP_DIR}/explain-similar.json")" >&2
	exit 1
fi

# The date filter of Nextcloud's search narrows the documents by their date in Paperless,
# which the mock filters as Paperless does (#153). The web search sends each bound of the
# span as a moment in UTC, whose day in the timezone of the user is the day that the user
# picked: in Berlin, 22:00 UTC on August 26 is already August 27, after the document of
# August 26, and 22:30 UTC on August 25 is August 26, its day. In UTC, each of the two
# searches would get the answer of the other.
occ user:setting e2e-user core timezone Europe/Berlin
search e2e-user 'Mozilla/5.0 (Macintosh) AppleWebKit/605.1.15 Safari/605.1.15' "${TMP_DIR}/since.json" mobiletest 0 'since=2026-08-26T22:00:00Z'
assert_response no-results "${TMP_DIR}/since.json"
search e2e-user 'Mozilla/5.0 (Macintosh) AppleWebKit/605.1.15 Safari/605.1.15' "${TMP_DIR}/until.json" mobiletest 0 'since=2026-08-01T00:00:00Z' 'until=2026-08-25T22:30:00Z'
assert_response browser "${TMP_DIR}/until.json"
occ user:setting e2e-user core timezone --delete
# Searched in a variable, not in a pipe: grep --quiet stops at the first match, and the
# command that writes into the pipe would fail the pipe with SIGPIPE (#94).
journal="$(mock_journal)"
if ! grep --quiet --fixed-strings 'created__date__gte=2026-08-01&created__date__lte=2026-08-26' <<<"${journal}"; then
	echo 'The date filter of the search reached Paperless without created__date__gte=2026-08-01 and created__date__lte=2026-08-26.' >&2
	exit 1
fi

# Unless an administrator chooses more, the tab in the sidebar of Files shows nothing that the
# search doesn't, as every step above checked. With the choice, everybody who can open the file
# sees the rest: every tag, the archive serial number and the custom fields, those once the
# account of the token may view them, which the save says until then. The link to Paperless goes
# to the group that the administrator names alone, and without the tab nobody learns anything.
save_tab() {
	expect_status 200 "$1" \
		--user "e2e-admin:${PASSWORD}" \
		--request POST \
		--data-urlencode 'url=http://paperless-mock:8080' \
		--data-urlencode 'allowLocal=1' \
		--data-urlencode 'archiveOwner=e2e-user' \
		"${@:2}" \
		"${SETTINGS_URL}"
}
assert_tab_as_search e2e-other "${ARCHIVED_FILE}" 'Mobile viewer test'
# Without the address of Paperless in the browser, a link to the document is as without the app.
assert_link e2e-user 123 other-link
save_tab 'Showing everything in the tab' --data-urlencode 'token=' --data-urlencode 'documentTabComplete=1'
expect_text '"tokenWarnings":["hides_custom_fields"]' "${TMP_DIR}/answer.json" \
	"The settings don't say that the account may not view custom fields: $(cat "${TMP_DIR}/answer.json")"
assert_tab e2e-other "${ARCHIVED_FILE}" complete '{"fields": []}'
expect_status 200 'Creating the group of those with an account in Paperless' \
	--user "e2e-admin:${PASSWORD}" --data-urlencode 'groupid=e2e-paperless' "${BASE_URL}/ocs/v2.php/cloud/groups"
expect_status 200 'Adding e2e-user to the group' \
	--user "e2e-admin:${PASSWORD}" --data-urlencode 'groupid=e2e-paperless' "${BASE_URL}/ocs/v2.php/cloud/users/e2e-user/groups"
save_tab 'Showing the custom fields and the link' \
	--data-urlencode 'token=e2e-details-token' \
	--data-urlencode 'publicUrl=https://paperless.example.com/' \
	--data-urlencode 'linkGroup=e2e-paperless'
expect_text '"tokenWarnings":[]' "${TMP_DIR}/answer.json" \
	"The settings warn about an account that may view custom fields: $(cat "${TMP_DIR}/answer.json")"
# The custom field that links the documents 601, 610 and 624 shows each user those whose files
# they can open: e2e-other the one of the folder Pages, the archive account its own 610 as well,
# and neither that Paperless has 601.
SHARED_PAGE="$(file_id e2e-user 'Pages/Page%20test%20%5BP624%5D.pdf')"
OWN_PAGE="$(file_id e2e-user 'Documents/Page%20test%20%5BP610%5D.pdf')"
assert_tab e2e-other "${ARCHIVED_FILE}" complete '{}' "{\"Page test 624\": ${SHARED_PAGE}}"
assert_tab e2e-other "${FORGED_FILE}" nothing
assert_tab e2e-user "${ARCHIVED_FILE}" complete '{"link": "https://paperless.example.com/documents/123/details"}' \
	"{\"Page test 610\": ${OWN_PAGE}, \"Page test 624\": ${SHARED_PAGE}}"
# The notes are a choice of their own: until then, no answer above held them. Whoever can open
# the file then reads them, and the renamed copy still says nothing.
save_tab 'Showing the notes in the tab' --data-urlencode 'token=' --data-urlencode 'documentTabNotes=1'
NOTES='[{"text": "Synthetic second note,\nof two lines", "author": "Synthetic Writer", "created": "Sep 1, 2026"}, {"text": "Synthetic first note", "author": "admin", "created": "Aug 28, 2026"}]'
assert_tab e2e-other "${ARCHIVED_FILE}" complete "{\"notes\": ${NOTES}}" "{\"Page test 624\": ${SHARED_PAGE}}"
assert_tab e2e-other "${FORGED_FILE}" nothing
# With the address, a link to a document in Paperless that somebody pasted into a text shows its
# file to whoever can open it, with what a result of the search shows, not with what the tab
# shows on top, and whoever gets the link in the tab. e2e-admin, who asks right after them, sees
# the link as without the app, and the same for a document that exists, one that no file stands
# for and one that Paperless doesn't have, and Paperless isn't even asked; so does e2e-other for
# 999, and everybody without a login.
assert_link e2e-user 123 document-link "${ARCHIVED_FILE}"
assert_link e2e-other 123 document-link "${ARCHIVED_FILE}"
requests="$(mock_requests)"
for document in 123 999 998; do
	assert_link e2e-admin "${document}" other-link
done
assert_link e2e-other 999 other-link
curl --fail-with-body --silent --show-error \
	--header 'Accept: application/json' \
	--header 'OCS-APIRequest: true' \
	--get \
	--data-urlencode 'reference=https://paperless.example.com/documents/123/details' \
	--data-urlencode 'sharingToken=none' \
	--output "${TMP_DIR}/public-link.json" \
	"${BASE_URL}/ocs/v2.php/references/resolvePublic"
assert_response other-link "${TMP_DIR}/public-link.json"
if (($(mock_requests) != requests)); then
	echo "Paperless was asked about a link to a document of which the reader can open no file." >&2
	exit 1
fi
# A link by the archive serial number, 4711 of the document 123, shows the same file to the same
# users. Only Paperless knows whose number it is, so it is asked for everybody's link, as often
# for a number that no document has: nobody learns from it which numbers there are.
assert_number_link e2e-user 4711 document-link "${ARCHIVED_FILE}"
assert_number_link e2e-other 4711 document-link "${ARCHIVED_FILE}"
asked=()
for number in 4711 4712; do
	requests="$(mock_requests)"
	assert_number_link e2e-admin "${number}" other-link
	asked+=("$(($(mock_requests) - requests))")
done
if [[ "${asked[0]}" == 0 || "${asked[0]}" != "${asked[1]}" ]]; then
	echo "Paperless was asked ${asked[0]} times about the archive serial number of a document that the reader can't open, and ${asked[1]} times about one of no document." >&2
	exit 1
fi
# The script of the tab comes with the page of Files while the tab is on, and the token never.
files_page() {
	curl --fail-with-body --silent --show-error --location --user "e2e-user:${PASSWORD}" \
		--output "${TMP_DIR}/files.html" "${BASE_URL}/index.php/apps/files/files"
	if grep --quiet --fixed-strings 'e2e-details-token' "${TMP_DIR}/files.html"; then
		echo "The page of Files holds the API token." >&2
		exit 1
	fi
}
files_page
expect_text 'paperless_unified_search/js/sidebar' "${TMP_DIR}/files.html" "Files doesn't load the tab of the sidebar."
save_tab 'Turning the tab off' --data-urlencode 'token=' --data-urlencode 'documentTab=0'
assert_tab e2e-user "${ARCHIVED_FILE}" nothing
files_page
if grep --quiet --fixed-strings 'paperless_unified_search/js/sidebar' "${TMP_DIR}/files.html"; then
	echo "Files loads the tab of the sidebar that the administrator turned off." >&2
	exit 1
fi
# While Paperless hangs, the tab says so within its 5 seconds, and at once the next time, until
# a test of the connection works again; a file that stands for nothing says just that.
save_tab 'Turning the tab on' --data-urlencode 'token=' --data-urlencode 'documentTab=1'
"${COMPOSE[@]}" pause paperless-mock
for attempt in first second; do
	expect_status 200 "The ${attempt} question to a Paperless that hangs" --max-time 9 \
		--user "e2e-user:${PASSWORD}" "${BASE_URL}/apps/paperless_unified_search/files/${ARCHIVED_FILE}/document"
	expect_text '{"state":"away"}' "${TMP_DIR}/answer.json" "The tab says about a Paperless that hangs: $(cat "${TMP_DIR}/answer.json")"
done
expect_status 200 'The tab about the copy while Paperless hangs' \
	--user "e2e-other:${PASSWORD}" "${BASE_URL}/apps/paperless_unified_search/files/${FORGED_FILE}/document"
expect_text '{"state":"none"}' "${TMP_DIR}/answer.json" "The copy says while Paperless hangs: $(cat "${TMP_DIR}/answer.json")"
"${COMPOSE[@]}" unpause paperless-mock
# A pasted link rests with it: until the save below, it is as without the app, also for the
# archive account.
assert_link e2e-user 123 other-link
save_tab 'Showing in the tab what the search shows' \
	--data-urlencode 'token=e2e-only-token' \
	--data-urlencode 'documentTabComplete=0' \
	--data-urlencode 'documentTabNotes=0'
assert_tab_as_search e2e-other "${ARCHIVED_FILE}" 'Mobile viewer test'
assert_link e2e-other 123 document-link "${ARCHIVED_FILE}"

# Access follows the share: once the archive account takes the share of the file of 123
# back, neither the search nor the dashboard shows the document to e2e-other any more, with
# the next request, and the archive account still finds it. Nor does a pasted link, although
# Nextcloud keeps the preview that e2e-other just got for an hour.
expect_status 200 'Taking back the share of the file of 123' \
	--user "e2e-user:${PASSWORD}" \
	--request DELETE \
	"${BASE_URL}/ocs/v2.php/apps/files_sharing/api/v1/shares/$(share_id "${TMP_DIR}/share.json")"
search e2e-other 'Mozilla/5.0 (Macintosh) AppleWebKit/605.1.15 Safari/605.1.15' "${TMP_DIR}/unshared.json"
assert_response no-results "${TMP_DIR}/unshared.json"
assert_tab e2e-other "${ARCHIVED_FILE}" nothing
assert_link e2e-other 123 other-link
assert_number_link e2e-other 4711 other-link
assert_link e2e-user 123 document-link "${ARCHIVED_FILE}"
save_tab 'Taking the address of Paperless back' \
	--data-urlencode 'token=' \
	--data-urlencode 'publicUrl=' \
	--data-urlencode 'linkGroup='
dashboard e2e-other items "${TMP_DIR}/widget-taken-back.json"
assert_dashboard empty "${TMP_DIR}/widget-taken-back.json" 'None of the newest Paperless documents has a file that you can open.'
dashboard e2e-other own "${TMP_DIR}/widget-own-taken-back.json"
assert_dashboard own "${TMP_DIR}/widget-own-taken-back.json" empty 'Your search finds no document that you can open.'
search e2e-user 'Mozilla/5.0 (Macintosh) AppleWebKit/605.1.15 Safari/605.1.15' "${TMP_DIR}/still-owned.json"
assert_response browser "${TMP_DIR}/still-owned.json"

# Paperless fails with HTTP 500 for e2e-error, and the connection of the first search
# for e2e-drop breaks off without an answer. The first search shows no document and
# goes into the history of the problems of the search; the second shows its document,
# from the second try of the request, which goes into the history as well and ends
# the failure. The page of the administration settings shows both, without the terms
# and the token, also where the error of the HTTP client repeats the URL (#118).
search e2e-user 'Mozilla/5.0 (Macintosh) AppleWebKit/605.1.15 Safari/605.1.15' "${TMP_DIR}/error.json" e2e-error
assert_response no-results "${TMP_DIR}/error.json"
# An empty page of the search doesn't tell that it failed, so the dialog of the similar
# documents asks the app, which says so to every user until a search works again.
search_state() {
	expect_status 200 'Asking whether searches fail' --user "e2e-other:${PASSWORD}" \
		"${BASE_URL}/apps/paperless_unified_search/search/state"
	expect_text "{\"fails\":$1}" "${TMP_DIR}/answer.json" \
		"The app says about its failed searches: $(cat "${TMP_DIR}/answer.json")"
}
search_state true
search e2e-user 'Mozilla/5.0 (Macintosh) AppleWebKit/605.1.15 Safari/605.1.15' "${TMP_DIR}/drop.json" e2e-drop
assert_response browser "${TMP_DIR}/drop.json"
search_state false
admin_settings "${TMP_DIR}/problems.html"
assert_history recorded "${TMP_DIR}/problems.html" e2e-error e2e-drop e2e-only-token

curl --fail-with-body --silent --show-error \
	--user "e2e-admin:${PASSWORD}" \
	--header 'Accept: application/json' \
	--header 'OCS-APIRequest: true' \
	--request POST \
	--data-urlencode 'url=http://paperless-mock:8080' \
	--data-urlencode 'allowLocal=1' \
	--data-urlencode 'token=' \
	--data-urlencode 'alwaysSearch=1' \
	--data-urlencode 'archiveOwner=E2E-User' \
	--output "${TMP_DIR}/settings-trusted.json" \
	"${BASE_URL}/apps/paperless_unified_search/settings"
# Nextcloud finds an account whatever the case of its ID; the settings store the ID as
# Nextcloud spells it, which the owners of the files carry (#99).
if [[ "$(occ config:app:get paperless_unified_search archive_owner)" != 'e2e-user' ]]; then
	echo "The archive account E2E-User wasn't stored as e2e-user." >&2
	exit 1
fi

curl --fail-with-body --silent --show-error \
	--user "e2e-user:${PASSWORD}" \
	--header 'Accept: application/json' \
	--header 'OCS-APIRequest: true' \
	--output "${TMP_DIR}/providers-trusted.json" \
	"${BASE_URL}/ocs/v2.php/search/providers"
assert_response trusted "${TMP_DIR}/providers-trusted.json"

phase "Check the settings page, its accessibility and the search dialog in Chromium"
# The search dialog turns on the search of connected services, which Paperless is one
# of again without trusted mode.
expect_status 200 'Turning off trusted mode' \
	--user "e2e-admin:${PASSWORD}" \
	--request POST \
	--data-urlencode 'url=http://paperless-mock:8080' \
	--data-urlencode 'allowLocal=1' \
	--data-urlencode 'token=' \
	--data-urlencode 'alwaysSearch=0' \
	--data-urlencode 'archiveOwner=e2e-user' \
	--data-urlencode 'publicUrl=https://paperless.example.com' \
	"${SETTINGS_URL}"
# A note of Text with a link to document 123 in Paperless and its preview, as Text writes both,
# for flow.mjs: the address above says that such a link is meant.
expect_status 201 'Creating the folder Notes' --user "e2e-user:${PASSWORD}" --request MKCOL "${BASE_URL}/remote.php/dav/files/e2e-user/Notes"
NOTE_LINK='https://paperless.example.com/documents/123/details'
printf '# Phone contract\n\nThe letter of the phone company:\n\n[%s](%s (preview))\n' "${NOTE_LINK}" "${NOTE_LINK}" \
	| curl --fail-with-body --silent --show-error \
		--user "e2e-user:${PASSWORD}" \
		--upload-file - \
		"${BASE_URL}/remote.php/dav/files/e2e-user/Notes/Phone%20contract.md" >/dev/null
# The administration settings meet WCAG 2.1 AA, also with the problems of the search
# above, with the warning about an archive account that doesn't exist, with the token
# field required for another server and with the message after saving. The browser
# corrects the archive account, saves another server and then the mock again, each
# with the token (#99), and clears the history of the problems (#118). Last, it
# disconnects and saves the mock once more (#127).
# The settings route refuses an archive account that doesn't exist, so the provisioning
# API of Nextcloud stores it. occ would store it too, but Nextcloud serves the settings
# of the apps from APCu for three seconds after the save above, which occ doesn't
# clear: the first page in the browser then showed the archive account of that save.
expect_status 200 'Storing an archive account that does not exist' \
	--user "e2e-admin:${PASSWORD}" \
	--request POST \
	--data-urlencode 'value=e2e-gone' \
	"${BASE_URL}/ocs/v2.php/apps/provisioning_api/api/v1/config/apps/paperless_unified_search/archive_owner"
# The overview of the administration settings warns that the search shows no Paperless
# documents, with a link to the settings of the app (#136).
occ setupchecks --output=json >"${TMP_DIR}/setupchecks.json" || true
assert_occ setupcheck "${TMP_DIR}/setupchecks.json" warning 'The archive account e2e-gone does not exist'
browser_checks
# Find similar documents in Paperless, from the menu of the file of document 123 in Files,
# reached Paperless with the ID of that document (#411).
journal="$(mock_journal)"
if ! grep --quiet --fixed-strings 'more_like_id=123&' <<<"${journal}"; then
	echo 'Find similar documents in Paperless in Files reached Paperless without more_like_id=123.' >&2
	exit 1
fi
for setting in 'paperless_url=http://paperless-mock:8080' 'archive_owner=e2e-user'; do
	if [[ "$(occ config:app:get paperless_unified_search "${setting%%=*}")" != "${setting#*=}" ]]; then
		echo "The settings page in the browser didn't store ${setting}." >&2
		exit 1
	fi
done
# Nextcloud forgot the problems that the browser cleared.
admin_settings "${TMP_DIR}/cleared.html"
assert_history cleared "${TMP_DIR}/cleared.html"

phase "Notify users about new documents"
# Two users save the same search, and the archive account shares the folder of the new
# document with one of them. The first run of the job learns how far the IDs go. A new
# document without a file costs Paperless one request and waits, one with its file costs
# one request more for the search, however many users saved it, and reaches only the user
# who can open it. Nothing new costs one request and no search.
ALERTS_URL="${BASE_URL}/apps/paperless_unified_search/personal/alerts"
ALERTS_JOB="$(occ background-job:list --class='OCA\PaperlessUnifiedSearch\BackgroundJob\NotifyNewDocuments' --output=json |
	"${DOCKER_BIN}" exec --interactive "${MOCK}" python -c 'import json, sys; print(json.load(sys.stdin)[0]["id"])')"
let_users_ask_for_notifications() {
	expect_status 200 "$1" \
		--user "e2e-admin:${PASSWORD}" \
		--request POST \
		--data-urlencode 'url=http://paperless-mock:8080' \
		--data-urlencode 'allowLocal=1' \
		--data-urlencode 'token=' \
		--data-urlencode 'alwaysSearch=0' \
		--data-urlencode 'archiveOwner=e2e-user' \
		--data-urlencode "newDocumentAlerts=$2" \
		"${SETTINGS_URL}"
}
# Runs the job, and checks the requests that Paperless got from it: their number $1, and
# in them the text $2.
run_alerts_job() {
	local before
	before="$(mock_journal | wc -l)"
	occ background-job:execute "${ALERTS_JOB}" --force-execute >/dev/null
	mock_journal | tail -n "+$((before + 1))" | grep --fixed-strings "GET /api/documents/" >"${TMP_DIR}/job-requests.txt" || true
	if [[ "$(wc -l <"${TMP_DIR}/job-requests.txt")" != "$1" ]]; then
		printf 'The job sent %s requests to Paperless instead of %s:\n' "$(wc -l <"${TMP_DIR}/job-requests.txt")" "$1" >&2
		cat "${TMP_DIR}/job-requests.txt" >&2
		exit 1
	fi
	expect_text "$2" "${TMP_DIR}/job-requests.txt" "The requests of the job hold no $2: $(cat "${TMP_DIR}/job-requests.txt")"
}
# Checks the notifications of the app for the user $1, in the mode of assert_notifications.py.
assert_notifications() {
	local account="$1"
	shift
	expect_status 200 "The notifications of ${account}" \
		--user "${account}:${PASSWORD}" \
		"${BASE_URL}/ocs/v2.php/apps/notifications/api/v2/notifications"
	"${DOCKER_BIN}" exec --interactive "${MOCK}" python /mock/assert_notifications.py "$@" <"${TMP_DIR}/answer.json"
}
for user in e2e-jamie e2e-sam; do
	expect_status 200 "Creating the user ${user}" \
		--user "e2e-admin:${PASSWORD}" \
		--data-urlencode "userid=${user}" \
		--data-urlencode "password=${PASSWORD}" \
		"${BASE_URL}/ocs/v2.php/cloud/users"
done
expect_status 401 'Saving a search without a login' --request POST --data-urlencode 'terms[]=e2e-alert' "${ALERTS_URL}"
let_users_ask_for_notifications 'Not letting users ask for notifications' 0
expect_status 403 'Saving a search while users may not ask for notifications' \
	--user "e2e-jamie:${PASSWORD}" --request POST --data-urlencode 'terms[]=e2e-alert' "${ALERTS_URL}"
let_users_ask_for_notifications 'Letting users ask for notifications' 1
expect_text '"newDocumentAlerts":true' "${TMP_DIR}/answer.json" \
	"The settings don't say that users may ask for notifications: $(cat "${TMP_DIR}/answer.json")"
for user in e2e-jamie e2e-sam; do
	expect_status 200 "Saving the search of ${user}" \
		--user "${user}:${PASSWORD}" --request POST --data-urlencode 'terms[]=e2e-alert' --data-urlencode 'terms[]= e2e-alert ' "${ALERTS_URL}"
	expect_text '{"everyDocument":false,"terms":["e2e-alert"],"checked":true}' "${TMP_DIR}/answer.json" \
		"The search of ${user} isn't stored as the server keeps it: $(cat "${TMP_DIR}/answer.json")"
done
# A new search that Paperless can't read in its advanced syntax is refused with its line,
# and the searches stay as they were.
expect_status 400 'Saving a search that Paperless cannot read' \
	--user "e2e-jamie:${PASSWORD}" --request POST --data-urlencode 'terms[]=e2e-alert' --data-urlencode 'terms[]=created:[2026 to' "${ALERTS_URL}"
expect_text '"code":"query_rejected","term":"created:[2026 to","line":2' "${TMP_DIR}/answer.json" \
	"The search that Paperless can't read isn't refused with its line: $(cat "${TMP_DIR}/answer.json")"
run_alerts_job 1 'ordering=-id'
assert_notifications e2e-jamie none
"${DOCKER_BIN}" exec --interactive "${MOCK}" python -c 'import sys, urllib.request; urllib.request.urlopen(urllib.request.Request("http://localhost:8080/e2e/documents", data=sys.argv[1].encode(), method="POST"))' \
	'{"id": 1001, "title": "Letter of the tax office", "finds": ["e2e-alert"]}'
run_alerts_job 1 'added__date__gte='
if grep --fixed-strings 'query=' "${TMP_DIR}/job-requests.txt" >/dev/null; then
	echo "The job asked Paperless for a search for a document without a file: $(cat "${TMP_DIR}/job-requests.txt")" >&2
	exit 1
fi
assert_notifications e2e-jamie none
expect_status 201 'Creating the folder of the new document' \
	--user "e2e-user:${PASSWORD}" --request MKCOL "${BASE_URL}/remote.php/dav/files/e2e-user/Documents/Letters"
upload_pdf e2e-user 'Documents/Letters/Tax%20office%20%5BP1001%5D.pdf' 'Synthetic letter for the notifications of Paperless Unified Search'
expect_status 200 'Sharing the folder of the new document with e2e-jamie read-only' \
	--user "e2e-user:${PASSWORD}" \
	--request POST \
	--data-urlencode 'path=/Documents/Letters' \
	--data-urlencode 'shareType=0' \
	--data-urlencode 'shareWith=e2e-jamie' \
	--data-urlencode 'permissions=1' \
	"${BASE_URL}/ocs/v2.php/apps/files_sharing/api/v1/shares"
run_alerts_job 2 'id__in=1001'
assert_notifications e2e-jamie one 'Letter of the tax office' 'e2e-alert'
assert_notifications e2e-sam none
run_alerts_job 1 'ordering=-id'
if grep --fixed-strings 'query=' "${TMP_DIR}/job-requests.txt" >/dev/null; then
	echo "The job asked Paperless for a search with no new document: $(cat "${TMP_DIR}/job-requests.txt")" >&2
	exit 1
fi
assert_notifications e2e-jamie one 'Letter of the tax office'

phase "Check the requests to Paperless"
# The steps above believed each answer of the mock: parity.py compares every kind of these
# requests with a real Paperless in the contract tests.
mock_journal | "${DOCKER_BIN}" exec --interactive "${MOCK}" python /mock/parity.py journal

phase "Check the log of Nextcloud"
nextcloud_log | "${DOCKER_BIN}" exec --interactive "${MOCK}" python /mock/assert_log.py provoked

echo "Docker E2E passed in ${SECONDS} s; tests/e2e/README.md says what it covers."
