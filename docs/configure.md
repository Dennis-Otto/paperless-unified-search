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

--8<-- "README.md:how-it-works"

## A Paperless account for the search

The search asks Paperless with the API token of one Paperless account, and Paperless answers with the documents that this account may view, and no others. The account thus sets the limit of what anyone in Nextcloud can find: a document that it can't view never shows, whoever searches. Give it a Paperless account of its own that may only view documents, so that a token that leaks can change nothing. The settings set it up with one click, or four steps in Paperless do, which the pictures show in Paperless-ngx 3.

### With one click

Below the token, open **No token yet? Create the search account in Paperless**, enter the API token of a superuser of Paperless, and select **Create the search account and save**. The settings then add the user `nextcloud-search` to Paperless, which is neither **Superuser** nor **Admin** and may only view documents, correspondents, document types, tags, users and its UI settings, with a random password that nobody learns; get its API token; and save the settings with it, together with the URL, the archive account and the switches of the form, once the test of the connection passes. The token of the superuser only sets up the account: it is never stored, logged or sent back to the browser, and it goes only to the Paperless URL of the form, without redirects ([decision 0012](decisions/0012-create-the-search-account-with-a-one-time-superuser-token.md)). As for saving, Nextcloud asks for your password when you haven't confirmed it in the last 30 minutes.

Two choices, both on at first, say what else changes in Paperless. Each only adds the account: whoever may view or change something keeps it.

- **Let it view each new document** adds the workflow *Nextcloud search: view new documents*, with the trigger *Document Added* and an action *Assignment* that gives the account the permission to view, as under [Its documents](#its-documents).
- **Let it view what Paperless has** adds the account to the permission to view of every document, correspondent, document type and tag that Paperless has, as the bulk editor does with **Merge with existing permissions** on.

A user `nextcloud-search` that Paperless has already stays as it is: save the settings with its token, or delete the user in Paperless and try again. Paperless gives a name to one workflow alone, so a workflow *Nextcloud search: view new documents*, such as the one of an earlier set-up whose user you deleted, stays as it is too, and the set-up stops before it changes anything: delete the workflow in Paperless as well, or turn off **Let it view each new document**. A set-up that fails halfway removes the user and the workflow again, so that a second try starts afresh; when Paperless refuses that as well, the message names the user or the workflow that remains. Correspondents, types and tags that someone adds later in the web interface of Paperless still need the account in the **Default View Permissions** of that person, as [below](#the-names-of-correspondents-types-and-tags) says. Paperless takes new permissions into the index of its search a moment later, so right after the set-up a search may find a few documents less for some seconds. Paperless-ngx 2 with its default database, SQLite, updates the documents of each change of permissions in a task of its own and fails a change that comes meanwhile; the set-up then makes that change again after a pause, up to five times within a quarter of a minute, before it gives up. `occ paperless_unified_search:setup --create-account` does the same in a script ([Set up the app](reference.md#set-up-the-app)). With **Let it view what Paperless has**, Paperless changes the permissions of each document before it answers, so in an archive of tens of thousands of documents the set-up can take minutes, longer than a reverse proxy in front of Nextcloud waits by default (60 seconds with nginx). The page then shows a network error while the set-up goes on; reload it before you try again, as the account may exist by then. Use `occ` for such an archive, which no proxy cuts off, or raise the timeout of the proxy.

The steps below set up the same account by hand, for administrators who would rather not enter the token of a superuser in Nextcloud.

### The account

As an administrator of Paperless, open **Users & Groups** and add a user, such as `nextcloud`, that is neither **Superuser** nor **Admin** (staff). Under **Permissions**, give it **View** for **Document**, **Correspondent**, **DocumentType**, **Tag** and **UISettings**, and nothing else, as the picture of step 1 of *Configuration*, below, shows. The search reads nothing else: it asks for the documents of a term and, of each, only the ID, the title, the date, the IDs of its correspondent, its type, its tags and its owner, and the excerpt around the term; for the names of these correspondents, types and tags, which the results show; and, when the connection is tested, for what the account may do, which Paperless tells only an account that may view its UI settings. When [Paperless Sync gives each user the documents that they own](troubleshooting.md#paperless-sync-gives-each-user-their-own-archive), give it **View** for **User** as well: the search then reads the list of the users of Paperless and keeps only the ID and username of each, which tell whose files stand for the documents of an owner. [What each permission gives the search](#what-each-permission-gives-the-search) says what each of them does.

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
| **View** for **User** | Reads the usernames of Paperless, once in ten minutes and at once after a save of the settings and in `occ paperless_unified_search:check`, when Paperless Sync gives each user the documents that they own: a file of the user whom Paperless Sync gives the owner of a document then stands for it ([decision 0013](decisions/0013-trust-the-files-of-each-owner.md)) | The search shows only the files of the archive account, and the settings warn while Paperless Sync gives each owner an archive |
| **View** for **UISettings** | Lets the test of the connection ask Paperless what the account may do, for the warnings about the token | No warnings at all, and `occ paperless_unified_search:check` says that Paperless doesn't tell |
| **View** for **Note** | Shows the words of the note of a result that only its note matched, such as for `notes:transfer`, on Paperless-ngx 3.6.2 and newer, which send them only to an account that may view notes; older versions send them without it | On Paperless-ngx 3.6.2 and newer, such a result shows without the words of its note; the note still finds it |
| **Add**, **Change** or **Delete** | Nothing: the search only reads | Nothing is missing; the settings warn about any of them for documents, and about adding or changing users or changing groups, since whoever gets hold of such a token may change documents too |

The contract tests check this table against real Paperless-ngx 2.20 and 3.x every week and in every pull request that changes the app, together with the workflow and the permissions of the steps above.

To see what the search can find at most, sign in to Paperless as the account and search there: the search of Nextcloud finds the same documents, of which each user then sees those whose files they can open. A token of a superuser works as well, but whoever gets hold of it may also change and delete every document: a view-only account is the safer choice. The test of the connection says so: the settings warn below the token about an account that is a superuser or an admin, or may add, change or delete documents, and about one that may not view correspondents, document types or tags, or those of the newest documents that another user owns, and [Troubleshooting](troubleshooting.md#warnings-about-the-api-token) says what to do about each warning.

--8<-- "README.md:configuration"

### When the test of the connection fails

**Test connection and save** saves the connection only once Paperless answers, and the message says what failed. While a connection is stored, it saves the archive account and the three switches all the same, so that you can turn them off while Paperless is down; the URL, the API token and **Paperless runs in my local network** stay as they were. [Troubleshooting](troubleshooting.md#when-the-test-of-the-connection-fails) lists every message, with what to do about it.

--8<-- "README.md:languages"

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

--8<-- "README.md:any-sync"

## Check that it works

1. Sign in as a user with whom the archive is shared, or as the archive account.
2. Open Nextcloud's search and search for a word from the text of a document, one that isn't in its file name.
3. Switch on **Search connected services**: the document shows under **Paperless documents**, and selecting it opens its file.

<figure markdown="span">
  ![The settings after a successful test of the connection: the URL, the stored token, the archive account and the message Connection successful. Settings saved.](https://github.com/Dennis-Otto/paperless-unified-search/raw/main/screenshots/03-admin-settings.png#only-light)
  ![The settings after a successful test of the connection: the URL, the stored token, the archive account and the message Connection successful. Settings saved.](https://github.com/Dennis-Otto/paperless-unified-search/raw/main/screenshots/03-admin-settings-dark.png#only-dark)
  <figcaption>The settings after a successful test of the connection</figcaption>
</figure>

No Paperless documents? [Troubleshooting](troubleshooting.md) finds the cause step by step.
