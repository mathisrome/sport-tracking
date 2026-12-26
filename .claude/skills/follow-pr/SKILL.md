---
name: follow-pr
description: What to do once a pull request of this repository is open, until it is merged - Auto-fix, waiting for the CI, answering the CI's code and security reviews, publishing the UX review's report as a comment, the conditions to merge it and the only command that may. Use right after opening a PR, after each push to it, and before any merge; also when asked to "follow the PR", "merge", "suis la PR", "merge la PR".
---

# After a PR is opened: follow-up and merge

The sequel of "Before saying it's done" in `CLAUDE.md`: what happens once the PR is open. The merge
gate (`.claude/hooks/merge-gate.sh`) checks these rules on GitHub and says, when it refuses, what to
fix or wait for. What the CI runs, and what to do when an audit fails: `docs/ci.md`.

**In a cloud session** (`CLAUDE_CODE_REMOTE=true`), never merge, whatever the label: the merge gate
doesn't run there. Say the PR is ready, it is merged from the Mac or by the user. `gh pr` fails there too:
read the checks with `gh api repos/mathisrome/sport-tracking/commits/<sha>/check-runs`.

## Following the PR

Once the PR is open, turn on its Auto-fix in the Claude app (CI, conflicts and review comments) right
away, without asking. If turning it on is refused, say so and carry on. Auto-fix doesn't report a
green CI: after opening and after each push, once the new commit's checks show up, also run
`gh pr checks <n> --watch` in the background. When it ends, read the PR's state again: all green, go to the
merge conditions below; otherwise fix, without handling twice a failure Auto-fix already reported.

The CI's code and security reviews are the PR's only ones (`docs/ci.md`). Wait for every check to finish,
then fix the failures and the findings of both reviews together, in one push: each push runs the whole CI
and both reviews again. Fix a finding, or answer on its thread with the reason it doesn't hold; when only
answers changed, re-run the review's jobs instead of pushing (`gh run rerun <run id>`). A PR that changes
`claude-review.yaml` isn't reviewed by the CI: run `/code-review` then `/security-review` in the session, and
publish what they found and what became of it in a comment, for the human who merges it.

When the checks are green and the PR changes the UI, run `/ux-review`: once, then a second time on its
fixes only, pushed together (`CLAUDE.md`, "Before saying it's done"). An important finding left after
the second pass goes to the user. Running it earlier would review a UI the CI's findings may still change.

When the UI changes, publish the report of `/ux-review` as a PR comment starting with its marker on the
first line, `<!-- local-review:ux -->`, and ending with `Commit <sha>` (the full sha), the commit holding the
UI state it reviewed. The report, like the PR itself, is written for someone who didn't follow the session.

## Screenshots

A PR that changes a page, a Live Component or a Stimulus controller shows it: one comment, apart from the
UX report, with a phone (375 px) screenshot of each changed page, plus a desktop one when the layout
differs. A comment rather than the PR's body, whose every edit re-runs a check. Post it once the UI no
longer moves (after the UX review), and again only if the UI changes after that:

```bash
gh pr comment <n> --body "Screenshots at <sha>" --attach '.browser/<file>.png#<what it shows>'
```

- The repository is public, so are the images: fixture accounts and data only, never the real ones of
  the dev database. Look at each image before sending it.
- It takes `gh` 2.99 or later, on the Mac. A cloud session can't upload an image (its proxy refuses it): it
  copies the files to `.browser/` in the Mac's checkout, then a Remote Control session there runs the
  command. Without the Mac, say the screenshots are still missing.

## Merge

Merge the PR yourself, without asking, only when everything holds on the current head commit:

- every check is green, Claude's code and security reviews included (their summary ends with `Commit <sha>`, to compare
  with the head sha);
- each finding of the CI's reviews, the UX review and the comments is fixed or answered with a reason
  (an **important** finding closed by an answer alone, with no commit fixing it, makes the PR
  `risk:sensitive`: it goes to a human, `REVIEW.md`, "Review rounds");
- when the UI changes, the UX review passed on its current state, recorded in this checkout
  (run the merge from the PR's worktree, on its head commit);
- the branch contains `main` and `main`'s CI is green;
- the label, read after that run, is `risk:low` or `risk:medium`.

Then merge that commit: `gh pr merge <n> --squash --match-head-commit <sha>`, so that a push
arriving in between (Auto-fix) doesn't go in unreviewed. A `risk:sensitive` PR (access, data,
uploads, CI: `REVIEW.md`, "Risk grid") or one with no label (not classified yet) is merged by a
human. The repository has no branch protection: `merge-gate.sh`, called by `guard-bash.sh`, checks
all of this on GitHub before each merge and refuses otherwise. Only the CI sets the risk label;
auto-merge, `--admin`, tags and releases are refused.
