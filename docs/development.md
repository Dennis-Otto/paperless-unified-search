---
description: "Work on Paperless Unified Search: run every check of the CI, the mutation tests, the end-to-end tests with Docker and the script that takes the pictures, and see how a release comes about."
---

# Development

[← README](https://github.com/Dennis-Otto/paperless-unified-search) · [Architecture](architecture.md) · [Security design](security.md) · [Roadmap](roadmap.md) · [Releases](releases.md)

What you need to change the app: its checks, its tests, its pictures and its releases.

## Run the checks

Install the dependencies and run every check of the CI; the dev container in `.devcontainer/` has the tools ready:

```bash
composer install
bash scripts/check.sh
```

Read [CONTRIBUTING.md](https://github.com/Dennis-Otto/paperless-unified-search/blob/main/CONTRIBUTING.md) before you open a pull request; the [architecture](https://github.com/Dennis-Otto/paperless-unified-search/blob/main/docs/architecture.md) explains how the app works inside.

`scripts/check.sh` checks Composer, `appinfo/info.xml` against the schema of the App Store, PHP syntax, the coding standard, Psalm, PHPUnit, the package that krankerl builds with `scripts/check-package.sh`, and, with `scripts/check-project.sh`, the JavaScript with the tests of the settings page, each line and branch of it, the translations, the pictures of the READMEs, a description of its own for every page of the website, and that every diagram runs from top to bottom with a title and a description for screen readers.

When a check fails, it explains itself: what it found, why that matters and how to fix it, with the commands to run, in the summary of the check and in one comment on the pull request, also on one from a fork. The explanations of the checks of this app alone, such as the end-to-end tests and the demo, are in [`.github/checks.project.toml`](https://github.com/Dennis-Otto/paperless-unified-search/blob/main/.github/checks.project.toml), and `scripts/check-project.sh` fails while a required check or a step has none.

What a command can fix, a pull request fixes by itself:

- `node scripts/check-l10n.mjs --write` writes a JavaScript catalog of `l10n/` that lags its JSON catalog anew.
- `bash scripts/versions.sh --write` writes the versions of Nextcloud and PHP of `appinfo/info.xml` into the READMEs, the pages of the website and the descriptions of the App Store. So the pull request of the upstream bot for a new Nextcloud, which raises only `max-version`, fixes its documentation itself, as the [release guide](https://github.com/Dennis-Otto/paperless-unified-search/blob/main/docs/releases.md) shows.

<picture>
  <source media="(prefers-color-scheme: dark)" srcset="images/diagrams/when-a-check-of-the-app-fails.dark.svg">
  <img src="images/diagrams/when-a-check-of-the-app-fails.svg" alt="When a check of the app fails: A pull request runs the checks of this app alone, such as nextcloud, the end-to-end tests, or the step Checks of this project of scripts/check.sh. When one fails, its last step writes its explanation from .github/checks.project.toml into the summary of the check and as its annotation: what it found, why that matters and how to fix it. After the checks, the PR coach keeps one comment on the pull request with that explanation, also on a pull request from a fork. Where a command fixes what the check found, the fix bot commits the fix onto a branch of this repository and suggests it on a fork; otherwise the explanation tells the person what to do, and the next push runs the checks again.">
</picture>

The production archive intentionally excludes tests, release tools, Composer development dependencies, screenshots, and repository metadata. Packaging uses [Krankerl](https://github.com/ChristophWurst/krankerl), and `scripts/check-package.sh` validates the finished archive.

## Mutation tests

Every week, [Infection](https://infection.github.io/) changes the code in small ways, one mutant at a time, and the unit tests have to notice each change.

Every line of `lib/` runs in a unit test, but a line that runs isn't checked yet. Every week, the Mutation workflow lets [Infection](https://infection.github.io/) change the code in small ways, one mutant at a time, and run the unit tests against each change. The tests notice every mutant except those that change nothing that the app does, 51 of 3,794 in November 2026, which [`infection.json5`](https://github.com/Dennis-Otto/paperless-unified-search/blob/main/infection.json5) lists with the reason. So the score, the *covered code MSI*, is 100 %, and a mutant that escapes is a gap in the tests, or a change that makes no difference, to explain there.

<picture>
  <source media="(prefers-color-scheme: dark)" srcset="images/diagrams/the-mutation-tests.dark.svg">
  <img src="images/diagrams/the-mutation-tests.svg" alt="The mutation tests: Infection changes the code of lib/ in one small way at a time, a mutant, such as a comparison that includes its limit or a call that is left out, and runs the unit tests that cover the changed line. When a test fails, the mutant is killed. When every test passes, the mutant escaped. If the change makes a difference, a test is missing, and a new test or a sharper assertion kills the mutant. If it makes none, it is an equivalent mutant, which infection.json5 lists with the reason. The score counts the killed mutants among all that aren't listed, and stays at 100 %.">
</picture>

To run them yourself, with PHP 8.3 or newer and pcov or Xdebug, and [the PHAR of Infection](https://github.com/infection/infection/releases):

```bash
composer install
php infection.phar --threads=max
```

While you work on one file, `--filter` changes only that one, such as `--filter=lib/Command/Search.php`, and checks its mutants in seconds. A mutant that escapes gets a test of what a user or an administrator would notice, such as a limit of exactly 50, or a correspondent and a type of document with the same ID that keep their own names; only a change that makes no difference goes into `infection.json5`, by its line and with the reason.

The unit tests run the app against fakes of Nextcloud that behave as Nextcloud does: [`MemoryAppConfig`](https://github.com/Dennis-Otto/paperless-unified-search/blob/main/tests/Unit/MemoryAppConfig.php) for the configuration of the apps, which, like Nextcloud, gives the default for a lazy value that a read without the lazy flag asks for, and [`MemoryCache`](https://github.com/Dennis-Otto/paperless-unified-search/blob/main/tests/Unit/MemoryCache.php) for the distributed cache.

## Docker end-to-end tests

The Docker suite runs the app in every supported version of Nextcloud against a mock of Paperless, and the contract tests run it against a real Paperless-ngx 2.20 and 3.x.

```bash
bash tests/e2e/run.sh       # one Nextcloud version
bash tests/e2e/run-all.sh   # every supported version at the same time, as the CI does
bash tests/e2e/upgrade.sh   # the upgrade from the last release to the checkout
```

The suite starts a clean Nextcloud with the app mounted as a Custom App and a deterministic mock of the Paperless API. It covers:

- **The search:** the real OCS endpoint, which user finds which file, the smart picker and the links it inserts, and the results for the browser, iOS and Android.
- **occ and the settings:** the set-up with occ, the explained search, *Try a search*, which only administrators may call, `check`, and the warning of the overview.
- **Failures:** Paperless fails and breaks off a connection, and *Search problems* shows it without the term or the token.
- **The browser:** in Chromium, the accessibility of the settings, their message for every answer, also in maintenance mode, and the search dialog on a laptop and on a phone, from the term to the file in the Viewer.
- **The log:** the suite fails on every error of the app in the log of Nextcloud, on every notice, warning and deprecation of PHP in a file of the app, and on every warning that no test provokes; [the log of Nextcloud](https://github.com/Dennis-Otto/paperless-unified-search/blob/main/tests/e2e/README.md#the-log-of-nextcloud) explains each finding.
- **The upgrade:** [`upgrade.sh`](https://github.com/Dennis-Otto/paperless-unified-search/blob/main/tests/e2e/README.md#the-upgrade-from-the-last-release) installs the last release of the App Store, verified, sets it up and upgrades it to the checkout: the settings, the token and the results have to stay.

To save time, a pull request goes through the search dialog on a phone and the upgrade only with the newest supported Nextcloud; a push to `main`, the weekly run and a run started by hand test every version.

The [contract tests](https://github.com/Dennis-Otto/paperless-unified-search/blob/main/tests/e2e/README.md#against-a-real-paperless-ngx) check that the fields, dates, excerpts, pages, names, owners and errors of a real Paperless stay as the app reads them. They also send the requests of the app to the mock and fail on every difference in the form of its answers, so that the Docker suite doesn't believe a mock that Paperless has left behind:

```bash
PAPERLESS=3 bash tests/e2e/paperless-contract.sh   # or PAPERLESS=2
```

In the CI:

- **The required check `nextcloud`** runs the tests against every supported version in one job, and `paperless (2)` and `paperless (3)` the contract tests. A pull request that changes no file that they cover, such as one of the documentation, passes them in seconds.
- **The images of Nextcloud are [pinned](https://github.com/Dennis-Otto/paperless-unified-search/blob/main/tests/e2e/README.md#the-images-of-nextcloud)**, and Renovate brings each new release as a pull request of its own, so a new release of Nextcloud can't fail every open pull request at once.
- **Every Monday** the check also runs against the newest release behind each floating tag of Nextcloud. When that breaks the app, it opens the issue *A supported Nextcloud release breaks the app* with the versions that broke, and closes it once they pass again.

Set `KEEP_E2E=1` to leave the containers running for inspection. [The mobile test matrix](https://github.com/Dennis-Otto/paperless-unified-search/blob/main/tests/e2e/MANUAL_MOBILE_TESTS.md) has the final checks with the official clients.

## Screenshots

Every picture of this page comes from a script, so that it shows what users see, and a bot renews the pictures after each change of the app.

The screenshots in `screenshots/`, the animations of the search and of the set-up and the tab in the sidebar of Files in `images/`, light and dark, and the social preview `.github/social-preview.png`, which GitHub and chats show for a link to the repository, come from a script, so that they show what users see:

```bash
bash scripts/screenshots.sh
```

It starts the Docker suite under a project of its own with a demo: the archive account `paperless`, whose synthetic documents are shared read-only with `jamie`, and a mock of Paperless that finds three of them for "invoice". Chromium then:

- searches, opens a result, narrows the search to July 2026 with the date filter, links a document from the smart picker, opens the tab in the sidebar of Files and tries a search in the settings, light and dark, on a laptop and on a phone;
- records the search and the set-up as animations, each of which starts on its result in a frame. `scripts/screenshot-media.sh` makes the video beside each, which the website plays in its place, and shrinks every PNG without changing a pixel;
- checks what each picture shows: the search narrowed by date fails, for one, when a Paperless result outside July shows.

The clock of the browser stands at the same morning in every run, so two runs render the same pixels. Set `KEEP_SCREENSHOTS=1` to look around in the demo afterwards.

The animation of [Try it in three minutes](install.md#try-it-in-three-minutes) comes from the real Paperless-ngx and Nextcloud of the demo instead. With the demo running, `--demo` signs in as `jamie`, searches for *invoice*, opens the home insurance renewal and writes `screenshots/demo-search-and-open.gif` alone. [The guide of the demo](https://github.com/Dennis-Otto/paperless-unified-search/blob/main/demo/README.md#record-the-animation) says how two fresh demos render the same pixels, and how the weekly run keeps the animation current.

```bash
bash demo/seed.sh
bash scripts/screenshots.sh --demo
```

You rarely need to run it yourself:

- **In a pull request** that changes a file of `.github/screenshots-paths.txt`, such as the CSS or a template, the visual check renders the pictures and comments with those that look different. Its artifact shows each before and after, with a red frame around each change.
- **After the merge,** after every release and every week, the screenshot bot renders them on `main` and keeps one pull request, *docs: update the screenshots*, that merges itself once every check passes.

<picture>
  <source media="(prefers-color-scheme: dark)" srcset="images/diagrams/renewing-the-pictures.dark.svg">
  <img src="images/diagrams/renewing-the-pictures.svg" alt="Renewing the pictures: A pull request that changes a file of screenshots-paths.txt, such as the CSS or a template, runs the visual check. scripts/screenshots.sh renders every screenshot and the social preview from the demo, with the same clock and data in every run, and the comparison of the screenshot bot keeps each picture whose pixels stayed the same. When pixels changed, one comment on the pull request lists the pictures, with an artifact of each before and after and the changed pixels in red. After the merge, after each release, every week and on demand, the screenshot bot renders the pictures on main the same way. When pixels changed, it keeps one pull request, docs: update the screenshots, which merges itself once every check passes; when the social preview is among them, it asks to upload it in the settings of the repository.">
</picture>

## Releases

The release bot merges the pull request of the next release once a day when its checks pass, and at once when it fixes a vulnerability. Its version follows from the titles of the merged pull requests, its notes from their files in `changelog.d/`. Merging it publishes the signed package with its SBOMs and build provenance, then the same package in the Nextcloud App Store, verified afterwards as users can verify it. [The release guide](https://github.com/Dennis-Otto/paperless-unified-search/blob/main/docs/releases.md) shows each step.

Project decisions and support expectations are documented in [GOVERNANCE.md](https://github.com/Dennis-Otto/paperless-unified-search/blob/main/GOVERNANCE.md), [SUPPORT.md](https://github.com/Dennis-Otto/paperless-unified-search/blob/main/SUPPORT.md), and [CODE_OF_CONDUCT.md](https://github.com/Dennis-Otto/paperless-unified-search/blob/main/CODE_OF_CONDUCT.md).
