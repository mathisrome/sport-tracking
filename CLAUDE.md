# AGENTS.md

This is a Symfony project. Check `composer.json` for the exact Symfony/PHP version
in use, and read `symfony.lock` to see which recipes ran. Don't assume Doctrine,
Twig, API Platform, Messenger, or Lock are installed unless one of those says so.

## Ask before generating

If the task doesn't specify, ask rather than guess:

- Persistence: Doctrine ORM, Doctrine ODM, or none?
- Interface: server-rendered (Twig), API (Serializer, maybe API Platform), or both?
- Auth: SecurityBundle, and which authenticator?

If you can't ask (no interactive channel), state the assumption you're making and
pick the smallest option (e.g. no persistence layer) rather than scaffolding a
full stack nobody asked for.

## Adding features: Flex, not hand-wiring

Install new capabilities with `composer require <package>` (e.g. `symfony/lock`,
`symfony/messenger`, `orm-pack`) and let the Flex recipe register the bundle and
generate its config. Don't hand-edit `config/bundles.php` or hand-write a bundle's
base config; that's what the recipe is for. Don't skip a good-fit component just
because it isn't installed yet; installing it is one command.

Contrib recipes are enabled (`extra.symfony.allow-contrib: true`); if a bundle isn't
registered after `composer require`, check for "IGNORING" in the output and run
`composer recipes:install <package> --force`.

## Conventions

Follow https://symfony.com/doc/current/best_practices.html to write idiomatic
Symfony:

- Use PHP attributes for framework metadata, and not only on controllers:
  `#[Route]`, `#[MapRequestPayload]`, `#[IsGranted]` on actions, `#[Assert\...]`
  on properties, `#[AsCommand]`, `#[AsEventListener]`, `#[AsMessageHandler]`, and
  `#[AsAlias]` / `#[AsTaggedItem]` / `#[Autoconfigure]` on services. No YAML or
  XML routing.
- Rely on autowiring and autoconfiguration. Type-hint constructor arguments and
  let the container resolve them. Where a type-hint can't express it, stay in the
  class with `#[Autowire]` (parameters, env vars, expressions) or `#[Target]` (one
  of several implementations of an interface). A YAML service definition is the
  last resort, not the first.
- Controllers extend `AbstractController`, stay thin, and delegate to services.
- Use the framework for what it already does: Form for server-rendered forms,
  Validator for validation, Serializer for JSON, Messenger for async work,
  Security (voters, authenticators) for access control, Twig `path()`/`url()`
  instead of hardcoded URLs.
- Before hand-writing infrastructure (locks, queues, caches, HTTP clients,
  mailers, schedulers) or reaching for a third-party library, check whether a
  Symfony component covers it. It usually does.

Three specifics worth spelling out, because they are easy to get wrong:

- Bind request data with `#[MapRequestPayload]` / `#[MapQueryString]` on action
  arguments, which wires up Serializer and Validator for you, instead of calling
  `json_decode()` or `SerializerInterface` by hand. If neither package is
  installed yet, `composer require` them rather than falling back to manual
  parsing.
- Use constructor property promotion, and `readonly` for DTOs and value objects.
- Name an injected repository after its class, suffix included: `ExerciseRepository
  $exerciseRepository`, `CoachAthleteRepository $coachAthleteRepository` (as the Symfony docs and
  makers do), never `$exercises`/`$links`, which read like an array or a Doctrine `Collection`.
- Use `symfony/lock` (`LockFactory`) for mutual exclusion. A hand-built flag or
  lock file looks fine in review and is usually wrong under concurrency.
- `UserChecker` runs at login only (a session already open is closed by `User::isEqualTo()`, which
  must keep Symfony's default password / roles / identifier checks);
  only a `CustomUserMessageAccountStatusException` reaches the login page, any other status error
  shows "Invalid credentials".
- `User::$roles` is a JSON column that DQL can't search: filter roles in PHP.

## Directory structure

Symfony's default structure: `src/` is organised **by type, never by feature/domain**
(no `src/Exercise/`, `src/Profile/`…). The feature lives in the class name
(`ExerciseLibrary`, `ProfileEditor`), not in a folder. Put each class in:

| Folder | What goes there |
|---|---|
| `Controller/` (`Admin/`, `Coaching/` by area) | thin controllers |
| `Entity/`, `Repository/`, `Enum/` | Doctrine entities, their repositories, PHP enums |
| `Form/` | form types (`*Type`) |
| `Dto/` | readonly data carriers: request/query payloads (`#[MapQueryString]`), form data, view rows |
| `ValueObject/` | immutable domain values with their own rules (`Load`, `Tempo`, `YouTubeVideo`) |
| `Service/` | application services (business logic, storage, providers) |
| `Security/Voter/` | voters (authenticators in `Security/`) |
| `EventListener/` | `#[AsEventListener]` classes |
| `Validator/` | constraints and their `*Validator` |
| `Twig/Components/` | `#[AsTwigComponent]` / `#[AsLiveComponent]` classes |
| `Twig/Extension/` | `#[AsTwigFilter]` / `#[AsTwigFunction]` classes (`*Extension`), delegating to services |
| `Util/` | stateless static helpers |
| `DataFixtures/`, `Command/`, `MessageHandler/`… | the maker defaults |

- A new kind of class that fits none of these: use the Symfony/maker default folder for it
  (`bin/console make:*` shows where it would generate), don't invent a domain folder.
- `tests/` mirrors `src/`: the test of `src/X/Foo.php` is `tests/X/FooTest.php`
  (`tests/Entity/UserTest.php`, `tests/Service/SidebarProviderTest.php`). Functional tests of a
  controller are `tests/Controller/<Name>ControllerTest.php`; shared test traits/stubs in
  `tests/Support/`.
- `templates/` mirrors controllers in snake_case (`ExerciseController::index` →
  `templates/exercise/index.html.twig`), partials prefixed with `_`.
- Moving classes in bulk: script it in Python (namespace from the PSR-4 path, `re.escape` for
  references), never zsh `echo`/perl on `App\...` strings; then add `use` lines for classes that
  shared the old namespace and check with `lint:container` + phpunit.

## Everyday workflow

- No PHP/Composer/Symfony CLI on the host: everything runs in Docker (FrankenPHP).
  Start with `docker compose up -d --wait`, run `docker compose exec php bin/console ...`
  and `docker compose exec php composer ...`.
- Dev stacks sit behind one shared Traefik (`compose.proxy.yaml`; start it once with
  `docker compose -f compose.proxy.yaml up -d`, else `up` fails on "network sport-tracking-proxy not
  found"). Each checkout is its own compose project with its own database, at
  `http://<project>.localhost`: http://sport-tracking.localhost for the main checkout,
  `http://<worktree folder>.localhost` for a worktree, Mailpit at `http://mail.<project>.localhost`.
  http://localhost lists every running stack with its links (`docker/proxy/index.html`, read from
  the Traefik API).
- Mails are queued on the Messenger `async` transport and sent by the `worker` compose service to
  Mailpit (`http://mail.<project>.localhost`); after changing a message handler,
  `docker compose restart worker`. In tests the transport is `in-memory://`: read mails with
  `assertQueuedEmailCount()` / `getMailerMessage()`.
- A never-migrated dev database (new worktree, `docker compose down -v`) gets the fixtures from
  `frankenphp/docker-entrypoint.sh`. A new stack's first Tailwind build downloads the binary: pages
  answer 500 for about a minute.
- `var/` is a container-only volume: files there are invisible from the host. To run an
  ad-hoc PHP script, pipe it: `docker compose exec -T php php < script.php`.
- After a Dockerfile change (e.g. a recipe adding a PHP extension), rebuild with
  `docker compose up -d --build`. Symptoms of a stale image: `php` stuck "health: starting"
  on "Waiting for database" (`could not find driver`), or restarting on "requires php >=X"
  (`docker compose logs php`).
- Caddy "mkdir /data/caddy/pki: permission denied": volumes created by root before the `nonroot`
  image. Fix once: `docker compose run --rm --no-deps --user root --entrypoint chown php -R nonroot:nonroot /data /config /app/var`.
- Missing `app_test` DB: `bin/console --env=test doctrine:database:create`, then
  `--env=test doctrine:migrations:migrate -n`. Tests failing on `Undefined column` = the test DB
  lags behind the migrations: run that migrate again (it is not migrated with the dev DB).
- `doctrine:fixtures:load -n` purges the dev DB. Test accounts `claude.{admin,coach,sportif}@sport-tracking.test`,
  password `UserFixtures::PASSWORD`.
- When something fails, read `var/log/dev.log` and the web profiler
  (`/_profiler`) before changing code.
- If `maker-bundle` is installed, prefer `bin/console make:*` with every argument
  passed up front and `--no-interaction` where supported: makers prompt on a
  terminal by default, which hangs a non-interactive shell. If a maker still
  needs interactive input, hand-write the code instead.
- If Doctrine ORM is installed, schema changes go through migrations
  (`bin/console make:migration`, then `doctrine:migrations:migrate`), never
  `doctrine:schema:update` or hand-written SQL.
- `.env` is committed and holds defaults only. Real secrets belong in `.env.local`
  (git-ignored) or the secrets vault (`bin/console secrets:set`), read via
  `%env(...)%`.

## Front-end

- AssetMapper + Tailwind v4 (`symfonycasts/tailwind-bundle`). In dev, the `tailwind`
  compose service runs `tailwind:build --watch`; built CSS lands in `var/tailwind/`.
- UI = Symfony UX Toolkit **shadcn** kit: anonymous Twig components in
  `templates/components/` (`<twig:Button>`), Stimulus controllers in `assets/controllers/`.
  Use these before writing custom UI.
- Twig only renders, never logic: data (menus, lists), filtering, `is_granted` checks and
  derived state live in PHP (a service, exposed via an `#[AsTwigComponent]` class in
  `src/Twig/Components/` or the controller), e.g. `App\Service\SidebarProvider` → `AppSidebar`.
- Inside nested `<twig:...>` content blocks, `this` is the inner component and `loop` is out of
  scope: read them into a variable before the component tag.
- Add/refresh a component: `bin/console ux:install <name> --kit=shadcn --no-interaction`,
  then run the dependency commands it prints. Kit docs: `vendor/symfony/ux-toolkit/kits/shadcn/`.
- Kit files carry local fixes; re-apply them after a `ux:install` overwrites them:
  `alert_dialog_controller.js` and `dialog_controller.js` `disconnect()` return early without a `dialog`
  target (Turbo or a Live re-render removes the dialog first).
- Symfony UX agent skills (live-component, twig-component, stimulus, turbo, ux-icons, ux-map) live in
  `.claude/skills/`, copied from `smnandre/symfony-ux-skills` (MIT). They target UX 2.x: when they
  disagree with the installed UX 3 code, `vendor/symfony/ux-*/` wins (e.g. `submitForm()` throws a
  422 on an invalid form, it does not return). Local fix: their `data-loading="attr(disabled)"` was
  replaced by `addAttribute(disabled)`, the only form `live_controller` accepts (an unknown action
  stops the whole controller, which PHPUnit cannot see: check Live Components in a real browser).
- Forms that create or edit data are Live Components (`ComponentWithFormTrait`, a `save`
  `#[LiveAction]`, e.g. `ExerciseForm`, `ProfileForm`) so fields validate as they change; the page's
  controller only renders the component. Exceptions stay classic forms/links: one-button actions
  (delete, logout) and the login form.
- Lists (tables) are Live Components too (`ExerciseList`, `UserList`, `ProgramList`, `AthleteList`):
  filters are `#[LiveProp(writable: true, url: true)]` props bound by a `<form method="get"
  data-model="debounce(300)|*">` whose fields have a `name` (a kit component such as `<twig:Input>`
  reads `data-model` as a parent→child binding and rejects modifiers); the order is a
  `sort` column enum (implementing `App\Enum\SortColumn`) + `SortDirection`, `url: true`, changed by a
  `sort` `#[LiveAction]` that `<twig:SortableHead>` calls. The page's controller renders only the
  component, which builds the filter DTO and checks access itself.
  File inputs are sent with the action only: `data-live-action-param="files|save"`, then read them
  from `$request->files` in the action. `PasswordType` fields need `'always_empty' => false`: the
  trait re-reads its values from the view on each re-render, so a typed password is otherwise lost
  before "Save".
- Live Components are served by `/_components`, not by the page's controller: re-check access in
  the component (`#[IsGranted]` on the class, voters in each `#[LiveAction]`).
- Icons (`symfony/ux-icons`, Lucide): after using a new icon, run `bin/console ux:icons:lock`
  to store it in `assets/icons/` instead of fetching Iconify at runtime.

## Internationalisation (FR / EN)

- No hardcoded UI text: keys in `translations/messages.{fr,en}.yaml` (`'key'|trans` in Twig,
  `new TranslatableMessage('key')` in PHP, rendered with `|trans`). Add every key to both files.
  Pass translated `label` props to kit components whose defaults are English.
- Free-text user content (notes, program/day names) is displayed as-is, never translated.
- Locale is "sticky" in the session (`App\EventListener\LocaleListener`): login-page choice,
  overwritten at login by the profile language (`User::$locale`); otherwise the framework
  negotiates `Accept-Language`, then `fr`. Anything that changes `User::$locale` must also
  write the session key. Supported locales: `App\Enum\Locale` (= `framework.enabled_locales`).
- Numbers/dates: `format_number` / `format_date` (twig/intl-extra) follow the current locale.
- Check with `bin/console lint:translations` and `debug:translation <fr|en> --only-missing`.
- Test requests default to `Accept-Language: en`: functional tests asserting French text use
  `App\Tests\Support\CreatesFrenchClient`. `loginUser()` skips `LoginSuccessEvent`, so test
  the profile language through the real login form.

## Testing

Install `symfony/test-pack` if it isn't already. Functional/HTTP tests extend
`WebTestCase`; service-level tests extend `KernelTestCase`. Run
`php bin/phpunit` (falls back to `vendor/bin/phpunit`). A feature isn't done
until it has a test that exercises it the way a caller would, an HTTP request for
a controller or a service call for a service, not just "it didn't throw."

- Live Components: `InteractsWithLiveComponents::createLiveComponent(..., $this->client)`, then
  `$this->client->catchExceptions(true)` so 422/403 render instead of throwing. Redirects stay 303.
- `TestLiveComponent::submitForm()` sends `validatedFields` where the server ignores it: to test
  per-field validation, pass it in the values (`['exercise' => [...], 'validatedFields' => ['exercise.nameEn']]`).
- A Live Component the user may not access: assert `->response()` then 403; `submitForm()` throws
  "has redirected" instead.
- The test DB is shared and never purged: a test asserting a list's exact rows only reads its own
  data (delete its `%@<class>.test` accounts in `setUp()`, filter on that domain).

## Git: Conventional Commits

- Commits and PR titles: `<type>(<scope>): <summary>` (`feat`, `fix`, `docs`, `refactor`, `test`,
  `chore`, `ci`, `perf`, `style`), e.g. `feat(exercises): let the admin manage the global library`.
- Branches: `<type>/<issue>-<short-slug>` (issue number when there is one), e.g.
  `feat/5-program-builder`, `fix/login-redirect`.
- Working on an issue (a User Story) always happens in a git worktree, never in the main
  checkout: if the session isn't already in one, enter a worktree (`EnterWorktree`) first.
- A session worktree starts on an app-generated `claude/<name>` branch: rename it to the
  convention with `git branch -m <type>/<issue>-<slug>` before the first commit or push.

## Code style

Symfony's coding standard, the `@Symfony` php-cs-fixer ruleset (`.php-cs-fixer.dist.php`), and
PHPStan level 6 with the Symfony, Doctrine and PHPUnit extensions (`phpstan.dist.neon`).

- A git pre-commit hook (`.githooks/pre-commit`, enable once per clone with
  `git config core.hooksPath .githooks`) runs both in the `php` container: php-cs-fixer fixes
  and re-stages the staged PHP files, then PHPStan analyses the project and blocks the commit on an
  error. Don't run them by hand before committing; just read the hook's output if the commit fails.
- Fix PHPStan errors rather than ignoring them. When an ignore is justified, make it inline and
  specific: `// @phpstan-ignore <identifier> (reason)`, on the line PHPStan reports. No baseline.
- On demand: `docker compose exec php vendor/bin/php-cs-fixer fix` and
  `docker compose exec php vendor/bin/phpstan analyse --memory-limit=1G`.

## Discover, don't guess

Framework APIs change between versions and your training data may be stale. Look
things up in the project instead of relying on memory:

- `bin/console about`: versions, environment, paths.
- `bin/console debug:router`, `debug:container`, `debug:autowiring <name>`,
  `debug:config <bundle>`, `config:dump-reference <bundle>`: what exists and how
  it is configured.
- `bin/console lint:container`, plus `lint:twig templates/` and
  `lint:yaml config/` where those packages are installed: validate before running.
- Read the installed source and docblocks under `vendor/`.
- Docs: https://symfony.com/doc/current/ (switch to the version matching
  `composer.json` if it differs).
