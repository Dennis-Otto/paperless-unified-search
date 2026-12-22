### Features

- **Your unpaid bills on the dashboard:** the new widget **My Paperless search** lists the documents that a search of yours finds and that you can open, the latest first. Enter the search, such as `tag:unpaid`, and a title for the list, such as *Unpaid bills*, under **Personal settings → Paperless**, and add the widget to your dashboard with **Customize**. The search goes to Paperless whenever the dashboard shows the list; administrators turn it off together with **Let users include Paperless in all their searches**.
- **Why doesn't jamie see document 412?** Enter the marker of its file, `[P412]`, in **Try a search** of the settings, or as the term of `occ paperless_unified_search:search --explain`, and the answer is about that document alone: you no longer need a term that finds it. The marker finds its document in the search, the smart picker and the API as well, for whoever can open it.
- **For your monitoring,** `occ paperless_unified_search:check --json` writes what the check finds as one object: whether the search can show documents, the version of Paperless or the code of the failure, how many documents have a file and which don't, and since when searches fail.
- **A mistyped Team folder or external storage:** `occ paperless_unified_search:trusted-mounts` and `check` warn about a trusted mount that the archive account sees nothing of, such as `team:33` in place of `team:3`. Before, the search found nothing there without a word.

### Bug fixes

- **Find similar documents in Paperless** says when the search in Paperless doesn't work right now, and offers another try, instead of saying that there is no similar document.
- **Notifications about new documents** go on after you set up a new Paperless at the same address, or restore one from an older backup. Before, none came until its IDs passed the highest one of the old Paperless.
- The German description in the App Store calls the settings of the administrators as Nextcloud does, *Administrationseinstellungen*.
