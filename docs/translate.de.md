---
description: "Eine Übersetzung von Paperless Unified Search korrigieren oder eine Sprache hinzufügen: die Kataloge in l10n/, die Texte des App Stores, die Wörter von Nextcloud, was die Prüfung der Übersetzungen prüft, und der Pull Request."
---

# Übersetzen

[Sprachen](configure.de.md#sprachen) · [FAQ](faq.de.md) · [Mitwirken](https://github.com/Dennis-Otto/paperless-unified-search/blob/main/CONTRIBUTING.md)

Die App spricht Englisch, Deutsch, Französisch, Spanisch, Niederländisch, vereinfachtes und traditionelles Chinesisch. Die französischen, spanischen, niederländischen und chinesischen Texte sind mit Hilfe einer KI entstanden, mit den Wörtern, die Nextcloud selbst in diesen Sprachen verwendet, und warten darauf, dass Muttersprachler sie lesen: Ein Wort, das dir in Nextcloud falsch klingt, ist einen Pull Request wert, und eine Sprache, die die App noch nicht spricht, ebenso. Du brauchst einen Texteditor oder den Editor von GitHub, kein PHP und keinen Build.

<picture>
  <source media="(prefers-color-scheme: dark)" srcset="images/diagrams/how-a-translation-reaches-its-readers.de.dark.svg">
  <img src="images/diagrams/how-a-translation-reaches-its-readers.de.svg" alt="Wie eine Übersetzung ihre Leser erreicht: Eine Übersetzerin korrigiert oder ergänzt einen Text in l10n/fr.json, dem Katalog des Französischen, und die Zusammenfassung und die Beschreibung auf Französisch in appinfo/info.xml. node scripts/check-l10n.mjs --write schreibt aus dem Katalog l10n/fr.js, das der Browser lädt. Die Prüfung der Übersetzungen fragt dann, ob jeder Text des Codes seine Übersetzung hat, mit seinen Platzhaltern und den Formen seiner Plurale, ob l10n/fr.js dasselbe enthält wie l10n/fr.json und ob appinfo/info.xml eine Zusammenfassung und eine Beschreibung auf Französisch hat. Wenn nicht, nennt ihre Ausgabe jedes Problem und seine Lösung. Wenn ja, wird der Pull Request gemergt und veröffentlicht, und Nextcloud zeigt die Suche, das Dashboard und die Einstellungen jedem Konto mit der Sprache Französisch auf Französisch, und der App Store zeigt die Zusammenfassung und die Beschreibung auf Französisch.">
</picture>

## Die Sprachen

| Sprache | Katalog | Spricht dich an mit | Geschrieben von |
| --- | --- | --- | --- |
| Englisch | die Texte im Code | *you* | dem Maintainer |
| Deutsch | `l10n/de.json`, und `l10n/de_DE.json` für *Deutsch (Förmlich: Sie)* | *du*, und *Sie* | dem Maintainer |
| Französisch | `l10n/fr.json` | *vous* | einer KI, wartet auf Durchsicht |
| Spanisch | `l10n/es.json` | *tú* | einer KI, wartet auf Durchsicht |
| Niederländisch | `l10n/nl.json` | *je* | einer KI, wartet auf Durchsicht |
| Vereinfachtes Chinesisch | `l10n/zh_CN.json` | *您* | einer KI, wartet auf Durchsicht |
| Traditionelles Chinesisch, wie man es in Taiwan schreibt | `l10n/zh_TW.json` | *您* | einer KI, wartet auf Durchsicht |

Nextcloud nimmt den Katalog der Sprache eines Kontos und die englischen Texte des Codes, wo die App keinen Katalog in dieser Sprache hat. Es nimmt einen Katalog nur für genau diese Sprache: Ein Konto mit einer regionalen Variante, etwa *Español (México)*, `es_MX`, braucht einen eigenen Katalog, auch einen, der `l10n/es.json` kopiert. Darum liest ein Konto mit *正體中文（香港）*, `zh_HK`, die App auf Englisch: Der Katalog des traditionellen Chinesisch ist der von Taiwan, `zh_TW`.

## Wo die Texte sind

- **`l10n/<language>.json`**, etwa `l10n/fr.json`: die Texte, die PHP zeigt, in der Suche und ihren Treffern, im Widget *Neu in Paperless* des Dashboards, in den persönlichen und den Administrationseinstellungen und in den Warnungen der Übersicht. Korrigiere die Texte hier.
- **`l10n/<language>.js`**: dieselben Texte für den Browser, der die Meldungen der Einstellungen zeigt. Ein Befehl schreibt sie aus der `.json`; bearbeite sie nie von Hand.
- **`appinfo/info.xml`**: der Eintrag im App Store, `<summary lang="fr">` mit einer Zeile und `<description lang="fr">` mit der Seite der App in Markdown. Der App Store liest ihn mit jedem Release. Die Website hat nur Seiten auf Englisch und Deutsch, also verlinkt die Beschreibung einer anderen Sprache die englische Dokumentation.

## Wie ein Katalog sich liest

Jede Zeile verbindet einen Text des Codes, auf Englisch, mit seiner Übersetzung:

```json
{
  "translations": {
    "Paperless documents": "Documents Paperless",
    "The archive account %s does not exist.": "Le compte d’archive %s n’existe pas.",
    "The request failed (HTTP {status}).": "La requête a échoué (HTTP {status}).",
    "_%n user_::_%n users_": ["%n utilisateur", "%n utilisateurs", "%n utilisateurs"]
  },
  "pluralForm": "nplurals=3; plural=(n == 0 || n == 1) ? 0 : n != 0 && n % 1000000 == 0 ? 1 : 2;"
}
```

- **Der englische Text links bleibt, wie er ist,** Zeichen für Zeichen: Der Code sucht die Übersetzung über ihn. Ändere nur den Text rechts.
- **Platzhalter bleiben,** etwa `%s`, `%1$s`, `%n`, `{status}` und `{account}`: Die App setzt dort einen Namen, eine Zahl oder einen Link ein. Die Wörter um sie herum dürfen wandern, und `%1$s` und `%2$s` dürfen die Plätze tauschen.
- **Ein Plural,** dessen Text `_singular_::_plural_` lautet, hat so viele Formen, wie `pluralForm` mit `nplurals` nennt: Deutsch und Niederländisch eins und andere, Französisch und Spanisch drei, Chinesisch eine für jede Zahl. Nextcloud wählt für Französisch und Spanisch aber nur *eins* oder *andere* (Form 0 oder 1), nie die dritte Form für Millionen. Darum wiederholt die mittlere Form die Form *andere*, wie in Nextclouds eigenen Katalogen; sonst schlägt `scripts/check-l10n.mjs` fehl. `pluralForm` ist die des Katalogs von Nextcloud selbst für die Sprache.
- **Die Wörter von Nextcloud:** Ein Wort, das auch Nextcloud zeigt, bekommt die Übersetzung von Nextcloud, etwa *Search connected services*, auf Französisch *Rechercher dans les services connectés*, auf Spanisch *Buscar servicios conectados*, auf Niederländisch *Verbonden diensten zoeken*, auf vereinfachtem Chinesisch *搜索已连接的服务* und auf traditionellem *搜尋已連結的服務*; die [Kataloge des Servers von Nextcloud](https://github.com/nextcloud/server/tree/master/core/l10n) haben sie. Die Wörter von Paperless, etwa die Berechtigung *View* für *Correspondents*, bekommen die von Paperless-ngx in der Sprache.
- **Die Wörter von Paperless Sync:** Wo [Paperless Sync](https://github.com/Dennis-Otto/paperless-sync), der Begleiter dieser App, dasselbe benennt, etwa das Archiv, die Kennung, das API-Token oder die Korrespondenten, nimmt eine Übersetzung sein Wort in der Sprache, damit sich die beiden Apps wie eine lesen.
- **Traditionelles Chinesisch ist kein vereinfachtes Chinesisch in anderen Zeichen:** Es nimmt die Wörter der Kataloge von Nextcloud und Paperless-ngx für Taiwan, etwa *檔案* für eine Datei, *資料夾* für einen Ordner, *帳號* für ein Konto, *使用者* für einen Benutzer, *分享* für eine Freigabe und *關聯方* für den Korrespondenten, wo vereinfachtes Chinesisch *文件*, *文件夹*, *账号*, *用户*, *共享* und *往来方* hat; *文件* selbst ist im vereinfachten Chinesisch eine Datei, in Taiwan aber ein Dokument, wie in Paperless-ngx. Die Anmeldedatenverwaltung von Nextcloud, die das API-Token aufbewahrt, ist ihr *憑證管理器*, wie in *全域憑證*, nie *認證資訊管理器*, und ein Client ist ein *客戶端*, wie Nextcloud sie für Taiwan schreibt und auch Paperless Sync sie nimmt. Ein Text, der Zeichen für Zeichen aus `l10n/zh_CN.json` umgewandelt ist, liest sich in Taiwan falsch.
- **Französische Typografie:** ein geschütztes Leerzeichen vor `:`, `;`, `?` und `!` und innerhalb von `«` und `»`, wie Nextcloud Französisch schreibt.
- **Chinesische Typografie:** die Satzzeichen voller Breite des Chinesischen, etwa `，`, `。`, `：` und `（）`, mit den Anführungszeichen `“”` im vereinfachten und `「」` im traditionellen Chinesisch, wie Nextcloud sie hat, den Gedankenstrich doppelt, `——`, ohne Leerzeichen, etwa `已設定——留空即保持不變`, und ein Leerzeichen zwischen einem chinesischen Wort und einem Wort in lateinischen Buchstaben, einer Zahl oder einem Platzhalter, etwa `Paperless 文件` und `%n 個新文件`.

## Eine Übersetzung korrigieren

1. Öffne den Katalog in [`l10n/`](https://github.com/Dennis-Otto/paperless-unified-search/tree/main/l10n) auf GitHub, etwa `fr.json`, und bearbeite ihn mit dem Stift; GitHub legt einen Fork und einen Branch für dich an. Oder bearbeite die Datei in einem Klon in deinem Editor.
2. Ändere die Übersetzung rechts. Für den App Store ändere `<summary lang="fr">` oder `<description lang="fr">` in `appinfo/info.xml`.
3. Schreib den Katalog des Browsers neu und prüfe die Übersetzungen, mit Node.js:

    ```sh
    node scripts/check-l10n.mjs --write
    node scripts/check-l10n.mjs
    ```

    Ohne Node.js öffne den Pull Request trotzdem: Seine Prüfung nennt jedes Problem mit seiner Lösung, und der Fix-Bot schreibt den Katalog des Browsers für dich oder schlägt ihn bei einem Fork vor.

4. Öffne einen Pull Request mit einem Titel wie `fix(l10n): correct the French of the dashboard` und schreib in seine Beschreibung, was falsch klang. Jeder Commit braucht ein Sign-off, `git commit -s`; der Editor von GitHub fügt es hinzu, wenn du sein Kästchen ankreuzt. [CONTRIBUTING.md](https://github.com/Dennis-Otto/paperless-unified-search/blob/main/CONTRIBUTING.md) hat den Rest.

## Eine Sprache hinzufügen

1. Kopiere `l10n/de.json` nach `l10n/<language>.json`, benannt mit dem Code der Sprache in Nextcloud, etwa `it` für Italienisch oder `pt_BR` für brasilianisches Portugiesisch, den Namen der Dateien in den [Katalogen des Servers von Nextcloud](https://github.com/nextcloud/server/tree/master/core/l10n).
2. Übersetze jeden Text rechts und setze `pluralForm` auf die aus `core/l10n/<language>.json` von Nextcloud, mit so vielen Formen für jeden Plural, wie sie nennt.
3. Füge `<summary lang="it">` und `<description lang="it">` zu `appinfo/info.xml` hinzu, nach denen der anderen Sprachen, übersetzt aus den englischen; die Beschreibung endet mit dem Link auf die englische Dokumentation. `lang` ist der Code der Sprache im App Store: die Sprache allein, etwa `it`, und `de` für `de_DE`, aber ein eigener Code für die wenigen Varianten, die das [Schema des App Stores](https://apps.nextcloud.com/schema/apps/info.xsd) nennt, etwa `pt-br` für `pt_BR`, `zh-hans` für `zh_CN` und `zh-hant` für `zh_TW`. Die Prüfung unten nennt ihn.
4. Führe die beiden Befehle oben aus, die `l10n/<language>.js` schreiben und jeden Katalog prüfen.
5. Nenne die Sprache dort, wo die anderen genannt sind: [Sprachen](configure.de.md#sprachen) in `README.md` und `README.de.md`, die FAQ in `docs/faq.md` und `docs/faq.de.md`, die Tabelle oben auf dieser Seite und ihrem englischen Zwilling, die Sprachen des App Stores in `tests/Unit/AppInfo/AppStoreListingTest.php` und die Versionen von Nextcloud in der neuen Beschreibung für `scripts/check-project.sh`, etwa `- Nextcloud 33 a 35`.
6. Öffne einen Pull Request mit einem Titel wie `feat(l10n): speak Italian`, der die Sprache mit dem nächsten Release ausliefert.

## Was die Prüfung prüft

`node scripts/check-l10n.mjs` läuft mit `bash scripts/check.sh` und in jedem Pull Request und schlägt fehl, wenn:

- ein Text des Codes in einem Katalog keine Übersetzung hat oder ein Katalog einen Text übersetzt, den kein Code mehr verwendet;
- eine Übersetzung leer ist oder andere Platzhalter hat als ihr Text;
- ein Plural eine andere Zahl von Formen hat, als die `pluralForm` seines Katalogs nennt;
- ein Katalog für den Browser, `l10n/<language>.js`, etwas anderes enthält als seine `l10n/<language>.json`;
- `appinfo/info.xml` keine Zusammenfassung oder keine Beschreibung für den App Store in der Sprache eines Katalogs hat, wobei eine regionale Variante wie `de_DE` die ihrer Sprache nimmt, `de`, und eine Variante, die der App Store kennt, die ihres Codes, etwa `zh-hans` für `zh_CN` und `zh-hant` für `zh_TW`;
- Chinesisch, in einem Katalog oder für den App Store, einen Gedankenstrich einfach schreibt, `—`, oder mit einem Leerzeichen neben `——`, oder traditionelles Chinesisch ein Wort des vereinfachten Chinesisch in seinen Zeichen, etwa *日誌* für ein Protokoll oder *用戶* für einen Benutzer, oder ein Wort, für das Nextcloud in Taiwan ein anderes schreibt, etwa *認證資訊* für Anmeldedaten: Das Problem nennt das Wort, das die Kataloge von Nextcloud für Taiwan stattdessen schreiben, etwa *記錄檔*, *使用者* oder *憑證*. `taiwanWords` in `scripts/check-l10n.mjs` führt die Wörter des vereinfachten Chinesisch, dieselben, die Paperless Sync prüft, und `nextcloudWords` die anderen. `node scripts/check-l10n.mjs --write` schreibt die Gedankenstriche neu, als `——` ohne Leerzeichen, und der Fix-Bot führt es in einem Pull Request aus; ein Wort änderst du selbst, da ein Wort des vereinfachten Chinesisch mehr als ein Wort Taiwans haben kann.

Jedes Problem nennt die Datei, den Text und die Lösung. Eine gute Übersetzung von einer schlechten unterscheiden kann die Prüfung nicht: Dafür braucht es Muttersprachler.
