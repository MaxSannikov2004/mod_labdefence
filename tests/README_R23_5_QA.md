# Lab Defence R23.6 UX1 review1 — QA tests

This directory contains QA coverage added for staging acceptance of
`v4.4.2+grid-mentoring.29-group-owned-booking.22+labdefence-r23.6-ux1-review1`.

The QA overlay does **not** alter production runtime code. It adds a Moodle test
data generator, PHPUnit integration tests, one R23 Behat scenario, and a manual
staging acceptance plan.

## Scope of the added PHPUnit tests

Run the complete Lab Defence component suite from the Moodle root:

```bash
php admin/tool/phpunit/cli/init.php
vendor/bin/phpunit --testsuite mod_labdefence_testsuite
```

For a faster first pass, run only the added R23.6 tests:

```bash
vendor/bin/phpunit mod/labdefence/tests/local/labitem_manager_test.php
vendor/bin/phpunit mod/labdefence/tests/local/labgrade_manager_test.php
vendor/bin/phpunit mod/labdefence/tests/local/evaluation_authorization_test.php
vendor/bin/phpunit mod/labdefence/tests/local/group_grading_atomicity_test.php
vendor/bin/phpunit mod/labdefence/tests/local/booking_lifecycle_test.php
vendor/bin/phpunit mod/labdefence/tests/local/schedule_preview_service_test.php
vendor/bin/phpunit mod/labdefence/tests/local/schedule_builder_test.php
vendor/bin/phpunit mod/labdefence/tests/local/labdefence_mode_transition_test.php
```

The added PHPUnit coverage checks:

- stable per-laboratory Gradebook `itemnumber` identity;
- rename/reorder without changing Gradebook identity;
- case-insensitive lab short-name uniqueness;
- deletion of an unused laboratory and its grade item;
- decimal grades routed into the correct grade item;
- locked Gradebook item rolls back local appointment changes;
- no-show clears the current lab projection when no older graded attempt exists;
- ordinary teacher cannot grade another trainer lane;
- selected mentor ownership is appointment-level;
- late failure in a logical group grading operation rolls back earlier members;
- queue promotion preserves `labitemid`;
- legacy -> Lab Defence conversion is blocked with existing booking rows;
- Lab Defence -> legacy is blocked after laboratory definitions exist;
- spring-forward nonexistent wall-clock times are rejected;
- fixed local time remains fixed across the autumn DST transition;
- overlapping rules in one batch are detected;
- selected-mentor appointments and queues block conflicting schedule generation;
- recurrence period over 730 days is rejected;
- builder request token is idempotent;
- per-trainer parallel mode creates separate simultaneous rows;
- reusable meeting resource is snapshotted into the materialized slot;
- direct non-HTTPS meeting URL is rejected.

## Behat

Behat must use Moodle's isolated acceptance-test site (`behat_wwwroot`,
`behat_prefix`, and `behat_dataroot`). Never point Behat at production data.

Initialise and run Lab Defence scenarios from the Moodle root:

```bash
php admin/tool/behat/cli/init.php
php admin/tool/behat/cli/run.php --tags="@mod_labdefence"
```

The new `tests/behat/lab_defence.feature` exercises UI creation of a Lab Defence
Lab Defence and two laboratories with different maximum grades. The pre-existing
Lab Defence Behat scenario is retained.

## Manual/runtime acceptance

Automated tests do not replace the live acceptance pass for concurrency,
calendar/cron, backup/restore, privacy execution, role/theme interaction, and
large schedule UX. Follow:

`tests/manual/R23_5_STAGING_ACCEPTANCE.md`

## R23.6 review1 XMLDB preflight

Before running a Moodle DB upgrade, run the read-only schema preflight from the Moodle root:

```bash
php mod/labdefence/cli/r23_preflight.php
```

The preflight uses Moodle's own XMLDB loader, checks for duplicate FOREIGN KEY / explicit INDEX field definitions,
checks the supported DDL API contract, and verifies that already-committed R23 savepoints have their required
schema artifacts. Do not run `admin/cli/upgrade.php` unless the preflight ends with `PRE-FLIGHT RESULT: PASS`.
