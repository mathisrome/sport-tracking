Closes #

## What and why

<!-- What changes for the user, and why. The diff says how. -->

## Testing

<!-- Proof, not "tested": the commands run with their result, the tests added, a screenshot of each
changed page or Live Component. See "Before saying it's done" in CLAUDE.md. -->

- [ ] `/code-review` and `/security-review` run, every finding fixed or answered
- [ ] `/ux-review` run (375 px and desktop, FR and EN), screenshots above, or its "No UI change"

## Risk

<!-- Low / medium / sensitive. Sensitive = touches a path listed in REVIEW.md (security, entities and
migrations, invitations, uploads, users and roles, CI, Docker): say what could go wrong and how it was
checked. Claude's review in the CI also sets a `risk:*` label: if they differ, say why. -->

## How to revert

<!-- Usually "revert the squash commit". Say what else it takes: a migration to roll back
(`doctrine:migrations:migrate prev`), data written in the meantime, a mail already sent. -->
