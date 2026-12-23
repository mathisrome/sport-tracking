---
paths:
  - "tests/**/*.php"
---

# Tests

- Functional tests extend `WebTestCase`, service tests `KernelTestCase`.
- The test DB is shared and never purged: a test asserting a list's exact rows only reads its own data
  (delete its `%@<class>.test` accounts in `setUp()`, filter on that domain).
- Test requests default to `Accept-Language: en`: tests asserting French text use
  `App\Tests\Support\CreatesFrenchClient`. `loginUser()` skips `LoginSuccessEvent`: test the profile
  language through the real login form.
- Live Component tests: `docs/live-components.md`, "Testing Live Components".
- A check added to `tests/Architecture/` is added to `docs/architecture-tests.md` too.
