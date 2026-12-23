# After a PR is opened: follow-up, merge, CI

The sequel of "Before saying it's done" in `CLAUDE.md`: what happens once the PR is open. The merge
gate (`.claude/hooks/merge-gate.sh`) checks these rules on GitHub and says, when it refuses, what to
fix or wait for.

## Following the PR

Once the PR is open, turn on its Auto-fix in the Claude app (CI, conflicts and review comments) right
away, without asking. If turning it on is refused, say so and carry on. Auto-fix doesn't report a
green CI: after opening and after each push, once the new commit's checks show up, also run
`gh pr checks <n> --watch` in the background (in a cloud session, which only has GitHub's REST API:
subscribe to the PR's activity, or read
`gh api repos/mathisrome/sport-tracking/commits/<sha>/check-runs`). When it ends, read the PR's state
again: all green, go to the merge conditions below; otherwise fix, without handling twice a failure
Auto-fix already reported.

Publish each local review's report as a PR comment, each starting with its marker on the first line:
`<!-- local-review:code -->` (`/code-review`), `<!-- local-review:security -->`
(`/security-review`) and, when the UI changes, `<!-- local-review:ux -->` (`/ux-review`). The UX report
ends with `Commit <sha>` (the full sha), the commit holding the UI state it reviewed. Reports, like the
PR itself, are written for someone who didn't follow the session.

## Merge

Merge the PR yourself, without asking, only when everything holds on the current head commit:

- every check is green, Claude's CI review included (its summary ends with `Commit <sha>`, to compare
  with the head sha);
- each finding of the local reviews, the CI review and the comments is fixed or answered with a reason
  (an **important** finding closed by an answer alone, with no commit fixing it, makes the PR
  `risk:sensitive`: it goes to a human, `REVIEW.md`, "Review rounds");
- the branch contains `main` and `main`'s CI is green;
- the label, read after that run, is `risk:low` or `risk:medium`.

Then merge that commit: `gh pr merge <n> --squash --match-head-commit <sha>` (cloud session:
`gh api -X PUT repos/mathisrome/sport-tracking/pulls/<n>/merge -f merge_method=squash -f sha=<sha>`),
so that a push arriving in between (Auto-fix) doesn't go in unreviewed. A `risk:sensitive` PR (access,
data, uploads, CI: `REVIEW.md`, "Risk grid") or one with no label (not classified yet) is merged by a
human. The repository has no branch protection: `merge-gate.sh`, called by `guard-bash.sh` for both
commands, checks all of this on GitHub before each merge and refuses otherwise. Only the CI sets the
risk label; auto-merge, `--admin`, tags and releases are refused.

## CI

`.github/workflows/ci.yaml` runs on every PR and every push to `main`:

- `checks`: Composer lock in sync (`composer validate --strict`), no known vulnerability in the
  Composer and importmap packages (`composer audit`, `importmap:audit`; blocking on a PR only, reported
  without failing on `main`, and on a deployment that runs the CI again), php-cs-fixer, PHPStan, Rector,
  container / YAML / Twig lint, translations (FR and EN, no missing key), Doctrine mapping against the
  migrations, icons locked;
- `tests`: PHPUnit and, on a PR, at least 80 % of the executable lines added under `src/` covered by
  the tests (`bin/changed-lines-coverage`), and mutation testing of those lines (Infection,
  `infection.json5`, docs/dev-environment.md "Mutation testing"): at least 80 % of the covered mutants
  killed. A surviving mutant is a behaviour change no test notices: add the assertion that kills it,
  not a test that runs the line without checking its result;
- `browser`: every GET page opened in Chromium (`tests/Browser/`, Playwright), logged in as the
  admin, the coach and the athlete of the fixtures, in French and in English. It fails on a response
  >= 400, a console error, a Live Component that doesn't re-render or calls an unknown action, or a
  serious accessibility violation (axe-core, WCAG 2.1 AA; known ones are listed in `AXE_KNOWN`, each
  to fix and remove), a page wider than its window, text outside the system font or under 11 px
  (`docs/ux-guidelines.md`, "Apple's Human Interface Guidelines"), and, on each role's French walk, a
  contrast failure in the dark appearance. Each role walks its pages again on touch screens, a 375 px
  phone and a 768 px tablet, in French, which also fail on a control under 44 × 44 px (or squeezed to
  no width), and on the phone on a text field under 16 px. A new page with no link from an existing page, or no data to show, fails it:
  complete `src/DataFixtures/BrowserWalkFixtures.php`, add its path to a role's areas in `ROLES`, or leave it out in
  `EXCLUDED` with its reason;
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

Claude also reviews every PR in the CI (`.github/workflows/claude-review.yaml`, job `review`) against
`REVIEW.md`: findings as inline comments, a `risk:low` / `risk:medium` / `risk:sensitive` label, and a
failing job while an important finding stays open; it complements the local reviews, it doesn't
replace them. It reads its rules (`REVIEW.md`, `CLAUDE.md`, `docs/`, `.claude/`, the path lists of
`.github/`) from the base branch, never from the PR, and checks that each acceptance criterion of the
issue the PR closes (`Closes #n`) is exercised by a test. A PR that changes that workflow is skipped by
the action and labelled `risk:sensitive`.

A failing check is fixed before merging. The PR body fills in `.github/pull_request_template.md`
(testing with proof, risk, how to revert).
