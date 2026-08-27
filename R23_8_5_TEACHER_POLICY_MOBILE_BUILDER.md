# Lab Defence Lab Defence R23.8.5 — teacher policy, mobile day view, Builder consolidation

Build: `2026082205`

This release keeps the existing `mod_labdefence` component identity and upgrade path while further consolidating Lab Defence UX.

## Booking teacher policy

A new activity setting controls who may be selected for a Lab Defence booking:

- **Any teacher with available time** — the current open-booking model.
- **Only teachers from the student's group** — a strict Moodle Groups policy.

The group-only policy is enforced both in availability/read models and at the booking/reregister write boundary. For an individual subject, the student and teacher must share a Moodle group in the activity grouping (or in the course if no grouping is configured). For a group subject, the teacher must be a member of that authoritative Moodle group. There is no silent fallback to all teachers when group configuration is missing.

The setting is included in install/upgrade, backup/restore and test generators.

## Student mobile day view

On small screens the list view now exposes explicit previous/next **day** navigation. The selected date is the primary label and the weekday is secondary. Slot rows use a stable layout and consistent minimum height so availability/status badges do not change the visual rhythm of the list.

The existing desktop week/table view and Monday–Sunday week semantics are unchanged.

## Builder

Lab Defence Builder now has one supported normal scheduling semantic: each selected teacher gets a concrete parallel lane. The legacy pooled option remains in the underlying service for compatibility with classic Lab Defence, but Lab Defence hides it and rejects crafted pooled preview/create payloads server-side.

The properties rail is forced into a vertical inspector layout and exposes dedicated sections for period, teachers, slot parameters and meeting settings. Display dates remain localized as `DD.MM.YYYY`, while the server normalizes input before preview/create.

## Meeting resources

The Lab Defence navigation label is now **Места проведения** / **Meeting places**. The page explains that it stores classrooms and KonturTalk resources used when building schedules and shown to participants. Required-field validation is deferred to submit rather than showing pristine errors immediately.

## Regression tests

New packaged tests cover:

- group teacher eligibility;
- booking write-boundary rejection for a teacher outside the student's group;
- Lab Defence rejection of the legacy pooled Builder mode.

The package now contains 42 PHPUnit test methods.

## Compatibility note

This release intentionally remains `mod_labdefence`. Renaming only the UI label would **not** allow coexistence with the upstream Lab Defence plugin. A side-by-side install requires a future component split (proposed `mod_labdefence`) with its own directory, component name, tables, capabilities, events, backup/restore identity and migration tooling. See `FORK_IDENTITY_PLAN.md`.
