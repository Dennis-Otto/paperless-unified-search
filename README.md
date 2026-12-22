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

[Why](#why-paperless-unified-search) · [What it needs](#requirements) · [Quick start](#quick-start) · [Try it](#try-it-in-three-minutes) · [Compare](#how-it-compares) · [Screenshots](#screenshots) · [Troubleshooting](https://dennis-otto.github.io/paperless-unified-search/troubleshooting.html) · [FAQ](https://dennis-otto.github.io/paperless-unified-search/faq.html) · [Changelog](https://github.com/Dennis-Otto/paperless-unified-search/blob/main/CHANGELOG.md)

The [documentation website](https://dennis-otto.github.io/paperless-unified-search/) has a page for each task, in English and in [German](https://dennis-otto.github.io/paperless-unified-search/de/index.html): install, configure, search, troubleshooting, a FAQ and a reference.

<sub>💛 Like it? [Rate it in the App Store](https://apps.nextcloud.com/apps/paperless_unified_search) or [support its development](https://github.com/sponsors/Dennis-Otto).</sub>

## Why Paperless Unified Search

Paperless-ngx has already recognized the text of every document and keeps an index of its words. Paperless Unified Search asks that index whenever someone searches in Nextcloud, instead of building another one:

- **No second index, no second OCR.** No Elasticsearch, no extra container and no copy of the text in Nextcloud. What Paperless finds, Nextcloud's search finds, as soon as the file of the document is in Nextcloud.
- **Nextcloud decides who sees what.** A result appears only for someone who can open its file in Nextcloud, so the shares you already have are the permissions. Nobody needs an account in Paperless.
- **Results open where people work.** In Nextcloud's viewer in the browser and in the Nextcloud apps for iOS and Android, ready to share, download or comment on.
- **New documents come to you.** The dashboard lists the documents that Paperless added last, for everyone who can open them, without a search, a list of your own keeps what one of your searches finds in view, such as your unpaid bills, and a notification tells you about those that your saved searches find.
- **The search of Paperless, not a copy of its words.** Its ranking, its highlights and its query syntax, such as `correspondent:acme` or `created:[2024 to 2025]`, which also look at the correspondent, the type and the tags of a document.

## Requirements

The app fits when your Paperless documents are files in Nextcloud as well, or may be: a result opens that file. It needs:

- Nextcloud 33 to 35
- PHP 8.2 or newer, as your release of Nextcloud supports it
- Paperless-ngx 2.16 or newer, 3.x included, which your Nextcloud server can reach, also in the local network or in Docker
- Each document as a file in Nextcloud, owned by one account, the archive account, with the marker `[P<ID>]` of the document in its name: [Paperless Sync](https://github.com/Dennis-Otto/paperless-sync) writes such files, and [any other synchronization](#works-with-any-synchronization) can. Without them, the search shows no Paperless documents.
- An administrator of Nextcloud for the set-up. Nobody needs an account in Paperless to find its documents.

The [compatibility](https://dennis-otto.github.io/paperless-unified-search/reference.html#compatibility) says which versions the tests cover.

<!-- --8<-- [start:two-apps] -->

Two apps, one archive: [Paperless Sync](https://github.com/Dennis-Otto/paperless-sync) writes every document of Paperless-ngx as a file of one Nextcloud account, the archive account, with the marker `[P<ID>]` in its name. Paperless Unified Search asks Paperless for the documents that match a search and shows each one to whoever can open its file.

<picture>
  <source media="(prefers-color-scheme: dark)" srcset="docs/images/diagrams/two-apps-one-archive.dark.svg">
  <img src="docs/images/diagrams/two-apps-one-archive.svg" alt="Two apps, one archive: Paperless Sync writes every document of Paperless-ngx as a file of the archive account paperless, with the marker of the document in its name, such as invoice [P412].pdf. The archive account shares its archive read-only with jamie. When jamie searches, Paperless Unified Search asks Paperless-ngx, finds the file of document 412 by its marker, and shows jamie the document because jamie can open that file; the result opens the file in Nextcloud.">
</picture>

<!-- --8<-- [end:two-apps] -->

Paperless Sync is the companion, not a must: [any synchronization](#works-with-any-synchronization) that writes the files with their marker into the archive account works as well, Paperless-ngx's own file names included.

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
5. **Search** in Nextcloud, switch on **Search connected services** and look under **Paperless documents**. You see each document whose file you can open.

<picture>
  <source media="(prefers-color-scheme: dark)" srcset="docs/images/diagrams/setting-up-the-search.dark.svg">
  <img src="docs/images/diagrams/setting-up-the-search.svg" alt="Setting up the search: Install the app. In the administration settings of Nextcloud, enter the URL and the archive account, and select Paperless runs in my local network when Nextcloud reaches Paperless at such an address. Then connect a Paperless account that may only read: let the settings create it with the token of a superuser of Paperless, which is not stored, with Create the search account and save; or create the account and its API token in Paperless-ngx, enter the token and select Test connection and save. When Paperless answers, the settings are saved; otherwise nothing is saved and the message says what to correct. The archive account shares its archive read-only with the users who may find its documents, and they find them under Paperless documents in Nextcloud's search, with Search connected services switched on.">
</picture>

<!-- --8<-- [end:quick-start] -->

The third step takes seconds, and **Try a search** shows at once that it worked:

<picture>
  <source media="(prefers-color-scheme: dark)" srcset="docs/images/setup-dark.gif">
  <img src="docs/images/setup.gif" alt="Where the set-up leads, in the settings of the app: Try a search lists the three documents that Paperless finds for invoice, each shown to jamie. Then the set-up from the start, in the empty form: the URL http://paperless.lan:8080 is typed, Paperless runs in my local network is selected, the API token is pasted and shows as dots, and the archive account paperless is typed. Test connection and save answers Connection successful. Settings saved. Last, Try a search for invoice as the user jamie lists the electricity invoice, the home insurance renewal and the internet invoice.">
</picture>

<sub>Recorded by `bash scripts/screenshots.sh`, with the stand-in for Paperless of the end-to-end tests and its token.</sub>

[Configuration](#configuration) and [Usage](#usage) have the details, and [occ](#set-up-and-check-it-with-occ) sets the app up without a browser.

No Paperless documents in the search, or a test of the connection that fails? The [troubleshooting guide](https://dennis-otto.github.io/paperless-unified-search/troubleshooting.html) finds the cause step by step, and the [FAQ](https://dennis-otto.github.io/paperless-unified-search/faq.html) answers the common questions.

## Try it in three minutes

<!-- --8<-- [start:try-it] -->

One command starts a real Paperless-ngx and a real Nextcloud in Docker on your own machine, with five synthetic documents, [Paperless Sync](https://github.com/Dennis-Otto/paperless-sync) and this app set up, and ends with a search that finds the documents. Your own Nextcloud and Paperless stay untouched:

```sh
git clone https://github.com/Dennis-Otto/paperless-unified-search.git
cd paperless-unified-search
bash demo/seed.sh
```

It needs Docker with Compose and Bash, Git Bash on Windows, and generates the passwords of the demo on your machine. Both web interfaces listen on 127.0.0.1 alone. Once the script prints the accounts, sign in as `jamie` at <http://localhost:8180> and search for *invoice*: the home insurance renewal is among the results, because its text says "invoice", while its title doesn't. [The guide of the demo](https://github.com/Dennis-Otto/paperless-unified-search/blob/main/demo/README.md) says what else to try, and how to remove it again.

<picture>
  <source media="(prefers-color-scheme: dark)" srcset="docs/images/diagrams/what-the-demo-sets-up.dark.svg">
  <img src="docs/images/diagrams/what-the-demo-sets-up.svg" alt="What the demo sets up: You run bash demo/seed.sh. It generates the secret key of Paperless and the passwords of the demo into demo/.env, and starts Paperless-ngx with Redis and Nextcloud with its background jobs in Docker, on 127.0.0.1 alone. Paperless reads five synthetic letters. Paperless Sync, a pinned signed release, writes each one into the files of the archive account paperless, which shares the archive read-only with jamie. occ paperless_unified_search:setup connects the app to Paperless, with the API token through a pipe. A search as jamie for invoice shows three Paperless documents, and the script prints the addresses and the accounts to sign in with.">
</picture>

![The demo at work, as jamie: the archive that Paperless Sync wrote into Nextcloud, a search for "invoice", and below the files the Paperless documents, the two invoices and the home insurance renewal, whose text says "invoice". The renewal opens in Nextcloud's viewer.](https://github.com/Dennis-Otto/paperless-unified-search/raw/main/screenshots/demo-search-and-open.gif)

<sub>Recorded from the real Paperless-ngx and Nextcloud of the demo, by `bash scripts/screenshots.sh --demo`.</sub>

<!-- --8<-- [end:try-it] -->

## How it compares

<!-- --8<-- [start:comparison] -->

The table sets it beside the other ways to find Paperless documents from Nextcloud, as of December 2026. Every way but the web UI of Paperless needs the documents as files in Nextcloud, such as those of Paperless Sync.

| | Searches the OCR text | Nextcloud's shares decide who sees a result | Opens in Nextcloud's viewer and mobile apps | Extra infrastructure | Keeps a second index |
| --- | --- | --- | --- | --- | --- |
| **Paperless Unified Search** | **Yes, in the index of Paperless** | **Yes** | **Yes** | **None** | **No** |
| [Full text search](https://apps.nextcloud.com/apps/fulltextsearch) with Elasticsearch | Only in files with a text layer | Yes | Yes | An Elasticsearch server | Yes |
| [Workflow OCR](https://apps.nextcloud.com/apps/workflow_ocr) | No search of its own: it adds a text layer for another search | — | — | OCRmyPDF, or its backend container | No, but the search it feeds does |
| [Paperless integration](https://apps.nextcloud.com/apps/integration_paperless) | No search: it sends files to Paperless | — | — | None | No |
| [Context Chat](https://apps.nextcloud.com/apps/context_chat) | Only in files with a text layer, as answers to questions | Yes | Its answers link to the files | AppAPI, its backend container and a language model | Yes, of vectors |
| [Findling](https://apps.nextcloud.com/apps/findling) | Yes, with an OCR of its own | Yes | Yes | AppAPI and its backend container | Yes, of words and of vectors |
| The web UI of Paperless-ngx | Yes | No: accounts and permissions of Paperless | No: documents open in Paperless | None | No |

<!-- --8<-- [end:comparison] -->

The [comparison](docs/compare.md) explains each of them, and when another one is the better choice.

## Screenshots

A dark theme shows most of them in dark.

### Paperless results in Nextcloud's global search

<picture>
  <source media="(prefers-color-scheme: dark)" srcset="https://github.com/Dennis-Otto/paperless-unified-search/raw/main/screenshots/01-unified-search-dark.png">
  <img alt="Paperless OCR results in Nextcloud unified search" src="https://github.com/Dennis-Otto/paperless-unified-search/raw/main/screenshots/01-unified-search.png">
</picture>

### A search result opened in Nextcloud's PDF viewer

<picture>
  <source media="(prefers-color-scheme: dark)" srcset="https://github.com/Dennis-Otto/paperless-unified-search/raw/main/screenshots/02-nextcloud-pdf-viewer-dark.png">
  <img alt="A synchronized Paperless document opened in Nextcloud's PDF viewer" src="https://github.com/Dennis-Otto/paperless-unified-search/raw/main/screenshots/02-nextcloud-pdf-viewer.png">
</picture>

### Paperless results narrowed by date

<picture>
  <source media="(prefers-color-scheme: dark)" srcset="https://github.com/Dennis-Otto/paperless-unified-search/raw/main/screenshots/12-date-filter-dark.png">
  <img alt="The search for invoice with Search connected services switched on and the date filter set to the custom range from 7/1/2026 to 7/31/2026: Paperless documents lists the home insurance renewal of Jul 21, 2026 and the internet invoice of Jul 3, 2026, but not the electricity invoice of August, and Files finds none of the files, which were added later" src="https://github.com/Dennis-Otto/paperless-unified-search/raw/main/screenshots/12-date-filter.png">
</picture>

A custom range of the date filter keeps the documents that Paperless dates within it, here July 2026, in Nextcloud's filtered list. *Files* filters by the day a file last changed, so it finds none of the files of the demo, which were added later. [Narrow the results by date](#narrow-the-results-by-date) explains the filter.

### On a phone

<p>
  <img alt="Paperless results in the global search of Nextcloud on a phone" src="https://github.com/Dennis-Otto/paperless-unified-search/raw/main/screenshots/04-mobile-search.png" width="320">
  <img alt="The electricity invoice opened in Nextcloud's viewer on a phone" src="https://github.com/Dennis-Otto/paperless-unified-search/raw/main/screenshots/05-mobile-viewer.png" width="320">
</p>

Nextcloud in the browser of a phone. The Nextcloud apps for iOS and Android open a result in their own viewer.

### Paperless documents in the smart picker

<picture>
  <source media="(prefers-color-scheme: dark)" srcset="https://github.com/Dennis-Otto/paperless-unified-search/raw/main/screenshots/07-smart-picker-dark.png">
  <img alt="The smart picker in a note of Text: under Paperless documents, the search for invoice lists the electricity invoice, the home insurance renewal and the internet invoice" src="https://github.com/Dennis-Otto/paperless-unified-search/raw/main/screenshots/07-smart-picker.png">
</picture>

<picture>
  <source media="(prefers-color-scheme: dark)" srcset="https://github.com/Dennis-Otto/paperless-unified-search/raw/main/screenshots/08-smart-picker-link-dark.png">
  <img alt="The note of Text after picking the electricity invoice: the inserted link shows the PDF of the invoice" src="https://github.com/Dennis-Otto/paperless-unified-search/raw/main/screenshots/08-smart-picker-link.png">
</picture>

Type `/` in a note of Text and choose *Paperless documents*: the picker finds the documents by their text and inserts the link to the file you pick, which Text shows as the file itself to everyone who can open it.

### The newest documents on the dashboard

<picture>
  <source media="(prefers-color-scheme: dark)" srcset="https://github.com/Dennis-Otto/paperless-unified-search/raw/main/screenshots/11-dashboard-dark.png">
  <img alt="The dashboard of Jamie with the widget New in Paperless: the car service, the electricity invoice, the home insurance renewal, the internet invoice and the property tax notice, newest first, each with the icon of its PDF file and a line with the day that Paperless added it, its correspondent, its type and its tags, such as Sep 3, 2026 · Example Motors · Receipt · warranty; beside it Unpaid bills" src="https://github.com/Dennis-Otto/paperless-unified-search/raw/main/screenshots/11-dashboard.png">
</picture>

*New in Paperless* on Nextcloud's dashboard lists the documents that Paperless added last and that you can open, without a search.

### Paperless in every search of your own

<picture>
  <source media="(prefers-color-scheme: dark)" srcset="https://github.com/Dennis-Otto/paperless-unified-search/raw/main/screenshots/13-personal-settings-dark.png">
  <img alt="The section Paperless of the personal settings of Jamie: at its top the tags whose documents Jamie may find, below them Always search my Paperless documents, selected and saved, and Notify me about new documents with two saved searches" src="https://github.com/Dennis-Otto/paperless-unified-search/raw/main/screenshots/13-personal-settings.png">
</picture>

With **Always search my Paperless documents** in the personal settings, every search of yours includes Paperless without the switch *Search connected services*, which Nextcloud turns off on every page that loads.

### Notified about new documents

<picture>
  <source media="(prefers-color-scheme: dark)" srcset="https://github.com/Dennis-Otto/paperless-unified-search/raw/main/screenshots/18-notification-dark.png">
  <img alt="The notifications of Jamie: 2 new documents in Paperless, with their titles, Water bill - October 2026 and Tax assessment 2025" src="https://github.com/Dennis-Otto/paperless-unified-search/raw/main/screenshots/18-notification.png">
</picture>

Nextcloud tells you when Paperless adds a document that you asked for in the same settings, every one or only those that your saved searches find, once you can open its file.

### The archive, shared read-only

<picture>
  <source media="(prefers-color-scheme: dark)" srcset="https://github.com/Dennis-Otto/paperless-unified-search/raw/main/screenshots/10-share-read-only-dark.png">
  <img alt="The tab Sharing of the folder Paperless of the archive account in Files: the folder is shared with Jamie Example, View only" src="https://github.com/Dennis-Otto/paperless-unified-search/raw/main/screenshots/10-share-read-only.png">
</picture>

The archive account shares its folder *Paperless* with *View only*, and Jamie finds its documents. The shares decide who sees which document: nobody needs an account in Paperless.

### The settings for administrators

<picture>
  <source media="(prefers-color-scheme: dark)" srcset="https://github.com/Dennis-Otto/paperless-unified-search/raw/main/screenshots/03-admin-settings-dark.png">
  <img alt="Paperless Unified Search administration settings in Nextcloud" src="https://github.com/Dennis-Otto/paperless-unified-search/raw/main/screenshots/03-admin-settings.png">
</picture>

An administrator connects Paperless once, for every user. The test of the connection says in one sentence what to correct when it fails.

### Problems of the search

<picture>
  <source media="(prefers-color-scheme: dark)" srcset="https://github.com/Dennis-Otto/paperless-unified-search/raw/main/screenshots/06-search-problems-dark.png">
  <img alt="The history of the problems of the search in the settings: one failed search, two requests that only their second try answered, and the latest of them with their errors" src="https://github.com/Dennis-Otto/paperless-unified-search/raw/main/screenshots/06-search-problems.png">
</picture>

The end of the settings counts the failed searches and the requests that only their second try answered, and lists the latest of them with their errors, also where the hoster keeps the log of Nextcloud from administrators.

<p>
  <img alt="The settings on a phone at the problems of the search: the counts, and below them the latest problems as cards, each with the time, the event, the step, the error and how long it took" src="https://github.com/Dennis-Otto/paperless-unified-search/raw/main/screenshots/09-admin-settings-mobile.png" width="320">
</p>

On a phone, the settings fit the screen, and each problem of the search is a card whose lines name what they show.

### Try a search

<picture>
  <source media="(prefers-color-scheme: dark)" srcset="https://github.com/Dennis-Otto/paperless-unified-search/raw/main/screenshots/10-try-a-search-dark.png">
  <img alt="Try a search in the settings: the administrator searches for invoice as the account e2e-admin, and a table lists the three documents that Paperless ranks first with their IDs, titles and tags, the electricity invoice shown, the insurance renewal and the internet invoice not shared with that account, above the reasons why a document does not show" src="https://github.com/Dennis-Otto/paperless-unified-search/raw/main/screenshots/10-try-a-search.png">
</picture>

*Try a search* at the end of the settings answers the most common question, "why don't I see this document?", without a shell: it searches Paperless as a user and names for each document whether it shows to them, and if not, why.

<!-- --8<-- [start:how-it-works] -->

## How it works

<picture>
  <source media="(prefers-color-scheme: dark)" srcset="docs/images/diagrams/how-a-search-finds-its-documents.dark.svg">
  <img src="docs/images/diagrams/how-a-search-finds-its-documents.svg" alt="How a search finds its documents: Nextcloud's search sends the term, such as invoice, to Paperless Unified Search, which searches the OCR text in Paperless-ngx. Paperless answers with the documents that match, such as document 412. The app looks for a file of the archive account with the marker [P412] in its name among the files that the searching user can open. With such a file, document 412 is a result that opens the file in Nextcloud; without one, it is left out.">
</picture>

1. The search of Nextcloud hands the term to the app, which asks Paperless-ngx for the documents that match.
2. Paperless answers from its own OCR and full-text index, with only what a result shows: not the whole text of a document, only the excerpt around the term.
3. For each document, the app looks for a file of the archive account whose name contains its marker `[P<ID>]`, such as `[P123]`. The archive account is the one that owns the synchronized files: the account of Paperless Sync, or the one of the settings.
4. A document shows only when the user can open that file and may only read it: as the archive account itself, or through a read-only share. A file of another account with the marker in its name stands for no document. Neither does one that the user may change, or one in a folder where the user may add files: the user could have given it the marker.
5. When documents that the user can't open rank first, the app asks Paperless for further pages of 25 documents, up to four per search, or up to twenty while it has found no result yet. **Load more results** follows only when a further result waits that the user may open, so the results tell nothing about the documents of others.
6. Each result shows the preview of its file, or the icon of its type, and below its title the date of the document in the language of the user, its correspondent, its type, up to two of its tags and the words around the term, as [What a result shows](https://dennis-otto.github.io/paperless-unified-search/usage.html#what-a-result-shows) describes.
7. Selecting a result opens the file in Nextcloud, not in Paperless: in the viewer of the browser, or in the viewers of the official apps for iOS and Android.

Who sees document 412, when `paperless` is the archive account and has shared its archive read-only with `jamie` and with write permission with `alex`:

<picture>
  <source media="(prefers-color-scheme: dark)" srcset="docs/images/diagrams/who-sees-document-412.dark.svg">
  <img src="docs/images/diagrams/who-sees-document-412.svg" alt="Who sees document 412: The archive account paperless owns the file invoice [P412].pdf and sees document 412. It shares the file read-only with jamie, who sees document 412 as well. It shares the file with alex with write permission, so alex could have named it so and sees no document. sam has a file of sam's own named Copy [P412].pdf; it isn't a file of the archive account, so sam sees no document.">
</picture>

This app does not synchronize documents itself. The companion app [Paperless Sync](https://github.com/Dennis-Otto/paperless-sync) does, and [any other synchronization](#works-with-any-synchronization) that writes the marker into the file names works as well.

<!-- --8<-- [end:how-it-works] -->

## Works with any synchronization

The app needs the documents as files, not one particular synchronization. [Paperless Sync](https://github.com/Dennis-Otto/paperless-sync) is the easiest way; the file names of Paperless itself together with rclone, Nextcloud's desktop client or an external storage work as well.

<details>
<summary><b>Set up another synchronization, a Team folder or an archive for each user</b></summary>

<!-- --8<-- [start:any-sync] -->

The search needs one thing from a synchronization: each document of Paperless-ngx as a file of the archive account in Nextcloud, with the marker `[P<ID>]` of the document in the name of the file. [Paperless Sync](https://github.com/Dennis-Otto/paperless-sync) writes such files, with folders by correspondent, type and year, and so can any other way:

1. **Let Paperless put the marker into its file names.** The [file name format](https://docs.paperless-ngx.com/advanced_usage/#file-name-handling) of Paperless has the placeholder `{{ doc_pk }}`, the ID of the document. In the environment of Paperless, such as its `docker-compose.env`:

    ```text
    PAPERLESS_FILENAME_FORMAT={{ created_year }}/{{ correspondent }}/{{ title }} [P{{ doc_pk }}]
    ```

    Paperless then stores document 412 as `2026/ACME/Invoice [P412].pdf`. Its command [`document_renamer`](https://docs.paperless-ngx.com/administration/#renamer) renames the documents it already has, and each [storage path](https://docs.paperless-ngx.com/advanced_usage/#storage-paths) of Paperless needs the marker as well.

2. **Copy the files to the archive account, one way, from Paperless to Nextcloud.** The folder `media/documents/archive` of Paperless holds the PDFs with their recognized text, `media/documents/originals` the files as they came in.

    - **rclone**, or another WebDAV client, on a timer or in a container next to Paperless, with an [app password](https://docs.nextcloud.com/server/latest/user_manual/en/session_management.html#managing-devices) of the archive account `paperless`:

        ```sh
        rclone config create nextcloud webdav vendor=nextcloud \
          url=https://cloud.example.com/remote.php/dav/files/paperless/ \
          user=paperless pass=app-password --obscure
        rclone sync /path/to/paperless/media/documents/archive nextcloud:Paperless
        ```

    - **The Nextcloud desktop client**, signed in as the archive account, on a copy of the folder rather than the folder itself: it syncs both ways, and Paperless loses track of a file that is moved or deleted in its media folder.
    - **An external storage** with the files, mounted for the archive account alone and shared from there. A mount can't be shared until **Enable sharing** is switched on in its options, behind the gear of the storage under *External storage* in the administration settings. Nextcloud's search finds only the files it has scanned, so let a timer run `occ files:scan` for the storage. On a storage mounted for every user, each user owns the files they see there, and such a file stands for no document, unless you trust the storage, as the next point says.
    - **A Team folder, or an external storage mounted for several users or groups.** Such a mount has no account of its own: Nextcloud names each user who sees a file there as its owner, so the archive account can't name it. Trust it with `occ paperless_unified_search:trusted-mounts team:3 external:7`, and a file there stands for its document for each user who may only read it there.
        - `occ groupfolders:list` shows the ID of a Team folder, and `occ files_external:list` the mount ID of an external storage.
        - A user who may change a file there, or add files to its folder, sees none of its documents, since that user could have given a file any marker. So trust only a mount that nobody but the synchronization writes, also outside Nextcloud.
        - An external storage that a user adds in their personal settings never counts, and neither does a file that a user shares out of the mount.
        - The archive account stays: name the account that writes the archive, such as the one of Paperless Sync, and let it see the mount too. The notifications about new documents wait until it sees the file of a document.

3. **Share the archive read-only** with the users who may find its documents, and enter the archive account in the settings, as in the [configuration](#configuration).

**Paperless Sync with an archive for each user.** With **Who gets the documents** set to **Each user, those they own in Paperless**, Paperless Sync writes the documents of each user into their own files instead, and the search shows those too. A file of the user whom Paperless Sync gives the owner of a document stands for that document, besides the files of the archive account; a file renamed after a document of another owner stands for none.

- The account of the API token then needs **View** for **User**, to learn the usernames of the owners.
- With **Each user, those they own or may view in Paperless**, the files of the owners count the same way, but not the copies for the users who may only view a document: such a user finds it through a file of its owner or of the archive account that is shared with them. The settings, `occ paperless_unified_search:check` and the overview say so, with [what you can do](https://dennis-otto.github.io/paperless-unified-search/troubleshooting.html#paperless-sync-gives-each-user-their-own-archive).

<!-- --8<-- [end:any-sync] -->

</details>

### Tags that a user may see

With Paperless Sync 1.9.0 or newer, an administrator can let a user see only the documents with some tags of Paperless. The search follows the same setting.

<details>
<summary><b>How the tags decide what a user finds</b></summary>

<!-- --8<-- [start:user-tags] -->

Since its version 1.9.0, Paperless Sync can let a user see only the documents with some tags of Paperless: its setting **Tags that a user may see** takes a line for each such user, such as `katja = Katja, Household`. The search reads the same lines, so the administrator sets them in one place, and shows such a user only the documents that carry at least one of their tags in Paperless, whatever the case of the names, in the search, the smart picker, on the dashboard and in the notifications:

- The tags that Paperless sends with each document decide, never a file: a share of the archive that shows the user more, made by hand before, changes nothing, and neither does a file of theirs renamed after another document. Paperless Sync lists such shares in its settings so that you can remove them.
- Their own copies, which Paperless Sync writes while the archive account is its target user, stand for the documents with their tags, as do the files of the archive account that are shared with them read-only.
- A user without a line, such as you as the administrator, and every installation without Paperless Sync, sees what they saw before.
- A tag removed in Paperless hides its document from the user with the next search. While Paperless has none of their tags, after a typo or a rename, or the account of the API token may not view tags, such a user finds no document at all, never every document.

The administration settings list the users with tags below the archive account, and **Try a search** and `occ paperless_unified_search:search --explain` name a document without one of their tags *Not among the tags that katja may see* (`not tagged`).

The user reads it too: the section **Paperless** of their personal settings begins with *Your administrator lets you find only the documents that have one of these tags in Paperless: Katja, Household.*, and shows for such a user even when you let users choose neither of its settings, so that a search that comes back empty for another document doesn't look broken.

<picture>
  <source media="(prefers-color-scheme: dark)" srcset="docs/images/diagrams/what-a-user-with-tags-sees.dark.svg">
  <img src="docs/images/diagrams/what-a-user-with-tags-sees.svg" alt="What a user with tags sees: Paperless Sync lets katja see only the documents with the tag Katja. katja searches for invoice, and the search asks Paperless only for the documents with that tag. It checks the tags of each document that comes back: a document without the tag Katja stays hidden, not among her tags, even when a share of the archive shows katja its file. A document with the tag shows when katja can open its file, her own copy that Paperless Sync writes or a file of the archive account shared with her read-only, and otherwise stays hidden without a file. A user without a line, such as the administrator, sees every document as before.">
</picture>

<!-- --8<-- [end:user-tags] -->

</details>

## Configuration

The [quick start](#quick-start) connects the app. These are all of its settings, with what each of them does.

<details>
<summary><b>Every setting, step by step</b></summary>

<!-- --8<-- [start:configuration] -->

The settings can create the Paperless account of steps 1 and 2 themselves: below the token, open **No token yet? Create the search account in Paperless**, enter the API token of a superuser of Paperless, which serves this alone and is never stored, and select **Create the search account and save** in place of step 10. [With one click](https://dennis-otto.github.io/paperless-unified-search/configure.html#with-one-click) says what it changes in Paperless.

1. Create a dedicated Paperless account, neither **Superuser** nor **Admin**, that may only view: give it **View** for **Document**, **Correspondent**, **DocumentType**, **Tag**, **Note** and **UISettings**, and for **User** as well when Paperless Sync gives each user the documents that they own. [What each permission gives the search](https://dennis-otto.github.io/paperless-unified-search/configure.html#what-each-permission-gives-the-search) explains each. Let it also view the documents, correspondents, types and tags that another user owns, such as an administrator who adds them; [A Paperless account for the search](https://dennis-otto.github.io/paperless-unified-search/configure.html#a-paperless-account-for-the-search) shows each step in Paperless, with a workflow that does it for every new document.

    <picture>
      <source media="(prefers-color-scheme: dark)" srcset="https://github.com/Dennis-Otto/paperless-unified-search/raw/main/screenshots/14-paperless-account-dark.png">
      <img alt="The dialog Edit user account of Paperless-ngx for the user nextcloud: active, neither Admin nor Superuser, in no group, and in the table of permissions only View for Document, Correspondent, DocumentType, Tag, Note and UISettings" src="https://github.com/Dennis-Otto/paperless-unified-search/raw/main/screenshots/14-paperless-account.png" width="360">
    </picture>

2. Create an API token for that account, in **My Profile** of Paperless, signed in as the account.
3. In Nextcloud, open **Administration settings → Paperless Unified Search**.
4. Enter the Paperless base URL and API token.
5. When Nextcloud reaches Paperless at an address of your local network or by the name of its Docker service, such as `http://192.168.1.20:8000` or `http://paperless:8000`, select **Paperless runs in my local network** ([below](#paperless-in-your-local-network)).
6. Under **Archive account**, enter the Nextcloud account that owns the synchronized files, or leave it blank to use the account that Paperless Sync writes the archive with. The settings store the ID as Nextcloud spells it, whatever its case, and warn when the account doesn't exist, and when Paperless Sync also gives each user copies of the documents that they may view, which the search doesn't show.
7. Optionally enable **Always include Paperless in global search** to treat the configured Paperless server as trusted.
8. Leave **Let users include Paperless in all their searches** on to let each user include Paperless in every search of their own, and list the documents of a search on their dashboard, in their personal settings, or turn it off.
9. Choose with **Let users ask for notifications about new documents** whether each user can save searches for notifications about new documents in their personal settings. Until you choose, it is on only where Nextcloud has a memory cache.
10. Select **Test connection and save**. Nextcloud asks for your password when you haven't confirmed it in the last 30 minutes, as for its own settings of this kind; so does **Disconnect**.

**The stored token.** Leave the token blank to keep the stored one. It goes only to the Paperless server it was saved for: when the URL names another scheme, host or port, the settings ask for the token again; another path on the same server keeps it. When Nextcloud can no longer decrypt the stored token, as after a move or a restore with another `secret` in `config.php`, the settings ask for it again too, and until then the search shows no Paperless documents.

**What its account may do.** The test of the connection also asks Paperless what the account of the token may do. A warning never stops the save; the settings, `occ paperless_unified_search:check` and the overview of the administration settings show it until the next test:

- when the account is a superuser or an admin of Paperless, or may add, change or delete documents, since whoever gets hold of such a token may do the same;
- when it may not view correspondents, document types, tags or notes, or those of the newest documents that another user owns, which the results then lack.

Paperless says this only to an account that may view its UI settings; for any other, the settings warn about nothing. [Troubleshooting](https://dennis-otto.github.io/paperless-unified-search/troubleshooting.html#warnings-about-the-api-token) says what to do about each warning.

**Who finds what.** The settings hold for every user, and the shares of the archive account decide who finds which document: share the archive read-only with the users who may see its documents. Below the archive account, the settings say with whom it shares its files, such as *Shared read-only: 1 user, 2 groups.*, and warn about each share that allows changes: its recipients don't find the documents in it until it is read-only. Without an archive account, the search shows no Paperless documents.

**When documents are missing,** the end of the settings helps, also where the hoster keeps the log of Nextcloud from administrators:

- **Search problems** counts the failed searches and lists the latest 20 problems, each with its time, its step, its error and what to do. The users see no error: a search that fails shows them no Paperless documents. [Troubleshooting](https://dennis-otto.github.io/paperless-unified-search/troubleshooting.html#search-problems) explains each line.
- **Try a search** says why a user doesn't see a document. Enter a term and the user ID, and it lists the first 20 documents that Paperless ranks for the term, with their titles and tags alone, and for each whether it shows to that user, or why not, such as *Not shared with jamie*. To ask about one document alone, enter the marker of its file instead of a term, such as `[P412]`. [`occ paperless_unified_search:search --explain`](https://dennis-otto.github.io/paperless-unified-search/reference.html#explain-a-hidden-document) answers the same on the command line.

After a request that gets no answer at all, the searches of the next 30 seconds show no Paperless documents without asking Paperless, so that one that is down doesn't slow down all of Nextcloud. A test of the connection that Paperless answers ends that at once.

**When Paperless is asked.** By default, Nextcloud's search in the browser asks Paperless only after the user enables **Search connected services**, and the smart picker only after the user picks **Paperless documents** in it. With **Always include Paperless in global search**, every search term of every user goes to Paperless, and the switch no longer controls it; reload Nextcloud after a change. While **Let users include Paperless in all their searches** is on, each user can choose the same for their own searches ([Usage](https://dennis-otto.github.io/paperless-unified-search/usage.html#always-search-your-paperless-documents)).

<!-- --8<-- [end:configuration] -->

</details>

### Paperless in your local network

Nextcloud refuses to connect to local addresses, where most Paperless servers run. The switch **Paperless runs in my local network** allows this one Paperless and nothing else.

<details>
<summary><b>What the switch allows, and what Paperless itself has to allow</b></summary>

<!-- --8<-- [start:local-network] -->

Nextcloud refuses to connect to addresses of the local network, such as `192.168.1.20`, `paperless.local` or the name of a Docker service, so that no URL that someone enters can reach the services behind its firewall. Select **Paperless runs in my local network**, and Nextcloud allows the address for the requests of this app to the Paperless URL of the settings, and for nothing else: every other app keeps the protection. Without the switch, **Test connection and save** fails with a message that names it.

With the switch, Nextcloud follows no redirect. So enter the address at which Paperless itself answers, such as `https://paperless.example.com` rather than `http://paperless.example.com` when a proxy redirects `http` to `https`.

Paperless itself may refuse the name under which Nextcloud reaches it: since Paperless-ngx 3.5, a Paperless that sets `PAPERLESS_URL` answers only the host name of that URL and `localhost`, and **Test connection and save** fails with *Paperless does not accept the host name of its URL*. Add the name to `PAPERLESS_ALLOWED_HOSTS` of Paperless and restart it, as [its row](https://dennis-otto.github.io/paperless-unified-search/troubleshooting.html#when-the-test-of-the-connection-fails) says.

Don't set `allow_local_remote_servers` in `config.php` for Paperless: it lifts the protection for every app and every URL that users can enter, such as link previews, webhooks and the servers of federated shares.

If you set `allow_local_remote_servers` in `config.php` for Paperless before, first select **Paperless runs in my local network** and save, and only then remove it from `config.php`. Otherwise the search shows no Paperless documents until the switch is saved.

<picture>
  <source media="(prefers-color-scheme: dark)" srcset="docs/images/diagrams/which-requests-reach-an-address-of-the-local-network.dark.svg">
  <img src="docs/images/diagrams/which-requests-reach-an-address-of-the-local-network.svg" alt="Which requests reach an address of the local network: A request of this app to the Paperless URL of the settings reaches an address of the local network when Paperless runs in my local network is selected, and then follows no redirect. Without the switch, Nextcloud refuses the address before any request leaves it, and saving says to select the switch. Requests of other apps keep Nextcloud's protection, unless allow_local_remote_servers in config.php lifts it for all of them.">
</picture>

The URL may name a Docker service with an underscore, such as `http://paperless_ngx:8000`, an IPv6 address in brackets, such as `http://[fd00::5]:8000`, or an internationalized name, which the settings store in the ASCII form that DNS knows, such as `https://xn--bcher-kva.example` for `https://bücher.example`.

<!-- --8<-- [end:local-network] -->

</details>

### When the test of the connection fails

The message says what failed and what to correct. [Troubleshooting](https://dennis-otto.github.io/paperless-unified-search/troubleshooting.html#when-the-test-of-the-connection-fails) has the same list, and what to do about certificates and proxies.

<details>
<summary><b>Every message, and what to do</b></summary>

<!-- --8<-- [start:connection-test] -->

**Test connection and save** saves the connection only once Paperless answers with a list of documents. When it doesn't, the message says what failed and what to correct, in the language of your account, and the log of Nextcloud gets a warning with the error itself, such as `cURL error 6: Could not resolve host`, without the token and without the query of the URL.

While a connection is stored, the archive account and the three switches below it are saved all the same, and the URL, the API token and **Paperless runs in my local network** stay as they were. So you can turn off **Always include Paperless in global search** or the notifications exactly while Paperless is down, slow or being moved, and the message, in the colour of a warning, says so.

<picture>
  <source media="(prefers-color-scheme: dark)" srcset="docs/images/diagrams/what-the-test-of-the-connection-checks.dark.svg">
  <img src="docs/images/diagrams/what-the-test-of-the-connection-checks.svg" alt="What the test of the connection checks: Test connection and save asks Paperless for one document. First Nextcloud has to reach Paperless at the URL: find its host, be allowed to connect to its address, connect within 3 seconds, trust its certificate and get an answer within 10 seconds; otherwise the message names which of these failed. Then Paperless has to answer with a status of 2xx; a refused token, a refused host name, a wrong path, a redirect or an error of the server each have their own message. Last, the answer has to be a list of documents of Paperless-ngx. Only then are the settings saved. After that, Paperless says what the account of the token may do, when it may view its UI settings, and the settings warn below the token about a superuser, an admin, an account that may change documents or one that may not view what the results show: correspondents, document types, tags and notes, and those of the newest documents that another user owns.">
</picture>

| The message says | What failed | What to do |
| --- | --- | --- |
| Paperless rejected the API token (HTTP 401 or 403) | Paperless doesn't know the token, or its account may not view documents. Or the URL redirects to another scheme, host or port, and Nextcloud leaves the token out | Copy the token again from the profile of the Paperless account, and let the account view documents. Or enter the address that the URL forwards to |
| This URL answers, but not with the API of Paperless (HTTP 404) | The path of the URL, or a proxy in front of Paperless | Enter the address that opens Paperless in the browser, with the path when Paperless runs under one, such as `https://example.com/paperless` |
| This URL forwards to another address | The URL redirects, and with **Paperless runs in my local network** Nextcloud follows no redirect | Enter the address that it forwards to, such as the one with `https` |
| Paperless is older than 2.16 | Paperless answered HTTP 406: it doesn't speak version 9 of its API, which the app asks for | Update Paperless-ngx to 2.16 or newer |
| Paperless no longer speaks version 10 of its API | This Paperless is newer than the app, or it was downgraded or restored from an older backup (HTTP 406) | Update Paperless Unified Search; after a downgrade or a restore, **Test connection and save** fixes it |
| Paperless answered with an error | Paperless itself failed, with a status of 5xx, or Paperless or a proxy in front of it answered another status that no row here names, such as HTTP 400 | Look into the log of Paperless and of the proxy, or try again later |
| Paperless does not accept the host name of its URL (HTTP 400) | Since Paperless-ngx 3.5, Paperless answers only the host of `PAPERLESS_URL` and `localhost` once `PAPERLESS_URL` is set. Its log names the host that it refused: `Invalid HTTP_HOST header` | Add the host name of the Paperless URL, such as `paperless`, to `PAPERLESS_ALLOWED_HOSTS` of Paperless and restart it. Or enter the URL with the host name of `PAPERLESS_URL` |
| This URL answers, but not like Paperless-ngx | Another service, or the login page of a proxy | Check the address and its path |
| Nextcloud does not connect to addresses of the local network | Paperless runs at an address of the local network | Select **Paperless runs in my local network**, as [Paperless in your local network](#paperless-in-your-local-network) describes |
| Nextcloud does not trust the certificate of Paperless | A certificate of your own authority, a self-signed one, or one for another name | Import the certificate of the authority with `occ security:certificates:import`, or use the name that the certificate is for |
| Nextcloud could not set up an encrypted connection | Mostly `https` at a port that speaks plain HTTP | Enter the URL with `http`, or the port of HTTPS |
| Nextcloud could not find the host of this URL | The name doesn't resolve, as a Docker service outside the network of Nextcloud doesn't | Check its spelling, and put Nextcloud and Paperless into one Docker network |
| Paperless did not answer in time | No connection within 3 seconds or no answer within 10 | Check that Paperless runs and isn't busy, and that no firewall drops the requests |
| Nextcloud could not reach Paperless at this URL | The connection was refused, as at a wrong port | Check the address and the port, and that Paperless runs |
| The settings could not be saved | Something after the test, such as the database | Look into the log of Nextcloud |

The answer of the settings route carries a `code` beside the message, such as `unauthorized`, `not_found` or `unknown_host`, for scripts that save the settings.

When Nextcloud itself can't take the request, the page says so in one sentence instead of showing the page of the error:

| The message says | What happened | What to do |
| --- | --- | --- |
| Nextcloud is in maintenance mode | Nextcloud is being upgraded or maintained, and answers every request with HTTP 503 and a header that says so | Try again in a few minutes |
| Your session has expired | The session of your login ended, or its request token is no longer valid (HTTP 401 or 412) | Reload the page and try again |
| Nextcloud could not be reached | The browser lost its connection to Nextcloud | Check your connection and try again |
| The request failed (HTTP 502) | A proxy in front of Nextcloud answered with an error of its own, such as 502, 503 or 504, or Nextcloud has a problem with its set-up, such as an unwritable data folder | Check that Nextcloud runs, its log and the log of the proxy, and reload the page |
| Confirm your password to change the settings | The dialog that asks for your Nextcloud password was closed, or didn't confirm the password | Select **Test connection and save** or **Disconnect** again, and confirm with your Nextcloud password |
| Nextcloud gave an unexpected answer | Something in front of Nextcloud, such as the login page of a proxy, answered instead of the app | Reload the page and try again |

<!-- --8<-- [end:connection-test] -->

</details>

<!-- --8<-- [start:languages] -->

### Languages

The app speaks English, German, French, Spanish, Dutch, Simplified Chinese and Traditional Chinese as written in Taiwan, each account in its language: the search and its results, the widget on the dashboard, the personal and the administration settings with their messages, the warnings of the overview, and its listing in the App Store. German says *du* to accounts set to *Deutsch (Persönlich: Du)* and *Sie* to accounts set to *Deutsch (Förmlich: Sie)*; French says *vous*, Spanish *tú*, Dutch *je* and Chinese the polite *您*, as Nextcloud does in these languages. In every other language, the app speaks English, also in Traditional Chinese as written in Hong Kong, *正體中文（香港）*, which has no catalog of its own yet.

The French, Spanish, Dutch and Chinese texts were drafted with the help of an AI, with the words of Nextcloud's own translations, and wait for native speakers to read them. [Translate](https://dennis-otto.github.io/paperless-unified-search/translate.html) shows how to correct a text or add a language.

<!-- --8<-- [end:languages] -->
<!-- --8<-- [start:usage] -->

## Usage

Open Nextcloud's global search, type a term, switch on **Search connected services** and look under **Paperless documents**. Nextcloud turns the switch off again whenever a page loads, so that no term goes to another server without your choice. To skip it, select **Always search my Paperless documents** in your personal settings, as [below](#always-search-your-paperless-documents); an administrator can include Paperless in the search of every user instead, with **Always include Paperless in global search**.

A document without a synchronized file of the archive account stays out on purpose, such as one that is still in the inbox of Paperless and that the synchronization leaves out.

### Always search your Paperless documents

Under **Personal settings → Paperless**, select **Always search my Paperless documents**, and every search of yours asks Paperless without the switch, from the next page that you open. Your search terms then go to the Paperless server of your Nextcloud with every search, also when you look for a file or a contact; the searches of everybody else stay as they are. Clear the checkbox, and the switch decides again.

The section shows once Paperless is connected with an archive account. Administrators can turn off **Let users include Paperless in all their searches** in the administration settings: the checkbox then disappears, and the search ignores what users chose until it is on again. While **Always include Paperless in global search** is on, every search includes Paperless anyway, and the section shows the checkbox ticked and greyed out.

<picture>
  <source media="(prefers-color-scheme: dark)" srcset="docs/images/diagrams/when-a-search-asks-paperless.dark.svg">
  <img src="docs/images/diagrams/when-a-search-asks-paperless.svg" alt="When a search asks Paperless: As a page of Nextcloud loads, its search asks the app whether Paperless is a connected service for the user who signed in. While an administrator includes Paperless in every search of every user, it is not, and every search asks Paperless. Otherwise, while the administrators let users choose, a user who selected Always search my Paperless documents in the personal settings has every search of their own ask Paperless. Everybody else finds Paperless documents only with the switch Search connected services, which Nextcloud turns off again on every page that loads.">
</picture>

### Narrow the results by date

Pick a span in the date filter of Nextcloud's search, such as **Last 30 days**, **This year** or a custom range, and the Paperless results show only documents whose date in Paperless lies within it, the date that Paperless shows for the document, not the day it was added or synchronized. The span counts in whole days in your timezone: *Last 30 days* picked in Berlin on September 30 finds the documents dated September 1 to September 30. Paperless filters the documents itself, so a narrow span still finds the matching documents further down the ranking, and the results stay in Nextcloud's filtered list instead of *Partial matches*.

<!-- --8<-- [end:usage] -->
<!-- --8<-- [start:what-a-result-shows] -->

### What a result shows

Each result shows the preview of its file, as the results of *Files* do, or else the icon of the type of the file. Below its title, a line names the date of the document in your language, such as *Aug 12, 2026* in English and *12.08.2026* in German, its correspondent, its type and up to two of its tags, such as *Bill · unpaid · tax 2026*, and then the words around the term that Paperless found. Two invoices of the same correspondent thus tell at a glance which one is *paid*. When only a note of the document matched, as for `notes:transfer`, the line shows *Note:* and the words of the note, which Paperless-ngx 3.6.2 and newer send only when the account of the token may view notes.

<picture>
  <source media="(prefers-color-scheme: dark)" srcset="docs/images/diagrams/what-a-result-shows.dark.svg">
  <img src="docs/images/diagrams/what-a-result-shows.svg" alt="What a result shows: The search of Paperless-ngx sends the title of document 412, its date 2026-08-12, the IDs of its correspondent and its type, 3 and 1, of its tags, 1, 2 and 3, and the words around the term. Paperless names correspondent 3 Northstar Energy, type 1 Bill and tags 2 and 3 unpaid and tax 2026; tag 1 is the inbox, which no result shows. It takes one request per kind for all documents of the page, which the app keeps for ten minutes, and a result shows up to two tags, then how many more there are, such as +2. The file of the document in Nextcloud gives the preview, when Nextcloud draws previews of its type, or else the icon of the type, as the search of files shows them. The result shows that picture, the title Electricity invoice - August 2026, and below it Aug 12, 2026 · Northstar Energy · Bill · unpaid · tax 2026 — Invoice E-2026-0812. Total due 84.30 EUR by September 2, with the date in the language of the user, such as 12.08.2026 in German.">
</picture>

<!-- --8<-- [end:what-a-result-shows] -->

<details>
<summary><b>Previews, names, tags and text in detail</b></summary>

<!-- --8<-- [start:result-details] -->

- **Preview.** Nextcloud draws previews of images and office documents, but of PDF files only once an administrator turns them on, as its [documentation of previews](https://docs.nextcloud.com/server/latest/admin_manual/configuration_files/previews_configuration.html) describes. Until then a result shows the icon of PDF files, as the results of *Files* do.
- **Correspondent, type and tags.** Paperless sends them as numbers. The app asks for their names, with one request for each kind, and keeps them for ten minutes, so a name changed in Paperless shows within ten minutes. When the account of the API token may not view them, or those that another user owns, the results show without them, the search works as before, and the settings warn. Once the account may view them, save the settings again, and the names show at once.
- **Up to two tags.** A result shows the first two tags of its document in the order that Paperless sends them, then how many more it has, such as *unpaid · tax 2026 · +2* for a document with four. It never shows the tag of the inbox, which Paperless gives every new document until someone has looked at it, and which says nothing about the document.
- **Text.** The words around the term come as Paperless marks them up, and the result shows them as plain text. Text of a document in angle brackets, such as `<GmbH>`, shows with a space after `<`, as `< GmbH>`, so that no part of a result can ever act as HTML.

<!-- --8<-- [end:result-details] -->

</details>

<!-- --8<-- [start:smart-picker] -->

### In Talk, Text, Deck and Mail

Nextcloud's smart picker finds Paperless documents too, wherever you write: type `/` in Text or Collectives, or open the smart picker in a conversation of Talk, a card of Deck or a message of Mail. Choose **Paperless documents**, search, and pick a result: the picker inserts the link to its file. Everyone who can open that file sees its preview; anyone else sees only the link.

Nextcloud 35.0.3 and 35.0.4 show the preview of a PDF in Text without its height, as an empty line with the menu **⋮**. That is a fault of Nextcloud's own preview: **Open in new tab** in that menu opens the file, and **Text only** shows the link in place of the line.

The picker searches through the same provider as Nextcloud's search, so it lists the same documents. It asks Paperless once you have chosen **Paperless documents** and typed a term, without the switch **Search connected services**: choosing it is the same consent.

<!-- --8<-- [end:smart-picker] -->
<!-- --8<-- [start:dashboard] -->

### On the dashboard

Add **New in Paperless** to your dashboard with **Customize** at the end of the dashboard. The widget lists the newest documents that Paperless added and that you can open, newest first, without a search. Each shows the preview of its file and, below its title, the day that Paperless added it in your language, its correspondent, its type and up to two of its tags, such as *Sep 3, 2026 · Example Motors · Receipt · warranty*. Selecting one opens its file in Files.

<!-- --8<-- [end:dashboard] -->

<details>
<summary><b>Which documents it shows, and how new they are</b></summary>

<!-- --8<-- [start:dashboard-details] -->

<picture>
  <source media="(prefers-color-scheme: dark)" srcset="docs/images/diagrams/the-newest-documents-on-the-dashboard.dark.svg">
  <img src="docs/images/diagrams/the-newest-documents-on-the-dashboard.svg" alt="The newest documents on the dashboard: The dashboard of jamie asks the widget New in Paperless for its items. The app takes a page of the 25 documents that Paperless-ngx added last from Nextcloud's distributed cache, or else asks Paperless for it, newest first, and keeps it for a minute for every user, since every request carries the token of the settings. Of these, jamie sees the documents whose file jamie can open, found by their markers in one search of the file cache. While fewer than seven are found and Paperless has older documents, the app takes the next page the same way, up to four pages, the 100 newest documents, and then, where Paperless Sync gives each owner an archive, the 25 newest documents of jamie's own user of Paperless. jamie sees at most seven, with the names of their correspondents, types and tags. Each item shows the preview of its file, its title, and the day that Paperless added it, its correspondent, its type and up to two of its tags, such as Sep 3, 2026 · Example Motors · Receipt · warranty, and opens the file in Files.">
</picture>

- **How many.** Once the list is full, Nextcloud's dashboard shows six documents and **Files shared with you** below them, which opens all the files that others share with you. With fewer documents it shows them all and no link, and the archive account, which owns the files, gets no such link at all. Other clients of the dashboard's API, such as the widgets of the Android app on the home screen of a phone, get up to seven documents and the link.
- **Who sees what.** The same rule as in the search: a document shows to whoever can open its file of the archive account. The widget looks at the 25 documents that Paperless added last, and while fewer of them than it shows have a file that you can open, at the next 25, up to the 100 newest. Where Paperless Sync gives each owner an archive, it then looks at the 25 newest documents that your own user of Paperless owns as well, so that an import of many documents by someone else doesn't empty your widget. When you can open none of them, it says so: then your newest documents are older than the 100 newest of everyone, and the search finds them.
- **How new.** The newest documents are the same for every user, since every request to Paperless carries the token of the settings, so the app asks Paperless for them at most once a minute, for all users together, and keeps them in Nextcloud's distributed cache meanwhile. That needs a memory cache, as Nextcloud recommends: without one, every dashboard that shows the widget asks Paperless, and waits for it during an outage. A document that Paperless adds shows within a minute, and a file shared with you at once, when you open the dashboard; one that stays open asks again every five minutes.
- **When Paperless doesn't answer** within five seconds, the widget says *Paperless can't be reached right now.*, and the app asks again a minute later. Such a failure goes into the log of Nextcloud, not into the history of the problems of the search.
- **When the files don't answer,** as on an external storage that is gone, the widget says *Nextcloud could not read the files of the newest Paperless documents.*, and the log names the kind of the error.
- **Only where the search works.** The dashboard offers the widget once the settings name a Paperless and an archive account that exists.

<!-- --8<-- [end:dashboard-details] -->

</details>

<!-- --8<-- [start:dashboard-search] -->

### Your own search on the dashboard

Keep a list in view, such as your unpaid bills: under **Personal settings → Paperless**, enter a search in the [syntax of Paperless](#search-like-in-paperless), such as `tag:unpaid`, and a title for the list, such as *Unpaid bills*, and save them. Then add the list to your dashboard with **Customize**, where it has the name **My Paperless search** until you give it one.

- **What it lists.** The documents that the search finds and that you can open, by the same rule as in the search, those with the latest date first. A tag that goes in Paperless takes the document off the list, which looks again every five minutes while the dashboard stays open.
- **What goes to Paperless.** Your dashboard sends the search to the Paperless server of your Nextcloud whenever it shows the list, without the switch **Search connected services**, and at most once a minute for all users with the same search, given a memory cache.
- **When it is empty,** it says why: the search finds no document that you can open, Paperless can't be reached or can't read the search, or the files in Nextcloud don't answer.
- **Only where administrators allow it,** with **Let users include Paperless in all their searches**, which is on by default.

<!-- --8<-- [end:dashboard-search] -->
<!-- --8<-- [start:notifications] -->

### Notifications about new documents

Under **Personal settings → Paperless**, **Notify me about new documents** asks Nextcloud to tell you when Paperless adds a document: **Every new document that I can open**, or only those that your saved searches find, up to 10, one per line, in the [syntax of Paperless](#search-like-in-paperless), such as `correspondent:"tax office"` or `tag:unpaid`. Paperless itself notifies only through workflows that its administrator sets up, which know nothing of the users and the permissions of Nextcloud, and the file notifications of Nextcloud don't fire for new files in a folder that is shared with you.

<!-- --8<-- [end:notifications] -->

<details>
<summary><b>When a notification comes, and when none does</b></summary>

<!-- --8<-- [start:notification-details] -->

<picture>
  <source media="(prefers-color-scheme: dark)" srcset="docs/images/diagrams/notifications-about-new-documents.dark.svg">
  <img src="docs/images/diagrams/notifications-about-new-documents.svg" alt="Notifications about new documents: Every five minutes, a background job asks Paperless-ngx once for the documents that it added since the last run, and they wait for their files. While no file has arrived, Paperless gets no further request. Once a file is in the archive account, the job asks Paperless once per distinct saved search which of those documents it finds. Each user who asked for a document and can open its file gets one notification, with a link to each file that it names.">
</picture>

- **A search that Paperless can't read isn't saved.** **Save** sends each new search to Paperless once, with a page of one document, and refuses one that Paperless can't read in its advanced syntax, such as the range of dates that isn't complete in `created:[2026 to`, with the number of its line, which it selects for you to correct: otherwise the search would wait for documents that it never finds, or find others than you meant in the simple mode of Paperless 3, which reads only its words. When Paperless doesn't answer, or answers a search with an error, your searches are saved all the same, and the page says that they could not be checked. A search for the documents similar to one, such as `like:412`, is saved without asking whether Paperless has that document, which you might not be allowed to open; it brings you no notification while you can't.
- **Who hears what.** The same rule as in the search: you hear about a document only when you can open its file of the archive account. Someone who saved the same search and can't open the file hears nothing, and neither does the owner of a disabled account.
- **One notification at a time.** A run of the job sends you one notification, whatever the number of its documents: with one document, its title and the first of your saved searches that found it, such as *Found by your saved search: tag:unpaid*, so that you can tell why it came and which search to correct when one finds too much; with more, how many they are and the titles of the newest three. A document that only **Every new document that I can open** brought names no search. Each title opens the file, on the web and in the apps for phones.
- **When.** A background job runs every five minutes, as Nextcloud's cron starts it. A document counts once its file has reached the archive account, so the notification comes with your synchronization, which may take hours. A document whose file doesn't arrive within two days never counts, such as one that the rules of Paperless Sync leave out. When Paperless Sync lets someone who asked for notifications see only the documents with some tags, a document with one of those tags also waits for their copy of it, for an hour at most.
- **What counts as new.** The documents that Paperless takes in from the moment that anybody first asks: a first run only learns how far the IDs go, so nobody hears about the archive of years. Each saved search looks at a document once, as its file arrives, so a tag that someone gives it later brings no notification. Of more than 100 documents between two runs, such as a large import, only the newest count.
- **When Paperless doesn't answer,** the job waits ten minutes, then 20, 40 and at most an hour before it asks again, and the documents keep waiting meanwhile, within their two days. Such a failure goes into the log of Nextcloud, not into the history of the problems of the search.
- **When one saved search fails,** because Paperless refuses it or takes too long for it, such as for a wildcard, it finds nothing in that run. Everybody else still gets their notifications, and the log names the users whose search it is, without its words, so that an administrator can tell them.
- **When Paperless stops answering in the middle of a run,** the run stops asking after three saved searches in a row without an answer, or a minute after the first one, and waits as above. So a Paperless that hangs gets a few requests, not one for each saved search of every user.
- **Only where administrators allow it.** The personal settings offer it while **Let users ask for notifications about new documents** is on. Notifications need the app Notifications of Nextcloud, which comes with it.

<!-- --8<-- [end:notification-details] -->

</details>

<!-- --8<-- [start:search-syntax] -->

## Search like in Paperless

Nextcloud hands the words of a search to Paperless-ngx as they are typed, so its [search syntax](https://docs.paperless-ngx.com/usage/#document-searches) works in Nextcloud too. Without it, Paperless finds the documents that contain every word, in the text, the title, the correspondent, the type or the tags:

| Search for | Finds |
| --- | --- |
| `invoice 2025` | Documents with both words, in any order |
| `"home insurance"` | The exact phrase |
| `insur*` | Words that begin with `insur` |
| `invoice NOT draft` | Invoices without the word *draft*; the operators are written in capitals |
| `correspondent:acme` | Documents of the correspondent ACME |
| `type:invoice tag:unpaid` | Unpaid invoices, by their type and their tag |
| `created:[2024 to 2025]` | Documents created from 2024 to 2025 |
| `added:yesterday` | Documents that Paperless received yesterday |
| `title:invoice` | Documents with the word in their title; `content:` looks in their text alone |
| `asn:1234` | The document with this archive serial number |
| `notes:callback` | Documents with the word in a note |
| `path:binders` | Documents with this storage path, by its name |
| `custom_fields:gold` | Documents with the word in the value of a custom field |
| `original_filename:scan-0412.pdf` | The document of this file, as Paperless received it, by its whole name |
| `[P412]` | The document with this marker in its file name, alone |
| `like:[P412]` | Documents similar to the one with the marker `[P412]` in its file name |

Paperless-ngx 2 also knows `owner:jamie`, the account that owns a document; Paperless-ngx 3 has no such field. [The contract tests](https://github.com/Dennis-Otto/paperless-unified-search/blob/main/tests/e2e/README.md#against-a-real-paperless-ngx) check every row of this table against both.

A field or a quote that is still being typed, such as `tag:` alone, can find nothing; the results come once the search is complete. Paperless 3 refuses a query that it can't parse yet, such as `created:[2026 to`, and the search then finds the documents of its words until the query is complete.

### Find similar documents

`like:` finds the other letters of a case from one of them, as **More like this** does in the web interface of Paperless: the documents most similar to the one whose ID follows, alone or in the marker of its file, such as `like:412`, `like:P412` or `like:[P412]`. It works wherever the search does, with the date filter and every page of the results.

- **From Files:** **Find similar documents in Paperless**, in the menu of a file whose name carries the marker of a document, finds the same without typing. A dialog shows the documents, ten at a time with **Show more**, also while **Search connected services** is off, and a click opens the file. While the search in Paperless fails, the dialog says so and offers another try.
- **Only from a document that you may see:** you need a file of that document that you can open, and one of your tags when Paperless Sync lets you see only the documents with some tags. Documents similar to one tell something about it, so from any other document the search finds nothing, as from an ID that Paperless doesn't have.
- **The term stands alone:** with a further word or anything else after the colon, such as `like:abc` or `like:[P012]`, it is a search like any other.
- **No excerpt:** Paperless 3 sends none for a similar document, so its result names its file instead.

<!-- --8<-- [end:search-syntax] -->
<!-- --8<-- [start:scripts] -->

## Use it from scripts and AI assistants

The search is also an API: Nextcloud's OCS search API answers with the same results that its search shows, for the user who asks and the files that user can open. A script, an automation or an AI assistant that can send HTTP requests uses it with an [app password](https://docs.nextcloud.com/server/latest/user_manual/en/session_management.html#managing-devices) of a user:

Give an assistant the app password of a user who sees only what it may read, and revoke the app password in the personal security settings once the assistant no longer needs it.

<!-- --8<-- [end:scripts] -->

<details>
<summary><b>An example with curl, the answer and its parameters</b></summary>

<!-- --8<-- [start:scripts-details] -->

```sh
curl -u jamie -H 'OCS-APIRequest: true' \
  'https://cloud.example.com/ocs/v2.php/search/providers/paperless_unified_search_documents/search?term=invoice&format=json'
```

curl asks for the app password, which keeps it out of the history of the shell; a script hands it over in a file with `--netrc-file`. The answer, shortened:

```json
{
  "ocs": {
    "meta": { "status": "ok", "statuscode": 200, "message": "OK" },
    "data": {
      "name": "Paperless documents",
      "isPaginated": false,
      "entries": [
        {
          "thumbnailUrl": "https://cloud.example.com/core/preview?x=64&y=64&fileId=1234&mimeFallback=1",
          "title": "Home insurance renewal",
          "subline": "Mar 2, 2026 · Harbor Mutual · Insurance · paid — … the premium is due with this invoice …",
          "resourceUrl": "https://cloud.example.com/f/1234",
          "icon": "",
          "rounded": false,
          "attributes": { "fileId": "1234", "path": "/Archive/2026/Home insurance renewal [P412].pdf" }
        }
      ],
      "cursor": null
    }
  }
}
```

Each entry has:

- **`title`**, and in **`subline`** the date in the language of the user, the correspondent, the type, up to two of the tags and a line of the text that matches;
- **`thumbnailUrl`**, an absolute URL: the preview of the file when Nextcloud draws previews of its type, and otherwise the icon of that type. `icon` stays empty, since Nextcloud's smart picker would show it in place of the picture;
- **`resourceUrl`**, the link that opens the file, and in **`attributes`** the ID of the file and its path for that user.

These parameters page and narrow the answer:

| Parameter | What it does |
| --- | --- |
| `limit` | How many results a page holds, 5 by default and up to 50 |
| `cursor` | The next page, while `isPaginated` is `true`: send back the `cursor` of the answer as you got it, for the same user and term |
| `since`, `until` | Only the documents dated within a span, each bound a moment such as `2026-08-01T00:00:00Z`, whose day in the timezone of the user counts |

An answer whose `isPaginated` is `false` is complete, also one with few or no results. So `&since=2026-08-01T00:00:00Z&until=2026-08-31T23:59:59Z` finds the documents of August 2026 for a user in UTC. The switch **Search connected services** belongs to the search in the browser; the API asks Paperless without it.

<!-- --8<-- [end:scripts-details] -->

</details>

<!-- --8<-- [start:automation] -->

## Set up and check it with occ

Five commands of `occ` do without a browser what the settings do, and more: they set the app up for Ansible, Docker and other scripts, test it for monitoring, and say why a user doesn't find a document.

| Command | What it does | Exit code |
| --- | --- | --- |
| `paperless_unified_search:setup` | Tests the connection with the URL and the token, then saves the settings, as **Test connection and save** does | 0 once saved, 1 when Paperless doesn't answer or a setting is wrong, 2 for a wrong call, such as a missing `--url` or an empty token source |
| `paperless_unified_search:test` | Tests the connection with the stored settings, names the version of Paperless and warns about a token that may do too much or too little | 0 when Paperless answers, 1 otherwise |
| `paperless_unified_search:search <user> <term>` | Searches as the user and says for each document whether it shows to them, with `--explain` why not | 0 once Paperless answered, 1 when it didn't or the user doesn't exist, 2 for an empty term or a wrong `--limit` |
| `paperless_unified_search:check` | Tests the connection, the account of the API token and the archive account, counts the documents that have a file, and lists how the archive is shared; with `--json` as one object for a monitoring | 0 when the search can show documents, 1 otherwise |
| `paperless_unified_search:trusted-mounts [<mount>...]` | Lists or sets the Team folders and external storages whose files stand for documents besides those of the archive account, such as `team:3 external:7` | 0, or 2 for a name that is neither `team:<ID>` nor `external:<ID>` |

<!-- --8<-- [end:automation] -->

<details>
<summary><b>The commands in detail, with examples for Ansible and Docker, and the check of the overview</b></summary>

<!-- --8<-- [start:automation-details] -->

### Set up the app

The token never goes on the command line, where the history of the shell and the list of processes would show it to others: `setup` reads it from the standard input with `--token-stdin`, or from an environment variable with `--token-env=NAME`. An option that you leave out keeps its stored value, and without a token the stored one stays, but only for the server it was saved for, as on the settings page.

While a connection is stored, a failed test still saves `--archive-account` and the switches other than `--allow-local`, as on the settings page, so that a script can turn them off while Paperless is down. The command exits with 1 all the same.

| Option | Sets |
| --- | --- |
| `--url=URL` | The address of Paperless, such as `https://paperless.example.com`; required |
| `--token-stdin`, `--token-env=NAME` | The API token, from the first line of the standard input or from the environment variable `NAME` |
| `--archive-account=ID` | The account that owns the synchronized files; empty for the account of Paperless Sync |
| `--allow-local`, `--no-allow-local` | **Paperless runs in my local network** |
| `--always-search`, `--no-always-search` | **Always include Paperless in global search** |
| `--personal-always-search`, `--no-personal-always-search` | **Let users include Paperless in all their searches** |
| `--new-document-alerts`, `--no-new-document-alerts` | **Let users ask for notifications about new documents** |
| `--create-account` | Creates the search account `nextcloud-search` in Paperless with the API token of a superuser, which is not stored, and saves the settings with the token of that account |
| `--view-new-documents`, `--no-view-new-documents` | With `--create-account`: **Let it view each new document**, on unless you turn it off |
| `--view-existing`, `--no-view-existing` | With `--create-account`: **Let it view what Paperless has**, on unless you turn it off |

On a server, as the user of the web server:

```sh
printf '%s\n' "$PAPERLESS_TOKEN" | sudo -u www-data php occ paperless_unified_search:setup \
  --url=https://paperless.example.com --archive-account=paperless --token-stdin
```

With the token of a superuser of Paperless, which creates the search account and goes nowhere else:

```sh
printf '%s\n' "$PAPERLESS_SUPERUSER_TOKEN" | sudo -u www-data php occ paperless_unified_search:setup \
  --url=https://paperless.example.com --archive-account=paperless --create-account --token-stdin
```

With Docker Compose and the image of Nextcloud, from a file that only you can read:

```sh
docker compose exec -T --user www-data nextcloud php occ paperless_unified_search:setup \
  --url=http://paperless:8000 --archive-account=paperless --allow-local --token-stdin \
  < paperless-token.txt
```

With Ansible, from its vault, and without the token in its output:

```yaml
- name: Connect Paperless Unified Search to Paperless-ngx
  ansible.builtin.command:
    argv: [php, occ, paperless_unified_search:setup, --url=https://paperless.example.com,
           --archive-account=paperless, --token-stdin]
    chdir: /var/www/nextcloud
    stdin: "{{ vault_paperless_token }}"
  become: true
  become_user: www-data
  no_log: true
```

### Explain a hidden document

The search leaves out every document that has no file of the archive account that the searching user can open, without a trace: twelve documents that `jamie` may not open look exactly like none. `search` lists the documents that Paperless ranks first, 10 by default and up to 50 with `--limit`, with whether each shows to the user, and `--explain` names the reason of each one that doesn't:

```console
$ occ paperless_unified_search:search jamie invoice --limit=6 --explain
+-----+-----------------------------------+------------+--------------------------------------------------------------------------------+
| ID  | Title                             | Verdict    | File                                                                           |
+-----+-----------------------------------+------------+--------------------------------------------------------------------------------+
| 412 | Electricity invoice - August 2026 | shown      | /Paperless/2026/Electricity invoice - August 2026 [P412].pdf                   |
| 389 | Home insurance renewal            | not shared | /Private/Home insurance renewal [P389].pdf of paperless, not shared with jamie |
| 371 | Internet invoice - July 2026      | shown      | /Paperless/2026/Internet invoice - July 2026 [P371].pdf                        |
| 356 | Water bill 2026                   | no file    |                                                                                |
| 344 | Old invoice                       | not owned  | /Scans/Old invoice [P344].pdf of jamie                                         |
| 330 | Parking receipt                   | writable   | /Inbox/Parking receipt [P330].pdf of paperless, jamie may write it             |
+-----+-----------------------------------+------------+--------------------------------------------------------------------------------+
Paperless found 12 document(s) for "invoice"; 2 of the 6 above show to jamie.
Writable (330): jamie may change the file of the archive account paperless, or add files to its folder, so anyone with that share could have given it the marker of the document. Share it read-only with jamie.
Not shared (389): the archive account paperless has the file, but hasn't shared it with jamie. Share the file, or a folder that holds it, read-only with jamie.
Not owned (344): jamie sees a file with the marker of the document, but only the files of the archive account paperless stand for documents.
No file (356): no file of the archive account paperless has the marker of the document, such as [P356], in its name. The synchronization hasn't written it yet, or names files without it.
```

Three more verdicts come with settings that not everyone uses:

- `not tagged`: Paperless Sync lets the user see only the documents with some tags (see *Tags that a user may see*), and the document has none of them. This question comes first, whatever files the user can open.
- `other owner`: with an archive for each user of Paperless Sync, the user sees a file with the marker of the document, but Paperless names another owner of it.
- `writable mount`: the file lies in a Team folder or an external storage that you [trust](#trust-a-team-folder-or-an-external-storage), but the user may write there.

<picture>
  <source media="(prefers-color-scheme: dark)" srcset="docs/images/diagrams/why-a-document-does-not-show.dark.svg">
  <img src="docs/images/diagrams/why-a-document-does-not-show.svg" alt="Why a document does not show: Paperless finds document 389 when jamie searches, and occ paperless_unified_search:search jamie invoice --explain asks four questions in turn. Does jamie see a file of the archive account with [P389] in its name? Then the document shows, unless jamie may change that file or add files to its folder: then it is writable, since jamie could have named it so, and sharing it read-only with jamie shows it. Otherwise, does the archive account have such a file in its own folders? Then it is not shared with jamie, and sharing the file or its folder read-only with jamie shows it. Otherwise, does jamie see a file with the marker of another account? Then it is not owned, since only files of the archive account stand for documents. Otherwise there is no file, and the synchronization has yet to write one with the marker in its name.">
</picture>

Without `--explain`, `search` decides as the search itself does, with one search of the file cache, and calls every document that doesn't show `hidden`; with it, a search of the file cache follows for each further question, for the documents that are still unexplained. `--json` writes the documents for scripts, each with its `id`, `title`, `verdict`, `path` and `owner`. In a Team folder or an external storage that you trust, as below, a file that the user may write shows as `writable mount` in the table and as `writable_mount` in `--json`: let the user only read the folder there.

When you know the document, ask about it alone, with the marker of its file as the term, whatever its words:

```sh
occ paperless_unified_search:search jamie '[P412]' --explain
```

When the account of the API token sees no such document in Paperless, the command says so and exits with 1: no user can find it then.

A term such as `like:[P412]` finds the documents similar to document 412 only for a user whom document 412 shows to, as in the search. For anyone else, `search` lists no document and says instead whether document 412 shows to them, with `--explain` why not, and `--json` names it in `hiddenSource`; *Try a search* in the settings does the same.

### Check the whole set-up

`check` tests the connection, what the account of the API token may do and the archive account, with a warning when Paperless Sync also gives each user copies of the documents that they may view, which the search doesn't show, and compares the documents that the account of the API token sees in Paperless with the files whose names carry their markers: those of the archive account and, when Paperless Sync gives each user the documents that they own, those of the user of each owner, in that user's folders, as the search counts them:

```console
$ occ paperless_unified_search:check
✓ Paperless 3.3.0 (API 10) answers at https://paperless.example.com.
✓ The account of the API token may change no document, and may view correspondents, document types, tags and notes.
✓ The archive account is paperless, the account of Paperless Sync.
! Coverage: 1,180 of 1,234 Paperless document(s) have a file of the archive account. Without one, among others: 17, 18, 19, 20, 23, 31, 40, 41, 42, 57; --all names each.
! Shared: 2 users, 2 groups.
! /Paperless/Inbox is shared with the user sam with write permission, so the search shows sam none of the documents in it. Share it read-only.
```

Documents without a file are no failure, as long as the search can show others: the synchronization may not have written them yet, or leaves some out on purpose. The line names the first ten by their IDs, and `check --all` each of them; so does the line about files whose document the account of the API token doesn't see in Paperless, as after a document was deleted there. When not one document has a file, as with an archive account that owns none of the synchronized files, `check` exits with 1 and says what to correct. `search --explain` with the marker of such a document, such as `[P412]`, says why it doesn't show.

An account of the token that may change documents, or may not view correspondents, document types or tags, gets a line with `!` and what to change, and so does one of which Paperless doesn't say what it may do, without the permission to view its UI settings; a question for it that gets no answer in time only says to run the check again. None of them fails the check.

Last, `check` lists with whom the archive account shares its files: the users, groups and teams, each once, other recipients such as conversations of Talk, and the public links. Each share that allows changes gets a warning with its path and its recipient, since whoever may write into the archive could give a file the marker of any document, and the search shows them none of the documents in it. `check` exits with 0 all the same, as the search still shows documents to the others.

For a monitoring, `check --json` writes one object instead of the lines, with the same exit code:

```console
$ occ paperless_unified_search:check --json
{
    "showsDocuments": true,
    "paperless": {
        "url": "https://paperless.example.com",
        "answers": true,
        "version": "3.3.0",
        "apiVersion": "10",
        "failure": null
    },
    "archiveAccount": "paperless",
    "documents": {
        "count": 1234,
        "withFile": 1232,
        "withoutFile": [
            1198,
            1233
        ],
        "withoutDocument": []
    },
    "searchesFailSince": null,
    "messages": [
        {
            "level": "ok",
            "text": "Paperless 3.3.0 (API 10) answers at https://paperless.example.com."
        }
    ]
}
```

- **`showsDocuments`** is what the exit code says: whether the search can show a document.
- **`paperless`** holds the answer to the test of the connection, or in `failure` the [code of its failure](https://dennis-otto.github.io/paperless-unified-search/reference.html#the-routes-of-the-settings), such as `timeout` or `unauthorized`.
- **`documents`** counts what Paperless has and how many of them have a file, and names each one without a file, and each file without a document, by its ID, also without `--all`. What Paperless doesn't tell is `null`.
- **`searchesFailSince`** is the moment of the last failed search while none has worked since.
- **`messages`** are the lines of `check`, each with its `level`: `ok`, `warning` or `error`. An error goes to the error output as well.

### Trust a Team folder or an external storage

A Team folder, or an external storage mounted for several users or groups, has no account of its own that owns its files: Nextcloud names each user who sees a file there as its owner, so the archive account can't name such a mount. `trusted-mounts` trusts it besides the archive account, a Team folder by its ID, as `occ groupfolders:list` shows it, and an external storage by its mount ID, as `occ files_external:list` shows it. The names replace the stored ones:

```console
$ occ paperless_unified_search:trusted-mounts team:3 external:7
Trusted mounts: team:3, external:7. Their files stand for documents for each user who may only read them there.
```

A file with the marker of a document in such a mount then stands for that document for each user who may only read it there, and the settings name the trusted mounts below the shares. A user who may change a file there, or add files to its folder, sees none of its documents, since that user could have given a file any marker. So trust only a mount that nobody but the synchronization writes, also outside Nextcloud, such as the media folder of Paperless, mounted read-only for a group. An external storage that a user adds in their personal settings never counts, and neither does a file that a user shares out of the mount. `--none` trusts none again. Both `trusted-mounts` and `check` warn about a trusted mount that the archive account sees nothing of, such as one with a mistyped ID. `check` can't count the files of a trusted mount, which belong to no account, and says so; it doesn't fail without a file of the archive account then.

### In the administration overview

**Administration settings → Overview** checks the app among the other setup checks of Nextcloud, and so does `occ setupchecks`. It warns, with a link to the settings of the app, when:

- the search shows no Paperless documents for a reason that an administrator corrects: a token that Nextcloud can no longer decrypt, no archive account or one that doesn't exist, or a search that failed with none working since;
- the archive account shares files with write permission;
- Paperless Sync also gives each user copies of the documents that they may view, which the search doesn't show, with a link to [what you can do](https://dennis-otto.github.io/paperless-unified-search/troubleshooting.html#paperless-sync-gives-each-user-their-own-archive);
- the last test of the connection found that the account of the token may change documents, or may not view what the results show.

Otherwise it names the Paperless that the app is connected to, with the version of its last answer, and how the archive is shared. It reads only what the app stored and the shares in the database of Nextcloud, and sends no request to Paperless, so the overview opens as fast as without it.

<!-- --8<-- [end:automation-details] -->

</details>

<!-- --8<-- [start:security-and-privacy] -->

## Security and privacy

**The API token** stays on the server:

- Only Nextcloud's encrypted credentials manager stores it. It is never returned to the browser, and it goes only to the Paperless server it was saved for.
- Saving the settings and disconnecting ask for the administrator's password when it wasn't confirmed in the last 30 minutes.
- `occ` takes the token from its standard input or an environment variable, never from the command line, where others could read it.
- The token of a superuser, which creates the search account, serves that alone and is never stored or logged.

**Nextcloud decides who sees what:**

- A document shows only to a user who can open its file, of the archive account or of the owner that Paperless Sync names, and may only read it: a file that the user may change could carry the marker of any document. The settings, `occ paperless_unified_search:check` and the overview warn about every share of the archive that allows changes.
- A user whom Paperless Sync lets see only the documents with some tags meets only those that carry one of them in Paperless, everywhere the app shows a document.
- The dashboard, the notifications and the link of the smart picker follow the same rule.
- **Try a search** shows administrators which documents a user finds, by their IDs, titles and tags alone. The audit log of the app *Auditing / Logging* (`admin_audit`) records who tried a search as whom, whatever the log level, and so does the log of Nextcloud at level info, both without the term.

**Search terms go to Paperless only by a choice,** from server to server, never from the browser:

- when the user switches on **Search connected services**, chose **Always search my Paperless documents** in the personal settings or picks **Paperless documents** in the smart picker, or when a client asks the API for this search;
- in every search of every user, when an administrator turns on **Always include Paperless in global search**;
- from the saved searches of the notifications, which a background job sends once documents with files are new, as the personal settings say above the field.

**What stays in Nextcloud:** the settings, the token and the latest 20 problems of the search, without the token, the search term and the query of any URL. The cache keeps names for ten minutes and the newest documents, without their text, for a minute. No document and no index is stored.

**The local network stays protected.** **Paperless runs in my local network** lifts Nextcloud's protection only for the requests of this app to the Paperless URL of the settings, which follow no redirect.

**Each release can be verified:** it has SBOMs as SPDX and CycloneDX, the notices of its dependencies, a detached signature and public build provenance of Sigstore. Psalm, CodeQL, Gitleaks and Dependency Review check every pull request, and OpenSSF Scorecard the repository every week.

The [security design](https://github.com/Dennis-Otto/paperless-unified-search/blob/main/docs/security.md) names the threats, their countermeasures and the risks that remain, and [SECURITY.md](https://github.com/Dennis-Otto/paperless-unified-search/blob/main/SECURITY.md) says how to report a security issue.

<!-- --8<-- [end:security-and-privacy] -->

**Trust:**
[![Docker E2E](https://github.com/Dennis-Otto/paperless-unified-search/actions/workflows/e2e.yml/badge.svg)](https://github.com/Dennis-Otto/paperless-unified-search/actions/workflows/e2e.yml)
[![Quick checks: secret scan and dependency review](https://github.com/Dennis-Otto/paperless-unified-search/actions/workflows/quick-checks.yml/badge.svg)](https://github.com/Dennis-Otto/paperless-unified-search/actions/workflows/quick-checks.yml)
[![CodeQL](https://github.com/Dennis-Otto/paperless-unified-search/actions/workflows/codeql.yml/badge.svg)](https://github.com/Dennis-Otto/paperless-unified-search/actions/workflows/codeql.yml)
[![SBOM](https://github.com/Dennis-Otto/paperless-unified-search/actions/workflows/sbom.yml/badge.svg)](https://github.com/Dennis-Otto/paperless-unified-search/actions/workflows/sbom.yml)
[![OpenSSF Scorecard](https://api.scorecard.dev/projects/github.com/Dennis-Otto/paperless-unified-search/badge)](https://scorecard.dev/viewer/?uri=github.com/Dennis-Otto/paperless-unified-search)
[![OpenSSF Best Practices](https://www.bestpractices.dev/projects/14256/badge)](https://www.bestpractices.dev/projects/14256)
[![REUSE](https://api.reuse.software/badge/github.com/Dennis-Otto/paperless-unified-search)](https://api.reuse.software/info/github.com/Dennis-Otto/paperless-unified-search)

## Development

Install the dependencies and run every check of the CI; the dev container in `.devcontainer/` has the tools ready:

```bash
composer install
bash scripts/check.sh
```

Read [CONTRIBUTING.md](https://github.com/Dennis-Otto/paperless-unified-search/blob/main/CONTRIBUTING.md) before you open a pull request; the [architecture](https://github.com/Dennis-Otto/paperless-unified-search/blob/main/docs/architecture.md) explains how the app works inside.

<details>
<summary><b>What the checks do, and how a pull request fixes itself</b></summary>

`scripts/check.sh` checks Composer, `appinfo/info.xml` against the schema of the App Store, PHP syntax, the coding standard, Psalm, PHPUnit, the package that krankerl builds with `scripts/check-package.sh`, and, with `scripts/check-project.sh`, the JavaScript with the tests of the settings page, each line and branch of it, the translations, the pictures of the READMEs, a description of its own for every page of the website, and that every diagram runs from top to bottom with a title and a description for screen readers.

When a check fails, it explains itself: what it found, why that matters and how to fix it, with the commands to run, in the summary of the check and in one comment on the pull request, also on one from a fork. The explanations of the checks of this app alone, such as the end-to-end tests and the demo, are in [`.github/checks.project.toml`](.github/checks.project.toml), and `scripts/check-project.sh` fails while a required check or a step has none.

What a command can fix, a pull request fixes by itself:

- `node scripts/check-l10n.mjs --write` writes a JavaScript catalog of `l10n/` that lags its JSON catalog anew.
- `bash scripts/versions.sh --write` writes the versions of Nextcloud and PHP of `appinfo/info.xml` into the READMEs, the pages of the website and the descriptions of the App Store. So the pull request of the upstream bot for a new Nextcloud, which raises only `max-version`, fixes its documentation itself, as the [release guide](https://github.com/Dennis-Otto/paperless-unified-search/blob/main/docs/releases.md) shows.

<picture>
  <source media="(prefers-color-scheme: dark)" srcset="docs/images/diagrams/when-a-check-of-the-app-fails.dark.svg">
  <img src="docs/images/diagrams/when-a-check-of-the-app-fails.svg" alt="When a check of the app fails: A pull request runs the checks of this app alone, such as nextcloud, the end-to-end tests, or the step Checks of this project of scripts/check.sh. When one fails, its last step writes its explanation from .github/checks.project.toml into the summary of the check and as its annotation: what it found, why that matters and how to fix it. After the checks, the PR coach keeps one comment on the pull request with that explanation, also on a pull request from a fork. Where a command fixes what the check found, the fix bot commits the fix onto a branch of this repository and suggests it on a fork; otherwise the explanation tells the person what to do, and the next push runs the checks again.">
</picture>

The production archive intentionally excludes tests, release tools, Composer development dependencies, screenshots, and repository metadata. Packaging uses [Krankerl](https://github.com/ChristophWurst/krankerl), and `scripts/check-package.sh` validates the finished archive.

</details>

### Mutation tests

Every week, [Infection](https://infection.github.io/) changes the code in small ways, one mutant at a time, and the unit tests have to notice each change.

<details>
<summary><b>How the mutation tests work, and how to run them</b></summary>

Every line of `lib/` runs in a unit test, but a line that runs isn't checked yet. Every week, the Mutation workflow lets [Infection](https://infection.github.io/) change the code in small ways, one mutant at a time, and run the unit tests against each change. The tests notice every mutant except those that change nothing that the app does, 51 of 3,794 in November 2026, which [`infection.json5`](infection.json5) lists with the reason. So the score, the *covered code MSI*, is 100 %, and a mutant that escapes is a gap in the tests, or a change that makes no difference, to explain there.

<picture>
  <source media="(prefers-color-scheme: dark)" srcset="docs/images/diagrams/the-mutation-tests.dark.svg">
  <img src="docs/images/diagrams/the-mutation-tests.svg" alt="The mutation tests: Infection changes the code of lib/ in one small way at a time, a mutant, such as a comparison that includes its limit or a call that is left out, and runs the unit tests that cover the changed line. When a test fails, the mutant is killed. When every test passes, the mutant escaped. If the change makes a difference, a test is missing, and a new test or a sharper assertion kills the mutant. If it makes none, it is an equivalent mutant, which infection.json5 lists with the reason. The score counts the killed mutants among all that aren't listed, and stays at 100 %.">
</picture>

To run them yourself, with PHP 8.3 or newer and pcov or Xdebug, and [the PHAR of Infection](https://github.com/infection/infection/releases):

```bash
composer install
php infection.phar --threads=max
```

While you work on one file, `--filter` changes only that one, such as `--filter=lib/Command/Search.php`, and checks its mutants in seconds. A mutant that escapes gets a test of what a user or an administrator would notice, such as a limit of exactly 50, or a correspondent and a type of document with the same ID that keep their own names; only a change that makes no difference goes into `infection.json5`, by its line and with the reason.

The unit tests run the app against fakes of Nextcloud that behave as Nextcloud does: [`MemoryAppConfig`](tests/Unit/MemoryAppConfig.php) for the configuration of the apps, which, like Nextcloud, gives the default for a lazy value that a read without the lazy flag asks for, and [`MemoryCache`](tests/Unit/MemoryCache.php) for the distributed cache.

</details>

### Docker end-to-end tests

The Docker suite runs the app in every supported version of Nextcloud against a mock of Paperless, and the contract tests run it against a real Paperless-ngx 2.20 and 3.x.

```bash
bash tests/e2e/run.sh       # one Nextcloud version
bash tests/e2e/run-all.sh   # every supported version at the same time, as the CI does
bash tests/e2e/upgrade.sh   # the upgrade from the last release to the checkout
```

<details>
<summary><b>What the end-to-end tests cover, and when they run</b></summary>

The suite starts a clean Nextcloud with the app mounted as a Custom App and a deterministic mock of the Paperless API. It covers:

- **The search:** the real OCS endpoint, which user finds which file, the smart picker and the links it inserts, and the results for the browser, iOS and Android.
- **occ and the settings:** the set-up with occ, the explained search, *Try a search*, which only administrators may call, `check`, and the warning of the overview.
- **Failures:** Paperless fails and breaks off a connection, and *Search problems* shows it without the term or the token.
- **The browser:** in Chromium, the accessibility of the settings, their message for every answer, also in maintenance mode, and the search dialog on a laptop and on a phone, from the term to the file in the Viewer.
- **The log:** the suite fails on every error of the app in the log of Nextcloud, on every notice, warning and deprecation of PHP in a file of the app, and on every warning that no test provokes; [the log of Nextcloud](tests/e2e/README.md#the-log-of-nextcloud) explains each finding.
- **The upgrade:** [`upgrade.sh`](tests/e2e/README.md#the-upgrade-from-the-last-release) installs the last release of the App Store, verified, sets it up and upgrades it to the checkout: the settings, the token and the results have to stay.

To save time, a pull request goes through the search dialog on a phone and the upgrade only with the newest supported Nextcloud; a push to `main`, the weekly run and a run started by hand test every version.

The [contract tests](tests/e2e/README.md#against-a-real-paperless-ngx) check that the fields, dates, excerpts, pages, names, owners and errors of a real Paperless stay as the app reads them. They also send the requests of the app to the mock and fail on every difference in the form of its answers, so that the Docker suite doesn't believe a mock that Paperless has left behind:

```bash
PAPERLESS=3 bash tests/e2e/paperless-contract.sh   # or PAPERLESS=2
```

In the CI:

- **The required check `nextcloud`** runs the tests against every supported version in one job, and `paperless (2)` and `paperless (3)` the contract tests. A pull request that changes no file that they cover, such as one of the documentation, passes them in seconds.
- **The images of Nextcloud are [pinned](tests/e2e/README.md#the-images-of-nextcloud)**, and Renovate brings each new release as a pull request of its own, so a new release of Nextcloud can't fail every open pull request at once.
- **Every Monday** the check also runs against the newest release behind each floating tag of Nextcloud. When that breaks the app, it opens the issue *A supported Nextcloud release breaks the app* with the versions that broke, and closes it once they pass again.

Set `KEEP_E2E=1` to leave the containers running for inspection. [The mobile test matrix](https://github.com/Dennis-Otto/paperless-unified-search/blob/main/tests/e2e/MANUAL_MOBILE_TESTS.md) has the final checks with the official clients.

</details>

### Screenshots

Every picture of this page comes from a script, so that it shows what users see, and a bot renews the pictures after each change of the app.

<details>
<summary><b>How the pictures are made and renewed</b></summary>

The screenshots in `screenshots/`, the animations of the search and of the set-up in `docs/images/`, light and dark, and the social preview `.github/social-preview.png`, which GitHub and chats show for a link to the repository, come from a script, so that they show what users see:

```bash
bash scripts/screenshots.sh
```

It starts the Docker suite under a project of its own with a demo: the archive account `paperless`, whose synthetic documents are shared read-only with `jamie`, and a mock of Paperless that finds three of them for "invoice". Chromium then:

- searches, opens a result, narrows the search to July 2026 with the date filter, links a document from the smart picker and tries a search in the settings, light and dark, on a laptop and on a phone;
- records the search and the set-up as animations, each of which starts on its result in a frame. `scripts/screenshot-media.sh` makes the video beside each, which the website plays in its place, and shrinks every PNG without changing a pixel;
- checks what each picture shows: the search narrowed by date fails, for one, when a Paperless result outside July shows.

The clock of the browser stands at the same morning in every run, so two runs render the same pixels. Set `KEEP_SCREENSHOTS=1` to look around in the demo afterwards.

The animation of [Try it in three minutes](#try-it-in-three-minutes) comes from the real Paperless-ngx and Nextcloud of the demo instead. With the demo running, `--demo` signs in as `jamie`, searches for *invoice*, opens the home insurance renewal and writes `screenshots/demo-search-and-open.gif` alone. [The guide of the demo](https://github.com/Dennis-Otto/paperless-unified-search/blob/main/demo/README.md#record-the-animation) says how two fresh demos render the same pixels, and how the weekly run keeps the animation current.

```bash
bash demo/seed.sh
bash scripts/screenshots.sh --demo
```

You rarely need to run it yourself:

- **In a pull request** that changes a file of `.github/screenshots-paths.txt`, such as the CSS or a template, the visual check renders the pictures and comments with those that look different. Its artifact shows each before and after, with a red frame around each change.
- **After the merge,** after every release and every week, the screenshot bot renders them on `main` and keeps one pull request, *docs: update the screenshots*, that merges itself once every check passes.

<picture>
  <source media="(prefers-color-scheme: dark)" srcset="docs/images/diagrams/renewing-the-pictures.dark.svg">
  <img src="docs/images/diagrams/renewing-the-pictures.svg" alt="Renewing the pictures: A pull request that changes a file of screenshots-paths.txt, such as the CSS or a template, runs the visual check. scripts/screenshots.sh renders every screenshot and the social preview from the demo, with the same clock and data in every run, and the comparison of the screenshot bot keeps each picture whose pixels stayed the same. When pixels changed, one comment on the pull request lists the pictures, with an artifact of each before and after and the changed pixels in red. After the merge, after each release, every week and on demand, the screenshot bot renders the pictures on main the same way. When pixels changed, it keeps one pull request, docs: update the screenshots, which merges itself once every check passes; when the social preview is among them, it asks to upload it in the settings of the repository.">
</picture>

</details>

### Releases

The release bot merges the pull request of the next release once a day when its checks pass, and at once when it fixes a vulnerability. Its version follows from the titles of the merged pull requests, its notes from their files in `changelog.d/`. Merging it publishes the signed package with its SBOMs and build provenance, then the same package in the Nextcloud App Store, verified afterwards as users can verify it. [The release guide](https://github.com/Dennis-Otto/paperless-unified-search/blob/main/docs/releases.md) shows each step.

Project decisions and support expectations are documented in [GOVERNANCE.md](https://github.com/Dennis-Otto/paperless-unified-search/blob/main/GOVERNANCE.md), [SUPPORT.md](https://github.com/Dennis-Otto/paperless-unified-search/blob/main/SUPPORT.md), and [CODE_OF_CONDUCT.md](https://github.com/Dennis-Otto/paperless-unified-search/blob/main/CODE_OF_CONDUCT.md).

## License

AGPL-3.0-or-later. See [LICENSE](https://github.com/Dennis-Otto/paperless-unified-search/blob/main/LICENSE).
