---
paths:
  - "templates/**/*.twig"
  - "assets/**/*.{js,css}"
  - "src/Twig/**/*.php"
  - "src/Form/**/*.php"
  - "tests/Twig/Components/**/*.php"
---

# Front-end

Read first, for what you change:

- a page or anything a user sees: `docs/DESIGN.md`;
- a form, a list or a Live Component, and its tests: `docs/live-components.md`;
- a kit component (its template in `templates/components/`, its Stimulus controller), or `ux:install`:
  `docs/DESIGN.md`, "The UI kit (shadcn)", whose local fixes must survive.

Always:

- Twig only renders, never logic: data, filtering, `is_granted` checks and derived state live in PHP
  (a service exposed by an `#[AsTwigComponent]` class or the controller), e.g.
  `App\Service\SidebarProvider` → `AppSidebar`.
- UI from the shadcn kit (`templates/components/`, `<twig:Button>`) before custom UI.
- Inside nested `<twig:...>` content blocks, `this` is the inner component and `loop` is out of
  scope: read them into a variable before the component tag.
- The Symfony UX skills in `.claude/skills/` are generic upstream copies: where their examples
  persist through the EntityManager or leave out `#[IsGranted]`, `CLAUDE.md`'s conventions win.
- A button is disabled during its own actions only: `data-loading="action(save)|addAttribute(disabled)"`,
  never `addAttribute(disabled)` without an action.
- Icons are Lucide (`symfony/ux-icons`), locked in `assets/icons/` with `ux:icons:lock`.
