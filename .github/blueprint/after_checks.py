"""What the bots after the checks still have to do for the head of a pull request, as one
look finds it before any of them takes a runner.

Every check of a pull request that ends starts the PR coach, which reads the checks of
the commit anyway. The fix bot and the dismissal of the accepted alerts started with it,
each on a runner of its own, only to find that no check kept a fix and that no alert is
open, as in nine of ten rounds. The coach now looks for both, and their jobs start only
when there is something for them (decision 1466).

An answer that it can't give is left out, not guessed: the job then starts and looks
itself, as before.
"""

from __future__ import annotations

from collections.abc import Mapping
from pathlib import Path

from blueprint.fixes import NoList, artifacts_of, failed, runs_of, watched
from blueprint.github import Api, GitHubError

# The event of the runs that keep fixes for a pull request. The check of the title, on
# pull_request_target, keeps none.
EVENT = "pull_request"


def keeps_fixes(api: Api, repo: str, sha: str, ended: int | None, root: Path) -> bool:
    """Whether a check of the commit that failed kept a fix: any of them, not only the
    one whose end started this look, as a later end takes the place of a look that still
    waits. ended is that run when it failed, which counts whatever the list says, as
    GitHub's list may be some seconds behind the end."""
    runs = runs_of(api, repo, sha, EVENT, "", watched(root).listed)
    ids = failed(runs) if ended is None else [ended, *failed(runs)]
    return any(artifacts_of(api, repo, run_id) for run_id in dict.fromkeys(ids))


def alerts_open(api: Api, repo: str, number: int) -> bool | None:
    """Whether code scanning has an open alert in the pull request, or None where GitHub
    has no code scanning to ask, as in a private repository without it."""
    alerts = api.get(
        f"repos/{repo}/code-scanning/alerts?state=open&pr={number}&per_page=1"
    )
    return bool(alerts) if isinstance(alerts, list) else None


def look(
    api: Api, repo: str, sha: str, number: int | None, ended: int | None, root: Path
) -> tuple[Mapping[str, bool], list[str]]:
    """What there is to do for the head of a pull request, by the name of the output of
    the job, and what the look couldn't tell. Only a pull request from a branch of the
    repository names its number, and only its alerts are ever dismissed."""
    found: dict[str, bool] = {}
    unknown: list[str] = []
    try:
        found["fixes"] = keeps_fixes(api, repo, sha, ended, root)
    except (GitHubError, NoList) as error:
        unknown.append(f"whether a check kept a fix ({error})")
    if number is not None:
        try:
            alerts = alerts_open(api, repo, number)
        except GitHubError as error:
            unknown.append(f"whether an alert is open ({error})")
        else:
            if alerts is not None:
                found["alerts"] = alerts
    return found, unknown


def outputs(found: Mapping[str, bool]) -> str:
    """The answers as lines of $GITHUB_OUTPUT."""
    return "".join(f"{name}={str(answer).lower()}\n" for name, answer in found.items())


def summary(unknown: list[str]) -> str:
    """What the look couldn't tell, for the summary of the job: nothing, mostly."""
    if not unknown:
        return ""
    return (
        f"The look for work of the other bots couldn't tell {' and '.join(unknown)}, so "
        "their jobs start and look themselves.\n"
    )
