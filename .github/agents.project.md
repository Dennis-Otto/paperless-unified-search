# Notes of this project for coding agents

Paperless Unified Search: OCR-powered Paperless-ngx search, seamlessly integrated into Nextcloud

This file belongs to the project: the blueprint wrote it once, and its updates leave it alone. It adds to `AGENTS.md` what a coding agent needs to know about this project alone, such as its architecture, the commands of its own checks and what to watch for in its tests.

## Where things are

- The app is in `lib/`, its metadata, version and supported Nextcloud versions in `appinfo/info.xml`. After a change of `min-version` or `max-version` of Nextcloud or of the `min-version` of PHP there, `bash scripts/versions.sh --write` writes them into every place of the documentation and the descriptions of the App Store that names them, the tables of compatibility included; the fix bot runs it too, and `bash tests/e2e/pin-images.sh`, which pins the image of a new version of Nextcloud in `tests/e2e/nextcloud-images.txt`, the images that a pull request tests.
- `README.md` says what the app does, what it needs and how to start, `docs/` holds the pages of the website with everything else, and `CHANGELOG.md` lists the changes of every release.
- The App Store shows `CHANGELOG.md` to the administrators who decide on an update, so it lists only what changes in the package that Nextcloud installs: the files that `.nextcloudignore` doesn't leave out, such as `lib/`, `js/`, `css/`, `img/`, `templates/`, `appinfo/` and `l10n/`. A change of `.github/` alone is `ci`, never `fix`, and gets no changelog fragment; a change of other files that the package does not ship, such as `tests/`, `scripts/` or `docs/`, is `test`, `build`, `docs` or `chore`. Those types make no release and need no fragment in `changelog.d/`, where `fix` would ask for a patch release of a package that is the same as before. `fix` and `feat` stay for what the shipped files change.
- The tests are in `tests/`; `scripts/check.sh` runs every check.

## English and German documentation

- `README.de.md` is the German twin of `README.md`, and every page of the website for users and administrators has one beside it, such as `docs/faq.de.md` next to `docs/faq.md`; the pages of the project, such as `docs/architecture.md`, are in English alone, and the German website in `de/` shows them in English. Change both languages in the same pull request, with the same headings, pictures, tables and blocks of code, which stay byte for byte as in English.
- The German is informal (*du*), as the German strings of the app (`l10n/de.json`), and names the controls with their German labels, such as **Verbindung testen und speichern** and **Verbundene Dienste durchsuchen**.
- The home page and the page Install include three sections of the READMEs by name, such as `--8<-- "README.de.md:quick-start"` in `docs/index.de.md`, so `README.de.md` marks the same sections as `README.md`; `scripts/check-project.sh` checks it, the pictures and the linked pages of both READMEs, that each German page shows the pictures of its English twin, that the website shows each screenshot of `README.md` once main has it, and the versions in both languages.
- A German page links the German pages, such as `configure.de.md#konfiguration`, with their German anchors. An English page without a German twin shows in English on the German website, and its links lead to the German pages there: a link with an anchor, such as `compare.md#when-to-choose-which`, fails the strict build of the website, since the German page has German anchors. Link that page without the anchor, or translate the linking page too.
- A diagram of a German page is `docs/diagrams/<name>.de.mmd`, the twin of `<name>.mmd`.
- German pages take the words that Nextcloud and Paperless-ngx show in German, such as **Administrationseinstellungen**, from `apps/settings/l10n/de.json` of Nextcloud and `src-ui/src/locale/messages.de_DE.xlf` of Paperless-ngx, and those of the app from `l10n/de.json`.

## The READMEs and the website

- A README stays short enough to read on a phone in a minute or two: what the app does, what it needs, how to start, a few pictures. Whatever is more than that goes to the page of `docs/` about it, in English and German.
- Links from the app, the App Store and older posts lead to parts that the README had before December 2026, such as `#configuration`. The list below *The guide* keeps each of these anchors, `<a id="configuration"></a>`, beside the link to the page that has the part now: keep them, and add none for new parts.
- A list inside a list takes four spaces of indent: with two, it shows nested on GitHub and flat on the website.
