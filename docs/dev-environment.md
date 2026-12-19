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

## Cloud session

In a Claude Code cloud session (claude.ai/code, a project thread), the same stack runs in the VM. The
session-start hook (`.claude/hooks/session-start.sh`) starts it in the background with
`.claude/cloud/stack.sh up` (log: `/tmp/sport-tracking-cloud.log`); running that command again waits
for the start in progress, then prints the URL once `/login` answers, and only redoes what is missing
(a few seconds). The script starts Docker, relays the session's proxy to the
containers and fetches the Composer packages with git, without touching the repository's Docker files:

- the proxy listens on `127.0.0.1` only, accepts HTTPS only and re-signs TLS with its own certificate
  (`/root/.ccr/`): `socat` relays it on `172.17.0.1:3128`, `~/.docker/config.json` hands it to builds
  and containers, and the php image builds on a base (`.claude/cloud/proxy-ca.Dockerfile`) that trusts
  it, reads Debian over HTTPS and sends pecl through it, swapped in by `~/cloud/compose.cloud.yaml`;
- the proxy refuses GitHub's API and release pages (403) for a repository that isn't the session's
  own, whatever the allowed domains: Composer's archives (`api.github.com/.../zipball`) don't come
  through, but git clones any public repository. Each package of `composer.lock` is fetched by git,
  8 at a time, into Composer's cache (`~/.cache/sport-tracking-cloud/`), including `phpstan/phpstan`,
  which has no git source in the lock;
- the Dockerfile reads Symfony LSP's latest tag with `git ls-remote` for the same reason: the
  download URL itself goes through.

Set once by a human, in the cloud environment's settings:

1. **Network access**: "Limited", "Allow package managers" ticked, and in **Allowed domains**:
   `deb.debian.org`, `pecl.php.net`, `getcomposer.org`, `composer.github.io` (image build),
   `cdn.jsdelivr.net` (`importmap:install`) and `data.jsdelivr.com` (`importmap:require` only).
2. **Environment variables**: `COMPOSE_FILE=compose.yaml:compose.override.yaml:/root/cloud/compose.cloud.yaml`,
   so that a `docker compose` run by hand uses the same base image.
3. **Setup script**: it runs before Claude starts, usually in the folder holding the clones, and its
   disk is kept for the next sessions when it ends within about five minutes:

   ```bash
   #!/bin/bash
   set -euo pipefail
   apt-get update -q && apt-get install -y -q socat
   git config --system --add safe.directory '*'
   d=sport-tracking; [ -d "$d" ] || d=.
   if [ -f "$d/.claude/cloud/install-user-hooks.sh" ]; then
       sh "$d/.claude/cloud/install-user-hooks.sh"
       (cd "$d" && bash .claude/cloud/stack.sh prepare) || true
   fi
   ```

   A project thread doesn't run the hooks of `.claude/settings.json`, and it starts in the folder
   holding the clones ([doc](https://code.claude.com/docs/en/claude-projects.md#what-threads-pick-up-from-your-repositories)):
   `install-user-hooks.sh` copies the repository's hooks and `permissions.deny` into the user's
   settings (`~/.claude/settings.json`), each through `.claude/cloud/user-hook.sh`, which gives it the
   repository as `CLAUDE_PROJECT_DIR`, and turns on the git hooks (`core.hooksPath .githooks`). In a
   session that also loaded the repository's settings, a hook then runs twice: harmless (the guards
   only read, `stack.sh` has a lock).

   `stack.sh prepare` pulls and builds the images and fills the Composer cache, then stops Docker;
   the containers aren't kept, so each session still runs `stack.sh up` (under 20 seconds once
   prepared, about 3 minutes from nothing).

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
