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

Once in a session, check: `git config core.hooksPath` answers `.githooks` (git hooks), and
`git commit --no-verify --dry-run` is refused (Claude Code hooks). The git hooks are sure to run (git
starts them); the Claude Code hooks copied into `~/.claude/settings.json` are a best effort, since the
docs don't say a project thread reads that file.

What changes compared to a local session:

- No worktree for the session: the VM has this clone only, and its one stack mounts this folder. Work
  on a `<type>/<issue>-<slug>` branch created from `origin/main`, and push that one. The `claude/…`
  branch the session was given is not used: the git hooks refuse it, as everywhere. A subagent that
  edits files makes its own folder with `git worktree add` (`CLAUDE.md`, "Subagents").
- `gh pr` and `gh issue` fail (GraphQL refused): use the session's GitHub tools or
  `gh api repos/mathisrome/sport-tracking/…`. The GitHub project board isn't reachable: issues move on
  it through `move-issues.yaml` (`CLAUDE.md`, "Git").
- `merge-gate.sh` reads the PR through the REST API: merge with `gh api -X PUT
  repos/mathisrome/sport-tracking/pulls/<n>/merge -f merge_method=squash -f sha=<sha>`
  (`guard-bash.sh` sends it to the gate like `gh pr merge`).
- `guard-github-tools.sh` refuses the session's GitHub tools that would skip the repository's rules
  (merge, files written through the API, labels, workflows, releases).
- The clone may have no `origin/HEAD`, which `/security-review` needs (`git log origin/HEAD...`):
  run `git remote set-head origin main` once. A project thread starts outside the repository, so
  `/code-review` doesn't apply `REVIEW.md` there: also check the diff against `REVIEW.md`.
- `/ux-review` runs on the user's Mac when it answers, in a local session started on the pushed
  branch, else here (`CLAUDE.md`, "UX review on the Mac"). Its mark then stays on the Mac: here,
  `ux-review-gate.sh --check` and `--check-commit` warn without refusing, the Stop hook
  (`ux-review-gate.sh --stop`) reminds the session at each turn's end until a report published on
  the PR covers the current UI, and `merge-gate.sh` still refuses the merge without it.

## Hooks

Part of `CLAUDE.md`'s rules is applied by hooks; a refusal says what to do instead. A Claude Code hook
gets the tool call as JSON on stdin; exit code 2 refuses the call (before) or sends the message back to
Claude (after). Their tests are in `.claude/hooks/tests/`, run by `.github/workflows/hooks.yaml`.

| Hook | When | Effect |
|---|---|---|
| `.claude/hooks/session-start.sh` | start of a Claude Code session | turns on the git hooks when no `core.hooksPath` is set; fetches `origin/main` and, in a checkout on `main`, fast-forwards it (never over a local commit or file); elsewhere says how far behind the branch is; says where the stack answers and whether it runs; in a cloud session, starts the stack in the background ("Cloud session"); does nothing in a GitHub Actions job (Claude's CI review, where the checkout holds a PR's code) |
| `.claude/hooks/session-end.sh` | end of a Claude Code session (not `/clear` nor `/resume`) | in a worktree of `.claude/worktrees/`, stops its stack (`docker compose down`, data kept), detached; nothing in the main checkout, nor while another `claude` or `node` process works in the worktree, nor without `lsof` |
| `.claude/hooks/require-worktree.sh` | before Claude writes a file | refuses a change to the main checkout on `main` (a git-ignored file excepted): use a worktree (cloud session: a branch) |
| `.claude/hooks/protected-files.sh` | before Claude writes a file | refuses the files of its list, by exact name, with each one's reason: lock files (`composer.lock`, `symfony.lock`, `importmap.php`), `.env` and local `.env.*` files (not `.env.test` nor `.env.dev`), `config/secrets/`, `config/packages/security.yaml`, `config/bundles.php`; `--list` gives the same list to `guard-bash.sh` |
| `.claude/hooks/guard-github-tools.sh` | before Claude calls a GitHub (MCP) tool | `guard-bash.sh`'s counterpart outside Bash: refuses a merge, a file written through the API, a release, a workflow run or re-run, and a label changed on an issue or a PR (creating an issue with its labels passes, except `risk:*`); the tools concerned are the matcher in `.claude/settings.json` |
| `.claude/hooks/guard-bash.sh` | before a Claude command | refuses what git doesn't see: PHP, Composer, `bin/console`, `bin/phpunit` or `vendor/bin/` on the host, `doctrine:schema:update`, what skips the git hooks (`--no-verify`, `commit -n`, `-c core.hooksPath`, `git config core.hooksPath` or `alias.*`, `GIT_CONFIG_*`, `CLAUDECODE` or `CLAUDE_CODE_REMOTE` changed or removed), `gh pr create` while the UI changed without a passed UX review, `ux-review-gate.sh --mark` (or the `ux-review-ok` mark) outside the `ux-reviewer` subagent, `gh pr merge` or its REST twin without `merge-gate.sh`'s consent (or hidden in a `bash -c`), any other merge through the API, auto-merge, a `risk:*` label set by hand, a tag or release created through the API, `gh release …`, `gh workflow run`, `gh auth token`, and a Bash write (redirection, `tee`, `sed -i`, `cp`…) to the files of `protected-files.sh`; it reads only the head of each command (not quoted text nor heredocs), except for merges and the UX review |
| `.claude/hooks/ux-review-gate.sh` | called by `guard-bash.sh`, `pre-commit`, `/ux-review`, and at the end of each Claude turn (Stop) | `--files` lists the UI files changed since `origin/main`, `--pages` the pages that show them (with `--since <sha>`, only what changed since a reviewed commit: a later pass is incremental), `--last-report` the commit of the PR's latest UX report, `--mark` records the passed review (only from the `ux-reviewer` subagent of `/ux-review`), `--check` and `--check-commit` refuse without it (in a cloud session they only warn); also refuses without Docker (no review possible), opens without `origin/main`; `--stop` reminds Claude, once per turn, while the UI changed and neither a recorded review nor a `<!-- local-review:ux -->` report on the branch's open PR covers its current state |
| `.claude/hooks/merge-gate.sh` | called by `guard-bash.sh` before `gh pr merge` or its REST twin | refuses the merge unless it is `gh pr merge <n> --squash --match-head-commit <sha>` (no `--admin` nor `--auto`) of an open PR to `main` whose head is `<sha>`, with every check green (`checks`, `tests` and `review` included), Claude's review summary of that commit, one `risk:low` or `risk:medium` label, no sensitive path (list read on `main`), not behind `main`, `main`'s CI green and the local review reports published (`docs/pr-workflow.md`); reads GitHub through the REST API only and closes when it can't read it; only a sensitive or missing label, a sensitive path or a base other than `main` hand the PR to a human |
| `.claude/hooks/php-cs-fixer.sh` | after Claude writes a file | formats the PHP file in the php container |
| `.claude/hooks/french-typography.sh` | after Claude writes a file | flags dashes, arrows, `...` and emoji in added French text (`translations/*.fr.yaml`, the French docs it lists, `*.fr.md`; `docs/writing-fr.md`); `--diff origin/main` reviews a branch |
| `.claude/hooks/icons-lock.sh` | after Claude writes a file | flags a Lucide icon missing from `assets/icons/` (`ux:icons:import`) |
| `.claude/hooks/design-tokens.sh` | after Claude writes a template, a Stimulus controller or a stylesheet | runs `DesignTokensTest` and `SpacingScaleTest` in the php container and hands a breach back to Claude: a hard-coded colour, a text size off the type scale, another font, a space off the 8 px grid (`docs/ux-guidelines.md`); silent when the container is down |
| `.githooks/pre-commit` | `git commit` | in a Claude Code session: refuses a commit on `main` or on a branch outside the format, and a commit that stages a UI file without a passed UX review; for everyone: when a template, a Stimulus controller or a stylesheet is staged, runs `DesignTokensTest` and `SpacingScaleTest` (the design rules of `docs/ux-guidelines.md`); fixes the style of the staged PHP files, checks Rector on them, runs PHPStan (all left to the CI when Docker doesn't answer) |
| `.githooks/pre-push` | `git push` | in a Claude Code session: refuses a push to `main`, any tag push or deletion, and a push from a branch outside the format |
| `.githooks/commit-msg` | `git commit` | requires Conventional Commits |

## Page walk in the browser (Playwright)

The CI's `browser` job (`docs/pr-workflow.md`) opens every page with each role and in both languages
(`tests/Browser/pages.spec.mjs`). To run it locally, stack running (in a cloud session too):

```bash
docker compose exec -T php bin/console doctrine:fixtures:load --group=browser --append -n
docker compose exec -T php bin/console debug:router --format=json > tests/Browser/routes.json
docker run --rm --ipc=host --network "$(basename "$PWD" | tr A-Z a-z)_default" -v "$PWD:/app" -w /app/tests/Browser \
  mcr.microsoft.com/playwright:v$(node -p "require('./tests/Browser/package.json').devDependencies['@playwright/test']")-noble \
  sh -c 'npm ci --no-audit --no-fund && npx playwright test'
```

- The walk has its own accounts, `browser.{admin,coach,sportif,superset,rest}@sport-tracking.test`
  (`src/DataFixtures/BrowserWalkFixtures.php`): browser.coach coaches browser.sportif, who follows a
  published program with two completed sessions and a started one; browser.coach also trains, on a published
  program of their own; browser.superset has a session started on a superset, browser.rest one on an exercise with a rest, after a completed one of two blocks. A new dev database gets them with the other fixtures;
  the first command adds them to an existing one without purging it, and does nothing once they are
  there (delete them first to get data added since). The `claude.*` accounts stay untouched.
- Without node on the host, read the version in `tests/Browser/package.json`. The network is
  `<compose project>_default` (the checkout's folder name, lower-cased).
- Screenshots, traces and the HTML report land in `tests/Browser/results/` and `tests/Browser/report/`
  (git-ignored). FrankenPHP's hot reload and YouTube's player are replaced by empty answers: they
  aren't the app.

## Messenger worker

The `worker` compose service consumes the `async` transport (Doctrine) without a break and restarts by
itself: the mails below, and the end of a rest between two sets (`RestTimerElapsed`, sent with a
`DelayStamp` and handled within about a second of its time). Follow it with `docker compose logs -f worker`; after
changing a message or its handler, `docker compose restart worker`.

## Mail

Mails are queued on the Messenger `async` transport and sent by the `worker` compose service to
Mailpit (`http://mail.<project>.localhost`). In tests the transport is `in-memory://`: read mails with
`assertQueuedEmailCount()` / `getMailerMessage()`.

## Databases and fixtures

- `doctrine:fixtures:load -n` purges the dev DB. Test accounts
  `claude.{admin,coach,sportif}@sport-tracking.test`, password `UserFixtures::PASSWORD`.
- Missing `app_test` DB: `bin/console --env=test doctrine:database:create`, then
  `--env=test doctrine:migrations:migrate -n`. Tests failing on `Undefined column` = the test DB
  lags behind the migrations: run that migrate again (it is not migrated with the dev DB).
- Since 2026-12-20 the database is MariaDB (`mariadb_data` volume): a stack created before keeps
  an unused PostgreSQL volume (`database_data`), which `docker compose down -v` removes.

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

## Mutation testing (Infection)

Infection (`infection.json5`) changes the code of `src/` (a negated condition, a `>` turned into
`>=`, a removed `return`…) and re-runs the tests that cover the line. A **killed** mutant makes a
test fail; a mutant that **escapes** is a behaviour change no test notices. On a PR, the CI only
mutates the lines of `src/` the PR adds or changes, and requires at least 80 % of the covered
mutants to be killed ("Covered Code MSI"); each escaped mutant is annotated on its line. Lines with
nothing to mutate (`use`, attribute, docblock) pass; changed lines the tests don't cover at all, if
the coverage step lets them through, drop the score to 0: cover them. A file renamed then changed
is not mutated.

The coverage step before it (`bin/changed-lines-coverage`, see its header) requires 80 % of the
executable lines of `src/` the PR adds or changes to be covered; PCOV measures it (installed in the
dev image, off unless `php -d pcov.enabled=1`). `src/DataFixtures/` is out of both.

Locally, on the lines changed by the branch, stack running:

```bash
docker compose run --rm --no-deps -v "$(git rev-parse --path-format=absolute --git-common-dir):$(git rev-parse --path-format=absolute --git-common-dir)" php sh -c 'bin/console tailwind:build && php -d pcov.enabled=1 bin/phpunit --coverage-xml var/coverage/coverage-xml --log-junit var/coverage/junit.xml && vendor/bin/infection --git-diff-lines --git-diff-base=origin/main --coverage=var/coverage --skip-initial-tests --only-covering-test-cases --show-mutations'
```

- One container for the whole chain: `var/` is a volume of each container, so a new one first
  builds the CSS the pages need (Tailwind), and Infection reads the coverage PHPUnit has just
  written there.
- The common `.git` folder is mounted at the same path as on the host: in a worktree, `.git` is a
  file pointing to it, and without it git doesn't find the repository.
- `--show-mutations` prints the diff of each escaped mutant; the details are also in
  `var/infection/infection.log`, in the container.
- For a single file, replace `--git-diff-lines --git-diff-base=origin/main` with its path
  (`vendor/bin/infection src/Service/….php --coverage=…`): the two don't combine.
- A mutant whose covering tests took longer than `timeout` (30 s, from the JUnit report) in total is
  skipped (`S`), not counted in the score: typically an entity or controller line run by many
  functional tests.

An escaped mutant is fixed by the assertion that kills it. If it changes nothing observable (an
equivalent mutant, e.g. a `>=` giving the same result as `>` on the possible data), say so in reply
to the finding, or exclude it in `infection.json5` (`mutators.<Mutator>.ignore`, with its reason).
