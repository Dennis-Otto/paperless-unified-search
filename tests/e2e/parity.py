# SPDX-FileCopyrightText: 2026 Dennis Otto
# SPDX-License-Identifier: AGPL-3.0-or-later

"""The mock of Paperless against a real Paperless-ngx, for assert_contract.py.

The required check "nextcloud" talks only to mock_server.py, so it stays green when the
mock says what Paperless no longer says. This module sends the requests of the app to both
and compares what comes back. The two servers hold other documents, so an answer first
becomes what it says about its form: IDs, titles and dates become their types, and only
what the app could trip over is left to compare. That is the status, the media type, the
versions in the headers, the JSON keys and the types of their values, the links to other
pages, the text of an answer that isn't JSON, and the markup of an excerpt.

Paperless-ngx 2 differs from the mock, which speaks as Paperless-ngx 3, in the few points
of KNOWN; an entry that stops being true is a difference, too, so the list can't go stale.

Neither can the list of the requests. At its end, run.sh pipes the journal of the mock into

    python parity.py journal

which fails on each request that this module doesn't send to both: the end-to-end tests
would believe an answer of the mock that nobody compared with one of Paperless.
tests/e2e/selftest.sh tests this module without Docker.
"""

import json
import re
import sys
from dataclasses import dataclass, field
from urllib.error import HTTPError
from urllib.parse import parse_qs, quote_plus, urlencode, urlparse
from urllib.request import ProxyHandler, Request, build_opener

import mock_server

DOCUMENTS = "/api/documents/"
# The largest ID that the tables of Paperless hold, which no object has, in either server.
UNKNOWN_ID = 2**31 - 1
# The largest archive serial number that Paperless takes, which no document has either.
UNKNOWN_NUMBER = 2**32 - 1
# A word that neither server finds.
NOTHING = "zzzznothingzzzz"
# A newer version of the API than any Paperless has, and an older one than Paperless-ngx 3 has.
NEWER_ACCEPT = "application/json; version=999"
# The oldest version of the API that the app knows, OLDEST_API of lib/Model/PaperlessVersion.php,
# which it asks Paperless-ngx 3 for before Paperless named its version.
OLDEST_ACCEPT = "application/json; version=9"
OLDER_ACCEPT = "application/json; version=8"

DATE = re.compile(r"\d{4}-\d{2}-\d{2}")
MOMENT = re.compile(r"\d{4}-\d{2}-\d{2}T\d{2}:\d{2}(:\d{2}(\.\d+)?)?(Z|[+-]\d{2}:?\d{2})?")
VERSION = re.compile(r"(\d+)\.\d+\.\d+")
MARKUP = re.compile(r"<[^>]*>")
ENTITY = re.compile(r"&#?\w+;")

ABSENT = "absent"
NULL = "null"
# A list without elements, which says nothing about the form of its elements.
EMPTY = "no elements"

# The fields that either server may leave empty for a document of its own: that one sends
# null for them says nothing about the other, which may have a value.
NULLABLE = {"correspondent", "document_type", "owner", "note_highlights", "corrected_query", "archive_serial_number"}
# The texts of an excerpt, whose markup and entities are compared besides their type.
EXCERPTS = {"highlights", "note_highlights"}
# The settings of the web interface of Paperless, which the app doesn't read.
UNCOMPARED = "settings."

# The fields of a document that the app asks for, by what it reads them for: a search, the
# newest documents of the dashboard and those of a user's own search there, everything that the
# tab in the sidebar of Files shows, the document of a link by its archive serial number, the owners and the tags, the new documents of the notifications, the ones that
# a saved search finds, and the names that the account of the token may not see. By the
# names of their constants in lib/Service/PaperlessApiService.php, from which
# paperless-contract.sh reads them.
FIELDS = ("SEARCH_FIELDS", "RECENT_FIELDS", "LISTED_FIELDS", "DETAILS_FIELDS", "NUMBERED_FIELDS", "LINKED_FIELDS", "OWNER_FIELDS", "NEW_FIELDS", "MATCH_FIELDS", "NAMES_CHECK_FIELDS")

# What the mock answers for the tests alone, without a Paperless behind it.
OWN_PATHS = {"/health"}

# What Paperless-ngx 2 says other than the mock, which speaks as Paperless-ngx 3, by the
# line of Paperless and the point that differs. The app reads both.
KNOWN = {
    "2": {
        "header X-Version": "the mock names a version of Paperless-ngx 3",
        "header X-Api-Version": "the mock names the newest version of the API of Paperless-ngx 3",
        "results[].__search_hit__.highlights, its markup": 'Paperless-ngx 2 marks a term with `<span class="match term0">`, Paperless-ngx 3 with `<b>`',
        "results[].__search_hit__.highlights, its entities": "Paperless-ngx 2 leaves quotes as they are, Paperless-ngx 3 writes them as entities",
        "results[].__search_hit__.score": "Paperless-ngx 2 scores no document of a search that it orders by a field, as for a user's own search on the dashboard; the app reads no score",
        "results[].notes[].format": "only Paperless-ngx 3.5 and newer says whether a note is Markdown; the app shows every note as text",
        "display_count": "only Paperless-ngx 3 counts the tags in the tree of tags",
    },
}


@dataclass(frozen=True)
class Archive:
    """A server, and the words and IDs that name the same things in its archive."""

    # Where the server answers.
    origin: str
    # The token of the account that the documentation recommends, which may view the
    # documents and their names, of a superuser, and of an account that may not view hidden.
    token: str
    superuser: str
    stranger: str
    # A term that finds three documents, and one whose excerpt holds an entity of each
    # character that Paperless escapes.
    several: str
    marked: str
    # A part of the word of several, which the simple mode of Paperless 3 finds inside it.
    part: str
    # A term that finds more than a page of one document: in the mock the documents that the
    # paging checks of run.sh read, which no other term finds.
    paged: str
    # A document with similar ones, and the one that stranger may not view.
    document: int
    hidden: int
    # A correspondent, a type and a tag that the account of token may view.
    correspondent: int
    document_type: int
    tag: int
    # A document with a custom field, an archive serial number and a note, that field, which
    # only superuser may view, and that number.
    detailed: int
    custom_field: int
    number: int
    # A user of Paperless, by name.
    username: str


# The mock as the container of the mock reaches it, with what mock_server.py holds.
MOCK = Archive(
    origin="http://127.0.0.1:8080",
    token=mock_server.TOKEN,
    superuser=mock_server.SUPERUSER_TOKEN,
    stranger=mock_server.TOKEN,
    several="invoice",
    marked="mobiletest",
    part="voic",
    paged="pagetest",
    document=412,
    hidden=int(mock_server.HIDDEN_DOCUMENT_ID),
    correspondent=3,
    document_type=1,
    tag=2,
    detailed=123,
    custom_field=3,
    number=4711,
    username="admin",
)


@dataclass(frozen=True)
class Ask:
    """A request of the app, the same to both servers but for what its braces name."""

    name: str
    path: str
    query: dict = field(default_factory=dict)
    # The token by the name of its field in Archive, or the text of a wrong one, or none.
    token: str = "token"
    # The header Accept, when it isn't the one of the app.
    accept: str = ""
    # The lines of Paperless that the app sends this request to.
    lines: tuple = ("2", "3")
    # Whether the excerpts hold the same entities: only where both servers find characters
    # that Paperless escapes, not in a request for another term.
    entities: bool = False


@dataclass(frozen=True)
class Difference:
    request: str
    point: str
    paperless: str
    mock: str


@dataclass
class Comparison:
    # The number of requests, the differences that fail the contract, and the points of
    # KNOWN that were seen, which don't.
    asked: int = 0
    differences: list = field(default_factory=list)
    known: dict = field(default_factory=dict)

    def points(self):
        """The requests of each difference, by its point and what either server says of it."""
        found = {}
        for difference in self.differences:
            found.setdefault((difference.point, difference.paperless, difference.mock), []).append(difference.request)
        return found

    def table(self):
        """The differences as a table in Markdown, or nothing without any."""
        points = self.points()
        if not points:
            return ""
        lines = [f"**The mock differs from Paperless in {len(points)} point(s):**", "", "| Point | Paperless | The mock | Requests |", "| --- | --- | --- | --- |"]
        lines += [f"| {code(point)} | {code(paperless)} | {code(mock)} | {cell(', '.join(requests))} |" for (point, paperless, mock), requests in points.items()]
        return "\n".join(lines)


def cell(text):
    """Text in a cell of a table in Markdown."""
    return text.replace("|", "\\|").replace("\n", " ")


def code(text):
    """Text as code in a cell of a table in Markdown, since it may be the markup of an excerpt."""
    return "`" + cell(text).replace("`", "'") + "`"


def requests_of_the_app(fields):
    """What the app sends to Paperless, from lib/Service/PaperlessApiService.php and
    lib/Service/SearchAccountSetup.php, and what makes Paperless refuse it, with the fields
    of the documents by the names of FIELDS. Not the points where the mock is stricter on
    purpose, to notice a mistake of the app: a request without fields and an unknown field
    to order by."""
    search = {"page": 1, "page_size": 25, "fields": fields["SEARCH_FIELDS"]}
    pages = {"query": "{several}", "page_size": 1, "fields": fields["SEARCH_FIELDS"]}
    recent_fields, owner_fields = fields["RECENT_FIELDS"], fields["OWNER_FIELDS"]
    listed = {"ordering": "-created", "fields": fields["LISTED_FIELDS"]}
    newest_ids = {"ordering": "-id", "page": 1, "page_size": 100, "fields": fields["NEW_FIELDS"]}
    within = {"created__date__gte": "2000-01-01", "created__date__lte": "2100-12-31"}
    return [
        Ask("A search", DOCUMENTS, {"query": "{several}", **search}),
        Ask("A search with escaped characters", DOCUMENTS, {"query": "{marked}", **search}, entities=True),
        Ask("A search that finds nothing", DOCUMENTS, {"query": NOTHING, **search}),
        # Paperless-ngx 2 ignores the simple mode and parses what it can of a query, so
        # the app never asks it for either.
        Ask("The simple mode", DOCUMENTS, {"text": "{several}", **search}, lines=("3",)),
        # As a search looks for its words inside longer ones, behind those that they find by
        # themselves, and asks which of these documents the words had found (decision 0631).
        Ask("Words inside longer ones", DOCUMENTS, {"text": "{part}", **search}, lines=("3",)),
        Ask("Words inside longer ones within dates", DOCUMENTS, {"text": "{part}", **within, **search}, lines=("3",)),
        Ask("Words inside longer ones among the documents with a tag", DOCUMENTS, {"text": "{part}", "tags__id__in": f"{{tag}},{UNKNOWN_ID}", **search}, lines=("3",)),
        Ask("Words that no document has inside others", DOCUMENTS, {"text": NOTHING, **search}, lines=("3",)),
        Ask("A query still being typed", DOCUMENTS, {"query": "{several} created:[2026 to", **search}, lines=("3",)),
        Ask("A search within dates", DOCUMENTS, {"query": "{several}", **within, **search}),
        # As the search of a user whom Paperless Sync lets see only the documents with a tag.
        Ask("A search among the documents with a tag", DOCUMENTS, {"query": "{several}", "tags__id__in": f"{{tag}},{UNKNOWN_ID}", **search}),
        # As the search and the dashboard of a user with a saved view, whose documents Paperless
        # Sync has noted (decision 0644).
        Ask("A search among some documents", DOCUMENTS, {"query": "{several}", "id__in": f"{UNKNOWN_ID},{{document}}", **search}),
        Ask("Words inside longer ones among some documents", DOCUMENTS, {"text": "{part}", "id__in": f"{UNKNOWN_ID},{{document}}", **search}, lines=("3",)),
        Ask("The newest of some documents", DOCUMENTS, {"ordering": "-added", "page": 1, "page_size": 25, "fields": recent_fields, "id__in": f"{UNKNOWN_ID},{{document}}"}),
        # Without a term, as Paperless-ngx 2 fails a search from no date with a text of its own.
        Ask("A list from no date", DOCUMENTS, {"created__date__gte": "tomorrow", **search}),
        Ask("The first page", DOCUMENTS, {**pages, "page": 1}),
        Ask("A page in the middle", DOCUMENTS, {**pages, "page": 2}),
        Ask("The last page", DOCUMENTS, {**pages, "page": 3}),
        Ask("A page past the last", DOCUMENTS, {**pages, "page": 4}),
        Ask("A search of many pages", DOCUMENTS, {**pages, "query": "{paged}", "page": 1}),
        Ask("The test of the connection", DOCUMENTS, {"page": 1, "page_size": 1, "fields": "id"}),
        # Paperless-ngx 3 lists the IDs of every document in version 9 alone, in the field all.
        Ask("The test of the connection before Paperless named its version", DOCUMENTS, {"page": 1, "page_size": 1, "fields": "id"}, accept=OLDEST_ACCEPT, lines=("3",)),
        # As occ check reads the IDs of every document in version 10, which has no field all.
        Ask("The IDs of the documents", DOCUMENTS, {"ordering": "id", "page": 1, "page_size": 1000, "fields": "id"}),
        Ask("The newest documents", DOCUMENTS, {"ordering": "-added", "page": 1, "page_size": 25, "fields": recent_fields}),
        # As the dashboard asks for a page further, and for the newest documents of an owner.
        Ask("The newest documents, a page further", DOCUMENTS, {"ordering": "-added", "page": 2, "page_size": 1, "fields": recent_fields}),
        Ask("The newest documents of an owner", DOCUMENTS, {"ordering": "-added", "page": 1, "page_size": 25, "fields": recent_fields, "owner__id__in": UNKNOWN_ID}),
        # As the dashboard asks for the documents of a user's own search, the latest first, a
        # page further, and among the documents with a tag that Paperless Sync lets the user see.
        Ask("The documents of a search on the dashboard", DOCUMENTS, {"query": "{several}", "page": 1, "page_size": 25, **listed}),
        Ask("The documents of a search on the dashboard, a page further", DOCUMENTS, {"query": "{several}", "page": 2, "page_size": 1, **listed}),
        Ask("The documents of a search on the dashboard with a tag", DOCUMENTS, {"query": "{several}", "page": 1, "page_size": 25, "tags__id__in": f"{{tag}},{UNKNOWN_ID}", **listed}),
        # As a term such as [P412] asks for that document alone, and for one that is none.
        Ask("The document of a marker", DOCUMENTS, {"id__in": "{document}", **search}),
        Ask("The document of a marker within dates", DOCUMENTS, {"id__in": "{document}", **within, **search}),
        Ask("No document of a marker", DOCUMENTS, {"id__in": UNKNOWN_ID, **search}),
        # As findDocumentOwners() asks for the owners of every document for occ check.
        Ask("The owners of the documents", DOCUMENTS, {"ordering": "id", "page": 1, "page_size": 1000, "fields": owner_fields}),
        # As the test of the connection looks for names that the account may not see.
        Ask("The names of the newest documents", DOCUMENTS, {"ordering": "-added", "page": 1, "page_size": 25, "fields": fields["NAMES_CHECK_FIELDS"]}),
        # As the job of the notifications asks for the new documents, and for those of them
        # that a saved search finds, which the personal settings try before they save it.
        Ask("The newest documents by their IDs", DOCUMENTS, newest_ids),
        Ask("The new documents of the last days", DOCUMENTS, {**newest_ids, "added__date__gte": "2000-01-01"}),
        Ask("The new documents that a saved search finds", DOCUMENTS, {"query": "{several}", "id__in": f"{{document}},{UNKNOWN_ID}", "page": 1, "page_size": 2, "fields": fields["MATCH_FIELDS"]}),
        Ask("A saved search before it is stored", DOCUMENTS, {"query": "{several}", "page": 1, "page_size": 1, "fields": fields["MATCH_FIELDS"]}),
        Ask("The names of correspondents", "/api/correspondents/", {"id__in": f"{{correspondent}},{UNKNOWN_ID}", "page_size": 2}),
        Ask("The names of types", "/api/document_types/", {"id__in": f"{{document_type}},{UNKNOWN_ID}", "page_size": 2}),
        Ask("The names of tags", "/api/tags/", {"id__in": f"{{tag}},{UNKNOWN_ID}", "page_size": 2}),
        # As the tab in the sidebar of Files asks for the document of a file: what the search shows
        # of it, or everything, and then for the custom fields that it names, which Paperless
        # tells only an account that may view them.
        Ask("The document of the tab", DOCUMENTS, {"id__in": "{detailed}", "page": 1, "page_size": 1, "fields": fields["LISTED_FIELDS"]}),
        Ask("Everything about the document of the tab", DOCUMENTS, {"id__in": "{detailed}", "page": 1, "page_size": 1, "fields": fields["DETAILS_FIELDS"]}),
        # With its notes, once the administrators choose them, and with who wrote them, whom
        # Paperless-ngx 3.6 names only to an account that may view users.
        Ask("The document of the tab with its notes", DOCUMENTS, {"id__in": "{detailed}", "page": 1, "page_size": 1, "fields": f"{fields['LISTED_FIELDS']},notes"}, token="superuser"),
        # As a link by the archive serial number asks for its document, and for one that is none.
        Ask("The document of an archive serial number", DOCUMENTS, {"archive_serial_number": "{number}", "page": 1, "page_size": 1, "fields": fields["NUMBERED_FIELDS"]}),
        Ask("No document of an archive serial number", DOCUMENTS, {"archive_serial_number": UNKNOWN_NUMBER, "page": 1, "page_size": 1, "fields": fields["NUMBERED_FIELDS"]}),
        # And for the documents that a custom field of it links, by whom and what they are.
        Ask("The documents that a custom field links", DOCUMENTS, {"id__in": f"{{detailed}},{{document}},{UNKNOWN_ID}", "page": 1, "page_size": 3, "fields": fields["LINKED_FIELDS"]}),
        Ask("The custom fields", "/api/custom_fields/", {"id__in": f"{{custom_field}},{UNKNOWN_ID}", "page_size": 2}, token="superuser"),
        Ask("The custom fields that an account may not view", "/api/custom_fields/", {"id__in": "{custom_field}", "page_size": 1}),
        # As the tags of a user of Paperless Sync need them, and as the set-up of the search
        # account lets the account view each of them.
        Ask("Every correspondent", "/api/correspondents/", {"page": 1, "page_size": 1000}),
        Ask("Every type", "/api/document_types/", {"page": 1, "page_size": 1000}),
        Ask("Every tag", "/api/tags/", {"page": 1, "page_size": 1000}),
        Ask("The users", "/api/users/", {"page": 1, "page_size": 1000}, token="superuser"),
        # As the set-up of the search account looks for a user and a workflow of its names.
        Ask("The user of a name", "/api/users/", {"username__iexact": "{username}", "page": 1, "page_size": 100}, token="superuser"),
        Ask("No user of a name", "/api/users/", {"username__iexact": NOTHING, "page": 1, "page_size": 100}, token="superuser"),
        Ask("The workflows", "/api/workflows/", {"page": 1, "page_size": 100}, token="superuser"),
        Ask("What an account may do", "/api/ui_settings/"),
        Ask("What a superuser may do", "/api/ui_settings/", token="superuser"),
        # As the search asks for the document of like:412 before the ones similar to it, which
        # shows them only to a user who may see that document (#403).
        Ask("The document of a term like:", DOCUMENTS, {"id__in": "{document}", "page": 1, "page_size": 1, "fields": owner_fields}),
        Ask("A hidden document of a term like:", DOCUMENTS, {"id__in": "{hidden}", "page": 1, "page_size": 1, "fields": owner_fields}, token="stranger"),
        Ask("Documents similar to one", DOCUMENTS, {"more_like_id": "{document}", **search}),
        Ask("Documents similar to one within dates", DOCUMENTS, {"more_like_id": "{document}", **within, **search}),
        # As the dashboard lists them for a user's own search such as like:412.
        Ask("Documents similar to one on the dashboard", DOCUMENTS, {"more_like_id": "{document}", "page": 1, "page_size": 25, "fields": fields["LISTED_FIELDS"]}),
        Ask("Documents similar to an unknown one", DOCUMENTS, {"more_like_id": UNKNOWN_ID, **search}),
        Ask("Documents similar to a hidden one", DOCUMENTS, {"more_like_id": "{hidden}", **search}, token="stranger"),
        # Paperless-ngx 2 answers this with an empty list; the app asks for one or the other.
        Ask("Similar documents beside a term", DOCUMENTS, {"more_like_id": "{document}", "query": "{several}", **search}, lines=("3",)),
        Ask("A version of the API newer than Paperless knows", DOCUMENTS, {"page": 1, "page_size": 1, "fields": "id"}, accept=NEWER_ACCEPT),
        Ask("A version of the API that only Paperless-ngx 2 knows", DOCUMENTS, {"page": 1, "page_size": 1, "fields": "id"}, accept=OLDER_ACCEPT, lines=("3",)),
        Ask("A wrong token", DOCUMENTS, {"page": 1, "page_size": 1, "fields": "id"}, token="wrong"),
        Ask("No token", DOCUMENTS, {"page": 1, "page_size": 1, "fields": "id"}, token=""),
    ]


def send(ask, archive, accept):
    """The status, the headers and the body of the answer of a server to a request."""
    query = {name: str(value).format(**vars(archive)) for name, value in ask.query.items()}
    headers = {"Accept": ask.accept or accept}
    if ask.token:
        token = getattr(archive, ask.token, ask.token)
        headers["Authorization"] = f"Token {token}"
    url = f"{archive.origin}{ask.path}?{urlencode(query)}"
    try:
        with build_opener(ProxyHandler({})).open(Request(url, headers=headers), timeout=60) as response:
            return response.status, response.headers, response.read()
    except HTTPError as error:
        return error.code, error.headers, error.read()


def kind(value):
    """The type of a value in JSON, with the forms of a text that the app relies on."""
    if value is None:
        return NULL
    if isinstance(value, bool):
        return "a boolean"
    if isinstance(value, int):
        return "a whole number"
    if isinstance(value, float):
        return "a decimal number"
    if DATE.fullmatch(value):
        return "a date"
    if MOMENT.fullmatch(value):
        return "a moment"
    return "a text"


def describe(value):
    """The form of a value in JSON: for each path in it, such as .results[].id, the types
    of its values, with ABSENT where an element of a list lacks what others have."""
    if isinstance(value, dict):
        found = {"": {"an object"}}
        for key, item in value.items():
            found.update({f".{key}{path}": kinds for path, kinds in describe(item).items()})
        return found
    if isinstance(value, list):
        elements = [describe(item) for item in value]
        found = {"": {"a list"}}
        if not elements:
            found["[]"] = {EMPTY}
        for path in {path for element in elements for path in element}:
            found[f"[]{path}"] = set().union(*(element.get(path, {ABSENT}) for element in elements))
        return found
    return {"": {kind(value)}}


def excerpts_in(value, key=""):
    """Each excerpt in a value in JSON that isn't empty, by the path of its field."""
    if isinstance(value, dict):
        for name, item in value.items():
            yield from excerpts_in(item, f"{key}.{name}" if key else name)
    elif isinstance(value, list):
        for item in value:
            yield from excerpts_in(item, f"{key}[]")
    elif isinstance(value, str) and key.rsplit(".", 1)[-1] in EXCERPTS:
        yield key, value


def link(value, archive):
    """A link to another page, as it would read on either server: without the address of
    the server, and without its terms."""
    if not isinstance(value, str) or not value.startswith(archive.origin):
        return json.dumps(value)
    terms = "|".join(re.escape(quote_plus(term)) for term in (archive.several, archive.paged))
    return re.sub(rf"(?<==)({terms})(?=&|$)", "{term}", value.removeprefix(archive.origin))


def normalise(ask, archive, status, headers, body):
    """All that the two answers have to have in common, by the name of each point."""
    version = headers.get("X-Version")
    matched = VERSION.fullmatch(version or "")
    points = {
        "status": {str(status)},
        "media type": {(headers.get("Content-Type") or ABSENT).split(";")[0].strip()},
        "header X-Version": {ABSENT if version is None else matched.group(1) if matched else version},
        "header X-Api-Version": {headers.get("X-Api-Version") or ABSENT},
    }
    try:
        data = json.loads(body)
    except ValueError:
        data = None
    if not isinstance(data, dict):
        points["body"] = {body.decode("utf-8", "replace")}
        return points
    points.update({path.removeprefix("."): kinds for path, kinds in describe(data).items() if path})
    for name in ("next", "previous"):
        if name in data:
            points[name] = {link(data[name], archive)}
    for path, excerpt in excerpts_in(data):
        marks = {f"{path}, its markup": MARKUP.findall(excerpt)}
        if ask.entities:
            marks[f"{path}, its entities"] = ENTITY.findall(excerpt)
        for point, found in marks.items():
            if found:
                points.setdefault(point, set()).update(found)
    return points


def said(kinds):
    """The values of a point as a text for the table of differences."""
    return " or ".join(sorted(kinds))


def agree(ours, theirs, nullable):
    """Whether the values of a point are the same; for a field that may be empty, null
    stands for a value that this document lacks, not for another type."""
    if not nullable:
        return ours == theirs
    ours, theirs = ours - {NULL}, theirs - {NULL}
    return ours == theirs or (not ours and ABSENT not in theirs) or (not theirs and ABSENT not in ours)


def differences(ask, paperless, mock):
    """The points that two normalised answers differ in, as Difference."""
    found = []
    # What a list without elements in one answer would hold can't be compared.
    unknown = [path for points in (paperless, mock) for path, kinds in points.items() if kinds == {EMPTY}]
    for point in sorted(set(paperless) | set(mock)):
        if point.startswith(UNCOMPARED) or any(point == path or point.startswith((f"{path}.", f"{path}[")) for path in unknown):
            continue
        ours, theirs = paperless.get(point, {ABSENT}) - {EMPTY}, mock.get(point, {ABSENT}) - {EMPTY}
        if not agree(ours, theirs, point.rsplit(".", 1)[-1] in NULLABLE):
            found.append(Difference(ask.name, point, said(ours), said(theirs)))
    return found


def compare(line, paperless, mock, accept, fields):
    """Sends each request of the app to both servers, with the fields of the documents by
    the names of FIELDS, and compares the answers."""
    comparison = Comparison()
    known = KNOWN.get(line, {})
    for ask in requests_of_the_app(fields):
        if line not in ask.lines:
            continue
        comparison.asked += 1
        answers = [normalise(ask, archive, *send(ask, archive, accept)) for archive in (paperless, mock)]
        for difference in differences(ask, *answers):
            if difference.point in known:
                comparison.known[difference.point] = known[difference.point]
            else:
                comparison.differences.append(difference)
    for point, reason in known.items():
        if point not in comparison.known:
            comparison.differences.append(Difference("Every request", point, "the same as the mock", f"listed in KNOWN of parity.py as different: {reason}"))
    return comparison


def uncompared(journal):
    """The requests in the journal of the mock whose answers this module compares with none
    of Paperless, each path with the names of its parameters once, and the first request of
    it: those with a parameter that no request to the same path above sends together with
    the others. Only what the app reads counts: what the set-up of the search account
    changes, the contract tests do through the app in a real Paperless."""
    compared = [(ask.path, set(ask.query)) for ask in requests_of_the_app(dict.fromkeys(FIELDS, ""))]
    found = {}
    for line in journal:
        method, _, target = line.strip().partition(" ")
        url = urlparse(target.split(" ", 1)[0])
        names = frozenset(parse_qs(url.query, keep_blank_values=True))
        if method == "GET" and url.path not in OWN_PATHS and not any(url.path == path and names <= sent for path, sent in compared):
            found.setdefault((url.path, names), line.strip())
    return list(found.values())


def main(arguments):
    if arguments != ["journal"]:
        print("Usage: parity.py journal, with the journal of the mock on standard input", file=sys.stderr)
        return 2
    journal = [line for line in sys.stdin if line.strip()]
    if not journal:
        print("The journal of the mock is empty, although the app asked it: does mock_server.py still write it?", file=sys.stderr)
        return 1
    missing = uncompared(journal)
    if missing:
        print(f"{len(missing)} kind(s) of requests of the app got an answer of the mock that parity.py compares with none of Paperless; add them to requests_of_the_app():", file=sys.stderr)
        for request in missing:
            print(f"- {request}", file=sys.stderr)
        return 1
    print(f"Each of the {len(journal)} requests to the mock is of a kind that the contract tests compare with a real Paperless.")
    return 0


if __name__ == "__main__":
    sys.exit(main(sys.argv[1:]))
