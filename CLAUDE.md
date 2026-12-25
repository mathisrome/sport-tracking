# Sport Tracking

Symfony app for coaches and athletes (training programs). Stack: Symfony (version in `composer.json`),
Doctrine ORM + migrations, Twig + Symfony UX (Live Components, shadcn kit), SecurityBundle with a
form login, Messenger, AssetMapper + Tailwind v4, FR/EN. Everything runs in Docker.

Rules for one kind of file are in `.claude/rules/`: they load by themselves when Claude reads or edits a
matching file with its tools, not when a shell command changes it (`sed -i`): read them first then.
More detail, read when the task touches it:

- `docs/dev-environment.md`: Docker stacks, worktree URLs, cloud sessions, Messenger worker, mail,
  test DB, troubleshooting.
- `docs/live-components.md`: forms, lists, testing Live Components.
- `docs/ui-kit.md`: the shadcn kit and its local fixes.
- `docs/ux-guidelines.md`: the UX rules (mobile first, lists, forms, feedback, confirmations,
  languages, accessibility); read it before building a page.
- `.claude/rules/writing-fr.md`: writing French; read it before writing an issue, which no file
  triggers.
- `REVIEW.md`: what a review of this repo checks, and the risk grid; read it before reviewing or
  opening a PR.
- `docs/ci.md`: what the CI does, Claude's review included.

## Before saying it's done

Don't say a task is done: show that it works. Run what applies, from the checkout's stack
(`docker compose exec php …`), and report each command with its result:

| Changed | Run |
|---|---|
| any PHP | `bin/phpunit` (the tests concerned while working, the whole suite once before a PR), `vendor/bin/phpstan analyse --memory-limit=1G` and `vendor/bin/rector --dry-run` |
| services, config | `bin/console lint:container` and `lint:yaml config/` |
| templates | `bin/console lint:twig templates/` |
| translations or UI text | `bin/console lint:translations` and `debug:translation fr --only-missing` (then `en`) |
| entities | `bin/console doctrine:schema:validate` and a migration from `make:migration` |
| a page, a Live Component, a Stimulus controller | open it in a headless browser (`bin/browser`, docs/dev-environment.md, "By hand"), use it, and show a screenshot; a new page must be reached by the CI's page walk (`tests/Browser/PagesTest.php`, `docs/ci.md`); run only the browser tests the change concerns, the whole suite runs on GitHub |
| a new icon | `bin/console ux:icons:lock` |

Several sessions share this machine: the whole PHPUnit suite, browser tests and the UX review go one at
a time, whatever the worktree. The tests go through `.claude/bin/heavy-queue run <command>` (in the
background: it may wait for its turn); `guard-bash.sh` refuses them otherwise, and the whole browser
suite altogether. `/ux-review` takes its turn itself (`heavy-queue acquire`).

On a large change (a new page, a new service), `/simplify` can run first: it looks for code that
rewrites an existing component or service and applies its own fixes. Read its diff like a human's and
run the checks of the table again. It isn't a local review: nothing to publish on the PR.

Then review before opening the PR, one after the other, each on the code the previous one's fixes left:

1. Have the diff reviewed with fresh context (`/code-review`, or a subagent given only the diff and
   `REVIEW.md`), and fix what it finds or answer a finding with a reason.
2. Then run `/security-review` on the branch's changes, fixes included, and fix or answer.

Fix what they find, or answer a finding with a reason, and only then open the PR: an open
security finding blocks the PR.

Once the PR is open and **its CI is green**, run `/ux-review`, once (a real-browser check against
`docs/ux-guidelines.md`, in the `ux-reviewer` subagent, which doesn't see the conversation). Skip it only
when `.claude/hooks/ux-review-gate.sh --files` lists nothing and neither `src/Service/` nor `src/Dto/`
changed: a behaviour change in a shared PHP class changes what users see (no hook checks these two
folders, which would ask for a review of every service: it is up to you). Fix everything it finds in one
push, then run it a second time, on the fixes only. An **important** finding still there after that
second pass goes to the user, with what was tried: no third pass without their word (a merge of `main`
that changes the PR's UI files doesn't count as one). A hook refuses the merge while the UI has no passed
`/ux-review`, and only that review can record it.

A feature isn't done until it has a test that exercises it the way a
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
one with no risk label, is merged by a human. The `follow-pr` skill has the
details (merge conditions included): use it once the PR is open and before merging. Tags and releases
are a human's call.

When a review flags the same kind of issue a second time, fix it at the source: a rule here, in
`REVIEW.md` or `docs/`, or an automated check, not only the line.

## Subagents

Subagents (the `Agent` tool) are allowed, without asking: a wide search of the code (`Explore`),
independent tasks run in parallel, a review with fresh context. Pages, Live Components and Stimulus
controllers can go to the project's agent `shadcn-symfony-ux-frontend` (`.claude/agents/`). A
subagent that develops follows the same rules as the session: it reads this file,
`docs/live-components.md`, `docs/ui-kit.md` and the Symfony UX skills of `.claude/skills/`, works in its own worktree
(`isolation: "worktree"`), runs its stack, checks and reviews there, `/ux-review` included, and stops
its stack (`docker compose --profile '*' down -v`) before handing back. A subagent that can't run a review itself
says so, and the main session runs it on its branch. It hands back the text of each local review it
ran, with its findings and what it did about them, so the PR publishes them as comments with their
markers. `ux-reviewer` is started by `/ux-review` only, to review without seeing the conversation. A
subagent only knows its brief: give it the goal, the files concerned and what is expected, then
check what it reports before using it. Two subagents never edit the same files at the same time.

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
- Schema changes go through migrations (`make:migration`, `doctrine:migrations:migrate`), never
  `doctrine:schema:update` or hand-written SQL.
- A classic route that changes data is POST-only and carries `#[IsCsrfTokenValid]` (see
  `ProgramController`); nothing changes data on GET.
- PHP details (request data, naming, locks, `UserChecker`, roles): `.claude/rules/php.md`.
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

- Twig only renders, never logic; UI from the shadcn kit (`templates/components/`) before custom UI.
- Forms that create or edit data, and lists, are Live Components, which re-check access themselves
  (`#[IsGranted]` on the class, voters in each `#[LiveAction]`).
- The rest: `.claude/rules/front-end.md`.

## Internationalisation (FR / EN)

No hardcoded UI text: keys in `translations/messages.{fr,en}.yaml` (`'key'|trans` in Twig,
`new TranslatableMessage('key')` in PHP), every key in both files. Free-text user content (notes,
program/day names) is displayed as-is, never translated. The rest: `.claude/rules/translations.md`.

## Testing

Functional tests extend `WebTestCase`, service tests `KernelTestCase`; run `bin/phpunit`. The rest:
`.claude/rules/testing.md`.

## Git: Conventional Commits

- Commits and PR titles: `<type>(<scope>): <summary>` (`feat`, `fix`, `docs`, `refactor`, `test`,
  `chore`, `ci`, `perf`, `style`), e.g. `feat(exercises): let the admin manage the global library`.
- Branches: `<type>/<issue>-<short-slug>`, e.g. `feat/5-program-builder`, `fix/login-redirect`.
- **Worktree by default**: any request that changes files (code, config, docs) happens in a git
  worktree, without waiting for the option to be ticked in the app. If the session isn't in a
  worktree yet, call `EnterWorktree` before the first change; if it already is (option ticked, or an
  earlier `EnterWorktree`), stay there without creating a second one. A follow-up of the same task
  stays on the same branch. Questions, reviews and reads stay in the current folder.
- **Cloud session** (`CLAUDE_CODE_REMOTE=true`): run `.claude/bin/cloud-start` first, in the background;
  it turns on the git hooks and starts the stack. No worktree there: work in the checkout, on a branch in
  the format above created from `origin/main` (not the `claude/…` one the session was given), and never
  merge: the merge gate doesn't run there. Subagents have no worktree either. The rest:
  `docs/dev-environment.md`, "Cloud session".
- Right after entering the worktree, rename its branch to the format above with
  `git branch -m <type>/<issue>-<slug>`: a generated name (`claude/…`, `worktree-…`) never stays.
- The git hooks (enabled by the session-start hook) refuse, in a Claude Code session, a commit on
  `main` or on a branch outside the format, a push to `main`, any tag push, and a message that isn't a
  Conventional Commit.
- Issues are User Stories (`.github/ISSUE_TEMPLATE/user-story.md`), tracked on the GitHub project
  "sport tracking" (https://github.com/users/mathisrome/projects/7): Backlog, Ready, In progress,
  In review, then Done. The board follows the work by itself (`.github/workflows/move-issues.yaml`):
  pushing `<type>/<issue>-<slug>` moves the issue to In progress, opening its PR (not a draft) to
  In review, merging it to Done. So name the branch after the issue you work on and write
  `Closes #n` in the PR body: nothing to move by hand. A need described by a coach or an athlete goes
  through `/besoin` (`.claude/skills/besoin/`): an interview in French that ends with the stories
  created in Backlog.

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
- Architecture, access, design and loading rules are checked by code in `tests/Architecture/` (the
  list: `docs/architecture-tests.md`). An exception is declared there with its reason. A rule of this
  file that code can check goes there rather than staying text.

## Discover, don't guess

Your training data may be stale: look things up in the project. `bin/console about`,
`debug:router`, `debug:container`, `debug:autowiring <name>`, `debug:config <bundle>`,
`config:dump-reference <bundle>`, the source and docblocks under `vendor/`, and
https://symfony.com/doc/current/.
