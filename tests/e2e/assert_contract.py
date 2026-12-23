#!/usr/bin/env python3

# SPDX-FileCopyrightText: 2026 Dennis Otto
# SPDX-License-Identifier: AGPL-3.0-or-later

"""The contract between the app and a real Paperless-ngx, for paperless-contract.sh.

It runs in the container of the mock, in the network of the Compose project, where
Paperless answers as http://paperless:8000 and Nextcloud as http://nextcloud. It gets a
token of the API, gives Paperless the synthetic documents of contract/documents/ and
waits until it has read them, and then checks what the app relies on: first directly,
with the version of the API and the fields that the app asks for, and what
/api/ui_settings/ says of the account of a token, of a superuser and of an account that
may only view, then through Nextcloud with the app set up for this Paperless, first with
the token of the account that may only view and then with that of the superuser. Last, it
gives the invoice a correspondent, a type and two tags, one of them the tag of the inbox,
checks their names as the app asks for them with id__in, and what each permission of the account of the token gives the search, as the
table of docs/configure.md says, directly and in the results of Nextcloud, where the names
show, and every row of the table of the search syntax of README.md. Last, it sends the
requests of the app to this Paperless and to the mock, which runs beside it, and compares
the form of their answers (parity.py), since the required check "nextcloud" believes the
mock, and checks the owners of the documents and the users of Paperless, which the archives
that Paperless Sync gives each owner need, in the search and in occ check. It prints a
report in Markdown, which paperless-contract.sh adds to the summary of the job, and fails
with the first broken promise or with every difference of the mock.

    ACCEPT='application/json; version=10' OLDEST_ACCEPT='application/json; version=9' FIELDS=id,title,… RECENT_FIELDS=id,title,added,… OWNER_FIELDS=id,owner UNKNOWN_DOCUMENT=… HIDDEN_DOCUMENT=… DISALLOWED_HOST_PAGE=… LINE=3 python assert_contract.py

ACCEPT, the version of the API that the app asks this line of Paperless for once Paperless
named its version, OLDEST_ACCEPT, the one that it asks for before, the fields of the
documents by the names of parity.FIELDS, UNKNOWN_DOCUMENT, HIDDEN_DOCUMENT and
DISALLOWED_HOST_PAGE come from
lib/Model/PaperlessVersion.php, lib/Service/PaperlessApiService.php and
lib/Exception/PaperlessRequestException.php, so that the contract checks what the app
sends and reads; LINE is the line of Paperless-ngx, 2 or 3.
"""

import base64
import html
import json
import os
import re
import secrets
import sys
import time
import uuid
from datetime import datetime, timedelta, timezone
from pathlib import Path
from urllib.error import HTTPError
from urllib.parse import quote, urlencode
from urllib.request import Request, urlopen

import parity

PAPERLESS = "http://paperless:8000"
NEXTCLOUD = "http://nextcloud"
# The accounts of the tests alone, from compose.paperless.yaml and compose.yaml.
PAPERLESS_USER = ("contract-admin", "contract-only-password")
NEXTCLOUD_USER = ("e2e-admin", "e2e-only-password")
# A second user of Nextcloud, whom the archive account shares only some files with.
NEXTCLOUD_READER = ("e2e-reader", "e2e-only-password")
# The address of Paperless in the browser, which the settings name for links to its documents.
PUBLIC_URL = "https://paperless.example.com"
SEARCH_PROVIDER = "paperless_unified_search_documents"
DASHBOARD_WIDGET = "paperless_unified_search-recent"
SEARCH_WIDGET = "paperless_unified_search-search"
SECOND_WIDGET = "paperless_unified_search-search-2"

DOCUMENTS = Path(__file__).resolve().parent / "contract" / "documents"
# The title and the date of each synthetic document, by its file.
SEED = {
    "contract-invoice.txt": ("Contract invoice", "2026-03-14"),
    "contract-insurance.txt": ("Contract insurance", "2025-08-01"),
    "contract-letter.txt": ("Contract letter", "2024-11-20"),
}
# The term that finds the invoice and the insurance, and one only in the invoice, next to
# characters that Paperless escapes in its excerpt.
TERM = "invoice"
RARE_TERM = "electricity"
# The term that finds all documents of SEED, as many as the mock finds for its own term.
EVERY_TERM = "contract"
# A range of dates that is still being typed, which Paperless 3 can't parse yet.
UNFINISHED = "invoice created:[2026 to"
# The longest that Paperless may take to read the documents and to index them.
DEADLINE = 240
# The pauses in seconds before an edit of the bulk editor is sent again while Paperless
# fails to make it, and the start of the text with which it answers such an edit, as
# EDIT_PAUSES_MS and EDIT_FAILED of lib/Service/SearchAccountSetup.php (#346).
EDIT_PAUSES = (1, 2, 4, 8)
EDIT_FAILED = b"Error performing bulk "

# The permissions of the account that the documentation recommends for the token: to view
# documents, the names of correspondents, types and tags that the results show, the notes,
# whose words Paperless-ngx 3.6.2 and newer send only with it, and its UI settings, without
# which Paperless doesn't say what the account may do. The same without the notes, which
# the app warns about, as about those that change documents (lib/Model/TokenWarning.php).
VIEWER_PERMISSIONS = ["view_document", "view_correspondent", "view_documenttype", "view_tag", "view_note", "view_uisettings"]
WITHOUT_NOTES = [permission for permission in VIEWER_PERMISSIONS if permission != "view_note"]
# The same and the usernames, which the archives that Paperless Sync gives each owner need
# (decision 0013): the permissions of the search account that the settings create.
SEARCH_ACCOUNT_PERMISSIONS = [*VIEWER_PERMISSIONS, "view_user"]
CHANGING_DOCUMENTS = {"add_document", "change_document", "delete_document"}

# The correspondent, the type and the tag of the invoice, which the superuser adds and
# therefore owns, as an administrator of Paperless does in its web interface, and a tag of
# the inbox, which Paperless gives every new document and which no result shows; a note of
# the invoice with a word of its own, which only a search of the notes finds.
CORRESPONDENT = "Contract Energy"
DOCUMENT_TYPE = "Contract bill"
TAG_NAME = "Contract unpaid"
# A tag that no document has, as one that Paperless Sync lets a user see (decision 0015).
OTHER_TAG = "Contract Robin"
INBOX_TAG = "Contract inbox"
# A second correspondent, type and tag, which no document names: a list filtered by
# id__in leaves them out unless the app asks for them. And an ID that no object of
# Paperless has, the largest that its tables hold, which a list leaves out as well.
OTHER_NAMES = {"correspondents": "Contract Water", "document_types": "Contract reminder", "tags": "Contract paid"}
UNKNOWN_ID = 2**31 - 1
NOTE_TERM = "remittance"
NOTE = f"Paid by {NOTE_TERM} on the due date."
# The first release of Paperless-ngx that sends the words of a note, note_highlights of a
# result, only to an account that may view notes, and null to any other, which the note
# still finds (paperless-ngx/paperless-ngx#15077); those before it send them to every
# account that may view the document.
NOTE_WORDS_NEED_VIEW = (3, 6, 2)
# A document that a workflow lets the account view as Paperless adds it, as step 2 of
# docs/configure.md sets it up; it isn't one of SEED, and the check deletes it again.
RECEIPT = ("contract-receipt.txt", "Contract receipt", "2026-04-02")
# The types of a trigger and an action of a workflow in the API of Paperless-ngx:
# Document Added, and Assignment.
DOCUMENT_ADDED = 2
ASSIGNMENT = 1
# The search account that the settings create with the token of a superuser, and the
# workflow that lets it view each new document (lib/Service/SearchAccountSetup.php).
SEARCH_ACCOUNT = "nextcloud-search"
SEARCH_WORKFLOW = "Nextcloud search: view new documents"

# What only the search syntax of README.md looks for: a single word as a tag, which
# Paperless-ngx 2 keeps whole, and removes again, the archive serial number, the storage
# path and the custom field of the letter, by the value of the field.
SYNTAX_TAG = "overdue"
SYNTAX_ASN = 4711
SYNTAX_PATH = "binders"
SYNTAX_FIELD = "Contract policy"
SYNTAX_VALUE = "gold8812"

# The custom fields of each type that the tab in the sidebar of Files shows, and an empty one that
# it leaves out, by their names: the type, what the superuser adds with the field, and the value
# that the letter gets. "Household" stands for the option of that label, whose ID Paperless makes up.
TAB_FIELDS = {
    "Contract amount": ("monetary", {"default_currency": "EUR"}, "USD1284.40"),
    "Contract due": ("date", None, "2026-10-31"),
    "Contract paid": ("boolean", None, False),
    "Contract pages": ("integer", None, 3),
    "Contract share": ("float", None, 12.5),
    "Contract department": ("select", {"select_options": [{"label": "Garden"}, {"label": "Household"}]}, "Household"),
    "Contract portal": ("url", None, "https://portal.example.com/contract"),
    "Contract empty": ("string", None, None),
    "Contract links": ("documentlink", None, ["Contract invoice", "Contract insurance"]),
}
# What the tab makes of them, with the archive serial number and the field of check_syntax()
# before them, for a user whose language is English; the links follow them, for each user those
# whose files they can open.
TAB_SHOWS = [
    {"name": SYNTAX_FIELD, "kind": "text", "value": SYNTAX_VALUE},
    {"name": "Contract amount", "kind": "money", "value": "1284.40", "currency": "USD"},
    {"name": "Contract due", "kind": "text", "value": "Oct 31, 2026"},
    {"name": "Contract paid", "kind": "flag", "value": False},
    {"name": "Contract pages", "kind": "number", "value": 3},
    {"name": "Contract share", "kind": "number", "value": 12.5},
    {"name": "Contract department", "kind": "text", "value": "Household"},
    {"name": "Contract portal", "kind": "link", "value": "https://portal.example.com/contract"},
]

# The notes that the superuser writes on the letter, in this order.
LETTER_NOTES = ["Asked the landlord\nabout the key.", "The key is with Alex."]

# The fields of a document that a result of the app shows.
SHOWN = {"id", "title", "created", "__search_hit__"}
DATE = re.compile(r"\d{4}-\d{2}-\d{2}")
# The fields of a document that the dashboard shows, and the moment that Paperless added
# it as RecentDocumentsWidget reads it, such as 2026-08-27T14:00:00.123456+02:00.
RECENT = {"id", "title", "added"}
# The fields of a document that a notification about new documents shows.
NEW = {"id", "title"}
# The fields of a document that occ check reads to look for its file in the folders of the
# user of its owner (lib/Command/Check.php), and as many documents on a page as it asks for
# (OWNERS_PAGE_SIZE of lib/Service/PaperlessApiService.php).
OWNED = {"id", "owner"}
OWNERS_PAGE_SIZE = 1000
# More pages than a list of the documents of the contract has, even one document a page.
MOST_PAGES = 10
MOMENT = re.compile(r"\d{4}-\d{2}-\d{2}T\d{2}:\d{2}(:\d{2}(\.\d+)?)?(Z|[+-]\d{2}:?\d{2})?")
# What the app makes of an excerpt of Paperless: its text without the markup, entities
# decoded, on one line (PaperlessSearchProvider).
TAG = re.compile(r"<[^>]*>")
SPACE = re.compile(r"\s+")
# Markup or an entity of HTML that must not reach a result in Nextcloud.
MARKUP = re.compile(r"<\s*/?\s*(b|span|em|strong|mark)\b|&(amp|lt|gt|quot|#\d+);", re.IGNORECASE)


class Broken(Exception):
    """A promise of the contract that this Paperless or Nextcloud breaks."""


class Answer:
    def __init__(self, status, headers, body):
        self.status = status
        self.headers = headers
        self.body = body

    def json(self, what):
        try:
            return json.loads(self.body)
        except ValueError as error:
            raise Broken(f"{what} answered no JSON (HTTP {self.status}): {self.body[:300]!r}") from error


def request(url, *, method="GET", headers=None, data=None):
    try:
        with urlopen(Request(url, data=data, method=method, headers=headers or {}), timeout=60) as response:
            return Answer(response.status, response.headers, response.read())
    except HTTPError as error:
        return Answer(error.code, error.headers, error.read())


def expect(condition, message):
    if not condition:
        raise Broken(message)


class Report:
    """The checks, as the rows of a table in Markdown: those that passed, and the first that failed."""

    def __init__(self):
        self.rows = []
        # What the table doesn't hold, in Markdown: the differences of the mock.
        self.details = ""

    def passed(self, check, detail):
        self.rows.append((check, f"passed: {detail}"))

    def failed(self, broken):
        self.rows.append(("**The contract is broken**", str(broken).replace("|", "\\|").replace("\n", " ")))

    def table(self):
        lines = ["| Check | Result |", "| --- | --- |"]
        lines += [f"| {check} | {result} |" for check, result in self.rows]
        return "\n".join(lines)


def code(text):
    """Text as code in a cell of a table in Markdown."""
    return "`" + text.replace("`", "'").replace("|", "\\|").replace("\n", " ") + "`"


def excerpt(highlights):
    """The excerpt that the app shows of the highlights of Paperless."""
    return SPACE.sub(" ", html.unescape(TAG.sub("", highlights))).strip()


class Paperless:
    def __init__(self, accept, asked):
        self.accept = accept
        # The fields of the documents as the app asks for them, by the names of parity.FIELDS.
        self.asked = asked
        self.fields, self.recent_fields, self.owner_fields, self.new_fields = (
            asked.get(name, "").split(",") for name in ("SEARCH_FIELDS", "RECENT_FIELDS", "OWNER_FIELDS", "NEW_FIELDS")
        )
        self.token = ""

    def get(self, path, *, accept=None, **query):
        headers = {"Accept": accept or self.accept}
        if self.token:
            headers["Authorization"] = f"Token {self.token}"
        return request(f"{PAPERLESS}{path}?{urlencode(query)}", headers=headers)

    def documents(self, what, expected_status=200, *, accept=None, **query):
        answer = self.get("/api/documents/", accept=accept, **query)
        expect(answer.status == expected_status, f"{what}: Paperless answered HTTP {answer.status} instead of {expected_status}: {answer.body[:300]!r}")
        return answer

    def search(self, what, **query):
        """The page of a search with the fields of the app."""
        return self.documents(what, page=1, page_size=25, fields=",".join(self.fields), **query)

    def newest(self, what, page=1, page_size=25, **filters):
        """The newest documents, as the dashboard of the app asks for them: a page of them,
        with filters such as owner__id__in for the documents of a user's own owner."""
        return self.documents(what, ordering="-added", page=page, page_size=page_size, fields=",".join(self.recent_fields), **filters)

    def owners(self, token, page_size=OWNERS_PAGE_SIZE):
        """Every document that the account of a token may view, with its owner, as
        PaperlessApiService::findDocumentOwners asks for them for occ check: page by page by
        their numbers, ordered by ID, with the fields of OWNER_FIELDS, until a page has no
        link to the next one. Checks each page as the app reads it: a count, the results
        with only those fields, the ID a number and the owner the ID of a user or null."""
        found = []
        for page in range(1, MOST_PAGES + 1):
            what = f"Page {page} of the owners of the documents, {page_size} a page"
            answer = self.as_account(token, "/api/documents/", ordering="id", page=page, page_size=page_size, fields=",".join(self.owner_fields))
            expect(answer.status == 200, f"{what}: Paperless answered HTTP {answer.status} instead of 200: {answer.body[:300]!r}")
            data = answer.json(what)
            results, following = data.get("results"), data.get("next")
            expect(isinstance(data.get("count"), int) and isinstance(results, list), f"{what} is no list of documents: {data!r}")
            expect(all(isinstance(result, dict) and set(result) == set(self.owner_fields) for result in results), f"Paperless ignored the fields {','.join(self.owner_fields)}: {results!r}")
            expect(
                all(isinstance(result["id"], int) and (result["owner"] is None or isinstance(result["owner"], int)) for result in results),
                f"{what} names an ID or an owner that isn't a number: {results!r}",
            )
            expect(following is None or isinstance(following, str), f"next is neither a link nor null: {following!r}")
            found += results
            if following is None:
                return found
        raise Broken(f"The owners of the documents, {page_size} a page, link a next page after {MOST_PAGES} pages.")

    def log_in(self):
        self.token = self.token_of(*PAPERLESS_USER)

    @staticmethod
    def token_of(username, password):
        """The API token of an account, as its profile in Paperless creates it."""
        answer = request(
            f"{PAPERLESS}/api/token/",
            method="POST",
            headers={"Accept": "application/json", "Content-Type": "application/x-www-form-urlencoded"},
            data=urlencode({"username": username, "password": password}).encode(),
        )
        token = answer.json("/api/token/").get("token")
        expect(answer.status == 200 and isinstance(token, str) and token, f"/api/token/ gave no token for {username} (HTTP {answer.status}).")
        return token

    def account(self, permissions):
        """The ID and the token of a new account that is neither superuser nor staff, with these
        permissions, as an administrator of Paperless adds it under Users & Groups; a name
        of its own in each run, so that a kept Paperless takes it as well."""
        username = f"contract-viewer-{secrets.token_hex(4)}"
        password = secrets.token_urlsafe(18)
        answer = request(
            f"{PAPERLESS}/api/users/",
            method="POST",
            headers={"Accept": self.accept, "Authorization": f"Token {self.token}", "Content-Type": "application/json"},
            data=json.dumps({"username": username, "password": password, "is_active": True, "is_staff": False, "is_superuser": False, "user_permissions": permissions}).encode(),
        )
        expect(answer.status == 201, f"Paperless didn't add the account {username} (HTTP {answer.status}): {answer.body[:300]!r}")
        return answer.json("/api/users/")["id"], self.token_of(username, password)

    def as_account(self, token, path, **query):
        """A GET with the token of another account than the superuser."""
        return request(f"{PAPERLESS}{path}?{urlencode(query)}", headers={"Accept": self.accept, "Authorization": f"Token {token}"})

    def send(self, path, body, *, method="POST"):
        """A request with JSON as the superuser, as the web interface of Paperless sends it."""
        return request(
            f"{PAPERLESS}{path}",
            method=method,
            headers={"Accept": self.accept, "Authorization": f"Token {self.token}", "Content-Type": "application/json"},
            data=None if body is None else json.dumps(body).encode(),
        )

    def named(self, kind, name, **fields):
        """The ID of the correspondent, the type, the tag or another object of this name,
        which the superuser adds once with these other fields, such as is_inbox_tag, and
        therefore owns, as Paperless makes whoever adds one its owner."""
        found = self.get(f"/api/{kind}/", name__iexact=name).json(f"/api/{kind}/").get("results", [])
        if found:
            return found[0]["id"]
        answer = self.send(f"/api/{kind}/", {"name": name, **fields})
        expect(answer.status == 201, f"Paperless didn't add {name} to /api/{kind}/ (HTTP {answer.status}): {answer.body[:300]!r}")
        return answer.json(f"/api/{kind}/")["id"]

    def edit(self, path, body):
        """An edit of the bulk editor of Paperless, sent again after each pause of
        EDIT_PAUSES while Paperless fails to make it, as the one-click search account of the
        app does (SearchAccountSetup::edit()): Paperless-ngx 2 on SQLite updates the
        documents of an edit afterwards, in a task of its worker, and an edit that comes
        while the task writes, such as the next one of the contract, fails with "database
        is locked" (#346). Paperless answers that with HTTP 400 and a text that starts with
        EDIT_FAILED; it gives the reason of a refusal in JSON, which would fail again and
        ends the edit at once, as does any other error. Each edit of the contract sets the
        same value again, so another try changes nothing that the first made."""
        for pause in (*EDIT_PAUSES, None):
            answer = self.send(path, body)
            if pause is None or answer.status != 400 or not answer.body.startswith(EDIT_FAILED):
                return answer
            time.sleep(pause)

    def bulk_edit(self, documents, method, parameters):
        answer = self.edit("/api/documents/bulk_edit/", {"documents": documents, "method": method, "parameters": parameters})
        expect(answer.status == 200, f"The bulk editor of Paperless refused {method} (HTTP {answer.status}): {answer.body[:300]!r}")

    def let_view(self, users, *, documents=None, objects=None):
        """Lets these users view the documents, or the objects of a kind such as
        correspondents, besides those who may already, as Permissions of the bulk editor
        of Paperless does."""
        permissions = {"view": {"users": users, "groups": []}, "change": {"users": [], "groups": []}}
        if documents is not None:
            self.bulk_edit(documents, "set_permissions", {"set_permissions": permissions, "merge": True})
            return
        kind, ids = objects
        answer = self.edit("/api/bulk_edit_objects/", {"objects": ids, "object_type": kind, "operation": "set_permissions", "permissions": permissions, "merge": True})
        expect(answer.status == 200, f"Paperless didn't let {users} view the {kind} {ids} (HTTP {answer.status}): {answer.body[:300]!r}")

    def ui_settings(self, token):
        """The answer of /api/ui_settings/ to a token, which the app asks what the account may do."""
        return request(f"{PAPERLESS}/api/ui_settings/", headers={"Accept": self.accept, "Authorization": f"Token {token}"})

    def titles(self):
        answer = self.documents("The list of the documents", page_size=100, fields="id,title,created")
        return {result["title"]: result for result in answer.json("The list of the documents")["results"]}

    def upload(self, name, title, created):
        """Gives Paperless a document of contract/documents/, as its upload in the web interface."""
        boundary = uuid.uuid4().hex
        parts = []
        for field, value in (("title", title), ("created", created)):
            parts.append(f'--{boundary}\r\nContent-Disposition: form-data; name="{field}"\r\n\r\n{value}\r\n'.encode())
        parts.append(
            f'--{boundary}\r\nContent-Disposition: form-data; name="document"; filename="{name}"\r\n'
            "Content-Type: text/plain\r\n\r\n".encode()
            + (DOCUMENTS / name).read_bytes()
            + b"\r\n"
        )
        parts.append(f"--{boundary}--\r\n".encode())
        answer = request(
            f"{PAPERLESS}/api/documents/post_document/",
            method="POST",
            headers={
                "Accept": self.accept,
                "Authorization": f"Token {self.token}",
                "Content-Type": f"multipart/form-data; boundary={boundary}",
            },
            data=b"".join(parts),
        )
        expect(answer.status == 200, f"Paperless refused the document {name} (HTTP {answer.status}): {answer.body[:300]!r}")

    def seed(self):
        """The ID of each synthetic document by its title, once Paperless has read and indexed them all."""
        present = self.titles()
        for name, (title, created) in SEED.items():
            if title not in present:
                self.upload(name, title, created)
        deadline = time.monotonic() + DEADLINE
        while True:
            present = self.titles()
            if all(title in present for title, _ in SEED.values()):
                found = self.search("The search that waits for the index", query=TERM).json("The search")
                if found.get("count") == 2:
                    return {title: present[title]["id"] for title, _ in SEED.values()}
            expect(time.monotonic() < deadline, f"Paperless didn't read and index the documents within {DEADLINE} s; it has {sorted(present)}.")
            time.sleep(3)


def check_api_versions(paperless, oldest, report):
    """The IDs of every document of a list, the field all, which the test of the connection
    reads in the oldest version of the API that the app knows, before Paperless named its
    version, and which version 10 leaves out: occ check then reads the IDs from the pages of
    the documents, ordered by ID and with their IDs alone, as PaperlessApiService asks."""
    first = paperless.documents("The test of the connection before Paperless named its version", page=1, page_size=1, fields="id", accept=oldest).json("The test of the connection")
    listed = first.get("all")
    expect(isinstance(listed, list) and listed and all(isinstance(each, int) for each in listed), f"Paperless lists no IDs of every document in the field all of {oldest!r}: {listed!r}")
    expect(first.get("count") == len(listed), f"The field all names {len(listed)} documents, the count {first.get('count')!r}.")
    if paperless.accept == oldest:
        report.passed("The IDs of every document", f"in the field all of {code(oldest)}, as the test of the connection reads them")
        return

    newer = paperless.documents("The test of the connection", page=1, page_size=1, fields="id").json("The test of the connection")
    expect("all" not in newer, f"Paperless lists the IDs of every document in {paperless.accept!r} as well: {newer.get('all')!r}")
    expect(newer.get("count") == len(listed), f"In {paperless.accept!r} Paperless counts {newer.get('count')!r} documents, in {oldest!r} {len(listed)}.")
    pages = paperless.documents("The IDs of the documents for occ check", ordering="id", page=1, page_size=OWNERS_PAGE_SIZE, fields="id").json("The IDs of the documents")
    ids = [result.get("id") if isinstance(result, dict) else result for result in pages.get("results", [])]
    expect(ids == sorted(listed), f"The pages of the documents name {ids!r}, the field all {sorted(listed)!r}.")
    report.passed("The IDs of every document", f"in the field all of {code(oldest)}, which {code(paperless.accept)} leaves out, and in the pages of the documents by ID, as occ check reads them then")


def check_paperless(paperless, line, report):
    """The answers of Paperless that the app relies on, as the app asks for them."""
    missing = sorted(SHOWN - set(paperless.fields))
    expect(not missing, f"The app doesn't ask Paperless for the fields {missing}, which a result shows.")
    first = paperless.search("A search", query=TERM)
    version = first.headers.get("X-Version", "")
    api_version = first.headers.get("X-Api-Version", "")
    expect(version.split(".")[0] == line, f"Paperless names the version {version!r}, which isn't one of Paperless-ngx {line}.")
    expect(api_version.isdigit() and int(api_version) >= 9, f"Paperless names the API version {api_version!r}.")
    report.passed("The version headers that the settings show", f"X-Version {code(version)}, X-Api-Version {code(api_version)}")

    data = first.json("A search")
    expect(isinstance(data.get("count"), int) and data["count"] == 2, f"The search for {TERM!r} counts {data.get('count')!r} documents instead of 2.")
    expect(data.get("next") is None or isinstance(data.get("next"), str), f"next is neither a link nor null: {data.get('next')!r}")
    results = data.get("results")
    expect(isinstance(results, list) and len(results) == 2, f"The search for {TERM!r} has the results {results!r}.")
    for result in results:
        expect(set(result) == set(paperless.fields), f"Paperless ignored the fields {paperless.fields}: a result has {sorted(result)}.")
        expect(isinstance(result["id"], int), f"id isn't a number: {result['id']!r}")
        expect(isinstance(result["title"], str) and result["title"], f"title isn't a text: {result['title']!r}")
        expect(isinstance(result["created"], str) and DATE.fullmatch(result["created"]), f"created isn't a date YYYY-MM-DD: {result['created']!r}")
        for field in ("correspondent", "document_type"):
            expect(result[field] is None or isinstance(result[field], int), f"{field} is neither an ID nor null: {result[field]!r}")
        expect(isinstance(result["tags"], list) and all(isinstance(tag, int) for tag in result["tags"]), f"tags is no list of IDs: {result['tags']!r}")
        hit = result["__search_hit__"]
        expect(isinstance(hit, dict) and isinstance(hit.get("highlights"), str), f"__search_hit__ has no highlights as text: {hit!r}")
    created = {result["title"]: result["created"] for result in results}
    expected = {title: date for title, date in SEED.values() if title in created}
    expect(created == expected, f"The dates of the documents are {created}, not {expected}.")
    report.passed(f"The fields of a result ({code(','.join(paperless.fields))})", "only these, of their types, with the excerpt and the date as YYYY-MM-DD")

    page = paperless.documents("A search of one per page", page=1, page_size=1, fields="id", query=TERM).json("A search")
    expect(isinstance(page.get("next"), str) and "page=2" in page["next"], f"The first of two pages has no link to the next one: {page.get('next')!r}")
    last = paperless.documents("The last page", page=2, page_size=1, fields="id", query=TERM).json("The last page")
    expect(last.get("next") is None and len(last.get("results", [])) == 1, f"The last page isn't the last: {last!r}")
    past = paperless.documents("A page past the last", 404, page=3, page_size=1, fields="id", query=TERM)
    report.passed("Pages of a search", f"next links the next page and is null on the last, a page past it answers HTTP {past.status}")

    rare = paperless.search("A search for a rare word", query=RARE_TERM).json("A search")
    expect(rare.get("count") == 1, f"The search for {RARE_TERM!r} counts {rare.get('count')!r} documents instead of 1.")
    highlights = rare["results"][0]["__search_hit__"]["highlights"]
    shown = excerpt(highlights)
    expect(TAG.search(highlights), f"Paperless marks no term in the excerpt: {highlights!r}")
    expect(RARE_TERM in shown.lower(), f"The excerpt that the app shows lacks the term: {shown!r} of {highlights!r}")
    expect(not MARKUP.search(shown), f"The excerpt that the app shows keeps markup or an entity: {shown!r} of {highlights!r}")
    report.passed("The excerpt", f"Paperless sends {code(highlights[:120])}, the app shows {code(shown[:120])}")

    dates = paperless.documents(
        "A search within dates", fields="id,created", created__date__gte="2026-01-01", created__date__lte="2026-12-31"
    ).json("A search within dates")
    expect([result["created"] for result in dates.get("results", [])] == ["2026-03-14"], f"created__date__gte and __lte find {dates.get('results')!r}.")
    report.passed("A filter by date", "created__date__gte and created__date__lte")

    # The app sends the dates together with the full-text query; the term alone finds the
    # invoice and the insurance, the year 2026 keeps only the invoice.
    within = {"created__date__gte": "2026-01-01", "created__date__lte": "2026-12-31"}
    filtered = paperless.search("A full-text search within dates", query=TERM, **within).json("A full-text search within dates")
    titles = [result.get("title") for result in filtered.get("results", [])]
    expect(titles == ["Contract invoice"], f"The full-text search for {TERM!r} within 2026 finds {titles}.")
    report.passed("A filter by date with the full-text search", f"{code('query=')} with created__date__gte and created__date__lte")

    missing = sorted(RECENT - set(paperless.recent_fields))
    expect(not missing, f"The app doesn't ask Paperless for the fields {missing}, which the dashboard shows.")
    newest = paperless.newest("The newest documents").json("The newest documents").get("results")
    expect(isinstance(newest, list) and len(newest) == len(SEED), f"The newest documents are {newest!r}, not the {len(SEED)} of the contract.")
    for result in newest:
        expect(set(result) == set(paperless.recent_fields), f"Paperless ignored the fields {paperless.recent_fields}: a document has {sorted(result)}.")
        expect(isinstance(result["id"], int) and isinstance(result["title"], str), f"A newest document has no ID or title: {result!r}")
        expect(isinstance(result["added"], str) and MOMENT.fullmatch(result["added"]), f"added isn't a moment with its time: {result['added']!r}")
    moments = [datetime.fromisoformat(result["added"]) for result in newest]
    expect(moments == sorted(moments, reverse=True), f"ordering=-added doesn't list the newest first: {[result['added'] for result in newest]}")
    report.passed(f"The newest documents of the dashboard ({code('ordering=-added')}, {code(','.join(paperless.recent_fields))})", f"newest first, added as {code(newest[0]['added'])}")

    # While a user can open too few of them, the dashboard asks for a page further, and for
    # the newest documents of the user's own owner, which the superuser is here.
    first = paperless.newest("The first page of one newest document", page_size=1).json("The first page of one newest document")
    second = paperless.newest("The second page of one newest document", page=2, page_size=1).json("The second page of one newest document")
    expect(isinstance(first.get("next"), str) and [result["id"] for result in second.get("results", [])] == [newest[1]["id"]], f"The second page of one newest document is {second!r}, not {newest[1]['id']}.")
    owner = newest[0]["owner"]
    expect(isinstance(owner, int), f"The newest document names no owner: {newest[0]!r}")
    owned = paperless.newest("The newest documents of their owner", owner__id__in=str(owner)).json("The newest documents of their owner").get("results")
    expect([result["id"] for result in owned] == [result["id"] for result in newest], f"owner__id__in={owner} lists {owned!r}, not the {len(newest)} documents of their owner.")
    nobody = paperless.newest("The newest documents of no owner", owner__id__in="2147483647").json("The newest documents of no owner").get("results")
    expect(nobody == [], f"owner__id__in of a user who owns nothing lists {nobody!r}.")
    report.passed("A page further of the newest documents, and those of an owner", f"{code('page=2')}, and {code('owner__id__in')} narrows them to the documents of their owner")

    # The documents of a user's own search on the dashboard come by their date, whatever the
    # ranking of the term, and the document of a marker such as [P412] by its ID alone.
    listed = {"query": TERM, "page": 1, "page_size": 25, "fields": paperless.asked["LISTED_FIELDS"]}
    for ordering, latest in (("-created", True), ("created", False)):
        found = paperless.documents("The documents of a search by their date", ordering=ordering, **listed).json("The documents of a search by their date").get("results")
        dates = [result.get("created") for result in found or []]
        expect(len(dates) == 2 and dates == sorted(dates, reverse=latest), f"A search for {TERM!r} with ordering={ordering} lists the documents of {dates}.")
        # Paperless sends the excerpt of a search named or not, which the app leaves out.
        expect(all(set(result) - {"__search_hit__"} == set(paperless.asked["LISTED_FIELDS"].split(",")) for result in found), f"Paperless ignored the fields {paperless.asked['LISTED_FIELDS']}: {found}")
    report.passed("The documents of a search by their date, for the dashboard", f"{code('query=')} with {code('ordering=-created')} lists {code(' / '.join(reversed(dates)))}")
    one = paperless.search("The document of a marker", id__in=str(newest[0]["id"])).json("The document of a marker")
    expect((one.get("count"), one.get("next"), [result.get("title") for result in one.get("results", [])]) == (1, None, [newest[0]["title"]]), f"id__in of one document finds {one!r}, not {newest[0]['title']!r}.")
    report.passed("The document of a marker", f"{code('id__in=')} with the fields of a search finds it alone")

    # What the job of the notifications about new documents asks: the newest documents by
    # their IDs, which a day narrows, and which of them a saved search finds.
    missing = sorted(NEW - set(paperless.new_fields))
    expect(not missing, f"The app doesn't ask Paperless for the fields {missing}, which a notification shows.")
    new = {"ordering": "-id", "page": 1, "page_size": 100, "fields": ",".join(paperless.new_fields)}
    by_id = paperless.documents("The documents by their IDs", **new).json("The documents by their IDs").get("results")
    ids = [result["id"] for result in by_id]
    expect(len(ids) == len(SEED) and ids == sorted(ids, reverse=True), f"ordering=-id doesn't list the highest IDs first: {ids}")
    expect(all(set(result) == set(paperless.new_fields) for result in by_id), f"Paperless ignored the fields {paperless.new_fields}: {by_id}")
    recent = paperless.documents("The documents of a day and later", **new, added__date__gte="2000-01-01").json("The documents of a day and later").get("results")
    expect([result["id"] for result in recent] == ids, f"added__date__gte in the past leaves {recent} of {ids}.")
    future = paperless.documents("The documents of a day to come", **new, added__date__gte="2999-01-01").json("The documents of a day to come").get("results")
    expect(future == [], f"added__date__gte in the future finds {future}.")
    outside = paperless.documents("A search among no document of the term", query=TERM, id__in="2147483647", page=1, page_size=1, fields="id").json("A search among no document of the term").get("results")
    expect(outside == [], f"The full-text search for {TERM!r} with id__in of another document finds {outside}.")
    found = paperless.documents("A search among all documents", query=TERM, id__in=",".join(map(str, ids)), page=1, page_size=len(ids), fields="id").json("A search among all documents").get("results")
    expect(found and all("id" in result and "title" not in result for result in found), f"The full-text search for {TERM!r} with id__in of all documents finds {found}.")
    report.passed("The requests of the notifications about new documents", f"{code('ordering=-id')}, {code('added__date__gte')} and {code('query=')} with {code('id__in')}")

    answer = paperless.get("/api/documents/", page=1, page_size=25, fields=",".join(paperless.fields), query=UNFINISHED)
    if line == "2":
        # Paperless 2 parses what it can, and never gets the simple mode, which it ignores.
        expect(answer.status == 200, f"Paperless 2 answers the unfinished query {UNFINISHED!r} with HTTP {answer.status}.")
        report.passed("A query that is still being typed", f"Paperless 2 answers HTTP 200 for {code(UNFINISHED)}")
    else:
        refused = answer.json("An unfinished query")
        expect(answer.status == 400 and "query" in refused, f"Paperless 3 answers the unfinished query {UNFINISHED!r} with HTTP {answer.status}, not 400 with the errors of query: {refused!r}")
        simple = paperless.search("The simple mode", text=TERM).json("The simple mode")
        titles = sorted(result.get("title") for result in simple.get("results", []))
        expect(titles == ["Contract insurance", "Contract invoice"], f"The simple mode finds {titles} for {TERM!r}.")
        simple = paperless.search("The simple mode within dates", text=TERM, **within).json("The simple mode within dates")
        titles = [result.get("title") for result in simple.get("results", [])]
        expect(titles == ["Contract invoice"], f"The simple mode for {TERM!r} within 2026 finds {titles}.")
        report.passed("A query that is still being typed", f"HTTP 400 with the errors of {code('query')}, and the simple mode {code('text=')} finds the documents")
    return version, api_version, shown


def check_privileges(paperless, report):
    """What /api/ui_settings/ says of the account of a token, from which the app warns
    about a token that may change documents or may not view what the results show."""
    answer = paperless.ui_settings(paperless.token)
    expect(answer.status == 200, f"/api/ui_settings/ answered the superuser with HTTP {answer.status}: {answer.body[:300]!r}")
    data = answer.json("/api/ui_settings/")
    user, permissions = data.get("user"), data.get("permissions")
    expect(isinstance(user, dict) and user.get("is_superuser") is True and isinstance(user.get("is_staff"), bool), f"/api/ui_settings/ names no superuser: {user!r}")
    expect(isinstance(permissions, list) and all(isinstance(permission, str) for permission in permissions), f"/api/ui_settings/ names no list of permissions: {permissions!r}")
    expect(CHANGING_DOCUMENTS <= set(permissions), f"The permissions of the superuser lack {sorted(CHANGING_DOCUMENTS - set(permissions))}: {sorted(permissions)}")
    report.passed("What the account of a superuser may do (/api/ui_settings/)", f"{code('is_superuser')} true, {len(permissions)} permissions without the label of their app, such as {code('change_document')}")

    viewer_id, viewer = paperless.account(VIEWER_PERMISSIONS)
    data = paperless.ui_settings(viewer).json("/api/ui_settings/ of the viewer")
    user, permissions = data.get("user", {}), set(data.get("permissions", []))
    expect(user.get("is_superuser") is False and user.get("is_staff") is False, f"The account that may only view is a superuser or staff: {user!r}")
    expect(set(VIEWER_PERMISSIONS) <= permissions and not permissions & CHANGING_DOCUMENTS, f"The account that may only view has the permissions {sorted(permissions)}.")
    report.passed("What an account that may only view may do", f"{code(', '.join(sorted(permissions)))}")

    # Without the permission to view its UI settings, Paperless doesn't say: the app then
    # warns about nothing, and occ says that it can't tell.
    stranger = paperless.account(["view_document"])[1]
    refused = paperless.ui_settings(stranger)
    expect(refused.status == 403, f"/api/ui_settings/ answered an account without view_uisettings with HTTP {refused.status}, not 403: {refused.body[:300]!r}")
    report.passed("An account that may not view its UI settings", f"HTTP {refused.status}")
    return viewer_id, viewer, stranger


def check_similar(paperless, ids, viewer, unknown, hidden, report):
    """The documents similar to one, as the app asks for them for a term such as
    like:[P412]: the ID in more_like_id in place of the term, with the fields, the pages and
    the filters by date of a search, and without the document itself. The invoice shares
    the word invoice with the insurance. A document that Paperless doesn't have, and one
    that the account of the token may not view, it refuses in the words that the app takes
    for no problem of the search; check_permissions sees that it refuses an account that
    may view no documents at all in others."""
    invoice, insurance = ids["Contract invoice"], ids["Contract insurance"]
    what = "Documents similar to the invoice"
    data = paperless.search(what, more_like_id=invoice).json(what)
    results = data.get("results")
    expect(isinstance(results, list), f"{what} are no list: {data!r}")
    found = [result.get("id") for result in results]
    expect(insurance in found, f"{what} are {found}, without the insurance {insurance}, which shares a word with it.")
    expect(invoice not in found, f"{what} are {found}, with the invoice {invoice} itself.")
    expect(data.get("next") is None, f"{len(found)} documents don't fit on the first page: next is {data.get('next')!r}")
    for result in results:
        expect(set(result) == set(paperless.fields), f"Paperless ignored the fields {paperless.fields}: a similar document has {sorted(result)}.")
        hit = result["__search_hit__"]
        expect(isinstance(hit, dict) and isinstance(hit.get("highlights"), str), f"__search_hit__ of a similar document has no highlights as text: {hit!r}")
    report.passed(f"Documents similar to one ({code('more_like_id')})", f"the invoice {invoice} finds {found}: only the fields of a result, and never the document itself")

    within = {"created__date__gte": "2025-01-01", "created__date__lte": "2025-12-31"}
    found = [result["id"] for result in paperless.search(f"{what} within dates", more_like_id=invoice, **within).json(what)["results"]]
    expect(found == [insurance], f"{what} within 2025 are {found}, not the insurance {insurance} alone.")
    within = {"created__date__gte": "2026-01-01", "created__date__lte": "2026-12-31"}
    found = paperless.search(f"{what} within dates", more_like_id=invoice, **within).json(what)["results"]
    expect(found == [], f"{what} within 2026, the year of the invoice alone, are {found}.")
    past = paperless.documents(f"A page past the last of {what}", 404, page=2, page_size=25, fields="id", more_like_id=invoice)
    report.passed("Documents similar to one, as any search", f"{code('created__date__gte')} and {code('created__date__lte')} narrow them, a page past the last answers HTTP {past.status}")

    query = {"page": 1, "page_size": 25, "fields": ",".join(paperless.fields)}
    answer = paperless.get("/api/documents/", more_like_id=UNKNOWN_ID, **query)
    expect((answer.status, answer.body.decode()) == (403, unknown), f"Documents similar to one that Paperless doesn't have get HTTP {answer.status} and {answer.body[:300]!r}, not HTTP 403 and {unknown!r}, which the app takes for no problem of the search.")
    answer = paperless.as_account(viewer, "/api/documents/", more_like_id=invoice, **query)
    expect((answer.status, answer.body.decode()) == (403, hidden), f"Documents similar to one that the account may not view get HTTP {answer.status} and {answer.body[:300]!r}, not HTTP 403 and {hidden!r}, which the app takes for no problem of the search.")
    report.passed("A document that Paperless refuses", f"HTTP 403 and {code(unknown)} for an unknown ID, {code(hidden)} for one that the account may not view")


def check_disallowed_host(paperless, line, page, report):
    """A host name that Paperless doesn't allow. compose.paperless.yaml sets PAPERLESS_URL to
    http://paperless:8000, so Paperless-ngx 3.5 and later answers only the host paperless and
    localhost, and refuses any other name, such as the one of its service in Compose, with
    the plain page of Django, without the header X-Version, which the app recognises by
    DISALLOWED_HOST_PAGE (#491). Through Nextcloud, the test of the connection then names the
    cause with its own code, and a message without the host. Paperless-ngx 2 answers every
    host name."""
    other = f"paperless-{line}:8000"
    query = {"page": 1, "page_size": 1, "fields": "id"}
    for path in ("/api/documents/", "/api/tags/"):
        answer = request(
            f"{PAPERLESS}{path}?{urlencode(query)}",
            headers={"Accept": paperless.accept, "Authorization": f"Token {paperless.token}", "Host": other},
        )
        if line == "2":
            expect(answer.status == 200, f"Paperless-ngx 2 answers {path} for the host {other} with HTTP {answer.status}: {answer.body[:300]!r}")
            continue
        body = answer.body.decode(errors="replace")
        expect(
            (answer.status, answer.headers.get("X-Version"), page in body) == (400, None, True),
            f"Paperless answers {path} for the host {other}, which PAPERLESS_URL doesn't name, with HTTP {answer.status}, "
            f"X-Version {answer.headers.get('X-Version')!r} and {body[:300]!r}, not with HTTP 400, no X-Version and {page!r}, which the app recognises.",
        )
    if line == "2":
        report.passed("Another host name", f"Paperless-ngx 2 answers {code(other)} although {code('PAPERLESS_URL')} names another")
        return

    answer = nextcloud(
        "/apps/paperless_unified_search/settings",
        method="POST",
        headers={"Content-Type": "application/x-www-form-urlencoded"},
        data=urlencode({"url": f"http://{other}", "token": paperless.token, "allowLocal": "1", "archiveOwner": NEXTCLOUD_USER[0]}).encode(),
    )
    refused = answer.json("The settings with another host name")
    expect(
        (answer.status, refused.get("code")) == (400, "disallowed_host"),
        f"The test of the connection to http://{other} answers HTTP {answer.status} with {refused!r}, not HTTP 400 with the code disallowed_host.",
    )
    message = refused.get("message")
    expect(
        isinstance(message, str) and "PAPERLESS_ALLOWED_HOSTS" in message and other.split(":")[0] not in message,
        f"The message of a refused host name doesn't name PAPERLESS_ALLOWED_HOSTS, or names the host: {message!r}",
    )
    report.passed(
        "A host name that Paperless refuses",
        f"HTTP 400 without {code('X-Version')} and with {code(page)} for {code(other)}; the test of the connection names {code('disallowed_host')}, without the host",
    )


def nextcloud(path, *, method="GET", data=None, headers=None, user=NEXTCLOUD_USER):
    credentials = base64.b64encode(":".join(user).encode()).decode()
    return request(
        f"{NEXTCLOUD}{path}",
        method=method,
        data=data,
        headers={"Authorization": f"Basic {credentials}", "OCS-APIRequest": "true", "Accept": "application/json", **(headers or {})},
    )


def search_nextcloud(term, user=NEXTCLOUD_USER):
    answer = nextcloud(f"/ocs/v2.php/search/providers/{SEARCH_PROVIDER}/search?{urlencode({'term': term, 'limit': 5, 'cursor': 0})}", user=user)
    expect(answer.status == 200, f"Nextcloud's search for {term!r} answered HTTP {answer.status}: {answer.body[:300]!r}")
    entries = answer.json("Nextcloud's search").get("ocs", {}).get("data", {}).get("entries")
    expect(isinstance(entries, list), f"Nextcloud's search for {term!r} has no entries: {answer.body[:300]!r}")
    return entries


def save_settings(token, **options):
    """The settings of the app saved with this token, as the settings page saves them, with
    further options of the form."""
    answer = nextcloud(
        "/apps/paperless_unified_search/settings",
        method="POST",
        headers={"Content-Type": "application/x-www-form-urlencoded"},
        data=urlencode({"url": PAPERLESS, "token": token, "allowLocal": "1", "archiveOwner": NEXTCLOUD_USER[0], **options}).encode(),
    )
    saved = answer.json("The settings")
    expect(answer.status == 200, f"The test of the connection failed (HTTP {answer.status}): {saved!r}")
    return saved


def check_nextcloud(paperless, line, ids, version, api_version, shown, viewer, report):
    """The same Paperless through the app in Nextcloud."""
    saved = save_settings(viewer)
    expect(saved.get("tokenWarnings") == [], f"The settings warn about the token of an account that may only view: {saved.get('tokenWarnings')!r}")
    report.passed("The token of an account that may only view, in the settings", "saved without a warning")

    saved = save_settings(paperless.token)
    expect(
        (saved.get("paperlessVersion"), saved.get("paperlessApiVersion")) == (version, api_version),
        f"The settings name Paperless {saved.get('paperlessVersion')!r} with API {saved.get('paperlessApiVersion')!r}, not {version!r} with {api_version!r}.",
    )
    report.passed("The test of the connection in the settings", f"Paperless {code(version)}, API {code(api_version)}")
    expect(saved.get("tokenWarnings") == ["superuser"], f"The settings don't warn about the token of the superuser: {saved.get('tokenWarnings')!r}")
    report.passed("The token of a superuser, in the settings", f"saved with the warning {code('superuser')}")

    folder = f"/remote.php/dav/files/{NEXTCLOUD_USER[0]}/Paperless"
    answer = nextcloud(folder, method="MKCOL")
    expect(answer.status in (201, 405), f"Nextcloud couldn't create the folder of the archive (HTTP {answer.status}).")
    for name, (title, _) in SEED.items():
        file = quote(f"{title} [P{ids[title]}].txt")
        answer = nextcloud(f"{folder}/{file}", method="PUT", data=(DOCUMENTS / name).read_bytes())
        expect(answer.status in (201, 204), f"Nextcloud didn't store {file} (HTTP {answer.status}).")

    titles = sorted(entry.get("title") for entry in search_nextcloud(TERM))
    expect(titles == ["Contract insurance", "Contract invoice"], f"Nextcloud's search for {TERM!r} shows {titles}.")
    entries = search_nextcloud(RARE_TERM)
    expect([entry.get("title") for entry in entries] == ["Contract invoice"], f"Nextcloud's search for {RARE_TERM!r} shows {entries!r}.")
    subline = entries[0].get("subline", "")
    # From the term on, up to the first character that the app shows apart, the < of "<Lab>".
    around = shown[shown.lower().index(RARE_TERM):].partition(" <")[0]
    expect(around in subline, f"The result shows {subline!r}, without the text {around!r} of the excerpt.")
    expect(not MARKUP.search(subline), f"The result shows markup or an entity of HTML: {subline!r}")
    report.passed("Results in Nextcloud's search", f"{code(subline[:120])}")

    # A term like:[P…] finds the documents similar to that one, in whichever way it is
    # written, and one for an ID that Paperless doesn't have finds nothing.
    invoice = ids["Contract invoice"]
    for term in (f"like:[P{invoice}]", f"like:P{invoice}", f"like:{invoice}", f"LIKE:[p{invoice}]"):
        titles = [entry.get("title") for entry in search_nextcloud(term)]
        expect("Contract insurance" in titles and "Contract invoice" not in titles, f"Nextcloud's search for {term!r} shows {titles}, not the insurance without the invoice.")
    titles = [entry.get("title") for entry in search_nextcloud(f"like:{UNKNOWN_ID}")]
    expect(titles == [], f"Nextcloud's search for documents similar to one that Paperless doesn't have shows {titles}.")
    report.passed("Documents similar to one, in Nextcloud's search", f"{code(f'like:[P{invoice}]')} and its other forms show the insurance without the invoice, an unknown ID nothing")

    # The dashboard lists the same documents, newest first, each with the file that the
    # archive account has of it.
    newest = [result["title"] for result in paperless.newest("The newest documents").json("The newest documents")["results"]]
    answer = nextcloud(f"/ocs/v2.php/apps/dashboard/api/v2/widget-items?{urlencode({'widgets[]': DASHBOARD_WIDGET})}")
    expect(answer.status == 200, f"Nextcloud's dashboard answered HTTP {answer.status}: {answer.body[:300]!r}")
    items = answer.json("Nextcloud's dashboard").get("ocs", {}).get("data", {}).get(DASHBOARD_WIDGET, {}).get("items")
    titles = [item.get("title") for item in items] if isinstance(items, list) else items
    expect(titles == newest, f"The widget of the dashboard shows {titles!r}, not the newest documents {newest!r}.")
    expect(all(item.get("subtitle") for item in items), f"An item of the dashboard has no line with its date: {items!r}")
    report.passed("The widget of Nextcloud's dashboard", f"{code(' / '.join(titles))}, the first {code(items[0]['subtitle'])}")

    # A user's own search on the dashboard lists its documents by their date, and a marker
    # alone finds its document in the search.
    answer = nextcloud(
        "/apps/paperless_unified_search/personal/dashboard",
        method="POST",
        headers={"Content-Type": "application/x-www-form-urlencoded"},
        data=urlencode({"term": TERM, "title": "Invoices"}).encode(),
    )
    expect(answer.status == 200 and answer.json("The search of the dashboard").get("checked") is True, f"The personal settings didn't save the search {TERM!r} (HTTP {answer.status}): {answer.body[:300]!r}")
    answer = nextcloud(f"/ocs/v2.php/apps/dashboard/api/v2/widget-items?{urlencode({'widgets[]': SEARCH_WIDGET})}")
    items = answer.json("Nextcloud's dashboard").get("ocs", {}).get("data", {}).get(SEARCH_WIDGET, {}).get("items")
    titles = [item.get("title") for item in items] if isinstance(items, list) else items
    expected = [title for title, date in sorted(SEED.values(), key=lambda seed: seed[1], reverse=True) if title in ("Contract insurance", "Contract invoice")]
    expect(titles == expected, f"The search {TERM!r} on the dashboard shows {titles!r}, not {expected!r}.")
    report.passed("A user's own search on Nextcloud's dashboard", f"{code(' / '.join(titles))}, the first {code(items[0]['subtitle'])}")
    answer = nextcloud(
        "/apps/paperless_unified_search/personal/dashboard",
        method="POST",
        headers={"Content-Type": "application/json"},
        data=json.dumps({"searches": [{"term": TERM, "title": "Invoices"}, {"term": "insurance", "title": ""}]}).encode(),
    )
    expect(answer.status == 200 and answer.json("The searches of the dashboard").get("checked") is True, f"The personal settings didn't save two searches (HTTP {answer.status}): {answer.body[:300]!r}")
    answer = nextcloud(f"/ocs/v2.php/apps/dashboard/api/v2/widget-items?{urlencode([('widgets[]', SEARCH_WIDGET), ('widgets[]', SECOND_WIDGET)])}")
    lists = {widget: [item["title"] for item in list_of["items"]] for widget, list_of in answer.json("Nextcloud's dashboard")["ocs"]["data"].items()}
    expect(lists == {SEARCH_WIDGET: expected, SECOND_WIDGET: ["Contract insurance"]}, f"The two searches of a user show {lists!r} on the dashboard.")
    report.passed("Two searches of a user on Nextcloud's dashboard", f"{code('insurance')} as a list of its own: {code(' / '.join(lists[SECOND_WIDGET]))}")
    titles = [entry.get("title") for entry in search_nextcloud(f"[P{invoice}]")]
    expect(titles == ["Contract invoice"], f"Nextcloud's search for [P{invoice}] shows {titles}, not the document of the marker alone.")
    expect(search_nextcloud(f"[P{UNKNOWN_ID}]") == [], f"Nextcloud's search finds a document for the marker [P{UNKNOWN_ID}].")
    report.passed("The marker of a document, in Nextcloud's search", f"{code(f'[P{invoice}]')} shows that one alone")

    # A word inside longer ones, and one still being typed: Paperless 3 finds them in its
    # simple mode, behind the documents that the words find by themselves, each once.
    titles = [entry.get("title") for entry in search_nextcloud("electri")]
    expect(titles == ([] if line == "2" else ["Contract invoice"]), f"Nextcloud's search for a word that is still being typed shows {titles}.")
    titles = [entry.get("title") for entry in search_nextcloud(f"{RARE_TERM} contract")]
    expect(titles == ["Contract invoice"], f"Nextcloud's search for two words of one document shows {titles}.")
    report.passed("Words inside longer ones, in Nextcloud's search", "none in Paperless-ngx 2" if line == "2" else f"{code('electri')} finds the document of {code(RARE_TERM)}")

    titles = [entry.get("title") for entry in search_nextcloud(UNFINISHED)]
    if line == "2":
        # Paperless 2 parses what it can of the query; the app only must not fail.
        report.passed("A query that is still being typed, in Nextcloud", f"no error, {len(titles)} result(s)")
    else:
        # Paperless 3 refuses it, and the app finds the documents of its plain words in the simple mode.
        expect("Contract invoice" in titles, f"Nextcloud's search for {UNFINISHED!r} shows {titles}, not the documents of its words in the simple mode of Paperless.")
        report.passed("A query that is still being typed, in Nextcloud", f"the simple mode finds {code(', '.join(titles))}")


def hits(paperless, token, query):
    """The results of a search with the fields of the app, for the account of a token."""
    answer = paperless.as_account(token, "/api/documents/", page=1, page_size=25, fields=",".join(paperless.fields), query=query)
    expect(answer.status == 200, f"A search for {query!r} with the token of an account answered HTTP {answer.status}: {answer.body[:300]!r}")
    return answer.json("A search").get("results", [])


def until(what, found):
    """The first answer of found() that isn't empty, within the deadline: Paperless takes
    a change of the permissions of a document into the index of its search a moment later."""
    deadline = time.monotonic() + DEADLINE
    while True:
        answer = found()
        if answer:
            return answer
        expect(time.monotonic() < deadline, f"{what} within {DEADLINE} s.")
        time.sleep(2)


def names(paperless, token, path, ids):
    """The names of these correspondents, types or tags that the account of a token may
    view, by their ID, or the status of a refusal. It asks as PaperlessApiService::findNames
    does, with id__in and as many on a page as it asks for, and checks the answer as the
    app reads it: one page of results, each with its id as a number and its name as a
    text, a tag with is_inbox_tag as a boolean, and none that it didn't ask for. As in the
    app, the tag of the inbox has no name."""
    query = {"id__in": ",".join(map(str, ids)), "page_size": len(ids)}
    asked = f"/api/{path}/?id__in={query['id__in']}&page_size={len(ids)}"
    answer = paperless.as_account(token, f"/api/{path}/", **query)
    if answer.status != 200:
        return answer.status
    data = answer.json(asked)
    results = data.get("results") if isinstance(data, dict) else None
    expect(isinstance(results, list), f"{asked} answered without a list results, from which the app reads the names: {answer.body[:300]!r}")
    expect(data.get("next") is None, f"{asked} doesn't fit on the one page that the app reads: next is {data.get('next')!r}")
    found = {}
    for result in results:
        expect(
            isinstance(result, dict) and isinstance(result.get("id"), int) and isinstance(result.get("name"), str),
            f"{asked} sent an object without its id as a number and its name as a text, which the app reads, so a result shows no name: {result!r}",
        )
        if path == "tags":
            expect(isinstance(result.get("is_inbox_tag"), bool), f"{asked} sent a tag without is_inbox_tag as a boolean, so the app would show the tag of the inbox: {result!r}")
            if result["is_inbox_tag"]:
                continue
        found[result["id"]] = result["name"]
    expect(set(found) <= set(ids), f"{asked} sent the IDs {sorted(found)}, also those that it wasn't asked for.")
    return found


def check_names(paperless, named, inbox, report):
    """The names of the correspondents, the types and the tags of documents that a result
    shows next to its date: Paperless sends only their IDs with the documents of a search,
    and the app asks for their names with one request per kind (lib/Service/PaperlessNames.php).
    named holds the ID and the name of the correspondent, the type and the tag of the
    invoice, by the path of their list; a second object of each kind, which nothing asks
    for, an ID that Paperless doesn't know, and the tag of the inbox, whose ID is inbox,
    stay out of the answer."""
    for path, (known, name) in named.items():
        other = paperless.named(path, OTHER_NAMES[path])
        found = names(paperless, paperless.token, path, [known, UNKNOWN_ID])
        expect(found == {known: name}, f"/api/{path}/ names {found!r} for the IDs {known} and {UNKNOWN_ID}, not {name!r} alone.")
        found = names(paperless, paperless.token, path, [other, known])
        expected = {other: OTHER_NAMES[path], known: name}
        expect(found == expected, f"/api/{path}/ names {found!r} for the IDs {other} and {known}, not {expected!r}.")
    tag, name = named["tags"]
    found = names(paperless, paperless.token, "tags", [inbox, tag])
    expect(found == {tag: name}, f"/api/tags/ names {found!r} for the tag of the inbox {inbox} and the tag {tag}, not {name!r} alone.")
    report.passed(
        f"The names of correspondents, document types and tags ({code('id__in')} with {code('page_size')}, as the app asks)",
        f"one page with {code('id')} and {code('name')} of each object asked for, without the others and an ID that Paperless doesn't know; {code('is_inbox_tag')} true for the tag of the inbox alone",
    )


def release(version):
    """The numbers of a version of Paperless, such as (3, 6, 2) for 3.6.2."""
    return tuple(int(number) for number in re.findall(r"\d+", version)[:3])


def check_permissions(paperless, ids, viewer_id, viewer, report, version):
    """What each permission of the account of the token gives the search, as the table
    "What each permission gives the search" of docs/configure.md says: View for documents
    finds the documents that the account may view, View for correspondents and document
    types shows the names of those that it may view, the settings warn about those that
    the newest documents name and that it can't see, a note matches without View for
    notes, whose words Paperless-ngx 3.6.2 and newer send only with it, and the settings
    warn about an account without it, and a workflow
    with the trigger Document Added and an action Assignment lets the account view each
    new document. The table and this check change together."""
    invoice = ids["Contract invoice"]
    correspondent = paperless.named("correspondents", CORRESPONDENT)
    document_type = paperless.named("document_types", DOCUMENT_TYPE)
    tag = paperless.named("tags", TAG_NAME)
    inbox = paperless.named("tags", INBOX_TAG, is_inbox_tag=True)
    paperless.bulk_edit([invoice], "set_correspondent", {"correspondent": correspondent})
    paperless.bulk_edit([invoice], "set_document_type", {"document_type": document_type})
    paperless.bulk_edit([invoice], "modify_tags", {"add_tags": [inbox, tag], "remove_tags": []})
    named = {"correspondents": (correspondent, CORRESPONDENT), "document_types": (document_type, DOCUMENT_TYPE), "tags": (tag, TAG_NAME)}
    check_names(paperless, named, inbox, report)
    notes = paperless.get(f"/api/documents/{invoice}/notes/").json("The notes of the invoice")
    if not any(note.get("note") == NOTE for note in notes):
        answer = paperless.send(f"/api/documents/{invoice}/notes/", {"note": NOTE})
        expect(answer.status == 200, f"Paperless didn't add the note to the invoice (HTTP {answer.status}): {answer.body[:300]!r}")

    documents_only_id, documents_only = paperless.account(["view_document"])
    expect(hits(paperless, viewer, RARE_TERM) == [], f"An account finds the invoice of the superuser for {RARE_TERM!r} before it may view it.")
    paperless.let_view([viewer_id, documents_only_id], documents=sorted(ids.values()))
    for token in (viewer, documents_only):
        found = until(f"The account found no invoice for {RARE_TERM!r} once it may view it", lambda token=token: hits(paperless, token, RARE_TERM))
        expect([result["id"] for result in found] == [invoice], f"The account finds {found!r} for {RARE_TERM!r}, not the invoice {invoice}.")
        expect((found[0]["correspondent"], found[0]["document_type"]) == (correspondent, document_type), f"The invoice names the correspondent and the type {found[0]!r} for the account.")
        expect(sorted(found[0]["tags"]) == sorted([inbox, tag]), f"The invoice names the tags {found[0]['tags']!r} for the account, not {sorted([inbox, tag])}.")
    without_documents = paperless.account(["view_uisettings"])[1]
    refused = paperless.as_account(without_documents, "/api/documents/", page_size=1, fields="id")
    expect(refused.status == 403, f"/api/documents/ answered an account without the permission to view documents with HTTP {refused.status}, not 403, which fails the test of the connection.")
    # Not in the words of a document that it refuses, which the app takes for no problem of
    # the search: this account has to show up as one.
    refused = paperless.as_account(without_documents, "/api/documents/", page_size=1, fields="id", more_like_id=invoice)
    what = "The question of an account without the permission to view documents for similar ones"
    expect(refused.status == 403 and "detail" in refused.json(what), f"{what} got HTTP {refused.status} and {refused.body[:300]!r}, not HTTP 403 and the field detail.")
    report.passed("View for documents", "HTTP 403 without it, also for similar ones in the field detail; with it, a document of another owner only once the account may view it, as Permissions of the bulk editor lets it")

    for path in ("correspondents", "document_types", "tags"):
        refused = names(paperless, documents_only, path, [correspondent, document_type, tag])
        expect(refused == 403, f"/api/{path}/ answered an account without the permission to view them with {refused!r}, not HTTP 403.")
    owned = (
        names(paperless, viewer, "correspondents", [correspondent]),
        names(paperless, viewer, "document_types", [document_type]),
        names(paperless, viewer, "tags", [tag]),
    )
    expect(owned == ({}, {}, {}), f"An account names the correspondent, the type and the tag of the superuser before it may view them: {owned!r}")
    saved = save_settings(viewer)
    expect(
        saved.get("tokenWarnings") == ["hides_names_of_others"],
        f"The settings don't warn about the correspondent, the type and the tag that the account can't see: {saved.get('tokenWarnings')!r}",
    )
    report.passed("A correspondent, a type and a tag of another owner, in the settings", f"saved with the warning {code('hides_names_of_others')}, until the account may view them")
    paperless.let_view([viewer_id], objects=("correspondents", [correspondent]))
    paperless.let_view([viewer_id], objects=("document_types", [document_type]))
    paperless.let_view([viewer_id], objects=("tags", [tag, inbox]))
    shown = (
        names(paperless, viewer, "correspondents", [correspondent]),
        names(paperless, viewer, "document_types", [document_type]),
        names(paperless, viewer, "tags", [inbox, tag]),
    )
    expected = ({correspondent: CORRESPONDENT}, {document_type: DOCUMENT_TYPE}, {tag: TAG_NAME})
    expect(shown == expected, f"The account names {shown!r} once it may view the correspondent, the type and the tags, not {expected!r}.")
    report.passed(
        "View for correspondents, document types and tags",
        "HTTP 403 without it; with it, the names of those that the account may view, so of another owner only once Permissions of the bulk editor lets it",
    )

    check_notes(paperless, invoice, viewer_id, viewer, report, version)

    saved = save_settings(viewer)
    expect(saved.get("tokenWarnings") == [], f"The settings warn about the token of the account: {saved.get('tokenWarnings')!r}")
    sublines = [entry.get("subline", "") for entry in search_nextcloud(RARE_TERM)]
    expect(
        len(sublines) == 1 and all(name in sublines[0] for name in (CORRESPONDENT, DOCUMENT_TYPE, TAG_NAME)),
        f"Nextcloud's result for {RARE_TERM!r} with the token of the account shows {sublines!r}, without {CORRESPONDENT}, {DOCUMENT_TYPE} and {TAG_NAME}.",
    )
    expect(INBOX_TAG not in sublines[0], f"Nextcloud's result for {RARE_TERM!r} shows the tag of the inbox: {sublines[0]!r}")
    report.passed("The names in Nextcloud's results, with the token of the account", f"{code(sublines[0][:80])}")

    check_workflow(paperless, viewer_id, viewer, report)


def check_notes(paperless, invoice, viewer_id, viewer, report, version):
    """A search of the notes, notes:remittance, for the account that the documentation
    recommends, which may view notes, and for one without View for notes: each finds the
    invoice, whose note has the word, and the first gets the words of the note in
    note_highlights. Before Paperless-ngx 3.6.2, the second gets them as well; from 3.6.2
    on, it gets null there. The settings warn about the second in either case."""
    query = f"notes:{NOTE_TERM}"
    found = until(f"The account found no note for {query}", lambda: hits(paperless, viewer, query))
    expect([result["id"] for result in found] == [invoice], f"The account finds {[result['id'] for result in found]!r} for {query}, not the invoice {invoice}.")
    words = found[0]["__search_hit__"].get("note_highlights")
    expect(isinstance(words, str) and NOTE_TERM in excerpt(words), f"The search of the notes sends {words!r} to an account with the permission to view notes.")

    # The viewer may not view notes for a moment, as an administrator takes it away under
    # Users & Groups: Paperless allows few new tokens a minute, so no new account.
    taken = paperless.send(f"/api/users/{viewer_id}/", {"user_permissions": WITHOUT_NOTES}, method="PATCH")
    expect(taken.status == 200, f"Paperless didn't take View for notes from the viewer (HTTP {taken.status}): {taken.body[:300]!r}")
    try:
        found = hits(paperless, viewer, query)
        expect([result["id"] for result in found] == [invoice], f"The account that may not view notes finds {[result['id'] for result in found]!r} for {query}, not the invoice {invoice}.")
        highlights = found[0]["__search_hit__"].get("note_highlights")
        if release(version) < NOTE_WORDS_NEED_VIEW:
            expect(isinstance(highlights, str) and NOTE_TERM in excerpt(highlights), f"The search of the notes sends {highlights!r} to an account without the permission to view notes.")
            without = f"also without it {code(highlights[:80])}"
        else:
            expect(highlights is None, f"The search of the notes sends {highlights!r} to an account without the permission to view notes, not null as Paperless-ngx 3.6.2 does.")
            without = f"without it {code('note_highlights')} null"
        saved = save_settings(viewer)
        expect(saved.get("tokenWarnings") == ["hides_notes"], f"The settings don't warn about the account that may not view notes: {saved.get('tokenWarnings')!r}")
    finally:
        paperless.send(f"/api/users/{viewer_id}/", {"user_permissions": VIEWER_PERMISSIONS}, method="PATCH")
    report.passed(
        "A note, with and without View for notes",
        f"{code(query)} finds the invoice: with the permission {code(words[:80])}, {without}, and the settings warn with {code('hides_notes')}",
    )


def check_tags(paperless, ids, viewer, report):
    """The tags that Paperless Sync lets a user see (decision 0015): the app lists every tag
    that the account of its token may view, page by page with page and page_size as
    PaperlessApiService::findTags asks, reads the id and the name of each, and narrows a
    search to the documents with at least one of some tags with tags__id__in, which
    Paperless has to apply to its full-text search as to a list."""
    invoice = ids["Contract invoice"]
    tag = paperless.named("tags", TAG_NAME)
    other = paperless.named("tags", OTHER_TAG)
    answer = paperless.as_account(viewer, "/api/tags/", page=1, page_size=1000)
    expect(answer.status == 200, f"/api/tags/?page=1&page_size=1000 answered the account with HTTP {answer.status}: {answer.body[:300]!r}")
    data = answer.json("/api/tags/?page=1&page_size=1000")
    results = data.get("results") if isinstance(data, dict) else None
    expect(isinstance(results, list), f"/api/tags/ answered without a list results, from which the app reads the tags: {answer.body[:300]!r}")
    listed = {result.get("id"): result.get("name") for result in results if isinstance(result, dict)}
    expect(listed.get(tag) == TAG_NAME, f"/api/tags/ doesn't name the tag {tag} {TAG_NAME!r}, which the account may view, by its id and name: {listed!r}")
    expect(data.get("next") is None, f"/api/tags/ doesn't fit the few tags of the test on one page of 1000: next is {data.get('next')!r}")

    def tagged(tag_ids):
        query = {"page": 1, "page_size": 25, "fields": ",".join(paperless.fields), "query": RARE_TERM, "tags__id__in": tag_ids}
        found = paperless.as_account(viewer, "/api/documents/", **query)
        expect(found.status == 200, f"A search for {RARE_TERM!r} with tags__id__in={tag_ids} answered HTTP {found.status}: {found.body[:300]!r}")
        return [result["id"] for result in found.json("A search with tags__id__in").get("results", [])]

    both = f"{other},{tag}"
    expect(tagged(both) == [invoice], f"A search for {RARE_TERM!r} with tags__id__in={both} finds {tagged(both)!r}, not the invoice {invoice} with the tag {tag}.")
    expect(tagged(str(other)) == [], f"A search for {RARE_TERM!r} with tags__id__in={other}, a tag of no document, finds {tagged(str(other))!r}, not nothing.")
    report.passed(
        "Tags that a user may see",
        f"{code('/api/tags/')} names every tag by its pages, and {code('tags__id__in')} narrows the search to the invoice with its tag, and to nothing with a tag of no document",
    )


def check_copies(paperless, ids, viewer, line, report):
    """The documents that Paperless Sync has put into the files of a user with a saved view
    (decision 0646): the app names up to 500 of them with id__in beside every search of the
    user and for their dashboard, as UserTags::filtersFor writes them. Paperless has to read
    that many in one address and to apply them to its full-text search, to the words inside
    longer ones, to the documents similar to one and to a list, whichever it knows."""
    invoice, insurance, letter = (ids[title] for title in ("Contract invoice", "Contract insurance", "Contract letter"))
    fields = ",".join(paperless.fields)
    # As many as UserTags::MOST_NAMED, the others with the longest IDs of a large archive.
    many = [str(900000 + number) for number in range(498)]
    named = ",".join([*many, str(letter), str(invoice)])
    without = ",".join([*many, str(letter)])
    asks = {
        "query": {"query": TERM, "fields": fields},
        "query, by the date": {"query": TERM, "ordering": "-created", "fields": paperless.asked["LISTED_FIELDS"]},
        **({"text": {"text": TERM[:5], "fields": fields}} if line == "3" else {}),
    }
    for what, ask in asks.items():
        for wanted, expected in ((named, [invoice]), (without, [])):
            answer = paperless.as_account(viewer, "/api/documents/", page=1, page_size=25, id__in=wanted, **ask)
            expect(answer.status == 200, f"{what} among {len(wanted.split(','))} documents answered HTTP {answer.status}: {answer.body[:300]!r}")
            found = [result["id"] for result in answer.json(what)["results"]]
            expect(found == expected, f"{what} among {len(wanted.split(','))} documents finds {found}, not {expected}.")
    similar = [result["id"] for result in paperless.search("Similar documents among some", more_like_id=invoice, id__in=",".join([*many, str(insurance)])).json("Similar documents among some")["results"]]
    expect(similar == [insurance], f"The documents similar to the invoice among some are {similar}, not the insurance {insurance}.")
    similar = paperless.search("Similar documents among others", more_like_id=invoice, id__in=",".join(many)).json("Similar documents among others")["results"]
    expect(similar == [], f"The documents similar to the invoice among others are {similar}, not none.")
    newest = [result["id"] for result in paperless.newest("The newest of some documents", id__in=named).json("The newest of some documents")["results"]]
    expect(sorted(newest) == sorted([invoice, letter]), f"The newest of some documents are {newest}, not {invoice} and {letter}.")
    report.passed("The documents of a saved view that Paperless Sync has given a user", f"{code('id__in')} with 500 IDs narrows {', '.join(code(name.split(',')[0]) for name in asks)}, {code('more_like_id')} and {code('ordering=-added')}")


def check_workflow(paperless, viewer_id, viewer, report):
    """A workflow with the trigger Document Added and an action Assignment that lets the
    account view each new document, as step 2 of docs/configure.md sets it up. It
    removes the workflow and the new document again, so that a kept Paperless passes the
    contract once more."""
    name, title, created = RECEIPT
    answer = paperless.send(
        "/api/workflows/",
        {
            "name": f"Contract: the search may view new documents ({viewer_id})",
            "order": 0,
            "enabled": True,
            "triggers": [{"type": DOCUMENT_ADDED}],
            "actions": [{"type": ASSIGNMENT, "assign_view_users": [viewer_id], "assign_view_groups": []}],
        },
    )
    expect(answer.status == 201, f"Paperless didn't add the workflow (HTTP {answer.status}): {answer.body[:300]!r}")
    workflow = answer.json("/api/workflows/")["id"]
    receipt = None
    try:
        paperless.upload(name, title, created)
        receipt = until(f"Paperless didn't add {name}", lambda: paperless.titles().get(title))["id"]
        seen = paperless.as_account(viewer, "/api/documents/", id=receipt, fields="id").json("A new document")
        expect(seen.get("count") == 1, f"The workflow didn't let the account view the new document {receipt}: {seen!r}")
        report.passed("A workflow Document Added with an action Assignment", "the account may view each new document as Paperless adds it")
    finally:
        if receipt is not None:
            # Into the trash, and out of it for good.
            paperless.send(f"/api/documents/{receipt}/", None, method="DELETE")
            paperless.send("/api/trash/", {"documents": [receipt], "action": "empty"})
        paperless.send(f"/api/workflows/{workflow}/", None, method="DELETE")


def check_syntax(paperless, ids, line, report):
    """Every row of the table of "Search like in Paperless" in README.md, for the search
    syntax that the app hands to Paperless, with words of the synthetic documents in place
    of its examples: what the row promises finds the documents that it says, and no others.
    The table and this check change together. It removes the tag again, which the settings
    would warn about as one that another account can't see, so that a kept Paperless passes
    the contract once more."""
    invoice, letter = ids["Contract invoice"], ids["Contract letter"]
    invoice_title, insurance_title, letter_title = "Contract invoice", "Contract insurance", "Contract letter"
    tag = paperless.named("tags", SYNTAX_TAG)
    paperless.bulk_edit([invoice], "modify_tags", {"add_tags": [tag], "remove_tags": []})
    paperless.bulk_edit([letter], "set_storage_path", {"storage_path": paperless.named("storage_paths", SYNTAX_PATH, path="{{ title }}")})
    field = paperless.named("custom_fields", SYNTAX_FIELD, data_type="string")
    answer = paperless.send(f"/api/documents/{letter}/", {"archive_serial_number": SYNTAX_ASN, "custom_fields": [{"field": field, "value": SYNTAX_VALUE}]}, method="PATCH")
    expect(answer.status == 200, f"Paperless didn't take the archive serial number and the custom field of the letter (HTTP {answer.status}): {answer.body[:300]!r}")

    def titles(query):
        what = f"The search for {query}"
        return sorted(result["title"] for result in paperless.search(what, query=query).json(what)["results"])

    def seeks(query, expected):
        found = until(f"Paperless found nothing for {query!r}", lambda: titles(query))
        expect(found == sorted(expected), f"The search for {query!r} finds {found}, not {sorted(expected)}, as README.md says.")

    try:
        rows = [
            ("invoice 2025", [insurance_title]),
            ('"annual insurance"', [insurance_title]),
            ("insur*", [insurance_title]),
            ("invoice NOT electricity", [insurance_title]),
            ("correspondent:energy", [invoice_title]),
            (f"type:bill tag:{SYNTAX_TAG}", [invoice_title]),
            ("created:[2024 to 2025]", [insurance_title, letter_title]),
            ("title:letter", [letter_title]),
            ("content:garden", [letter_title]),
            (f"asn:{SYNTAX_ASN}", [letter_title]),
            (f"notes:{NOTE_TERM}", [invoice_title]),
            (f"path:{SYNTAX_PATH}", [letter_title]),
            (f"custom_fields:{SYNTAX_VALUE}", [letter_title]),
            ("original_filename:contract-letter.txt", [letter_title]),
        ]
        for query, expected in rows:
            seeks(query, expected)
    finally:
        paperless.bulk_edit([invoice], "modify_tags", {"add_tags": [], "remove_tags": [tag]})
    report.passed("The rows of the table of the search syntax", ", ".join(code(query) for query, _ in rows))

    # Near midnight in UTC, what the contract added today is from yesterday by now, and a
    # kept Paperless keeps the documents that it added days ago, which neither finds.
    today = datetime.now(timezone.utc).date()
    what = "The newest documents, with the moment that Paperless added them"
    recent = {
        result["title"]
        for result in paperless.newest(what).json(what)["results"]
        if today - datetime.fromisoformat(result["added"]).astimezone(timezone.utc).date() <= timedelta(days=1)
    }
    expected = {title for title, _ in SEED.values()} & recent
    added = set(titles("added:today")) | set(titles("added:yesterday"))
    expect(expected <= added, f"added:today and added:yesterday find {sorted(added)}, not {sorted(expected)}, which the contract added then.")
    report.passed("The moment that Paperless added a document", f"{code('added:today')} and {code('added:yesterday')} find the documents that the contract added then")

    # The field of the owner, which the table leaves out and its text names: only Paperless-ngx 2 has it.
    if line == "2":
        seeks("owner:admin", [title for title, _ in SEED.values()])
    else:
        found = titles("owner:admin")
        expect(found == [], f"Paperless-ngx 3 finds {found} for owner:admin; README.md says that it has no such field.")
    report.passed("The owner of a document", f"{code('owner:')} finds the documents of an account in Paperless-ngx 2 alone" if line == "2" else f"{code('owner:')} is no field of Paperless-ngx 3")


def tab_of(document, user=NEXTCLOUD_USER):
    """What the tab in the sidebar of Files says to a user about the file of a document in the
    archive, behind the result of their search for it."""
    entries = search_nextcloud(f"[P{document}]", user)
    expect(len(entries) == 1, f"Nextcloud's search finds {len(entries)} files for the document {document}.")
    answer = nextcloud(f"/apps/paperless_unified_search/files/{entries[0]['attributes']['fileId']}/document", user=user)
    expect(answer.status == 200, f"The tab about the document {document} answered HTTP {answer.status}: {answer.body[:300]!r}")
    told = answer.json("The tab")
    expect(told.get("state") == "document" and told["document"]["id"] == document, f"The tab doesn't show the document {document}: {told!r}")
    return entries[0], told["document"]


def share_with_reader(*titles):
    """Makes the second user of Nextcloud, and shares the files of these documents with them, which
    they may only read, as an administrator shares the archive."""
    created = nextcloud("/ocs/v2.php/cloud/users", method="POST", headers={"Content-Type": "application/x-www-form-urlencoded"}, data=urlencode({"userid": NEXTCLOUD_READER[0], "password": NEXTCLOUD_READER[1]}).encode())
    expect(created.status == 200, f"Nextcloud didn't create the second user (HTTP {created.status}): {created.body[:300]!r}")
    for title in titles:
        path = f"/Paperless/{title}"
        shared = nextcloud("/ocs/v2.php/apps/files_sharing/api/v1/shares", method="POST", headers={"Content-Type": "application/x-www-form-urlencoded"}, data=urlencode({"path": path, "shareType": 0, "shareWith": NEXTCLOUD_READER[0], "permissions": 1}).encode())
        expect(shared.status == 200, f"Nextcloud didn't share {path} (HTTP {shared.status}): {shared.body[:300]!r}")


def preview_of(document, user):
    """What Nextcloud shows a user of a link to a document in Paperless that somebody pasted, with
    the address of the page of the document in the web interface."""
    return preview_at(f"{PUBLIC_URL}/documents/{document}/details", user)


def preview_at(link, user):
    """The same for any address in Paperless."""
    answer = nextcloud(f"/ocs/v2.php/references/resolve?{urlencode({'reference': link})}", user=user)
    expect(answer.status == 200, f"Nextcloud resolved the link {link} with HTTP {answer.status}: {answer.body[:300]!r}")
    preview = answer.json("The preview of a link")["ocs"]["data"]["references"][link]["openGraphObject"]
    # Without the app, Nextcloud shows no more than the link itself, as it can't reach the address.
    return None if preview == {"id": link, "name": link, "description": None, "thumb": None, "link": link} else preview


def check_links(paperless, ids, viewer, report):
    """A link to a document in Paperless that somebody pasted: with the address of the settings, it
    shows its file to each user who can open it, with the title, the date and the type that the
    result of the search has, and to everybody else the link alone, the same for a document of
    this Paperless as for one that it doesn't have."""
    letter, invoice = ids["Contract letter"], ids["Contract invoice"]
    expect(preview_of(letter, NEXTCLOUD_USER) is None, "Nextcloud shows the file of a link to Paperless without the address in the settings.")
    save_settings(viewer, publicUrl=PUBLIC_URL)
    try:
        for user, document in ((NEXTCLOUD_USER, letter), (NEXTCLOUD_USER, invoice), (NEXTCLOUD_READER, letter)):
            entry, told = tab_of(document, user)
            preview = preview_of(document, user)
            expect(preview is not None, f"The link to the document {document} doesn't show its file to {user[0]}.")
            facts = " · ".join(told[name] for name in ("created", "correspondent", "documentType") if told[name])
            expect(
                (preview["name"], preview["description"], preview["link"]) == (entry["title"], facts, entry["resourceUrl"]),
                f"The link to the document {document} shows {preview!r} to {user[0]}, not what the search does: {entry!r}",
            )
        for document in (invoice, UNKNOWN_ID):
            preview = preview_of(document, NEXTCLOUD_READER)
            expect(preview is None, f"The link to the document {document} shows {preview!r} to {NEXTCLOUD_READER[0]}, who can open no file of it.")
        # By the archive serial number that check_syntax() gave the letter, the same for each user;
        # one that no document has shows nothing, to the archive account either.
        for user in (NEXTCLOUD_USER, NEXTCLOUD_READER):
            by_id, by_number = preview_of(letter, user), preview_at(f"{PUBLIC_URL}/asn/{SYNTAX_ASN}", user)
            expect(by_number == {**by_id, "id": f"{PUBLIC_URL}/asn/{SYNTAX_ASN}"}, f"The link to the archive serial number {SYNTAX_ASN} shows {by_number!r} to {user[0]}, not what the one to its document does: {by_id!r}")
        preview = preview_at(f"{PUBLIC_URL}/asn/{parity.UNKNOWN_NUMBER}", NEXTCLOUD_USER)
        expect(preview is None, f"The link to an archive serial number that no document has shows {preview!r}.")
        numbered = paperless.send(f"/api/documents/{invoice}/", {"archive_serial_number": SYNTAX_ASN + 1}, method="PATCH")
        expect(numbered.status == 200, f"Paperless didn't take an archive serial number for the invoice (HTTP {numbered.status}): {numbered.body[:300]!r}")
        preview = preview_at(f"{PUBLIC_URL}/asn/{SYNTAX_ASN + 1}", NEXTCLOUD_READER)
        expect(preview is None, f"The link to the archive serial number of the invoice shows {preview!r} to {NEXTCLOUD_READER[0]}, who can open no file of it.")
    finally:
        save_settings(viewer, publicUrl="")
    report.passed("A link to a document that somebody pasted", f"{code(facts)} and the file for whoever can open it, and the link alone for anybody else, whether Paperless has the document or not; the same by the archive serial number, {code(f'/asn/{SYNTAX_ASN}')}")


def check_document_tab(paperless, ids, viewer_id, viewer, report):
    """The tab in the sidebar of Files (decision 0638), with the letter, to which the
    superuser gives a custom field of each type besides what check_syntax() gave it. Until an
    administrator chooses more, the tab shows nothing that the result of the search lacks. Then
    it shows the archive serial number, the tags with the colors of Paperless and the custom
    fields: these only for an account that may view them, which the settings say."""
    letter, invoice = ids["Contract letter"], ids["Contract invoice"]
    # Paperless-ngx 3 answers an edit of its bulk editor before its worker makes it. Until the
    # tag of check_syntax() is off the invoice, the settings warn about its name as well, which
    # the viewer may not see.
    syntax_tag = paperless.named("tags", SYNTAX_TAG)
    until(
        f"The invoice keeps the tag {SYNTAX_TAG!r}, which the contract took off it",
        lambda: syntax_tag not in paperless.get("/api/documents/", id__in=invoice, fields="tags").json("The invoice")["results"][0]["tags"],
    )
    values = paperless.get("/api/documents/", id__in=letter, fields="custom_fields").json("The letter")["results"][0]["custom_fields"]
    for name, (data_type, extra_data, value) in TAB_FIELDS.items():
        field = paperless.named("custom_fields", name, data_type=data_type, **({} if extra_data is None else {"extra_data": extra_data}))
        if data_type == "select":
            options = paperless.get("/api/custom_fields/", id__in=field).json("The custom field")["results"][0]["extra_data"]["select_options"]
            value = next(option["id"] for option in options if option["label"] == value)
        elif data_type == "documentlink":
            value = [ids[title] for title in value]
        values = [item for item in values if item["field"] != field] + [{"field": field, "value": value}]
    changed = paperless.send(f"/api/documents/{letter}/", {"custom_fields": values}, method="PATCH")
    expect(changed.status == 200, f"Paperless didn't take the custom fields of the letter (HTTP {changed.status}): {changed.body[:300]!r}")
    try:
        save_settings(viewer)
        entry, shown = tab_of(letter)
        result = f"{entry['title']} {entry['subline']}"
        beyond = {name: value for name, value in shown.items() if name != "id" and value not in ("", None) and str(value) not in result}
        expect(not beyond, f"The tab shows {beyond!r}, which the result of the search doesn't: {result!r}")
        report.passed("The tab in the sidebar of Files, by default", f"{code(json.dumps(shown))}, nothing beyond the result of the search")

        saved = save_settings(viewer, documentTabComplete="1")
        expect(saved.get("tokenWarnings") == ["hides_custom_fields"], f"The settings don't warn about the account that may not view custom fields: {saved.get('tokenWarnings')!r}")
        _, shown = tab_of(letter)
        expect((shown["archiveNumber"], shown["fields"]) == (SYNTAX_ASN, []), f"The tab shows {shown!r} with an account that may not view custom fields.")
        granted = paperless.send(f"/api/users/{viewer_id}/", {"user_permissions": [*VIEWER_PERMISSIONS, "view_customfield"]}, method="PATCH")
        expect(granted.status == 200, f"Paperless didn't let the viewer view custom fields (HTTP {granted.status}): {granted.body[:300]!r}")
        saved = save_settings(viewer, documentTabComplete="1")
        expect(saved.get("tokenWarnings") == [], f"The settings warn about the account that may view custom fields: {saved.get('tokenWarnings')!r}")
        _, shown = tab_of(letter)
        # The links to the files that the archive account has of both documents, and that the
        # second user has of the insurance alone, whose name the file of the invoice isn't.
        for user, titles in ((NEXTCLOUD_USER, ["Contract invoice", "Contract insurance"]), (NEXTCLOUD_READER, ["Contract insurance"])):
            links = [{"title": title, "file": int(search_nextcloud(f"[P{ids[title]}]", user)[0]["attributes"]["fileId"])} for title in titles]
            shows = [*TAB_SHOWS, {"name": "Contract links", "kind": "documents", "value": links}]
            told = tab_of(letter, user)[1]["fields"]
            fields = sorted(told, key=lambda field: [known["name"] for known in shows].index(field["name"]))
            expect(fields == shows, f"The tab shows {user[0]} the custom fields {told!r}, not {shows!r}.")
        _, shown = tab_of(invoice)
        color = next(tag["color"] for tag in paperless.get("/api/tags/", name__iexact=TAG_NAME).json("The tag")["results"])
        expect(shown["tags"] == [{"name": TAG_NAME, "color": color}], f"The tab shows the tags {shown['tags']!r}, not {TAG_NAME!r} alone in its color {color!r}.")
        report.passed(
            "The tab with everything, with and without View for custom fields",
            f"the archive serial number, {code(TAG_NAME)} in {code(color)} without the tag of the inbox, and a custom field of each type, with the links to other documents for each user whose files they can open; without the permission no custom field, and the settings warn with {code('hides_custom_fields')}",
        )
    finally:
        paperless.send(f"/api/users/{viewer_id}/", {"user_permissions": VIEWER_PERMISSIONS}, method="PATCH")
        save_settings(viewer, documentTabComplete="0")


def check_tab_notes(paperless, ids, viewer_id, viewer, report, version):
    """The notes of the letter in the tab, once the administrators choose them: the newest first,
    for each user who can open the file, with nothing else that the result of the search lacks.
    Their authors come with them once the account may view users, which Paperless-ngx before 3.6
    doesn't ask for; and from the release on that keeps the words of the notes of a search from
    an account without View for notes, it gets no notes here either."""
    letter = ids["Contract letter"]
    path = f"/api/documents/{letter}/notes/"
    written = [note.get("note") for note in paperless.get(path).json("The notes of the letter")]
    for note in LETTER_NOTES:
        if note not in written:
            added = paperless.send(path, {"note": note})
            expect(added.status == 200, f"Paperless didn't add the note to the letter (HTTP {added.status}): {added.body[:300]!r}")
    try:
        save_settings(viewer)
        expect("notes" not in tab_of(letter)[1], "The tab shows the notes that no administrator chose.")
        saved = save_settings(viewer, documentTabNotes="1")
        expect(saved.get("documentTabNotes") is True, f"The settings didn't store the choice of the notes: {saved!r}")
        for user in (NEXTCLOUD_USER, NEXTCLOUD_READER):
            shown = tab_of(letter, user)[1]
            notes = shown["notes"]
            expect(
                [note["text"] for note in notes] == LETTER_NOTES[::-1] and all(note["created"] for note in notes) and {note["author"] for note in notes} <= {"", PAPERLESS_USER[0]},
                f"The tab shows {user[0]} the notes {notes!r}, not {LETTER_NOTES!r} with the newest first.",
            )
            expect("fields" not in shown, f"The tab shows more than the notes: {shown!r}")
        granted = paperless.send(f"/api/users/{viewer_id}/", {"user_permissions": [*VIEWER_PERMISSIONS, "view_user"]}, method="PATCH")
        expect(granted.status == 200, f"Paperless didn't let the viewer view users (HTTP {granted.status}): {granted.body[:300]!r}")
        named = tab_of(letter)[1]["notes"]
        expect([note["author"] for note in named] == [PAPERLESS_USER[0]] * len(LETTER_NOTES), f"The tab doesn't name who wrote the notes to an account that may view users: {named!r}")
        taken = paperless.send(f"/api/users/{viewer_id}/", {"user_permissions": WITHOUT_NOTES}, method="PATCH")
        expect(taken.status == 200, f"Paperless didn't take View for notes from the viewer (HTTP {taken.status}): {taken.body[:300]!r}")
        without = tab_of(letter)[1]["notes"]
        expect(len(without) == (len(LETTER_NOTES) if release(version) < NOTE_WORDS_NEED_VIEW else 0), f"An account without View for notes gets {without!r}.")
    finally:
        paperless.send(f"/api/users/{viewer_id}/", {"user_permissions": VIEWER_PERMISSIONS}, method="PATCH")
        save_settings(viewer, documentTabNotes="0")
    report.passed("The notes of a document in the tab", f"{code(json.dumps(named[0]))}, the newest first, for each user who can open the file, {'with' if notes[0]['author'] else 'without'} the author while the account may not view users; {len(without)} of {len(notes)} for an account without View for notes")


def check_search_account(paperless, report):
    """The search account, set up with one click in the settings (decision 0012): the token
    of the superuser creates a user that is neither superuser nor staff and may only view,
    the workflow Document Added and the permissions on what Paperless has, and the settings
    are saved with the token of the user, which then finds the documents of another owner,
    the superuser, in Nextcloud's search; a second one leaves the user as it is, and so
    does one after only the user is deleted with the workflow, whose name Paperless gives
    one workflow alone. Then it removes the user and the workflow again, so that a kept
    Paperless passes once more."""
    def create():
        return nextcloud(
            "/apps/paperless_unified_search/settings/account",
            method="POST",
            headers={"Content-Type": "application/x-www-form-urlencoded"},
            data=urlencode({"url": PAPERLESS, "superuserToken": paperless.token, "allowLocal": "1", "archiveOwner": NEXTCLOUD_USER[0]}).encode(),
        )

    answer = create()
    created = answer.json("The search account")
    try:
        expect(answer.status == 200, f"The settings didn't create the search account (HTTP {answer.status}): {created!r}")
        expect(created.get("searchAccount", {}).get("username") == SEARCH_ACCOUNT, f"The settings name no search account: {created!r}")
        expect(created.get("tokenWarnings") == [], f"The settings warn about the token of the search account: {created.get('tokenWarnings')!r}")
        expect(paperless.token not in answer.body.decode(), "The answer of the settings repeats the token of the superuser.")
        users = paperless.get("/api/users/", username__iexact=SEARCH_ACCOUNT).json("The users").get("results", [])
        expect(len(users) == 1, f"Paperless has {len(users)} users {SEARCH_ACCOUNT}.")
        user = users[0]
        expect(not user.get("is_superuser") and not user.get("is_staff"), f"The search account is a superuser or staff: {user!r}")
        expect(sorted(user.get("user_permissions", [])) == sorted(SEARCH_ACCOUNT_PERMISSIONS), f"The search account may {sorted(user.get('user_permissions', []))}, not only {sorted(SEARCH_ACCOUNT_PERMISSIONS)}.")
        workflows = [workflow for workflow in paperless.get("/api/workflows/", page_size=100).json("The workflows").get("results", []) if workflow.get("name") == SEARCH_WORKFLOW]
        expect(len(workflows) == 1, f"Paperless has {len(workflows)} workflows {SEARCH_WORKFLOW!r}.")
        # The documents of the superuser, once Paperless has their new permissions in the
        # index of its search.
        expected = ["Contract insurance", "Contract invoice"]
        until(
            f"Nextcloud's search with the token of the search account didn't show {expected} for {TERM!r}",
            lambda: sorted(entry.get("title") for entry in search_nextcloud(TERM)) == expected,
        )
        again = create()
        expect((again.status, again.json("A second search account").get("code")) == (400, "search_account_exists"), f"A second search account got HTTP {again.status}: {again.body[:300]!r}")
        # Paperless keeps the workflow of a deleted user, and names each workflow once.
        paperless.send(f"/api/users/{user['id']}/", None, method="DELETE")
        third = create()
        expect((third.status, third.json("A search account whose workflow exists").get("code")) == (400, "search_workflow_exists"), f"A search account whose workflow exists got HTTP {third.status}: {third.body[:300]!r}")
        expect(paperless.get("/api/users/", username__iexact=SEARCH_ACCOUNT).json("The users").get("results") == [], f"A search account whose workflow exists left a user {SEARCH_ACCOUNT} in Paperless.")
        report.passed("The search account, created with one click", f"{code(SEARCH_ACCOUNT)} may only view, a workflow lets it view each new document, and the search with its token finds the documents of the superuser")
    finally:
        for workflow in paperless.get("/api/workflows/", page_size=100).json("The workflows").get("results", []):
            if workflow.get("name") == SEARCH_WORKFLOW:
                paperless.send(f"/api/workflows/{workflow['id']}/", None, method="DELETE")
        for user in paperless.get("/api/users/", username__iexact=SEARCH_ACCOUNT).json("The users").get("results", []):
            paperless.send(f"/api/users/{user['id']}/", None, method="DELETE")


def check_owners(paperless, ids, viewer_id, viewer, report):
    """What the search and occ check read when Paperless Sync gives each user the documents
    that they own (decision 0013), with two owners: the field owner of each document of a
    search, the ID of its owner, and the usernames of /api/users/ by those IDs, page by page,
    which Paperless lists only to an account that may view users. And the owners of every
    document, as occ check asks for them, with a document that has none, as Paperless leaves
    one that it consumes from its folder. The check gives the letter to the viewer and takes
    the insurance from its owner, and gives both back to the superuser afterwards, so that
    the other checks find them as before."""
    missing = sorted(OWNED - set(paperless.owner_fields))
    expect(not missing, f"The app doesn't ask Paperless for the fields {missing}, which occ check reads of the owners of the documents.")
    letter, insurance = ids["Contract letter"], ids["Contract insurance"]
    superuser_id = paperless.ui_settings(paperless.token).json("/api/ui_settings/")["user"]["id"]
    # The document itself, as its dialog in Paperless changes its owner: the bulk editor
    # gives an owner only to documents without one, when it merges the permissions.
    changed = paperless.send(f"/api/documents/{letter}/", {"owner": viewer_id}, method="PATCH")
    expect(changed.status == 200, f"Paperless didn't give the letter to the viewer (HTTP {changed.status}): {changed.body[:300]!r}")
    try:
        owners = {hit["id"]: hit.get("owner", "absent") for hit in hits(paperless, paperless.token, EVERY_TERM)}
        expected = {document: viewer_id if document == letter else superuser_id for document in ids.values()}
        expect(owners == expected, f"A search with the fields of the app names the owners {owners!r}, not {expected!r}.")

        users = paperless.get("/api/users/", page=1, page_size=1000)
        expect(users.status == 200, f"/api/users/ answered the superuser with HTTP {users.status}: {users.body[:300]!r}")
        listed = {user.get("id"): user.get("username") for user in users.json("/api/users/").get("results", [])}
        expect(listed.get(superuser_id) == PAPERLESS_USER[0] and str(listed.get(viewer_id, "")).startswith("contract-viewer-"), f"/api/users/ lists {listed!r}, without the superuser and the viewer by their IDs.")
        refused = paperless.as_account(viewer, "/api/users/", page=1, page_size=1000)
        expect(refused.status == 403, f"/api/users/ answered an account without the permission to view users with HTTP {refused.status}, not 403.")
        # The viewer may view users for a moment, as an administrator grants it under
        # Users & Groups: Paperless allows few new tokens a minute, so no new account.
        granted = paperless.send(f"/api/users/{viewer_id}/", {"user_permissions": SEARCH_ACCOUNT_PERMISSIONS}, method="PATCH")
        expect(granted.status == 200, f"Paperless didn't let the viewer view users (HTTP {granted.status}): {granted.body[:300]!r}")
        allowed = paperless.as_account(viewer, "/api/users/", page=1, page_size=1000)
        expect(allowed.status == 200, f"/api/users/ answered an account that may view users with HTTP {allowed.status}: {allowed.body[:300]!r}")
        seen = {user.get("id"): user.get("username") for user in allowed.json("/api/users/").get("results", [])}
        expect(seen == listed, f"/api/users/ lists {seen!r} to an account that may view users, not {listed!r} as to the superuser.")

        # The owners of every document, as occ check asks for them, with one without an owner.
        cleared = paperless.send(f"/api/documents/{insurance}/", {"owner": None}, method="PATCH")
        expect(cleared.status == 200, f"Paperless didn't take the owner from the insurance (HTTP {cleared.status}): {cleared.body[:300]!r}")
        owned = paperless.owners(paperless.token)
        found = [document["id"] for document in owned]
        expect(found == sorted(ids.values()), f"ordering=id lists the documents {found}, not {sorted(ids.values())}, each once and the lowest ID first.")
        owners = {document["id"]: document["owner"] for document in owned}
        expected = {document: viewer_id if document == letter else None if document == insurance else superuser_id for document in ids.values()}
        expect(owners == expected, f"The owners of the documents are {owners!r}, not {expected!r}: the ID of the owner, and null without one.")
        paged = paperless.owners(paperless.token, page_size=1)
        expect(paged == owned, f"The pages of one document by their numbers list {paged!r}, not {owned!r} as one page does.")
        seen = paperless.owners(viewer)
        expect(seen == owned, f"The owners of the documents are {seen!r} to the account that may only view them, not {owned!r} as to the superuser.")
    finally:
        paperless.send(f"/api/users/{viewer_id}/", {"user_permissions": VIEWER_PERMISSIONS}, method="PATCH")
        paperless.send(f"/api/documents/{letter}/", {"owner": superuser_id}, method="PATCH")
        paperless.send(f"/api/documents/{insurance}/", {"owner": superuser_id}, method="PATCH")
    report.passed("View for users, and the owners of documents", f"{code('owner')} of each result is the ID of its owner; {code('/api/users/')} names the usernames by ID, and answers HTTP 403 without the permission")
    report.passed(
        "The owners of every document, for occ check",
        f"{code(f'ordering=id&page_size={OWNERS_PAGE_SIZE}&fields=' + ','.join(paperless.owner_fields))}: only these fields, every document once by its ID, the ID of its owner or null without one; the same on pages of one by their numbers, and to the account that may only view",
    )


def check_parity(paperless, ids, line, viewer, stranger, report):
    """The mock against this Paperless: the requests of the app to both, whose answers have
    to have the same form (parity.py). The required check "nextcloud" believes the mock, so
    every difference is one that it can't see. By now the account may view the documents of
    the contract, and their names; stranger may view none of them."""
    until(f"The account didn't find all documents for {EVERY_TERM!r}", lambda: len(hits(paperless, viewer, EVERY_TERM)) == len(SEED))
    invoice = ids["Contract invoice"]
    archive = parity.Archive(
        origin=PAPERLESS,
        token=viewer,
        superuser=paperless.token,
        stranger=stranger,
        several=EVERY_TERM,
        part=EVERY_TERM[1:-1],
        marked=RARE_TERM,
        paged=EVERY_TERM,
        document=invoice,
        hidden=invoice,
        correspondent=paperless.named("correspondents", CORRESPONDENT),
        document_type=paperless.named("document_types", DOCUMENT_TYPE),
        tag=paperless.named("tags", TAG_NAME),
        detailed=ids["Contract letter"],
        custom_field=paperless.named("custom_fields", SYNTAX_FIELD, data_type="string"),
        number=SYNTAX_ASN,
        username=PAPERLESS_USER[0],
    )
    comparison = parity.compare(line, archive, parity.MOCK, paperless.accept, paperless.asked)
    report.details = comparison.table()
    expect(not comparison.differences, f"{len(comparison.points())} point(s) of {comparison.asked} requests of the app differ between this Paperless and the mock, which the required check nextcloud believes. The table below names them.")
    known = "; ".join(comparison.known.values())
    report.passed("The mock answers as this Paperless does", f"{comparison.asked} requests of the app: the same status, media type, versions, keys and types, links and markup" + (f", but where {known}" if known else ""))


def main():
    needed = ("ACCEPT", "OLDEST_ACCEPT", *parity.FIELDS, "UNKNOWN_DOCUMENT", "HIDDEN_DOCUMENT", "DISALLOWED_HOST_PAGE", "LINE")
    missing = [name for name in needed if not os.environ.get(name)]
    if missing or os.environ["LINE"] not in ("2", "3"):
        print(f"paperless-contract.sh sets {', '.join(missing) or 'LINE to 2 or 3'}.", file=sys.stderr)
        return 2
    accept, oldest, line = os.environ["ACCEPT"], os.environ["OLDEST_ACCEPT"], os.environ["LINE"]
    unknown, hidden = os.environ["UNKNOWN_DOCUMENT"], os.environ["HIDDEN_DOCUMENT"]
    disallowed_host_page = os.environ["DISALLOWED_HOST_PAGE"]

    report = Report()
    paperless = Paperless(accept, {name: os.environ[name] for name in parity.FIELDS})
    status = 0
    heading = f"### The contract with Paperless-ngx {line}"
    try:
        paperless.log_in()
        ids = paperless.seed()
        report.passed("Documents", f"{len(ids)} synthetic text files, read and indexed")
        version, api_version, shown = check_paperless(paperless, line, report)
        heading = f"### The contract with Paperless-ngx {version} (newest API version {api_version})"
        check_api_versions(paperless, oldest, report)
        viewer_id, viewer, stranger = check_privileges(paperless, report)
        check_similar(paperless, ids, viewer, unknown, hidden, report)
        check_disallowed_host(paperless, line, disallowed_host_page, report)
        check_nextcloud(paperless, line, ids, version, api_version, shown, viewer, report)
        check_permissions(paperless, ids, viewer_id, viewer, report, version)
        check_tags(paperless, ids, viewer, report)
        check_copies(paperless, ids, viewer, line, report)
        check_syntax(paperless, ids, line, report)
        share_with_reader(*(f"{title} [P{ids[title]}].txt" for title in ("Contract letter", "Contract insurance")))
        check_document_tab(paperless, ids, viewer_id, viewer, report)
        check_tab_notes(paperless, ids, viewer_id, viewer, report, version)
        check_links(paperless, ids, viewer, report)
        check_parity(paperless, ids, line, viewer, stranger, report)
        check_search_account(paperless, report)
        # Last: Paperless-ngx 2 indexes a document that changes its owner in a task of its
        # own, whose writes to its database a bulk edit right after it would wait out
        # (Paperless.edit()).
        check_owners(paperless, ids, viewer_id, viewer, report)
    except Broken as broken:
        status = 1
        report.failed(broken)
        print(f"The contract is broken: {broken}", file=sys.stderr)
    print(f"{heading}\n\nThe app asks for {code(accept)}.\n\n{report.table()}\n")
    if report.details:
        print(f"{report.details}\n")
    return status


if __name__ == "__main__":
    sys.exit(main())
