---
description: "Why a link to a document in Paperless shows its file in Nextcloud in the preview of the link, such as in Talk or a note, to whoever can open it, and stays the link that it was for everyone else, whatever Nextcloud's cache holds."
---

# Show the file of a link into Paperless, and nothing to whoever can't open it

- Status: accepted, amended by [0641](0641-the-same-rule-for-numbers-notes-and-further-lists.md)
- Date: 2026-12-23

## Context

Whoever has an account in Paperless finds a document there and passes on the address of its page. In a conversation or a note of Nextcloud, that link is useless to most readers, who have no account, although they could open the same document as a file. Nextcloud shows previews of links: it asks the reference providers of the apps, in their order, whether they take a link, and the first that does makes the preview. The app has such a provider already, for the smart picker, which took no link so far, as the links of the picker lead to files, which Nextcloud previews itself.

A preview is a new way to ask about a document by its number. Someone who writes the links from 1 to 1000 into a note must not learn which of them Paperless has. And Nextcloud keeps a preview for an hour in a cache that serves all users, under a key that the provider names: a key that is too wide hands the preview of one reader to the next, and one that lasts too long shows it after the share was taken back.

## Options

Which links the app takes:

1. **Every link to a document in Paperless,** with an answer for those who may see it and none for the others. Simple, but the others then see another link than without the app, a plain one in place of what Nextcloud makes of any web page.
2. **Only a link whose document the reader may see.** For everyone else, the app isn't there.

What the key of Nextcloud's cache holds:

1. **The user,** as Nextcloud's own preview of a file does, which also drops its previews when a file or a share is deleted. The app would have to follow every event that takes access away: shares, groups, Team folders, tags, owners in Paperless.
2. **The user and a stretch of time,** such as ten minutes. A preview outlives the access by as much.
3. **The user and what the preview shows.** Nextcloud asks for the key before it looks into the cache, so the app has to find out each time what the reader may see.

## Decision

Option 2 for the links, option 3 for the key.

- **The address of the settings says which links are meant,** the one that the link of the tab uses ([0638](0638-show-the-document-of-a-file-in-the-sidebar-of-files.md)). Without it, the app takes no link. The scheme, the host, the port and the folder have to match, so a look-alike host gets nothing.
- **The same code decides as for a hit and for the tab.** `DocumentDetails` looks for a file of the reader that stands for the document, first without Paperless, then with the owner and the tags that Paperless names. The preview has what a result of the search has, and nothing of what the administrators let the tab show on top: a preview is seen in passing, by whoever reads along.
- **For everyone else, nothing changes.** The provider doesn't take the link, whether the document isn't shared with the reader, isn't in Paperless, or Paperless doesn't answer. Nextcloud shows it as any link. Paperless isn't even asked, but where a file with the number in its name could still belong to the owner of the document, and there both cases take the same requests. A public page has no reader whose files could count, so the provider takes no link there.
- **The key is made anew for every request,** from the reader and a hash of the preview. Whatever the cache holds, it can only give back what this reader would get now. That costs one search of the file cache and one small request to Paperless for each preview, once in a request. A browser asks for the preview of a link once an hour at most, and only a reader with a file reaches Paperless at all.
- **The preview opens the file,** not Paperless, as every other way of the app to a document. The link itself still leads to Paperless.

## Consequences

- An administrator who enters the address for the link of the tab gets the previews with it. They show nobody more than the search does, so there is no switch of their own.
- Nextcloud lets the browser keep an answer about a link for an hour. After a share is taken back, the reader who had just seen the preview may see it in that browser until then, as with every preview of Nextcloud. The app can't change that, and [the security design](../security.md) says so.
- A preview is as slow as Paperless, 5 seconds at most, and rests with the search while Paperless doesn't answer ([0018](0018-rest-the-search-after-a-request-without-answer.md)): the link then shows as any other.
- The end-to-end tests ask as five readers in turn, also after a share was taken back, and the contract tests as two with a real Paperless.
