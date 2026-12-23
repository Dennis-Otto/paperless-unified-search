---
description: "Referenz von Paperless Unified Search für Administratoren: jede Einstellung und ihr Schlüssel in der App-Konfiguration, occ, die Routen der Einstellungen und der Suche, Kompatibilität, Datenflüsse, das Protokoll und die Deinstallation."
---

<!-- A list inside a list takes four spaces here, as the website shows it flat below that. -->
<!-- markdownlint-configure-file { "MD007": { "indent": 4 } } -->

# Referenz

Alles, was die App kennt, zum Nachschlagen: die Einstellungen, die Schlüssel, unter denen Nextcloud sie führt, die Routen, die Versionen, die die Tests abdecken, wohin Daten gehen und was bleibt, wenn die App geht.

## Einstellungen

Die Einstellungen liegen unter **Administrationseinstellungen → Paperless Unified Search**, nur für Administratoren, und gelten für jeden Benutzer der Nextcloud. **Verbindung testen und speichern** speichert die Verbindung erst, wenn Paperless antwortet, und solange eine gespeichert ist, speichert ein fehlgeschlagener Test trotzdem das Archiv-Konto, die drei Schalter und den Tab in der Seitenleiste von Dateien; es und **Verbindung trennen** fragen nach dem Passwort, wenn es in den letzten 30 Minuten nicht bestätigt wurde.

| Einstellung | Was sie tut | Standard | Schlüssel der App-Konfiguration |
| --- | --- | --- | --- |
| **Paperless-URL** | Die Adresse von Paperless, mit einem Pfad, wenn Paperless unter einem läuft, etwa `https://paperless.example.com` | — | `paperless_url` |
| **Paperless läuft in meinem lokalen Netzwerk** | Lässt Nextcloud diese URL, und keine andere, unter einer Adresse des lokalen Netzwerks erreichen, ohne Weiterleitungen ([Details](configure.de.md#paperless-in-deinem-lokalen-netzwerk)) | Aus | `allow_local` |
| **Paperless-API-Token** | Das Token des Paperless-Kontos der Suche; leer behält das gespeicherte, für denselben Server | — | Keiner: im Zugangsdatenmanager von Nextcloud, als `paperless_unified_search.api-token` |
| **Archiv-Konto** | Das Nextcloud-Konto, dessen Dateien für die Dokumente stehen; leer nimmt das Konto von Paperless Sync | Das Konto von Paperless Sync | `archive_owner` |
| **Paperless immer in die globale Suche einbeziehen** | Fragt Paperless bei jeder Suche jedes Benutzers, ohne **Verbundene Dienste durchsuchen**; lade Nextcloud nach einer Änderung neu | Aus | `always_search` |
| **Benutzern erlauben, Paperless in alle ihre Suchen einzubeziehen** | Lässt jeden Benutzer in seinen persönlichen Einstellungen **Meine Paperless-Dokumente immer durchsuchen** wählen und die Dokumente einer Suche auf seinem Dashboard auflisten; aus blendet beides aus, und die Suche und das Dashboard übergehen, was Benutzer gewählt haben | An | `personal_always_search` |
| **Benutzern Benachrichtigungen über neue Dokumente erlauben** | Lässt jeden Benutzer in seinen persönlichen Einstellungen Suchen für Benachrichtigungen speichern; aus blendet die Wahl aus, und der Job fragt Paperless nichts | An, wenn Nextcloud einen Memory-Cache hat, bis ein Administrator wählt | `new_document_alerts` |
| **Den Tab Paperless in der Seitenleiste von Dateien anzeigen** | Zeigt in den Details einer Datei, was die Suche von ihrem Dokument zeigt; aus hat niemand den Tab ([Details](configure.de.md#der-tab-in-der-seitenleiste-von-dateien)) | An | `document_tab` |
| **Dort auch die Tags, die Archiv-Seriennummer und die Zusatzfelder anzeigen** | Zeigt sie jedem, der die Datei öffnen kann; die Zusatzfelder brauchen in Paperless **Anzeigen** für **Zusatzfeld** (*CustomField*) | Aus | `document_tab_complete` |
| **Dort auch die Notizen des Dokuments anzeigen** | Zeigt sie jedem, der die Datei öffnen kann, mit ihrem Datum und mit ihren Verfassern, wenn das Konto des Tokens Benutzer ansehen darf | Aus | `document_tab_notes` |
| **Adresse von Paperless im Browser** | Die Adresse des Links **In Paperless öffnen** im Tab und der [Links zu Dokumenten in Paperless](configure.de.md#links-zu-dokumenten-in-paperless), die deren Dateien zeigen; leer gibt es beides nicht | Keine | `paperless_public_url` |
| **Gruppe, die den Link im Tab bekommt** | Die ID der Gruppe, deren Mitglieder den Link bekommen; leer bekommt ihn jeder Benutzer | Jeder Benutzer | `paperless_link_group` |

**Verbindung trennen** löscht die URL, das Token, die Schalter, die Wahl für den Tab in der Seitenleiste von Dateien, das Archiv-Konto, die Version von Paperless, den Fortschritt der Benachrichtigungen über neue Dokumente und den Verlauf der Probleme. **Verlauf leeren** löscht nur den Verlauf.

### Persönliche Einstellungen

Unter **Persönliche Einstellungen → Paperless** kann jeder Benutzer **Meine Paperless-Dokumente immer durchsuchen** wählen: Jede seiner Suchen fragt Paperless dann ohne **Verbundene Dienste durchsuchen**, ab der nächsten Seite, die er öffnet, und die Begriffe gehen an den Paperless-Server, auch wenn er eine Datei oder einen Kontakt sucht. Das Kästchen speichert, sobald es sich ändert. Der Abschnitt erscheint, solange Paperless mit einem Archiv-Konto verbunden ist und die Administratoren Benutzer eine der Einstellungen unten wählen lassen, oder der Benutzer nur die Dokumente mit bestimmten Tags oder einer gespeicherten Ansicht sehen darf; solange **Paperless immer in die globale Suche einbeziehen** an ist, zeigt er das Kästchen angehakt und ausgegraut, weil jede Suche Paperless ohnehin einbezieht.

| Einstellung | Standard | Benutzereinstellung |
| --- | --- | --- |
| **Meine Paperless-Dokumente immer durchsuchen** | Aus | `always_search` der App, nur gespeichert, solange sie gewählt ist |
| **Meine Paperless-Suchen auf dem Dashboard** | Keine | `dashboard_search` der App, ein Lazy-Wert, nur gespeichert, solange es eine Suche gibt, als JSON: die erste Suche in `term`, bis zu 500 Zeichen, und der Titel ihrer Liste in `title`, bis zu 60, und die anderen, bis zu 4, in der Liste `more`, jede mit `term` und `title` |
| **Benachrichtige mich über neue Dokumente** | Aus | `new_document_alerts` der App, ein Lazy-Wert, nur gespeichert, solange er etwas wählt, als JSON: `everyDocument` und die gespeicherten Suchen in `terms` |

Ein Administrator liest die Wahl eines Benutzers mit `occ user:setting <user> paperless_unified_search always_search` und nimmt sie mit `occ user:setting <user> paperless_unified_search always_search --delete` zurück. Solange **Benutzern erlauben, Paperless in alle ihre Suchen einzubeziehen** aus ist, bleiben die gespeicherten Wahlen erhalten, zählen aber nicht; sie zählen wieder, sobald es an ist.

## Konfiguration der App

Nextcloud führt die Einstellungen in seiner App-Konfiguration, die `occ` liest:

```sh
occ config:list paperless_unified_search
occ config:app:get paperless_unified_search paperless_url
```

| Schlüssel | Enthält |
| --- | --- |
| `paperless_url` | Die URL von Paperless, wie die Einstellungen sie gespeichert haben: ohne Schrägstrich am Ende, mit dem Host in seiner ASCII-Form |
| `allow_local` | Ob Paperless im lokalen Netzwerk läuft |
| `archive_owner` | Die ID des Archiv-Kontos, so geschrieben wie in Nextcloud; fehlt, wenn die Einstellungen das Konto von Paperless Sync nehmen |
| `trusted_mounts` | Die Teamordner und externen Speicher, deren Dateien neben denen des Archiv-Kontos für Dokumente stehen, durch Leerzeichen getrennt, etwa `team:3 external:7`; fehlt, wenn es keine gibt. `occ paperless_unified_search:trusted-mounts` ändert es |
| `always_search` | Ob jede Suche Paperless fragt |
| `personal_always_search` | Ob Benutzer wählen dürfen, Paperless in jede ihrer Suchen einzubeziehen und die Dokumente einer Suche auf ihrem Dashboard aufzulisten; fehlt er, dürfen sie es |
| `new_document_alerts` | Ob Benutzer Benachrichtigungen über neue Dokumente wählen dürfen; fehlt er, heißt das ja, wenn Nextcloud einen Memory-Cache hat |
| `document_tab` | Ob die Seitenleiste von Dateien den Tab **Paperless** hat; fehlt er, heißt das ja |
| `document_tab_complete` | Ob der Tab auch die Tags, die Archiv-Seriennummer und die Zusatzfelder zeigt; fehlt er, heißt das nein |
| `document_tab_notes` | Ob der Tab auch die Notizen des Dokuments zeigt; fehlt er, heißt das nein |
| `paperless_public_url` | Die Adresse von Paperless für den Link im Tab und die Vorschauen eingefügter Links, ohne Schrägstrich am Ende; fehlt, wenn es beides nicht gibt |
| `paperless_link_group` | Die ID der Gruppe, deren Mitglieder den Link bekommen; fehlt, wenn ihn jeder Benutzer bekommt |
| `new_document_alerts_progress` | Wie weit der Job der Benachrichtigungen gekommen ist, als JSON: der Hash der URL des Servers, die höchste gesehene ID, der Moment der letzten Antwort, die Dokumente, die auf ihre Dateien warten, mit ihren Titeln, die IDs, die Paperless in der letzten Stunde übersprungen hat, und die Fehler in Folge mit dem Ende der Pause; ein Lazy-Schlüssel. Der Job löscht ihn, solange niemand Benachrichtigungen wählt |
| `paperless_version`, `paperless_api_version` | Die Versionen von Paperless und seiner API, etwa `3.3.0` und `10`, wie seine letzte Antwort sie genannt hat |
| `token_warnings` | Die Warnungen zum Konto des API-Tokens, die der letzte Test der Verbindung gefunden hat, durch Kommas getrennt: `superuser`, `staff`, `changes_documents`, `hides_correspondents`, `hides_document_types`, `hides_tags`, `hides_names_of_others`, `hides_users`, `hides_notes` und `hides_custom_fields`, von denen die Einstellungen `hides_users` und `hides_custom_fields` nur zeigen, solange etwas sie braucht; fehlt, wenn es keine gibt oder Paperless es nicht gesagt hat. Ein Lazy-Schlüssel |
| `diagnostics` | Der Verlauf der Probleme der Suche, als JSON; ein Lazy-Schlüssel, den Nextcloud erst lädt, wenn er gelesen wird |
| `diagnostics_pending` | Ob ein Fehler im Verlauf noch auf eine Suche wartet, die funktioniert |

Das Konto von Paperless Sync ist `occ config:app:get paperless_sync target_user`. Ob es jedem Benutzer ein eigenes Archiv gibt, ist `occ config:app:get paperless_sync ownership`: Mit `per-user` und `per-user-shared` zählen auch die Dateien des Benutzers des Eigentümers jedes Dokuments, nach seinen `user_map` und `user_group`, und mit `per-user-shared` [sagen](troubleshooting.de.md#paperless-sync-gibt-jedem-benutzer-ein-eigenes-archiv) die Einstellungen, dass die Kopien für die Benutzer, die ein Dokument nur ansehen dürfen, nicht zählen. Welche Benutzer nur die Dokumente mit bestimmten Tags sehen dürfen, ist der Lazy-Schlüssel `occ config:app:get paperless_sync user_tags`, die Einstellung **Tags, die ein Benutzer sehen darf** von Paperless Sync: eine Zeile für jeden solchen Benutzer, etwa `robin = Robin, Household`, die [Tags, die ein Benutzer sehen darf](configure.de.md#tags-die-ein-benutzer-sehen-darf) erklärt. Zwischen den Tags steht `view:3` für die gespeicherte Ansicht von Paperless mit der ID 3: Die Dokumente eines solchen Benutzers sind die, die Paperless Sync für ihn in seiner Tabelle `paperless_sync_export` vermerkt hat, aus der die App die Spalten `owner_uid`, `document_id` und `path` liest, und die Einstellungen zeigen die Ansicht mit ihrem Namen aus dem Lazy-Schlüssel `known_user_views`.

Schlüssel, die eine ältere Version hinterlassen hat und diese nicht mehr liest, gehen mit dem nächsten Update: Nextcloud führt den Reparaturschritt *Remove the last failed search that Paperless Unified Search 0.3.0 kept* nach jedem Update der App und bei `occ maintenance:repair` aus, und er löscht `last_failure` und `last_recovery`, die der Verlauf der Probleme in 0.4.0 ersetzt hat.

Ändere die Einstellungen in den Administrationseinstellungen, die zuerst die Verbindung testen. `occ config:app:set` kann trotzdem einen Schalter ein- oder ausschalten, etwa `occ config:app:set paperless_unified_search always_search --value=true --type=boolean`, was das nächste Neuladen jedes Benutzers übernimmt. Ändere `paperless_url` nicht auf diesem Weg: Das gespeicherte Token folgte der URL zum neuen Server, was die Einstellungen verhindern, indem sie erneut nach dem Token fragen.

## Mit occ einrichten und prüfen

Fünf Befehle von `occ` erledigen ohne Browser, was die Einstellungen tun, und mehr: Sie richten die App für Ansible, Docker und andere Skripte ein, testen sie für die Überwachung und sagen, warum ein Benutzer ein Dokument nicht findet.

| Befehl | Was er tut | Exit-Code |
| --- | --- | --- |
| `paperless_unified_search:setup` | Testet die Verbindung mit der URL und dem Token und speichert dann die Einstellungen, wie es **Verbindung testen und speichern** tut | 0, sobald gespeichert, 1, wenn Paperless nicht antwortet oder eine Einstellung falsch ist, 2 bei einem falschen Aufruf, etwa einer fehlenden `--url` oder einer leeren Quelle des Tokens |
| `paperless_unified_search:test` | Testet die Verbindung mit den gespeicherten Einstellungen, nennt die Version von Paperless und warnt vor einem Token, das zu viel oder zu wenig darf | 0, wenn Paperless antwortet, sonst 1 |
| `paperless_unified_search:search <user> <term>` | Sucht als der Benutzer und sagt für jedes Dokument, ob es ihm angezeigt wird, mit `--explain` auch, warum nicht | 0, sobald Paperless geantwortet hat, 1, wenn nicht oder wenn es den Benutzer nicht gibt, 2 bei einem leeren Begriff oder falschen `--limit` |
| `paperless_unified_search:check` | Testet die Verbindung, das Konto des API-Tokens und das Archiv-Konto, zählt die Dokumente, die eine Datei haben, und listet, wie das Archiv geteilt ist; mit `--json` als ein Objekt für ein Monitoring | 0, wenn die Suche Dokumente zeigen kann, sonst 1 |
| `paperless_unified_search:trusted-mounts [<mount>...]` | Listet oder setzt die Teamordner und externen Speicher, deren Dateien neben denen des Archiv-Kontos für Dokumente stehen, etwa `team:3 external:7` | 0, oder 2 für einen Namen, der weder `team:<ID>` noch `external:<ID>` ist |

### Die App einrichten

Das Token kommt nie auf die Befehlszeile, wo der Verlauf der Shell und die Liste der Prozesse es anderen zeigen würden: `setup` liest es mit `--token-stdin` von der Standardeingabe oder mit `--token-env=NAME` aus einer Umgebungsvariablen. Eine Option, die du weglässt, behält ihren gespeicherten Wert, und ohne Token bleibt das gespeicherte, aber nur für den Server, für den es gespeichert wurde, wie auf der Seite der Einstellungen.

Solange eine Verbindung gespeichert ist, speichert ein fehlgeschlagener Test trotzdem `--archive-account`, die Schalter außer `--allow-local` und die Optionen für den Tab in der Seitenleiste von Dateien, wie auf der Seite der Einstellungen, damit ein Skript sie ausschalten kann, während Paperless ausgefallen ist. Der Befehl endet trotzdem mit 1.

| Option | Setzt |
| --- | --- |
| `--url=URL` | Die Adresse von Paperless, etwa `https://paperless.example.com`; erforderlich |
| `--token-stdin`, `--token-env=NAME` | Das API-Token, aus der ersten Zeile der Standardeingabe oder aus der Umgebungsvariablen `NAME` |
| `--archive-account=ID` | Das Konto, dem die synchronisierten Dateien gehören; leer für das Konto von Paperless Sync |
| `--allow-local`, `--no-allow-local` | **Paperless läuft in meinem lokalen Netzwerk** |
| `--always-search`, `--no-always-search` | **Paperless immer in die globale Suche einbeziehen** |
| `--personal-always-search`, `--no-personal-always-search` | **Benutzern erlauben, Paperless in alle ihre Suchen einzubeziehen** |
| `--new-document-alerts`, `--no-new-document-alerts` | **Benutzern Benachrichtigungen über neue Dokumente erlauben** |
| `--document-tab`, `--no-document-tab` | **Den Tab Paperless in der Seitenleiste von Dateien anzeigen** |
| `--document-tab-complete`, `--no-document-tab-complete` | **Dort auch die Tags, die Archiv-Seriennummer und die Zusatzfelder anzeigen** |
| `--document-tab-notes`, `--no-document-tab-notes` | **Dort auch die Notizen des Dokuments anzeigen** |
| `--public-url=URL` | **Adresse von Paperless im Browser**; leer für keinen Link im Tab und keine Vorschauen eingefügter Links |
| `--link-group=ID` | **Gruppe, die den Link im Tab bekommt**; leer für jeden Benutzer |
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

Vier weitere Ergebnisse kommen mit Einstellungen, die nicht jeder verwendet:

- `not tagged`: Paperless Sync lässt den Benutzer nur die Dokumente mit bestimmten Tags sehen (siehe *Tags, die ein Benutzer sehen darf*), und das Dokument hat keinen davon. Diese Frage kommt zuerst, gleich welche Dateien der Benutzer öffnen kann.
- `not given`: dasselbe für einen Benutzer mit [einer gespeicherten Ansicht](configure.de.md#ein-benutzer-mit-einer-gespeicherten-ansicht): Paperless Sync hat keine Kopie des Dokuments in seine Dateien gelegt.
- `other owner`: Mit einem Archiv für jeden Benutzer von Paperless Sync sieht der Benutzer eine Datei mit der Kennung des Dokuments, aber Paperless nennt einen anderen Eigentümer.
- `writable mount`: Die Datei liegt in einem Teamordner oder externen Speicher, dem du [vertraust](#einem-teamordner-oder-externen-speicher-vertrauen), aber der Benutzer darf dort schreiben.

<picture>
  <source media="(prefers-color-scheme: dark)" srcset="images/diagrams/why-a-document-does-not-show.de.dark.svg">
  <img src="images/diagrams/why-a-document-does-not-show.de.svg" alt="Warum ein Dokument nicht angezeigt wird: Paperless findet Dokument 389, wenn jamie sucht, und occ paperless_unified_search:search jamie invoice --explain stellt nacheinander vier Fragen. Sieht jamie eine Datei des Archiv-Kontos mit [P389] im Namen? Dann wird das Dokument angezeigt, außer jamie darf diese Datei ändern oder Dateien in ihren Ordner legen: Dann ist sie mit Schreibrecht geteilt, denn jamie könnte sie so benannt haben, und sie nur lesend mit jamie zu teilen, zeigt sie an. Sonst: Hat das Archiv-Konto eine solche Datei in seinen eigenen Ordnern? Dann ist sie nicht mit jamie geteilt, und die Datei oder ihren Ordner nur lesend mit jamie zu teilen, zeigt sie an. Sonst: Sieht jamie eine Datei mit der Kennung eines anderen Kontos? Dann gehört sie nicht dem Archiv-Konto, denn nur Dateien des Archiv-Kontos stehen für Dokumente. Sonst gibt es keine Datei, und die Synchronisierung muss erst eine mit der Kennung im Namen schreiben.">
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
- **`paperless`** enthält die Antwort auf den Test der Verbindung oder in `failure` den [Code seines Fehlers](reference.de.md#die-routen-der-einstellungen), etwa `timeout` oder `unauthorized`.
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
- Paperless Sync jedem Benutzer auch Kopien der Dokumente gibt, die er ansehen darf, die die Suche nicht zeigt, mit einem Link auf das, [was du tun kannst](troubleshooting.de.md#paperless-sync-gibt-jedem-benutzer-ein-eigenes-archiv);
- der letzte Test der Verbindung ergab, dass das Konto des Tokens Dokumente ändern oder nicht ansehen darf, was die Treffer zeigen.

Sonst nennt sie das Paperless, mit dem die App verbunden ist, mit der Version seiner letzten Antwort, und wie das Archiv geteilt ist. Sie liest nur, was die App gespeichert hat, und die Freigaben in der Datenbank von Nextcloud, und sendet keine Anfrage an Paperless, also öffnet sich die Übersicht so schnell wie ohne sie.

## Die Routen der Einstellungen

Die Seite der Einstellungen speichert über fünf Routen der App und liest über drei weitere, die nur Administratoren aufrufen dürfen, jede mit dem CSRF-Token von Nextcloud, und die persönlichen Einstellungen über drei weitere, die jeder angemeldete Benutzer aufrufen darf, wie auch die, die sagt, ob Suchen fehlschlagen, und die des Tabs in der Seitenleiste von Dateien. Ein Skript ruft die acht mit der Anmeldung eines Administrators auf und die anderen mit der Anmeldung des Benutzers, dessen Wahl sie speichern, jede mit dem Header `OCS-APIRequest: true`, wie es die End-to-End-Tests tun; `/index.php` steht vor `/apps`, wo Nextcloud ohne Pretty URLs läuft.

- `POST /apps/paperless_unified_search/settings`
    - Testet die Verbindung und speichert, mit den Parametern `url`, `token`, `archiveOwner`, `allowLocal`, `alwaysSearch`, `personalAlwaysSearch`, `newDocumentAlerts`, `documentTab`, `documentTabComplete`, `documentTabNotes`, `publicUrl` und `linkGroup`; fragt nach dem Passwort.
- `POST /apps/paperless_unified_search/settings/account`
    - **Suchkonto anlegen und speichern**, mit den Parametern oben und statt `token` mit `superuserToken`, das es weder speichert noch protokolliert, und `viewNew` und `viewExisting`, beide an, solange nicht `false`; fragt nach dem Passwort.
- `DELETE /apps/paperless_unified_search/settings`
    - **Verbindung trennen**: löscht die Einstellungen, das Token und den Verlauf; fragt nach dem Passwort.
- `DELETE /apps/paperless_unified_search/settings/diagnostics`
    - **Verlauf leeren**.
- `GET /apps/paperless_unified_search/settings/state`
    - **Auf einen Blick**: testet die Verbindung mit den gespeicherten Einstellungen, wie `occ paperless_unified_search:test`, und antwortet unter `state` für `connection`, `archive` und `searches` mit einem `level`, `ok`, `warning`, `error` oder `todo`, und einem `text` in der Sprache des Administrators, und unter `shares`, wie das Archiv-Konto seine Dateien teilt.
- `GET /apps/paperless_unified_search/settings/users`
    - Bis zu zehn Konten, deren ID oder Name den Parameter `search` enthält, jedes mit `id` und `name`, für die Felder, die ein Konto verlangen.
- `GET /apps/paperless_unified_search/settings/groups`
    - Dasselbe für die Gruppen, für **Gruppe, die den Link im Tab bekommt**.
- `POST /apps/paperless_unified_search/settings/try`
    - **Suche ausprobieren**: sucht mit dem Parameter `term` als das Konto `user` und sagt für jedes Dokument, ob es angezeigt wird und warum nicht, nur mit seiner ID, seinem Titel und seinen Tags; für die Kennung eines Dokuments wie `[P412]` nur für dieses; für einen Begriff wie `like:412`, dessen Dokument 412 dem Konto nicht angezeigt wird, kein Dokument, und dieses mit seinem Grund in `hiddenSource`; das Protokoll hält fest, welcher Administrator als wer gesucht hat, ohne den Begriff.
- `POST /apps/paperless_unified_search/personal`
    - **Meine Paperless-Dokumente immer durchsuchen** des angemeldeten Benutzers, mit dem Parameter `alwaysSearch`; antwortet `{"alwaysSearch": true}` oder `false`, und HTTP 403 mit dem Code `not_allowed`, solange die Administratoren Benutzer nicht wählen lassen.
- `POST /apps/paperless_unified_search/personal/dashboard`
    - **Meine Paperless-Suchen auf dem Dashboard** des angemeldeten Benutzers, mit dem Parameter `searches`, einer Liste von bis zu 5 mit je einem `term` und einem `title`, leer für keine; oder mit `term` und `title` allein für die erste Liste, was die anderen lässt, wie sie sind. Antwortet mit `searches`, wie der Server sie behält, mit `term` und `title` der ersten für sich und mit `checked`, das `false` ist, wenn Paperless nicht geantwortet hat, ob es eine neue Suche lesen kann; eine Ablehnung nennt mit `list` die Nummer der Suche, um die es geht.
- `POST /apps/paperless_unified_search/personal/alerts`
    - **Benachrichtige mich über neue Dokumente** des angemeldeten Benutzers, mit den Parametern `everyDocument` und `terms`, einer Liste; antwortet mit der Wahl, wie der Server sie behält, und `checked`, das `false` ist, wenn Paperless nicht geantwortet hat, ob es jede neue Suche lesen kann.
- `GET /apps/paperless_unified_search/search/state`
    - Ob Suchen gerade fehlschlagen, `{"fails": true}` oder `false`, was eine leere Seite mit Treffern nicht verrät; der Dialog von **Ähnliche Dokumente in Paperless finden** fragt sie.
- `GET /apps/paperless_unified_search/files/{fileId}/document`
    - Was der Tab in der Seitenleiste von Dateien dem angemeldeten Benutzer über die Datei mit dieser ID sagt: `state`, das `document` ist, mit dem `document`, bei einer Datei, die für eines steht, `away`, solange Paperless nicht antwortet, und `none` bei jeder anderen Datei, aus welchem Grund auch immer.

```sh
curl -u admin -H 'OCS-APIRequest: true' -H 'Accept: application/json' \
  --data-urlencode 'url=https://paperless.example.com' \
  --data-urlencode 'archiveOwner=paperless' \
  --data-urlencode "token@$HOME/.paperless-token" \
  'https://cloud.example.com/apps/paperless_unified_search/settings'
```

`token@file` übergibt das Token in einer Datei, was es aus dem Verlauf der Shell und der Liste der Prozesse heraushält. Schick jede Einstellung mit, die du behalten willst: Ein Speichern ohne `alwaysSearch` oder `allowLocal` schaltet den Schalter aus, und eines ohne `archiveOwner` nimmt das Konto von Paperless Sync. Ohne `personalAlwaysSearch`, `newDocumentAlerts` oder einen der Parameter des Tabs bleibt diese Wahl, wie sie ist.

Ein Speichern antwortet mit HTTP 200 und den Einstellungen als JSON, nie mit dem Token:

- **Die Verbindung:** `url`, `tokenConfigured`, `tokenUnreadable`, `allowLocal`, `paperlessVersion`, `paperlessApiVersion` und `tokenWarnings`, die [Warnungen zum Konto des Tokens](troubleshooting.de.md#warnungen-zum-api-token), wie der Schlüssel `token_warnings` sie nennt, aber `hides_tags_of_users` statt `hides_tags`, solange Paperless Sync einen Benutzer nur die Dokumente mit bestimmten Tags sehen lässt, ohne eine gespeicherte Ansicht, leer, wenn es keine gibt oder Paperless es nicht gesagt hat.
- **Das Archiv:** `archiveOwner`, `archiveOwnerMissing`, `syncAccount`, das Konto von Paperless Sync, und `perUserArchives`, ob Paperless Sync Benutzern auch Kopien der Dokumente gibt, die sie nur ansehen dürfen.
- **Die Schalter:** `alwaysSearch`, `personalAlwaysSearch` und `newDocumentAlerts`.
- **Der Tab in der Seitenleiste von Dateien:** `documentTab`, `documentTabComplete`, `documentTabNotes`, `publicUrl` und `linkGroup`.
- **Nach einem fehlgeschlagenen Test,** solange eine Verbindung gespeichert ist: die gespeicherten Einstellungen mit `connectionFailure`, der `message` und dem `code` des Fehlers.
- **Nach dem Anlegen des Suchkontos:** `searchAccount` mit seinem `username`, ob ein `workflow` es neue Dokumente ansehen lässt, und wie viele `documents` und `names` es seitdem ansehen darf.

Eine Ablehnung antwortet mit HTTP 400, oder 500, wenn etwas nach dem Test fehlgeschlagen ist, mit der `message`, die in der Sprache des Administrators zu zeigen ist, und einem `code`:

| Code | Bedeutet |
| --- | --- |
| `invalid_url`, `unsupported_scheme`, `url_extras`, `host_not_ascii` | Die URL ist keine, ist nicht HTTP oder HTTPS, hat Zugangsdaten, eine Abfrage oder ein Fragment, oder einen Host, der nicht in seiner ASCII-Form ist |
| `token_required`, `token_for_other_server` | Es ist kein Token gespeichert, oder das gespeicherte ist für einen anderen Server |
| `unknown_archive_account` | Das Archiv-Konto existiert nicht |
| `invalid_public_url` | Die Adresse von Paperless im Browser ist keine Adresse des Webs oder enthält Zugangsdaten, eine Abfrage oder ein Fragment |
| `unknown_link_group` | Keine Gruppe hat die ID für den Link zu Paperless |
| `superuser_token_required`, `not_superuser` | Beim Anlegen des Suchkontos: Kein Token eines Superusers wurde eingegeben, oder das Token gehört keinem Superuser von Paperless |
| `search_account_exists` | Beim Anlegen des Suchkontos: Paperless hat den Benutzer `nextcloud-search` schon, der bleibt, wie er ist |
| `search_workflow_exists` | Beim Anlegen des Suchkontos mit **Jedes neue Dokument ansehen lassen**: Paperless hat den Workflow *Nextcloud search: view new documents* schon, der bleibt, wie er ist; lösche ihn, oder schalte die Wahl aus |
| `search_account_left` | Das Anlegen des Suchkontos ist auf halbem Weg gescheitert, und Paperless hat abgelehnt, den Benutzer, den Workflow oder beide wieder zu entfernen: Lösche in Paperless, was die Meldung nennt |
| `unauthorized` | Paperless hat das Token abgelehnt, mit HTTP 401 oder 403 |
| `not_found` | HTTP 404: Der Pfad der URL ist falsch |
| `redirect` | Die URL leitet weiter, und mit dem lokalen Netzwerk folgt Nextcloud keiner Weiterleitung |
| `http` | Ein anderer Status, etwa ein Fehler von Paperless mit 5xx oder HTTP 400 eines Proxys |
| `disallowed_host` | HTTP 400: Paperless hat den Hostnamen der URL abgelehnt, wie es Paperless-ngx 3.5 für jeden anderen als den Host von `PAPERLESS_URL` und `localhost` tut, sobald `PAPERLESS_URL` gesetzt ist; den Hostnamen in `PAPERLESS_ALLOWED_HOSTS` von Paperless einzutragen behebt es |
| `unsupported_version` | HTTP 406: Paperless ist älter als 2.16 und spricht Version 9 seiner API nicht; ein Update von Paperless-ngx behebt es |
| `newer_api` | HTTP 406 auf Version 10 der API, die neueste, die die App kennt, und nach der sie fragt, seit Paperless sie genannt hat: Paperless ist neuer als die App, und ein Update von Paperless Unified Search behebt es. Ein Paperless, das auf eine ältere Version zurückgesetzt oder aus einer älteren Sicherung wiederhergestellt wurde, antwortet ebenso, bis **Verbindung testen und speichern** es erneut fragt |
| `not_paperless` | Die Antwort ist keine Liste von Dokumenten von Paperless-ngx |
| `local_address` | Nextcloud hat die Adresse des lokalen Netzwerks verweigert |
| `tls`, `tls_handshake` | Nextcloud vertraut dem Zertifikat nicht oder konnte keine verschlüsselte Verbindung aufbauen |
| `unknown_host`, `timeout`, `unreachable` | Der Host lässt sich nicht auflösen, Paperless hat nicht rechtzeitig geantwortet, oder die Verbindung ist fehlgeschlagen |
| `internal` | Etwas nach dem Test ist fehlgeschlagen, etwa die Datenbank; das Protokoll von Nextcloud enthält es |

**Suche ausprobieren** und die persönlichen Einstellungen haben eigene Codes, neben denen einer fehlgeschlagenen Anfrage:

| Code | Bedeutet |
| --- | --- |
| `no_term`, `unknown_user` | **Suche ausprobieren** bekam keinen Begriff oder eine Benutzer-ID, die kein Konto hat |
| `not_configured`, `no_archive_account` | Die Suche hat keine Verbindung oder kein Archiv-Konto, das existiert |
| `unknown_document` | Paperless hat kein Dokument mit der ID eines Begriffs wie `like:412` oder `[P412]`, das sein Konto ansehen darf |
| `query_rejected` | Paperless kann den Begriff nicht lesen; bei der Suche des Dashboards mit dem `term` und bei den gespeicherten Suchen auch mit der Nummer seiner Zeile in `line` |
| `too_many_searches`, `search_too_long` | Mehr als 10 gespeicherte Suchen, oder eine mit mehr als 500 Zeichen |
| `not_allowed`, `not_signed_in` | HTTP 403, solange die Administratoren Benutzer nicht wählen lassen, oder HTTP 401 ohne Anmeldung |

Die [Fehlerbehebung](troubleshooting.de.md#wenn-der-test-der-verbindung-fehlschlägt) sagt, was gegen jeden zu tun ist.

## Die Suche und der Smart Picker

| | ID | Wo |
| --- | --- | --- |
| Der Suchanbieter | `paperless_unified_search_documents` | **Paperless-Dokumente** in der Suche von Nextcloud und `GET /ocs/v2.php/search/providers/paperless_unified_search_documents/search?term=…` in seiner OCS-API, mit `limit` (standardmäßig 5, bis zu 50) und `cursor` |
| Der Anbieter des Smart Pickers | `paperless_unified_search-documents` | **Paperless-Dokumente** im Smart Picker von Talk, Text, Deck und Mail |

[Aus Skripten und KI-Assistenten nutzen](usage.de.md#aus-skripten-und-ki-assistenten-nutzen) zeigt die Antwort der API.

## Die Widgets des Dashboards

### Neu in Paperless

- **ID:** `paperless_unified_search-recent`, *Neu in Paperless*, angeboten, sobald die Einstellungen ein Paperless und ein Archiv-Konto nennen, das existiert.
- **Einträge:** `GET /ocs/v2.php/apps/dashboard/api/v2/widget-items?widgets[]=paperless_unified_search-recent` mit `limit` (standardmäßig 7, bis zu 30), wie das Dashboard von Nextcloud und seine Apps sie anfragen: die neuesten Dokumente, die der Benutzer öffnen kann, jedes mit seinem Titel, einer Zeile mit dem Tag, an dem Paperless es hinzugefügt hat, seinem Korrespondenten, seinem Typ und bis zu zwei seiner Tags, dem Link und der Vorschau seiner Datei und als `sinceId` dem Moment, an dem Paperless es hinzugefügt hat; `sinceIds[paperless_unified_search-recent]` mit einem solchen Moment listet nur die Dokumente, die danach hinzugekommen sind.
- **Neu laden:** Das Web-Dashboard von Nextcloud fragt alle 5 Minuten erneut nach den Einträgen, solange es offen bleibt (`reload_interval` von `GET /ocs/v2.php/apps/dashboard/api/v1/widgets`).
- **Der Link unter der Liste:** *Mit dir geteilte Dateien*, die Ansicht von Dateien mit den Dateien, die andere mit dem Benutzer teilen; das Web-Dashboard von Nextcloud zeigt ihn, und sechs Dokumente, erst wenn die Liste voll ist; keiner für das Archiv-Konto.
- **Paperless:** Eine Anfrage nach den 25 Dokumenten, die es zuletzt hinzugefügt hat, höchstens einmal in der Minute für alle Benutzer gemeinsam, die der verteilte Cache von Nextcloud solange behält (mit einem Memory-Cache, wie Nextcloud ihn empfiehlt; ohne einen fragt jedes Dashboard Paperless); ein Paperless, das nicht antwortet, ruht ebenfalls eine Minute, und das Widget sagt *Paperless ist gerade nicht erreichbar.* Für einen Benutzer, der weniger davon öffnen kann, als das Widget zeigt, eine Anfrage für jede nächste Seite mit 25, bis zu den 100 neuesten, und mit `per-user` oder `per-user-shared` eine nach den 25 neuesten Dokumenten, die der eigene Benutzer des Benutzers in Paperless besitzt, jede ebenfalls eine Minute behalten; nach 5 Sekunden fragt das Widget nach keiner davon mehr und zeigt, was es gefunden hat. Dokumente eines Benutzers, die älter sind als all diese, zeigt die Suche, nicht das Widget.

### Meine Paperless-Suche

- **ID:** `paperless_unified_search-search`, mit dem Titel, den der Benutzer ihr gegeben hat, oder *Meine Paperless-Suche*, angeboten, wo es auch das andere ist, solange **Benutzern erlauben, Paperless in alle ihre Suchen einzubeziehen** an ist.
- **Weitere Listen:** `paperless_unified_search-search-2` bis `-5` für die zweite bis fünfte Suche des Benutzers, jede nur einem Benutzer angeboten, der sie gespeichert hat; alles Folgende gilt für jede.
- **Einträge:** wie oben, aber mit dem Datum des Dokuments am Anfang der Zeile und ohne `sinceId`, weil ein neuer Tag ein Dokument mit jedem Datum in die Liste bringt; `sinceIds` ändert nichts.
- **Der Knopf:** `setup`, *Suche wählen* oder *Suche ändern*, der zu den persönlichen Einstellungen führt; das Web-Dashboard von Nextcloud zeigt ihn, solange die Liste leer ist.
- **Paperless:** Eine Anfrage nach den 25 Dokumenten der Suche mit dem neuesten Datum, mit einem Memory-Cache höchstens einmal in der Minute für alle Benutzer mit derselben Suche und denselben Tags von Paperless Sync; eine für jede nächste Seite, solange der Benutzer zu wenige öffnen kann, bis zu 4 Seiten, oder bis zu 20, solange er keines öffnen kann, und keine nach 5 Sekunden.

## Die Benachrichtigungen über neue Dokumente

- **Der Job:** `OCA\PaperlessUnifiedSearch\BackgroundJob\NotifyNewDocuments`, alle fünf Minuten, soweit der Cron von Nextcloud es zulässt, ein Lauf nach dem anderen; `occ background-job:list --class='OCA\PaperlessUnifiedSearch\BackgroundJob\NotifyNewDocuments'` zeigt ihn.
- **Er läuft:** Solange **Benutzern Benachrichtigungen über neue Dokumente erlauben** an ist, Paperless verbunden ist, ein Archiv-Konto existiert und jemand Benachrichtigungen gewählt hat; sonst vergisst er seinen Fortschritt und fragt nichts.
- **Paperless:** Eine Anfrage je Lauf nach den neuen Dokumenten, und nur für ein Dokument mit einer Datei im Archiv-Konto eine Anfrage je unterschiedlicher gespeicherter Suche, wie [unten](#anfragen-an-paperless).
- **Grenzen:** 10 gespeicherte Suchen je Benutzer, von bis zu 500 Zeichen; 100 neue Dokumente je Lauf; 200 Dokumente, die auf ihre Dateien warten, bis zu zwei Tage lang, und auf die Kopien von Benutzern mit Tags, bis zu eine Stunde nach der Datei, oder etwa zehn Minuten, zwei Läufe des Jobs, solange ein Benutzer mit einer gespeicherten Ansicht keine Kopie hat; eine ID, die Paperless übersprungen hat, gilt eine Stunde lang als neu.
- **Ein neues Paperless unter derselben Adresse:** Sobald Paperless ein Dokument unter einer ID hinzufügt, die für den Job als gesehen gilt, wie ein neues oder eines aus einer älteren Sicherung es tut, macht der Job ab der höchsten ID weiter, die Paperless jetzt hat, und benachrichtigt niemanden über das, was es bis dahin enthält.
- **Pause nach einem Fehler:** 10, 20 und 40 Minuten, dann eine Stunde, bis Paperless wieder antwortet.
- **Die Einstellungen:** Sein Fortschritt, ein verzögert geladener Wert der Konfiguration der Apps, ändert sich nur mit Neuem: Jedes Schreiben dieser Konfiguration leert ihren Cache für ganz Nextcloud, also schreibt ein Lauf, der nichts Neues findet, nichts, der Zeitpunkt der letzten Antwort allein rückt höchstens einmal in der Stunde vor, und eine Pause löscht einen Fortschritt nur, wo einer gespeichert ist.
- **Die Benachrichtigung:** Eine je Benutzer und Lauf; das Subject `new_documents`, das Objekt `paperless_documents` mit der ID des neuesten Dokuments und die Parameter `count` und `documents` mit dem Titel, der ID und dem Pfad der Datei von bis zu drei.

## Anfragen an Paperless

Jede Anfrage an Paperless kommt vom Nextcloud-Server. Jede ist ein `GET`, das in Paperless nichts ändert, außer denen der Einrichtung mit einem Klick am Ende dieses Abschnitts. Die App liest unter der URL der Einstellungen:

- `/api/documents/` für eine Suche, das Dashboard, die Benachrichtigungen, den Tab in der Seitenleiste von Dateien, die Vorschauen von Links zu Dokumenten in Paperless und den Test der Verbindung;
- `/api/correspondents/`, `/api/document_types/` und `/api/tags/` für Namen und für die Tags, die manche Benutzer sehen dürfen;
- `/api/custom_fields/` für die Zusatzfelder eines Dokuments, nur wenn die Administratoren den Tab in der Seitenleiste von Dateien alles zeigen lassen;
- `/api/ui_settings/` beim Test der Verbindung dafür, was das Konto des Tokens darf;
- `/api/users/` für die Benutzernamen der Eigentümer, wenn Paperless Sync jedem Benutzer die Dokumente gibt, die ihm gehören.

### Was alle Anfragen gemeinsam haben

- **Header:** `Authorization: Token …`, `Accept: application/json; version=10`, oder `version=9` bei einem Paperless, das Version 10 nicht nennt, und `User-Agent: Nextcloud-Paperless-Unified-Search/<version>`.
- **Das Konto des Tokens:** **Anzeigen** (*View*) für Dokumente, Korrespondenten, Dokumenttypen, Tags, Notizen und UI-Einstellungen, und für Benutzer, wenn Paperless Sync jedem Benutzer die Dokumente gibt, die ihm gehören, für Zusatzfelder, wenn der Tab in der Seitenleiste von Dateien sie zeigt, und nichts anderes. Jede Antwort enthält nur die Dokumente, Korrespondenten, Typen und Tags, die das Konto ansehen darf: die ihm gehören, die ohne Eigentümer und die, deren Berechtigungen ihm oder einer seiner Gruppen das Ansehen erlauben; eine Notiz eines Dokuments passt auch ohne die Berechtigung, Notizen anzusehen, und Paperless-ngx 3.6.2 und neuer schicken die Wörter der Notiz nur mit ihr. [Was jede Berechtigung der Suche gibt](configure.de.md#was-jede-berechtigung-der-suche-gibt) sagt, was jede von ihnen bewirkt.
- **Zeit:** 3 Sekunden zum Verbinden, 10 Sekunden für die Antwort.
- **Ein zweiter Versuch:** Nur für eine Anfrage, die innerhalb von 3,5 Sekunden fehlgeschlagen ist, bevor sie eine Verbindung hatte, und deren Adresse Nextcloud nicht verweigert hat.
- **Weiterleitungen:** Ohne **Paperless läuft in meinem lokalen Netzwerk** bis zu 5, nie an eine Adresse des lokalen Netzwerks; Nextcloud lässt das Token bei einer Weiterleitung auf ein anderes Schema, einen anderen Host oder Port weg, was Paperless dann ablehnt, und behält es bei einer innerhalb desselben Servers. Mit dem Schalter keine.

### Wonach jede Anfrage fragt

- **Eine Suche:** `query` mit dem Begriff, `page`, `page_size=25` und `fields=id,title,created,correspondent,document_type,tags,owner,__search_hit__`, und für einen Benutzer, der nur die Dokumente mit bestimmten Tags sehen darf, `tags__id__in` mit den IDs dieser Tags, oder gar keine Anfrage, solange Paperless keinen davon hat; für einen Benutzer mit einer gespeicherten Ansicht `id__in` mit den IDs der Dokumente, die Paperless Sync ihm gegeben hat, bis zu 500, bei mehr kein Filter, und ohne eines gar keine Anfrage; bei Paperless 3 eine Anfrage, die es noch nicht verarbeiten kann, noch einmal mit `text` statt `query`.
- **Die Wörter einer Suche in längeren Wörtern:** Bei Paperless 3, wenn ein Begriff aus einfachen Wörtern weniger Dokumente findet, als eine Seite der Treffer fasst, `text` statt `query`, mit den Feldern, den Seiten und den Filtern der Suche, 3 Sekunden für die Antwort und ohne zweiten Versuch; und wenn die Wörter vorher ein Dokument gefunden haben, `query` mit dem Begriff, `id__in` mit den IDs der Dokumente, die der Benutzer öffnen darf, `page=1`, `page_size` und `fields=id`, für die, die schon Treffer sind.
- **Ein Dokument nach seiner Kennung:** Für einen Begriff wie `[P412]` allein `id__in=412` statt `query`, mit den Feldern und den Filtern einer Suche. Eine gespeicherte Suche der Benachrichtigungen wie `[P412]` fragt nach nichts.
- **Eine Suche nach ähnlichen Dokumenten:** Für einen Begriff wie `like:412` zuerst `id__in=412`, `page=1`, `page_size=1` und `fields=id,owner,tags`, nach denen die Suche entscheidet, ob der Benutzer dieses Dokument sehen darf, und erst dann `more_like_id=412` statt `query`, mit den Feldern, den Seiten und den Filtern einer Suche; keine Anfrage für eine ID über 2147483647, die kein Dokument haben kann.
- **Die Namen einer Seite:** `id__in` mit den IDs, die der Cache nicht enthält, und `page_size`, eine Anfrage je Art; 3 Sekunden für die Antwort und kein zweiter Versuch.
- **Das Dokument einer Datei, für den Tab in der Seitenleiste von Dateien:** Sobald ein Benutzer den Tab öffnet, und nur wenn die Datei für ein Dokument stehen kann: `id__in` mit seiner ID, `page=1`, `page_size=1` und `fields=id,title,created,correspondent,document_type,tags,owner`, mit 5 Sekunden für die Antwort und ohne zweiten Versuch, dann die Namen seines Korrespondenten und seines Typs wie oben. Sobald die Administratoren den Tab alles zeigen lassen, auch die Felder `archive_serial_number` und `custom_fields`, und dann `/api/tags/` und `/api/custom_fields/` mit `id__in` und `page_size` für die Farben der Tags und die Bedeutung der Zusatzfelder, die der Cache wie die Namen zehn Minuten lang für alle Benutzer behält; vom Dokument selbst bleibt nichts in einem Cache. Sobald sie ihn die Notizen zeigen lassen, auch das Feld `notes`. Für die Dokumente, auf die ein Zusatzfeld verweist, eine weitere Anfrage an `/api/documents/`, mit ihren IDs in `id__in`, höchstens 100, und `fields=id,title,owner,tags`, nach denen die App entscheidet, welche davon der Benutzer sieht.
- **Das Dokument eines eingefügten Links:** Jedes Mal, wenn Nextcloud nach der Vorschau eines Links zu einem Dokument in Paperless gefragt wird, und nur für einen Leser, der eine Datei öffnen kann, die für das Dokument stehen kann: dieselbe Anfrage wie für den Tab mit dem, was die Suche zeigt, und die Namen seines Korrespondenten und seines Typs. Bei einem Link wie `/asn/1287`, wer immer ihn liest: `archive_serial_number` mit der Nummer statt `id__in` und dieses Feld neben den anderen, an dem die App die Antwort prüft.
- **Der Test der Verbindung:** `page_size=1` und `fields=id`; sobald Paperless antwortet, `/api/ui_settings/` ohne Parameter, mit 3 Sekunden für die Antwort und ohne zweiten Versuch, für die Warnungen zum Konto des Tokens. Von der Antwort liest die App nur `user.is_superuser`, `user.is_staff` und `permissions`; einem Konto, das seine UI-Einstellungen nicht ansehen darf, antwortet Paperless mit HTTP 403, und die Warnungen bleiben unbekannt: `occ` und die Übersicht vergessen dann die eines früheren Tests, die eine Anfrage ohne Antwort, ein anderer Status oder eine Antwort, die kein JSON ist, behalten. Bei einem Konto, das kein Superuser ist und Dokumente ansehen darf, fragt sie dann nach den 25 neuesten mit `ordering=-added`, `page=1` und `fields=id,correspondent,document_type,tags` und nach den Namen ihrer Korrespondenten, Typen und Tags, wieder mit 3 Sekunden und ohne zweiten Versuch, für die Warnung zu denen, die einem anderen Benutzer gehören.
- **Die neuesten Dokumente des Dashboards:** `ordering=-added`, `page=1`, `page_size=25` und `fields=id,title,added,correspondent,document_type,tags,owner`, und `page=2` bis `4`, solange ein Benutzer zu wenige öffnen kann, dann `owner__id__in` mit der ID des eigenen Benutzers des Benutzers in Paperless; für einen Benutzer, der nur die Dokumente mit bestimmten Tags sehen darf, `tags__id__in` mit den IDs dieser Tags und kein `owner__id__in`, eine Seite, die der Cache für jede Menge von Tags getrennt behält, und gar keine Anfrage, solange Paperless keinen davon hat; für einen Benutzer mit einer gespeicherten Ansicht `id__in` mit den IDs der bis zu 500 neuesten Dokumente, die Paperless Sync ihm gegeben hat; höchstens einmal in der Minute für alle Benutzer, mit 5 Sekunden für die Antwort und ohne zweiten Versuch.
- **Die eigenen Suchen eines Benutzers auf dem Dashboard,** jede: `query` mit dem Begriff, `ordering=-created`, `page`, `page_size=25` und `fields=id,title,created,correspondent,document_type,tags,owner`, mit `tags__id__in` wie bei einer Suche, nie im einfachen Modus; für einen Begriff wie `like:412` zuerst die Frage nach diesem Dokument, wie bei einer Suche, und kein `ordering`; mit 5 Sekunden für die Antwort und ohne zweiten Versuch.
- **Die Benutzer von Paperless:** Nur mit der Zuordnung `per-user` oder `per-user-shared` von Paperless Sync: `/api/users/` mit `page` von 1 bis höchstens 10 und `page_size=1000`, nach der Nummer jeder Seite, nie nach dem Link der nächsten; 3 Sekunden für die Antwort und kein zweiter Versuch. Die App behält nur die ID und den Benutzernamen jedes Benutzers, zehn Minuten lang für alle Benutzer, oder ohne Memory-Cache für die eine Suche oder den einen Lauf des Jobs, nach Server und Token; nach HTTP 403 oder einer anderen Antwort, die keine Liste ist, fragt sie nach zehn Minuten wieder, nach einer Anfrage ohne Antwort nach einer Minute, und sofort nach dem Speichern der Einstellungen und in `occ paperless_unified_search:check`.
- **Jedes Dokument:** Nur `occ paperless_unified_search:check`: `ordering=id`, `page` von 1 bis höchstens 100 und `page_size=1000`, mit `fields=id` bei Version 10 der API, deren Listen nicht die IDs aller Dokumente nennen, und `fields=id,owner,tags` mit der Zuordnung `per-user` oder `per-user-shared` von Paperless Sync; 10 Sekunden für jede Antwort und kein zweiter Versuch.
- **Die Tags von Paperless:** Nur, solange Paperless Sync einen Benutzer nur die Dokumente mit bestimmten Tags sehen lässt: `/api/tags/` mit `page` von 1 bis höchstens 10 und `page_size=1000`, nach der Nummer jeder Seite, nie nach dem Link der nächsten; 3 Sekunden für die Antwort und kein zweiter Versuch. Die App behält die ID und den Namen jedes Tags, zehn Minuten lang für alle Benutzer, oder ohne Memory-Cache für die eine Suche oder den einen Lauf des Jobs, nach Server und Token, und macht aus den Namen der Tags eines Benutzers ihre IDs, gleich in welcher Schreibweise; nach HTTP 401 oder 403 fragt sie nach zehn Minuten wieder, nach jedem anderen Fehler nach einer Minute, und sofort nach dem Speichern der Einstellungen und in `occ paperless_unified_search:check`. Solange findet ein Benutzer mit Tags kein Dokument.
- **Die neuen Dokumente der Benachrichtigungen:** `ordering=-id`, `page=1`, `page_size=100`, `fields=id,title,owner,added` und `added__date__gte` mit dem Tag vor der letzten Antwort, was die Antwort kurz hält, mit einem Versuch, alle fünf Minuten, solange jemand Benachrichtigungen gewählt hat und Paperless antwortet; der erste Lauf fragt `page_size=1` ohne den Tag.
- **Eine gespeicherte Suche der Benachrichtigungen:** `query` mit dem Begriff, auf Paperless 3 bei einer Anfrage, die es nicht parsen kann, noch einmal `text` mit ihren Wörtern, `id__in` mit den neuen Dokumenten, die Dateien haben, `page=1`, `page_size` so viele wie diese und `fields=id`, mit einem Versuch, einmal je unterschiedlicher Suche und nur, wenn es solche Dokumente gibt. Solange Paperless Sync einen Benutzer nur die Dokumente mit bestimmten Tags sehen lässt, fragt der Job zuerst nach den Dokumenten, die auf ihre Dateien warten, mit `id__in`, `page=1`, `page_size` so viele wie diese und `fields=id,owner,tags`, mit einem Versuch, da ein Tag inzwischen dazugekommen oder weggefallen sein kann, und benachrichtigt einen solchen Benutzer nur über die mit einem seiner Tags. Für gespeicherte Suchen wie `like:412` fragt er einmal nach den Dokumenten, die sie nennen, mit denselben Feldern, und eine solche Suche findet nichts für einen Benutzer, dem dieses Dokument nicht angezeigt wird.
- **Die Prüfung einer gespeicherten Suche:** `query` mit dem Begriff, oder `more_like_id` für einen Begriff wie `like:412`, `page=1`, `page_size=1` und `fields=id`, mit einem Versuch, nie im einfachen Modus, einmal je Suche, die unter den genutzten neu ist, wenn ein Benutzer sie speichert, und für die Suche des Dashboards, wenn sie neu ist; nach einer Anfrage ohne Antwort keine für die weiteren.
- **Das Anlegen des Suchkontos:** Nur **Suchkonto anlegen und speichern** und `occ paperless_unified_search:setup --create-account`, mit dem Token eines Superusers und ohne Weiterleitungen: `POST` an `/api/users/`, `/api/token/`, `/api/workflows/`, `/api/documents/bulk_edit/` und `/api/bulk_edit_objects/`. Eine Einrichtung, die auf halbem Weg scheitert, sendet `DELETE` für den Benutzer und den Workflow, die sie hinzugefügt hat.

## Kompatibilität

| | Nextcloud 33 | Nextcloud 34 | Nextcloud 35 |
| --- | --- | --- | --- |
| **Paperless-ngx 3.x** (API 10) | End-to-End-Tests | End-to-End-Tests | End-to-End-Tests |
| **Paperless-ngx 2.16 bis 2.20** (API 9) | Unit-Tests | Unit-Tests | Unit-Tests |

- **Nextcloud:** Die End-to-End-Tests führen die App in jeder Version aus, die `appinfo/info.xml` unterstützt: in ihrem festgelegten Release in jedem Pull Request, der die App ändert, und bei jeder Änderung von `main`, wobei Renovate die festgelegten Releases binnen etwa einer Woche nach einem neuen Release nachzieht, und jeden Montag in ihrem aktuellen Release, sodass ein neues Release einer unterstützten Version, das die App bricht, binnen einer Woche ein Issue öffnet, und jeden Montag auch in der kommenden Version von Nextcloud, ihrer Beta oder ihrem Release Candidate.
- **Paperless-ngx:** Jede Anfrage nennt eine Version der API, also kann ein neues Release von Paperless die Treffer nicht unbemerkt ändern.
    - **Welche Version:** Version 10, wo die letzte Antwort von Paperless sie genannt hat, wie jedes 3.x, und sonst Version 9, die Paperless-ngx 2.16 und neuer sprechen. Lehnt Paperless eine mit HTTP 406 ab, fragt der Test der Verbindung einmal nach der anderen. Bei einem älteren Paperless und bei einem, das Version 10 nicht mehr spricht, sagt die Meldung, was zu aktualisieren ist.
    - **Die Vertragstests** prüfen die App gegen echtes Paperless-ngx, das letzte Release von 2.20 und das neueste von 3.x: die Felder, Daten, Ausschnitte, Seiten und Fehler einer Suche, die neuesten Dokumente des Dashboards und die Namen der Korrespondenten, Dokumenttypen und Tags. Sie laufen jede Woche und, als die Pflichtprüfungen `paperless (2)` und `paperless (3)`, in jedem Pull Request, der die App ändert, also erreicht keine Änderung, die sie bricht, `main`.
    - **Die End-to-End-Tests** fragen eine Nachbildung, die so antwortet wie Paperless-ngx 3.3.0, und die Unit-Tests prüfen die Antworten von 2.20 und 3.3, etwa dass nur Paperless 3 den einfachen Modus seiner Suche bekommt, den Paperless 2 nicht kennt.
    - **Vor Paperless-ngx 2.20.13** beantwortet Paperless eine Suche wie `like:412` nach einem Dokument, das es nicht hat, mit dem Fehler einer gescheiterten Suche. Die App wertet ihn für diesen Begriff allein als leeres Ergebnis, auch wenn der Index von Paperless versagt.
- **PHP:** 8.2 oder neuer, soweit Nextcloud es unterstützt; die Unit-Tests laufen auf 8.3, wie es PHPUnit 12 braucht.

## Datenflüsse

- **Der Browser oder eine App des Benutzers → Nextcloud.** Der Suchbegriff.
    - Wann: immer, wenn der Benutzer sucht.
- **Nextcloud → Paperless.** Der Begriff, die Seite und die Felder, mit denen zu antworten ist, und das API-Token.
    - Wann: mit eingeschaltetem **Verbundene Dienste durchsuchen**, nach der Wahl von **Paperless-Dokumente** im Smart Picker, über die API, bei jeder Suche eines Benutzers, der **Meine Paperless-Dokumente immer durchsuchen** gewählt hat, oder bei jeder Suche, wenn ein Administrator Paperless vertraut.
- **Paperless → Nextcloud.** Von jedem Dokument, das das Konto des Tokens ansehen darf: seine ID, sein Titel, sein Datum, die IDs seines Korrespondenten, seines Typs und seiner Tags und der Ausschnitt um den Begriff; die Versionen von Paperless und seiner API.
    - Wann: in jeder Antwort.
- **Nextcloud → Paperless.** Die Anfrage danach, was das Konto des Tokens darf, und nach den IDs und Namen der Korrespondenten, Typen und Tags seiner neuesten Dokumente, mit dem API-Token.
    - Wann: bei jedem Test der Verbindung: **Verbindung testen und speichern**, `occ paperless_unified_search:setup`, `test` und `check`.
- **Paperless → Nextcloud.** Der Benutzer des Tokens mit seiner ID und seinem Namen, ob er ein Superuser oder Staff ist, seine Gruppen, seine Berechtigungen und die seiner Gruppen und die Einstellungen der Weboberfläche von Paperless für ihn; die App behält nur die Warnungen, die daraus folgen, ob er ein Superuser oder Staff ist, und aus seinen Berechtigungen.
    - Wann: in jeder Antwort an ein Konto, das seine UI-Einstellungen ansehen darf.
- **Nextcloud → Paperless.** Der Benutzer, die Berechtigungen und der Workflow des Suchkontos, mit dem API-Token eines Superusers.
    - Wann: einmal, mit **Suchkonto anlegen und speichern** oder `occ paperless_unified_search:setup --create-account`.
- **Nextcloud → Der Browser oder eine App des Benutzers.** Von jedem Dokument, dessen Datei der Benutzer öffnen kann: sein Titel, sein Datum, die Namen seines Korrespondenten, seines Typs und bis zu zwei seiner Tags und sein Ausschnitt und der Link, die ID und der Pfad seiner Datei.
    - Wann: in jeder Antwort.
- **Nextcloud → Paperless.** Die Anfrage nach dem Dokument einer Datei und nach den Namen, den Farben seiner Tags, seinen Zusatzfeldern und seinen Notizen, wenn die Administratoren den Tab sie zeigen lassen, mit dem API-Token.
    - Wann: wenn ein Benutzer den Tab **Paperless** in der Seitenleiste einer Datei öffnet, die für ein Dokument stehen kann.
- **Nextcloud → Der Browser des Benutzers.** Vom Dokument dieser Datei: seine ID, sein Titel, sein Datum, sein Korrespondent und sein Typ; seine Tags, seine Archiv-Seriennummer, seine Zusatzfelder und seine Notizen mit ihren Verfassern nur, wenn die Administratoren den Tab sie zeigen lassen, und seine Adresse in Paperless nur für die, die sie gewählt haben.
    - Wann: in der Antwort auf diese Anfrage, nur für diesen Benutzer, die kein Cache behalten darf.
- **Nextcloud → Paperless.** Die Anfrage nach dem Dokument eines Links und nach den Namen seines Korrespondenten und seines Typs, mit dem API-Token.
    - Wann: wenn Nextcloud nach der Vorschau eines Links zu einem Dokument in Paperless gefragt wird, sobald die Einstellungen dessen Adresse nennen, für einen Leser, der eine Datei öffnen kann, die für das Dokument stehen kann, oder für jeden Leser eines Links mit einer Archiv-Seriennummer.
- **Nextcloud → Der Browser oder die App des Lesers.** Vom Dokument dieses Links: sein Titel, sein Datum, sein Korrespondent und sein Typ und die ID seiner Datei.
    - Wann: in der Vorschau, nur für diesen Leser; der Cache von Nextcloud und der Browser behalten sie bis zu einer Stunde, wie die jedes Links.
- **Nextcloud → Paperless.** Die Anfrage nach den 25 Dokumenten, die Paperless zuletzt hinzugefügt hat, und nach den nächsten oder denen eines Eigentümers, mit den Feldern, die das Dashboard zeigt, und das API-Token.
    - Wann: höchstens einmal in der Minute, wenn das Dashboard eines Benutzers das Widget zeigt.
- **Paperless → Nextcloud.** Von jedem dieser Dokumente, das das Konto des Tokens ansehen darf: seine ID, sein Titel, der Moment, an dem Paperless es hinzugefügt hat, und die IDs seines Korrespondenten, seines Typs und seiner Tags.
    - Wann: in jeder Antwort.
- **Nextcloud → Der Browser oder eine App des Benutzers.** Von jedem der neuesten Dokumente, dessen Datei der Benutzer öffnen kann: sein Titel, der Tag, an dem Paperless es hinzugefügt hat, sein Korrespondent, sein Typ und bis zu zwei seiner Tags und der Link und die Vorschau seiner Datei.
    - Wann: immer, wenn das Dashboard das Widget zeigt.
- **Nextcloud → Paperless.** Die gespeicherten Suchen der Benutzer, die Benachrichtigungen gewählt haben, unter den IDs der neuen Dokumente mit Dateien, und das API-Token.
    - Wann: einmal je unterschiedlicher Suche, wenn ein neues Dokument seine Datei hat, und einmal je neuer Suche, wenn ein Benutzer sie speichert.
- **Paperless → Nextcloud.** Die IDs und Titel der Dokumente, die es seit dem letzten Lauf hinzugefügt hat, und die IDs derer, die jede Suche findet.
    - Wann: alle fünf Minuten, solange jemand Benachrichtigungen gewählt hat.
- **Nextcloud → Der Browser oder eine App des Benutzers.** Die Anzahl der neuen Dokumente, die der Benutzer gewählt hat und öffnen kann, und von den neuesten drei der Titel, die ID und der Pfad der Datei.
    - Wann: wenn der Client seine Benachrichtigungen abruft.

<div class="diagram-wide" markdown tabindex="0" role="region" aria-label="Diagramm des Datenflusses einer Suche">

<picture>
  <source media="(prefers-color-scheme: dark)" srcset="images/diagrams/the-data-flow-of-a-search.de.dark.svg">
  <img src="images/diagrams/the-data-flow-of-a-search.de.svg" alt="Der Datenfluss einer Suche: Ein Benutzer sucht nach invoice. Die globale Suche gibt den Begriff, den Cursor, das Limit, den Datumsfilter und den Benutzer an den Suchanbieter. Ohne Begriff, Archiv-Konto oder Verbindung antwortet der Anbieter ohne Treffer und fragt Paperless nicht. Sonst fragt der Paperless-Client, bis die Seite mit Treffern voll ist, Paperless-ngx mit dem Token nach der Seite mit 25 Treffern, die den nächsten Treffer enthält, innerhalb der Tage des Datumsfilters und nur nach den Feldern, die ein Treffer zeigt, und Paperless antwortet mit der ID, dem Titel, dem Datum, den IDs des Korrespondenten, des Typs und der Tags und dem Ausschnitt der Dokumente 412, 389, 371 und weiterer und damit, ob es eine nächste Seite gibt. Ein Aufruf des Dateisuchers deckt alle Dokumente dieser Seite ab und liefert für jedes eine Datei des Archiv-Kontos mit seiner Kennung oder keine. Für die Dokumente mit Datei fragen die Namen Paperless über den Client nach den Korrespondenten, den Typen und den Tags, die der Cache nicht enthält, mit einer Anfrage je Art, und behalten ihre Namen zehn Minuten lang. Das wiederholt sich für höchstens 4 Seiten von Paperless, oder 20, solange noch kein Treffer gefunden ist, oder 3 Sekunden. Der Anbieter antwortet mit einem Eintrag für jedes Dokument mit Datei, bis zum Limit, mit der Vorschau der Datei oder dem Symbol ihres Typs, dem Titel, dem Datum in der Sprache des Benutzers, dem Korrespondenten, dem Typ und dem Ausschnitt, und, wenn er einen Treffer mehr gefunden hat, als die Seite fasst, mit dem versiegelten Cursor dieses Treffers, den er für die nächste Seite lässt.">
</picture>

</div>

Nextcloud speichert die Einstellungen in seiner App-Konfiguration, mit den Warnungen zum Konto des Tokens, die der letzte Test gefunden hat, das Token verschlüsselt in seinem Zugangsdatenmanager und den Verlauf der letzten 20 Probleme, ohne den Begriff, das Token und die Abfrage einer URL. Sein verteilter Cache behält die Namen der Korrespondenten, Typen und Tags zehn Minuten lang und eine Minute lang von bis zu den 100 neuesten Dokumenten und den 25 neuesten eines Benutzers von Paperless ihre IDs, Titel, Eigentümer, die Momente, an denen Paperless sie hinzugefügt hat, und die IDs ihrer Korrespondenten, Typen und Tags, für alle Benutzer; vom Text der Dokumente wird nichts gespeichert. Die [Architektur](architecture.md#data-flow) erklärt jeden Schritt und das [Sicherheitsdesign](security.md), was jeden davon schützt.

## Sicherheit und Datenschutz

**Das API-Token** bleibt auf dem Server:

- Nur der verschlüsselte Zugangsdatenmanager von Nextcloud speichert es. Es geht nie an den Browser zurück und nur an den Paperless-Server, für den es gespeichert wurde.
- Das Speichern der Einstellungen und das Trennen der Verbindung fragen nach dem Passwort des Administrators, wenn es in den letzten 30 Minuten nicht bestätigt wurde.
- `occ` nimmt das Token von seiner Standardeingabe oder aus einer Umgebungsvariablen, nie von der Befehlszeile, wo andere es lesen könnten.
- Das Token eines Superusers, das das Suchkonto anlegt, dient nur dazu und wird nie gespeichert oder protokolliert.

**Nextcloud entscheidet, wer was sieht:**

- Ein Dokument erscheint nur für einen Benutzer, der seine Datei öffnen kann, die des Archiv-Kontos oder die des Eigentümers, den Paperless Sync nennt, und sie nur lesen darf: Eine Datei, die der Benutzer ändern darf, könnte die Kennung jedes Dokuments tragen. Die Einstellungen, `occ paperless_unified_search:check` und die Übersicht warnen vor jeder Freigabe des Archivs, die Änderungen erlaubt.
- Ein Benutzer, den Paperless Sync nur die Dokumente mit bestimmten Tags sehen lässt, trifft überall, wo die App ein Dokument zeigt, nur auf die, die in Paperless einen davon tragen, und einer mit einer gespeicherten Ansicht nur auf die, die Paperless Sync in seine Dateien gelegt hat.
- Das Dashboard, die Benachrichtigungen, der Tab in der Seitenleiste von Dateien, der Link des Smart Pickers und die Vorschau eines Links zu einem Dokument in Paperless folgen derselben Regel. Der Tab und die Vorschau zeigen nicht mehr von einem Dokument als die Suche, außer ein Administrator lässt den Tab die Tags, die Archiv-Seriennummer und die Zusatzfelder oder die Notizen zeigen.
- **Suche ausprobieren** zeigt Administratoren, welche Dokumente ein Benutzer findet, nur mit ihren IDs, Titeln und Tags. Das Audit-Protokoll der App *Auditing / Logging* (`admin_audit`) hält fest, wer als wer gesucht hat, gleich bei welcher Protokollstufe, ebenso das Protokoll von Nextcloud auf der Stufe info, beide ohne den Begriff.

**Suchbegriffe gehen nur nach einer Wahl an Paperless,** von Server zu Server, nie vom Browser:

- wenn der Benutzer **Verbundene Dienste durchsuchen** einschaltet, in den persönlichen Einstellungen **Meine Paperless-Dokumente immer durchsuchen** gewählt hat oder im Smart Picker **Paperless-Dokumente** wählt, oder wenn ein Client die API nach dieser Suche fragt;
- bei jeder Suche jedes Benutzers, wenn ein Administrator **Paperless immer in die globale Suche einbeziehen** einschaltet;
- aus den gespeicherten Suchen der Benachrichtigungen, die ein Hintergrundjob schickt, sobald Dokumente mit Dateien neu sind, wie die persönlichen Einstellungen über dem Feld sagen.

**Was in Nextcloud bleibt:** die Einstellungen, das Token und die letzten 20 Probleme der Suche, ohne das Token, den Suchbegriff und die Abfrage einer URL. Der Cache behält Namen zehn Minuten lang und die neuesten Dokumente, ohne ihren Text, eine Minute lang. Kein Dokument und kein Index wird gespeichert.

**Das lokale Netzwerk bleibt geschützt.** **Paperless läuft in meinem lokalen Netzwerk** hebt den Schutz von Nextcloud nur für die Anfragen dieser App an die Paperless-URL der Einstellungen auf, die keiner Weiterleitung folgen.

**Jedes Release lässt sich prüfen:** Es hat SBOMs als SPDX und CycloneDX, die Hinweise zu seinen Abhängigkeiten, eine abgetrennte Signatur und öffentliche Build-Provenienz von Sigstore. Psalm, CodeQL, Gitleaks und Dependency Review prüfen jeden Pull Request, und OpenSSF Scorecard jede Woche das Repository.

Das [Sicherheitsdesign](https://github.com/Dennis-Otto/paperless-unified-search/blob/main/docs/security.md) nennt die Bedrohungen, ihre Gegenmaßnahmen und die Risiken, die bleiben, und [SECURITY.md](https://github.com/Dennis-Otto/paperless-unified-search/blob/main/SECURITY.md) sagt, wie du ein Sicherheitsproblem meldest; beide auf Englisch.

## Das Protokoll von Nextcloud

Die App schreibt in das Protokoll von Nextcloud mit `app` auf `paperless_unified_search`, nie mit dem Begriff oder dem Token. Die Meldungen sind auf Englisch:

| Stufe | Meldung | Bedeutet |
| --- | --- | --- |
| Warning | The test of the connection to Paperless failed: *reason* (*error*) | **Verbindung testen und speichern** ist fehlgeschlagen; der Grund ist der `code` der Routen oben |
| Error | The settings of Paperless Unified Search could not be saved (*error*) | Etwas nach dem Test ist fehlgeschlagen, etwa die Datenbank |
| Warning | The search account could not be set up in Paperless: *reason* (*error*) | **Suchkonto anlegen und speichern** ist fehlgeschlagen; der Grund ist der `code` der Routen oben, und der Fehler ist ohne das Token des Superusers |
| Info | *admin* created the search account *account* in Paperless | **Suchkonto anlegen und speichern** hat geklappt; das Audit-Protokoll hält es auch fest |
| Warning | Paperless unified search failed (*error*) | Eine Suche ist fehlgeschlagen; *Probleme der Suche* enthält sie auch |
| Warning | Paperless unified search left out *n* result(s) it could not show (*error*) | Treffer, deren Dateien nicht geantwortet haben, wurden weggelassen |
| Warning | Paperless unified search skipped *n* file(s) it could not read (*error*) | Dateien des Archivs, die Nextcloud nicht lesen konnte |
| Warning | Paperless unified search looks for the files of each document on its own … | Eine Version von Nextcloud, deren Abfrage des Datei-Caches die App noch nicht kennt: Die Suche funktioniert trotzdem, mit einer Abfrage je Dokument statt einer je Seite |
| Warning | The stored Paperless API token can't be decrypted … | Das `secret` der `config.php` hat sich geändert: Gib das Token erneut ein |
| Warning | The notifications about new Paperless documents try again in *n* seconds (*error*) | Der Job konnte Paperless nicht fragen oder die Dateien nicht suchen und pausiert |
| Warning | *n* saved search(es) of the notifications about new Paperless documents failed (*error*), of the users *users*: they find nothing in this run | Paperless hat den Lauf beantwortet, aber diese Suchen nicht, etwa einen Platzhalter, der zu lange dauerte: Sie haben nichts gefunden, und alle anderen bekommen trotzdem ihre Benachrichtigungen |
| Warning | A user got no notification about new Paperless documents (*error*) | Die Dateien dieses Benutzers haben nicht geantwortet, oder Nextcloud hat die Benachrichtigung abgelehnt; die anderen haben ihre bekommen |
| Info | Paperless refused *n* saved search(es) of the notifications about new documents, of the users *users*: they find nothing until the users correct them in their personal settings | Diese Suchen haben in diesem Lauf nichts gefunden, etwa eine, die gespeichert wurde, bevor die persönlichen Einstellungen eine neue Suche prüften, oder eine, die ein neueres Paperless anders liest; das Protokoll nennt die Benutzer, deren Suchen es sind, nicht die Suchen |
| Info | Paperless added *n* or more documents between two runs of the notifications about new documents: older ones get none | Ein großer Import |
| Debug | Paperless rejected the query of a search with HTTP *status* | Eine Anfrage, die noch getippt wird, oder eine Seite nach der letzten: kein Problem |

## Deinstallieren

1. **Verbindung trennen** in den Einstellungen. Das löscht die URL, das Token, die Schalter, das Archiv-Konto, die Version von Paperless, den Fortschritt der Benachrichtigungen über neue Dokumente und den Verlauf der Probleme; nur `diagnostics_pending` bleibt, mit den Schlüsseln, die Nextcloud von jeder App führt, etwa `enabled` und `installed_version`.
2. **Die App entfernen:** `occ app:remove paperless_unified_search` deaktiviert sie und löscht ihren Code; oder *Apps → Deaktivieren* und *Entfernen* im Browser. Nextcloud behält die App-Konfiguration einer entfernten App: `occ config:list paperless_unified_search` listet, was übrig ist, und `occ config:app:delete paperless_unified_search <key>` löscht einen Schlüssel. Die Wahlen der Benutzer bleiben als ihre Benutzereinstellungen `always_search` und `new_document_alerts`, letztere mit ihren gespeicherten Suchen, die `occ user:setting <user> paperless_unified_search always_search --delete` und dasselbe mit `new_document_alerts` löschen.
3. **In Paperless** löschst du das API-Token oder das Konto der Suche: Ein Token, das Nextcloud vergessen hat, funktioniert weiter, bis auch Paperless es vergisst.

Die Dateien des Archivs und ihre Freigaben bleiben, wie sie sind: Sie gehören dem Archiv-Konto und der Synchronisierung, nicht dieser App. Ohne **Verbindung trennen** bleibt das verschlüsselte Token im Zugangsdatenmanager von Nextcloud, unter `paperless_unified_search.api-token`, bis die App wieder installiert und getrennt wird.
