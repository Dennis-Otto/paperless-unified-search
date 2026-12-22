### Bug fixes

- **Users with tags who find nothing:** when the account of the API token may not view tags in Paperless, the settings, `occ` and the overview now say that the users whom Paperless Sync lets see only the documents with some tags find no document at all. Before, they only said that results show without tags.
- **Search problems on a phone:** the error of a problem stands below what to do about it, no longer squeezed under the word *Error*.
- **Tags that a user may see:** a line of Paperless Sync with broken characters, as `occ config:app:set` may have stored it, no longer lifts the limit of every user with tags.
