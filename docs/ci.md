# CI

`.github/workflows/ci.yaml` runs on every PR and every push to `main`:

- `checks`: Composer lock in sync (`composer validate --strict`), no known vulnerability in the
  Composer and importmap packages (`composer audit`, `symfony security:check`, `importmap:audit`;
  blocking on a PR only, reported without failing on `main`, and on a deployment that runs the CI
  again), php-cs-fixer, PHPStan, Rector, container / YAML / Twig lint, translations (FR and EN, no
  missing key), Doctrine mapping against the migrations, icons locked;
- `tests`: PHPUnit and, on a PR, at least 80 % of the executable lines added under `src/` covered by
  the tests (`bin/changed-lines-coverage`), and mutation testing of those lines (Infection,
  `infection.json5`, docs/dev-environment.md "Mutation testing"): at least 80 % of the covered mutants
  killed. A surviving mutant is a behaviour change no test notices: add the assertion that kills it,
  not a test that runs the line without checking its result. The suite is dealt between 4 processes with a database each
  (`.github/ci/parallel-tests.sh`), whose coverage `bin/merge-coverage` puts together.
  It runs without Symfony's debug mode, three times faster, unlike `bin/phpunit` by itself: to reproduce a failure
  seen only there, run
  `.claude/bin/heavy-queue run docker compose exec -T php sh .github/ci/parallel-tests.sh 4`;
- `browser`: the tests that need a real browser (`tests/Browser/`, Symfony Panther; docs/dev-environment.md,
  "Browser tests"), in Chromium and in WebKit. `PagesTest` opens every GET page, logged in as the
  admin, the coach and the athlete of the fixtures, in French and in English. It fails on a response
  >= 400, a console error, a Live Component that doesn't re-render or names an unknown action, a
  serious accessibility violation (axe-core, WCAG 2.1 AA), a page wider than its window, text outside the system font or under 11 px
  (`docs/ux-guidelines.md`, "Apple's Human Interface Guidelines"), and, on each role's French walk, a
  contrast failure in the dark appearance. Each role walks its pages again on touch screens, a 375 px
  phone and a 768 px tablet, in French, which also fail on a control under 44 × 44 px (or squeezed to
  no width), and on the phone on a text field under 16 px. A new page with no link from an existing page, or no data to show, fails it:
  complete `src/DataFixtures/BrowserWalkFixtures.php`, add its path to a role's areas in `ROLES`, or leave it out in
  `EXCLUDED` with its reason. The tests are dealt between 6 stacks (`browser-shard`), and `browser` passes when they
  all do. Here as in `tests`, a new test must not count on another one having run before it;
- on a push to `main`, `tests` and `browser` are skipped when the commit has the same content as a PR
  whose CI passed (`.github/ci/reuse.sh`);
- on a version tag (`deploy.yaml` runs this workflow), all three are skipped when `main`'s CI passed on
  the tagged commit. When in doubt (no run, one failed, cancelled or still running), everything runs.

An audit can fail on a PR that touches no dependency: an advisory was published since. Update the
package in its own PR (`composer update <package> --with-dependencies`,
`bin/console importmap:update <package>`), merge it first, then merge `main` into the others.

`.github/dependabot.yml` opens up to three PRs every Monday: Symfony and Twig, the other Composer
packages (both within the constraints of `composer.json`), and the GitHub Actions. Claude's review
skips them, so they get no risk label and a human merges them.

`.github/workflows/hooks.yaml` runs the hooks' tests (`.claude/hooks/tests/`, `.github/ci/tests/`), in
under a minute, without Docker. `.github/workflows/entity-diagram.yaml` requires an `erDiagram` in the
"Data model" section of a PR that touches `src/Entity/` or `migrations/` (`REVIEW.md`, item 6).

Claude also reviews every PR in the CI (`.github/workflows/claude-review.yaml`) against `REVIEW.md`: the
`review` job makes two passes, the security first (item 1 of "What counts as a failure here" and the
"Security review" section), then the code (everything else, the risk and the acceptance criteria).
Findings arrive as inline comments (those of the security review start with "**Security**"), with one
summary for both, a `risk:low` / `risk:medium` / `risk:sensitive` label, and a failing `review` job while
an important finding of either stays open. They are the only code and security reviews of a PR: none runs
in a session before it is opened, but for a PR that changes that workflow (below); `/ux-review` is the
one that stays local. The review reads its rules (`REVIEW.md`, `CLAUDE.md`, `docs/`, `.claude/`, the path
lists of `.github/`) from the base branch, never from the PR, and checks that each acceptance criterion
of the issue the PR closes (`Closes #n`) is exercised by a test. A PR that changes that workflow is
skipped by the action and labelled `risk:sensitive`: it is the one case to review in the session, with
`/code-review` and `/security-review`, before a human merges it.

A failing check is fixed before merging. The PR body fills in `.github/pull_request_template.md`
(testing with proof, risk, how to revert).
