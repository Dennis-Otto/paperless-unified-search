"""The advisories that don't affect a release, as an OpenVEX document."""

from __future__ import annotations

import datetime
import json
import tomllib
from typing import Any
from urllib.parse import quote

OPENVEX = "https://openvex.dev/ns/v0.2.0"


def openvex(
    repo: str, tag: str, timestamp: str, accepted: str, version: str | None = None
) -> str | None:
    """An OpenVEX document of the release: every advisory that osv-scanner.toml
    accepts, each with its reason, is not one that affects the release. None when it
    accepts none. An acceptance that has ended says nothing of the release: OSV-Scanner
    reports its advisory again, until a person looks at it.

    The release is the product by its tag on GitHub, and by the name that a scanner
    gives the root of its SBOM, which build-release.yml names after the repository
    and the version of the release: Grype applies a statement to the matches of
    "grype sbom:<name>.spdx.json --vex <name>.openvex.json" only for the product
    pkg:generic/<name in lowercase>@<version>. The version is the tag without its v,
    unless the build gives it."""
    entries = [
        entry
        for entry in tomllib.loads(accepted).get("IgnoredVulns", [])
        if not ended(entry, timestamp)
    ]
    if not entries:
        return None
    name = repo.rsplit("/", 1)[-1]
    release = version if version is not None else tag.removeprefix("v")
    product = {
        "@id": f"pkg:github/{repo}@{tag}",
        "identifiers": {
            "purl": f"pkg:generic/{name.lower()}@{quote(release, safe='')}"
        },
    }
    document = {
        "@context": OPENVEX,
        "@id": f"https://github.com/{repo}/releases/download/{tag}/{name}.openvex.json",
        "author": f"The release bot of {repo}",
        "timestamp": timestamp,
        "version": 1,
        "statements": [
            {
                "vulnerability": {"name": entry["id"]},
                "products": [product],
                "status": "not_affected",
                "impact_statement": entry.get("reason", "").strip()
                or "The project accepts this advisory; see its osv-scanner.toml.",
            }
            for entry in entries
        ],
    }
    return json.dumps(document, indent=2, ensure_ascii=False) + "\n"


def ended(entry: dict[str, Any], timestamp: str) -> bool:
    """Whether the acceptance of an advisory had ended at the time timestamp, such as
    2026-10-08T03:00:00Z: from the day of its ignoreUntil on, as in ending.py. One
    without a date never ends."""
    until = entry.get("ignoreUntil")
    if isinstance(until, datetime.datetime):
        until = until.date()
    day = datetime.datetime.fromisoformat(timestamp).date()
    return isinstance(until, datetime.date) and until <= day
