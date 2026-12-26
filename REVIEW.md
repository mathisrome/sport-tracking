# REVIEW.md

What a review of this repo looks for. It complements `CLAUDE.md` (the conventions) and
`.claude/rules/` (those of one kind of file): a change that breaks a rule written there is a finding,
and so is a change that makes a rule there out of date.

Before judging, read every file of `.claude/rules/` whose `paths` match a file of the diff: reading the
diff doesn't load them. In the CI, the base branch's are in `.base-rules/.claude/rules/`.

## What counts as a failure here

Report these first; each is a real bug, not a matter of taste:

1. **Access control.** A user reaches or changes data that isn't theirs: a coach another coach's
   athlete or program, an athlete another athlete's program, a non-admin the admin area or the global
   exercise library. Live Components are served by `/_components`, not by the page's controller: a
   component that reads or writes data needs `#[IsGranted]` on the class and a voter check in every
   `#[LiveAction]` that acts on an entity, and an entity id taken from a `LiveProp` or an action
   argument is never trusted.
2. **Data loss or a broken schema.** An entity change without its migration, a migration that doesn't
   match the mapping (`doctrine:schema:validate`), a `down()` that doesn't undo `up()`, a cascade or
   `orphanRemoval` that deletes more than intended, a missing transaction around multi-step writes.
3. **Untranslated or one-sided text.** Hardcoded UI text, or a key added to only one of
   `messages.fr.yaml` / `messages.en.yaml`. User content (notes, program/day names) passed through
   `|trans`. French text (`messages.fr.yaml`, a French doc or skill) that breaks `.claude/rules/writing-fr.md`:
   `.claude/hooks/french-typography.sh --diff origin/main` spots dashes, arrows, `...` and emoji;
   straight quotes, spacing, typos and anglicisms are read.
4. **A Live Component that stops working in the browser.** An unknown `data-action` /
   `data-loading` modifier (it stops the whole controller), a `PasswordType` without
   `'always_empty' => false`, a file input not sent with `data-live-action-param="files|…"`, a kit
   file overwritten without its local fix (see `docs/DESIGN.md`, "The UI kit (shadcn)").
5. **No test for the behaviour.** A feature or a fix without a test that exercises it as a caller
   would (HTTP request, Live Component action, service call). A bug fix's test fails without the fix.
6. **Docs that lie.** `CLAUDE.md`, `REVIEW.md`, `docs/`, `.claude/` or a docblock that no longer matches the code.
   A PR that changes `src/Entity/` or `migrations/`, even for one field, also has in the "Data model"
   section of its description a Mermaid `erDiagram` limited to the touched entities: their added or
   changed fields and their relations with cardinality. The `Entity diagram` job
   (`.github/ci/entity-diagram.sh`) checks the block exists and names each added or changed entity;
   the review checks it tells the truth.
7. **Wrong layer or copied data.** The same data or rule written in several files instead of one
   place (a page hierarchy, a navigation label, a condition), or put in a layer `CLAUDE.md` excludes
   while the project already has a similar case to follow (`SidebarProvider`, a service, an entity
   method). Not "could be cleaner": every copy has to be found and changed by hand next time, and the
   one forgotten shows wrong information. The finding names the case to follow and every copy.

For a bug fix, look for the root cause: a fix that only hides the symptom is a finding.

## Security review

A review of its own in the CI, on every push of a PR, just before the code review: it takes item 1
above and this section, the code review takes the rest. Read `docs/SECURITY.md` first: it says what to
protect and against whom, and a risk it accepts, as written there, is not a finding. It never excuses a
break of item 1 or of the list below. What to look for in this app, beyond item 1:

- **Writable LiveProps are user input.** Anything `#[LiveProp(writable: true)]` (filters, sort,
  `day`) can be set to any value by the browser: validate it (enum, known id the user may access)
  before using it in a query. An entity LiveProp is never writable.
- **CSRF and HTTP methods.** A classic route that changes data is POST-only with
  `#[IsCsrfTokenValid]`; no state change on GET.
- **Invitation tokens** (`CoachAthlete::$token`). Unguessable (`random_bytes`), single-use, expired after
  `CoachAthlete::INVITATION_DAYS` days, looked up
  rather than compared by hand, never logged or put in a redirect. Accepting one never lets someone take over an
  existing account or pick their own role. Error messages don't reveal whether an email exists.
- **Roles and ownership in forms.** A form a coach or an athlete submits never maps `roles`, the
  owner (coach, athlete), a status, or another user's id; the server sets them.
- **Output.** No `|raw` on anything a user typed; video links go through `YouTubeVideo`, never a raw
  URL in an `<iframe src>` or `href`.
- **Queries and redirects.** DQL/SQL with bound parameters only, never concatenated input; no
  redirect to a URL taken from the request.
- **Uploads** (`AvatarStorage`). Type and size validated, a generated file name, never the client's
  name or a path built from user input.
- **Secrets.** No real secret in a committed `.env*`, fixture, test or log line.

A security finding is **important** by default and blocks the PR until fixed, or answered with a
reason when it is a false positive. A finding is closed when a later commit fixes it.

## UX review

Every pull request that changes the UI (the files listed in `.claude/hooks/ux-review-gate.sh`) or a
shared PHP class (`src/Service/`, `src/Dto/`) also gets `/ux-review`, once its CI is green, then once more
on the fixes: its report may not be there yet when this review runs, which isn't a finding. It is a real-browser walk
through the changed pages, at 375 px, on a tablet and on desktop, in both languages, against
`docs/DESIGN.md`, in a subagent that doesn't see the conversation. It reports in the format
below, and its report is published on the PR (`<!-- local-review:ux -->`, ending with `Commit <sha>`).
The code review doesn't repeat it: it checks the UX only where the diff itself breaks a rule of the
guidelines (a missing confirmation, an untranslated label, an icon button without `aria-label`).

## Risk grid

Every PR gets a `risk:low`, `risk:medium` or `risk:sensitive` label
(`.github/workflows/claude-review.yaml`). A `low` or `medium` PR may be merged by Claude
(`.claude/hooks/merge-gate.sh`); a `sensitive` PR is read and merged by a human. What counts is not
only the file touched but the kind of change made there. A human keeps what is hard to undo or guards
the rest: access, users' data, production, and the checks themselves.

1. **Always sensitive.** The paths of `.github/sensitive-paths.txt`: access control (`src/Security/`,
   `security.yaml`, CSRF, `User`, sessions and services config, bundles), secrets and `.env*`,
   sign-up through an invitation and anything that handles a token, uploads (`AvatarStorage`), roles
   (`UserAdministration`), erasing or exporting a user's data (`AccountEraser`, `PersonalDataExporter`),
   what frames merging (workflows, CI scripts, PR template, these lists, this file), all of `.claude/`
   (hooks, settings, rules, skills and subagents, which can declare hooks), the git hooks, a
   sub-folder's `CLAUDE.md`, and production (`Dockerfile`, `frankenphp/` except `*.dev.ini`,
   `compose.prod.yaml`). Any change there gives `sensitive`, whatever its size, and `merge-gate.sh`
   refuses to merge it. Same, outside the list, for:
   - an `#[IsGranted]` or a voter check removed, replaced or loosened on a controller or a component, or
     a change to an entity or repository method that decides an access (a new action that repeats its
     class's own check is `medium`);
   - a page, a query or a service that shows someone data of another user they didn't see before (a
     coach and their athletes, for instance), even behind an existing check;
   - health data (check-ins, athletes' notes): a change in what is kept, who reads it or how long;
   - anything that sends mail.
2. **To be judged.** The paths of `.github/watched-paths.txt` never give `low`. The review picks
   `medium` or `sensitive` from the nature of the change:
   - **Entities and migrations.** `medium`: a field added, nullable or with a default, a new entity, a
     relation added without cascade or `orphanRemoval`, a validation constraint or its message added, a
     method, a comment or another way to write the same mapping with no change to the schema, a migration
     that only adds and whose `down()` undoes exactly its `up()`. `sensitive`: a column or table
     dropped or renamed, a type changed, NOT NULL or a unique constraint on existing data, a cascade or
     `orphanRemoval` added, a migration that transforms data or whose `down()` loses some.
   - **Configuration, checking tools (`phpstan*.neon`, `rector.php`, `phpunit.dist.xml`,
     `.php-cs-fixer.dist.php`, `infection.json5`), `tests/Architecture/`, `tests/Support/`.**
     `medium`: adding a setting, a rule, a check or test data, or an exception with its reason
     to a display rule (`DesignTokensTest`, `SpacingScaleTest`). `sensitive`: removing or loosening a
     rule, adding any other exception or an ignore, widening a permission, touching access routing or a
     guard, or putting a `security:`, `framework:` or `services:` key in another `config/` file
     (Symfony merges them all).
   - **Dependencies** (`composer.*`, `symfony.lock`, `importmap.php`). `medium`: a patch or minor
     version of a package already there, or any version change, addition or removal of a package only
     installed in development (`packages-dev` in `composer.lock`). `sensitive`: a new package, a package
     removed or a major version among those production uses (`importmap.php` included), a new Composer
     plugin, or the removal of a tool that checks the code.
   - **Admin pages** (`src/Controller/Admin/`). `medium`: display, navigation, a list's filters.
     `sensitive`: who may open them, or what an action does to an account or a role.
   - **Agent rules** (`CLAUDE.md`, `docs/`). `medium`: describing what the PR adds or fixes, or a
     new rule. `sensitive`: a rule removed, loosened or made optional (see below).
   - **Development Docker** (`compose*.yaml`, `frankenphp/conf.d/*.dev.ini`). `medium`: what only
     changes the local stack. `sensitive`: what also changes production.
   - A change no rule of its group describes is `sensitive`.
3. **The rest.** `low`: text, docs, tests or style, with no effect on behaviour. `medium`: behaviour
   changed.

In every case, `sensitive` also for a `CLAUDE.md` or `docs/` diff that removes, loosens or makes
optional a rule about merging, reviews (the UX review included), tests, access, data, security,
accessibility, production or architecture. A display or writing rule that changes with the product is
`medium`.
Docs describing what the PR adds or fixes are judged like the code they describe. A `sensitive`
change gets a thorough review, and the author reads it themself before merging. When in doubt between
two levels, the review takes the higher one. Claude's review in the CI reads these rules, `CLAUDE.md`,
`.claude/`, `docs/` and the path lists from the base branch, never from the PR.

## What not to report

- Style and formatting: php-cs-fixer, Rector and PHPStan run in the hooks and the CI. Don't report
  what they would catch, nor what the rules of `tests/Architecture/` check. An exception added to one
  of those rules (or to `rector.php`'s `withSkip()`) is a finding when its reason doesn't hold.
- Naming, comment wording, or "could be cleaner" with no behaviour behind it, unless it breaks a
  rule written in `CLAUDE.md` or `.claude/rules/`.
- Ignore: `vendor/`, `assets/vendor/`, `assets/icons/` (generated by `ux:icons:lock`),
  `var/`, `public/assets/`, `composer.lock`, `importmap.php` version bumps, `symfony.lock`.
- Kit files in `templates/components/` and `assets/controllers/` copied by `ux:install`: review only
  the local fixes.

## How to report

- Every finding gives `file:line` from the diff; never guess a file name or a line.
- Mark each one **important** (a bug this change adds or makes worse), **nit** (minor), or
  **pre-existing** (already there before the change: report it, but it doesn't block the change).
- Say what goes wrong, with a concrete scenario (which user, which request, which data).
- When several findings are the same mistake, report the class of bug once with every location, so
  the author fixes them all in one pass.
- Start with a one-line summary: the number of findings by level, or plainly "No issues found."

## Review rounds

A review must converge:

- The code and security reviews in the CI are the PR's first ones: the first round reports everything it
  finds, since each finding kept for later costs a push and a whole CI run.
- After the first round, re-review only what changed since the last round, and don't re-report a
  finding already raised and answered.
- After three rounds, stop and question the approach instead of fixing line by line; a session
  working without a human (Claude alone) then leaves the PR to a human, saying what doesn't converge.
- Every finding is fixed or answered with a reason (false positive, intentional) before merging. An
  **important** finding closed by an answer alone, with no commit fixing it, makes the PR
  `risk:sensitive`: the author and the review are both models, a human decides.
