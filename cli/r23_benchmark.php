<?php
// This file is part of mod_labdefence for Moodle - http://moodle.org/.

/**
 * Read-only database benchmark for the Lab Defence read models.
 *
 * Intended to run against a staging fixture created with:
 *   php mod/labdefence/cli/r23_scenario.php --action=seed --profile=load --confirm=R23-STAGING
 *
 * @package mod_labdefence
 * @copyright 2026
 * @license http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

define('CLI_SCRIPT', true);
require(__DIR__ . '/../../../config.php');
require_once($CFG->libdir . '/clilib.php');

[$options, $unrecognized] = cli_get_params([
    'courseid' => 0,
    'labdefenceid' => 0,
    'iterations' => 15,
    'models' => false,
    'help' => false,
], [
    'h' => 'help',
]);
if ($unrecognized) {
    cli_error('Unrecognized options: ' . implode(', ', $unrecognized));
}
if (!empty($options['help'])) {
    echo <<<TXT
Lab Defence R23 database benchmark (read-only)

Usage:
  php mod/labdefence/cli/r23_benchmark.php --courseid=123 --iterations=20
  php mod/labdefence/cli/r23_benchmark.php --labdefenceid=42
  php mod/labdefence/cli/r23_benchmark.php --courseid=123 --models

Recommended fixture:
  php mod/labdefence/cli/r23_scenario.php --action=seed --profile=load --confirm=R23-STAGING

By default the benchmark measures representative DB read paths. --models also times the real student and teacher presentation read models (3 iterations) and is useful for detecting N+1 query growth. It is not an HTTP concurrency test.

TXT;
    exit(0);
}

$courseid = (int)$options['courseid'];
$labdefenceid = (int)$options['labdefenceid'];
$iterations = max(3, min(100, (int)$options['iterations']));
$models = !empty($options['models']);
if ($labdefenceid <= 0 && $courseid <= 0) {
    cli_error('Provide --courseid or --labdefenceid.');
}
if ($labdefenceid <= 0) {
    $labdefences = $DB->get_records('labdefence', ['course' => $courseid], 'id ASC');
    if (count($labdefences) !== 1) {
        cli_error('Expected exactly one Lab Defence Lab Defence in the course; found ' . count($labdefences) . '.');
    }
    $labdefence = reset($labdefences);
    $labdefenceid = (int)$labdefence->id;
} else {
    $labdefence = $DB->get_record('labdefence', ['id' => $labdefenceid], '*', MUST_EXIST);
    $courseid = (int)$labdefence->course;
}
$course = get_course($courseid);

$trainerids = $DB->get_fieldset_sql(
    'SELECT DISTINCT st.trainerid
       FROM {labdefence_slot_trainer} st
       JOIN {labdefence_slots} s ON s.id = st.slotid
      WHERE s.labdefenceid = :labdefenceid
   ORDER BY st.trainerid ASC',
    ['labdefenceid' => $labdefenceid]
);
$studentids = $DB->get_fieldset_sql(
    'SELECT DISTINCT a.userid
       FROM {labdefence_slot_appointments} a
       JOIN {labdefence_slots} s ON s.id = a.slotid
      WHERE s.labdefenceid = :labdefenceid AND a.userid > 0
   ORDER BY a.userid ASC',
    ['labdefenceid' => $labdefenceid]
);
$labids = $DB->get_fieldset_select('labdefence_labitems', 'id', 'labdefenceid = :labdefenceid AND enabled = 1',
    ['labdefenceid' => $labdefenceid], 'sortorder ASC, id ASC');
if (!$trainerids || !$studentids || !$labids) {
    cli_error('Fixture needs at least one trainer, booked student, and enabled lab.');
}

$from = (int)$DB->get_field_sql('SELECT MIN(starttime) FROM {labdefence_slots} WHERE labdefenceid = :id', ['id' => $labdefenceid]);
$to = (int)$DB->get_field_sql('SELECT MAX(starttime + duration) FROM {labdefence_slots} WHERE labdefenceid = :id', ['id' => $labdefenceid]);
if (!$from || !$to) {
    cli_error('No slots found.');
}

$stats = static function(array $samples): array {
    sort($samples, SORT_NUMERIC);
    $n = count($samples);
    $pct = static function(float $p) use ($samples, $n): float {
        if ($n === 1) { return $samples[0]; }
        $index = (int)ceil($p * $n) - 1;
        return $samples[max(0, min($n - 1, $index))];
    };
    return [
        'min' => $samples[0],
        'p50' => $pct(0.50),
        'p95' => $pct(0.95),
        'max' => $samples[$n - 1],
        'avg' => array_sum($samples) / $n,
    ];
};

$bench = static function(string $name, callable $callback) use ($iterations, $stats): void {
    // Warm-up once so the report is less dominated by first-use caches.
    $callback();
    $samples = [];
    $rows = 0;
    for ($i = 0; $i < $iterations; $i++) {
        $started = hrtime(true);
        $rows = (int)$callback();
        $samples[] = (hrtime(true) - $started) / 1_000_000;
    }
    $s = $stats($samples);
    printf("%-30s rows=%-6d min=%7.2fms p50=%7.2fms p95=%7.2fms max=%7.2fms avg=%7.2fms\n",
        $name, $rows, $s['min'], $s['p50'], $s['p95'], $s['max'], $s['avg']);
};

echo "Lab Defence R23 DB benchmark\n";
echo "Course: {$course->shortname} (id={$courseid})\n";
echo "Lab Defence: {$labdefence->name} (id={$labdefenceid})\n";
echo 'Fixture: trainers=' . count($trainerids) . ', booked students=' . count($studentids) . ', labs=' . count($labids) . "\n";
echo "Iterations: {$iterations}\n\n";

$bench('student active bookings', static function() use ($DB, $labdefenceid, $studentids): int {
    $userid = (int)$studentids[array_rand($studentids)];
    return count($DB->get_records_sql(
        'SELECT a.id, a.slotid, a.labitemid, a.teacherapplicantid, s.starttime, s.duration
           FROM {labdefence_slot_appointments} a
           JOIN {labdefence_slots} s ON s.id = a.slotid
          WHERE s.labdefenceid = :labdefenceid AND a.userid = :userid AND a.attended IS NULL
       ORDER BY s.starttime ASC, a.id ASC',
        ['labdefenceid' => $labdefenceid, 'userid' => $userid]
    ));
});

$bench('student week slots', static function() use ($DB, $labdefenceid, $from): int {
    $weekstart = $from;
    $weekend = $weekstart + 7 * DAYSECS;
    return count($DB->get_records_select('labdefence_slots',
        'labdefenceid = :labdefenceid AND starttime >= :fromtime AND starttime < :totime',
        ['labdefenceid' => $labdefenceid, 'fromtime' => $weekstart, 'totime' => $weekend],
        'starttime ASC, id ASC', 'id,starttime,duration,maxparticipants'));
});

$bench('teacher day defences', static function() use ($DB, $labdefenceid, $trainerids, $from): int {
    $trainerid = (int)$trainerids[array_rand($trainerids)];
    $dayend = $from + DAYSECS;
    return count($DB->get_records_sql(
        'SELECT a.id, a.userid, a.labitemid, a.grade, a.attended, s.id AS slotid, s.starttime, s.duration
           FROM {labdefence_slot_appointments} a
           JOIN {labdefence_slots} s ON s.id = a.slotid
          WHERE s.labdefenceid = :labdefenceid
            AND s.starttime >= :fromtime AND s.starttime < :totime
            AND (a.teacherapplicantid = :trainerid
                 OR ((a.teacherapplicantid IS NULL OR a.teacherapplicantid = 0)
                     AND EXISTS (SELECT 1 FROM {labdefence_slot_trainer} st
                                  WHERE st.slotid = s.id AND st.trainerid = :trainerid2)))
       ORDER BY s.starttime ASC, a.id ASC',
        ['labdefenceid' => $labdefenceid, 'fromtime' => $from, 'totime' => $dayend,
         'trainerid' => $trainerid, 'trainerid2' => $trainerid]
    ));
});

$bench('coordinator range slots', static function() use ($DB, $labdefenceid, $from, $to): int {
    return count($DB->get_records_sql(
        'SELECT s.id, s.starttime, s.duration, st.trainerid
           FROM {labdefence_slots} s
           JOIN {labdefence_slot_trainer} st ON st.slotid = s.id
          WHERE s.labdefenceid = :labdefenceid AND s.starttime >= :fromtime AND s.starttime < :totime
       ORDER BY s.starttime ASC, s.id ASC',
        ['labdefenceid' => $labdefenceid, 'fromtime' => $from, 'totime' => $to]
    ));
});

$bench('teacher schedule day', static function() use ($DB, $labdefenceid, $trainerids, $from): int {
    $trainerid = (int)$trainerids[array_rand($trainerids)];
    return count($DB->get_records_sql(
        'SELECT a.id, a.userid, a.groupid, a.labitemid, s.starttime, s.duration
           FROM {labdefence_slots} s
           JOIN {labdefence_slot_appointments} a ON a.slotid = s.id
          WHERE s.labdefenceid = :labdefenceid
            AND s.starttime >= :fromtime AND s.starttime < :totime
            AND (a.teacherapplicantid = :trainerid
                 OR ((a.teacherapplicantid IS NULL OR a.teacherapplicantid = 0)
                     AND EXISTS (SELECT 1 FROM {labdefence_slot_trainer} st
                                  WHERE st.slotid = s.id AND st.trainerid = :trainerid2)))',
        ['labdefenceid' => $labdefenceid, 'fromtime' => $from, 'totime' => $from + DAYSECS,
         'trainerid' => $trainerid, 'trainerid2' => $trainerid]
    ));
});

$bench('lab grade summary', static function() use ($DB, $labdefenceid): int {
    return count($DB->get_records_sql(
        'SELECT li.id, COUNT(a.id) AS bookings, SUM(CASE WHEN a.grade IS NOT NULL THEN 1 ELSE 0 END) AS graded
           FROM {labdefence_labitems} li
      LEFT JOIN {labdefence_slot_appointments} a ON a.labitemid = li.id
          WHERE li.labdefenceid = :labdefenceid
       GROUP BY li.id',
        ['labdefenceid' => $labdefenceid]
    ));
});

if ($models) {
    echo "\nReal presentation models (3 iterations; catches PHP/N+1 costs)\n";
    require_once($CFG->dirroot . '/mod/labdefence/constants.php');
    require_once($CFG->dirroot . '/mod/labdefence/locallib.php');
    $cm = get_coursemodule_from_instance('labdefence', $labdefenceid, $courseid, false, MUST_EXIST);
    $instance = (object)[
        'labdefence' => $labdefence,
        'course' => $course,
        'cm' => $cm,
        'context' => context_module::instance((int)$cm->id),
    ];
    $modelbench = static function(string $name, callable $callback) use ($stats, $DB): void {
        $callback();
        $samples = [];
        $rows = 0;
        $queries = 0;
        for ($i = 0; $i < 3; $i++) {
            $beforequeries = $DB->perf_get_queries();
            $started = hrtime(true);
            $rows = (int)$callback();
            $samples[] = (hrtime(true) - $started) / 1_000_000;
            $queries = max($queries, $DB->perf_get_queries() - $beforequeries);
        }
        $s = $stats($samples);
        printf("%-30s rows=%-6d queries=%-5d min=%7.2fms p50=%7.2fms p95=%7.2fms max=%7.2fms avg=%7.2fms\n",
            $name, $rows, $queries, $s['min'], $s['p50'], $s['p95'], $s['max'], $s['avg']);
    };

    $studentid = (int)reset($studentids);
    $student = core_user::get_user($studentid);
    $studentlabid = (int)$DB->get_field_sql(
        'SELECT a.labitemid FROM {labdefence_slot_appointments} a
          JOIN {labdefence_slots} s ON s.id = a.slotid
         WHERE s.labdefenceid = :labdefenceid AND a.userid = :userid
      ORDER BY a.id ASC',
        ['labdefenceid' => $labdefenceid, 'userid' => $studentid]
    );
    if ($student && $studentlabid > 0) {
        $modelbench('student_page::build', static function() use ($student, $studentlabid, $instance): int {
            \core\session\manager::set_user($student);
            $_POST = [];
            $_GET = ['labitemid' => $studentlabid, 'weekoffset' => 0];
            $_REQUEST = $_GET;
            $dto = \mod_labdefence\local\presentation\student_page::build($instance);
            return count($dto['agenda'] ?? []) + count($dto['matrixrows'] ?? []);
        });
    }

    $trainerid = (int)reset($trainerids);
    $trainer = core_user::get_user($trainerid);
    if ($trainer) {
        $fixturedate = userdate($from, '%Y-%m-%d', 'UTC');
        $modelbench('coordinator_defences::build', static function() use ($trainer, $fixturedate, $instance): int {
            \core\session\manager::set_user($trainer);
            $_POST = [];
            $_GET = ['datefrom' => $fixturedate, 'dateto' => $fixturedate, 'perpage' => 100];
            $_REQUEST = $_GET;
            $dto = \mod_labdefence\local\presentation\coordinator_defences::build($instance);
            return count($dto['items'] ?? []);
        });
    }
}

echo "\nInterpretation (staging target, not a hard SLA):\n";
echo "  p95 < 100 ms  good DB headroom for a single read path\n";
echo "  p95 100–300 ms  acceptable but profile page composition\n";
echo "  p95 > 300 ms  inspect SQL/indexes before production scale\n";
echo "\nFor real concurrency, run your normal HTTP load tool against authenticated student/teacher pages;\n";
echo "this CLI intentionally does not fake web-session concurrency.\n";
exit(0);
