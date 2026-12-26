---
description: "Search Paperless documents in Nextcloud: in the browser, on a phone, in the smart picker of Talk, Text, Deck and Mail, with the search syntax of Paperless, and from scripts through the API, and see the newest ones on the dashboard."
---

# Search

Paperless documents show in the global search of Nextcloud for every user who can open their files: under **Paperless documents**, after the files, each with its title, its date and the words around the term. Selecting one opens its file in Nextcloud. When Paperless Sync lets you see only the documents with some tags, as [Tags that a user may see](configure.md#tags-that-a-user-may-see) explains, you find only those that carry one of them, and with [a saved view](configure.md#a-user-with-a-saved-view) those that it has put into your files, in the search, the smart picker, the sidebar of Files, on the dashboard and in the notifications.

<figure markdown="span">
  ![Paperless results in Nextcloud's global search](https://github.com/Dennis-Otto/paperless-unified-search/raw/main/screenshots/01-unified-search.png#only-light)
  ![Paperless results in Nextcloud's global search](https://github.com/Dennis-Otto/paperless-unified-search/raw/main/screenshots/01-unified-search-dark.png#only-dark)
  <figcaption>Paperless documents in the search, after the files</figcaption>
</figure>

## Usage

Open Nextcloud's global search, type a term, switch on **Search connected services** and look under **Paperless documents**. In Nextcloud 35, the switch is the button **More from connected services** below the results, also when there are none. Nextcloud turns the switch off again whenever a page loads, so that no term goes to another server without your choice. To skip it, select **Always search my Paperless documents** in your personal settings, as [below](#always-search-your-paperless-documents); an administrator can include Paperless in the search of every user instead, with **Always include Paperless in global search**.

A document without a synchronized file of the archive account stays out on purpose, such as one that is still in the inbox of Paperless and that the synchronization leaves out.

### Always search your Paperless documents

Under **Personal settings → Paperless**, select **Always search my Paperless documents**, and every search of yours asks Paperless without the switch, from the next page that you open. Your search terms then go to the Paperless server of your Nextcloud with every search, also when you look for a file or a contact; the searches of everybody else stay as they are. Clear the checkbox, and the switch decides again. In Nextcloud 35, the gear beside **More from connected services** in the search leads straight to this checkbox.

The section shows once Paperless is connected with an archive account. Administrators can turn off **Let users include Paperless in all their searches** in the administration settings: the checkbox then disappears, and the search ignores what users chose until it is on again. While **Always include Paperless in global search** is on, every search includes Paperless anyway, and the section shows the checkbox ticked and greyed out.

<picture>
  <source media="(prefers-color-scheme: dark)" srcset="images/diagrams/when-a-search-asks-paperless.dark.svg">
  <img src="images/diagrams/when-a-search-asks-paperless.svg" alt="When a search asks Paperless: As a page of Nextcloud loads, its search asks the app whether Paperless is a connected service for the user who signed in. While an administrator includes Paperless in every search of every user, it is not, and every search asks Paperless. Otherwise, while the administrators let users choose, a user who selected Always search my Paperless documents in the personal settings has every search of their own ask Paperless. Everybody else finds Paperless documents only with the switch Search connected services, which Nextcloud turns off again on every page that loads.">
</picture>

### Narrow the results by date

Pick a span in the date filter of Nextcloud's search, such as **Last 30 days**, **This year** or a custom range, and the Paperless results show only documents whose date in Paperless lies within it, the date that Paperless shows for the document, not the day it was added or synchronized. The span counts in whole days in your timezone: *Last 30 days* picked in Berlin on September 30 finds the documents dated September 1 to September 30. Paperless filters the documents itself, so a narrow span still finds the matching documents further down the ranking, and the results stay in Nextcloud's filtered list instead of *Partial matches*.

<figure markdown="span">
  ![The section Paperless of the personal settings of Jamie: at its top the tags whose documents Jamie may find, below them Always search my Paperless documents, selected and saved, Notify me about new documents with two saved searches, and My Paperless searches on the dashboard with the lists Unpaid bills for tag:unpaid and Tax 2026](https://github.com/Dennis-Otto/paperless-unified-search/raw/main/screenshots/13-personal-settings.png#only-light)
  ![The section Paperless of the personal settings of Jamie: at its top the tags whose documents Jamie may find, below them Always search my Paperless documents, selected and saved, Notify me about new documents with two saved searches, and My Paperless searches on the dashboard with the lists Unpaid bills for tag:unpaid and Tax 2026](https://github.com/Dennis-Otto/paperless-unified-search/raw/main/screenshots/13-personal-settings-dark.png#only-dark)
  <figcaption>The section Paperless of the personal settings</figcaption>
</figure>

<figure markdown="span">
  ![The search for invoice with Search connected services switched on and the date filter set to the custom range from 7/1/2026 to 7/31/2026: Paperless documents lists the home insurance renewal of Jul 21, 2026 and the internet invoice of Jul 3, 2026, but not the electricity invoice of August, and Files finds none of the files, which were added later](https://github.com/Dennis-Otto/paperless-unified-search/raw/main/screenshots/12-date-filter.png#only-light)
  ![The search for invoice with Search connected services switched on and the date filter set to the custom range from 7/1/2026 to 7/31/2026: Paperless documents lists the home insurance renewal of Jul 21, 2026 and the internet invoice of Jul 3, 2026, but not the electricity invoice of August, and Files finds none of the files, which were added later](https://github.com/Dennis-Otto/paperless-unified-search/raw/main/screenshots/12-date-filter-dark.png#only-dark)
  <figcaption>The search narrowed to July 2026 with a custom range. <em>Files</em> filters by the day a file last changed, so it finds none of the files of this demo, which were added later.</figcaption>
</figure>

### What a result shows

Each result shows the preview of its file, as the results of *Files* do, or else the icon of the type of the file. Below its title, a line names the date of the document in your language, such as *Aug 12, 2026* in English and *12.08.2026* in German, its correspondent, its type and up to two of its tags, such as *Bill · unpaid · tax 2026*, and then the words around the term that Paperless found. Two invoices of the same correspondent thus tell at a glance which one is *paid*.

Nextcloud shows only the start of that line. So when neither the title nor these names hold the words that you searched for, as for a scan with the title *Scan_20250314*, the words around the term come right after the date and the correspondent: *Mar 14, 2025 · Dr. Summer — … send you the following invoice of your dentist … — Bill · unpaid*. They begin just before the place in the document that shows the most of your words.

When only a note of the document matched, as for `notes:transfer`, the line shows *Note:* and the words of the note, which Paperless-ngx 3.6.2 and newer send only when the account of the token may view notes.

<picture>
  <source media="(prefers-color-scheme: dark)" srcset="images/diagrams/what-a-result-shows.dark.svg">
  <img src="images/diagrams/what-a-result-shows.svg" alt="What a result shows: The search of Paperless-ngx sends the title of document 412, its date 2026-08-12, the IDs of its correspondent and its type, 3 and 1, of its tags, 1, 2 and 3, and the words around the term. Paperless names correspondent 3 Northstar Energy, type 1 Bill and tags 2 and 3 unpaid and tax 2026; tag 1 is the inbox, which no result shows. It takes one request per kind for all documents of the page, which the app keeps for ten minutes, and a result shows up to two tags, then how many more there are, such as +2. The file of the document in Nextcloud gives the preview, when Nextcloud draws previews of its type, or else the icon of the type, as the search of files shows them. The result shows that picture, the title Electricity invoice - August 2026, and below it Aug 12, 2026 · Northstar Energy · Bill · unpaid · tax 2026 — Invoice E-2026-0812. Total due 84.30 EUR by September 2, with the date in the language of the user, such as 12.08.2026 in German.">
</picture>

- **Preview.** Nextcloud draws previews of images and office documents, but of PDF files only once an administrator turns them on, as its [documentation of previews](https://docs.nextcloud.com/server/latest/admin_manual/configuration_files/previews_configuration.html) describes. Until then a result shows the icon of PDF files, as the results of *Files* do.
- **Correspondent, type and tags.** Paperless sends them as numbers. The app asks for their names, with one request for each kind, and keeps them for ten minutes, so a name changed in Paperless shows within ten minutes. When the account of the API token may not view them, or those that another user owns, the results show without them, the search works as before, and the settings warn. Once the account may view them, save the settings again, and the names show at once.
- **Up to two tags.** A result shows the first two tags of its document in the order that Paperless sends them, then how many more it has, such as *unpaid · tax 2026 · +2* for a document with four. It never shows the tag of the inbox, which Paperless gives every new document until someone has looked at it, and which says nothing about the document.
- **Text.** The words around the term come as Paperless marks them up, and the result shows them as plain text. Text of a document in angle brackets, such as `<GmbH>`, shows with a space after `<`, as `< GmbH>`, so that no part of a result can ever act as HTML.

### In Talk, Text, Deck and Mail

Nextcloud's smart picker finds Paperless documents too, wherever you write: type `/` in Text or Collectives, or open the smart picker in a conversation of Talk, a card of Deck or a message of Mail. Choose **Paperless documents**, search, and pick a result: the picker inserts the link to its file. Everyone who can open that file sees its preview; anyone else sees only the link.

Nextcloud 35.0.3 and 35.0.4 show the preview of a PDF in Text without its height, as an empty line with the menu **⋮**. That is a fault of Nextcloud's own preview: **Open in new tab** in that menu opens the file, and **Text only** shows the link in place of the line.

The picker searches through the same provider as Nextcloud's search, so it lists the same documents. It asks Paperless once you have chosen **Paperless documents** and typed a term, without the switch **Search connected services**: choosing it is the same consent.

<figure markdown="span">
  ![The smart picker in a note of Text: under Paperless documents, the search for invoice lists the electricity invoice, the home insurance renewal and the internet invoice](https://github.com/Dennis-Otto/paperless-unified-search/raw/main/screenshots/07-smart-picker.png#only-light)
  ![The smart picker in a note of Text: under Paperless documents, the search for invoice lists the electricity invoice, the home insurance renewal and the internet invoice](https://github.com/Dennis-Otto/paperless-unified-search/raw/main/screenshots/07-smart-picker-dark.png#only-dark)
  <figcaption>The smart picker in a note of Text</figcaption>
</figure>

<figure markdown="span">
  ![The note of Text after picking the electricity invoice: the inserted link shows the PDF of the invoice](https://github.com/Dennis-Otto/paperless-unified-search/raw/main/screenshots/08-smart-picker-link.png#only-light)
  ![The note of Text after picking the electricity invoice: the inserted link shows the PDF of the invoice](https://github.com/Dennis-Otto/paperless-unified-search/raw/main/screenshots/08-smart-picker-link-dark.png#only-dark)
  <figcaption>The link that it inserts shows the file</figcaption>
</figure>

### Links to documents in Paperless

People with an account in Paperless pass on the address of a document from their browser, such as `https://paperless.example.com/documents/412/details`, which nobody else can open, or a QR code on a paper leads there by its archive serial number, as `https://paperless.example.com/asn/1287`. Once your administrator [names the address of Paperless](configure.md#links-to-documents-in-paperless), the preview of such a link shows the file in Nextcloud. Talk shows it by itself, below the message. In Text, and so in Notes, Collectives and the descriptions of Deck, click the link to see its preview, or choose **Show link preview** in the menu **⋮** there, for a link on a line of its own, and the preview stays in the text:

<figure markdown="span">
  ![A link to a document in Paperless in a note of Text, and below it its preview: the electricity invoice with its date, its correspondent and its type, and the address of its file in Nextcloud](images/link-preview.png#only-light)
  ![A link to a document in Paperless in a note of Text, and below it its preview: the electricity invoice with its date, its correspondent and its type, and the address of its file in Nextcloud](images/link-preview-dark.png#only-dark)
  <figcaption>The link leads into Paperless, its preview to the file in Nextcloud</figcaption>
</figure>

- **For whoever can open the file,** by the rules of the search: the preview has the title, the date, the correspondent and the type of the document, and opens its file in Nextcloud. It needs no account in Paperless.
- **For everyone else, the link is as before,** also on a public page. Nothing says that Paperless has a document with that number, or that somebody else sees a preview.
- **After a file is shared or its share taken back,** Nextcloud answers accordingly the next time that it is asked. A browser that has just shown the link may show it as before for up to an hour, as it keeps the preview of every link.

### In the sidebar of Files

Open the details of a document's file in Files, with **Details** in its menu, and select the tab **Paperless**: it shows what Paperless knows about the document, its title, its date, its correspondent and its type, as a result of the search does. **Find similar documents** leads to [the documents most similar to it](#find-similar-documents).

<figure markdown="span">
  ![The tab Paperless in the sidebar of Files](images/files-sidebar.png#only-light)
  ![The tab Paperless in the sidebar of Files](images/files-sidebar-dark.png#only-dark)
  <figcaption>The electricity invoice in Files, and what Paperless knows about it</figcaption>
</figure>

- **More, where your administrator lets it:** the tab can also show every tag of the document in its color, its archive serial number and its custom fields, such as an amount, a due date or links to other documents, of which you see those whose files you can open, its notes with their authors and dates, and a link that opens the document in Paperless, for people with an account there. [The tab in the sidebar of Files](configure.md#the-tab-in-the-sidebar-of-files) says how.
- **For the files of the archive:** the tab comes with every file whose name has a number such as `[P412]`, but only a file that the search counts shows its document. For any other one, such as a file that somebody only gave such a name, the tab says that it stands for no document that you can see, whether Paperless has one with that number or not.
- **Paperless isn't asked before you open the tab.** While it can't be reached, the tab says so and offers another try.

### On the dashboard

Add **New in Paperless** to your dashboard with **Customize** at the end of the dashboard. The widget lists the newest documents that Paperless added and that you can open, newest first, without a search. Each shows the preview of its file and, below its title, the day that Paperless added it in your language, its correspondent, its type and up to two of its tags, such as *Sep 3, 2026 · Example Motors · Receipt · warranty*. Selecting one opens its file in Files.

<figure markdown="span">
  ![The dashboard of Jamie with the widget New in Paperless: the car service, the electricity invoice, the home insurance renewal, the internet invoice and the property tax notice, newest first, each with the icon of its PDF file and a line with the day that Paperless added it, its correspondent, its type and its tags, such as Sep 3, 2026 · Example Motors · Receipt · warranty; beside it Unpaid bills](https://github.com/Dennis-Otto/paperless-unified-search/raw/main/screenshots/11-dashboard.png#only-light)
  ![The dashboard of Jamie with the widget New in Paperless: the car service, the electricity invoice, the home insurance renewal, the internet invoice and the property tax notice, newest first, each with the icon of its PDF file and a line with the day that Paperless added it, its correspondent, its type and its tags, such as Sep 3, 2026 · Example Motors · Receipt · warranty; beside it Unpaid bills](https://github.com/Dennis-Otto/paperless-unified-search/raw/main/screenshots/11-dashboard-dark.png#only-dark)
  <figcaption>New in Paperless on the dashboard of Nextcloud</figcaption>
</figure>

<picture>
  <source media="(prefers-color-scheme: dark)" srcset="images/diagrams/the-newest-documents-on-the-dashboard.dark.svg">
  <img src="images/diagrams/the-newest-documents-on-the-dashboard.svg" alt="The newest documents on the dashboard: The dashboard of jamie asks the widget New in Paperless for its items. The app takes a page of the 25 documents that Paperless-ngx added last from Nextcloud's distributed cache, or else asks Paperless for it, newest first, and keeps it for a minute for every user, since every request carries the token of the settings. Of these, jamie sees the documents whose file jamie can open, found by their markers in one search of the file cache. While fewer than seven are found and Paperless has older documents, the app takes the next page the same way, up to four pages, the 100 newest documents, and then, where Paperless Sync gives each owner an archive, the 25 newest documents of jamie's own user of Paperless. jamie sees at most seven, with the names of their correspondents, types and tags. Each item shows the preview of its file, its title, and the day that Paperless added it, its correspondent, its type and up to two of its tags, such as Sep 3, 2026 · Example Motors · Receipt · warranty, and opens the file in Files.">
</picture>

- **How many.** Once the list is full, Nextcloud's dashboard shows six documents and **Files shared with you** below them, which opens all the files that others share with you. With fewer documents it shows them all and no link, and the archive account, which owns the files, gets no such link at all. Other clients of the dashboard's API, such as the widgets of the Android app on the home screen of a phone, get up to seven documents and the link.
- **Who sees what.** The same rule as in the search: a document shows to whoever can open its file of the archive account. The widget looks at the 25 documents that Paperless added last, and while fewer of them than it shows have a file that you can open, at the next 25, up to the 100 newest. Where Paperless Sync gives each owner an archive, it then looks at the 25 newest documents that your own user of Paperless owns as well, so that an import of many documents by someone else doesn't empty your widget. When you can open none of them, it says so: then your newest documents are older than the 100 newest of everyone, and the search finds them.
- **How new.** The newest documents are the same for every user, since every request to Paperless carries the token of the settings, so the app asks Paperless for them at most once a minute, for all users together, and keeps them in Nextcloud's distributed cache meanwhile. That needs a memory cache, as Nextcloud recommends: without one, every dashboard that shows the widget asks Paperless, and waits for it during an outage. A document that Paperless adds shows within a minute, and a file shared with you at once, when you open the dashboard; one that stays open asks again every five minutes.
- **When Paperless doesn't answer** within five seconds, the widget says *Paperless can't be reached right now.*, and the app asks again a minute later. Such a failure goes into the log of Nextcloud, not into the history of the problems of the search.
- **When the files don't answer,** as on an external storage that is gone, the widget says *Nextcloud could not read the files of the newest Paperless documents.*, and the log names the kind of the error.
- **Only where the search works.** The dashboard offers the widget once the settings name a Paperless and an archive account that exists.

### Your own search on the dashboard

Keep a list in view, such as your unpaid bills: under **Personal settings → Paperless**, enter a search in the [syntax of Paperless](#search-like-in-paperless), such as `tag:unpaid`, and a title for the list, such as *Unpaid bills*, and save them. Then add the list to your dashboard with **Customize**, where it has the name **My Paperless search** until you give it one.

**Add a list** gives you another one, such as *New in the inbox* beside *Unpaid bills*, up to five. Each comes to the dashboard with **Customize** as well, once you saved it; **Remove this list** takes it away with the next save. After a save, the settings name below each list the first documents that it finds.

- **What it lists.** The documents that the search finds and that you can open, by the same rule as in the search, those with the latest date first. A tag that goes in Paperless takes the document off the list, which looks again every five minutes while the dashboard stays open.
- **What goes to Paperless.** Your dashboard sends each search to the Paperless server of your Nextcloud whenever it shows its list, without the switch **Search connected services**, and at most once a minute for all users with the same search, given a memory cache.
- **When it is empty,** it says why: the search finds no document that you can open, Paperless can't be reached or can't read the search, or the files in Nextcloud don't answer.
- **Only where administrators allow it,** with **Let users include Paperless in all their searches**, which is on by default.

### Notifications about new documents

Under **Personal settings → Paperless**, **Notify me about new documents** asks Nextcloud to tell you when Paperless adds a document: **Every new document that I can open**, or only those that your saved searches find, up to 10, one per line, in the [syntax of Paperless](#search-like-in-paperless), such as `correspondent:"tax office"` or `tag:unpaid`. Paperless itself notifies only through workflows that its administrator sets up, which know nothing of the users and the permissions of Nextcloud, and the file notifications of Nextcloud don't fire for new files in a folder that is shared with you.

<figure markdown="span">
  ![The notifications of Jamie: 2 new documents in Paperless, with their titles, Water bill - October 2026 and Tax assessment 2025](https://github.com/Dennis-Otto/paperless-unified-search/raw/main/screenshots/18-notification.png#only-light)
  ![The notifications of Jamie: 2 new documents in Paperless, with their titles, Water bill - October 2026 and Tax assessment 2025](https://github.com/Dennis-Otto/paperless-unified-search/raw/main/screenshots/18-notification-dark.png#only-dark)
  <figcaption>A notification about new documents</figcaption>
</figure>

<picture>
  <source media="(prefers-color-scheme: dark)" srcset="images/diagrams/notifications-about-new-documents.dark.svg">
  <img src="images/diagrams/notifications-about-new-documents.svg" alt="Notifications about new documents: Every five minutes, a background job asks Paperless-ngx once for the documents that it added since the last run, and they wait for their files. While no file has arrived, Paperless gets no further request. Once a file is in the archive account, the job asks Paperless once per distinct saved search which of those documents it finds. Each user who asked for a document and can open its file gets one notification, with a link to each file that it names.">
</picture>

- **A search that Paperless can't read isn't saved.** **Save** sends each new search to Paperless once, with a page of one document, and refuses one that Paperless can't read in its advanced syntax, such as the range of dates that isn't complete in `created:[2026 to`, with the number of its line, which it selects for you to correct: otherwise the search would wait for documents that it never finds, or find others than you meant in the simple mode of Paperless 3, which reads only its words. When Paperless doesn't answer, or answers a search with an error, your searches are saved all the same, and the page says that they could not be checked. A search for the documents similar to one, such as `like:412`, is saved without asking whether Paperless has that document, which you might not be allowed to open; it brings you no notification while you can't.
- **Who hears what.** The same rule as in the search: you hear about a document only when you can open its file of the archive account. Someone who saved the same search and can't open the file hears nothing, and neither does the owner of a disabled account.
- **One notification at a time.** A run of the job sends you one notification, whatever the number of its documents: with one document, its title and the first of your saved searches that found it, such as *Found by your saved search: tag:unpaid*, so that you can tell why it came and which search to correct when one finds too much; with more, how many they are and the titles of the newest three. A document that only **Every new document that I can open** brought names no search. Each title opens the file, on the web and in the apps for phones.
- **When.** A background job runs every five minutes, as Nextcloud's cron starts it. A document counts once its file has reached the archive account, so the notification comes with your synchronization, which may take hours. A document whose file doesn't arrive within two days never counts, such as one that the rules of Paperless Sync leave out. When Paperless Sync lets someone who asked for notifications see only the documents with some tags, a document with one of those tags also waits for their copy of it, for an hour at most. With a saved view, only the copy tells whether they may see a document, so it waits about ten minutes for one.
- **What counts as new.** The documents that Paperless takes in from the moment that anybody first asks: a first run only learns how far the IDs go, so nobody hears about the archive of years. Each saved search looks at a document once, as its file arrives, so a tag that someone gives it later brings no notification. Of more than 100 documents between two runs, such as a large import, only the newest count.
- **When Paperless doesn't answer,** the job waits ten minutes, then 20, 40 and at most an hour before it asks again, and the documents keep waiting meanwhile, within their two days. Such a failure goes into the log of Nextcloud, not into the history of the problems of the search.
- **When one saved search fails,** because Paperless refuses it or takes too long for it, such as for a wildcard, it finds nothing in that run. Everybody else still gets their notifications, and the log names the users whose search it is, without its words, so that an administrator can tell them.
- **When Paperless stops answering in the middle of a run,** the run stops asking after three saved searches in a row without an answer, or a minute after the first one, and waits as above. So a Paperless that hangs gets a few requests, not one for each saved search of every user.
- **Only where administrators allow it.** The personal settings offer it while **Let users ask for notifications about new documents** is on. Notifications need the app Notifications of Nextcloud, which comes with it.

## Why the switch is off after a reload

**Search connected services** decides whether a search leaves Nextcloud. Nextcloud counts every search that sends the term to another server as one of a connected service, Paperless as well, and asks it only while the switch is on. It turns the switch off whenever the page loads anew, so that no term goes to another server without a choice of the user.

There are two ways around it, and both send the terms to Paperless with every search:

- **For yourself:** select **Always search my Paperless documents** under **Personal settings → Paperless**, as *Always search your Paperless documents* above shows. Only your own searches change, from the next page that you open.
- **For every user:** an administrator who trusts their Paperless server, as the one that already holds the documents, can select **Always include Paperless in global search** in the settings. Paperless then belongs to every search of every user, without the switch, which no longer controls it, and the personal settings show the checkbox ticked and greyed out. Every user reloads Nextcloud once after the change.

## On a phone

- **In the browser** of a phone, the search works as on a computer, and a result opens in Nextcloud's viewer.
- **The Nextcloud apps for iOS and Android** show Paperless documents in their search as well. A result opens the file in the viewer of the app, without leaving it: the iOS app gets a link `nextcloud://open-file`, and the Android app the ID and the path of the file.

<figure markdown="span" class="phones">
  ![Paperless results in the global search of Nextcloud on a phone](https://github.com/Dennis-Otto/paperless-unified-search/raw/main/screenshots/04-mobile-search.png){ width="180" }
  ![The electricity invoice opened in Nextcloud's viewer on a phone](https://github.com/Dennis-Otto/paperless-unified-search/raw/main/screenshots/05-mobile-viewer.png){ width="180" }
  <figcaption>On a phone, in the browser</figcaption>
</figure>

## Search like in Paperless

Nextcloud hands the words of a search to Paperless-ngx as they are typed, so its [search syntax](https://docs.paperless-ngx.com/searching/#document-searches) works in Nextcloud too. Without it, Paperless finds the documents that contain every word, in the text, the title, the correspondent, the type or the tags:

| Search for | Finds |
| --- | --- |
| `invoice 2025` | Documents with both words, in any order |
| `"home insurance"` | The exact phrase |
| `insur*` | Words that begin with `insur` |
| `invoice NOT draft` | Invoices without the word *draft*; the operators are written in capitals |
| `correspondent:acme` | Documents of the correspondent ACME |
| `type:invoice tag:unpaid` | Unpaid invoices, by their type and their tag |
| `created:[2024 to 2025]` | Documents created from 2024 to 2025 |
| `added:yesterday` | Documents that Paperless received yesterday |
| `title:invoice` | Documents with the word in their title; `content:` looks in their text alone |
| `asn:1234` | The document with this archive serial number |
| `notes:callback` | Documents with the word in a note |
| `path:binders` | Documents with this storage path, by its name |
| `custom_fields:gold` | Documents with the word in the value of a custom field |
| `original_filename:scan-0412.pdf` | The document of this file, as Paperless received it, by its whole name |
| `[P412]` | The document with this marker in its file name, alone |
| `like:[P412]` | Documents similar to the one with the marker `[P412]` in its file name |

Paperless-ngx 2 also knows `owner:jamie`, the account that owns a document; Paperless-ngx 3 has no such field. [The contract tests](https://github.com/Dennis-Otto/paperless-unified-search/blob/main/tests/e2e/README.md#against-a-real-paperless-ngx) check every row of this table against both.

### Words inside longer ones

`dentist` also finds the *dentistry* bill, and `Rechnung Zahnarzt` the *Zahnarztrechnung*: behind the documents that contain your words come those that have every one of them inside a longer word, in their title or their text, as in the search field of Paperless itself. So the search finds something while you are still typing, such as `zahnar`.

- **Your words come first.** The others only fill what is left of a page of results, and follow on the next pages.
- **For plain words alone,** letters and digits, one of them with three characters or more: with a field, a quote, a wildcard or an operator, such as `tag:unpaid` or `insur*`, Paperless finds exactly what you wrote.
- **With Paperless-ngx 3.** Paperless-ngx 2 finds whole words alone; `insur*` finds words by their beginning there.
- **Not in the lists that you save.** The search on your dashboard and the notifications find the words as they are, so that no document comes up by chance.

### While you type

A field or a quote that is still being typed, such as `tag:` alone, can find nothing; the results come once the search is complete. Paperless 3 refuses a query that it can't parse yet, such as `created:[2026 to`, and the search then finds the documents of its words until the query is complete.

### Find similar documents

`like:` finds the other letters of a case from one of them, as **More like this** does in the web interface of Paperless: the documents most similar to the one whose ID follows, alone or in the marker of its file, such as `like:412`, `like:P412` or `like:[P412]`. It works wherever the search does, with the date filter and every page of the results.

- **From Files:** **Find similar documents in Paperless**, in the menu of a file whose name carries the marker of a document, finds the same without typing. A dialog shows the documents, ten at a time with **Show more**, also while **Search connected services** is off, and a click opens the file. The tab [**Paperless** in the sidebar](#in-the-sidebar-of-files) of the file opens the same dialog. While the search in Paperless fails, the dialog says so and offers another try.
- **Only from a document that you may see:** you need a file of that document that you can open, and one of your tags, or a copy that Paperless Sync gave you, when it lets you see only the documents with some tags or of a saved view. Documents similar to one tell something about it, so from any other document the search finds nothing, as from an ID that Paperless doesn't have.
- **The term stands alone:** with a further word or anything else after the colon, such as `like:abc` or `like:[P012]`, it is a search like any other.
- **No excerpt:** Paperless 3 sends none for a similar document, so its result names its file instead.

## Use it from scripts and AI assistants

The search is also an API: Nextcloud's OCS search API answers with the same results that its search shows, for the user who asks and the files that user can open. A script, an automation or an AI assistant that can send HTTP requests uses it with an [app password](https://docs.nextcloud.com/server/latest/user_manual/en/session_management.html#managing-devices) of a user:

Give an assistant the app password of a user who sees only what it may read, and revoke the app password in the personal security settings once the assistant no longer needs it.

```sh
curl -u jamie -H 'OCS-APIRequest: true' \
  'https://cloud.example.com/ocs/v2.php/search/providers/paperless_unified_search_documents/search?term=invoice&format=json'
```

curl asks for the app password, which keeps it out of the history of the shell; a script hands it over in a file with `--netrc-file`. The answer, shortened:

```json
{
  "ocs": {
    "meta": { "status": "ok", "statuscode": 200, "message": "OK" },
    "data": {
      "name": "Paperless documents",
      "isPaginated": false,
      "entries": [
        {
          "thumbnailUrl": "https://cloud.example.com/core/preview?x=64&y=64&fileId=1234&mimeFallback=1",
          "title": "Home insurance renewal",
          "subline": "Mar 2, 2026 · Harbor Mutual · Insurance · paid — … the premium is due with this invoice …",
          "resourceUrl": "https://cloud.example.com/f/1234",
          "icon": "",
          "rounded": false,
          "attributes": { "fileId": "1234", "path": "/Archive/2026/Home insurance renewal [P412].pdf" }
        }
      ],
      "cursor": null
    }
  }
}
```

Each entry has:

- **`title`**, and in **`subline`** the date in the language of the user, the correspondent, the type, up to two of the tags and a line of the text that matches;
- **`thumbnailUrl`**, an absolute URL: the preview of the file when Nextcloud draws previews of its type, and otherwise the icon of that type. `icon` stays empty, since Nextcloud's smart picker would show it in place of the picture;
- **`resourceUrl`**, the link that opens the file, and in **`attributes`** the ID of the file and its path for that user.

These parameters page and narrow the answer:

| Parameter | What it does |
| --- | --- |
| `limit` | How many results a page holds, 5 by default and up to 50 |
| `cursor` | The next page, while `isPaginated` is `true`: send back the `cursor` of the answer as you got it, for the same user and term |
| `since`, `until` | Only the documents dated within a span, each bound a moment such as `2026-08-01T00:00:00Z`, whose day in the timezone of the user counts |

An answer whose `isPaginated` is `false` is complete, also one with few or no results. So `&since=2026-08-01T00:00:00Z&until=2026-08-31T23:59:59Z` finds the documents of August 2026 for a user in UTC. The switch **Search connected services** belongs to the search in the browser; the API asks Paperless without it.
