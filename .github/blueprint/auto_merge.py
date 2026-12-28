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
off until a person turns it on again, whatever a bot switched since; one that the branch
bot turned off waits for its turn, and the branch bot turns it on (decision 1476).

Renovate knows nothing of that: it turns auto-merge on again with each new commit of its
branch, and merges a green pull request itself, also with auto-merge off. The branch bot
asks for the same events, turns it off again and gives the pull request STOP_UPDATING,
the label at which Renovate leaves it alone (decision 1518).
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
# The bots besides the release app that switch an auto-merge for nobody. Any other app
# acts for a person, such as a pager with a button for it.
BOTS = frozenset({"dependabot[bot]", "github-actions[bot]", "renovate[bot]"})
# The label at which Renovate leaves a pull request of its own alone: it neither updates
# nor merges it, nor turns its auto-merge on. It is the default of its stopUpdatingLabel.
STOP_UPDATING = "stop-updating"
# Whether auto-merge is on, and the last events that switched it on or off or that gave
# the pull request a label.
SWITCHES_QUERY = (
    "query {{ repository(owner: {owner}, name: {name}) {{ pullRequest(number: {number})"
    " {{ autoMergeRequest {{ enabledAt }} timelineItems(last: 100, itemTypes: ["
    "AUTO_MERGE_DISABLED_EVENT, AUTO_MERGE_ENABLED_EVENT, AUTO_REBASE_ENABLED_EVENT,"
    " AUTO_SQUASH_ENABLED_EVENT, LABELED_EVENT]) {{ nodes {{ __typename"
    " ... on AutoMergeDisabledEvent {{ reasonCode actor {{ __typename login }} }}"
    " ... on AutoMergeEnabledEvent {{ actor {{ __typename login }} }}"
    " ... on AutoRebaseEnabledEvent {{ actor {{ __typename login }} }}"
    " ... on AutoSquashEnabledEvent {{ actor {{ __typename login }} }}"
    " ... on LabeledEvent {{ actor {{ __typename login }} label {{ name }} }}"
    " }} }} }} }} }}"
)
OFF = "AutoMergeDisabledEvent"
LABELED = "LabeledEvent"


@dataclass(frozen=True)
class Switch:
    """Whether the auto-merge of a pull request is on, and who decided it. An account is
    the one that GitHub names as the author of a commit, such as name[bot]."""

    on: bool
    # Who turned it off last; empty where it is on, nobody turned it off, or GitHub did.
    off_by: str = ""
    # The person who turned it off, whatever a bot did since; empty once a person turned
    # it on again.
    held_by: str = ""
    # Whether a person switched it last, by turning it on.
    on_by_a_person: bool = False
    # Who gave the pull request the label STOP_UPDATING last, if anyone did.
    stopped_by: str = ""


def actor_of(event: Json) -> str:
    """The account behind an event. GitHub names no actor whose account is gone: a
    person's, all the same."""
    actor = event.get("actor") or {}
    login = str(actor.get("login") or "ghost")
    return f"{login}[bot]" if actor.get("__typename") == "Bot" else login


def switch_of(api: Api, repo: str, number: int, account: str) -> Switch:
    """What the events of a pull request say; account is that of the release app."""
    owner, _, name = repo.partition("/")
    data = api.graphql(
        SWITCHES_QUERY.format(
            owner=json.dumps(owner), name=json.dumps(name), number=number
        )
    )
    pull = ((data or {}).get("repository") or {}).get("pullRequest") or {}
    events = (pull.get("timelineItems") or {}).get("nodes") or []
    switches = [event for event in events if event.get("__typename") != LABELED]
    # What GitHub turned off itself is nobody's decision.
    decided = [each for each in switches if each.get("reasonCode") not in BY_GITHUB]
    people = [each for each in decided if actor_of(each) not in {account, *BOTS}]
    stops = [
        event
        for event in events
        if event.get("__typename") == LABELED
        and (event.get("label") or {}).get("name") == STOP_UPDATING
    ]
    on = bool(pull.get("autoMergeRequest"))
    last: Json = switches[-1] if switches else {}
    return Switch(
        on=on,
        off_by="" if on or last not in decided else off_by(last),
        held_by=off_by(people[-1]) if people else "",
        on_by_a_person=on and last in people and not off_by(last),
        stopped_by=actor_of(stops[-1]) if stops else "",
    )


def off_by(event: Json) -> str:
    """Who turned auto-merge off with an event, or nothing for one that turned it on."""
    return actor_of(event) if event.get("__typename") == OFF else ""


def turn_off(api: Api, repo: str, number: int) -> None:
    """Turn the auto-merge of a pull request off."""
    gh(api, "pr", "merge", str(number), "--repo", repo, "--disable-auto")


def turn_on(api: Api, repo: str, number: int, account: str) -> str:
    """Turn the auto-merge of a pull request of the bots on, unless a person turned it
    off or the branch bot holds it back; account is that of the release app, such as
    name[bot]. The answer says how the pull request merges, to go on after "and"."""
    switch = switch_of(api, repo, number, account)
    off = switch.held_by or switch.off_by
    if off == account:
        return (
            "gives way to another pull request: the branch bot turns its auto-merge on "
            "when its turn comes"
        )
    if off:
        return (
            f"waits for a person: {code(off)} turned its auto-merge off, so the bot "
            "leaves it off"
        )
    if not switch.on:
        turn_on_auto_merge(api, repo, number)
    return "merges itself once every check passes"
