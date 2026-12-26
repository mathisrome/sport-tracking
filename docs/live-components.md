# Live Components

Read this before building or changing a form or a list. The kit components they are made of, and their
local fixes, are in `docs/DESIGN.md`, "The UI kit (shadcn)".

## Forms

Forms that create or edit data are Live Components (`ComponentWithFormTrait`, a `save`
`#[LiveAction]`, e.g. `ExerciseForm`, `ProfileForm`) so fields validate as they change; the page's
controller only renders the component. The action stores through a service (`ExerciseLibrary::save()`),
never the EntityManager (`tests/Architecture/ArchitectureRules.php`). Exceptions stay classic forms/links: one-button actions
(delete, logout), the login form, and the forms of the pages reached without an account
(sign-up from an invitation, forgotten password), as a Live Component requires a role.

- A button is disabled during its own actions only: `data-loading="action(save)|addAttribute(disabled)"`
  (one `action()` per action of its component that must not overlap). Without an action, the request sent when
  a field is left, by the very press on the button, disables it before the click is over: nothing is
  saved, without a word (`LiveLoadingTest`). A click made during another request waits for it, and a
  second one on the same button is dropped meanwhile (`single_action_controller.js`, on `<body>`); a
  button whose every click counts ("Move down") has no `data-loading`. On a submit
  button, `submit_press_controller.js` (on `<body>`) also keeps the focus in the field until the click, so
  that no re-render moves the button under the pointer (`tests/Browser/SaveAfterEditTest.php`).
- File inputs are sent with the action only: `data-live-action-param="files|save"`, then read them
  from `$request->files` in the action. The form theme renders them with `<twig:FileInput>` (local, not
  the kit's): a button, then the chosen file's name and a button to give it up; its text is the view's `button_label`, set in the
  form type's `finishView()` (`ProfileType`). `file_input_controller.js` keeps the file, which
  `live_controller` empties after a save, and adds it to the next ones: a refused save doesn't lose it,
  unless the file itself is refused (`tests/Browser/FileInputTest.php`). With the
  view's `max_size` (bytes) and `max_size_message` (a `validators` key, the constraint's own), a bigger
  file is refused in the browser, and the form isn't sent until it is given up or replaced: over PHP's `post_max_size` (8 MB), the server only
  sees an empty request and answers a raw error page.
- `PasswordType` fields need `'always_empty' => false`: the trait re-reads its values from the view
  on each re-render, so a typed password is otherwise lost before "Save".

## Lists

Lists (tables) are Live Components too (`ExerciseList`, `UserList`, `ProgramList`, `AthleteList`):

- Filters are `#[LiveProp(writable: true, url: true)]` props bound by a
  `<form method="get" data-model="debounce(300)|*">` whose fields have a `name` (a kit component such
  as `<twig:Input>` reads `data-model` as a parent→child binding and rejects modifiers).
- The order is a `sort` column enum (implementing `App\Enum\SortColumn`) + `SortDirection`,
  `url: true`, changed by a `sort` `#[LiveAction]` that `<twig:SortableHead>` calls.
- The page's controller renders only the component, which builds the filter DTO and checks access
  itself.
- A form or an action opened from the list comes back to it as the user left it
  (`docs/DESIGN.md`, §3): the filter DTO's `toQuery()` (the list's `getListQuery()`) goes in the
  query of the row links and actions; the target route reads it back with
  `#[ValueResolver(ListQueryValueResolver::class)]` into the same DTO (a value typed by hand that the
  DTO can't take is dropped, not a 404, unlike `#[MapQueryString]`) and redirects to
  `app_*_index` with `toQuery()` again; a form component keeps it in a non-writable `listQuery`
  LiveProp for its save and its Cancel link. Never a `Referer` or a URL taken from the request. A link
  or a form of the page outside the component ("New", the pending invitations) takes it from the
  list's `data-list-query` with `list_query_controller.js` (`ConfirmDialog`'s `carryListQuery`).

## Access

Live Components are served by `/_components`, not by the page's controller: re-check access in the
component (`#[IsGranted]` on the class, voters in each `#[LiveAction]`).

## Errors

Live Component props are signed: a page rendered before a deployment that changes the signature (an
upgrade of `symfony/ux-live-component`) gets a 400 on its next action. For any
error response, `assets/live_error.js` opens the dialog of `layout/_live_error.html.twig` (reload the page)
instead of Live's frame holding the whole error page; in dev, the exception is in the web debug toolbar's
request list and in `var/log/dev.log`. A 422 of `submitForm()` isn't one: the component re-renders.

A request that finds no network never ends for Live, without an error: `assets/live_network.js` tells the page
(`live:lost`), and a session being played goes on with its copy (`offline_session_controller.js`,
`workout_session/offline.html.twig`). That page shows the same set rows (`SetLogForm`, its `offline` prop) without
Live: a field added to `SetLogType` works there too once its error messages are in the row, and its rules in
`errors()` of `offline_player_controller.js` when HTML can't express them (a drop, the time).

## Testing Live Components

- `InteractsWithLiveComponents::createLiveComponent(..., $this->client)`, then
  `$this->client->catchExceptions(true)` so 422/403 render instead of throwing. Redirects stay 303.
- `TestLiveComponent::submitForm()` sends `validatedFields` where the server ignores it: to test
  per-field validation, pass it in the values
  (`['exercise' => [...], 'validatedFields' => ['exercise.nameEn']]`).
- A Live Component the user may not access: assert `->response()` then 403; `submitForm()` throws
  "has redirected" instead.
- PHPUnit does not run Stimulus: an invalid `data-action`/`data-loading` silently stops the whole
  controller. Check every changed Live Component in a real browser (`bin/browser`, docs/dev-environment.md, "By hand").
