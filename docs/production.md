# Production

The production stack is `compose.prod.yaml`, a standalone file modelled on Axignis App's: it is never
merged with `compose.yaml` (the dev stack). It runs two containers:

| Service | What it does |
|---|---|
| `php` (`sport-tracking-php`) | FrankenPHP, image `frankenphp_prod` of the `Dockerfile`, plain HTTP on port 80; migrates the database at start (`frankenphp/docker-entrypoint.sh`) |
| `worker` | `messenger:consume async scheduler_default`: sends the mails (invitations, publications, forgotten passwords), ends the rests between sets and notifies the athletes' devices; runs the daily tasks (below) |

The database is not in the stack: it is a managed MariaDB at OVH, reached through `DATABASE_URL`.
Dev, tests and CI run MariaDB 11.8 in a container (`compose.yaml`).

Profile photos are kept in the `avatars` volume (`public/uploads/avatars`).

## Daily tasks

The worker runs them itself (Symfony Scheduler, `src/Schedule.php`): no cron on the server. `bin/console debug:scheduler`
lists them.

- 04:00 UTC, `app:accounts:delete-inactive`: deletes the accounts unused for two years and warned by mail at least 30
  days before, then warns those that reach two years within 30 days (`App\Service\InactiveAccounts`). A warning the mail
  server refuses is logged and tried again the next day; that account isn't deleted. The mail server must therefore be set
  (`MAILER_DSN`): the default, `null://null`, accepts every mail and sends none.

## Reverse proxy

No port is published: the stack sits behind the shared Caddy reverse proxy (`axignis/axignis-reverse-proxy`),
which terminates HTTPS. On the server, the external network must exist once
(`docker network create axignis-reverse-proxy`), and the proxy's `Caddyfile` gets the site:

```
sport-tracking.mathisrome.fr {
    reverse_proxy sport-tracking-php:80
}
```

Symfony trusts `X-Forwarded-*` from private addresses only (`TRUSTED_PROXIES: private_ranges`, read by
`config/packages/framework.yaml`), so it sees the client IP and HTTPS. As for Axignis App, that trusts
every container of the shared network, not only the proxy.

## Server folder

The server folder is not a checkout: it holds `compose.yaml` (a copy of `compose.prod.yaml`) and
`deploy.sh`, both copied by each deploy, and a `.env` written by hand, read both by Compose and by the
containers:

```dotenv
TAG=v0.1.0
APP_SECRET=<openssl rand -hex 32>
DEFAULT_URI=https://sport-tracking.mathisrome.fr
DATABASE_URL=mysql://<user>:<password>@<host>:<port>/<database>?serverVersion=<version>-MariaDB&charset=utf8mb4
MERCURE_JWT_SECRET=<openssl rand -hex 32>
HEALTH_DATA_KEY=<openssl rand -base64 32, see below>
MAILER_DSN=smtp://user:pass@smtp.example.com:587
MAILER_FROM="Sport Tracking <no-reply@sport-tracking.mathisrome.fr>"
VAPID_PUBLIC_KEY=<see below>
VAPID_PRIVATE_KEY=<see below>
PRIVACY_CONTROLLER="<name of the person or company that answers for the users' data>"
PRIVACY_CONTACT=<their email address>
```

`DEFAULT_URI` is used for the absolute links of mails sent by the worker, and tells the push services who sends the
notifications: Apple refuses them all unless it is a real HTTPS address. `DATABASE_URL` takes the host,
port, user and database given by OVH; percent-encode the password if it isn't URL-safe, and set
`<version>` to the exact version of the OVH database (`SELECT VERSION();`, e.g. `11.4.5`, giving `serverVersion=11.4.5-MariaDB`).
The server's IP must be allowed in the OVH database's authorised IPs. Compose refuses to start without
`APP_SECRET`, `DATABASE_URL`, `MERCURE_JWT_SECRET`, `HEALTH_DATA_KEY`, `PRIVACY_CONTROLLER` and `PRIVACY_CONTACT`: the last two are
shown on the public privacy page (`/privacy`), and stay out of the repository. The other settings keep the defaults the image took from the repository's
`.env` at build time.

The two `VAPID_*` keys sign the notifications sent to the athletes' devices (end of a rest, publications). Without both,
the app works but offers no notification. Print a pair with `bin/console app:push:create-keys` and paste both
lines into `.env`. On the server, once a version that has the command is deployed:

```sh
docker compose run --rm --no-deps --entrypoint docker-php-entrypoint php php bin/console app:push:create-keys
docker compose up -d --wait php && docker compose up -d worker   # after editing .env
```

The private key stays in that file: never in the repository. Keep the same pair from then on: a device subscribes
with the public key, so a new pair cuts off every device already registered until its owner's next visit to the app. The worker must be able to reach the push services over HTTPS (Google, Mozilla, Apple, Microsoft).

`HEALTH_DATA_KEY` encrypts what athletes say about their body: the check-ins, and their notes on a session or an
exercise, with their coach's comments (`HealthDataCipher`). Someone who opens the database, or gets a copy of it, can't read them without the key.
Create it once, on the server (the command leaves an existing key alone):

```sh
grep -q '^HEALTH_DATA_KEY=' .env || printf '\nHEALTH_DATA_KEY=%s\n' "$(openssl rand -base64 32)" >> .env
```

**Keep a copy of the key in a password manager, away from the server and from the database backups.** Lost, that
data is lost for good: nobody can decrypt it, and a restored backup needs the key it was written with. Never change it once
the app has written with it: what was written before becomes unreadable. An unusable key stops the first deploy that needs it, before
the database changes.

## Deploy (a tag)

Production is deployed by pushing a tag of a commit on `main`; tagging is a human's call. The app is in
beta, so versions stay at `0.x` (`v0.1.0`, then `v0.2.0` for new features, `v0.1.1` for a fix):

```sh
git tag v0.1.0 origin/main && git push origin v0.1.0
```

`.github/workflows/deploy.yaml` then checks that the commit is on `main`, runs the CI (skipped when
`main`'s already passed on that commit: `docs/ci.md`), builds the image
(`frankenphp_prod`, `linux/amd64`) and pushes it to GHCR as `ghcr.io/mathisrome/sport-tracking/php:<tag>`
and `latest`. Over SSH, it copies `compose.prod.yaml` to `<PROJECT_DIR>/compose.yaml` with
`.github/deploy/deploy.sh`, which pulls the image, migrates the database in a throwaway container (on a
failed migration the old version keeps serving, except when health data is encrypted: see "Undoing the encryption of health data"), writes `TAG` into `.env` and restarts the stack. The job
fails if `<APP_URL>/login` still doesn't answer 200 after 24 tries (a few minutes). It keeps the 10 latest images on GHCR.

To roll back (a migration isn't undone), on the server (to a version from before the encryption of health data, first
follow "Undoing the encryption of health data" below): set `TAG=<older tag>` in `.env`, then
`docker compose pull && docker compose up -d --remove-orphans && docker compose up -d --wait php`
(`--wait` on `php` only: the worker has no healthcheck). That takes one of the 10 kept images. Re-running
the workflow of an older tag also works, but only within 30 days of its run, and it rebuilds the image.

The workflow reads the GitHub environment `production` (Settings, then Environments):

| Name | Kind | Value |
|---|---|---|
| `APP_URL` | variable | the site's URL, e.g. `https://sport-tracking.mathisrome.fr` |
| `SSH_HOST`, `SSH_USER`, `SSH_PORT` | variables | the server (port 22 by default) |
| `SSH_KNOWN_HOSTS` | variable | the server's host key: `ssh-keyscan -p <port> <host>`, checked by hand |
| `PROJECT_DIR` | variable | the server folder: `/var/www/sport-tracking` |
| `SSH_PRIVATE_KEY` | secret | a key for deployments only, whose public key is in the server user's `authorized_keys` |
| `GHCR_USERNAME`, `GHCR_TOKEN` | variable, secret | an account and a token with `read:packages`, for the server to pull the image |

The server user must be able to run `docker`. Before the first tag, create the server folder and its
`.env` (above) and the external network, and add the site to the reverse proxy's `Caddyfile`.

A tag runs the `deploy.yaml` of its own commit, so the "commit on `main`" check can be removed by
anyone who can push a branch and a tag. What keeps the server's key safe is in the repository settings:

- a tag ruleset (Settings, Rules, Rulesets) on `refs/tags/v*` that restricts creation, update and
  deletion, with only the admins allowed to bypass it;
- on the `production` environment, "Deployment branches and tags": selected tags `v*` only.

The image package is created by the workflow's first push, linked to the repository. If it was pushed
by hand first, give the repository the Admin role in the package settings ("Manage Actions access"),
or the workflow can neither push nor clean it up.

### Undoing the encryption of health data

The three migrations `Version20261225170000` to `Version20261225170200` rename the columns of the check-ins and of the athletes'
notes, then encrypt them. From the first one on, a version from before them can't open a session any more, so
if one of them fails, every page that reads sessions is in error until this is settled. Nothing is lost: fix the cause and deploy the same tag again, it carries on where it stopped.

To go back to an older version instead, undo them first, with the image that has them and its key. The data goes back in clear:

```sh
TAG=<the tag that has them> docker compose run --rm --no-deps --entrypoint docker-php-entrypoint php \
    php bin/console doctrine:migrations:execute --down --no-interaction \
    'DoctrineMigrations\Version20261225170200' 'DoctrineMigrations\Version20261225170100' 'DoctrineMigrations\Version20261225170000'
```

If the deploy failed on `Version20261225170000` or `Version20261225170100`, give the last name only: nothing is encrypted yet.
The older version then serves again. It shows a coach's comment written meanwhile as encrypted text on the athlete's home page:
nothing is lost, a newer version reads it again.

## By hand

The image is built from a clean checkout, never in the server folder (its `.env` would end up in the
image), then pushed:

```sh
docker build --target frankenphp_prod --platform linux/amd64 -t ghcr.io/mathisrome/sport-tracking/php:v0.1.0 .
docker push ghcr.io/mathisrome/sport-tracking/php:v0.1.0
```

On the server, with `TAG` set in `.env`:

```sh
docker compose pull && docker compose up -d --remove-orphans && docker compose up -d --wait php
docker compose logs -f php worker
```

`php` migrates the database when it starts; `worker` waits for `php` to be healthy.
