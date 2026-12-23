---
description: "Why a tab in the sidebar of Files shows what Paperless knows about the document of a file, by the rules of the search, and why it shows no more than the search does until an administrator chooses so."
---

# Show the document of a file in the sidebar of Files, and no more of it than the search does

- Status: accepted, amended by [0643](0643-the-same-rule-for-numbers-notes-and-further-lists.md)
- Date: 2026-12-23

## Context

People who keep their Paperless archive in Nextcloud ask for what Paperless knows about a document without leaving Files: whom it is from, what it is, its date, its tags, its custom fields. The search shows some of that in one line of a result, but only for whoever searches; the menu of a file finds similar documents ([0020](0020-similar-documents-from-files.md)), but says nothing about the document itself. Most users of the app have no account in Paperless, so a link there is no answer for them.

Two things are at stake. A file proves nothing by its name ([0002](0002-trust-the-archive-account.md), [0009](0009-count-only-files-that-the-user-may-only-read.md)): whoever renames a file of their own to `[P412]` must learn nothing about document 412, not even that it exists. And people have shared files with the search in mind: someone who shared one letter never meant its tag *Cancel* or a custom field with a remark to be read.

## Options

What the tab shows:

1. **Everything that Paperless knows, for everybody who can open the file.** The most useful tab, but an update of the app would show people more than before, without anybody's choice.
2. **What a result of the search shows, and the rest once an administrator chooses so.**
3. **Nothing until an administrator turns the tab on.** Few would ever learn that it exists, although most of it shows the same people nothing new.

How the script gets into the sidebar:

1. **A bundle of `@nextcloud/files` and `@nextcloud/vue`,** as the apps of Nextcloud do: the components of Nextcloud itself, but a build, its dependencies and 300 kB of scripts for a list of names and values.
2. **A script without a build,** as `js/files.js` ([0020](0020-similar-documents-from-files.md)): the sidebar of Nextcloud 33 to 35 reads its tabs from the registry of `@nextcloud/files` 4 and asks for a custom element, which any script can define.

## Decision

Option 2 of both.

- **The file decides, by the rule of the search.** `NextcloudFileLocator::findByFileId()` judges the file that the sidebar is about with the same code as the files of a search: the archive account and its shares that only allow reading, the files of each owner ([0013](0013-trust-the-files-of-each-owner.md)), the tags that a user may see ([0015](0015-show-a-user-with-tags-only-the-documents-with-one-of-them.md)) and the trusted mounts ([0019](0019-trust-team-folders-and-external-storages-that-the-administrator-names.md)). That another file of the user stands for the document doesn't help a renamed one.
- **One answer for every file without a document,** `{"state":"none"}`, whatever the reason. Where no owner and no tag could make the file count, Paperless isn't even asked; where it has to be, a document that it doesn't have takes the same requests as one of somebody else. The sidebar decides from the name alone whether it has the tab, so the tab also comes with a renamed file, and says there that a number in a name is not enough: hiding it would need a question before anybody opens the tab.
- **No more than the search, until an administrator chooses so.** The title, the date, the correspondent and the type are what a result shows the same user; the app doesn't ask Paperless for anything else. A second switch, off at first, adds every tag, the archive serial number and the custom fields, and says that everybody who can open the file then reads them. The tags belong to the second switch, although a result shows the first two of them, since a tag says something about a document that its reader wasn't meant to know more often than its correspondent does. The tag of the inbox stays out as everywhere, and so do links to other documents, which would tell that those exist.
- **The permission comes with the choice.** Paperless names the custom fields only to an account with View for Custom Fields. The settings warn without it while the second switch is on, and only then does the one-click search account ([0012](0012-create-the-search-account-with-a-one-time-superuser-token.md)) get it.
- **A link for those who have an account there.** The address at which Nextcloud reaches Paperless is often none that a browser can open, so the link needs an address of its own, and there is none at first. A group limits it to the people for whom it leads further than a login page.
- **Nothing is asked before the tab is open,** and nothing of a document is kept: every answer is made for the user who asks and forbids caches to keep it. Nextcloud's cache holds the names, the colors of the tags and the definitions of the custom fields for ten minutes, as it holds the names for the search.
- **A Paperless without answer rests with the search** ([0018](0018-rest-the-search-after-a-request-without-answer.md)): the tab waits 5 seconds at most, says that Paperless is away, and the next one says so at once.

## Consequences

- After an update, nobody's tab holds a value that their search result doesn't; a unit test, the end-to-end tests and the contract tests compare the two.
- The app has one more route that every user may call. It takes the ID of a file and tells the caller nothing that the search wouldn't.
- The tab looks like Nextcloud by its variables, not by its components, so a redesign of Nextcloud may need a look at `css/sidebar.css`. The end-to-end tests open the tab in every supported version, on a laptop and on a phone.
- A Nextcloud whose sidebar reads another registry than that of `@nextcloud/files` 4 shows no tab, as it shows no action in the menu; the check of the coming Nextcloud tells early.
