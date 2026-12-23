---
description: "Why a link by an archive serial number asks Paperless for every reader, why the notes of a document are a choice of their own, and why the dashboard has room for five searches of a user."
---

# The same rule for archive serial numbers, notes and further lists

- Status: accepted
- Date: 2026-12-23

## Context

Three earlier decisions left something out on purpose, until somebody would need it:

- **A link into Paperless shows its file** ([0640](0640-show-the-file-of-a-link-into-paperless.md)) when it names the document by its ID. The QR code or the number on a paper leads to another address, `/asn/1287`, by the archive serial number. The rule there was that Paperless isn't even asked about a document of which the reader has no file. A number says nothing about the file: only Paperless knows whose it is.
- **The tab in the sidebar of Files** ([0638](0638-show-the-document-of-a-file-in-the-sidebar-of-files.md)) shows more than the search only once an administrator chooses so, with one switch for the tags, the archive serial number and the custom fields. The notes stayed out.
- **The dashboard** ([0626](0626-list-a-users-own-search-on-the-dashboard.md)) lists one search of a user. People who use it for what is to do have more than one such list, as Paperless itself has several saved views on its dashboard.

## Options

For the notes:

1. **With the switch that is there.** Nothing new to learn, but an update would show notes to everybody who can open the file wherever an administrator chose the tags last week.
2. **A switch of their own,** off at first.

For the lists:

1. **As many as a user wants.** To Nextcloud, a widget is a class with one ID, so this needs services with made-up names, which the public API doesn't promise.
2. **A fixed number,** a class for each.

## Decision

- **A link by an archive serial number asks Paperless for every reader, and tells nobody more than before.** The app asks for the one document that has the number, then decides by the rule of a hit. A number that no document has takes the same steps as one of a document that the reader may not see: one request, then one search of their files. The answer is the same, no preview. That a request takes place tells nothing, as it always does. The app also compares the number in the answer, since Paperless ignores a filter that it doesn't know and would then send any document.
- **The notes have a switch of their own,** off at first, also where the other one is on. People write notes for those who have an account in Paperless, so the hint asks the administrator to ask them first. The tab names the day of a note and who wrote it, as far as Paperless names them to the account of the token, which from version 3.6 on takes the permission to view users. The preview of a link never shows notes.
- **Five searches, five classes.** `SearchListWidget` holds everything that the lists do, and each class only its place. The dashboard offers the first list to everybody, as before, and each further one only to a user who saved a search for it, so that nobody finds four empty lists under *Customize*. When a user removes a list, those behind it move up. The preference keeps the first search where it was and the others beside it, so nothing has to be migrated, and a script that knows one term and one title still changes the first list alone.

## Consequences

- Whoever may write a link into a note can make the app ask Paperless once for each reader and number. That is as much as a search costs, and the app rests with the search while Paperless doesn't answer ([0018](0018-rest-the-search-after-a-request-without-answer.md)).
- Reading one's own documents, a user can learn their archive serial numbers by trying links. They can already, with a search such as `asn:1287`.
- An open dashboard with five lists costs Paperless five searches a minute at most, for all users with the same searches together.
- `DashboardSearches::MOST` and the classes have to agree, which a unit test checks.
