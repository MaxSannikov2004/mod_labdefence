<?php
// This file is part of Moodle - http://moodle.org/.

require_once(__DIR__ . '/../../config.php');
require_once(__DIR__ . '/constants.php');
require_once(__DIR__ . '/locallib.php');
require_once(__DIR__ . '/view_lib.php');
require_once(__DIR__ . '/labbook_form.php');

$id = required_param('id', PARAM_INT);
$slotid = required_param('slot', PARAM_INT);
$action = required_param('action', PARAM_ALPHA);
$mode = optional_param('mode', LABDEFENCE_TAB_STUDENT_VIEW, PARAM_INT);
$layout = optional_param('layout', 'list', PARAM_ALPHA);
$weekstart = optional_param('weekstart', 0, PARAM_INT);

if (!in_array($action, ['register', 'queue'], true)) {
    throw new invalid_parameter_exception('Unsupported Lab Defence booking action');
}

list($cm, $course, $labdefence, $context) = labdefence_get_course_module_data($id);
require_login($course, false, $cm);
require_capability('mod/labdefence:register', $context);
if (!labdefence_labdefence_enabled($labdefence)) {
    redirect(new moodle_url('/mod/labdefence/view.php', ['id' => $cm->id, 'mode' => $mode, 'layout' => $layout]));
}
if ($action === 'queue') {
    redirect(new moodle_url('/mod/labdefence/view.php', [
        'id' => $cm->id, 'mode' => $mode, 'layout' => $layout, 'weekstart' => $weekstart,
    ]), get_string('labqueuedisabled', 'labdefence'), null, \core\output\notification::NOTIFY_ERROR);
}
$slot = labdefence_get_owned_slot_or_fail($slotid, (int)$labdefence->id);
if (!labdefence_participants_action_allowed($action, $slotid, $labdefence, $context)) {
    throw new required_capability_exception($context, 'mod/labdefence:register', 'nopermissions', '');
}

$groupid = 0;
$mentoruserid = (int)$USER->id;
if ((int)$labdefence->isgrouplabdefence === LABDEFENCE_GROUPMODE_EXISTINGGROUPS) {
    $group = labdefence_fetch_user_group($USER->id, $labdefence->id);
    if (!$group) {
        throw new moodle_exception('ambiguousgroupmembership', 'labdefence');
    }
    $groupid = (int)$group->id;
    $members = labdefence_get_active_group_register_members($context, $groupid);
    if (!$members) {
        throw new moodle_exception('message_error_group_members_missing', 'labdefence');
    }
    $mentoruserid = (int)reset($members)->id;
}

$labitems = labdefence_labdefence_get_available_labitems(
    $labdefence,
    $groupid ? null : (int)$USER->id,
    $groupid ?: null
);
if (!$labitems) {
    redirect(new moodle_url('/mod/labdefence/view.php', ['id' => $cm->id, 'mode' => $mode, 'layout' => $layout]),
        get_string('labconfigurefirst', 'labdefence'), null, \core\output\notification::NOTIFY_ERROR);
}

$mentorids = labdefence_get_slot_mentor_candidates($slot, $cm, $mentoruserid);
$mentors = [];
if ($mentorids) {
    list($insql, $params) = $DB->get_in_or_equal($mentorids, SQL_PARAMS_NAMED);
    $mentors = array_values($DB->get_records_select('user', 'id ' . $insql, $params,
        'lastname, firstname', 'id, firstname, lastname'));
}

$PAGE->set_url(new moodle_url('/mod/labdefence/labbook.php', [
    'id' => $cm->id, 'slot' => $slotid, 'action' => $action, 'mode' => $mode,
    'layout' => $layout, 'weekstart' => $weekstart,
]));
$PAGE->set_context($context);
$PAGE->set_title($labdefence->name);
$PAGE->set_heading($course->fullname);

$form = new labdefence_labbook_form(new moodle_url('/mod/labdefence/view_action.php'), [
    'id' => $cm->id,
    'mode' => $mode,
    'layout' => $layout,
    'weekstart' => $weekstart,
    'action' => $action,
    'slot' => $slotid,
    'labitems' => $labitems,
    'mentors' => $mentors,
]);

if ($form->is_cancelled()) {
    redirect(new moodle_url('/mod/labdefence/view.php', [
        'id' => $cm->id, 'mode' => $mode, 'layout' => $layout, 'weekstart' => $weekstart,
    ]));
}

echo $OUTPUT->header();
echo $OUTPUT->heading(get_string('labitem', 'labdefence'));
$form->display();
echo $OUTPUT->footer();
