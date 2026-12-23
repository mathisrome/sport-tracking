# The UI kit (shadcn)

Read this before adding, refreshing or changing a kit component (`templates/components/`), or its
Stimulus controller.

## Components and their local fixes

- UI = Symfony UX Toolkit **shadcn** kit: anonymous Twig components in `templates/components/`
  (`<twig:Button>`), Stimulus controllers in `assets/controllers/`. Use these before writing custom UI.
- Add/refresh a component: `bin/console ux:install <name> --kit=shadcn --no-interaction`,
  then run the dependency commands it prints. Kit docs: `vendor/symfony/ux-toolkit/kits/shadcn/`.
- Kit files carry local fixes; re-apply them after a `ux:install` overwrites them:
  `alert_dialog_controller.js` and `dialog_controller.js` `disconnect()` return early without a
  `dialog` target (Turbo or a Live re-render removes the dialog first).
  `Avatar/Fallback.html.twig` writes the initials in `text-foreground` (the kit's `text-muted-foreground`
  on `bg-muted` is under the 4.5:1 contrast of WCAG AA).
  Touch targets of 44 px (`docs/ux-guidelines.md`): `pointer-coarse:h-11` / `pointer-coarse:size-11` on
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
  `Badge` has the `success`, `info` and `warning` variants (`docs/ux-guidelines.md`, "Badges"). Two corner radii: `Alert` is
  `rounded-xl` (the kit's `rounded-lg`), `Sidebar/MenuButton` `rounded-lg` (the kit's `rounded-md`).
  Type scale and colours (`docs/ux-guidelines.md`, "Foundations"): size `sm` of `Button`, `Toggle` and
  `ToggleGroup/Item` in `text-sm`, `Calendar`'s week numbers in `text-xs` (the kit's `text-[0.8rem]`);
  `Sonner`'s controller colours its toasts with the `success`, `info`, `warning` and `destructive` tokens.
  `Item:Group` is a grouped list (`docs/ux-guidelines.md`): one `bg-card` rounded block, without the kit's
  gap, whose `role="list"` can be replaced (`role="group"` around form fields); an `Item` in it is a row
  of 44 px at least without a border, its focus ring inside, at full strength (`in-data-[slot=item-group]:…`);
  `Table` is a white block too (`bg-card`, `rounded-xl`), its rows' first and last cells 16 px from its edge; `Card` has no
  ring inside `Sidebar/Inset`; `Empty` is a `bg-card` block that doesn't grow (the kit's `flex-1`). `Input`,
  `InputGroup`, `NativeSelect`, `Select/Trigger` and `Textarea` are in `bg-card` (the kit's `bg-transparent`), white on the grey page.
  `Item/Separator` starts at the text and has no margin above or below; `Item/Content` has `min-w-0`. An `Item`
  link shows when it is pressed (`[a]:active:bg-muted`), hovered at half that tint.
  `Sidebar/Inset` is a `<div>`: `layout/app.html.twig` holds the page's one `<main>`.
  No centred text but a button's label (`docs/ux-guidelines.md`): `AlertDialog/Header`,
  `Drawer/Header`, `Empty`, `Empty/Header`, `Empty/Content`, `Combobox/Empty` and `Command/Empty` align their content to the start at
  every width (the kit centres them); the items of `DropdownMenu`, `ContextMenu` and `Menubar` carry
  `text-start`, since a `<button>` centres a label that wraps, without the kit's `text-balance`, which breaks start-aligned
  lines early.
  The 8 px grid (`docs/ux-guidelines.md`, "Spacing"): every kit gap and positive margin off the grid moves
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

## UX agent skills

Symfony UX agent skills (live-component, twig-component, stimulus, turbo, ux-icons) live in
`.claude/skills/`, copied from `smnandre/symfony-ux-skills` (MIT). They target UX 2.x: when they
disagree with the installed UX 3 code, `vendor/symfony/ux-*/` wins (e.g. `submitForm()` throws a
422 on an invalid form, it does not return). Local fix: their `data-loading="attr(disabled)"` was
replaced by `addAttribute(disabled)`, the only form `live_controller` accepts (an unknown action
stops the whole controller, which PHPUnit cannot see: check Live Components in a real browser).
