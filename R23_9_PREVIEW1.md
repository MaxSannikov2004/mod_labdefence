# Lab Defence R23.9 preview1

Checkpoint build of the standalone-cleanup work.

Included in this checkpoint:
- `slots_print.php` requires `mod/labdefence:printslots` before any preview data is rendered.
- `slotsviewoptions.php` can only modify preferences of the authenticated user and validates the six-bit option payload.
- Lab Defence mode is forced internally; the legacy Organizer mode switch is no longer exposed.
- Legacy queue mode is disabled for the activity. The compatibility queue table is retained temporarily so remaining legacy helpers cannot break existing data paths.
- Outbound notification storage is removed on upgrade; no Moodle message providers are registered.
- Generic online meeting resources replace the deployment-specific KonturTalk default, while old `konturtalk` records are accepted and migrated to `generic`.
- Schedule headings remain cleaned up from R23.8.16.
- Runtime `schedulebuilder` AMD build is synchronized with its current source.
- Obsolete `db/migrate.php` and `lang/langsort.php` web/dev utilities are not shipped.

Known remaining cleanup work:
- Historical queue/helper code is still present for compatibility and will be removed in a later checkpoint after its callers are fully retired.
- Legacy Organizer database columns such as `userslotsmin/userslotsmax` are retained but normalized/hidden.
- CSS and language files still contain historical Organizer-era overrides/strings.
- Full Moodle PHPUnit/Behat execution is not part of this filesystem-only checkpoint validation.
