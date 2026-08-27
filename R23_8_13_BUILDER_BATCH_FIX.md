# R23.8.13 — Builder batch lifecycle fix

- Weekly Builder no longer seeds an implicit Monday interval.
- The eligible current user is preselected as trainer even for coordinators; the trainer control remains editable.
- After a successful AJAX batch creation the idempotency request token is rotated. This fixes subsequent creates replaying the first batch.
- Successfully created visual rules are cleared and reloaded as existing availability, so the next batch starts cleanly.
- The Defences operational page now exposes a permission-gated “Create schedule” shortcut to Builder.

## Hotfix.2 — settings and grading integrity

- Lab Defence editing disables hidden legacy participant slot-limit fields so their client rules cannot block Save.
- One logical group grade submitted from the defence console is propagated atomically to every physical appointment row and Gradebook user.
- Group integrity now also validates `labvariantid` across physical rows.
- Due-date activation uses explicit null-coalescing precedence and checks jQuery error count correctly.
- Group-mode JavaScript now emits `change` rather than synthetic clicks and removes no-op descendant loops.
- Package version/savepoint: `2026082404`.
