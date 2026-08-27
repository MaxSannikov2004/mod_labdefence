# R23.8.12 — Logical Lab Report Levels

This release adds several Moodle Assignment reports/levels behind one logical Lab Defence laboratory.

## Product model

A laboratory such as **ЛР 4** remains one Lab Defence laboratory and one Gradebook item. A coordinator can link several Assignment activities such as **4.1**, **4.2**, **4.3** to that logical lab.

The student does **not** select a level while booking. Lab Defence detects the highest eligible linked report automatically according to the laboratory readiness policy:

- **Submitted** — the highest submitted report wins.
- **Graded** — the highest graded report wins.

The detected variant id is captured on the appointment/queue row. Re-registration preserves that captured level so later report changes do not silently rewrite booking history.

## Teacher grading

Teacher and coordinator grading read models now expose the captured level and linked report. The grading modal shows the logical lab, detected level, Assignment report status/grade and a direct **Open report ↗** link to Moodle Assignment grading for that student.

If a higher report becomes eligible after booking, the modal keeps the captured level and separately indicates the currently available higher report.

## Compatibility

Existing laboratories with zero or one linked Assignment retain the legacy `labdefence_labitems.assignmentcmid` behaviour. The new `labdefence_labvariants` table is authoritative only when more than one report is linked.

Backup/restore, privacy export, preflight and runtime health diagnostics include the new variant identity.
