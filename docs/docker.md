---
description: "From nothing to the first search with Docker: Nextcloud, Paperless-ngx, Paperless Sync and Paperless Unified Search in one network, for Docker Compose and for Nextcloud All-in-One."
---

# From nothing to the first search with Docker

[Install](install.md) and [Configure](configure.md) explain each step and each choice. This page is the short way for the most common set-up at home, both applications in Docker on one machine: about half an hour, most of which Docker spends on downloads. At its end, a search in Nextcloud finds a document by the words inside it.

Start where you are:

- **You have neither yet:** go through every step.
- **You have both, in Docker:** [put them into one network](#you-have-both-already), then go on with [the archive account](#2-create-the-archive-account).
- **You have Nextcloud All-in-One:** [let Paperless join its network](#with-nextcloud-all-in-one), then go on with [the archive account](#2-create-the-archive-account).

To look first, without setting anything up for good, [the demo](install.md#try-it-in-three-minutes) starts all of it with example documents in one command.

## 1. Start Nextcloud and Paperless

Save this as `compose.yaml` in a folder of its own. Both applications share the network of the file, in which Nextcloud reaches Paperless as `http://paperless:8000`:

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

Generate its passwords into the file `.env` beside it, and start everything:

```sh
umask 077
for name in DATABASE_PASSWORD ADMIN_PASSWORD PAPERLESS_SECRET_KEY; do
  echo "$name=$(openssl rand -hex 24)"
done > .env
docker compose up --detach
```

After a few minutes, sign in as `admin`, with the `ADMIN_PASSWORD` of `.env`, to Nextcloud at <http://localhost:8080> and to Paperless at <http://localhost:8000>, and add a first document to Paperless: drop a PDF onto its web page. For documents in another language than English, name it in `PAPERLESS_OCR_LANGUAGE`, such as `deu+eng`.

Both listen on this machine alone. To reach them from others, put a reverse proxy with HTTPS in front of them, as the documentation of [Nextcloud](https://docs.nextcloud.com/server/latest/admin_manual/configuration_server/reverse_proxy_configuration.html) and [Paperless](https://github.com/paperless-ngx/paperless-ngx/wiki/Using-a-Reverse-Proxy-with-Paperless-ngx) describes, and set `PAPERLESS_ALLOWED_HOSTS: paperless` together with `PAPERLESS_URL`: otherwise Paperless refuses the name by which Nextcloud asks it.

## 2. Create the archive account

A Nextcloud account of its own owns the files of all documents, here `paperless`. `occ` asks for its password:

```sh
docker compose exec --user www-data nextcloud php occ user:add --display-name="Paperless archive" paperless
```

Nobody needs to sign in with it every day: it shares its files with the people who may see them, in [step 5](#5-share-the-archive-and-search).

## 3. Bring the documents into Nextcloud

[Paperless Sync](https://github.com/Dennis-Otto/paperless-sync) writes each document of Paperless into the files of the archive account, with the marker of the document in its name, such as `[P412]`. Install both apps:

```sh
docker compose exec --user www-data nextcloud php occ app:install paperless_sync
docker compose exec --user www-data nextcloud php occ app:install paperless_unified_search
docker compose restart nextcloud
```

The restart lets the web server find the pages of the new apps.

Then, in Nextcloud as `admin`, under **Administration settings → Paperless Sync**:

1. Enter the URL `http://paperless:8000`, select **Paperless runs in my local network**, and pick `paperless` as the user who owns the archive.
2. Open **Create an account for the app in Paperless** and enter the API token of the `admin` of Paperless, which **My Profile** in the menu of Paperless shows, and select **Create the account and save**.
3. Select **Enable scheduled synchronization** and save. The documents appear within the interval that you set, or at once with:

```sh
docker compose exec --user www-data nextcloud php occ paperless_sync:run
```

## 4. Connect the search

This creates a second account in Paperless, which may only view, and saves the connection. The token of the `admin` of Paperless goes from one container to the other and is stored nowhere:

```sh
docker compose exec -T paperless python3 manage.py drf_create_token admin \
  | sed -n 's/^Generated token \([0-9a-f]*\) .*/\1/p' \
  | docker compose exec -T --user www-data nextcloud php occ paperless_unified_search:setup \
    --url=http://paperless:8000 --allow-local --create-account --token-stdin
```

In the browser, **Administration settings → Paperless Unified Search** does the same: the form starts with the address of Paperless Sync. Now check the whole set-up:

```sh
docker compose exec --user www-data nextcloud php occ paperless_unified_search:check
```

It says that Paperless answers, how many documents have a file, and with whom the archive is shared: with nobody yet.

## 5. Share the archive, and search

Sign in to Nextcloud as `paperless`, open the menu of the folder with the documents in *Files*, and share it with yourself, or with a group, as **View only**. Then sign in as yourself, open the search, switch on **Search connected services**, in Nextcloud 35 the button **More from connected services**, and type a word that stands *inside* your document: it shows under **Paperless documents**, and a click opens its file.

No document? As `admin`, ask why, for a user and a word:

```sh
docker compose exec --user www-data nextcloud php occ paperless_unified_search:search jamie invoice --explain
```

[Troubleshooting](troubleshooting.md) goes through the causes one by one.

## You have both already

Two Compose projects have a network each, so Nextcloud can't resolve the name of Paperless. Let Paperless join the network of Nextcloud: `docker network ls` shows its name, such as `nextcloud_default`. In the `compose.yaml` of Paperless, whose service is mostly called `webserver`:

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

After `docker compose up --detach` in the folder of Paperless, Nextcloud reaches it as `http://paperless:8000`, whatever ports it publishes. When the environment of Paperless sets `PAPERLESS_URL`, add `PAPERLESS_ALLOWED_HOSTS=paperless` beside it.

This asks Paperless from the container of Nextcloud, here with the service `app`, and answers with a number: `200` or `302` when Paperless can be reached, `400` while it refuses the name:

```sh
docker compose exec app curl --silent --output /dev/null --write-out '%{http_code}\n' http://paperless:8000/
```

## With Nextcloud All-in-One

All-in-One names its network `nextcloud-aio` and the container of Nextcloud `nextcloud-aio-nextcloud`. Let Paperless join it as [above](#you-have-both-already), with `name: nextcloud-aio` as the external network. The commands of this page then start in another way:

```sh
sudo docker exec --user www-data -it nextcloud-aio-nextcloud php occ paperless_unified_search:check
```

`sudo docker restart nextcloud-aio-nextcloud` restarts it after the installation of the apps, and its background jobs run already. For the command of [step 4](#4-connect-the-search), which reads the token from the other container, write `sudo docker exec --interactive --user www-data nextcloud-aio-nextcloud` in place of `docker compose exec -T --user www-data nextcloud`, and the name of the container of Paperless for the first part.

The steps of this page were gone through with Docker Compose. Those for All-in-One follow its documentation: when one doesn't fit your version, [say so](https://github.com/Dennis-Otto/paperless-unified-search/discussions).

## Next

- [Search](usage.md) shows what the search, the smart picker, the dashboard and the notifications do for everyone.
- [Configure](configure.md) explains every setting, and [the permissions of the account in Paperless](configure.md#a-paperless-account-for-the-search).
