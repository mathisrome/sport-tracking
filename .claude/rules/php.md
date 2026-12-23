---
paths:
  - "src/**/*.php"
---

# PHP

The conventions of `CLAUDE.md` come first; these complete them.

- Bind request data with `#[MapRequestPayload]` / `#[MapQueryString]`, never `json_decode()`; a list's
  filters read back from the URL go through `#[ValueResolver(ListQueryValueResolver::class)]`, which
  drops a value typed by hand instead of a 404.
- Constructor property promotion; `readonly` for DTOs and value objects.
- Name an injected repository after its class (`ExerciseRepository $exerciseRepository`), never
  `$exercises`/`$links`.
- Mutual exclusion with `symfony/lock` (`LockFactory`), never a hand-built flag or lock file.
- `UserChecker` runs at login only (an open session is closed by `User::isEqualTo()`, which must keep
  Symfony's default password / roles / identifier checks); only a
  `CustomUserMessageAccountStatusException` reaches the login page.
- `User::$roles` is a JSON column that DQL can't search: filter roles in PHP.
