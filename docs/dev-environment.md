# Dev environment

Everything runs in Docker (FrankenPHP): there is no PHP, Composer or Symfony CLI on the host.

## Stacks

- Start with `docker compose up -d --wait`, then `docker compose exec php bin/console ...` and
  `docker compose exec php composer ...`.
- Dev stacks sit behind one shared Traefik (`compose.proxy.yaml`; start it once with
  `docker compose -f compose.proxy.yaml up -d`, else `up` fails on "network sport-tracking-proxy not
  found"). Each checkout is its own compose project with its own database, at
  `http://<project>.localhost`: http://sport-tracking.localhost for the main checkout,
  `http://<worktree folder>.localhost` for a worktree, Mailpit at `http://mail.<project>.localhost`.
  http://localhost lists every running stack with its links (`docker/proxy/index.html`, read from
  the Traefik API).
- A never-migrated dev database (new worktree, `docker compose down -v`) gets the fixtures from
  `frankenphp/docker-entrypoint.sh`. A new stack's first Tailwind build downloads the binary: pages
  answer 500 for about a minute.
- Front-end: AssetMapper + Tailwind v4 (`symfonycasts/tailwind-bundle`); the `tailwind` compose
  service runs `tailwind:build --watch`, built CSS lands in `var/tailwind/`.
- `var/` is a container-only volume: files there are invisible from the host. To run an
  ad-hoc PHP script, pipe it: `docker compose exec -T php php < script.php`.

## Mail

Mails are queued on the Messenger `async` transport and sent by the `worker` compose service to
Mailpit (`http://mail.<project>.localhost`); after changing a message handler,
`docker compose restart worker`. In tests the transport is `in-memory://`: read mails with
`assertQueuedEmailCount()` / `getMailerMessage()`.

## Databases and fixtures

- `doctrine:fixtures:load -n` purges the dev DB. Test accounts
  `claude.{admin,coach,sportif}@sport-tracking.test`, password `UserFixtures::PASSWORD`.
- Missing `app_test` DB: `bin/console --env=test doctrine:database:create`, then
  `--env=test doctrine:migrations:migrate -n`. Tests failing on `Undefined column` = the test DB
  lags behind the migrations: run that migrate again (it is not migrated with the dev DB).

## Troubleshooting

- When something fails, read `var/log/dev.log` and the web profiler (`/_profiler`) before changing
  code.
- After a Dockerfile change (e.g. a recipe adding a PHP extension), rebuild with
  `docker compose up -d --build`. Symptoms of a stale image: `php` stuck "health: starting"
  on "Waiting for database" (`could not find driver`), or restarting on "requires php >=X"
  (`docker compose logs php`).
- Caddy "mkdir /data/caddy/pki: permission denied": volumes created by root before the `nonroot`
  image. Fix once:
  `docker compose run --rm --no-deps --user root --entrypoint chown php -R nonroot:nonroot /data /config /app/var`.
- Makers prompt on a terminal by default, which hangs a non-interactive shell: pass every argument
  up front with `--no-interaction`; if a maker still needs input, hand-write the code.
- Moving classes in bulk: script it in Python (namespace from the PSR-4 path, `re.escape` for
  references), never zsh `echo`/perl on `App\...` strings; then add `use` lines for classes that
  shared the old namespace and check with `lint:container` + phpunit.
