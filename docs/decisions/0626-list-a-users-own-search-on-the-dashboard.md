---
description: "Why a user can keep the documents of one search of their own on Nextcloud's dashboard, by their date, through the rules of the search, and which option of the administrators allows it."
---

# List the documents of a user's own search on the dashboard

- Status: accepted, amended by [0641](0641-the-same-rule-for-numbers-notes-and-further-lists.md)
- Date: 2026-12-22

## Context

*New in Paperless* shows what Paperless added last, and the notifications tell about a document once, as it arrives. Neither keeps in view what is still to do, such as the bills with the tag *unpaid*. Paperless itself has saved views on its dashboard for that, which need an account of Paperless that the users of this app usually don't have.

A widget of Nextcloud's dashboard is a class with one ID, so the number of lists is fixed by the app, not by the user. And its search goes to Paperless with every dashboard that shows it, without the switch *Search connected services*, the consent that Nextcloud asks for otherwise.

## Options

1. A widget for each saved search of the notifications.
2. One widget with one search, which each user chooses with a title of their own in the personal settings.
3. A widget with a search that the administrators choose for everyone.

And for who may use it: an option of its own for the administrators, that of the notifications, or *Let users include Paperless in all their searches* ([0008](0008-let-each-user-always-search-paperless.md)).

## Decision

Option 2, allowed by *Let users include Paperless in all their searches*. Both choices of a user mean the same: their own terms go to the Paperless of this Nextcloud without the switch, by their own choice, which the hint of the field says. An administrator who turned that off because no term may leave without the switch gets no new way for one either, and nobody has to learn a further option. The widget is offered to everyone who may use it and leads to the personal settings while there is no search.

- **The rules of the search decide what shows,** in one place for both widgets, `lib/Service/WidgetDocuments.php`: a file that the user can open and may only read, the owners and the tags of Paperless Sync, and for a term such as `like:412` first whether document 412 shows to the user.
- **By date, the latest first,** not by the ranking of the term: a list of what to do is no answer to a question, and for `tag:unpaid` every document ranks the same.
- **Cached for a minute by the term and the tags,** for all users together, as the newest documents are, with the same pages at most as a search, and five seconds in all.
- **A search that Paperless can't read is refused** as it is saved, as for the notifications, and never falls back to the simple mode, which would list other documents than the user asked for.

Option 1 would fill the dashboard with lists that nobody asked for, since a search for a notification is mostly one for a rare event. Option 3 can't know what is to do for whom.

## Consequences

The list costs Paperless one search a minute at most while a dashboard with it is open, and each user Nextcloud's search of their files every five minutes. One list may be too few for some; a second needs a class of its own, with the same service. The preference `dashboard_search` of a user holds the search in clear text, as `new_document_alerts` does.
