### Features

- **More than one list on the dashboard:** keep up to five searches of your own there side by side, such as your unpaid bills, what is new in the inbox and what belongs to the next tax return. Under **Personal settings → Paperless**, **Add a list** gives you the next one, and after a save each list names the first documents that it finds. The search that you saved before stays your first list.
- **The notes of a document in Files:** administrators can let the tab **Paperless** also show the notes that people wrote on the document in Paperless, the newest first, with their dates and, where the Paperless account of the search may view users, their authors. This is a switch of its own and off until you turn it on, also where the tab shows the tags and the custom fields already, since everybody who can open the file then reads them. For scripts, `occ paperless_unified_search:setup` has the option `--document-tab-notes`.
- **Links by the archive serial number show the file, too:** the QR code on a paper leads to an address such as `https://paperless.example.com/asn/1287`. Pasted into Talk or a note, its preview now shows the file in Nextcloud to everyone who can open it, as a link to the page of the document does. Everyone else sees the link as before and doesn't learn whether a document has that number.

### Bug fixes

- **Notifications about new documents ask Paperless less:** the saved searches of a disabled account went to Paperless with every batch of new documents, although nobody could get the notification. Now they wait until the account is enabled again.
