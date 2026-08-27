# R23.9.2 — parallel availability / compact schedule preview

This preview is intended for live UI review before the next final package.

## Student availability

- Parallel bookable lanes are aggregated instead of hiding the second interval with the same start time.
- A teacher filter can show all trainers or only a selected subset.
- Compact table mode groups exact 5/10/15-minute starts into 30-minute visual buckets.
- Detailed mode keeps the exact start-time rows.
- Clicking an aggregated cell still presents every concrete teacher/time/location booking option.

## Schedule builder

- Existing availability/calendar-busy display can show all trainers or only selected trainers.
- Compact and detailed density are independent from the actual slot duration/step.
- The planner viewport is bounded and scrollable; 5-minute slot granularity no longer expands the whole page vertically.

## Included staging fixes

- Corrected current booking-validation argument order in runtime and scenario paths.
- Reintegrated the student availability conflict preload that removes the dense-schedule N+1 path.
- Benchmark CLI loads plugin constants and reports presentation-model query counts.
