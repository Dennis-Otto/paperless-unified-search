### Bug fixes

- **Notifications about new documents** no longer miss a document. When Paperless Sync lets a user see only the documents with some tags, it writes their copy after the file of the archive account; when the job ran in between, that user never heard about the document. Now it waits for the copy, for an hour at most. And when Paperless works on several documents at once, one that it finishes after a later one now counts as new too.
- **Fewer requests to Paperless** on a Nextcloud without a memory cache, and in cron where only the web has APCu: a search over several pages asked Paperless for its users, its tags and the same names again for each page, and the job of the notifications for each user. Now one search, and one run of the job, asks for each of them once.
- **Saving another Paperless server** removes the stored API token before it stores the new address. Should the save fail halfway, the new server never gets the token of the old one.
- After you save a working API token, **New in Paperless** on the dashboard asks Paperless at once, instead of saying for up to a minute more that Paperless can't be reached.
