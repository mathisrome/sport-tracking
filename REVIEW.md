# REVIEW.md

What a review of this repo looks for. It complements `CLAUDE.md` (the conventions): a change that
breaks a rule written there is a finding, and so is a change that makes a rule there out of date.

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
   `|trans`.
4. **A Live Component that stops working in the browser.** An unknown `data-action` /
   `data-loading` modifier (it stops the whole controller), a `PasswordType` without
   `'always_empty' => false`, a file input not sent with `data-live-action-param="files|…"`, a kit
   file overwritten without its local fix (see `docs/live-components.md`).
5. **No test for the behaviour.** A feature or a fix without a test that exercises it as a caller
   would (HTTP request, Live Component action, service call). A bug fix's test fails without the fix.
6. **Docs that lie.** `CLAUDE.md`, `REVIEW.md`, `docs/`, `.claude/` or a docblock that no longer matches the code.

For a bug fix, look for the root cause: a fix that only hides the symptom is a finding.

## Security review

`/security-review` runs on every branch before its PR, on top of the code review. What to look for
in this app, beyond item 1 above:

- **Writable LiveProps are user input.** Anything `#[LiveProp(writable: true)]` (filters, sort,
  `day`) can be set to any value by the browser: validate it (enum, known id the user may access)
  before using it in a query. An entity LiveProp is never writable.
- **CSRF and HTTP methods.** A classic route that changes data is POST-only with
  `#[IsCsrfTokenValid]`; no state change on GET.
- **Invitation tokens** (`CoachAthlete::$token`). Unguessable (`random_bytes`), single-use, looked up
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

Every pull request also gets `/ux-review`, even when the UI seems unchanged (it stops by itself when
no UI is touched): a real-browser walk through the changed pages, at 375 px and on desktop, in both
languages, against `docs/ux-guidelines.md`. It reports in the format below.
The code review doesn't repeat it: it checks the UX only where the diff itself breaks a rule of the
guidelines (a missing confirmation, an untranslated label, an icon button without `aria-label`).

## Sensitive paths

A change touching these gets a thorough review, and the author reads it themself before merging,
whatever the size of the diff. The same list, as regular expressions, is in
`.github/sensitive-paths.txt`: a pull request touching one gets the `risk:sensitive` label (see
`.github/workflows/claude-review.yaml`); changing one without the other is a finding.

- `src/Security/` (voters, `UserChecker`), `config/packages/security.yaml`, `User::isEqualTo()`,
  the `#[IsGranted]` attributes on controllers and components
- `migrations/`, `src/Entity/`
- `src/Controller/SecurityController.php`, `src/Controller/InvitationController.php` and
  `src/Service/CoachingInvitations.php` (sign-up through an invitation), anything that sends mail or
  handles a token
- `src/Service/AvatarStorage.php` (uploads)
- `src/Controller/Admin/`, `src/Service/UserAdministration.php` (users and roles)
- `tests/Architecture/`, `phpstan.dist.neon` (it registers the phpat rules) and `rector.php`:
  removing a rule or adding an exception there loosens a check
- `.github/` (workflows, PR template, this list), `.githooks/`, `.claude/settings.json`, `.claude/hooks/`,
  `.claude/cloud/` (in a cloud session it installs those hooks and the `permissions.deny` rules)
- `Dockerfile`, `compose*.yaml`, `frankenphp/` (the entrypoint loads fixtures and migrates)
- `REVIEW.md` and `CLAUDE.md`: Claude's review in the CI reads them from the pull request itself

## What not to report

- Style and formatting: php-cs-fixer, Rector and PHPStan run in the hooks and the CI. Don't report
  what they would catch, nor what the rules of `tests/Architecture/` check. An exception added to one
  of those rules (or to `rector.php`'s `withSkip()`) is a finding when its reason doesn't hold.
- Naming, comment wording, or "could be cleaner" with no behaviour behind it, unless it breaks a
  rule written in `CLAUDE.md`.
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

- After the first round, re-review only what changed since the last round, and don't re-report a
  finding already raised and answered.
- After three rounds, stop and question the approach instead of fixing line by line.
- Every finding is fixed or answered with a reason (false positive, intentional) before merging.
