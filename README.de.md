<div align="center">

<img src="img/app.svg" width="64" height="64" alt="">

# Paperless Unified Search

**Paperless-ngx-Dokumente an den Wörtern in ihnen finden, direkt in der Suche von Nextcloud.**

[![Neuestes Release](https://img.shields.io/github/v/release/Dennis-Otto/paperless-unified-search?sort=semver&label=release)](https://github.com/Dennis-Otto/paperless-unified-search/releases/latest)
[![Nextcloud App Store](https://img.shields.io/badge/Nextcloud_App_Store-install-0082c9?logo=nextcloud&logoColor=white)](https://apps.nextcloud.com/apps/paperless_unified_search)
[![Unterstützte Versionen von Nextcloud](https://img.shields.io/badge/dynamic/xml?url=https%3A%2F%2Fraw.githubusercontent.com%2FDennis-Otto%2Fpaperless-unified-search%2Fmain%2Fappinfo%2Finfo.xml&query=concat%28%2F%2Fdependencies%2Fnextcloud%2F%40min-version%2C%22%E2%80%93%22%2C%2F%2Fdependencies%2Fnextcloud%2F%40max-version%29&label=Nextcloud&logo=nextcloud&logoColor=white&color=0082c9)](#voraussetzungen)
[![CI](https://github.com/Dennis-Otto/paperless-unified-search/actions/workflows/ci.yml/badge.svg)](https://github.com/Dennis-Otto/paperless-unified-search/actions/workflows/ci.yml)
[![Lizenz: AGPL-3.0-or-later](https://img.shields.io/badge/license-AGPL--3.0--or--later-blue)](LICENSE)
[![Issues: Triage durch den Issue-Assistenten](https://img.shields.io/badge/issues-triaged%20by%20issue%20assistant-blue)](https://dennis-otto.github.io/issue-assistant/)

[English](README.md) · **Deutsch**

</div>

Paperless Unified Search bringt die OCR- und Volltextsuche von Paperless-ngx in die globale Suche von Nextcloud, ohne Elasticsearch, zweiten Index oder weiteren Container. Paperless antwortet, Nextcloud entscheidet, wer die Datei sieht, und ein Treffer öffnet diese Datei im Viewer von Nextcloud.

<picture>
  <source media="(prefers-color-scheme: dark)" srcset="docs/images/search-and-open-dark.gif">
  <img src="docs/images/search-and-open.gif" alt="Die Paperless-Dokumente, die eine Suche nach „invoice“ in Nextcloud findet, in einem Rahmen: die Stromrechnung, die Verlängerung der Hausratversicherung und die Internetrechnung. Dann die Suche von vorn: die Dateien, deren Namen passen, dann, mit eingeschaltetem Verbundene Dienste durchsuchen, die Paperless-Dokumente, deren Text passt. Die Verlängerung der Hausratversicherung öffnet sich im Viewer von Nextcloud.">
</picture>

<sub>Die Suche nach Dateien findet die beiden Rechnungen an ihren Namen. Paperless findet auch die Verlängerung der Hausratversicherung: Ihr Text sagt „invoice“, ihr Name nicht.</sub>

[Warum](#warum-paperless-unified-search) · [Was sie braucht](#voraussetzungen) · [Schnellstart](#schnellstart) · [Ausprobieren](#in-drei-minuten-ausprobieren) · [Screenshots](#screenshots) · [Die Anleitung](#die-anleitung) · [Fehlerbehebung](https://dennis-otto.github.io/paperless-unified-search/de/troubleshooting.html) · [FAQ](https://dennis-otto.github.io/paperless-unified-search/de/faq.html) · [Änderungen](https://github.com/Dennis-Otto/paperless-unified-search/blob/main/CHANGELOG.md)

<sub>💛 Gefällt sie dir? [Bewerte sie im App Store](https://apps.nextcloud.com/apps/paperless_unified_search) oder [unterstütze ihre Entwicklung](https://github.com/sponsors/Dennis-Otto).</sub>

## Warum Paperless Unified Search

- **Kein zweiter Index, keine zweite OCR.** Paperless-ngx hat jedes Dokument schon gelesen. Die App fragt seinen Index bei jeder Suche in Nextcloud, mit seiner Rangfolge und seiner [Suchsyntax](https://dennis-otto.github.io/paperless-unified-search/de/usage.html#suchen-wie-in-paperless), etwa `correspondent:acme`.
- **Nextcloud entscheidet, wer was sieht.** Ein Treffer erscheint nur für jemanden, der seine Datei öffnen kann, also sind die Freigaben, die du schon hast, die Berechtigungen. Niemand braucht ein Konto in Paperless.
- **Treffer öffnen sich dort, wo gearbeitet wird.** Im Viewer von Nextcloud im Browser und in den Apps für iOS und Android, bereit zum Teilen oder Herunterladen.
- **Neue Dokumente kommen zu dir.** Auf dem Dashboard, als eigene Listen, etwa deine unbezahlten Rechnungen, und als Benachrichtigung.
- **Dateien zeigt, was Paperless weiß.** Die [Seitenleiste einer Datei](https://dennis-otto.github.io/paperless-unified-search/de/usage.html#in-der-seitenleiste-von-dateien) nennt den Titel, das Datum, den Korrespondenten und den Typ ihres Dokuments und führt zu ähnlichen.
- **Ein Link nach Paperless ist ein Link für alle.** Seine Vorschau in Talk oder einer Notiz [zeigt die Datei](https://dennis-otto.github.io/paperless-unified-search/de/usage.html#links-zu-dokumenten-in-paperless) allen, die sie öffnen können, auch ohne Konto in Paperless.

## Voraussetzungen

Die App passt, wenn deine Paperless-Dokumente auch Dateien in Nextcloud sind oder es sein dürfen: Ein Treffer öffnet diese Datei. Sie braucht:

- Nextcloud 33 bis 35
- PHP 8.2 oder neuer, soweit deine Version von Nextcloud es unterstützt
- Paperless-ngx 2.16 oder neuer, 3.x eingeschlossen, das dein Nextcloud-Server erreicht, auch im lokalen Netzwerk oder in Docker
- Jedes Dokument als Datei in Nextcloud, die einem Konto gehört, dem Archiv-Konto, mit der Kennung `[P<ID>]` des Dokuments im Namen: [Paperless Sync](https://github.com/Dennis-Otto/paperless-sync) schreibt solche Dateien, und [jede andere Synchronisierung](https://dennis-otto.github.io/paperless-unified-search/de/configure.html#funktioniert-mit-jeder-synchronisierung) kann es. Ohne sie zeigt die Suche keine Paperless-Dokumente.
- Einen Administrator von Nextcloud für die Einrichtung.

<!-- --8<-- [start:two-apps] -->

Zwei Apps, ein Archiv: [Paperless Sync](https://github.com/Dennis-Otto/paperless-sync) schreibt jedes Dokument von Paperless-ngx als Datei eines Nextcloud-Kontos, des Archiv-Kontos, mit der Kennung `[P<ID>]` im Namen. Paperless Unified Search fragt Paperless nach den Dokumenten, die zu einer Suche passen, und zeigt jedes allen, die seine Datei öffnen können.

<picture>
  <source media="(prefers-color-scheme: dark)" srcset="docs/images/diagrams/two-apps-one-archive.de.dark.svg">
  <img src="docs/images/diagrams/two-apps-one-archive.de.svg" alt="Zwei Apps, ein Archiv: Paperless Sync schreibt jedes Dokument von Paperless-ngx als Datei des Archiv-Kontos paperless, mit der Kennung des Dokuments im Namen, etwa Rechnung [P412].pdf. Das Archiv-Konto teilt sein Archiv nur lesend mit jamie. Sucht jamie, fragt Paperless Unified Search Paperless-ngx, findet die Datei von Dokument 412 an ihrer Kennung und zeigt jamie das Dokument, weil jamie diese Datei öffnen kann; der Treffer öffnet die Datei in Nextcloud.">
</picture>

<!-- --8<-- [end:two-apps] -->

[Installieren](https://dennis-otto.github.io/paperless-unified-search/de/install.html#was-sie-braucht) hat die Einzelheiten und die [Kompatibilität](https://dennis-otto.github.io/paperless-unified-search/de/reference.html#kompatibilität) die Versionen, die die Tests abdecken.

## Schnellstart

<!-- --8<-- [start:quick-start] -->

1. **Installiere die App** aus dem [Nextcloud App Store](https://apps.nextcloud.com/apps/paperless_unified_search) unter *Apps* oder mit `occ app:install paperless_unified_search`.
2. **Gib die Adresse von Paperless ein,** unter **Administrationseinstellungen → Paperless Unified Search**. Ist [Paperless Sync](https://github.com/Dennis-Otto/paperless-sync) eingerichtet, beginnt das Formular mit seiner Adresse, und du kannst **Archiv-Konto** leer lassen.
    - Wähle **Paperless läuft in meinem lokalen Netzwerk**, wenn Nextcloud Paperless unter einer lokalen Adresse oder über den Namen seines Docker-Dienstes erreicht, etwa `http://192.168.1.20:8000` oder `http://paperless:8000`.
    - Ohne Paperless Sync gibst du als **Archiv-Konto** das Nextcloud-Konto ein, dem die synchronisierten Dateien gehören.
3. **Verbinde ein Paperless-Konto, das nur lesen darf,** auf einem von zwei Wegen:
    - **Mit einem Klick:** Öffne **Noch kein Token? Lege das Suchkonto in Paperless an**, gib das API-Token eines Superusers von Paperless ein und wähle **Suchkonto anlegen und speichern**. Dieses Token richtet nur das Konto ein und wird nie gespeichert.
    - **Von Hand:** Lege ein solches Konto und sein API-Token in Paperless an, gib das Token ein und wähle **Verbindung testen und speichern**.
4. **Teile das Archiv nur lesend:** Teile als Archiv-Konto seinen Ordner mit den Benutzern, die die Dokumente finden dürfen, wie jeden Ordner in Nextcloud. Das Archiv-Konto selbst findet sie alle.
5. **Suche** in Nextcloud, schalte **Verbundene Dienste durchsuchen** ein, in Nextcloud 35 die Schaltfläche **Mehr von verbundenen Diensten**, und sieh unter **Paperless-Dokumente** nach. Du siehst jedes Dokument, dessen Datei du öffnen kannst.

<!-- --8<-- [end:quick-start] -->

Der dritte Schritt dauert Sekunden, und **Suche ausprobieren** in den Einstellungen zeigt sofort, dass er geklappt hat:

<picture>
  <source media="(prefers-color-scheme: dark)" srcset="docs/images/setup-dark.gif">
  <img src="docs/images/setup.gif" alt="Wohin die Einrichtung führt, in den Einstellungen der App: Suche ausprobieren listet die drei Dokumente auf, die Paperless für invoice findet, jedes für jamie sichtbar. Dann die Einrichtung von Anfang an, im leeren Formular: Die URL http://paperless.lan:8080 wird getippt, Paperless läuft in meinem lokalen Netzwerk wird ausgewählt, das API-Token wird eingefügt und erscheint als Punkte, und das Archiv-Konto paperless wird getippt. Verbindung testen und speichern antwortet Connection successful. Settings saved. Zuletzt listet Suche ausprobieren für invoice als Benutzer jamie die Stromrechnung, die Verlängerung der Hausratversicherung und die Internetrechnung auf.">
</picture>

Keine Paperless-Dokumente in der Suche, oder ein Test der Verbindung, der fehlschlägt? Die [Fehlerbehebung](https://dennis-otto.github.io/paperless-unified-search/de/troubleshooting.html) findet die Ursache Schritt für Schritt. Noch nichts eingerichtet? [Von null bis zur ersten Suche mit Docker](https://dennis-otto.github.io/paperless-unified-search/de/docker.html) bringt auch Nextcloud und Paperless mit.

## In drei Minuten ausprobieren

<!-- --8<-- [start:try-it] -->

Ein Befehl startet ein echtes Paperless-ngx und ein echtes Nextcloud in Docker auf deinem eigenen Rechner, mit fünf synthetischen Dokumenten, eingerichtetem [Paperless Sync](https://github.com/Dennis-Otto/paperless-sync) und dieser App, und endet mit einer Suche, die die Dokumente findet. Dein eigenes Nextcloud und Paperless bleiben unberührt:

```sh
git clone https://github.com/Dennis-Otto/paperless-unified-search.git
cd paperless-unified-search
bash demo/seed.sh
```

Er braucht Docker mit Compose und Bash, unter Windows Git Bash, und erzeugt die Passwörter der Demo auf deinem Rechner. Beide Weboberflächen lauschen nur auf 127.0.0.1. Sobald das Skript die Konten ausgibt, melde dich als `jamie` unter <http://localhost:8180> an und suche nach *invoice*: Die Verlängerung der Hausratversicherung ist unter den Treffern, weil ihr Text „invoice“ sagt, ihr Titel aber nicht. [Die Anleitung der Demo](https://github.com/Dennis-Otto/paperless-unified-search/blob/main/demo/README.md) sagt, was du noch ausprobieren kannst und wie du sie wieder entfernst.

<!-- --8<-- [end:try-it] -->

## Screenshots

<p>
  <img alt="Paperless-Treffer in der globalen Suche von Nextcloud auf einem Smartphone" src="https://github.com/Dennis-Otto/paperless-unified-search/raw/main/screenshots/04-mobile-search.png" width="320">
  <img alt="Die Stromrechnung, geöffnet im Viewer von Nextcloud auf einem Smartphone" src="https://github.com/Dennis-Otto/paperless-unified-search/raw/main/screenshots/05-mobile-viewer.png" width="320">
</p>

Eine Suche auf dem Smartphone und das Dokument, das ein Treffer öffnet.

<picture>
  <source media="(prefers-color-scheme: dark)" srcset="https://github.com/Dennis-Otto/paperless-unified-search/raw/main/screenshots/11-dashboard-dark.png">
  <img alt="Das Dashboard von Jamie mit dem Widget Neu in Paperless: die Inspektion des Autos, die Stromrechnung, die Verlängerung der Hausratversicherung, die Internetrechnung und der Grundsteuerbescheid, die neuesten zuerst, jedes mit dem Symbol seiner PDF-Datei und einer Zeile mit dem Tag, an dem Paperless es hinzugefügt hat, seinem Korrespondenten, seinem Typ und seinen Tags, etwa Sep 3, 2026 · Example Motors · Receipt · warranty; daneben Unpaid bills" src="https://github.com/Dennis-Otto/paperless-unified-search/raw/main/screenshots/11-dashboard.png">
</picture>

*Neu in Paperless* auf dem Dashboard, neben einer eigenen Liste.

<picture>
  <source media="(prefers-color-scheme: dark)" srcset="https://github.com/Dennis-Otto/paperless-unified-search/raw/main/screenshots/03-admin-settings-dark.png">
  <img alt="Die Administrationseinstellungen von Paperless Unified Search in Nextcloud" src="https://github.com/Dennis-Otto/paperless-unified-search/raw/main/screenshots/03-admin-settings.png">
</picture>

Ein Administrator verbindet Paperless einmal, für alle Benutzer. Die [Startseite der Dokumentation](https://dennis-otto.github.io/paperless-unified-search/de/index.html#screenshots) zeigt den Datumsfilter, den Smart Picker, die Benachrichtigungen und den Rest.

## Wie sie sich vergleicht

Full text search mit Elasticsearch, Findling und Context Chat bauen in Nextcloud einen eigenen Index auf, mit mehr, was laufen muss; Workflow OCR gibt den Dateien eine Textebene, und die Paperless integration schickt Dateien an Paperless. Der [Vergleich](https://dennis-otto.github.io/paperless-unified-search/de/compare.html) stellt sie nebeneinander und sagt, wann eine andere die bessere Wahl ist.

## Die Anleitung

Die [Dokumentation](https://dennis-otto.github.io/paperless-unified-search/de/index.html) hat eine Seite für jede Aufgabe, auf Deutsch und auf [Englisch](https://dennis-otto.github.io/paperless-unified-search/). Du willst:

- **wissen, wer welches Dokument findet und warum:** <a id="so-funktioniert-es"></a>[So funktioniert es](https://dennis-otto.github.io/paperless-unified-search/de/configure.html#so-funktioniert-es) · <a id="tags-die-ein-benutzer-sehen-darf"></a>[Tags, die ein Benutzer sehen darf](https://dennis-otto.github.io/paperless-unified-search/de/configure.html#tags-die-ein-benutzer-sehen-darf)
- **das Archiv anders als mit Paperless Sync füllen** oder aus einem Teamordner: <a id="funktioniert-mit-jeder-synchronisierung"></a>[Funktioniert mit jeder Synchronisierung](https://dennis-otto.github.io/paperless-unified-search/de/configure.html#funktioniert-mit-jeder-synchronisierung)
- **sie Schritt für Schritt einrichten:** <a id="konfiguration"></a>[Konfiguration](https://dennis-otto.github.io/paperless-unified-search/de/configure.html#konfiguration) · <a id="paperless-in-deinem-lokalen-netzwerk"></a>[Paperless in deinem lokalen Netzwerk](https://dennis-otto.github.io/paperless-unified-search/de/configure.html#paperless-in-deinem-lokalen-netzwerk) · <a id="wenn-der-test-der-verbindung-fehlschlägt"></a>[Wenn der Test der Verbindung fehlschlägt](https://dennis-otto.github.io/paperless-unified-search/de/troubleshooting.html#wenn-der-test-der-verbindung-fehlschlägt) · <a id="sprachen"></a>[Sprachen](https://dennis-otto.github.io/paperless-unified-search/de/configure.html#sprachen)
- **jeden Tag suchen:** <a id="verwendung"></a>[Verwendung](https://dennis-otto.github.io/paperless-unified-search/de/usage.html#verwendung) · <a id="deine-paperless-dokumente-immer-durchsuchen"></a>[Deine Paperless-Dokumente immer durchsuchen](https://dennis-otto.github.io/paperless-unified-search/de/usage.html#deine-paperless-dokumente-immer-durchsuchen) · <a id="treffer-nach-datum-eingrenzen"></a>[Treffer nach Datum eingrenzen](https://dennis-otto.github.io/paperless-unified-search/de/usage.html#treffer-nach-datum-eingrenzen) · <a id="was-ein-treffer-zeigt"></a>[Was ein Treffer zeigt](https://dennis-otto.github.io/paperless-unified-search/de/usage.html#was-ein-treffer-zeigt) · <a id="suchen-wie-in-paperless"></a>[Suchen wie in Paperless](https://dennis-otto.github.io/paperless-unified-search/de/usage.html#suchen-wie-in-paperless) · <a id="ähnliche-dokumente-finden"></a>[Ähnliche Dokumente finden](https://dennis-otto.github.io/paperless-unified-search/de/usage.html#ähnliche-dokumente-finden)
- **Dokumente ohne das Suchfeld finden:** <a id="in-talk-text-deck-und-mail"></a>[In Talk, Text, Deck und Mail](https://dennis-otto.github.io/paperless-unified-search/de/usage.html#in-talk-text-deck-und-mail) · <a id="auf-dem-dashboard"></a>[Auf dem Dashboard](https://dennis-otto.github.io/paperless-unified-search/de/usage.html#auf-dem-dashboard) · <a id="deine-eigene-suche-auf-dem-dashboard"></a>[Deine eigene Suche auf dem Dashboard](https://dennis-otto.github.io/paperless-unified-search/de/usage.html#deine-eigene-suche-auf-dem-dashboard) · <a id="benachrichtigungen-über-neue-dokumente"></a>[Benachrichtigungen über neue Dokumente](https://dennis-otto.github.io/paperless-unified-search/de/usage.html#benachrichtigungen-über-neue-dokumente)
- **sie in einem Skript oder mit einem KI-Assistenten nutzen:** <a id="aus-skripten-und-ki-assistenten-nutzen"></a>[Aus Skripten und KI-Assistenten nutzen](https://dennis-otto.github.io/paperless-unified-search/de/usage.html#aus-skripten-und-ki-assistenten-nutzen)
- **sie in einer Shell einrichten, überwachen oder erklären lassen:** <a id="mit-occ-einrichten-und-prüfen"></a>[Mit occ einrichten und prüfen](https://dennis-otto.github.io/paperless-unified-search/de/reference.html#mit-occ-einrichten-und-prüfen) · <a id="die-app-einrichten"></a>[Die App einrichten](https://dennis-otto.github.io/paperless-unified-search/de/reference.html#die-app-einrichten) · <a id="ein-verborgenes-dokument-erklären"></a>[Ein verborgenes Dokument erklären](https://dennis-otto.github.io/paperless-unified-search/de/reference.html#ein-verborgenes-dokument-erklären) · <a id="die-ganze-einrichtung-prüfen"></a>[Die ganze Einrichtung prüfen](https://dennis-otto.github.io/paperless-unified-search/de/reference.html#die-ganze-einrichtung-prüfen) · <a id="einem-teamordner-oder-externen-speicher-vertrauen"></a>[Einem Teamordner oder externen Speicher vertrauen](https://dennis-otto.github.io/paperless-unified-search/de/reference.html#einem-teamordner-oder-externen-speicher-vertrauen) · <a id="in-der-übersicht-der-verwaltung"></a>[In der Übersicht der Verwaltung](https://dennis-otto.github.io/paperless-unified-search/de/reference.html#in-der-übersicht-der-verwaltung)

## Sicherheit und Datenschutz

- **Das API-Token bleibt auf dem Server,** verschlüsselt von Nextcloud, geht nie an einen Browser und nur an das Paperless, für das es gespeichert wurde.
- **Suchbegriffe gehen nur nach einer Wahl** des Benutzers oder eines Administrators an Paperless, von Server zu Server.
- **In Nextcloud wird kein Dokument und kein Index gespeichert,** außer den Dateien, die du dort hast.
- **Jedes Release lässt sich prüfen:** Es ist signiert, mit SBOMs und öffentlicher Build-Provenienz.

[Sicherheit und Datenschutz](https://dennis-otto.github.io/paperless-unified-search/de/reference.html#sicherheit-und-datenschutz) nennt jede Einzelheit, das [Sicherheitsdesign](https://github.com/Dennis-Otto/paperless-unified-search/blob/main/docs/security.md) die Bedrohungen und die Risiken, die bleiben, und [SECURITY.md](https://github.com/Dennis-Otto/paperless-unified-search/blob/main/SECURITY.md) sagt, wie du ein Sicherheitsproblem meldest; beide auf Englisch.

[![Docker E2E](https://github.com/Dennis-Otto/paperless-unified-search/actions/workflows/e2e.yml/badge.svg)](https://github.com/Dennis-Otto/paperless-unified-search/actions/workflows/e2e.yml)
[![Schnelle Prüfungen: Secret Scan und Dependency Review](https://github.com/Dennis-Otto/paperless-unified-search/actions/workflows/quick-checks.yml/badge.svg)](https://github.com/Dennis-Otto/paperless-unified-search/actions/workflows/quick-checks.yml)
[![CodeQL](https://github.com/Dennis-Otto/paperless-unified-search/actions/workflows/codeql.yml/badge.svg)](https://github.com/Dennis-Otto/paperless-unified-search/actions/workflows/codeql.yml)
[![SBOM](https://github.com/Dennis-Otto/paperless-unified-search/actions/workflows/sbom.yml/badge.svg)](https://github.com/Dennis-Otto/paperless-unified-search/actions/workflows/sbom.yml)
[![OpenSSF Scorecard](https://api.scorecard.dev/projects/github.com/Dennis-Otto/paperless-unified-search/badge)](https://scorecard.dev/viewer/?uri=github.com/Dennis-Otto/paperless-unified-search)
[![OpenSSF Best Practices](https://www.bestpractices.dev/projects/14256/badge)](https://www.bestpractices.dev/projects/14256)
[![REUSE](https://api.reuse.software/badge/github.com/Dennis-Otto/paperless-unified-search)](https://api.reuse.software/info/github.com/Dennis-Otto/paperless-unified-search)

## Entwicklung

```bash
composer install
bash scripts/check.sh
```

Diese beiden Befehle führen jede Prüfung der CI aus; der Dev-Container in `.devcontainer/` hat die Werkzeuge bereit. Lies [CONTRIBUTING.md](https://github.com/Dennis-Otto/paperless-unified-search/blob/main/CONTRIBUTING.md), bevor du einen Pull Request öffnest. Die Seite [Entwicklung](https://dennis-otto.github.io/paperless-unified-search/de/development.html) erklärt den Rest: <a id="mutationstests"></a>[Mutationstests](https://dennis-otto.github.io/paperless-unified-search/de/development.html#mutationstests) · <a id="docker-end-to-end-tests"></a>[Docker-End-to-End-Tests](https://dennis-otto.github.io/paperless-unified-search/de/development.html#docker-end-to-end-tests) · [Screenshots](https://dennis-otto.github.io/paperless-unified-search/de/development.html#screenshots) · <a id="releases"></a>[Releases](https://dennis-otto.github.io/paperless-unified-search/de/development.html#releases), und die [Architektur](https://github.com/Dennis-Otto/paperless-unified-search/blob/main/docs/architecture.md), wie die App innen funktioniert.

[GOVERNANCE.md](https://github.com/Dennis-Otto/paperless-unified-search/blob/main/GOVERNANCE.md), [SUPPORT.md](https://github.com/Dennis-Otto/paperless-unified-search/blob/main/SUPPORT.md) und [CODE_OF_CONDUCT.md](https://github.com/Dennis-Otto/paperless-unified-search/blob/main/CODE_OF_CONDUCT.md) sagen auf Englisch, wie das Projekt entscheidet, welche Unterstützung du erwarten kannst und wie wir miteinander umgehen.

## Lizenz

AGPL-3.0-or-later. Siehe [LICENSE](https://github.com/Dennis-Otto/paperless-unified-search/blob/main/LICENSE).
