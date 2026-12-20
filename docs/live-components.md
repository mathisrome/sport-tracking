# Live Components and the UI kit

Read this before building or changing a form, a list, or a kit component.

## UI kit (shadcn)

- UI = Symfony UX Toolkit **shadcn** kit: anonymous Twig components in `templates/components/`
  (`<twig:Button>`), Stimulus controllers in `assets/controllers/`. Use these before writing custom UI.
- Add/refresh a component: `bin/console ux:install <name> --kit=shadcn --no-interaction`,
  then run the dependency commands it prints. Kit docs: `vendor/symfony/ux-toolkit/kits/shadcn/`.
- Kit files carry local fixes; re-apply them after a `ux:install` overwrites them:
  `alert_dialog_controller.js` and `dialog_controller.js` `disconnect()` return early without a
  `dialog` target (Turbo or a Live re-render removes the dialog first).
  `Avatar/Fallback.html.twig` writes the initials in `text-foreground` (the kit's `text-muted-foreground`
  on `bg-muted` is under the 4.5:1 contrast of WCAG AA).
- Inside nested `<twig:...>` content blocks, `this` is the inner component and `loop` is out of
  scope: read them into a variable before the component tag.
- Pass translated `label` props to kit components whose defaults are English.

## UX agent skills

Symfony UX agent skills (live-component, twig-component, stimulus, turbo, ux-icons, ux-map) live in
`.claude/skills/`, copied from `smnandre/symfony-ux-skills` (MIT). They target UX 2.x: when they
disagree with the installed UX 3 code, `vendor/symfony/ux-*/` wins (e.g. `submitForm()` throws a
422 on an invalid form, it does not return). Local fix: their `data-loading="attr(disabled)"` was
replaced by `addAttribute(disabled)`, the only form `live_controller` accepts (an unknown action
stops the whole controller, which PHPUnit cannot see: check Live Components in a real browser).

## Forms

Forms that create or edit data are Live Components (`ComponentWithFormTrait`, a `save`
`#[LiveAction]`, e.g. `ExerciseForm`, `ProfileForm`) so fields validate as they change; the page's
controller only renders the component. The action stores through a service (`ExerciseLibrary::save()`),
never the EntityManager (`tests/Architecture/ArchitectureRules.php`). Exceptions stay classic forms/links: one-button actions
(delete, logout) and the login form.

- File inputs are sent with the action only: `data-live-action-param="files|save"`, then read them
  from `$request->files` in the action.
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

## Access

Live Components are served by `/_components`, not by the page's controller: re-check access in the
component (`#[IsGranted]` on the class, voters in each `#[LiveAction]`).

## Testing Live Components

- `InteractsWithLiveComponents::createLiveComponent(..., $this->client)`, then
  `$this->client->catchExceptions(true)` so 422/403 render instead of throwing. Redirects stay 303.
- `TestLiveComponent::submitForm()` sends `validatedFields` where the server ignores it: to test
  per-field validation, pass it in the values
  (`['exercise' => [...], 'validatedFields' => ['exercise.nameEn']]`).
- A Live Component the user may not access: assert `->response()` then 403; `submitForm()` throws
  "has redirected" instead.
- PHPUnit does not run Stimulus: an invalid `data-action`/`data-loading` silently stops the whole
  controller. Check every changed Live Component in a real browser (headless Playwright).
