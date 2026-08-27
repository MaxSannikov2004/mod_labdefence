# Lab Defence Lab Defence R23.8.10 Planner Canvas — 2026082303

This revision is a focused Builder UX pass on top of R23.8.9. The scheduling backend, preview proof/hash contract, Lab Defence notifications and booking lifecycle are intentionally unchanged.

## Builder interaction

- Removes the desktop right properties rail from the enhanced Builder. The Planner gets the full content width.
- Moves the teacher multi-select to a compact toolbar above the weekly/day grid. The underlying Moodle form control remains the authoritative submitted field.
- Keeps the duration, gap and capacity Moodle fields as non-JS fallback/source fields, but edits their values from the interval popover in the enhanced UI.
- Replaces popover range sliders with keyboard-editable `time` inputs (`5` minute step).
- Adds duration, gap and capacity number inputs to the interval popover and shows the derived number of slots per teacher and in total.
- Keeps direct top/bottom drag handles on the selected interval and makes the handles larger and more visible.
- Changes the editable draft colour from primary blue to violet so it is visually distinct from navigation/primary actions.

## Existing availability

- Filters existing slot overlays to the currently selected teachers when a teacher selection is present.
- Removes the forced 30px minimum height for existing 15-minute slots. Short existing slots are rendered as compact grey strips with details in the tooltip instead of overlapping text.
- Aggregates teacher names in the tooltip while the grid label stays compact.

## Actions and secondary settings

- Keeps meeting (when there is a real choice), Advanced settings and Preview/Create below the Planner rather than in a side rail.
- Explicitly styles the interval Apply button because the popover is mounted under `body` and cannot inherit button rules scoped under `.labdefence-labdefence`.
- Explicitly styles Preview/Create to avoid Moodle theme white-on-white button rendering.

## Compatibility

- No database schema change.
- No change to schedule preview/create payload semantics.
- R23.8.9 student notifications, reminders and teacher daily digest remain enabled/available as before.
