#!/usr/bin/env python3

# SPDX-FileCopyrightText: 2026 Dennis Otto
# SPDX-License-Identifier: AGPL-3.0-or-later

"""Checks what the tab in the sidebar of Files says about a file, as run.sh got it.

python assert_tab.py nothing <answer
    The answer of a file that stands for no document, whatever the reason: the same bytes
    every time, so that a name with a marker tells nothing, not even that the document exists.

python assert_tab.py as-search 'Mobile viewer test' <answers
    The answer of the search of the user, then the one of the tab: the tab shows the document
    with this title, and no value that the result of the search for it lacks.

python assert_tab.py complete '{"link": ""}' '{"Page test 624": 57}' <answer
    Everything that the mock knows of document 123, once the administrators let the tab show
    it, with these values changed or added, such as the notes, and with the links to these other documents, by their titles
    the IDs of their files: the user can open no file of any other that document 123 links.
"""

import json
import sys

NOTHING = '{"state":"none"}'

# Document 123 of mock_server.py as the tab shows it: without the tag of the inbox, without a
# field that is empty and without the links to other documents.
COMPLETE = {
    "id": 123,
    "title": "Mobile viewer test",
    "created": "Aug 26, 2026",
    "correspondent": "Example Mobile",
    "documentType": "Letter",
    "link": "",
    "archiveNumber": 4711,
    "tags": [{"name": "paid", "color": "#33a02c"}],
    "fields": [
        {"name": "Amount", "kind": "money", "value": "1234.50", "currency": "EUR"},
        {"name": "Due date", "kind": "text", "value": "Oct 31, 2026"},
        {"name": "Reference", "kind": "text", "value": "Synthetic reference 77"},
        {"name": "Department", "kind": "text", "value": "Household"},
        {"name": "Paid", "kind": "flag", "value": False},
        {"name": "Pages", "kind": "number", "value": 3},
        {"name": "Share", "kind": "number", "value": 12.5},
    ],
}
# The place of the links among the fields, behind Paid.
LINKS_AT = 5


def fail(message):
    raise SystemExit(f"assert_tab.py: {message}")


def values_of(document):
    """Every value of an answer but the ID, which the name of the file has, and the empty ones."""
    return [value for name, value in document.items() if name != "id" and value not in ("", None, [])]


answer = sys.stdin.read()
mode = sys.argv[1]

if mode == "nothing":
    if answer.strip() != NOTHING:
        fail(f"a file that stands for no document says {answer!r}")
elif mode == "as-search":
    searched, end = json.JSONDecoder().raw_decode(answer)
    tab = json.loads(answer[end:])
    title = sys.argv[2]
    if tab.get("state") != "document" or tab["document"]["title"] != title:
        fail(f"the tab doesn't show the document {title}: {tab}")
    entry = next((entry for entry in searched["ocs"]["data"]["entries"] if entry["title"] == title), None)
    if entry is None:
        fail(f"the search doesn't find {title}: {searched}")
    result = f"{entry['title']} {entry['subline']}"
    beyond = [value for value in values_of(tab["document"]) if not isinstance(value, str) or value not in result]
    if beyond:
        fail(f"the tab shows {beyond}, which the result of the search doesn't: {result}")
elif mode == "complete":
    expected = COMPLETE | json.loads(sys.argv[2])
    linked = [{"title": title, "file": file} for title, file in json.loads(sys.argv[3] if len(sys.argv) > 3 else "{}").items()]
    if linked:
        links = {"name": "Related documents", "kind": "documents", "value": linked}
        expected["fields"] = [*expected["fields"][:LINKS_AT], links, *expected["fields"][LINKS_AT:]]
    if json.loads(answer) != {"state": "document", "document": expected}:
        fail(f"the tab says {answer}\ninstead of {json.dumps(expected)}")
else:
    fail(f"unknown mode {mode}")
