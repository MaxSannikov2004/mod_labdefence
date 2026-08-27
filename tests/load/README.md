# R23.9 HTTP load test

`cli/r23_scenario.php --profile=load` creates a persistent staging fixture and `cli/r23_benchmark.php` measures representative DB/read-model paths. Those tools are useful, but the benchmark is **not** an HTTP concurrency test.

`k6_labdefence.js` adds a read-only HTTP concurrency harness. It logs in as QA accounts created by the load fixture and repeatedly opens representative student, trainer and coordinator surfaces. It never submits booking, grading or schedule-changing forms.

## 1. Create the staging fixture

Enable the guarded scenario runner only on staging in `config.php`:

```php
$CFG->labdefence_r23_scenario_cli_enabled = true;
```

Then run:

```bash
php mod/labdefence/cli/r23_scenario.php \
  --action=seed --profile=load --confirm=R23-STAGING
```

Keep the printed **Token**, **CMID** and QA password. The default load fixture contains 10 trainers and 1000 booked students.

## 2. Warm caches and run the DB benchmark

```bash
php mod/labdefence/cli/r23_benchmark.php --courseid=COURSE_ID --iterations=20 --models
```

The CLI output is diagnostic guidance rather than a production SLA. Investigate read paths with p95 above roughly 300 ms before increasing concurrency.

## 3. Run k6 from a separate machine/container

Install k6 on a load-generator host. Do not run the generator on the Moodle web/database host you are measuring.

```bash
BASE_URL='https://staging.example.edu' \
CMID='123' \
R23_TOKEN='20260827123456-ab12cd34' \
QA_PASSWORD='R23-QA!2026-Strong-Test-Password' \
STUDENT_VUS='60' \
TRAINER_VUS='10' \
COORDINATOR_VUS='2' \
DURATION='5m' \
k6 run mod/labdefence/tests/load/k6_labdefence.js
```

Start smaller (for example 10/3/1 VUs), confirm zero functional errors, then step up. Do not point the harness at production users.

Default regression gates are:

- HTTP request failure rate below 1%;
- successful checks above 99%;
- student page p95 below 1.5 s;
- trainer surfaces p95 below 1.8 s;
- coordinator surfaces p95 below 2.5 s.

These are staging regression gates, **not** guaranteed service-level objectives. Tune them to the actual infrastructure and expected peak concurrency.

## What to monitor during the run

Watch web/PHP worker saturation, CPU and memory, DB connections and slow queries, Redis/MUC latency and hit rate, Moodle/PHP error logs, and reverse-proxy 499/502/503/504 responses. A passing client-side p95 can still hide an exhausted worker pool immediately after the test.

## Cleanup

```bash
php mod/labdefence/cli/r23_scenario.php \
  --action=cleanup --courseid=COURSE_ID --confirm=DELETE-R23-STAGING
```
