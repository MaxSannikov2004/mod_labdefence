# Standalone component split — completed in 2026082602

The fork now uses the independent Moodle activity identity `mod_labdefence` and the directory `mod/labdefence`. It is designed to coexist with the original `mod_organizer` plugin.

## Runtime identity

- directory: `mod/labdefence`;
- component: `mod_labdefence`;
- database tables: `labdefence*`;
- capabilities: `mod/labdefence:*`;
- global callback/function prefix: `labdefence_`;
- PHP namespaces: `mod_labdefence\...`;
- AMD/template component: `mod_labdefence`;
- configuration component: `labdefence`;
- backup/restore activity identity: `labdefence`;
- public product name: **Lab Defence / Защиты лабораторных**.

## Co-installation

The original Organizer may remain installed as `mod_organizer` in `mod/organizer`. The two activities use different Moodle components, database table families, capabilities, URLs and class/function names, so they do not intentionally share runtime state.

## Existing data from the pre-split fork

This package intentionally does not rename or consume the old `organizer*` tables. Activities created while the fork still identified as `mod_organizer` remain owned by that component. For the current test deployment, create new `mod_labdefence` activities. If migration becomes necessary later, implement an explicit importer with ID mapping for activity configuration, lab items/variants, meeting resources, slots, appointments/queues, calendar events and Gradebook items rather than mutating the original Organizer tables in place.

## Release gate

Before production use, verify side-by-side installation with upstream `mod_organizer`, backup/restore, Gradebook and calendar ownership, scheduled tasks, message providers, Privacy API, external/AJAX services, cron and group booking/grading on the target Moodle branch.
