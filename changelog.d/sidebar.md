### Features

- **See in Files what Paperless knows about a document:** the details of its file have a new tab, **Paperless**, with the title, the date, the correspondent and the type of the document, and a button that finds similar ones. It shows to whoever finds the document in the search, and nothing that the search doesn't show them already. A file that only has a number such as `[P412]` in its name reveals nothing. Administrators can turn the tab off in the settings.
- **Everything about the document, if you want that:** administrators can let the tab also show the tags in their colors, the archive serial number and the custom fields, such as an amount or a due date. This is off until you turn it on, since everybody who can open the file then reads them. For the custom fields, the Paperless account of the search needs the permission View for Custom Fields; the settings say when it lacks it, and a search account that you create with one click while this is on gets it.
- **A link into Paperless** for those who have an account there: enter the address of Paperless in the browser, and a group if not everybody should see the link, and the tab has **Open in Paperless**.
- For scripts, `occ paperless_unified_search:setup` has the options `--document-tab`, `--document-tab-complete`, `--public-url` and `--link-group`.

### Bug fixes

- **Find similar documents in Paperless works with the keyboard:** Enter on a document in the dialog opened the file from whose menu you came. Now it opens the document that you chose.
