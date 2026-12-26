# Design

The design of the app in one file: the UX rules first, then the UI kit that carries them ("The UI kit
(shadcn)", at the end).

The UX rules are what the UX review (`/ux-review`, `.claude/skills/ux-review/`) checks. They write down
the patterns the app already uses and the needs of `docs/cahier-des-charges.md`; when a page breaks one,
it is a finding. Changing a rule is a change to this file, in its own commit.

## Who uses it, where

- **Athletes** on their phone, at the gym, between two sets (cahier des charges: "mobile-first pour
  A1–A5"): one hand, little attention, a phone that sleeps or switches app.
- **Coaches** mostly on a computer, building programs; they must still be able to check and edit on a
  phone.
- **The admin** on a computer; they are a coach and an athlete too.

## 1. Mobile first

- Every page works at 375 px wide, whoever uses it: no horizontal scroll of the page, no text or
  button cut off, the tab bar stands in for the sidebar, every action reachable. A list never scrolls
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
  text is the only exception. The page walk of the CI (`tests/Browser/PagesTest.php`) fails on a
  smaller one, or a page that scrolls sideways, at 375 px and at 768 px.
- Form fields use 17 px text on a phone (`text-base md:text-sm`): under 16 px, Safari zooms the page in
  when the field is touched. The CI's page walk fails on a smaller one, and on a page wider than the
  screen, at 375 px.
- Athlete session screens: a numeric keyboard for loads and reps (`inputmode="decimal"` / `"numeric"`),
  and every set saved as soon as it is entered, so nothing is lost when the phone sleeps.
- Under 768 px, a tab bar pinned at the bottom (`AppTabBar`, its tabs from `TabBarProvider`) holds the
  user's top-level sections, at most five, home first and their profile last (Apple HIG, Tab bars); it
  is the only navigation there, an iPad mini in portrait (744 px) included: no sidebar nor toggle, so an
  entry without a tab is reached from a page (the home cards, the coach dashboard's included, "Se déconnecter" at the end of the
  profile), but the admin dashboard, left out while it is a "coming soon" page. A focus page
  (a session played) hides it for its own bar. What the keyboard reaches scrolls above it, never behind
  (`scroll-padding-bottom` in `app.css`, `tab_bar_controller.js`; `TabBarFocusTest`). The page header stays pinned at the top while the page
  scrolls.
- On a phone, a list row whose item has its own page with the same actions keeps only its main one
  (edit, or open): the others (duplicate, archive) come back in the row from 48rem (`ProgramList`). A
  row whose actions exist nowhere else keeps them (`ExerciseList`'s delete).
- On touch screens, no action depends on drag and drop or hover alone (`ProgramDayExercises` shows
  up/down buttons on `pointer-coarse` instead of the drag handle).

## Apple's Human Interface Guidelines

The design follows Apple's Human Interface Guidelines (https://developer.apple.com/design/human-interface-guidelines/):
the app should feel at home in Safari on an iPhone, an iPad or a Mac. Where a rule below and the
HIG differ, this file wins, and changing it is a change to this file. The HIG's numbers are in
points; on the web, 1 pt is 1 CSS px.

### Foundations

- **Font**: the system font, San Francisco on Apple devices (the theme's `font-sans`, `ui-sans-serif,
  system-ui`), never a web font; `font-mono` (the system's monospace) for code and keyboard keys only.
- **Text sizes**: iOS's text styles at their default size, under Tailwind's names, set in
  `assets/styles/app.css` in rem (they follow the browser's text size): the type scale below only
  (`DesignTokensTest::TEXT_SIZES`), never an arbitrary size (`text-[13px]`); nothing under 11 px, iOS's
  smallest size (Caption 2). Hierarchy comes from size and weight (`font-medium`, `font-semibold`),
  not from colour alone.

  | Class | iOS text style | Size / line height | For |
  |---|---|---|---|
  | `text-3xl` | Large Title | 34 / 41 | a page's title, through `<twig:PageTitle>` only |
  | `text-2xl` | Title 1 | 28 / 34 | the same title from 1024 px, the login page's |
  | `text-xl` | Title 2 | 22 / 28 | a title inside a card, a played session's compact title |
  | `text-lg` | Title 3 | 20 / 25 | a figure |
  | `text-base` | Body, Headline | 17 / 22 | a card's or a sheet's title, a field on a phone |
  | `text-sm` | Subheadline | 15 / 20 | the text of the app: rows, labels, buttons, help, a section's title (`<twig:SectionTitle>`) |
  | `text-xs` | Caption 1 | 12 / 16 | a badge, a row's summary line, a tab's label |
- **Colours**: semantic tokens only (`bg-background`, `text-foreground`, `text-muted-foreground`,
  `bg-destructive/10`, `border-input`…), defined once in `assets/styles/app.css` for the light and the
  dark appearance, so that a page switches with the system. Never a palette colour (`text-red-600`,
  `bg-white`) nor a literal (`#fff`, `rgb()`, `oklch(0.5 0 0)`) in a template, a Stimulus controller or
  outside a token's declaration in a stylesheet. `success`, `info`, `warning` and `destructive` say what
  a message is about: a 10 % tint, a border and an icon in the token, the text in `text-foreground`
  (`FlashMessages`). A new meaning is a new token in `app.css`, light and dark, not a colour in a template.
- **Dark Mode**: every page works in both appearances, with the contrast of WCAG 2.1 AA in each (4.5:1
  for text, 3:1 for a control's outline and large text). A colour derived from a token
  (`oklch(from var(--primary) …)`, `color-mix(… var(--muted) …)`) and the CSS system colours
  (`Canvas`, `CanvasText`) follow the appearance and are allowed.
- **Layout**: the 8 px grid ("Spacing" below), 44 pt touch targets ("1. Mobile first"), the safe areas
  (`env(safe-area-inset-*)`) on a phone, and content aligned to the start.

### Navigation by device

- **iPhone** (under 768 px): the main sections in a tab bar at the bottom of the screen, within reach
  of the thumb, for every role, and never the sidebar with it. The app bar at the top stays pinned while
  the page scrolls.
- **iPad and Mac** (768 px and wider): the sidebar, beside the page, and no tab bar.
- A short form or a choice that belongs to the page (a set, a note, a filter) opens in a sheet
  (`Sheet`, `Drawer` on a phone), not on a page of its own; a long form keeps its page. A short form
  opened from a list and that comes back to it (a new user, an invitation) goes in a `<twig:FormSheet>`:
  from the bottom of a phone, from the side of a wider screen. It keeps an address of its own
  (`/admin/users/new`), which renders the list with the sheet open; closed, it leaves the list as it
  was, and it asks before losing something typed. The program and the exercise forms keep their page: the first leads on to the editor, the second
  is long.
- A focus page (a session being played) hides the bars and keeps one clear way out.

### How it is checked

| Rule | Where | When |
|---|---|---|
| semantic colours, type scale, system font in classes and stylesheets | `tests/Architecture/DesignTokensTest.php` | after Claude writes a template, a controller or a stylesheet (`.claude/hooks/design-tokens.sh`), at each commit that stages one (`.githooks/pre-commit`), in the CI |
| type scale at iOS's sizes, a dark value for each colour token, a large title on each signed-in page, `<twig:SectionTitle>` for each section's title, no outlined empty state | the same test | the same |
| the grouped background on every signed-in page, its header included | the CI's page walk, `tests/Browser/PagesTest.php` | in the CI, on every page, for every role |
| badges with a meaning, a chevron on the rows that open a page, the back link above the title, two corner radii | `tests/Architecture/PageStructureTest.php` | in the CI |
| 8 px grid | `tests/Architecture/SpacingScaleTest.php` | the same |
| system font, no text under 11 px nor off the type scale as rendered, no page wider than its window (1280, 768, 375 px), contrast in the light and the dark appearance (the dark pass checks something once `app.css` follows `prefers-color-scheme`) | the CI's page walk, `tests/Browser/PagesTest.php` | in the CI, on every page, for every role |
| 44 × 44 px targets, 16 px fields, no table scrolling sideways | the same, on the 375 px and 768 px touch walks | in the CI |
| navigation, sheets, hierarchy, what no code measures | `/ux-review` (its "Apple HIG" pass) | on each PR that changes the UI, once its CI is green, before the merge |

An exception to a test goes in the test itself (`EXCEPTIONS`), with its reason.

## 2. Page structure

- Signed-in pages extend `layout/app.html.twig`; pages reached without an account
  `layout/centered.html.twig`.
- `{% block title %}` and the page's title, `<twig:PageTitle>` (its `<h1>`: iOS's Large Title on a phone
  and a tablet, Title 1 from 1024 px), say the same thing; the header
  shows that title only once the `<h1>` has scrolled away (`page_title_controller.js`), like a large
  title collapsing into the navigation bar. A greeting is a subtitle under the `<h1>`, not the title.
- A page reached from another (a session's recap, a program, a form on a page of its own) leads back with
  `<twig:BackLink>`, always the first thing of the page, at its top left, above the title: an arrow and the
  destination's name (what it leads to do, when that page has the same title: "View the program", from its editor). A form keeps its Cancel button too. A close button (an X) only
  closes a dialog or a sheet. A focus page names its way out by what it does ("Pause").
- The page's primary action is a `<twig:Button>` with an icon at the top right of the header
  (`flex flex-wrap items-center justify-between gap-2`, so it wraps under the title on a phone); one
  primary action per page.
- Every signed-in page is on the grouped background (`--grouped`, light grey, set once by
  `layout/app.html.twig`, its pinned header and a session's pinned bar included), with or without data. Its content sits on white blocks
  (`bg-card`, `rounded-xl`) without an outline: a grouped list, a table, a form on a page of its own
  (`<twig:Card>`), a chart, an empty state. On the grey itself: titles, help, the filters and sort of a list, the tabs, the
  one-line day form of the program editor; a field is white wherever it is. The pages reached without
  an account stay on the plain background (`--background`).
- Settings, a menu of links and a read-only summary are grouped lists, as in iOS's Settings
  (the kit's `<twig:Item:Group>`, an `Item` per row and an `Item:Separator` between two): a title
  above the group, its explanation below (only when it says something the rows don't), rows of 44 px at least
  split by an inset separator. No card around a group. A list the user filters or sorts stays a table ("3. Lists").
- A section's title is `<twig:SectionTitle>` (an `<h2>`, small and grey, starting where the text of the
  block under it does), the one style on every page.
- From 768 px, a page starts at the left, beside the sidebar: lists and dashboards take the whole width, the
  others stop at `max-w-3xl` (768 px). Only a focus page (a session played, the check-in before it) is
  a centred `max-w-xl` column.
- Text is aligned to the start (left in French and English), at every width: a title, a paragraph,
  a list, a dialog, an empty state. Only a button's label is centred. A kit component that centres its
  text is fixed locally ("The UI kit (shadcn)"). A list keeps its bullets inside the text's margin.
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
- Table-like rows (list tables): `px-2 py-2` (16 px at both ends of the row, on the block's edge), one 15 px line, about 44 px high with a mouse,
  columns `gap-x-2`.
- An inner level is never more spaced than its container. The 44 px touch targets (Apple's 44 pt)
  go under `pointer-coarse:` only, and the page keeps a 16 px margin on a phone.

The grid is about the space between elements: gaps, and the margins that remain (a popover's offset,
a separator's). A padding is a control's inside (a button's or a badge's height and label room) and
is off the grid where it needs to be, as is a negative margin that cancels one.

This scale is the only one: Tailwind's (any number times 4 px) is removed from the theme in
`assets/styles/app.css`, which lists the steps that exist, under Tailwind's names (step n is n × 4 px):

- `--spacing-*`, the grid's steps, for everything: gaps, margins, paddings, sizes, positions;
- `--padding-*`, a control's inside off the grid (`px-2.5`); a negative margin takes these steps too
  (`-mx-1`), a positive one doesn't;
- `--size-*`, `--width-*`, `--min-width-*`, `--height-*`, `--min-height-*`, `--inset-*`…, the sizes and
  positions off the grid (`h-11`, `size-3.5`, `top-1.5`), each for its own utility.

A class without its step (`mt-3`, `gap-1.5`, `h-15`) generates nothing, and Tailwind doesn't say so. A
padding or a size that is really needed gets its step in the namespace of its utility, never in
`--spacing-*`, where gaps and margins would take it too. In an arbitrary value or a stylesheet, write
`var(--spacing-4)`, or the namespace that has the step (`var(--height-9)`): `--spacing(4)` no longer exists.

`tests/Architecture/SpacingScaleTest.php` fails on a class without its step, a step of `--spacing-*` off
the grid, a `space-*` class, an arbitrary spacing value or a `--spacing()` in any template, Stimulus
controller or PHP class, the kit's included, and on a margin or gap length off the grid in
`assets/styles/`. A kit update brings back the kit's 4 px steps and its `--spacing()`: the test lists
them, to move to the scale again.

### Corners

Two radii: `rounded-xl` (14 px) for a block on the page (a list, a card, an alert, an empty state), `rounded-lg`
(10 px) for a control and for a box inside a block (a coach's note, a video). A small control (the kit's `sm` and `xs` sizes: 8 px), a mark of 28 px or less (an exercise's
letter) and a part inside a control (a segment, a menu's entry) may be `rounded-md`, a dot or a bar `rounded-full`.

### Badges

A badge is for a status or a count, and its colour says what the status means, the same one on every page. Its label
always says it too. A status's variant comes from its enum (`badgeVariant()`).

| Variant | Meaning | Used for |
|---|---|---|
| `success` | in force, achieved | an active program or account, a published week, a completed session, a day done, a record |
| `info` | under way | a session in progress |
| `warning` | not done as planned | an exercise skipped, a session abandoned |
| `destructive` | blocked | a deactivated account |
| `outline` | not started yet | a draft program or week |
| `secondary` | put away, or a neutral note | an archived program, a corrected session |

The solid `default` is left to buttons. A role, a muscle or a library is no status: plain text.

### Appearance

- Light and dark follow the system's appearance (`prefers-color-scheme`, Apple HIG Dark Mode); no
  colour is written outside the theme's variables ("Foundations").
- Text keeps a 4.5:1 contrast and a control's outline 3:1 (a field's border, `--input`); a destructive
  confirmation is a solid red button (`AlertDialog:Action variant="destructive"`); the current page
  stands out in the sidebar (`bg-sidebar-primary`).

## 3. Lists

- Filters and sort as in `docs/live-components.md`; their state is in the URL, so back, reload and
  sharing a link keep it, and so does coming back from a form (save, delete or cancel).
- An empty list shows `<twig:Empty>` (a white block as high as its text, not stretched to the bottom of the page) with a bare grey icon (no tinted tile behind it) and a title, and tells **"nothing yet"** apart from
  **"nothing matches the filters"** (`ProgramList`, `AthleteList`). When the user can fix it, add the
  action (create the first one, clear the filters).
- Row actions sit in the last column, right-aligned, as icon buttons with an `aria-label`.
- A row that opens a page (`data-row-link`) ends with `<twig:RowChevron>`, after its actions, at every width; a row that
  opens nothing has none.
- A name typed by a user wraps (`wrap-anywhere whitespace-normal`) at every width: it never pushes the row's actions out of view.

### Charts

- Charts are drawn with Symfony UX Chart.js: a service builds the `Chart` in PHP
  (`App\Service\ProgressChartFactory`), the template shows it with `render_chart()`.
- Chart.js draws on a canvas, which ignores the stylesheets: a Stimulus controller gives it the colours of
  the design tokens and the system font, and again when the appearance changes
  (`progress_chart_controller.js`).
- Several measures on the same scale (the criteria of the check-ins, 1 to 5) are one small chart each, all with
  the whole scale, so that their curves compare (`AthleteWellness`).
- Two measures of different units or sizes are two plots on the same time axis (stacked axes), never two
  vertical axes over one plot. Bars start at zero; a line may start higher, its graduations say where.
- The values of the point under the finger, the mouse or the arrow keys show above the chart (its date,
  then each measure), on an element with `role="slider"`, never in a tooltip alone: a canvas says nothing to
  a screen reader. A table below gives the figures.

## 4. Forms

- Forms are Live Components: a field is validated as soon as it is left, the error under the field
  in the user's language (`form_errors` → `Field:Error`), the label turning red.
- The submit button is disabled while saving (`data-loading="action(save)|addAttribute(disabled)"`) so a double
  tap doesn't save twice, but not while a field is being validated: a click right after an edit would be
  lost (`docs/live-components.md`, "Forms"); an autosaved form shows its state (saving / saved at / not saved), like
  `ProgramExerciseForm`.
- Buttons: the primary submit first, then a `variant="outline"` Cancel link back to where the user
  came from. Their text says what happens ("Create", "Save", "Send the invitation"), not "OK".
- Every constraint on a typed field carries its own message, which says what to enter ("Donnez un nom
  au programme."), never Symfony's default ("Cette valeur ne doit pas être vide."):
  `tests/Architecture/ValidationMessageArchitectureTest.php` fails on a `NotBlank` or an `Email`
  without `message:`, on a form's `Range` (`src/Dto/`) without `notInRangeMessage:`, and on a `File` or an
  `Image` without `maxSizeMessage:` and `uploadIniSizeErrorMessage:` (PHP's own limit). The test
  doesn't require a message on a `Length`: Symfony's already gives the limit, and a field may still
  have its own (`user.password.too_short`).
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
- A page slow to answer (over 300 ms) shows a skeleton in place of the page left (`layout/_page_skeleton.html.twig`,
  `page_loading_controller.js`), never a progress bar; the login, invitation and forgotten password pages are dimmed. A page already
  seen shows its last copy at once instead, except the session screen (`turbo-cache-control: no-preview`), where a
  value typed on that copy would be lost.
- An error message says what went wrong and how to fix it, in the user's words: never an exception
  message, a code or "An error occurred".
- An action the server refuses on a page out of date (left open across a deployment, a record deleted
  meanwhile) or fails on opens one short dialog that offers to reload the page
  (`layout/_live_error.html.twig`), never the error page over the page.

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
- An icon-only button has an `aria-label`, which `<twig:Button>` also shows as its tooltip (`title`) on its icon
  sizes; a decorative icon `aria-hidden`.
- Everything works with the keyboard: Tab order follows the page, focus is visible (the kit's
  `focus-visible` ring; a list row opened by its name's link, `data-row-link`, is ringed whole),
  Escape closes a dialog or a sheet, Enter submits a form. The first Tab stop of a signed-in page is
  "Aller au contenu", past the sidebar.
- A Live action that removes the button pressed renders `data-focus-after-render` on what takes the focus
  (`focus_after_render_controller.js`): never a text field, which would bring up a phone's keyboard.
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
  athlete, and the athlete page's Back link drops the athlete search.
- The breadcrumb has a single level, even on detail and creation pages.
- No marker for required fields.
- The drag handle in `ProgramDayExercises` has a `title` but no `aria-label`.

## The UI kit (shadcn)

Read this section before adding, refreshing or changing a kit component (`templates/components/`), or its
Stimulus controller.

### Components and their local fixes

- UI = Symfony UX Toolkit **shadcn** kit: anonymous Twig components in `templates/components/`
  (`<twig:Button>`), Stimulus controllers in `assets/controllers/`. Use these before writing custom UI.
- Add/refresh a component: `bin/console ux:install <name> --kit=shadcn --no-interaction`,
  then run the dependency commands it prints. Kit docs: `vendor/symfony/ux-toolkit/kits/shadcn/`.
- Kit files carry local fixes; re-apply them after a `ux:install` overwrites them:
  `alert_dialog_controller.js` and `dialog_controller.js` `disconnect()` return early without a
  `dialog` target (Turbo or a Live re-render removes the dialog first).
  `Avatar/Fallback.html.twig` writes the initials in `text-foreground` (the kit's `text-muted-foreground`
  on `bg-muted` is under the 4.5:1 contrast of WCAG AA).
  Touch targets of 44 px ("1. Mobile first"): `pointer-coarse:h-11` / `pointer-coarse:size-11` on
  each size of `Button` (`pointer-coarse:min-w-11` too on its text sizes) and of `InputGroup/Button`,
  on `Input`, `NativeSelect` (also `text-base md:text-sm`), `Sidebar/Trigger`, `Sidebar/MenuButton`,
  `Sidebar/MenuSubButton`; `pointer-coarse:…h-12` on `InputGroup` (its 44 px buttons inside a border),
  except around a textarea or a block addon; `Tabs/List` grows with its triggers
  (`pointer-coarse:…h-auto`); `pointer-coarse:min-h-11` on `Tabs/Trigger`, on the items of
  `DropdownMenu` (`Item`, `CheckboxItem`, `RadioItem`, `SubTrigger`) and on `Combobox/Item`.
  `Sidebar/Rail` (the 16 px strip along the sidebar's edge) is hidden on a touch screen
  (`pointer-coarse:hidden!`): `Sidebar/Trigger`, in the page header, does the same at 44 px.
  `DropdownMenu/Content` and `DropdownMenu/SubContent` are `fixed` as popovers (`[&[popover]]:fixed`, the
  kit's `absolute`): their position fallbacks then measure the screen, not the page, so a menu opened low
  on a phone flips above its trigger instead of opening below the screen.
  `Checkbox` dims once, as a whole, when disabled (`has-disabled:opacity-50`; the kit dims the box, the field
  and the mark, which hides the tick of a locked box).
  `Button` and `InputGroup/Button` show their `aria-label` as a `title` on their icon sizes ("8. Accessibility"), `Sidebar/Trigger` its `label`;
  `Calendar`'s days, which show their number, have none (its controller rewrites their `aria-label` only).
  `Combobox/Input` takes a `triggerLabel` prop (the kit hardcodes "Toggle the list").
  Contrast (Apple HIG): `Button` has a `destructive-solid` variant, which `AlertDialog/Action` uses for
  `variant="destructive"` (a solid red confirm button; the kit's tinted one is about 3.7:1);
  `Sidebar/MenuSubButton` marks the current page with `bg-sidebar-primary` and `font-medium` (the
  kit's `bg-sidebar-accent` hardly shows).
  `Sidebar` takes a `mobileSheet` prop (true in the kit): `AppSidebar` passes false, since the tab bar is
  the navigation under 768 px. Escape closes one layer at a time: `Dialog/Content`, `Sheet/Content` and `Drawer/Content`
  call `dialog#closeOnEscape` (added to `dialog_controller.js`), which leaves an Escape that a menu,
  select or combobox inside already handled (`preventDefault()`), where the kit's
  `dialog#close:prevent` closed the dialog with it. `dialog_controller.js` dispatches a cancelable
  `dialog:before-close`, with which `form_sheet_controller.js` asks before losing something typed.
  `Sheet` has a `form` side (`FormSheet`): the bottom of a phone, the right of a wider screen.
  `Badge` has the `success`, `info` and `warning` variants ("Badges"). Two corner radii: `Alert` is
  `rounded-xl` (the kit's `rounded-lg`), `Sidebar/MenuButton` `rounded-lg` (the kit's `rounded-md`).
  Type scale and colours ("Foundations"): size `sm` of `Button`, `Toggle` and
  `ToggleGroup/Item` in `text-sm`, `Calendar`'s week numbers in `text-xs` (the kit's `text-[0.8rem]`);
  `Sonner`'s controller colours its toasts with the `success`, `info`, `warning` and `destructive` tokens.
  `Item:Group` is a grouped list ("2. Page structure"): one `bg-card` rounded block, without the kit's
  gap, whose `role="list"` can be replaced (`role="group"` around form fields); an `Item` in it is a row
  of 44 px at least without a border, its focus ring inside, at full strength (`in-data-[slot=item-group]:…`);
  `Table` is a white block too (`bg-card`, `rounded-xl`), its rows' first and last cells 16 px from its edge; `Card` has no
  ring inside `Sidebar/Inset`; `Empty` is a `bg-card` block that doesn't grow (the kit's `flex-1`)
  nor has a dashed outline, and `Empty/Media`'s icon has no tinted tile (the kit's `border-dashed`, `bg-muted`);
  an `<h1>` in `Empty/Title` (a message page) has the size of a card's title. `Input`,
  `InputGroup`, `NativeSelect`, `Select/Trigger` and `Textarea` are in `bg-card` (the kit's `bg-transparent`), white on the grey page.
  `Item/Separator` starts at the text and has no margin above or below; `Item/Content` has `min-w-0`. An `Item`
  link shows when it is pressed (`[a]:active:bg-muted`), hovered at half that tint.
  `Sidebar/Inset` is a `<div>`: `layout/app.html.twig` holds the page's one `<main>`.
  No centred text but a button's label ("2. Page structure"): `AlertDialog/Header`,
  `Drawer/Header`, `Empty`, `Empty/Header`, `Empty/Content`, `Combobox/Empty` and `Command/Empty` align their content to the start at
  every width (the kit centres them); the items of `DropdownMenu`, `ContextMenu` and `Menubar` carry
  `text-start`, since a `<button>` centres a label that wraps, without the kit's `text-balance`, which breaks start-aligned
  lines early.
  The 8 px grid ("Spacing"): every kit gap and positive margin off the grid moves
  to the nearest multiple of 8 px (`gap-0.5` to `gap-0`; `gap-1`, `gap-1.5` and `gap-2.5` to `gap-2`; `gap-3` and `gap-5` to
  `gap-4`), `Form` and `Sonner/Toast` use a flex `gap` instead of `space-y-*`, `Tabs/List`,
  `Menubar` and `LocaleSwitcher` take `p-1` instead of `p-[3px]`, `InputGroup/Addon` `-ms-1`/`-ms-0.5`
  instead of rem values, and a small `Card` spaces at `var(--spacing-2)`. `Sonner`'s controller builds its toasts the same
  way. `DropdownMenu/SubContent` takes `mx-2` (8 px from its menu on either side, when it
  flips), and `Sonner`'s controller centres the toast icon on the title's line with an `h-5` box. The kit's `--spacing(n)` is written `var(--spacing-n)`, or with its utility's own step off the grid (`var(--size-7)` in `Calendar`, `var(--height-9)` in `Combobox/List`): Tailwind's scale is removed, so a kit class off our steps generates nothing. `SpacingScaleTest` lists what a `ux:install` brings back.
  `Slider` can be used with a finger: 44 px high with a 24 px thumb under `pointer-coarse:`, pressed on its
  whole height (the kit listens to its 4 px track only), and it lets the page scroll (`touch-pan-y`, the kit's
  `touch-none`): its value then waits for a tap or a sideways move. Its track is in `bg-input`, a control's 3:1
  contrast (the kit's `bg-muted` hardly shows on a card). It always has a value: a form that needs
  "not set" gives it a first position of its own (`WellnessRatingType`, `rating_controller.js`).
- Inside nested `<twig:...>` content blocks, `this` is the inner component and `loop` is out of
  scope: read them into a variable before the component tag.
- Pass translated `label` props to kit components whose defaults are English.

### UX agent skills

Symfony UX agent skills (live-component, twig-component, stimulus, turbo, ux-icons) live in
`.claude/skills/`, copied from `smnandre/symfony-ux-skills` (MIT). They target UX 2.x: when they
disagree with the installed UX 3 code, `vendor/symfony/ux-*/` wins (e.g. `submitForm()` throws a
422 on an invalid form, it does not return). Local fix: their `data-loading="attr(disabled)"` was
replaced by `addAttribute(disabled)`, the only form `live_controller` accepts (an unknown action
stops the whole controller, which PHPUnit cannot see: check Live Components in a real browser).
