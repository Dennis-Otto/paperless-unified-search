---
description: "Reference of Paperless Unified Search for administrators: every setting and its app config key, occ, the routes of the settings and the search, compatibility, data flows, the log, and uninstalling."
---

<!-- A list inside a list takes four spaces here, as the website shows it flat below that. -->
<!-- markdownlint-configure-file { "MD007": { "indent": 4 } } -->

# Reference

Everything the app knows of, to look up: the settings, the keys in which Nextcloud keeps them, the routes, the versions that the tests cover, where data goes, and what stays when the app goes.

## Settings

The settings are under **Administration settings → Paperless Unified Search**, for administrators only, and hold for every user of the Nextcloud. **Test connection and save** stores the connection only once Paperless answers, and while one is stored, a failed test still stores the archive account, the three switches and the tab in the sidebar of Files; it and **Disconnect** ask for the password when it wasn't confirmed in the last 30 minutes.

| Setting | What it does | Default | App config key |
| --- | --- | --- | --- |
| **Paperless URL** | The address of Paperless, with a path when Paperless runs under one, such as `https://paperless.example.com` | — | `paperless_url` |
| **Paperless runs in my local network** | Lets Nextcloud reach this URL, and no other, at an address of the local network, without redirects ([details](configure.md#paperless-in-your-local-network)) | Off | `allow_local` |
| **Paperless API token** | The token of the Paperless account of the search; blank keeps the stored one, for the same server | — | None: in Nextcloud's credentials manager, as `paperless_unified_search.api-token` |
| **Archive account** | The Nextcloud account whose files stand for the documents; blank takes the account of Paperless Sync | The account of Paperless Sync | `archive_owner` |
| **Always include Paperless in global search** | Asks Paperless in every search of every user, without **Search connected services**; reload Nextcloud after a change | Off | `always_search` |
| **Let users include Paperless in all their searches** | Lets each user choose **Always search my Paperless documents** and list the documents of a search on their dashboard, in their personal settings; off hides both, and the search and the dashboard ignore what users chose | On | `personal_always_search` |
| **Let users ask for notifications about new documents** | Lets each user save searches for notifications in their personal settings; off hides the choice, and the job asks Paperless nothing | On where Nextcloud has a memory cache, until an administrator chooses | `new_document_alerts` |
| **Show the tab Paperless in the sidebar of Files** | Shows in the details of a file what the search shows of its document; off, nobody has the tab ([details](configure.md#the-tab-in-the-sidebar-of-files)) | On | `document_tab` |
| **Also show the tags, the archive serial number and the custom fields there** | Shows them to everybody who can open the file; the custom fields need **View** for **CustomField** in Paperless | Off | `document_tab_complete` |
| **Also show the notes of the document there** | Shows them to everybody who can open the file, with their dates, and with their authors where the account of the token may view users | Off | `document_tab_notes` |
| **Address of Paperless in the browser** | The address of the link **Open in Paperless** in the tab, and of the [links to documents in Paperless](configure.md#links-to-documents-in-paperless) that show their files; blank, there is neither | None | `paperless_public_url` |
| **Group that gets the link in the tab** | The ID of the group whose members get the link; blank, every user gets it | Every user | `paperless_link_group` |

**Disconnect** deletes the URL, the token, the switches, the choices for the tab in the sidebar of Files, the archive account, the version of Paperless, the progress of the notifications about new documents and the history of the problems. **Clear history** deletes only the history. *At a glance*, at the top of the page, shows how the search stands and stores nothing.

### Personal settings

Under **Personal settings → Paperless**, each user can select **Always search my Paperless documents**: every search of their own then asks Paperless without **Search connected services**, from the next page that they open, and the terms go to the Paperless server even when they look for a file or a contact. The checkbox saves as it changes. The section shows while Paperless is connected with an archive account and the administrators let users choose one of the settings below, or the user may see only the documents with some tags or of a saved view; while **Always include Paperless in global search** is on, it shows the checkbox ticked and greyed out, as every search includes Paperless anyway.

| Setting | Default | User preference |
| --- | --- | --- |
| **Always search my Paperless documents** | Off | `always_search` of the app, stored only while it is chosen |
| **My Paperless searches on the dashboard** | None | `dashboard_search` of the app, a lazy value, stored only while there is a search, as JSON: the first search in `term`, up to 500 characters, and the title of its list in `title`, up to 60, and the others, up to 4, in the list `more`, each with a `term` and a `title` |
| **Notify me about new documents** | Off | `new_document_alerts` of the app, a lazy value, stored only while it asks for something, as JSON: `everyDocument`, and the saved searches in `terms` |

An administrator reads the choice of a user with `occ user:setting <user> paperless_unified_search always_search` and takes it back with `occ user:setting <user> paperless_unified_search always_search --delete`. While **Let users include Paperless in all their searches** is off, the stored choices stay but count for nothing; they count again once it is on.

## App configuration

Nextcloud keeps the settings in its app configuration, which `occ` reads:

```sh
occ config:list paperless_unified_search
occ config:app:get paperless_unified_search paperless_url
```

| Key | Holds |
| --- | --- |
| `paperless_url` | The URL of Paperless, as the settings stored it: without a slash at its end, with the host in its ASCII form |
| `allow_local` | Whether Paperless runs in the local network |
| `archive_owner` | The ID of the archive account, as Nextcloud spells it; missing when the settings take the account of Paperless Sync |
| `trusted_mounts` | The Team folders and external storages whose files stand for documents besides those of the archive account, separated by spaces, such as `team:3 external:7`; missing when there are none. `occ paperless_unified_search:trusted-mounts` changes it |
| `always_search` | Whether every search asks Paperless |
| `personal_always_search` | Whether users may choose to include Paperless in every search of their own, and to list the documents of a search on their dashboard; missing means yes |
| `new_document_alerts` | Whether users may ask for notifications about new documents; missing means yes where Nextcloud has a memory cache |
| `document_tab` | Whether the sidebar of Files has the tab **Paperless**; missing means yes |
| `document_tab_complete` | Whether the tab also shows the tags, the archive serial number and the custom fields; missing means no |
| `document_tab_notes` | Whether the tab also shows the notes of the document; missing means no |
| `paperless_public_url` | The address of Paperless for the link in the tab and the previews of pasted links, without a slash at its end; missing when there is neither |
| `paperless_link_group` | The ID of the group whose members get the link; missing when every user gets it |
| `new_document_alerts_progress` | How far the job of the notifications has come, as JSON: the hash of the URL of the server, the highest ID seen, the moment of the last answer, the documents that wait for their files with their titles, the IDs that Paperless skipped in the last hour, and the failures in a row with the end of the rest; a lazy key. The job deletes it while nobody asks for notifications |
| `paperless_version`, `paperless_api_version` | The versions of Paperless and of its API, such as `3.3.0` and `10`, as its last answer named them |
| `token_warnings` | The warnings about the account of the API token that the last test of the connection found, separated by commas: `superuser`, `staff`, `changes_documents`, `hides_correspondents`, `hides_document_types`, `hides_tags`, `hides_names_of_others`, `hides_users`, `hides_notes` and `hides_custom_fields`, of which the settings show `hides_users` and `hides_custom_fields` only while something needs them; missing when there are none, or Paperless didn't say. A lazy key |
| `diagnostics` | The history of the problems of the search, as JSON; a lazy key, which Nextcloud loads only when it is read |
| `diagnostics_pending` | Whether a failure in the history still waits for a search that works |

The account of Paperless Sync is `occ config:app:get paperless_sync target_user`. Whether it gives each user their own archive is `occ config:app:get paperless_sync ownership`: with `per-user` and `per-user-shared`, the files of the user of the owner of each document count too, by its `user_map` and `user_group`, and with `per-user-shared` the settings [say](troubleshooting.md#paperless-sync-gives-each-user-their-own-archive) that the copies for the users who may only view a document don't. Which users may see only the documents with some tags is the lazy key `occ config:app:get paperless_sync user_tags`, Paperless Sync's setting **Tags that a user may see**: a line for each such user, such as `robin = Robin, Household`, which [Tags that a user may see](configure.md#tags-that-a-user-may-see) explains. Between the tags, `view:3` stands for the saved view of Paperless with the ID 3: the documents of such a user are those that Paperless Sync has noted for them in its table `paperless_sync_export`, of which the app reads the columns `owner_uid`, `document_id` and `path`, and the settings show the view by its name from the lazy key `known_user_views`.

Keys that an older version left and this one no longer reads go with the next update: Nextcloud runs the repair step *Remove the last failed search that Paperless Unified Search 0.3.0 kept* after every update of the app and on `occ maintenance:repair`, and it deletes `last_failure` and `last_recovery`, which the history of the problems replaced in 0.4.0.

Change the settings in the administration settings, which test the connection first. `occ config:app:set` can still turn a switch on or off, such as `occ config:app:set paperless_unified_search always_search --value=true --type=boolean`, which every user's next reload takes. Don't change `paperless_url` that way: the stored token would follow the URL to the new server, which the settings prevent by asking for the token again.

## Set up and check it with occ

Five commands of `occ` do without a browser what the settings do, and more: they set the app up for Ansible, Docker and other scripts, test it for monitoring, and say why a user doesn't find a document.

| Command | What it does | Exit code |
| --- | --- | --- |
| `paperless_unified_search:setup` | Tests the connection with the URL and the token, then saves the settings, as **Test connection and save** does | 0 once saved, 1 when Paperless doesn't answer or a setting is wrong, 2 for a wrong call, such as a missing `--url` or an empty token source |
| `paperless_unified_search:test` | Tests the connection with the stored settings, names the version of Paperless and warns about a token that may do too much or too little | 0 when Paperless answers, 1 otherwise |
| `paperless_unified_search:search <user> <term>` | Searches as the user and says for each document whether it shows to them, with `--explain` why not | 0 once Paperless answered, 1 when it didn't or the user doesn't exist, 2 for an empty term or a wrong `--limit` |
| `paperless_unified_search:check` | Tests the connection, the account of the API token and the archive account, counts the documents that have a file, and lists how the archive is shared; with `--json` as one object for a monitoring | 0 when the search can show documents, 1 otherwise |
| `paperless_unified_search:trusted-mounts [<mount>...]` | Lists or sets the Team folders and external storages whose files stand for documents besides those of the archive account, such as `team:3 external:7` | 0, or 2 for a name that is neither `team:<ID>` nor `external:<ID>` |

### Set up the app

The token never goes on the command line, where the history of the shell and the list of processes would show it to others: `setup` reads it from the standard input with `--token-stdin`, or from an environment variable with `--token-env=NAME`. An option that you leave out keeps its stored value, and without a token the stored one stays, but only for the server it was saved for, as on the settings page.

While a connection is stored, a failed test still saves `--archive-account`, the switches other than `--allow-local` and the options of the tab in the sidebar of Files, as on the settings page, so that a script can turn them off while Paperless is down. The command exits with 1 all the same.

| Option | Sets |
| --- | --- |
| `--url=URL` | The address of Paperless, such as `https://paperless.example.com`; required |
| `--token-stdin`, `--token-env=NAME` | The API token, from the first line of the standard input or from the environment variable `NAME` |
| `--archive-account=ID` | The account that owns the synchronized files; empty for the account of Paperless Sync |
| `--allow-local`, `--no-allow-local` | **Paperless runs in my local network** |
| `--always-search`, `--no-always-search` | **Always include Paperless in global search** |
| `--personal-always-search`, `--no-personal-always-search` | **Let users include Paperless in all their searches** |
| `--new-document-alerts`, `--no-new-document-alerts` | **Let users ask for notifications about new documents** |
| `--document-tab`, `--no-document-tab` | **Show the tab Paperless in the sidebar of Files** |
| `--document-tab-complete`, `--no-document-tab-complete` | **Also show the tags, the archive serial number and the custom fields there** |
| `--document-tab-notes`, `--no-document-tab-notes` | **Also show the notes of the document there** |
| `--public-url=URL` | **Address of Paperless in the browser**; empty for no link in the tab and no previews of pasted links |
| `--link-group=ID` | **Group that gets the link in the tab**; empty for every user |
| `--create-account` | Creates the search account `nextcloud-search` in Paperless with the API token of a superuser, which is not stored, and saves the settings with the token of that account |
| `--view-new-documents`, `--no-view-new-documents` | With `--create-account`: **Let it view each new document**, on unless you turn it off |
| `--view-existing`, `--no-view-existing` | With `--create-account`: **Let it view what Paperless has**, on unless you turn it off |

On a server, as the user of the web server:

```sh
printf '%s\n' "$PAPERLESS_TOKEN" | sudo -u www-data php occ paperless_unified_search:setup \
  --url=https://paperless.example.com --archive-account=paperless --token-stdin
```

With the token of a superuser of Paperless, which creates the search account and goes nowhere else:

```sh
printf '%s\n' "$PAPERLESS_SUPERUSER_TOKEN" | sudo -u www-data php occ paperless_unified_search:setup \
  --url=https://paperless.example.com --archive-account=paperless --create-account --token-stdin
```

With Docker Compose and the image of Nextcloud, from a file that only you can read:

```sh
docker compose exec -T --user www-data nextcloud php occ paperless_unified_search:setup \
  --url=http://paperless:8000 --archive-account=paperless --allow-local --token-stdin \
  < paperless-token.txt
```

With Ansible, from its vault, and without the token in its output:

```yaml
- name: Connect Paperless Unified Search to Paperless-ngx
  ansible.builtin.command:
    argv: [php, occ, paperless_unified_search:setup, --url=https://paperless.example.com,
           --archive-account=paperless, --token-stdin]
    chdir: /var/www/nextcloud
    stdin: "{{ vault_paperless_token }}"
  become: true
  become_user: www-data
  no_log: true
```

### Explain a hidden document

The search leaves out every document that has no file of the archive account that the searching user can open, without a trace: twelve documents that `jamie` may not open look exactly like none. `search` lists the documents that Paperless ranks first, 10 by default and up to 50 with `--limit`, with whether each shows to the user, and `--explain` names the reason of each one that doesn't:

```console
$ occ paperless_unified_search:search jamie invoice --limit=6 --explain
+-----+-----------------------------------+------------+--------------------------------------------------------------------------------+
| ID  | Title                             | Verdict    | File                                                                           |
+-----+-----------------------------------+------------+--------------------------------------------------------------------------------+
| 412 | Electricity invoice - August 2026 | shown      | /Paperless/2026/Electricity invoice - August 2026 [P412].pdf                   |
| 389 | Home insurance renewal            | not shared | /Private/Home insurance renewal [P389].pdf of paperless, not shared with jamie |
| 371 | Internet invoice - July 2026      | shown      | /Paperless/2026/Internet invoice - July 2026 [P371].pdf                        |
| 356 | Water bill 2026                   | no file    |                                                                                |
| 344 | Old invoice                       | not owned  | /Scans/Old invoice [P344].pdf of jamie                                         |
| 330 | Parking receipt                   | writable   | /Inbox/Parking receipt [P330].pdf of paperless, jamie may write it             |
+-----+-----------------------------------+------------+--------------------------------------------------------------------------------+
Paperless found 12 document(s) for "invoice"; 2 of the 6 above show to jamie.
Writable (330): jamie may change the file of the archive account paperless, or add files to its folder, so anyone with that share could have given it the marker of the document. Share it read-only with jamie.
Not shared (389): the archive account paperless has the file, but hasn't shared it with jamie. Share the file, or a folder that holds it, read-only with jamie.
Not owned (344): jamie sees a file with the marker of the document, but only the files of the archive account paperless stand for documents.
No file (356): no file of the archive account paperless has the marker of the document, such as [P356], in its name. The synchronization hasn't written it yet, or names files without it.
```

Four more verdicts come with settings that not everyone uses:

- `not tagged`: Paperless Sync lets the user see only the documents with some tags (see *Tags that a user may see*), and the document has none of them. This question comes first, whatever files the user can open.
- `not given`: the same for a user with [a saved view](configure.md#a-user-with-a-saved-view): Paperless Sync has put no copy of the document into their files.
- `other owner`: with an archive for each user of Paperless Sync, the user sees a file with the marker of the document, but Paperless names another owner of it.
- `writable mount`: the file lies in a Team folder or an external storage that you [trust](#trust-a-team-folder-or-an-external-storage), but the user may write there.

<picture>
  <source media="(prefers-color-scheme: dark)" srcset="images/diagrams/why-a-document-does-not-show.dark.svg">
  <img src="images/diagrams/why-a-document-does-not-show.svg" alt="Why a document does not show: Paperless finds document 389 when jamie searches, and occ paperless_unified_search:search jamie invoice --explain asks four questions in turn. Does jamie see a file of the archive account with [P389] in its name? Then the document shows, unless jamie may change that file or add files to its folder: then it is writable, since jamie could have named it so, and sharing it read-only with jamie shows it. Otherwise, does the archive account have such a file in its own folders? Then it is not shared with jamie, and sharing the file or its folder read-only with jamie shows it. Otherwise, does jamie see a file with the marker of another account? Then it is not owned, since only files of the archive account stand for documents. Otherwise there is no file, and the synchronization has yet to write one with the marker in its name.">
</picture>

Without `--explain`, `search` decides as the search itself does, with one search of the file cache, and calls every document that doesn't show `hidden`; with it, a search of the file cache follows for each further question, for the documents that are still unexplained. `--json` writes the documents for scripts, each with its `id`, `title`, `verdict`, `path` and `owner`. In a Team folder or an external storage that you trust, as below, a file that the user may write shows as `writable mount` in the table and as `writable_mount` in `--json`: let the user only read the folder there.

When you know the document, ask about it alone, with the marker of its file as the term, whatever its words:

```sh
occ paperless_unified_search:search jamie '[P412]' --explain
```

When the account of the API token sees no such document in Paperless, the command says so and exits with 1: no user can find it then.

A term such as `like:[P412]` finds the documents similar to document 412 only for a user whom document 412 shows to, as in the search. For anyone else, `search` lists no document and says instead whether document 412 shows to them, with `--explain` why not, and `--json` names it in `hiddenSource`; *Try a search* in the settings does the same.

### Check the whole set-up

`check` tests the connection, what the account of the API token may do and the archive account, with a warning when Paperless Sync also gives each user copies of the documents that they may view, which the search doesn't show, and compares the documents that the account of the API token sees in Paperless with the files whose names carry their markers: those of the archive account and, when Paperless Sync gives each user the documents that they own, those of the user of each owner, in that user's folders, as the search counts them:

```console
$ occ paperless_unified_search:check
✓ Paperless 3.3.0 (API 10) answers at https://paperless.example.com.
✓ The account of the API token may change no document, and may view correspondents, document types, tags and notes.
✓ The archive account is paperless, the account of Paperless Sync.
! Coverage: 1,180 of 1,234 Paperless document(s) have a file of the archive account. Without one, among others: 17, 18, 19, 20, 23, 31, 40, 41, 42, 57; --all names each.
! Shared: 2 users, 2 groups.
! /Paperless/Inbox is shared with the user sam with write permission, so the search shows sam none of the documents in it. Share it read-only.
```

Documents without a file are no failure, as long as the search can show others: the synchronization may not have written them yet, or leaves some out on purpose. The line names the first ten by their IDs, and `check --all` each of them; so does the line about files whose document the account of the API token doesn't see in Paperless, as after a document was deleted there. When not one document has a file, as with an archive account that owns none of the synchronized files, `check` exits with 1 and says what to correct. `search --explain` with the marker of such a document, such as `[P412]`, says why it doesn't show.

An account of the token that may change documents, or may not view correspondents, document types or tags, gets a line with `!` and what to change, and so does one of which Paperless doesn't say what it may do, without the permission to view its UI settings; a question for it that gets no answer in time only says to run the check again. None of them fails the check.

Last, `check` lists with whom the archive account shares its files: the users, groups and teams, each once, other recipients such as conversations of Talk, and the public links. Each share that allows changes gets a warning with its path and its recipient, since whoever may write into the archive could give a file the marker of any document, and the search shows them none of the documents in it. `check` exits with 0 all the same, as the search still shows documents to the others.

For a monitoring, `check --json` writes one object instead of the lines, with the same exit code:

```console
$ occ paperless_unified_search:check --json
{
    "showsDocuments": true,
    "paperless": {
        "url": "https://paperless.example.com",
        "answers": true,
        "version": "3.3.0",
        "apiVersion": "10",
        "failure": null
    },
    "archiveAccount": "paperless",
    "documents": {
        "count": 1234,
        "withFile": 1232,
        "withoutFile": [
            1198,
            1233
        ],
        "withoutDocument": []
    },
    "searchesFailSince": null,
    "messages": [
        {
            "level": "ok",
            "text": "Paperless 3.3.0 (API 10) answers at https://paperless.example.com."
        }
    ]
}
```

- **`showsDocuments`** is what the exit code says: whether the search can show a document.
- **`paperless`** holds the answer to the test of the connection, or in `failure` the [code of its failure](reference.md#the-routes-of-the-settings), such as `timeout` or `unauthorized`.
- **`documents`** counts what Paperless has and how many of them have a file, and names each one without a file, and each file without a document, by its ID, also without `--all`. What Paperless doesn't tell is `null`.
- **`searchesFailSince`** is the moment of the last failed search while none has worked since.
- **`messages`** are the lines of `check`, each with its `level`: `ok`, `warning` or `error`. An error goes to the error output as well.

### Trust a Team folder or an external storage

A Team folder, or an external storage mounted for several users or groups, has no account of its own that owns its files: Nextcloud names each user who sees a file there as its owner, so the archive account can't name such a mount. `trusted-mounts` trusts it besides the archive account, a Team folder by its ID, as `occ groupfolders:list` shows it, and an external storage by its mount ID, as `occ files_external:list` shows it. The names replace the stored ones:

```console
$ occ paperless_unified_search:trusted-mounts team:3 external:7
Trusted mounts: team:3, external:7. Their files stand for documents for each user who may only read them there.
```

A file with the marker of a document in such a mount then stands for that document for each user who may only read it there, and the settings name the trusted mounts below the shares. A user who may change a file there, or add files to its folder, sees none of its documents, since that user could have given a file any marker. So trust only a mount that nobody but the synchronization writes, also outside Nextcloud, such as the media folder of Paperless, mounted read-only for a group. An external storage that a user adds in their personal settings never counts, and neither does a file that a user shares out of the mount. `--none` trusts none again. Both `trusted-mounts` and `check` warn about a trusted mount that the archive account sees nothing of, such as one with a mistyped ID. `check` can't count the files of a trusted mount, which belong to no account, and says so; it doesn't fail without a file of the archive account then.

### In the administration overview

**Administration settings → Overview** checks the app among the other setup checks of Nextcloud, and so does `occ setupchecks`. It warns, with a link to the settings of the app, when:

- the search shows no Paperless documents for a reason that an administrator corrects: a token that Nextcloud can no longer decrypt, no archive account or one that doesn't exist, or a search that failed with none working since;
- the archive account shares files with write permission;
- Paperless Sync also gives each user copies of the documents that they may view, which the search doesn't show, with a link to [what you can do](troubleshooting.md#paperless-sync-gives-each-user-their-own-archive);
- the last test of the connection found that the account of the token may change documents, or may not view what the results show.

Otherwise it names the Paperless that the app is connected to, with the version of its last answer, and how the archive is shared. It reads only what the app stored and the shares in the database of Nextcloud, and sends no request to Paperless, so the overview opens as fast as without it.

## The routes of the settings

The settings page saves through five routes of the app and reads through three more, which only administrators may call, each with Nextcloud's CSRF token, and the personal settings through three more that every user who signed in may call, as well as the one that says whether searches fail and the one of the tab in the sidebar of Files. A script calls the eight with the login of an administrator, and the others with the login of the user whose choice they store, each with the header `OCS-APIRequest: true`, as the end-to-end tests do; `/index.php` goes before `/apps` where Nextcloud runs without pretty URLs.

- `POST /apps/paperless_unified_search/settings`
    - Tests the connection and saves, with the parameters `url`, `token`, `archiveOwner`, `allowLocal`, `alwaysSearch`, `personalAlwaysSearch`, `newDocumentAlerts`, `documentTab`, `documentTabComplete`, `documentTabNotes`, `publicUrl` and `linkGroup`; asks for the password.
- `POST /apps/paperless_unified_search/settings/account`
    - **Create the search account and save**, with the parameters above, and in place of `token` with `superuserToken`, which it neither stores nor logs, and `viewNew` and `viewExisting`, both on unless `false`; asks for the password.
- `DELETE /apps/paperless_unified_search/settings`
    - **Disconnect**: deletes the settings, the token and the history; asks for the password.
- `DELETE /apps/paperless_unified_search/settings/diagnostics`
    - **Clear history**.
- `GET /apps/paperless_unified_search/settings/state`
    - **At a glance**: tests the connection with the stored settings, as `occ paperless_unified_search:test` does, and answers under `state` for `connection`, `archive` and `searches` a `level`, one of `ok`, `warning`, `error` and `todo`, and a `text` in the language of the administrator, and under `shares` how the archive account shares its files.
- `GET /apps/paperless_unified_search/settings/users`
    - Up to ten accounts whose ID or name holds the parameter `search`, each with its `id` and `name`, for the fields that take an account.
- `GET /apps/paperless_unified_search/settings/groups`
    - The same for the groups, for **Group that gets the link in the tab**.
- `POST /apps/paperless_unified_search/settings/try`
    - **Try a search**: searches with the parameter `term` as the account `user` and says for each document whether it shows and why not, with its ID, title and tags alone; for the marker of a document such as `[P412]`, about that one alone; for a term such as `like:412` whose document 412 doesn't show to the account, no document, and that one with its verdict in `hiddenSource`; the log records which administrator tried a search as whom, without the term.
- `POST /apps/paperless_unified_search/personal`
    - **Always search my Paperless documents** of the user who signed in, with the parameter `alwaysSearch`; answers `{"alwaysSearch": true}` or `false`, and HTTP 403 with the code `not_allowed` while the administrators don't let users choose.
- `POST /apps/paperless_unified_search/personal/dashboard`
    - **My Paperless searches on the dashboard** of the user who signed in, with the parameter `searches`, a list of up to 5 with a `term` and a `title` each, empty for none; or with `term` and `title` alone for the first list, which leaves the others as they are. Answers `searches` as the server keeps them, the first one's `term` and `title` by themselves, and `checked`, which is `false` when Paperless didn't answer whether it can read a new search; a refusal names with `list` the number of the search that it is about.
- `POST /apps/paperless_unified_search/personal/alerts`
    - **Notify me about new documents** of the user who signed in, with the parameters `everyDocument` and `terms`, a list; answers the choice as the server keeps it, and `checked`, which is `false` when Paperless didn't answer whether it can read each new search.
- `GET /apps/paperless_unified_search/search/state`
    - Whether searches fail now, `{"fails": true}` or `false`, which an empty page of results doesn't tell; the dialog of **Find similar documents in Paperless** asks it.
- `GET /apps/paperless_unified_search/files/{fileId}/document`
    - What the tab in the sidebar of Files says to the user who signed in about the file with this ID: `state`, which is `document` with the `document` for a file that stands for one, `away` while Paperless doesn't answer, and `none` for every other file, whatever the reason.

```sh
curl -u admin -H 'OCS-APIRequest: true' -H 'Accept: application/json' \
  --data-urlencode 'url=https://paperless.example.com' \
  --data-urlencode 'archiveOwner=paperless' \
  --data-urlencode "token@$HOME/.paperless-token" \
  'https://cloud.example.com/apps/paperless_unified_search/settings'
```

`token@file` hands the token over in a file, which keeps it out of the history of the shell and the list of processes. Send every setting that you want to keep: a save without `alwaysSearch` or `allowLocal` turns the switch off, and one without `archiveOwner` takes the account of Paperless Sync. Without `personalAlwaysSearch`, `newDocumentAlerts` or one of the parameters of the tab, that choice stays.

A save answers HTTP 200 with the settings as JSON, never with the token:

- **The connection:** `url`, `tokenConfigured`, `tokenUnreadable`, `allowLocal`, `paperlessVersion`, `paperlessApiVersion` and `tokenWarnings`, the [warnings about the account of the token](troubleshooting.md#warnings-about-the-api-token) as the key `token_warnings` names them, but `hides_tags_of_users` in place of `hides_tags` while Paperless Sync lets a user see only the documents with some tags, without a saved view, empty when there are none or Paperless didn't say.
- **The archive:** `archiveOwner`, `archiveOwnerMissing`, `syncAccount`, the account of Paperless Sync, and `perUserArchives`, whether Paperless Sync also gives users copies of the documents that they may only view.
- **The switches:** `alwaysSearch`, `personalAlwaysSearch` and `newDocumentAlerts`.
- **The tab in the sidebar of Files:** `documentTab`, `documentTabComplete`, `documentTabNotes`, `publicUrl` and `linkGroup`.
- **After a failed test,** while a connection is stored: the settings as stored, with `connectionFailure`, the `message` and the `code` of the failure.
- **After the set-up of the search account:** `searchAccount`, with its `username`, whether a `workflow` lets it view new documents, and how many `documents` and `names` it may view since.

A refusal answers HTTP 400, or 500 when something after the test failed, with the `message` to show in the language of the administrator and a `code`:

| Code | Means |
| --- | --- |
| `invalid_url`, `unsupported_scheme`, `url_extras`, `host_not_ascii` | The URL isn't one, isn't HTTP or HTTPS, has credentials, a query or a fragment, or a host that isn't in its ASCII form |
| `token_required`, `token_for_other_server` | No token is stored, or the stored one is for another server |
| `unknown_archive_account` | The archive account doesn't exist |
| `invalid_public_url` | The address of Paperless in the browser is no address of the web, or carries credentials, a query or a fragment |
| `unknown_link_group` | No group has the ID for the link to Paperless |
| `superuser_token_required`, `not_superuser` | Creating the search account: no token of a superuser was entered, or the token belongs to no superuser of Paperless |
| `search_account_exists` | Creating the search account: Paperless has the user `nextcloud-search` already, which stays as it is |
| `search_workflow_exists` | Creating the search account with **Let it view each new document**: Paperless has the workflow *Nextcloud search: view new documents* already, which stays as it is; delete it, or turn the choice off |
| `search_account_left` | Creating the search account failed halfway, and Paperless refused to remove the user, the workflow or both again: delete what the message names in Paperless |
| `unauthorized` | Paperless refused the token, with HTTP 401 or 403 |
| `not_found` | HTTP 404: the path of the URL is wrong |
| `redirect` | The URL forwards, and with the local network Nextcloud follows no redirect |
| `http` | Another status, such as an error of Paperless with 5xx, or HTTP 400 of a proxy |
| `disallowed_host` | HTTP 400: Paperless refused the host name of the URL, as Paperless-ngx 3.5 does for any other than the host of `PAPERLESS_URL` and `localhost` once `PAPERLESS_URL` is set; adding the host name to `PAPERLESS_ALLOWED_HOSTS` of Paperless fixes it |
| `unsupported_version` | HTTP 406: Paperless is older than 2.16 and doesn't speak version 9 of its API; updating Paperless-ngx fixes it |
| `newer_api` | HTTP 406 to version 10 of the API, the newest that the app knows, which it asks for once Paperless named it: Paperless is newer than the app, and updating Paperless Unified Search fixes it. A Paperless that was downgraded or restored from an older backup answers the same way until **Test connection and save** asks it again |
| `not_paperless` | The answer isn't a list of documents of Paperless-ngx |
| `local_address` | Nextcloud refused the address of the local network |
| `tls`, `tls_handshake` | Nextcloud doesn't trust the certificate, or couldn't set up an encrypted connection |
| `unknown_host`, `timeout`, `unreachable` | The host doesn't resolve, Paperless didn't answer in time, or the connection failed |
| `internal` | Something after the test failed, such as the database; the log of Nextcloud has it |

**Try a search** and the personal settings have codes of their own, besides those of a request that failed:

| Code | Means |
| --- | --- |
| `no_term`, `unknown_user` | **Try a search** got no term, or a user ID that no account has |
| `not_configured`, `no_archive_account` | The search has no connection, or no archive account that exists |
| `unknown_document` | Paperless has no document with the ID of a term such as `like:412` or `[P412]` that its account may view |
| `query_rejected` | Paperless can't read the term; for the search of the dashboard, with the `term`, and for the saved searches, with the number of its `line` as well |
| `too_many_searches`, `search_too_long` | More than 10 saved searches, or one of more than 500 characters |
| `not_allowed`, `not_signed_in` | HTTP 403 while the administrators don't let users choose, or HTTP 401 without a login |

[Troubleshooting](troubleshooting.md#when-the-test-of-the-connection-fails) says what to do about each.

## The search and the smart picker

| | ID | Where |
| --- | --- | --- |
| The search provider | `paperless_unified_search_documents` | **Paperless documents** in Nextcloud's search, and `GET /ocs/v2.php/search/providers/paperless_unified_search_documents/search?term=…` in its OCS API, with `limit` (5 by default, up to 50) and `cursor` |
| The provider of the smart picker | `paperless_unified_search-documents` | **Paperless documents** in the smart picker of Talk, Text, Deck and Mail |

[Use it from scripts and AI assistants](usage.md#use-it-from-scripts-and-ai-assistants) shows the answer of the API.

## The dashboard widgets

### New in Paperless

- **ID:** `paperless_unified_search-recent`, *New in Paperless*, offered once the settings name a Paperless and an archive account that exists.
- **Items:** `GET /ocs/v2.php/apps/dashboard/api/v2/widget-items?widgets[]=paperless_unified_search-recent` with `limit` (7 by default, up to 30), as Nextcloud's dashboard and its apps ask for them: the newest documents that the user can open, each with its title, a line with the day that Paperless added it, its correspondent, its type and up to two of its tags, the link and the preview of its file, and as `sinceId` the moment that Paperless added it; `sinceIds[paperless_unified_search-recent]` with such a moment lists only the documents added after it.
- **Reload:** Nextcloud's web dashboard asks for the items again every 5 minutes while it stays open (`reload_interval` of `GET /ocs/v2.php/apps/dashboard/api/v1/widgets`).
- **The link below the list:** *Files shared with you*, the view of Files with the files that others share with the user; Nextcloud's web dashboard shows it, and six documents, only once the list is full; none for the archive account.
- **Paperless:** One request for the 25 documents that it added last, at most once a minute for all users together, which Nextcloud's distributed cache keeps meanwhile (with a memory cache, as Nextcloud recommends; without one, every dashboard asks Paperless); a Paperless that doesn't answer rests for a minute as well, and the widget says *Paperless can't be reached right now.* For a user who can open fewer of them than the widget shows, one request for each next page of 25, up to the 100 newest, and, with `per-user` or `per-user-shared`, one for the 25 newest documents that the user's own user of Paperless owns, each kept for a minute as well; once 5 seconds went, the widget asks for none of these and shows what it found. A user's documents that are older than all of these show in the search, not in the widget.

### My Paperless search

- **ID:** `paperless_unified_search-search`, with the title that the user gave it, or *My Paperless search*, offered where the other one is, while **Let users include Paperless in all their searches** is on.
- **Further lists:** `paperless_unified_search-search-2` to `-5` for the second to the fifth search of the user, each offered only to a user who saved it; everything below holds for each.
- **Items:** as above, but with the date of the document at the start of the line, and without a `sinceId`, since a new tag brings a document of any date into the list; `sinceIds` changes nothing.
- **The button:** `setup`, *Choose a search* or *Change the search*, which leads to the personal settings; Nextcloud's web dashboard shows it while the list is empty.
- **Paperless:** One request for the 25 documents of the search with the latest date, at most once a minute for all users with the same search and the same tags of Paperless Sync, given a memory cache; one for each next page while the user can open too few, up to 4 pages, or up to 20 while they can open none, and none after 5 seconds.

## The notifications about new documents

- **The job:** `OCA\PaperlessUnifiedSearch\BackgroundJob\NotifyNewDocuments`, every five minutes as Nextcloud's cron allows, one run at a time; `occ background-job:list --class='OCA\PaperlessUnifiedSearch\BackgroundJob\NotifyNewDocuments'` shows it.
- **It runs:** While **Let users ask for notifications about new documents** is on, Paperless is connected, an archive account exists and someone asks for notifications; otherwise it forgets its progress and asks nothing.
- **Paperless:** One request per run for the new documents, and only for a document with a file in the archive account one request per distinct saved search, as [below](#requests-to-paperless).
- **Limits:** 10 saved searches per user, of up to 500 characters; 100 new documents per run; 200 documents waiting for their files, for up to two days, and for the copies of users with tags, for up to an hour after the file, or for about ten minutes, two runs of the job, while a user with a saved view has no copy; an ID that Paperless skipped is news for an hour.
- **A new Paperless at the same address:** Once Paperless adds a document under an ID that the job counts as seen, as a new one or one restored from an older backup does, the job goes on from the highest ID that Paperless has now, and notifies nobody about what it holds by then.
- **Rest after a failure:** 10, 20 and 40 minutes, then an hour until Paperless answers again.
- **The settings:** Its progress, a lazy value of the configuration of the apps, changes only with news: every write of that configuration empties its cache for all of Nextcloud, so a run that finds nothing new writes nothing, the moment of the last answer alone moves at most once an hour, and a pause deletes a progress only where one is stored.
- **The notification:** One per user and run; the subject `new_documents`, the object `paperless_documents` with the ID of the newest document, and the parameters `count` and `documents` with the title, the ID and the path of the file of up to three.

## Requests to Paperless

Every request to Paperless comes from the Nextcloud server. Each is a `GET`, which changes nothing in Paperless, except for those of the set-up with one click, at the end of this section. The app reads, below the URL of the settings:

- `/api/documents/` for a search, the dashboard, the notifications, the tab in the sidebar of Files, the previews of links to documents in Paperless and the test of the connection;
- `/api/correspondents/`, `/api/document_types/` and `/api/tags/` for names, and for the tags that some users may see;
- `/api/custom_fields/` for the custom fields of a document, only when the administrators let the tab in the sidebar of Files show everything;
- `/api/ui_settings/` in a test of the connection, for what the account of the token may do;
- `/api/users/` when Paperless Sync gives each user the documents that they own, for the usernames of the owners.

### What every request has in common

- **Headers:** `Authorization: Token …`, `Accept: application/json; version=10`, or `version=9` for a Paperless that doesn't name version 10, and `User-Agent: Nextcloud-Paperless-Unified-Search/<version>`.
- **The account of the token:** **View** for documents, correspondents, document types, tags, notes and UI settings, and for users when Paperless Sync gives each user the documents that they own, for custom fields when the tab in the sidebar of Files shows them, and nothing else. Every answer holds only the documents, correspondents, types and tags that the account may view: those that it owns, those without an owner, and those whose permissions let it or one of its groups view them; a note of a document matches without the permission to view notes, and Paperless-ngx 3.6.2 and newer send the words of the note only with it. [What each permission gives the search](configure.md#what-each-permission-gives-the-search) says what each of them does.
- **Time:** 3 seconds to connect, 10 seconds for the answer.
- **A second try:** Only for a request that failed within 3.5 seconds, before it had a connection, and whose address Nextcloud didn't refuse.
- **Redirects:** Without **Paperless runs in my local network**, up to 5, never to an address of the local network; Nextcloud leaves the token out of a redirect to another scheme, host or port, which Paperless then refuses, and keeps it for one within the same server. With the switch, none.

### What each request asks for

- **A search:** `query` with the term, `page`, `page_size=25` and `fields=id,title,created,correspondent,document_type,tags,owner,__search_hit__`, and for a user who may see only the documents with some tags `tags__id__in` with the IDs of those tags, or no request at all while Paperless has none of them; for a user with a saved view `id__in` with the IDs of the documents that Paperless Sync has given them, up to 500, no filter for more, and no request at all for none; on Paperless 3, a query that it can't parse yet once more with `text` in place of `query`.
- **The words of a search inside longer ones:** On Paperless 3, when a term of plain words finds fewer documents than a page of results holds, `text` in place of `query`, with the fields, the pages and the filters of the search, 3 seconds for the answer and no second try; and when the words found any document before, `query` with the term, `id__in` with the IDs of the documents that the user may open, `page=1`, `page_size` and `fields=id`, for those that are results already.
- **A document by its marker:** For a term such as `[P412]` alone, `id__in=412` in place of `query`, with the fields and the filters of a search. A saved search of the notifications such as `[P412]` asks for nothing.
- **A search for similar documents:** For a term such as `like:412`, first `id__in=412`, `page=1`, `page_size=1` and `fields=id,owner,tags`, by which the search decides whether the user may see that document, and only then `more_like_id=412` in place of `query`, with the fields, the pages and the filters of a search; no request for an ID larger than 2147483647, which no document can have.
- **The names of a page:** `id__in` with the IDs that the cache doesn't hold, and `page_size`, one request per kind; 3 seconds for the answer and no second try.
- **The document of a file, for the tab in the sidebar of Files:** Once a user opens the tab, and only when the file may stand for a document: `id__in` with its ID, `page=1`, `page_size=1` and `fields=id,title,created,correspondent,document_type,tags,owner`, with 5 seconds for the answer and no second try, then the names of its correspondent and its type as above. Once the administrators let the tab show everything, the fields `archive_serial_number` and `custom_fields` as well, and then `/api/tags/` and `/api/custom_fields/` with `id__in` and `page_size` for the colors of the tags and what the custom fields mean, which the cache keeps for ten minutes for all users as the names; nothing of the document itself stays in a cache. Once they let it show the notes, the field `notes` as well. For the documents that a custom field links, one more request to `/api/documents/`, with their IDs in `id__in`, at most 100 of them, and `fields=id,title,owner,tags`, by which the app decides which of them the user sees.
- **The document of a link that somebody pasted:** Each time that Nextcloud is asked for the preview of a link to a document in Paperless, and only for a reader who can open a file that may stand for the document: the same request as for the tab with what the search shows, and the names of its correspondent and its type. For a link such as `/asn/1287`, whoever reads it: `archive_serial_number` with the number instead of `id__in`, and that field beside the others, by which the app checks the answer.
- **The test of the connection:** `page_size=1` and `fields=id`; once Paperless answers, `/api/ui_settings/` without parameters, with 3 seconds for the answer and no second try, for the warnings about the account of the token. Of its answer, the app reads only `user.is_superuser`, `user.is_staff` and `permissions`; Paperless answers HTTP 403 to an account that may not view its UI settings, and the warnings stay unknown: `occ` and the overview then forget those of an earlier test, which a request without answer, another status or an answer that isn't JSON keep. Of an account that isn't a superuser and may view documents, it then asks for the 25 newest with `ordering=-added`, `page=1` and `fields=id,correspondent,document_type,tags`, and for the names of their correspondents, types and tags, again with 3 seconds and no second try, for the warning about those that another user owns.
- **The newest documents of the dashboard:** `ordering=-added`, `page=1`, `page_size=25` and `fields=id,title,added,correspondent,document_type,tags,owner`, and `page=2` to `4` while a user can open too few, then `owner__id__in` with the ID of the user's own user of Paperless; for a user who may see only the documents with some tags, `tags__id__in` with the IDs of those tags and no `owner__id__in`, a page that the cache keeps apart for each set of tags, and no request at all while Paperless has none of them; for a user with a saved view, `id__in` with the IDs of the up to 500 newest documents that Paperless Sync has given them; at most once a minute for all users, with 5 seconds for the answer and no second try.
- **A user's own searches on the dashboard,** each: `query` with the term, `ordering=-created`, `page`, `page_size=25` and `fields=id,title,created,correspondent,document_type,tags,owner`, with `tags__id__in` as for a search, never in the simple mode; for a term such as `like:412`, first the question for that document, as for a search, and no `ordering`; with 5 seconds for the answer and no second try.
- **The users of Paperless:** Only with Paperless Sync's ownership `per-user` or `per-user-shared`: `/api/users/` with `page` from 1 to at most 10 and `page_size=1000`, by the number of each page, never by the link of the next one; 3 seconds for the answer and no second try. The app keeps only the ID and username of each user, for ten minutes for all users, or without a memory cache for the one search or run of the job, by the server and the token; after HTTP 403 or another answer that isn't a list it asks again after ten minutes, after a request without answer after a minute, and at once after a save of the settings and in `occ paperless_unified_search:check`.
- **Every document:** Only `occ paperless_unified_search:check`: `ordering=id`, `page` from 1 to at most 100 and `page_size=1000`, with `fields=id` on version 10 of the API, whose lists don't name the IDs of all documents, and `fields=id,owner,tags` with Paperless Sync's ownership `per-user` or `per-user-shared`; 10 seconds for each answer and no second try.
- **The tags of Paperless:** Only while Paperless Sync lets a user see only the documents with some tags: `/api/tags/` with `page` from 1 to at most 10 and `page_size=1000`, by the number of each page, never by the link of the next one; 3 seconds for the answer and no second try. The app keeps the ID and name of each tag, for ten minutes for all users, or without a memory cache for the one search or run of the job, by the server and the token, and turns the names of a user's tags into their IDs, whatever the case; after HTTP 401 or 403 it asks again after ten minutes, after any other failure after a minute, and at once after a save of the settings and in `occ paperless_unified_search:check`. Meanwhile, a user with tags finds no document.
- **The new documents of the notifications:** `ordering=-id`, `page=1`, `page_size=100`, `fields=id,title,owner,added` and `added__date__gte` with the day before the last answer, which keeps the answer short, in one try, every five minutes while someone asks for notifications and Paperless answers; the first run asks for `page_size=1` without the day.
- **A saved search of the notifications:** `query` with the term, on Paperless 3 for a query that it can't parse once more `text` with its words, `id__in` with the new documents that have files, `page=1`, `page_size` as many as those and `fields=id`, in one try, once per distinct search and only when such documents exist. While Paperless Sync lets a user see only the documents with some tags, the job first asks for the documents that wait for their files, with `id__in`, `page=1`, `page_size` as many as those and `fields=id,owner,tags`, in one try, since a tag may have come or gone since, and tells such a user only about those with one of their tags. For the saved searches such as `like:412`, it asks once for the documents that they name, with the same fields, and such a search finds nothing for a user whom that document doesn't show to.
- **The check of a saved search:** `query` with the term, or `more_like_id` for a term such as `like:412`, `page=1`, `page_size=1` and `fields=id`, in one try, never in the simple mode, once per search that is new among those in use when a user saves them, and for the search of the dashboard when it is new; after a request without an answer, none for the further ones.
- **The set-up of the search account:** Only **Create the search account and save** and `occ paperless_unified_search:setup --create-account`, with the token of a superuser and without redirects: `POST` to `/api/users/`, `/api/token/`, `/api/workflows/`, `/api/documents/bulk_edit/` and `/api/bulk_edit_objects/`. A set-up that fails halfway sends `DELETE` for the user and the workflow that it added.

## Compatibility

| | Nextcloud 33 | Nextcloud 34 | Nextcloud 35 |
| --- | --- | --- | --- |
| **Paperless-ngx 3.x** (API 10) | End-to-end tests | End-to-end tests | End-to-end tests |
| **Paperless-ngx 2.16 to 2.20** (API 9) | Unit tests | Unit tests | Unit tests |

- **Nextcloud:** the end-to-end tests run the app in each version that `appinfo/info.xml` supports: in its pinned release in every pull request that changes the app and on every change of `main`, where Renovate moves the pins within about a week of a new release, and in its current release every Monday, so that a new release of a supported version that breaks the app opens an issue within a week, and every Monday also in the coming version of Nextcloud, its beta or release candidate.
- **Paperless-ngx:** every request names a version of the API, so a new release of Paperless can't change the results unnoticed.
    - **Which version:** version 10 where the last answer of Paperless named it, as every 3.x does, and version 9 otherwise, which Paperless-ngx 2.16 and newer speak. When Paperless refuses one with HTTP 406, the test of the connection asks once for the other. To an older Paperless, and to one that no longer speaks version 10, the message says what to update.
    - **The contract tests** check the app against real Paperless-ngx, the last release of 2.20 and the newest of 3.x: the fields, dates, excerpts, pages and errors of a search, the newest documents of the dashboard, and the names of correspondents, document types and tags. They run every week and, as the required checks `paperless (2)` and `paperless (3)`, in every pull request that changes the app, so no change that breaks them reaches `main`.
    - **The end-to-end tests** ask a stand-in that answers as Paperless-ngx 3.3.0 does, and the unit tests check the answers of 2.20 and 3.3, such as that only Paperless 3 gets the simple mode of its search, which Paperless 2 doesn't know.
    - **Before Paperless-ngx 2.20.13,** a search such as `like:412` for a document that Paperless doesn't have answers the error of a failed search. The app counts it as finding nothing, for that term alone, also when the index of Paperless fails.
- **PHP:** 8.2 or newer, as Nextcloud supports it; the unit tests run on 8.3, as PHPUnit 12 needs it.

## Data flows

- **The browser or an app of the user → Nextcloud.** The search term.
    - When: whenever the user searches.
- **Nextcloud → Paperless.** The term, the page and the fields to answer with, and the API token.
    - When: with **Search connected services** on, after choosing **Paperless documents** in the smart picker, through the API, in every search of a user who chose **Always search my Paperless documents**, or in every search when an administrator trusts Paperless.
- **Paperless → Nextcloud.** Of each document that the account of the token may view: its ID, title, date, the IDs of its correspondent, its type and its tags, and the excerpt around the term; the versions of Paperless and of its API.
    - When: in every answer.
- **Nextcloud → Paperless.** The request for what the account of the token may do, and for the IDs and names of the correspondents, types and tags of its newest documents, with the API token.
    - When: with every test of the connection: **Test connection and save**, `occ paperless_unified_search:setup`, `test` and `check`.
- **Paperless → Nextcloud.** The user of the token with its ID and name, whether it is a superuser or staff, its groups, its permissions and those of its groups, and the settings of the web interface of Paperless for it; the app keeps only the warnings that follow from whether it is a superuser or staff and from its permissions.
    - When: in every answer to an account that may view its UI settings.
- **Nextcloud → Paperless.** The user, the permissions and the workflow of the search account, with the API token of a superuser.
    - When: once, with **Create the search account and save** or `occ paperless_unified_search:setup --create-account`.
- **Nextcloud → The browser or an app of the user.** Of each document whose file the user can open: its title, date, the names of its correspondent, its type and up to two of its tags, and its excerpt, and the link, the ID and the path of its file.
    - When: in every answer.
- **Nextcloud → Paperless.** The request for the document of one file, and for the names, the colors of its tags, its custom fields and its notes when the administrators let the tab show them, with the API token.
    - When: when a user opens the tab **Paperless** in the sidebar of a file that may stand for a document.
- **Nextcloud → The browser of the user.** Of the document of that file: its ID, title, date, correspondent and type; its tags, its archive serial number, its custom fields and its notes with their authors only when the administrators let the tab show them, and its address in Paperless only for whom they chose.
    - When: in the answer to that request, for this user alone, which no cache may keep.
- **Nextcloud → Paperless.** The request for the document of a link and for the names of its correspondent and its type, with the API token.
    - When: when Nextcloud is asked for the preview of a link to a document in Paperless, once the settings name its address, for a reader who can open a file that may stand for the document, or for every reader of a link by an archive serial number.
- **Nextcloud → The browser or the app of the reader.** Of the document of that link: its title, date, correspondent and type, and the ID of its file.
    - When: in the preview, for this reader alone; Nextcloud's cache and the browser keep it for up to an hour, as that of every link.
- **Nextcloud → Paperless.** The request for the 25 documents that Paperless added last, and for the next ones or those of an owner, with the fields that the dashboard shows, and the API token.
    - When: at most once a minute, when the dashboard of a user shows the widget.
- **Paperless → Nextcloud.** Of each of these documents that the account of the token may view: its ID, title, the moment that Paperless added it and the IDs of its correspondent, its type and its tags.
    - When: in every answer.
- **Nextcloud → The browser or an app of the user.** Of each of the newest documents whose file the user can open: its title, the day that Paperless added it, its correspondent, its type and up to two of its tags, and the link and the preview of its file.
    - When: whenever the dashboard shows the widget.
- **Nextcloud → Paperless.** The saved searches of the users who asked for notifications, among the IDs of the new documents with files, and the API token.
    - When: once per distinct search, when a new document has its file, and once per new search as a user saves it.
- **Paperless → Nextcloud.** The IDs and titles of the documents that it added since the last run, and the IDs of those that each search finds.
    - When: every five minutes while someone asks for notifications.
- **Nextcloud → The browser or an app of the user.** The number of the new documents that the user asked for and can open, and of the newest three the title, the ID and the path of the file.
    - When: as the client fetches its notifications.

<div class="diagram-wide" markdown tabindex="0" role="region" aria-label="Diagram of the data flow of a search">

<picture>
  <source media="(prefers-color-scheme: dark)" srcset="images/diagrams/the-data-flow-of-a-search.dark.svg">
  <img src="images/diagrams/the-data-flow-of-a-search.svg" alt="The data flow of a search: A user searches for invoice. The unified search passes the term, the cursor, the limit, the date filter and the user to the search provider. Without a term, an archive account or a connection, the provider answers with no results and doesn't ask Paperless. Otherwise, until the page of results is full, the Paperless client asks Paperless-ngx with the token for the page of 25 hits that holds the next hit, within the days of the date filter, and only for the fields that a result shows, and Paperless answers with the ID, the title, the date, the IDs of the correspondent, the type and the tags and the excerpt of documents 412, 389, 371 and more, and whether a next page exists. One call of the file locator covers all documents of that page and returns for each a file of the archive account with its marker, or none. For the documents with a file, the names ask Paperless, through the client, for the correspondents, the types and the tags that the cache doesn't hold, with one request per kind, and keep their names for ten minutes. This repeats for at most 4 pages of Paperless, or 20 while it has found no result yet, or 3 seconds. The provider answers with an entry for every document with a file, up to the limit, with the preview of the file or the icon of its type, the title, the date in the language of the user, the correspondent, the type and the excerpt, and, when it found one result more than the page holds, the sealed cursor of that result, which it leaves for the next page.">
</picture>

</div>

Nextcloud stores the settings in its app configuration, with the warnings about the account of the token that the last test found, the token encrypted in its credentials manager, and the history of the latest 20 problems, without the term, the token and the query of any URL. Its distributed cache keeps the names of correspondents, types and tags for ten minutes, and for a minute of up to the 100 newest documents, and of the 25 newest of a user of Paperless, their IDs, titles, owners, the moments that Paperless added them and the IDs of their correspondents, types and tags, for all users; nothing of the text of the documents is stored. [Architecture](architecture.md#data-flow) explains every step, and the [security design](security.md) what protects each of them.

## Security and privacy

**The API token** stays on the server:

- Only Nextcloud's encrypted credentials manager stores it. It is never returned to the browser, and it goes only to the Paperless server it was saved for.
- Saving the settings and disconnecting ask for the administrator's password when it wasn't confirmed in the last 30 minutes.
- `occ` takes the token from its standard input or an environment variable, never from the command line, where others could read it.
- The token of a superuser, which creates the search account, serves that alone and is never stored or logged.

**Nextcloud decides who sees what:**

- A document shows only to a user who can open its file, of the archive account or of the owner that Paperless Sync names, and may only read it: a file that the user may change could carry the marker of any document. The settings, `occ paperless_unified_search:check` and the overview warn about every share of the archive that allows changes.
- A user whom Paperless Sync lets see only the documents with some tags meets only those that carry one of them in Paperless, everywhere the app shows a document, and one with a saved view only those that Paperless Sync has put into their files.
- The dashboard, the notifications, the tab in the sidebar of Files, the link of the smart picker and the preview of a link to a document in Paperless follow the same rule. The tab and the preview show no more of a document than the search does, unless an administrator lets the tab show the tags, the archive serial number and the custom fields, or the notes.
- **Try a search** shows administrators which documents a user finds, by their IDs, titles and tags alone. The audit log of the app *Auditing / Logging* (`admin_audit`) records who tried a search as whom, whatever the log level, and so does the log of Nextcloud at level info, both without the term.

**Search terms go to Paperless only by a choice,** from server to server, never from the browser:

- when the user switches on **Search connected services**, chose **Always search my Paperless documents** in the personal settings or picks **Paperless documents** in the smart picker, or when a client asks the API for this search;
- in every search of every user, when an administrator turns on **Always include Paperless in global search**;
- from the saved searches of the notifications, which a background job sends once documents with files are new, as the personal settings say above the field.

**What stays in Nextcloud:** the settings, the token and the latest 20 problems of the search, without the token, the search term and the query of any URL. The cache keeps names for ten minutes and the newest documents, without their text, for a minute. No document and no index is stored.

**The local network stays protected.** **Paperless runs in my local network** lifts Nextcloud's protection only for the requests of this app to the Paperless URL of the settings, which follow no redirect.

**Each release can be verified:** it has SBOMs as SPDX and CycloneDX, the notices of its dependencies, a detached signature and public build provenance of Sigstore. Psalm, CodeQL, Gitleaks and Dependency Review check every pull request, and OpenSSF Scorecard the repository every week.

The [security design](https://github.com/Dennis-Otto/paperless-unified-search/blob/main/docs/security.md) names the threats, their countermeasures and the risks that remain, and [SECURITY.md](https://github.com/Dennis-Otto/paperless-unified-search/blob/main/SECURITY.md) says how to report a security issue.

## The log of Nextcloud

The app writes to the log of Nextcloud with `app` set to `paperless_unified_search`, never with the term or the token:

| Level | Message | Means |
| --- | --- | --- |
| Warning | The test of the connection to Paperless failed: *reason* (*error*) | **Test connection and save** failed; the reason is the `code` of the routes above |
| Error | The settings of Paperless Unified Search could not be saved (*error*) | Something after the test failed, such as the database |
| Warning | The search account could not be set up in Paperless: *reason* (*error*) | **Create the search account and save** failed; the reason is the `code` of the routes above, and the error is without the token of the superuser |
| Info | *admin* created the search account *account* in Paperless | **Create the search account and save** worked; the audit log records it too |
| Warning | Paperless unified search failed (*error*) | A search failed; *Search problems* has it too |
| Warning | Paperless unified search left out *n* result(s) it could not show (*error*) | Results whose files failed to answer were left out |
| Warning | Paperless unified search skipped *n* file(s) it could not read (*error*) | Files of the archive that Nextcloud couldn't read |
| Warning | Paperless unified search looks for the files of each document on its own … | A version of Nextcloud whose query of the file cache the app doesn't know yet: the search still works, with one query for each document instead of one for each page |
| Warning | The stored Paperless API token can't be decrypted … | The `secret` of `config.php` changed: enter the token again |
| Warning | The notifications about new Paperless documents try again in *n* seconds (*error*) | The job couldn't ask Paperless or look for the files, and rests |
| Warning | *n* saved search(es) of the notifications about new Paperless documents failed (*error*), of the users *users*: they find nothing in this run | Paperless answered the run but not these searches, such as a wildcard that took too long: they found nothing, and everybody else still gets their notifications |
| Warning | A user got no notification about new Paperless documents (*error*) | The files of that user failed to answer, or Nextcloud refused the notification; the others got theirs |
| Info | Paperless refused *n* saved search(es) of the notifications about new documents, of the users *users*: they find nothing until the users correct them in their personal settings | Those searches found nothing in this run, such as one saved before the personal settings checked a new search, or one that a newer Paperless reads differently; the log names the users whose searches they are, not the searches |
| Info | Paperless added *n* or more documents between two runs of the notifications about new documents: older ones get none | A large import |
| Debug | Paperless rejected the query of a search with HTTP *status* | A query still being typed, or a page past the last one: no problem |

## Uninstall

1. **Disconnect** in the settings. It deletes the URL, the token, the switches, the archive account, the version of Paperless, the progress of the notifications about new documents and the history of the problems; only `diagnostics_pending` stays, with the keys that Nextcloud keeps of every app, such as `enabled` and `installed_version`.
2. **Remove the app:** `occ app:remove paperless_unified_search` disables it and deletes its code; or *Apps → Disable* and *Remove* in the browser. Nextcloud keeps the app configuration of a removed app: `occ config:list paperless_unified_search` lists what is left, and `occ config:app:delete paperless_unified_search <key>` deletes a key. The choices of the users stay as their preferences `always_search` and `new_document_alerts`, the latter with their saved searches, which `occ user:setting <user> paperless_unified_search always_search --delete` and the same with `new_document_alerts` delete.
3. **In Paperless**, delete the API token, or the account of the search: a token that Nextcloud forgot still works until Paperless forgets it too.

The files of the archive and their shares stay as they are: they belong to the archive account and to the synchronization, not to this app. Without **Disconnect**, the encrypted token stays in the credentials manager of Nextcloud, under `paperless_unified_search.api-token`, until the app is installed again and disconnected.
