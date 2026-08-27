# R23.8.11 Diagnostics / Load Fixture

This maintenance release adds staging-only diagnostic and scale tooling.

## Runtime health check

```bash
php mod/labdefence/cli/r23_healthcheck.php --cmid=369 --deep
```

The command is read-only. It checks Lab Defence identity, per-lab active-booking uniqueness, trainer-lane integrity, Gradebook mapping and, in deep mode, overlapping active appointments and individual Gradebook projection mismatches.

## Scale fixture

Enable the existing staging guard in `config.php`:

```php
$CFG->labdefence_r23_scenario_cli_enabled = true;
```

Then create a 10-trainer / 1000-student fixture:

```bash
php mod/labdefence/cli/r23_scenario.php --action=seed --profile=load --confirm=R23-STAGING
```

Optional overrides:

```bash
--trainers=20 --students=2000
```

The default load schedule is Monday–Friday, 09:00–19:00 UTC, 15-minute slots, one lane per trainer. Each generated student gets one real appointment distributed across those lanes.

## DB benchmark

```bash
php mod/labdefence/cli/r23_benchmark.php --courseid=<QA_COURSE_ID> --iterations=20 --models
```

Raw query timings are reported first; `--models` additionally times the actual student and teacher presentation read models and can expose N+1 behaviour. This is still not a substitute for concurrent authenticated HTTP load testing. Use it to detect slow query families and index regressions before running JMeter/k6/Locust against staging.
