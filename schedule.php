<?php
// This file is part of mod_labdefence for Moodle - http://moodle.org/.

require_once(__DIR__ . '/../../config.php');
require_once(__DIR__ . '/constants.php');
require_once(__DIR__ . '/locallib.php');
require_once(__DIR__ . '/schedule_form.php');

use mod_labdefence\local\schedule\meeting_resource_service;
use mod_labdefence\local\schedule\bulk_slot_service;
use mod_labdefence\local\schedule\schedule_builder;
use mod_labdefence\local\schedule\schedule_preview_service;
use mod_labdefence\local\schedule\schedule_query;

$cmid = required_param('id', PARAM_INT);
$view = optional_param('view', 'week', PARAM_ALPHA);
$weekstart = optional_param('weekstart', 0, PARAM_INT);
$date = optional_param('date', '', PARAM_TEXT);
$page = optional_param('page', 0, PARAM_INT);
$trainerid = optional_param('trainerid', 0, PARAM_INT);

$cm = get_coursemodule_from_id('labdefence', $cmid, 0, false, MUST_EXIST);
$course = $DB->get_record('course', ['id' => $cm->course], '*', MUST_EXIST);
$labdefence = $DB->get_record('labdefence', ['id' => $cm->instance], '*', MUST_EXIST);
$context = context_module::instance($cmid);
require_login($course, true, $cm);
require_capability('mod/labdefence:manageschedule', $context);

$canall = has_capability('mod/labdefence:viewalltrainerlanes', $context);
$canbulk = has_capability('mod/labdefence:bulkeditslots', $context)
    && has_capability('mod/labdefence:viewalltrainerlanes', $context);
$cangrade = has_capability('mod/labdefence:evalslots', $context);
if (!$canall) {
    $trainerid = (int)$USER->id;
}

$bulkpreview = null;
$bulkresult = null;
$bulkaction = optional_param('bulkaction', '', PARAM_ALPHA);
$bulkstage = optional_param('bulkstage', '', PARAM_ALPHA);
$bulkslotids = optional_param_array('slotids', [], PARAM_INT);
$bulkresourceid = optional_param('bulkresourceid', 0, PARAM_INT);
$bulkvisibility = optional_param('bulkvisibility', -1, PARAM_INT);
if ($view === 'agenda' && $canbulk && $bulkstage !== '') {
    if (!data_submitted()) {
        throw new moodle_exception('invalidrequest');
    }
    require_sesskey();
    $bulkslotids = array_values(array_unique(array_filter(array_map('intval', $bulkslotids))));
    $allowedactions = ['delete', 'hide', 'show', 'resource', 'visibility'];
    if (!$bulkslotids) {
        $bulkresult = ['error' => get_string('schedulebulkselectrequired', 'labdefence')];
    } else if (!in_array($bulkaction, $allowedactions, true)) {
        $bulkresult = ['error' => get_string('schedulebulknochanges', 'labdefence')];
    } else if ($bulkaction === 'resource' && $bulkresourceid <= 0) {
        $bulkresult = ['error' => get_string('schedulebulkresourcerequired', 'labdefence')];
    } else if ($bulkaction === 'visibility' && !in_array($bulkvisibility, [0, 1, 2], true)) {
        $bulkresult = ['error' => get_string('schedulevisibilityinvalid', 'labdefence')];
    } else if ($bulkstage === 'preview') {
        $bulkpreview = bulk_slot_service::partition((int)$labdefence->id, $bulkslotids);
    } else if ($bulkstage === 'confirm') {
        try {
            if ($bulkaction === 'delete') {
                $bulkresult = bulk_slot_service::delete_free($cm, $labdefence, $context, $bulkslotids);
            } else {
                $changes = [];
                if ($bulkaction === 'hide') {
                    $changes['visible'] = 0;
                } else if ($bulkaction === 'show') {
                    $changes['visible'] = 1;
                } else if ($bulkaction === 'resource') {
                    $changes['meetingresourceid'] = $bulkresourceid;
                } else if ($bulkaction === 'visibility') {
                    $changes['visibility'] = $bulkvisibility;
                }
                $bulkresult = bulk_slot_service::update_free($cm, $labdefence, $context,
                    (int)$USER->id, $bulkslotids, $changes);
            }
        } catch (moodle_exception $e) {
            $bulkresult = ['error' => $e->getMessage()];
        }
    }
}

$PAGE->set_url(new moodle_url('/mod/labdefence/schedule.php', ['id' => $cmid, 'view' => $view]));
$PAGE->set_context($context);
$PAGE->set_title(format_string($labdefence->name) . ': ' . get_string('schedulemanage', 'labdefence'));
$PAGE->set_heading(format_string($course->fullname));
$PAGE->add_body_class('labdefence-labdefence-wide-page');

/** Build trainer options with coordinator vs owner scoping. */
function labdefence_schedule_trainer_options(context_module $context, bool $canall): array {
    global $USER;
    if (!$canall) {
        return [(int)$USER->id => fullname($USER, true)];
    }
    $users = get_enrolled_users($context, 'mod/labdefence:leadslots', 0,
        'u.id,u.firstname,u.lastname', 'u.lastname,u.firstname');
    $result = [];
    foreach ($users as $user) {
        $result[(int)$user->id] = fullname($user, true);
    }
    return $result;
}

/** Normalize a local date/week start without fixed-day arithmetic. */
/** Parse a Builder-local date in either UI or ISO format. */
function labdefence_schedule_parse_local_date(string $value, DateTimeZone $tz): ?DateTimeImmutable {
    $value = trim($value);
    if (preg_match('/^(\d{2})\.(\d{2})\.(\d{4})$/', $value, $m)) {
        $value = $m[3] . '-' . $m[2] . '-' . $m[1];
    }
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) {
        return null;
    }
    try {
        $date = new DateTimeImmutable($value . ' 00:00:00', $tz);
    } catch (Exception $e) {
        return null;
    }
    return $date->format('Y-m-d') === $value ? $date : null;
}

function labdefence_schedule_local_week(int $weekstart, DateTimeZone $tz): DateTimeImmutable {
    if ($weekstart > 0) {
        $dt = (new DateTimeImmutable('@' . $weekstart))->setTimezone($tz);
    } else {
        $dt = new DateTimeImmutable('now', $tz);
    }
    return $dt->setTime(0, 0, 0)->modify('monday this week');
}

/** Render coordinator primary navigation plus schedule-specific secondary navigation. */
function labdefence_schedule_nav(int $cmid, string $active, context_module $context): string {
    $out = labdefence_labdefence_primary_nav($cmid, 'schedule', $context);
    $items = [
        'week' => get_string('scheduleweek', 'labdefence'),
        'day' => get_string('scheduleday', 'labdefence'),
    ];
    $out .= html_writer::start_div('labdefence-schedule-nav labdefence-schedule-subnav mb-4', [
        'role' => 'navigation', 'aria-label' => get_string('schedulemanage', 'labdefence'),
    ]);
    foreach ($items as $view => $label) {
        $attrs = [];
        if ($view === $active) {
            $attrs['class'] = 'is-active';
            $attrs['aria-current'] = 'page';
        }
        $out .= html_writer::link(new moodle_url('/mod/labdefence/schedule.php', ['id' => $cmid, 'view' => $view]),
            $label, $attrs);
    }
    $out .= html_writer::end_div();
    if ($active !== 'builder' && has_capability('mod/labdefence:manageschedule', $context)) {
        $out .= html_writer::div(html_writer::link(
            new moodle_url('/mod/labdefence/schedule.php', ['id' => $cmid, 'view' => 'builder']),
            get_string('schedulecreateaction', 'labdefence'),
            ['class' => 'labdefence-lab-button labdefence-lab-button--primary']
        ), 'labdefence-schedule-primary-action');
    } else if ($active === 'builder') {
        $out .= html_writer::div(html_writer::link(
            new moodle_url('/mod/labdefence/schedule.php', ['id' => $cmid, 'view' => 'week']),
            get_string('schedulebackoverview', 'labdefence'),
            ['class' => 'labdefence-lab-button labdefence-lab-button--secondary']
        ), 'labdefence-schedule-primary-action');
    }
    return $out;
}

/**
 * Render one compact operational lane cell.
 *
 * The teacher name is intentionally omitted because it is already present in the sticky
 * column header. Appointments are filtered to the authoritative lane so pooled slots do
 * not duplicate the same participant in every teacher column.
 */
function labdefence_schedule_slot_card(array $row, int $cmid, int $laneid, bool $cangrade,
        string $displaydate, string $displaytime): string {
    $slot = $row['slot'];
    $rowtrainers = array_map('intval', array_column($row['trainers'], 'id'));
    $singletrainer = count($rowtrainers) === 1 ? reset($rowtrainers) : 0;
    $laneapps = [];
    foreach ($row['appointments'] as $app) {
        $assigned = (int)($app['teacherapplicantid'] ?? 0);
        $belongs = $laneid === 0
            ? $assigned === 0
            : ($assigned === $laneid || ($assigned === 0 && $singletrainer === $laneid));
        if ($belongs) {
            $laneapps[] = $app;
        }
    }

    $meeting = '';
    if (!empty($slot->locationlink)) {
        $meeting = html_writer::link((string)$slot->locationlink,
            get_string('labmeetinglink', 'labdefence') . ' ↗', [
                'class' => 'labdefence-lab-meeting-link labdefence-schedule-meeting-link',
                'target' => '_blank',
                'rel' => 'noopener',
            ]);
    } else if (!empty($slot->location)) {
        $meeting = html_writer::span(s((string)$slot->location), 'labdefence-schedule-card-location');
    }

    $body = '';
    if ($laneapps) {
        $seen = [];
        foreach ($laneapps as $app) {
            $logicalkey = !empty($app['groupid']) ? 'g:' . (int)$app['groupid'] : 'u:' . (int)$app['userid'];
            if (isset($seen[$logicalkey])) {
                continue;
            }
            $seen[$logicalkey] = true;
            $lablabel = $app['labshortname'] !== '' ? $app['labshortname'] : $app['labname'];
            $state = '';
            if ($app['attended'] !== null) {
                if ((int)$app['attended'] === 0) {
                    $state = get_string('labdefencestatusnoshow', 'labdefence');
                } else if ($app['grade'] !== null && $app['labgrademax'] !== null) {
                    $state = get_string('labgradedcompact', 'labdefence', (object)[
                        'grade' => rtrim(rtrim(number_format((float)$app['grade'], 5, '.', ''), '0'), '.'),
                        'max' => rtrim(rtrim(number_format((float)$app['labgrademax'], 5, '.', ''), '0'), '.'),
                    ]);
                }
            }

            $participant = html_writer::div(s($app['participant']), 'labdefence-schedule-participant-name');
            $labclass = 'lab-' . (((max(1, (int)($app['labitemid'] ?? 1)) - 1) % 6) + 1);
            $meta = html_writer::div(
                html_writer::span(s($lablabel), 'labdefence-lab-badge labdefence-lab-badge--' . $labclass),
                'labdefence-schedule-participant-lab'
            );
            if ($state !== '') {
                $meta .= html_writer::div(s($state), 'labdefence-schedule-participant-state');
            } else {
                $meta .= html_writer::div('', 'labdefence-schedule-participant-state', ['aria-live' => 'polite']);
            }

            $action = '';
            if ($cangrade && !empty($app['id']) && $app['labgrademax'] !== null) {
                $attrs = [
                    'class' => 'labdefence-lab-link-button labdefence-schedule-grade-action',
                    'data-action' => 'grade-appointment',
                    'data-appointmentid' => (int)$app['id'],
                    'data-participant' => (string)$app['participant'],
                    'data-labshortname' => (string)$app['labshortname'],
                    'data-labname' => (string)$app['labname'],
                    'data-grademax' => (string)$app['labgrademax'],
                    'data-grade' => $app['grade'] === null ? '' : (string)$app['grade'],
                    'data-date' => $displaydate,
                    'data-time' => $displaytime,
                ];
                $action = html_writer::link(
                    new moodle_url('/mod/labdefence/slots_eval.php', ['id' => $cmid, 'slot' => (int)$slot->id]),
                    get_string('scheduleevaluate', 'labdefence'), $attrs
                );
            }
            $meetingaction = $meeting !== '' ? html_writer::div($meeting, 'labdefence-schedule-meeting') : '';
            $feedbackstore = html_writer::tag('textarea', s((string)($app['feedback'] ?? '')), [
                'hidden' => 'hidden', 'data-grading-feedback' => '1', 'tabindex' => '-1',
            ]);
            $body .= html_writer::div($participant . $meta . $meetingaction . $action . $feedbackstore,
                'labdefence-schedule-participant-item', ['data-appointmentid' => (int)$app['id']]);
        }
    } else {
        $free = html_writer::div(get_string('schedulefree', 'labdefence'), 'labdefence-schedule-free-label');
        if ($meeting !== '') {
            $free .= html_writer::div($meeting, 'labdefence-schedule-meeting');
        }
        $body = $free;
    }

    return html_writer::div($body, 'labdefence-schedule-card labdefence-schedule-status-' . s($row['status']), [
        'data-slotid' => (int)$slot->id,
    ]);
}

$trainers = labdefence_schedule_trainer_options($context, $canall);
$tz = core_date::get_user_timezone_object();

if ($view === 'builder') {
    $resources = [0 => get_string('schedulemeetingresourceauto', 'labdefence')];
    foreach (meeting_resource_service::get_available($labdefence, (int)$USER->id) as $resource) {
        $resources[(int)$resource->id] = ($resource->isdefault ? '★ ' : '') . format_string($resource->name);
    }
    $token = optional_param('requesttoken', '', PARAM_ALPHANUMEXT);
    if ($token === '') {
        $token = bin2hex(random_bytes(16));
    }
    $submittedpreviewid = optional_param('previewid', '', PARAM_ALPHANUMEXT);
    $submittedpreviewhash = optional_param('previewhash', '', PARAM_ALPHANUMEXT);
    $formcustom = [
        'cmid' => $cmid,
        'requesttoken' => $token,
        'trainers' => $trainers,
        'resources' => $resources,
        'defaultvisibility' => isset($labdefence->visibility) ? (int)$labdefence->visibility : 2,
        'previewid' => $submittedpreviewid,
        'previewhash' => $submittedpreviewhash,
        'previewready' => $submittedpreviewid !== '' && $submittedpreviewhash !== '',
    ];
    $mform = new labdefence_schedule_form(null, $formcustom);
    $today = new DateTimeImmutable('today', $tz);
    // A complete upcoming Monday–Sunday week is a clearer default for a recurring weekly template
    // than an arbitrary "today + 7 days" interval. Coordinators can still enter any valid range.
    $periodstart = $today->modify('next monday');
    $periodend = $periodstart->modify('+6 days');
    $defaults = (object)[
        'schedulemode' => 'weekly',
        'periodfrom' => $periodstart->format('d.m.Y'),
        'periodto' => $periodend->format('d.m.Y'),
        'timefrom' => '16:00',
        'timeto' => '19:00',
        // Start a recurring planner with no implicit weekday. The previous Monday default
        // created a phantom Monday interval before the coordinator had selected anything.
        'weekdays' => [],
        // Prefer the person who opened Builder when they are an eligible trainer, but keep
        // the control editable for coordinators who may switch to another teacher.
        'trainerids' => array_key_exists((int)$USER->id, $trainers) ? [(int)$USER->id] : [],
        'requesttoken' => $token,
        'visibility' => isset($labdefence->visibility) ? (int)$labdefence->visibility : 2,
    ];
    $mform->set_data($defaults);
    $PAGE->requires->js_call_amd('mod_labdefence/schedulebuilder', 'init', [$cmid, $tz->getName()]);

    $preview = null;
    $result = null;
    if ($data = $mform->get_data()) {
        $mode = (string)($data->schedulemode ?? 'weekly');
        $periodfrom = (string)$data->periodfrom;
        $periodto = $mode === 'single' ? $periodfrom : (string)$data->periodto;
        $rules = [];
        if ($mode === 'single') {
            $dateobject = labdefence_schedule_parse_local_date($periodfrom, $tz);
            if ($dateobject) {
                $rules[] = [
                    'weekday' => (int)$dateobject->format('N'),
                    'from' => (string)$data->timefrom,
                    'to' => (string)$data->timeto,
                ];
            }
        } else {
            foreach ((array)$data->weekdays as $weekday) {
                $rules[] = [
                    'weekday' => (int)$weekday,
                    'from' => (string)$data->timefrom,
                    'to' => (string)$data->timeto,
                ];
            }
        }
        $payload = [
            'periodfrom' => $periodfrom,
            'periodto' => $periodto,
            'rules' => $rules,
            'duration' => (int)$data->durationminutes * 60,
            'gap' => (int)$data->gapminutes * 60,
            'trainerids' => array_map('intval', (array)$data->trainerids),
            'parallelmode' => (string)$data->parallelmode,
            'maxparticipants' => (int)$data->maxparticipants,
            'meetingresourceid' => (int)$data->meetingresourceid,
            'location' => (string)$data->location,
            'locationlink' => (string)$data->locationlink,
            'availablefrom' => max(0, (int)$data->availablefromdays) * DAYSECS,
            'excludedates' => array_values(array_filter(array_map('trim',
                preg_split('/[,;\s]+/', (string)$data->excludedates)))),
            'visible' => !empty($data->visible) ? 1 : 0,
            'visibility' => (int)$data->visibility,
            'comments' => (string)$data->comments,
            'batchname' => (string)$data->batchname,
            'timezone' => $tz->getName(),
        ];
        try {
            if (!empty($data->createschedule)) {
                $result = schedule_builder::create($cm, $labdefence, $context, (int)$USER->id,
                    (string)$data->requesttoken, $payload, (string)$data->previewid, (string)$data->previewhash);
            } else {
                $preview = schedule_preview_service::preview($labdefence, $context, (int)$USER->id, $payload);
                $proof = schedule_preview_service::issue_preview_token($labdefence, (int)$USER->id, $payload, $preview);
                // Re-render the complete non-JS form with Create enabled only for this proof.
                $data->previewid = $proof['previewid'];
                $data->previewhash = $proof['previewhash'];
                $formcustom['previewid'] = $proof['previewid'];
                $formcustom['previewhash'] = $proof['previewhash'];
                $formcustom['previewready'] = true;
                $mform = new labdefence_schedule_form(null, $formcustom);
                $mform->set_data($data);
            }
        } catch (moodle_exception $e) {
            $result = ['error' => $e->getMessage()];
        }
    }

    echo $OUTPUT->header();
    echo html_writer::start_div('labdefence-labdefence labdefence-labdefence--coordinator labdefence-labdefence--wide labdefence-builder-page');
    // Keep schedule views compact: Moodle already provides the activity context and breadcrumbs.
    echo labdefence_schedule_nav($cmid, 'builder', $context);
    if ($result) {
        if (!empty($result['error'])) {
            echo $OUTPUT->notification($result['error'], 'error');
        } else {
            $a = (object)$result;
            $key = !empty($result['replayed']) ? 'schedulereplayedresult' : 'schedulecreatedresult';
            echo $OUTPUT->notification(get_string($key, 'labdefence', $a), 'success');
        }
    }
    if ($preview) {
        $a = (object)[
            'total' => $preview['summary']['total'],
            'create' => $preview['summary']['create'],
            'duplicates' => $preview['summary']['exactduplicates'],
            'conflicts' => $preview['summary']['conflicts'],
            'warnings' => $preview['summary']['calendarwarnings'],
            'blocked' => $preview['summary']['past'] + $preview['summary']['deadline'],
        ];
        echo $OUTPUT->notification(get_string('schedulepreviewsummary', 'labdefence', $a),
            !empty($preview['summary']['conflicts']) ? 'warning' : 'info');
        $problems = array_values(array_filter($preview['items'], static function(array $item): bool {
            return $item['status'] !== 'create' || !empty($item['calendarwarning']);
        }));
        if ($problems) {
            $table = new html_table();
            $table->head = [get_string('date'), get_string('scheduletrainer', 'labdefence'),
                get_string('schedulestatus', 'labdefence')];
            foreach (array_slice($problems, 0, 50) as $item) {
                $names = [];
                foreach ($item['trainerids'] as $tid) {
                    $names[] = $trainers[$tid] ?? ('#' . $tid);
                }
                $statuskey = 'schedulepreviewstatus' . $item['status'];
                $status = get_string($statuskey, 'labdefence');
                if (!empty($item['calendarwarning'])) {
                    $status .= ' + ' . get_string('schedulecalendarwarning', 'labdefence');
                }
                $table->data[] = [userdate($item['starttime']), s(implode(', ', $names)), s($status)];
            }
            echo $OUTPUT->heading(get_string('schedulepreviewproblems', 'labdefence'), 4);
            echo html_writer::table($table);
        }
    }
    echo html_writer::div('', '', ['id' => 'labdefence-schedule-ajax-result', 'hidden' => 'hidden']);
    echo html_writer::start_div('', ['id' => 'labdefence-schedule-builder']);
    $mform->display();
    echo html_writer::end_div();
    echo html_writer::end_div();
echo $OUTPUT->footer();
    exit;
}

if ($view === 'day') {
    $day = labdefence_schedule_parse_local_date($date, $tz);
    if ($day === null) {
        $day = new DateTimeImmutable('today', $tz);
    }

    // The teacher view keeps one operational day in the dense lane table, but the
    // surrounding navigation is a full week. This makes empty days understandable,
    // keeps trainer columns stable and provides a native calendar picker.
    $week = $day->modify('monday this week');
    $weekend = $week->modify('+7 days');
    $dayend = $day->modify('+1 day');
    $weekrows = schedule_query::get_range(
        $labdefence,
        $week->getTimestamp(),
        $weekend->getTimestamp(),
        $trainerid
    );
    $rows = array_values(array_filter($weekrows, static function(array $row) use ($day, $dayend): bool {
        $starttime = (int)$row['slot']->starttime;
        return $starttime >= $day->getTimestamp() && $starttime < $dayend->getTimestamp();
    }));

    $lanes = [];
    foreach ($weekrows as $row) {
        $hasambiguous = false;
        foreach ($row['appointments'] as $appointment) {
            if (empty($appointment['teacherapplicantid']) && count($row['trainers']) !== 1) {
                $hasambiguous = true;
                break;
            }
        }
        if ($canall && (empty($row['trainers']) || $hasambiguous)) {
            $lanes[0] = get_string('scheduleunassignedlane', 'labdefence');
        }
        foreach ($row['trainers'] as $trainer) {
            if (!$canall && (int)$trainer['id'] !== (int)$USER->id) {
                continue;
            }
            $lanes[(int)$trainer['id']] = $trainer['name'];
        }
    }
    if (!$lanes && !$canall) {
        $lanes[(int)$USER->id] = fullname($USER, true);
    }
    asort($lanes, SORT_NATURAL | SORT_FLAG_CASE);

    $weekcounts = [];
    for ($offset = 0; $offset < 7; $offset++) {
        $weekcounts[$week->modify('+' . $offset . ' days')->format('Y-m-d')] = 0;
    }
    foreach ($weekrows as $row) {
        $rowdate = (new DateTimeImmutable('@' . (int)$row['slot']->starttime))->setTimezone($tz)->format('Y-m-d');
        if (array_key_exists($rowdate, $weekcounts)) {
            $weekcounts[$rowdate]++;
        }
    }

    $cells = [];
    $times = [];
    foreach ($rows as $row) {
        $time = (new DateTimeImmutable('@' . (int)$row['slot']->starttime))->setTimezone($tz)->format('H:i');
        $times[$time] = true;
        $hasambiguous = false;
        foreach ($row['appointments'] as $appointment) {
            if (empty($appointment['teacherapplicantid']) && count($row['trainers']) !== 1) {
                $hasambiguous = true;
                break;
            }
        }
        if ($canall && (empty($row['trainers']) || $hasambiguous) && isset($lanes[0])) {
            $cells[$time][0][] = $row;
        }
        foreach ($row['trainers'] as $trainer) {
            $tid = (int)$trainer['id'];
            if (isset($lanes[$tid])) {
                $cells[$time][$tid][] = $row;
            }
        }
    }
    $times = array_keys($times);
    sort($times);

    echo $OUTPUT->header();
    echo html_writer::start_div('labdefence-labdefence labdefence-labdefence--coordinator labdefence-labdefence--wide');
    echo labdefence_schedule_nav($cmid, 'day', $context);

    $today = new DateTimeImmutable('today', $tz);
    $daybase = ['id' => $cmid, 'view' => 'day'];
    if ($trainerid > 0) {
        $daybase['trainerid'] = $trainerid;
    }

    $weeknav = html_writer::start_div('labdefence-teacher-week-toolbar');
    $weeknav .= html_writer::start_div('labdefence-teacher-week-actions');
    $weeknav .= html_writer::link(
        new moodle_url('/mod/labdefence/schedule.php', $daybase + ['date' => $day->modify('-7 days')->format('Y-m-d')]),
        '←',
        ['class' => 'labdefence-lab-button labdefence-lab-button--secondary labdefence-period-arrow',
         'aria-label' => get_string('schedulepreviousweek', 'labdefence')]
    );
    $weeknav .= html_writer::link(
        new moodle_url('/mod/labdefence/schedule.php', $daybase + ['date' => $today->format('Y-m-d')]),
        get_string('today'),
        ['class' => 'labdefence-lab-button labdefence-lab-button--secondary']
    );
    $weeknav .= html_writer::tag(
        'strong',
        s(userdate($week->getTimestamp(), '%d.%m') . '–' . userdate($week->modify('+6 days')->getTimestamp(), '%d.%m.%Y')),
        ['class' => 'labdefence-period-label']
    );
    $weeknav .= html_writer::link(
        new moodle_url('/mod/labdefence/schedule.php', $daybase + ['date' => $day->modify('+7 days')->format('Y-m-d')]),
        '→',
        ['class' => 'labdefence-lab-button labdefence-lab-button--secondary labdefence-period-arrow',
         'aria-label' => get_string('schedulenextweek', 'labdefence')]
    );
    $weeknav .= html_writer::end_div();

    $picker = html_writer::start_tag('form', [
        'method' => 'get',
        'action' => (new moodle_url('/mod/labdefence/schedule.php'))->out(false),
        'class' => 'labdefence-teacher-date-picker',
    ]);
    $picker .= html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'id', 'value' => $cmid]);
    $picker .= html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'view', 'value' => 'day']);
    if ($trainerid > 0) {
        $picker .= html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'trainerid', 'value' => $trainerid]);
    }
    $picker .= html_writer::tag('label', get_string('scheduledatepickeropen', 'labdefence'), [
        'for' => 'labdefence-teacher-date',
        'class' => 'sr-only',
    ]);
    $picker .= html_writer::empty_tag('input', [
        'type' => 'date',
        'id' => 'labdefence-teacher-date',
        'name' => 'date',
        'value' => $day->format('Y-m-d'),
        'class' => 'form-control labdefence-teacher-date-input',
    ]);
    $picker .= html_writer::tag('button',
        $OUTPUT->pix_icon('i/calendar', '') . s(get_string('schedulepickdate', 'labdefence')),
        ['type' => 'submit', 'class' => 'labdefence-lab-button labdefence-lab-button--secondary']);
    $picker .= html_writer::end_tag('form');
    $weeknav .= $picker;
    $weeknav .= html_writer::end_div();
    echo $weeknav;

    $strip = html_writer::start_div('labdefence-teacher-week-strip', [
        'role' => 'navigation',
        'aria-label' => get_string('scheduleweekpicker', 'labdefence'),
    ]);
    for ($offset = 0; $offset < 7; $offset++) {
        $stripday = $week->modify('+' . $offset . ' days');
        $stripdate = $stripday->format('Y-m-d');
        $count = $weekcounts[$stripdate] ?? 0;
        $weekday = userdate($stripday->getTimestamp(), '%a');
        $label = html_writer::span(s($weekday), 'labdefence-teacher-week-dayname')
            . html_writer::span(s($stripday->format('d.m')), 'labdefence-teacher-week-date')
            . html_writer::span(
                get_string('scheduleslotcountshort', 'labdefence', $count),
                'labdefence-teacher-week-count'
            );
        $classes = 'labdefence-teacher-week-day';
        if ($stripdate === $day->format('Y-m-d')) {
            $classes .= ' is-active';
        }
        if ($stripdate === $today->format('Y-m-d')) {
            $classes .= ' is-today';
        }
        $stripattrs = ['class' => $classes];
        if ($stripdate === $day->format('Y-m-d')) {
            $stripattrs['aria-current'] = 'date';
        }
        $strip .= html_writer::link(
            new moodle_url('/mod/labdefence/schedule.php', $daybase + ['date' => $stripdate]),
            $label,
            $stripattrs
        );
    }
    $strip .= html_writer::end_div();
    echo $strip;
    echo html_writer::div(get_string('scheduledayhelp', 'labdefence'), 'labdefence-lab-help mb-3');

    if ($canall) {
        $filter = html_writer::link(
            new moodle_url('/mod/labdefence/schedule.php', [
                'id' => $cmid, 'view' => 'day', 'date' => $day->format('Y-m-d'), 'trainerid' => (int)$USER->id,
            ]),
            get_string('labmyteacherfilter', 'labdefence'),
            ['class' => 'labdefence-lab-filter-chip' . ((int)$trainerid === (int)$USER->id ? ' is-active' : '')]
        );
        $filter .= html_writer::link(
            new moodle_url('/mod/labdefence/schedule.php', [
                'id' => $cmid, 'view' => 'day', 'date' => $day->format('Y-m-d'), 'trainerid' => 0,
            ]),
            get_string('laballteacherfilter', 'labdefence'),
            ['class' => 'labdefence-lab-filter-chip' . ((int)$trainerid === 0 ? ' is-active' : '')]
        );
        echo html_writer::div($filter, 'labdefence-schedule-lane-filter mb-3');
    }

    if (!$rows) {
        echo $OUTPUT->notification(get_string('scheduleemptyday', 'labdefence', userdate($day->getTimestamp(), '%d.%m.%Y')), 'info');
    } else {
        $table = new html_table();
        $table->attributes['class'] = 'generaltable labdefence-day-lanes';
        $table->head = array_merge([get_string('layout_time', 'labdefence')], array_map('s', array_values($lanes)));
        foreach ($times as $time) {
            $line = [s($time)];
            foreach ($lanes as $tid => $name) {
                $content = '';
                $cellrows = $cells[$time][$tid] ?? [];
                if (count($cellrows) > 1) {
                    $content .= html_writer::div(
                        get_string('scheduleoverlapwarning', 'labdefence', count($cellrows)),
                        'alert alert-warning py-1 px-2 mb-1 labdefence-schedule-overlap',
                        ['role' => 'status']
                    );
                }
                foreach ($cellrows as $row) {
                    $slotstart = (int)$row['slot']->starttime;
                    $displaydate = userdate($slotstart, '%d.%m.%Y');
                    $displaytime = userdate($slotstart, '%H:%M') . '–'
                        . userdate($slotstart + (int)$row['slot']->duration, '%H:%M');
                    $content .= labdefence_schedule_slot_card($row, $cmid, (int)$tid, false,
                        $displaydate, $displaytime);
                }
                $line[] = $content;
            }
            $table->data[] = $line;
        }
        echo html_writer::div(html_writer::table($table), 'labdefence-day-lanes-wrapper');
    }
    echo html_writer::end_div();
    echo $OUTPUT->footer();
    exit;
}

if ($view === 'agenda') {
    $perpage = 50;
    $agenda = schedule_query::get_agenda($labdefence, $page, $perpage, 0, 0, $trainerid);
    echo $OUTPUT->header();
    echo html_writer::start_div('labdefence-labdefence labdefence-labdefence--coordinator labdefence-labdefence--wide');
    echo labdefence_schedule_nav($cmid, 'agenda', $context);

    if ($bulkresult) {
        if (!empty($bulkresult['error'])) {
            echo $OUTPUT->notification($bulkresult['error'], 'error');
        } else {
            $affected = count($bulkresult['deleted'] ?? $bulkresult['updated'] ?? []);
            $skipped = count($bulkresult['occupied'] ?? []);
            $missing = count($bulkresult['missing'] ?? []);
            echo $OUTPUT->notification(get_string('schedulebulkresult', 'labdefence', (object)[
                'affected' => $affected,
                'skipped' => $skipped,
                'missing' => $missing,
            ]), 'success');
        }
    }
    if ($bulkpreview) {
        $freecount = count($bulkpreview['free']);
        $occupiedcount = count($bulkpreview['occupied']);
        $missingcount = count($bulkpreview['missing']);
        echo $OUTPUT->notification(get_string('schedulebulkpreview', 'labdefence', (object)[
            'free' => $freecount,
            'occupied' => $occupiedcount,
            'missing' => $missingcount,
        ]), $occupiedcount ? 'warning' : 'info');
        if ($freecount) {
            $confirmhtml = html_writer::start_tag('form', ['method' => 'post', 'class' => 'mb-3']);
            foreach ([
                'id' => $cmid,
                'view' => 'agenda',
                'trainerid' => $trainerid,
                'sesskey' => sesskey(),
                'bulkstage' => 'confirm',
                'bulkaction' => $bulkaction,
                'bulkresourceid' => $bulkresourceid,
                'bulkvisibility' => $bulkvisibility,
            ] as $name => $value) {
                $confirmhtml .= html_writer::empty_tag('input', [
                    'type' => 'hidden', 'name' => $name, 'value' => $value,
                ]);
            }
            foreach ($bulkslotids as $selectedslotid) {
                $confirmhtml .= html_writer::empty_tag('input', [
                    'type' => 'hidden', 'name' => 'slotids[]', 'value' => $selectedslotid,
                ]);
            }
            $confirmhtml .= html_writer::empty_tag('input', [
                'type' => 'submit', 'class' => 'btn btn-danger', 'value' => get_string('schedulebulkconfirm', 'labdefence'),
            ]);
            $confirmhtml .= html_writer::end_tag('form');
            echo $confirmhtml;
        }
    }

    if (!$agenda['rows']) {
        echo $OUTPUT->notification(get_string('scheduleempty', 'labdefence'), 'info');
    } else {
        $table = new html_table();
        $table->attributes['class'] = 'generaltable labdefence-schedule-agenda';
        $table->head = [get_string('date'), get_string('scheduletrainer', 'labdefence'),
            get_string('scheduleparticipants', 'labdefence'), get_string('schedulestatus', 'labdefence'),
            get_string('scheduleactions', 'labdefence')];
        if ($canbulk) {
            array_unshift($table->head, get_string('schedulebulkselect', 'labdefence'));
        }
        foreach ($agenda['rows'] as $row) {
            $slot = $row['slot'];
            $trainernames = array_column($row['trainers'], 'name');
            $participantlabels = [];
            foreach ($row['appointments'] as $app) {
                $label = $app['participant'];
                if ($app['labname'] !== '') {
                    $label .= ' · ' . ($app['labshortname'] ?: $app['labname']);
                }
                $participantlabels[] = s($label);
            }
            $actions = $row['appointments'] ? html_writer::link(
                new moodle_url('/mod/labdefence/slots_eval.php', ['id' => $cmid, 'slot' => (int)$slot->id]),
                get_string('scheduleevaluate', 'labdefence'), ['class' => 'btn btn-sm btn-secondary']) : '';
            $tablerow = [
                userdate((int)$slot->starttime),
                s(implode(', ', $trainernames)),
                $participantlabels ? implode(html_writer::empty_tag('br'), $participantlabels) : '—',
                s(get_string('schedule' . $row['status'], 'labdefence')),
                $actions,
            ];
            if ($canbulk) {
                array_unshift($tablerow, html_writer::empty_tag('input', [
                    'type' => 'checkbox', 'name' => 'slotids[]', 'value' => (int)$slot->id,
                    'aria-label' => get_string('schedulebulkselectslot', 'labdefence', userdate((int)$slot->starttime)),
                ]));
            }
            $table->data[] = $tablerow;
        }
        if ($canbulk) {
            echo html_writer::start_tag('form', ['method' => 'post', 'class' => 'labdefence-schedule-bulk-form']);
            foreach (['id' => $cmid, 'view' => 'agenda', 'trainerid' => $trainerid,
                'sesskey' => sesskey(), 'bulkstage' => 'preview'] as $name => $value) {
                echo html_writer::empty_tag('input', ['type' => 'hidden', 'name' => $name, 'value' => $value]);
            }
        }
        echo html_writer::table($table);
        if ($canbulk) {
            $bulkresources = [0 => get_string('choosedots')];
            foreach (meeting_resource_service::get_available($labdefence, (int)$USER->id) as $resource) {
                $bulkresources[(int)$resource->id] = format_string($resource->name);
            }
            echo html_writer::start_div('d-flex flex-wrap align-items-end mb-3 labdefence-schedule-bulk-controls');
            echo html_writer::tag('label', get_string('schedulebulkaction', 'labdefence') .
                html_writer::select([
                    'delete' => get_string('schedulebulkdelete', 'labdefence'),
                    'hide' => get_string('schedulebulkhide', 'labdefence'),
                    'show' => get_string('schedulebulkshow', 'labdefence'),
                    'resource' => get_string('schedulebulkapplyresource', 'labdefence'),
                    'visibility' => get_string('schedulebulkvisibility', 'labdefence'),
                ], 'bulkaction', '', false, ['class' => 'custom-select ml-2 mr-3']), ['class' => 'mr-3']);
            echo html_writer::tag('label', get_string('schedulemeetingresource', 'labdefence') .
                html_writer::select($bulkresources, 'bulkresourceid', 0, false, ['class' => 'custom-select ml-2 mr-3']),
                ['class' => 'mr-3']);
            echo html_writer::tag('label', get_string('scheduleparticipantvisibility', 'labdefence') .
                html_writer::select([
                    0 => get_string('visibility_all', 'labdefence'),
                    1 => get_string('visibility_anonymous', 'labdefence'),
                    2 => get_string('visibility_slot', 'labdefence'),
                ], 'bulkvisibility', isset($labdefence->visibility) ? (int)$labdefence->visibility : 2, false,
                    ['class' => 'custom-select ml-2 mr-3']), ['class' => 'mr-3']);
            echo html_writer::empty_tag('input', [
                'type' => 'submit', 'class' => 'btn btn-secondary', 'value' => get_string('schedulebulkpreviewbutton', 'labdefence'),
            ]);
            echo html_writer::end_div();
            echo html_writer::end_tag('form');
        }
        echo $OUTPUT->paging_bar($agenda['total'], $page, $perpage,
            new moodle_url('/mod/labdefence/schedule.php', ['id' => $cmid, 'view' => 'agenda', 'trainerid' => $trainerid]));
    }
    echo html_writer::end_div();
echo $OUTPUT->footer();
    exit;
}

// Default: compact week summary. It is deliberately range-scoped to one local week.
$week = labdefence_schedule_local_week($weekstart, $tz);
$weekend = $week->modify('+7 days');
$rows = schedule_query::get_range($labdefence, $week->getTimestamp(), $weekend->getTimestamp(), $trainerid);
$grid = [];
$times = [];
foreach ($rows as $row) {
    $dt = (new DateTimeImmutable('@' . (int)$row['slot']->starttime))->setTimezone($tz);
    $time = $dt->format('H:i');
    $daynum = (int)$dt->format('N');
    $times[$time] = true;
    $grid[$time][$daynum][] = $row;
}
$times = array_keys($times);
sort($times);

echo $OUTPUT->header();
    echo html_writer::start_div('labdefence-labdefence labdefence-labdefence--coordinator labdefence-labdefence--wide');
echo labdefence_schedule_nav($cmid, 'week', $context);
$prevweek = $week->modify('-7 days')->getTimestamp();
$nextweek = $week->modify('+7 days')->getTimestamp();
$currentweek = labdefence_schedule_local_week(0, $tz);
$weeknav = html_writer::link(
    new moodle_url('/mod/labdefence/schedule.php', ['id' => $cmid, 'view' => 'week', 'weekstart' => $prevweek]),
    '←',
    ['class' => 'labdefence-lab-button labdefence-lab-button--secondary labdefence-period-arrow',
     'aria-label' => get_string('labpreviousweek', 'labdefence')]
);
$weeknav .= html_writer::link(
    new moodle_url('/mod/labdefence/schedule.php', ['id' => $cmid, 'view' => 'week',
        'weekstart' => $currentweek->getTimestamp()]),
    get_string('today'),
    ['class' => 'labdefence-lab-button labdefence-lab-button--secondary']
);
$weeknav .= html_writer::tag('strong',
    s($week->format('d.m.Y') . ' – ' . $week->modify('+6 days')->format('d.m.Y')),
    ['class' => 'labdefence-period-label']
);
$weeknav .= html_writer::link(
    new moodle_url('/mod/labdefence/schedule.php', ['id' => $cmid, 'view' => 'week', 'weekstart' => $nextweek]),
    '→',
    ['class' => 'labdefence-lab-button labdefence-lab-button--secondary labdefence-period-arrow',
     'aria-label' => get_string('labnextweek', 'labdefence')]
);
echo html_writer::div($weeknav, 'labdefence-schedule-period-nav mb-3');
if (!$rows) {
    echo $OUTPUT->notification(get_string('scheduleempty', 'labdefence'), 'info');
} else {
    $table = new html_table();
    $table->attributes['class'] = 'generaltable labdefence-schedule-week';
    $head = [get_string('layout_time', 'labdefence')];
    for ($i = 0; $i < 7; $i++) {
        $day = $week->modify('+' . $i . ' days');
        $head[] = userdate($day->getTimestamp(), '%A') . html_writer::empty_tag('br') . s($day->format('d.m'));
    }
    $table->head = $head;
    foreach ($times as $time) {
        $line = [s($time)];
        for ($day = 1; $day <= 7; $day++) {
            $cellrows = $grid[$time][$day] ?? [];
            if (!$cellrows) {
                $line[] = '';
                continue;
            }

            // Week is an operational utilization overview, never a dump of parallel slot rows.
            // Count logical group bookings once even when the underlying group booking has one
            // physical appointment row per member.
            $capacity = 0;
            $occupied = 0;
            foreach ($cellrows as $cellrow) {
                $slotcapacity = labdefence_get_effective_slot_capacity($cellrow['slot'], (int)($cellrow['persistenttrainercount'] ?? 0));
                $capacity += max(1, (int)$slotcapacity);
                $logical = [];
                foreach ($cellrow['appointments'] as $app) {
                    $key = !empty($app['groupid']) ? 'g:' . (int)$app['groupid'] : 'u:' . (int)$app['userid'];
                    $logical[$key] = true;
                }
                $slotoccupied = count($logical);
                $occupied += $slotoccupied;
            }
            $capacity = max($capacity, 1);
            $occupied = min($occupied, $capacity);
            $percent = (int)round(($occupied / $capacity) * 100);
            $stateclass = $percent >= 100 ? 'is-full' : ($percent >= 70 ? 'is-warning' : 'is-normal');
            $summary = get_string('scheduleutilization', 'labdefence', (object)[
                'occupied' => $occupied,
                'capacity' => $capacity,
            ]);
            $freeplaces = max(0, $capacity - $occupied);
            $secondary = get_string('schedulefreeslots', 'labdefence', $freeplaces);
            $bar = html_writer::div('', 'labdefence-schedule-utilization-bar-fill ' . $stateclass,
                ['style' => 'width:' . $percent . '%']);
            $body = html_writer::div(s($summary), 'labdefence-schedule-utilization-label')
                . html_writer::div($bar, 'labdefence-schedule-utilization-bar', [
                    'role' => 'progressbar', 'aria-valuemin' => '0', 'aria-valuemax' => '100',
                    'aria-valuenow' => $percent, 'aria-label' => $summary,
                ])
                . html_writer::div(s($secondary), 'labdefence-schedule-utilization-secondary');
            $first = reset($cellrows);
            $celldate = (new DateTimeImmutable('@' . (int)$first['slot']->starttime))->setTimezone($tz)->format('Y-m-d');
            $line[] = html_writer::link(
                new moodle_url('/mod/labdefence/schedule.php', ['id' => $cmid, 'view' => 'day', 'date' => $celldate]),
                $body,
                ['class' => 'labdefence-schedule-utilization-cell ' . $stateclass,
                 'aria-label' => $summary . '. ' . $secondary]
            );
        }
        $table->data[] = $line;
    }
    echo html_writer::div(html_writer::table($table), 'labdefence-schedule-week-wrapper');
}
echo html_writer::end_div();
echo $OUTPUT->footer();
