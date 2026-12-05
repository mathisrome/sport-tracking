# AGENTS.md

Symfony app for coaches and athletes (training programs). Stack: Symfony (version in `composer.json`),
Doctrine ORM + migrations, Twig + Symfony UX (Live Components, shadcn kit), SecurityBundle with a
form login, Messenger, AssetMapper + Tailwind v4, FR/EN. Everything runs in Docker.

More detail, read when the task touches it:

- `docs/dev-environment.md`: Docker stacks, worktree URLs, mail, test DB, troubleshooting.
- `docs/live-components.md`: forms, lists, the UI kit and its local fixes, testing Live Components.
- `docs/ux-guidelines.md`: the UX rules (mobile first, lists, forms, feedback, confirmations,
  languages, accessibility); read it before building a page.
- `REVIEW.md`: what a review of this repo checks; read it before reviewing or opening a PR.

## Before saying it's done

Don't say a task is done: show that it works. Run what applies, from the checkout's stack
(`docker compose exec php …`), and report each command with its result:

| Changed | Run |
|---|---|
| any PHP | `bin/phpunit` (the whole suite before a PR) and `vendor/bin/phpstan analyse --memory-limit=1G` |
| services, config | `bin/console lint:container` and `lint:yaml config/` |
| templates | `bin/console lint:twig templates/` |
| translations or UI text | `bin/console lint:translations` and `debug:translation fr --only-missing` (then `en`) |
| entities | `bin/console doctrine:schema:validate` and a migration from `make:migration` |
| a page, a Live Component, a Stimulus controller | open it in a headless browser (Playwright), use it, and show a screenshot |
| a new icon | `bin/console ux:icons:lock` |

Then have the diff reviewed with fresh context (`/code-review`, or a subagent given only the diff and
`REVIEW.md`), run `/security-review` on the branch's changes, and, when the UI changed, `/ux-review`
(a real-browser check against `docs/ux-guidelines.md`). Fix what they find, or answer a finding with
a reason, and only then commit or open the PR: an open security finding blocks the PR. A feature isn't done until it
has a test that exercises it the way a caller would: an HTTP request for a controller, a service call
for a service, not just "it didn't throw".

CI (`.github/workflows/ci.yaml`) runs the same checks, except the browser one, on every PR and push
to `main`; a red check is fixed before merging. A PR body fills in `.github/pull_request_template.md`
(testing with proof, risk, how to revert).

When a review keeps flagging the same kind of issue, fix it at the source: a rule here, in
`REVIEW.md`, or a check, not only the line.

## Conventions

Follow https://symfony.com/doc/current/best_practices.html:

- PHP attributes for framework metadata (`#[Route]`, `#[IsGranted]`, `#[Assert\...]`, `#[AsCommand]`,
  `#[AsEventListener]`, `#[AsMessageHandler]`, `#[AsAlias]`, `#[Autoconfigure]`…). No YAML/XML routing.
- Autowiring and autoconfiguration; where a type-hint can't express it, `#[Autowire]` or `#[Target]`
  in the class. A YAML service definition is the last resort.
- Controllers extend `AbstractController`, stay thin, and delegate to services.
- Use the framework for what it already does (Form, Validator, Serializer, Messenger, voters,
  `path()`/`url()`), and check for a Symfony component before hand-writing infrastructure or adding
  a library. New capability = `composer require <package>` and its Flex recipe, never a hand-edited
  `config/bundles.php`. Contrib recipes are on: if a bundle isn't registered, look for "IGNORING" and
  run `composer recipes:install <package> --force`.
- Bind request data with `#[MapRequestPayload]` / `#[MapQueryString]`, never `json_decode()`.
- Constructor property promotion; `readonly` for DTOs and value objects.
- Name an injected repository after its class (`ExerciseRepository $exerciseRepository`), never
  `$exercises`/`$links`.
- Mutual exclusion with `symfony/lock` (`LockFactory`), never a hand-built flag or lock file.
- `UserChecker` runs at login only (an open session is closed by `User::isEqualTo()`, which must keep
  Symfony's default password / roles / identifier checks); only a
  `CustomUserMessageAccountStatusException` reaches the login page.
- `User::$roles` is a JSON column that DQL can't search: filter roles in PHP.
- Schema changes go through migrations (`make:migration`, `doctrine:migrations:migrate`), never
  `doctrine:schema:update` or hand-written SQL.
- A classic route that changes data is POST-only and carries `#[IsCsrfTokenValid]` (see
  `ProgramController`); nothing changes data on GET.
- `.env` holds defaults only; secrets in `.env.local` or `secrets:set`, read via `%env(...)%`.

## Directory structure

`src/` is organised **by type, never by feature/domain** (no `src/Exercise/`): the feature lives in
the class name (`ExerciseLibrary`, `ProfileEditor`).

| Folder | What goes there |
|---|---|
| `Controller/` (`Admin/`, `Coaching/` by area) | thin controllers |
| `Entity/`, `Repository/`, `Enum/` | Doctrine entities, their repositories, PHP enums |
| `Form/` | form types (`*Type`) |
| `Dto/` | readonly data carriers: request/query payloads, form data, view rows |
| `ValueObject/` | immutable domain values with their own rules (`Load`, `Tempo`, `YouTubeVideo`) |
| `Service/` | application services (business logic, storage, providers) |
| `Security/Voter/` | voters (authenticators in `Security/`) |
| `EventListener/` | `#[AsEventListener]` classes |
| `Validator/` | constraints and their `*Validator` |
| `Twig/Components/` | `#[AsTwigComponent]` / `#[AsLiveComponent]` classes |
| `Twig/Extension/` | `#[AsTwigFilter]` / `#[AsTwigFunction]` classes, delegating to services |
| `Util/` | stateless static helpers |
| `DataFixtures/`, `Command/`, `MessageHandler/`… | the maker defaults |

- Anything else: the folder `bin/console make:*` would use, never a new domain folder.
- `tests/` mirrors `src/` (`tests/Service/SidebarProviderTest.php`); controller tests are
  `tests/Controller/<Name>ControllerTest.php`; shared traits/stubs in `tests/Support/`.
- `templates/` mirrors controllers in snake_case (`ExerciseController::index` →
  `templates/exercise/index.html.twig`), partials prefixed with `_`.

## Front-end

- Twig only renders, never logic: data, filtering, `is_granted` checks and derived state live in PHP
  (a service exposed by an `#[AsTwigComponent]` class or the controller), e.g.
  `App\Service\SidebarProvider` → `AppSidebar`.
- UI from the shadcn kit (`templates/components/`, `<twig:Button>`) before custom UI.
- Forms that create or edit data, and lists, are Live Components; they re-check access themselves
  (`#[IsGranted]` on the class, voters in each `#[LiveAction]`). How: `docs/live-components.md`.
- Icons are Lucide (`symfony/ux-icons`), locked in `assets/icons/` with `ux:icons:lock`.

## Internationalisation (FR / EN)

- No hardcoded UI text: keys in `translations/messages.{fr,en}.yaml` (`'key'|trans` in Twig,
  `new TranslatableMessage('key')` in PHP). Every key in both files.
- Free-text user content (notes, program/day names) is displayed as-is, never translated.
- Locale is sticky in the session (`App\EventListener\LocaleListener`): login-page choice, overwritten
  at login by `User::$locale`, else `Accept-Language`, then `fr`. Anything that changes
  `User::$locale` must also write the session key. Supported locales: `App\Enum\Locale`.
- Numbers/dates: `format_number` / `format_date`.
- Test requests default to `Accept-Language: en`: tests asserting French text use
  `App\Tests\Support\CreatesFrenchClient`. `loginUser()` skips `LoginSuccessEvent`: test the profile
  language through the real login form.

## Testing

Functional tests extend `WebTestCase`, service tests `KernelTestCase`; run `bin/phpunit`.
The test DB is shared and never purged: a test asserting a list's exact rows only reads its own data
(delete its `%@<class>.test` accounts in `setUp()`, filter on that domain). Live Component tests:
`docs/live-components.md`.

## Git: Conventional Commits

- Commits and PR titles: `<type>(<scope>): <summary>` (`feat`, `fix`, `docs`, `refactor`, `test`,
  `chore`, `ci`, `perf`, `style`), e.g. `feat(exercises): let the admin manage the global library`.
- Branches: `<type>/<issue>-<short-slug>`, e.g. `feat/5-program-builder`, `fix/login-redirect`.
- Working on an issue (a User Story) always happens in a git worktree (`EnterWorktree`), never in the
  main checkout. Rename its app-generated branch with `git branch -m <type>/<issue>-<slug>` before
  the first commit or push.

## Code style

`@Symfony` php-cs-fixer ruleset and PHPStan level 6 (Symfony, Doctrine, PHPUnit extensions).

- php-cs-fixer runs by itself: a Claude Code hook (`.claude/hooks/php-cs-fixer.sh`) formats each PHP
  file Claude edits, and the git pre-commit hook (`.githooks/pre-commit`, enable once per clone with
  `git config core.hooksPath .githooks`) fixes the staged files then runs PHPStan, blocking the
  commit on an error. Read its output if a commit fails.
- Fix PHPStan errors rather than ignoring them. A justified ignore is inline and specific:
  `// @phpstan-ignore <identifier> (reason)`. No baseline.

## Discover, don't guess

Your training data may be stale: look things up in the project. `bin/console about`,
`debug:router`, `debug:container`, `debug:autowiring <name>`, `debug:config <bundle>`,
`config:dump-reference <bundle>`, the source and docblocks under `vendor/`, and
https://symfony.com/doc/current/.
