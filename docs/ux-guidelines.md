# UX guidelines

What the UX review (`/ux-review`, `.claude/skills/ux-review/`) checks. The rules write down the
patterns the app already uses and the needs of `docs/cahier-des-charges.md`; when a page breaks one,
it is a finding. Changing a rule is a change to this file, in its own commit.

## Who uses it, where

- **Athletes** on their phone, at the gym, between two sets (cahier des charges: "mobile-first pour
  A1–A5"): one hand, little attention, a phone that sleeps or switches app.
- **Coaches** mostly on a computer, building programs; they must still be able to check and edit on a
  phone.
- **The admin** on a computer.

## 1. Mobile first

- Every page works at 375 px wide, whoever uses it: no horizontal scroll of the page, no text or
  button cut off, the sidebar opens as a drawer, every action reachable. A list never scrolls
  sideways, not even inside its own container: while it is under 48rem wide (a container query,
  `@container` and `@3xl:`), its secondary columns are hidden and fold into a summary line under the
  row's name, and only the name and the actions stay as columns, with at most a narrow icon-only column
  next to them (the exercise video link) (`ProgramList`, `ExerciseList`, `ProgramDayExercises`).
  The CI's page walk fails on a table that scrolls sideways at 375 px.
- From 768 px (a tablet in portrait), the sidebar takes its share of the width: a row of fixed columns
  follows the room its container has (a container query, `@container` and `@3xl:`), not the
  viewport's `md:`, so that no text is squeezed to nothing and the page never scrolls sideways.
- On a touch screen, every control is at least 44 × 44 px (Apple HIG; WCAG 2.5.5), on every page and
  for every role: the kit's components grow to 44 px under `pointer-coarse:` and keep their compact
  size with a mouse. A custom control does the same (`pointer-coarse:min-h-11`, `pointer-coarse:size-11`);
  a checkbox's label is its touch target. Two targets side by side don't overlap. A link inside running
  text is the only exception. The page walk of the CI (`tests/Browser/pages.spec.mjs`) fails on a
  smaller one, or a page that scrolls sideways, at 375 px and at 768 px.
- Form fields use 16 px text on a phone (`text-base md:text-sm`): under 16 px, Safari zooms the page in
  when the field is touched. The CI's page walk fails on a smaller one, and on a page wider than the
  screen, at 375 px.
- Athlete session screens: a numeric keyboard for loads and reps (`inputmode="decimal"` / `"numeric"`),
  and every set saved as soon as it is entered, so nothing is lost when the phone sleeps.
- Under 768 px, a tab bar pinned at the bottom (`AppTabBar`, its tabs from `TabBarProvider`) holds the
  user's top-level sections, at most five, home first and their profile last (Apple HIG, Tab bars); the
  sidebar, opened from the header, keeps every entry. A focus page (a session played) hides it for its
  own bar. The page header stays pinned at the top while the page scrolls.
- On a phone, a list row whose item has its own page with the same actions keeps only its main one
  (edit, or open): the others (duplicate, archive) come back in the row from 48rem (`ProgramList`). A
  row whose actions exist nowhere else keeps them (`ExerciseList`'s delete).
- On touch screens, no action depends on drag and drop or hover alone (`ProgramDayExercises` shows
  up/down buttons on `pointer-coarse` instead of the drag handle).

## 2. Page structure

- Signed-in pages extend `layout/app.html.twig`; pages reached without an account
  `layout/centered.html.twig`.
- `{% block title %}` and the page's `<h1 class="text-2xl font-bold">` say the same thing; the header
  shows that title only once the `<h1>` has scrolled away (`page_title_controller.js`), like a large
  title collapsing into the navigation bar. A greeting is a subtitle under the `<h1>`, not the title.
- A page reached from another (a session's recap, a session read by its coach) leads back with a
  labelled link at its top (`lucide:arrow-left` and the destination's name); a close button (an X) only
  closes a dialog or a sheet. A focus page names its way out by what it does ("Pause").
- The page's primary action is a `<twig:Button>` with an icon at the top right of the header
  (`flex flex-wrap items-center justify-between gap-2`, so it wraps under the title on a phone); one
  primary action per page.
- Text is aligned to the start (left in French and English), at every width: a title, a paragraph,
  a list, a dialog, an empty state. Only a button's label is centred. A kit component that centres its
  text is fixed locally (`docs/live-components.md`). A list keeps its bullets inside the text's margin.
- A link or a menu entry a user may not use isn't shown (the sidebar is filtered by role); an URL
  they reach anyway answers 403 with a page in their language that says what happened and leads back
  home, never a broken page.

### Spacing

An 8 px grid, after Apple's Human Interface Guidelines: every space between elements is a multiple of
8 px (`gap-2`, `gap-4`, `gap-6`, `gap-8`), on mobile, tablet and desktop alike, the kit's components
included. Space between elements is a `gap` on their flex or grid parent, not a margin between
siblings or a `space-x-*` / `space-y-*` class; no arbitrary value (`p-[22px]`;
`env(safe-area-inset-*)` is the one exception).

- `gap-0` between a title and its subtitle line: their line height separates them.
- Passive information under a list row's name (an exercise's muscle, technique, warm-up) is one line of
  small grey text joined by commas, not a badge: a badge is for a status or a count (Apple's two-level
  list rows).
- `gap-2` inside a group: a page title and its meta line (an email, a date), an icon and its text, badges, buttons, filters, a label and its field, a
  page header, the parts of a dense editor (a day's tabs, form and exercises).
- `gap-4` between the sections of a page, and between a section's toolbar and its content; also
  between two fields side by side (`gap-2` in the editor's one-line day form, a dense editor part).
- `gap-6` between the rows of a form and between stacked cards; `gap-4` between a field and an option
  that belongs to it (the avatar and "remove the photo").
- Table-like rows (list tables): `px-2 py-2`, one 14 px line, about 44 px high with a mouse,
  columns `gap-x-2`.
- An inner level is never more spaced than its container. The 44 px touch targets (Apple's 44 pt)
  go under `pointer-coarse:` only, and the page keeps a 16 px margin on a phone.

The grid is about the space between elements: gaps, and the margins that remain (a popover's offset,
a separator's). A padding is a control's inside (a button's or a badge's height and label room) and
stays free, as does a negative margin that cancels one.

`tests/Architecture/SpacingScaleTest.php` fails on a gap or a margin off the grid, a `space-*` class
or an arbitrary spacing value in any template or Stimulus controller, the kit's included, and on a
margin or gap length off the grid in `assets/styles/` (px, rem or `--spacing()`). A kit update brings
back the kit's 4 px steps: move them to the grid again (the test lists the classes; it does not read
the `--spacing()` values inside a CSS variable such as `Card`'s `--card-spacing`).

### Appearance

- Light and dark follow the system's appearance (`prefers-color-scheme`, Apple HIG Dark Mode); no
  colour is written outside the theme's variables without its `dark:` pair.
- Text keeps a 4.5:1 contrast and a control's outline 3:1 (a field's border, `--input`); a destructive
  confirmation is a solid red button (`AlertDialog:Action variant="destructive"`); the current page
  stands out in the sidebar (`bg-sidebar-primary`).

## 3. Lists

- Filters and sort as in `docs/live-components.md`; their state is in the URL, so back, reload and
  sharing a link keep it, and so does coming back from a form (save, delete or cancel).
- An empty list shows `<twig:Empty>` with an icon and a title, and tells **"nothing yet"** apart from
  **"nothing matches the filters"** (`ProgramList`, `AthleteList`). When the user can fix it, add the
  action (create the first one, clear the filters).
- Row actions sit in the last column, right-aligned, as icon buttons with an `aria-label`.

## 4. Forms

- Forms are Live Components: a field is validated as soon as it is left, the error under the field
  in the user's language (`form_errors` → `Field:Error`), the label turning red.
- The submit button is disabled while saving (`data-loading="addAttribute(disabled)"`) so a double tap
  doesn't save twice; an autosaved form shows its state (saving / saved at / not saved), like
  `ProgramExerciseForm`.
- Buttons: the primary submit first, then a `variant="outline"` Cancel link back to where the user
  came from. Their text says what happens ("Create", "Save", "Send the invitation"), not "OK".
- Every constraint on a typed field carries its own message, which says what to enter ("Donnez un nom
  au programme."), never Symfony's default ("Cette valeur ne doit pas être vide."):
  `tests/Architecture/ValidationMessageArchitectureTest.php` fails on a `NotBlank` or an `Email`
  without `message:`, and on a form's `Range` (`src/Dto/`) without `notInRangeMessage:`. A `Length`
  keeps Symfony's message, which already gives the limit.
- After a refused submit, the focus goes to the first invalid field, scrolled into view
  (`focus_invalid_controller.js`, on every page).
- Help text with `Field:Description` and `aria-describedby`. A typed value is never lost on a
  validation error or a re-render.

## 5. Feedback

- Every action that changes data ends with a visible result: the page shows the change, and a flash
  (`FlashType`): **Success** for a creation or a positive outcome, **Info** for an update, an archive
  or a removal, **Destructive** for a deletion or an action refused (with why, and what to do).
- An action that takes time shows it is working (disabled button, spinner, dimmed area). A list
  filtered or sorted by a Live Component shows it is reloading.
- An error message says what went wrong and how to fix it, in the user's words: never an exception
  message, a code or "An error occurred".

## 6. Destructive and irreversible actions

- An action that deletes, archives, removes someone's access or can't be undone is confirmed with
  `ConfirmDialog` (or the same `AlertDialog` for a Live action): the title names the item, the
  description says the consequences, Cancel is the safe choice, the confirm button is `destructive`
  and repeats the action's label.
- A reversible one-click action (activate, duplicate) is not confirmed; the flash says what happened.

## 7. Text and languages

- Everything in both languages, through translation keys (CLAUDE.md); kit components get translated
  labels instead of their English defaults.
- French is often 20–30 % longer: check both languages at 375 px, buttons and table headers included.
- User content (names, notes) is shown as typed. Dates and numbers follow the language
  (`format_date`, `format_number`).
- The same thing has the same name everywhere (page title, menu entry, button, flash).

## 8. Accessibility

- One `<main>` landmark per page, one `<h1>`.
- An icon-only button has an `aria-label`; a decorative icon `aria-hidden`.
- Everything works with the keyboard: Tab order follows the page, focus is visible (the kit's
  `focus-visible` ring; a list row opened by its name's link, `data-row-link`, is ringed whole),
  Escape closes a dialog or a sheet, Enter submits a form. The first Tab stop of a signed-in page is
  "Aller au contenu", past the sidebar.
- Information is never given by colour alone (an error has a message, a status a label).
- Tabs, sort headers and live regions keep their ARIA (`role="tab"`, `aria-sort`, `aria-live`), as
  the kit and `ProgramDays` do.

## Known gaps on `main`

Already there before these guidelines: report them as **pre-existing**, not against the change that
happens to touch the page.

- `ExerciseList` and `UserList` have a single empty state for both cases (`ExerciseList`'s says "no
  exercise matches these filters"); no `<twig:Empty>` has an action; pending invitations, program days
  and day exercises use a plain `<p>` instead.
- The four lists show no loading state while filtering or sorting.
- Some ways back still lose a list's state: "New program" and the program form's Cancel come back to
  a bare `/programs`, archiving from an athlete's page goes to `/programs` rather than back to that
  athlete, and the athlete page's Back link and sending an invitation drop the athlete search.
- The breadcrumb has a single level, even on detail and creation pages.
- No marker for required fields.
- The drag handle in `ProgramDayExercises` has a `title` but no `aria-label`.
