---
name: ux-review
description: Review the user experience of this branch's UI changes in a real browser, against docs/ux-guidelines.md. Use before every PR, after /code-review and /security-review, even when the UI seems unchanged (it stops by itself when no UI is touched); also when asked for a "UX review", "revue UX", "check the UI", "does this page work on mobile". Reports findings like REVIEW.md; it does not edit code.
---

# UX review

The third review before a PR, after `/code-review` (bugs) and `/security-review`: it checks what a
coach, an athlete or the admin experiences, in a real browser. The rules are in
`docs/ux-guidelines.md`; read them first. Report only; fixing is a separate step.

## 1. Scope

- List the changed UI: `git diff --name-only origin/main...HEAD -- templates/ src/Twig/ src/Controller/ src/Form/ src/Dto/ src/Service/ assets/ translations/`.
  A behaviour change in a shared PHP class (a service a list or a form calls) changes what users
  see too: follow it to its pages.
- Map each change to the pages and Live Components a user sees (`bin/console debug:router` for the
  URLs) and to the roles that reach them (admin, coach, athlete): read the `#[IsGranted]` on the
  controller action and on the Live Component class, and the voter it names. A change in a shared component
  (`templates/components/`, `base.html.twig`, `layout/`) means every page using it: pick the two or
  three most used.
- No UI change: say "No UI change, nothing to review" and stop.

## 2. In the browser

Use the Playwright MCP tools (`mcp__plugin_playwright_playwright__*`, headless), never the user's
own browser. The stack is the checkout's own: `http://<checkout folder>.localhost`
(http://sport-tracking.localhost for the main checkout); start it with `docker compose up -d --wait`
if needed.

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
  1. **Mobile first**: `browser_resize` to 375×812, then 1280×800. Athletes use their phone at the
     gym.
  2. Walk the main task end to end (create, edit, filter, sort, delete…), as a user would: click,
     type, submit. Then the unhappy paths: an invalid value, an empty list, a long name, a page the
     role may not open. Dev shows Symfony's exception page for a 403/404: judge what users see in
     production at `/_error/403` and `/_error/404`.
  3. Both languages: open `/locale/en` or `/locale/fr` (`app_locale_switch`), which changes the
     session's language only, then look again for overflowing or untranslated text. Don't change a
     fixture account's profile language.
  4. Keyboard: Tab through the main form or dialog once; focus visible, order logical, Escape closes
     a dialog.
  5. After each interaction, check `browser_console_messages` for JavaScript exceptions: one usually
     means a dead Live Component. Known noise, not findings: `404 /_wdt/…` (the toolbar) and a `422`
     from `/_components/…` when a form is invalid.
- Screenshots: `browser_take_screenshot` with a file name relative to the session's working
  directory (`.playwright-mcp/ux-<page>-<role>-<lang>-<width>.png`, git-ignored); paths outside it are
  refused. Take one of each state you report, and of each page at 375 px even when it passes.
- Clean up: create data only under throwaway names starting with `UX review`, delete it before
  finishing, and check none is left. Never change or delete data you didn't create.

## 3. Report

Same format as `REVIEW.md`:

- First line: the number of findings by level, or "No UX issues found", then the pages, roles and
  widths covered.
- Each finding: **important** (a user can't finish the task, loses data or is misled), **nit**
  (friction, polish) or **pre-existing** (already there on `main`); the page and role; what happens,
  step by step; the rule broken in `docs/ux-guidelines.md`; the screenshot; the `file:line` to change
  when you can find it.
- Same problem in several places: one finding listing every place.
- Taste is not a finding: report what breaks a rule of the guidelines or stops a user, not "I'd make
  the button blue". A rule missing from the guidelines can be proposed at the end, apart.
