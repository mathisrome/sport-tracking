# Sport Tracking

Symfony app for coaches and athletes (training programs). Stack: Symfony (version in `composer.json`),
Doctrine ORM + migrations, Twig + Symfony UX (Live Components, shadcn kit), SecurityBundle with a
form login, Messenger, AssetMapper + Tailwind v4, FR/EN. Everything runs in Docker.

More detail, read when the task touches it:

- `docs/dev-environment.md`: Docker stacks, worktree URLs, cloud sessions (`.claude/cloud/stack.sh up`
  starts the stack there), Messenger worker, mail, test DB, troubleshooting.
- `docs/live-components.md`: forms, lists, the UI kit and its local fixes, testing Live Components.
- `docs/ux-guidelines.md`: the UX rules (mobile first, lists, forms, feedback, confirmations,
  languages, accessibility); read it before building a page.
- `docs/writing-fr.md`: writing French (punctuation, quotes, numbers, style, words to avoid); read it
  before writing French UI text (`messages.fr.yaml`), a French doc or an issue.
- `REVIEW.md`: what a review of this repo checks, and the risk grid; read it before reviewing or
  opening a PR.
- `docs/pr-workflow.md`: after a PR is opened (follow-up, merge, what the CI does); read it before
  merging.

## Before saying it's done

Don't say a task is done: show that it works. Run what applies, from the checkout's stack
(`docker compose exec php …`), and report each command with its result:

| Changed | Run |
|---|---|
| any PHP | `bin/phpunit` (the whole suite before a PR), `vendor/bin/phpstan analyse --memory-limit=1G` and `vendor/bin/rector --dry-run` |
| services, config | `bin/console lint:container` and `lint:yaml config/` |
| templates | `bin/console lint:twig templates/` |
| translations or UI text | `bin/console lint:translations` and `debug:translation fr --only-missing` (then `en`) |
| entities | `bin/console doctrine:schema:validate` and a migration from `make:migration` |
| a page, a Live Component, a Stimulus controller | open it in a headless browser (Playwright), use it, and show a screenshot; a new page must be reached by the CI's page walk (`tests/Browser/`, `docs/pr-workflow.md`) |
| a new icon | `bin/console ux:icons:lock` |

On a large change (a new page, a new service), `/simplify` can run first: it looks for code that
rewrites an existing component or service and applies its own fixes. Read its diff like a human's and
run the checks of the table again. It isn't a local review: nothing to publish on the PR.

Then review, one after the other, each on the code the previous one's fixes left:

1. Have the diff reviewed with fresh context (`/code-review`, or a subagent given only the diff and
   `REVIEW.md`), and fix what it finds or answer a finding with a reason.
2. Then run `/security-review` on the branch's changes, fixes included, and fix or answer.
3. **Then** run `/ux-review`, once those fixes are made, since a fix can change what users see:
   **always** (a real-browser check against `docs/ux-guidelines.md`, in the `ux-reviewer` subagent,
   which doesn't see the conversation), without deciding yourself that the UI didn't change: a
   behaviour change in a shared PHP class (a list, a form, a service) changes what users see; with no
   UI touched, the review says so and stops. A hook refuses the commit and the PR while UI files
   changed without a passed `/ux-review`, and only that review can record it (in a cloud session it
   only warns, see below; a Stop hook then reminds the session until a review covers the UI).

**UX review on the Mac (cloud session).** A cloud session does all the work itself (code, checks,
fixes, commits, PR); only `/ux-review` may go to the user's Mac, where it runs faster. When it is time
for `/ux-review`:

- **Mac reachable** (the session can start a Remote Control session on it, in this repository's
  folder, and it starts): push the branch, then start that local session with this brief: fetch the
  branch, check it out in a new worktree (`git worktree add ../wt-ux-<slug> origin/<branch>`), start
  its stack there, run `/ux-review` there, hand back the full report verbatim with the reviewed
  commit's sha (`git rev-parse HEAD` in that worktree), then stop the stack (`docker compose down -v`)
  and remove the worktree. It edits, commits and pushes nothing. The cloud session then fixes the
  findings itself, pushes, runs the review again the same way if needed, and publishes the report on
  the PR as usual, with `<!-- local-review:ux -->` first and `Commit <sha>` of the commit the Mac
  reviewed (never a later one). Here the commit, the push and the PR may come before `/ux-review`:
  the task is done only once its report is published and covers the head commit's UI.
- **Mac not reachable** (no tool to reach it, device offline, approval not given right away, or the
  local session fails or hands back no report): run `/ux-review` here in the cloud, as for any
  session. Don't wait for the Mac, don't block, don't leave the task half done.

Fix what they find, or answer a finding with a reason, and only then commit or open the PR: an open
security finding blocks the PR. A feature isn't done until it has a test that exercises it the way a
caller would: an HTTP request for a controller, a Live action for a component, a service call for a
service, not just "it didn't throw".

Committing, pushing and opening the PR need no permission: once the task is done and those reviews
have passed (findings fixed or answered), commit, push and open the PR right away, without asking. On
`main`, branch first.
Once the PR is open: turn on its Auto-fix in the Claude app (CI, conflicts and review comments) right
away, without asking (if turning it on is refused, say so and carry on), follow it until green,
publish each local review's report as a PR comment starting with its marker
(`<!-- local-review:code -->`, `<!-- local-review:security -->`, `<!-- local-review:ux -->`), then merge
it yourself only through the command `.claude/hooks/merge-gate.sh` checks. A `risk:sensitive` PR, or
one with no risk label, is merged by a human. The details (merge conditions, what the CI does, Claude's
review in the CI) are in `docs/pr-workflow.md`: read it before merging. Tags and releases are a
human's call.

When a review flags the same kind of issue a second time, fix it at the source: a rule here, in
`REVIEW.md` or `docs/`, or an automated check, not only the line.

## Subagents

Subagents (the `Agent` tool) are allowed, without asking: a wide search of the code (`Explore`),
independent tasks run in parallel, a review with fresh context. Pages, Live Components and Stimulus
controllers can go to the project's agent `shadcn-symfony-ux-frontend` (`.claude/agents/`). A
subagent that develops follows the same rules as the session: it reads this file,
`docs/live-components.md` and the Symfony UX skills of `.claude/skills/`, works in its own worktree
(`isolation: "worktree"`), runs its stack, checks and reviews there, `/ux-review` included, and stops
its stack (`docker compose down -v`) before handing back. In a cloud session, `isolation: "worktree"`
is refused and the VM has one stack, on the main checkout: the subagent creates its folder with
`git worktree add ../wt-<slug> -b <branch> origin/main`, commits and pushes there without a stack; for
the checks that need one, the main session removes that folder (`git worktree remove ../wt-<slug>`),
checks the branch out in its own copy and runs them there. A subagent that can't run a review itself
says so, and the main session runs it on its branch. It hands back the text of each local review it
ran, with its findings and what it did about them, so the PR publishes them as comments with their
markers. `ux-reviewer` is started by `/ux-review` only, to review without seeing the conversation. A
subagent only knows its brief: give it the goal, the files concerned and what is expected, then check
what it reports before using it. Two subagents never edit the same files at the same time.

## Conventions

Follow https://symfony.com/doc/current/best_practices.html:

- PHP attributes for framework metadata (`#[Route]`, `#[IsGranted]`, `#[Assert\...]`, `#[AsCommand]`,
  `#[AsEventListener]`, `#[AsMessageHandler]`, `#[AsAlias]`, `#[Autoconfigure]`…). No YAML/XML routing.
- Autowiring and autoconfiguration; where a type-hint can't express it, `#[Autowire]` or `#[Target]`
  in the class. A YAML service definition is the last resort.
- Controllers extend `AbstractController`, stay thin, and delegate to services.
- **Persistence goes through a service**: only `Service/` writes through the EntityManager
  (`persist`, `remove`, `flush`) and `Repository/` queries (its one write is Symfony's
  `UserRepository::upgradePassword()`); fixtures are the other exception. A controller, a Live Component, a form, a
  voter or a listener never touches the EntityManager: it calls a service method named after the
  action (`ExerciseLibrary::save()`, `ProgramEditor::saveDay()`), tested as a service.
- Use the framework for what it already does (Form, Validator, Serializer, Messenger, voters,
  `path()`/`url()`), and check for a Symfony component before hand-writing infrastructure or adding
  a library. New capability = `composer require <package>` and its Flex recipe, never a hand-edited
  `config/bundles.php`. Contrib recipes are on: if a bundle isn't registered, look for "IGNORING" and
  run `composer recipes:install <package> --force`.
- Bind request data with `#[MapRequestPayload]` / `#[MapQueryString]`, never `json_decode()`; a list's
  filters read back from the URL go through `#[ValueResolver(ListQueryValueResolver::class)]`, which
  drops a value typed by hand instead of a 404.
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
| `ValueResolver/` | controller argument resolvers (`ListQueryValueResolver`) |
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
- The Symfony UX skills in `.claude/skills/` are generic upstream copies: where their examples
  persist through the EntityManager or leave out `#[IsGranted]`, this file's conventions win.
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
- **Worktree by default**: any request that changes files (code, config, docs) happens in a git
  worktree, without waiting for the option to be ticked in the app. If the session isn't in a
  worktree yet, call `EnterWorktree` before the first change; if it already is (option ticked, or an
  earlier `EnterWorktree`), stay there without creating a second one. A follow-up of the same task
  stays on the same branch. Questions, reviews and reads stay in the current folder.
- Right after entering the worktree, rename its branch to the format above with
  `git branch -m <type>/<issue>-<slug>`: a generated name (`claude/…`, `worktree-…`) never stays.
- **Cloud session**: no worktree for the session; work in the checkout on a branch in the format above
  created from `origin/main` (`git checkout -b <type>/<issue>-<slug> origin/main`), and push that one:
  the `claude/…` branch the session was given is not used, and the git hooks refuse it there too.
  What changes there (`gh pr`, merge, UX review): `docs/dev-environment.md`, "Cloud session".
- The git hooks (enabled by the session-start hook) refuse, in a Claude Code session, a commit on
  `main` or on a branch outside the format, a push to `main`, any tag push, and a message that isn't a
  Conventional Commit.
- Issues are User Stories (`.github/ISSUE_TEMPLATE/user-story.md`), tracked on the GitHub project
  "sport tracking" (https://github.com/users/mathisrome/projects/7): Backlog, Ready, In progress,
  In review, then Done. The board follows the work by itself (`.github/workflows/move-issues.yaml`):
  pushing `<type>/<issue>-<slug>` moves the issue to In progress, opening its PR (not a draft) to
  In review, merging it to Done. So name the branch after the issue you work on and write `Closes #n`
  in the PR body: nothing to move by hand, and a cloud session can't reach the board anyway. A need
  described by a coach or an athlete goes through `/besoin` (`.claude/skills/besoin/`): an interview
  in French that ends with the stories created in Backlog.

## Code style

`@Symfony` php-cs-fixer ruleset, Rector (`rector.php`) and PHPStan level 6 (Symfony, Doctrine, PHPUnit
extensions).

- php-cs-fixer runs by itself: a Claude Code hook (`.claude/hooks/php-cs-fixer.sh`) formats each PHP
  file Claude edits, and the git pre-commit hook (`.githooks/pre-commit`, enabled by the session-start
  hook, else once per clone with `git config core.hooksPath .githooks`) fixes the staged files, checks Rector on them, then runs
  PHPStan, blocking the commit on an error. Read its output if a commit fails.
- Another hook (`.claude/hooks/protected-files.sh`) refuses Claude's edits to lock files
  (`composer.lock`, `symfony.lock`, `importmap.php`: change them through Composer or
  `importmap:require`), `.env` files and secrets, `config/bundles.php` and
  `config/packages/security.yaml` (ask the user to change it), by Write/Edit or by Bash.
- More hooks (Claude Code and git) apply part of these rules and say what to do when they refuse: the
  list is in `docs/dev-environment.md`, "Hooks".
- Rector keeps the code in line with the PHP, Symfony, Doctrine, Twig and PHPUnit versions of
  `composer.json`: `vendor/bin/rector` applies, `--dry-run` checks (pre-commit and CI). Read its diff
  like a human's and run the tests: it trusts the declared types. A rule that breaks behaviour is
  skipped in `withSkip()` with its reason, without touching the rest of the set.
- Fix PHPStan errors rather than ignoring them. A justified ignore is inline and specific:
  `// @phpstan-ignore <identifier> (reason)`. No baseline.
- Architecture and access rules are checked by code, in `tests/Architecture/`:
  - `ArchitectureRules.php` (phpat, run by PHPStan): controllers extend `AbstractController`, nothing
    outside `Service/`, `Repository/` and `DataFixtures/` touches the EntityManager,
    `Controller/Admin/` controllers carry `#[IsGranted]`, repositories and
    voters extend their base class, value objects are readonly, entities don't depend on the layers
    above them.
  - `AccessControlArchitectureTest.php` (PHPUnit): `ROLE_ADMIN` on every `/admin` route, every route
    declares its methods (login and logout excepted) and a POST route is POST-only with `#[IsCsrfTokenValid]`, `#[IsGranted]` on
    every Live Component, `src/` organised by type.
  - `SpacingScaleTest.php` (PHPUnit): every template, the kit's included, and every stylesheet keep to
    the 8 px grid of `docs/ux-guidelines.md` (gaps and margins on the grid, no `space-*`, no arbitrary
    spacing value; paddings are free).
  - `DesignTokensTest.php` (PHPUnit): the same files keep to the design tokens of Apple's HIG in
    `docs/ux-guidelines.md`: semantic colour tokens only (no palette colour, no colour literal outside
    a token), the type scale, the system font. A Claude hook and the pre-commit hook run it with
    `SpacingScaleTest` as soon as a template, a controller or a stylesheet changes.
  - `LiveLoadingTest.php` (PHPUnit): `data-loading` disables a button during named actions only, never
    during any request (`docs/live-components.md`, "Forms").
  - `SymfonyVersionTest.php` (PHPUnit): every Symfony component stays on the minor of
    `extra.symfony.require`, the indirect ones held by a line in `conflict` (`composer.json`), since
    Dependabot runs Composer without Flex.

  An exception is declared there with its reason. A rule of this file that code can check goes
  there rather than staying text.

## Discover, don't guess

Your training data may be stale: look things up in the project. `bin/console about`,
`debug:router`, `debug:container`, `debug:autowiring <name>`, `debug:config <bundle>`,
`config:dump-reference <bundle>`, the source and docblocks under `vendor/`, and
https://symfony.com/doc/current/.
