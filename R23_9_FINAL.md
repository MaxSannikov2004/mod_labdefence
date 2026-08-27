# Lab Defence R23.9.1 final

Standalone-cleanup and UI/load-test final for build `2026082703`.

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


## R23.9.1 UI and pre-pilot load gate

- Existing Builder availability is now merged into readable contiguous trainer ranges instead of rendering dense 15-minute grey stacks.
- Existing ranges are interactive: hover exposes a complete native tooltip and click opens an accessible detail popover with trainers, covered dates, slot count and location.
- Draft availability is marked before Preview when it overlaps existing slots for the selected trainer(s). The Builder also shows privacy-safe Moodle-calendar busy windows for selected trainers; event titles are never exposed. The server-side Preview remains authoritative for exact duplicates and conflicts.
- “Day × trainers” is renamed to “Trainer schedule” / “Расписание преподавателей”. It retains the dense one-day lane table but adds a seven-day strip, week switching, per-day slot counts and a native date picker.
- Laboratory work and meeting-place administration use the same compact Lab Defence page header, cards, actions, icons and primary button colour. Duplicate explanatory headings/help were removed.
- `tests/load/k6_labdefence.js` adds a read-only authenticated HTTP concurrency test for QA fixtures created by `cli/r23_scenario.php --profile=load`.
