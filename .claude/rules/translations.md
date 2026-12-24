---
paths:
  - "translations/**"
  - "templates/**/*.twig"
  - "src/EventListener/LocaleListener.php"
  - "src/Entity/User.php"
  - "src/Enum/Locale.php"
  - "src/Service/ProfileEditor.php"
  - "src/Service/CoachingInvitations.php"
---

# Translations and locale

- Every key is in both `translations/messages.fr.yaml` and `translations/messages.en.yaml`; the French
  follows `.claude/rules/writing-fr.md`.
- Numbers/dates: `format_number` / `format_date`.
- Locale is sticky in the session (`App\EventListener\LocaleListener`): login-page choice, overwritten
  at login by `User::$locale`, else `Accept-Language`, then `fr`. Anything that changes
  `User::$locale` must also write the session key. Supported locales: `App\Enum\Locale`.
