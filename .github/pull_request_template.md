Closes #

## In short

<!-- Two or three sentences in everyday words, understandable without having followed the work: what
changes for the user (coach, athlete, admin) or for the team, and why. No file, class or command
name here. -->

## What and why

<!-- The detail, in full sentences: each change first says what it does, then where (the code as
support). The diff says how. -->

## Testing

<!-- Proof, not "tested": the commands run with their result, the tests added. The screenshots of
each changed page or Live Component go in a comment (`follow-pr` skill, "Screenshots"). See "Before
saying it's done" in CLAUDE.md. -->

| Acceptance criterion of the issue | Test that exercises it |
|---|---|
| <!-- "Given..., when..., then...", one per row; without an issue, remove this table --> | <!-- `tests/...Test.php::testName` --> |

- [ ] Every finding of the CI's code and security reviews fixed, or answered on its thread
- [ ] Once the CI is green: `/ux-review` run (375 px, tablet and desktop, FR and EN), report published
  as a comment (`<!-- local-review:ux -->`), or no UI file nor shared class changed
- [ ] Screenshots of each changed page posted as a comment, or no page changed

## Data model

<!-- If the pull request changes src/Entity/ or migrations/: a ```mermaid erDiagram block limited to
the touched entities, with their added or changed fields and their relations with their cardinality
(the "Entity diagram" job checks it), then one sentence on what changes. Example:

```mermaid
erDiagram
    ProgramWeek ||--o{ ProgramDay : contains
    ProgramDay {
        string notes "added, optional"
    }
```

Otherwise, remove this section. -->

## Risk

<!-- Low / medium / sensitive, following the "Risk grid" of REVIEW.md. Sensitive: touches a path of
.github/sensitive-paths.txt (access, invitations, uploads, roles, personal data, CI, agent
settings, production), or a path of .github/watched-paths.txt (entities, migrations, configuration,
dependencies, check tools...) in a way that loses or loosens something: say what could go wrong and
how it was checked. Claude's review in the CI also sets a `risk:*` label: if they differ, say why. -->

## How to revert

<!-- Usually "revert the pull request (`git revert` of its commit on main)". Say what else it takes: a
migration to roll back (`doctrine:migrations:migrate prev`), data written in the meantime, a mail
already sent, an uploaded avatar. -->
