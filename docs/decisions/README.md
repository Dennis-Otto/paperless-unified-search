---
description: "The decisions that shape Paperless Unified Search, each with its reasons, so that a later change can see why things are as they are."
---

# Decisions

The decisions that shape this project, each with its reasons, so that a later change can see why things are as they are. A decision that changes an earlier one gets a new record, and the earlier one says which record replaces it.

Copy [the template](0000-template.md) to a file named after the number of your pull request, or of the issue that it fixes, such as `0312-the-oldest-supported-release.md`, as [CONTRIBUTING.md](https://github.com/Dennis-Otto/paperless-unified-search/blob/main/CONTRIBUTING.md#records-of-decisions) describes. Replace the description at its top with the decision and its reason in one sentence, which search engines and shared links show. The release adds the row to this table.

| Record | Decision | Status |
| --- | --- | --- |
| [0001](0001-record-decisions.md) | Record the decisions that shape the project | accepted |
| [0002](0002-trust-the-archive-account.md) | Trust the owner of a file, not its name | accepted, amended by [0013](0013-trust-the-files-of-each-owner.md) and [0019](0019-trust-team-folders-and-external-storages-that-the-administrator-names.md) |
| [0003](0003-bind-the-token-to-its-server.md) | Send the stored token only to the server it was saved for | accepted |
| [0004](0004-local-network-opt-in.md) | Allow the local network for this Paperless alone, by a switch of the settings | accepted |
| [0005](0005-name-the-cause-of-a-failed-connection-test.md) | Name the cause of a failed test of the connection, in the language of the administrator | accepted |
| [0006](0006-retry-only-before-a-connection.md) | Try a request again only before it has a connection, and count no refused query as a problem | accepted, amended by [0018](0018-rest-the-search-after-a-request-without-answer.md) |
| [0007](0007-occ-takes-no-token-as-an-argument.md) | Take the token of occ from the standard input or the environment, and check the set-up without asking Paperless | accepted |
| [0008](0008-let-each-user-always-search-paperless.md) | Let each user include Paperless in every search of their own | accepted |
| [0009](0009-count-only-files-that-the-user-may-only-read.md) | Count only the files that the user may only read, and show how the archive is shared | accepted |
| [0010](0010-warn-about-what-the-token-may-do.md) | Warn about what the account of the API token may do, without refusing it | accepted |
| [0011](0011-notify-about-new-documents-when-their-files-arrive.md) | Notify each user about new documents when their files arrive, from searches that the user saved | accepted |
| [0012](0012-create-the-search-account-with-a-one-time-superuser-token.md) | Create the search account with a token of a superuser that serves only this | accepted |
| [0013](0013-trust-the-files-of-each-owner.md) | Trust the files of the user of each owner, for that owner's documents alone | accepted, amends [0002](0002-trust-the-archive-account.md), amended by [0014](0014-count-the-copies-of-the-owners-and-check-them.md) and [0015](0015-show-a-user-with-tags-only-the-documents-with-one-of-them.md) |
| [0014](0014-count-the-copies-of-the-owners-and-check-them.md) | Count the copies of the owners in every mode of Paperless Sync for each user, and check them | accepted, amends [0013](0013-trust-the-files-of-each-owner.md), amended by [0015](0015-show-a-user-with-tags-only-the-documents-with-one-of-them.md) |
| [0015](0015-show-a-user-with-tags-only-the-documents-with-one-of-them.md) | Show a user with tags only the documents with one of them, by the tags that Paperless sends | accepted, amends [0013](0013-trust-the-files-of-each-owner.md) and [0014](0014-count-the-copies-of-the-owners-and-check-them.md), amended by [0646](0646-show-a-user-with-a-saved-view-the-copies-that-paperless-sync-gave-them.md) |
| [0016](0016-page-on-only-to-a-result-that-the-user-may-open.md) | Page on only to a result that the user may open, with a sealed cursor | accepted, amended by [0017](0017-search-further-while-a-page-has-no-result.md) |
| [0017](0017-search-further-while-a-page-has-no-result.md) | Search further while a page has no result | accepted, amends [0016](0016-page-on-only-to-a-result-that-the-user-may-open.md) |
| [0018](0018-rest-the-search-after-a-request-without-answer.md) | Rest the search for 30 seconds after a request without answer | accepted, amends [0006](0006-retry-only-before-a-connection.md) |
| [0019](0019-trust-team-folders-and-external-storages-that-the-administrator-names.md) | Trust the Team folders and external storages that the administrator names | accepted, amends [0002](0002-trust-the-archive-account.md) |
| [0020](0020-similar-documents-from-files.md) | Show the documents similar to a file of Files in a dialog of the app | accepted |
| [0626](0626-list-a-users-own-search-on-the-dashboard.md) | List the documents of a user's own search on the dashboard | accepted, amended by [0643](0643-the-same-rule-for-numbers-notes-and-further-lists.md) |
| [0631](0631-find-words-inside-longer-ones.md) | Find words inside longer ones, and say first why a document is a result | accepted |
| [0632](0632-lead-users-from-the-search-to-the-choice.md) | Lead users from the search to the choice | accepted |
| [0638](0638-show-the-document-of-a-file-in-the-sidebar-of-files.md) | Show the document of a file in the sidebar of Files, and no more of it than the search does | accepted, amended by [0643](0643-the-same-rule-for-numbers-notes-and-further-lists.md) |
| [0640](0640-show-the-file-of-a-link-into-paperless.md) | Show the file of a link into Paperless, and nothing to whoever can't open it | accepted, amended by [0643](0643-the-same-rule-for-numbers-notes-and-further-lists.md) |
| [0643](0643-the-same-rule-for-numbers-notes-and-further-lists.md) | The same rule for archive serial numbers, notes and further lists | accepted |
| [0646](0646-show-a-user-with-a-saved-view-the-copies-that-paperless-sync-gave-them.md) | Show a user with a saved view the copies that Paperless Sync gave them | accepted, amends [0015](0015-show-a-user-with-tags-only-the-documents-with-one-of-them.md) |
