---
description: "An Paperless Unified Search arbeiten: jede Prüfung der CI, die Mutationstests, die End-to-End-Tests mit Docker und das Skript für die Bilder ausführen und sehen, wie ein Release entsteht."
---

# Entwicklung

[← README](https://github.com/Dennis-Otto/paperless-unified-search/blob/main/README.de.md) · [Architektur](architecture.md) · [Sicherheitsdesign](security.md) · [Roadmap](roadmap.de.md) · [Releases](releases.md)

Was du brauchst, um die App zu ändern: ihre Prüfungen, ihre Tests, ihre Bilder und ihre Releases.

## Die Prüfungen ausführen

Installiere die Abhängigkeiten und führe jede Prüfung der CI aus; der Dev-Container in `.devcontainer/` hat die Werkzeuge bereit:

```bash
composer install
bash scripts/check.sh
```

Lies [CONTRIBUTING.md](https://github.com/Dennis-Otto/paperless-unified-search/blob/main/CONTRIBUTING.md), bevor du einen Pull Request öffnest; die [Architektur](https://github.com/Dennis-Otto/paperless-unified-search/blob/main/docs/architecture.md) erklärt, wie die App innen funktioniert. Beide sind auf Englisch.

`scripts/check.sh` prüft Composer, `appinfo/info.xml` gegen das Schema des App Stores, die PHP-Syntax, den Coding-Standard, Psalm, PHPUnit, das Paket, das krankerl mit `scripts/check-package.sh` baut, und mit `scripts/check-project.sh` das JavaScript mit den Tests der Seite der Einstellungen, jede Zeile und jeden Zweig davon, die Übersetzungen, die Bilder der READMEs, eine eigene Beschreibung für jede Seite der Website und dass jedes Diagramm von oben nach unten verläuft, mit einem Titel und einer Beschreibung für Screenreader.

Schlägt eine Prüfung fehl, erklärt sie sich selbst: was sie gefunden hat, warum das wichtig ist und wie es sich beheben lässt, mit den Befehlen dafür, in der Zusammenfassung der Prüfung und in einem Kommentar am Pull Request, auch an einem aus einem Fork. Die Erklärungen der Prüfungen nur dieser App, etwa der End-to-End-Tests und der Demo, stehen in [`.github/checks.project.toml`](https://github.com/Dennis-Otto/paperless-unified-search/blob/main/.github/checks.project.toml), und `scripts/check-project.sh` schlägt fehl, solange einer erforderlichen Prüfung oder einem Schritt eine fehlt.

Was ein Befehl beheben kann, behebt ein Pull Request selbst:

- `node scripts/check-l10n.mjs --write` schreibt einen JavaScript-Katalog in `l10n/`, der hinter seinem JSON-Katalog zurückliegt, neu.
- `bash scripts/versions.sh --write` schreibt die Versionen von Nextcloud und PHP aus `appinfo/info.xml` in die READMEs, die Seiten der Website und die Beschreibungen im App Store. So behebt der Pull Request des Upstream-Bots für ein neues Nextcloud, der nur `max-version` anhebt, seine Dokumentation selbst, wie die [Anleitung für Releases](https://github.com/Dennis-Otto/paperless-unified-search/blob/main/docs/releases.md) zeigt.

<picture>
  <source media="(prefers-color-scheme: dark)" srcset="images/diagrams/when-a-check-of-the-app-fails.de.dark.svg">
  <img src="images/diagrams/when-a-check-of-the-app-fails.de.svg" alt="Wenn eine Prüfung der App fehlschlägt: Ein Pull Request führt die Prüfungen nur dieser App aus, etwa nextcloud, die End-to-End-Tests, oder den Schritt Checks of this project von scripts/check.sh. Schlägt eine fehl, schreibt ihr letzter Schritt ihre Erklärung aus .github/checks.project.toml in die Zusammenfassung der Prüfung und als ihre Anmerkung: was sie gefunden hat, warum das wichtig ist und wie es sich beheben lässt. Nach den Prüfungen hält der PR-Coach einen Kommentar am Pull Request mit dieser Erklärung aktuell, auch an einem Pull Request aus einem Fork. Wo ein Befehl behebt, was die Prüfung gefunden hat, legt der Fix-Bot die Korrektur als Commit auf einen Branch dieses Repositorys und schlägt sie an einem Fork vor; sonst sagt die Erklärung der Person, was zu tun ist, und der nächste Push führt die Prüfungen erneut aus.">
</picture>

Das Archiv für den Betrieb lässt Tests, Werkzeuge für Releases, die Entwicklungsabhängigkeiten von Composer, Screenshots und die Metadaten des Repositorys absichtlich weg. Gepackt wird mit [Krankerl](https://github.com/ChristophWurst/krankerl), und `scripts/check-package.sh` prüft das fertige Archiv.

## Mutationstests

Jede Woche ändert [Infection](https://infection.github.io/) den Code in kleinen Schritten, einen Mutanten nach dem anderen, und die Unit-Tests müssen jede Änderung bemerken.

Jede Zeile von `lib/` läuft in einem Unit-Test, aber eine Zeile, die läuft, ist damit noch nicht geprüft. Jede Woche lässt der Workflow Mutation [Infection](https://infection.github.io/) den Code in kleinen Schritten ändern, einen Mutanten nach dem anderen, und die Unit-Tests gegen jede Änderung laufen. Die Tests bemerken jeden Mutanten außer denen, die nichts an dem ändern, was die App tut, 51 von 3.794 im November 2026, die [`infection.json5`](https://github.com/Dennis-Otto/paperless-unified-search/blob/main/infection.json5) mit dem Grund aufführt. Also ist die Punktzahl, das *covered code MSI*, 100 %, und ein Mutant, der entkommt, ist eine Lücke in den Tests oder eine Änderung ohne Unterschied, die dort zu erklären ist.

<picture>
  <source media="(prefers-color-scheme: dark)" srcset="images/diagrams/the-mutation-tests.de.dark.svg">
  <img src="images/diagrams/the-mutation-tests.de.svg" alt="Die Mutationstests: Infection ändert den Code von lib/ jedes Mal an einer kleinen Stelle, ein Mutant, etwa ein Vergleich, der seine Grenze einschließt, oder ein Aufruf, der wegfällt, und führt die Unit-Tests aus, die die geänderte Zeile abdecken. Schlägt ein Test fehl, ist der Mutant getötet. Bestehen alle Tests, ist der Mutant entkommen. Macht die Änderung einen Unterschied, fehlt ein Test, und ein neuer Test oder eine schärfere Zusicherung tötet den Mutanten. Macht sie keinen, ist es ein äquivalenter Mutant, den infection.json5 mit dem Grund aufführt. Die Punktzahl zählt die getöteten Mutanten unter allen, die nicht aufgeführt sind, und bleibt bei 100 %.">
</picture>

Um sie selbst auszuführen, mit PHP 8.3 oder neuer und pcov oder Xdebug und [dem PHAR von Infection](https://github.com/infection/infection/releases):

```bash
composer install
php infection.phar --threads=max
```

Während du an einer Datei arbeitest, ändert `--filter` nur diese, etwa `--filter=lib/Command/Search.php`, und prüft ihre Mutanten in Sekunden. Ein Mutant, der entkommt, bekommt einen Test dessen, was Nutzer oder Administratoren bemerken würden, etwa ein Limit von genau 50 oder ein Korrespondent und ein Dokumenttyp mit derselben ID, die jeweils ihren eigenen Namen behalten; nur eine Änderung ohne Unterschied kommt in `infection.json5`, über ihre Zeile und mit dem Grund.

Die Unit-Tests lassen die App gegen Nachbildungen von Nextcloud laufen, die sich wie Nextcloud verhalten: [`MemoryAppConfig`](https://github.com/Dennis-Otto/paperless-unified-search/blob/main/tests/Unit/MemoryAppConfig.php) für die Konfiguration der Apps, die wie Nextcloud den Standardwert für einen Lazy-Wert liefert, nach dem ein Lesen ohne das Lazy-Flag fragt, und [`MemoryCache`](https://github.com/Dennis-Otto/paperless-unified-search/blob/main/tests/Unit/MemoryCache.php) für den verteilten Cache.

## Docker-End-to-End-Tests

Die Docker-Suite lässt die App in jeder unterstützten Version von Nextcloud gegen einen Mock von Paperless laufen, die Vertragstests gegen ein echtes Paperless-ngx 2.20 und 3.x.

```bash
bash tests/e2e/run.sh       # one Nextcloud version
bash tests/e2e/run-all.sh   # every supported version at the same time, as the CI does
bash tests/e2e/upgrade.sh   # the upgrade from the last release to the checkout
```

Die Suite startet ein sauberes Nextcloud mit der App als Custom App und einem deterministischen Mock der Paperless-API. Sie deckt ab:

- **Die Suche:** den echten OCS-Endpunkt, welcher Benutzer welche Datei findet, den Smart Picker und die Links, die er einfügt, und die Treffer für Browser, iOS und Android.
- **occ und die Einstellungen:** die Einrichtung mit occ, die erklärte Suche, *Suche ausprobieren*, das nur Administratoren aufrufen dürfen, `check` und die Warnung der Übersicht.
- **Fehler:** Paperless schlägt fehl und bricht eine Verbindung ab, und *Probleme der Suche* zeigt es ohne den Begriff oder das Token.
- **Den Browser:** in Chromium die Barrierefreiheit der Einstellungen, ihre Meldung für jede Antwort, auch im Wartungsmodus, und den Dialog der Suche auf einem Laptop und einem Smartphone, vom Begriff bis zur Datei im Viewer.
- **Das Protokoll:** Die Suite schlägt bei jedem Fehler der App im Protokoll von Nextcloud fehl, bei jedem Hinweis, jeder Warnung und jeder Deprecation von PHP in einer Datei der App und bei jeder Warnung, die kein Test hervorruft; [das Protokoll von Nextcloud](https://github.com/Dennis-Otto/paperless-unified-search/blob/main/tests/e2e/README.md#the-log-of-nextcloud) erklärt jeden Fund.
- **Das Upgrade:** [`upgrade.sh`](https://github.com/Dennis-Otto/paperless-unified-search/blob/main/tests/e2e/README.md#the-upgrade-from-the-last-release) installiert das letzte Release aus dem App Store, geprüft, richtet es ein und aktualisiert es auf den Checkout: Die Einstellungen, das Token und die Treffer müssen bleiben.

Um Zeit zu sparen, geht ein Pull Request den Dialog der Suche auf einem Smartphone und das Upgrade nur mit der neuesten unterstützten Nextcloud durch; ein Push auf `main`, der wöchentliche Lauf und ein von Hand gestarteter prüfen jede Version.

Die [Vertragstests](https://github.com/Dennis-Otto/paperless-unified-search/blob/main/tests/e2e/README.md#against-a-real-paperless-ngx) prüfen, dass die Felder, Daten, Ausschnitte, Seiten, Namen, Eigentümer und Fehler eines echten Paperless so bleiben, wie die App sie liest. Außerdem senden sie die Anfragen der App auch an den Mock und schlagen bei jedem Unterschied in der Form seiner Antworten fehl, damit die Docker-Suite keinem Mock glaubt, den Paperless hinter sich gelassen hat:

```bash
PAPERLESS=3 bash tests/e2e/paperless-contract.sh   # or PAPERLESS=2
```

In der CI:

- **Die Pflichtprüfung `nextcloud`** führt die Tests gegen jede unterstützte Version in einem Job aus, `paperless (2)` und `paperless (3)` die Vertragstests. Ein Pull Request, der keine Datei ändert, die sie abdecken, etwa einer der Dokumentation, besteht sie in Sekunden.
- **Die Images von Nextcloud sind [festgeschrieben](https://github.com/Dennis-Otto/paperless-unified-search/blob/main/tests/e2e/README.md#the-images-of-nextcloud)**, und Renovate bringt jedes neue Release als eigenen Pull Request, sodass ein neues Release von Nextcloud nicht alle offenen Pull Requests auf einmal fehlschlagen lässt.
- **Jeden Montag** läuft die Prüfung auch gegen das neueste Release hinter jedem gleitenden Tag von Nextcloud. Bricht das die App, öffnet sie das Issue *A supported Nextcloud release breaks the app* mit den Versionen, die fehlschlagen, und schließt es, sobald sie wieder bestehen.

Setze `KEEP_E2E=1`, um die Container zur Untersuchung laufen zu lassen. Die [Matrix der mobilen Tests](https://github.com/Dennis-Otto/paperless-unified-search/blob/main/tests/e2e/MANUAL_MOBILE_TESTS.md) beschreibt die letzten Prüfungen mit den offiziellen Clients.

## Screenshots

Jedes Bild dieser Seite kommt aus einem Skript, damit es zeigt, was Benutzer sehen, und ein Bot erneuert die Bilder nach jeder Änderung der App.

Die Screenshots in `screenshots/`, die Animationen der Suche und der Einrichtung und der Tab in der Seitenleiste von Dateien in `images/`, hell und dunkel, und die Social Preview `.github/social-preview.png`, die GitHub und Chats zu einem Link auf das Repository zeigen, kommen aus einem Skript, damit sie zeigen, was Benutzer sehen:

```bash
bash scripts/screenshots.sh
```

Es startet die Docker-Suite unter einem eigenen Projekt mit einer Demo: dem Archiv-Konto `paperless`, dessen synthetische Dokumente nur lesend mit `jamie` geteilt sind, und einem Mock von Paperless, der drei davon für „invoice“ findet. Chromium macht dann Folgendes:

- Es sucht, öffnet einen Treffer, grenzt die Suche mit dem Datumsfilter auf Juli 2026 ein, verlinkt ein Dokument aus dem Smart Picker, öffnet den Tab in der Seitenleiste von Dateien und probiert in den Einstellungen eine Suche aus, hell und dunkel, auf einem Laptop und einem Smartphone.
- Es nimmt die Suche und die Einrichtung als Animationen auf, von denen jede mit ihrem Ergebnis in einem Rahmen beginnt. `scripts/screenshot-media.sh` macht neben jeder das Video, das die Website an ihrer Stelle abspielt, und verkleinert jedes PNG, ohne ein Pixel zu ändern.
- Es prüft, was jedes Bild zeigt: Die nach Datum eingegrenzte Suche schlägt etwa fehl, wenn ein Paperless-Treffer außerhalb des Juli erscheint.

Die Uhr des Browsers steht in jedem Lauf auf demselben Morgen, also ergeben zwei Läufe dieselben Pixel. Setze `KEEP_SCREENSHOTS=1`, um dich danach in der Demo umzusehen.

Die Animation von [In drei Minuten ausprobieren](install.de.md#in-drei-minuten-ausprobieren) kommt dagegen aus dem echten Paperless-ngx und Nextcloud der Demo. Während die Demo läuft, meldet sich `--demo` als `jamie` an, sucht nach *invoice*, öffnet die Verlängerung der Hausratversicherung und schreibt nur `screenshots/demo-search-and-open.gif`. [Die Anleitung der Demo](https://github.com/Dennis-Otto/paperless-unified-search/blob/main/demo/README.md#record-the-animation) sagt, wie zwei frische Demos dieselben Pixel ergeben und wie der wöchentliche Lauf die Animation aktuell hält.

```bash
bash demo/seed.sh
bash scripts/screenshots.sh --demo
```

Selbst ausführen musst du es selten:

- **In einem Pull Request,** der eine Datei von `.github/screenshots-paths.txt` ändert, etwa das CSS oder ein Template, nimmt die visuelle Prüfung die Bilder auf und kommentiert die, die anders aussehen. Ihr Artefakt zeigt jedes vorher und nachher, mit einem roten Rahmen um jede Änderung.
- **Nach dem Merge,** nach jedem Release und jede Woche nimmt der Screenshot-Bot sie auf `main` auf und hält einen Pull Request, *docs: update the screenshots*, der sich selbst mergt, sobald jede Prüfung besteht.

<picture>
  <source media="(prefers-color-scheme: dark)" srcset="images/diagrams/renewing-the-pictures.de.dark.svg">
  <img src="images/diagrams/renewing-the-pictures.de.svg" alt="Wie die Bilder neu entstehen: Ein Pull Request, der eine Datei von screenshots-paths.txt ändert, etwa das CSS oder ein Template, startet die visuelle Prüfung. scripts/screenshots.sh nimmt jeden Screenshot und die Social Preview aus der Demo auf, mit derselben Uhr und denselben Daten in jedem Lauf, und der Vergleich des Screenshot-Bots behält jedes Bild, dessen Pixel gleich geblieben sind. Haben sich Pixel geändert, nennt ein Kommentar am Pull Request die Bilder, mit einem Artefakt, das jedes vorher und nachher zeigt und die geänderten Pixel in Rot. Nach dem Merge, nach jedem Release, jede Woche und auf Wunsch nimmt der Screenshot-Bot die Bilder ebenso auf main auf. Haben sich Pixel geändert, hält er einen Pull Request, docs: update the screenshots, der sich selbst mergt, sobald jede Prüfung besteht; ist die Social Preview darunter, bittet er, sie in den Einstellungen des Repositorys hochzuladen.">
</picture>

## Releases

Der Release-Bot mergt den Pull Request des nächsten Releases einmal am Tag, wenn seine Prüfungen bestehen, und sofort, wenn er eine Schwachstelle behebt. Seine Version folgt aus den Titeln der gemergten Pull Requests, seine Notizen aus ihren Dateien in `changelog.d/`. Sein Merge veröffentlicht das signierte Paket mit seinen SBOMs und seiner Build-Provenienz, dann dasselbe Paket im Nextcloud App Store, danach so geprüft, wie Benutzer es prüfen können. [Die Anleitung der Releases](https://github.com/Dennis-Otto/paperless-unified-search/blob/main/docs/releases.md) zeigt jeden Schritt.

Die Entscheidungen des Projekts und was du von der Unterstützung erwarten kannst, beschreiben [GOVERNANCE.md](https://github.com/Dennis-Otto/paperless-unified-search/blob/main/GOVERNANCE.md), [SUPPORT.md](https://github.com/Dennis-Otto/paperless-unified-search/blob/main/SUPPORT.md) und [CODE_OF_CONDUCT.md](https://github.com/Dennis-Otto/paperless-unified-search/blob/main/CODE_OF_CONDUCT.md).
