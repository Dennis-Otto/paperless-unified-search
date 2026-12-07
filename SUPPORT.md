# Support

| You want to | Use |
| --- | --- |
| Report a reproducible bug | a [bug report](https://github.com/Dennis-Otto/paperless-unified-search/issues/new?template=bug_report.yml) |
| Suggest a feature | a [feature request](https://github.com/Dennis-Otto/paperless-unified-search/issues/new?template=feature_request.yml) |
| Ask a question or share an idea | the [discussions](https://github.com/Dennis-Otto/paperless-unified-search/discussions) |
| Hear of every new release | the [announcements](https://github.com/Dennis-Otto/paperless-unified-search/discussions/categories/announcements), or *Watch* → *Custom* → *Releases* |
| Report a vulnerability | privately, as described in [SECURITY.md](SECURITY.md) |

Please read the [README](README.md) first. For bugs, include the app version, the Nextcloud version, relevant sanitized logs, the expected behavior and the steps to reproduce.

English and German are both welcome. This community project has no guaranteed response times and offers no private operational support.

Never post tokens, keys, passwords or other personal data.

<!-- The text of this project about its support starts below this line, and every update of the blueprint keeps it. -->
<!-- The text of this project about its support ends above this line. -->

## What happens with your issue

Within a few minutes, the issue assistant labels a new issue and posts a first analysis: a summary, the likely cause or the documentation that helps, related issues and, if needed, questions. The assistant currently uses Claude, an AI by Anthropic; it reads the text of the issue and the public repository and can be wrong. The maintainer reads every issue and decides. So that a flood of issues can't run up the cost of the AI, it analyzes only so many issues and answers of people who don't maintain the project a day; past that, an issue waits for the maintainer without an analysis. The assistant is [its own open-source project](https://github.com/Dennis-Otto/issue-assistant).

<!-- The text of this project about its issues starts below this line, and every update of the blueprint keeps it. -->
<!-- The text of this project about its issues ends above this line. -->

- **Questions** mark the issue as waiting for you. Answer in a comment or by editing the issue. Without an answer, a reminder follows after 15 days and the issue closes after 30 days; answering reopens it.
- **A likely duplicate** of an open issue that the maintainer opened or has already triaged gets a notice and closes 3 days later, so the conversation stays in one place; any other likely duplicate is left to the maintainer. If it's something different, write a comment or react to the notice with 👎, and it stays open.
- **A fix** on `main` marks the issue `fixed-in-next-release`. It stays open until a release ships the fix to the Nextcloud App Store, and then closes with a link to the release. A fix that makes no release, a pull request of the type `docs`, `chore`, `build`, `test`, `ci`, `refactor` or `style`, closes it at once, unless the repository is a template whose changes reach others only with a release. If the problem persists after the update, write a comment within 30 days and the issue reopens.
