# Lab Defence Lab Defence R23.8.8 — Planner Refactor

Build: `2026082301`

This release consolidates the Lab Defence scheduling and role-specific UX without replacing the existing Lab Defence booking backend.

## Builder / Planner

- Replaces the enhanced 15-minute-cell Builder interaction with a large hourly availability planner while keeping the complete Moodle form as the non-JS fallback.
- Adds two explicit schedule modes: **One day** and **Repeat weekly**.
- One-day mode creates availability only for the selected date; weekly mode repeats selected weekday/time ranges inside the selected inclusive period.
- Adds localized `DD.MM.YYYY` date controls, calendar buttons, and quick period presets.
- Clicking the large planner opens a Moodle Core modal to choose exact start/end time in 5-minute increments.
- Selected time ranges are normalized and merged before preview.
- Existing schedule slots are loaded through the authoritative schedule-range endpoint and rendered on the same planner, grouped by weekday/time with teacher names.
- Lab Defence Builder continues to materialize concrete teacher lanes (`pertrainer`) and keeps the existing preview proof/hash + create transaction pipeline.
- Preview/Create is kept outside collapsed advanced settings as the explicit final step.
- The VSh CK ITMO logo is not rendered in the application UI; the supplied assets remain available for future mail branding.

## Student booking

- Mobile uses a date-first day/list experience rather than a compressed desktop week table.
- Previous/next arrows navigate actual calendar dates, including empty dates; reaching a week edge follows the adjacent week instead of getting stuck.
- Empty days have a compact state and a "nearest available day" action.
- The existing Lab Defence reregister lifecycle is preserved: when the selected lab already has an active appointment, other eligible slots remain visible and selecting one uses explicit `sourceappointmentid` to transfer the booking.
- The mini-calendar continues to expose separate booking and authoritative-availability indicators.
- Slot rows use a consistent minimum height and denser desktop columns.

## Teacher Defences

- `Защиты` remains the canonical operational screen.
- Adds compact Today / Ungraded / Graded summary counters above the existing lane-scoped list.
- Ordinary teachers remain restricted to their authoritative lane; coordinators retain capability-gated My/All scope.
- Grading stays in the Grade column/modal; no separate primary Actions column is introduced.

## Moodle integration / stability

- Adds `mod_labdefence\\grades\\gradeitems` mapping for the legacy Lab Defence item plus persisted Lab Defence grade item numbers, addressing Moodle standard-form failures such as `Unknown itemnumber mapping for 1 in mod_labdefence`.
- Lab-specific grade fields receive distinct form field names instead of aliasing the legacy `grade` field.
- Meeting resource form clarifies room/KonturTalk inputs and keeps the Save action visible.
- Lab Defence user-facing dates use localized `DD.MM.YYYY`; time intervals use an en dash, e.g. `14:00–14:15`.

## Compatibility

The component identity remains `mod_labdefence`. This is an in-place Lab Defence hardening release, not the later optional `mod_labdefence` fork/migration.
