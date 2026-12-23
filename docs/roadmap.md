---
description: "What Paperless Unified Search intends to do until October 2027, such as following every new major version of Nextcloud and the API of Paperless-ngx, and what it will not do."
---

# Roadmap

[← README](https://github.com/Dennis-Otto/paperless-unified-search) · [Compare](compare.md) · [Architecture](architecture.md) · [Security design](security.md) · [Releases](releases.md)

What Paperless Unified Search intends to do in the next twelve months, until October 2027, and what it will not do. It is a direction, not a promise. Ideas are welcome as [feature requests](https://github.com/Dennis-Otto/paperless-unified-search/issues/new?template=feature_request.yml).

## The next twelve months

The app does what it was built for:

- **The full-text search of Paperless-ngx in the search of Nextcloud,** narrowed by its date filter, with results that show the preview, the date, the correspondent, the type and the tags of each document and open its synchronized file.
- **The same documents where people work:** in the smart picker of Talk, Text, Deck and Mail, in the sidebar of a file in Files, with the way to similar ones, behind a link into Paperless that somebody passes on, on the dashboard, the newest and those of a search of your own, and in notifications about new documents.
- **Help for administrators:** the set-up with one click or with occ, a test of the connection that names what to correct, and **Try a search**, which shows why a document is hidden from a user.
- **A demo in one command,** documentation in English and German, and an app that speaks seven languages.

The year builds on that and, as every year, keeps it working and safe:

- **Every new major version of Nextcloud.** The upstream bot raises `max-version` in `appinfo/info.xml` once the end-to-end tests pass against the new version, and the app follows the changes of Nextcloud's search, of its smart picker and of its mobile apps.
- **Changes of the Paperless-ngx API.** Contract tests against real Paperless-ngx 2.20 and 3.x run every week, with every new release of Paperless-ngx and in every pull request that changes the app, which they must pass. They catch a change that breaks the search, which is fixed first, with a test that keeps it fixed. The app asks for version 10 of the API where Paperless speaks it, and for version 9 otherwise, so that a new default version of Paperless can't change what the app reads; a newer version is a deliberate step, with these tests.
- **Fixes and security.** Reported bugs and vulnerabilities come before anything new; [SECURITY.md](https://github.com/Dennis-Otto/paperless-unified-search/blob/main/SECURITY.md) has the times.
- **Current dependencies and tooling,** through the update bots and the [repository blueprint](https://github.com/Dennis-Otto/repo-blueprint).

Reported bugs come first, then what makes the search safer, then the feature requests with the most reactions.

## Not planned

- **Synchronizing documents.** That is [Paperless Sync](https://github.com/Dennis-Otto/paperless-sync), a separate app with its own releases.
- **An index of its own.** Paperless answers every search; the app stores no documents and no text of them. The [comparison](compare.md) says why.
- **A semantic search.** Finding documents by paraphrases needs an index of vectors; [Findling or Context Chat](compare.md#when-to-choose-which) build one.
- **Opening the results in Paperless.** A result opens the file in Nextcloud, whose permissions decide who may read it. Only the tab in the sidebar of Files can link the document in Paperless, for those who have an account there.
- **Previews of its own for the links of the smart picker.** Nextcloud renders the link to a file with the permissions of whoever reads it, which an app of its own could only weaken. Only a link into Paperless, which Nextcloud can't look into, [shows its file](usage.md#links-to-documents-in-paperless) through the app.
