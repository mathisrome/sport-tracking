---
name: ux-review
description: Review the user experience of this branch's UI changes in a real browser, against docs/ux-guidelines.md. Use once the PR is open and its CI is green, when it changes the UI or a shared PHP class (a hook refuses the merge otherwise), then a second and last time on the fixes; also when asked for a "UX review", "revue UX", "check the UI", "does this page work on mobile". Reports findings like REVIEW.md; it does not edit code.
context: fork
agent: ux-reviewer
background: false
---

# UX review

The last review of a PR that changes the UI, once its CI is green, after `/code-review` (bugs),
`/security-review` and their fixes, since a fix can change what users see: it checks what a coach, an
athlete or the admin experiences, in a real browser.
The rules are in `docs/ux-guidelines.md`; read them first. Report only; fixing is a separate step.

This review runs in a subagent (`ux-reviewer`) that doesn't see the conversation that wrote the
code: everything it needs comes from the repository (the branch's diff, the docs) and the browser.
The report goes back to the main conversation, which fixes everything in one push and runs `/ux-review`
a second time, on the fixes only. There is no third pass without the user's word.

Arguments of the command (a scope given by the caller, empty otherwise): $ARGUMENTS

## 1. Scope

**A later pass is incremental.** Each pass after the first reviews only what changed since the commit
the latest report covered, not the whole branch again:

- That commit: the one the caller names in the arguments (`since <sha>`), else
  `.claude/hooks/ux-review-gate.sh --last-report` (the `Commit <sha>` of the latest
  `<!-- local-review:ux -->` report on the PR, when it is an ancestor of HEAD). None (first pass, or
  the branch was rebased): review the whole branch, as below.
- The scope: `ux-review-gate.sh --files --since <sha>` and `--pages --since <sha>`, the pages of those
  files only, then the same steps as below for them (roles, widths, languages, keyboard), with the
  same sampling beyond five pages (a layout such as `base.html.twig` lists nearly every page). Also
  check again every **important** finding of the previous report, fixed or not: one still there stays
  a finding, and the review isn't recorded.
- Shared PHP classes too: read `git diff --name-only <sha> -- src/Service/ src/Dto/` (committed or
  not) and follow each changed class to its pages, as for a whole review below: they join the scope.
- After a merge of `main`: a file the branch doesn't change itself (marked "not changed by the branch")
  is reviewed only where it meets the branch's change. `--pages --since` already keeps only those
  pages (all of them when the branch also changes a UI file that isn't a template or a component,
  whose pages it can't tell); for such a file with no page (CSS, a controller, a translation), read what it changes and
  look at it on the branch's own pages where it shows. Nothing of the above changed since `<sha>` on
  any page the branch touches (UI files and shared classes alike): say so and stop.
- The report's first line says it is an incremental pass since `<sha>`, and lists the pages
  covered.

The first pass, or a whole review:

- List the changed UI, committed or not: `.claude/hooks/ux-review-gate.sh --files`. The list is
  also empty without `origin/main` (shallow clone, other remote): check it
  (`git merge-base origin/main HEAD`) before concluding there is nothing to review.
- A behaviour change in a shared PHP class (a service a list or a form calls, under `src/Service/`
  or `src/Dto/`) changes what users see too, though the list doesn't show it: read
  `git diff --name-only origin/main...HEAD` and follow such a class to its pages.
- Map each change to the pages and Live Components a user sees
  (`docker compose exec php bin/console debug:router` for the URLs) and to the roles that reach them
  (admin, coach, athlete): read the `#[IsGranted]` on the controller action and on the Live
  Component class, and the voter it names.
- A shared template (a component of `templates/components/`, a partial, `base.html.twig`,
  `layout/`, the form theme `form/shadcn_layout.html.twig`) touches every page using it:
  `.claude/hooks/ux-review-gate.sh --pages` lists them, with the PHP method that renders each (a
  controller, or a service for an email). Up to five pages, review them all; beyond that, pick one of
  each kind (list, detail, form) and of each role, and say in the report which ones.
- Also look for where what the change shows comes back (the same block, the same label, the same
  action, e.g. with `grep` on the block's title): the consistency rules of `docs/ux-guidelines.md`
  ("Page structure") compare those places.
- Empty list and no shared class changed: say "No UI change, nothing to review" and stop.

## 2. In the browser

**Wait for your turn first.** One heavy check at a time runs on this machine, all sessions included:
`.claude/bin/heavy-queue acquire "UX review"`, with a 600000 ms timeout. Exit code 75 means another one is
running: run the same command again until it answers "your turn". Take the turn before starting the
stack, run the same command again every 20 minutes or so on a long review (a turn not renewed for 30
minutes goes to the next), and give it back as soon as the browser work is over, before writing the
report, even when you stop early: `.claude/bin/heavy-queue release`.

Use the Playwright `browser_*` tools (headless), whatever their prefix, never the user's own
browser. The stack is the one of the checkout or worktree under review (`docker compose up -d
--wait`), at `http://<checkout folder>.localhost` (http://sport-tracking.localhost for the main
checkout); http://localhost lists the running ones (see `docs/dev-environment.md`).

In a cloud session (`CLAUDE_CODE_REMOTE=true`), run the scripts described below with the VM's own node
and Playwright, on `http://sport-tracking.localhost`, not in the Playwright image.

Without those MCP tools (no Playwright plugin), walk the same path with Playwright scripts written
in `.playwright-mcp/` (git-ignored; `var/` is a container-only volume, out of reach). This subagent
has neither Edit nor Write: write each script through Bash, with a heredoc (`cat >
.playwright-mcp/walk.mjs <<'JS'`). Run them in the Playwright image on the stack's network, where
the app answers at `http://php`, screenshots in `.playwright-mcp/` too:

```bash
docker run --rm --ipc=host --network "$(basename "$PWD")_default" -v "$PWD/.playwright-mcp:/work" -w /work \
  mcr.microsoft.com/playwright:v<version>-noble \
  sh -c 'npm install --silent --no-save playwright@<version> >/dev/null && node walk.mjs'
```

`<version>` is the same in the image tag and in the npm package (a recent Playwright release);
`<project>_default` is the compose project's network (`docker network ls`).

- Log in through the login form with the fixture accounts `claude.admin@`, `claude.coach@`,
  `claude.sportif@sport-tracking.test`; the password is `UserFixtures::PASSWORD` in
  `src/DataFixtures/`. Don't write it in the report. The login page is in French until a language is
  chosen ("Mot de passe", "Se connecter"): don't select by English text.
- One role per tab: open each role in its own isolated context (`browser_tabs` action `new` with
  `isolatedContext`) instead of logging out and in again.
- The Symfony debug toolbar covers the bottom of a 375 px viewport and intercepts clicks: remove it on
  each page before clicking or taking a screenshot
  (`browser_evaluate`: `document.querySelectorAll('.sf-toolbar').forEach(e => e.remove())`). Its
  hidden profiler markup also matches `table`/`th` queries: scope them to the page's content
  (`main main`).
- For each page in scope, as each role that reaches it:
  1. **Mobile first**: `browser_resize` to 375×812, then 1280×800, and once to 768×1024 (tablet).
     Athletes use their phone at the gym. The CI's page walk (`browser` job, after the push) measures
     the first render of each page it visits, at 375 px on a touch screen, with its fixture data:
     controls under 44 × 44 px, a page wider than the screen, text fields under 16 px. Don't measure
     those again on that first render; do measure them where the walk doesn't go: an opened dialog,
     drawer or menu, a form showing its errors, a list after a Live re-render, a long name, and the
     pages it leaves out (`EXCLUDED` in `tests/Browser/pages.spec.mjs`: the invitation pages).
  2. Walk the main task end to end (create, edit, filter, sort, delete…), as a user would: click,
     type, submit. Then the unhappy paths: an invalid value, an empty list, a long name, a page the
     role may not open, another coach's athlete or program. Dev shows Symfony's exception page for a
     403/404: judge what users see in production at `/_error/403` and `/_error/404`.
  3. Both languages: open `/locale/en` or `/locale/fr` (`app_locale_switch`), which changes the
     session's language only, then look again for overflowing or untranslated text. Don't change a
     fixture account's profile language.
  4. Keyboard: Tab through the main form or dialog once; focus visible, order logical, Escape closes
     a dialog.
  5. **Apple HIG** (`docs/ux-guidelines.md`, "Apple's Human Interface Guidelines"): check what no
     test measures. On a phone, the main sections in the bottom tab bar for the role and the app bar
     pinned while scrolling; on a tablet and a computer, the sidebar beside the page. A short form or
     a choice opens in a sheet, not a page of its own. The hierarchy reads from size and weight, one
     clear primary action, nothing told by colour alone. Then once in the dark appearance
     (`browser_run_code_unsafe` or a script: `page.emulateMedia({ colorScheme: 'dark' })`; skip it
     while `app.css` doesn't follow `prefers-color-scheme`, a known gap): an opened dialog, sheet or menu and a form showing its errors, where the
     CI's walk, which only sees a page's first render, doesn't go; text, outlines and icons still
     readable, nothing left white or black. The CI already fails on a colour, a text size or a font
     outside the tokens (`DesignTokensTest`) and on the first render's contrast: don't report those
     again, report what they let through.
  6. After each interaction, read `browser_console_messages` with `level: "error"` (the tool only
     returns the messages since the last navigation: read it before changing page) for JavaScript
     exceptions: one usually means a dead Live Component. Known noise, not findings: `404 /_wdt/…`
     (the toolbar) and a `422` from `/_components/…` when a form is invalid.
- Screenshots: `browser_take_screenshot` with a file name relative to the session's working
  directory (`.playwright-mcp/ux-<page>-<role>-<lang>-<width>.png`, git-ignored); paths outside it are
  refused. Take one of each state you report, and of each page at 375 px even when it passes.
- Clean up: create data only under throwaway names starting with `UX review`, delete it before
  finishing, and check none is left. The dev database may hold real data: never change or delete
  data you didn't create.

## 3. Report

Same format as `REVIEW.md`:

- First line: the number of findings by level, or "No UX issues found", then the pages, roles,
  widths and languages covered.
- Each finding: **important** (a user can't finish the task, loses data or is misled), **nit**
  (friction, polish) or **pre-existing** (already there on `main`); the page and role; what happens,
  step by step; the rule broken in `docs/ux-guidelines.md`; the screenshot; the `file:line` to change
  when you can find it.
- Same problem in several places: one finding listing every place.
- Taste is not a finding: report what breaks a rule of the guidelines or stops a user, not "I'd make
  the button blue". A rule missing from the guidelines can be proposed at the end, apart.

## 4. Record the review

When the report has no **important** finding, record the review:
`.claude/hooks/ux-review-gate.sh --mark`, and say so in the report. `guard-bash.sh` then
lets the `gh pr merge` command reach the merge gate. A finding this subagent
itself dismisses as a false positive, with its reason in the report, doesn't count as important.

Otherwise, don't record it: the main conversation fixes, then runs `/ux-review` a second time. On that
second pass, say that the important findings left go to the user. If it judges
an important finding a false positive, it runs `/ux-review` again with its reason as the argument;
this subagent decides. `guard-bash.sh` refuses `--mark` outside this subagent: a guard against
forgetting, not a barrier against whoever wants to get around it.

A UI file changed after the review makes the mark stale: run the review again on what changed.

## 5. End of the report

The main conversation doesn't read this skill: it only gets the report. So end it with this
reminder, in two or three lines, addressed to it:

> Publish this report as a comment on the PR: it starts with `<!-- local-review:ux -->` and ends
> with `Commit <sha>` (the full 40-character sha), the commit holding the reviewed state of the UI
> files (the PR's head commit). Fix every finding in one push, then run `/ux-review` once more, on the
> fixes only; an important finding left after that second pass goes to the user. If a UI file changes afterwards, `merge-gate.sh`
> refuses the merge: run `/ux-review` again and publish a new report.
