<?php
// This file is part of mod_labdefence for Moodle - http://moodle.org/.

/**
 * R23 staging scenario seeder/verifier/cleanup tool.
 *
 * This intentionally creates persistent test data in a normal Moodle database.
 * It is guarded by a config.php flag and an explicit confirmation token.
 *
 * Examples:
 *   php mod/labdefence/cli/r23_scenario.php --action=seed --profile=smoke --confirm=R23-STAGING
 *   php mod/labdefence/cli/r23_scenario.php --action=verify --courseid=123 --confirm=R23-STAGING
 *   php mod/labdefence/cli/r23_scenario.php --action=cleanup --courseid=123 --confirm=DELETE-R23-STAGING
 *
 * @package mod_labdefence
 * @copyright 2026
 * @license http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

define('CLI_SCRIPT', true);

require(__DIR__ . '/../../../config.php');
require_once($CFG->libdir . '/clilib.php');
require_once($CFG->dirroot . '/course/lib.php');
require_once($CFG->dirroot . '/course/modlib.php');
require_once($CFG->dirroot . '/user/lib.php');
require_once($CFG->libdir . '/enrollib.php');
require_once($CFG->libdir . '/gradelib.php');
require_once($CFG->dirroot . '/mod/labdefence/locallib.php');

use mod_labdefence\local\labitem_manager;
use mod_labdefence\local\schedule\meeting_resource_service;
use mod_labdefence\local\schedule\schedule_builder;
use mod_labdefence\local\schedule\schedule_preview_service;

const R23_SCENARIO_COURSE_PREFIX = 'R23SCENARIO-';
const R23_SCENARIO_NAME_PREFIX = '[R23 QA]';

[$options, $unrecognized] = cli_get_params([
    'action' => 'seed',
    'profile' => 'smoke',
    'trainers' => 0,
    'students' => 0,
    'courseid' => 0,
    'confirm' => '',
    'password' => 'R23-QA!2026-Strong-Test-Password',
    'help' => false,
], [
    'h' => 'help',
]);

if ($unrecognized) {
    cli_error('Unrecognized options: ' . implode(', ', $unrecognized));
}
if (!empty($options['help'])) {
    echo <<<TXT
Lab Defence R23 staging scenario tool

This tool creates persistent QA data. It is disabled unless config.php contains:
    \$CFG->labdefence_r23_scenario_cli_enabled = true;

Actions:
  seed      Create one isolated QA course with Lab Defence Lab Defence scenario.
  verify    Validate the seeded course and print a report.
  cleanup   Delete only a course whose idnumber starts with R23SCENARIO-.

Examples:
  php mod/labdefence/cli/r23_scenario.php --action=seed --profile=smoke --confirm=R23-STAGING
  php mod/labdefence/cli/r23_scenario.php --action=verify --courseid=123 --confirm=R23-STAGING
  php mod/labdefence/cli/r23_scenario.php --action=cleanup --courseid=123 --confirm=DELETE-R23-STAGING

Profiles:
  smoke     3 trainers, 8 students, 6 labs, bookings, queue, grades.
  parallel  6 trainers, 30 students; dense same-time parallel UI fixture.
  load      10 trainers, 1000 students by default; five-day 09:00–19:00 schedule and bookings.

Load overrides:
  --trainers=N   Number of trainers for --profile=load (1–50).
  --students=N   Number of students for --profile=load (1–5000).

TXT;
    exit(0);
}

if (empty($CFG->labdefence_r23_scenario_cli_enabled)) {
    cli_error("R23 scenario runner is disabled. Add to config.php:\n\n" .
        "  \$CFG->labdefence_r23_scenario_cli_enabled = true;\n\n" .
        'Only enable this on a staging/test Moodle.');
}

$action = strtolower(trim((string)$options['action']));
$profile = strtolower(trim((string)$options['profile']));
$courseid = (int)$options['courseid'];
$confirm = trim((string)$options['confirm']);

if (!in_array($action, ['seed', 'verify', 'cleanup'], true)) {
    cli_error('Invalid --action. Use seed, verify, or cleanup.');
}
if (!in_array($profile, ['smoke', 'parallel', 'load'], true)) {
    cli_error('Invalid --profile. Use smoke, parallel, or load.');
}
$loadtrainers = (int)$options['trainers'];
$loadstudents = (int)$options['students'];
if ($profile === 'load') {
    $loadtrainers = $loadtrainers > 0 ? $loadtrainers : 10;
    $loadstudents = $loadstudents > 0 ? $loadstudents : 1000;
    if ($loadtrainers < 1 || $loadtrainers > 50) {
        cli_error('--trainers must be between 1 and 50.');
    }
    if ($loadstudents < 1 || $loadstudents > 5000) {
        cli_error('--students must be between 1 and 5000.');
    }
}
if ($action === 'cleanup') {
    if ($confirm !== 'DELETE-R23-STAGING') {
        cli_error('Cleanup requires --confirm=DELETE-R23-STAGING');
    }
} else if ($confirm !== 'R23-STAGING') {
    cli_error('This action requires --confirm=R23-STAGING');
}

$admin = get_admin();
\core\session\manager::set_user($admin);

try {
    if ($action === 'seed') {
        $result = r23_seed_scenario($profile, (string)$options['password'], $loadtrainers, $loadstudents);
        r23_print_seed_result($result);
        exit(0);
    }
    if ($courseid <= 0) {
        cli_error('--courseid is required for verify/cleanup.');
    }
    if ($action === 'verify') {
        $failures = r23_verify_scenario($courseid, true);
        exit($failures ? 2 : 0);
    }
    r23_cleanup_scenario($courseid);
    exit(0);
} catch (Throwable $e) {
    cli_error(get_class($e) . ': ' . $e->getMessage() . "\n" . $e->getTraceAsString());
}

/**
 * Create the visible staging scenario.
 *
 * @return array<string,mixed>
 */
function r23_seed_scenario(string $profile, string $password, int $loadtrainers = 0, int $loadstudents = 0): array {
    global $CFG, $DB;

    $passworderror = '';
    if (!check_password_policy($password, $passworderror)) {
        throw new RuntimeException('The QA password does not satisfy this site password policy: ' . $passworderror .
            ' Pass a stronger value with --password=...');
    }

    $token = gmdate('YmdHis') . '-' . substr(bin2hex(random_bytes(4)), 0, 8);
    $category = \core_course_category::get_default();
    echo "[seed] Creating scenario course...\n";
    $course = create_course((object)[
        'category' => (int)$category->id,
        'fullname' => R23_SCENARIO_NAME_PREFIX . ' Lab Defence Lab Defence ' . $token,
        'shortname' => 'R23QA-' . $token,
        'idnumber' => R23_SCENARIO_COURSE_PREFIX . $token,
        'summary' => '<p>Automatically generated Lab Defence R23 staging scenario. Safe to delete.</p>',
        'summaryformat' => FORMAT_HTML,
        'format' => 'topics',
        'startdate' => usergetmidnight(time()),
        'visible' => 1,
    ]);

    echo "[seed] Course id={$course->id}, shortname={$course->shortname}\n";

    $roleids = [];
    foreach (['editingteacher', 'teacher', 'student'] as $shortname) {
        $roleids[$shortname] = (int)$DB->get_field('role', 'id', ['shortname' => $shortname], MUST_EXIST);
    }

    if ($profile === 'load') {
        $trainercount = $loadtrainers > 0 ? $loadtrainers : 10;
        $studentcount = $loadstudents > 0 ? $loadstudents : 1000;
    } else {
        $trainercount = $profile === 'parallel' ? 6 : 3;
        $studentcount = $profile === 'parallel' ? 30 : 8;
    }
    echo "[seed] Creating coordinator/trainers/students...\n";
    $coordinator = r23_create_user($token . '-coord', 'Coordinator', 'R23 QA', $password);
    r23_enrol($course->id, $coordinator->id, $roleids['editingteacher']);

    $trainers = [];
    for ($i = 1; $i <= $trainercount; $i++) {
        $user = r23_create_user($token . '-t' . $i, 'Trainer ' . $i, 'R23 QA', $password);
        r23_enrol($course->id, $user->id, $roleids['teacher']);
        $trainers[] = $user;
    }

    $students = [];
    for ($i = 1; $i <= $studentcount; $i++) {
        $user = r23_create_user($token . '-s' . str_pad((string)$i, 2, '0', STR_PAD_LEFT),
            'Student ' . str_pad((string)$i, 2, '0', STR_PAD_LEFT), 'R23 QA', $password);
        r23_enrol($course->id, $user->id, $roleids['student']);
        $students[] = $user;
    }

    echo "[seed] Creating Lab Defence activity...\n";

    // Create a normal course module so every staging page/API sees real modinfo/context.
    \core\session\manager::set_user(get_admin());
    $module = $DB->get_record('modules', ['name' => 'labdefence'], '*', MUST_EXIST);
    $moduleinfo = (object)[
        'modulename' => 'labdefence',
        'module' => (int)$module->id,
        'section' => 0,
        'name' => R23_SCENARIO_NAME_PREFIX . ' Lab Defence',
        'intro' => '<p>R23 staging scenario: parallel slots, lab routing, queue and grades.</p>',
        'introformat' => FORMAT_HTML,
        'isgrouplabdefence' => 0,
        'emailteachers' => 0,
        'allowregistrationsfromdate' => 0,
        'duedate' => 0,
        'alwaysshowdescription' => 0,
        'relativedeadline' => 0,
        'grade' => 0,
        'gradeaggregationmethod' => 0,
        'scale' => 0,
        'queue' => 1,
        'visibility' => 2,
        'hidecalendar' => 0,
        'nocalendareventslotcreation' => 0,
        'locationfieldmandatory' => 0,
        'includetraineringroups' => 0,
        'userslotsmin' => 0,
        'userslotsmax' => 0,
        'userslotsdailymax' => 0,
        'synchronizegroupmembers' => 0,
        'labdefencemode' => 1,
        'labdefencemaxactive' => 1,
        'visible' => 1,
        'cmidnumber' => '',
    ];
    $moduleinfo = add_moduleinfo($moduleinfo, $course, null);
    $labdefenceid = (int)$moduleinfo->instance;
    $cmid = (int)$moduleinfo->coursemodule;
    $labdefence = $DB->get_record('labdefence', ['id' => $labdefenceid], '*', MUST_EXIST);
    $cm = get_coursemodule_from_id('labdefence', $cmid, $course->id, false, MUST_EXIST);
    $context = \context_module::instance($cmid);

    echo "[seed] Creating six Lab Defence grade items...\n";
    $labmax = [2.0, 3.0, 4.0, 2.5, 5.0, 3.5];
    $labs = [];
    foreach ($labmax as $index => $max) {
        $number = $index + 1;
        $labid = labitem_manager::create($labdefenceid, 'LR' . $number, 'Laboratory ' . $number, $max, $index);
        $labs[] = labitem_manager::get($labdefenceid, $labid);
    }

    echo "[seed] Creating reusable trainer meeting resources...\n";

    // Personal reusable meeting rooms. schedule_builder will snapshot these per trainer.
    foreach ($trainers as $index => $trainer) {
        \core\session\manager::set_user($trainer);
        meeting_resource_service::save($labdefence, $context, (int)$trainer->id, [
            'scope' => 'user',
            'name' => 'R23 QA room — Trainer ' . ($index + 1),
            'type' => 'online',
            'provider' => 'konturtalk',
            'url' => 'https://example.test/r23/' . rawurlencode($token) . '/trainer-' . ($index + 1),
            'isdefault' => 1,
        ]);
    }

    echo "[seed] Materializing parallel schedule...\n";

    // Smoke/parallel use one hour. Load creates five weekdays, 09:00–19:00,
    // giving 200 slots per trainer at 15-minute duration.
    \core\session\manager::set_user($coordinator);
    $date = new DateTimeImmutable('next monday', new DateTimeZone('UTC'));
    if ($profile === 'load') {
        $periodto = $date->modify('+4 days');
        $rules = [];
        for ($weekday = 1; $weekday <= 5; $weekday++) {
            $rules[] = ['weekday' => $weekday, 'from' => '09:00', 'to' => '19:00'];
        }
    } else {
        $periodto = $date;
        $rules = [[
            'weekday' => (int)$date->format('N'),
            'from' => '14:00',
            'to' => '15:00',
        ]];
    }
    $input = [
        'periodfrom' => $date->format('Y-m-d'),
        'periodto' => $periodto->format('Y-m-d'),
        'timezone' => 'UTC',
        'rules' => $rules,
        'duration' => 15 * MINSECS,
        'gap' => 0,
        'trainerids' => array_map(static fn($u): int => (int)$u->id, $trainers),
        'parallelmode' => schedule_preview_service::PARALLEL_PER_TRAINER,
        'maxparticipants' => 1,
        'visibility' => 2,
        'visible' => 1,
        'teachervisible' => 1,
        'notificationtime' => 0,
        'availablefrom' => 0,
        'comments' => 'R23 CLI scenario',
        'meetingresourceid' => 0,
        'location' => '',
        'locationlink' => '',
        'excludedates' => [],
        'batchname' => 'R23 CLI ' . $profile . ' ' . $token,
    ];
    $preview = schedule_preview_service::preview($labdefence, $context, (int)$coordinator->id, $input);
    $proof = schedule_preview_service::issue_preview_token($labdefence, (int)$coordinator->id, $input, $preview);
    $build = schedule_builder::create($cm, $labdefence, $context, (int)$coordinator->id,
        'r23scenario-' . substr(hash('sha256', $token), 0, 32), $input,
        $proof['previewid'], $proof['previewhash']);

    $slots = r23_get_slots_by_trainer($labdefenceid);
    $appointments = [];
    $queueid = 0;
    $multilab = ['secondresult' => null, 'secondreason' => null, 'overlapresult' => null, 'overlapreason' => null];

    if ($profile === 'load') {
        echo "[seed] Creating {$studentcount} distributed load-test bookings...\n";
        $slotrows = $DB->get_records_sql(
            'SELECT s.id, s.starttime, st.trainerid
               FROM {labdefence_slots} s
               JOIN {labdefence_slot_trainer} st ON st.slotid = s.id
              WHERE s.labdefenceid = :labdefenceid
           ORDER BY s.starttime ASC, st.trainerid ASC, s.id ASC',
            ['labdefenceid' => $labdefenceid]
        );
        $bookables = array_values($slotrows);
        if (count($bookables) < $studentcount) {
            throw new RuntimeException('Load profile generated fewer slots than students. Increase trainers or schedule capacity.');
        }
        $started = microtime(true);
        foreach ($students as $i => $student) {
            $target = $bookables[$i];
            $lab = $labs[$i % count($labs)];
            \core\session\manager::set_user($student);
            $reason = null;
            $ok = labdefence_register_appointment((int)$target->id, 0, (int)$student->id, false, null,
                false, false, null, null, $reason, (int)$lab->id);
            if (!$ok) {
                throw new RuntimeException('Load booking failed for ' . $student->username . ': ' . (string)$reason);
            }
            if (($i + 1) % 100 === 0 || $i + 1 === $studentcount) {
                $elapsed = max(0.001, microtime(true) - $started);
                $rate = ($i + 1) / $elapsed;
                echo sprintf("[seed] Bookings %d/%d (%.1f/s)\n", $i + 1, $studentcount, $rate);
            }
        }
        \core\session\manager::set_user($coordinator);
    }

    if ($profile === 'smoke') {
        echo "[seed] Booking students, queueing one student and projecting grades...\n";
        $base = (new DateTimeImmutable($date->format('Y-m-d') . ' 14:00:00', new DateTimeZone('UTC')))->getTimestamp();
        $targets = [
            [$students[0], $trainers[0], $base, $labs[0]],
            [$students[1], $trainers[1], $base, $labs[1]],
            [$students[2], $trainers[2], $base, $labs[2]],
            [$students[3], $trainers[0], $base + 15 * MINSECS, $labs[3]],
            [$students[4], $trainers[1], $base + 15 * MINSECS, $labs[4]],
        ];
        foreach ($targets as [$student, $trainer, $starttime, $lab]) {
            $slotid = r23_slot_id($slots, (int)$trainer->id, (int)$starttime);
            \core\session\manager::set_user($student);
            $reason = null;
            $ok = labdefence_register_appointment($slotid, 0, (int)$student->id, false, null,
                false, false, null, null, $reason, (int)$lab->id);
            if (!$ok) {
                throw new RuntimeException('R23 scenario booking failed for user ' . $student->username . ': ' . (string)$reason);
            }
            $appointments[] = $DB->get_record('labdefence_slot_appointments', [
                'slotid' => $slotid,
                'userid' => (int)$student->id,
            ], '*', MUST_EXIST);
        }

        // Queue Student 06 behind the first full slot, carrying LR6 identity.
        $fullslotid = r23_slot_id($slots, (int)$trainers[0]->id, $base);
        \core\session\manager::set_user($students[5]);
        $reason = null;
        labdefence_register_appointment($fullslotid, 0, (int)$students[5]->id, false, null,
            false, false, null, null, $reason, (int)$labs[5]->id);
        $queue = $DB->get_record('labdefence_slot_queues', [
            'slotid' => $fullslotid,
            'userid' => (int)$students[5]->id,
        ], '*', MUST_EXIST);
        $queueid = (int)$queue->id;

        // Verify per-lab active intents and cross-lab overlap through the real write boundary.
        $secondslotid = r23_slot_id($slots, (int)$trainers[2]->id, $base + 15 * MINSECS);
        \core\session\manager::set_user($students[0]);
        $reason = null;
        $second = labdefence_register_appointment($secondslotid, 0, (int)$students[0]->id, false, null,
            false, false, null, null, $reason, (int)$labs[1]->id);
        $overlapslotid = r23_slot_id($slots, (int)$trainers[2]->id, $base);
        $overlapreason = null;
        $overlap = labdefence_register_appointment($overlapslotid, 0, (int)$students[0]->id, false, null,
            false, false, null, null, $overlapreason, (int)$labs[2]->id);
        $multilab = [
            'secondresult' => $second,
            'secondreason' => $reason,
            'overlapresult' => $overlap,
            'overlapreason' => $overlapreason,
        ];

        // Grade three different labs in one coordinator operation.
        \core\session\manager::set_user($coordinator);
        $grades = [1.5, 2.25, 3.75];
        $apps = [];
        $slotenable = [];
        foreach (array_slice($appointments, 0, 3) as $index => $appointment) {
            $apps[(int)$appointment->id] = [
                'attended' => 1,
                'grade' => (string)$grades[$index],
                'feedback' => 'R23 CLI grade ' . ($index + 1),
            ];
            $slotenable[(int)$appointment->slotid] = 1;
        }
        labdefence_evaluate_slots((object)['apps' => $apps, 'slotenable' => $slotenable], $labdefence);
    } else {
        echo "[seed] Booking dense parallel fixture...\n";
        // Dense parallel fixture: book one user into the first three waves, leaving visible free/busy mix.
        $slotrows = array_values($DB->get_records_sql(
            'SELECT s.*, st.trainerid
               FROM {labdefence_slots} s
               JOIN {labdefence_slot_trainer} st ON st.slotid = s.id
              WHERE s.labdefenceid = :labdefenceid
           ORDER BY s.starttime ASC, st.trainerid ASC',
            ['labdefenceid' => $labdefenceid]
        ));
        $bookcount = min(count($students), (int)floor(count($slotrows) * 0.65));
        for ($i = 0; $i < $bookcount; $i++) {
            $student = $students[$i];
            $slot = $slotrows[$i];
            $lab = $labs[$i % count($labs)];
            \core\session\manager::set_user($student);
            $reason = null;
            labdefence_register_appointment((int)$slot->id, 0, (int)$student->id, false, null,
                false, false, null, null, $reason, (int)$lab->id);
        }
    }

    \core\session\manager::set_user(get_admin());
    $verifyfailures = r23_verify_scenario((int)$course->id, false);
    if ($verifyfailures) {
        throw new RuntimeException('Seed completed but internal verification found ' . $verifyfailures . ' failures.');
    }

    return [
        'token' => $token,
        'profile' => $profile,
        'course' => $course,
        'labdefenceid' => $labdefenceid,
        'cmid' => $cmid,
        'coordinator' => $coordinator,
        'trainers' => $trainers,
        'students' => $students,
        'password' => $password,
        'labs' => $labs,
        'batch' => $build,
        'queueid' => $queueid,
        'multilab' => $multilab,
    ];
}

/** Create one manual-auth QA user. */
function r23_create_user(string $suffix, string $firstname, string $lastname, string $password): stdClass {
    global $CFG, $DB;
    $username = strtolower('r23qa_' . preg_replace('/[^a-zA-Z0-9_-]/', '_', $suffix));
    $user = (object)[
        'auth' => 'manual',
        'confirmed' => 1,
        'mnethostid' => (int)$CFG->mnet_localhost_id,
        'username' => $username,
        'password' => $password,
        'firstname' => $firstname,
        'lastname' => $lastname,
        'email' => $username . '@example.invalid',
        'emailstop' => 1,
        'timezone' => 'UTC',
    ];
    $userid = user_create_user($user, true, true);
    return $DB->get_record('user', ['id' => $userid], '*', MUST_EXIST);
}

/** Enrol using Moodle's internal/manual enrol boundary. */
function r23_enrol(int $courseid, int $userid, int $roleid): void {
    if (!enrol_try_internal_enrol($courseid, $userid, $roleid)) {
        throw new RuntimeException("Could not enrol user {$userid} in course {$courseid} with role {$roleid}.");
    }
}

/**
 * @return array<string,int> key trainerid:starttime => slotid
 */
function r23_get_slots_by_trainer(int $labdefenceid): array {
    global $DB;
    $records = $DB->get_records_sql(
        'SELECT st.id AS rowid, s.id AS slotid, s.starttime, st.trainerid
           FROM {labdefence_slots} s
           JOIN {labdefence_slot_trainer} st ON st.slotid = s.id
          WHERE s.labdefenceid = :labdefenceid',
        ['labdefenceid' => $labdefenceid]
    );
    $result = [];
    foreach ($records as $row) {
        $result[(int)$row->trainerid . ':' . (int)$row->starttime] = (int)$row->slotid;
    }
    return $result;
}

function r23_slot_id(array $slots, int $trainerid, int $starttime): int {
    $key = $trainerid . ':' . $starttime;
    if (empty($slots[$key])) {
        throw new RuntimeException('R23 scenario slot not found: ' . $key);
    }
    return (int)$slots[$key];
}

/** Verify one scenario course. Returns number of failed checks. */
function r23_verify_scenario(int $courseid, bool $verbose = true): int {
    global $CFG, $DB;
    $course = $DB->get_record('course', ['id' => $courseid], '*', MUST_EXIST);
    if (strpos((string)$course->idnumber, R23_SCENARIO_COURSE_PREFIX) !== 0) {
        throw new RuntimeException('Refusing to verify an unmarked course. Expected idnumber prefix ' . R23_SCENARIO_COURSE_PREFIX);
    }
    $labdefences = $DB->get_records('labdefence', ['course' => $courseid]);
    if (count($labdefences) !== 1) {
        throw new RuntimeException('Expected exactly one Lab Defence in the scenario course; found ' . count($labdefences));
    }
    $labdefence = reset($labdefences);
    $cm = get_coursemodule_from_instance('labdefence', $labdefence->id, $courseid, false, MUST_EXIST);

    $checks = [];
    $checks['Lab Defence enabled'] = !empty($labdefence->labdefencemode);
    $labs = labitem_manager::get_all((int)$labdefence->id, false);
    $checks['Six laboratory definitions'] = count($labs) === 6;

    $gradeitems = $DB->get_records('grade_items', [
        'courseid' => $courseid,
        'itemtype' => 'mod',
        'itemmodule' => 'labdefence',
        'iteminstance' => (int)$labdefence->id,
    ]);
    $labgradeitems = array_filter($gradeitems, static fn($g): bool => (int)$g->itemnumber > 0);
    $checks['Six separate Lab grade items'] = count($labgradeitems) === 6;

    $slotcount = (int)$DB->count_records('labdefence_slots', ['labdefenceid' => (int)$labdefence->id]);
    $trainerrows = (int)$DB->count_records_sql(
        'SELECT COUNT(1)
           FROM {labdefence_slot_trainer} st
           JOIN {labdefence_slots} s ON s.id = st.slotid
          WHERE s.labdefenceid = :labdefenceid',
        ['labdefenceid' => (int)$labdefence->id]
    );
    $checks['Slots have persistent trainer lanes'] = $slotcount > 0 && $trainerrows === $slotcount;

    $resourceurls = $DB->get_fieldset_sql(
        "SELECT DISTINCT s.locationlink
           FROM {labdefence_slots} s
          WHERE s.labdefenceid = :labdefenceid AND s.locationlink <> ''",
        ['labdefenceid' => (int)$labdefence->id]
    );
    $checks['Meeting resource URLs snapshotted'] = count($resourceurls) >= 3;

    $badlabappointments = (int)$DB->count_records_sql(
        'SELECT COUNT(1)
           FROM {labdefence_slot_appointments} a
           JOIN {labdefence_slots} s ON s.id = a.slotid
      LEFT JOIN {labdefence_labitems} l ON l.id = a.labitemid AND l.labdefenceid = s.labdefenceid
          WHERE s.labdefenceid = :labdefenceid AND (a.labitemid IS NULL OR l.id IS NULL)',
        ['labdefenceid' => (int)$labdefence->id]
    );
    $badlabqueues = (int)$DB->count_records_sql(
        'SELECT COUNT(1)
           FROM {labdefence_slot_queues} q
           JOIN {labdefence_slots} s ON s.id = q.slotid
      LEFT JOIN {labdefence_labitems} l ON l.id = q.labitemid AND l.labdefenceid = s.labdefenceid
          WHERE s.labdefenceid = :labdefenceid AND (q.labitemid IS NULL OR l.id IS NULL)',
        ['labdefenceid' => (int)$labdefence->id]
    );
    $checks['All bookings carry valid lab identity'] = $badlabappointments === 0 && $badlabqueues === 0;

    $duplicates = (int)$DB->count_records_sql(
        'SELECT COUNT(1) FROM (
             SELECT a.userid, a.labitemid
               FROM {labdefence_slot_appointments} a
               JOIN {labdefence_slots} s ON s.id = a.slotid
              WHERE s.labdefenceid = :labdefenceid AND a.attended IS NULL
           GROUP BY a.userid, a.labitemid
             HAVING COUNT(1) > 1
         ) x',
        ['labdefenceid' => (int)$labdefence->id]
    );
    $checks['No student has multiple active appointments for the same lab'] = $duplicates === 0;

    $graded = (int)$DB->count_records_sql(
        'SELECT COUNT(1)
           FROM {grade_grades} gg
           JOIN {grade_items} gi ON gi.id = gg.itemid
          WHERE gi.courseid = :courseid AND gi.itemmodule = :module
            AND gi.iteminstance = :instance AND gi.itemnumber > 0
            AND gg.rawgrade IS NOT NULL',
        ['courseid' => $courseid, 'module' => 'labdefence', 'instance' => (int)$labdefence->id]
    );
    // Parallel fixture is primarily visual and may contain no grades; smoke has a scoped queue row and three grades.
    $queuecount = (int)$DB->count_records_sql(
        'SELECT COUNT(1)
           FROM {labdefence_slot_queues} q
           JOIN {labdefence_slots} s ON s.id = q.slotid
          WHERE s.labdefenceid = :labdefenceid',
        ['labdefenceid' => (int)$labdefence->id]
    );
    if ($queuecount > 0) {
        $checks['Smoke Gradebook projection exists'] = $graded >= 3;
    }

    $failures = 0;
    if ($verbose) {
        echo "Lab Defence R23 scenario verification\n";
        echo "Course: {$course->fullname} (id={$courseid})\n";
        echo "Lab Defence: id={$labdefence->id}, cmid={$cm->id}\n\n";
    }
    foreach ($checks as $label => $ok) {
        if (!$ok) {
            $failures++;
        }
        if ($verbose) {
            echo ($ok ? '[OK]   ' : '[FAIL] ') . $label . "\n";
        }
    }
    if ($verbose) {
        echo "\nCounts: slots={$slotcount}, appointments=" .
            $DB->count_records_sql('SELECT COUNT(1) FROM {labdefence_slot_appointments} a JOIN {labdefence_slots} s ON s.id=a.slotid WHERE s.labdefenceid=:id', ['id' => $labdefence->id]) .
            ', queue=' . $queuecount .
            ", rawgrades={$graded}\n";
        echo 'Course URL: ' . $CFG->wwwroot . '/course/view.php?id=' . $courseid . "\n";
        echo 'Lab Defence URL: ' . $CFG->wwwroot . '/mod/labdefence/view.php?id=' . $cm->id . "\n";
        echo 'Gradebook URL: ' . $CFG->wwwroot . '/grade/report/grader/index.php?id=' . $courseid . "\n";
        echo "\nSCENARIO VERIFY RESULT: " . ($failures ? 'FAIL' : 'PASS') . "\n";
    }
    return $failures;
}

/** Delete only a scenario-marked course. */
function r23_cleanup_scenario(int $courseid): void {
    global $DB;
    $course = $DB->get_record('course', ['id' => $courseid], '*', MUST_EXIST);
    if (strpos((string)$course->idnumber, R23_SCENARIO_COURSE_PREFIX) !== 0) {
        cli_error('REFUSED: course is not marked as an R23 scenario course.');
    }
    $token = substr((string)$course->idnumber, strlen(R23_SCENARIO_COURSE_PREFIX));
    $usernameprefix = strtolower('r23qa_' . preg_replace('/[^a-zA-Z0-9_-]/', '_', $token));
    $like = $DB->sql_like('username', ':usernameprefix', false, false);
    $users = $DB->get_records_select('user', $like, [
        'usernameprefix' => $DB->sql_like_escape($usernameprefix) . '%',
    ]);

    echo "Deleting scenario course {$course->fullname} (id={$courseid})...\n";
    if (!delete_course($course, false)) {
        throw new RuntimeException('Moodle failed to delete the scenario course.');
    }
    fix_course_sortorder();
    $deletedusers = 0;
    foreach ($users as $user) {
        if (!empty($user->deleted)) {
            continue;
        }
        if (delete_user($user)) {
            $deletedusers++;
        }
    }
    echo "Deleted QA users: {$deletedusers}\n";
    echo "CLEANUP RESULT: PASS\n";
}

/** Print seed credentials and URLs. */
function r23_print_seed_result(array $result): void {
    global $CFG;
    $course = $result['course'];
    echo "\nR23 SCENARIO SEED RESULT: PASS\n";
    echo "Profile: {$result['profile']}\n";
    echo "Token: {$result['token']}\n";
    echo "Course id: {$course->id}\n";
    echo "Lab Defence id: {$result['labdefenceid']}\n";
    echo "CMID: {$result['cmid']}\n";
    echo "Slots created: {$result['batch']['created']}\n";
    echo 'Course URL: ' . $CFG->wwwroot . '/course/view.php?id=' . $course->id . "\n";
    echo 'Lab Defence URL: ' . $CFG->wwwroot . '/mod/labdefence/view.php?id=' . $result['cmid'] . "\n";
    echo 'Gradebook URL: ' . $CFG->wwwroot . '/grade/report/grader/index.php?id=' . $course->id . "\n\n";
    echo "Login credentials (all generated QA accounts use the same password):\n";
    echo "Password: {$result['password']}\n";
    echo "Coordinator: {$result['coordinator']->username}\n";
    foreach ($result['trainers'] as $i => $user) {
        echo 'Trainer ' . ($i + 1) . ': ' . $user->username . "\n";
    }
    foreach (array_slice($result['students'], 0, 8) as $i => $user) {
        echo 'Student ' . ($i + 1) . ': ' . $user->username . "\n";
    }
    if (count($result['students']) > 8) {
        echo '... plus ' . (count($result['students']) - 8) . " more students.\n";
    }
    if ($result['profile'] === 'load') {
        echo "\nLoad profile:\n";
        echo '- Trainers: ' . count($result['trainers']) . "\n";
        echo '- Students/bookings: ' . count($result['students']) . "\n";
        echo "- Schedule: Monday–Friday, 09:00–19:00 UTC, 15-minute slots.\n";
        echo "- Run cli/r23_benchmark.php against this course after caches are warm.\n";
    }
    if ($result['profile'] === 'smoke') {
        echo "\nSmoke assertions seeded:\n";
        echo "- 3 simultaneous bookings across 3 trainer lanes at 14:00 UTC.\n";
        echo "- 2 bookings at 14:15 UTC.\n";
        echo "- 1 queued student behind the full first trainer slot.\n";
        echo "- 3 different lab grades projected to 3 distinct grade items.\n";
        echo '- different-lab non-overlap booking: ' . var_export($result['multilab']['secondresult'], true) .
            '; reason=' . (string)$result['multilab']['secondreason'] . "\n";
        echo '- overlapping different-lab booking: ' . var_export($result['multilab']['overlapresult'], true) .
            '; reason=' . (string)$result['multilab']['overlapreason'] . "\n";
    }
    echo "\nVerify later:\n";
    echo "php mod/labdefence/cli/r23_scenario.php --action=verify --courseid={$course->id} --confirm=R23-STAGING\n";
    echo "\nCleanup when finished:\n";
    echo "php mod/labdefence/cli/r23_scenario.php --action=cleanup --courseid={$course->id} --confirm=DELETE-R23-STAGING\n";
}
