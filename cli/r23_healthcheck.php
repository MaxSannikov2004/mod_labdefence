<?php
// This file is part of mod_labdefence for Moodle - http://moodle.org/.

/**
 * Read-only runtime health check for Lab Defence Lab Defence.
 *
 * Examples:
 *   php mod/labdefence/cli/r23_healthcheck.php --cmid=369
 *   php mod/labdefence/cli/r23_healthcheck.php --labdefenceid=42 --deep
 *
 * @package mod_labdefence
 * @copyright 2026
 * @license http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

define('CLI_SCRIPT', true);
require(__DIR__ . '/../../../config.php');
require_once($CFG->libdir . '/clilib.php');
require_once($CFG->libdir . '/gradelib.php');
require_once($CFG->dirroot . '/mod/labdefence/locallib.php');

use mod_labdefence\local\labitem_manager;

[$options, $unrecognized] = cli_get_params([
    'cmid' => 0,
    'labdefenceid' => 0,
    'deep' => false,
    'help' => false,
], [
    'h' => 'help',
]);

if ($unrecognized) {
    cli_error('Unrecognized options: ' . implode(', ', $unrecognized));
}
if (!empty($options['help'])) {
    echo <<<TXT
Lab Defence R23 runtime health check (read-only)

Usage:
  php mod/labdefence/cli/r23_healthcheck.php --cmid=369
  php mod/labdefence/cli/r23_healthcheck.php --labdefenceid=42 --deep

Options:
  --cmid=N          Lab Defence course-module id.
  --labdefenceid=N   Lab Defence instance id.
  --deep            Add more expensive overlap and Gradebook consistency scans.

Exit codes:
  0  PASS
  1  WARN only
  2  FAIL

TXT;
    exit(0);
}

$cmid = (int)$options['cmid'];
$labdefenceid = (int)$options['labdefenceid'];
$deep = !empty($options['deep']);
if ($cmid <= 0 && $labdefenceid <= 0) {
    cli_error('Provide --cmid or --labdefenceid.');
}
if ($cmid > 0) {
    $cm = get_coursemodule_from_id('labdefence', $cmid, 0, false, MUST_EXIST);
    $labdefenceid = (int)$cm->instance;
} else {
    $labdefence = $DB->get_record('labdefence', ['id' => $labdefenceid], '*', MUST_EXIST);
    $cm = get_coursemodule_from_instance('labdefence', $labdefenceid, (int)$labdefence->course, false, MUST_EXIST);
}
$labdefence = $DB->get_record('labdefence', ['id' => $labdefenceid], '*', MUST_EXIST);
$course = get_course((int)$labdefence->course);

$fails = 0;
$warns = 0;
$ok = static function(string $message): void { echo "[OK]   {$message}\n"; };
$warn = static function(string $message) use (&$warns): void { $warns++; echo "[WARN] {$message}\n"; };
$fail = static function(string $message) use (&$fails): void { $fails++; echo "[FAIL] {$message}\n"; };

$scalar = static function(string $sql, array $params = []) use ($DB): int {
    $value = $DB->get_field_sql($sql, $params);
    return (int)($value === false || $value === null ? 0 : $value);
};

echo "Lab Defence R23 runtime health check\n";
echo "Course: {$course->shortname} (id={$course->id})\n";
echo "Lab Defence: {$labdefence->name} (id={$labdefence->id}, cmid={$cm->id})\n";
echo 'Mode: ' . (!empty($labdefence->labdefencemode) ? 'Lab Defence' : 'classic Lab Defence') . "\n\n";

if (empty($labdefence->labdefencemode)) {
    $warn('Lab Defence mode is disabled; Lab Defence-specific checks are skipped.');
} else {
    $ok('Lab Defence mode is enabled.');

    $labs = labitem_manager::get_all((int)$labdefence->id, false);
    if (!$labs) {
        $fail('No laboratory definitions exist.');
    } else {
        $ok('Laboratory definitions: ' . count($labs) . '.');
    }

    $badappointmentlabs = $scalar(
        'SELECT COUNT(1)
           FROM {labdefence_slot_appointments} a
           JOIN {labdefence_slots} s ON s.id = a.slotid
      LEFT JOIN {labdefence_labitems} li ON li.id = a.labitemid AND li.labdefenceid = s.labdefenceid
          WHERE s.labdefenceid = :labdefenceid AND (a.labitemid IS NULL OR li.id IS NULL)',
        ['labdefenceid' => $labdefenceid]
    );
    $badqueuelabs = $scalar(
        'SELECT COUNT(1)
           FROM {labdefence_slot_queues} q
           JOIN {labdefence_slots} s ON s.id = q.slotid
      LEFT JOIN {labdefence_labitems} li ON li.id = q.labitemid AND li.labdefenceid = s.labdefenceid
          WHERE s.labdefenceid = :labdefenceid AND (q.labitemid IS NULL OR li.id IS NULL)',
        ['labdefenceid' => $labdefenceid]
    );
    if ($badappointmentlabs || $badqueuelabs) {
        $fail("Invalid lab identity: appointments={$badappointmentlabs}, queue={$badqueuelabs}.");
    } else {
        $ok('All appointments/queue rows reference a laboratory from this Lab Defence.');
    }

    $orphanvariants = $scalar(
        'SELECT COUNT(1)
           FROM {labdefence_labvariants} v
      LEFT JOIN {labdefence_labitems} li ON li.id = v.labitemid
          WHERE li.id IS NULL',
        []
    );
    if ($orphanvariants) {
        $fail("Orphan laboratory report variants: {$orphanvariants}.");
    } else {
        $ok('All laboratory report variants have a logical laboratory parent.');
    }

    $badappointmentvariants = $scalar(
        'SELECT COUNT(1)
           FROM {labdefence_slot_appointments} a
           JOIN {labdefence_slots} s ON s.id = a.slotid
      LEFT JOIN {labdefence_labvariants} v ON v.id = a.labvariantid AND v.labitemid = a.labitemid
          WHERE s.labdefenceid = :labdefenceid AND a.labvariantid IS NOT NULL AND v.id IS NULL',
        ['labdefenceid' => $labdefenceid]
    );
    $badqueuevariants = $scalar(
        'SELECT COUNT(1)
           FROM {labdefence_slot_queues} q
           JOIN {labdefence_slots} s ON s.id = q.slotid
      LEFT JOIN {labdefence_labvariants} v ON v.id = q.labvariantid AND v.labitemid = q.labitemid
          WHERE s.labdefenceid = :labdefenceid AND q.labvariantid IS NOT NULL AND v.id IS NULL',
        ['labdefenceid' => $labdefenceid]
    );
    if ($badappointmentvariants || $badqueuevariants) {
        $fail("Captured report level does not belong to the logical lab: appointments={$badappointmentvariants}, queue={$badqueuevariants}.");
    } else {
        $ok('Captured report levels belong to their logical laboratories.');
    }

    $multivariantlegacy = $scalar(
        'SELECT COUNT(1) FROM (
             SELECT li.id
               FROM {labdefence_labitems} li
               JOIN {labdefence_labvariants} v ON v.labitemid = li.id AND v.enabled = 1
              WHERE li.labdefenceid = :labdefenceid AND li.assignmentcmid IS NOT NULL
           GROUP BY li.id
             HAVING COUNT(v.id) > 1
         ) x',
        ['labdefenceid' => $labdefenceid]
    );
    if ($multivariantlegacy) {
        $warn("Logical labs mix legacy Assignment and multiple enabled variants: {$multivariantlegacy}.");
    } else {
        $ok('Legacy single-report and multi-level laboratory configuration is not mixed.');
    }

    $duplicateactive = $scalar(
        'SELECT COUNT(1) FROM (
             SELECT CASE WHEN a.groupid > 0 THEN a.groupid ELSE a.userid END AS subjectid,
                    CASE WHEN a.groupid > 0 THEN 1 ELSE 0 END AS isgroup,
                    a.labitemid
               FROM {labdefence_slot_appointments} a
               JOIN {labdefence_slots} s ON s.id = a.slotid
              WHERE s.labdefenceid = :labdefenceid AND a.attended IS NULL
           GROUP BY CASE WHEN a.groupid > 0 THEN a.groupid ELSE a.userid END,
                    CASE WHEN a.groupid > 0 THEN 1 ELSE 0 END, a.labitemid
             HAVING COUNT(DISTINCT a.slotid) > 1
        ) x',
        ['labdefenceid' => $labdefenceid]
    );
    if ($duplicateactive) {
        $fail("Subjects with more than one active appointment for the same lab: {$duplicateactive}.");
    } else {
        $ok('At most one active appointment per subject and laboratory.');
    }

    $orphantrainers = $scalar(
        'SELECT COUNT(1)
           FROM {labdefence_slot_trainer} st
      LEFT JOIN {labdefence_slots} s ON s.id = st.slotid
      LEFT JOIN {user} u ON u.id = st.trainerid
          WHERE s.labdefenceid = :labdefenceid AND (u.id IS NULL OR u.deleted = 1)',
        ['labdefenceid' => $labdefenceid]
    );
    if ($orphantrainers) {
        $warn("Slot trainer rows point at missing/deleted users: {$orphantrainers}.");
    } else {
        $ok('Persistent trainer lanes reference valid users.');
    }

    $duplicatetrainers = $scalar(
        'SELECT COUNT(1) FROM (
             SELECT st.slotid, st.trainerid
               FROM {labdefence_slot_trainer} st
               JOIN {labdefence_slots} s ON s.id = st.slotid
              WHERE s.labdefenceid = :labdefenceid
           GROUP BY st.slotid, st.trainerid
             HAVING COUNT(1) > 1
         ) x',
        ['labdefenceid' => $labdefenceid]
    );
    if ($duplicatetrainers) {
        $fail("Duplicate trainer lane links: {$duplicatetrainers}.");
    } else {
        $ok('No duplicate slot/trainer lane links.');
    }

    $gradeproblems = 0;
    foreach ($labs as $lab) {
        $item = \grade_item::fetch([
            'courseid' => (int)$course->id,
            'itemtype' => 'mod',
            'itemmodule' => 'labdefence',
            'iteminstance' => $labdefenceid,
            'itemnumber' => (int)$lab->itemnumber,
        ]);
        if (!$item) {
            $fail('Missing Gradebook item for ' . $lab->shortname . ' (itemnumber ' . $lab->itemnumber . ').');
            $gradeproblems++;
            continue;
        }
        if (abs((float)$item->grademax - (float)$lab->grademax) > 0.00001) {
            $fail('Grade max mismatch for ' . $lab->shortname . ': lab=' . $lab->grademax . ', gradebook=' . $item->grademax . '.');
            $gradeproblems++;
        }
    }
    if ($labs && !$gradeproblems) {
        $ok('All Lab Defence Gradebook items exist with matching maxima.');
    }

    $future = $scalar(
        'SELECT COUNT(1) FROM {labdefence_slots} WHERE labdefenceid = :labdefenceid AND starttime >= :now',
        ['labdefenceid' => $labdefenceid, 'now' => time()]
    );
    $apps = $scalar(
        'SELECT COUNT(1)
           FROM {labdefence_slot_appointments} a
           JOIN {labdefence_slots} s ON s.id = a.slotid
          WHERE s.labdefenceid = :labdefenceid',
        ['labdefenceid' => $labdefenceid]
    );
    $teachers = $scalar(
        'SELECT COUNT(DISTINCT st.trainerid)
           FROM {labdefence_slot_trainer} st
           JOIN {labdefence_slots} s ON s.id = st.slotid
          WHERE s.labdefenceid = :labdefenceid',
        ['labdefenceid' => $labdefenceid]
    );
    echo "\nCounts: labs=" . count($labs) . ", future slots={$future}, appointments={$apps}, trainers={$teachers}\n";

    if ($deep) {
        echo "\nDeep checks\n";
        $invalidvariantcms = $scalar(
            'SELECT COUNT(1)
               FROM {labdefence_labvariants} v
               JOIN {labdefence_labitems} li ON li.id = v.labitemid
          LEFT JOIN {course_modules} cm ON cm.id = v.assignmentcmid AND cm.course = :courseid
          LEFT JOIN {modules} m ON m.id = cm.module AND m.name = :assignmodule
              WHERE li.labdefenceid = :labdefenceid AND (cm.id IS NULL OR m.id IS NULL)',
            ['courseid' => (int)$course->id, 'assignmodule' => 'assign', 'labdefenceid' => $labdefenceid]
        );
        if ($invalidvariantcms) {
            $fail("Report variants reference missing/non-Assignment course modules: {$invalidvariantcms}.");
        } else {
            $ok('All report variants reference Assignment activities from this course.');
        }

        $overlaps = $scalar(
            'SELECT COUNT(1) FROM (
                 SELECT a1.id
                   FROM {labdefence_slot_appointments} a1
                   JOIN {labdefence_slots} s1 ON s1.id = a1.slotid
                   JOIN {labdefence_slot_appointments} a2 ON a2.id > a1.id
                   JOIN {labdefence_slots} s2 ON s2.id = a2.slotid
                  WHERE s1.labdefenceid = :labdefenceid1
                    AND s2.labdefenceid = :labdefenceid2
                    AND a1.attended IS NULL AND a2.attended IS NULL
                    AND ((a1.groupid > 0 AND a2.groupid = a1.groupid)
                         OR (a1.groupid = 0 AND a2.groupid = 0 AND a2.userid = a1.userid))
                    AND s1.starttime < s2.starttime + s2.duration
                    AND s2.starttime < s1.starttime + s1.duration
             ) x',
            ['labdefenceid1' => $labdefenceid, 'labdefenceid2' => $labdefenceid]
        );
        if ($overlaps) {
            $fail("Overlapping active defence appointments detected: {$overlaps} pair(s).");
        } else {
            $ok('No overlapping active defence appointments for the same subject.');
        }

        $stalegrades = $scalar(
            'SELECT COUNT(1)
               FROM {labdefence_slot_appointments} a
               JOIN {labdefence_slots} s ON s.id = a.slotid
               JOIN {labdefence_labitems} li ON li.id = a.labitemid
               JOIN {grade_items} gi ON gi.courseid = :courseid AND gi.itemtype = :itemtype
                    AND gi.itemmodule = :itemmodule AND gi.iteminstance = :iteminstance
                    AND gi.itemnumber = li.itemnumber
          LEFT JOIN {grade_grades} gg ON gg.itemid = gi.id AND gg.userid = a.userid
              WHERE s.labdefenceid = :labdefenceid AND a.grade IS NOT NULL
                AND a.groupid = 0
                AND (gg.rawgrade IS NULL OR ABS(gg.rawgrade - a.grade) > 0.00001)',
            [
                'courseid' => (int)$course->id,
                'itemtype' => 'mod',
                'itemmodule' => 'labdefence',
                'iteminstance' => $labdefenceid,
                'labdefenceid' => $labdefenceid,
            ]
        );
        if ($stalegrades) {
            $warn("Individual appointment grades not matching Gradebook rawgrade: {$stalegrades}.");
        } else {
            $ok('Individual graded appointments match Gradebook raw grades.');
        }
    }
}

echo "\n";
if ($fails) {
    echo "HEALTH CHECK RESULT: FAIL ({$fails} failure(s), {$warns} warning(s))\n";
    exit(2);
}
if ($warns) {
    echo "HEALTH CHECK RESULT: WARN ({$warns} warning(s))\n";
    exit(1);
}
echo "HEALTH CHECK RESULT: PASS\n";
exit(0);
