---
description: "Why the choice to always search Paperless also shows among the connected accounts, to which the search of Nextcloud 35 leads, and why the settings name the switch of the search in the words of the installed Nextcloud."
---

# Lead users from the search to the choice

- Status: accepted
- Date: 2026-12-23

## Context

By default, the search of Nextcloud asks Paperless only after the user has chosen its connected services, on every page anew. Someone who doesn't know that types *invoice dentist*, reads *No matching results* and believes that the document isn't there.

Nextcloud 35 replaced the switch *Search connected services* by a button, *More from connected services*, with a gear beside it. The settings of the app and its documentation still spoke of the switch, which nobody finds there. And the gear opens the section `connected-accounts` of the personal settings, which Nextcloud itself leaves empty and only some apps fill: with this app alone, it led to a blank page.

## Options

1. **Include Paperless in every search by default.** Every term of every user would go to Paperless without anyone's choice, which [decision 0008](0008-let-each-user-always-search-paperless.md) rules out.
2. **Move the section Paperless to `connected-accounts`.** The address of the section is in links, notifications and the documentation, and the notifications and the dashboard don't belong there.
3. **Show the choice there as well.** The section Paperless stays, and `connected-accounts` gets the one checkbox that the search is about, with a link to the rest.

## Decision

Option 3.

- **The checkbox and nothing else,** by the template, the script and the route of the section Paperless, only where there is a choice: not while administrators include Paperless in every search, or don't let users choose.
- **No section of its own.** The app registers only the setting. The menu of the personal settings stays as it is, and where an app such as the integration of GitHub registers the section, the checkbox shows in it.
- **In the words of the installed Nextcloud.** `ConnectedServices` names the switch or the button by the version of Nextcloud and takes the translation from Nextcloud's own catalog.
- **Administrators read it first.** *What users can do* in the administration settings begins with what a user has to select in the search, and says that someone who doesn't know it finds nothing.

## Consequences

- From *No matching results* to *every search of mine includes Paperless* it is two clicks in Nextcloud 35.
- A next Nextcloud may rename the button or move its gear. The end-to-end tests open the page of the connected accounts in every supported version, and the check of the coming Nextcloud tells early; `ConnectedServices` is the one place to change.
