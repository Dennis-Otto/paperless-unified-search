---
description: "Why a user whom Paperless Sync gives the documents of a saved view of Paperless finds exactly the copies that Paperless Sync notes in its own table, instead of what the search would read from the rules of the view."
---

# Show a user with a saved view the copies that Paperless Sync gave them

- Status: accepted, amends [0015](0015-show-a-user-with-tags-only-the-documents-with-one-of-them.md)
- Date: 2026-12-23

## Context

A line of the setting *Tags that a user may see* of Paperless Sync can name a saved view of Paperless as well, by its ID, beside tags or alone, such as `accountant = Taxes, view:3` ([its decision 0743](https://github.com/Dennis-Otto/paperless-sync/blob/main/docs/decisions/0743-the-archive-follows-a-saved-view-but-never-an-answer-that-looks-empty.md)). That user gets the documents that Paperless shows in the view as copies in an archive of their own.

The search took `view:3` for the name of a tag that no document has. So it showed too little: an accountant with a view alone found nothing at all, although every document of the view lay in their files.

The rule stays: nobody learns anything of a document whose file they can't open, and when the search isn't sure, it shows less. The files of the user can't decide alone, since anyone can give a file of their own the marker `[P412]` of any document. For a user with tags, the tags that Paperless sends with each document decide as well ([0015](0015-show-a-user-with-tags-only-the-documents-with-one-of-them.md)). A document says nothing of the views that show it.

## Options

1. **Read the view from Paperless.** The search asks for the rules of the view, turns them into filters as the page of Paperless and Paperless Sync do, sends these beside the term, and checks each hit against the view.
    - Paperless-ngx 2 shows a saved view to its owner alone. Paperless Sync and this app each set up an account of their own, so at most one of them can read a view there, and in Paperless-ngx 3 every view would have to be shared with both.
    - Some fifty rules would need the same translation in two apps. Paperless ignores a filter that it doesn't know and lists every document, so a mistake shows too much.
    - The view doesn't say what Paperless Sync keeps back: an excluded tag, the inbox, the tags to mirror and the view of the archive. A file renamed after such a document would show its title and its text.
    - A view that searches can't be sent beside the term of the user, as Paperless takes one search in a request, and neither can two views, or a view and a tag, of which a document needs only one.
2. **Ask Paperless without the view, and let the files decide.** The simplest way, but a file with a marker proves nothing, and a user with 50 documents in an archive of 20,000 finds hardly any of them: the search goes through 500 hits at most ([0017](0017-search-further-while-a-page-has-no-result.md)).
3. **Take the copies that Paperless Sync notes.** It keeps a table of every copy that it has put into the files of each user, `paperless_sync_export`, with the user, the document and the path, from the run that writes the copy to the one that takes it away. Both apps run in one Nextcloud with one database.

## Decision

Option 3. For a user whose line names a saved view, a document shows when Paperless Sync has noted a copy of it for this user, and a file stands for it, as for everybody else. That covers the whole line, its tags included, and every place of the app: the search and the smart picker, the dashboard, the notifications, the tab in the sidebar of Files, the previews of links, *Try a search* and `occ paperless_unified_search:search`.

- **Exactly what Paperless Sync gave them.** Excluded tags, the inbox, several views and tags in one line, a view that is gone, changed or can't be followed: Paperless Sync has decided all of it, and the search neither knows a rule of Paperless nor needs a permission for saved views. Only its runs write the table, so a renamed file gains nothing.
- **Paperless searches among these documents alone.** Up to 500 of them go along as `id__in`, which Paperless-ngx 2 and 3 apply to a search, to similar documents and to a list, as the contract tests check. So a page fills with the documents of the user, ranked by Paperless together, however many others match.
- **For more than 500, Paperless is asked for all documents,** since an address of more than 8 KB doesn't pass a proxy such as nginx. Hits of others then lie between those of the user. So such a search goes through up to 20 pages of 25 hits also once it has results, instead of 4, within the same 3 seconds, and the next page of results goes on from there. *New in Paperless* asks for the newest 500, which are those with the highest IDs.
- **A user with tags alone stays with 0015.** Their tags count as Paperless has them now, also before the next run of Paperless Sync.
- **Fail closed.** Without the table, or with a database that fails, such a user meets no document, and the log says why.
- **Only three columns count,** `owner_uid`, `document_id` and `path`, which the table has had since the first version of Paperless Sync. The demo reads them from its release with `bash demo/seed.sh --check-access`, also in the pull request that brings a new release, so a change of the table fails there.

## Consequences

A user with a saved view finds what lies in their files, and nothing else. A document that enters the view shows once the next run of Paperless Sync has brought its copy, and one that leaves it hides when a run takes the copy away: until then its file is still theirs to open. The same holds for the first run after an administrator adds a view to a line.

A search in more than 500 documents of a view that are rare among the hits can still miss some of them: with one in fifty, the 500 hits of a search hold about ten. A more precise term or the date filter brings the others into reach.

A new document tells nobody whether a view shows it until its copy is there. So once a user with a saved view asks for notifications, each new document waits about ten minutes for everyone, two runs of the job, unless the copy is there before.

The two apps need no order of their updates. A version of the search before this one goes on showing such a user too little, and an older Paperless Sync, which knows no views, writes none into its lines.
