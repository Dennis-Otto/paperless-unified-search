---
description: "Von nichts bis zur ersten Suche mit Docker: Nextcloud, Paperless-ngx, Paperless Sync und Paperless Unified Search in einem Netzwerk, für Docker Compose und für Nextcloud All-in-One."
---

# Von nichts bis zur ersten Suche mit Docker

[Installieren](install.de.md) und [Einrichten](configure.de.md) erklären jeden Schritt und jede Wahl. Diese Seite ist der kurze Weg für die häufigste Einrichtung zu Hause, beide Anwendungen in Docker auf einem Rechner: etwa eine halbe Stunde, in der Docker die meiste Zeit herunterlädt. Am Ende findet eine Suche in Nextcloud ein Dokument über die Wörter darin.

Fang an, wo du stehst:

- **Du hast noch keines von beiden:** Geh jeden Schritt durch.
- **Du hast beide, in Docker:** [Bring sie in ein Netzwerk](#du-hast-beide-schon) und mach dann mit [dem Archiv-Konto](#2-das-archiv-konto-anlegen) weiter.
- **Du hast Nextcloud All-in-One:** [Lass Paperless seinem Netzwerk beitreten](#mit-nextcloud-all-in-one) und mach dann mit [dem Archiv-Konto](#2-das-archiv-konto-anlegen) weiter.

Um es zuerst anzusehen, ohne etwas auf Dauer einzurichten, startet [die Demo](install.de.md#in-drei-minuten-ausprobieren) alles mit Beispieldokumenten in einem Befehl.

## 1. Nextcloud und Paperless starten

Speichere das als `compose.yaml` in einem eigenen Ordner. Beide Anwendungen teilen sich das Netzwerk der Datei, in dem Nextcloud Paperless als `http://paperless:8000` erreicht:

```yaml
name: documents

x-nextcloud: &nextcloud
  image: nextcloud:35-apache
  restart: unless-stopped
  depends_on: [db, redis]
  volumes:
    - nextcloud:/var/www/html

services:
  nextcloud:
    <<: *nextcloud
    ports:
      - "127.0.0.1:8080:80"
    environment:
      POSTGRES_HOST: db
      POSTGRES_DB: nextcloud
      POSTGRES_USER: nextcloud
      POSTGRES_PASSWORD: ${DATABASE_PASSWORD}
      REDIS_HOST: redis
      NEXTCLOUD_ADMIN_USER: admin
      NEXTCLOUD_ADMIN_PASSWORD: ${ADMIN_PASSWORD}
      NEXTCLOUD_TRUSTED_DOMAINS: localhost

  # The background jobs of Nextcloud, which bring new documents over from Paperless.
  cron:
    <<: *nextcloud
    entrypoint: /cron.sh

  paperless:
    image: ghcr.io/paperless-ngx/paperless-ngx:latest
    restart: unless-stopped
    depends_on: [redis]
    ports:
      - "127.0.0.1:8000:8000"
    environment:
      PAPERLESS_REDIS: redis://redis:6379
      PAPERLESS_SECRET_KEY: ${PAPERLESS_SECRET_KEY}
      PAPERLESS_ADMIN_USER: admin
      PAPERLESS_ADMIN_PASSWORD: ${ADMIN_PASSWORD}
      PAPERLESS_OCR_LANGUAGE: eng
    volumes:
      - paperless-data:/usr/src/paperless/data
      - paperless-media:/usr/src/paperless/media

  db:
    image: postgres:18-alpine
    restart: unless-stopped
    environment:
      POSTGRES_DB: nextcloud
      POSTGRES_USER: nextcloud
      POSTGRES_PASSWORD: ${DATABASE_PASSWORD}
    volumes:
      - db:/var/lib/postgresql

  redis:
    image: redis:8-alpine
    restart: unless-stopped

volumes:
  nextcloud:
  paperless-data:
  paperless-media:
  db:
```

Erzeuge seine Passwörter in die Datei `.env` daneben und starte alles:

```sh
umask 077
for name in DATABASE_PASSWORD ADMIN_PASSWORD PAPERLESS_SECRET_KEY; do
  echo "$name=$(openssl rand -hex 24)"
done > .env
docker compose up --detach
```

Melde dich nach ein paar Minuten als `admin`, mit dem `ADMIN_PASSWORD` aus `.env`, bei Nextcloud unter <http://localhost:8080> und bei Paperless unter <http://localhost:8000> an, und gib Paperless ein erstes Dokument: Zieh ein PDF auf seine Webseite. Für Dokumente in einer anderen Sprache als Englisch nenne sie in `PAPERLESS_OCR_LANGUAGE`, etwa `deu+eng`.

Beide lauschen nur auf diesem Rechner. Um sie von anderen aus zu erreichen, stell einen Reverse Proxy mit HTTPS davor, wie die Dokumentation von [Nextcloud](https://docs.nextcloud.com/server/latest/admin_manual/configuration_server/reverse_proxy_configuration.html) und [Paperless](https://github.com/paperless-ngx/paperless-ngx/wiki/Using-a-Reverse-Proxy-with-Paperless-ngx) es beschreibt, und setz `PAPERLESS_ALLOWED_HOSTS: paperless` zusammen mit `PAPERLESS_URL`: Sonst lehnt Paperless den Namen ab, unter dem Nextcloud es fragt.

## 2. Das Archiv-Konto anlegen

Ein eigenes Nextcloud-Konto besitzt die Dateien aller Dokumente, hier `paperless`. `occ` fragt nach seinem Passwort:

```sh
docker compose exec --user www-data nextcloud php occ user:add --display-name="Paperless archive" paperless
```

Niemand muss sich täglich damit anmelden: Es teilt seine Dateien mit denen, die sie sehen dürfen, in [Schritt 5](#5-das-archiv-teilen-und-suchen).

## 3. Die Dokumente in Nextcloud bringen

[Paperless Sync](https://github.com/Dennis-Otto/paperless-sync) schreibt jedes Dokument von Paperless in die Dateien des Archiv-Kontos, mit der Kennung des Dokuments im Namen, etwa `[P412]`. Installiere beide Apps:

```sh
docker compose exec --user www-data nextcloud php occ app:install paperless_sync
docker compose exec --user www-data nextcloud php occ app:install paperless_unified_search
docker compose restart nextcloud
```

Durch den Neustart findet der Webserver die Seiten der neuen Apps.

Dann, in Nextcloud als `admin`, unter **Administrationseinstellungen → Paperless Sync**:

1. Gib die URL `http://paperless:8000` ein, wähle **Paperless läuft in meinem lokalen Netzwerk** und nimm `paperless` als den Benutzer, dem das Archiv gehört.
2. Öffne **Ein Konto für die App in Paperless anlegen**, gib das API-Token des `admin` von Paperless ein, das **Mein Profil** (*My Profile*) im Menü von Paperless zeigt, und wähle **Konto anlegen und speichern**.
3. Wähle **Geplante Synchronisation aktivieren** und speichere. Die Dokumente erscheinen innerhalb des Intervalls, das du einstellst, oder sofort mit:

```sh
docker compose exec --user www-data nextcloud php occ paperless_sync:run
```

## 4. Die Suche verbinden

Das legt in Paperless ein zweites Konto an, das nur ansehen darf, und speichert die Verbindung. Das Token des `admin` von Paperless geht von einem Container zum anderen und wird nirgends gespeichert:

```sh
docker compose exec -T paperless python3 manage.py drf_create_token admin \
  | sed -n 's/^Generated token \([0-9a-f]*\) .*/\1/p' \
  | docker compose exec -T --user www-data nextcloud php occ paperless_unified_search:setup \
    --url=http://paperless:8000 --allow-local --create-account --token-stdin
```

Im Browser macht **Administrationseinstellungen → Paperless Unified Search** dasselbe: Das Formular beginnt mit der Adresse von Paperless Sync. Prüfe jetzt die ganze Einrichtung:

```sh
docker compose exec --user www-data nextcloud php occ paperless_unified_search:check
```

Es sagt, dass Paperless antwortet, wie viele Dokumente eine Datei haben und mit wem das Archiv geteilt ist: noch mit niemandem.

## 5. Das Archiv teilen und suchen

Melde dich bei Nextcloud als `paperless` an, öffne in *Dateien* das Menü des Ordners mit den Dokumenten und teile ihn mit dir selbst oder mit einer Gruppe, als **Nur anzeigen**. Melde dich dann als du selbst an, öffne die Suche, schalte **Verbundene Dienste durchsuchen** ein, in Nextcloud 35 die Schaltfläche **Mehr von verbundenen Diensten**, und tippe ein Wort, das *in* deinem Dokument steht: Es erscheint unter **Paperless-Dokumente**, und ein Klick öffnet seine Datei.

Kein Dokument? Frag als `admin` nach dem Grund, für einen Benutzer und ein Wort:

```sh
docker compose exec --user www-data nextcloud php occ paperless_unified_search:search jamie invoice --explain
```

Die [Fehlerbehebung](troubleshooting.de.md) geht die Ursachen eine nach der anderen durch.

## Du hast beide schon

Zwei Projekte von Compose haben jedes sein eigenes Netzwerk, also kann Nextcloud den Namen von Paperless nicht auflösen. Lass Paperless dem Netzwerk von Nextcloud beitreten: `docker network ls` zeigt seinen Namen, etwa `nextcloud_default`. In der `compose.yaml` von Paperless, deren Dienst meist `webserver` heißt:

```yaml
services:
  webserver:
    networks:
      default:
      nextcloud:
        aliases: [paperless]

networks:
  nextcloud:
    external: true
    name: nextcloud_default
```

Nach `docker compose up --detach` im Ordner von Paperless erreicht Nextcloud es als `http://paperless:8000`, gleich welche Ports es veröffentlicht. Setzt die Umgebung von Paperless `PAPERLESS_URL`, füge daneben `PAPERLESS_ALLOWED_HOSTS=paperless` hinzu.

Das fragt Paperless aus dem Container von Nextcloud, hier mit dem Dienst `app`, und antwortet mit einer Zahl: `200` oder `302`, wenn Paperless erreichbar ist, `400`, solange es den Namen ablehnt:

```sh
docker compose exec app curl --silent --output /dev/null --write-out '%{http_code}\n' http://paperless:8000/
```

## Mit Nextcloud All-in-One

All-in-One nennt sein Netzwerk `nextcloud-aio` und den Container von Nextcloud `nextcloud-aio-nextcloud`. Lass Paperless ihm beitreten wie [oben](#du-hast-beide-schon), mit `name: nextcloud-aio` als externem Netzwerk. Die Befehle dieser Seite beginnen dann anders:

```sh
sudo docker exec --user www-data -it nextcloud-aio-nextcloud php occ paperless_unified_search:check
```

`sudo docker restart nextcloud-aio-nextcloud` startet ihn nach der Installation der Apps neu, und seine Hintergrundjobs laufen schon. Beim Befehl aus [Schritt 4](#4-die-suche-verbinden), der das Token aus dem anderen Container liest, schreib `sudo docker exec --interactive --user www-data nextcloud-aio-nextcloud` statt `docker compose exec -T --user www-data nextcloud`, und im ersten Teil den Namen des Containers von Paperless.

Die Schritte dieser Seite wurden mit Docker Compose durchgegangen. Die für All-in-One folgen seiner Dokumentation: Passt einer nicht zu deiner Version, [sag Bescheid](https://github.com/Dennis-Otto/paperless-unified-search/discussions).

## Weiter

- [Suchen](usage.de.md) zeigt, was die Suche, der Smart Picker, das Dashboard und die Benachrichtigungen für alle tun.
- [Einrichten](configure.de.md) erklärt jede Einstellung und [die Berechtigungen des Kontos in Paperless](configure.de.md#ein-paperless-konto-für-die-suche).
