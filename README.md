<div align="center">

<img src="img/app.svg" width="64" height="64" alt="">

# Paperless Unified Search

**Find Paperless-ngx documents by the words inside them, right in Nextcloud's search.**

[![Latest release](https://img.shields.io/github/v/release/Dennis-Otto/paperless-unified-search?sort=semver&label=release)](https://github.com/Dennis-Otto/paperless-unified-search/releases/latest)
[![Nextcloud App Store](https://img.shields.io/badge/Nextcloud_App_Store-install-0082c9?logo=nextcloud&logoColor=white)](https://apps.nextcloud.com/apps/paperless_unified_search)
[![Supported Nextcloud versions](https://img.shields.io/badge/dynamic/xml?url=https%3A%2F%2Fraw.githubusercontent.com%2FDennis-Otto%2Fpaperless-unified-search%2Fmain%2Fappinfo%2Finfo.xml&query=concat%28%2F%2Fdependencies%2Fnextcloud%2F%40min-version%2C%22%E2%80%93%22%2C%2F%2Fdependencies%2Fnextcloud%2F%40max-version%29&label=Nextcloud&logo=nextcloud&logoColor=white&color=0082c9)](#requirements)
[![CI](https://github.com/Dennis-Otto/paperless-unified-search/actions/workflows/ci.yml/badge.svg)](https://github.com/Dennis-Otto/paperless-unified-search/actions/workflows/ci.yml)
[![License: AGPL-3.0-or-later](https://img.shields.io/badge/license-AGPL--3.0--or--later-blue)](LICENSE)
[![issues: triaged by issue assistant](https://img.shields.io/badge/issues-triaged%20by%20issue%20assistant-blue)](https://dennis-otto.github.io/issue-assistant/)

**English** · [Deutsch](README.de.md)

</div>

Paperless Unified Search brings the OCR and full-text search of Paperless-ngx into Nextcloud's global search, without Elasticsearch, a second index or another container. Paperless answers, Nextcloud decides who sees the file, and a result opens that file in Nextcloud's viewer.

<picture>
  <source media="(prefers-color-scheme: dark)" srcset="docs/images/search-and-open-dark.gif">
  <img src="docs/images/search-and-open.gif" alt="The Paperless documents that a search for &quot;invoice&quot; finds in Nextcloud, in a frame: the electricity invoice, the home insurance renewal and the internet invoice. Then the search from the start: the files whose names match, then, with Search connected services switched on, the Paperless documents whose text matches. The home insurance renewal opens in Nextcloud's viewer.">
</picture>

<sub>The search of files finds the two invoices by their names. Paperless also finds the home insurance renewal: its text says "invoice", its name doesn't.</sub>

[Why](#why-paperless-unified-search) · [What it needs](#requirements) · [Quick start](#quick-start) · [Try it](#try-it-in-three-minutes) · [Screenshots](#screenshots) · [The guide](#the-guide) · [Troubleshooting](https://dennis-otto.github.io/paperless-unified-search/troubleshooting.html) · [FAQ](https://dennis-otto.github.io/paperless-unified-search/faq.html) · [Changelog](https://github.com/Dennis-Otto/paperless-unified-search/blob/main/CHANGELOG.md)

<sub>💛 Like it? [Rate it in the App Store](https://apps.nextcloud.com/apps/paperless_unified_search) or [support its development](https://github.com/sponsors/Dennis-Otto).</sub>

## Why Paperless Unified Search

- **No second index, no second OCR.** Paperless-ngx has already read every document. The app asks its index whenever someone searches in Nextcloud, with its ranking and its [search syntax](https://dennis-otto.github.io/paperless-unified-search/usage.html#search-like-in-paperless), such as `correspondent:acme`.
- **Nextcloud decides who sees what.** A result shows only to someone who can open its file, so the shares you already have are the permissions. Nobody needs an account in Paperless.
- **Results open where people work.** In Nextcloud's viewer in the browser and in the apps for iOS and Android, ready to share or download.
- **New documents come to you.** On the dashboard, as a list of your own such as your unpaid bills, and as a notification.
- **Files tells what Paperless knows.** The [sidebar of a file](https://dennis-otto.github.io/paperless-unified-search/usage.html#in-the-sidebar-of-files) shows the title, the date, the correspondent and the type of its document, and leads to similar ones.
- **A link into Paperless is a link for everyone.** Its preview in Talk or a note [shows the file](https://dennis-otto.github.io/paperless-unified-search/usage.html#links-to-documents-in-paperless) to whoever can open it, also without an account in Paperless.

## Requirements

The app fits when your Paperless documents are files in Nextcloud as well, or may be: a result opens that file. It needs:

- Nextcloud 33 to 35
- PHP 8.2 or newer, as your release of Nextcloud supports it
- Paperless-ngx 2.16 or newer, 3.x included, which your Nextcloud server can reach, also in the local network or in Docker
- Each document as a file in Nextcloud, owned by one account, the archive account, with the marker `[P<ID>]` of the document in its name: [Paperless Sync](https://github.com/Dennis-Otto/paperless-sync) writes such files, and [any other synchronization](https://dennis-otto.github.io/paperless-unified-search/configure.html#works-with-any-synchronization) can. Without them, the search shows no Paperless documents.
- An administrator of Nextcloud for the set-up.

<!-- --8<-- [start:two-apps] -->

Two apps, one archive: [Paperless Sync](https://github.com/Dennis-Otto/paperless-sync) writes every document of Paperless-ngx as a file of one Nextcloud account, the archive account, with the marker `[P<ID>]` in its name. Paperless Unified Search asks Paperless for the documents that match a search and shows each one to whoever can open its file.

<picture>
  <source media="(prefers-color-scheme: dark)" srcset="docs/images/diagrams/two-apps-one-archive.dark.svg">
  <img src="docs/images/diagrams/two-apps-one-archive.svg" alt="Two apps, one archive: Paperless Sync writes every document of Paperless-ngx as a file of the archive account paperless, with the marker of the document in its name, such as invoice [P412].pdf. The archive account shares its archive read-only with jamie. When jamie searches, Paperless Unified Search asks Paperless-ngx, finds the file of document 412 by its marker, and shows jamie the document because jamie can open that file; the result opens the file in Nextcloud.">
</picture>

<!-- --8<-- [end:two-apps] -->

[Install](https://dennis-otto.github.io/paperless-unified-search/install.html#what-it-needs) has the details, and the [compatibility](https://dennis-otto.github.io/paperless-unified-search/reference.html#compatibility) the versions that the tests cover.

## Quick start

<!-- --8<-- [start:quick-start] -->

1. **Install the app** from the [Nextcloud App Store](https://apps.nextcloud.com/apps/paperless_unified_search) under *Apps*, or with `occ app:install paperless_unified_search`.
2. **Enter the address of Paperless** under **Administration settings → Paperless Unified Search**. With [Paperless Sync](https://github.com/Dennis-Otto/paperless-sync) set up, the form starts with its address, and you can leave **Archive account** blank.
    - Select **Paperless runs in my local network** when Nextcloud reaches Paperless at a local address or by the name of its Docker service, such as `http://192.168.1.20:8000` or `http://paperless:8000`.
    - Without Paperless Sync, enter as **Archive account** the Nextcloud account that owns the synchronized files.
3. **Connect a Paperless account that may only read,** in one of two ways:
    - **With one click:** open **No token yet? Create the search account in Paperless**, enter the API token of a superuser of Paperless and select **Create the search account and save**. That token only sets up the account and is never stored.
    - **By hand:** create such an account and its API token in Paperless, enter the token and select **Test connection and save**.
4. **Share the archive read-only:** as the archive account, share its folder with the users who may find the documents, as any folder in Nextcloud. The archive account itself finds them all.
5. **Search** in Nextcloud, switch on **Search connected services**, in Nextcloud 35 the button **More from connected services**, and look under **Paperless documents**. You see each document whose file you can open.

<!-- --8<-- [end:quick-start] -->

The third step takes seconds, and **Try a search** in the settings shows at once that it worked:

<picture>
  <source media="(prefers-color-scheme: dark)" srcset="docs/images/setup-dark.gif">
  <img src="docs/images/setup.gif" alt="Where the set-up leads, in the settings of the app: Try a search lists the three documents that Paperless finds for invoice, each shown to jamie. Then the set-up from the start, in the empty form: the URL http://paperless.lan:8080 is typed, Paperless runs in my local network is selected, the API token is pasted and shows as dots, and the archive account paperless is typed. Test connection and save answers Connection successful. Settings saved. Last, Try a search for invoice as the user jamie lists the electricity invoice, the home insurance renewal and the internet invoice.">
</picture>

No Paperless documents in the search, or a test of the connection that fails? [Troubleshooting](https://dennis-otto.github.io/paperless-unified-search/troubleshooting.html) finds the cause step by step. Nothing set up yet? [From nothing to the first search with Docker](https://dennis-otto.github.io/paperless-unified-search/docker.html) brings Nextcloud and Paperless too.

## Try it in three minutes

<!-- --8<-- [start:try-it] -->

One command starts a real Paperless-ngx and a real Nextcloud in Docker on your own machine, with five synthetic documents, [Paperless Sync](https://github.com/Dennis-Otto/paperless-sync) and this app set up, and ends with a search that finds the documents. Your own Nextcloud and Paperless stay untouched:

```sh
git clone https://github.com/Dennis-Otto/paperless-unified-search.git
cd paperless-unified-search
bash demo/seed.sh
```

It needs Docker with Compose and Bash, Git Bash on Windows, and generates the passwords of the demo on your machine. Both web interfaces listen on 127.0.0.1 alone. Once the script prints the accounts, sign in as `jamie` at <http://localhost:8180> and search for *invoice*: the home insurance renewal is among the results, because its text says "invoice", while its title doesn't. [The guide of the demo](https://github.com/Dennis-Otto/paperless-unified-search/blob/main/demo/README.md) says what else to try, and how to remove it again.

<!-- --8<-- [end:try-it] -->

## Screenshots

<p>
  <img alt="Paperless results in the global search of Nextcloud on a phone" src="https://github.com/Dennis-Otto/paperless-unified-search/raw/main/screenshots/04-mobile-search.png" width="320">
  <img alt="The electricity invoice opened in Nextcloud's viewer on a phone" src="https://github.com/Dennis-Otto/paperless-unified-search/raw/main/screenshots/05-mobile-viewer.png" width="320">
</p>

A search on a phone, and the document that a result opens.

<picture>
  <source media="(prefers-color-scheme: dark)" srcset="https://github.com/Dennis-Otto/paperless-unified-search/raw/main/screenshots/11-dashboard-dark.png">
  <img alt="The dashboard of Jamie with the widget New in Paperless: the car service, the electricity invoice, the home insurance renewal, the internet invoice and the property tax notice, newest first, each with the icon of its PDF file and a line with the day that Paperless added it, its correspondent, its type and its tags, such as Sep 3, 2026 · Example Motors · Receipt · warranty; beside it Unpaid bills" src="https://github.com/Dennis-Otto/paperless-unified-search/raw/main/screenshots/11-dashboard.png">
</picture>

*New in Paperless* on the dashboard, beside a list of your own.

<picture>
  <source media="(prefers-color-scheme: dark)" srcset="https://github.com/Dennis-Otto/paperless-unified-search/raw/main/screenshots/03-admin-settings-dark.png">
  <img alt="Paperless Unified Search administration settings in Nextcloud" src="https://github.com/Dennis-Otto/paperless-unified-search/raw/main/screenshots/03-admin-settings.png">
</picture>

An administrator connects Paperless once, for every user. The [home page of the documentation](https://dennis-otto.github.io/paperless-unified-search/index.html#screenshots) shows the date filter, the smart picker, the notifications and the rest.

## How it compares

Full text search with Elasticsearch, Findling and Context Chat build an index of their own in Nextcloud, with more to run; Workflow OCR adds a text layer to the files, and the Paperless integration sends files to Paperless. The [comparison](https://dennis-otto.github.io/paperless-unified-search/compare.html) sets them side by side and says when another one is the better choice.

## The guide

The [documentation](https://dennis-otto.github.io/paperless-unified-search/) has a page for each task, in English and in [German](https://dennis-otto.github.io/paperless-unified-search/de/index.html). You want to:

- **know who finds which document, and why:** <a id="how-it-works"></a>[How it works](https://dennis-otto.github.io/paperless-unified-search/configure.html#how-it-works) · <a id="tags-that-a-user-may-see"></a>[Tags that a user may see](https://dennis-otto.github.io/paperless-unified-search/configure.html#tags-that-a-user-may-see)
- **fill the archive in another way than with Paperless Sync,** or from a Team folder: <a id="works-with-any-synchronization"></a>[Works with any synchronization](https://dennis-otto.github.io/paperless-unified-search/configure.html#works-with-any-synchronization)
- **set it up step by step:** <a id="configuration"></a>[Configuration](https://dennis-otto.github.io/paperless-unified-search/configure.html#configuration) · <a id="paperless-in-your-local-network"></a>[Paperless in your local network](https://dennis-otto.github.io/paperless-unified-search/configure.html#paperless-in-your-local-network) · <a id="when-the-test-of-the-connection-fails"></a>[When the test of the connection fails](https://dennis-otto.github.io/paperless-unified-search/troubleshooting.html#when-the-test-of-the-connection-fails) · <a id="languages"></a>[Languages](https://dennis-otto.github.io/paperless-unified-search/configure.html#languages)
- **search every day:** <a id="usage"></a>[Usage](https://dennis-otto.github.io/paperless-unified-search/usage.html#usage) · <a id="always-search-your-paperless-documents"></a>[Always search your Paperless documents](https://dennis-otto.github.io/paperless-unified-search/usage.html#always-search-your-paperless-documents) · <a id="narrow-the-results-by-date"></a>[Narrow the results by date](https://dennis-otto.github.io/paperless-unified-search/usage.html#narrow-the-results-by-date) · <a id="what-a-result-shows"></a>[What a result shows](https://dennis-otto.github.io/paperless-unified-search/usage.html#what-a-result-shows) · <a id="search-like-in-paperless"></a>[Search like in Paperless](https://dennis-otto.github.io/paperless-unified-search/usage.html#search-like-in-paperless) · <a id="find-similar-documents"></a>[Find similar documents](https://dennis-otto.github.io/paperless-unified-search/usage.html#find-similar-documents)
- **find documents without the search field:** <a id="in-talk-text-deck-and-mail"></a>[In Talk, Text, Deck and Mail](https://dennis-otto.github.io/paperless-unified-search/usage.html#in-talk-text-deck-and-mail) · <a id="on-the-dashboard"></a>[On the dashboard](https://dennis-otto.github.io/paperless-unified-search/usage.html#on-the-dashboard) · <a id="your-own-search-on-the-dashboard"></a>[Your own search on the dashboard](https://dennis-otto.github.io/paperless-unified-search/usage.html#your-own-search-on-the-dashboard) · <a id="notifications-about-new-documents"></a>[Notifications about new documents](https://dennis-otto.github.io/paperless-unified-search/usage.html#notifications-about-new-documents)
- **use it in a script, or with an AI assistant:** <a id="use-it-from-scripts-and-ai-assistants"></a>[Use it from scripts and AI assistants](https://dennis-otto.github.io/paperless-unified-search/usage.html#use-it-from-scripts-and-ai-assistants)
- **set it up, watch it or explain it in a shell:** <a id="set-up-and-check-it-with-occ"></a>[Set up and check it with occ](https://dennis-otto.github.io/paperless-unified-search/reference.html#set-up-and-check-it-with-occ) · <a id="set-up-the-app"></a>[Set up the app](https://dennis-otto.github.io/paperless-unified-search/reference.html#set-up-the-app) · <a id="explain-a-hidden-document"></a>[Explain a hidden document](https://dennis-otto.github.io/paperless-unified-search/reference.html#explain-a-hidden-document) · <a id="check-the-whole-set-up"></a>[Check the whole set-up](https://dennis-otto.github.io/paperless-unified-search/reference.html#check-the-whole-set-up) · <a id="trust-a-team-folder-or-an-external-storage"></a>[Trust a Team folder or an external storage](https://dennis-otto.github.io/paperless-unified-search/reference.html#trust-a-team-folder-or-an-external-storage) · <a id="in-the-administration-overview"></a>[In the administration overview](https://dennis-otto.github.io/paperless-unified-search/reference.html#in-the-administration-overview)

## Security and privacy

- **The API token stays on the server,** encrypted by Nextcloud, never goes to a browser, and only to the Paperless it was saved for.
- **Search terms go to Paperless only by a choice** of the user or of an administrator, from server to server.
- **No document and no index is stored in Nextcloud** beside the files that you have there.
- **Each release can be verified:** it is signed, with SBOMs and public build provenance.

[Security and privacy](https://dennis-otto.github.io/paperless-unified-search/reference.html#security-and-privacy) lists every detail, the [security design](https://github.com/Dennis-Otto/paperless-unified-search/blob/main/docs/security.md) the threats and the risks that remain, and [SECURITY.md](https://github.com/Dennis-Otto/paperless-unified-search/blob/main/SECURITY.md) says how to report a security issue.

[![Docker E2E](https://github.com/Dennis-Otto/paperless-unified-search/actions/workflows/e2e.yml/badge.svg)](https://github.com/Dennis-Otto/paperless-unified-search/actions/workflows/e2e.yml)
[![Quick checks: secret scan and dependency review](https://github.com/Dennis-Otto/paperless-unified-search/actions/workflows/quick-checks.yml/badge.svg)](https://github.com/Dennis-Otto/paperless-unified-search/actions/workflows/quick-checks.yml)
[![CodeQL](https://github.com/Dennis-Otto/paperless-unified-search/actions/workflows/codeql.yml/badge.svg)](https://github.com/Dennis-Otto/paperless-unified-search/actions/workflows/codeql.yml)
[![SBOM](https://github.com/Dennis-Otto/paperless-unified-search/actions/workflows/sbom.yml/badge.svg)](https://github.com/Dennis-Otto/paperless-unified-search/actions/workflows/sbom.yml)
[![OpenSSF Scorecard](https://api.scorecard.dev/projects/github.com/Dennis-Otto/paperless-unified-search/badge)](https://scorecard.dev/viewer/?uri=github.com/Dennis-Otto/paperless-unified-search)
[![OpenSSF Best Practices](https://www.bestpractices.dev/projects/14256/badge)](https://www.bestpractices.dev/projects/14256)
[![REUSE](https://api.reuse.software/badge/github.com/Dennis-Otto/paperless-unified-search)](https://api.reuse.software/info/github.com/Dennis-Otto/paperless-unified-search)

## Development

```bash
composer install
bash scripts/check.sh
```

These two run every check of the CI; the dev container in `.devcontainer/` has the tools ready. Read [CONTRIBUTING.md](https://github.com/Dennis-Otto/paperless-unified-search/blob/main/CONTRIBUTING.md) before you open a pull request. [Development](https://dennis-otto.github.io/paperless-unified-search/development.html) explains the rest: <a id="mutation-tests"></a>[Mutation tests](https://dennis-otto.github.io/paperless-unified-search/development.html#mutation-tests) · <a id="docker-end-to-end-tests"></a>[Docker end-to-end tests](https://dennis-otto.github.io/paperless-unified-search/development.html#docker-end-to-end-tests) · [Screenshots](https://dennis-otto.github.io/paperless-unified-search/development.html#screenshots) · <a id="releases"></a>[Releases](https://dennis-otto.github.io/paperless-unified-search/development.html#releases), and the [architecture](https://github.com/Dennis-Otto/paperless-unified-search/blob/main/docs/architecture.md) how the app works inside.

[GOVERNANCE.md](https://github.com/Dennis-Otto/paperless-unified-search/blob/main/GOVERNANCE.md), [SUPPORT.md](https://github.com/Dennis-Otto/paperless-unified-search/blob/main/SUPPORT.md) and [CODE_OF_CONDUCT.md](https://github.com/Dennis-Otto/paperless-unified-search/blob/main/CODE_OF_CONDUCT.md) say how the project decides, what support to expect and how we treat each other.

## License

AGPL-3.0-or-later. See [LICENSE](https://github.com/Dennis-Otto/paperless-unified-search/blob/main/LICENSE).
