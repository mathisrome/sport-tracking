# Production

The production stack is `compose.prod.yaml`, a standalone file modelled on Axignis App's: it is never
merged with `compose.yaml` (the dev stack). It runs two containers:

| Service | What it does |
|---|---|
| `php` (`sport-tracking-php`) | FrankenPHP, image `frankenphp_prod` of the `Dockerfile`, plain HTTP on port 80; migrates the database at start (`frankenphp/docker-entrypoint.sh`) |
| `worker` | `messenger:consume async`: sends the mails (invitations) |

The database is not in the stack: it is a managed MariaDB at OVH, reached through `DATABASE_URL`.
Dev, tests and CI run MariaDB 11.8 in a container (`compose.yaml`).

Profile photos are kept in the `avatars` volume (`public/uploads/avatars`).

## Reverse proxy

No port is published: the stack sits behind the shared Caddy reverse proxy (`axignis/axignis-reverse-proxy`),
which terminates HTTPS. On the server, the external network must exist once
(`docker network create axignis-reverse-proxy`), and the proxy's `Caddyfile` gets the site:

```
sport-tracking.example.com {
    reverse_proxy sport-tracking-php:80
}
```

Symfony trusts `X-Forwarded-*` from private addresses only (`TRUSTED_PROXIES: private_ranges`, read by
`config/packages/framework.yaml`), so it sees the client IP and HTTPS. As for Axignis App, that trusts
every container of the shared network, not only the proxy.

## Server folder

The server folder is not a checkout: it holds only `compose.yaml` (a copy of `compose.prod.yaml`) and a
`.env` written by hand, read both by Compose and by the containers:

```dotenv
TAG=v1.0.0
APP_SECRET=<openssl rand -hex 32>
DEFAULT_URI=https://sport-tracking.example.com
DATABASE_URL=mysql://<user>:<password>@<host>:<port>/<database>?serverVersion=<version>-MariaDB&charset=utf8mb4
MERCURE_JWT_SECRET=<openssl rand -hex 32>
MAILER_DSN=smtp://user:pass@smtp.example.com:587
MAILER_FROM="Sport Tracking <no-reply@sport-tracking.example.com>"
```

`DEFAULT_URI` is used for the absolute links of mails sent by the worker. `DATABASE_URL` takes the host,
port, user and database given by OVH; percent-encode the password if it isn't URL-safe, and set
`<version>` to the exact version of the OVH database (`SELECT VERSION();`, e.g. `11.4.5`, giving `serverVersion=11.4.5-MariaDB`).
The server's IP must be allowed in the OVH database's authorised IPs. Compose refuses to start without
`APP_SECRET`, `DATABASE_URL` and `MERCURE_JWT_SECRET`. The other settings keep the defaults the image took from the repository's
`.env` at build time.

## Build, start and update

The image is built from a clean checkout, never in the server folder (its `.env` would end up in the
image), then pushed:

```sh
docker build --target frankenphp_prod --platform linux/amd64 -t ghcr.io/mathisrome/sport-tracking/php:v1.0.0 .
docker push ghcr.io/mathisrome/sport-tracking/php:v1.0.0
```

On the server, with `TAG` set in `.env`:

```sh
docker compose pull && docker compose up -d --wait
docker compose logs -f php worker
```

`php` migrates the database when it starts; `worker` waits for `php` to be healthy.
