---
description: "Troubleshoot Paperless Unified Search: why Paperless documents don't show in Nextcloud's search, every message of the connection test, certificates, the local network, reverse proxies, the index of Paperless and Search problems."
---

# Troubleshooting

Why Paperless documents don't show, and how to fix it. Start where your problem starts:

- [No Paperless documents in the search](#no-paperless-documents-in-the-search), or not the one you look for.
- [The test of the connection fails](#when-the-test-of-the-connection-fails) when you save the settings.
- [A warning about the API token](#warnings-about-the-api-token) shows below the token.
- [Paperless Sync gives each user their own archive](#paperless-sync-gives-each-user-their-own-archive), of which the search shows the documents of each owner, but not the copies for those who may only view them.
- [Search problems](#search-problems) at the end of the settings lists failed searches.
- [The search is slow](#the-search-is-slow).

The search shows users no error: one that fails shows them no Paperless documents, as one that finds none does. That is why the settings keep the history of these problems for the administrators, under **Search problems**, also where the hoster keeps the log of Nextcloud from them.

## No Paperless documents in the search

Six questions, one after the other, find why a document doesn't show for a user, here document 412 for `jamie`:

<picture>
  <source media="(prefers-color-scheme: dark)" srcset="images/diagrams/why-the-search-shows-no-paperless-documents.dark.svg">
  <img src="images/diagrams/why-the-search-shows-no-paperless-documents.svg" alt="Why the search shows no Paperless documents: jamie searches for invoice and doesn't see document 412 under Paperless documents. Six questions, one after the other, find the cause. Is Search connected services switched on, or is Paperless trusted in the settings? If not, switch it on, again after every reload of the page. Is there an archive account in the settings? If not, enter the account that owns the synchronized files. Does Search problems in the settings list failed searches? If so, fix the error that it names. Does Paperless find document 412 for the term, signed in as the account of the API token? If not, let that account view the document, or rebuild the index of Paperless with document_index reindex. Does the archive account have a file with [P412] in its name? If not, let the synchronization write it, and scan an external storage with occ files:scan. Can jamie open that file? If not, share the file or its folder read-only with jamie. Then document 412 shows under Paperless documents.">
</picture>

1. **Search connected services.** Nextcloud asks Paperless only while the user has switched it on in the search, in Nextcloud 35 with the button **More from connected services** below the results, and turns it off at every reload of the page ([why](usage.md#why-the-switch-is-off-after-a-reload)). **Always search my Paperless documents** in the personal settings asks Paperless in every search of that user instead, and **Always include Paperless in global search** in the settings in every search of everyone.
2. **The archive account.** Without one, no file stands for a document, and the search doesn't even ask Paperless. The settings take the account of [Paperless Sync](https://github.com/Dennis-Otto/paperless-sync) when the field is blank, and warn when the account of the field doesn't exist. When they say that the stored API token can't be decrypted, as after a move of Nextcloud with another `secret` in `config.php`, enter it again.
3. **Search problems.** A search that failed shows up there with its error; [below](#search-problems) is what each line means, and the tables of [the test of the connection](#when-the-test-of-the-connection-fails) say how to fix the errors, since a search fails for the same reasons as the test.
4. **What Paperless finds.** Sign in to Paperless as the account of the API token and search for the same term. Paperless shows that account only the documents that it may view: give it the permission to view the others, or to a group that it is in, as [Configure](configure.md#a-paperless-account-for-the-search) describes. When Paperless itself doesn't find a document whose text has the term, its index misses the document: [rebuild it](#the-index-of-paperless).
5. **The file with the marker.** The file must belong to the archive account and carry the exact marker of the document, `[P412]`, in its name: a copy in another account, or `P412` without the brackets, stands for nothing. A file that the synchronization hasn't written yet, as for a document still in the inbox of Paperless, can't show either. Nextcloud finds only the files that its file cache knows: for an external storage, or files copied into the data folder of Nextcloud past it, let `occ files:scan --path=/paperless/files/Paperless` scan the folder of the archive.
6. **The share.** The user needs to be able to open that file: the archive account itself, or a user or a group with whom it shared the file or a folder around it, read-only, as [Configure](configure.md#share-the-archive-read-only) shows. Sign in as the user and look for the file in *Files*: where the user can't open it, the search can't show it. A share that allows changes doesn't count, since the user could have named the file so: share it read-only.

**Try a search** in the settings answers questions 4 to 6 without a shell. Enter the term and the user ID, such as `invoice` and `jamie`, and it lists the first 20 documents that Paperless ranks for the term, each with its ID, its title, its tags and whether it shows to that user, or why not:

- *Not shared with jamie*: question 6.
- *Shared with write permission*, or *Writable in a trusted folder*: let the user only read the file and its folder.
- *No file with [P412]*, or *Not a file of the archive account*: question 5.
- *Owned in Paperless by another user*: [Paperless Sync gives each user their own archive](#paperless-sync-gives-each-user-their-own-archive).
- *Not among the tags that jamie may see*: Paperless Sync lets the user see only the documents with [some tags](configure.md#tags-that-a-user-may-see).
- *Paperless Sync gave jamie no copy*: Paperless Sync lets the user see the documents of [a saved view](configure.md#a-user-with-a-saved-view), and has put none of this one into their files.

When document 412 isn't in the list, Paperless doesn't find it for the term among its first 20: question 4, or a more specific term. To ask about document 412 alone, enter its marker, `[P412]`, in place of the term: the answer says why it doesn't show, or that the account of the API token finds no such document in Paperless, which question 4 explains. [`occ paperless_unified_search:search --explain`](reference.md#explain-a-hidden-document) answers the same on the command line.

<figure markdown="span">
  ![Try a search in the settings: the administrator searches for invoice as the account e2e-admin, and a table lists the three documents that Paperless ranks first with their IDs, titles and tags, the electricity invoice shown, the insurance renewal and the internet invoice not shared with that account, above that reason and what to do about it](https://github.com/Dennis-Otto/paperless-unified-search/raw/main/screenshots/10-try-a-search.png#only-light)
  ![Try a search in the settings: the administrator searches for invoice as the account e2e-admin, and a table lists the three documents that Paperless ranks first with their IDs, titles and tags, the electricity invoice shown, the insurance renewal and the internet invoice not shared with that account, above that reason and what to do about it](https://github.com/Dennis-Otto/paperless-unified-search/raw/main/screenshots/10-try-a-search-dark.png#only-dark)
  <figcaption>Try a search in the settings</figcaption>
</figure>

Still missing? [Ask for help](#ask-for-help), with what each of these steps showed.

### What you see, and why

| What you see | Why | What to do |
| --- | --- | --- |
| No section *Paperless documents* at all | Nextcloud shows a section only when it has results, and asks Paperless only with *Search connected services* on | Switch it on, then follow the six questions above |
| The archive account finds the documents, other users don't | The archive isn't shared with them | Share it read-only with them or their group |
| A user with a share that allows changes finds none of its documents | A file that the user may change, or one in a folder where the user may add files, could carry any marker, so it stands for no document | Share it read-only; the settings warn about each such share |
| The archive lies in a Team folder, or in an external storage mounted for several users or groups, and the search shows none of its documents | Such a mount has no account of its own: Nextcloud names each user who sees a file there as its owner, so its files belong to no archive account | [Trust the mount](reference.md#trust-a-team-folder-or-an-external-storage) with `occ paperless_unified_search:trusted-mounts team:3`, for the Team folder with the ID 3; see [decision 0019](decisions/0019-trust-team-folders-and-external-storages-that-the-administrator-names.md) |
| A user who may write a trusted Team folder or external storage finds none of its documents | A file that the user may change there, or one in a folder where the user may add files, could carry any marker | Let the user only read the folder there; *Try a search* names such a document *Writable in a trusted folder* |
| Some documents show, others don't | The account of the token may not view them, or they have no file with their marker yet | Questions 4 and 5 above |
| Users don't find the documents that others let them view in Paperless, and the settings warn about Paperless Sync | Paperless Sync also gives each user copies of the documents that they may view, in their own files, which the search doesn't count | [Below](#paperless-sync-gives-each-user-their-own-archive) |
| A user finds no documents, or only some, while others find them, and the settings list that user below the archive account | Paperless Sync lets the user see only the documents with some tags, and these carry none of them. A tag that Paperless doesn't have, after a typo or a rename, counts as none | Give the documents one of the tags in Paperless, or correct the line of the user in **Tags that a user may see** of Paperless Sync, as [Configure](configure.md#tags-that-a-user-may-see) explains |
| A user with [a saved view](configure.md#a-user-with-a-saved-view) finds fewer documents than Paperless shows in the view | Paperless Sync has not put the others into the user's files: its next run brings them, or an excluded tag, the inbox of Paperless or another of its settings keeps them back | Run `occ paperless_sync:run`, then `occ paperless_sync:explain` with the ID of a document that is still missing, which says why |
| Users find none of their own documents, only those without an owner in Paperless, and the settings warn that the account may not view users | Paperless Sync gives each user the documents that they own, and the search can't tell whose files stand for which document without the usernames of Paperless | [Below](#paperless-sync-gives-each-user-their-own-archive) |
| Results show no correspondent, no type or no tags | The account of the token may not view them, or not those that another user of Paperless owns. The settings know it only since the last test of the connection | Test the connection again, which warns about what the account lacks, and let it [view them](configure.md#the-names-of-correspondents-types-and-tags) |
| Paperless documents vanished after a move or a restore of Nextcloud | The stored API token can't be decrypted with the new `secret` of `config.php` | Enter the token again in the settings |
| Paperless documents vanished after `allow_local_remote_servers` was removed from `config.php` | Nextcloud refuses the address of Paperless in the local network | Select **Paperless runs in my local network** and save |
| A query in the syntax of Paperless finds nothing while you still type it | Paperless can't parse it yet, such as `created:[2026 to` | Finish the query; Paperless 3 finds the words of it meanwhile |
| Only a few results, and no *Load more results* | The user can open the files of only a few of the documents that Paperless ranks first, and the search [goes only so far](faq.md#why-does-a-common-word-find-none-of-my-documents-when-a-precise-one-does) | Normal. A more precise term or the date filter reaches later documents |
| No results at all, not even from Files, when you type right after opening the search on a slow server | Nextcloud 33 and 34 search only once they know their search providers, and don't try again | Change the term. Nextcloud 35 searches by itself |

## Paperless Sync gives each user their own archive

Since its version 1.1.0, [Paperless Sync](https://github.com/Dennis-Otto/paperless-sync#per-user-ownership) can give each user of Nextcloud the documents that their user of Paperless owns, with **Who gets the documents** set to **Each user, those they own in Paperless**, and since its version 1.4.0 also those that it may view, with **Each user, those they own or may view in Paperless**. It writes them into the files of each user, below the same base folder, instead of the files of its target user.

**Each user, those they own in Paperless** works with the search, and so do the copies of the owners with **Each user, those they own or may view in Paperless**. A file of the user whom Paperless Sync gives the owner of a document in Paperless stands for that document:

- **By the rules of Paperless Sync:** the table **Paperless users with another Nextcloud ID**, or else the user of Nextcloud with the same ID, whatever its case; only a member of the group of **Only members of this group**; and nobody for two users of Paperless with one user of Nextcloud.
- **For others through shares:** the user finds such a file in their own folders, and others find it through the read-only shares of that user, as with the files of the archive account ([decision 0013](decisions/0013-trust-the-files-of-each-owner.md)).
- **Never for a renamed file:** a file renamed after a document of another owner stands for none, and *Try a search* lists that document as *Owned in Paperless by another user*.
- **With View for User:** the search learns the usernames of the owners from Paperless. When the account of the API token may not view users, the search shows only the files of the archive account, and the settings, `occ paperless_unified_search:check` and the overview say so after the next test of the connection. Once the account may view users, save the settings again or run the check, and the files of the owners count at once.

The check counts the files as the search does, and fails when not one document has a file of the archive account or of the user of its owner.

With **Each user, those they own or may view in Paperless**, the search leaves out the copies for the users who may only view a document: only the permissions of each document in Paperless tell who they are, and the search would have to read them for every result ([decision 0013](decisions/0013-trust-the-files-of-each-owner.md)). Such a user finds the document through a file of its owner, or of the archive account, that is shared with them read-only; *Try a search* lists their own copy as *Owned in Paperless by another user*.

Besides, the search shows the files of the archive account, the target user of Paperless Sync. It keeps the documents that Paperless Sync gives no user of their own: those without an owner in Paperless, and those whose owner has no user in Nextcloud or isn't in its group. A document that Paperless Sync can't give to one user, such as one of two users of Paperless for one user of Nextcloud, stays where its copy is, and a new one gets no copy, so the search doesn't show it either.

About the copies that it leaves out, the settings warn below **Archive account**, also after each test of the connection, and so do *Try a search*, `occ paperless_unified_search:check` and `occ paperless_unified_search:setup`, and the [overview of the administration settings](reference.md#in-the-administration-overview), each with a link to this page. Three ways out:

- **Search the documents of each owner.** Set **Who gets the documents** in Paperless Sync to **Each user, those they own in Paperless**, and give the account of the API token **View** for **User**: each user finds their own documents, and those that others share with them.
- **Search every document.** Set **Who gets the documents** in Paperless Sync back to **The target user, all of them**: Paperless Sync then writes every document into the files of its target user again, and the search shows each user the documents whose files the archive account shares with them, as [Configure](configure.md#share-the-archive-read-only) shows. A dry-run of Paperless Sync lists each change first.
- **Keep the copies for each user.** Each user finds the documents that they may only view in *Files*, by the names of the files, and in Paperless, and the search shows them their own documents and those of the archive account. The warning stays for as long as Paperless Sync gives each user these copies.

Neither counts when the archive account in the settings is another account than the target user of Paperless Sync: the search then shows none of the files of Paperless Sync anyway, but those of the synchronization of that account, and nothing warns.

## When the test of the connection fails

**Test connection and save** saves the connection only once Paperless answers with a list of documents. When it doesn't, the message says what failed and what to correct, in the language of your account, and the log of Nextcloud gets a warning with the error itself, such as `cURL error 6: Could not resolve host`, without the token and without the query of the URL.

While a connection is stored, the archive account and the three switches below it are saved all the same, and the URL, the API token and **Paperless runs in my local network** stay as they were. So you can turn off **Always include Paperless in global search** or the notifications exactly while Paperless is down, slow or being moved, and the message, in the colour of a warning, says so.

<picture>
  <source media="(prefers-color-scheme: dark)" srcset="images/diagrams/what-the-test-of-the-connection-checks.dark.svg">
  <img src="images/diagrams/what-the-test-of-the-connection-checks.svg" alt="What the test of the connection checks: Test connection and save asks Paperless for one document. First Nextcloud has to reach Paperless at the URL: find its host, be allowed to connect to its address, connect within 3 seconds, trust its certificate and get an answer within 10 seconds; otherwise the message names which of these failed. Then Paperless has to answer with a status of 2xx; a refused token, a refused host name, a wrong path, a redirect or an error of the server each have their own message. Last, the answer has to be a list of documents of Paperless-ngx. Only then are the settings saved. After that, Paperless says what the account of the token may do, when it may view its UI settings, and the settings warn below the token about a superuser, an admin, an account that may change documents or one that may not view what the results show: correspondents, document types, tags and notes, and those of the newest documents that another user owns.">
</picture>

| The message says | What failed | What to do |
| --- | --- | --- |
| Paperless rejected the API token (HTTP 401 or 403) | Paperless doesn't know the token, or its account may not view documents. Or the URL redirects to another scheme, host or port, and Nextcloud leaves the token out | Copy the token again from the profile of the Paperless account, and let the account view documents. Or enter the address that the URL forwards to |
| This URL answers, but not with the API of Paperless (HTTP 404) | The path of the URL, or a proxy in front of Paperless | Enter the address that opens Paperless in the browser, with the path when Paperless runs under one, such as `https://example.com/paperless` |
| This URL forwards to another address | The URL redirects, and with **Paperless runs in my local network** Nextcloud follows no redirect | Enter the address that it forwards to, such as the one with `https` |
| Paperless is older than 2.16 | Paperless answered HTTP 406: it doesn't speak version 9 of its API, which the app asks for | Update Paperless-ngx to 2.16 or newer |
| Paperless no longer speaks version 10 of its API | This Paperless is newer than the app, or it was downgraded or restored from an older backup (HTTP 406) | Update Paperless Unified Search; after a downgrade or a restore, **Test connection and save** fixes it |
| Paperless answered with an error | Paperless itself failed, with a status of 5xx, or Paperless or a proxy in front of it answered another status that no row here names, such as HTTP 400 | Look into the log of Paperless and of the proxy, or try again later |
| Paperless does not accept the host name of its URL (HTTP 400) | Since Paperless-ngx 3.5, Paperless answers only the host of `PAPERLESS_URL` and `localhost` once `PAPERLESS_URL` is set. Its log names the host that it refused: `Invalid HTTP_HOST header` | Add the host name of the Paperless URL, such as `paperless`, to `PAPERLESS_ALLOWED_HOSTS` of Paperless and restart it. Or enter the URL with the host name of `PAPERLESS_URL` |
| This URL answers, but not like Paperless-ngx | Another service, or the login page of a proxy | Check the address and its path |
| Nextcloud does not connect to addresses of the local network | Paperless runs at an address of the local network | Select **Paperless runs in my local network**, as [Paperless in your local network](#paperless-in-your-local-network) describes |
| Nextcloud does not trust the certificate of Paperless | A certificate of your own authority, a self-signed one, or one for another name | Import the certificate of the authority with `occ security:certificates:import`, or use the name that the certificate is for |
| Nextcloud could not set up an encrypted connection | Mostly `https` at a port that speaks plain HTTP | Enter the URL with `http`, or the port of HTTPS |
| Nextcloud could not find the host of this URL | The name doesn't resolve, as a Docker service outside the network of Nextcloud doesn't | Check its spelling, and put Nextcloud and Paperless into one Docker network |
| Paperless did not answer in time | No connection within 3 seconds or no answer within 10 | Check that Paperless runs and isn't busy, and that no firewall drops the requests |
| Nextcloud could not reach Paperless at this URL | The connection was refused, as at a wrong port | Check the address and the port, and that Paperless runs |
| The settings could not be saved | Something after the test, such as the database | Look into the log of Nextcloud |

The answer of the settings route carries a `code` beside the message, such as `unauthorized`, `not_found` or `unknown_host`, for scripts that save the settings.

When Nextcloud itself can't take the request, the page says so in one sentence instead of showing the page of the error:

| The message says | What happened | What to do |
| --- | --- | --- |
| Nextcloud is in maintenance mode | Nextcloud is being upgraded or maintained, and answers every request with HTTP 503 and a header that says so | Try again in a few minutes |
| Your session has expired | The session of your login ended, or its request token is no longer valid (HTTP 401 or 412) | Reload the page and try again |
| Nextcloud could not be reached | The browser lost its connection to Nextcloud | Check your connection and try again |
| The request failed (HTTP 502) | A proxy in front of Nextcloud answered with an error of its own, such as 502, 503 or 504, or Nextcloud has a problem with its set-up, such as an unwritable data folder | Check that Nextcloud runs, its log and the log of the proxy, and reload the page |
| Confirm your password to change the settings | The dialog that asks for your Nextcloud password was closed, or didn't confirm the password | Select **Test connection and save** or **Disconnect** again, and confirm with your Nextcloud password |
| Nextcloud gave an unexpected answer | Something in front of Nextcloud, such as the login page of a proxy, answered instead of the app | Reload the page and try again |

Before the test, the settings check what you entered, and **Create the search account and save** what Paperless has already. These messages name what to correct:

| The message says | What to do |
| --- | --- |
| Enter a valid Paperless URL | Enter the whole address, with `http://` or `https://`, such as `https://paperless.example.com` |
| The Paperless URL must use HTTP or HTTPS | Start the URL with `http://` or `https://` |
| The Paperless URL must not contain credentials, a query, or a fragment | Leave out `user:password@`, a `?` and a `#`: the token is the only credential |
| Enter the host of the Paperless URL in its ASCII form | Enter a name with letters such as *ü* as punycode, such as `xn--bcher-kva.example` for `bücher.example` |
| A Paperless API token is required | Enter the token: no token is stored yet |
| Enter the API token again: a stored token is only sent to the Paperless server it was saved for | Enter the token again: the URL names another scheme, host or port than the stored one |
| The archive account … does not exist | Enter the ID of an existing Nextcloud account, or leave the field blank for the account of Paperless Sync |
| Enter the API token of a superuser of Paperless | **Create the search account and save** needs one, from **My Profile** of a superuser in Paperless. It is not stored |
| This API token belongs to no superuser of Paperless | Only a superuser of Paperless may add users: enter the token of one, or [set the account up by hand](configure.md#the-account) |
| The user `nextcloud-search` exists in Paperless already | Save the settings with the token of that user, or delete the user in Paperless and try again |
| The workflow *Nextcloud search: view new documents* exists in Paperless already | Delete it in Paperless and try again, or turn off **Let it view each new document** |
| Paperless did not finish setting up the search account, and … remains in it | Delete in Paperless what the message names, then try again |

[Reference](reference.md#the-routes-of-the-settings) lists the code that the settings route answers with each message, for scripts that save the settings.

## Warnings about the API token

The test of the connection also asks Paperless what the account of the API token may do, as **Test connection and save**, `occ paperless_unified_search:setup`, `test` and `check` run it. The settings show a warning below the token, `occ` a line with `Warning:` or `!`, and the overview of the administration settings repeats it until the next test. None of them keeps the settings from being saved or the search from working. Change the account in Paperless, under **Users & Groups**, or enter the token of another one, then test the connection again.

Once the account may view more than before, save the settings again, with the same token or another: the results and the dashboard then show it at once, and otherwise within ten minutes.

| The warning says | What to do |
| --- | --- |
| The API token belongs to a Superuser of Paperless | Add an account of its own for the search, as [Configure](configure.md#a-paperless-account-for-the-search) shows, and enter its token: whoever gets hold of the token of a superuser can change and delete every document |
| The API token belongs to an Admin of Paperless | Clear **Admin** of the account, or use the token of another one: an admin may also read the logs and the status of Paperless |
| The account of the API token may add, change or delete documents | Leave the account only **View** for **Document**, in its own permissions and in those of its groups, which count as well. **Add** or **Change** for **User** and **Change** for **Group** count too, since an account can give itself more with them |
| The account of the API token may not view correspondents | Give the account **View** for **Correspondent**; until then the results and the dashboard show no correspondent |
| The account of the API token may not view document types | Give the account **View** for **DocumentType**; until then the results and the dashboard show no type |
| The account of the API token may not view tags | Give the account **View** for **Tag**; until then the results and the dashboard show no tags, and a user whom Paperless Sync lets see only the documents with some tags sees no document at all |
| The account of the API token may not view some correspondents, document types or tags | Let the account view those that another user owns, as [Configure](configure.md#the-names-of-correspondents-types-and-tags) shows; the results show their names within ten minutes, and the next test of the connection no longer warns |
| The account of the API token may not view users | Give the account **View** for **User**. While Paperless Sync gives each user the documents that they own, the search needs the usernames to tell whose files stand for a document |
| The account of the API token may not view notes | Give the account **View** for **Note**: from Paperless-ngx 3.6.2 on, a result that only its note matched, such as for `notes:transfer`, shows the words of its note only with it |
| The account of the API token may not view custom fields | Give the account **View** for **CustomField**, or turn off **Also show the tags, the archive serial number and the custom fields there**: only [the tab in the sidebar of Files](configure.md#the-tab-in-the-sidebar-of-files) needs it, and only while that is on |
| Paperless doesn't say what the account of the API token may do (`occ paperless_unified_search:check` alone) | Give the account **View** for **UISettings**: Paperless tells only such an account what it may do, and without it the settings warn about nothing |
| Paperless didn't answer in time, or not as Paperless does, what the account of the API token may do (`occ paperless_unified_search:check` alone) | Run the check again. When it keeps failing, look into the log of Paperless and of a proxy in front of it |

## Paperless in your local network

When Paperless runs at an address of your local network or by the name of its Docker service, such as `http://192.168.1.20:8000` or `http://paperless:8000`, Nextcloud refuses to connect to it, and the test of the connection says so. Select **Paperless runs in my local network** in the settings, and save: Nextcloud then allows that address for the requests of this app to the URL of the settings, and for nothing else. [Configure](configure.md#paperless-in-your-local-network) has the details, and why `allow_local_remote_servers` in `config.php` is the wrong fix.

With the switch, Nextcloud follows no redirect: a URL that forwards, as from `http` to `https`, fails the test with its own message. Enter the address that it forwards to.

Paperless itself may refuse such a name: since Paperless-ngx 3.5, a Paperless that sets `PAPERLESS_URL` answers only the host of that URL and `localhost`, and the test fails with *Paperless does not accept the host name of its URL*, as soon as Paperless is updated. Add the name under which Nextcloud reaches it to `PAPERLESS_ALLOWED_HOSTS` of Paperless, as [its row](#when-the-test-of-the-connection-fails) says.

## Certificates of your own

Nextcloud checks the certificate of every HTTPS server that it connects to. A Paperless with a certificate of an authority of your own, or with a self-signed one, fails the test with *Nextcloud does not trust the certificate of Paperless*. Import the certificate of the authority, or the self-signed certificate itself, into the certificates that Nextcloud trusts:

```sh
occ security:certificates:import /path/to/ca.crt
occ security:certificates
```

The second command lists the certificates that you imported. In Docker, the file has to be inside the container first:

```sh
docker compose cp ca.crt app:/tmp/ca.crt
docker compose exec --user www-data app php occ security:certificates:import /tmp/ca.crt
```

The name in the URL has to be one that the certificate is for: a certificate for `paperless.example.com` fails for `https://192.168.1.20`. Don't switch to `http` to get around a certificate when the connection leaves the computer, since the token would then travel unencrypted.

## Behind a reverse proxy

A proxy in front of Paperless, such as nginx, Traefik, Caddy or the tunnel of Cloudflare, answers for Paperless, and some of its answers fail the test:

- **A path.** When Paperless runs under a path, such as `https://example.com/paperless` with `PAPERLESS_FORCE_SCRIPT_NAME=/paperless`, the URL of the settings needs that path; the app adds `/api/documents/` to it. Without it, the test fails with HTTP 404.
- **A login in front of Paperless**, such as the forward authentication of Authelia or Authentik, answers with its login page or a redirect to it: *This URL answers, but not like Paperless-ngx*, or, with **Paperless runs in my local network**, *This URL forwards to another address*. Let the proxy pass the path `/api/` to Paperless without its login, since the token authenticates every request, or let Nextcloud reach Paperless behind the proxy, at its address in the local network, with **Paperless runs in my local network**.
- **Basic authentication** in the proxy, such as `auth_basic` of nginx, answers HTTP 401 to a request that carries the token in place of its own login: *Paperless rejected the API token (HTTP 401)*, with a token that works. Let the proxy pass the path `/api/` to Paperless without it.
- **The header `Authorization`.** The token travels in it, as `Authorization: Token …`. A proxy that drops the header, or replaces it with one of its own, makes Paperless refuse a correct token with HTTP 401.
- **A firewall or protection against bots**, such as the challenge page of Cloudflare, answers HTTP 403 or a page of its own: *Paperless rejected the API token (HTTP 403)* with a token that works in the browser, or *not like Paperless-ngx*. Let the requests of the Nextcloud server through, whose `User-Agent` starts with `Nextcloud-Paperless-Unified-Search/`.
- **A redirect** to another scheme, host or port, such as from `http` to `https` or to another name: Nextcloud follows it, but leaves the token out, so that the token never reaches a server that it wasn't entered for, and Paperless refuses the request without it: *Paperless rejected the API token*. With **Paperless runs in my local network**, Nextcloud follows no redirect, and the test says *This URL forwards to another address*. Either way, enter the address that the proxy forwards to. A redirect within the same server, such as to the path with a slash at its end, keeps the token.

The log of the proxy shows each request of the app with that `User-Agent` and the version of the app.

## The index of Paperless

Paperless finds documents in an index of their words, which it keeps next to its database. After a restore, a move or a crash of Paperless, the index can miss documents or still hold the words of their old text: the search of Paperless itself then misses them as well, and so does the search of Nextcloud. Rebuild it:

```sh
docker compose exec webserver document_index reindex
```

`webserver` is the service of Paperless in its `compose.yaml`; without Docker, run `python3 manage.py document_index reindex` in the folder `src` of Paperless. A large archive takes a while, and Paperless finds less until it is done.

## Search problems

The end of the settings counts the problems of the search and lists the latest 20 of them, newest first. It shows *No problem recorded* until a search fails or a request needs its second try. **Clear history** and **Disconnect** forget the history; saving the settings keeps it.

| Line | What it shows |
| --- | --- |
| **Recorded since** | When the history began: the first problem after it was last cleared |
| **Failed searches** | How many searches showed no Paperless documents because a request failed, also those that the list no longer holds |
| **Answered on the second try** | How many requests to Paperless failed before they reached it and got their answer on a second try: the users saw the documents, a moment later |
| **Last failed search** | When a search last failed |
| **Searches work again since** | When the first search after the last failure worked, or *No search has worked since* while Paperless is still out of reach |

| Column | What it shows |
| --- | --- |
| **Time** | When the problem happened, in the time zone and the format of your account |
| **Event** | *Search failed*: the user saw no Paperless documents. *Second try answered*: the first try failed before it reached Paperless, the second got the answer |
| **Step** | *Asking Paperless*: the request to Paperless failed. *Looking for the files in Nextcloud*: Paperless answered, but finding the files of its documents in Nextcloud failed |
| **Error** | What failed and what to do, as [the test of the connection](#when-the-test-of-the-connection-fails) says it. Below it, for a bug report, the error itself, such as `ConnectException: cURL error 6: Could not resolve host`, without the token and the term |
| **Duration** | How long the search took until it failed, or the first try before the second one answered |

About 6,000 ms mean that neither of the two tries got a connection within 3 seconds, about 10,000 ms that Paperless took the connection but didn't answer, and a few milliseconds that the name of the host didn't resolve.

A query that Paperless refuses while it is still being typed, and a page past the last result, are no problems and don't show up. During an outage, the problems of one kind are written at most once in 30 seconds, with those in between still counted. The errors of the column *Error* are the ones of [the test of the connection](#when-the-test-of-the-connection-fails); for example:

| The error says | What failed |
| --- | --- |
| `cURL error 6: Could not resolve host` | The name of the host of the URL doesn't resolve on the Nextcloud server |
| `cURL error 7: Failed to connect` | Nothing accepts connections at the address and the port |
| `cURL error 28: Connection timed out` | No connection within 3 seconds, on the second try as well |
| `cURL error 28: Operation timed out` | No answer within 10 seconds: Paperless is busy, as while it consumes documents or rebuilds its index |
| `cURL error 60: SSL certificate problem` | Nextcloud doesn't trust the certificate: [import it](#certificates-of-your-own) |
| `Paperless returned HTTP 401` | The token is no longer valid: create one and enter it |

## The search is slow

A page of results waits for Paperless, and most of that time Paperless searches its index. While it consumes many documents or rebuilds its index, it answers more slowly. The app limits the wait:

- It connects within 3 seconds and waits up to 10 seconds for each answer.
- To fill a page of results, it goes through up to 4 pages of 25 documents of Paperless, or up to 20 while it has found no result yet, and asks for no further one after 3 seconds.
- A request that waited in vain gets no second try, so a Paperless that hangs costs every search at most one wait.
- After a request that got no answer at all, the search rests for 30 seconds: it shows no Paperless documents and doesn't ask Paperless, so that a Paperless that is down doesn't slow down all of Nextcloud. The failure that started the rest is in [Search problems](#search-problems). **Test connection and save** or `occ paperless_unified_search:test` ends the rest at once when Paperless answers.

Search in Paperless itself to compare: when it is slow there too, give Paperless more memory or a faster disk. When it is fast there, look at the network between the two servers, and at *Search problems*.

## Ask for help

When none of this helps, ask in the [discussions](https://github.com/Dennis-Otto/paperless-unified-search/discussions), or report a bug with the template of the [issues](https://github.com/Dennis-Otto/paperless-unified-search/issues/new/choose). Name the version of the app, of Nextcloud and of Paperless-ngx, whether the search runs with *Search connected services* or always, which step of [the six questions](#no-paperless-documents-in-the-search) failed, and the lines of *Search problems* and of the log of Nextcloud. Never post the API token, private addresses or the contents of documents.
