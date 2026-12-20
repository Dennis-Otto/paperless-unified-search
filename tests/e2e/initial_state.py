#!/usr/bin/env python3

# SPDX-FileCopyrightText: 2026 Dennis Otto
# SPDX-License-Identifier: AGPL-3.0-or-later

"""Prints an initial state of a page of Nextcloud as JSON, as the scripts of the page read it.

    python3 tests/e2e/initial_state.py APP KEY < page.html

run.sh runs it in the container of the mock, which has the folder of the tests as /mock.

Nextcloud 36 and newer render the initial states of every app as one JSON document, in
<script type="application/json" id="initial-state">, grouped by app and key; Nextcloud 35 and
older render each as JSON in Base64, in a hidden input with the id initial-state-APP-KEY. The
script reads either and exits with 1, without output, when the page has no such state.
"""

from __future__ import annotations

import base64
import binascii
import html
import json
import re
import sys

DOCUMENT = re.compile(
    r'<script type="application/json" id="initial-state">(?P<json>.*?)</script>',
    re.DOTALL,
)
# What initial_state() answers for a page without the state, as a state can be null.
MISSING = object()


def initial_state(page: str, app: str, key: str) -> object:
    """The initial state KEY of APP on the page, or MISSING when the page has none."""
    document = DOCUMENT.search(page)
    if document is not None:
        try:
            states = json.loads(document["json"])
        except json.JSONDecodeError:
            return MISSING
        if not isinstance(states, dict):
            return MISSING
        values = states.get(app)
        if not isinstance(values, dict) or key not in values:
            return MISSING
        return values[key]
    # The value of a hidden input is Base64, which html escapes nothing of; the id only needs
    # the characters of a pattern escaped.
    element_id = re.escape(f"initial-state-{app}-{key}")
    hidden = re.search(rf'id="{element_id}" value="(?P<value>[^"]*)"', page)
    if hidden is None:
        return MISSING
    try:
        return json.loads(
            base64.b64decode(html.unescape(hidden["value"]), validate=True)
        )
    except (binascii.Error, ValueError):
        return MISSING


def main(arguments: list[str]) -> int:
    if len(arguments) != 2:
        print("Usage: initial_state.py APP KEY < page.html", file=sys.stderr)
        return 2
    value = initial_state(sys.stdin.read(), arguments[0], arguments[1])
    if value is MISSING:
        return 1
    # Compact, as Nextcloud encodes it.
    print(json.dumps(value, ensure_ascii=False, separators=(",", ":")))
    return 0


if __name__ == "__main__":
    sys.exit(main(sys.argv[1:]))
