# Lab Defence / Защиты лабораторных

**Moodle component:** `mod_labdefence`
**Directory:** `mod/labdefence` (Moodle 4.4–5.0) or `public/mod/labdefence` (Moodle 5.1–5.2 standard layout)
**Build:** R23.9.1 UI/load final / 2026082703
**Release:** Lab Defence 1.0-rc1 (R23.9.1 UI/load final)
**Declared Moodle range:** 4.4–5.2
**Maturity:** Beta

This package is a standalone Moodle activity derived from the Organizer codebase and heavily extended for laboratory-defence scheduling. It now has a completely separate Moodle identity and is intended to be installable **side by side with the original `mod_organizer` plugin**.

The split covers the runtime identities that would otherwise collide with Organizer: component and directory name, language component, capabilities, global callback/function prefixes, PHP namespaces/classes, AMD module names, templates, URLs, database table family, configuration keys, events/tasks, privacy/search providers, calendar/Gradebook module identity, backup/restore classes and test/generator names.

## Installation

- The ZIP contains the top-level folder `labdefence/`.
- Moodle 4.4 / 4.5 / 5.0: install it as `mod/labdefence`.
- Moodle 5.1 / 5.2 using the standard new web-root layout: install it as `public/mod/labdefence`.
- Open **Site administration → Notifications** and complete installation, then purge caches.
- The original Organizer may remain installed under `mod/organizer`; this plugin does not use its component, tables or capabilities.

## Data separation

`mod_labdefence` uses its own `labdefence*` database tables and does **not** modify, upgrade or reuse `organizer*` tables. Existing activities created by the previous `mod_organizer` fork therefore stay with that old component. On a test Moodle the simplest path is to install this package as a new activity and recreate test activities. A dedicated importer can be added later if old test data needs to be copied.

## Outbound communication policy

R23.8.17 removes all outbound communication from the activity. `mod_labdefence` does not send e-mail, Moodle messages, reminders, registration confirmations, cancellation notices or teacher digests. User feedback remains in the Moodle interface after each action. The scheduled task is retained only for housekeeping of deleted or suspended users and other non-notification maintenance.

## Compatibility note

The package remains `MATURITY_BETA`. Before production rollout, test installation/upgrade, housekeeping cron, Gradebook, calendar events, backup/restore, AJAX services, group booking/grading, Privacy API and the relevant PHPUnit/Behat scenarios on the exact Moodle branch and database used in production.

For pre-pilot performance work, use `cli/r23_scenario.php --profile=load` to seed a disposable QA fixture, `cli/r23_benchmark.php` for read-model/database timing, and `tests/load/k6_labdefence.js` for authenticated read-only HTTP concurrency against staging. The k6 test must not be pointed at production.

---


## R23.7 Lab Defence — my.itmo-inspired role UI (2026082003)

This fork includes a Lab Defence presentation layer for students, teachers and coordinators. The visual layer follows the supplied my.itmo component language inside the Moodle content area only: white/light-gray surfaces, thin borders, compact cards/tags, blue interaction accents and semantic status chips. Moodle navigation, accessibility, capabilities and the existing booking/locking backend remain authoritative.

For Lab Defence meeting resources, new resources are limited to Classroom and KonturTalk. KonturTalk hosts are controlled by the `labdefence/konturtalkhosts` admin setting. Unsupported legacy resources remain stored for historical provenance but are disabled for new schedule creation.

**Release gate:** this package is `MATURITY_BETA`. Run staging acceptance on the exact target Moodle branch, including Gradebook locking, AJAX/session, booking races, group observers, backup/restore, Privacy API, housekeeping cron and the official AMD build before production rollout.

## r14 staging note

For existing-course-group activities, eligible group members are resolved with the same per-user active-enrolment and `mod/labdefence:register` checks used by the request action. This fixes deployments where a free slot was rejected with “The group has no active course participants who may register” despite the initiating student passing the module capability check.

## Upstream heritage

Lab Defence is derived from the GPLv3 `mod_organizer` activity originally maintained by Academic Moodle Cooperation and its contributors. The original copyright and author notices remain in source files as required by the licence.

The fork now uses the independent `mod_labdefence` technical identity. Its laboratory-defence features, UI, data model extensions and release lifecycle are separate from upstream Organizer; fork-specific defects should therefore be reproduced against this package.

### Core use cases

- laboratory-defence scheduling with teacher lanes;
- student and Moodle-group booking;
- per-laboratory grading and report-readiness checks;
- reusable classroom/online meeting resources;
- attendance and Gradebook projection;
- standalone direct-booking workflows for laboratory defences (legacy Organizer mode/queue paths are removed).


Privacy API
--------------

The plugin fully implements the Moodle Privacy API. In this R23.3 fork, if the original initiator of an existing-course group booking is erased while other physical rows survive, only each affected surviving logical booking (slot + group) is recanonicalized to a remaining participant; the post-erasure `applicantid` is therefore a functional representative rather than a historical initiator.


Lab Defence meeting places
--------------------------

The current R23.9 product policy exposes reusable **Classroom** and generic **online meeting** places.
Older provider-specific legacy rows are preserved only as disabled historical provenance during
upgrade/restore; already materialized slot location/link snapshots are not rewritten.


Testing and staging
-------------------

This release is a **staging candidate**. Before production deployment, run the
integration scenarios in [`tests/INTEGRATION_TEST_MATRIX.md`](tests/INTEGRATION_TEST_MATRIX.md)
on a copy of the production database for every Moodle branch you plan to deploy
(declared range: 4.4–5.2), including upgrade, calendar, housekeeping cron and
parallel booking cases. Take a database backup before any upgrade that
normalizes historic booking rows.

Upstream documentation
----------------------

The original Lab Defence documentation can still be useful for classic appointment features, but it does not describe the Lab Defence extensions in this fork. Use the R23 documents and `tests/INTEGRATION_TEST_MATRIX.md` in this package as the release-specific reference.


Support
-------

When reporting a problem with this fork, include the exact Lab Defence build, Moodle branch, PHP version, database type, reproduction steps and relevant logs/screenshots. Do not assume a fork-specific issue also exists in upstream Lab Defence.


License
-------

This plugin is free software: you can redistribute it and/or modify it under the terms of the GNU
General Public License as published by the Free Software Foundation, either version 3 of the
License, or (at your option) any later version.

The plugin is distributed in the hope that it will be useful, but WITHOUT ANY WARRANTY; without
even the implied warranty of MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE. See the GNU
General Public License for more details.

You should have received a copy of the GNU General Public License with Moodle. If not, see
<http://www.gnu.org/licenses/>.


Good luck and have fun!

### r17 note: moving bookings and curator/listener separation

Teachers with `mod/labdefence:assignslots` can use the native Assignment view to move an already booked participant or existing-course Moodle group to another free slot. Choose the participant/group, then press **Assign slot** on the target slot; if the participant/group already has a booking in this Lab Defence, the booking is transferred rather than treated as a second booking. Existing group representatives are preserved.

Curator identity is intentionally slot-based: a user is a curator for a slot when they are listed in `labdefence_slot_trainer` (or the legacy `teacherid` column), while team membership is still taken from Moodle groups. This allows the same person to be a listener in one Moodle group and a curator of slots used by other teams. Curators open the appointments Grid filtered to their own slots by default; privileged users can switch the mentor selector back to “All mentors”.

## R18 staging note

R18 adds two staff-facing workflows without database migrations:

1. **Move slot time** — use the clock icon next to a slot to change start time and duration while keeping existing appointments and rebuilding calendar events.
2. **Transfer booking** — open an occupied slot in the grid and use **Transfer booking** to choose a new free target slot via the native assignment view. Booked rows in the status table also show **Transfer**.


### CSV slot import (R19)

Teachers with `mod/labdefence:addslots` can open **Import CSV** from the slot management view. The importer expects one CSV/TXT row per slot. Required columns are:

```csv
mentor_email,date,start,end
```

Recommended columns:

```csv
mentor_name,mentor_email,date,start,end,title,meeting_url,maxparticipants,visible,comments
```

Russian headers are also accepted: `ФИО`, `почта мудл`, `дата`, `начало`, `конец`, `линк`.

The first submit is preview-only by default. To actually create slots, uncheck **Preview only** and submit the same file again after validation.

