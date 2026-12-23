---
description: "Connect Paperless Unified Search to Paperless-ngx: a view-only Paperless account and its API token, the settings, Paperless in the local network, and the archive shared read-only."
---

# Configure

Three things make Paperless documents show in Nextcloud's search: a Paperless account that may view them, whose API token goes into the settings of the app; the documents as files of one Nextcloud account, the archive account; and shares of that archive with the users who may find them. This page sets up all three, once the app is [installed](install.md).

<picture>
  <source media="(prefers-color-scheme: dark)" srcset="images/diagrams/setting-up-the-search.dark.svg">
  <img src="images/diagrams/setting-up-the-search.svg" alt="Setting up the search: Install the app. In the administration settings of Nextcloud, enter the URL and the archive account, and select Paperless runs in my local network when Nextcloud reaches Paperless at such an address. Then connect a Paperless account that may only read: let the settings create it with the token of a superuser of Paperless, which is not stored, with Create the search account and save; or create the account and its API token in Paperless-ngx, enter the token and select Test connection and save. When Paperless answers, the settings are saved; otherwise nothing is saved and the message says what to correct. The archive account shares its archive read-only with the users who may find its documents, and they find them under Paperless documents in Nextcloud's search, with Search connected services switched on.">
</picture>

<div class="pus-animation" markdown>
<div class="pus-animation__light" markdown="span">![Where the set-up leads, in the settings of the app: Try a search lists the three documents that Paperless finds for invoice, each shown to jamie. Then the set-up from the start, in the empty form: the URL http://paperless.lan:8080 is typed, Paperless runs in my local network is selected, the API token is pasted and shows as dots, and the archive account paperless is typed. Test connection and save answers Connection successful. Settings saved. Last, Try a search for invoice as the user jamie lists the electricity invoice, the home insurance renewal and the internet invoice.](images/setup.gif)</div>
<div class="pus-animation__dark" markdown="span">![Where the set-up leads, in the settings of the app: Try a search lists the three documents that Paperless finds for invoice, each shown to jamie. Then the set-up from the start, in the empty form: the URL http://paperless.lan:8080 is typed, Paperless runs in my local network is selected, the API token is pasted and shows as dots, and the archive account paperless is typed. Test connection and save answers Connection successful. Settings saved. Last, Try a search for invoice as the user jamie lists the electricity invoice, the home insurance renewal and the internet invoice.](images/setup-dark.gif)</div>
</div>

<p class="pus-animation__caption">The settings of the app, from the empty form to the first search. The sections below explain each step.</p>

## How it works

<picture>
  <source media="(prefers-color-scheme: dark)" srcset="images/diagrams/how-a-search-finds-its-documents.dark.svg">
  <img src="images/diagrams/how-a-search-finds-its-documents.svg" alt="How a search finds its documents: Nextcloud's search sends the term, such as invoice, to Paperless Unified Search, which searches the OCR text in Paperless-ngx. Paperless answers with the documents that match, such as document 412. The app looks for a file of the archive account with the marker [P412] in its name among the files that the searching user can open. With such a file, document 412 is a result that opens the file in Nextcloud; without one, it is left out.">
</picture>

1. The search of Nextcloud hands the term to the app, which asks Paperless-ngx for the documents that match.
2. Paperless answers from its own OCR and full-text index, with only what a result shows: not the whole text of a document, only the excerpt around the term.
3. For each document, the app looks for a file of the archive account whose name contains its marker `[P<ID>]`, such as `[P123]`. The archive account is the one that owns the synchronized files: the account of Paperless Sync, or the one of the settings.
4. A document shows only when the user can open that file and may only read it: as the archive account itself, or through a read-only share. A file of another account with the marker in its name stands for no document. Neither does one that the user may change, or one in a folder where the user may add files: the user could have given it the marker.
5. Behind the documents that contain the words of the term come those that have them inside longer words, such as *Zahnarztrechnung* for `Rechnung Zahnarzt`, with Paperless-ngx 3, as [Words inside longer ones](usage.md#words-inside-longer-ones) describes. When documents that the user can't open rank first, the app asks Paperless for further pages of 25 documents, up to four per search, or up to twenty while it has found no result yet. **Load more results** follows only when a further result waits that the user may open, so the results tell nothing about the documents of others.
6. Each result shows the preview of its file, or the icon of its type, and below its title the date of the document in the language of the user, its correspondent, its type, up to two of its tags and the words around the term, those first that say why it is a result, as [What a result shows](usage.md#what-a-result-shows) describes.
7. Selecting a result opens the file in Nextcloud, not in Paperless: in the viewer of the browser, or in the viewers of the official apps for iOS and Android.

Who sees document 412, when `paperless` is the archive account and has shared its archive read-only with `jamie` and with write permission with `alex`:

<picture>
  <source media="(prefers-color-scheme: dark)" srcset="images/diagrams/who-sees-document-412.dark.svg">
  <img src="images/diagrams/who-sees-document-412.svg" alt="Who sees document 412: The archive account paperless owns the file invoice [P412].pdf and sees document 412. It shares the file read-only with jamie, who sees document 412 as well. It shares the file with alex with write permission, so alex could have named it so and sees no document. sam has a file of sam's own named Copy [P412].pdf; it isn't a file of the archive account, so sam sees no document.">
</picture>

This app does not synchronize documents itself. The companion app [Paperless Sync](https://github.com/Dennis-Otto/paperless-sync) does, and [any other synchronization](#works-with-any-synchronization) that writes the marker into the file names works as well.

## A Paperless account for the search

The search asks Paperless with the API token of one Paperless account, and Paperless answers with the documents that this account may view, and no others. The account thus sets the limit of what anyone in Nextcloud can find: a document that it can't view never shows, whoever searches. Give it a Paperless account of its own that may only view documents, so that a token that leaks can change nothing. The settings set it up with one click, or four steps in Paperless do, which the pictures show in Paperless-ngx 3.

### With one click

Below the token, open **No token yet? Create the search account in Paperless**, enter the API token of a superuser of Paperless, and select **Create the search account and save**. The settings then add the user `nextcloud-search` to Paperless, which is neither **Superuser** nor **Admin** and may only view documents, correspondents, document types, tags, notes, users and its UI settings, with a random password that nobody learns; get its API token; and save the settings with it, together with the URL, the archive account and the switches of the form, once the test of the connection passes. The token of the superuser only sets up the account: it is never stored, logged or sent to the browser, and it goes only to the Paperless URL of the form, without redirects ([decision 0012](decisions/0012-create-the-search-account-with-a-one-time-superuser-token.md)). As for saving, Nextcloud asks for your password when you haven't confirmed it in the last 30 minutes.

Two choices, both on at first, say what else changes in Paperless. Each only adds the account: whoever may view or change something keeps it.

- **Let it view each new document** adds the workflow *Nextcloud search: view new documents*, with the trigger *Document Added* and an action *Assignment* that gives the account the permission to view, as under [Its documents](#its-documents).
- **Let it view what Paperless has** adds the account to the permission to view of every document, correspondent, document type and tag that Paperless has, as the bulk editor does with **Merge with existing permissions** on.

Good to know:

- **What Paperless has already stays as it is.** When it has a user `nextcloud-search`, save the settings with the token of that user, or delete the user in Paperless and try again. The same holds for a workflow *Nextcloud search: view new documents*, such as the one of an earlier set-up whose user you deleted: delete it as well, or turn off **Let it view each new document**. The set-up stops before it changes anything.
- **A set-up that fails halfway** removes the user and the workflow again, so that a second try starts afresh. When Paperless refuses that as well, the message names what remains.
- **New correspondents, types and tags** that someone adds later in the web interface of Paperless still need the account in the **Default View Permissions** of that person, as [below](#the-names-of-correspondents-types-and-tags) says.
- **Right after the set-up,** a search may find a few documents less for some seconds, until Paperless has the new permissions in the index of its search.
- **A large archive takes minutes,** since Paperless changes the permissions of each document before it answers, longer than a reverse proxy in front of Nextcloud waits by default (60 seconds with nginx). The page then shows a network error while the set-up goes on: reload it before you try again, as the account may exist by then. For tens of thousands of documents, use `occ paperless_unified_search:setup --create-account`, which no proxy cuts off ([Set up the app](reference.md#set-up-the-app)), or raise the timeout of the proxy.
- **Paperless-ngx 2 with SQLite,** its default database, can refuse a change while it still updates the documents of the one before. The set-up then makes that change again after a pause, up to five times within a quarter of a minute.

The steps below set up the same account by hand, for administrators who would rather not enter the token of a superuser in Nextcloud.

### The account

As an administrator of Paperless, open **Users & Groups** and add a user, such as `nextcloud`, that is neither **Superuser** nor **Admin** (staff). Under **Permissions**, give it **View** for **Document**, **Correspondent**, **DocumentType**, **Tag**, **Note** and **UISettings**, and nothing else, as the picture of step 1 of *Configuration*, below, shows. When [Paperless Sync gives each user the documents that they own](troubleshooting.md#paperless-sync-gives-each-user-their-own-archive), give it **View** for **User** as well. [What each permission gives the search](#what-each-permission-gives-the-search) says what each of them does.

The search reads nothing else:

- of each document that matches a term, its ID, its title, its date, the IDs of its correspondent, its type, its tags and its owner, and the excerpt around the term, or the words of the note that matched;
- the names of these correspondents, types and tags, which the results show;
- in a test of the connection, what the account may do, which Paperless tells only an account that may view its UI settings;
- with **View** for **User**, the list of the users of Paperless, of which it keeps only the ID and the username of each.

### Its documents

Paperless lets a user view its own documents, those without an owner, and those whose permissions let the user or one of its groups view them. Documents of another owner, such as every document that an administrator uploads, need the permission to view for the account, or for a group that it is in:

- **New documents:** open **Workflows** and add a workflow with the trigger *Document Added* and an action *Assignment* that names the account, or its group, under **Assign view permissions**. Paperless then lets the account view each document as it adds it.
- **The documents that Paperless has:** select them in the list of documents and grant the account the permission to view them with the bulk editor, under **Permissions**, with **Merge with existing permissions** on, which keeps the permissions that they have.

<figure markdown="span">
  ![The dialog Edit workflow of Paperless-ngx: the workflow Let the Nextcloud search view new documents, enabled, with the trigger Document Added and the action Assignment, whose Assign view permissions name the user nextcloud](https://github.com/Dennis-Otto/paperless-unified-search/raw/main/screenshots/15-paperless-workflow.png#only-light){ width="360" }
  ![The dialog Edit workflow of Paperless-ngx: the workflow Let the Nextcloud search view new documents, enabled, with the trigger Document Added and the action Assignment, whose Assign view permissions name the user nextcloud](https://github.com/Dennis-Otto/paperless-unified-search/raw/main/screenshots/15-paperless-workflow-dark.png#only-dark){ width="360" }
  <figcaption>A workflow that lets the account view each new document</figcaption>
</figure>

### The names of correspondents, types and tags

The permission to view correspondents, document types and tags works as the one for documents: the account sees the names of those that it owns, that have no owner, and those that it may view. Whoever adds a correspondent, a type or a tag in the web interface of Paperless owns it, so until the account may view them, the results and the dashboard show no correspondent, no type and no tag. The settings warn about it when the newest documents name one that the account can't see:

- **The correspondents, types and tags that Paperless has:** open **Correspondents**, select all of them, select **Permissions**, add the account under **View**, **Users**, and select **Confirm** with **Merge with existing permissions** on. Then do the same under **Document types** and **Tags**.
- **New ones:** each administrator of Paperless adds the account under **Settings**, **Permissions**, **Default View Permissions**, **Users**. Paperless then lets it view each correspondent, type and tag that they add in the web interface.

<figure markdown="span">
  ![The dialog Set permissions of Paperless-ngx for all selected correspondents: no owner, View for the user nextcloud, no Edit, and Merge with existing permissions switched on](https://github.com/Dennis-Otto/paperless-unified-search/raw/main/screenshots/16-paperless-names.png#only-light){ width="360" }
  ![The dialog Set permissions of Paperless-ngx for all selected correspondents: no owner, View for the user nextcloud, no Edit, and Merge with existing permissions switched on](https://github.com/Dennis-Otto/paperless-unified-search/raw/main/screenshots/16-paperless-names-dark.png#only-dark){ width="360" }
  <figcaption>The correspondents that Paperless has, for the account to view</figcaption>
</figure>

### Its token

Sign in to Paperless as the account, open **My Profile** in the menu of the account, and create the token with the button next to **API Auth Token**; the button before it copies the token. An administrator of Paperless can also create it for the account in the Django administration of Paperless, at `/admin/`, under *Auth Token*.

<figure markdown="span">
  ![The dialog Edit Profile of the account nextcloud in Paperless-ngx: its API Auth Token, with the buttons that copy it and that create a new one](https://github.com/Dennis-Otto/paperless-unified-search/raw/main/screenshots/17-paperless-token.png#only-light){ width="360" }
  ![The dialog Edit Profile of the account nextcloud in Paperless-ngx: its API Auth Token, with the buttons that copy it and that create a new one](https://github.com/Dennis-Otto/paperless-unified-search/raw/main/screenshots/17-paperless-token-dark.png#only-dark){ width="360" }
  <figcaption>The API token of the account, in My Profile</figcaption>
</figure>

### What each permission gives the search

| Permission of the account | What the search does with it | Without it |
| --- | --- | --- |
| **View** for **Document** | Finds the documents that the account may view, with the words around the term, also those whose note has the term, such as `notes:transfer` | Paperless refuses the token, and the test of the connection fails |
| **View** for **Correspondent** | Shows the correspondent of each result and of each document on the dashboard, when the account may view that correspondent | No correspondent in the results and on the dashboard, and the settings warn |
| **View** for **DocumentType** | Shows the type of each result and of each document on the dashboard, when the account may view that type | No type in the results and on the dashboard, and the settings warn |
| **View** for **Tag** | Shows up to two tags of each result and of each document on the dashboard, of those that the account may view, never the tag of the inbox | No tags in the results and on the dashboard, and the settings warn |
| **View** for **User** | Tells whose files stand for a document while Paperless Sync gives each user the documents that they own ([decision 0013](decisions/0013-trust-the-files-of-each-owner.md)); names who wrote the notes in the tab | The search shows only the files of the archive account, and the settings warn while Paperless Sync gives each owner an archive; notes without their authors |
| **View** for **UISettings** | Lets the test of the connection ask Paperless what the account may do, for the warnings about the token | No warnings at all, and `occ paperless_unified_search:check` says that Paperless doesn't tell |
| **View** for **Note** | Shows the words of a note for a result that only its note matched, such as for `notes:transfer`: Paperless-ngx 3.6.2 and newer send them only with it. The notes in [the tab](#the-tab-in-the-sidebar-of-files), once you let it show them | From Paperless-ngx 3.6.2 on, such a result shows without the words of its note, the tab shows no notes, and the settings warn |
| **View** for **CustomField** | Names the custom fields of a document in [the tab in the sidebar of Files](#the-tab-in-the-sidebar-of-files), once you let the tab show everything; the search itself needs it for nothing | No custom fields in the tab, and the settings warn while the tab shows everything |
| **Add**, **Change** or **Delete** | Nothing: the search only reads | Nothing is missing. The settings warn about each for documents, and about adding or changing users and changing groups, with which an account can give itself the others |

The contract tests check this table against real Paperless-ngx 2.20 and 3.x every week and in every pull request that changes the app, together with the workflow and the permissions of the steps above.

To see what the search can find at most, sign in to Paperless as the account and search there: the search of Nextcloud finds the same documents, of which each user then sees those whose files they can open. A token of a superuser works as well, but whoever gets hold of it may also change and delete every document: a view-only account is the safer choice. The test of the connection says so: the settings warn below the token about an account that is a superuser or an admin, or may add, change or delete documents, and about one that may not view correspondents, document types, tags or notes, or those of the newest documents that another user owns, and [Troubleshooting](troubleshooting.md#warnings-about-the-api-token) says what to do about each warning.

## Configuration

The settings can create the Paperless account of steps 1 and 2 themselves: below the token, open **No token yet? Create the search account in Paperless**, enter the API token of a superuser of Paperless, which serves this alone and is never stored, and select **Create the search account and save** in place of step 11. [With one click](configure.md#with-one-click) says what it changes in Paperless.

1. Create a dedicated Paperless account, neither **Superuser** nor **Admin**, that may only view: give it **View** for **Document**, **Correspondent**, **DocumentType**, **Tag**, **Note** and **UISettings**, and for **User** as well when Paperless Sync gives each user the documents that they own. [What each permission gives the search](configure.md#what-each-permission-gives-the-search) explains each. Let it also view the documents, correspondents, types and tags that another user owns, such as an administrator who adds them; [A Paperless account for the search](configure.md#a-paperless-account-for-the-search) shows each step in Paperless, with a workflow that does it for every new document.

    <picture>
      <source media="(prefers-color-scheme: dark)" srcset="https://github.com/Dennis-Otto/paperless-unified-search/raw/main/screenshots/14-paperless-account-dark.png">
      <img alt="The dialog Edit user account of Paperless-ngx for the user nextcloud: active, neither Admin nor Superuser, in no group, and in the table of permissions only View for Document, Correspondent, DocumentType, Tag, Note and UISettings" src="https://github.com/Dennis-Otto/paperless-unified-search/raw/main/screenshots/14-paperless-account.png" width="360">
    </picture>

2. Create an API token for that account, in **My Profile** of Paperless, signed in as the account.
3. In Nextcloud, open **Administration settings → Paperless Unified Search**.
4. Enter the Paperless base URL and API token.
5. When Nextcloud reaches Paperless at an address of your local network or by the name of its Docker service, such as `http://192.168.1.20:8000` or `http://paperless:8000`, select **Paperless runs in my local network** ([below](#paperless-in-your-local-network)).
6. Under **Archive account**, enter the Nextcloud account that owns the synchronized files, by its ID: the field suggests the accounts as you type a part of their ID or name, or leave it blank to use the account that Paperless Sync writes the archive with. The settings store the ID as Nextcloud spells it, whatever its case, and warn when the account doesn't exist, and when Paperless Sync also gives each user copies of the documents that they may view, which the search doesn't show.
7. Leave **Let users include Paperless in all their searches** on to let each user include Paperless in every search of their own, and list the documents of a search on their dashboard, in their personal settings, or turn it off.
8. Choose with **Let users ask for notifications about new documents** whether each user can save searches for notifications about new documents in their personal settings. Until you choose, it is on only where Nextcloud has a memory cache.
9. Choose what [the tab in the sidebar of Files](#the-tab-in-the-sidebar-of-files) shows of a document. At first, it shows what the search shows. And enter [the address of Paperless in the browser](#links-to-documents-in-paperless) if links into Paperless should show their files.
10. Optionally enable **Always include Paperless in global search** to treat the configured Paperless server as trusted.
11. Select **Test connection and save**. Nextcloud asks for your password when you haven't confirmed it in the last 30 minutes, as for its own settings of this kind; so does **Disconnect**.

When the test fails, the page marks the field to correct, with the message below it, and leads you there. At an address of the local network, **Allow it and test again** selects the switch of step 5 and tests once more. What you change while the test runs stays in its field, and the page says that the next save has yet to store it.

### At a glance

The top of the page says how the search stands, each time you open it and after each change: whether Paperless answers now, which version it is and how many documents the account of the token may view; with whom the archive account shares its files, and whether a share hides documents; and whether searches work. Each line leads to the part of the page about it.

### The stored token

Leave the token blank to keep the stored one. It goes only to the Paperless server it was saved for: when the URL names another scheme, host or port, the settings ask for the token again; another path on the same server keeps it. When Nextcloud can no longer decrypt the stored token, as after a move or a restore with another `secret` in `config.php`, the settings ask for it again too, and until then the search shows no Paperless documents.

### What the account of the token may do

The test of the connection also asks Paperless what the account of the token may do. A warning never stops the save; the settings, `occ paperless_unified_search:check` and the overview of the administration settings show it until the next test:

- when the account is a superuser or an admin of Paperless, or may add, change or delete documents, since whoever gets hold of such a token may do the same;
- when it may not view correspondents, document types, tags or notes, or those of the newest documents that another user owns, which the results then lack, and custom fields while the tab in the sidebar of Files shows them.

Paperless says this only to an account that may view its UI settings; for any other, the settings warn about nothing. [Troubleshooting](troubleshooting.md#warnings-about-the-api-token) says what to do about each warning.

### Who finds what

The settings hold for every user, and the shares of the archive account decide who finds which document: share the archive read-only with the users who may see its documents. Below the archive account, the settings say with whom it shares its files, such as *Shared read-only: 1 user, 2 groups.*, and warn about each share that allows changes: its recipients don't find the documents in it until it is read-only. Without an archive account, the search shows no Paperless documents.

### When documents are missing

The end of the settings helps, also where the hoster keeps the log of Nextcloud from administrators:

- **Search problems** counts the failed searches and lists the latest 20 problems, each with its time, its step, its error and what to do. The users see no error: a search that fails shows them no Paperless documents. [Troubleshooting](troubleshooting.md#search-problems) explains each line.
- **Try a search** says why a user doesn't see a document. Enter a term and the user, by the ID that the field suggests for a name, and it lists the first 20 documents that Paperless ranks for the term, with their titles and tags alone, and for each whether it shows to that user, or why not, such as *Not shared with jamie*, with what to do about it below the list. To ask about one document alone, enter the marker of its file instead of a term, such as `[P412]`. [`occ paperless_unified_search:search --explain`](reference.md#explain-a-hidden-document) answers the same on the command line.

After a request that gets no answer at all, the searches of the next 30 seconds show no Paperless documents without asking Paperless, so that one that is down doesn't slow down all of Nextcloud. A test of the connection that Paperless answers ends that at once.

### When Paperless is asked

By default, Nextcloud's search in the browser asks Paperless only after the user enables **Search connected services**, and the smart picker only after the user picks **Paperless documents** in it. With **Always include Paperless in global search**, every search term of every user goes to Paperless, and the switch no longer controls it; reload Nextcloud after a change. While **Let users include Paperless in all their searches** is on, each user can choose the same for their own searches ([Usage](usage.md#always-search-your-paperless-documents)).

### The tab in the sidebar of Files

In the details of a file in Files, the tab **Paperless** shows what Paperless knows about its document, to everybody for whom that file stands for the document in the search as well. The part *Tab in the sidebar of Files* of the settings decides what it shows:

- **Show the tab Paperless in the sidebar of Files,** on at first: the title, the date, the correspondent and the type of the document, which a result of the search shows the same person anyway, and the way to similar documents. Turned off, nobody has the tab.
- **Also show the tags, the archive serial number and the custom fields there,** off at first: everybody who can open the file then reads them, also someone with whom only this one file is shared. Think of a tag such as *Cancel*, or of a custom field with a note of yours, before you turn it on. The tag of the inbox stays out. A custom field that links other documents shows each person only those whose files they can open, and says nothing about the others.
- **The custom fields need a permission more:** **View** for **CustomField**, for the account of the API token in Paperless. Without it, the tab shows the rest, and the settings warn below the token. A search account that you [create with one click](#with-one-click) while this is selected gets it.
- **Also show the notes of the document there,** off at first and a choice of its own: everybody who can open the file then reads every note with its date. In Paperless, people write notes for each other, not for everybody with whom a file is shared, so ask them first. It needs **View** for **Note**, which the account of the search has already. The tab also names who wrote each note, where Paperless names them to that account: Paperless-ngx 3.6 does so only with **View** for **User**. The preview of a link never shows notes.

<picture>
  <source media="(prefers-color-scheme: dark)" srcset="images/files-sidebar-everything-dark.png">
  <img alt="The sidebar of Files for the electricity invoice with the tab Paperless open: the title, the date, the correspondent and the type, the tags unpaid in red and tax 2026 in blue, the archive serial number 1287, the custom fields Amount, Due date, Reference, Department, Paid and Related documents, with links to the internet invoice and the property tax notice, two notes with their authors and dates, and the buttons Find similar documents and Open in Paperless" src="images/files-sidebar-everything.png" width="360">
</picture>

The link **Open in Paperless** comes with the address of Paperless, which the next part of the settings asks for.

### Links to documents in Paperless

The part *Links to documents in Paperless* of the settings names the address at which the browsers of your users reach Paperless. It may be another one than that at which Nextcloud reaches it. Nothing in Paperless changes, and no permission is needed for it.

- **Address of Paperless in the browser,** empty at first, such as `https://paperless.example.com`. With it, the tab in the sidebar of Files has the link **Open in Paperless**, and links to documents in Paperless show their files, those by an archive serial number such as `https://paperless.example.com/asn/1287` as well:
- **The preview of a link to a document in Paperless,** such as in a conversation of Talk or a note, [shows the file of the document](usage.md#links-to-documents-in-paperless) to everybody who can open it, with the title, the date, the correspondent and the type, as a result of the search does. Everybody else sees the link as before and doesn't learn whether Paperless has the document. This also works while the tab is off.
- **Group that gets the link in the tab:** the ID of a group whose members have an account in Paperless; anyone else would only reach its login page. Blank, every user gets the link. Paperless decides, as always, what it shows whom. The previews of pasted links don't depend on it, as they need no account in Paperless.

### Paperless in your local network

Nextcloud refuses to connect to addresses of the local network, such as `192.168.1.20`, `paperless.local` or the name of a Docker service, so that no URL that someone enters can reach the services behind its firewall. Select **Paperless runs in my local network**, and Nextcloud allows the address for the requests of this app to the Paperless URL of the settings, and for nothing else: every other app keeps the protection. Without the switch, **Test connection and save** fails with a message that names it.

With the switch, Nextcloud follows no redirect. So enter the address at which Paperless itself answers, such as `https://paperless.example.com` rather than `http://paperless.example.com` when a proxy redirects `http` to `https`.

Paperless itself may refuse the name under which Nextcloud reaches it: since Paperless-ngx 3.5, a Paperless that sets `PAPERLESS_URL` answers only the host name of that URL and `localhost`, and **Test connection and save** fails with *Paperless does not accept the host name of its URL*. Add the name to `PAPERLESS_ALLOWED_HOSTS` of Paperless and restart it, as [its row](troubleshooting.md#when-the-test-of-the-connection-fails) says.

Don't set `allow_local_remote_servers` in `config.php` for Paperless: it lifts the protection for every app and every URL that users can enter, such as link previews, webhooks and the servers of federated shares.

If you set `allow_local_remote_servers` in `config.php` for Paperless before, first select **Paperless runs in my local network** and save, and only then remove it from `config.php`. Otherwise the search shows no Paperless documents until the switch is saved.

<picture>
  <source media="(prefers-color-scheme: dark)" srcset="images/diagrams/which-requests-reach-an-address-of-the-local-network.dark.svg">
  <img src="images/diagrams/which-requests-reach-an-address-of-the-local-network.svg" alt="Which requests reach an address of the local network: A request of this app to the Paperless URL of the settings reaches an address of the local network when Paperless runs in my local network is selected, and then follows no redirect. Without the switch, Nextcloud refuses the address before any request leaves it, and saving says to select the switch. Requests of other apps keep Nextcloud's protection, unless allow_local_remote_servers in config.php lifts it for all of them.">
</picture>

The URL may name a Docker service with an underscore, such as `http://paperless_ngx:8000`, an IPv6 address in brackets, such as `http://[fd00::5]:8000`, or an internationalized name, which the settings store in the ASCII form that DNS knows, such as `https://xn--bcher-kva.example` for `https://bücher.example`.

### When the test of the connection fails

**Test connection and save** saves the connection only once Paperless answers, and the message says what failed. While a connection is stored, it saves the archive account and the three switches all the same, so that you can turn them off while Paperless is down; the URL, the API token and **Paperless runs in my local network** stay as they were. [Troubleshooting](troubleshooting.md#when-the-test-of-the-connection-fails) lists every message, with what to do about it.

### Languages

The app speaks English, German, French, Spanish, Dutch, Simplified Chinese and Traditional Chinese as written in Taiwan, each account in its language: the search and its results, the widget on the dashboard, the personal and the administration settings with their messages, the warnings of the overview, and its listing in the App Store. German says *du* to accounts set to *Deutsch (Persönlich: Du)* and *Sie* to accounts set to *Deutsch (Förmlich: Sie)*; French says *vous*, Spanish *tú*, Dutch *je* and Chinese the polite *您*, as Nextcloud does in these languages. In every other language, the app speaks English, also in Traditional Chinese as written in Hong Kong, *正體中文（香港）*, which has no catalog of its own yet.

The French, Spanish, Dutch and Chinese texts were drafted with the help of an AI, with the words of Nextcloud's own translations, and wait for native speakers to read them. [Translate](translate.md) shows how to correct a text or add a language.

## Share the archive read-only

The archive account decides who finds which document: a user sees a Paperless document when the archive account shares its file with them, alone or with a folder around it. Share read-only, so that nobody changes, moves or deletes a file that the synchronization writes. Paperless Sync can narrow it down further: a user whom it lets see only the documents with some tags finds only those of the shared documents that carry one of them, as the section *Tags that a user may see* below explains.

1. Sign in to Nextcloud as the archive account, such as `paperless`, and open **Files**.
2. Open the details of the folder of the archive, such as *Paperless*, and there the tab **Sharing**.
3. Enter the user or the group, and set the share to **View only**.

<figure markdown="span">
  ![The tab Sharing of the folder Paperless of the archive account in Files: the folder is shared with Jamie Example, View only](https://github.com/Dennis-Otto/paperless-unified-search/raw/main/screenshots/10-share-read-only.png#only-light)
  ![The tab Sharing of the folder Paperless of the archive account in Files: the folder is shared with Jamie Example, View only](https://github.com/Dennis-Otto/paperless-unified-search/raw/main/screenshots/10-share-read-only-dark.png#only-dark)
  <figcaption>The archive shared read-only with a user</figcaption>
</figure>

- **A group** gives every member the documents at once, also those who join it later.
- **A subfolder**, such as `Paperless/ACME`, gives someone only the documents in it; Paperless Sync sorts the documents into folders by correspondent, type and year.
- **The archive account** finds every document without a share. An administrator of Nextcloud finds only what is shared with them, as any user does: being an administrator opens no file.
- **Only what a user may only read counts:** a user who may change a file of the archive, or add files to its folder, finds none of the documents in it, since that user could give a file the marker of any document. Below the archive account, the settings show with whom it shares its files, such as *Shared read-only: 1 user, 2 groups.*, and warn about each share that allows changes, and so do `occ paperless_unified_search:check` and the overview of the administration settings.

A script shares through the OCS API of Nextcloud, with an [app password](https://docs.nextcloud.com/server/latest/user_manual/en/session_management.html#managing-devices) of the archive account: `shareType` is `0` for a user and `1` for a group, and `permissions=1` is read-only.

```sh
curl -u paperless -H 'OCS-APIRequest: true' \
  -d path=/Paperless -d shareType=1 -d shareWith=accounting -d permissions=1 \
  'https://cloud.example.com/ocs/v2.php/apps/files_sharing/api/v1/shares'
```

## Works with any synchronization

The search needs one thing from a synchronization: each document of Paperless-ngx as a file of the archive account in Nextcloud, with the marker `[P<ID>]` of the document in the name of the file. [Paperless Sync](https://github.com/Dennis-Otto/paperless-sync) writes such files, with folders by correspondent, type and year, and so can any other way:

1. **Let Paperless put the marker into its file names.** The [file name format](https://docs.paperless-ngx.com/advanced_usage/#file-name-handling) of Paperless has the placeholder `{{ doc_pk }}`, the ID of the document. In the environment of Paperless, such as its `docker-compose.env`:

    ```text
    PAPERLESS_FILENAME_FORMAT={{ created_year }}/{{ correspondent }}/{{ title }} [P{{ doc_pk }}]
    ```

    Paperless then stores document 412 as `2026/ACME/Invoice [P412].pdf`. Its command [`document_renamer`](https://docs.paperless-ngx.com/administration/#renamer) renames the documents it already has, and each [storage path](https://docs.paperless-ngx.com/advanced_usage/#storage-paths) of Paperless needs the marker as well.

2. **Copy the files to the archive account, one way, from Paperless to Nextcloud.** The folder `media/documents/archive` of Paperless holds the PDFs with their recognized text, `media/documents/originals` the files as they came in.

    - **rclone**, or another WebDAV client, on a timer or in a container next to Paperless, with an [app password](https://docs.nextcloud.com/server/latest/user_manual/en/session_management.html#managing-devices) of the archive account `paperless`:

        ```sh
        rclone config create nextcloud webdav vendor=nextcloud \
          url=https://cloud.example.com/remote.php/dav/files/paperless/ \
          user=paperless pass=app-password --obscure
        rclone sync /path/to/paperless/media/documents/archive nextcloud:Paperless
        ```

    - **The Nextcloud desktop client**, signed in as the archive account, on a copy of the folder rather than the folder itself: it syncs both ways, and Paperless loses track of a file that is moved or deleted in its media folder.
    - **An external storage** with the files, mounted for the archive account alone and shared from there. A mount can't be shared until **Enable sharing** is switched on in its options, behind the gear of the storage under *External storage* in the administration settings. Nextcloud's search finds only the files it has scanned, so let a timer run `occ files:scan` for the storage. On a storage mounted for every user, each user owns the files they see there, and such a file stands for no document, unless you trust the storage, as the next point says.
    - **A Team folder, or an external storage mounted for several users or groups.** Such a mount has no account of its own: Nextcloud names each user who sees a file there as its owner, so the archive account can't name it. Trust it with `occ paperless_unified_search:trusted-mounts team:3 external:7`, and a file there stands for its document for each user who may only read it there.
        - `occ groupfolders:list` shows the ID of a Team folder, and `occ files_external:list` the mount ID of an external storage.
        - A user who may change a file there, or add files to its folder, sees none of its documents, since that user could have given a file any marker. So trust only a mount that nobody but the synchronization writes, also outside Nextcloud.
        - An external storage that a user adds in their personal settings never counts, and neither does a file that a user shares out of the mount.
        - The archive account stays: name the account that writes the archive, such as the one of Paperless Sync, and let it see the mount too. The notifications about new documents wait until it sees the file of a document.

3. **Share the archive read-only** with the users who may find its documents, and enter the archive account in the settings, as in the [configuration](#configuration).

**Paperless Sync with an archive for each user.** With **Who gets the documents** set to **Each user, those they own in Paperless**, Paperless Sync writes the documents of each user into their own files instead, and the search shows those too. A file of the user whom Paperless Sync gives the owner of a document stands for that document, besides the files of the archive account; a file renamed after a document of another owner stands for none.

- The account of the API token then needs **View** for **User**, to learn the usernames of the owners.
- With **Each user, those they own or may view in Paperless**, the files of the owners count the same way, but not the copies for the users who may only view a document: such a user finds it through a file of its owner or of the archive account that is shared with them. The settings, `occ paperless_unified_search:check` and the overview say so, with [what you can do](troubleshooting.md#paperless-sync-gives-each-user-their-own-archive).

### Tags that a user may see

Since its version 1.9.0, Paperless Sync can let a user see only the documents with some tags of Paperless: its setting **Tags that a user may see** takes a line for each such user, such as `robin = Robin, Household`. The search reads the same lines, so the administrator sets them in one place, and shows such a user only the documents that carry at least one of their tags in Paperless, whatever the case of the names, in the search, the smart picker, on the dashboard and in the notifications:

- The tags that Paperless sends with each document decide, never a file: a share of the archive that shows the user more, made by hand before, changes nothing, and neither does a file of theirs renamed after another document. Paperless Sync lists such shares in its settings so that you can remove them.
- Their own copies, which Paperless Sync writes while the archive account is its target user, stand for the documents with their tags, as do the files of the archive account that are shared with them read-only.
- A user without a line, such as you as the administrator, and every installation without Paperless Sync, sees what they saw before.
- A tag removed in Paperless hides its document from the user with the next search. While Paperless has none of their tags, after a typo or a rename, or the account of the API token may not view tags, such a user finds no document at all, never every document.

The administration settings list the users with tags below the archive account, and **Try a search** and `occ paperless_unified_search:search --explain` name a document without one of their tags *Not among the tags that robin may see* (`not tagged`).

The user reads it too: the section **Paperless** of their personal settings begins with *Your administrator lets you find only the documents that have one of these tags in Paperless: Robin, Household.*, and shows for such a user even when you let users choose neither of its settings, so that a search that comes back empty for another document doesn't look broken.

<picture>
  <source media="(prefers-color-scheme: dark)" srcset="images/diagrams/what-a-user-with-tags-sees.dark.svg">
  <img src="images/diagrams/what-a-user-with-tags-sees.svg" alt="What a user with tags sees: Paperless Sync lets robin see only the documents with the tag Robin. robin searches for invoice, and the search asks Paperless only for the documents with that tag. It checks the tags of each document that comes back: a document without the tag Robin stays hidden, not among her tags, even when a share of the archive shows robin its file. A document with the tag shows when robin can open its file, her own copy that Paperless Sync writes or a file of the archive account shared with her read-only, and otherwise stays hidden without a file. A user without a line, such as the administrator, sees every document as before.">
</picture>

#### A user with a saved view

Paperless Sync can also give a user the documents of a saved view of Paperless, such as an accountant those of the tax return: the line then names the view by its ID, beside tags or alone, such as `accountant = Taxes, view:3`. The search shows such a user the documents that Paperless Sync has put into their files, and no other ([decision 0644](decisions/0644-show-a-user-with-a-saved-view-the-copies-that-paperless-sync-gave-them.md)):

- **What Paperless Sync has decided counts,** for the tags of the line as well: what an excluded tag or the inbox of Paperless keeps back stays hidden, whatever the view shows, and so does a document that only a file of the user is named after.
- **A document shows once its copy is there,** and as long as it is. After a change of the view, of a tag or of the line, that takes until the next run of Paperless Sync.
- **You need to set nothing here.** The account of the API token needs no permission for saved views, and the view needs no share with it.
- **More than 500 documents** are too many to ask Paperless for them alone. The search then goes through everybody's documents, up to 500 hits for each page of results, and leaves out those of others. Where the documents of the user are rarer than that, a more precise term or the date filter finds them.

**Try a search** names a document without such a copy *Paperless Sync gave accountant no copy*, `occ paperless_unified_search:search --explain` calls it `not given`, and `occ paperless_sync:explain` with the ID of the document says why. While such a user asks for notifications, everybody's notifications about new documents may come about ten minutes later, as only the copy tells whether the view shows a document.

## Check that it works

1. Sign in as a user with whom the archive is shared, or as the archive account.
2. Open Nextcloud's search and search for a word from the text of a document, one that isn't in its file name.
3. Switch on **Search connected services**, in Nextcloud 35 the button **More from connected services**: the document shows under **Paperless documents**, and selecting it opens its file.

<figure markdown="span">
  ![The settings after a successful test of the connection: the URL, the stored token, the archive account and the message Connection successful. Settings saved.](https://github.com/Dennis-Otto/paperless-unified-search/raw/main/screenshots/03-admin-settings.png#only-light)
  ![The settings after a successful test of the connection: the URL, the stored token, the archive account and the message Connection successful. Settings saved.](https://github.com/Dennis-Otto/paperless-unified-search/raw/main/screenshots/03-admin-settings-dark.png#only-dark)
  <figcaption>The settings after a successful test of the connection</figcaption>
</figure>

No Paperless documents? [Troubleshooting](troubleshooting.md) finds the cause step by step.
