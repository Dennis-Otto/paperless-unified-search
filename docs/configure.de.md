---
description: "Paperless Unified Search mit Paperless-ngx verbinden: ein Paperless-Konto, das nur ansehen darf, und sein API-Token, die Einstellungen, Paperless im lokalen Netzwerk und das nur lesend geteilte Archiv."
---

# Einrichten

Drei Dinge lassen Paperless-Dokumente in der Suche von Nextcloud erscheinen: ein Paperless-Konto, das sie ansehen darf und dessen API-Token in die Einstellungen der App kommt; die Dokumente als Dateien eines Nextcloud-Kontos, des Archiv-Kontos; und Freigaben dieses Archivs für die Benutzer, die sie finden dürfen. Diese Seite richtet alle drei ein, sobald die App [installiert](install.de.md) ist.

<picture>
  <source media="(prefers-color-scheme: dark)" srcset="images/diagrams/setting-up-the-search.de.dark.svg">
  <img src="images/diagrams/setting-up-the-search.de.svg" alt="Die Suche einrichten: Installiere die App. Gib in den Administrationseinstellungen von Nextcloud die URL und das Archiv-Konto ein, und wähle Paperless läuft in meinem lokalen Netzwerk, wenn Nextcloud Paperless unter einer solchen Adresse erreicht. Verbinde dann ein Paperless-Konto, das nur lesen darf: Lass die Einstellungen es mit dem Token eines Superusers von Paperless anlegen, das nicht gespeichert wird, mit Suchkonto anlegen und speichern; oder lege das Konto und sein API-Token in Paperless-ngx an, gib das Token ein und wähle Verbindung testen und speichern. Antwortet Paperless, sind die Einstellungen gespeichert; sonst wird nichts gespeichert, und die Meldung sagt, was zu korrigieren ist. Das Archiv-Konto teilt sein Archiv nur lesend mit den Benutzern, die seine Dokumente finden dürfen, und sie finden sie unter Paperless-Dokumente in der Suche von Nextcloud, mit eingeschaltetem Verbundene Dienste durchsuchen.">
</picture>

<div class="pus-animation" markdown>
<div class="pus-animation__light" markdown="span">![Wohin die Einrichtung führt, in den Einstellungen der App: Suche ausprobieren listet die drei Dokumente auf, die Paperless für invoice findet, jedes für jamie sichtbar. Dann die Einrichtung von Anfang an, im leeren Formular: Die URL http://paperless.lan:8080 wird getippt, Paperless läuft in meinem lokalen Netzwerk wird ausgewählt, das API-Token wird eingefügt und erscheint als Punkte, und das Archiv-Konto paperless wird getippt. Verbindung testen und speichern antwortet Connection successful. Settings saved. Zuletzt listet Suche ausprobieren für invoice als Benutzer jamie die Stromrechnung, die Verlängerung der Hausratversicherung und die Internetrechnung auf.](images/setup.gif)</div>
<div class="pus-animation__dark" markdown="span">![Wohin die Einrichtung führt, in den Einstellungen der App: Suche ausprobieren listet die drei Dokumente auf, die Paperless für invoice findet, jedes für jamie sichtbar. Dann die Einrichtung von Anfang an, im leeren Formular: Die URL http://paperless.lan:8080 wird getippt, Paperless läuft in meinem lokalen Netzwerk wird ausgewählt, das API-Token wird eingefügt und erscheint als Punkte, und das Archiv-Konto paperless wird getippt. Verbindung testen und speichern antwortet Connection successful. Settings saved. Zuletzt listet Suche ausprobieren für invoice als Benutzer jamie die Stromrechnung, die Verlängerung der Hausratversicherung und die Internetrechnung auf.](images/setup-dark.gif)</div>
</div>

<p class="pus-animation__caption">Die Einstellungen der App, vom leeren Formular bis zur ersten Suche. Die Abschnitte unten erklären jeden Schritt.</p>

## So funktioniert es

<picture>
  <source media="(prefers-color-scheme: dark)" srcset="images/diagrams/how-a-search-finds-its-documents.de.dark.svg">
  <img src="images/diagrams/how-a-search-finds-its-documents.de.svg" alt="Wie eine Suche ihre Dokumente findet: Die Suche von Nextcloud schickt den Begriff, etwa Rechnung, an Paperless Unified Search, das den OCR-Text in Paperless-ngx durchsucht. Paperless antwortet mit den passenden Dokumenten, etwa Dokument 412. Die App sucht unter den Dateien, die der suchende Benutzer öffnen kann, eine Datei des Archiv-Kontos mit der Kennung [P412] im Namen. Mit einer solchen Datei ist Dokument 412 ein Treffer, der die Datei in Nextcloud öffnet; ohne sie bleibt es weg.">
</picture>

1. Die Suche von Nextcloud gibt den Begriff an die App, die Paperless-ngx nach den passenden Dokumenten fragt.
2. Paperless antwortet aus seinem eigenen OCR- und Volltextindex, nur mit dem, was ein Treffer zeigt: nicht dem ganzen Text eines Dokuments, nur dem Ausschnitt um den Begriff.
3. Zu jedem Dokument sucht die App eine Datei des Archiv-Kontos, deren Name seine Kennung `[P<ID>]` enthält, etwa `[P123]`. Das Archiv-Konto ist das, dem die synchronisierten Dateien gehören: das Konto von Paperless Sync oder das der Einstellungen.
4. Ein Dokument erscheint nur, wenn der Benutzer diese Datei öffnen kann und nur lesen darf: als das Archiv-Konto selbst oder über eine Freigabe nur zum Lesen. Eine Datei eines anderen Kontos mit der Kennung im Namen steht für kein Dokument. Ebenso wenig steht eine dafür, die der Benutzer ändern darf, oder eine in einem Ordner, in den er Dateien legen darf: Er könnte ihr die Kennung gegeben haben.
5. Hinter den Dokumenten, die die Wörter des Begriffs enthalten, kommen mit Paperless-ngx 3 die, die sie in längeren Wörtern haben, etwa *Zahnarztrechnung* bei `Rechnung Zahnarzt`, wie [Wörter in längeren Wörtern](usage.de.md#wörter-in-längeren-wörtern) beschreibt. Stehen Dokumente vorn, die der Benutzer nicht öffnen kann, fragt die App Paperless nach weiteren Seiten mit 25 Dokumenten, bis zu vier je Suche, oder bis zu zwanzig, solange sie noch keinen Treffer gefunden hat. **Weitere Ergebnisse laden** folgt nur, wenn ein weiterer Treffer wartet, den der Benutzer öffnen darf, also verraten die Treffer nichts über die Dokumente anderer.
6. Jeder Treffer zeigt die Vorschau seiner Datei oder das Symbol ihres Typs und unter seinem Titel das Datum des Dokuments in der Sprache des Benutzers, seinen Korrespondenten, seinen Typ, bis zu zwei seiner Tags und die Wörter um den Begriff, zuerst die, die sagen, warum es ein Treffer ist, wie [Was ein Treffer zeigt](usage.de.md#was-ein-treffer-zeigt) beschreibt.
7. Ein Klick auf einen Treffer öffnet die Datei in Nextcloud, nicht in Paperless: im Viewer des Browsers oder in den Viewern der offiziellen Apps für iOS und Android.

Wer Dokument 412 sieht, wenn `paperless` das Archiv-Konto ist und sein Archiv nur lesend mit `jamie` und mit Schreibrecht mit `alex` geteilt hat:

<picture>
  <source media="(prefers-color-scheme: dark)" srcset="images/diagrams/who-sees-document-412.de.dark.svg">
  <img src="images/diagrams/who-sees-document-412.de.svg" alt="Wer Dokument 412 sieht: Dem Archiv-Konto paperless gehört die Datei Rechnung [P412].pdf, und es sieht Dokument 412. Es teilt die Datei nur lesend mit jamie, und jamie sieht Dokument 412 ebenfalls. Es teilt die Datei mit alex mit Schreibrecht, also könnte alex sie so benannt haben und sieht kein Dokument. sam hat eine eigene Datei namens Kopie [P412].pdf; sie ist keine Datei des Archiv-Kontos, also sieht sam kein Dokument.">
</picture>

Diese App synchronisiert selbst keine Dokumente. Das macht die Begleit-App [Paperless Sync](https://github.com/Dennis-Otto/paperless-sync), und [jede andere Synchronisierung](#funktioniert-mit-jeder-synchronisierung), die die Kennung in die Dateinamen schreibt, funktioniert ebenso.

## Ein Paperless-Konto für die Suche

Die Suche fragt Paperless mit dem API-Token eines Paperless-Kontos, und Paperless antwortet mit den Dokumenten, die dieses Konto ansehen darf, und keinen anderen. Das Konto setzt also die Grenze dessen, was irgendjemand in Nextcloud finden kann: Ein Dokument, das es nicht ansehen kann, erscheint nie, wer auch immer sucht. Gib der Suche ein eigenes Paperless-Konto, das nur Dokumente ansehen darf, damit ein Token, das in falsche Hände gerät, nichts ändern kann. Die Einstellungen richten es mit einem Klick ein, oder vier Schritte in Paperless tun es, die die Bilder in Paperless-ngx 3 zeigen.

### Mit einem Klick

Öffne unter dem Token **Noch kein Token? Lege das Suchkonto in Paperless an**, gib das API-Token eines Superusers von Paperless ein und wähle **Suchkonto anlegen und speichern**. Die Einstellungen legen dann in Paperless den Benutzer `nextcloud-search` an, der weder **Superuser** noch **Admin** ist und nur Dokumente, Korrespondenten, Dokumenttypen, Tags, Notizen, Benutzer und seine UI-Einstellungen ansehen darf, mit einem zufälligen Passwort, das niemand erfährt; holen sein API-Token; und speichern damit die Einstellungen, zusammen mit der URL, dem Archiv-Konto und den Schaltern des Formulars, sobald der Test der Verbindung gelingt. Das Token des Superusers richtet nur das Konto ein: Es wird nie gespeichert, protokolliert oder an den Browser zurückgegeben, und es geht nur an die Paperless-URL des Formulars, ohne Weiterleitungen ([Entscheidung 0012](decisions/0012-create-the-search-account-with-a-one-time-superuser-token.md)). Wie beim Speichern fragt Nextcloud nach deinem Passwort, wenn du es in den letzten 30 Minuten nicht bestätigt hast.

Zwei Wahlen, beide anfangs an, sagen, was sich in Paperless sonst ändert. Jede fügt nur das Konto hinzu: Wer etwas ansehen oder ändern darf, behält das.

- **Jedes neue Dokument ansehen lassen** fügt den Workflow *Nextcloud search: view new documents* hinzu, mit dem Auslöser *Dokument hinzugefügt* (*Document Added*) und einer Aktion *Zuordnung* (*Assignment*), die dem Konto die Berechtigung zum Ansehen gibt, wie unter [Seine Dokumente](#seine-dokumente).
- **Alles ansehen lassen, was Paperless hat** fügt das Konto zur Berechtigung zum Ansehen jedes Dokuments, Korrespondenten, Dokumenttyps und Tags von Paperless hinzu, wie es der Massenbearbeiter mit eingeschaltetem **Mit bestehenden Berechtigungen zusammenführen** (*Merge with existing permissions*) tut.

Gut zu wissen:

- **Was Paperless schon hat, bleibt, wie es ist.** Hat es einen Benutzer `nextcloud-search`, speichere die Einstellungen mit dessen Token, oder lösche den Benutzer in Paperless und versuche es erneut. Dasselbe gilt für einen Workflow *Nextcloud search: view new documents*, etwa den einer früheren Einrichtung, deren Benutzer du gelöscht hast: Lösche auch ihn, oder schalte **Jedes neue Dokument ansehen lassen** aus. Die Einrichtung hält an, bevor sie etwas ändert.
- **Eine Einrichtung, die auf halbem Weg scheitert,** entfernt den Benutzer und den Workflow wieder, damit ein zweiter Versuch von vorn beginnt. Lehnt Paperless auch das ab, nennt die Meldung, was bleibt.
- **Neue Korrespondenten, Typen und Tags,** die jemand später in der Weboberfläche von Paperless anlegt, brauchen das Konto weiterhin in den **Standard-Anzeigeberechtigungen** (*Default View Permissions*) dieser Person, wie [unten](#die-namen-von-korrespondenten-typen-und-tags) steht.
- **Gleich nach der Einrichtung** findet eine Suche für einige Sekunden womöglich ein paar Dokumente weniger, bis Paperless die neuen Berechtigungen im Index seiner Suche hat.
- **Ein großes Archiv braucht Minuten,** denn Paperless ändert die Berechtigungen jedes Dokuments, bevor es antwortet, länger, als ein Reverse Proxy vor Nextcloud von Haus aus wartet (60 Sekunden bei nginx). Die Seite zeigt dann einen Netzwerkfehler, während die Einrichtung weiterläuft: Lade sie neu, bevor du es erneut versuchst, denn das Konto gibt es dann womöglich schon. Nimm für Zehntausende Dokumente `occ paperless_unified_search:setup --create-account`, das kein Proxy abbricht ([Die App einrichten](reference.de.md#die-app-einrichten)), oder erhöhe die Wartezeit des Proxys.
- **Paperless-ngx 2 mit SQLite,** seiner Standard-Datenbank, kann eine Änderung ablehnen, während es noch die Dokumente der vorigen aktualisiert. Die Einrichtung nimmt diese Änderung dann nach einer Pause erneut vor, bis zu fünfmal innerhalb einer Viertelminute.

Die Schritte unten richten dasselbe Konto von Hand ein, für Administratoren, die das Token eines Superusers lieber nicht in Nextcloud eingeben.

### Das Konto

Öffne als Administrator von Paperless **Benutzer & Gruppen** (*Users & Groups*) und füge einen Benutzer hinzu, etwa `nextcloud`, der weder **Superuser** noch **Admin** (*staff*) ist. Gib ihm unter **Berechtigungen** (*Permissions*) **Anzeigen** (*View*) für **Dokument** (*Document*), **Korrespondent** (*Correspondent*), **Dokumenttyp** (*DocumentType*), **Tag** (*Tag*), **Notiz** (*Note*) und **UI-Einstellungen** (*UISettings*) und nichts anderes, wie das Bild bei Schritt 1 der *Konfiguration* weiter unten zeigt. Wenn [Paperless Sync jedem Benutzer die Dokumente gibt, die ihm gehören](troubleshooting.de.md#paperless-sync-gibt-jedem-benutzer-ein-eigenes-archiv), gib ihm auch **Anzeigen** für **Benutzer** (*User*). [Was jede Berechtigung der Suche gibt](#was-jede-berechtigung-der-suche-gibt) sagt, was jede von ihnen bewirkt.

Die Suche liest nichts anderes:

- von jedem Dokument, das zu einem Begriff passt, seine ID, seinen Titel, sein Datum, die IDs seines Korrespondenten, seines Typs, seiner Tags und seines Eigentümers und den Ausschnitt um den Begriff, oder die Wörter der Notiz, die gepasst hat;
- die Namen dieser Korrespondenten, Typen und Tags, die die Treffer zeigen;
- beim Test der Verbindung, was das Konto darf, was Paperless nur einem Konto sagt, das seine UI-Einstellungen ansehen darf;
- mit **Anzeigen** für **Benutzer** die Liste der Benutzer von Paperless, von denen sie nur die ID und den Benutzernamen behält.

### Seine Dokumente

Paperless lässt einen Benutzer seine eigenen Dokumente ansehen, die ohne Eigentümer und die, deren Berechtigungen dem Benutzer oder einer seiner Gruppen das Ansehen erlauben. Dokumente eines anderen Eigentümers, etwa jedes Dokument, das ein Administrator hochlädt, brauchen die Berechtigung zum Ansehen für das Konto oder für eine Gruppe, in der es ist:

- **Neue Dokumente:** Öffne **Arbeitsabläufe** (*Workflows*) und füge einen Workflow hinzu mit dem Auslöser *Dokument hinzugefügt* (*Document Added*) und einer Aktion *Zuordnung* (*Assignment*), die das Konto oder seine Gruppe unter **Anzeigeberechtigungen zuweisen** (*Assign view permissions*) nennt. Paperless lässt das Konto dann jedes Dokument ansehen, sobald es das Dokument hinzufügt.
- **Die Dokumente, die Paperless schon hat:** Wähle sie in der Liste der Dokumente aus und gib dem Konto mit der Massenbearbeitung unter **Berechtigungen** (*Permissions*) die Berechtigung, sie anzusehen, mit eingeschaltetem **Mit bestehenden Berechtigungen zusammenführen** (*Merge with existing permissions*), das die Berechtigungen behält, die sie schon haben.

<figure markdown="span">
  ![Der Dialog Edit workflow von Paperless-ngx: der Workflow Let the Nextcloud search view new documents, eingeschaltet, mit dem Auslöser Document Added und der Aktion Assignment, deren Assign view permissions den Benutzer nextcloud nennen](https://github.com/Dennis-Otto/paperless-unified-search/raw/main/screenshots/15-paperless-workflow.png#only-light){ width="360" }
  ![Der Dialog Edit workflow von Paperless-ngx: der Workflow Let the Nextcloud search view new documents, eingeschaltet, mit dem Auslöser Document Added und der Aktion Assignment, deren Assign view permissions den Benutzer nextcloud nennen](https://github.com/Dennis-Otto/paperless-unified-search/raw/main/screenshots/15-paperless-workflow-dark.png#only-dark){ width="360" }
  <figcaption>Ein Workflow, der das Konto jedes neue Dokument ansehen lässt</figcaption>
</figure>

### Die Namen von Korrespondenten, Typen und Tags

Die Berechtigung, Korrespondenten, Dokumenttypen und Tags anzusehen, wirkt wie die für Dokumente: Das Konto sieht die Namen derer, die ihm gehören, die keinen Eigentümer haben, und derer, die es ansehen darf. Wer einen Korrespondenten, einen Typ oder einen Tag in der Weboberfläche von Paperless anlegt, dem gehört er. Bis das Konto sie ansehen darf, zeigen die Treffer und das Dashboard also keinen Korrespondenten, keinen Typ und keinen Tag. Die Einstellungen warnen davor, wenn die neuesten Dokumente einen nennen, den das Konto nicht sehen kann:

- **Die Korrespondenten, Typen und Tags, die Paperless schon hat:** Öffne **Korrespondenten** (*Correspondents*), wähle alle aus, dann **Berechtigungen** (*Permissions*), füge das Konto unter **Anzeigen** (*View*), **Benutzer** (*Users*) hinzu und wähle **Bestätigen** (*Confirm*) mit eingeschaltetem **Mit bestehenden Berechtigungen zusammenführen** (*Merge with existing permissions*). Mach dann dasselbe unter **Dokumenttypen** (*Document types*) und **Tags** (*Tags*).
- **Neue:** Jeder Administrator von Paperless fügt das Konto unter **Einstellungen** (*Settings*), **Berechtigungen** (*Permissions*), **Standard-Anzeigeberechtigungen** (*Default View Permissions*), **Benutzer** (*Users*) hinzu. Paperless lässt es dann jeden Korrespondenten, jeden Typ und jeden Tag ansehen, den er in der Weboberfläche anlegt.

<figure markdown="span">
  ![Der Dialog Set permissions von Paperless-ngx für alle ausgewählten Korrespondenten: kein Eigentümer, View für den Benutzer nextcloud, kein Edit, und Merge with existing permissions eingeschaltet](https://github.com/Dennis-Otto/paperless-unified-search/raw/main/screenshots/16-paperless-names.png#only-light){ width="360" }
  ![Der Dialog Set permissions von Paperless-ngx für alle ausgewählten Korrespondenten: kein Eigentümer, View für den Benutzer nextcloud, kein Edit, und Merge with existing permissions eingeschaltet](https://github.com/Dennis-Otto/paperless-unified-search/raw/main/screenshots/16-paperless-names-dark.png#only-dark){ width="360" }
  <figcaption>Die Korrespondenten, die Paperless schon hat, zum Ansehen für das Konto</figcaption>
</figure>

### Sein Token

Melde dich als das Konto bei Paperless an, öffne **Mein Profil** (*My Profile*) im Menü des Kontos und lege das Token mit dem Knopf neben **API-Authentifizierungstoken** (*API Auth Token*) an; der Knopf davor kopiert das Token. Ein Administrator von Paperless kann es auch in der Django-Verwaltung von Paperless unter `/admin/` bei *Auth Token* für das Konto anlegen.

<figure markdown="span">
  ![Der Dialog Edit Profile des Kontos nextcloud in Paperless-ngx: sein API Auth Token, mit den Knöpfen, die es kopieren und ein neues anlegen](https://github.com/Dennis-Otto/paperless-unified-search/raw/main/screenshots/17-paperless-token.png#only-light){ width="360" }
  ![Der Dialog Edit Profile des Kontos nextcloud in Paperless-ngx: sein API Auth Token, mit den Knöpfen, die es kopieren und ein neues anlegen](https://github.com/Dennis-Otto/paperless-unified-search/raw/main/screenshots/17-paperless-token-dark.png#only-dark){ width="360" }
  <figcaption>Das API-Token des Kontos, in Mein Profil</figcaption>
</figure>

### Was jede Berechtigung der Suche gibt

| Berechtigung des Kontos | Was die Suche damit tut | Ohne sie |
| --- | --- | --- |
| **Anzeigen** für **Dokument** | Findet die Dokumente, die das Konto ansehen darf, mit den Worten um den Begriff, auch die, deren Notiz den Begriff hat, etwa `notes:transfer` | Paperless lehnt das Token ab, und der Test der Verbindung schlägt fehl |
| **Anzeigen** für **Korrespondent** | Zeigt den Korrespondenten jedes Treffers und jedes Dokuments im Dashboard, wenn das Konto diesen Korrespondenten ansehen darf | Kein Korrespondent in den Treffern und im Dashboard, und die Einstellungen warnen |
| **Anzeigen** für **Dokumenttyp** | Zeigt den Typ jedes Treffers und jedes Dokuments im Dashboard, wenn das Konto diesen Typ ansehen darf | Kein Typ in den Treffern und im Dashboard, und die Einstellungen warnen |
| **Anzeigen** für **Tag** | Zeigt bis zu zwei Tags jedes Treffers und jedes Dokuments im Dashboard, von denen, die das Konto ansehen darf, nie den Tag des Posteingangs | Keine Tags in den Treffern und im Dashboard, und die Einstellungen warnen |
| **Anzeigen** für **Benutzer** (*User*) | Sagt, wessen Dateien für ein Dokument stehen, solange Paperless Sync jedem Benutzer die Dokumente gibt, die ihm gehören ([Entscheidung 0013](decisions/0013-trust-the-files-of-each-owner.md)); nennt, wer die Notizen im Tab geschrieben hat | Die Suche zeigt nur die Dateien des Archiv-Kontos, und die Einstellungen warnen, solange Paperless Sync jedem Eigentümer ein Archiv gibt; Notizen ohne ihre Verfasser |
| **Anzeigen** für **UI-Einstellungen** | Lässt den Test der Verbindung Paperless fragen, was das Konto darf, für die Warnungen zum Token | Gar keine Warnungen, und `occ paperless_unified_search:check` sagt, dass Paperless es nicht verrät |
| **Anzeigen** für **Notiz** (*Note*) | Zeigt die Wörter der Notiz eines Treffers, zu dem nur seine Notiz gepasst hat, etwa bei `notes:transfer`: Paperless-ngx 3.6.2 und neuer schicken sie nur mit ihr. Die Notizen im [Tab](#der-tab-in-der-seitenleiste-von-dateien), sobald du ihn sie zeigen lässt | Ab Paperless-ngx 3.6.2 zeigt sich ein solcher Treffer ohne die Wörter seiner Notiz, der Tab zeigt keine Notizen, und die Einstellungen warnen |
| **Anzeigen** für **Zusatzfeld** (*CustomField*) | Nennt die Zusatzfelder eines Dokuments im [Tab in der Seitenleiste von Dateien](#der-tab-in-der-seitenleiste-von-dateien), sobald du den Tab alles zeigen lässt; die Suche selbst braucht sie für nichts | Keine Zusatzfelder im Tab, und die Einstellungen warnen, solange der Tab alles zeigt |
| **Hinzufügen**, **Ändern** oder **Löschen** | Nichts: Die Suche liest nur | Es fehlt nichts. Die Einstellungen warnen vor jeder für Dokumente und davor, Benutzer hinzuzufügen oder zu ändern und Gruppen zu ändern, womit ein Konto sich die anderen selbst geben kann |

Die Vertragstests prüfen diese Tabelle jede Woche und in jedem Pull Request, der die App ändert, gegen echtes Paperless-ngx 2.20 und 3.x, zusammen mit dem Workflow und den Berechtigungen der Schritte oben.

Um zu sehen, was die Suche höchstens finden kann, melde dich als das Konto bei Paperless an und suche dort: Die Suche von Nextcloud findet dieselben Dokumente, von denen jeder Benutzer dann die sieht, deren Dateien er öffnen kann. Ein Token eines Superusers funktioniert auch, aber wer es in die Hände bekommt, kann auch jedes Dokument ändern und löschen: Ein Konto, das nur ansehen darf, ist die sicherere Wahl. Der Test der Verbindung sagt es dir: Die Einstellungen warnen unter dem Token vor einem Konto, das ein Superuser oder ein Admin ist oder Dokumente hinzufügen, ändern oder löschen darf, und vor einem, das keine Korrespondenten, Dokumenttypen, Tags oder Notizen ansehen darf oder nicht die der neuesten Dokumente, die einem anderen Benutzer gehören, und die [Fehlerbehebung](troubleshooting.de.md#warnungen-zum-api-token) sagt, was bei jeder Warnung zu tun ist.

## Konfiguration

Die Einstellungen können das Paperless-Konto der Schritte 1 und 2 selbst anlegen: Öffne unter dem Token **Noch kein Token? Lege das Suchkonto in Paperless an**, gib das API-Token eines Superusers von Paperless ein, das nur dazu dient und nie gespeichert wird, und wähle **Suchkonto anlegen und speichern** statt Schritt 11. [Mit einem Klick](configure.de.md#mit-einem-klick) sagt, was es in Paperless ändert.

1. Lege ein eigenes Paperless-Konto an, weder **Superuser** noch **Admin**, das nur ansehen darf: Gib ihm **Anzeigen** (*View*) für **Dokument** (*Document*), **Korrespondent** (*Correspondent*), **Dokumenttyp** (*DocumentType*), **Tag** (*Tag*), **Notiz** (*Note*) und **UI-Einstellungen** (*UISettings*), und auch für **Benutzer** (*User*), wenn Paperless Sync jedem Benutzer die Dokumente gibt, die ihm gehören. [Was jede Berechtigung der Suche gibt](configure.de.md#was-jede-berechtigung-der-suche-gibt) erklärt jede. Lass es auch die Dokumente, Korrespondenten, Typen und Tags ansehen, die einem anderen Benutzer gehören, etwa einem Administrator, der sie anlegt; [Ein Paperless-Konto für die Suche](configure.de.md#ein-paperless-konto-für-die-suche) zeigt jeden Schritt in Paperless, mit einem Workflow, der es für jedes neue Dokument erledigt.

    <picture>
      <source media="(prefers-color-scheme: dark)" srcset="https://github.com/Dennis-Otto/paperless-unified-search/raw/main/screenshots/14-paperless-account-dark.png">
      <img alt="Der Dialog Edit user account von Paperless-ngx für den Benutzer nextcloud: aktiv, weder Admin noch Superuser, in keiner Gruppe, und in der Tabelle der Berechtigungen nur View für Document, Correspondent, DocumentType, Tag, Note und UISettings" src="https://github.com/Dennis-Otto/paperless-unified-search/raw/main/screenshots/14-paperless-account.png" width="360">
    </picture>

2. Lege ein API-Token für dieses Konto an, in **Mein Profil** (*My Profile*) von Paperless, angemeldet als das Konto.
3. Öffne in Nextcloud **Administrationseinstellungen → Paperless Unified Search**.
4. Gib die Basis-URL von Paperless und das API-Token ein.
5. Erreicht Nextcloud Paperless unter einer Adresse deines lokalen Netzwerks oder über den Namen seines Docker-Dienstes, etwa `http://192.168.1.20:8000` oder `http://paperless:8000`, wähle **Paperless läuft in meinem lokalen Netzwerk** ([unten](#paperless-in-deinem-lokalen-netzwerk)).
6. Gib unter **Archiv-Konto** das Nextcloud-Konto ein, dem die synchronisierten Dateien gehören, mit seiner ID: Das Feld schlägt die Konten vor, sobald du einen Teil ihrer ID oder ihres Namens tippst, oder lass das Feld leer, um das Konto zu verwenden, mit dem Paperless Sync das Archiv schreibt. Die Einstellungen speichern die ID so, wie Nextcloud sie schreibt, gleich in welcher Groß- und Kleinschreibung, und warnen, wenn das Konto nicht existiert und wenn Paperless Sync jedem Benutzer auch Kopien der Dokumente gibt, die er ansehen darf, die die Suche nicht zeigt.
7. Lass **Benutzern erlauben, Paperless in alle ihre Suchen einzubeziehen** an, damit jeder Benutzer in seinen persönlichen Einstellungen Paperless in jede seiner Suchen einbeziehen und die Dokumente einer Suche auf seinem Dashboard auflisten kann, oder schalte es aus.
8. Wähle mit **Benutzern Benachrichtigungen über neue Dokumente erlauben**, ob jeder Benutzer in seinen persönlichen Einstellungen Suchen für Benachrichtigungen über neue Dokumente speichern kann. Bis du dich entscheidest, ist das nur an, wenn Nextcloud einen Memory-Cache hat.
9. Wähle, was [der Tab in der Seitenleiste von Dateien](#der-tab-in-der-seitenleiste-von-dateien) von einem Dokument zeigt. Anfangs zeigt er, was die Suche zeigt. Und trage [die Adresse von Paperless im Browser](#links-zu-dokumenten-in-paperless) ein, wenn Links nach Paperless ihre Dateien zeigen sollen.
10. Schalte optional **Paperless immer in die globale Suche einbeziehen** ein, um den eingerichteten Paperless-Server als vertrauenswürdig zu behandeln.
11. Wähle **Verbindung testen und speichern**. Nextcloud fragt nach deinem Passwort, wenn du es in den letzten 30 Minuten nicht bestätigt hast, wie bei seinen eigenen Einstellungen dieser Art; ebenso **Verbindung trennen**.

Schlägt der Test fehl, markiert die Seite das Feld, das zu korrigieren ist, mit der Meldung darunter, und führt dich dorthin. Bei einer Adresse im lokalen Netzwerk wählt **Erlauben und noch einmal testen** den Schalter aus Schritt 5 und testet noch einmal. Was du änderst, während der Test läuft, bleibt in seinem Feld, und die Seite sagt, dass es erst das nächste Speichern übernimmt.

### Auf einen Blick

Oben auf der Seite steht, wie es um die Suche steht, jedes Mal, wenn du sie öffnest, und nach jeder Änderung: ob Paperless gerade antwortet, welche Version es ist und wie viele Dokumente das Konto des Tokens ansehen darf; mit wem das Archiv-Konto seine Dateien teilt und ob eine Freigabe Dokumente verbirgt; und ob Suchen funktionieren. Jede Zeile führt zu ihrem Teil der Seite.

### Das gespeicherte Token

Lass das Token leer, um das gespeicherte zu behalten. Es geht nur an den Paperless-Server, für den es gespeichert wurde: Nennt die URL ein anderes Schema, einen anderen Host oder Port, fragen die Einstellungen erneut nach dem Token; ein anderer Pfad auf demselben Server behält es. Kann Nextcloud das gespeicherte Token nicht mehr entschlüsseln, wie nach einem Umzug oder einer Wiederherstellung mit einem anderen `secret` in der `config.php`, fragen die Einstellungen ebenfalls erneut danach, und bis dahin zeigt die Suche keine Paperless-Dokumente.

### Was das Konto des Tokens darf

Der Test der Verbindung fragt Paperless auch, was das Konto des Tokens darf. Eine Warnung hält das Speichern nie auf; die Einstellungen, `occ paperless_unified_search:check` und die Übersicht der Administrationseinstellungen zeigen sie bis zum nächsten Test:

- wenn das Konto ein Superuser oder ein Admin von Paperless ist oder Dokumente hinzufügen, ändern oder löschen darf, denn wer ein solches Token in die Hände bekommt, darf das auch;
- wenn es keine Korrespondenten, Dokumenttypen, Tags oder Notizen ansehen darf oder nicht die der neuesten Dokumente, die einem anderen Benutzer gehören; sie fehlen den Treffern dann; und wenn es keine Zusatzfelder ansehen darf, solange der Tab in der Seitenleiste von Dateien sie zeigt.

Paperless sagt das nur einem Konto, das seine UI-Einstellungen ansehen darf; bei jedem anderen warnen die Einstellungen vor nichts. Die [Fehlerbehebung](troubleshooting.de.md#warnungen-zum-api-token) sagt, was bei jeder Warnung zu tun ist.

### Wer was findet

Die Einstellungen gelten für jeden Benutzer, und die Freigaben des Archiv-Kontos entscheiden, wer welches Dokument findet: Teile das Archiv nur lesend mit den Benutzern, die seine Dokumente sehen dürfen. Unter dem Archiv-Konto zeigen die Einstellungen, mit wem es seine Dateien teilt, etwa *Nur lesend geteilt: 1 Benutzer, 2 Gruppen.*, und warnen vor jeder Freigabe, die Änderungen erlaubt: Ihre Empfänger finden die Dokumente darin erst, wenn sie nur lesend ist. Ohne Archiv-Konto zeigt die Suche keine Paperless-Dokumente.

### Wenn Dokumente fehlen

Dann hilft das Ende der Einstellungen, auch wenn der Hoster das Protokoll von Nextcloud vor Administratoren verbirgt:

- **Probleme der Suche** zählt die fehlgeschlagenen Suchen und listet die letzten 20 Probleme, jedes mit seiner Zeit, seinem Schritt, seinem Fehler und dem, was zu tun ist. Die Benutzer sehen keinen Fehler: Eine Suche, die fehlschlägt, zeigt ihnen keine Paperless-Dokumente. Die [Fehlerbehebung](troubleshooting.de.md#probleme-der-suche) erklärt jede Zeile.
- **Suche ausprobieren** sagt, warum ein Benutzer ein Dokument nicht sieht. Gib einen Begriff und den Benutzer ein, mit der ID, die das Feld zu einem Namen vorschlägt, und es listet die ersten 20 Dokumente, die Paperless für den Begriff einordnet, nur mit ihren Titeln und Tags, und zu jedem, ob es diesem Benutzer angezeigt wird oder warum nicht, etwa *Nicht mit jamie geteilt*, mit dem, was dagegen hilft, unter der Liste. Um nach einem einzelnen Dokument zu fragen, gib statt eines Begriffs die Kennung seiner Datei ein, etwa `[P412]`. [`occ paperless_unified_search:search --explain`](reference.de.md#ein-verborgenes-dokument-erklären) beantwortet dasselbe auf der Befehlszeile.

Nach einer Anfrage, die gar keine Antwort bekommt, zeigen die Suchen der nächsten 30 Sekunden keine Paperless-Dokumente, ohne Paperless zu fragen, damit ein ausgefallenes nicht ganz Nextcloud verlangsamt. Ein Test der Verbindung, den Paperless beantwortet, beendet das sofort.

### Wann Paperless gefragt wird

Standardmäßig fragt die Suche von Nextcloud im Browser Paperless erst, nachdem der Benutzer **Verbundene Dienste durchsuchen** eingeschaltet hat, und der Smart Picker erst, nachdem der Benutzer darin **Paperless-Dokumente** gewählt hat. Mit **Paperless immer in die globale Suche einbeziehen** geht jeder Suchbegriff jedes Benutzers an Paperless, und der Schalter steuert es nicht mehr; lade Nextcloud nach einer Änderung neu. Solange **Benutzern erlauben, Paperless in alle ihre Suchen einzubeziehen** an ist, kann jeder Benutzer dasselbe für seine eigenen Suchen wählen ([Verwendung](usage.de.md#deine-paperless-dokumente-immer-durchsuchen)).

### Der Tab in der Seitenleiste von Dateien

In den Details einer Datei in Dateien zeigt der Tab **Paperless**, was Paperless über ihr Dokument weiß, und zwar allen, für die diese Datei auch in der Suche für das Dokument steht. Der Teil *Tab in der Seitenleiste von Dateien* der Einstellungen entscheidet, was er zeigt:

- **Den Tab Paperless in der Seitenleiste von Dateien anzeigen,** anfangs an: den Titel, das Datum, den Korrespondenten und den Typ des Dokuments, die ein Treffer der Suche derselben Person ohnehin zeigt, und den Weg zu ähnlichen Dokumenten. Ausgeschaltet hat niemand den Tab.
- **Dort auch die Tags, die Archiv-Seriennummer und die Zusatzfelder anzeigen,** anfangs aus: Dann liest sie jeder, der die Datei öffnen kann, auch jemand, mit dem nur diese eine Datei geteilt ist. Denk an einen Tag wie *Kündigung* oder an ein Zusatzfeld mit einer Notiz von dir, bevor du es einschaltest. Der Tag des Posteingangs bleibt weg. Ein Zusatzfeld, das auf andere Dokumente verweist, zeigt jeder Person nur die, deren Dateien sie öffnen kann, und sagt nichts über die anderen.
- **Die Zusatzfelder brauchen eine Berechtigung mehr:** **Anzeigen** (*View*) für **Zusatzfeld** (*CustomField*), für das Konto des API-Tokens in Paperless. Ohne sie zeigt der Tab den Rest, und die Einstellungen warnen unter dem Token. Ein Suchkonto, das du [mit einem Klick anlegst](#mit-einem-klick), während dies ausgewählt ist, bekommt sie.
- **Dort auch die Notizen des Dokuments anzeigen,** anfangs aus und eine Wahl für sich: Dann liest jeder, der die Datei öffnen kann, jede Notiz mit ihrem Datum. In Paperless schreibt man Notizen füreinander, nicht für alle, mit denen eine Datei geteilt ist, also frag vorher. Es braucht **Anzeigen** (*View*) für **Notiz** (*Note*), das das Konto der Suche schon hat. Der Tab nennt auch, wer jede Notiz geschrieben hat, wenn Paperless es diesem Konto sagt: Paperless-ngx 3.6 tut das nur mit **Anzeigen** für **Benutzer** (*User*). Die Vorschau eines Links zeigt nie Notizen.

<picture>
  <source media="(prefers-color-scheme: dark)" srcset="images/files-sidebar-everything-dark.png">
  <img alt="Die Seitenleiste von Dateien für die Stromrechnung mit dem geöffneten Tab Paperless: der Titel, das Datum, der Korrespondent und der Typ, die Tags unpaid in Rot und tax 2026 in Blau, die Archiv-Seriennummer 1287, die Zusatzfelder Amount, Due date, Reference, Department, Paid und Related documents, mit Links zur Internetrechnung und zum Grundsteuerbescheid, zwei Notizen mit ihren Verfassern und Daten, und die Schaltflächen Find similar documents und Open in Paperless" src="images/files-sidebar-everything.png" width="360">
</picture>

Der Link **In Paperless öffnen** kommt mit der Adresse von Paperless, nach der der nächste Teil der Einstellungen fragt.

### Links zu Dokumenten in Paperless

Der Teil *Links zu Dokumenten in Paperless* der Einstellungen nennt die Adresse, unter der die Browser deiner Benutzer Paperless erreichen. Sie darf eine andere sein als die, unter der Nextcloud es erreicht. In Paperless ändert sich nichts, und es braucht dafür keine Berechtigung.

- **Adresse von Paperless im Browser,** anfangs leer, etwa `https://paperless.example.com`. Mit ihr hat der Tab in der Seitenleiste von Dateien den Link **In Paperless öffnen**, und Links zu Dokumenten in Paperless zeigen deren Dateien, auch solche mit einer Archiv-Seriennummer wie `https://paperless.example.com/asn/1287`:
- **Die Vorschau eines Links zu einem Dokument in Paperless,** etwa in einer Unterhaltung von Talk oder einer Notiz, [zeigt die Datei des Dokuments](usage.de.md#links-zu-dokumenten-in-paperless) allen, die sie öffnen können, mit dem Titel, dem Datum, dem Korrespondenten und dem Typ, wie ein Treffer der Suche. Alle anderen sehen den Link wie bisher und erfahren nicht, ob Paperless das Dokument hat. Das geht auch, während der Tab ausgeschaltet ist.
- **Gruppe, die den Link im Tab bekommt:** die ID einer Gruppe, deren Mitglieder ein Konto in Paperless haben; alle anderen kämen nur bis zu dessen Anmeldeseite. Bleibt das Feld leer, bekommt jeder Benutzer den Link. Was Paperless wem zeigt, entscheidet wie immer Paperless. Die Vorschauen eingefügter Links hängen nicht davon ab, da sie kein Konto in Paperless brauchen.

### Paperless in deinem lokalen Netzwerk

Nextcloud verweigert Verbindungen zu Adressen des lokalen Netzwerks, etwa `192.168.1.20`, `paperless.local` oder dem Namen eines Docker-Dienstes, damit keine URL, die jemand eingibt, die Dienste hinter seiner Firewall erreichen kann. Wähle **Paperless läuft in meinem lokalen Netzwerk**, und Nextcloud erlaubt die Adresse für die Anfragen dieser App an die Paperless-URL der Einstellungen und für nichts anderes: Jede andere App behält den Schutz. Ohne den Schalter schlägt **Verbindung testen und speichern** mit einer Meldung fehl, die ihn nennt.

Mit dem Schalter folgt Nextcloud keiner Weiterleitung. Gib also die Adresse ein, unter der Paperless selbst antwortet, etwa `https://paperless.example.com` statt `http://paperless.example.com`, wenn ein Proxy `http` auf `https` umleitet.

Paperless selbst kann den Namen ablehnen, unter dem Nextcloud es erreicht: Seit Paperless-ngx 3.5 antwortet ein Paperless, das `PAPERLESS_URL` setzt, nur unter dem Hostnamen dieser URL und `localhost`, und **Verbindung testen und speichern** schlägt mit *Paperless akzeptiert den Hostnamen seiner Adresse nicht* fehl. Trage den Namen in `PAPERLESS_ALLOWED_HOSTS` von Paperless ein und starte es neu, wie [seine Zeile](troubleshooting.de.md#wenn-der-test-der-verbindung-fehlschlägt) sagt.

Setze für Paperless nicht `allow_local_remote_servers` in der `config.php`: Das hebt den Schutz für jede App und jede URL auf, die Benutzer eingeben können, etwa Linkvorschauen, Webhooks und die Server föderierter Freigaben.

Hast du `allow_local_remote_servers` früher für Paperless in der `config.php` gesetzt, wähle zuerst **Paperless läuft in meinem lokalen Netzwerk** und speichere, und entferne es erst dann aus der `config.php`. Sonst zeigt die Suche keine Paperless-Dokumente, bis der Schalter gespeichert ist.

<picture>
  <source media="(prefers-color-scheme: dark)" srcset="images/diagrams/which-requests-reach-an-address-of-the-local-network.de.dark.svg">
  <img src="images/diagrams/which-requests-reach-an-address-of-the-local-network.de.svg" alt="Welche Anfragen eine Adresse des lokalen Netzwerks erreichen: Eine Anfrage dieser App an die Paperless-URL der Einstellungen erreicht eine Adresse des lokalen Netzwerks, wenn Paperless läuft in meinem lokalen Netzwerk gewählt ist, und folgt dann keiner Weiterleitung. Ohne den Schalter verweigert Nextcloud die Adresse, bevor eine Anfrage den Server verlässt, und das Speichern sagt, dass der Schalter zu wählen ist. Anfragen anderer Apps behalten den Schutz von Nextcloud, außer allow_local_remote_servers in der config.php hebt ihn für alle auf.">
</picture>

Die URL darf einen Docker-Dienst mit Unterstrich nennen, etwa `http://paperless_ngx:8000`, eine IPv6-Adresse in eckigen Klammern, etwa `http://[fd00::5]:8000`, oder einen internationalisierten Namen, den die Einstellungen in der ASCII-Form speichern, die DNS kennt, etwa `https://xn--bcher-kva.example` für `https://bücher.example`.

### Wenn der Test der Verbindung fehlschlägt

**Verbindung testen und speichern** speichert die Verbindung erst, wenn Paperless antwortet, und die Meldung sagt, was fehlgeschlagen ist. Solange eine Verbindung gespeichert ist, speichert es das Archiv-Konto und die drei Schalter trotzdem, damit du sie ausschalten kannst, während Paperless ausgefallen ist; URL, API-Token und **Paperless läuft in meinem lokalen Netzwerk** bleiben, wie sie waren. Die [Fehlerbehebung](troubleshooting.de.md#wenn-der-test-der-verbindung-fehlschlägt) listet jede Meldung mit dem, was dagegen zu tun ist.

### Sprachen

Die App spricht Englisch, Deutsch, Französisch, Spanisch, Niederländisch, vereinfachtes Chinesisch und traditionelles Chinesisch, wie man es in Taiwan schreibt, mit jedem Konto in seiner Sprache: die Suche und ihre Treffer, das Widget im Dashboard, die persönlichen und die Administrationseinstellungen mit ihren Meldungen, die Warnungen der Übersicht und ihr Eintrag im App Store. Deutsch sagt *du* zu Konten mit der Sprache *Deutsch (Persönlich: Du)* und *Sie* zu Konten mit der Sprache *Deutsch (Förmlich: Sie)*; Französisch sagt *vous*, Spanisch *tú*, Niederländisch *je* und Chinesisch das höfliche *您*, wie Nextcloud in diesen Sprachen. In jeder anderen Sprache spricht die App Englisch, auch im traditionellen Chinesisch, wie man es in Hongkong schreibt, *正體中文（香港）*, das noch keinen eigenen Katalog hat.

Die französischen, spanischen, niederländischen und chinesischen Texte sind mit Hilfe einer KI entstanden, mit den Wörtern der Übersetzungen von Nextcloud selbst, und warten darauf, dass Muttersprachler sie lesen. [Übersetzen](translate.de.md) zeigt, wie du einen Text korrigierst oder eine Sprache hinzufügst.

## Das Archiv nur lesend teilen

Das Archiv-Konto entscheidet, wer welches Dokument findet: Ein Benutzer sieht ein Paperless-Dokument, wenn das Archiv-Konto seine Datei mit ihm teilt, allein oder mit einem Ordner darum. Teile nur lesend, damit niemand eine Datei ändert, verschiebt oder löscht, die die Synchronisierung schreibt. Paperless Sync kann das weiter eingrenzen: Ein Benutzer, den es nur die Dokumente mit bestimmten Tags sehen lässt, findet von den geteilten Dokumenten nur die, die einen davon tragen, wie der Abschnitt *Tags, die ein Benutzer sehen darf* weiter unten erklärt.

1. Melde dich als Archiv-Konto bei Nextcloud an, etwa als `paperless`, und öffne **Dateien**.
2. Öffne die Details des Ordners des Archivs, etwa *Paperless*, und dort den Reiter **Teilen**.
3. Gib den Benutzer oder die Gruppe ein und stelle die Freigabe auf **Nur anzeigen**.

<figure markdown="span">
  ![Der Reiter Teilen des Ordners Paperless des Archiv-Kontos in Dateien: Der Ordner ist mit Jamie Example geteilt, nur anzeigen](https://github.com/Dennis-Otto/paperless-unified-search/raw/main/screenshots/10-share-read-only.png#only-light)
  ![Der Reiter Teilen des Ordners Paperless des Archiv-Kontos in Dateien: Der Ordner ist mit Jamie Example geteilt, nur anzeigen](https://github.com/Dennis-Otto/paperless-unified-search/raw/main/screenshots/10-share-read-only-dark.png#only-dark)
  <figcaption>Das Archiv, nur lesend mit einem Benutzer geteilt</figcaption>
</figure>

- **Eine Gruppe** gibt jedem Mitglied die Dokumente auf einmal, auch denen, die später beitreten.
- **Ein Unterordner**, etwa `Paperless/ACME`, gibt jemandem nur die Dokumente darin; Paperless Sync sortiert die Dokumente in Ordner nach Korrespondent, Typ und Jahr.
- **Das Archiv-Konto** findet jedes Dokument ohne Freigabe. Ein Administrator von Nextcloud findet nur, was mit ihm geteilt ist, wie jeder Benutzer: Administrator zu sein öffnet keine Datei.
- **Nur was ein Benutzer nur lesen darf, zählt:** Ein Benutzer, der eine Datei des Archivs ändern oder Dateien in ihren Ordner legen darf, findet keines der Dokumente darin, denn er könnte einer Datei die Kennung eines beliebigen Dokuments geben. Unter dem Archiv-Konto zeigen die Einstellungen, mit wem es seine Dateien teilt, etwa *Nur lesend geteilt: 1 Benutzer, 2 Gruppen.*, und warnen vor jeder Freigabe, die Änderungen erlaubt, ebenso `occ paperless_unified_search:check` und die Übersicht der Administrationseinstellungen.

Ein Skript teilt über die OCS-API von Nextcloud, mit einem [App-Passwort](https://docs.nextcloud.com/server/latest/user_manual/en/session_management.html#managing-devices) des Archiv-Kontos: `shareType` ist `0` für einen Benutzer und `1` für eine Gruppe, und `permissions=1` ist nur lesend.

```sh
curl -u paperless -H 'OCS-APIRequest: true' \
  -d path=/Paperless -d shareType=1 -d shareWith=accounting -d permissions=1 \
  'https://cloud.example.com/ocs/v2.php/apps/files_sharing/api/v1/shares'
```

## Funktioniert mit jeder Synchronisierung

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
- Mit **Jeder Benutzer, die ihm in Paperless gehören oder die er ansehen darf** zählen die Dateien der Eigentümer ebenso, aber nicht die Kopien für die Benutzer, die ein Dokument nur ansehen dürfen: Ein solcher Benutzer findet es über eine Datei seines Eigentümers oder des Archiv-Kontos, die mit ihm geteilt ist. Die Einstellungen, `occ paperless_unified_search:check` und die Übersicht sagen es, mit dem, [was du tun kannst](troubleshooting.de.md#paperless-sync-gibt-jedem-benutzer-ein-eigenes-archiv).

### Tags, die ein Benutzer sehen darf

Seit seiner Version 1.9.0 kann Paperless Sync einen Benutzer nur die Dokumente mit bestimmten Tags von Paperless sehen lassen: Seine Einstellung **Tags, die ein Benutzer sehen darf** nimmt für jeden solchen Benutzer eine Zeile, etwa `robin = Robin, Household`. Die Suche liest dieselben Zeilen, so stellt der Administrator sie an einer Stelle ein, und zeigt einem solchen Benutzer nur die Dokumente, die in Paperless mindestens einen seiner Tags tragen, gleich in welcher Schreibweise, in der Suche, im Smart Picker, auf dem Dashboard und in den Benachrichtigungen:

- Es entscheiden die Tags, die Paperless mit jedem Dokument schickt, nie eine Datei: Eine Freigabe des Archivs, die dem Benutzer mehr zeigt und früher von Hand angelegt wurde, ändert nichts, und eine eigene Datei, die nach einem anderen Dokument umbenannt ist, ebenso wenig. Paperless Sync listet solche Freigaben in seinen Einstellungen, damit du sie entfernen kannst.
- Seine eigenen Kopien, die Paperless Sync schreibt, solange das Archiv-Konto dessen Zielbenutzer ist, stehen für die Dokumente mit seinen Tags, ebenso wie die Dateien des Archiv-Kontos, die nur lesend mit ihm geteilt sind.
- Ein Benutzer ohne Zeile, etwa du als Administrator, und jede Installation ohne Paperless Sync sieht, was er bisher sah.
- Ein in Paperless entfernter Tag verbirgt sein Dokument mit der nächsten Suche vor dem Benutzer. Solange Paperless keinen seiner Tags hat, nach einem Tippfehler oder einer Umbenennung, oder das Konto des API-Tokens keine Tags ansehen darf, findet ein solcher Benutzer gar kein Dokument, nie jedes.

Die Administrationseinstellungen listen die Benutzer mit Tags unter dem Archiv-Konto, und **Suche ausprobieren** und `occ paperless_unified_search:search --explain` nennen ein Dokument ohne einen seiner Tags *Nicht unter den Tags, die robin sehen darf* (`not tagged`).

Der Benutzer liest es auch selbst: Der Abschnitt **Paperless** seiner persönlichen Einstellungen beginnt mit *Dein Administrator lässt dich nur die Dokumente finden, die in Paperless eines dieser Tags haben: Robin, Household.* und zeigt sich einem solchen Benutzer auch, wenn du Benutzern keine seiner Einstellungen zur Wahl lässt, damit eine Suche, die für ein anderes Dokument leer bleibt, nicht kaputt wirkt.

<picture>
  <source media="(prefers-color-scheme: dark)" srcset="images/diagrams/what-a-user-with-tags-sees.de.dark.svg">
  <img src="images/diagrams/what-a-user-with-tags-sees.de.svg" alt="Was ein Benutzer mit Tags sieht: Paperless Sync lässt robin nur die Dokumente mit dem Tag Robin sehen. robin sucht nach Rechnung, und die Suche fragt Paperless nur nach den Dokumenten mit diesem Tag. Sie prüft die Tags jedes Dokuments, das zurückkommt: Ein Dokument ohne den Tag Robin bleibt verborgen, nicht unter ihren Tags, auch wenn eine Freigabe des Archivs robin seine Datei zeigt. Ein Dokument mit dem Tag erscheint, wenn robin seine Datei öffnen kann, ihre eigene Kopie, die Paperless Sync schreibt, oder eine Datei des Archiv-Kontos, die nur lesend mit ihr geteilt ist, und bleibt sonst ohne Datei verborgen. Ein Benutzer ohne Zeile, etwa der Administrator, sieht wie bisher jedes Dokument.">
</picture>

#### Ein Benutzer mit einer gespeicherten Ansicht

Paperless Sync kann einem Benutzer auch die Dokumente einer gespeicherten Ansicht von Paperless geben, etwa einem Steuerberater die der Steuererklärung: Die Zeile nennt die Ansicht dann mit ihrer ID, neben Tags oder allein, etwa `accountant = Taxes, view:3`. Die Suche zeigt einem solchen Benutzer die Dokumente, die Paperless Sync in seine Dateien gelegt hat, und keine anderen ([Entscheidung 0644](decisions/0644-show-a-user-with-a-saved-view-the-copies-that-paperless-sync-gave-them.md)):

- **Es zählt, was Paperless Sync entschieden hat,** auch für die Tags der Zeile: Was ein ausgeschlossener Tag oder der Posteingang von Paperless zurückhält, bleibt verborgen, gleich was die Ansicht zeigt, ebenso ein Dokument, nach dem nur eine Datei des Benutzers benannt ist.
- **Ein Dokument erscheint, sobald seine Kopie da ist,** und solange sie da ist. Nach einer Änderung der Ansicht, eines Tags oder der Zeile dauert das bis zum nächsten Lauf von Paperless Sync.
- **Hier musst du nichts einstellen.** Das Konto des API-Tokens braucht keine Berechtigung für gespeicherte Ansichten, und du musst ihm die Ansicht nicht freigeben.
- **Mehr als 500 Dokumente** sind zu viele, um Paperless nur nach ihnen zu fragen. Die Suche geht dann die Dokumente aller durch, bis zu 500 Treffer für jede Seite von Ergebnissen, und lässt die der anderen aus. Wo die Dokumente des Benutzers noch seltener sind, findet sie ein genauerer Begriff oder der Datumsfilter.

**Suche ausprobieren** nennt ein Dokument ohne eine solche Kopie *Paperless Sync hat accountant keine Kopie gegeben*, `occ paperless_unified_search:search --explain` nennt es `not given`, und `occ paperless_sync:explain` mit der ID des Dokuments sagt, warum. Solange ein solcher Benutzer Benachrichtigungen gewählt hat, können die Benachrichtigungen aller über neue Dokumente etwa zehn Minuten später kommen, da erst die Kopie sagt, ob die Ansicht ein Dokument zeigt.

## Prüfen, ob es funktioniert

1. Melde dich als ein Benutzer an, mit dem das Archiv geteilt ist, oder als Archiv-Konto.
2. Öffne die Suche von Nextcloud und suche nach einem Wort aus dem Text eines Dokuments, das nicht in seinem Dateinamen steht.
3. Schalte **Verbundene Dienste durchsuchen** ein, in Nextcloud 35 die Schaltfläche **Mehr von verbundenen Diensten**: Das Dokument erscheint unter **Paperless-Dokumente**, und ein Klick darauf öffnet seine Datei.

<figure markdown="span">
  ![Die Einstellungen nach einem erfolgreichen Test der Verbindung: die URL, das gespeicherte Token, das Archiv-Konto und die Meldung Connection successful. Settings saved.](https://github.com/Dennis-Otto/paperless-unified-search/raw/main/screenshots/03-admin-settings.png#only-light)
  ![Die Einstellungen nach einem erfolgreichen Test der Verbindung: die URL, das gespeicherte Token, das Archiv-Konto und die Meldung Connection successful. Settings saved.](https://github.com/Dennis-Otto/paperless-unified-search/raw/main/screenshots/03-admin-settings-dark.png#only-dark)
  <figcaption>Die Einstellungen nach einem erfolgreichen Test der Verbindung</figcaption>
</figure>

Keine Paperless-Dokumente? Die [Fehlerbehebung](troubleshooting.de.md) findet die Ursache Schritt für Schritt.
