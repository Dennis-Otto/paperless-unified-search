---
description: "Fehlerbehebung für Paperless Unified Search: warum Paperless-Dokumente nicht in der Suche von Nextcloud erscheinen, jede Meldung des Verbindungstests, Zertifikate, das lokale Netzwerk, Reverse Proxys, der Index von Paperless und die Probleme der Suche."
---

# Fehlerbehebung

Warum Paperless-Dokumente nicht erscheinen, und wie du es behebst. Fang dort an, wo dein Problem anfängt:

- [Keine Paperless-Dokumente in der Suche](#keine-paperless-dokumente-in-der-suche), oder nicht das, das du suchst.
- [Der Test der Verbindung schlägt fehl](#wenn-der-test-der-verbindung-fehlschlägt), wenn du die Einstellungen speicherst.
- [Eine Warnung zum API-Token](#warnungen-zum-api-token) erscheint unter dem Token.
- [Paperless Sync gibt jedem Benutzer ein eigenes Archiv](#paperless-sync-gibt-jedem-benutzer-ein-eigenes-archiv), von dem die Suche die Dokumente jedes Eigentümers zeigt, aber nicht die Kopien für die, die sie nur ansehen dürfen.
- [Probleme der Suche](#probleme-der-suche) am Ende der Einstellungen listet fehlgeschlagene Suchen.
- [Die Suche ist langsam](#die-suche-ist-langsam).

Die Suche zeigt den Benutzern keinen Fehler: Eine, die fehlschlägt, zeigt ihnen keine Paperless-Dokumente, wie eine, die keine findet. Deshalb führen die Einstellungen den Verlauf dieser Probleme für die Administratoren, unter **Probleme der Suche**, auch wenn der Hoster das Protokoll von Nextcloud vor ihnen verbirgt.

## Keine Paperless-Dokumente in der Suche

Sechs Fragen, eine nach der anderen, finden, warum ein Dokument für einen Benutzer nicht erscheint, hier Dokument 412 für `jamie`:

<picture>
  <source media="(prefers-color-scheme: dark)" srcset="images/diagrams/why-the-search-shows-no-paperless-documents.de.dark.svg">
  <img src="images/diagrams/why-the-search-shows-no-paperless-documents.de.svg" alt="Warum die Suche keine Paperless-Dokumente zeigt: jamie sucht nach Rechnung und sieht Dokument 412 nicht unter Paperless-Dokumente. Sechs Fragen, eine nach der anderen, finden die Ursache. Ist Verbundene Dienste durchsuchen eingeschaltet, oder ist Paperless in den Einstellungen vertrauenswürdig? Wenn nicht, schalte es ein, nach jedem Neuladen der Seite erneut. Gibt es ein Archiv-Konto in den Einstellungen? Wenn nicht, gib das Konto ein, dem die synchronisierten Dateien gehören. Listet Probleme der Suche in den Einstellungen fehlgeschlagene Suchen auf? Wenn ja, behebe den Fehler, den es nennt. Findet Paperless Dokument 412 zu dem Begriff, angemeldet als das Konto des API-Tokens? Wenn nicht, lass dieses Konto das Dokument ansehen, oder baue den Index von Paperless mit document_index reindex neu auf. Hat das Archiv-Konto eine Datei mit [P412] im Namen? Wenn nicht, lass die Synchronisierung sie schreiben, und scanne einen externen Speicher mit occ files:scan. Kann jamie diese Datei öffnen? Wenn nicht, teile die Datei oder ihren Ordner nur lesend mit jamie. Dann erscheint Dokument 412 unter Paperless-Dokumente.">
</picture>

1. **Verbundene Dienste durchsuchen.** Nextcloud fragt Paperless nur, solange der Benutzer es in der Suche eingeschaltet hat, in Nextcloud 35 mit der Schaltfläche **Mehr von verbundenen Diensten** unter den Treffern, und schaltet es bei jedem Neuladen der Seite aus ([warum](usage.de.md#warum-der-schalter-nach-dem-neuladen-aus-ist)). **Meine Paperless-Dokumente immer durchsuchen** in den persönlichen Einstellungen fragt Paperless stattdessen bei jeder Suche dieses Benutzers, **Paperless immer in die globale Suche einbeziehen** in den Einstellungen bei jeder Suche aller.
2. **Das Archiv-Konto.** Ohne eines steht keine Datei für ein Dokument, und die Suche fragt Paperless gar nicht erst. Die Einstellungen nehmen das Konto von [Paperless Sync](https://github.com/Dennis-Otto/paperless-sync), wenn das Feld leer ist, und warnen, wenn das Konto des Feldes nicht existiert. Sagen sie, dass das gespeicherte API-Token nicht entschlüsselt werden kann, etwa nach einem Umzug von Nextcloud mit einem anderen `secret` in der `config.php`, gib es erneut ein.
3. **Probleme der Suche.** Eine fehlgeschlagene Suche erscheint dort mit ihrem Fehler; [unten](#probleme-der-suche) steht, was jede Zeile bedeutet, und die Tabellen [des Tests der Verbindung](#wenn-der-test-der-verbindung-fehlschlägt) sagen, wie du die Fehler behebst, denn eine Suche schlägt aus denselben Gründen fehl wie der Test.
4. **Was Paperless findet.** Melde dich als das Konto des API-Tokens bei Paperless an und suche nach demselben Begriff. Paperless zeigt diesem Konto nur die Dokumente, die es ansehen darf: Gib ihm die Berechtigung, die anderen anzusehen, oder einer Gruppe, in der es ist, wie [Einrichten](configure.de.md#ein-paperless-konto-für-die-suche) beschreibt. Findet Paperless selbst ein Dokument nicht, dessen Text den Begriff enthält, fehlt das Dokument in seinem Index: [Bau ihn neu auf](#der-index-von-paperless).
5. **Die Datei mit der Kennung.** Die Datei muss dem Archiv-Konto gehören und die genaue Kennung des Dokuments, `[P412]`, im Namen tragen: Eine Kopie in einem anderen Konto oder `P412` ohne die Klammern steht für nichts. Eine Datei, die die Synchronisierung noch nicht geschrieben hat, etwa für ein Dokument, das noch im Posteingang von Paperless liegt, kann ebenfalls nicht erscheinen. Nextcloud findet nur die Dateien, die sein Datei-Cache kennt: Für einen externen Speicher oder Dateien, die an Nextcloud vorbei in seinen Datenordner kopiert wurden, lass `occ files:scan --path=/paperless/files/Paperless` den Ordner des Archivs scannen.
6. **Die Freigabe.** Der Benutzer muss diese Datei öffnen können: das Archiv-Konto selbst oder ein Benutzer oder eine Gruppe, mit dem oder der es die Datei oder einen Ordner darum nur lesend geteilt hat, wie [Einrichten](configure.de.md#das-archiv-nur-lesend-teilen) zeigt. Melde dich als der Benutzer an und such die Datei in *Dateien*: Wo der Benutzer sie nicht öffnen kann, kann die Suche sie nicht zeigen. Eine Freigabe mit Schreibrecht zählt nicht, denn der Benutzer könnte die Datei so benannt haben: Teile sie nur lesend.

**Suche ausprobieren** in den Einstellungen beantwortet die Fragen 4 bis 6 ohne Shell. Gib den Begriff und die Benutzer-ID ein, etwa `invoice` und `jamie`, und es listet die ersten 20 Dokumente, die Paperless für den Begriff einordnet, jedes mit seiner ID, seinem Titel, seinen Tags und ob es diesem Benutzer angezeigt wird oder warum nicht:

- *Nicht mit jamie geteilt*: Frage 6.
- *Mit Schreibrecht geteilt* oder *In einem vertrauenswürdigen Ordner beschreibbar*: Lass den Benutzer die Datei und ihren Ordner nur lesen.
- *Keine Datei mit [P412]* oder *Keine Datei des Archiv-Kontos*: Frage 5.
- *In Paperless gehört es einem anderen Benutzer*: [Paperless Sync gibt jedem Benutzer ein eigenes Archiv](#paperless-sync-gibt-jedem-benutzer-ein-eigenes-archiv).
- *Nicht unter den Tags, die jamie sehen darf*: Paperless Sync lässt den Benutzer nur die Dokumente mit [bestimmten Tags](configure.de.md#tags-die-ein-benutzer-sehen-darf) sehen.
- *Paperless Sync hat jamie keine Kopie gegeben*: Paperless Sync lässt den Benutzer die Dokumente [einer gespeicherten Ansicht](configure.de.md#ein-benutzer-mit-einer-gespeicherten-ansicht) sehen und hat von diesem keine Kopie in seine Dateien gelegt.

Fehlt Dokument 412 in der Liste, findet Paperless es für den Begriff nicht unter seinen ersten 20: Frage 4, oder ein genauerer Begriff. Um nach Dokument 412 allein zu fragen, gib statt des Begriffs seine Kennung ein, `[P412]`: Die Antwort sagt, warum es nicht angezeigt wird, oder dass das Konto des API-Tokens in Paperless kein solches Dokument findet, was Frage 4 erklärt. [`occ paperless_unified_search:search --explain`](reference.de.md#ein-verborgenes-dokument-erklären) beantwortet dasselbe auf der Befehlszeile.

<figure markdown="span">
  ![Suche ausprobieren in den Einstellungen: Der Administrator sucht als Konto e2e-admin nach invoice, und eine Tabelle listet die drei Dokumente, die Paperless zuerst einordnet, mit ihren IDs, Titeln und Tags, die Stromrechnung angezeigt, die Verlängerung der Versicherung und die Internetrechnung nicht mit diesem Konto geteilt, über diesem Grund und dem, was dagegen hilft](https://github.com/Dennis-Otto/paperless-unified-search/raw/main/screenshots/10-try-a-search.png#only-light)
  ![Suche ausprobieren in den Einstellungen: Der Administrator sucht als Konto e2e-admin nach invoice, und eine Tabelle listet die drei Dokumente, die Paperless zuerst einordnet, mit ihren IDs, Titeln und Tags, die Stromrechnung angezeigt, die Verlängerung der Versicherung und die Internetrechnung nicht mit diesem Konto geteilt, über diesem Grund und dem, was dagegen hilft](https://github.com/Dennis-Otto/paperless-unified-search/raw/main/screenshots/10-try-a-search-dark.png#only-dark)
  <figcaption>Suche ausprobieren in den Einstellungen</figcaption>
</figure>

Fehlt es immer noch? [Bitte um Hilfe](#um-hilfe-bitten), mit dem, was jeder dieser Schritte gezeigt hat.

### Was du siehst, und warum

| Was du siehst | Warum | Was zu tun ist |
| --- | --- | --- |
| Gar kein Abschnitt *Paperless-Dokumente* | Nextcloud zeigt einen Abschnitt nur, wenn er Treffer hat, und fragt Paperless nur mit eingeschaltetem *Verbundene Dienste durchsuchen* | Schalte es ein und folge dann den sechs Fragen oben |
| Das Archiv-Konto findet die Dokumente, andere Benutzer nicht | Das Archiv ist nicht mit ihnen geteilt | Teile es nur lesend mit ihnen oder ihrer Gruppe |
| Ein Benutzer mit einer Freigabe, die Änderungen erlaubt, findet keines ihrer Dokumente | Eine Datei, die der Benutzer ändern darf, oder eine in einem Ordner, in den er Dateien legen darf, könnte jede Kennung tragen, also steht sie für kein Dokument | Teile sie nur lesend; die Einstellungen warnen vor jeder solchen Freigabe |
| Das Archiv liegt in einem Teamordner oder in einem externen Speicher, der für mehrere Benutzer oder Gruppen eingebunden ist, und die Suche zeigt keines seiner Dokumente | Eine solche Einbindung hat kein eigenes Konto: Nextcloud nennt jeden Benutzer, der dort eine Datei sieht, als ihren Besitzer, daher gehören ihre Dateien keinem Archiv-Konto | [Vertraue der Einbindung](reference.de.md#einem-teamordner-oder-externen-speicher-vertrauen) mit `occ paperless_unified_search:trusted-mounts team:3`, für den Teamordner mit der ID 3; siehe [Entscheidung 0019](decisions/0019-trust-team-folders-and-external-storages-that-the-administrator-names.md) |
| Ein Benutzer, der einen vertrauenswürdigen Teamordner oder externen Speicher beschreiben darf, findet keines seiner Dokumente | Eine Datei, die der Benutzer dort ändern darf, oder eine in einem Ordner, in den er Dateien legen darf, könnte jede Kennung tragen | Gib dem Benutzer dort auf den Ordner nur Leserechte; *Suche ausprobieren* nennt ein solches Dokument *In einem vertrauenswürdigen Ordner beschreibbar* |
| Manche Dokumente erscheinen, andere nicht | Das Konto des Tokens darf sie nicht ansehen, oder sie haben noch keine Datei mit ihrer Kennung | Fragen 4 und 5 oben |
| Benutzer finden die Dokumente nicht, die andere sie in Paperless ansehen lassen, und die Einstellungen warnen vor Paperless Sync | Paperless Sync gibt jedem Benutzer auch Kopien der Dokumente, die er ansehen darf, in seinen eigenen Dateien, die die Suche nicht zählt | [Unten](#paperless-sync-gibt-jedem-benutzer-ein-eigenes-archiv) |
| Ein Benutzer findet keine oder nur manche Dokumente, die andere finden, und die Einstellungen listen ihn unter dem Archiv-Konto | Paperless Sync lässt den Benutzer nur die Dokumente mit bestimmten Tags sehen, und diese tragen keinen davon. Ein Tag, den Paperless nach einem Tippfehler oder einer Umbenennung nicht hat, zählt als keiner | Gib den Dokumenten in Paperless einen der Tags, oder berichtige die Zeile des Benutzers in **Tags, die ein Benutzer sehen darf** von Paperless Sync, wie [Einrichten](configure.de.md#tags-die-ein-benutzer-sehen-darf) erklärt |
| Ein Benutzer mit [einer gespeicherten Ansicht](configure.de.md#ein-benutzer-mit-einer-gespeicherten-ansicht) findet weniger Dokumente, als Paperless in der Ansicht zeigt | Paperless Sync hat die anderen nicht in die Dateien des Benutzers gelegt: Der nächste Lauf bringt sie, oder ein ausgeschlossener Tag, der Posteingang von Paperless oder eine andere seiner Einstellungen hält sie zurück | Führe `occ paperless_sync:run` aus, dann `occ paperless_sync:explain` mit der ID eines Dokuments, das noch fehlt; der Befehl sagt, warum |
| Benutzer finden keines ihrer eigenen Dokumente, nur die ohne Eigentümer in Paperless, und die Einstellungen warnen, dass das Konto keine Benutzer ansehen darf | Paperless Sync gibt jedem Benutzer die Dokumente, die ihm gehören, und ohne die Benutzernamen von Paperless kann die Suche nicht sagen, wessen Dateien für welches Dokument stehen | [Unten](#paperless-sync-gibt-jedem-benutzer-ein-eigenes-archiv) |
| Treffer zeigen keinen Korrespondenten, keinen Typ oder keine Tags | Das Konto des Tokens darf sie nicht ansehen, oder nicht die, die einem anderen Benutzer von Paperless gehören. Die Einstellungen wissen es erst seit dem letzten Test der Verbindung | Teste die Verbindung erneut, was vor dem warnt, was dem Konto fehlt, und lass es sie [ansehen](configure.de.md#die-namen-von-korrespondenten-typen-und-tags) |
| Paperless-Dokumente sind nach einem Umzug oder einer Wiederherstellung von Nextcloud verschwunden | Das gespeicherte API-Token lässt sich mit dem neuen `secret` der `config.php` nicht entschlüsseln | Gib das Token in den Einstellungen erneut ein |
| Paperless-Dokumente sind verschwunden, nachdem `allow_local_remote_servers` aus der `config.php` entfernt wurde | Nextcloud verweigert die Adresse von Paperless im lokalen Netzwerk | Wähle **Paperless läuft in meinem lokalen Netzwerk** und speichere |
| Eine Anfrage in der Syntax von Paperless findet nichts, während du sie noch tippst | Paperless kann sie noch nicht verarbeiten, etwa `created:[2026 to` | Tippe die Anfrage zu Ende; Paperless 3 findet solange ihre Wörter |
| Nur wenige Treffer und kein *Weitere Ergebnisse laden* | Der Benutzer kann die Dateien nur weniger der Dokumente öffnen, die Paperless zuerst einordnet, und die Suche [geht nur so weit](faq.de.md#warum-findet-ein-häufiges-wort-keines-meiner-dokumente-ein-genaueres-aber-schon) | Normal. Ein genauerer Begriff oder der Datumsfilter erreicht spätere Dokumente |
| Gar keine Ergebnisse, nicht einmal aus Dateien, wenn du auf einem langsamen Server gleich nach dem Öffnen der Suche tippst | Nextcloud 33 und 34 suchen erst, wenn sie ihre Suchanbieter kennen, und versuchen es nicht noch einmal | Ändere den Suchbegriff. Nextcloud 35 sucht von selbst |

## Paperless Sync gibt jedem Benutzer ein eigenes Archiv

Seit seiner Version 1.1.0 kann [Paperless Sync](https://github.com/Dennis-Otto/paperless-sync/blob/main/README.de.md#eigentum-je-benutzer) jedem Benutzer von Nextcloud die Dokumente geben, die seinem Benutzer von Paperless gehören, mit **Wer die Dokumente erhält** auf **Jeder Benutzer, die ihm in Paperless gehören**, und seit seiner Version 1.4.0 auch die, die er ansehen darf, mit **Jeder Benutzer, die ihm in Paperless gehören oder die er ansehen darf**. Es schreibt sie in die Dateien jedes Benutzers, unter demselben Basisordner, statt in die Dateien seines Zielbenutzers.

**Jeder Benutzer, die ihm in Paperless gehören** funktioniert mit der Suche, und ebenso die Kopien der Eigentümer mit **Jeder Benutzer, die ihm in Paperless gehören oder die er ansehen darf**. Eine Datei des Benutzers, dem Paperless Sync den Eigentümer eines Dokuments in Paperless gibt, steht für dieses Dokument:

- **Nach den Regeln von Paperless Sync:** die Tabelle **Paperless-Benutzer mit einer anderen Nextcloud-ID**, sonst der Benutzer von Nextcloud mit derselben ID, gleich in welcher Schreibweise; nur ein Mitglied der Gruppe von **Nur Mitglieder dieser Gruppe**; und niemand für zwei Benutzer von Paperless mit einem Benutzer von Nextcloud.
- **Für andere über Freigaben:** Der Benutzer findet eine solche Datei in seinen eigenen Ordnern, und andere finden sie über die Freigaben dieses Benutzers, nur lesend, wie bei den Dateien des Archiv-Kontos ([Entscheidung 0013](decisions/0013-trust-the-files-of-each-owner.md)).
- **Nie für eine umbenannte Datei:** Eine Datei, die nach einem Dokument eines anderen Eigentümers umbenannt ist, steht für keines, und *Suche ausprobieren* listet dieses Dokument als *In Paperless gehört es einem anderen Benutzer*.
- **Mit Anzeigen für Benutzer** (*User*): Die Suche erfährt die Benutzernamen der Eigentümer von Paperless. Darf das Konto des API-Tokens keine Benutzer ansehen, zeigt die Suche nur die Dateien des Archiv-Kontos, und die Einstellungen, `occ paperless_unified_search:check` und die Übersicht sagen es nach dem nächsten Test der Verbindung. Sobald das Konto Benutzer ansehen darf, speichere die Einstellungen erneut oder führe die Prüfung aus, und die Dateien der Eigentümer zählen sofort.

Die Prüfung zählt die Dateien, wie die Suche es tut, und schlägt fehl, wenn kein einziges Dokument eine Datei des Archiv-Kontos oder des Benutzers seines Eigentümers hat.

Mit **Jeder Benutzer, die ihm in Paperless gehören oder die er ansehen darf** lässt die Suche die Kopien für die Benutzer weg, die ein Dokument nur ansehen dürfen: Wer sie sind, sagen nur die Berechtigungen jedes Dokuments in Paperless, und die Suche müsste sie für jeden Treffer lesen ([Entscheidung 0013](decisions/0013-trust-the-files-of-each-owner.md)). Ein solcher Benutzer findet das Dokument über eine Datei seines Eigentümers oder des Archiv-Kontos, die nur lesend mit ihm geteilt ist; *Suche ausprobieren* listet seine eigene Kopie als *In Paperless gehört es einem anderen Benutzer*.

Außerdem zeigt die Suche die Dateien des Archiv-Kontos, des Zielbenutzers von Paperless Sync. Er behält die Dokumente, die Paperless Sync keinem Benutzer selbst gibt: die ohne Eigentümer in Paperless und die, deren Eigentümer keinen Benutzer in Nextcloud hat oder nicht in seiner Gruppe ist. Ein Dokument, das Paperless Sync keinem einzelnen Benutzer geben kann, etwa eines zweier Benutzer von Paperless für einen Benutzer von Nextcloud, bleibt, wo seine Kopie ist, und ein neues bekommt keine Kopie, also zeigt die Suche es auch nicht.

Vor den Kopien, die sie weglässt, warnen die Einstellungen unter **Archiv-Konto**, auch nach jedem Test der Verbindung, und ebenso *Suche ausprobieren*, `occ paperless_unified_search:check` und `occ paperless_unified_search:setup` und die [Übersicht der Administrationseinstellungen](reference.de.md#in-der-übersicht-der-verwaltung), jeweils mit einem Link auf diese Seite. Drei Auswege:

- **Die Dokumente jedes Eigentümers durchsuchen.** Stell **Wer die Dokumente erhält** in Paperless Sync auf **Jeder Benutzer, die ihm in Paperless gehören**, und gib dem Konto des API-Tokens **Anzeigen** für **Benutzer** (*User*): Jeder Benutzer findet seine eigenen Dokumente und die, die andere mit ihm teilen.
- **Jedes Dokument durchsuchen.** Stell **Wer die Dokumente erhält** in Paperless Sync zurück auf **Der Zielbenutzer, alle**: Paperless Sync schreibt dann wieder jedes Dokument in die Dateien seines Zielbenutzers, und die Suche zeigt jedem Benutzer die Dokumente, deren Dateien das Archiv-Konto mit ihm teilt, wie [Einrichten](configure.de.md#das-archiv-nur-lesend-teilen) zeigt. Ein Testlauf von Paperless Sync listet jede Änderung vorher auf.
- **Die Kopien für jeden Benutzer behalten.** Jeder Benutzer findet die Dokumente, die er nur ansehen darf, in *Dateien*, über die Namen der Dateien, und in Paperless, und die Suche zeigt ihm seine eigenen Dokumente und die des Archiv-Kontos. Die Warnung bleibt, solange Paperless Sync jedem Benutzer diese Kopien gibt.

Beides zählt nicht, wenn das Archiv-Konto der Einstellungen ein anderes Konto ist als der Zielbenutzer von Paperless Sync: Die Suche zeigt dann ohnehin keine der Dateien von Paperless Sync, sondern die der Synchronisierung dieses Kontos, und nichts warnt.

## Wenn der Test der Verbindung fehlschlägt

**Verbindung testen und speichern** speichert die Verbindung erst, wenn Paperless mit einer Liste von Dokumenten antwortet. Tut es das nicht, sagt die Meldung in der Sprache deines Kontos, was fehlgeschlagen und was zu korrigieren ist, und das Protokoll von Nextcloud bekommt eine Warnung mit dem Fehler selbst, etwa `cURL error 6: Could not resolve host`, ohne das Token und ohne die Abfrage der URL.

Solange eine Verbindung gespeichert ist, werden das Archiv-Konto und die drei Schalter darunter trotzdem gespeichert, und URL, API-Token und **Paperless läuft in meinem lokalen Netzwerk** bleiben, wie sie waren. So kannst du **Paperless immer in die globale Suche einbeziehen** oder die Benachrichtigungen genau dann ausschalten, wenn Paperless ausgefallen, langsam oder im Umzug ist, und die Meldung sagt das in der Farbe einer Warnung.

<picture>
  <source media="(prefers-color-scheme: dark)" srcset="images/diagrams/what-the-test-of-the-connection-checks.de.dark.svg">
  <img src="images/diagrams/what-the-test-of-the-connection-checks.de.svg" alt="Was der Test der Verbindung prüft: Verbindung testen und speichern fragt Paperless nach einem Dokument. Zuerst muss Nextcloud Paperless unter der URL erreichen: seinen Host finden, sich mit seiner Adresse verbinden dürfen, sich innerhalb von 3 Sekunden verbinden, seinem Zertifikat vertrauen und innerhalb von 10 Sekunden eine Antwort bekommen; sonst nennt die Meldung, was davon fehlgeschlagen ist. Dann muss Paperless mit einem Status 2xx antworten; ein abgelehntes Token, ein abgelehnter Hostname, ein falscher Pfad, eine Weiterleitung oder ein Fehler des Servers haben je eine eigene Meldung. Zuletzt muss die Antwort eine Liste von Dokumenten von Paperless-ngx sein. Erst dann werden die Einstellungen gespeichert. Danach sagt Paperless, was das Konto des Tokens darf, wenn es seine UI-Einstellungen ansehen darf, und die Einstellungen warnen unter dem Token vor einem Superuser, einem Admin, einem Konto, das Dokumente ändern darf, oder einem, das nicht ansehen darf, was die Treffer zeigen: Korrespondenten, Dokumenttypen, Tags und Notizen, auch die der neuesten Dokumente, die einem anderen Benutzer gehören.">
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

Vor dem Test prüfen die Einstellungen, was du eingegeben hast, und **Suchkonto anlegen und speichern**, was Paperless schon hat. Diese Meldungen nennen, was zu korrigieren ist:

| Die Meldung sagt | Was zu tun ist |
| --- | --- |
| Gib eine gültige Paperless-URL ein | Gib die ganze Adresse ein, mit `http://` oder `https://`, etwa `https://paperless.example.com` |
| Die Paperless-URL muss HTTP oder HTTPS verwenden | Beginne die URL mit `http://` oder `https://` |
| Die Paperless-URL darf keine Zugangsdaten, keine Abfrage (?…) und kein Fragment (#…) enthalten | Lass `user:password@`, ein `?` und ein `#` weg: Das Token ist der einzige Zugang |
| Gib den Host der Paperless-URL in seiner ASCII-Form (Punycode) ein | Gib einen Namen mit Buchstaben wie *ü* als Punycode ein, etwa `xn--bcher-kva.example` für `bücher.example` |
| Ein Paperless-API-Token ist erforderlich | Gib das Token ein: Es ist noch keines gespeichert |
| Gib das API-Token erneut ein: Ein gespeichertes Token wird nur an den Paperless-Server gesendet, für den es gespeichert wurde | Gib das Token erneut ein: Die URL nennt ein anderes Schema, einen anderen Host oder Port als die gespeicherte |
| Das Archiv-Konto … existiert nicht | Gib die ID eines vorhandenen Nextcloud-Kontos ein, oder lass das Feld für das Konto von Paperless Sync leer |
| Gib das API-Token eines Superusers von Paperless ein | **Suchkonto anlegen und speichern** braucht eines, aus **Mein Profil** (*My Profile*) eines Superusers in Paperless. Es wird nicht gespeichert |
| Dieses API-Token gehört keinem Superuser von Paperless | Nur ein Superuser von Paperless darf Benutzer hinzufügen: Gib das Token eines solchen ein, oder [lege das Konto von Hand an](configure.de.md#das-konto) |
| Den Benutzer `nextcloud-search` gibt es in Paperless bereits | Speichere die Einstellungen mit dem Token dieses Benutzers, oder lösche den Benutzer in Paperless und versuche es erneut |
| Den Workflow *Nextcloud search: view new documents* gibt es in Paperless bereits | Lösche ihn in Paperless und versuche es erneut, oder schalte **Jedes neue Dokument ansehen lassen** aus |
| Paperless hat das Suchkonto nicht fertig eingerichtet, und … bleibt darin | Lösche in Paperless, was die Meldung nennt, und versuche es dann erneut |

Die [Referenz](reference.de.md#die-routen-der-einstellungen) listet den Code, mit dem die Route der Einstellungen jede Meldung beantwortet, für Skripte, die die Einstellungen speichern.

## Warnungen zum API-Token

Der Test der Verbindung fragt Paperless auch, was das Konto des API-Tokens darf, wie **Verbindung testen und speichern**, `occ paperless_unified_search:setup`, `test` und `check` ihn ausführen. Die Einstellungen zeigen eine Warnung unter dem Token, `occ` eine Zeile mit `Warning:` oder `!`, und die Übersicht der Administrationseinstellungen wiederholt sie bis zum nächsten Test. Keine davon hindert die Einstellungen am Speichern oder die Suche am Funktionieren. Ändere das Konto in Paperless unter **Benutzer & Gruppen** (*Users & Groups*), oder gib das Token eines anderen ein, und teste dann die Verbindung erneut.

Sobald das Konto mehr ansehen darf als zuvor, speichere die Einstellungen erneut, mit demselben Token oder einem anderen: Die Treffer und das Dashboard zeigen es dann sofort, sonst innerhalb von zehn Minuten.

| Die Warnung sagt | Was zu tun ist |
| --- | --- |
| Das API-Token gehört einem Superuser von Paperless | Lege ein eigenes Konto für die Suche an, wie [Einrichten](configure.de.md#ein-paperless-konto-für-die-suche) zeigt, und gib sein Token ein: Wer das Token eines Superusers in die Hände bekommt, kann jedes Dokument ändern und löschen |
| Das API-Token gehört einem Admin von Paperless | Nimm dem Konto **Admin**, oder verwende das Token eines anderen: Ein Admin darf auch die Protokolle und den Status von Paperless lesen |
| Das Konto des API-Tokens darf in Paperless Dokumente hinzufügen, ändern oder löschen | Lass dem Konto nur **Anzeigen** (*View*) für **Dokument** (*Document*), in seinen eigenen Berechtigungen und in denen seiner Gruppen, die ebenso zählen. **Hinzufügen** (*Add*) oder **Ändern** (*Change*) für **Benutzer** (*User*) und **Ändern** für **Gruppe** (*Group*) zählen auch, denn damit kann ein Konto sich selbst mehr geben |
| Das Konto des API-Tokens darf in Paperless keine Korrespondenten ansehen | Gib dem Konto **Anzeigen** für **Korrespondent** (*Correspondent*); bis dahin zeigen die Treffer und das Dashboard keinen Korrespondenten |
| Das Konto des API-Tokens darf in Paperless keine Dokumenttypen ansehen | Gib dem Konto **Anzeigen** für **Dokumenttyp** (*DocumentType*); bis dahin zeigen die Treffer und das Dashboard keinen Typ |
| Das Konto des API-Tokens darf in Paperless keine Tags ansehen | Gib dem Konto **Anzeigen** für **Tag** (*Tag*); bis dahin zeigen die Treffer und das Dashboard keine Tags, und ein Benutzer, den Paperless Sync nur die Dokumente mit bestimmten Tags sehen lässt, sieht gar kein Dokument |
| Das Konto des API-Tokens darf in Paperless einige Korrespondenten, Dokumenttypen oder Tags nicht ansehen | Lass das Konto die ansehen, die einem anderen Benutzer gehören, wie [Einrichten](configure.de.md#die-namen-von-korrespondenten-typen-und-tags) zeigt; die Treffer zeigen ihre Namen innerhalb von zehn Minuten, und der nächste Test der Verbindung warnt nicht mehr |
| Das Konto des API-Tokens darf in Paperless keine Benutzer ansehen | Gib dem Konto **Anzeigen** für **Benutzer** (*User*). Solange Paperless Sync jedem Benutzer die Dokumente gibt, die ihm gehören, braucht die Suche die Benutzernamen, um zu sagen, wessen Dateien für ein Dokument stehen |
| Das Konto des API-Tokens darf in Paperless keine Notizen ansehen | Gib dem Konto **Anzeigen** für **Notiz** (*Note*): Ab Paperless-ngx 3.6.2 zeigt ein Treffer, zu dem nur seine Notiz gepasst hat, etwa bei `notes:transfer`, die Wörter seiner Notiz nur mit ihr |
| Das Konto des API-Tokens darf in Paperless keine Zusatzfelder ansehen | Gib dem Konto **Anzeigen** für **Zusatzfeld** (*CustomField*) oder schalte **Dort auch die Tags, die Archiv-Seriennummer und die Zusatzfelder anzeigen** aus: Nur [der Tab in der Seitenleiste von Dateien](configure.de.md#der-tab-in-der-seitenleiste-von-dateien) braucht sie, und nur, solange das an ist |
| Paperless doesn't say what the account of the API token may do (nur `occ paperless_unified_search:check`, auf Englisch) | Gib dem Konto **Anzeigen** für **UI-Einstellungen** (*UISettings*): Paperless sagt nur einem solchen Konto, was es darf, und ohne das warnen die Einstellungen vor nichts |
| Paperless didn't answer in time, or not as Paperless does, what the account of the API token may do (nur `occ paperless_unified_search:check`, auf Englisch) | Führe die Prüfung erneut aus. Schlägt sie weiter fehl, sieh in das Protokoll von Paperless und eines Proxys davor |

## Paperless in deinem lokalen Netzwerk

Läuft Paperless unter einer Adresse deines lokalen Netzwerks oder unter dem Namen seines Docker-Dienstes, etwa `http://192.168.1.20:8000` oder `http://paperless:8000`, verweigert Nextcloud die Verbindung dorthin, und der Test der Verbindung sagt das. Wähle **Paperless läuft in meinem lokalen Netzwerk** in den Einstellungen und speichere: Nextcloud erlaubt diese Adresse dann für die Anfragen dieser App an die URL der Einstellungen und für nichts anderes. [Einrichten](configure.de.md#paperless-in-deinem-lokalen-netzwerk) hat die Details und sagt, warum `allow_local_remote_servers` in der `config.php` der falsche Weg ist.

Mit dem Schalter folgt Nextcloud keiner Weiterleitung: Eine URL, die weiterleitet, etwa von `http` auf `https`, lässt den Test mit einer eigenen Meldung fehlschlagen. Gib die Adresse ein, auf die sie weiterleitet.

Paperless selbst kann einen solchen Namen ablehnen: Seit Paperless-ngx 3.5 antwortet ein Paperless, das `PAPERLESS_URL` setzt, nur dem Host dieser URL und `localhost`, und der Test schlägt mit *Paperless akzeptiert den Hostnamen seiner Adresse nicht* fehl, sobald Paperless aktualisiert ist. Trage den Namen, unter dem Nextcloud es erreicht, in `PAPERLESS_ALLOWED_HOSTS` von Paperless ein, wie [seine Zeile](#wenn-der-test-der-verbindung-fehlschlägt) sagt.

## Eigene Zertifikate

Nextcloud prüft das Zertifikat jedes HTTPS-Servers, mit dem es sich verbindet. Ein Paperless mit dem Zertifikat einer eigenen Zertifizierungsstelle oder mit einem selbst signierten lässt den Test mit *Nextcloud vertraut dem Zertifikat von Paperless nicht* fehlschlagen. Importiere das Zertifikat der Zertifizierungsstelle, oder das selbst signierte Zertifikat selbst, in die Zertifikate, denen Nextcloud vertraut:

```sh
occ security:certificates:import /path/to/ca.crt
occ security:certificates
```

Der zweite Befehl listet die Zertifikate, die du importiert hast. In Docker muss die Datei zuerst in den Container:

```sh
docker compose cp ca.crt app:/tmp/ca.crt
docker compose exec --user www-data app php occ security:certificates:import /tmp/ca.crt
```

Der Name in der URL muss einer sein, für den das Zertifikat ausgestellt ist: Ein Zertifikat für `paperless.example.com` schlägt für `https://192.168.1.20` fehl. Wechsle nicht auf `http`, um ein Zertifikat zu umgehen, wenn die Verbindung den Rechner verlässt, denn das Token reiste dann unverschlüsselt.

## Hinter einem Reverse Proxy

Ein Proxy vor Paperless, etwa nginx, Traefik, Caddy oder der Tunnel von Cloudflare, antwortet für Paperless, und manche seiner Antworten lassen den Test fehlschlagen:

- **Ein Pfad.** Läuft Paperless unter einem Pfad, etwa `https://example.com/paperless` mit `PAPERLESS_FORCE_SCRIPT_NAME=/paperless`, braucht die URL der Einstellungen diesen Pfad; die App hängt `/api/documents/` daran. Ohne ihn schlägt der Test mit HTTP 404 fehl.
- **Eine Anmeldung vor Paperless**, etwa die Forward-Authentifizierung von Authelia oder Authentik, antwortet mit ihrer Anmeldeseite oder einer Weiterleitung dorthin: *Diese URL antwortet, aber nicht wie Paperless-ngx*, oder, mit **Paperless läuft in meinem lokalen Netzwerk**, *Diese URL leitet an eine andere Adresse weiter*. Lass den Proxy den Pfad `/api/` ohne seine Anmeldung an Paperless weitergeben, denn das Token authentifiziert jede Anfrage, oder lass Nextcloud Paperless hinter dem Proxy erreichen, unter seiner Adresse im lokalen Netzwerk, mit **Paperless läuft in meinem lokalen Netzwerk**.
- **Basic-Authentifizierung** im Proxy, etwa `auth_basic` von nginx, beantwortet eine Anfrage, die statt seiner eigenen Anmeldung das Token trägt, mit HTTP 401: *Paperless hat das API-Token abgelehnt (HTTP 401)*, mit einem Token, das funktioniert. Lass den Proxy den Pfad `/api/` ohne sie an Paperless weitergeben.
- **Der Header `Authorization`.** Das Token reist darin, als `Authorization: Token …`. Ein Proxy, der den Header verwirft oder durch einen eigenen ersetzt, lässt Paperless ein richtiges Token mit HTTP 401 ablehnen.
- **Eine Firewall oder ein Schutz gegen Bots**, etwa die Challenge-Seite von Cloudflare, antwortet mit HTTP 403 oder einer eigenen Seite: *Paperless hat das API-Token abgelehnt (HTTP 403)* mit einem Token, das im Browser funktioniert, oder *nicht wie Paperless-ngx*. Lass die Anfragen des Nextcloud-Servers durch, deren `User-Agent` mit `Nextcloud-Paperless-Unified-Search/` beginnt.
- **Eine Weiterleitung** auf ein anderes Schema, einen anderen Host oder Port, etwa von `http` auf `https` oder auf einen anderen Namen: Nextcloud folgt ihr, lässt aber das Token weg, damit das Token nie einen Server erreicht, für den es nicht eingegeben wurde, und Paperless lehnt die Anfrage ohne es ab: *Paperless hat das API-Token abgelehnt*. Mit **Paperless läuft in meinem lokalen Netzwerk** folgt Nextcloud keiner Weiterleitung, und der Test sagt *Diese URL leitet an eine andere Adresse weiter*. So oder so: Gib die Adresse ein, auf die der Proxy weiterleitet. Eine Weiterleitung innerhalb desselben Servers, etwa auf den Pfad mit einem Schrägstrich am Ende, behält das Token.

Das Protokoll des Proxys zeigt jede Anfrage der App mit diesem `User-Agent` und der Version der App.

## Der Index von Paperless

Paperless findet Dokumente in einem Index ihrer Wörter, den es neben seiner Datenbank führt. Nach einer Wiederherstellung, einem Umzug oder einem Absturz von Paperless kann dem Index ein Dokument fehlen, oder er enthält noch die Wörter seines alten Textes: Die Suche von Paperless selbst übersieht es dann ebenfalls, und ebenso die Suche von Nextcloud. Bau ihn neu auf:

```sh
docker compose exec webserver document_index reindex
```

`webserver` ist der Dienst von Paperless in seiner `compose.yaml`; ohne Docker führst du `python3 manage.py document_index reindex` im Ordner `src` von Paperless aus. Ein großes Archiv braucht eine Weile, und Paperless findet weniger, bis es fertig ist.

## Probleme der Suche

Das Ende der Einstellungen zählt die Probleme der Suche und listet die letzten 20 davon, die neuesten zuerst. Es zeigt *Kein Problem aufgezeichnet*, bis eine Suche fehlschlägt oder eine Anfrage ihren zweiten Versuch braucht. **Verlauf leeren** und **Verbindung trennen** löschen den Verlauf; das Speichern der Einstellungen behält ihn.

| Zeile | Was sie zeigt |
| --- | --- |
| **Aufgezeichnet seit** | Wann der Verlauf begann: das erste Problem, nachdem er zuletzt geleert wurde |
| **Fehlgeschlagene Suchen** | Wie viele Suchen keine Paperless-Dokumente gezeigt haben, weil eine Anfrage fehlgeschlagen ist, auch die, die die Liste nicht mehr enthält |
| **Erst im zweiten Versuch beantwortet** | Wie viele Anfragen an Paperless fehlgeschlagen sind, bevor sie es erreicht haben, und ihre Antwort im zweiten Versuch bekommen haben: Die Benutzer haben die Dokumente gesehen, einen Moment später |
| **Letzte fehlgeschlagene Suche** | Wann zuletzt eine Suche fehlgeschlagen ist |
| **Suchen funktionieren wieder seit** | Wann die erste Suche nach dem letzten Fehler funktioniert hat, oder *Seitdem hat keine Suche funktioniert*, solange Paperless noch nicht erreichbar ist |

| Spalte | Was sie zeigt |
| --- | --- |
| **Zeitpunkt** | Wann das Problem aufgetreten ist, in der Zeitzone und im Format deines Kontos |
| **Ereignis** | *Suche fehlgeschlagen*: Der Benutzer hat keine Paperless-Dokumente gesehen. *Zweiter Versuch beantwortet*: Der erste Versuch ist fehlgeschlagen, bevor er Paperless erreicht hat, der zweite hat die Antwort bekommen |
| **Schritt** | *Anfrage an Paperless*: Die Anfrage an Paperless ist fehlgeschlagen. *Suche nach den Dateien in Nextcloud*: Paperless hat geantwortet, aber das Finden der Dateien seiner Dokumente in Nextcloud ist fehlgeschlagen |
| **Fehler** | Was fehlgeschlagen ist und was zu tun ist, wie es [der Test der Verbindung](#wenn-der-test-der-verbindung-fehlschlägt) sagt. Darunter, für einen Fehlerbericht, der Fehler selbst, etwa `ConnectException: cURL error 6: Could not resolve host`, ohne das Token und den Begriff |
| **Dauer** | Wie lange die Suche bis zum Fehler gedauert hat, oder der erste Versuch, bevor der zweite beantwortet wurde |

Etwa 6.000 ms heißen, dass keiner der beiden Versuche innerhalb von 3 Sekunden eine Verbindung bekommen hat, etwa 10.000 ms, dass Paperless die Verbindung angenommen, aber nicht geantwortet hat, und ein paar Millisekunden, dass der Name des Hosts sich nicht auflösen ließ.

Eine Anfrage, die Paperless ablehnt, während sie noch getippt wird, und eine Seite nach dem letzten Treffer sind keine Probleme und erscheinen nicht. Während eines Ausfalls werden die Probleme einer Art höchstens einmal in 30 Sekunden geschrieben, die dazwischen trotzdem gezählt. Die Fehler der Spalte *Fehler* sind die [des Tests der Verbindung](#wenn-der-test-der-verbindung-fehlschlägt); zum Beispiel:

| Der Fehler sagt | Was fehlgeschlagen ist |
| --- | --- |
| `cURL error 6: Could not resolve host` | Der Name des Hosts der URL lässt sich auf dem Nextcloud-Server nicht auflösen |
| `cURL error 7: Failed to connect` | Nichts nimmt an der Adresse und dem Port Verbindungen an |
| `cURL error 28: Connection timed out` | Keine Verbindung innerhalb von 3 Sekunden, auch nicht im zweiten Versuch |
| `cURL error 28: Operation timed out` | Keine Antwort innerhalb von 10 Sekunden: Paperless ist ausgelastet, etwa während es Dokumente verarbeitet oder seinen Index neu aufbaut |
| `cURL error 60: SSL certificate problem` | Nextcloud vertraut dem Zertifikat nicht: [Importiere es](#eigene-zertifikate) |
| `Paperless returned HTTP 401` | Das Token ist nicht mehr gültig: Lege eines an und gib es ein |

## Die Suche ist langsam

Eine Seite mit Treffern wartet auf Paperless, und die meiste Zeit durchsucht Paperless seinen Index. Während es viele Dokumente verarbeitet oder seinen Index neu aufbaut, antwortet es langsamer. Die App begrenzt das Warten:

- Sie verbindet sich innerhalb von 3 Sekunden und wartet bis zu 10 Sekunden auf jede Antwort.
- Um eine Seite mit Treffern zu füllen, geht sie bis zu 4 Seiten mit 25 Dokumenten von Paperless durch, oder bis zu 20, solange sie noch keinen Treffer gefunden hat, und fragt nach 3 Sekunden keine weitere an.
- Eine Anfrage, die vergeblich gewartet hat, bekommt keinen zweiten Versuch, also kostet ein hängendes Paperless jede Suche höchstens eine Wartezeit.
- Nach einer Anfrage, die gar keine Antwort bekommen hat, ruht die Suche 30 Sekunden lang: Sie zeigt keine Paperless-Dokumente und fragt Paperless nicht, damit ein ausgefallenes Paperless nicht ganz Nextcloud verlangsamt. Der Fehler, mit dem die Ruhe begann, steht unter [Probleme der Suche](#probleme-der-suche). **Verbindung testen und speichern** oder `occ paperless_unified_search:test` beendet die Ruhe sofort, wenn Paperless antwortet.

Such zum Vergleich in Paperless selbst: Ist es dort auch langsam, gib Paperless mehr Arbeitsspeicher oder einen schnelleren Datenträger. Ist es dort schnell, sieh dir das Netzwerk zwischen den beiden Servern an und die *Probleme der Suche*.

## Um Hilfe bitten

Hilft nichts davon, frag in den [Diskussionen](https://github.com/Dennis-Otto/paperless-unified-search/discussions) oder melde einen Fehler mit der Vorlage der [Issues](https://github.com/Dennis-Otto/paperless-unified-search/issues/new/choose), gern auf Englisch. Nenne die Version der App, von Nextcloud und von Paperless-ngx, ob die Suche mit *Verbundene Dienste durchsuchen* oder immer läuft, welcher Schritt [der sechs Fragen](#keine-paperless-dokumente-in-der-suche) fehlgeschlagen ist, und die Zeilen der *Probleme der Suche* und des Protokolls von Nextcloud. Veröffentliche nie das API-Token, private Adressen oder den Inhalt von Dokumenten.
