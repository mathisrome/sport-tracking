# Architecture tests

The rules of `CLAUDE.md`, `.claude/rules/` and `docs/` that code can check, in `tests/Architecture/`.
A new check is added to this list.

- `ArchitectureRules.php` (phpat, run by PHPStan): controllers extend `AbstractController`, nothing
  outside `Service/`, `Repository/` and `DataFixtures/` touches the EntityManager,
  `Controller/Admin/` controllers carry `#[IsGranted]`, repositories and
  voters extend their base class, value objects are readonly, entities don't depend on the layers
  above them.
- `AccessControlArchitectureTest.php` (PHPUnit): `ROLE_ADMIN` on every `/admin` route, every route
  declares its methods (login and logout excepted) and a POST route is POST-only with `#[IsCsrfTokenValid]`, `#[IsGranted]` on
  every Live Component, `src/` organised by type.
- `SpacingScaleTest.php` (PHPUnit): Tailwind's spacing scale stays removed, every spacing or size class
  (templates, the kit's included, Stimulus controllers, PHP) has its step in `assets/styles/app.css`,
  gaps and margins stay on the 8 px grid of `docs/DESIGN.md`, no `space-*`, no arbitrary spacing
  value, no `--spacing()`.
- `DesignTokensTest.php` (PHPUnit): the same files keep to the design tokens of Apple's HIG in
  `docs/DESIGN.md`: semantic colour tokens only (no palette colour, no colour literal outside
  a token), the type scale, the system font. `<twig:Empty>` keeps its plain block and bare icon (not the
  kit's dashed outline nor its icon tile). A Claude hook and the pre-commit hook run it with
  `SpacingScaleTest` as soon as a template, a controller or a stylesheet changes.
- `PageStructureTest.php` (PHPUnit): on the app's templates, a page's way back is a `<twig:BackLink>` above
  its title, a row that opens a page ends with a `<twig:RowChevron>`, a badge has a variant with a meaning,
  two corner radii (`docs/DESIGN.md`), and non-breaking spaces inside the French quotes of the translations.
- `LiveLoadingTest.php` (PHPUnit): `data-loading` disables a button during named actions only, never
  during any request (`docs/live-components.md`, "Forms").
- `UiTextArchitectureTest.php` (PHPUnit): no middle dot or decorative symbol in the text of the
  templates and the translations (`.claude/rules/writing-fr.md`).
- `ValidationMessageArchitectureTest.php` (PHPUnit): a constraint on a typed field carries its own
  message (`docs/DESIGN.md`, "Forms").
- `SymfonyVersionTest.php` (PHPUnit): every Symfony component stays on the minor of
  `extra.symfony.require`, the indirect ones held by a line in `conflict` (`composer.json`), since
  Dependabot runs Composer without Flex.

An exception is declared in the test, with its reason.
