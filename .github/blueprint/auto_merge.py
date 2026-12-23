"""The auto-merge of the pull requests that the bots of the blueprint keep open: a bot
turns it on once, and a person who turns it off has the last word.

The screenshot bot, the picture bot, the diagram bot, the sync bot of the issue
assistant, the fix bot of main and the upstream bot each keep one pull request, which
merges itself. Each of them asked for auto-merge again in every run, so a person who had
turned it off, to let another pull request merge first, found it on again after the next
update: 15 times on 22 and 23 December 2026. GitHub keeps who switched it in the
events of the pull request, and turn_on asks them: a bot turns auto-merge on for a pull
request where nobody has switched it yet, which is a new one or one that a failed run
left behind, or where GitHub turned it off itself. One that a person turned off stays
off until a person turns it on again; one that the branch bot turned off waits for its
turn, and the branch bot turns it on (decision 1476).
"""

from __future__ import annotations

import json
from dataclasses import dataclass

from blueprint.coach import code
from blueprint.github import Api, Json
from blueprint.update import gh, turn_on_auto_merge

# Why GitHub turned auto-merge off itself, as the events name it, such as for a merge
# that a rule of the branch refused. With any other reason, such as manually_disabled or
# converted_to_draft, the actor of the event did it.
BY_GITHUB = frozenset(
    {
        "closed",
        "head_mismatch",
        "not_mergeable",
        "push_from_non_writer",
        "repository_rule_violation",
        "stack_auto_merge_disabled",
        "superseded",
    }
)
# Whether auto-merge is on, and the last event that switched it on or off.
SWITCHES_QUERY = (
    "query {{ repository(owner: {owner}, name: {name}) {{ pullRequest(number: {number})"
    " {{ autoMergeRequest {{ enabledAt }} timelineItems(last: 1, itemTypes: ["
    "AUTO_MERGE_DISABLED_EVENT, AUTO_MERGE_ENABLED_EVENT, AUTO_REBASE_ENABLED_EVENT,"
    " AUTO_SQUASH_ENABLED_EVENT]) {{ nodes {{ __typename ... on AutoMergeDisabledEvent"
    " {{ reasonCode actor {{ __typename login }} }} }} }} }} }} }}"
)


@dataclass(frozen=True)
class Switch:
    """Whether the auto-merge of a pull request is on, and who turned it off last."""

    on: bool
    # The account, as GitHub names the author of a commit, such as name[bot]; empty
    # where nobody turned it off, or GitHub did.
    off_by: str = ""


def switch_of(api: Api, repo: str, number: int) -> Switch:
    owner, _, name = repo.partition("/")
    data = api.graphql(
        SWITCHES_QUERY.format(
            owner=json.dumps(owner), name=json.dumps(name), number=number
        )
    )
    pull = ((data or {}).get("repository") or {}).get("pullRequest") or {}
    if pull.get("autoMergeRequest"):
        return Switch(on=True)
    nodes = (pull.get("timelineItems") or {}).get("nodes") or []
    last: Json = nodes[-1] if nodes else {}
    if (
        last.get("__typename") != "AutoMergeDisabledEvent"
        or last.get("reasonCode") in BY_GITHUB
    ):
        return Switch(on=False)
    actor = last.get("actor") or {}
    # GitHub names no actor whose account is gone: a person's, all the same.
    login = str(actor.get("login") or "ghost")
    return Switch(
        on=False, off_by=f"{login}[bot]" if actor.get("__typename") == "Bot" else login
    )


def turn_off(api: Api, repo: str, number: int) -> None:
    """Turn the auto-merge of a pull request off."""
    gh(api, "pr", "merge", str(number), "--repo", repo, "--disable-auto")


def turn_on(api: Api, repo: str, number: int, account: str) -> str:
    """Turn the auto-merge of a pull request of the bots on, unless a person turned it
    off or the branch bot holds it back; account is that of the release app, such as
    name[bot]. The answer says how the pull request merges, to go on after "and"."""
    switch = switch_of(api, repo, number)
    if switch.off_by == account:
        return (
            "gives way to another pull request: the branch bot turns its auto-merge on "
            "when its turn comes"
        )
    if switch.off_by:
        return (
            f"waits for a person: {code(switch.off_by)} turned its auto-merge off, so "
            "the bot leaves it off"
        )
    if not switch.on:
        turn_on_auto_merge(api, repo, number)
    return "merges itself once every check passes"
