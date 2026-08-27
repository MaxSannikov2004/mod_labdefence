# Lab Defence R23.8.3 — Defences hub / Monday-first calendar

Build: `2026082203`
Release: `labdefence-r23.8.3-defences-hub.1`

## Implemented

- `Защиты` (`view.php?mode=1`) is the primary operational Lab Defence workspace.
- Ordinary teachers are server-scoped to their own lane and default to today's defences.
- Coordinators retain `Мои / Все`, advanced filters and semester-wide access.
- Grading modal is available directly from the Defences table; Day × Teachers no longer duplicates grading actions.
- KonturTalk/resource links remain clickable in the operational table.
- Ordinary teacher navigation hides coordinator schedule planning; coordinator primary nav starts with `Защиты`.
- Schedule secondary navigation is reduced to Week / Day; the legacy/advanced Agenda route remains addressable for compatibility.
- Student weeks are normalized to Monday–Sunday in the user's Moodle timezone.
- Date/week ranges use an en dash (`–`); time intervals continue to use an en dash.
- Student date navigation includes a compact 42-day mini-calendar:
  - blue dot = the student has an active defence that day;
  - green dot = the selected lab has at least one authoritative bookable lane that day;
  - selecting a date opens its Monday–Sunday week.
- Mini-calendar availability uses the same hard-rule, overlap, total-capacity and teacher-capacity checks as booking availability.

## Lifecycle note

Grading does not delete the slot or appointment. The appointment remains historical data and is shown in the Defences list as completed/no-show with its grade. The student active-booking card only represents active intent; once evaluated, the lab becomes completed in the lab selector/Gradebook workflow.

## Compatibility

No DB schema change is introduced in this patch. Legacy routes remain callable for backward compatibility even when removed from the normal Lab Defence navigation.
