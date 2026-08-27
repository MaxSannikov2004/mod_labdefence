# Lab Defence R23.8.4 — UX consolidation

Build: `2026082204`
Release: `labdefence-r23.8.4-ux-consolidation.1`

## Student

- Lab-first flow remains authoritative: lab -> time -> concrete teacher.
- Selecting a lab that already has an active appointment no longer hides availability.
- Other eligible times become explicit reregister targets using the existing `sourceappointmentid` invariant.
- The current appointment is rendered as `Вы записаны` and is not a second booking action.
- Lab chips now expose business state with distinct surfaces: completed, active booking, available, blocked.
- Week navigation remains Monday-Sunday and uses an icon-only mini-calendar trigger.
- Empty weeks use a compact state with a link to the nearest available week.
- Mobile keeps list-first behavior; the optional table is denser when opened manually.

## Defences hub

- Filters are expanded instead of hidden behind a disclosure.
- Added quick presets: today, tomorrow, week, ungraded, graded.
- Removed the redundant `Actions` column.
- The `Grade` cell itself is the accessible grading action: `Оценить` or `grade / max`.
- Meeting links remain directly clickable in their dedicated column.

## Builder

- Period fields display localized `DD.MM.YYYY` values.
- Calendar-icon controls open native date pickers as progressive enhancement.
- Backend normalization accepts either localized `DD.MM.YYYY` or ISO `YYYY-MM-DD` and always normalizes to ISO before preview/create hashing.
- Right-side properties rail uses a wider, readable label/control grid.
- Client-side required markers are no longer forced on untouched Builder fields; server validation remains authoritative.

## Compatibility

- Existing Lab Defence booking/reregister, Gradebook, Assignment-readiness, locking and preview-proof models are preserved.
- Queue remains disabled for new Lab Defence booking as established in R23.8.2; historical queue records are not deleted.
