# Contributing

Contributions are welcome through issues and pull requests.
Small tasks for new or casual contributors carry the label `good first issue`, which [the page Contribute](https://github.com/Dennis-Otto/paperless-unified-search/contribute) lists, and those that need a hand the label `help wanted`.
Participation follows [CODE_OF_CONDUCT.md](CODE_OF_CONDUCT.md), and project decision-making is described in [GOVERNANCE.md](GOVERNANCE.md).
Use [SUPPORT.md](SUPPORT.md) to choose the correct public support channel and [SECURITY.md](SECURITY.md) for private vulnerability reports.

All changes reach the protected `main` branch through pull requests that pass every required check.
Coding agents find these rules in short in [AGENTS.md](AGENTS.md), with the files that belong to the blueprint and are changed there. A pull request that changes one of those, as `.github/blueprint/owned.txt` lists them, gets a notice that says where the change belongs instead. When a release of the blueprint removes one of them, the step *Files of the project* of `scripts/check.sh` names each line of this project that still names it: `python3 .github/blueprint.py migrate --fix` points a page of Markdown at the file that took its place, and a line that keeps the old name on purpose says `blueprint: keep` in a comment.

## Requirements for changes

- Changes need tests, and the checks of `scripts/check.sh` pass.
- Every commit carries a [Developer Certificate of Origin](https://developercertificate.org/) sign-off, `Signed-off-by: Your Name <you@example.com>`, which `git commit -s` adds. A bot's own commits in its own pull request, such as an update of a dependency, of the blueprint or a release, need none, since a bot can't sign the certificate; the check *DCO* lets only those through, and reads no merge commit, which only brings the base branch in.
- Every commit also has a signature that GitHub verifies, as the rules of `main` require; without one, GitHub blocks the merge, and the check *signed commits* and the PR coach name the commit and how to sign it again. `git commit -S` signs, while `git commit -s` only adds the sign-off, so a commit needs both. To sign every commit with an SSH key, run `git config gpg.format ssh`, `git config user.signingkey ~/.ssh/id_ed25519.pub` and `git config commit.gpgsign true`. The same key goes on your account on GitHub as a *signing key*, and the email of the commit must be verified on your account, as [GitHub's guide](https://docs.github.com/en/authentication/managing-commit-signature-verification) explains.
- Keep *Allow edits by maintainers* on for a pull request from a fork. Without it the branch bot can't bring the pull request up to date, and a person has to.
- Name the issue that a pull request fixes with `Fixes #123` in its description. The issue stays open until a release ships the fix and then closes with a link to the release; a fix whose type makes no release, such as `docs`, `ci` or `chore`, closes it at once with a line that says so.

<!-- The text of this project about its requirements for changes starts below this line, and every update of the blueprint keeps it. -->

- Do not include real credentials, production endpoints, private documents, personal metadata, or screenshots containing personal data. Use reserved example domains and clearly synthetic values in tests and documentation.

<!-- The text of this project about its requirements for changes ends above this line. -->

## Tests

New functionality comes with tests in the automated test suite, in the same pull request, and so does every change of behavior. A bug fix comes with a test that fails without the fix, so that the bug can't return unnoticed. `scripts/check.sh` fails when a line of `lib/` runs in no test. The tests run in a new random order each time, each after the tests that it depends on, so each test stands on its own, without the state of another one. PHPUnit names the order as it starts, such as `Random Seed: 1734`, and `vendor/bin/phpunit --random-order-seed 1734` runs the same order again, to find the test that leaves behind what another one trips over. A test that prints, or that uses what PHPUnit deprecates, fails as well.

A test that makes a Git repository of its own first clears the variables that point Git at another, such as `GIT_DIR`, which Git sets for its hooks in a worktree and an agent sets for a worktree in a container, with `unset $(git rev-parse --local-env-vars)` in a shell script; otherwise its `git init` and its commits land in the repository that runs the tests. A pull request without the tests it needs is not merged.

## Coding standards

- **PHP** follows the [Nextcloud coding standard](https://github.com/nextcloud/coding-standard), which builds on PSR-1 and PSR-2 and indents with tabs, as php-cs-fixer checks it in every file that Git doesn't ignore, and passes Psalm at its strictest level, 1. It runs on the oldest PHP that `appinfo/info.xml` names, while the tools run on the PHP of `config.platform.php` in `composer.json`, which may be newer: Psalm checks the code for the lowest PHP that `composer.json` requires, and the step *Oldest PHP* of `scripts/check.sh` parses `appinfo/`, `lib/` and `templates/` with the PHP of `min-version` in `appinfo/info.xml` and checks that the packages that the app ships install on it, where it is installed by its version, such as `php8.2`, as in the CI.
- **Shell scripts** pass [ShellCheck](https://www.shellcheck.net/), which the CI never skips, **workflows** pass actionlint and zizmor's audit of their security, and **Markdown** follows the rules of markdownlint in `.markdownlint.jsonc`, which the step *Markdown* of `scripts/check.sh` lints with the version of the check *lint*, with Node 22 or newer or with Docker; `bash scripts/markdownlint.sh --fix` fixes what it can.
- **A new action or reusable workflow** needs its pattern `owner/repo@*` in `[actions.selected]` of `.github/repository.project.toml`, also for what it runs in turn: GitHub starts only the listed ones. The step *Check that the allowed actions let every action start* of the check *lint* fails while the list lacks one, and `python3 .github/blueprint.py settings actions` runs it on your machine, with the GitHub CLI. Its jobs start once a maintainer has run `python3 .github/blueprint.py settings apply`. A step with `uses: docker://…` is an action as well, which GitHub refuses whatever the list names, and `settings check` names it too: run the image in a `run:` step instead, pinned by its digest, as `docker run --rm --volume "$PWD:/github/workspace" --workdir /github/workspace <image>` with the step's `with: args` after it and its `entrypoint` as `--entrypoint`, which is what GitHub does for such a step.
- **Every text file** has LF line endings, no trailing whitespace, a line break at its end and no conflict markers that a merge left; `.editorconfig` sets up most editors for it.

`scripts/check.sh` and the Lint workflow check these standards on every pull request, which merges only when they pass. An exception to a rule is rare and is marked at its place in the code, with its reason in a comment.

## Workflow

1. Open an issue first for anything larger than a small fix, so we can agree on the approach.
2. Create a branch from `main`.
3. Describe what changes for users, in the words of a user, in a new file in `changelog.d/` named after your branch without its type, such as `changelog.d/dark-mode.md` for the branch `feat/dark-mode`, below the heading of its kind of change, such as `### Features` or `### Bug fixes`. The check of the title, *conventional title*, asks for it in every `feat`, `fix` or `perf` pull request, and checks it as the release takes it in. A file of its own conflicts with no other pull request; a line under `## Unreleased` in `CHANGELOG.md` works as well, but conflicts with each pull request that adds one at the same place.
4. A change that makes or changes a decision that shapes the project, such as a supported platform or the way of releasing, records it in [`docs/decisions/`](docs/decisions/README.md), named after the number of its pull request or of the issue that it fixes, as [the records of decisions](#records-of-decisions) describe.
5. Run `scripts/check.sh`, then push once. Every push starts every check again and cancels the runs that are still going, so push a second time before the first round of checks has answered only to fix a check that failed.
6. Open a pull request whose title is a [Conventional Commit](https://www.conventionalcommits.org/), such as `feat(settings): add a dark mode` or `fix: keep the token secret`. Mark a breaking change with `!`. Pull requests are squashed into one commit named after the title, and the title decides the next version: `fix` a patch, `feat` a minor, `!` a major version, or a minor one while the version is below 1.0.0.
7. Turn on auto-merge, with `gh pr merge --auto --squash` or its button on the pull request, and leave the update to the branch bot. `main` takes only a pull request that is up to date with it, and the branch bot, the workflow *Update branches*, brings the pull requests that wait for auto-merge up to date one after the other, in the order in which it was turned on, so that each runs its checks once, on the head that merges. A pull request that is only behind `main` waits for its turn, and one without auto-merge is not in the bot's line; on a pull request from a fork, a maintainer turns it on. Don't bring a branch that is only behind up to date yourself, neither with *Update branch* on GitHub nor with a merge of `main`.
8. Merge `main` into your branch yourself only in two cases, in the same push as your fix, with a signed merge commit, and never by a rebase through GitHub: when GitHub reports a conflict, which the bot marks with the label `merge-conflict` and which can also be why GitHub starts no run of the pull request at all, and when a required check fails and `main` holds its fix, since the bot's line leaves out a pull request with a failed required check until it is fixed.

### The changelog

A fragment holds the entries of one pull request, each below the heading of its kind of change:

```markdown
### Features

- **Dark mode:** the settings follow the theme of the system.
```

The headings are those of the blueprint, `Breaking changes`, `Features`, `Changes`, `Bug fixes` and `Performance`, those of [Keep a Changelog](https://keepachangelog.com/), `Added`, `Changed`, `Deprecated`, `Removed`, `Fixed` and `Security`, and every other one that `CHANGELOG.md` has already.

- **Moved by the release:** The release bot moves the entries of every fragment and of Unreleased into the section of the next release, each kind of change below one heading, and deletes the fragments in the same commit of the release pull request.
- **Checked and fixed:** `bash scripts/check.sh` checks every fragment as the release takes it in, those that wait on `main` for the next release too, with `python3 .github/blueprint.py fragments`. A heading that surely means a kind of change, such as `### Fixes` for `### Fixed` or `## Features` for `### Features`, `python3 .github/blueprint.py fragments --fix` renames, as the fix bot does on the branch of a pull request and suggests on one from a fork; a heading as close to one kind as to another, such as `### Change`, stays for you.
- **Only a new fragment:** The check of the title, *conventional title*, takes only a new fragment as the entry of a pull request: one that `main` has already is the entry of another pull request that waits for its release, so a pull request that changes it gets a warning, and one that needs an entry adds a fragment of its own under a new name.
- **On the website:** A page of the website that includes `CHANGELOG.md` with a line `--8<-- "CHANGELOG.md"` shows the entries of the fragments under Unreleased until the release takes them in, grouped as the release groups them.

### Records of decisions

A decision that shapes the project gets a record in [`docs/decisions/`](docs/decisions/README.md): copy [the template](docs/decisions/0000-template.md) to a file named after the number of your pull request, or of the issue that the pull request fixes, such as `0312-the-oldest-supported-release.md`, and cite it by that number, as *decision 0312*. GitHub counts issues and pull requests together, so no other pull request takes the number, and the name never changes; a pull request that fixes no issue is opened first, as a draft if needed.

- **The index:** leave `docs/decisions/README.md` alone. The release writes the row of each new record in the commit that writes `CHANGELOG.md`, and the status of each record into its row, so a pull request that amends a record changes only the record, and two pull requests that each add one merge without a conflict. The website lists every record at any time.
- **Checked:** `bash scripts/check.sh` fails when two records share a number, when a file of the folder is no record, or when the index lists a record twice, names a file that the folder doesn't have, names a record by another number or lists the records out of order. In the CI of a pull request, it also fails on a record that `main` doesn't have and that carries neither number, and the log names the number to take; where a record of `main` has the number of the pull request, as in a young repository, it is the next one above the records of `main`. Which record moves is yours to choose, so no command renames one. `Fixes owner/repo#123` and the link to an issue count too; an edit of the description counts from the next push.
- **Fixed:** `python3 .github/blueprint.py decisions --fix` fixes what only the index gets wrong, as the fix bot does on the branch of a pull request and suggests on one from a fork: the number of a row, the row of a renamed record, a row twice and the order of the rows.

### Translations

The texts of the app are in English in its code, and each language has two catalogs in `l10n/`: `<language>.json`, which PHP loads, and `<language>.js`, which the browser loads, with the same texts and the rule of its plurals, `pluralForm`.

- **Checked:** the step *Translations* of `bash scripts/check.sh` fails when a language lacks a text of its source or keeps one that the source no longer has, when a text has no words or other placeholders than the source, such as `{name}`, `%s` or `$NAME$`, when a file names a key twice, of which JSON keeps only the last, when a plural has another number of forms than its `pluralForm` names, or when `l10n/<language>.js` says something else than its `.json`.
- **Fixed:** `python3 .github/blueprint.py translations --fix` fixes what needs no words, as the fix bot does on the branch of a pull request and suggests on one from a fork: the order of the texts, the stale ones and each `l10n/<language>.js` from its `.json`.
- **Words of a person:** a text that a language lacks needs words in that language. Write them, or ask in the pull request for a maintainer or a native speaker to add them before the merge.

## Checks

```sh
composer install
bash scripts/check.sh
```

`composer install` stops while the PHP lacks an extension that `composer.json` or a package in `composer.lock` requires, those of the dev packages included, and `composer check-platform-reqs --lock` lists each of them and whether it is there. Linux and the dev container of `.devcontainer/`, below, have the extensions of Nextcloud. A PHP for Windows loads curl, fileinfo, mbstring and openssl only once its `php.ini` turns them on, with a line `extension=<name>` for each of them that the list names, or run the checks in the dev container.

To run them before every push on its own, turn on the hook of the repository once:

```sh
git config core.hooksPath .githooks
```

Git runs the hook only when its file is executable. Windows has no such mode and adds the file as a plain one, which `scripts/check.sh` reports; `git update-index --chmod=+x .githooks/pre-push` and a commit make it executable.

<!-- The text of this project about its checks starts below this line, and every update of the blueprint keeps it. -->

The end-to-end tests run the app in Docker against every supported Nextcloud version at the same time and a mock of Paperless-ngx; `bash tests/e2e/run.sh` runs them against one version:

```sh
bash tests/e2e/run-all.sh
```

A change of the app, `appinfo/` or `lib/`, or of the mock of Paperless, `tests/e2e/mock_server.py`, also runs the [contract tests against a real Paperless-ngx](tests/e2e/README.md#against-a-real-paperless-ngx) in the pull request, the required checks `paperless (2)` and `paperless (3)`. Run them yourself before you push, for both lines of Paperless-ngx:

```sh
PAPERLESS=3 bash tests/e2e/paperless-contract.sh
PAPERLESS=2 bash tests/e2e/paperless-contract.sh
```

<!-- The text of this project about its checks ends above this line. -->

The dev container in `.devcontainer/` has all of this set up, ShellCheck for the step *Shell scripts* as well, for VS Code, for GitHub Codespaces and for the CLI of dev containers: open the repository in it, and `bash scripts/check.sh` runs; the CLI runs it with `npx --yes @devcontainers/cli up --workspace-folder .` and then `npx --yes @devcontainers/cli exec --workspace-folder . bash scripts/check.sh`.

On Windows, run the checks in Git Bash, which comes with Git, not with the `bash` of PowerShell, which is that of WSL. A PHP older than the one of `config.platform.php` in `composer.json`, such as the 8.3.6 of Ubuntu 24.04, runs everything but Psalm, whose steps it leaves to the CI.

## A new dependency

[SECURITY.md](SECURITY.md#dependencies) says when the project takes one: the pull request says why it is needed, and the check *dependency-review* refuses a known vulnerability and a license that `.github/dependency-review.yml` doesn't allow.

- **A package that the app needs:** `composer require vendor/package`, which writes `composer.json` and `composer.lock`. It ships with the app, so it has to run on the oldest PHP of `appinfo/info.xml`, which the step *Oldest PHP* checks.
- **A tool alone:** `composer require --dev vendor/package`.

Commit both files: the CI and every machine install exactly what the lock file holds.

Renovate keeps each of them current from then on.

## When a check fails

A check that fails explains itself.

- **In the check:** The PR coach writes what the check found, why that matters and how to fix it, with the commands to run, into the summary of the check and as its annotation; the pull request also shows each finding of a tool at the line that it names, as an annotation, and the comment lists them: those of the text files and of ShellCheck, and of PHP CS Fixer, Psalm and PHPUnit.
- **One comment:** After the checks, the coach keeps one comment on the pull request up to date with a section for each check that failed, also on a pull request from a fork, and a title that is no Conventional Commit gets one that passes. The comment follows every push and says so once every check passes.
- **What the merge makes:** On a pull request of a person, the same comment also says what the merge makes: the next version, from the title and a `BREAKING CHANGE:` or `Release-As:` line of the description; the entry that it adds to the changelog; the coverage of the tests against that of `main`, file by file; and, when it changes the website, a link to the website that the check *docs* built, with the address of each page that it changes. While the checks pass, it comments only when it has something of this to say.
- **On your machine:** `scripts/check.sh` explains the step that stopped it in the same words.

The explanations are in `.github/checks.toml`, which the blueprint keeps current, and in `.github/checks.project.toml` for the checks of this project alone, whose explanations win. A check that you add to the required checks of `.github/repository.project.toml`, or that `scripts/check-project.sh` runs, comes with its explanation in `.github/checks.project.toml`, in the same pull request: what it found, why that matters and how to fix it, with the commands and a link to read more. The step *Explanations of the checks* of `scripts/check.sh` fails for every required check and every step of `scripts/check.sh` without one, which `python3 .github/blueprint.py coach verify` lists. The comment follows the workflows of the checks that the blueprint sets up; for a workflow of this project alone, such as one of visual tests, name it in the answer `test_workflows` of `.copier-answers.yml`, which the next update of the blueprint brings into `.github/workflows/after-checks.yml`.

A workflow of this project that has something to say about a pull request, such as the size of a module or the result of visual tests, adds a part to the same comment instead of a comment of its own. It keeps the artifact `pr-report-<name>` for the head of the pull request, with the file `report.md`, and `[report.<name>]` in `.github/checks.project.toml` gives the part its title, the text of `about` and, in `replaces`, the marker of its old comment, which the coach then deletes. The coach shows the Markdown of `report.md` only as code, a table with code in each cell, and a part whose first line is `<!-- quiet -->` brings no comment while the checks pass.

A check whose job failed without a single step, with an empty log, never ran: GitHub couldn't start it, as in its outage of 9 November 2026, which is no problem of the change. No bot runs it again while GitHub fails, so that an outage doesn't multiply its runs and their mails: run it again under **Actions** once [githubstatus.com](https://www.githubstatus.com) shows GitHub working, or push again.

## Pull requests fix themselves

What a command can fix, a pull request fixes by itself.

- **In the checks:** When a check fails, its job runs the commands of `autofix` from `.github/checks.toml` and `.github/checks.project.toml` on the head of the pull request, such as the fix of the text files or of the format of the code, and keeps the files that they changed.
- **Committed or suggested:** After the checks, the fix bot commits them as one commit onto a branch of this repository, also one of Renovate, and the checks run again: pull the branch before you push again. On a pull request from a fork, it suggests the fixes at their lines, and **Commit suggestion** takes each.
- **`/fix`:** A maintainer, anyone with write access, comments `/fix` on a pull request, as the first line of a comment, for the bot to commit the fixes of its head onto its branch: also onto that of a fork whose author allows edits by maintainers, then only the files that the pull request changes and none that decides what a workflow runs; where GitHub refuses that commit, or the fork allows no edits, the fork gets the suggestions, and one comment says what the bot did.
- **Title and changelog:** A title that names its own type and differs only in its form the bot corrects on a branch of this repository, and it commits a draft of a missing entry of the changelog from the title, once for each pull request: read it, and say in its place what changes for users. A pull request with the label `no-bot-fixes` gets no commit of the bot unless someone asks for it with `/fix`.
- **On your machine:** `python3 .github/blueprint.py fix run` runs the same commands, `python3 .github/blueprint.py fix text` fixes the text files alone, and `python3 .github/blueprint.py fix version` writes the version of the release bot back into each file where a hand changed it.
- **The manifest:** A pull request that changes `.release-please-manifest.json` itself gets no version written: only the release bot changes the manifest, so the check fails until the manifest has the version of `main` again; `python3 .github/blueprint.py fix version --base origin/main` compares the same way on your machine, after `git fetch origin main`; on a fork, use the remote of the upstream repository, such as `upstream/main`.

Every explanation says in `autofix` how its check fixes itself: the commands, a list in which `{blueprint}` stands for `python3 .github/blueprint.py`, or a sentence with the reason why no command can; `python3 .github/blueprint.py coach verify` lists each explanation without one. An explanation whose commands fix files names in `writes` the globs of the paths that they write, such as `["**/*.ts"]`: the bot takes a fix of the artifact `fixes-<name>` only where the check `<name>` names its path. Without `writes`, the fixes of a check of this project still reach a pull request whose author reads the bot's commit, but not one of Renovate, one whose auto-merge is on, or that of `main`.

- **Checks of this project:** The fix bot takes the fixes of every workflow in the list of `after-checks.yml`: a check in a workflow of this project's own fixes itself once the answer `test_workflows` of `.copier-answers.yml` names its workflow, unless it is Docker E2E, and the end of its job has the steps *Fix what a command can fix* and *Keep the fixes for the fix bot* of `ci.yml`, with an artifact `fixes-<name>` of its own, which in a matrix job also holds `strategy.job-index`, since each leg needs its own, and `fetch-depth: 2` in its checkout.
- **Safe by design:** The bot runs nothing of a pull request with a token that can write, and commits only text files that the commit has already, outside `.git` and the workflows; the draft of an entry, which it names and writes itself, is the one exception.

## Website

MkDocs builds the website from `mkdocs.yml` and the pages in `docs/`.

- **Checked:** The check *docs* builds it strictly in every pull request, so that a broken link fails; after the build, lychee checks every link and anchor of the built pages, also those written in HTML, and the links of `llms.txt`, the map of the website for AI assistants, without asking a server, `python3 .github/blueprint.py site-check site` what the hooks of the website promise, such as a sitemap in every folder of pages, the 404 page in the default language and that map, that no page loads more than 1,200 KB at once on a phone, that every page shows each picture of its Markdown, the parts of the README included, and that the page of the automation shows each workflow in a fold and the search finds its text, and `scripts/check-site.sh`, where it exists, the website as this project alone does.
- **Published:** Every change of `main` publishes it on GitHub Pages, signs its provenance, which `SECURITY.md` shows how to verify, and asks the published website for its pages.

To see it while you write, at <http://127.0.0.1:8000>:

```sh
python3 -m venv .venv-docs
.venv-docs/bin/pip install --require-hashes -r .github/docs-requirements.txt
.venv-docs/bin/mkdocs serve
```

On Windows, use `py -3` in place of `python3` and `.venv-docs/Scripts/` in place of `.venv-docs/bin/`; the dev container sets these tools up on its own. With them, `bash scripts/check.sh` builds the website strictly as well, checks what its hooks promise and, where it exists, runs `scripts/check-site.sh` with the folder of that build, as the check *docs* does, and without them it leaves that to the CI. The preview cards for social media come from the CI alone, because they need the Cairo library, which Windows doesn't have; where it is installed, `CI=true` before the command draws them too.

Every page meets WCAG 2.2 AA, in the light and the dark theme: the stylesheet of the blueprint gives the theme the contrast that it asks for and underlines the links in the text, and its script opens the menu of a narrow window for the keyboard.

- **Checked after each build:** The check *docs* opens the pages in Chrome, at the width of a desktop and of a phone, with every fold open, and runs [axe-core](https://github.com/dequelabs/axe-core) on them, and each serious or critical violation fails it, with its page in its summary and as an annotation at the Markdown of the page, or at `mkdocs.yml` for a page without one.
- **No sideways scrolling:** A page that scrolls sideways on a phone fails too, for which the check names the widest element that overflows: let that wrap, or put it in a frame that scrolls on its own.
- **Redirects:** A page that leads to another address, by its refresh or its script, such as a page of an old address, is checked as it shows before it leaves, so it needs a language and a title of its own, and the summary names where it leads.
- **Which pages:** A pull request and a push to `main` open only the pages that differ from `main` before, with their stylesheets and scripts, and every page when `mkdocs.yml` differs; a push to `main` also opens the pages that failed there before, and the run of each week every page.
- **Accepted violations:** A violation that has to stay goes into `.github/a11y-accepted.toml`, with its page, its rule and the reason.

To run it on your machine after a build, with Google Chrome, or another Chrome or Chromium named in `CHROME`:

```sh
npm ci --prefix .github/a11y --ignore-scripts
node .github/a11y/check.mjs site
```

One page the website writes by itself: *Automation*, which the hooks of the blueprint make from `.github/workflows/` at every build, in English and, on a website in German, in German too. It shows every workflow with the comment at its top and what starts it, each schedule in words, the checks that `main` requires and the environments and secrets that each one uses, so a new workflow says there what it does once its comment does. A page `docs/automation.md` of your own takes its place.

<!-- The text of this project about its website starts below this line, and every update of the blueprint keeps it. -->
<!-- The text of this project about its website ends above this line. -->

## Pages in one column

The READMEs, this guide and the pages of `docs/` have one column, so that they read well in the GitHub app and on a phone, which keep columns side by side and squeeze them until the text is a few words wide and the pictures tiny:

- A table holds tabular data, never a layout: no `<table>` that sets a picture beside text, and no `<td width="…">`.
- A picture or a GIF comes at full width below the text that it illustrates.
- A long list, such as every option or every entity, goes into `<details>` with a `<summary>` that names it, so that the page stays short.
- A cell of a Markdown table holds a value, a name or a short sentence: one of more than 30 words is a paragraph, which goes into a list, or onto a page of its own that the table links.
- A paragraph or an item of a list stays below 150 words: a longer one is several screens of a phone without a break, so it gets a short lead sentence with a list or headings below it.

`scripts/check.sh` fails on a `<table>` with a picture and on a cell with a width in a README, a CONTRIBUTING file or a page of `docs/`, with its file and line, and warns of a cell of a Markdown table with more than 30 words and of a paragraph or an item of a list with more than 150, outside the records of `docs/decisions/`, which fail nothing. `python3 .github/blueprint.py pages --fix` puts the cells of such a table one below the other, the text before its picture, and leaves out the widths; a table inside a table it leaves to you.

## Diagrams

The GitHub app, the stores of the projects and other renderers of Markdown show a `mermaid` block as code, so a diagram is a picture of its source. The source is Mermaid in `docs/diagrams/<name>.mmd`, and `bash scripts/diagrams.sh` draws it, with Docker, as `docs/images/diagrams/<name>.svg` on a white card and `<name>.dark.svg` for a dark theme. The Markdown shows them with paths from its own folder, and the website shows them too, the picture of the theme that the reader switches to:

```html
<picture>
  <source media="(prefers-color-scheme: dark)" srcset="docs/images/diagrams/<name>.dark.svg">
  <img src="docs/images/diagrams/<name>.svg" alt="The title of the diagram: its description">
</picture>
```

- A diagram runs from top to bottom (`flowchart TB`), so that it keeps its size in a narrow column and on a phone, and has `accTitle` and `accDescr` for screen readers, which the `alt` of its picture repeats.
- Labels are text in the pictures: `<br>` breaks a line, and a label in `` "`…`" `` takes `**bold**` and `*italic*`.
- Colors are tints that read in the light and the dark theme, the same in every repository made from the blueprint: blue (`#526cfe`) the blueprint and its bots, orange (`#f59e0b`) you and what is yours, green (`#16a34a`) what comes out, as in `classDef bot fill:#526cfe2e,stroke:#526cfe,stroke-width:2px`.
- A diagram of a German page is `<name>.de.mmd`. A diagram in a README that has a German twin, `README.de.md`, comes in both languages.
- `bash scripts/diagrams.sh --extract` turns every `mermaid` block of the Markdown into a source and its picture, also one in a quote such as a note, and writes the `alt` of each picture from the `accTitle` and `accDescr` of its source. A `mermaid` block inside another block of code, such as an example, or in a comment stays as it is. `scripts/check.sh` fails on a `mermaid` block once a page shows a picture of a diagram, on a source or a picture without the other, and on an `alt` that its source doesn't say.
- The script draws only the sources that a page shows, and those that have a picture already. A source in `docs/diagrams/` that no page shows stays as it is, such as one that a script of the project draws in its own way.
- The check *diagrams* draws the pictures anew when a pull request changes a diagram or adds a `mermaid` block. On a branch of this repository, the diagram bot commits the sources and pictures that it made, with a comment that names the pages it changed, so you need no Docker for a diagram: change its source and push. When the bot can't commit, it says so in a comment on the pull request. For a fork, the summary of the check lists the files and the command, and the run keeps them as its artifact.
- Where Docker runs, draw the pictures before the push: otherwise the check *diagrams* fails once, and the bot's commit starts a second round of checks. `scripts/check.sh` warns of a source that a page shows and that your branch changed without its two pictures, compared with the merge base of the default branch, uncommitted changes too. It only warns and fails nothing; in a shallow clone or without the default branch, it says nothing.
- On `main`, the Diagrams workflow draws every diagram after each change of a diagram or a new `mermaid` block, and every week, and keeps one pull request from the branch `bot/diagrams` with what is left, which merges itself once every check passes; without the release app, the run warns and names the command instead. A failed run opens an issue, which the weekly run closes once the bot passes again.

## Screenshots

`bash scripts/screenshots.sh` renders the pictures of this project in place, such as the social preview `.github/social-preview.png` and the screenshots of the documentation and the stores, and `.github/screenshots-paths.txt` lists the files whose change can change them, as the paths of a workflow. Both belong to this project: add a picture to the script, with a fixed clock, size and data, so that the same code renders the same pixels, and its sources to the list. The social preview, `.github/social-preview.html`, starts with a drawing of the kind of project, made from the answers of copier copy: replace that panel, which `data-default-panel` marks, with a screenshot of what the project shows or a faithful drawing of what it produces, as `python3 .github/blueprint.py checklist` reminds.

- The screenshot bot (`screenshot-bot.yml`) runs the script after a change of `main` that touches a file of the list, after every release and every week, without secrets. Each picture whose pixels stayed the same keeps its committed file; when pixels changed, one pull request from `bot/screenshots` holds the new pictures and merges itself once every check passes. Without the script, the bot renders nothing.
- `.github/screenshots.toml`, which this project adds when it needs one, can name `shards`, which render side by side, each with its name in `SCREENSHOTS_SHARD` and only its own pictures; `files`, the files besides pictures that the script renders and the bot commits as text, by their exact paths, such as a recording that a page plays, never code or a configuration; and `hosts`, such as `"ghcr.io:443"`, the hosts that the script may reach, of which Harden-Runner then lets through no other.
- `.github/screenshots.toml` can also set `skip_wait`, hosts of `hosts` that the jobs don't wait for before the script runs, because the script asks for them only later and tries again by itself; `timeout_minutes`, the time limit of the script from 1 to 45 minutes, 45 without it, which ends before the hour of the job so that a hung script fails its step, and after the SIGINT the script has about ten seconds before the runner kills it; and `failure_folder`, such as `"tests/e2e/artifacts"`, the folder that a failed shard keeps as an artifact for seven days.
- Without `.github/screenshots.toml`, one job renders every picture, the bot takes only pictures, and Harden-Runner records the traffic of the script.
- To see what a change of yours changes, run the script, then `python3 .github/blueprint.py screenshots restore`, which gives every picture that looks the same its committed file back, lists the others and corrects the width and the height that the pages name for one of another size; commit what is left, or leave it to the bot. It compares the pixels with Pillow, which `python3 -m pip install --require-hashes -r .github/screenshots-requirements.txt` installs.

## Releases

The release bot keeps a pull request titled `chore: release x.y.z` with the next version, decided anew with every merge. A merge that changes its notes rebuilds it on `main` at once; after any other merge, it is rebuilt by the daily run and once more before it merges. Its section of the changelog is the text of the fragments in `changelog.d/` and of Unreleased, and it deletes the fragments; without such text, it lists the pull requests. Merging it creates the release with its package, SBOM and signed provenance, and delivers it to the Nextcloud App Store. A release of dependency updates merges and publishes itself, once a day, or at once when it fixes a vulnerability.

With the variable `RELEASE_MERGE = "daily"` under `[variables]` of `.github/repository.project.toml`, the release bot merges every release by itself, once a day in its daily run when its checks pass, and says when in a comment of the release pull request; for a fix that can't wait, start the workflow *Release* by hand (`gh workflow run release.yml`), which releases at once.

The checks of the release pull request run once, before it merges: turn auto-merge on for it, and they start within minutes. The daily run and a run of *Release* by hand start them as well; until then the row *checks of the release* on it says that they wait, and nothing can merge it.

A line `Release-As: 2.0.0-beta.1` in the description of a pull request sets the version of the next release, for a prerelease for example. After the merge, the release bot writes the title and such a line, or one of `BREAKING CHANGE:`, into the end of the description as an override in an HTML comment, which release-please reads instead of the squash commit, whose parser could fail on another line of the description. That counts only in a pull request of someone who belongs to the repository; of one of anyone else, only the title does. A prerelease leaves the fragments and the text of Unreleased to the release that follows it.

A file that the release ships beside its package, such as the zip of a browser extension, comes from `scripts/release-assets.sh` of this project, if it has one.

- **How it runs:** The build of the release runs `bash scripts/release-assets.sh FOLDER VERSION` at the commit of the release, in a job of its own without a token that may write, a secret, `sudo` or Docker, with the Node.js of `.nvmrc` (or that of the runner without one) and `npm ci --ignore-scripts` first where a `package.json` is.
- **Names:** The script writes each asset as a file at the top of `FOLDER`, by a name of letters, digits, `.`, `_`, `+` and `-` that starts and ends with a letter or a digit and that no asset of the release has. The release keeps `provenance.*`, `*.intoto.jsonl`, `*.spdx.json`, `*.cdx.json`, `*.openvex.json` and `THIRD_PARTY_NOTICES.md` for itself, and `*.tar.gz*` for what it publishes in the App Store. The script reaches only GitHub, Node.js and npm.
- **Attested:** The release attests every asset and attaches it to the draft before it is published; its SBOMs describe the zips and tarballs of the script where no registry delivers the project (`PUBLISH_TO` is `none` or unset), and the verification of the release fails for an asset without its signed provenance.
- **When it fails:** When the script fails or the release refuses one of its names, the job explains in the summary of its run what failed and how to fix it, and the release stays a draft. After a hiccup, re-run the failed jobs of that run, which finishes the draft. A fix of the script ships with the next release, as the build runs at the commit of the release, so give its pull request a `fix:` title, and once that release is out, delete the old draft by hand with `gh release delete vX.Y.Z --yes`, which keeps the signed tag.

<!-- The text of this project about its releases starts below this line, and every update of the blueprint keeps it. -->
<!-- The text of this project about its releases ends above this line. -->

By contributing, you agree that your contribution is licensed under the AGPL-3.0-or-later license of this project.
