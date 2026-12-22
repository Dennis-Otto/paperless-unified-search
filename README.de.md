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

[Warum](#warum-paperless-unified-search) · [Was sie braucht](#voraussetzungen) · [Schnellstart](#schnellstart) · [Ausprobieren](#in-drei-minuten-ausprobieren) · [Vergleich](#wie-sie-sich-vergleicht) · [Screenshots](#screenshots) · [Fehlerbehebung](https://dennis-otto.github.io/paperless-unified-search/de/troubleshooting.html) · [FAQ](https://dennis-otto.github.io/paperless-unified-search/de/faq.html) · [Änderungen](https://github.com/Dennis-Otto/paperless-unified-search/blob/main/CHANGELOG.md)

Die [Website der Dokumentation](https://dennis-otto.github.io/paperless-unified-search/de/index.html) hat eine Seite für jede Aufgabe, auf Deutsch und auf [Englisch](https://dennis-otto.github.io/paperless-unified-search/): installieren, einrichten, suchen, Fehlerbehebung, eine FAQ und eine Referenz.

<sub>💛 Gefällt sie dir? [Bewerte sie im App Store](https://apps.nextcloud.com/apps/paperless_unified_search) oder [unterstütze ihre Entwicklung](https://github.com/sponsors/Dennis-Otto).</sub>

## Warum Paperless Unified Search

Paperless-ngx hat den Text jedes Dokuments bereits erkannt und führt einen Index seiner Wörter. Paperless Unified Search fragt diesen Index bei jeder Suche in Nextcloud, statt einen weiteren aufzubauen:

- **Kein zweiter Index, keine zweite OCR.** Kein Elasticsearch, kein zusätzlicher Container und keine Kopie des Textes in Nextcloud. Was Paperless findet, findet die Suche von Nextcloud, sobald die Datei des Dokuments in Nextcloud liegt.
- **Nextcloud entscheidet, wer was sieht.** Ein Treffer erscheint nur für jemanden, der seine Datei in Nextcloud öffnen kann, also sind die Freigaben, die du schon hast, die Berechtigungen. Niemand braucht ein Konto in Paperless.
- **Treffer öffnen sich dort, wo gearbeitet wird.** Im Viewer von Nextcloud im Browser und in den Nextcloud-Apps für iOS und Android, bereit zum Teilen, Herunterladen oder Kommentieren.
- **Neue Dokumente kommen zu dir.** Das Dashboard listet die Dokumente, die Paperless zuletzt hinzugefügt hat, für alle, die sie öffnen können, ohne Suche, eine eigene Liste hält im Blick, was eine deiner Suchen findet, etwa deine unbezahlten Rechnungen, und eine Benachrichtigung sagt dir, welche davon deine gespeicherten Suchen finden.
- **Die Suche von Paperless, keine Kopie ihrer Wörter.** Ihre Rangfolge, ihre Hervorhebungen und ihre Suchsyntax, etwa `correspondent:acme` oder `created:[2024 to 2025]`, die auch den Korrespondenten, den Typ und die Tags eines Dokuments betrachten.

## Voraussetzungen

Die App passt, wenn deine Paperless-Dokumente auch Dateien in Nextcloud sind oder es sein dürfen: Ein Treffer öffnet diese Datei. Sie braucht:

- Nextcloud 33 bis 35
- PHP 8.2 oder neuer, soweit deine Version von Nextcloud es unterstützt
- Paperless-ngx 2.16 oder neuer, 3.x eingeschlossen, das dein Nextcloud-Server erreicht, auch im lokalen Netzwerk oder in Docker
- Jedes Dokument als Datei in Nextcloud, die einem Konto gehört, dem Archiv-Konto, mit der Kennung `[P<ID>]` des Dokuments im Namen: [Paperless Sync](https://github.com/Dennis-Otto/paperless-sync) schreibt solche Dateien, und [jede andere Synchronisierung](#funktioniert-mit-jeder-synchronisierung) kann es. Ohne sie zeigt die Suche keine Paperless-Dokumente.
- Einen Administrator von Nextcloud für die Einrichtung. Niemand braucht ein Konto in Paperless, um dessen Dokumente zu finden.

Die [Kompatibilität](https://dennis-otto.github.io/paperless-unified-search/de/reference.html#kompatibilität) sagt, welche Versionen die Tests abdecken.

<!-- --8<-- [start:two-apps] -->

Zwei Apps, ein Archiv: [Paperless Sync](https://github.com/Dennis-Otto/paperless-sync) schreibt jedes Dokument von Paperless-ngx als Datei eines Nextcloud-Kontos, des Archiv-Kontos, mit der Kennung `[P<ID>]` im Namen. Paperless Unified Search fragt Paperless nach den Dokumenten, die zu einer Suche passen, und zeigt jedes allen, die seine Datei öffnen können.

<picture>
  <source media="(prefers-color-scheme: dark)" srcset="docs/images/diagrams/two-apps-one-archive.de.dark.svg">
  <img src="docs/images/diagrams/two-apps-one-archive.de.svg" alt="Zwei Apps, ein Archiv: Paperless Sync schreibt jedes Dokument von Paperless-ngx als Datei des Archiv-Kontos paperless, mit der Kennung des Dokuments im Namen, etwa Rechnung [P412].pdf. Das Archiv-Konto teilt sein Archiv nur lesend mit jamie. Sucht jamie, fragt Paperless Unified Search Paperless-ngx, findet die Datei von Dokument 412 an ihrer Kennung und zeigt jamie das Dokument, weil jamie diese Datei öffnen kann; der Treffer öffnet die Datei in Nextcloud.">
</picture>

<!-- --8<-- [end:two-apps] -->

Paperless Sync ist der Begleiter, keine Pflicht: [Jede Synchronisierung](#funktioniert-mit-jeder-synchronisierung), die die Dateien mit ihrer Kennung in das Archiv-Konto schreibt, funktioniert ebenso, auch die eigenen Dateinamen von Paperless-ngx.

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
5. **Suche** in Nextcloud, schalte **Verbundene Dienste durchsuchen** ein und sieh unter **Paperless-Dokumente** nach. Du siehst jedes Dokument, dessen Datei du öffnen kannst.

<picture>
  <source media="(prefers-color-scheme: dark)" srcset="docs/images/diagrams/setting-up-the-search.de.dark.svg">
  <img src="docs/images/diagrams/setting-up-the-search.de.svg" alt="Die Suche einrichten: Installiere die App. Gib in den Administrationseinstellungen von Nextcloud die URL und das Archiv-Konto ein, und wähle Paperless läuft in meinem lokalen Netzwerk, wenn Nextcloud Paperless unter einer solchen Adresse erreicht. Verbinde dann ein Paperless-Konto, das nur lesen darf: Lass die Einstellungen es mit dem Token eines Superusers von Paperless anlegen, das nicht gespeichert wird, mit Suchkonto anlegen und speichern; oder lege das Konto und sein API-Token in Paperless-ngx an, gib das Token ein und wähle Verbindung testen und speichern. Antwortet Paperless, sind die Einstellungen gespeichert; sonst wird nichts gespeichert, und die Meldung sagt, was zu korrigieren ist. Das Archiv-Konto teilt sein Archiv nur lesend mit den Benutzern, die seine Dokumente finden dürfen, und sie finden sie unter Paperless-Dokumente in der Suche von Nextcloud, mit eingeschaltetem Verbundene Dienste durchsuchen.">
</picture>

<!-- --8<-- [end:quick-start] -->

Der dritte Schritt dauert Sekunden, und **Suche ausprobieren** zeigt sofort, dass er geklappt hat:

<picture>
  <source media="(prefers-color-scheme: dark)" srcset="docs/images/setup-dark.gif">
  <img src="docs/images/setup.gif" alt="Wohin die Einrichtung führt, in den Einstellungen der App: Suche ausprobieren listet die drei Dokumente auf, die Paperless für invoice findet, jedes für jamie sichtbar. Dann die Einrichtung von Anfang an, im leeren Formular: Die URL http://paperless.lan:8080 wird getippt, Paperless läuft in meinem lokalen Netzwerk wird ausgewählt, das API-Token wird eingefügt und erscheint als Punkte, und das Archiv-Konto paperless wird getippt. Verbindung testen und speichern antwortet Connection successful. Settings saved. Zuletzt listet Suche ausprobieren für invoice als Benutzer jamie die Stromrechnung, die Verlängerung der Hausratversicherung und die Internetrechnung auf.">
</picture>

<sub>Aufgenommen mit `bash scripts/screenshots.sh`, mit dem Ersatz für Paperless aus den End-to-End-Tests und seinem Token.</sub>

[Konfiguration](#konfiguration) und [Verwendung](#verwendung) haben die Details, und [occ](#mit-occ-einrichten-und-prüfen) richtet die App ohne Browser ein.

Keine Paperless-Dokumente in der Suche, oder ein Test der Verbindung, der fehlschlägt? Die [Fehlerbehebung](https://dennis-otto.github.io/paperless-unified-search/de/troubleshooting.html) findet die Ursache Schritt für Schritt, und die [FAQ](https://dennis-otto.github.io/paperless-unified-search/de/faq.html) beantwortet die häufigen Fragen.

## In drei Minuten ausprobieren

<!-- --8<-- [start:try-it] -->

Ein Befehl startet ein echtes Paperless-ngx und ein echtes Nextcloud in Docker auf deinem eigenen Rechner, mit fünf synthetischen Dokumenten, eingerichtetem [Paperless Sync](https://github.com/Dennis-Otto/paperless-sync) und dieser App, und endet mit einer Suche, die die Dokumente findet. Dein eigenes Nextcloud und Paperless bleiben unberührt:

```sh
git clone https://github.com/Dennis-Otto/paperless-unified-search.git
cd paperless-unified-search
bash demo/seed.sh
```

Er braucht Docker mit Compose und Bash, unter Windows Git Bash, und erzeugt die Passwörter der Demo auf deinem Rechner. Beide Weboberflächen lauschen nur auf 127.0.0.1. Sobald das Skript die Konten ausgibt, melde dich als `jamie` unter <http://localhost:8180> an und suche nach *invoice*: Die Verlängerung der Hausratversicherung ist unter den Treffern, weil ihr Text „invoice“ sagt, ihr Titel aber nicht. [Die Anleitung der Demo](https://github.com/Dennis-Otto/paperless-unified-search/blob/main/demo/README.md) sagt, was du noch ausprobieren kannst und wie du sie wieder entfernst.

<picture>
  <source media="(prefers-color-scheme: dark)" srcset="docs/images/diagrams/what-the-demo-sets-up.de.dark.svg">
  <img src="docs/images/diagrams/what-the-demo-sets-up.de.svg" alt="Was die Demo einrichtet: Du startest bash demo/seed.sh. Das Skript erzeugt den geheimen Schlüssel von Paperless und die Passwörter der Demo in demo/.env und startet Paperless-ngx mit Redis und Nextcloud mit seinen Hintergrundjobs in Docker, nur auf 127.0.0.1. Paperless liest fünf synthetische Briefe ein. Paperless Sync, ein festgelegtes, signiertes Release, schreibt jeden in die Dateien des Archiv-Kontos paperless, das das Archiv nur lesend mit jamie teilt. occ paperless_unified_search:setup verbindet die App mit Paperless, mit dem API-Token über eine Pipe. Eine Suche als jamie nach invoice zeigt drei Paperless-Dokumente, und das Skript nennt die Adressen und die Konten zum Anmelden.">
</picture>

![Die Demo bei der Arbeit, als jamie: das Archiv, das Paperless Sync in Nextcloud geschrieben hat, eine Suche nach „invoice“ und unter den Dateien die Paperless-Dokumente, die beiden Rechnungen und die Verlängerung der Hausratversicherung, deren Text „invoice“ sagt. Die Verlängerung öffnet sich im Viewer von Nextcloud.](https://github.com/Dennis-Otto/paperless-unified-search/raw/main/screenshots/demo-search-and-open.gif)

<sub>Aufgenommen aus dem echten Paperless-ngx und Nextcloud der Demo, mit `bash scripts/screenshots.sh --demo`.</sub>

<!-- --8<-- [end:try-it] -->

## Wie sie sich vergleicht

<!-- --8<-- [start:comparison] -->

Die Tabelle stellt sie neben die anderen Wege, Paperless-Dokumente aus Nextcloud heraus zu finden, Stand Dezember 2026. Jeder Weg außer der Weboberfläche von Paperless braucht die Dokumente als Dateien in Nextcloud, etwa die von Paperless Sync.

| | Durchsucht den OCR-Text | Die Freigaben von Nextcloud entscheiden, wer einen Treffer sieht | Öffnet im Viewer und in den Mobil-Apps von Nextcloud | Zusätzliche Infrastruktur | Führt einen zweiten Index |
| --- | --- | --- | --- | --- | --- |
| **Paperless Unified Search** | **Ja, im Index von Paperless** | **Ja** | **Ja** | **Keine** | **Nein** |
| [Full text search](https://apps.nextcloud.com/apps/fulltextsearch) mit Elasticsearch | Nur in Dateien mit Textebene | Ja | Ja | Ein Elasticsearch-Server | Ja |
| [Workflow OCR](https://apps.nextcloud.com/apps/workflow_ocr) | Keine eigene Suche: fügt eine Textebene für eine andere Suche hinzu | — | — | OCRmyPDF oder sein Backend-Container | Nein, aber die Suche, die es speist |
| [Paperless integration](https://apps.nextcloud.com/apps/integration_paperless) | Keine Suche: schickt Dateien an Paperless | — | — | Keine | Nein |
| [Context Chat](https://apps.nextcloud.com/apps/context_chat) | Nur in Dateien mit Textebene, als Antworten auf Fragen | Ja | Seine Antworten verlinken die Dateien | AppAPI, sein Backend-Container und ein Sprachmodell | Ja, aus Vektoren |
| [Findling](https://apps.nextcloud.com/apps/findling) | Ja, mit eigener OCR | Ja | Ja | AppAPI und sein Backend-Container | Ja, aus Wörtern und aus Vektoren |
| Die Weboberfläche von Paperless-ngx | Ja | Nein: Konten und Berechtigungen von Paperless | Nein: Dokumente öffnen sich in Paperless | Keine | Nein |

<!-- --8<-- [end:comparison] -->

Der [Vergleich](docs/compare.de.md) erklärt jede davon und wann eine andere die bessere Wahl ist.

## Screenshots

Die Screenshots zeigen Nextcloud auf Englisch, ein dunkles Design die meisten in Dunkel.

### Paperless-Treffer in der globalen Suche von Nextcloud

<picture>
  <source media="(prefers-color-scheme: dark)" srcset="https://github.com/Dennis-Otto/paperless-unified-search/raw/main/screenshots/01-unified-search-dark.png">
  <img alt="Paperless-OCR-Treffer in der globalen Suche von Nextcloud" src="https://github.com/Dennis-Otto/paperless-unified-search/raw/main/screenshots/01-unified-search.png">
</picture>

### Ein Treffer im PDF-Viewer von Nextcloud

<picture>
  <source media="(prefers-color-scheme: dark)" srcset="https://github.com/Dennis-Otto/paperless-unified-search/raw/main/screenshots/02-nextcloud-pdf-viewer-dark.png">
  <img alt="Ein synchronisiertes Paperless-Dokument, geöffnet im PDF-Viewer von Nextcloud" src="https://github.com/Dennis-Otto/paperless-unified-search/raw/main/screenshots/02-nextcloud-pdf-viewer.png">
</picture>

### Paperless-Treffer nach Datum eingegrenzt

<picture>
  <source media="(prefers-color-scheme: dark)" srcset="https://github.com/Dennis-Otto/paperless-unified-search/raw/main/screenshots/12-date-filter-dark.png">
  <img alt="Die Suche nach invoice mit eingeschaltetem Schalter Verbundene Dienste durchsuchen und dem Datumsfilter auf dem eigenen Bereich vom 7/1/2026 bis zum 7/31/2026: Paperless-Dokumente listet die Verlängerung der Hausratversicherung vom Jul 21, 2026 und die Internetrechnung vom Jul 3, 2026, aber nicht die Stromrechnung vom August, und Dateien findet keine der Dateien, die später hinzugefügt wurden" src="https://github.com/Dennis-Otto/paperless-unified-search/raw/main/screenshots/12-date-filter.png">
</picture>

Ein eigener Bereich im Datumsfilter behält die Dokumente, die Paperless darin datiert, hier Juli 2026, in der gefilterten Liste von Nextcloud. *Dateien* filtert nach dem Tag, an dem sich eine Datei zuletzt geändert hat, und findet darum keine der Dateien der Demo, die später hinzugefügt wurden. [Treffer nach Datum eingrenzen](#treffer-nach-datum-eingrenzen) erklärt den Filter.

### Auf dem Smartphone

<p>
  <img alt="Paperless-Treffer in der globalen Suche von Nextcloud auf einem Smartphone" src="https://github.com/Dennis-Otto/paperless-unified-search/raw/main/screenshots/04-mobile-search.png" width="320">
  <img alt="Die Stromrechnung, geöffnet im Viewer von Nextcloud auf einem Smartphone" src="https://github.com/Dennis-Otto/paperless-unified-search/raw/main/screenshots/05-mobile-viewer.png" width="320">
</p>

Nextcloud im Browser eines Smartphones. Die Nextcloud-Apps für iOS und Android öffnen einen Treffer in ihrem eigenen Viewer.

### Paperless-Dokumente im Smart Picker

<picture>
  <source media="(prefers-color-scheme: dark)" srcset="https://github.com/Dennis-Otto/paperless-unified-search/raw/main/screenshots/07-smart-picker-dark.png">
  <img alt="Der Smart Picker in einer Notiz von Text: Unter Paperless-Dokumente listet die Suche nach invoice die Stromrechnung, die Verlängerung der Hausratversicherung und die Internetrechnung" src="https://github.com/Dennis-Otto/paperless-unified-search/raw/main/screenshots/07-smart-picker.png">
</picture>

<picture>
  <source media="(prefers-color-scheme: dark)" srcset="https://github.com/Dennis-Otto/paperless-unified-search/raw/main/screenshots/08-smart-picker-link-dark.png">
  <img alt="Die Notiz von Text, nachdem die Stromrechnung gewählt wurde: Der eingefügte Link zeigt das PDF der Rechnung" src="https://github.com/Dennis-Otto/paperless-unified-search/raw/main/screenshots/08-smart-picker-link.png">
</picture>

Tippe `/` in einer Notiz von Text und wähle *Paperless-Dokumente*: Der Picker findet die Dokumente an ihrem Text und fügt den Link auf die gewählte Datei ein, den Text allen, die sie öffnen können, als die Datei selbst zeigt.

### Die neuesten Dokumente auf dem Dashboard

<picture>
  <source media="(prefers-color-scheme: dark)" srcset="https://github.com/Dennis-Otto/paperless-unified-search/raw/main/screenshots/11-dashboard-dark.png">
  <img alt="Das Dashboard von Jamie mit dem Widget Neu in Paperless: die Inspektion des Autos, die Stromrechnung, die Verlängerung der Hausratversicherung, die Internetrechnung und der Grundsteuerbescheid, die neuesten zuerst, jedes mit dem Symbol seiner PDF-Datei und einer Zeile mit dem Tag, an dem Paperless es hinzugefügt hat, seinem Korrespondenten, seinem Typ und seinen Tags, etwa Sep 3, 2026 · Example Motors · Receipt · warranty; daneben Unpaid bills" src="https://github.com/Dennis-Otto/paperless-unified-search/raw/main/screenshots/11-dashboard.png">
</picture>

*Neu in Paperless* auf dem Dashboard von Nextcloud listet die Dokumente, die Paperless zuletzt hinzugefügt hat und die du öffnen kannst, ohne Suche.

### Paperless in jeder deiner Suchen

<picture>
  <source media="(prefers-color-scheme: dark)" srcset="https://github.com/Dennis-Otto/paperless-unified-search/raw/main/screenshots/13-personal-settings-dark.png">
  <img alt="Der Abschnitt Paperless der persönlichen Einstellungen von Jamie: oben die Tags, deren Dokumente Jamie finden darf, darunter Meine Paperless-Dokumente immer durchsuchen, ausgewählt und gespeichert, und Benachrichtige mich über neue Dokumente mit zwei gespeicherten Suchen" src="https://github.com/Dennis-Otto/paperless-unified-search/raw/main/screenshots/13-personal-settings.png">
</picture>

Mit **Meine Paperless-Dokumente immer durchsuchen** in den persönlichen Einstellungen bezieht jede deiner Suchen Paperless ohne den Schalter *Verbundene Dienste durchsuchen* ein, den Nextcloud auf jeder Seite, die lädt, ausschaltet.

### Über neue Dokumente benachrichtigt

<picture>
  <source media="(prefers-color-scheme: dark)" srcset="https://github.com/Dennis-Otto/paperless-unified-search/raw/main/screenshots/18-notification-dark.png">
  <img alt="Die Benachrichtigungen von Jamie: 2 neue Dokumente in Paperless, mit ihren Titeln, Water bill - October 2026 und Tax assessment 2025" src="https://github.com/Dennis-Otto/paperless-unified-search/raw/main/screenshots/18-notification.png">
</picture>

Nextcloud sagt dir Bescheid, wenn Paperless ein Dokument hinzufügt, das du in denselben Einstellungen gewünscht hast, jedes oder nur die, die deine gespeicherten Suchen finden, sobald du seine Datei öffnen kannst.

### Das Archiv, nur lesend geteilt

<picture>
  <source media="(prefers-color-scheme: dark)" srcset="https://github.com/Dennis-Otto/paperless-unified-search/raw/main/screenshots/10-share-read-only-dark.png">
  <img alt="Der Reiter Teilen des Ordners Paperless des Archiv-Kontos in Dateien: Der Ordner ist mit Jamie Example geteilt, nur anzeigen" src="https://github.com/Dennis-Otto/paperless-unified-search/raw/main/screenshots/10-share-read-only.png">
</picture>

Das Archiv-Konto teilt seinen Ordner *Paperless* mit *Nur anzeigen*, und Jamie findet seine Dokumente. Die Freigaben entscheiden, wer welches Dokument sieht: Niemand braucht ein Konto in Paperless.

### Die Einstellungen für Administratoren

<picture>
  <source media="(prefers-color-scheme: dark)" srcset="https://github.com/Dennis-Otto/paperless-unified-search/raw/main/screenshots/03-admin-settings-dark.png">
  <img alt="Die Administrationseinstellungen von Paperless Unified Search in Nextcloud" src="https://github.com/Dennis-Otto/paperless-unified-search/raw/main/screenshots/03-admin-settings.png">
</picture>

Ein Administrator verbindet Paperless einmal, für alle Benutzer. Der Test der Verbindung sagt in einem Satz, was zu korrigieren ist, wenn er fehlschlägt.

### Probleme der Suche

<picture>
  <source media="(prefers-color-scheme: dark)" srcset="https://github.com/Dennis-Otto/paperless-unified-search/raw/main/screenshots/06-search-problems-dark.png">
  <img alt="Der Verlauf der Probleme der Suche in den Einstellungen: eine fehlgeschlagene Suche, zwei Anfragen, die erst ihr zweiter Versuch beantwortet hat, und die letzten davon mit ihren Fehlern" src="https://github.com/Dennis-Otto/paperless-unified-search/raw/main/screenshots/06-search-problems.png">
</picture>

Das Ende der Einstellungen zählt die fehlgeschlagenen Suchen und die Anfragen, die erst ihr zweiter Versuch beantwortet hat, und listet die letzten davon mit ihren Fehlern auf, auch wenn der Hoster das Protokoll von Nextcloud vor Administratoren verbirgt.

<p>
  <img alt="Die Einstellungen auf einem Smartphone bei den Problemen der Suche: die Zahlen und darunter die letzten Probleme als Karten, jede mit der Zeit, dem Ereignis, dem Schritt, dem Fehler und der Dauer" src="https://github.com/Dennis-Otto/paperless-unified-search/raw/main/screenshots/09-admin-settings-mobile.png" width="320">
</p>

Auf einem Smartphone passen die Einstellungen auf den Bildschirm, und jedes Problem der Suche ist eine Karte, deren Zeilen nennen, was sie zeigen.

### Suche ausprobieren

<picture>
  <source media="(prefers-color-scheme: dark)" srcset="https://github.com/Dennis-Otto/paperless-unified-search/raw/main/screenshots/10-try-a-search-dark.png">
  <img alt="Suche ausprobieren in den Einstellungen: Der Administrator sucht als Konto e2e-admin nach invoice, und eine Tabelle listet die drei Dokumente, die Paperless zuerst einordnet, mit ihren IDs, Titeln und Tags, die Stromrechnung angezeigt, die Verlängerung der Versicherung und die Internetrechnung nicht mit diesem Konto geteilt, über den Gründen, warum ein Dokument nicht angezeigt wird" src="https://github.com/Dennis-Otto/paperless-unified-search/raw/main/screenshots/10-try-a-search.png">
</picture>

*Suche ausprobieren* am Ende der Einstellungen beantwortet die häufigste Frage, „Warum sehe ich dieses Dokument nicht?“, ohne Shell: Es durchsucht Paperless als ein Benutzer und nennt für jedes Dokument, ob es ihm angezeigt wird und wenn nicht, warum.

<!-- --8<-- [start:how-it-works] -->

## So funktioniert es

<picture>
  <source media="(prefers-color-scheme: dark)" srcset="docs/images/diagrams/how-a-search-finds-its-documents.de.dark.svg">
  <img src="docs/images/diagrams/how-a-search-finds-its-documents.de.svg" alt="Wie eine Suche ihre Dokumente findet: Die Suche von Nextcloud schickt den Begriff, etwa Rechnung, an Paperless Unified Search, das den OCR-Text in Paperless-ngx durchsucht. Paperless antwortet mit den passenden Dokumenten, etwa Dokument 412. Die App sucht unter den Dateien, die der suchende Benutzer öffnen kann, eine Datei des Archiv-Kontos mit der Kennung [P412] im Namen. Mit einer solchen Datei ist Dokument 412 ein Treffer, der die Datei in Nextcloud öffnet; ohne sie bleibt es weg.">
</picture>

1. Die Suche von Nextcloud gibt den Begriff an die App, die Paperless-ngx nach den passenden Dokumenten fragt.
2. Paperless antwortet aus seinem eigenen OCR- und Volltextindex, nur mit dem, was ein Treffer zeigt: nicht dem ganzen Text eines Dokuments, nur dem Ausschnitt um den Begriff.
3. Zu jedem Dokument sucht die App eine Datei des Archiv-Kontos, deren Name seine Kennung `[P<ID>]` enthält, etwa `[P123]`. Das Archiv-Konto ist das, dem die synchronisierten Dateien gehören: das Konto von Paperless Sync oder das der Einstellungen.
4. Ein Dokument erscheint nur, wenn der Benutzer diese Datei öffnen kann und nur lesen darf: als das Archiv-Konto selbst oder über eine Freigabe nur zum Lesen. Eine Datei eines anderen Kontos mit der Kennung im Namen steht für kein Dokument. Ebenso wenig steht eine dafür, die der Benutzer ändern darf, oder eine in einem Ordner, in den er Dateien legen darf: Er könnte ihr die Kennung gegeben haben.
5. Stehen Dokumente vorn, die der Benutzer nicht öffnen kann, fragt die App Paperless nach weiteren Seiten mit 25 Dokumenten, bis zu vier je Suche, oder bis zu zwanzig, solange sie noch keinen Treffer gefunden hat. **Weitere Ergebnisse laden** folgt nur, wenn ein weiterer Treffer wartet, den der Benutzer öffnen darf, also verraten die Treffer nichts über die Dokumente anderer.
6. Jeder Treffer zeigt die Vorschau seiner Datei oder das Symbol ihres Typs und unter seinem Titel das Datum des Dokuments in der Sprache des Benutzers, seinen Korrespondenten, seinen Typ, bis zu zwei seiner Tags und die Wörter um den Begriff, wie [Was ein Treffer zeigt](https://dennis-otto.github.io/paperless-unified-search/de/usage.html#was-ein-treffer-zeigt) beschreibt.
7. Ein Klick auf einen Treffer öffnet die Datei in Nextcloud, nicht in Paperless: im Viewer des Browsers oder in den Viewern der offiziellen Apps für iOS und Android.

Wer Dokument 412 sieht, wenn `paperless` das Archiv-Konto ist und sein Archiv nur lesend mit `jamie` und mit Schreibrecht mit `alex` geteilt hat:

<picture>
  <source media="(prefers-color-scheme: dark)" srcset="docs/images/diagrams/who-sees-document-412.de.dark.svg">
  <img src="docs/images/diagrams/who-sees-document-412.de.svg" alt="Wer Dokument 412 sieht: Dem Archiv-Konto paperless gehört die Datei Rechnung [P412].pdf, und es sieht Dokument 412. Es teilt die Datei nur lesend mit jamie, und jamie sieht Dokument 412 ebenfalls. Es teilt die Datei mit alex mit Schreibrecht, also könnte alex sie so benannt haben und sieht kein Dokument. sam hat eine eigene Datei namens Kopie [P412].pdf; sie ist keine Datei des Archiv-Kontos, also sieht sam kein Dokument.">
</picture>

Diese App synchronisiert selbst keine Dokumente. Das macht die Begleit-App [Paperless Sync](https://github.com/Dennis-Otto/paperless-sync), und [jede andere Synchronisierung](#funktioniert-mit-jeder-synchronisierung), die die Kennung in die Dateinamen schreibt, funktioniert ebenso.

<!-- --8<-- [end:how-it-works] -->

## Funktioniert mit jeder Synchronisierung

Die App braucht die Dokumente als Dateien, keine bestimmte Synchronisierung. [Paperless Sync](https://github.com/Dennis-Otto/paperless-sync) ist der einfachste Weg; die Dateinamen von Paperless selbst zusammen mit rclone, dem Desktop-Client von Nextcloud oder einem externen Speicher funktionieren ebenso.

<details>
<summary><b>Eine andere Synchronisierung, einen Teamordner oder ein Archiv je Benutzer einrichten</b></summary>

<!-- --8<-- [start:any-sync] -->

Die Suche braucht eines von einer Synchronisierung: jedes Dokument von Paperless-ngx als Datei des Archiv-Kontos in Nextcloud, mit der Kennung `[P<ID>]` des Dokuments im Namen der Datei. [Paperless Sync](https://github.com/Dennis-Otto/paperless-sync) schreibt solche Dateien, mit Ordnern nach Korrespondent, Typ und Jahr, und das kann jeder andere Weg auch:

1. **Lass Paperless die Kennung in seine Dateinamen schreiben.** Das [Format der Dateinamen](https://docs.paperless-ngx.com/advanced_usage/#file-name-handling) von Paperless hat den Platzhalter `{{ doc_pk }}`, die ID des Dokuments. In der Umgebung von Paperless, etwa seiner `docker-compose.env`:

    ```text
    PAPERLESS_FILENAME_FORMAT={{ created_year }}/{{ correspondent }}/{{ title }} [P{{ doc_pk }}]
    ```

    Paperless speichert Dokument 412 dann als `2026/ACME/Invoice [P412].pdf`. Sein Befehl [`document_renamer`](https://docs.paperless-ngx.com/administration/#renamer) benennt die Dokumente um, die es schon hat, und jeder [Speicherpfad](https://docs.paperless-ngx.com/advanced_usage/#storage-paths) von Paperless braucht die Kennung ebenfalls.

2. **Kopiere die Dateien in das Archiv-Konto, in eine Richtung, von Paperless nach Nextcloud.** Der Ordner `media/documents/archive` von Paperless enthält die PDFs mit ihrem erkannten Text, `media/documents/originals` die Dateien, wie sie eingegangen sind.

    - **rclone** oder ein anderer WebDAV-Client, mit einem Timer oder in einem Container neben Paperless, mit einem [App-Passwort](https://docs.nextcloud.com/server/latest/user_manual/en/session_management.html#managing-devices) des Archiv-Kontos `paperless`:

        ```sh
        rclone config create nextcloud webdav vendor=nextcloud \
          url=https://cloud.example.com/remote.php/dav/files/paperless/ \
          user=paperless pass=app-password --obscure
        rclone sync /path/to/paperless/media/documents/archive nextcloud:Paperless
        ```

    - **Der Desktop-Client von Nextcloud**, angemeldet als Archiv-Konto, auf einer Kopie des Ordners statt auf dem Ordner selbst: Er synchronisiert in beide Richtungen, und Paperless verliert eine Datei aus den Augen, die in seinem Medienordner verschoben oder gelöscht wird.
    - **Ein externer Speicher** mit den Dateien, nur für das Archiv-Konto eingebunden und von dort geteilt. Eine Einbindung lässt sich erst teilen, wenn in ihren Optionen **Teilen aktivieren** eingeschaltet ist, hinter dem Zahnrad des Speichers unter *Externer Speicher* in den Administrationseinstellungen. Die Suche von Nextcloud findet nur die Dateien, die es gescannt hat, also lass einen Timer `occ files:scan` für den Speicher ausführen. Auf einem Speicher, der für alle Benutzer eingebunden ist, gehören jedem Benutzer die Dateien, die er dort sieht, und eine solche Datei steht für kein Dokument, außer du vertraust dem Speicher, wie der nächste Punkt sagt.
    - **Ein Teamordner, oder ein externer Speicher, der für mehrere Benutzer oder Gruppen eingebunden ist.** Eine solche Einbindung hat kein eigenes Konto: Nextcloud nennt jeden Benutzer, der dort eine Datei sieht, als ihren Besitzer, daher kann das Archiv-Konto sie nicht benennen. Vertraue ihr mit `occ paperless_unified_search:trusted-mounts team:3 external:7`, und eine Datei dort steht für ihr Dokument, für jeden Benutzer, der sie dort nur lesen darf.
        - `occ groupfolders:list` zeigt die ID eines Teamordners, `occ files_external:list` die Mount-ID eines externen Speichers.
        - Ein Benutzer, der dort eine Datei ändern oder Dateien in ihren Ordner legen darf, sieht keines ihrer Dokumente, denn er hätte einer Datei jede Kennung geben können. Vertraue also nur einer Einbindung, die niemand außer der Synchronisierung beschreibt, auch außerhalb von Nextcloud.
        - Ein externer Speicher, den ein Benutzer in seinen persönlichen Einstellungen hinzufügt, zählt nie, und auch keine Datei, die ein Benutzer aus der Einbindung heraus teilt.
        - Das Archiv-Konto bleibt: Nenne das Konto, das das Archiv schreibt, etwa das von Paperless Sync, und lass es die Einbindung ebenfalls sehen. Die Benachrichtigungen über neue Dokumente warten, bis es die Datei eines Dokuments sieht.

3. **Teile das Archiv nur lesend** mit den Benutzern, die seine Dokumente finden dürfen, und gib das Archiv-Konto in den Einstellungen ein, wie in der [Konfiguration](#konfiguration).

**Paperless Sync mit einem Archiv für jeden Benutzer.** Mit **Wer die Dokumente erhält** auf **Jeder Benutzer, die ihm in Paperless gehören** schreibt Paperless Sync die Dokumente jedes Benutzers stattdessen in dessen eigene Dateien, und die Suche zeigt auch diese. Eine Datei des Benutzers, dem Paperless Sync den Eigentümer eines Dokuments gibt, steht für dieses Dokument, neben den Dateien des Archiv-Kontos; eine Datei, die nach einem Dokument eines anderen Eigentümers umbenannt ist, steht für keines.

- Das Konto des API-Tokens braucht dann **Anzeigen** für **Benutzer** (*User*), um die Benutzernamen der Eigentümer zu erfahren.
- Mit **Jeder Benutzer, die ihm in Paperless gehören oder die er ansehen darf** zählen die Dateien der Eigentümer ebenso, aber nicht die Kopien für die Benutzer, die ein Dokument nur ansehen dürfen: Ein solcher Benutzer findet es über eine Datei seines Eigentümers oder des Archiv-Kontos, die mit ihm geteilt ist. Die Einstellungen, `occ paperless_unified_search:check` und die Übersicht sagen es, mit dem, [was du tun kannst](https://dennis-otto.github.io/paperless-unified-search/de/troubleshooting.html#paperless-sync-gibt-jedem-benutzer-ein-eigenes-archiv).

<!-- --8<-- [end:any-sync] -->

</details>

### Tags, die ein Benutzer sehen darf

Mit Paperless Sync 1.9.0 oder neuer kann ein Administrator einen Benutzer nur die Dokumente mit bestimmten Tags von Paperless sehen lassen. Die Suche folgt derselben Einstellung.

<details>
<summary><b>Wie die Tags entscheiden, was ein Benutzer findet</b></summary>

<!-- --8<-- [start:user-tags] -->

Seit seiner Version 1.9.0 kann Paperless Sync einen Benutzer nur die Dokumente mit bestimmten Tags von Paperless sehen lassen: Seine Einstellung **Tags, die ein Benutzer sehen darf** nimmt für jeden solchen Benutzer eine Zeile, etwa `katja = Katja, Household`. Die Suche liest dieselben Zeilen, so stellt der Administrator sie an einer Stelle ein, und zeigt einem solchen Benutzer nur die Dokumente, die in Paperless mindestens einen seiner Tags tragen, gleich in welcher Schreibweise, in der Suche, im Smart Picker, auf dem Dashboard und in den Benachrichtigungen:

- Es entscheiden die Tags, die Paperless mit jedem Dokument schickt, nie eine Datei: Eine Freigabe des Archivs, die dem Benutzer mehr zeigt und früher von Hand angelegt wurde, ändert nichts, und eine eigene Datei, die nach einem anderen Dokument umbenannt ist, ebenso wenig. Paperless Sync listet solche Freigaben in seinen Einstellungen, damit du sie entfernen kannst.
- Seine eigenen Kopien, die Paperless Sync schreibt, solange das Archiv-Konto dessen Zielbenutzer ist, stehen für die Dokumente mit seinen Tags, ebenso wie die Dateien des Archiv-Kontos, die nur lesend mit ihm geteilt sind.
- Ein Benutzer ohne Zeile, etwa du als Administrator, und jede Installation ohne Paperless Sync sieht, was er bisher sah.
- Ein in Paperless entfernter Tag verbirgt sein Dokument mit der nächsten Suche vor dem Benutzer. Solange Paperless keinen seiner Tags hat, nach einem Tippfehler oder einer Umbenennung, oder das Konto des API-Tokens keine Tags ansehen darf, findet ein solcher Benutzer gar kein Dokument, nie jedes.

Die Administrationseinstellungen listen die Benutzer mit Tags unter dem Archiv-Konto, und **Suche ausprobieren** und `occ paperless_unified_search:search --explain` nennen ein Dokument ohne einen seiner Tags *Nicht unter den Tags, die katja sehen darf* (`not tagged`).

Der Benutzer liest es auch selbst: Der Abschnitt **Paperless** seiner persönlichen Einstellungen beginnt mit *Dein Administrator lässt dich nur die Dokumente finden, die in Paperless eines dieser Tags haben: Katja, Household.* und zeigt sich einem solchen Benutzer auch, wenn du Benutzern keine seiner Einstellungen zur Wahl lässt, damit eine Suche, die für ein anderes Dokument leer bleibt, nicht kaputt wirkt.

<picture>
  <source media="(prefers-color-scheme: dark)" srcset="docs/images/diagrams/what-a-user-with-tags-sees.de.dark.svg">
  <img src="docs/images/diagrams/what-a-user-with-tags-sees.de.svg" alt="Was ein Benutzer mit Tags sieht: Paperless Sync lässt katja nur die Dokumente mit dem Tag Katja sehen. katja sucht nach Rechnung, und die Suche fragt Paperless nur nach den Dokumenten mit diesem Tag. Sie prüft die Tags jedes Dokuments, das zurückkommt: Ein Dokument ohne den Tag Katja bleibt verborgen, nicht unter ihren Tags, auch wenn eine Freigabe des Archivs katja seine Datei zeigt. Ein Dokument mit dem Tag erscheint, wenn katja seine Datei öffnen kann, ihre eigene Kopie, die Paperless Sync schreibt, oder eine Datei des Archiv-Kontos, die nur lesend mit ihr geteilt ist, und bleibt sonst ohne Datei verborgen. Ein Benutzer ohne Zeile, etwa der Administrator, sieht wie bisher jedes Dokument.">
</picture>

<!-- --8<-- [end:user-tags] -->

</details>

## Konfiguration

Der [Schnellstart](#schnellstart) verbindet die App. Das hier sind alle ihre Einstellungen, mit dem, was jede bewirkt.

<details>
<summary><b>Jede Einstellung, Schritt für Schritt</b></summary>

<!-- --8<-- [start:configuration] -->

Die Einstellungen können das Paperless-Konto der Schritte 1 und 2 selbst anlegen: Öffne unter dem Token **Noch kein Token? Lege das Suchkonto in Paperless an**, gib das API-Token eines Superusers von Paperless ein, das nur dazu dient und nie gespeichert wird, und wähle **Suchkonto anlegen und speichern** statt Schritt 10. [Mit einem Klick](https://dennis-otto.github.io/paperless-unified-search/de/configure.html#mit-einem-klick) sagt, was es in Paperless ändert.

1. Lege ein eigenes Paperless-Konto an, weder **Superuser** noch **Admin**, das nur ansehen darf: Gib ihm **Anzeigen** (*View*) für **Dokument** (*Document*), **Korrespondent** (*Correspondent*), **Dokumenttyp** (*DocumentType*), **Tag** (*Tag*), **Notiz** (*Note*) und **UI-Einstellungen** (*UISettings*), und auch für **Benutzer** (*User*), wenn Paperless Sync jedem Benutzer die Dokumente gibt, die ihm gehören. [Was jede Berechtigung der Suche gibt](https://dennis-otto.github.io/paperless-unified-search/de/configure.html#was-jede-berechtigung-der-suche-gibt) erklärt jede. Lass es auch die Dokumente, Korrespondenten, Typen und Tags ansehen, die einem anderen Benutzer gehören, etwa einem Administrator, der sie anlegt; [Ein Paperless-Konto für die Suche](https://dennis-otto.github.io/paperless-unified-search/de/configure.html#ein-paperless-konto-für-die-suche) zeigt jeden Schritt in Paperless, mit einem Workflow, der es für jedes neue Dokument erledigt.

    <picture>
      <source media="(prefers-color-scheme: dark)" srcset="https://github.com/Dennis-Otto/paperless-unified-search/raw/main/screenshots/14-paperless-account-dark.png">
      <img alt="Der Dialog Edit user account von Paperless-ngx für den Benutzer nextcloud: aktiv, weder Admin noch Superuser, in keiner Gruppe, und in der Tabelle der Berechtigungen nur View für Document, Correspondent, DocumentType, Tag, Note und UISettings" src="https://github.com/Dennis-Otto/paperless-unified-search/raw/main/screenshots/14-paperless-account.png" width="360">
    </picture>

2. Lege ein API-Token für dieses Konto an, in **Mein Profil** (*My Profile*) von Paperless, angemeldet als das Konto.
3. Öffne in Nextcloud **Administrationseinstellungen → Paperless Unified Search**.
4. Gib die Basis-URL von Paperless und das API-Token ein.
5. Erreicht Nextcloud Paperless unter einer Adresse deines lokalen Netzwerks oder über den Namen seines Docker-Dienstes, etwa `http://192.168.1.20:8000` oder `http://paperless:8000`, wähle **Paperless läuft in meinem lokalen Netzwerk** ([unten](#paperless-in-deinem-lokalen-netzwerk)).
6. Gib unter **Archiv-Konto** das Nextcloud-Konto ein, dem die synchronisierten Dateien gehören, oder lass das Feld leer, um das Konto zu verwenden, mit dem Paperless Sync das Archiv schreibt. Die Einstellungen speichern die ID so, wie Nextcloud sie schreibt, gleich in welcher Groß- und Kleinschreibung, und warnen, wenn das Konto nicht existiert und wenn Paperless Sync jedem Benutzer auch Kopien der Dokumente gibt, die er ansehen darf, die die Suche nicht zeigt.
7. Schalte optional **Paperless immer in die globale Suche einbeziehen** ein, um den eingerichteten Paperless-Server als vertrauenswürdig zu behandeln.
8. Lass **Benutzern erlauben, Paperless in alle ihre Suchen einzubeziehen** an, damit jeder Benutzer in seinen persönlichen Einstellungen Paperless in jede seiner Suchen einbeziehen und die Dokumente einer Suche auf seinem Dashboard auflisten kann, oder schalte es aus.
9. Wähle mit **Benutzern Benachrichtigungen über neue Dokumente erlauben**, ob jeder Benutzer in seinen persönlichen Einstellungen Suchen für Benachrichtigungen über neue Dokumente speichern kann. Bis du dich entscheidest, ist das nur an, wenn Nextcloud einen Memory-Cache hat.
10. Wähle **Verbindung testen und speichern**. Nextcloud fragt nach deinem Passwort, wenn du es in den letzten 30 Minuten nicht bestätigt hast, wie bei seinen eigenen Einstellungen dieser Art; ebenso **Verbindung trennen**.

**Das gespeicherte Token.** Lass das Token leer, um das gespeicherte zu behalten. Es geht nur an den Paperless-Server, für den es gespeichert wurde: Nennt die URL ein anderes Schema, einen anderen Host oder Port, fragen die Einstellungen erneut nach dem Token; ein anderer Pfad auf demselben Server behält es. Kann Nextcloud das gespeicherte Token nicht mehr entschlüsseln, wie nach einem Umzug oder einer Wiederherstellung mit einem anderen `secret` in der `config.php`, fragen die Einstellungen ebenfalls erneut danach, und bis dahin zeigt die Suche keine Paperless-Dokumente.

**Was sein Konto darf.** Der Test der Verbindung fragt Paperless auch, was das Konto des Tokens darf. Eine Warnung hält das Speichern nie auf; die Einstellungen, `occ paperless_unified_search:check` und die Übersicht der Administrationseinstellungen zeigen sie bis zum nächsten Test:

- wenn das Konto ein Superuser oder ein Admin von Paperless ist oder Dokumente hinzufügen, ändern oder löschen darf, denn wer ein solches Token in die Hände bekommt, darf das auch;
- wenn es keine Korrespondenten, Dokumenttypen, Tags oder Notizen ansehen darf oder nicht die der neuesten Dokumente, die einem anderen Benutzer gehören; sie fehlen den Treffern dann.

Paperless sagt das nur einem Konto, das seine UI-Einstellungen ansehen darf; bei jedem anderen warnen die Einstellungen vor nichts. Die [Fehlerbehebung](https://dennis-otto.github.io/paperless-unified-search/de/troubleshooting.html#warnungen-zum-api-token) sagt, was bei jeder Warnung zu tun ist.

**Wer was findet.** Die Einstellungen gelten für jeden Benutzer, und die Freigaben des Archiv-Kontos entscheiden, wer welches Dokument findet: Teile das Archiv nur lesend mit den Benutzern, die seine Dokumente sehen dürfen. Unter dem Archiv-Konto zeigen die Einstellungen, mit wem es seine Dateien teilt, etwa *Nur lesend geteilt: 1 Benutzer, 2 Gruppen.*, und warnen vor jeder Freigabe, die Änderungen erlaubt: Ihre Empfänger finden die Dokumente darin erst, wenn sie nur lesend ist. Ohne Archiv-Konto zeigt die Suche keine Paperless-Dokumente.

**Fehlen Dokumente,** hilft das Ende der Einstellungen, auch wenn der Hoster das Protokoll von Nextcloud vor Administratoren verbirgt:

- **Probleme der Suche** zählt die fehlgeschlagenen Suchen und listet die letzten 20 Probleme, jedes mit seiner Zeit, seinem Schritt, seinem Fehler und dem, was zu tun ist. Die Benutzer sehen keinen Fehler: Eine Suche, die fehlschlägt, zeigt ihnen keine Paperless-Dokumente. Die [Fehlerbehebung](https://dennis-otto.github.io/paperless-unified-search/de/troubleshooting.html#probleme-der-suche) erklärt jede Zeile.
- **Suche ausprobieren** sagt, warum ein Benutzer ein Dokument nicht sieht. Gib einen Begriff und die Benutzer-ID ein, und es listet die ersten 20 Dokumente, die Paperless für den Begriff einordnet, nur mit ihren Titeln und Tags, und zu jedem, ob es diesem Benutzer angezeigt wird oder warum nicht, etwa *Nicht mit jamie geteilt*. Um nach einem einzelnen Dokument zu fragen, gib statt eines Begriffs die Kennung seiner Datei ein, etwa `[P412]`. [`occ paperless_unified_search:search --explain`](https://dennis-otto.github.io/paperless-unified-search/de/reference.html#ein-verborgenes-dokument-erklären) beantwortet dasselbe auf der Befehlszeile.

Nach einer Anfrage, die gar keine Antwort bekommt, zeigen die Suchen der nächsten 30 Sekunden keine Paperless-Dokumente, ohne Paperless zu fragen, damit ein ausgefallenes nicht ganz Nextcloud verlangsamt. Ein Test der Verbindung, den Paperless beantwortet, beendet das sofort.

**Wann Paperless gefragt wird.** Standardmäßig fragt die Suche von Nextcloud im Browser Paperless erst, nachdem der Benutzer **Verbundene Dienste durchsuchen** eingeschaltet hat, und der Smart Picker erst, nachdem der Benutzer darin **Paperless-Dokumente** gewählt hat. Mit **Paperless immer in die globale Suche einbeziehen** geht jeder Suchbegriff jedes Benutzers an Paperless, und der Schalter steuert es nicht mehr; lade Nextcloud nach einer Änderung neu. Solange **Benutzern erlauben, Paperless in alle ihre Suchen einzubeziehen** an ist, kann jeder Benutzer dasselbe für seine eigenen Suchen wählen ([Verwendung](https://dennis-otto.github.io/paperless-unified-search/de/usage.html#deine-paperless-dokumente-immer-durchsuchen)).

<!-- --8<-- [end:configuration] -->

</details>

### Paperless in deinem lokalen Netzwerk

Nextcloud verweigert Verbindungen zu lokalen Adressen, unter denen die meisten Paperless-Server laufen. Der Schalter **Paperless läuft in meinem lokalen Netzwerk** erlaubt dieses eine Paperless und nichts anderes.

<details>
<summary><b>Was der Schalter erlaubt, und was Paperless selbst erlauben muss</b></summary>

<!-- --8<-- [start:local-network] -->

Nextcloud verweigert Verbindungen zu Adressen des lokalen Netzwerks, etwa `192.168.1.20`, `paperless.local` oder dem Namen eines Docker-Dienstes, damit keine URL, die jemand eingibt, die Dienste hinter seiner Firewall erreichen kann. Wähle **Paperless läuft in meinem lokalen Netzwerk**, und Nextcloud erlaubt die Adresse für die Anfragen dieser App an die Paperless-URL der Einstellungen und für nichts anderes: Jede andere App behält den Schutz. Ohne den Schalter schlägt **Verbindung testen und speichern** mit einer Meldung fehl, die ihn nennt.

Mit dem Schalter folgt Nextcloud keiner Weiterleitung. Gib also die Adresse ein, unter der Paperless selbst antwortet, etwa `https://paperless.example.com` statt `http://paperless.example.com`, wenn ein Proxy `http` auf `https` umleitet.

Paperless selbst kann den Namen ablehnen, unter dem Nextcloud es erreicht: Seit Paperless-ngx 3.5 antwortet ein Paperless, das `PAPERLESS_URL` setzt, nur unter dem Hostnamen dieser URL und `localhost`, und **Verbindung testen und speichern** schlägt mit *Paperless akzeptiert den Hostnamen seiner Adresse nicht* fehl. Trage den Namen in `PAPERLESS_ALLOWED_HOSTS` von Paperless ein und starte es neu, wie [seine Zeile](https://dennis-otto.github.io/paperless-unified-search/de/troubleshooting.html#wenn-der-test-der-verbindung-fehlschlägt) sagt.

Setze für Paperless nicht `allow_local_remote_servers` in der `config.php`: Das hebt den Schutz für jede App und jede URL auf, die Benutzer eingeben können, etwa Linkvorschauen, Webhooks und die Server föderierter Freigaben.

Hast du `allow_local_remote_servers` früher für Paperless in der `config.php` gesetzt, wähle zuerst **Paperless läuft in meinem lokalen Netzwerk** und speichere, und entferne es erst dann aus der `config.php`. Sonst zeigt die Suche keine Paperless-Dokumente, bis der Schalter gespeichert ist.

<picture>
  <source media="(prefers-color-scheme: dark)" srcset="docs/images/diagrams/which-requests-reach-an-address-of-the-local-network.de.dark.svg">
  <img src="docs/images/diagrams/which-requests-reach-an-address-of-the-local-network.de.svg" alt="Welche Anfragen eine Adresse des lokalen Netzwerks erreichen: Eine Anfrage dieser App an die Paperless-URL der Einstellungen erreicht eine Adresse des lokalen Netzwerks, wenn Paperless läuft in meinem lokalen Netzwerk gewählt ist, und folgt dann keiner Weiterleitung. Ohne den Schalter verweigert Nextcloud die Adresse, bevor eine Anfrage den Server verlässt, und das Speichern sagt, dass der Schalter zu wählen ist. Anfragen anderer Apps behalten den Schutz von Nextcloud, außer allow_local_remote_servers in der config.php hebt ihn für alle auf.">
</picture>

Die URL darf einen Docker-Dienst mit Unterstrich nennen, etwa `http://paperless_ngx:8000`, eine IPv6-Adresse in eckigen Klammern, etwa `http://[fd00::5]:8000`, oder einen internationalisierten Namen, den die Einstellungen in der ASCII-Form speichern, die DNS kennt, etwa `https://xn--bcher-kva.example` für `https://bücher.example`.

<!-- --8<-- [end:local-network] -->

</details>

### Wenn der Test der Verbindung fehlschlägt

Die Meldung sagt, was fehlgeschlagen und was zu korrigieren ist. Die [Fehlerbehebung](https://dennis-otto.github.io/paperless-unified-search/de/troubleshooting.html#wenn-der-test-der-verbindung-fehlschlägt) hat dieselbe Liste und sagt, was bei Zertifikaten und Proxys zu tun ist.

<details>
<summary><b>Jede Meldung, und was zu tun ist</b></summary>

<!-- --8<-- [start:connection-test] -->

**Verbindung testen und speichern** speichert die Verbindung erst, wenn Paperless mit einer Liste von Dokumenten antwortet. Tut es das nicht, sagt die Meldung in der Sprache deines Kontos, was fehlgeschlagen und was zu korrigieren ist, und das Protokoll von Nextcloud bekommt eine Warnung mit dem Fehler selbst, etwa `cURL error 6: Could not resolve host`, ohne das Token und ohne die Abfrage der URL.

Solange eine Verbindung gespeichert ist, werden das Archiv-Konto und die drei Schalter darunter trotzdem gespeichert, und URL, API-Token und **Paperless läuft in meinem lokalen Netzwerk** bleiben, wie sie waren. So kannst du **Paperless immer in die globale Suche einbeziehen** oder die Benachrichtigungen genau dann ausschalten, wenn Paperless ausgefallen, langsam oder im Umzug ist, und die Meldung sagt das in der Farbe einer Warnung.

<picture>
  <source media="(prefers-color-scheme: dark)" srcset="docs/images/diagrams/what-the-test-of-the-connection-checks.de.dark.svg">
  <img src="docs/images/diagrams/what-the-test-of-the-connection-checks.de.svg" alt="Was der Test der Verbindung prüft: Verbindung testen und speichern fragt Paperless nach einem Dokument. Zuerst muss Nextcloud Paperless unter der URL erreichen: seinen Host finden, sich mit seiner Adresse verbinden dürfen, sich innerhalb von 3 Sekunden verbinden, seinem Zertifikat vertrauen und innerhalb von 10 Sekunden eine Antwort bekommen; sonst nennt die Meldung, was davon fehlgeschlagen ist. Dann muss Paperless mit einem Status 2xx antworten; ein abgelehntes Token, ein abgelehnter Hostname, ein falscher Pfad, eine Weiterleitung oder ein Fehler des Servers haben je eine eigene Meldung. Zuletzt muss die Antwort eine Liste von Dokumenten von Paperless-ngx sein. Erst dann werden die Einstellungen gespeichert. Danach sagt Paperless, was das Konto des Tokens darf, wenn es seine UI-Einstellungen ansehen darf, und die Einstellungen warnen unter dem Token vor einem Superuser, einem Admin, einem Konto, das Dokumente ändern darf, oder einem, das nicht ansehen darf, was die Treffer zeigen: Korrespondenten, Dokumenttypen, Tags und Notizen, auch die der neuesten Dokumente, die einem anderen Benutzer gehören.">
</picture>

| Die Meldung sagt | Was fehlgeschlagen ist | Was zu tun ist |
| --- | --- | --- |
| Paperless hat das API-Token abgelehnt (HTTP 401 oder 403) | Paperless kennt das Token nicht, oder sein Konto darf keine Dokumente ansehen. Oder die URL leitet auf ein anderes Schema, einen anderen Host oder Port um, und Nextcloud lässt das Token weg | Kopiere das Token erneut aus dem Profil des Paperless-Kontos, und lass das Konto Dokumente ansehen. Oder gib die Adresse ein, auf die die URL weiterleitet |
| Diese URL antwortet, aber nicht mit der API von Paperless (HTTP 404) | Der Pfad der URL oder ein Proxy vor Paperless | Gib die Adresse ein, die Paperless im Browser öffnet, mit dem Pfad, wenn Paperless unter einem läuft, etwa `https://example.com/paperless` |
| Diese URL leitet an eine andere Adresse weiter | Die URL leitet um, und mit **Paperless läuft in meinem lokalen Netzwerk** folgt Nextcloud keiner Weiterleitung | Gib die Adresse ein, auf die sie weiterleitet, etwa die mit `https` |
| Paperless ist älter als 2.16 | Paperless hat mit HTTP 406 geantwortet: Es spricht Version 9 seiner API nicht, nach der die App fragt | Aktualisiere Paperless-ngx auf 2.16 oder neuer |
| Paperless spricht Version 10 seiner API nicht mehr | Dieses Paperless ist neuer als die App, oder es wurde zurückgesetzt oder aus einer älteren Sicherung wiederhergestellt (HTTP 406) | Aktualisiere Paperless Unified Search; nach einem Zurücksetzen oder einer Wiederherstellung behebt es **Verbindung testen und speichern** |
| Paperless hat mit einem Fehler geantwortet | Paperless selbst ist fehlgeschlagen, mit einem Status 5xx, oder Paperless oder ein Proxy davor hat mit einem anderen Status geantwortet, den keine Zeile hier nennt, etwa HTTP 400 | Sieh in das Protokoll von Paperless und des Proxys, oder versuche es später erneut |
| Paperless akzeptiert den Hostnamen seiner Adresse nicht (HTTP 400) | Seit Paperless-ngx 3.5 antwortet Paperless nur dem Host von `PAPERLESS_URL` und `localhost`, sobald `PAPERLESS_URL` gesetzt ist. Sein Protokoll nennt den abgelehnten Host: `Invalid HTTP_HOST header` | Trage den Hostnamen der Paperless-URL, etwa `paperless`, in `PAPERLESS_ALLOWED_HOSTS` von Paperless ein und starte es neu. Oder gib die URL mit dem Hostnamen von `PAPERLESS_URL` ein |
| Diese URL antwortet, aber nicht wie Paperless-ngx | Ein anderer Dienst oder die Anmeldeseite eines Proxys | Prüfe die Adresse und ihren Pfad |
| Nextcloud verbindet sich nicht mit Adressen des lokalen Netzwerks | Paperless läuft unter einer Adresse des lokalen Netzwerks | Wähle **Paperless läuft in meinem lokalen Netzwerk**, wie [Paperless in deinem lokalen Netzwerk](#paperless-in-deinem-lokalen-netzwerk) beschreibt |
| Nextcloud vertraut dem Zertifikat von Paperless nicht | Ein Zertifikat deiner eigenen Zertifizierungsstelle, ein selbst signiertes oder eines für einen anderen Namen | Importiere das Zertifikat der Zertifizierungsstelle mit `occ security:certificates:import`, oder verwende den Namen, für den das Zertifikat ausgestellt ist |
| Nextcloud konnte keine verschlüsselte Verbindung aufbauen | Meist `https` an einem Port, der einfaches HTTP spricht | Gib die URL mit `http` ein, oder den Port von HTTPS |
| Nextcloud konnte den Host dieser URL nicht finden | Der Name lässt sich nicht auflösen, wie ein Docker-Dienst außerhalb des Netzwerks von Nextcloud | Prüfe seine Schreibweise, und bring Nextcloud und Paperless in ein gemeinsames Docker-Netzwerk |
| Paperless hat nicht rechtzeitig geantwortet | Keine Verbindung innerhalb von 3 Sekunden oder keine Antwort innerhalb von 10 | Prüfe, ob Paperless läuft und nicht ausgelastet ist und ob keine Firewall die Anfragen verwirft |
| Nextcloud konnte Paperless unter dieser URL nicht erreichen | Die Verbindung wurde abgelehnt, wie an einem falschen Port | Prüfe die Adresse und den Port und ob Paperless läuft |
| Die Einstellungen konnten nicht gespeichert werden | Etwas nach dem Test, etwa die Datenbank | Sieh in das Protokoll von Nextcloud |

Die Antwort der Route der Einstellungen trägt neben der Meldung einen `code`, etwa `unauthorized`, `not_found` oder `unknown_host`, für Skripte, die die Einstellungen speichern.

Kann Nextcloud selbst die Anfrage nicht annehmen, sagt die Seite das in einem Satz, statt die Seite des Fehlers zu zeigen:

| Die Meldung sagt | Was passiert ist | Was zu tun ist |
| --- | --- | --- |
| Nextcloud ist im Wartungsmodus | Nextcloud wird aktualisiert oder gewartet und beantwortet jede Anfrage mit HTTP 503 und einem Header, der das sagt | Versuche es in ein paar Minuten noch einmal |
| Deine Sitzung ist abgelaufen | Die Sitzung deiner Anmeldung ist beendet, oder ihr Anfrage-Token ist nicht mehr gültig (HTTP 401 oder 412) | Lade die Seite neu und versuche es noch einmal |
| Nextcloud ist nicht erreichbar | Der Browser hat seine Verbindung zu Nextcloud verloren | Prüfe deine Verbindung und versuche es noch einmal |
| Die Anfrage ist fehlgeschlagen (HTTP 502) | Ein Proxy vor Nextcloud hat mit einem eigenen Fehler geantwortet, etwa 502, 503 oder 504, oder Nextcloud hat ein Problem mit seiner Einrichtung, etwa einen nicht beschreibbaren Datenordner | Prüfe, ob Nextcloud läuft, sein Protokoll und das Protokoll des Proxys, und lade die Seite neu |
| Bestätige dein Passwort, um die Einstellungen zu ändern | Der Dialog, der nach deinem Nextcloud-Passwort fragt, wurde geschlossen oder hat das Passwort nicht bestätigt | Wähle erneut **Verbindung testen und speichern** oder **Verbindung trennen** und bestätige mit deinem Nextcloud-Passwort |
| Nextcloud hat unerwartet geantwortet | Etwas vor Nextcloud, etwa die Anmeldeseite eines Proxys, hat statt der App geantwortet | Lade die Seite neu und versuche es noch einmal |

<!-- --8<-- [end:connection-test] -->

</details>

<!-- --8<-- [start:languages] -->

### Sprachen

Die App spricht Englisch, Deutsch, Französisch, Spanisch, Niederländisch, vereinfachtes Chinesisch und traditionelles Chinesisch, wie man es in Taiwan schreibt, mit jedem Konto in seiner Sprache: die Suche und ihre Treffer, das Widget im Dashboard, die persönlichen und die Administrationseinstellungen mit ihren Meldungen, die Warnungen der Übersicht und ihr Eintrag im App Store. Deutsch sagt *du* zu Konten mit der Sprache *Deutsch (Persönlich: Du)* und *Sie* zu Konten mit der Sprache *Deutsch (Förmlich: Sie)*; Französisch sagt *vous*, Spanisch *tú*, Niederländisch *je* und Chinesisch das höfliche *您*, wie Nextcloud in diesen Sprachen. In jeder anderen Sprache spricht die App Englisch, auch im traditionellen Chinesisch, wie man es in Hongkong schreibt, *正體中文（香港）*, das noch keinen eigenen Katalog hat.

Die französischen, spanischen, niederländischen und chinesischen Texte sind mit Hilfe einer KI entstanden, mit den Wörtern der Übersetzungen von Nextcloud selbst, und warten darauf, dass Muttersprachler sie lesen. [Übersetzen](https://dennis-otto.github.io/paperless-unified-search/de/translate.html) zeigt, wie du einen Text korrigierst oder eine Sprache hinzufügst.

<!-- --8<-- [end:languages] -->
<!-- --8<-- [start:usage] -->

## Verwendung

Öffne die globale Suche von Nextcloud, tippe einen Begriff, schalte **Verbundene Dienste durchsuchen** ein und sieh unter **Paperless-Dokumente** nach. Nextcloud schaltet den Schalter auf jeder Seite, die lädt, wieder aus, damit kein Begriff ohne deine Wahl an einen anderen Server geht. Um ihn zu überspringen, wähle in deinen persönlichen Einstellungen **Meine Paperless-Dokumente immer durchsuchen**, wie [unten](#deine-paperless-dokumente-immer-durchsuchen); ein Administrator kann Paperless stattdessen mit **Paperless immer in die globale Suche einbeziehen** in die Suche jedes Benutzers einbeziehen.

Ein Dokument ohne synchronisierte Datei des Archiv-Kontos bleibt absichtlich weg, etwa eines, das noch im Posteingang von Paperless liegt und das die Synchronisierung auslässt.

### Deine Paperless-Dokumente immer durchsuchen

Wähle unter **Persönliche Einstellungen → Paperless** **Meine Paperless-Dokumente immer durchsuchen**, und jede deiner Suchen fragt Paperless ohne den Schalter, ab der nächsten Seite, die du öffnest. Deine Suchbegriffe gehen dann mit jeder Suche an den Paperless-Server deiner Nextcloud, auch wenn du eine Datei oder einen Kontakt suchst; die Suchen aller anderen bleiben, wie sie sind. Entferne den Haken, und der Schalter entscheidet wieder.

Der Abschnitt erscheint, sobald Paperless mit einem Archiv-Konto verbunden ist. Administratoren können in den Administrationseinstellungen **Benutzern erlauben, Paperless in alle ihre Suchen einzubeziehen** ausschalten: Das Kästchen verschwindet dann, und die Suche übergeht, was Benutzer gewählt haben, bis es wieder an ist. Solange **Paperless immer in die globale Suche einbeziehen** an ist, bezieht jede Suche Paperless ohnehin ein, und der Abschnitt zeigt das Kästchen angehakt und ausgegraut.

<picture>
  <source media="(prefers-color-scheme: dark)" srcset="docs/images/diagrams/when-a-search-asks-paperless.de.dark.svg">
  <img src="docs/images/diagrams/when-a-search-asks-paperless.de.svg" alt="Wann eine Suche Paperless fragt: Während eine Seite von Nextcloud lädt, fragt ihre Suche die App, ob Paperless für den angemeldeten Benutzer ein verbundener Dienst ist. Solange ein Administrator Paperless in jede Suche aller Benutzer einbezieht, ist es keiner, und jede Suche fragt Paperless. Sonst fragt, solange die Administratoren Benutzer wählen lassen, jede Suche eines Benutzers Paperless, der in seinen persönlichen Einstellungen Meine Paperless-Dokumente immer durchsuchen gewählt hat. Alle anderen finden Paperless-Dokumente nur mit dem Schalter Verbundene Dienste durchsuchen, den Nextcloud auf jeder Seite, die lädt, wieder ausschaltet.">
</picture>

### Treffer nach Datum eingrenzen

Wähle im Datumsfilter der Suche von Nextcloud einen Zeitraum, etwa **Die letzten 30 Tage**, **Dieses Jahr** oder einen eigenen Bereich, und die Paperless-Treffer zeigen nur Dokumente, deren Datum in Paperless darin liegt, das Datum, das Paperless für das Dokument zeigt, nicht den Tag, an dem es hinzugefügt oder synchronisiert wurde. Der Zeitraum zählt in ganzen Tagen in deiner Zeitzone: *Die letzten 30 Tage*, am 30. September in Berlin gewählt, findet die Dokumente vom 1. bis zum 30. September. Paperless filtert die Dokumente selbst, also findet auch ein enger Zeitraum die passenden Dokumente weiter unten in der Rangfolge, und die Treffer bleiben in der gefilterten Liste von Nextcloud statt unter *Teilübereinstimmungen*.

<!-- --8<-- [end:usage] -->
<!-- --8<-- [start:what-a-result-shows] -->

### Was ein Treffer zeigt

Jeder Treffer zeigt die Vorschau seiner Datei, wie es die Treffer von *Dateien* tun, sonst das Symbol des Dateityps. Unter seinem Titel nennt eine Zeile das Datum des Dokuments in deiner Sprache, etwa *Aug 12, 2026* auf Englisch und *12.08.2026* auf Deutsch, seinen Korrespondenten, seinen Typ und bis zu zwei seiner Tags, etwa *Bill · unpaid · tax 2026*, und dann die Wörter um den Begriff, die Paperless gefunden hat. Zwei Rechnungen desselben Korrespondenten verraten so auf einen Blick, welche *paid* ist. Hat nur eine Notiz des Dokuments gepasst, wie bei `notes:transfer`, zeigt die Zeile *Notiz:* und die Wörter der Notiz, die Paperless-ngx 3.6.2 und neuer nur schicken, wenn das Konto des Tokens Notizen ansehen darf.

<picture>
  <source media="(prefers-color-scheme: dark)" srcset="docs/images/diagrams/what-a-result-shows.de.dark.svg">
  <img src="docs/images/diagrams/what-a-result-shows.de.svg" alt="Was ein Treffer zeigt: Die Suche von Paperless-ngx schickt den Titel von Dokument 412, sein Datum 2026-08-12, die IDs seines Korrespondenten und seines Typs, 3 und 1, seiner Tags, 1, 2 und 3, und die Wörter um den Begriff. Paperless nennt Korrespondent 3 Northstar Energy, Typ 1 Bill und die Tags 2 und 3 unpaid und tax 2026; Tag 1 ist der Posteingang, den kein Treffer zeigt. Das kostet eine Anfrage je Art für alle Dokumente der Seite, die die App zehn Minuten lang behält, und ein Treffer zeigt bis zu zwei Tags, dann, wie viele es noch sind, etwa +2. Die Datei des Dokuments in Nextcloud liefert die Vorschau, wenn Nextcloud Vorschauen ihres Typs zeichnet, sonst das Symbol des Typs, wie die Suche nach Dateien sie zeigt. Der Treffer zeigt dieses Bild, den Titel Electricity invoice - August 2026 und darunter 12.08.2026 · Northstar Energy · Bill · unpaid · tax 2026 — Invoice E-2026-0812. Total due 84.30 EUR by September 2, mit dem Datum in der Sprache des Benutzers, etwa Aug 12, 2026 auf Englisch.">
</picture>

<!-- --8<-- [end:what-a-result-shows] -->

<details>
<summary><b>Vorschau, Namen, Tags und Text im Detail</b></summary>

<!-- --8<-- [start:result-details] -->

- **Vorschau.** Nextcloud zeichnet Vorschauen von Bildern und Office-Dokumenten, von PDF-Dateien aber erst, wenn ein Administrator sie einschaltet, wie seine [Dokumentation der Vorschauen](https://docs.nextcloud.com/server/latest/admin_manual/configuration_files/previews_configuration.html) beschreibt. Bis dahin zeigt ein Treffer das Symbol von PDF-Dateien, wie es die Treffer von *Dateien* tun.
- **Korrespondent, Typ und Tags.** Paperless schickt sie als Zahlen. Die App fragt mit einer Anfrage je Art nach ihren Namen und behält sie zehn Minuten lang, also erscheint ein in Paperless geänderter Name innerhalb von zehn Minuten. Darf das Konto des API-Tokens sie nicht ansehen, oder nicht die, die einem anderen Benutzer gehören, erscheinen die Treffer ohne sie, die Suche funktioniert wie zuvor, und die Einstellungen warnen. Sobald das Konto sie ansehen darf, speichere die Einstellungen erneut, und die Namen erscheinen sofort.
- **Bis zu zwei Tags.** Ein Treffer zeigt die ersten zwei Tags seines Dokuments in der Reihenfolge, in der Paperless sie schickt, und dann, wie viele es noch hat, etwa *unpaid · tax 2026 · +2* für ein Dokument mit vier. Den Tag des Posteingangs zeigt er nie: Paperless gibt ihn jedem neuen Dokument, bis jemand es angesehen hat, und er sagt nichts über das Dokument.
- **Text.** Die Wörter um den Begriff kommen so, wie Paperless sie auszeichnet, und der Treffer zeigt sie als einfachen Text. Text eines Dokuments in spitzen Klammern, etwa `<GmbH>`, erscheint mit einem Leerzeichen nach `<`, als `< GmbH>`, damit kein Teil eines Treffers je als HTML wirken kann.

<!-- --8<-- [end:result-details] -->

</details>

<!-- --8<-- [start:smart-picker] -->

### In Talk, Text, Deck und Mail

Der Smart Picker von Nextcloud findet Paperless-Dokumente ebenfalls, wo immer du schreibst: Tippe `/` in Text oder Collectives, oder öffne den Smart Picker in einer Unterhaltung von Talk, einer Karte von Deck oder einer Nachricht von Mail. Wähle **Paperless-Dokumente**, suche und wähle einen Treffer: Der Picker fügt den Link auf seine Datei ein. Alle, die diese Datei öffnen können, sehen ihre Vorschau; alle anderen sehen nur den Link.

Nextcloud 35.0.3 und 35.0.4 zeigen die Vorschau eines PDFs in Text ohne ihre Höhe, als leere Zeile mit dem Menü **⋮**. Das ist ein Fehler der Vorschau von Nextcloud selbst: **In einem neuen Tab öffnen** in diesem Menü öffnet die Datei, und **Nur Text** zeigt den Link anstelle der Zeile.

Der Picker sucht über denselben Anbieter wie die Suche von Nextcloud, also listet er dieselben Dokumente. Er fragt Paperless, sobald du **Paperless-Dokumente** gewählt und einen Begriff getippt hast, ohne den Schalter **Verbundene Dienste durchsuchen**: Die Wahl ist dieselbe Zustimmung.

<!-- --8<-- [end:smart-picker] -->
<!-- --8<-- [start:dashboard] -->

### Auf dem Dashboard

Füge **Neu in Paperless** mit **Anpassen** am Ende des Dashboards zu deinem Dashboard hinzu. Das Widget listet die neuesten Dokumente, die Paperless hinzugefügt hat und die du öffnen kannst, die neuesten zuerst, ohne Suche. Jedes zeigt die Vorschau seiner Datei und unter seinem Titel den Tag, an dem Paperless es hinzugefügt hat, in deiner Sprache, seinen Korrespondenten, seinen Typ und bis zu zwei seiner Tags, etwa *03.09.2026 · Example Motors · Receipt · warranty*. Ein Klick auf eines öffnet seine Datei in Dateien.

<!-- --8<-- [end:dashboard] -->

<details>
<summary><b>Welche Dokumente es zeigt, und wie neu sie sind</b></summary>

<!-- --8<-- [start:dashboard-details] -->

<picture>
  <source media="(prefers-color-scheme: dark)" srcset="docs/images/diagrams/the-newest-documents-on-the-dashboard.de.dark.svg">
  <img src="docs/images/diagrams/the-newest-documents-on-the-dashboard.de.svg" alt="Die neuesten Dokumente auf dem Dashboard: Das Dashboard von jamie fragt das Widget Neu in Paperless nach seinen Einträgen. Die App nimmt eine Seite mit den 25 Dokumenten, die Paperless-ngx zuletzt hinzugefügt hat, aus dem verteilten Cache von Nextcloud, oder fragt sonst Paperless danach, die neuesten zuerst, und behält sie eine Minute lang für jeden Benutzer, denn jede Anfrage trägt das Token der Einstellungen. Davon sieht jamie die Dokumente, deren Datei jamie öffnen kann, gefunden an ihren Kennungen mit einer Suche im Datei-Cache. Solange weniger als sieben gefunden sind und Paperless ältere Dokumente hat, nimmt die App ebenso die nächste Seite, bis zu vier Seiten, also die 100 neuesten Dokumente, und dann, wo Paperless Sync jedem Eigentümer ein Archiv gibt, die 25 neuesten Dokumente von jamies eigenem Benutzer in Paperless. jamie sieht höchstens sieben, mit den Namen ihrer Korrespondenten, Typen und Tags. Jeder Eintrag zeigt die Vorschau seiner Datei, seinen Titel und den Tag, an dem Paperless ihn hinzugefügt hat, seinen Korrespondenten, seinen Typ und bis zu zwei seiner Tags, etwa 03.09.2026 · Example Motors · Receipt · warranty, und öffnet die Datei in Dateien.">
</picture>

- **Wie viele.** Sobald die Liste voll ist, zeigt das Dashboard von Nextcloud sechs Dokumente und darunter **Mit dir geteilte Dateien**, das alle Dateien öffnet, die andere mit dir teilen. Mit weniger Dokumenten zeigt es alle und keinen Link, und das Archiv-Konto, dem die Dateien gehören, bekommt gar keinen solchen Link. Andere Clients der API des Dashboards, etwa die Widgets der Android-App auf dem Startbildschirm eines Smartphones, bekommen bis zu sieben Dokumente und den Link.
- **Wer was sieht.** Dieselbe Regel wie in der Suche: Ein Dokument erscheint für alle, die seine Datei des Archiv-Kontos öffnen können. Das Widget betrachtet die 25 Dokumente, die Paperless zuletzt hinzugefügt hat, und solange weniger davon, als es zeigt, eine Datei haben, die du öffnen kannst, die nächsten 25, bis zu den 100 neuesten. Wo Paperless Sync jedem Eigentümer ein Archiv gibt, betrachtet es dann auch die 25 neuesten Dokumente, die dein eigener Benutzer in Paperless besitzt, damit ein Import vieler Dokumente durch jemand anderen dein Widget nicht leert. Kannst du keines davon öffnen, sagt es das: Dann sind deine neuesten Dokumente älter als die 100 neuesten aller, und die Suche findet sie.
- **Wie neu.** Die neuesten Dokumente sind für jeden Benutzer dieselben, denn jede Anfrage an Paperless trägt das Token der Einstellungen, also fragt die App Paperless höchstens einmal in der Minute danach, für alle Benutzer gemeinsam, und behält sie solange im verteilten Cache von Nextcloud. Das braucht einen Memory-Cache, wie Nextcloud ihn empfiehlt: Ohne einen fragt jedes Dashboard, das das Widget zeigt, Paperless und wartet während eines Ausfalls darauf. Ein Dokument, das Paperless hinzufügt, erscheint innerhalb einer Minute, eine Datei, die mit dir geteilt wird, sofort, wenn du das Dashboard öffnest; eines, das offen bleibt, fragt alle fünf Minuten erneut.
- **Wenn Paperless nicht antwortet**, innerhalb von fünf Sekunden, sagt das Widget *Paperless ist gerade nicht erreichbar.*, und die App fragt eine Minute später erneut. Ein solcher Fehler kommt in das Protokoll von Nextcloud, nicht in den Verlauf der Probleme der Suche.
- **Wenn die Dateien nicht antworten,** etwa auf einem externen Speicher, der weg ist, sagt das Widget *Nextcloud konnte die Dateien der neuesten Paperless-Dokumente nicht lesen.*, und das Protokoll nennt die Art des Fehlers.
- **Nur wo die Suche funktioniert.** Das Dashboard bietet das Widget an, sobald die Einstellungen ein Paperless und ein Archiv-Konto nennen, das existiert.

<!-- --8<-- [end:dashboard-details] -->

</details>

<!-- --8<-- [start:dashboard-search] -->

### Deine eigene Suche auf dem Dashboard

Behalte eine Liste im Blick, etwa deine unbezahlten Rechnungen: Gib unter **Persönliche Einstellungen → Paperless** eine Suche in der [Syntax von Paperless](#suchen-wie-in-paperless) ein, etwa `tag:unpaid`, und einen Titel für die Liste, etwa *Unbezahlte Rechnungen*, und speichere beides. Füge die Liste dann mit **Anpassen** zu deinem Dashboard hinzu, wo sie **Meine Paperless-Suche** heißt, bis du ihr einen Namen gibst.

- **Was sie auflistet.** Die Dokumente, die die Suche findet und die du öffnen kannst, nach derselben Regel wie in der Suche, die mit dem neuesten Datum zuerst. Ein Tag, der in Paperless wegfällt, nimmt das Dokument von der Liste, die alle fünf Minuten neu nachsieht, solange das Dashboard offen bleibt.
- **Was an Paperless geht.** Dein Dashboard schickt die Suche an den Paperless-Server deiner Nextcloud, wann immer es die Liste anzeigt, ohne den Schalter **Verbundene Dienste durchsuchen**, und mit einem Memory-Cache höchstens einmal in der Minute für alle Benutzer mit derselben Suche.
- **Ist sie leer,** sagt sie, warum: Die Suche findet kein Dokument, das du öffnen kannst, Paperless ist nicht erreichbar oder kann die Suche nicht lesen, oder die Dateien in Nextcloud antworten nicht.
- **Nur wo Administratoren es erlauben,** mit **Benutzern erlauben, Paperless in alle ihre Suchen einzubeziehen**, was standardmäßig an ist.

<!-- --8<-- [end:dashboard-search] -->
<!-- --8<-- [start:notifications] -->

### Benachrichtigungen über neue Dokumente

Unter **Persönliche Einstellungen → Paperless** bittet **Benachrichtige mich über neue Dokumente** Nextcloud, dir zu sagen, wenn Paperless ein Dokument hinzufügt: **Jedes neue Dokument, das ich öffnen kann**, oder nur die, die deine gespeicherten Suchen finden, bis zu 10, eine pro Zeile, in der [Syntax von Paperless](#suchen-wie-in-paperless), etwa `correspondent:"tax office"` oder `tag:unpaid`. Paperless selbst benachrichtigt nur über Workflows, die sein Administrator einrichtet und die nichts von den Benutzern und Berechtigungen von Nextcloud wissen, und die Dateibenachrichtigungen von Nextcloud lösen für neue Dateien in einem mit dir geteilten Ordner nicht aus.

<!-- --8<-- [end:notifications] -->

<details>
<summary><b>Wann eine Benachrichtigung kommt, und wann keine</b></summary>

<!-- --8<-- [start:notification-details] -->

<picture>
  <source media="(prefers-color-scheme: dark)" srcset="docs/images/diagrams/notifications-about-new-documents.de.dark.svg">
  <img src="docs/images/diagrams/notifications-about-new-documents.de.svg" alt="Benachrichtigungen über neue Dokumente: Alle fünf Minuten fragt ein Hintergrundjob Paperless-ngx einmal nach den Dokumenten, die es seit dem letzten Lauf hinzugefügt hat, und sie warten auf ihre Dateien. Solange keine Datei angekommen ist, bekommt Paperless keine weitere Anfrage. Sobald eine Datei im Archiv-Konto liegt, fragt der Job Paperless einmal je unterschiedlicher gespeicherter Suche, welche dieser Dokumente sie findet. Jeder Benutzer, der ein Dokument gewählt hat und seine Datei öffnen kann, bekommt eine Benachrichtigung, mit einem Link zu jeder Datei, die sie nennt.">
</picture>

- **Eine Suche, die Paperless nicht lesen kann, wird nicht gespeichert.** **Speichern** schickt jede neue Suche einmal an Paperless, mit einer Seite von einem Dokument, und lehnt eine ab, die Paperless in seiner erweiterten Syntax nicht lesen kann, etwa den unvollständigen Datumsbereich in `created:[2026 to`, mit der Nummer ihrer Zeile, die es für dich zum Korrigieren markiert: Sonst würde die Suche auf Dokumente warten, die sie nie findet, oder im einfachen Modus von Paperless 3, der nur ihre Wörter liest, andere finden, als du meintest. Wenn Paperless nicht antwortet oder eine Suche mit einem Fehler beantwortet, werden deine Suchen trotzdem gespeichert, und die Seite sagt, dass sie nicht geprüft werden konnten. Eine Suche nach den Dokumenten, die einem ähneln, etwa `like:412`, wird gespeichert, ohne zu fragen, ob Paperless dieses Dokument hat, das du vielleicht nicht öffnen darfst; solange du es nicht kannst, bringt sie dir keine Benachrichtigung.
- **Wer was erfährt.** Dieselbe Regel wie in der Suche: Du erfährst von einem Dokument nur, wenn du seine Datei des Archiv-Kontos öffnen kannst. Wer dieselbe Suche gespeichert hat und die Datei nicht öffnen kann, erfährt nichts, ebenso wenig der Inhaber eines deaktivierten Kontos.
- **Eine Benachrichtigung auf einmal.** Ein Lauf des Jobs schickt dir eine Benachrichtigung, egal wie viele Dokumente er hat: bei einem Dokument seinen Titel und die erste deiner gespeicherten Suchen, die es gefunden hat, etwa *Gefunden von deiner gespeicherten Suche: tag:unpaid*, damit du erkennst, warum sie kam, und welche Suche du korrigieren solltest, wenn eine zu viel findet; bei mehreren ihre Anzahl und die Titel der neuesten drei. Ein Dokument, das nur **Jedes neue Dokument, das ich öffnen kann** gebracht hat, nennt keine Suche. Jeder Titel öffnet die Datei, im Web und in den Apps für Telefone.
- **Wann.** Ein Hintergrundjob läuft alle fünf Minuten, wie der Cron von Nextcloud ihn startet. Ein Dokument zählt, sobald seine Datei im Archiv-Konto angekommen ist, die Benachrichtigung kommt also mit deiner Synchronisierung, was Stunden dauern kann. Ein Dokument, dessen Datei nicht innerhalb von zwei Tagen ankommt, zählt nie, etwa eines, das die Regeln von Paperless Sync auslassen. Wenn Paperless Sync jemanden, der Benachrichtigungen gewählt hat, nur die Dokumente mit bestimmten Tags sehen lässt, wartet ein Dokument mit einem dieser Tags auch auf dessen Kopie, höchstens eine Stunde lang.
- **Was als neu zählt.** Die Dokumente, die Paperless ab dem Moment aufnimmt, in dem zum ersten Mal jemand darum bittet: Ein erster Lauf lernt nur, wie weit die IDs reichen, also erfährt niemand vom Archiv vieler Jahre. Jede gespeicherte Suche sieht sich ein Dokument einmal an, wenn seine Datei ankommt, ein Tag, den es später bekommt, bringt also keine Benachrichtigung. Von mehr als 100 Dokumenten zwischen zwei Läufen, etwa bei einem großen Import, zählen nur die neuesten.
- **Wenn Paperless nicht antwortet,** wartet der Job zehn Minuten, dann 20, 40 und höchstens eine Stunde, bevor er wieder fragt, und die Dokumente warten währenddessen weiter, innerhalb ihrer zwei Tage. Ein solcher Fehler landet im Protokoll von Nextcloud, nicht im Verlauf der Probleme der Suche.
- **Wenn eine gespeicherte Suche fehlschlägt,** weil Paperless sie ablehnt oder zu lange für sie braucht, etwa für einen Platzhalter, findet sie in diesem Lauf nichts. Alle anderen bekommen trotzdem ihre Benachrichtigungen, und das Protokoll nennt die Benutzer, deren Suche es ist, ohne ihre Wörter, damit ein Administrator es ihnen sagen kann.
- **Wenn Paperless mitten in einem Lauf aufhört zu antworten,** fragt der Lauf nach drei gespeicherten Suchen in Folge ohne Antwort, oder eine Minute nach der ersten, nicht weiter und wartet wie oben. So bekommt ein Paperless, das hängt, wenige Anfragen statt einer für jede gespeicherte Suche jedes Benutzers.
- **Nur wenn Administratoren es erlauben.** Die persönlichen Einstellungen bieten es an, solange **Benutzern Benachrichtigungen über neue Dokumente erlauben** an ist. Benachrichtigungen brauchen die App Notifications von Nextcloud, die dazugehört.

<!-- --8<-- [end:notification-details] -->

</details>

<!-- --8<-- [start:search-syntax] -->

## Suchen wie in Paperless

Nextcloud gibt die Wörter einer Suche so an Paperless-ngx weiter, wie sie getippt werden, also funktioniert seine [Suchsyntax](https://docs.paperless-ngx.com/usage/#document-searches) auch in Nextcloud. Ohne sie findet Paperless die Dokumente, die jedes Wort enthalten, im Text, im Titel, im Korrespondenten, im Typ oder in den Tags:

| Suche nach | Findet |
| --- | --- |
| `invoice 2025` | Dokumente mit beiden Wörtern, in beliebiger Reihenfolge |
| `"home insurance"` | Die genaue Wortfolge |
| `insur*` | Wörter, die mit `insur` beginnen |
| `invoice NOT draft` | Rechnungen ohne das Wort *draft*; die Operatoren werden großgeschrieben |
| `correspondent:acme` | Dokumente des Korrespondenten ACME |
| `type:invoice tag:unpaid` | Unbezahlte Rechnungen, nach ihrem Typ und ihrem Tag |
| `created:[2024 to 2025]` | Dokumente, die von 2024 bis 2025 erstellt wurden |
| `added:yesterday` | Dokumente, die Paperless gestern erhalten hat |
| `title:invoice` | Dokumente mit dem Wort im Titel; `content:` sucht nur in ihrem Text |
| `asn:1234` | Das Dokument mit dieser Archivseriennummer |
| `notes:callback` | Dokumente mit dem Wort in einer Notiz |
| `path:binders` | Dokumente mit diesem Speicherpfad, nach seinem Namen |
| `custom_fields:gold` | Dokumente mit dem Wort im Wert eines benutzerdefinierten Felds |
| `original_filename:scan-0412.pdf` | Das Dokument dieser Datei, wie Paperless sie erhalten hat, nach ihrem ganzen Namen |
| `[P412]` | Das Dokument mit dieser Kennung im Dateinamen, allein |
| `like:[P412]` | Dokumente, die dem mit der Kennung `[P412]` im Dateinamen ähneln |

Paperless-ngx 2 kennt auch `owner:jamie`, das Konto, dem ein Dokument gehört; Paperless-ngx 3 hat dieses Feld nicht. [Die Vertragstests](https://github.com/Dennis-Otto/paperless-unified-search/blob/main/tests/e2e/README.md#against-a-real-paperless-ngx) prüfen jede Zeile dieser Tabelle gegen beide.

Ein Feld oder ein Zitat, das noch getippt wird, etwa `tag:` allein, findet womöglich nichts; die Treffer kommen, sobald die Suche vollständig ist. Paperless 3 lehnt eine Anfrage ab, die es noch nicht verarbeiten kann, etwa `created:[2026 to`, und die Suche findet dann die Dokumente ihrer Wörter, bis die Anfrage vollständig ist.

### Ähnliche Dokumente finden

`like:` findet von einem Brief aus die übrigen Briefe eines Vorgangs, wie **Ähnliche Dokumente** (*More like this*) in der Weboberfläche von Paperless: die Dokumente, die dem am ähnlichsten sind, dessen ID folgt, allein oder in der Kennung seiner Datei, etwa `like:412`, `like:P412` oder `like:[P412]`. Es funktioniert überall, wo die Suche funktioniert, mit dem Datumsfilter und auf jeder Seite der Treffer.

- **Aus Dateien:** **Ähnliche Dokumente in Paperless finden**, im Menü einer Datei, deren Name die Kennung eines Dokuments trägt, findet dasselbe ohne Tippen. Ein Dialog zeigt die Dokumente, zehn auf einmal mit **Mehr anzeigen**, auch wenn **Verbundene Dienste durchsuchen** aus ist, und ein Klick öffnet die Datei. Solange die Suche in Paperless fehlschlägt, sagt der Dialog das und bietet einen neuen Versuch an.
- **Nur von einem Dokument aus, das du sehen darfst:** Du brauchst eine Datei dieses Dokuments, die du öffnen kannst, und einen deiner Tags, wenn Paperless Sync dich nur die Dokumente mit bestimmten Tags sehen lässt. Dokumente, die einem ähneln, verraten etwas über dieses, also findet die Suche von jedem anderen Dokument aus nichts, ebenso von einer ID aus, die Paperless nicht hat.
- **Der Begriff steht allein:** Mit einem weiteren Wort oder etwas anderem nach dem Doppelpunkt, etwa `like:abc` oder `like:[P012]`, ist es eine Suche wie jede andere.
- **Kein Textauszug:** Paperless 3 schickt für ein ähnliches Dokument keinen, also nennt sein Treffer stattdessen seine Datei.

<!-- --8<-- [end:search-syntax] -->
<!-- --8<-- [start:scripts] -->

## Aus Skripten und KI-Assistenten nutzen

Die Suche ist auch eine API: Die OCS-Such-API von Nextcloud antwortet mit denselben Treffern, die seine Suche zeigt, für den Benutzer, der fragt, und die Dateien, die dieser Benutzer öffnen kann. Ein Skript, eine Automatisierung oder ein KI-Assistent, der HTTP-Anfragen senden kann, verwendet sie mit einem [App-Passwort](https://docs.nextcloud.com/server/latest/user_manual/en/session_management.html#managing-devices) eines Benutzers:

Gib einem Assistenten das App-Passwort eines Benutzers, der nur sieht, was er lesen darf, und widerrufe das App-Passwort in den persönlichen Sicherheitseinstellungen, sobald der Assistent es nicht mehr braucht.

<!-- --8<-- [end:scripts] -->

<details>
<summary><b>Ein Beispiel mit curl, die Antwort und ihre Parameter</b></summary>

<!-- --8<-- [start:scripts-details] -->

```sh
curl -u jamie -H 'OCS-APIRequest: true' \
  'https://cloud.example.com/ocs/v2.php/search/providers/paperless_unified_search_documents/search?term=invoice&format=json'
```

curl fragt nach dem App-Passwort, was es aus dem Verlauf der Shell heraushält; ein Skript übergibt es in einer Datei mit `--netrc-file`. Die Antwort, gekürzt:

```json
{
  "ocs": {
    "meta": { "status": "ok", "statuscode": 200, "message": "OK" },
    "data": {
      "name": "Paperless documents",
      "isPaginated": false,
      "entries": [
        {
          "thumbnailUrl": "https://cloud.example.com/core/preview?x=64&y=64&fileId=1234&mimeFallback=1",
          "title": "Home insurance renewal",
          "subline": "Mar 2, 2026 · Harbor Mutual · Insurance · paid — … the premium is due with this invoice …",
          "resourceUrl": "https://cloud.example.com/f/1234",
          "icon": "",
          "rounded": false,
          "attributes": { "fileId": "1234", "path": "/Archive/2026/Home insurance renewal [P412].pdf" }
        }
      ],
      "cursor": null
    }
  }
}
```

Jeder Eintrag hat:

- **`title`** und in **`subline`** das Datum in der Sprache des Benutzers, den Korrespondenten, den Typ, bis zu zwei der Tags und eine passende Zeile des Textes;
- **`thumbnailUrl`**, eine absolute URL: die Vorschau der Datei, wenn Nextcloud Vorschauen ihres Typs zeichnet, und sonst das Symbol dieses Typs. `icon` bleibt leer, da der Smart Picker von Nextcloud es statt des Bildes zeigen würde;
- **`resourceUrl`**, den Link, der die Datei öffnet, und in **`attributes`** die ID der Datei und ihren Pfad für diesen Benutzer.

Diese Parameter blättern in der Antwort und grenzen sie ein:

| Parameter | Was er tut |
| --- | --- |
| `limit` | Wie viele Treffer eine Seite enthält, standardmäßig 5 und bis zu 50 |
| `cursor` | Die nächste Seite, solange `isPaginated` `true` ist: Schick den `cursor` der Antwort so zurück, wie du ihn bekommen hast, für denselben Benutzer und Begriff |
| `since`, `until` | Nur die Dokumente, die in einem Zeitraum datiert sind, jede Grenze ein Zeitpunkt wie `2026-08-01T00:00:00Z`, dessen Tag in der Zeitzone des Benutzers zählt |

Eine Antwort, deren `isPaginated` `false` ist, ist vollständig, auch eine mit wenigen oder keinen Treffern. `&since=2026-08-01T00:00:00Z&until=2026-08-31T23:59:59Z` findet die Dokumente vom August 2026 für einen Benutzer in UTC. Der Schalter **Verbundene Dienste durchsuchen** gehört zur Suche im Browser; die API fragt Paperless ohne ihn.

<!-- --8<-- [end:scripts-details] -->

</details>

<!-- --8<-- [start:automation] -->

## Mit occ einrichten und prüfen

Fünf Befehle von `occ` erledigen ohne Browser, was die Einstellungen tun, und mehr: Sie richten die App für Ansible, Docker und andere Skripte ein, testen sie für die Überwachung und sagen, warum ein Benutzer ein Dokument nicht findet.

| Befehl | Was er tut | Exit-Code |
| --- | --- | --- |
| `paperless_unified_search:setup` | Testet die Verbindung mit der URL und dem Token und speichert dann die Einstellungen, wie es **Verbindung testen und speichern** tut | 0, sobald gespeichert, 1, wenn Paperless nicht antwortet oder eine Einstellung falsch ist, 2 bei einem falschen Aufruf, etwa einer fehlenden `--url` oder einer leeren Quelle des Tokens |
| `paperless_unified_search:test` | Testet die Verbindung mit den gespeicherten Einstellungen, nennt die Version von Paperless und warnt vor einem Token, das zu viel oder zu wenig darf | 0, wenn Paperless antwortet, sonst 1 |
| `paperless_unified_search:search <user> <term>` | Sucht als der Benutzer und sagt für jedes Dokument, ob es ihm angezeigt wird, mit `--explain` auch, warum nicht | 0, sobald Paperless geantwortet hat, 1, wenn nicht oder wenn es den Benutzer nicht gibt, 2 bei einem leeren Begriff oder falschen `--limit` |
| `paperless_unified_search:check` | Testet die Verbindung, das Konto des API-Tokens und das Archiv-Konto, zählt die Dokumente, die eine Datei haben, und listet, wie das Archiv geteilt ist; mit `--json` als ein Objekt für ein Monitoring | 0, wenn die Suche Dokumente zeigen kann, sonst 1 |
| `paperless_unified_search:trusted-mounts [<mount>...]` | Listet oder setzt die Teamordner und externen Speicher, deren Dateien neben denen des Archiv-Kontos für Dokumente stehen, etwa `team:3 external:7` | 0, oder 2 für einen Namen, der weder `team:<ID>` noch `external:<ID>` ist |

<!-- --8<-- [end:automation] -->

<details>
<summary><b>Die Befehle im Detail, mit Beispielen für Ansible und Docker, und die Prüfung der Übersicht</b></summary>

<!-- --8<-- [start:automation-details] -->

### Die App einrichten

Das Token kommt nie auf die Befehlszeile, wo der Verlauf der Shell und die Liste der Prozesse es anderen zeigen würden: `setup` liest es mit `--token-stdin` von der Standardeingabe oder mit `--token-env=NAME` aus einer Umgebungsvariablen. Eine Option, die du weglässt, behält ihren gespeicherten Wert, und ohne Token bleibt das gespeicherte, aber nur für den Server, für den es gespeichert wurde, wie auf der Seite der Einstellungen.

Solange eine Verbindung gespeichert ist, speichert ein fehlgeschlagener Test trotzdem `--archive-account` und die Schalter außer `--allow-local`, wie auf der Seite der Einstellungen, damit ein Skript sie ausschalten kann, während Paperless ausgefallen ist. Der Befehl endet trotzdem mit 1.

| Option | Setzt |
| --- | --- |
| `--url=URL` | Die Adresse von Paperless, etwa `https://paperless.example.com`; erforderlich |
| `--token-stdin`, `--token-env=NAME` | Das API-Token, aus der ersten Zeile der Standardeingabe oder aus der Umgebungsvariablen `NAME` |
| `--archive-account=ID` | Das Konto, dem die synchronisierten Dateien gehören; leer für das Konto von Paperless Sync |
| `--allow-local`, `--no-allow-local` | **Paperless läuft in meinem lokalen Netzwerk** |
| `--always-search`, `--no-always-search` | **Paperless immer in die globale Suche einbeziehen** |
| `--personal-always-search`, `--no-personal-always-search` | **Benutzern erlauben, Paperless in alle ihre Suchen einzubeziehen** |
| `--new-document-alerts`, `--no-new-document-alerts` | **Benutzern Benachrichtigungen über neue Dokumente erlauben** |
| `--create-account` | Legt das Suchkonto `nextcloud-search` in Paperless an, mit dem API-Token eines Superusers, das nicht gespeichert wird, und speichert die Einstellungen mit dem Token dieses Kontos |
| `--view-new-documents`, `--no-view-new-documents` | Mit `--create-account`: **Jedes neue Dokument ansehen lassen**, an, solange du es nicht ausschaltest |
| `--view-existing`, `--no-view-existing` | Mit `--create-account`: **Alles ansehen lassen, was Paperless hat**, an, solange du es nicht ausschaltest |

Auf einem Server, als Benutzer des Webservers:

```sh
printf '%s\n' "$PAPERLESS_TOKEN" | sudo -u www-data php occ paperless_unified_search:setup \
  --url=https://paperless.example.com --archive-account=paperless --token-stdin
```

Mit dem Token eines Superusers von Paperless, das das Suchkonto anlegt und sonst nirgends hingeht:

```sh
printf '%s\n' "$PAPERLESS_SUPERUSER_TOKEN" | sudo -u www-data php occ paperless_unified_search:setup \
  --url=https://paperless.example.com --archive-account=paperless --create-account --token-stdin
```

Mit Docker Compose und dem Image von Nextcloud, aus einer Datei, die nur du lesen kannst:

```sh
docker compose exec -T --user www-data nextcloud php occ paperless_unified_search:setup \
  --url=http://paperless:8000 --archive-account=paperless --allow-local --token-stdin \
  < paperless-token.txt
```

Mit Ansible, aus seinem Vault und ohne das Token in seiner Ausgabe:

```yaml
- name: Connect Paperless Unified Search to Paperless-ngx
  ansible.builtin.command:
    argv: [php, occ, paperless_unified_search:setup, --url=https://paperless.example.com,
           --archive-account=paperless, --token-stdin]
    chdir: /var/www/nextcloud
    stdin: "{{ vault_paperless_token }}"
  become: true
  become_user: www-data
  no_log: true
```

### Ein verborgenes Dokument erklären

Die Suche lässt jedes Dokument ohne Spur weg, das keine Datei des Archiv-Kontos hat, die der suchende Benutzer öffnen kann: Zwölf Dokumente, die `jamie` nicht öffnen darf, sehen genauso aus wie keines. `search` listet die Dokumente, die Paperless zuerst einordnet, standardmäßig 10 und mit `--limit` bis zu 50, und ob jedes dem Benutzer angezeigt wird, und `--explain` nennt den Grund für jedes, das nicht angezeigt wird:

```console
$ occ paperless_unified_search:search jamie invoice --limit=6 --explain
+-----+-----------------------------------+------------+--------------------------------------------------------------------------------+
| ID  | Title                             | Verdict    | File                                                                           |
+-----+-----------------------------------+------------+--------------------------------------------------------------------------------+
| 412 | Electricity invoice - August 2026 | shown      | /Paperless/2026/Electricity invoice - August 2026 [P412].pdf                   |
| 389 | Home insurance renewal            | not shared | /Private/Home insurance renewal [P389].pdf of paperless, not shared with jamie |
| 371 | Internet invoice - July 2026      | shown      | /Paperless/2026/Internet invoice - July 2026 [P371].pdf                        |
| 356 | Water bill 2026                   | no file    |                                                                                |
| 344 | Old invoice                       | not owned  | /Scans/Old invoice [P344].pdf of jamie                                         |
| 330 | Parking receipt                   | writable   | /Inbox/Parking receipt [P330].pdf of paperless, jamie may write it             |
+-----+-----------------------------------+------------+--------------------------------------------------------------------------------+
Paperless found 12 document(s) for "invoice"; 2 of the 6 above show to jamie.
Writable (330): jamie may change the file of the archive account paperless, or add files to its folder, so anyone with that share could have given it the marker of the document. Share it read-only with jamie.
Not shared (389): the archive account paperless has the file, but hasn't shared it with jamie. Share the file, or a folder that holds it, read-only with jamie.
Not owned (344): jamie sees a file with the marker of the document, but only the files of the archive account paperless stand for documents.
No file (356): no file of the archive account paperless has the marker of the document, such as [P356], in its name. The synchronization hasn't written it yet, or names files without it.
```

Drei weitere Ergebnisse kommen mit Einstellungen, die nicht jeder verwendet:

- `not tagged`: Paperless Sync lässt den Benutzer nur die Dokumente mit bestimmten Tags sehen (siehe *Tags, die ein Benutzer sehen darf*), und das Dokument hat keinen davon. Diese Frage kommt zuerst, gleich welche Dateien der Benutzer öffnen kann.
- `other owner`: Mit einem Archiv für jeden Benutzer von Paperless Sync sieht der Benutzer eine Datei mit der Kennung des Dokuments, aber Paperless nennt einen anderen Eigentümer.
- `writable mount`: Die Datei liegt in einem Teamordner oder externen Speicher, dem du [vertraust](#einem-teamordner-oder-externen-speicher-vertrauen), aber der Benutzer darf dort schreiben.

<picture>
  <source media="(prefers-color-scheme: dark)" srcset="docs/images/diagrams/why-a-document-does-not-show.de.dark.svg">
  <img src="docs/images/diagrams/why-a-document-does-not-show.de.svg" alt="Warum ein Dokument nicht angezeigt wird: Paperless findet Dokument 389, wenn jamie sucht, und occ paperless_unified_search:search jamie invoice --explain stellt nacheinander vier Fragen. Sieht jamie eine Datei des Archiv-Kontos mit [P389] im Namen? Dann wird das Dokument angezeigt, außer jamie darf diese Datei ändern oder Dateien in ihren Ordner legen: Dann ist sie mit Schreibrecht geteilt, denn jamie könnte sie so benannt haben, und sie nur lesend mit jamie zu teilen, zeigt sie an. Sonst: Hat das Archiv-Konto eine solche Datei in seinen eigenen Ordnern? Dann ist sie nicht mit jamie geteilt, und die Datei oder ihren Ordner nur lesend mit jamie zu teilen, zeigt sie an. Sonst: Sieht jamie eine Datei mit der Kennung eines anderen Kontos? Dann gehört sie nicht dem Archiv-Konto, denn nur Dateien des Archiv-Kontos stehen für Dokumente. Sonst gibt es keine Datei, und die Synchronisierung muss erst eine mit der Kennung im Namen schreiben.">
</picture>

Ohne `--explain` entscheidet `search` so wie die Suche selbst, mit einer Suche im Datei-Cache, und nennt jedes Dokument, das nicht angezeigt wird, `hidden`; mit der Option folgt für jede weitere Frage eine Suche im Datei-Cache, für die Dokumente, die noch nicht erklärt sind. `--json` schreibt die Dokumente für Skripte, jedes mit seinen Feldern `id`, `title`, `verdict`, `path` und `owner`. In einem Teamordner oder externen Speicher, dem du vertraust, wie unten, erscheint eine Datei, die der Benutzer schreiben darf, in der Tabelle als `writable mount` und in `--json` als `writable_mount`: Gib dem Benutzer dort auf den Ordner nur Leserechte.

Kennst du das Dokument, frag nach ihm allein, mit der Kennung seiner Datei als Begriff, gleich welche Wörter es enthält:

```sh
occ paperless_unified_search:search jamie '[P412]' --explain
```

Sieht das Konto des API-Tokens in Paperless kein solches Dokument, sagt der Befehl das und endet mit 1: Dann kann es kein Benutzer finden.

Ein Begriff wie `like:[P412]` findet die Dokumente, die Dokument 412 ähneln, nur für einen Benutzer, dem auch Dokument 412 angezeigt wird, wie in der Suche. Für alle anderen listet `search` kein Dokument auf und sagt stattdessen, ob ihnen Dokument 412 angezeigt wird, mit `--explain` auch, warum nicht, und `--json` nennt es in `hiddenSource`; *Suche ausprobieren* in den Einstellungen macht es genauso.

### Die ganze Einrichtung prüfen

`check` testet die Verbindung, was das Konto des API-Tokens darf, und das Archiv-Konto, mit einer Warnung, wenn Paperless Sync jedem Benutzer auch Kopien der Dokumente gibt, die er ansehen darf, die die Suche nicht zeigt, und vergleicht die Dokumente, die das Konto des API-Tokens in Paperless sieht, mit den Dateien, deren Namen ihre Kennungen tragen: denen des Archiv-Kontos und, wenn Paperless Sync jedem Benutzer die Dokumente gibt, die ihm gehören, denen des Benutzers jedes Eigentümers, in dessen Ordnern, so wie die Suche sie zählt:

```console
$ occ paperless_unified_search:check
✓ Paperless 3.3.0 (API 10) answers at https://paperless.example.com.
✓ The account of the API token may change no document, and may view correspondents, document types, tags and notes.
✓ The archive account is paperless, the account of Paperless Sync.
! Coverage: 1,180 of 1,234 Paperless document(s) have a file of the archive account. Without one, among others: 17, 18, 19, 20, 23, 31, 40, 41, 42, 57; --all names each.
! Shared: 2 users, 2 groups.
! /Paperless/Inbox is shared with the user sam with write permission, so the search shows sam none of the documents in it. Share it read-only.
```

Dokumente ohne Datei sind kein Fehler, solange die Suche andere zeigen kann: Die Synchronisierung hat sie vielleicht noch nicht geschrieben oder lässt manche absichtlich weg. Die Zeile nennt die ersten zehn mit ihrer ID und `check --all` jedes davon, ebenso die Zeile über Dateien, deren Dokument das Konto des API-Tokens in Paperless nicht sieht, etwa nachdem ein Dokument dort gelöscht wurde. Hat kein einziges Dokument eine Datei, etwa bei einem Archiv-Konto, dem keine der synchronisierten Dateien gehört, endet `check` mit 1 und sagt, was zu korrigieren ist. `search --explain` mit der Kennung eines solchen Dokuments, etwa `[P412]`, sagt, warum es nicht angezeigt wird.

Ein Konto des Tokens, das Dokumente ändern oder keine Korrespondenten, Dokumenttypen oder Tags ansehen darf, bekommt eine Zeile mit `!` und was zu ändern ist, ebenso eines, von dem Paperless nicht sagt, was es darf, ohne das Recht, seine UI-Einstellungen anzusehen; eine Frage danach, die nicht rechtzeitig beantwortet wird, sagt nur, die Prüfung erneut auszuführen. Keines davon lässt die Prüfung fehlschlagen.

Zuletzt listet `check`, mit wem das Archiv-Konto seine Dateien teilt: die Benutzer, Gruppen und Teams, jeden einmal, andere Empfänger wie Unterhaltungen von Talk, und die öffentlichen Links. Jede Freigabe, die Änderungen erlaubt, bekommt eine Warnung mit ihrem Pfad und ihrem Empfänger, denn wer in das Archiv schreiben darf, könnte einer Datei die Kennung eines beliebigen Dokuments geben, und die Suche zeigt ihm keines der Dokumente darin. `check` endet trotzdem mit 0, denn die Suche zeigt den anderen weiter Dokumente.

Für ein Monitoring schreibt `check --json` statt der Zeilen ein Objekt, mit demselben Exit-Code:

```console
$ occ paperless_unified_search:check --json
{
    "showsDocuments": true,
    "paperless": {
        "url": "https://paperless.example.com",
        "answers": true,
        "version": "3.3.0",
        "apiVersion": "10",
        "failure": null
    },
    "archiveAccount": "paperless",
    "documents": {
        "count": 1234,
        "withFile": 1232,
        "withoutFile": [
            1198,
            1233
        ],
        "withoutDocument": []
    },
    "searchesFailSince": null,
    "messages": [
        {
            "level": "ok",
            "text": "Paperless 3.3.0 (API 10) answers at https://paperless.example.com."
        }
    ]
}
```

- **`showsDocuments`** ist, was der Exit-Code sagt: ob die Suche ein Dokument zeigen kann.
- **`paperless`** enthält die Antwort auf den Test der Verbindung oder in `failure` den [Code seines Fehlers](https://dennis-otto.github.io/paperless-unified-search/de/reference.html#die-routen-der-einstellungen), etwa `timeout` oder `unauthorized`.
- **`documents`** zählt, was Paperless hat und wie viele davon eine Datei haben, und nennt jedes ohne Datei und jede Datei ohne Dokument mit seiner ID, auch ohne `--all`. Was Paperless nicht sagt, ist `null`.
- **`searchesFailSince`** ist der Moment der letzten fehlgeschlagenen Suche, solange seither keine funktioniert hat.
- **`messages`** sind die Zeilen von `check`, jede mit ihrem `level`: `ok`, `warning` oder `error`. Ein Fehler geht auch in die Fehlerausgabe.

### Einem Teamordner oder externen Speicher vertrauen

Ein Teamordner, oder ein externer Speicher, der für mehrere Benutzer oder Gruppen eingebunden ist, hat kein eigenes Konto, dem seine Dateien gehören: Nextcloud nennt jeden Benutzer, der dort eine Datei sieht, als ihren Besitzer, daher kann das Archiv-Konto eine solche Einbindung nicht benennen. `trusted-mounts` vertraut ihr neben dem Archiv-Konto, einem Teamordner mit seiner ID, wie `occ groupfolders:list` sie zeigt, und einem externen Speicher mit seiner Mount-ID, wie `occ files_external:list` sie zeigt. Die Namen ersetzen die gespeicherten:

```console
$ occ paperless_unified_search:trusted-mounts team:3 external:7
Trusted mounts: team:3, external:7. Their files stand for documents for each user who may only read them there.
```

Eine Datei mit der Kennung eines Dokuments in einer solchen Einbindung steht dann für dieses Dokument, für jeden Benutzer, der sie dort nur lesen darf, und die Einstellungen nennen die vertrauenswürdigen Einbindungen unter den Freigaben. Ein Benutzer, der dort eine Datei ändern oder Dateien in ihren Ordner legen darf, sieht keines ihrer Dokumente, denn er hätte einer Datei jede Kennung geben können. Vertraue also nur einer Einbindung, die niemand außer der Synchronisierung beschreibt, auch außerhalb von Nextcloud, etwa dem Medienordner von Paperless, für eine Gruppe nur lesend eingebunden. Ein externer Speicher, den ein Benutzer in seinen persönlichen Einstellungen hinzufügt, zählt nie, und auch keine Datei, die ein Benutzer aus der Einbindung heraus teilt. `--none` vertraut wieder keiner. `trusted-mounts` und `check` warnen beide vor einer vertrauenswürdigen Einbindung, von der das Archiv-Konto nichts sieht, etwa einer mit vertippter ID. `check` kann die Dateien einer vertrauenswürdigen Einbindung nicht zählen, die keinem Konto gehören, und sagt das; ohne eine Datei des Archiv-Kontos schlägt es dann nicht fehl.

### In der Übersicht der Verwaltung

**Administrationseinstellungen → Übersicht** prüft die App unter den anderen Prüfungen der Einrichtung von Nextcloud, ebenso `occ setupchecks`. Sie warnt, mit einem Link auf die Einstellungen der App, wenn:

- die Suche aus einem Grund, den ein Administrator beheben kann, keine Paperless-Dokumente zeigt: ein Token, das Nextcloud nicht mehr entschlüsseln kann, kein Archiv-Konto oder eines, das nicht existiert, oder eine fehlgeschlagene Suche, nach der keine mehr funktioniert hat;
- das Archiv-Konto Dateien mit Schreibrecht teilt;
- Paperless Sync jedem Benutzer auch Kopien der Dokumente gibt, die er ansehen darf, die die Suche nicht zeigt, mit einem Link auf das, [was du tun kannst](https://dennis-otto.github.io/paperless-unified-search/de/troubleshooting.html#paperless-sync-gibt-jedem-benutzer-ein-eigenes-archiv);
- der letzte Test der Verbindung ergab, dass das Konto des Tokens Dokumente ändern oder nicht ansehen darf, was die Treffer zeigen.

Sonst nennt sie das Paperless, mit dem die App verbunden ist, mit der Version seiner letzten Antwort, und wie das Archiv geteilt ist. Sie liest nur, was die App gespeichert hat, und die Freigaben in der Datenbank von Nextcloud, und sendet keine Anfrage an Paperless, also öffnet sich die Übersicht so schnell wie ohne sie.

<!-- --8<-- [end:automation-details] -->

</details>

<!-- --8<-- [start:security-and-privacy] -->

## Sicherheit und Datenschutz

**Das API-Token** bleibt auf dem Server:

- Nur der verschlüsselte Zugangsdatenmanager von Nextcloud speichert es. Es geht nie an den Browser zurück und nur an den Paperless-Server, für den es gespeichert wurde.
- Das Speichern der Einstellungen und das Trennen der Verbindung fragen nach dem Passwort des Administrators, wenn es in den letzten 30 Minuten nicht bestätigt wurde.
- `occ` nimmt das Token von seiner Standardeingabe oder aus einer Umgebungsvariablen, nie von der Befehlszeile, wo andere es lesen könnten.
- Das Token eines Superusers, das das Suchkonto anlegt, dient nur dazu und wird nie gespeichert oder protokolliert.

**Nextcloud entscheidet, wer was sieht:**

- Ein Dokument erscheint nur für einen Benutzer, der seine Datei öffnen kann, die des Archiv-Kontos oder die des Eigentümers, den Paperless Sync nennt, und sie nur lesen darf: Eine Datei, die der Benutzer ändern darf, könnte die Kennung jedes Dokuments tragen. Die Einstellungen, `occ paperless_unified_search:check` und die Übersicht warnen vor jeder Freigabe des Archivs, die Änderungen erlaubt.
- Ein Benutzer, den Paperless Sync nur die Dokumente mit bestimmten Tags sehen lässt, trifft überall, wo die App ein Dokument zeigt, nur auf die, die in Paperless einen davon tragen.
- Das Dashboard, die Benachrichtigungen und der Link des Smart Pickers folgen derselben Regel.
- **Suche ausprobieren** zeigt Administratoren, welche Dokumente ein Benutzer findet, nur mit ihren IDs, Titeln und Tags. Das Audit-Protokoll der App *Auditing / Logging* (`admin_audit`) hält fest, wer als wer gesucht hat, gleich bei welcher Protokollstufe, ebenso das Protokoll von Nextcloud auf der Stufe info, beide ohne den Begriff.

**Suchbegriffe gehen nur nach einer Wahl an Paperless,** von Server zu Server, nie vom Browser:

- wenn der Benutzer **Verbundene Dienste durchsuchen** einschaltet, in den persönlichen Einstellungen **Meine Paperless-Dokumente immer durchsuchen** gewählt hat oder im Smart Picker **Paperless-Dokumente** wählt, oder wenn ein Client die API nach dieser Suche fragt;
- bei jeder Suche jedes Benutzers, wenn ein Administrator **Paperless immer in die globale Suche einbeziehen** einschaltet;
- aus den gespeicherten Suchen der Benachrichtigungen, die ein Hintergrundjob schickt, sobald Dokumente mit Dateien neu sind, wie die persönlichen Einstellungen über dem Feld sagen.

**Was in Nextcloud bleibt:** die Einstellungen, das Token und die letzten 20 Probleme der Suche, ohne das Token, den Suchbegriff und die Abfrage einer URL. Der Cache behält Namen zehn Minuten lang und die neuesten Dokumente, ohne ihren Text, eine Minute lang. Kein Dokument und kein Index wird gespeichert.

**Das lokale Netzwerk bleibt geschützt.** **Paperless läuft in meinem lokalen Netzwerk** hebt den Schutz von Nextcloud nur für die Anfragen dieser App an die Paperless-URL der Einstellungen auf, die keiner Weiterleitung folgen.

**Jedes Release lässt sich prüfen:** Es hat SBOMs als SPDX und CycloneDX, die Hinweise zu seinen Abhängigkeiten, eine abgetrennte Signatur und öffentliche Build-Provenienz von Sigstore. Psalm, CodeQL, Gitleaks und Dependency Review prüfen jeden Pull Request, und OpenSSF Scorecard jede Woche das Repository.

Das [Sicherheitsdesign](https://github.com/Dennis-Otto/paperless-unified-search/blob/main/docs/security.md) nennt die Bedrohungen, ihre Gegenmaßnahmen und die Risiken, die bleiben, und [SECURITY.md](https://github.com/Dennis-Otto/paperless-unified-search/blob/main/SECURITY.md) sagt, wie du ein Sicherheitsproblem meldest; beide auf Englisch.

<!-- --8<-- [end:security-and-privacy] -->

**Vertrauen:**
[![Docker E2E](https://github.com/Dennis-Otto/paperless-unified-search/actions/workflows/e2e.yml/badge.svg)](https://github.com/Dennis-Otto/paperless-unified-search/actions/workflows/e2e.yml)
[![Schnelle Prüfungen: Secret Scan und Dependency Review](https://github.com/Dennis-Otto/paperless-unified-search/actions/workflows/quick-checks.yml/badge.svg)](https://github.com/Dennis-Otto/paperless-unified-search/actions/workflows/quick-checks.yml)
[![CodeQL](https://github.com/Dennis-Otto/paperless-unified-search/actions/workflows/codeql.yml/badge.svg)](https://github.com/Dennis-Otto/paperless-unified-search/actions/workflows/codeql.yml)
[![SBOM](https://github.com/Dennis-Otto/paperless-unified-search/actions/workflows/sbom.yml/badge.svg)](https://github.com/Dennis-Otto/paperless-unified-search/actions/workflows/sbom.yml)
[![OpenSSF Scorecard](https://api.scorecard.dev/projects/github.com/Dennis-Otto/paperless-unified-search/badge)](https://scorecard.dev/viewer/?uri=github.com/Dennis-Otto/paperless-unified-search)
[![OpenSSF Best Practices](https://www.bestpractices.dev/projects/14256/badge)](https://www.bestpractices.dev/projects/14256)
[![REUSE](https://api.reuse.software/badge/github.com/Dennis-Otto/paperless-unified-search)](https://api.reuse.software/info/github.com/Dennis-Otto/paperless-unified-search)

## Entwicklung

Installiere die Abhängigkeiten und führe jede Prüfung der CI aus; der Dev-Container in `.devcontainer/` hat die Werkzeuge bereit:

```bash
composer install
bash scripts/check.sh
```

Lies [CONTRIBUTING.md](https://github.com/Dennis-Otto/paperless-unified-search/blob/main/CONTRIBUTING.md), bevor du einen Pull Request öffnest; die [Architektur](https://github.com/Dennis-Otto/paperless-unified-search/blob/main/docs/architecture.md) erklärt, wie die App innen funktioniert. Beide sind auf Englisch.

<details>
<summary><b>Was die Prüfungen tun, und wie ein Pull Request sich selbst repariert</b></summary>

`scripts/check.sh` prüft Composer, `appinfo/info.xml` gegen das Schema des App Stores, die PHP-Syntax, den Coding-Standard, Psalm, PHPUnit, das Paket, das krankerl mit `scripts/check-package.sh` baut, und mit `scripts/check-project.sh` das JavaScript mit den Tests der Seite der Einstellungen, jede Zeile und jeden Zweig davon, die Übersetzungen, die Bilder der READMEs, eine eigene Beschreibung für jede Seite der Website und dass jedes Diagramm von oben nach unten verläuft, mit einem Titel und einer Beschreibung für Screenreader.

Schlägt eine Prüfung fehl, erklärt sie sich selbst: was sie gefunden hat, warum das wichtig ist und wie es sich beheben lässt, mit den Befehlen dafür, in der Zusammenfassung der Prüfung und in einem Kommentar am Pull Request, auch an einem aus einem Fork. Die Erklärungen der Prüfungen nur dieser App, etwa der End-to-End-Tests und der Demo, stehen in [`.github/checks.project.toml`](.github/checks.project.toml), und `scripts/check-project.sh` schlägt fehl, solange einer erforderlichen Prüfung oder einem Schritt eine fehlt.

Was ein Befehl beheben kann, behebt ein Pull Request selbst:

- `node scripts/check-l10n.mjs --write` schreibt einen JavaScript-Katalog in `l10n/`, der hinter seinem JSON-Katalog zurückliegt, neu.
- `bash scripts/versions.sh --write` schreibt die Versionen von Nextcloud und PHP aus `appinfo/info.xml` in die READMEs, die Seiten der Website und die Beschreibungen im App Store. So behebt der Pull Request des Upstream-Bots für ein neues Nextcloud, der nur `max-version` anhebt, seine Dokumentation selbst, wie die [Anleitung für Releases](https://github.com/Dennis-Otto/paperless-unified-search/blob/main/docs/releases.md) zeigt.

<picture>
  <source media="(prefers-color-scheme: dark)" srcset="docs/images/diagrams/when-a-check-of-the-app-fails.de.dark.svg">
  <img src="docs/images/diagrams/when-a-check-of-the-app-fails.de.svg" alt="Wenn eine Prüfung der App fehlschlägt: Ein Pull Request führt die Prüfungen nur dieser App aus, etwa nextcloud, die End-to-End-Tests, oder den Schritt Checks of this project von scripts/check.sh. Schlägt eine fehl, schreibt ihr letzter Schritt ihre Erklärung aus .github/checks.project.toml in die Zusammenfassung der Prüfung und als ihre Anmerkung: was sie gefunden hat, warum das wichtig ist und wie es sich beheben lässt. Nach den Prüfungen hält der PR-Coach einen Kommentar am Pull Request mit dieser Erklärung aktuell, auch an einem Pull Request aus einem Fork. Wo ein Befehl behebt, was die Prüfung gefunden hat, legt der Fix-Bot die Korrektur als Commit auf einen Branch dieses Repositorys und schlägt sie an einem Fork vor; sonst sagt die Erklärung der Person, was zu tun ist, und der nächste Push führt die Prüfungen erneut aus.">
</picture>

Das Archiv für den Betrieb lässt Tests, Werkzeuge für Releases, die Entwicklungsabhängigkeiten von Composer, Screenshots und die Metadaten des Repositorys absichtlich weg. Gepackt wird mit [Krankerl](https://github.com/ChristophWurst/krankerl), und `scripts/check-package.sh` prüft das fertige Archiv.

</details>

### Mutationstests

Jede Woche ändert [Infection](https://infection.github.io/) den Code in kleinen Schritten, einen Mutanten nach dem anderen, und die Unit-Tests müssen jede Änderung bemerken.

<details>
<summary><b>Wie die Mutationstests funktionieren, und wie du sie ausführst</b></summary>

Jede Zeile von `lib/` läuft in einem Unit-Test, aber eine Zeile, die läuft, ist damit noch nicht geprüft. Jede Woche lässt der Workflow Mutation [Infection](https://infection.github.io/) den Code in kleinen Schritten ändern, einen Mutanten nach dem anderen, und die Unit-Tests gegen jede Änderung laufen. Die Tests bemerken jeden Mutanten außer denen, die nichts an dem ändern, was die App tut, 51 von 3.794 im November 2026, die [`infection.json5`](infection.json5) mit dem Grund aufführt. Also ist die Punktzahl, das *covered code MSI*, 100 %, und ein Mutant, der entkommt, ist eine Lücke in den Tests oder eine Änderung ohne Unterschied, die dort zu erklären ist.

<picture>
  <source media="(prefers-color-scheme: dark)" srcset="docs/images/diagrams/the-mutation-tests.de.dark.svg">
  <img src="docs/images/diagrams/the-mutation-tests.de.svg" alt="Die Mutationstests: Infection ändert den Code von lib/ jedes Mal an einer kleinen Stelle, ein Mutant, etwa ein Vergleich, der seine Grenze einschließt, oder ein Aufruf, der wegfällt, und führt die Unit-Tests aus, die die geänderte Zeile abdecken. Schlägt ein Test fehl, ist der Mutant getötet. Bestehen alle Tests, ist der Mutant entkommen. Macht die Änderung einen Unterschied, fehlt ein Test, und ein neuer Test oder eine schärfere Zusicherung tötet den Mutanten. Macht sie keinen, ist es ein äquivalenter Mutant, den infection.json5 mit dem Grund aufführt. Die Punktzahl zählt die getöteten Mutanten unter allen, die nicht aufgeführt sind, und bleibt bei 100 %.">
</picture>

Um sie selbst auszuführen, mit PHP 8.3 oder neuer und pcov oder Xdebug und [dem PHAR von Infection](https://github.com/infection/infection/releases):

```bash
composer install
php infection.phar --threads=max
```

Während du an einer Datei arbeitest, ändert `--filter` nur diese, etwa `--filter=lib/Command/Search.php`, und prüft ihre Mutanten in Sekunden. Ein Mutant, der entkommt, bekommt einen Test dessen, was Nutzer oder Administratoren bemerken würden, etwa ein Limit von genau 50 oder ein Korrespondent und ein Dokumenttyp mit derselben ID, die jeweils ihren eigenen Namen behalten; nur eine Änderung ohne Unterschied kommt in `infection.json5`, über ihre Zeile und mit dem Grund.

Die Unit-Tests lassen die App gegen Nachbildungen von Nextcloud laufen, die sich wie Nextcloud verhalten: [`MemoryAppConfig`](tests/Unit/MemoryAppConfig.php) für die Konfiguration der Apps, die wie Nextcloud den Standardwert für einen Lazy-Wert liefert, nach dem ein Lesen ohne das Lazy-Flag fragt, und [`MemoryCache`](tests/Unit/MemoryCache.php) für den verteilten Cache.

</details>

### Docker-End-to-End-Tests

Die Docker-Suite lässt die App in jeder unterstützten Version von Nextcloud gegen einen Mock von Paperless laufen, die Vertragstests gegen ein echtes Paperless-ngx 2.20 und 3.x.

```bash
bash tests/e2e/run.sh       # one Nextcloud version
bash tests/e2e/run-all.sh   # every supported version at the same time, as the CI does
bash tests/e2e/upgrade.sh   # the upgrade from the last release to the checkout
```

<details>
<summary><b>Was die End-to-End-Tests abdecken, und wann sie laufen</b></summary>

Die Suite startet ein sauberes Nextcloud mit der App als Custom App und einem deterministischen Mock der Paperless-API. Sie deckt ab:

- **Die Suche:** den echten OCS-Endpunkt, welcher Benutzer welche Datei findet, den Smart Picker und die Links, die er einfügt, und die Treffer für Browser, iOS und Android.
- **occ und die Einstellungen:** die Einrichtung mit occ, die erklärte Suche, *Suche ausprobieren*, das nur Administratoren aufrufen dürfen, `check` und die Warnung der Übersicht.
- **Fehler:** Paperless schlägt fehl und bricht eine Verbindung ab, und *Probleme der Suche* zeigt es ohne den Begriff oder das Token.
- **Den Browser:** in Chromium die Barrierefreiheit der Einstellungen, ihre Meldung für jede Antwort, auch im Wartungsmodus, und den Dialog der Suche auf einem Laptop und einem Smartphone, vom Begriff bis zur Datei im Viewer.
- **Das Protokoll:** Die Suite schlägt bei jedem Fehler der App im Protokoll von Nextcloud fehl, bei jedem Hinweis, jeder Warnung und jeder Deprecation von PHP in einer Datei der App und bei jeder Warnung, die kein Test hervorruft; [das Protokoll von Nextcloud](tests/e2e/README.md#the-log-of-nextcloud) erklärt jeden Fund.
- **Das Upgrade:** [`upgrade.sh`](tests/e2e/README.md#the-upgrade-from-the-last-release) installiert das letzte Release aus dem App Store, geprüft, richtet es ein und aktualisiert es auf den Checkout: Die Einstellungen, das Token und die Treffer müssen bleiben.

Um Zeit zu sparen, geht ein Pull Request den Dialog der Suche auf einem Smartphone und das Upgrade nur mit der neuesten unterstützten Nextcloud durch; ein Push auf `main`, der wöchentliche Lauf und ein von Hand gestarteter prüfen jede Version.

Die [Vertragstests](tests/e2e/README.md#against-a-real-paperless-ngx) prüfen, dass die Felder, Daten, Ausschnitte, Seiten, Namen, Eigentümer und Fehler eines echten Paperless so bleiben, wie die App sie liest. Außerdem senden sie die Anfragen der App auch an den Mock und schlagen bei jedem Unterschied in der Form seiner Antworten fehl, damit die Docker-Suite keinem Mock glaubt, den Paperless hinter sich gelassen hat:

```bash
PAPERLESS=3 bash tests/e2e/paperless-contract.sh   # or PAPERLESS=2
```

In der CI:

- **Die Pflichtprüfung `nextcloud`** führt die Tests gegen jede unterstützte Version in einem Job aus, `paperless (2)` und `paperless (3)` die Vertragstests. Ein Pull Request, der keine Datei ändert, die sie abdecken, etwa einer der Dokumentation, besteht sie in Sekunden.
- **Die Images von Nextcloud sind [festgeschrieben](tests/e2e/README.md#the-images-of-nextcloud)**, und Renovate bringt jedes neue Release als eigenen Pull Request, sodass ein neues Release von Nextcloud nicht alle offenen Pull Requests auf einmal fehlschlagen lässt.
- **Jeden Montag** läuft die Prüfung auch gegen das neueste Release hinter jedem gleitenden Tag von Nextcloud. Bricht das die App, öffnet sie das Issue *A supported Nextcloud release breaks the app* mit den Versionen, die fehlschlagen, und schließt es, sobald sie wieder bestehen.

Setze `KEEP_E2E=1`, um die Container zur Untersuchung laufen zu lassen. Die [Matrix der mobilen Tests](https://github.com/Dennis-Otto/paperless-unified-search/blob/main/tests/e2e/MANUAL_MOBILE_TESTS.md) beschreibt die letzten Prüfungen mit den offiziellen Clients.

</details>

### Screenshots

Jedes Bild dieser Seite kommt aus einem Skript, damit es zeigt, was Benutzer sehen, und ein Bot erneuert die Bilder nach jeder Änderung der App.

<details>
<summary><b>Wie die Bilder entstehen und erneuert werden</b></summary>

Die Screenshots in `screenshots/`, die Animationen der Suche und der Einrichtung in `docs/images/`, hell und dunkel, und die Social Preview `.github/social-preview.png`, die GitHub und Chats zu einem Link auf das Repository zeigen, kommen aus einem Skript, damit sie zeigen, was Benutzer sehen:

```bash
bash scripts/screenshots.sh
```

Es startet die Docker-Suite unter einem eigenen Projekt mit einer Demo: dem Archiv-Konto `paperless`, dessen synthetische Dokumente nur lesend mit `jamie` geteilt sind, und einem Mock von Paperless, der drei davon für „invoice“ findet. Chromium macht dann Folgendes:

- Es sucht, öffnet einen Treffer, grenzt die Suche mit dem Datumsfilter auf Juli 2026 ein, verlinkt ein Dokument aus dem Smart Picker und probiert in den Einstellungen eine Suche aus, hell und dunkel, auf einem Laptop und einem Smartphone.
- Es nimmt die Suche und die Einrichtung als Animationen auf, von denen jede mit ihrem Ergebnis in einem Rahmen beginnt. `scripts/screenshot-media.sh` macht neben jeder das Video, das die Website an ihrer Stelle abspielt, und verkleinert jedes PNG, ohne ein Pixel zu ändern.
- Es prüft, was jedes Bild zeigt: Die nach Datum eingegrenzte Suche schlägt etwa fehl, wenn ein Paperless-Treffer außerhalb des Juli erscheint.

Die Uhr des Browsers steht in jedem Lauf auf demselben Morgen, also ergeben zwei Läufe dieselben Pixel. Setze `KEEP_SCREENSHOTS=1`, um dich danach in der Demo umzusehen.

Die Animation von [In drei Minuten ausprobieren](#in-drei-minuten-ausprobieren) kommt dagegen aus dem echten Paperless-ngx und Nextcloud der Demo. Während die Demo läuft, meldet sich `--demo` als `jamie` an, sucht nach *invoice*, öffnet die Verlängerung der Hausratversicherung und schreibt nur `screenshots/demo-search-and-open.gif`. [Die Anleitung der Demo](https://github.com/Dennis-Otto/paperless-unified-search/blob/main/demo/README.md#record-the-animation) sagt, wie zwei frische Demos dieselben Pixel ergeben und wie der wöchentliche Lauf die Animation aktuell hält.

```bash
bash demo/seed.sh
bash scripts/screenshots.sh --demo
```

Selbst ausführen musst du es selten:

- **In einem Pull Request,** der eine Datei von `.github/screenshots-paths.txt` ändert, etwa das CSS oder ein Template, nimmt die visuelle Prüfung die Bilder auf und kommentiert die, die anders aussehen. Ihr Artefakt zeigt jedes vorher und nachher, mit einem roten Rahmen um jede Änderung.
- **Nach dem Merge,** nach jedem Release und jede Woche nimmt der Screenshot-Bot sie auf `main` auf und hält einen Pull Request, *docs: update the screenshots*, der sich selbst mergt, sobald jede Prüfung besteht.

<picture>
  <source media="(prefers-color-scheme: dark)" srcset="docs/images/diagrams/renewing-the-pictures.de.dark.svg">
  <img src="docs/images/diagrams/renewing-the-pictures.de.svg" alt="Wie die Bilder neu entstehen: Ein Pull Request, der eine Datei von screenshots-paths.txt ändert, etwa das CSS oder ein Template, startet die visuelle Prüfung. scripts/screenshots.sh nimmt jeden Screenshot und die Social Preview aus der Demo auf, mit derselben Uhr und denselben Daten in jedem Lauf, und der Vergleich des Screenshot-Bots behält jedes Bild, dessen Pixel gleich geblieben sind. Haben sich Pixel geändert, nennt ein Kommentar am Pull Request die Bilder, mit einem Artefakt, das jedes vorher und nachher zeigt und die geänderten Pixel in Rot. Nach dem Merge, nach jedem Release, jede Woche und auf Wunsch nimmt der Screenshot-Bot die Bilder ebenso auf main auf. Haben sich Pixel geändert, hält er einen Pull Request, docs: update the screenshots, der sich selbst mergt, sobald jede Prüfung besteht; ist die Social Preview darunter, bittet er, sie in den Einstellungen des Repositorys hochzuladen.">
</picture>

</details>

### Releases

Der Release-Bot mergt den Pull Request des nächsten Releases einmal am Tag, wenn seine Prüfungen bestehen, und sofort, wenn er eine Schwachstelle behebt. Seine Version folgt aus den Titeln der gemergten Pull Requests, seine Notizen aus ihren Dateien in `changelog.d/`. Sein Merge veröffentlicht das signierte Paket mit seinen SBOMs und seiner Build-Provenienz, dann dasselbe Paket im Nextcloud App Store, danach so geprüft, wie Benutzer es prüfen können. [Die Anleitung der Releases](https://github.com/Dennis-Otto/paperless-unified-search/blob/main/docs/releases.md) zeigt jeden Schritt.

Die Entscheidungen des Projekts und was du von der Unterstützung erwarten kannst, beschreiben [GOVERNANCE.md](https://github.com/Dennis-Otto/paperless-unified-search/blob/main/GOVERNANCE.md), [SUPPORT.md](https://github.com/Dennis-Otto/paperless-unified-search/blob/main/SUPPORT.md) und [CODE_OF_CONDUCT.md](https://github.com/Dennis-Otto/paperless-unified-search/blob/main/CODE_OF_CONDUCT.md).

## Lizenz

AGPL-3.0-or-later. Siehe [LICENSE](https://github.com/Dennis-Otto/paperless-unified-search/blob/main/LICENSE).
