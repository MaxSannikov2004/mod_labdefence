# Lab Defence R23.9 final

Standalone-cleanup final for build `2026082702`.

## Completed cleanup

- Lab Defence is permanently standalone; the legacy Organizer mode switch and mode-only branches are removed from runtime paths.
- Waiting queues are removed from runtime, UI actions, events, planner/schedule queries, privacy handling, tests and the fresh-install schema.
- `labdefence_slot_queues` is dropped by the `2026082702` upgrade step.
- Legacy Organizer-only fields `queue`, `userslotsmin`, `userslotsmax`, `gradeaggregationmethod`, `labdefencemode` and `labdefencemaxactive` are dropped by the same final upgrade step and are absent from `install.xml`.
- New backups no longer contain queue or legacy mode/quota data. Restore still accepts historical queue XML and deliberately discards it, so old backups do not recreate removed state.
- Obsolete outbound-notification storage remains removed. User-facing strings no longer claim that e-mail or Moodle notifications are sent.
- Queue/mode PHPUnit fixtures and events have been removed; R23 CLI diagnostics now understand the final schema.
- Duplicate language entries and queue/legacy strings were removed. Confirmed dead CSS islands from the retired guided/queue UI were removed.

## Upgrade notes

The historical upgrade steps are intentionally retained. Sites upgrading from older versions must be able to traverse those savepoints before the final `2026082702` migration removes compatibility schema. Do not remove the older queue/legacy references from `db/upgrade.php` merely because they no longer exist in the final runtime model.

Restore compatibility follows the same rule: `restore_labdefence_stepslib.php` keeps a no-op parser for historical `<queue>` elements but never inserts them into a database table.

## Validation scope

The release package is checked with filesystem-level PHP syntax validation, JavaScript syntax validation, XML/schema consistency checks, CSS parsing, language duplicate checks, stale-reference scans and the R23 source-integrity manifest. A real Moodle staging installation is still required for full PHPUnit/Behat, database-engine and browser-level acceptance on the target Moodle version.
