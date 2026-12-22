### Bug fixes

- **Try a search** and `occ paperless_unified_search:search` now treat a term such as `like:[P412]` as the search does: they list the documents similar to document 412 only for a user whom document 412 shows to. For anyone else, whose search finds nothing, they said that the similar documents show; now they say that nothing shows and why document 412 doesn't, such as *Not shared with jamie*. `--json` and the answer of `POST /settings/try` name that document in `hiddenSource`.
- A saved search for notifications such as `like:412` brings one only to a user who may see document 412, as in the search: the documents similar to one tell something about it.
- The summary of the shares of the archive account counts two users, groups or teams with the same display name as two, not as one, and a warning about a team whose name Nextcloud doesn't tell names its ID instead of a blank.
- The dashboard widget **New in Paperless** no longer says that Paperless can't be reached, or that you can open none of its newest documents, when it is the files in Nextcloud that could not be read: it says so.
- `occ paperless_unified_search:search` says *Paperless found no document for "…"* instead of "0 of the 0 above show" when Paperless finds nothing.
