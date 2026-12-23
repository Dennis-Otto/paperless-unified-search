# Changelog

All notable changes to this project are documented in this file.

## Unreleased

## [1.15.0](https://github.com/Dennis-Otto/paperless-unified-search/compare/v1.14.0...v1.15.0) (2026-12-23)

### Features

- **The documents of a saved view show in the search, too:** Paperless Sync can give a user the documents of a saved view of Paperless, such as an accountant those of the tax return. That user now finds exactly these documents: in the search, on the dashboard, in the notifications, in the tab **Paperless** in Files and behind links into Paperless. Before, they found nothing that only the view gave them. A document shows once Paperless Sync has put its copy into the user's files, and what an excluded tag keeps back stays hidden. **Try a search** says why a document doesn't show to such a user. The Paperless account of the search needs no new permission.

### Changes

- **The button that saves the settings is always in view,** with the result of the last action beside it. A new installation needs only the first two parts of the page, and since the page got more of them, the button was three screens further down. **Disconnect** now stands with the connection.

### Bug fixes

- **A tag with a new name shows its documents at once:** when someone renames a tag in Paperless that a user may see, the next run of Paperless Sync writes the new name into its setting. For up to ten minutes after that run, this user found no document at all.

## [1.14.0](https://github.com/Dennis-Otto/paperless-unified-search/compare/v1.13.0...v1.14.0) (2026-12-23)

### Features

- **More than one list on the dashboard:** keep up to five searches of your own there side by side, such as your unpaid bills, what is new in the inbox and what belongs to the next tax return. Under **Personal settings → Paperless**, **Add a list** gives you the next one, and after a save each list names the first documents that it finds. The search that you saved before stays your first list.
- **The notes of a document in Files:** administrators can let the tab **Paperless** also show the notes that people wrote on the document in Paperless, the newest first, with their dates and, where the Paperless account of the search may view users, their authors. This is a switch of its own and off until you turn it on, also where the tab shows the tags and the custom fields already, since everybody who can open the file then reads them. For scripts, `occ paperless_unified_search:setup` has the option `--document-tab-notes`.
- **Links by the archive serial number show the file, too:** the QR code on a paper leads to an address such as `https://paperless.example.com/asn/1287`. Pasted into Talk or a note, its preview now shows the file in Nextcloud to everyone who can open it, as a link to the page of the document does. Everyone else sees the link as before and doesn't learn whether a document has that number.
- **A link into Paperless shows the file to everyone:** people with an account in Paperless pass on links such as `https://paperless.example.com/documents/412/details`, which the others can't open. Now the preview of such a link, in Talk, Text and the apps that write with Text, such as Notes, shows the file in Nextcloud to everyone who can open it, with the title, date, correspondent and type of the document; a click opens the file. Everyone else sees the link as before and doesn't learn whether the document exists. It works once an administrator enters the **Address of Paperless in the browser** in the settings.
- **Custom fields that link other documents** show in the tab **Paperless** in Files, where the administrators let it show the custom fields: as links to the files of those documents that you can open. The others aren't mentioned.

### Bug fixes

- **Notifications about new documents ask Paperless less:** the saved searches of a disabled account went to Paperless with every batch of new documents, although nobody could get the notification. Now they wait until the account is enabled again.
- **The settings keep what you type while the connection is tested.** The answer of the test replaced it. Now your change stays in its field, and the page says that it isn't saved yet.

## [1.13.0](https://github.com/Dennis-Otto/paperless-unified-search/compare/v1.12.0...v1.13.0) (2026-12-23)

### Features

- **See in Files what Paperless knows about a document:** the details of its file have a new tab, **Paperless**, with the title, the date, the correspondent and the type of the document, and a button that finds similar ones. It shows to whoever finds the document in the search, and nothing that the search doesn't show them already. A file that only has a number such as `[P412]` in its name reveals nothing. Administrators can turn the tab off in the settings.
- **Everything about the document, if you want that:** administrators can let the tab also show the tags in their colors, the archive serial number and the custom fields, such as an amount or a due date. This is off until you turn it on, since everybody who can open the file then reads them. For the custom fields, the Paperless account of the search needs the permission View for Custom Fields; the settings say when it lacks it, and a search account that you create with one click while this is on gets it.
- **A link into Paperless** for those who have an account there: enter the address of Paperless in the browser, and a group if not everybody should see the link, and the tab has **Open in Paperless**.
- For scripts, `occ paperless_unified_search:setup` has the options `--document-tab`, `--document-tab-complete`, `--public-url` and `--link-group`.

### Bug fixes

- **Find similar documents in Paperless works with the keyboard:** Enter on a document in the dialog opened the file from whose menu you came. Now it opens the document that you chose.

## [1.12.0](https://github.com/Dennis-Otto/paperless-unified-search/compare/v1.11.0...v1.12.0) (2026-12-23)

### Features

- **The settings say at a glance how the search stands:** whether Paperless answers right now, which version it is and how many documents its account may view, with whom the archive is shared, and whether searches work. Below, the page is in parts for the connection, the archive and what users can do, **Try a search** comes right after them, and longer explanations fold up.
- **A failed test leads to the field to correct,** with the message right below it. For an address of your local network, one click on **Allow it and test again** does what the message asks for.
- **Accounts by their names:** **Archive account** and **Try a search** suggest the accounts of Nextcloud as you type, so you no longer need to know their IDs.
- **From an empty search to your documents in two clicks:** in Nextcloud 35, the gear beside **More from connected services** in the search led to an empty page. Now you find **Always search my Paperless documents** there. The settings also name that button as your Nextcloud does, instead of a switch that Nextcloud 35 no longer has.
- **My Paperless search on the dashboard** says after a save what it finds, so you see at once whether you wrote the search right. The fields for searches have examples in your language and a link to what you can search for.
- **The search finds words inside longer ones:** `Rechnung Zahnarzt` also finds the *Zahnarztrechnung*, and `zahnar` finds something while you are still typing, as in the search field of Paperless. These documents come behind those that contain your words as they are. It needs Paperless-ngx 3; searches with a field, a quote or a wildcard stay as exact as before.
- **A result says why it is one:** when its title doesn't contain what you searched for, as for *Scan_20250314*, the line below it shows the words that Paperless found right after the date and the correspondent, and begins just before them. Before, they came last, where neither a phone nor a computer had room for them.

### Bug fixes

- A mistyped name of a Docker service is named as such when the network takes long to look it up, instead of *Paperless did not answer in time*.
- After a save with another archive account, the settings show how that account shares its files; before, they showed the shares of the one before until you reloaded the page.
- **Try a search** no longer shows a green tick when the user finds none of the documents, and below the result it explains only the reasons that occur in it.

## [1.11.0](https://github.com/Dennis-Otto/paperless-unified-search/compare/v1.10.0...v1.11.0) (2026-12-23)

### Features

- **Your unpaid bills on the dashboard:** the new widget **My Paperless search** lists the documents that a search of yours finds and that you can open, the latest first. Enter the search, such as `tag:unpaid`, and a title for the list, such as *Unpaid bills*, under **Personal settings → Paperless**, and add the widget to your dashboard with **Customize**. The search goes to Paperless whenever the dashboard shows the list; administrators turn it off together with **Let users include Paperless in all their searches**.
- **Why doesn't jamie see document 412?** Enter the marker of its file, `[P412]`, in **Try a search** of the settings, or as the term of `occ paperless_unified_search:search --explain`, and the answer is about that document alone: you no longer need a term that finds it. The marker finds its document in the search, the smart picker and the API as well, for whoever can open it.
- **For your monitoring,** `occ paperless_unified_search:check --json` writes what the check finds as one object: whether the search can show documents, the version of Paperless or the code of the failure, how many documents have a file and which don't, and since when searches fail.
- **A mistyped Team folder or external storage:** `occ paperless_unified_search:trusted-mounts` and `check` warn about a trusted mount that the archive account sees nothing of, such as `team:33` in place of `team:3`. Before, the search found nothing there without a word.

### Bug fixes

- **Find similar documents in Paperless** says when the search in Paperless doesn't work right now, and offers another try, instead of saying that there is no similar document.
- **Notifications about new documents** go on after you set up a new Paperless at the same address, or restore one from an older backup. Before, none came until its IDs passed the highest one of the old Paperless.
- The German description in the App Store calls the settings of the administrators as Nextcloud does, *Administrationseinstellungen*.

## [1.10.0](https://github.com/Dennis-Otto/paperless-unified-search/compare/v1.9.0...v1.10.0) (2026-12-22)

### Features

- The dashboard widget **New in Paperless** stays current while the dashboard is open, such as when it is the start page of your browser: it looks for new documents every five minutes, without a reload of the page. All open dashboards together still ask Paperless at most once a minute.

### Bug fixes

- **Users with tags who find nothing:** when the account of the API token may not view tags in Paperless, the settings, `occ` and the overview now say that the users whom Paperless Sync lets see only the documents with some tags find no document at all. Before, they only said that results show without tags.
- **Search problems on a phone:** the error of a problem stands below what to do about it, no longer squeezed under the word *Error*.
- **Tags that a user may see:** a line of Paperless Sync with broken characters, as `occ config:app:set` may have stored it, no longer lifts the limit of every user with tags.
- **Try a search** and `occ paperless_unified_search:search` now treat a term such as `like:[P412]` as the search does: they list the documents similar to document 412 only for a user whom document 412 shows to. For anyone else, whose search finds nothing, they said that the similar documents show; now they say that nothing shows and why document 412 doesn't, such as *Not shared with jamie*. `--json` and the answer of `POST /settings/try` name that document in `hiddenSource`.
- A saved search for notifications such as `like:412` brings one only to a user who may see document 412, as in the search: the documents similar to one tell something about it.
- The summary of the shares of the archive account counts two users, groups or teams with the same display name as two, not as one, and a warning about a team whose name Nextcloud doesn't tell names its ID instead of a blank.
- The dashboard widget **New in Paperless** no longer says that Paperless can't be reached, or that you can open none of its newest documents, when it is the files in Nextcloud that could not be read: it says so.
- `occ paperless_unified_search:search` says *Paperless found no document for "…"* instead of "0 of the 0 above show" when Paperless finds nothing.

## [1.9.0](https://github.com/Dennis-Otto/paperless-unified-search/compare/v1.8.3...v1.9.0) (2026-12-22)

### Features

- **Every document without a file:** `occ paperless_unified_search:check --all` names each document of Paperless that has no file in Nextcloud, not only the first ten. The check also names the files whose document Paperless no longer shows, such as one that was deleted there, which it only counted before.

### Bug fixes

- **Notifications about new documents** no longer miss a document. When Paperless Sync lets a user see only the documents with some tags, it writes their copy after the file of the archive account; when the job ran in between, that user never heard about the document. Now it waits for the copy, for an hour at most. And when Paperless works on several documents at once, one that it finishes after a later one now counts as new too.
- **Fewer requests to Paperless** on a Nextcloud without a memory cache, and in cron where only the web has APCu: a search over several pages asked Paperless for its users, its tags and the same names again for each page, and the job of the notifications for each user. Now one search, and one run of the job, asks for each of them once.
- **Saving another Paperless server** removes the stored API token before it stores the new address. Should the save fail halfway, the new server never gets the token of the old one.
- After you save a working API token, **New in Paperless** on the dashboard asks Paperless at once, instead of saying for up to a minute more that Paperless can't be reached.
- **A shared folder whose name holds braces,** such as `{Taxes}`, no longer stops the setup check of the administration overview with an error. The overview now shows the name of each shared folder as it is written.
- **Saved searches:** what you type while Nextcloud saves the searches of your notifications stays in the field instead of being replaced by the answer, and the page says that it isn't saved yet.
- **Similar documents:** the dialog of **Find similar documents in Paperless** shows the name of a file as it is, also one such as `Costs <2026> & more [P412].pdf`, whose `<2026>` was missing. It no longer calls the error page of a proxy the maintenance mode of Nextcloud, and the keyboard stays in the dialog after **Show more** and **Try again**.
- **Search problems:** when **Clear history** fails, the settings scroll to the message that says why.
- **Languages:** the formal German of a notification addresses you as *Sie*, the warning of the overview about an archive shared with write permission reads right in English and German, and Dutch, French, Spanish and Chinese have a few better words.

## [1.8.3](https://github.com/Dennis-Otto/paperless-unified-search/compare/v1.8.2...v1.8.3) (2026-12-21)

### Bug fixes

- From Paperless-ngx 3.6.2 on, Paperless sends the words of a note only to an account that may view notes. A result that only its note matched, such as for `notes:transfer`, then showed without those words, since neither the account that the settings create nor the one that the documentation recommended could view notes. **Create the search account and save** and `occ paperless_unified_search:setup --create-account` now give the new account **View** for **Note**, and the documentation recommends it for an account that you set up by hand. The settings, `occ paperless_unified_search:test` and `check` now warn when the account of the token may not view notes. An account that you set up before keeps its permissions: in Paperless, open **Users & Groups**, edit the account, such as `nextcloud-search` or `nextcloud`, tick **View** for **Note** under **Permissions**, save, and then select **Test connection and save** again.

## [1.8.2](https://github.com/Dennis-Otto/paperless-unified-search/compare/v1.8.1...v1.8.2) (2026-11-18)

### Bug fixes

- After an update to Paperless-ngx 3.5, a Paperless that sets `PAPERLESS_URL` answers only the host name of that URL. When Nextcloud reaches it under another name, such as `http://paperless:8000`, the test of the connection, `occ` and the search problems now say that Paperless does not accept the host name of its URL and how to fix it: add the name to `PAPERLESS_ALLOWED_HOSTS` of Paperless and restart it. Before, they said only that Paperless answered with an error and to try again later. The new code of the settings route is `disallowed_host`.
- On Paperless-ngx before 2.20.13, a search for documents similar to one that Paperless doesn't have now finds nothing, as on newer versions, instead of failing as a problem of the search: the app read the answer of Paperless twice, and Nextcloud hands it out only once.

## [1.8.1](https://github.com/Dennis-Otto/paperless-unified-search/compare/v1.8.0...v1.8.1) (2026-11-17)

### Bug fixes

- The demo of the README starts again: PostgreSQL 18 stopped at once, since it keeps its data in a folder of its own, and the demo installs Paperless Sync 1.10.0, whose copies reach the archive on Nextcloud 35.0.3 again. A demo that you set up with PostgreSQL 17 can't be read by PostgreSQL 18; remove it with `docker compose -f demo/compose.yaml down --volumes` and run `bash demo/seed.sh` again.

## [1.8.0](https://github.com/Dennis-Otto/paperless-unified-search/compare/v1.7.0...v1.8.0) (2026-11-13)

### Features

- The archive can now live in a Team folder, or in an external storage that is mounted for several users or groups, such as the media folder of Paperless mounted read-only for a group. Such a mount has no account of its own that owns its files, so until now its documents never showed in the search. Name it with `occ paperless_unified_search:trusted-mounts team:3 external:7`, a Team folder by its ID and an external storage by its mount ID, and each user who may only read a file there finds its document in the search, on the dashboard and in notifications. A user who may write there sees none of its documents, since they could have named a file after any document: *Try a search* and `occ paperless_unified_search:search --explain` say so, the settings list the trusted mounts below the shares, and `occ paperless_unified_search:check` says that it can't count their files. Trust only a mount that nobody but the synchronization writes; see decision 0019.
- The administration settings can be changed while Paperless doesn't answer: when the test of the connection fails and a connection is stored, **Test connection and save** still saves the archive account, **Always include Paperless in global search**, **Let users include Paperless in all their searches** and **Let users ask for notifications about new documents**, and keeps the stored URL, API token and **Paperless runs in my local network**. So you can turn off a search that every user sends to Paperless exactly while it is down, slow or being moved; the message says what failed and what was saved, in the colour of a warning. `occ paperless_unified_search:setup` does the same and still exits with 1.
- **Find similar documents in Paperless** in the menu of a file in Files whose name carries the marker of a document, such as `[P412]`: it shows the documents that Paperless finds similar to that one, as the search term `like:412` finds them, in a dialog with the preview and the title of each, and a click opens the file. No term to type, and no need to turn on **Search connected services** first.
- While Paperless is down, all of Nextcloud stays responsive: after a search request that gets no answer at all, because Paperless doesn't answer in time, refuses the connection or its name doesn't resolve, the searches of the next 30 seconds, of every user, show no Paperless documents without asking Paperless, instead of each holding a PHP worker of Nextcloud for up to 10 seconds per keystroke. This matters most with *Always include Paperless in global search* or the personal switch on, where every search of Nextcloud asks Paperless. An answer of Paperless with an error starts no rest, the failure is in *Search problems* as before, and **Test connection and save** or `occ paperless_unified_search:test` ends the rest at once when Paperless answers the test. Without a distributed memory cache, every search asks Paperless, as before.
- **Search problems** in the administration settings now says in the column **Error** what failed and what to do, in the language of the administrator and in the words of the test of the connection, such as *Paperless did not answer in time*, for a request to Paperless that failed, also one that Paperless never answered, as in an outage, or that only its second try answered. The kind and the message of the error stay below it, as they are, for a bug report. Problems recorded before the update, and those of finding the files in Nextcloud, show the error alone, as before.
- A user whom Paperless Sync lets see only the documents with some tags now reads which tags those are at the top of the section **Paperless** of their personal settings, such as *Your administrator lets you find only the documents that have one of these tags in Paperless: Robin, Household.*, so that a search that comes back empty for another document no longer looks broken. The section shows for such a user even when the administrators let users choose neither of its settings.
- A notification about one new document now says which of your saved searches found it, such as *Found by your saved search: tag:unpaid*, so that you can tell why it came and which search to correct when one finds too much. It names the first of your searches that found the document, in the order in which you saved them; a document that only **Every new document that I can open** brought names none, and notifications that went out before the update read as they did.

### Bug fixes

- A user who can open only a small part of a large archive, such as their own documents or a shared folder, now finds their documents for a common word such as *invoice* even when more than 100 documents of others rank in front of them: while a search has found no result yet, it goes through up to 500 hits of Paperless instead of 100, within the same 3 seconds. The FAQ explains what a search does when even more documents of others rank first.
- The dashboard widget **New in Paperless** no longer stays empty for a user whose documents are not among the 25 that Paperless added last, such as after someone else imported many documents at once: while it has found fewer documents that you can open than it shows, it looks at the next 25, up to the 100 newest of everyone, and where Paperless Sync gives each owner an archive, also at the 25 newest documents that your own user of Paperless owns. The common case still costs one request to Paperless a minute for all users; each further page is kept for a minute as well, and after 5 seconds the widget asks for no further page, so a slow Paperless keeps nobody waiting much longer than before. The FAQ and the reference say what remains: documents of yours that are older than all of these show in the search, not in the widget.
- A saved search for notifications about new documents that Paperless can't read, such as the range of dates that isn't complete in `created:[2026 to`, is no longer saved with a success message: **Save** in the personal settings checks each new search with Paperless once and refuses such a search with the number of its line, which it selects, so that you can correct it instead of waiting for notifications that never come. When Paperless doesn't answer, or answers a search with an error, the searches are saved and the page says that they could not be checked. For searches saved before, the log line about refused searches of the background job now names the users whose searches they are.
- One saved search that Paperless can't answer in time, such as a wildcard that takes too long, no longer stops the notifications about new documents of every user while it is the only saved search, or while every saved search fails. Whether Paperless is down, the job now decides from its request for the new documents, which holds no saved search: the searches that fail find nothing in that run, and everybody else, those who asked for every new document as well, gets their notifications. The warning about failed searches in the log now names the users whose searches they are, without the searches, so that an administrator can tell them.
- The documentation website shows the icon of Paperless Unified Search as its logo and its browser tab icon, in place of the theme's stock book.
- A file that the archive account, or the owner of a document, shares on its own still stands for its Paperless document when a recipient renames it to a name without the marker, such as `Invoice [P5].pdf` to `Invoice.pdf`, as it does when the new name carries another marker.
- The history of the search problems hides a search term only where the message holds it as a word of its own: a search for `time` or `error` no longer turns a timeout into "Operation …d out" or "cURL … 28". The API token still goes wherever it stands.
- The settings say which files stand for Paperless documents with the per-user archives of Paperless Sync: those of the archive account and of each document's owner, not of the archive account alone.
- The documentation says that the app registers one background job, for the notifications about new documents, which need Nextcloud's background jobs to run; that it needs Paperless-ngx 2.16 or newer; that **Disconnect** also deletes the progress of those notifications; and that every release carries SBOMs as SPDX and CycloneDX and the `THIRD_PARTY_NOTICES.md`.
- Paperless-ngx 3 no longer computes and sends the IDs of every matching document with each page of each search, the newest documents of the dashboard and each check: once Paperless names version 10 of its API, as every 3.x does, the app asks for that version instead of version 9, in which Paperless adds that list to every answer. For a common word in a large archive, the list was far longer than the 25 hits that the search asked for, and the web search asks while you type. Paperless-ngx 2 is still asked for version 9. `occ paperless_unified_search:check` reads the IDs that it compares with the files from the pages of the documents then.
- A Paperless that refuses version 10 of its API after it named it, as a Paperless newer than the app may one day, now says that Paperless Unified Search needs an update, instead of telling you that Paperless is older than 2.16. When Paperless refuses one version, **Test connection and save** and `occ paperless_unified_search:test` ask once for the other, so a Paperless that was updated or restored from an older backup connects again; the set-up of the search account does the same.
- The background job of the notifications about new documents no longer writes into the configuration of the apps every five minutes when nothing changed, which emptied Nextcloud's cache of that configuration for all apps each time, also on a server where nobody asks for notifications: a run without news writes nothing, the moment of the last answer of Paperless alone is stored at most once an hour, and a pause deletes the progress of the job only where one is stored.
- A search for the documents similar to one, such as `like:[P412]`, now answers only a user who may see that document: one who can open a file of it, as a result needs one, and, when Paperless Sync lets them see only the documents with some tags, with one of those tags. Anyone else finds nothing, as for a document that Paperless doesn't have, because the order of the similar documents told something about a document that they may not see. The search asks Paperless for that document with one more short request first.
- A Paperless that stops answering while the notifications about new documents ask it, as it may while it takes in new documents, no longer keeps the background job waiting for each saved search of every user, ten seconds each: after three saved searches in a row without an answer, such as a timeout or a failed connection, or a minute after the first saved search without an answer, the run stops asking and waits as after any other failure. The documents keep waiting, and the next run asks again. One search that is too expensive for Paperless to answer in time still stops nobody else's notifications.
- The answer of a search no longer depends on the Paperless documents that the searching user can't open: a page of results is followed by another only when the search found a further result that the user may open, and an answer without results is the same however many documents of others match. The cursor of the next page is sealed with a key of your Nextcloud and works only for the user and the search that got it; a cursor handed out before the update finds no further results, and searching again starts from the first page. A user who can open few of the hits of a term may now see the results end earlier, after about 100 hits of other documents; a more precise term or the date filter brings later documents into reach.

## [1.7.0](https://github.com/Dennis-Otto/paperless-unified-search/compare/v1.6.2...v1.7.0) (2026-11-10)

### Features

- A user whom Paperless Sync lets see only the documents with some tags of Paperless, in its setting *Tags that a user may see*, now finds only those documents, in the search, the smart picker, on the dashboard and in the notifications, also through a share of the archive that shows more, and through the copies that Paperless Sync writes into their own files. *Try a search* and `occ paperless_unified_search:search --explain` name a document without one of their tags *not tagged*, and the settings list the users with tags. Every other user, and every installation without such a line, sees what it saw before.

## [1.6.2](https://github.com/Dennis-Otto/paperless-unified-search/compare/v1.6.1...v1.6.2) (2026-11-10)

### Bug fixes

- **The job that opens the pull request of the demo animation reaches GitHub alone.** It holds the private key of the release app, whose token may write the contents of the repository, yet Harden-Runner only recorded where it connected. Now it blocks every host but GitHub's API, `github.com` and the receiver of the artifacts, the hosts that its runs reached, and it runs without `sudo` and Docker, which could lift the block. It and the four weekly jobs that open issues now also stop when Harden-Runner doesn't block, as in GitHub's outage of 8 November 2026, instead of reaching every host.
- **A save of the settings shows the names of correspondents, types and tags at once.** When Paperless refused the list of correspondents, types or tags to the account of the API token, the search didn't ask for it again for ten minutes, also after the account got **View** for **Tag** and the settings were saved, in the browser or with `occ paperless_unified_search:setup`. Now a save asks anew, as it does for the users of Paperless, and another token, such as the one of a search account that the settings create, no longer shows the names that the token before it was given.

## [1.6.1](https://github.com/Dennis-Otto/paperless-unified-search/compare/v1.6.0...v1.6.1) (2026-11-09)

### Bug fixes

- **The Traditional Chinese listing in the App Store uses the words of Nextcloud for Taiwan:** it called the credentials manager of Nextcloud, which keeps the API token, 認證資訊管理器, and now 憑證管理器, as Nextcloud and Paperless Sync name it, and a client of the search API 客戶端 instead of 用戶端, as Nextcloud writes it. The translation check now finds such a slip by itself, as it does for Paperless Sync: a word of Simplified Chinese in the Traditional Chinese texts, such as 日誌 or 用戶, with the word of Taiwan, and a dash written as one — or with spaces in either Chinese, which `node scripts/check-l10n.mjs --write` now writes anew as ——.
- **Create the search account and save works with Paperless-ngx 2 on SQLite.** Paperless-ngx 2 with its default database, SQLite, updates the documents of a change of permissions in a task of its own and fails every further change while that task runs, with the error *database is locked* in its log. The one-click set-up of the search account then stopped at random with *Paperless answered with an error (HTTP 400)*. The set-up now changes the correspondents, document types and tags before the documents, and makes a change that Paperless failed again after a pause, up to five times within a quarter of a minute. `occ paperless_unified_search:setup --create-account` does the same.
- **The weekly jobs that open issues reach GitHub's API alone.** The four jobs that open, update or close the issues *A supported Nextcloud release breaks the app*, *Paperless-ngx breaks the app*, *The coming Nextcloud breaks the app* and *The demo breaks* hold a token that may write issues, yet Harden-Runner only recorded where they connected. Now it blocks every host but `api.github.com`, the one that their runs reached, and they run without `sudo` and Docker, which could lift the block. The GitHub CLI of the end-to-end tests and of the demo no longer sends telemetry to GitHub either.
- **The search finds each user's own documents with Paperless Sync's Each user, those they own or may view in Paperless too.** Paperless Sync gives the owner of each document a copy in that mode as well, and the search now counts it by the same rules as with Each user, those they own in Paperless. Only the copies for the users who may only view a document still don't count, and the warning in the settings, `occ` and the overview now says just that, as decision 0014 records.
- **`occ paperless_unified_search:check` counts the files in each user's own folders.** When Paperless Sync gives each user the documents that they own, the coverage now counts a file of the user of each document's owner, as the search does, instead of the archive account alone, and the check fails when not one document has a file in either place.
- **The files of the owners count at once after the account may view users.** Once you give the account of the API token View for Users, saving the settings again, with the same token, or running `occ paperless_unified_search:check` lets the search read the users of Paperless right away, instead of after ten minutes.
- **A question without an answer no longer asks for View for UI Settings.** When Paperless doesn't answer in time what the account of the API token may do, `occ paperless_unified_search:check` says to run it again, and the overview keeps the warnings of the last test. When Paperless refuses to say, the check still asks for View for UI Settings, and the overview forgets the warnings of an earlier test, such as one about a Superuser that the account no longer is.

## [1.6.0](https://github.com/Dennis-Otto/paperless-unified-search/compare/v1.5.0...v1.6.0) (2026-11-08)

### Features

- The administration settings create the Paperless account of the search with one click: below the API token, **No token yet? Create the search account in Paperless** takes the API token of a superuser of Paperless, which is used for this alone and never stored or logged, adds the user `nextcloud-search`, which may only view, and saves the settings with its token. Two choices, both on at first, let it view each new document with a workflow and add it to the permissions of the documents, correspondents, document types and tags that Paperless has, without taking away anyone else's. `occ paperless_unified_search:setup --create-account` does the same in scripts. An empty form now starts with the Paperless URL of Paperless Sync and its choice of the local network.
- The search finds the documents that Paperless Sync writes into each user's own files, with **Who gets the documents** set to **Each user, those they own in Paperless**: a file of the user whom Paperless Sync gives the owner of a document in Paperless stands for that document, besides the files of the archive account, in the search, on the dashboard, in the notifications and in the smart picker, also for others who may only read it through a share. A file renamed after a document of another owner still stands for none, and **Try a search** and `occ paperless_unified_search:search --explain` call it *Owned in Paperless by another user*. The search learns the usernames of the owners from Paperless, so the account of the API token needs **View** for **User**: the search account that the settings create gets it, and the settings, `occ` and the overview warn about an account without it. With **Each user, those they own or may view in Paperless**, the search still shows only the files of the archive account, and the settings still warn.

### Bug fixes

- When Paperless Sync gives each user their own archive, with **Who gets the documents** set to **Each user, those they own or may view in Paperless**, the search shows none of the documents in those archives, and nothing said so. Now the settings warn below the archive account, also after each test of the connection, and so do **Try a search**, `occ paperless_unified_search:check`, `occ paperless_unified_search:setup` and the overview of the administration settings: the search shows only the files of the archive account, such as the documents without an owner in Paperless. Each links a new entry of the troubleshooting guide, in English and German, with what you can do.

## [1.5.0](https://github.com/Dennis-Otto/paperless-unified-search/compare/v1.4.0...v1.5.0) (2026-11-07)

### Features

- **Traditional Chinese:** the search, its results, the widget *New in Paperless* on the dashboard, the personal and the administration settings and the warnings of the overview now speak Traditional Chinese to accounts set to *正體中文（臺灣）*, in the words that Nextcloud and Paperless-ngx use in Taiwan, such as *搜尋已連結的服務* for **Search connected services**, *檔案* and *關聯方*, and the same words as Paperless Sync, its companion, for the archive, the marker and the API token. The listing in the App Store has a summary and a description in Traditional Chinese too. The texts were drafted with the help of an AI and reviewed against their English source: native speakers are welcome to correct them, as [Translate](https://dennis-otto.github.io/paperless-unified-search/translate.html) shows. Accounts set to *正體中文（香港）* still read the app in English.

## [1.4.0](https://github.com/Dennis-Otto/paperless-unified-search/compare/v1.3.0...v1.4.0) (2026-11-03)

### Features

- **Simplified Chinese:** the search, its results, the widget *New in Paperless* on the dashboard, the personal and the administration settings and the warnings of the overview now speak Simplified Chinese to accounts set to *简体中文*, with the words that Nextcloud itself uses there, such as *搜索已连接的服务* for **Search connected services**, and the same words as Paperless Sync, its companion, for the archive, the marker, the API token, correspondents, document types and tags. The listing in the App Store has a summary and a description in Simplified Chinese too. The texts were drafted with the help of an AI and reviewed against their English source: native speakers are welcome to correct them, as [Translate](https://dennis-otto.github.io/paperless-unified-search/translate.html) shows.

## [1.3.0](https://github.com/Dennis-Otto/paperless-unified-search/compare/v1.2.0...v1.3.0) (2026-11-01)

### Features

- **Notifications about new documents:** nothing told you when a letter of the tax office arrived in Paperless, so you had to search again and again. Now, under **Personal settings → Paperless**, **Notify me about new documents** lets each user save up to 10 searches in the syntax of Paperless, such as `correspondent:"tax office"` or `tag:unpaid`, or ask for every new document that they can open. A background job looks every five minutes, and Nextcloud sends each user one notification with links to the files, on the web and to the apps for phones, as soon as the file has arrived and only when the user can open it. Paperless gets one short request per run, and one more per distinct saved search only when a new document has its file. Administrators decide with **Let users ask for notifications about new documents**, or `--new-document-alerts` of `occ paperless_unified_search:setup`; until they do, it is on only where Nextcloud has a memory cache.
- **Find the documents similar to one:** Paperless's *More like this*, which finds the other letters of a case, now works from Nextcloud. Search for `like:[P412]`, with the marker that you see in the file name, or for `like:P412` or `like:412`, in the global search, in the smart picker or through the API: the results are the documents most similar to that one whose files you can open, without the document itself, with the date filter and every page of results. An ID that Paperless doesn't know, or of a document that its account may not view, finds nothing and is no problem of the search; *Try a search* in the settings and `occ paperless_unified_search:search` say so. Before Paperless-ngx 2.20.13, Paperless doesn't check whether its account may view that document, so one that it may not view still finds similar documents, of those that its account may view.
- **More fields of Paperless's search, documented:** the table under *Search like in Paperless* now also shows `title:`, `content:`, `asn:`, `notes:`, `path:`, `custom_fields:` and `original_filename:`, and says that `owner:` works in Paperless-ngx 2 alone. The contract tests check every row against real Paperless-ngx 2 and 3.
- **Tags in the results and on the dashboard:** most Paperless archives are sorted by their tags, such as *unpaid*, *tax 2026* or *warranty*, but a result showed only the date, the correspondent and the type, so two invoices of the same correspondent looked the same although one was *paid* and the other *unpaid*. Now each result of the search and each document of *New in Paperless* on the dashboard shows up to two of its tags after its type, then how many more it has, such as *Aug 12, 2026 · Northstar Energy · Bill · unpaid · tax 2026 · +1*. The tag of the inbox, which Paperless gives every new document, never shows. One request names the tags of a whole page, and Nextcloud keeps their names for ten minutes, as it does for correspondents and types, and *Try a search* in the settings lists the tags of each document too. Give the Paperless account of the search **View** for **Tag** as well: until then the results show without tags, as before. `occ paperless_unified_search:check` warns at once that the account may not view tags, and the settings and the administration overview warn from the next test of the connection, so test it again after the update.

### Bug fixes

- **A warning when results lack correspondents, types or tags:** Paperless applies the permissions of each object to correspondents, types and tags too, so an account that may view them still sees no name of one that another user owns, such as an administrator who added it in the web interface. Results and the dashboard then showed no correspondent, no type and no tag, without a word. The test of the connection now compares what the 25 newest documents name with what the account can see, and warns in the settings, in `occ` and in the overview, with what to change.
- **Pictures of the Paperless side of the set-up:** the guide now shows the dialogs of the account, the workflow, the permissions of correspondents and types and the API token, each light and dark, and the READMEs the dialog of the account.
- **The demo runs again:** `bash demo/seed.sh` stopped with *Wrong path, file/folder does not exist* right after Paperless Sync, since Paperless Sync 0.4.0 only queues a run that a request starts. The demo now runs it with `occ paperless_sync:run` and shares the archive once it is written.

## [1.2.0](https://github.com/Dennis-Otto/paperless-unified-search/compare/v1.1.1...v1.2.0) (2026-10-25)

### Features

- **Always search your own Paperless documents:** Nextcloud switches *Search connected services* off on every page that loads, so Paperless results disappeared until you found the switch again. Now each user can select **Always search my Paperless documents** under *Personal settings → Paperless*, and every search of their own includes Paperless from the next page on, without the switch; nobody else’s searches change. Administrators no longer have to choose between sending every term of every user to Paperless and asking everyone to turn the switch on again: they keep *Always include Paperless in global search* for everybody, or turn off the new **Let users include Paperless in all their searches** (on by default, also `occ paperless_unified_search:setup --no-personal-always-search`), which hides the choice and ignores what users chose.
- **French, Spanish and Dutch:** the search, its results, the widget *New in Paperless* on the dashboard, the personal and the administration settings and the warnings of the overview now speak French, Spanish and Dutch to accounts set to these languages, with the words that Nextcloud itself uses there, such as *Rechercher dans les services connectés*, and the listing in the App Store has a summary and a description in each. The texts were drafted with the help of an AI: native speakers are welcome to correct them, and the new page [Translate](https://dennis-otto.github.io/paperless-unified-search/translate.html) shows how, and how to add a language.
- **A warning about a token that may do too much, or too little:** most people paste the API token of their own Paperless account, a superuser, and the test of the connection said that it succeeded; whoever got hold of that token could change and delete every document. Now **Test connection and save**, `occ paperless_unified_search:setup`, `test` and `check` ask Paperless what the account of the token may do, and the settings show a warning below the token, `occ` a line and the administration overview a warning, with what to change, when the account is a superuser or an admin of Paperless or may add, change or delete documents. They also warn when it may not view correspondents or document types, whose names the results then lack. The token is still saved, and the search works as before. Paperless tells this only to an account that may view its UI settings, so give the Paperless account of the search **View** for **Documents**, **Correspondents**, **Document Types** and **UI Settings**, as the documentation now says.
- **The demo shows itself at work:** *Try it in three minutes* in the README and the guide of the demo now show an animation recorded from the real Paperless-ngx and Nextcloud of `bash demo/seed.sh`: jamie searches for *invoice* and opens the home insurance renewal, which only Paperless finds by its text. `bash scripts/screenshots.sh --demo` records it again from a running demo, the same pixels from every fresh demo, and the weekly run of the demo opens a pull request with a new recording when the demo looks different.

### Bug fixes

- **Only the archive shared read-only counts:** a file of the archive account stands for a document only for a user who may only read it. Before, whoever could write into a folder of the archive account, through a share with write permission, could give a file there the marker of any document, such as `Copy [P999].pdf`, and see the title and the excerpt of document 999. If Paperless documents disappear from your search after the update, the archive account shares their folder with you with write permission: ask your administrator to share it read-only. `occ paperless_unified_search:search --explain` and **Try a search** call such a document *writable*.
- **See how the archive is shared:** the settings show below the archive account with how many users, groups and teams it shares its files and how many public links it has, such as *Shared read-only: 1 user, 2 groups.*, and warn about each share that allows changes, with its path and its recipient. `occ paperless_unified_search:check` lists the same, and the overview of the administration settings warns until every share is read-only.

### Performance

- **A lighter home page with an animation you can pause:** the home page of the website loaded the animation of the search as a GIF of almost 400 KB, which looped without end and started on a list of files without a single Paperless result. It now plays a video of about a quarter of that size, which you can pause, in the light or the dark theme of the website. It starts on the Paperless results, in a frame, and shows only that picture when your system asks for less motion; on a phone, the search on a phone takes its place. The screenshots below it no longer move the page as they load, and every PNG is about a quarter smaller, without a changed pixel. The README shows the animation in the dark theme of GitHub too.

## [1.1.1](https://github.com/Dennis-Otto/paperless-unified-search/compare/v1.1.0...v1.1.1) (2026-10-19)

### Bug fixes

- **The archive account of Paperless Sync 0.3:** with no archive account of its own, the app takes the account that Paperless Sync writes the archive with again. Paperless Sync 0.3.0 stores it in a way that the app didn't read, so the search showed no Paperless documents at all, and the settings, `occ` and the overview said that Paperless Sync names no account.

## [1.1.0](https://github.com/Dennis-Otto/paperless-unified-search/compare/v1.0.1...v1.1.0) (2026-10-17)

### Features

- **Dashboard:** the widget *New in Paperless* lists the newest Paperless documents that you can open, each with the preview of its file, the day that Paperless added it, its correspondent and its type, and opens a document's file in Files. Paperless gets one request a minute for the dashboards of all users.
- **Try it in three minutes:** `bash demo/seed.sh` starts a real Paperless-ngx and a real Nextcloud in Docker on your own machine, gives Paperless five synthetic documents, sets up Paperless Sync and this app, and ends with a search that finds the documents, so you can see the app at work without touching your own servers. `demo/README.md` says what to try.

## [1.0.1](https://github.com/Dennis-Otto/paperless-unified-search/compare/v1.0.0...v1.0.1) (2026-10-17)

### Fixed

- **The checks before a push no longer commit into the repository that runs them.** `bash scripts/check.sh` tests the scripts of the end-to-end tests in throwaway Git repositories. When `GIT_DIR` was set, as Git sets it for the hook before a push in a worktree and as an agent sets it for a worktree in a container, those tests made their commits in the repository that ran them instead: `git init` rewrote its configuration, such as `core.filemode`, and its branch got a commit "The base branch" by `E2E <e2e@example.com>`. Now the tests clear these variables of Git before their first `git`, and `scripts/check-project.sh` runs them with `GIT_DIR` set to a repository of their own and fails if they change its commits, branches, configuration or checkout.

## [1.0.0](https://github.com/Dennis-Otto/paperless-unified-search/compare/v0.5.1...v1.0.0) (2026-10-14)

### Added

- **Search results show a preview of the document, its date in your language, its correspondent and its type.** Every Paperless result had the same icon of the app and its date as Paperless writes it, such as 2026-08-12, so documents were hard to tell apart at a glance. Now each result shows the preview of its file, or the icon of its type, as the results of *Files* do, and below its title the date in your language, such as *Aug 12, 2026* or *12.08.2026*, the correspondent and the type of the document, and the words around your term. A search that found the term only in a note, such as `notes:transfer`, shows the words of the note. The names of correspondents and types cost one request to Paperless per kind and are kept for ten minutes; the account of the API token needs the permission to view them, and without it the results show without the names. Text of a document in angle brackets, such as `<GmbH>`, now shows as `< GmbH>`, so that no part of a result can act as HTML.
- **Set up and test the app with occ, see its health in the administration overview, and ask occ why a document doesn't show for a user.** Ansible, Docker and other scripts now connect the app without a browser: `occ paperless_unified_search:setup --url=… --token-stdin` tests the connection and saves the settings as *Test connection and save* does, and takes the API token from the standard input or an environment variable, never from the command line. `occ paperless_unified_search:test` tests the connection for monitoring, and `occ paperless_unified_search:check` also checks the archive account and counts how many Paperless documents have a file, such as 1,180 of 1,234. When a user doesn't find a document that Paperless finds, `occ paperless_unified_search:search jamie invoice --explain` names the reason for each one: its file isn't shared with jamie, it belongs to another account, or no file has its marker yet. And *Administration settings → Overview* now warns when the search shows no Paperless documents, for a token that can't be decrypted, a missing archive account or a search that keeps failing, with a link to the settings of the app.
- **The date filter of Nextcloud's search now narrows Paperless results by document date.** Picking a span such as *Last 30 days* or a custom range in Nextcloud's search left the Paperless results out of the filtered list, under *Partial matches* and searched without the dates, so an invoice of last month could not be told from all the others. Now Paperless finds only the documents whose date lies within the span, counted in whole days in your timezone, and the results stay in the filtered list. Scripts and AI assistants that use Nextcloud's search API narrow the results the same way with `since` and `until`.
- **Try a search in the settings shows why a Paperless document is or isn't shown to a user.** Administrators of a managed Nextcloud without a shell could not answer the most common question, "why don't I see this document?": the search leaves out a document without a file that the user can open, without a trace. Now *Try a search* at the end of *Administration settings → Paperless Unified Search* searches Paperless as the user you name and lists the first 20 documents with their IDs and titles, each shown or with its reason: not shared with the user, not a file of the archive account, or no file with its marker such as `[P412]`, the same answers as `occ paperless_unified_search:search --explain`. It shows the titles alone, never the content or the files of the documents, and the audit log of the app *Auditing / Logging* (`admin_audit`) records which administrator tried a search as which user, whatever the log level.

### Changed

- **The app asks Paperless for version 9 of its API, and needs Paperless-ngx 2.16 or newer.** So far, the app took whatever version of its API Paperless answered in by default, which a new release of Paperless raises, as Paperless-ngx 3 did, and a new version may change what a field holds, as version 9 did with the date of a document. Now every request names version 9, which Paperless-ngx 2.16 and newer and every Paperless-ngx 3 speak, so a new release of Paperless can no longer change the results unnoticed: tests against real Paperless-ngx 2.20 and 3.x check every week and with every new release of Paperless that the fields, dates and excerpts of the search stay as the app reads them. A Paperless older than 2.16 answers HTTP 406; *Test connection and save* and `occ paperless_unified_search:test` then say that Paperless is older than 2.16 and that updating Paperless-ngx fixes it.
- **The first stable version, 1.0.0.** The app now does what it was built for: the full-text search of Paperless-ngx in the search of Nextcloud and in its smart picker, narrowed by the date filter, with a preview, the date, the correspondent and the type of each document, set up and explained with occ and with *Try a search* in the settings, and documented for administrators from the installation to the troubleshooting. From now on, a release that asks more of your server, such as a newer Nextcloud, PHP or Paperless-ngx, or that changes the occ commands of the app in a way that breaks a script, is a new major version, so that an update within 1.x never needs more than the update itself.

### Fixed

- **A search that is still being typed in Paperless's advanced syntax finds the documents of its words in Paperless 3.** Since 0.5.1, Paperless 3 gets such a search, such as `invoice created:[2026 to`, in its simple mode, but with the unfinished range of dates, which no document matches, so it found nothing, as tests against a real Paperless-ngx 3.3 showed. Now the simple mode gets only the plain words, such as `invoice`, and finds their documents while you finish typing the range.

## [0.5.1](https://github.com/Dennis-Otto/paperless-unified-search/compare/v0.5.0...v0.5.1) (2026-10-14)

### Fixed

- **A search that is still being typed in Paperless's advanced syntax no longer shows as a failed search, and a Paperless that hangs no longer makes every search wait twice.** Paperless 3 refuses a query that it can't parse yet, such as `created:[2026 to` while you type the range of dates, and the search showed nothing for it while *Search problems* in the settings filled up with failed searches that were none, pushing real problems out of the list. Now such a search finds the documents of its words in the simple search of Paperless 3, and neither it nor a page past the last result shows up as a problem. A request that waited in vain for a Paperless that accepts connections but doesn't answer, as while it consumes documents or rebuilds its index, was sent a second time, so every keystroke waited 20 seconds and Paperless got every request twice; now only a request that never reached Paperless is tried again. During an outage, also one that comes and goes, *Search problems* notes a failure at most once in 30 seconds, with every problem still counted; a search term with letters such as *ä* is now left out of its messages also where they are capitals, such as *Ä*; and the requests tell Paperless and its proxies the real version of the app instead of 0.1.
- **The test of the connection says what went wrong, in your language.** Saving the settings answered every failure with the same English sentence, "Could not connect to Paperless. Check the URL, API token, and Nextcloud outbound connection policy.", and logged nothing, whether Paperless refused the token, the path was wrong, the host didn't resolve, Nextcloud refused a local address or didn't trust the certificate. Now the message names the cause and what to correct, such as a refused token, a wrong address, a blocked local address or an untrusted certificate, and the log of Nextcloud has the error, without the token. Every message of the settings is now translated, and the app speaks formal German to accounts set to *Deutsch (Förmlich: Sie)*, which saw it in English so far; its description on the *Apps* page no longer addresses them informally either.
- **The settings page shows clear, coloured feedback, keeps *Disconnect* off until something is configured, and works on phones.** In maintenance mode, as during every upgrade, or behind a proxy whose Nextcloud didn't answer, saving showed the whole HTML page of the error as its message, and a lost connection showed "Failed to fetch". Now each of them, and an expired session, gets one short sentence in your language. A failed first save no longer turns on *Disconnect*, which then wiped the URL you had typed, and after a save the URL field shows the URL as it was stored. Success and error messages have their colours in the light and the dark theme again, which Nextcloud's grey had covered, and an icon, so that they don't rest on colour alone. All fields are equally wide, each checkbox stands in front of its label, the problems of the search are readable cards on a phone, the icon of the section no longer turns pink when it is active, and screen readers read the hints of the token and of *Always include Paperless in global search* with their fields.

## [0.5.0](https://github.com/Dennis-Otto/paperless-unified-search/compare/v0.4.1...v0.5.0) (2026-10-13)

### Added

- **Find a Paperless document by its text from the smart picker in Talk, Text, Deck and Mail and insert a link to it.** Type `/` in Text or Collectives, or open the smart picker in Talk, Deck or Mail, choose *Paperless documents* and search as in Nextcloud's search: the picker lists the documents whose file you can open and inserts the link to the file you pick. Everyone who can open that file sees its preview; anyone else sees only the bare link. Your term reaches Paperless only after you chose *Paperless documents* in the picker.
- **A Paperless in your local network or in Docker works with one switch, without lowering Nextcloud's protection for other apps.** Nextcloud refuses addresses such as `192.168.1.20` or the name of a Docker service, and so far only `allow_local_remote_servers` in `config.php` helped, which lifts that protection for every app and every URL that users enter. Select *Paperless runs in my local network* in the settings, and Nextcloud reaches this Paperless, and nothing else, at such an address; without it, saving now says that this switch is missing instead of only that the connection failed. The Paperless URL may now also name a Docker service with an underscore, such as `http://paperless_ngx:8000`, or an internationalized name. If you set `allow_local_remote_servers` for Paperless, first select the switch and save, and only then remove it from `config.php`.

### Fixed

- **Paperless results no longer go missing in the web search when documents you can't open rank first, and *Load more results* works.** The search asked Paperless for exactly as many documents as Nextcloud wanted to show, 5 in the web search, and then left out those whose file you can't open: when the first five were all such documents, Nextcloud showed no Paperless results at all, however many further down you could open, and with only some of them it never offered *Load more results*. The search now goes on through the next pages of Paperless until the page of results is full, up to 100 documents or 3 seconds per search, and the Nextcloud apps page through the results without repeating or skipping one.
- **Changing the Paperless server asks for the API token again.** Saving the settings with a new URL and a blank token sent the stored token to the new server, so whoever could use the session of an administrator could collect it with a server of their own, or read it on its way over plain HTTP. The stored token now goes only to the server it was saved for, with the same scheme, host and port, and never to another server: for another one, the settings ask for the token again, and the token field says so as soon as the URL changes. Another path on the same server keeps the stored token.
- **The settings page and the search keep working when the stored token can no longer be decrypted.** After a move or a restore of Nextcloud with another secret in `config.php`, the settings page failed to open, so the token couldn't even be entered again, and every search failed. Now the page says that the token can't be decrypted and asks for it again, and until then the search shows no Paperless documents.
- **An archive account typed in another case finds its files.** Nextcloud accepts `Archive` for the account `archive`, but the search then showed no Paperless documents, also when Paperless Sync named its account so. The settings now store the account as Nextcloud spells it, the search finds the files in either case, and the settings warn when the archive account doesn't exist.

### Changed

- **Searches answer faster and transfer far less data from Paperless.** Paperless sent the whole OCR text of every document it found, with its notes and permissions, often hundreds of kilobytes per document, although a result shows only its title, its date and an excerpt; the search now asks Paperless only for what a result shows. And the files of the documents of a page are now found with one search in Nextcloud instead of one per document, each of which read the names of all files of the user. A file that can't be read now leaves out only its own result instead of all of them.
- **Saving the settings and *Disconnect* ask for the password.** As for Nextcloud's own settings of this kind, they ask for the password of the administrator when it wasn't confirmed in the last 30 minutes.

## [0.4.1](https://github.com/Dennis-Otto/paperless-unified-search/compare/v0.4.0...v0.4.1) (2026-10-12)

### Fixed

- **The settings stand right below those of Paperless Sync.** In the navigation of the administration settings, *Flow* came between the sections of Paperless Sync and Paperless Unified Search when both apps are installed. The section of the app now has the priority of Paperless Sync, so that both stand together.

## [0.4.0](https://github.com/Dennis-Otto/paperless-unified-search/compare/v0.3.0...v0.4.0) (2026-10-09)

### Added

- **The settings keep a history of the problems of the search.** Under *Search problems*, the administration settings now count the failed searches and the requests to Paperless that only their second try answered, and list the latest 20 of them, newest first, with the time, the step, the error and how long it took, along with the last failed search and since when searches work again. A request that its second try saves no longer goes unnoticed, so problems of the connection show before searches fail. The history leaves out the API token, the search term and the query of every URL.

### Changed

- **Saving the settings keeps the history.** Only *Disconnect* and the new button *Clear history* forget it. The history replaces the last failed search of version 0.3.0.

## [0.3.0](https://github.com/Dennis-Otto/paperless-unified-search/compare/v0.2.1...v0.3.0) (2026-10-08)

### Added

- **The settings show the last failed search.** A failed search shows the users no Paperless documents and no error, and some hosters of managed Nextcloud don't let administrators read the log of Nextcloud. The administration settings now show when the last search failed, whether it failed asking Paperless or looking for the files in Nextcloud, with the kind of error, its message and how long it took, and since when searches work again. The message leaves out the API token, the search term and the query of every URL. Saving the settings and *Disconnect* forget it.

### Fixed

- **A request to Paperless without an answer gets a second try.** When a request to Paperless gets no answer at all, because the name of its host doesn't resolve or the connection fails or times out, the app sends it once more before the search gives up. Such failures often pass within a moment. An answer of Paperless, whatever its status, gets no second try.

## [0.2.1](https://github.com/Dennis-Otto/paperless-unified-search/compare/v0.2.0...v0.2.1) (2026-10-08)

### Fixed

- **The icon of the app shows its magnifier in the dark theme too.** Next to every Paperless result and in the menu of the administration settings, the dark magnifier of the icon disappeared on a dark background, so that only a white dot remained. A white edge now keeps it visible in either theme.

## [0.2.0](https://github.com/Dennis-Otto/paperless-unified-search/compare/v0.1.12...v0.2.0) (2026-10-08)

### Changed

- **The settings have a section of their own.** The administration settings now list *Paperless Unified Search* as a section of its own with the app's icon, as Paperless Sync does, instead of placing the form under *Additional settings*.

## [0.1.12](https://github.com/Dennis-Otto/paperless-unified-search/compare/v0.1.11...v0.1.12) (2026-10-08)

### Fixed

- **Only the files of the archive account count.** A search result now comes only from a file that belongs to the archive account, the Nextcloud account that owns the synchronized files: the user sees a document when that account shares its file with them. A file that only carries a marker such as `[P123]` in its name no longer counts. With Paperless Sync installed, its account is the archive account; otherwise enter it under *Archive account* in the settings. Without an archive account, the search shows no Paperless documents.

## 0.1.11 - 2026-10-07

### Fixed

- Saving and resetting the administration settings no longer fails with empty request URLs when Nextcloud renders the settings page before it has loaded the app ([#25](https://github.com/Dennis-Otto/paperless-unified-search/issues/25)). The app now declares its routes as attributes on the controller, which Nextcloud 29 and later register for every enabled app.

<!-- Release notes generated using configuration in .github/release.yml at 0d469eb2c8805b7ebdae19c80f23397ba17dfec7 -->

### What's Changed
### Dependencies
* chore(deps): bump anchore/sbom-action from 0.24.2 to 0.24.3 in the actions-routine group across 1 directory by @dependabot[bot] in https://github.com/Dennis-Otto/paperless-unified-search/pull/33
### Fixes
* fix: register the settings routes as attributes by @Dennis-Otto in https://github.com/Dennis-Otto/paperless-unified-search/pull/37
### Other changes
* ci: look after issues with the issue assistant by @Dennis-Otto in https://github.com/Dennis-Otto/paperless-unified-search/pull/36


**Full Changelog**: https://github.com/Dennis-Otto/paperless-unified-search/compare/v0.1.10...v0.1.11

## 0.1.10 - 2026-10-05

<!-- Release notes generated using configuration in .github/release.yml at 7d763d80d0faaad37519aa317a76079479fa91d3 -->

### What's Changed
### Dependencies
* chore(deps): bump nextcloud from 33.0.9-apache to 33.0.9-apache in /tests/e2e by @dependabot[bot] in https://github.com/Dennis-Otto/paperless-unified-search/pull/34


**Full Changelog**: https://github.com/Dennis-Otto/paperless-unified-search/compare/v0.1.9...v0.1.10

## 0.1.9 - 2026-10-05

<!-- Release notes generated using configuration in .github/release.yml at d04c960ee917418d1b90d73a7d9a80409a410f57 -->

### What's Changed
### Dependencies
* chore(deps-dev): bump vimeo/psalm from 6.18.1 to 6.19.1 in the composer-routine group by @dependabot[bot] in https://github.com/Dennis-Otto/paperless-unified-search/pull/31


**Full Changelog**: https://github.com/Dennis-Otto/paperless-unified-search/compare/v0.1.8...v0.1.9

## 0.1.8 - 2026-09-28

<!-- Release notes generated using configuration in .github/release.yml at 998e8c0adf05b310ff805ca4b7dcdbf2f1f28164 -->

### What's Changed
### Dependencies
* chore(deps-dev): bump vimeo/psalm from 6.17.2 to 6.18.1 in the composer-routine group by @dependabot[bot] in https://github.com/Dennis-Otto/paperless-unified-search/pull/26
* chore(deps): bump the actions-routine group with 3 updates by @dependabot[bot] in https://github.com/Dennis-Otto/paperless-unified-search/pull/27
* chore(deps): bump nextcloud from 33.0.9-apache to 33.0.9-apache in /tests/e2e by @dependabot[bot] in https://github.com/Dennis-Otto/paperless-unified-search/pull/29


**Full Changelog**: https://github.com/Dennis-Otto/paperless-unified-search/compare/v0.1.7...v0.1.8

## 0.1.7 - 2026-09-21

<!-- Release notes generated using configuration in .github/release.yml at 11ffe7679b6bd5fb6374c1b4ecbc3a72fe53a98b -->

### What's Changed
### Dependencies
* chore(deps-dev): bump vimeo/psalm from 6.17.0 to 6.17.2 in the composer-routine group by @dependabot[bot] in https://github.com/Dennis-Otto/paperless-unified-search/pull/22
* chore(deps): bump the actions-routine group with 3 updates by @dependabot[bot] in https://github.com/Dennis-Otto/paperless-unified-search/pull/23
### Other changes
* ci: pin Dependabot auto-merge to the inspected commit by @Dennis-Otto in https://github.com/Dennis-Otto/paperless-unified-search/pull/21


**Full Changelog**: https://github.com/Dennis-Otto/paperless-unified-search/compare/v0.1.6...v0.1.7

## 0.1.6 - 2026-09-19

- Publish checked, signed Nextcloud maintenance releases automatically after merged Dependabot updates.
- Generate categorized release notes, with an optional maintainer introduction for manual releases.
- Require successful PR and main checks on the exact release commit, without cancelling other CI runs.
- Resume interrupted GitHub and App Store publication without duplicate versions or replacing public assets.

<!-- Release notes generated using configuration in .github/release.yml at 257c153dbcdd7d8b843010ff14a7375bf88a2367 -->

### What's Changed
### Dependencies
* chore(deps): bump anchore/sbom-action from 0.24.0 to 0.24.2 in the actions-routine group by @dependabot[bot] in https://github.com/Dennis-Otto/paperless-unified-search/pull/12
* chore(deps): bump nextcloud from 33.0.8-apache to 33.0.8-apache in /tests/e2e by @dependabot[bot] in https://github.com/Dennis-Otto/paperless-unified-search/pull/13
* chore(deps): bump nextcloud from 33.0.8-apache to 33.0.8-apache in /tests/e2e by @dependabot[bot] in https://github.com/Dennis-Otto/paperless-unified-search/pull/15
* chore(deps-dev): bump the composer-routine group with 2 updates by @dependabot[bot] in https://github.com/Dennis-Otto/paperless-unified-search/pull/16
* chore(deps): bump the actions-routine group with 3 updates by @dependabot[bot] in https://github.com/Dennis-Otto/paperless-unified-search/pull/17
* chore(deps): bump nextcloud from 33.0.8-apache to 33.0.9-apache in /tests/e2e in the containers-routine group by @dependabot[bot] in https://github.com/Dennis-Otto/paperless-unified-search/pull/18
* chore(deps): bump python from 3.14-alpine to 3.14-alpine in /tests/e2e by @dependabot[bot] in https://github.com/Dennis-Otto/paperless-unified-search/pull/14
### Other changes
* fix: authenticate release PRs with GitHub App by @Dennis-Otto in https://github.com/Dennis-Otto/paperless-unified-search/pull/11
* ci: automate protected dependency releases and recover publication by @Dennis-Otto in https://github.com/Dennis-Otto/paperless-unified-search/pull/19


**Full Changelog**: https://github.com/Dennis-Otto/paperless-unified-search/compare/v0.1.5...v0.1.6

## 0.1.5 - 2026-08-27

- Protect `main` behind required CI, E2E, secret-scan, linear-history, and pull-request rules, including release version commits.
- Add weekly grouped Dependabot updates with protected automatic squash merges for patch and minor changes while keeping major updates subject to maintainer approval.
- Add CodeQL analysis and continuous SPDX SBOM generation.
- Publish detached signatures, SBOMs, and public Sigstore provenance with releases.
- Test Nextcloud 33 and 34 in parallel and document project governance, conduct, and support.

## 0.1.4 - 2026-08-26

- Automate semantic version selection, consistency checks, signing, tagging, and publishing in a single release workflow.
- Build release archives from committed version metadata before atomically publishing the commit and tag.
- Pin GitHub Actions to current immutable Node 24-compatible revisions.
- Add reproducible Docker end-to-end coverage for the real Nextcloud search API, access filtering, trusted-service mode, and browser, iOS, and Android response contracts.
- Verify translation catalogs and production-package boundaries automatically in CI and during releases.
- Document mobile compatibility checks, contribution requirements, and the security support policy.
- Recommend the companion Paperless Sync app for native structured document synchronization.

## 0.1.3 - 2026-08-26

- Open search results inside the official Nextcloud iOS and Android apps.
- Add native Nextcloud file metadata for Android and an iOS deep link while preserving the web viewer route for browsers.
- Add regression coverage for browser, iOS, and Android result links.

## 0.1.2 - 2026-08-26

- Add professional English and German App Store descriptions.
- Add real Nextcloud screenshots for unified search, the PDF viewer, and administration settings.

## 0.1.1 - 2026-08-26

- Add an explicit administrator opt-in to include the trusted Paperless server in every global search without requiring the connected-services switch.
- Keep trusted-service mode disabled by default and document that it applies to every Nextcloud user.

## 0.1.0 - 2026-08-25

- Add Paperless-ngx OCR and full-text results to Nextcloud unified search.
- Open synchronized documents directly in Nextcloud's file viewer.
- Filter results against the current user's accessible Nextcloud files.
- Store the Paperless API token in Nextcloud's server-side credentials manager.
- Add an administrator connection test and configuration page.
- Add automated tests, static analysis, style checks, and secret scanning.
