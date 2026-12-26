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

In a Claude Code cloud session, `.claude/bin/cloud-start` starts the same stack in the VM (a few minutes
in a new session, seconds when run again). The environment needs no setup script and no variable, only
**Allowed domains** on top of the package managers: `deb.debian.org`, `pecl.php.net`,
`getcomposer.org`, `composer.github.io` (image build) and `cdn.jsdelivr.net` (`importmap:install`). Two
more serve only to add something: `api.iconify.design` (an icon, `ux:icons:import` or `ux:icons:lock`) and
`data.jsdelivr.com` (a JavaScript package, `importmap:require`).

What differs from the Mac:

- The session starts in the folder above the checkout, so the hooks of `.claude/settings.json` don't run
  (seen on 2026-12-25): follow by yourself the rules they apply. The git hooks do run, once
  `cloud-start` has turned them on.
- No merge from there, the merge gate being one of those hooks: say the PR is ready, it is merged from
  the Mac or by the user.
- `gh pr` and `gh issue` fail (no GraphQL): use `gh api repos/mathisrome/sport-tracking/…` or the
  session's GitHub tools.
- No image can be sent to GitHub from there (the proxy only lets JSON through, seen on 2026-12-26): a PR's
  screenshots go through the Mac (`follow-pr` skill, "Screenshots").
- The containers run as root, like the session, so both can write the same files.
- The php image is rebuilt by running `cloud-start` again, never with `docker compose up --build`: that
  one has neither the session's certificates nor root.
- For a page, `bin/browser` and the `browsers` service as on the Mac ("Browser tests" below, `/ux-review` too): the
  image only needs `deb.debian.org`. Not tried in a cloud session yet (2026-12-25).
- One checkout and one stack: subagents that change files work in it one at a time, without
  `isolation: "worktree"`.

## Hooks

Part of `CLAUDE.md`'s rules is applied by hooks; a refusal says what to do instead. A Claude Code hook
gets the tool call as JSON on stdin; exit code 2 refuses the call (before) or sends the message back to
Claude (after). Their tests are in `.claude/hooks/tests/`, run by `.github/workflows/hooks.yaml`.

| Hook | When | Effect |
|---|---|---|
| `.claude/hooks/session-start.sh` | start of a Claude Code session | turns on the git hooks when no `core.hooksPath` is set; fetches `origin/main` and, in a checkout on `main`, fast-forwards it (never over a local commit or file); elsewhere says how far behind the branch is; says where the stack answers and whether it runs; does nothing in a GitHub Actions job (Claude's CI review, where the checkout holds a PR's code) |
| `.claude/hooks/session-end.sh` | end of a Claude Code session (not `/clear` nor `/resume`) | in a worktree of `.claude/worktrees/`, stops its stack (`docker compose --profile '*' down`, data kept), detached; nothing in the main checkout, nor while another `claude` or `node` process works in the worktree, nor without `lsof` |
| `.claude/hooks/require-worktree.sh` | before Claude writes a file | refuses a change to the main checkout on `main` (a git-ignored file excepted): use a worktree |
| `.claude/hooks/protected-files.sh` | before Claude writes a file | refuses the files of its list, by exact name, with each one's reason: lock files (`composer.lock`, `symfony.lock`, `importmap.php`), `.env` and local `.env.*` files (not `.env.test` nor `.env.dev`), `config/secrets/`, `config/packages/security.yaml`, `config/bundles.php`; `--list` gives the same list to `guard-bash.sh` |
| `.claude/hooks/guard-github-tools.sh` | before Claude calls a GitHub (MCP) tool | `guard-bash.sh`'s counterpart outside Bash: refuses a merge, a file written through the API, a release, a workflow run or re-run, and a label changed on an issue or a PR (creating an issue with its labels passes, except `risk:*`); the tools concerned are the matcher in `.claude/settings.json` |
| `.claude/hooks/guard-bash.sh` | before a Claude command | refuses what git doesn't see: PHP, Composer, `bin/console`, `bin/phpunit` or `vendor/bin/` on the host, `doctrine:schema:update`, what skips the git hooks (`--no-verify`, `commit -n`, `-c core.hooksPath`, `git config core.hooksPath` or `alias.*`, `GIT_CONFIG_*`, `CLAUDECODE` changed or removed), a whole PHPUnit suite or a browser test outside `.claude/bin/heavy-queue run`, the whole browser suite (it runs on GitHub), `ux-review-gate.sh --mark` (or the `ux-review-ok` mark) outside the `ux-reviewer` subagent, `gh pr merge` while the UI changed without a passed UX review, or without `merge-gate.sh`'s consent (or hidden in a `bash -c`), any merge through the API, auto-merge, a `risk:*` label set by hand, a tag or release created through the API, `gh release …`, `gh workflow run`, `gh auth token`, and a Bash write (redirection, `tee`, `sed -i`, `cp`…) to the files of `protected-files.sh`; it reads only the head of each command (not quoted text nor heredocs), except for merges, the UX review and the heavy checks run in a container |
| `.claude/hooks/ux-review-gate.sh` | called by `guard-bash.sh` before `gh pr merge`, by `/ux-review`, and at the end of each Claude turn (Stop) | `--files` lists the UI files changed since `origin/main`, `--pages` the pages that show them (with `--since <sha>`, only what changed since a reviewed commit: a later pass is incremental), `--last-report` the commit of the PR's latest UX report, `--mark` records the passed review (only from the `ux-reviewer` subagent of `/ux-review`), `--check` and `--check-merge <sha>` refuse without it, the second also outside the head commit of a PR that changes the UI; also refuses without Docker (no review possible), opens without `origin/main`; `--stop` reminds Claude, once per turn, while the UI changed, the checks of the branch's open PR are green and neither a recorded review nor a `<!-- local-review:ux -->` report on that PR covers its current state |
| `.claude/bin/heavy-queue` | called by Claude; `release` at the end of each turn and of the session | one heavy check at a time on the machine, whatever the worktree: `run <command>` waits, runs, gives the turn back; `acquire` and `release` keep it across a UX review (`release --hook`: only the ending session's); `status` says who has it. First come, first served; a turn frees itself when its processes die, or 30 minutes after the last `acquire` |
| `.claude/hooks/merge-gate.sh` | called by `guard-bash.sh` before `gh pr merge` | refuses the merge unless it is `gh pr merge <n> --squash --match-head-commit <sha>` (no `--admin` nor `--auto`) of an open PR to `main` whose head is `<sha>`, with every check green (`checks`, `tests` and `review` included), Claude's review summary of that commit, one `risk:low` or `risk:medium` label, no sensitive path (list read on `main`), not behind `main`, `main`'s CI green and, when the display changes, the UX review's report published (`.claude/skills/follow-pr/SKILL.md`); reads GitHub through the REST API only and closes when it can't read it; only a sensitive or missing label, a sensitive path or a base other than `main` hand the PR to a human |
| `.claude/hooks/php-cs-fixer.sh` | after Claude writes a file | formats the PHP file in the php container |
| `.claude/hooks/french-typography.sh` | after Claude writes a file | flags dashes, arrows, `...` and emoji in added French text (`translations/*.fr.yaml`, the French docs it lists, `*.fr.md`; `.claude/rules/writing-fr.md`); `--diff origin/main` reviews a branch |
| `.claude/hooks/icons-lock.sh` | after Claude writes a file | flags a Lucide icon missing from `assets/icons/` (`ux:icons:import`) |
| `.claude/hooks/design-tokens.sh` | after Claude writes a template, a Stimulus controller or a stylesheet | runs `DesignTokensTest` and `SpacingScaleTest` in the php container and hands a breach back to Claude: a hard-coded colour, a text size off the type scale, another font, a space off the 8 px grid (`docs/DESIGN.md`); silent when the container is down |
| `.githooks/pre-commit` | `git commit` | in a Claude Code session: refuses a commit on `main` or on a branch outside the format; for everyone: when a template, a Stimulus controller or a stylesheet is staged, runs `DesignTokensTest` and `SpacingScaleTest` (the design rules of `docs/DESIGN.md`); fixes the style of the staged PHP files, checks Rector on them, runs PHPStan (all left to the CI when Docker doesn't answer) |
| `.githooks/pre-push` | `git push` | in a Claude Code session: refuses a push to `main`, any tag push or deletion, and a push from a branch outside the format |
| `.githooks/commit-msg` | `git commit` | requires Conventional Commits |

## Browser tests

What only a real browser shows is tested in PHP too, with Symfony Panther: `tests/Browser/`, on
`tests/Support/Browser/BrowserTestCase.php`. The `browsers` compose service (`docker/browsers/`) holds Chromium,
and WebKit, the engine of an iPhone's Safari, for the classes whose `usesWebKit()` says so. They are the `browser`
test suite, which `bin/phpunit` alone doesn't run: the CI's `browser` job runs it whole on GitHub's machines
(`docs/ci.md`), `PagesTest` included, which opens every page with each role. Locally, run only the tests a change
concerns, stack running, through the queue of the heavy checks; for `PagesTest`, add `--filter` with a role. In a
Claude Code session, `guard-bash.sh` refuses the whole suite:

```bash
docker compose up -d --wait browsers
docker compose exec -T php bin/console doctrine:fixtures:load --group=browser --append -n
.claude/bin/heavy-queue run docker compose exec -T php bin/phpunit --testdox tests/Browser/MenusTest.php
.claude/bin/heavy-queue run docker compose exec -T php bin/phpunit tests/Browser/PagesTest.php --filter 'coach, phone'
```

- They have their own accounts, `browser.{admin,coach,sportif,superset,rest,timed}@sport-tracking.test`
  (`src/DataFixtures/BrowserWalkFixtures.php`): browser.coach coaches browser.sportif, who follows a
  published program with two completed sessions and a started one; browser.coach also trains, on a published
  program of their own; browser.superset has a session started on a superset, browser.rest one on an exercise with a rest, after a completed one of two blocks, browser.timed one on a timed exercise, after a completed one. A new dev database gets them with the other fixtures;
  the second command adds them to an existing one without purging it, and does nothing once they are
  there (delete them first to get data added since). The `claude.*` accounts stay untouched.
- They run on the dev stack and its database, not on the test one. A test leaves the data as it found them; one that
  fails halfway may not, and the next ones fail too: `bin/console doctrine:fixtures:load -n` starts afresh (it purges
  the dev database).
- The browsers stop with `docker compose --profile '*' down`: without the profile, `down` leaves them running.
- `Page` waits by itself, before an action and in every `assert…()`: no `sleep`. It also holds, delays or answers the
  requests of Turbo and the Live Components (`hold()`, `delay()`, `fail()`), and moves the clock (`installClock()`).
- A failure leaves a screenshot in `tests/Browser/results/` (git-ignored). FrankenPHP's hot reload and YouTube's
  player are blocked: they aren't the app.
- In WebKit, no script runs before the page's own, there is no finger (a tap is a click) and no developer tools:
  `devTools()`, `consoleErrors()`, `emulateColorScheme()`, `addScript()`, `installClock()` and `outline()` are Chromium's.

### By hand

`bin/browser` runs a script on the same browsers, for a look at a change or a UX review. The script gets `$page`
(`tests/Support/Browser/Page.php`), and writes in `.browser/` (git-ignored):

```php
<?php // .browser/check.php, run by: docker compose exec -T php bin/browser .browser/check.php
use App\Tests\Support\Browser\Screen;

$page->reset(Screen::phone());
$page->logIn('claude.coach@sport-tracking.test');
$page->open('/exercises');
echo $page->outline(); // roles and names, as a screen reader finds them
$page->find('input[type="search"]')->fill('squat');
$page->waitUntilIdle();
$page->screenshot('.browser/exercises-phone.png', whole: true);
print_r($page->consoleErrors());
```

## Messenger worker

The `worker` compose service consumes the `async` transport (Doctrine) without a break and restarts by
itself: the mails below, and the end of a rest between two sets (`RestTimerElapsed`, sent with a
`DelayStamp` and handled within about a second of its time). The worker also tells an athlete that their coach
published their program or a week of it (`PublicationNotice`), or commented a session (`CoachCommentNotice`: push and mail, as chosen in their profile;
a push service that is down is tried again up to three times, `PushRetry`). Follow it with `docker compose logs -f worker`; after
changing a message or its handler, `docker compose restart worker`. It doesn't run the daily tasks of production
(`docs/production.md`): run their command by hand, e.g. `bin/console app:accounts:delete-inactive`.

The worker also sends the notifications of a rest (`RestTimerReminder` 10 s before the end,
then `RestTimerElapsed`) to the push services of the browsers. A dev stack makes its own VAPID keys, kept in
its cache (`App\Service\VapidKeys`): after a `cache:pool:clear cache.app`, open any page again, which registers the device anew.
Browsers want HTTPS or `*.localhost` for a service worker: a phone on the local network can't try them, only a deployed
version can. The tests simulate the push service (`tests/Support/RegistersPushDevices.php`), and
`tests/Browser/PushNotificationsTest.php` delivers the pushes with Chromium's developer tools.

## Mail

Mails are queued on the Messenger `async` transport and sent by the `worker` compose service to
Mailpit (`http://mail.<project>.localhost`). In tests the transport is `in-memory://`: read mails with
`assertQueuedEmailCount()` / `getMailerMessage()`.

One exception: the worker sends the forgotten password mail straight to the mail server (`PasswordReset::sendLink()`), so
that its link is never written in the queue's table. Tests read it with `assertEmailCount()` / `getMailerMessages()`.

## Databases and fixtures

- `doctrine:fixtures:load -n` purges the dev DB. Test accounts
  `claude.{admin,coach,sportif}@sport-tracking.test`, password `UserFixtures::PASSWORD`.
- `sportif@sportif.com`, coached by `coach@coach.com` (same password), has a real training log: three programs
  over 14 weeks and 29 sessions, in `src/DataFixtures/training_log.yaml`, loaded by `TrainingLogFixtures`. Its
  dates are fixed: the active program's current week moves on with the calendar.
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
.claude/bin/heavy-queue run docker compose run --rm --no-deps -v "$(git rev-parse --path-format=absolute --git-common-dir):$(git rev-parse --path-format=absolute --git-common-dir)" php sh -c 'bin/console tailwind:build && sh .github/ci/parallel-tests.sh 4 var/coverage && vendor/bin/infection --git-diff-lines --git-diff-base=origin/main --coverage=var/coverage --skip-initial-tests --only-covering-test-cases --show-mutations'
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
