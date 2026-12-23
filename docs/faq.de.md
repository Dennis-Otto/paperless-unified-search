---
description: "Fragen zu Paperless Unified Search beantwortet: ohne Paperless Sync, was es speichert, wer welches Dokument sieht, die Mobil-Apps, warum Treffer sich in Nextcloud öffnen, die Last auf Paperless und die Sprachen."
---

# FAQ

## Funktioniert es ohne Paperless Sync?

Ja. Die Suche braucht jedes Dokument von Paperless als Datei des Archiv-Kontos mit der Kennung `[P<ID>]` im Namen, und jede Synchronisierung, die solche Dateien schreibt, funktioniert: die Dateinamen von Paperless selbst mit `{{ doc_pk }}`, rclone, der Desktop-Client von Nextcloud oder ein externer Speicher. [Funktioniert mit jeder Synchronisierung](configure.de.md#funktioniert-mit-jeder-synchronisierung) zeigt jeden davon. [Paperless Sync](https://github.com/Dennis-Otto/paperless-sync) ist die Begleit-App, die es innerhalb von Nextcloud erledigt, mit Ordnern nach Korrespondent, Typ und Jahr.

## Durchsucht es das Archiv, das Paperless Sync jedem Benutzer gibt?

Ja, mit **Wer die Dokumente erhält** auf **Jeder Benutzer, die ihm in Paperless gehören** in [Paperless Sync](https://github.com/Dennis-Otto/paperless-sync/blob/main/README.de.md#eigentum-je-benutzer): Eine Datei des Benutzers, dem Paperless Sync den Eigentümer eines Dokuments gibt, steht für dieses Dokument, neben den Dateien des Archiv-Kontos, sobald das Konto des API-Tokens die Benutzer von Paperless ansehen darf. Mit **Jeder Benutzer, die ihm in Paperless gehören oder die er ansehen darf** zum Teil: Die Dateien der Eigentümer zählen ebenso, aber nicht die Kopien für die Benutzer, die ein Dokument nur ansehen dürfen; sie finden es über eine Datei seines Eigentümers oder des Archiv-Kontos, die mit ihnen geteilt ist, und die Einstellungen, `occ paperless_unified_search:check` und die Übersicht der Administrationseinstellungen sagen es. Die [Fehlerbehebung](troubleshooting.de.md#paperless-sync-gibt-jedem-benutzer-ein-eigenes-archiv) hat die Einzelheiten.

## Kann das Archiv in einem Teamordner oder einem externen Speicher für mehrere Benutzer liegen?

Ja, sobald du ihm vertraust: Eine solche Einbindung hat kein eigenes Konto, dem ihre Dateien gehören, also nenne sie mit `occ paperless_unified_search:trusted-mounts`, einen Teamordner mit seiner ID und einen externen Speicher mit seiner Mount-ID, etwa `team:3 external:7`. Eine Datei dort steht dann für ihr Dokument, für jeden Benutzer, der sie dort nur lesen darf; ein Benutzer, der dort schreiben darf, sieht keines ihrer Dokumente. Die [Referenz](reference.de.md#einem-teamordner-oder-externen-speicher-vertrauen) hat die Einzelheiten, und [Entscheidung 0019](decisions/0019-trust-team-folders-and-external-storages-that-the-administrator-names.md) die Gründe.

## Braucht es Elasticsearch oder die App Full text search?

Nein. Paperless hat den Text jedes Dokuments bereits erkannt und führt einen Index seiner Wörter; die App fragt diesen Index bei jeder Suche. Neben der App muss nichts installiert werden, kein zweiter Index aufgebaut oder aktuell gehalten werden, und es gibt keine zweite OCR. Der [Vergleich](compare.de.md) stellt sie neben die Apps, die einen Index führen.

## Speichert es meine Dokumente, ihren Text oder einen Index?

Nein. Die App speichert ihre Einstellungen, das API-Token verschlüsselt im Zugangsdatenmanager von Nextcloud, die Version von Paperless und den Verlauf der letzten 20 Probleme der Suche, ohne die Suchbegriffe und das Token. Die Dokumente bleiben in Paperless und ihre Dateien dort, wo die Synchronisierung sie schreibt. Die [Datenflüsse](reference.de.md#datenflüsse) listen, was wohin geht.

## Wer sieht welches Dokument?

Ein Benutzer sieht ein Paperless-Dokument, wenn er seine Datei in Nextcloud öffnen kann: Das Archiv-Konto sieht jedes, jeder andere Benutzer die, deren Dateien, oder einen Ordner darum, das Archiv-Konto mit ihm geteilt hat: Die Freigaben, die du schon kennst, sind die Berechtigungen. Das Paperless-Konto des API-Tokens setzt die Grenze: Ein Dokument, das es nicht ansehen darf, erscheint nie für irgendwen. Niemand braucht ein Konto in Paperless.

Ein Benutzer, den Paperless Sync nur die Dokumente mit bestimmten Tags sehen lässt, sieht nur die, die in Paperless einen davon tragen, gleich, was mit ihm geteilt ist; [Tags, die ein Benutzer sehen darf](configure.de.md#tags-die-ein-benutzer-sehen-darf) erklärt die Einstellung. Einer mit [einer gespeicherten Ansicht](configure.de.md#ein-benutzer-mit-einer-gespeicherten-ansicht) sieht die Dokumente, die Paperless Sync in seine Dateien gelegt hat.

## Sehen Administratoren von Nextcloud jedes Dokument?

Nein, nur die, deren Dateien sie öffnen können, wie jeder Benutzer. Administrator zu sein öffnet keine Datei eines anderen Kontos.

## Gehen die Suchbegriffe an Paperless?

Nur wenn jemand es gewählt hat. Ein Benutzer schaltet **Verbundene Dienste durchsuchen** ein, wählt im Smart Picker **Paperless-Dokumente**, wählt in den persönlichen Einstellungen **Meine Paperless-Dokumente immer durchsuchen** oder speichert dort Suchen für Benachrichtigungen. Ein Skript fragt die API nach dieser Suche. Oder ein Administrator vertraut Paperless mit **Paperless immer in die globale Suche einbeziehen**, und dann geht jeder Begriff jeder Suche dorthin. Die Begriffe reisen vom Nextcloud-Server zu Paperless, nie vom Browser, und die App protokolliert keinen davon.

## Kann ich das API-Token meines eigenen Paperless-Kontos verwenden?

Es funktioniert, aber wer das Token eines Administrators von Paperless in die Hände bekommt, kann jedes Dokument ändern und löschen, und die Einstellungen warnen davor unter dem Token. Gib der Suche ein eigenes Konto, das nur Dokumente, Korrespondenten, Dokumenttypen, Tags, Notizen und seine UI-Einstellungen ansehen darf, wie [Einrichten](configure.de.md#ein-paperless-konto-für-die-suche) zeigt: Der Test der Verbindung warnt dann vor nichts, und das Konto findet weiterhin jedes Dokument, das du es ansehen lässt.

## Funktioniert es in den Nextcloud-Apps für iOS und Android?

Ja. Die Apps zeigen Paperless-Dokumente in ihrer Suche, und ein Treffer öffnet die Datei im Viewer der App. Im Browser eines Smartphones funktioniert die Suche wie auf einem Computer. [Auf dem Smartphone](usage.de.md#auf-dem-smartphone) zeigt es.

## Warum öffnet sich ein Treffer in Nextcloud und nicht in Paperless?

Weil dort jeder, der das Dokument findet, es öffnen kann: Die Freigaben von Nextcloud entscheiden, wer die Datei sieht, und niemand braucht ein Konto in Paperless. Wer eines hat, kommt auch dorthin, sobald ein Administrator [die Adresse von Paperless einträgt](configure.de.md#links-zu-dokumenten-in-paperless): Der Tab in der Seitenleiste von Dateien hat dann einen Link zum Dokument, und ein Link nach Paperless, den jemand weitergibt, zeigt die Datei allen, die sie öffnen können. Die Datei öffnet sich im Viewer von Nextcloud und in den Mobil-Apps, bereit zum Teilen, Herunterladen oder Kommentieren, und der Link des Smart Pickers zeigt die Datei jedem Leser, der sie öffnen kann.

## Warum schaltet sich der Schalter Verbundene Dienste durchsuchen von selbst aus?

Nextcloud schaltet ihn bei jedem Neuladen der Seite aus, damit ein Suchbegriff nie ohne die Wahl des Benutzers an einen anderen Server geht. Um deine Paperless-Dokumente ohne ihn in jeder Suche zu finden, wähle unter **Persönliche Einstellungen → Paperless** **Meine Paperless-Dokumente immer durchsuchen**; dorthin führt auch das Zahnrad in der Suche von Nextcloud 35. [Warum der Schalter nach dem Neuladen aus ist](usage.de.md#warum-der-schalter-nach-dem-neuladen-aus-ist) hat die Details und sagt, wie ein Administrator Paperless stattdessen in jede Suche jedes Benutzers einbezieht.

## Kann ich neue Dokumente sehen, ohne zu suchen?

Ja: Füge **Neu in Paperless** zu deinem Dashboard hinzu. Es listet die neuesten Dokumente, die Paperless hinzugefügt hat und die du öffnen kannst, die neuesten zuerst, jedes mit dem Tag, an dem Paperless es hinzugefügt hat, seinem Korrespondenten, seinem Typ und bis zu zwei seiner Tags, und öffnet die Datei eines Dokuments in Dateien. Es geht die 100 Dokumente durch, die Paperless zuletzt hinzugefügt hat, je 25, solange es zu wenige von deinen gefunden hat, und wo Paperless Sync jedem Eigentümer ein Archiv gibt, auch die 25 neuesten Dokumente, die dein eigener Benutzer in Paperless besitzt; deine Dokumente, die älter sind als all diese, zeigt die Suche, nicht das Widget. [Auf dem Dashboard](usage.de.md#auf-dem-dashboard) hat die Details. Oder lass es dir von Nextcloud sagen: Speichere unter **Persönliche Einstellungen → Paperless** Suchen wie `tag:unpaid` mit [Benachrichtige mich über neue Dokumente](usage.de.md#benachrichtigungen-über-neue-dokumente), oder wähle jedes neue Dokument, das du öffnen kannst.

## Kann mein Dashboard meine unbezahlten Rechnungen auflisten?

Ja, und die Dokumente jeder anderen Suche: Gib die Suche, etwa `tag:unpaid`, und einen Titel unter **Persönliche Einstellungen → Paperless** ein und füge dann **Meine Paperless-Suche** zu deinem Dashboard hinzu. Es listet die auf, die du öffnen kannst, die neuesten zuerst, und eine Rechnung verschwindet von der Liste, sobald der Tag in Paperless wegfällt. Du kannst bis zu fünf solcher Listen nebeneinander haben. [Deine eigene Suche auf dem Dashboard](usage.de.md#deine-eigene-suche-auf-dem-dashboard) hat die Details.

## Warum habe ich keine Benachrichtigung über ein neues Dokument bekommen?

Eine Benachrichtigung geht erst raus, wenn die Datei des Dokuments im Archiv-Konto angekommen ist und du sie öffnen kannst, sie kommt also mit deiner Synchronisierung. Jede gespeicherte Suche sieht sich ein Dokument einmal an, wenn seine Datei ankommt: Ein Tag, den es später bekommt, bringt keine. Hintergrundjobs müssen laufen, wie *Administrationseinstellungen → Grundeinstellungen* zeigt, und die App Notifications von Nextcloud muss aktiviert sein. Der erste Lauf, nachdem jemand zum ersten Mal darum gebeten hat, lernt nur, wie weit die IDs reichen, also bringt auch ein Dokument von davor keine, und ebenso wenig, was ein neues Paperless unter derselben Adresse enthält, bis der Job es bemerkt, wenige Minuten nach seinem nächsten Dokument. Eine gespeicherte Suche, die Paperless nicht lesen kann, findet nichts: Die persönlichen Einstellungen lehnen eine neue mit der Nummer ihrer Zeile ab, und das Protokoll von Nextcloud nennt die Benutzer einer, die Paperless später ablehnt.

## Kann ich in Dateien sehen, was Paperless über ein Dokument weiß?

Ja: Öffne die Details seiner Datei und wähle den Tab **Paperless**. Er zeigt den Titel, das Datum, den Korrespondenten und den Typ des Dokuments, und dein Administrator kann ihn auch seine Tags, seine Archiv-Seriennummer, seine Zusatzfelder und seine Notizen zeigen lassen. Sagt der Tab, dass die Datei für kein Dokument steht, das du sehen kannst, gehört sie nicht zum Archiv oder ist eine, die du auch ändern darfst: [Verwendung](usage.de.md#in-der-seitenleiste-von-dateien) erklärt es, und [Das Archiv nur lesend teilen](configure.de.md#das-archiv-nur-lesend-teilen), wie das Archiv geteilt sein sollte.

## Warum zeigt ein Link nach Paperless keine Vorschau?

Seine Vorschau [zeigt die Datei](usage.de.md#links-zu-dokumenten-in-paperless) nur jemandem, der sie öffnen kann. Sonst sieh dir das an, in dieser Reihenfolge:

- **Die Adresse:** Die Einstellungen brauchen die **Adresse von Paperless im Browser**, und der Link muss mit ihr beginnen, mit demselben `http` oder `https`.
- **Das Dokument:** Suche unter **Paperless-Dokumente** nach `[P412]`, mit der Nummer im Link, oder nach `asn:1287` bei einem Link wie `/asn/1287`. Findet die Suche es nicht, findet es auch die Vorschau nicht, und dein Administrator sieht mit **Suche ausprobieren**, warum.
- **Der Ort:** Talk und Text zeigen Vorschauen von Links, die Kommentare von Dateien und Deck zeigen keine.
- **Der Browser:** Er behält eine Stunde lang, was er über einen Link erfahren hat. Wer den Link gesehen hat, bevor die Datei geteilt wurde, sieht die Vorschau erst danach, oder sofort in einem anderen Browser.

## Kann ich die Dokumente finden, die einem ähneln?

Ja. Öffne in Dateien das Menü der Datei eines Dokuments und wähle **Ähnliche Dokumente in Paperless finden**. Oder suche in der globalen Suche, im Smart Picker oder über die API nach `like:[P412]`, mit der Kennung seiner Datei, wie **Ähnliche Dokumente** (*More like this*) in Paperless. Du siehst die Dokumente, die diesem am ähnlichsten sind und deren Dateien du öffnen kannst, etwa die übrigen Briefe eines Vorgangs. Es braucht auch eine Datei dieses Dokuments, die du öffnen kannst: Für ein Dokument, das du nicht sehen darfst, findet es nichts. [Ähnliche Dokumente finden](usage.de.md#ähnliche-dokumente-finden) hat die Einzelheiten.

## Warum findet ein häufiges Wort keines meiner Dokumente, ein genaueres aber schon?

Paperless ordnet jedes Dokument ein, das zu einem Begriff passt, auch die von anderen, deren Dateien du nicht öffnen kannst, und die App geht diese Rangfolge durch, bis sie eine Seite mit Treffern hat: bis zu 500 Dokumente, solange sie noch keines von deinen gefunden hat, und bis zu 100, sobald sie eines hat, innerhalb von 3 Sekunden. Stehen mehr Dokumente anderer vor deinen, etwa bei einem Wort wie *invoice* in einem großen Archiv, von dem du einen kleinen Teil siehst, endet die Suche, bevor sie deine erreicht, und zeigt keine Paperless-Treffer.

Ein genauerer Begriff, etwa einer mit dem Namen des Korrespondenten, oder der Datumsfilter bringt deine Dokumente in Reichweite. Die Suche verrät dir nichts über die Dokumente, die du nicht öffnen kannst, also sagt sie auch nicht, dass sie früher aufgehört hat ([Entscheidung 0017](decisions/0017-search-further-while-a-page-has-no-result.md)).

## Wie viel Last bringt es auf Paperless?

Wenig:

- **Eine Suche** fragt nach 25 Dokumenten auf einmal und nur nach den Feldern, die ein Treffer zeigt, nicht nach dem Text jedes Dokuments. Um eine Seite zu füllen, deren erste Dokumente der Benutzer nicht öffnen kann, fragt sie innerhalb von 3 Sekunden nach bis zu 3 weiteren Seiten, oder nach bis zu 19, solange sie noch keinen Treffer gefunden hat. Nextcloud sucht erst, wenn das Tippen pausiert, und nur die Suchen, die [Paperless einbeziehen](#gehen-die-suchbegriffe-an-paperless), fragen es.
- **Einen zweiten Versuch** bekommt nur eine Anfrage, die sich nicht verbinden konnte, nie eine, die vergeblich auf ein hängendes Paperless gewartet hat. Paperless 3 bekommt eine Anfrage, die es noch nicht verarbeiten kann, etwa eine, die noch getippt wird, noch einmal in seinem einfachen Modus.
- **Das Dashboard** fragt höchstens einmal in der Minute nach den 25 neuesten Dokumenten, für alle Benutzer gemeinsam, sofern es einen Memory-Cache gibt, wie Nextcloud ihn empfiehlt. Für einen Benutzer, der zu wenige davon öffnen kann, fragt es nach den nächsten 25, bis zu den 100 neuesten, und nach den 25 neuesten seines eigenen Benutzers in Paperless, jeweils ebenfalls einmal in der Minute. Ein Dashboard, das offen bleibt, fragt alle fünf Minuten erneut danach.
- **Die Benachrichtigungen** kosten, solange jemand sie gewählt hat, alle fünf Minuten eine kurze Anfrage nach den neuen Dokumenten, und eine je unterschiedlicher gespeicherter Suche nur für ein Dokument, dessen Datei angekommen ist.
- **Ein ausgefallenes Paperless** bekommt höchstens alle 30 Sekunden eine Anfrage der Suche, nicht eine bei jedem Tastendruck ([Entscheidung 0018](decisions/0018-rest-the-search-after-a-request-without-answer.md)).

## Durchsucht es die Dokumente im Posteingang von Paperless?

Nur die, die eine Datei mit ihrer Kennung im Archiv haben. Eine Synchronisierung, die nur die Dokumente außerhalb des Posteingangs schreibt, hält die anderen aus der Suche von Nextcloud heraus.

## Kann es mehr als ein Paperless durchsuchen?

Nein. Die Einstellungen halten ein Paperless, für alle Benutzer der Nextcloud. Sein Konto und die Freigaben des Archivs entscheiden, was jeder Benutzer findet.

## Welche Sprachen spricht es?

Englisch, Deutsch, Französisch, Spanisch, Niederländisch, vereinfachtes Chinesisch und traditionelles Chinesisch, wie man es in Taiwan schreibt, wie es die Sprache des Kontos sagt: Deutsch mit *du* oder mit *Sie*, Französisch mit *vous*, Spanisch mit *tú*, Niederländisch mit *je* und Chinesisch mit *您*, und Englisch in jeder anderen Sprache. Die Suche findet Dokumente in jeder Sprache, die Paperless erkennt, denn Paperless durchsucht ihren Text. [Sprachen](configure.de.md#sprachen) hat die Details, und [Übersetzen](translate.de.md) zeigt, wie du eine Übersetzung korrigierst oder eine Sprache hinzufügst. Diese Website gibt es auf Englisch und, bis auf die Seiten des Projekts, auf Deutsch.

## Welche Versionen von Nextcloud und Paperless unterstützt es?

Nextcloud 33 bis 35 und Paperless-ngx 2.16 oder neuer, 3.x eingeschlossen, mit seiner REST-API. Die [Kompatibilität](reference.de.md#kompatibilität) sagt, welche Versionen die Tests abdecken.

## Wo stelle ich eine Frage oder melde einen Fehler?

In den [Diskussionen](https://github.com/Dennis-Otto/paperless-unified-search/discussions) oder mit der Vorlage der [Issues](https://github.com/Dennis-Otto/paperless-unified-search/issues/new/choose), gern auf Englisch. Die [Fehlerbehebung](troubleshooting.de.md) hilft zuerst und sagt, was eine Meldung braucht.
