---
description: "Paperless-Dokumente in Nextcloud suchen: im Browser, auf dem Smartphone, im Smart Picker von Talk, Text, Deck und Mail, mit der Suchsyntax von Paperless und aus Skripten über die API, und die neuesten auf dem Dashboard sehen."
---

# Suchen

Paperless-Dokumente erscheinen in der globalen Suche von Nextcloud für jeden Benutzer, der ihre Dateien öffnen kann: unter **Paperless-Dokumente**, nach den Dateien, jedes mit seinem Titel, seinem Datum und den Wörtern um den Begriff. Ein Klick auf eines öffnet seine Datei in Nextcloud. Wenn Paperless Sync dich nur die Dokumente mit bestimmten Tags sehen lässt, wie [Tags, die ein Benutzer sehen darf](configure.de.md#tags-die-ein-benutzer-sehen-darf) erklärt, findest du nur die, die einen davon tragen, und mit [einer gespeicherten Ansicht](configure.de.md#ein-benutzer-mit-einer-gespeicherten-ansicht) die, die es in deine Dateien gelegt hat, in der Suche, im Smart Picker, in der Seitenleiste von Dateien, auf dem Dashboard und in den Benachrichtigungen.

<figure markdown="span">
  ![Paperless-Treffer in der globalen Suche von Nextcloud](https://github.com/Dennis-Otto/paperless-unified-search/raw/main/screenshots/01-unified-search.png#only-light)
  ![Paperless-Treffer in der globalen Suche von Nextcloud](https://github.com/Dennis-Otto/paperless-unified-search/raw/main/screenshots/01-unified-search-dark.png#only-dark)
  <figcaption>Paperless-Dokumente in der Suche, nach den Dateien</figcaption>
</figure>

## Verwendung

Öffne die globale Suche von Nextcloud, tippe einen Begriff, schalte **Verbundene Dienste durchsuchen** ein und sieh unter **Paperless-Dokumente** nach. In Nextcloud 35 ist der Schalter die Schaltfläche **Mehr von verbundenen Diensten** unter den Treffern, auch wenn es keine gibt. Nextcloud schaltet den Schalter auf jeder Seite, die lädt, wieder aus, damit kein Begriff ohne deine Wahl an einen anderen Server geht. Um ihn zu überspringen, wähle in deinen persönlichen Einstellungen **Meine Paperless-Dokumente immer durchsuchen**, wie [unten](#deine-paperless-dokumente-immer-durchsuchen); ein Administrator kann Paperless stattdessen mit **Paperless immer in die globale Suche einbeziehen** in die Suche jedes Benutzers einbeziehen.

Ein Dokument ohne synchronisierte Datei des Archiv-Kontos bleibt absichtlich weg, etwa eines, das noch im Posteingang von Paperless liegt und das die Synchronisierung auslässt.

### Deine Paperless-Dokumente immer durchsuchen

Wähle unter **Persönliche Einstellungen → Paperless** **Meine Paperless-Dokumente immer durchsuchen**, und jede deiner Suchen fragt Paperless ohne den Schalter, ab der nächsten Seite, die du öffnest. Deine Suchbegriffe gehen dann mit jeder Suche an den Paperless-Server deiner Nextcloud, auch wenn du eine Datei oder einen Kontakt suchst; die Suchen aller anderen bleiben, wie sie sind. Entferne den Haken, und der Schalter entscheidet wieder. In Nextcloud 35 führt das Zahnrad neben **Mehr von verbundenen Diensten** in der Suche direkt zu diesem Haken.

Der Abschnitt erscheint, sobald Paperless mit einem Archiv-Konto verbunden ist. Administratoren können in den Administrationseinstellungen **Benutzern erlauben, Paperless in alle ihre Suchen einzubeziehen** ausschalten: Das Kästchen verschwindet dann, und die Suche übergeht, was Benutzer gewählt haben, bis es wieder an ist. Solange **Paperless immer in die globale Suche einbeziehen** an ist, bezieht jede Suche Paperless ohnehin ein, und der Abschnitt zeigt das Kästchen angehakt und ausgegraut.

<picture>
  <source media="(prefers-color-scheme: dark)" srcset="images/diagrams/when-a-search-asks-paperless.de.dark.svg">
  <img src="images/diagrams/when-a-search-asks-paperless.de.svg" alt="Wann eine Suche Paperless fragt: Während eine Seite von Nextcloud lädt, fragt ihre Suche die App, ob Paperless für den angemeldeten Benutzer ein verbundener Dienst ist. Solange ein Administrator Paperless in jede Suche aller Benutzer einbezieht, ist es keiner, und jede Suche fragt Paperless. Sonst fragt, solange die Administratoren Benutzer wählen lassen, jede Suche eines Benutzers Paperless, der in seinen persönlichen Einstellungen Meine Paperless-Dokumente immer durchsuchen gewählt hat. Alle anderen finden Paperless-Dokumente nur mit dem Schalter Verbundene Dienste durchsuchen, den Nextcloud auf jeder Seite, die lädt, wieder ausschaltet.">
</picture>

### Treffer nach Datum eingrenzen

Wähle im Datumsfilter der Suche von Nextcloud einen Zeitraum, etwa **Die letzten 30 Tage**, **Dieses Jahr** oder einen eigenen Bereich, und die Paperless-Treffer zeigen nur Dokumente, deren Datum in Paperless darin liegt, das Datum, das Paperless für das Dokument zeigt, nicht den Tag, an dem es hinzugefügt oder synchronisiert wurde. Der Zeitraum zählt in ganzen Tagen in deiner Zeitzone: *Die letzten 30 Tage*, am 30. September in Berlin gewählt, findet die Dokumente vom 1. bis zum 30. September. Paperless filtert die Dokumente selbst, also findet auch ein enger Zeitraum die passenden Dokumente weiter unten in der Rangfolge, und die Treffer bleiben in der gefilterten Liste von Nextcloud statt unter *Teilübereinstimmungen*.

<figure markdown="span">
  ![Der Abschnitt Paperless der persönlichen Einstellungen von Jamie: oben die Tags, deren Dokumente Jamie finden darf, darunter Meine Paperless-Dokumente immer durchsuchen, ausgewählt und gespeichert, Benachrichtige mich über neue Dokumente mit zwei gespeicherten Suchen und Meine Paperless-Suchen auf dem Dashboard mit den Listen Unpaid bills für tag:unpaid und Tax 2026](https://github.com/Dennis-Otto/paperless-unified-search/raw/main/screenshots/13-personal-settings.png#only-light)
  ![Der Abschnitt Paperless der persönlichen Einstellungen von Jamie: oben die Tags, deren Dokumente Jamie finden darf, darunter Meine Paperless-Dokumente immer durchsuchen, ausgewählt und gespeichert, Benachrichtige mich über neue Dokumente mit zwei gespeicherten Suchen und Meine Paperless-Suchen auf dem Dashboard mit den Listen Unpaid bills für tag:unpaid und Tax 2026](https://github.com/Dennis-Otto/paperless-unified-search/raw/main/screenshots/13-personal-settings-dark.png#only-dark)
  <figcaption>Der Abschnitt Paperless der persönlichen Einstellungen</figcaption>
</figure>

<figure markdown="span">
  ![Die Suche nach invoice mit eingeschaltetem Schalter Verbundene Dienste durchsuchen und dem Datumsfilter auf dem eigenen Bereich vom 7/1/2026 bis zum 7/31/2026: Paperless-Dokumente listet die Verlängerung der Hausratversicherung vom Jul 21, 2026 und die Internetrechnung vom Jul 3, 2026, aber nicht die Stromrechnung vom August, und Dateien findet keine der Dateien, die später hinzugefügt wurden](https://github.com/Dennis-Otto/paperless-unified-search/raw/main/screenshots/12-date-filter.png#only-light)
  ![Die Suche nach invoice mit eingeschaltetem Schalter Verbundene Dienste durchsuchen und dem Datumsfilter auf dem eigenen Bereich vom 7/1/2026 bis zum 7/31/2026: Paperless-Dokumente listet die Verlängerung der Hausratversicherung vom Jul 21, 2026 und die Internetrechnung vom Jul 3, 2026, aber nicht die Stromrechnung vom August, und Dateien findet keine der Dateien, die später hinzugefügt wurden](https://github.com/Dennis-Otto/paperless-unified-search/raw/main/screenshots/12-date-filter-dark.png#only-dark)
  <figcaption>Die Suche, mit einem eigenen Bereich auf Juli 2026 eingegrenzt. <em>Dateien</em> filtert nach dem Tag, an dem sich eine Datei zuletzt geändert hat, und findet darum keine der Dateien dieser Demo, die später hinzugefügt wurden.</figcaption>
</figure>

### Was ein Treffer zeigt

Jeder Treffer zeigt die Vorschau seiner Datei, wie es die Treffer von *Dateien* tun, sonst das Symbol des Dateityps. Unter seinem Titel nennt eine Zeile das Datum des Dokuments in deiner Sprache, etwa *Aug 12, 2026* auf Englisch und *12.08.2026* auf Deutsch, seinen Korrespondenten, seinen Typ und bis zu zwei seiner Tags, etwa *Bill · unpaid · tax 2026*, und dann die Wörter um den Begriff, die Paperless gefunden hat. Zwei Rechnungen desselben Korrespondenten verraten so auf einen Blick, welche *paid* ist.

Nextcloud zeigt von dieser Zeile nur den Anfang. Enthalten weder der Titel noch diese Namen die Wörter, nach denen du gesucht hast, etwa bei einem Scan mit dem Titel *Scan_20250314*, stehen die Wörter um den Begriff deshalb gleich nach dem Datum und dem Korrespondenten: *14.03.2025 · Dr. Sommer — … folgende Rechnung Ihres Zahnarztes … — Rechnung · offen*. Sie beginnen kurz vor der Stelle im Dokument, die die meisten deiner Wörter zeigt.

Hat nur eine Notiz des Dokuments gepasst, wie bei `notes:transfer`, zeigt die Zeile *Notiz:* und die Wörter der Notiz, die Paperless-ngx 3.6.2 und neuer nur schicken, wenn das Konto des Tokens Notizen ansehen darf.

<picture>
  <source media="(prefers-color-scheme: dark)" srcset="images/diagrams/what-a-result-shows.de.dark.svg">
  <img src="images/diagrams/what-a-result-shows.de.svg" alt="Was ein Treffer zeigt: Die Suche von Paperless-ngx schickt den Titel von Dokument 412, sein Datum 2026-08-12, die IDs seines Korrespondenten und seines Typs, 3 und 1, seiner Tags, 1, 2 und 3, und die Wörter um den Begriff. Paperless nennt Korrespondent 3 Northstar Energy, Typ 1 Bill und die Tags 2 und 3 unpaid und tax 2026; Tag 1 ist der Posteingang, den kein Treffer zeigt. Das kostet eine Anfrage je Art für alle Dokumente der Seite, die die App zehn Minuten lang behält, und ein Treffer zeigt bis zu zwei Tags, dann, wie viele es noch sind, etwa +2. Die Datei des Dokuments in Nextcloud liefert die Vorschau, wenn Nextcloud Vorschauen ihres Typs zeichnet, sonst das Symbol des Typs, wie die Suche nach Dateien sie zeigt. Der Treffer zeigt dieses Bild, den Titel Electricity invoice - August 2026 und darunter 12.08.2026 · Northstar Energy · Bill · unpaid · tax 2026 — Invoice E-2026-0812. Total due 84.30 EUR by September 2, mit dem Datum in der Sprache des Benutzers, etwa Aug 12, 2026 auf Englisch.">
</picture>

- **Vorschau.** Nextcloud zeichnet Vorschauen von Bildern und Office-Dokumenten, von PDF-Dateien aber erst, wenn ein Administrator sie einschaltet, wie seine [Dokumentation der Vorschauen](https://docs.nextcloud.com/server/latest/admin_manual/configuration_files/previews_configuration.html) beschreibt. Bis dahin zeigt ein Treffer das Symbol von PDF-Dateien, wie es die Treffer von *Dateien* tun.
- **Korrespondent, Typ und Tags.** Paperless schickt sie als Zahlen. Die App fragt mit einer Anfrage je Art nach ihren Namen und behält sie zehn Minuten lang, also erscheint ein in Paperless geänderter Name innerhalb von zehn Minuten. Darf das Konto des API-Tokens sie nicht ansehen, oder nicht die, die einem anderen Benutzer gehören, erscheinen die Treffer ohne sie, die Suche funktioniert wie zuvor, und die Einstellungen warnen. Sobald das Konto sie ansehen darf, speichere die Einstellungen erneut, und die Namen erscheinen sofort.
- **Bis zu zwei Tags.** Ein Treffer zeigt die ersten zwei Tags seines Dokuments in der Reihenfolge, in der Paperless sie schickt, und dann, wie viele es noch hat, etwa *unpaid · tax 2026 · +2* für ein Dokument mit vier. Den Tag des Posteingangs zeigt er nie: Paperless gibt ihn jedem neuen Dokument, bis jemand es angesehen hat, und er sagt nichts über das Dokument.
- **Text.** Die Wörter um den Begriff kommen so, wie Paperless sie auszeichnet, und der Treffer zeigt sie als einfachen Text. Text eines Dokuments in spitzen Klammern, etwa `<GmbH>`, erscheint mit einem Leerzeichen nach `<`, als `< GmbH>`, damit kein Teil eines Treffers je als HTML wirken kann.

### In Talk, Text, Deck und Mail

Der Smart Picker von Nextcloud findet Paperless-Dokumente ebenfalls, wo immer du schreibst: Tippe `/` in Text oder Collectives, oder öffne den Smart Picker in einer Unterhaltung von Talk, einer Karte von Deck oder einer Nachricht von Mail. Wähle **Paperless-Dokumente**, suche und wähle einen Treffer: Der Picker fügt den Link auf seine Datei ein. Alle, die diese Datei öffnen können, sehen ihre Vorschau; alle anderen sehen nur den Link.

Nextcloud 35.0.3 und 35.0.4 zeigen die Vorschau eines PDFs in Text ohne ihre Höhe, als leere Zeile mit dem Menü **⋮**. Das ist ein Fehler der Vorschau von Nextcloud selbst: **In einem neuen Tab öffnen** in diesem Menü öffnet die Datei, und **Nur Text** zeigt den Link anstelle der Zeile.

Der Picker sucht über denselben Anbieter wie die Suche von Nextcloud, also listet er dieselben Dokumente. Er fragt Paperless, sobald du **Paperless-Dokumente** gewählt und einen Begriff getippt hast, ohne den Schalter **Verbundene Dienste durchsuchen**: Die Wahl ist dieselbe Zustimmung.

<figure markdown="span">
  ![Der Smart Picker in einer Notiz von Text: Unter Paperless-Dokumente listet die Suche nach invoice die Stromrechnung, die Verlängerung der Hausratversicherung und die Internetrechnung](https://github.com/Dennis-Otto/paperless-unified-search/raw/main/screenshots/07-smart-picker.png#only-light)
  ![Der Smart Picker in einer Notiz von Text: Unter Paperless-Dokumente listet die Suche nach invoice die Stromrechnung, die Verlängerung der Hausratversicherung und die Internetrechnung](https://github.com/Dennis-Otto/paperless-unified-search/raw/main/screenshots/07-smart-picker-dark.png#only-dark)
  <figcaption>Der Smart Picker in einer Notiz von Text</figcaption>
</figure>

<figure markdown="span">
  ![Die Notiz von Text, nachdem die Stromrechnung gewählt wurde: Der eingefügte Link zeigt das PDF der Rechnung](https://github.com/Dennis-Otto/paperless-unified-search/raw/main/screenshots/08-smart-picker-link.png#only-light)
  ![Die Notiz von Text, nachdem die Stromrechnung gewählt wurde: Der eingefügte Link zeigt das PDF der Rechnung](https://github.com/Dennis-Otto/paperless-unified-search/raw/main/screenshots/08-smart-picker-link-dark.png#only-dark)
  <figcaption>Der eingefügte Link zeigt die Datei</figcaption>
</figure>

### Links zu Dokumenten in Paperless

Wer ein Konto in Paperless hat, gibt die Adresse eines Dokuments aus dem Browser weiter, etwa `https://paperless.example.com/documents/412/details`, die sonst niemand öffnen kann, oder ein QR-Code auf einem Papier führt mit seiner Archiv-Seriennummer dorthin, als `https://paperless.example.com/asn/1287`. Sobald dein Administrator [die Adresse von Paperless einträgt](configure.de.md#links-zu-dokumenten-in-paperless), zeigt die Vorschau so eines Links die Datei in Nextcloud. Talk zeigt sie von selbst, unter der Nachricht. In Text, und so auch in Notes, Collectives und den Beschreibungen von Deck, klickst du auf den Link, um seine Vorschau zu sehen, oder wählst dort im Menü **⋮** für einen Link in einer eigenen Zeile **Link-Vorschau anzeigen**, und die Vorschau bleibt im Text:

<figure markdown="span">
  ![Ein Link zu einem Dokument in Paperless in einer Notiz von Text und darunter seine Vorschau: die Stromrechnung mit ihrem Datum, ihrem Korrespondenten und ihrem Typ und der Adresse ihrer Datei in Nextcloud](images/link-preview.png#only-light)
  ![Ein Link zu einem Dokument in Paperless in einer Notiz von Text und darunter seine Vorschau: die Stromrechnung mit ihrem Datum, ihrem Korrespondenten und ihrem Typ und der Adresse ihrer Datei in Nextcloud](images/link-preview-dark.png#only-dark)
  <figcaption>Der Link führt nach Paperless, seine Vorschau zur Datei in Nextcloud</figcaption>
</figure>

- **Für alle, die die Datei öffnen können,** nach den Regeln der Suche: Die Vorschau hat den Titel, das Datum, den Korrespondenten und den Typ des Dokuments und öffnet seine Datei in Nextcloud. Ein Konto in Paperless braucht es dafür nicht.
- **Für alle anderen ist der Link wie bisher,** auch auf einer öffentlichen Seite. Nichts sagt, dass Paperless ein Dokument mit dieser Nummer hat oder dass jemand anderes eine Vorschau sieht.
- **Nachdem eine Datei geteilt oder ihre Freigabe zurückgenommen wurde,** antwortet Nextcloud entsprechend, sobald es das nächste Mal gefragt wird. Ein Browser, der den Link gerade gezeigt hat, zeigt ihn vielleicht noch bis zu einer Stunde wie zuvor, da er die Vorschau jedes Links behält.

### In der Seitenleiste von Dateien

Öffne in Dateien die Details der Datei eines Dokuments, mit **Details** in ihrem Menü, und wähle den Tab **Paperless**: Er zeigt, was Paperless über das Dokument weiß, seinen Titel, sein Datum, seinen Korrespondenten und seinen Typ, wie ein Treffer der Suche. **Ähnliche Dokumente finden** führt zu [den Dokumenten, die ihm am ähnlichsten sind](#ähnliche-dokumente-finden).

<figure markdown="span">
  ![Der Tab Paperless in der Seitenleiste von Dateien](images/files-sidebar.png#only-light)
  ![Der Tab Paperless in der Seitenleiste von Dateien](images/files-sidebar-dark.png#only-dark)
  <figcaption>Die Stromrechnung in Dateien, und was Paperless über sie weiß</figcaption>
</figure>

- **Mehr, wenn dein Administrator es zulässt:** Der Tab kann auch jeden Tag des Dokuments in seiner Farbe, seine Archiv-Seriennummer und seine Zusatzfelder zeigen, etwa einen Betrag, ein Fälligkeitsdatum oder Verweise auf andere Dokumente, von denen du die siehst, deren Dateien du öffnen kannst, seine Notizen mit ihren Verfassern und Daten und einen Link, der das Dokument in Paperless öffnet, für alle, die dort ein Konto haben. [Der Tab in der Seitenleiste von Dateien](configure.de.md#der-tab-in-der-seitenleiste-von-dateien) sagt, wie.
- **Für die Dateien des Archivs:** Der Tab kommt mit jeder Datei, deren Name eine Nummer wie `[P412]` hat, aber nur eine Datei, die für die Suche zählt, zeigt ihr Dokument. Bei jeder anderen, etwa einer, der jemand nur so einen Namen gegeben hat, sagt der Tab, dass sie für kein Dokument steht, das du sehen kannst, ob Paperless eines mit dieser Nummer hat oder nicht.
- **Paperless wird erst gefragt, wenn du den Tab öffnest.** Solange es nicht erreichbar ist, sagt der Tab das und bietet einen neuen Versuch an.

### Auf dem Dashboard

Füge **Neu in Paperless** mit **Anpassen** am Ende des Dashboards zu deinem Dashboard hinzu. Das Widget listet die neuesten Dokumente, die Paperless hinzugefügt hat und die du öffnen kannst, die neuesten zuerst, ohne Suche. Jedes zeigt die Vorschau seiner Datei und unter seinem Titel den Tag, an dem Paperless es hinzugefügt hat, in deiner Sprache, seinen Korrespondenten, seinen Typ und bis zu zwei seiner Tags, etwa *03.09.2026 · Example Motors · Receipt · warranty*. Ein Klick auf eines öffnet seine Datei in Dateien.

<figure markdown="span">
  ![Das Dashboard von Jamie mit dem Widget Neu in Paperless: die Inspektion des Autos, die Stromrechnung, die Verlängerung der Hausratversicherung, die Internetrechnung und der Grundsteuerbescheid, die neuesten zuerst, jedes mit dem Symbol seiner PDF-Datei und einer Zeile mit dem Tag, an dem Paperless es hinzugefügt hat, seinem Korrespondenten, seinem Typ und seinen Tags, etwa Sep 3, 2026 · Example Motors · Receipt · warranty; daneben Unpaid bills](https://github.com/Dennis-Otto/paperless-unified-search/raw/main/screenshots/11-dashboard.png#only-light)
  ![Das Dashboard von Jamie mit dem Widget Neu in Paperless: die Inspektion des Autos, die Stromrechnung, die Verlängerung der Hausratversicherung, die Internetrechnung und der Grundsteuerbescheid, die neuesten zuerst, jedes mit dem Symbol seiner PDF-Datei und einer Zeile mit dem Tag, an dem Paperless es hinzugefügt hat, seinem Korrespondenten, seinem Typ und seinen Tags, etwa Sep 3, 2026 · Example Motors · Receipt · warranty; daneben Unpaid bills](https://github.com/Dennis-Otto/paperless-unified-search/raw/main/screenshots/11-dashboard-dark.png#only-dark)
  <figcaption>Neu in Paperless auf dem Dashboard von Nextcloud</figcaption>
</figure>

<picture>
  <source media="(prefers-color-scheme: dark)" srcset="images/diagrams/the-newest-documents-on-the-dashboard.de.dark.svg">
  <img src="images/diagrams/the-newest-documents-on-the-dashboard.de.svg" alt="Die neuesten Dokumente auf dem Dashboard: Das Dashboard von jamie fragt das Widget Neu in Paperless nach seinen Einträgen. Die App nimmt eine Seite mit den 25 Dokumenten, die Paperless-ngx zuletzt hinzugefügt hat, aus dem verteilten Cache von Nextcloud, oder fragt sonst Paperless danach, die neuesten zuerst, und behält sie eine Minute lang für jeden Benutzer, denn jede Anfrage trägt das Token der Einstellungen. Davon sieht jamie die Dokumente, deren Datei jamie öffnen kann, gefunden an ihren Kennungen mit einer Suche im Datei-Cache. Solange weniger als sieben gefunden sind und Paperless ältere Dokumente hat, nimmt die App ebenso die nächste Seite, bis zu vier Seiten, also die 100 neuesten Dokumente, und dann, wo Paperless Sync jedem Eigentümer ein Archiv gibt, die 25 neuesten Dokumente von jamies eigenem Benutzer in Paperless. jamie sieht höchstens sieben, mit den Namen ihrer Korrespondenten, Typen und Tags. Jeder Eintrag zeigt die Vorschau seiner Datei, seinen Titel und den Tag, an dem Paperless ihn hinzugefügt hat, seinen Korrespondenten, seinen Typ und bis zu zwei seiner Tags, etwa 03.09.2026 · Example Motors · Receipt · warranty, und öffnet die Datei in Dateien.">
</picture>

- **Wie viele.** Sobald die Liste voll ist, zeigt das Dashboard von Nextcloud sechs Dokumente und darunter **Mit dir geteilte Dateien**, das alle Dateien öffnet, die andere mit dir teilen. Mit weniger Dokumenten zeigt es alle und keinen Link, und das Archiv-Konto, dem die Dateien gehören, bekommt gar keinen solchen Link. Andere Clients der API des Dashboards, etwa die Widgets der Android-App auf dem Startbildschirm eines Smartphones, bekommen bis zu sieben Dokumente und den Link.
- **Wer was sieht.** Dieselbe Regel wie in der Suche: Ein Dokument erscheint für alle, die seine Datei des Archiv-Kontos öffnen können. Das Widget betrachtet die 25 Dokumente, die Paperless zuletzt hinzugefügt hat, und solange weniger davon, als es zeigt, eine Datei haben, die du öffnen kannst, die nächsten 25, bis zu den 100 neuesten. Wo Paperless Sync jedem Eigentümer ein Archiv gibt, betrachtet es dann auch die 25 neuesten Dokumente, die dein eigener Benutzer in Paperless besitzt, damit ein Import vieler Dokumente durch jemand anderen dein Widget nicht leert. Kannst du keines davon öffnen, sagt es das: Dann sind deine neuesten Dokumente älter als die 100 neuesten aller, und die Suche findet sie.
- **Wie neu.** Die neuesten Dokumente sind für jeden Benutzer dieselben, denn jede Anfrage an Paperless trägt das Token der Einstellungen, also fragt die App Paperless höchstens einmal in der Minute danach, für alle Benutzer gemeinsam, und behält sie solange im verteilten Cache von Nextcloud. Das braucht einen Memory-Cache, wie Nextcloud ihn empfiehlt: Ohne einen fragt jedes Dashboard, das das Widget zeigt, Paperless und wartet während eines Ausfalls darauf. Ein Dokument, das Paperless hinzufügt, erscheint innerhalb einer Minute, eine Datei, die mit dir geteilt wird, sofort, wenn du das Dashboard öffnest; eines, das offen bleibt, fragt alle fünf Minuten erneut.
- **Wenn Paperless nicht antwortet**, innerhalb von fünf Sekunden, sagt das Widget *Paperless ist gerade nicht erreichbar.*, und die App fragt eine Minute später erneut. Ein solcher Fehler kommt in das Protokoll von Nextcloud, nicht in den Verlauf der Probleme der Suche.
- **Wenn die Dateien nicht antworten,** etwa auf einem externen Speicher, der weg ist, sagt das Widget *Nextcloud konnte die Dateien der neuesten Paperless-Dokumente nicht lesen.*, und das Protokoll nennt die Art des Fehlers.
- **Nur wo die Suche funktioniert.** Das Dashboard bietet das Widget an, sobald die Einstellungen ein Paperless und ein Archiv-Konto nennen, das existiert.

### Deine eigene Suche auf dem Dashboard

Behalte eine Liste im Blick, etwa deine unbezahlten Rechnungen: Gib unter **Persönliche Einstellungen → Paperless** eine Suche in der [Syntax von Paperless](#suchen-wie-in-paperless) ein, etwa `tag:unpaid`, und einen Titel für die Liste, etwa *Unbezahlte Rechnungen*, und speichere beides. Füge die Liste dann mit **Anpassen** zu deinem Dashboard hinzu, wo sie **Meine Paperless-Suche** heißt, bis du ihr einen Namen gibst.

**Liste hinzufügen** gibt dir eine weitere, etwa *Neu im Posteingang* neben *Unbezahlte Rechnungen*, bis zu fünf. Auch jede davon kommt mit **Anpassen** auf das Dashboard, sobald du sie gespeichert hast; **Diese Liste entfernen** nimmt sie mit dem nächsten Speichern weg. Nach dem Speichern nennen die Einstellungen unter jeder Liste die ersten Dokumente, die sie findet.

- **Was sie auflistet.** Die Dokumente, die die Suche findet und die du öffnen kannst, nach derselben Regel wie in der Suche, die mit dem neuesten Datum zuerst. Ein Tag, der in Paperless wegfällt, nimmt das Dokument von der Liste, die alle fünf Minuten neu nachsieht, solange das Dashboard offen bleibt.
- **Was an Paperless geht.** Dein Dashboard schickt jede Suche an den Paperless-Server deiner Nextcloud, wann immer es ihre Liste anzeigt, ohne den Schalter **Verbundene Dienste durchsuchen**, und mit einem Memory-Cache höchstens einmal in der Minute für alle Benutzer mit derselben Suche.
- **Ist sie leer,** sagt sie, warum: Die Suche findet kein Dokument, das du öffnen kannst, Paperless ist nicht erreichbar oder kann die Suche nicht lesen, oder die Dateien in Nextcloud antworten nicht.
- **Nur wo Administratoren es erlauben,** mit **Benutzern erlauben, Paperless in alle ihre Suchen einzubeziehen**, was standardmäßig an ist.

### Benachrichtigungen über neue Dokumente

Unter **Persönliche Einstellungen → Paperless** bittet **Benachrichtige mich über neue Dokumente** Nextcloud, dir zu sagen, wenn Paperless ein Dokument hinzufügt: **Jedes neue Dokument, das ich öffnen kann**, oder nur die, die deine gespeicherten Suchen finden, bis zu 10, eine pro Zeile, in der [Syntax von Paperless](#suchen-wie-in-paperless), etwa `correspondent:"tax office"` oder `tag:unpaid`. Paperless selbst benachrichtigt nur über Workflows, die sein Administrator einrichtet und die nichts von den Benutzern und Berechtigungen von Nextcloud wissen, und die Dateibenachrichtigungen von Nextcloud lösen für neue Dateien in einem mit dir geteilten Ordner nicht aus.

<figure markdown="span">
  ![Die Benachrichtigungen von Jamie: 2 neue Dokumente in Paperless, mit ihren Titeln, Water bill - October 2026 und Tax assessment 2025](https://github.com/Dennis-Otto/paperless-unified-search/raw/main/screenshots/18-notification.png#only-light)
  ![Die Benachrichtigungen von Jamie: 2 neue Dokumente in Paperless, mit ihren Titeln, Water bill - October 2026 und Tax assessment 2025](https://github.com/Dennis-Otto/paperless-unified-search/raw/main/screenshots/18-notification-dark.png#only-dark)
  <figcaption>Eine Benachrichtigung über neue Dokumente</figcaption>
</figure>

<picture>
  <source media="(prefers-color-scheme: dark)" srcset="images/diagrams/notifications-about-new-documents.de.dark.svg">
  <img src="images/diagrams/notifications-about-new-documents.de.svg" alt="Benachrichtigungen über neue Dokumente: Alle fünf Minuten fragt ein Hintergrundjob Paperless-ngx einmal nach den Dokumenten, die es seit dem letzten Lauf hinzugefügt hat, und sie warten auf ihre Dateien. Solange keine Datei angekommen ist, bekommt Paperless keine weitere Anfrage. Sobald eine Datei im Archiv-Konto liegt, fragt der Job Paperless einmal je unterschiedlicher gespeicherter Suche, welche dieser Dokumente sie findet. Jeder Benutzer, der ein Dokument gewählt hat und seine Datei öffnen kann, bekommt eine Benachrichtigung, mit einem Link zu jeder Datei, die sie nennt.">
</picture>

- **Eine Suche, die Paperless nicht lesen kann, wird nicht gespeichert.** **Speichern** schickt jede neue Suche einmal an Paperless, mit einer Seite von einem Dokument, und lehnt eine ab, die Paperless in seiner erweiterten Syntax nicht lesen kann, etwa den unvollständigen Datumsbereich in `created:[2026 to`, mit der Nummer ihrer Zeile, die es für dich zum Korrigieren markiert: Sonst würde die Suche auf Dokumente warten, die sie nie findet, oder im einfachen Modus von Paperless 3, der nur ihre Wörter liest, andere finden, als du meintest. Wenn Paperless nicht antwortet oder eine Suche mit einem Fehler beantwortet, werden deine Suchen trotzdem gespeichert, und die Seite sagt, dass sie nicht geprüft werden konnten. Eine Suche nach den Dokumenten, die einem ähneln, etwa `like:412`, wird gespeichert, ohne zu fragen, ob Paperless dieses Dokument hat, das du vielleicht nicht öffnen darfst; solange du es nicht kannst, bringt sie dir keine Benachrichtigung.
- **Wer was erfährt.** Dieselbe Regel wie in der Suche: Du erfährst von einem Dokument nur, wenn du seine Datei des Archiv-Kontos öffnen kannst. Wer dieselbe Suche gespeichert hat und die Datei nicht öffnen kann, erfährt nichts, ebenso wenig der Inhaber eines deaktivierten Kontos.
- **Eine Benachrichtigung auf einmal.** Ein Lauf des Jobs schickt dir eine Benachrichtigung, egal wie viele Dokumente er hat: bei einem Dokument seinen Titel und die erste deiner gespeicherten Suchen, die es gefunden hat, etwa *Gefunden von deiner gespeicherten Suche: tag:unpaid*, damit du erkennst, warum sie kam, und welche Suche du korrigieren solltest, wenn eine zu viel findet; bei mehreren ihre Anzahl und die Titel der neuesten drei. Ein Dokument, das nur **Jedes neue Dokument, das ich öffnen kann** gebracht hat, nennt keine Suche. Jeder Titel öffnet die Datei, im Web und in den Apps für Telefone.
- **Wann.** Ein Hintergrundjob läuft alle fünf Minuten, wie der Cron von Nextcloud ihn startet. Ein Dokument zählt, sobald seine Datei im Archiv-Konto angekommen ist, die Benachrichtigung kommt also mit deiner Synchronisierung, was Stunden dauern kann. Ein Dokument, dessen Datei nicht innerhalb von zwei Tagen ankommt, zählt nie, etwa eines, das die Regeln von Paperless Sync auslassen. Wenn Paperless Sync jemanden, der Benachrichtigungen gewählt hat, nur die Dokumente mit bestimmten Tags sehen lässt, wartet ein Dokument mit einem dieser Tags auch auf dessen Kopie, höchstens eine Stunde lang. Mit einer gespeicherten Ansicht sagt erst die Kopie, ob er ein Dokument sehen darf, also wartet es etwa zehn Minuten auf eine.
- **Was als neu zählt.** Die Dokumente, die Paperless ab dem Moment aufnimmt, in dem zum ersten Mal jemand darum bittet: Ein erster Lauf lernt nur, wie weit die IDs reichen, also erfährt niemand vom Archiv vieler Jahre. Jede gespeicherte Suche sieht sich ein Dokument einmal an, wenn seine Datei ankommt, ein Tag, den es später bekommt, bringt also keine Benachrichtigung. Von mehr als 100 Dokumenten zwischen zwei Läufen, etwa bei einem großen Import, zählen nur die neuesten.
- **Wenn Paperless nicht antwortet,** wartet der Job zehn Minuten, dann 20, 40 und höchstens eine Stunde, bevor er wieder fragt, und die Dokumente warten währenddessen weiter, innerhalb ihrer zwei Tage. Ein solcher Fehler landet im Protokoll von Nextcloud, nicht im Verlauf der Probleme der Suche.
- **Wenn eine gespeicherte Suche fehlschlägt,** weil Paperless sie ablehnt oder zu lange für sie braucht, etwa für einen Platzhalter, findet sie in diesem Lauf nichts. Alle anderen bekommen trotzdem ihre Benachrichtigungen, und das Protokoll nennt die Benutzer, deren Suche es ist, ohne ihre Wörter, damit ein Administrator es ihnen sagen kann.
- **Wenn Paperless mitten in einem Lauf aufhört zu antworten,** fragt der Lauf nach drei gespeicherten Suchen in Folge ohne Antwort, oder eine Minute nach der ersten, nicht weiter und wartet wie oben. So bekommt ein Paperless, das hängt, wenige Anfragen statt einer für jede gespeicherte Suche jedes Benutzers.
- **Nur wenn Administratoren es erlauben.** Die persönlichen Einstellungen bieten es an, solange **Benutzern Benachrichtigungen über neue Dokumente erlauben** an ist. Benachrichtigungen brauchen die App Notifications von Nextcloud, die dazugehört.

## Warum der Schalter nach dem Neuladen aus ist

**Verbundene Dienste durchsuchen** entscheidet, ob eine Suche Nextcloud verlässt. Nextcloud zählt jede Suche, die den Begriff an einen anderen Server schickt, als eine eines verbundenen Dienstes, auch Paperless, und fragt sie nur, solange der Schalter an ist. Es schaltet den Schalter aus, sobald die Seite neu lädt, damit kein Begriff ohne eine Wahl des Benutzers an einen anderen Server geht.

Es gibt zwei Wege darum herum, und beide schicken die Begriffe mit jeder Suche an Paperless:

- **Für dich selbst:** Wähle unter **Persönliche Einstellungen → Paperless** **Meine Paperless-Dokumente immer durchsuchen**, wie *Deine Paperless-Dokumente immer durchsuchen* oben zeigt. Nur deine eigenen Suchen ändern sich, ab der nächsten Seite, die du öffnest.
- **Für jeden Benutzer:** Ein Administrator, der seinem Paperless-Server vertraut, als dem, der die Dokumente ohnehin hält, kann in den Einstellungen **Paperless immer in die globale Suche einbeziehen** wählen. Paperless gehört dann zu jeder Suche jedes Benutzers, ohne den Schalter, der es nicht mehr steuert, und die persönlichen Einstellungen zeigen das Kästchen angehakt und ausgegraut. Jeder Benutzer lädt Nextcloud nach der Änderung einmal neu.

## Auf dem Smartphone

- **Im Browser** eines Smartphones funktioniert die Suche wie auf einem Computer, und ein Treffer öffnet sich im Viewer von Nextcloud.
- **Die Nextcloud-Apps für iOS und Android** zeigen Paperless-Dokumente ebenfalls in ihrer Suche. Ein Treffer öffnet die Datei im Viewer der App, ohne sie zu verlassen: Die iOS-App bekommt einen Link `nextcloud://open-file`, die Android-App die ID und den Pfad der Datei.

<figure markdown="span" class="phones">
  ![Paperless-Treffer in der globalen Suche von Nextcloud auf einem Smartphone](https://github.com/Dennis-Otto/paperless-unified-search/raw/main/screenshots/04-mobile-search.png){ width="180" }
  ![Die Stromrechnung, geöffnet im Viewer von Nextcloud auf einem Smartphone](https://github.com/Dennis-Otto/paperless-unified-search/raw/main/screenshots/05-mobile-viewer.png){ width="180" }
  <figcaption>Auf einem Smartphone, im Browser</figcaption>
</figure>

## Suchen wie in Paperless

Nextcloud gibt die Wörter einer Suche so an Paperless-ngx weiter, wie sie getippt werden, also funktioniert seine [Suchsyntax](https://docs.paperless-ngx.com/searching/#document-searches) auch in Nextcloud. Ohne sie findet Paperless die Dokumente, die jedes Wort enthalten, im Text, im Titel, im Korrespondenten, im Typ oder in den Tags:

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

### Wörter in längeren Wörtern

`Rechnung Zahnarzt` findet auch die *Zahnarztrechnung*: Hinter den Dokumenten, die deine Wörter enthalten, kommen die, die jedes davon in einem längeren Wort haben, im Titel oder im Text, wie im Suchfeld von Paperless selbst. So findet die Suche auch etwas, während du noch tippst, etwa `zahnar`.

- **Deine Wörter kommen zuerst.** Die anderen füllen nur, was auf einer Seite der Treffer übrig ist, und folgen auf den nächsten Seiten.
- **Nur für einfache Wörter,** Buchstaben und Ziffern, eines davon mit mindestens drei Zeichen: Mit einem Feld, einem Anführungszeichen, einem Platzhalter oder einem Operator, etwa `tag:unpaid` oder `insur*`, findet Paperless genau das, was du geschrieben hast.
- **Mit Paperless-ngx 3.** Paperless-ngx 2 findet nur ganze Wörter; `insur*` findet dort Wörter an ihrem Anfang.
- **Nicht in den Listen, die du speicherst.** Die Suche auf deinem Dashboard und die Benachrichtigungen finden die Wörter so, wie sie sind, damit kein Dokument zufällig auftaucht.

### Während du tippst

Ein Feld oder ein Zitat, das noch getippt wird, etwa `tag:` allein, findet womöglich nichts; die Treffer kommen, sobald die Suche vollständig ist. Paperless 3 lehnt eine Anfrage ab, die es noch nicht verarbeiten kann, etwa `created:[2026 to`, und die Suche findet dann die Dokumente ihrer Wörter, bis die Anfrage vollständig ist.

### Ähnliche Dokumente finden

`like:` findet von einem Brief aus die übrigen Briefe eines Vorgangs, wie **Ähnliche Dokumente** (*More like this*) in der Weboberfläche von Paperless: die Dokumente, die dem am ähnlichsten sind, dessen ID folgt, allein oder in der Kennung seiner Datei, etwa `like:412`, `like:P412` oder `like:[P412]`. Es funktioniert überall, wo die Suche funktioniert, mit dem Datumsfilter und auf jeder Seite der Treffer.

- **Aus Dateien:** **Ähnliche Dokumente in Paperless finden**, im Menü einer Datei, deren Name die Kennung eines Dokuments trägt, findet dasselbe ohne Tippen. Ein Dialog zeigt die Dokumente, zehn auf einmal mit **Mehr anzeigen**, auch wenn **Verbundene Dienste durchsuchen** aus ist, und ein Klick öffnet die Datei. Der Tab [**Paperless** in der Seitenleiste](#in-der-seitenleiste-von-dateien) der Datei öffnet denselben Dialog. Solange die Suche in Paperless fehlschlägt, sagt der Dialog das und bietet einen neuen Versuch an.
- **Nur von einem Dokument aus, das du sehen darfst:** Du brauchst eine Datei dieses Dokuments, die du öffnen kannst, und einen deiner Tags oder eine Kopie, die Paperless Sync dir gegeben hat, wenn es dich nur die Dokumente mit bestimmten Tags oder einer gespeicherten Ansicht sehen lässt. Dokumente, die einem ähneln, verraten etwas über dieses, also findet die Suche von jedem anderen Dokument aus nichts, ebenso von einer ID aus, die Paperless nicht hat.
- **Der Begriff steht allein:** Mit einem weiteren Wort oder etwas anderem nach dem Doppelpunkt, etwa `like:abc` oder `like:[P012]`, ist es eine Suche wie jede andere.
- **Kein Textauszug:** Paperless 3 schickt für ein ähnliches Dokument keinen, also nennt sein Treffer stattdessen seine Datei.

## Aus Skripten und KI-Assistenten nutzen

Die Suche ist auch eine API: Die OCS-Such-API von Nextcloud antwortet mit denselben Treffern, die seine Suche zeigt, für den Benutzer, der fragt, und die Dateien, die dieser Benutzer öffnen kann. Ein Skript, eine Automatisierung oder ein KI-Assistent, der HTTP-Anfragen senden kann, verwendet sie mit einem [App-Passwort](https://docs.nextcloud.com/server/latest/user_manual/en/session_management.html#managing-devices) eines Benutzers:

Gib einem Assistenten das App-Passwort eines Benutzers, der nur sieht, was er lesen darf, und widerrufe das App-Passwort in den persönlichen Sicherheitseinstellungen, sobald der Assistent es nicht mehr braucht.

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
