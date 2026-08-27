<?php
// This file is part of mod_labdefence for Moodle - http://moodle.org/.

require_once(__DIR__ . '/../../config.php');
require_once(__DIR__ . '/locallib.php');

$cmid = required_param('id', PARAM_INT);
$labitemid = required_param('labitemid', PARAM_INT);
$userid = optional_param('userid', 0, PARAM_INT);
$groupid = optional_param('groupid', 0, PARAM_INT);
$slotid = optional_param('slot', 0, PARAM_INT);
$mode = optional_param('mode', 0, PARAM_INT);
$confirm = optional_param('confirm', 0, PARAM_BOOL);

$cm = get_coursemodule_from_id('labdefence', $cmid, 0, false, MUST_EXIST);
$course = $DB->get_record('course', ['id' => $cm->course], '*', MUST_EXIST);
$labdefence = $DB->get_record('labdefence', ['id' => $cm->instance], '*', MUST_EXIST);
$context = context_module::instance($cmid);

require_login($course, true, $cm);
require_capability('mod/labdefence:evalslots', $context);

if (!labdefence_labdefence_enabled($labdefence)) {
    throw new moodle_exception('labdefencemodedisabled', 'labdefence');
}
\mod_labdefence\local\labitem_manager::validate_for_labdefence((int)$labdefence->id, $labitemid, false);
if (($userid > 0) === ($groupid > 0)) {
    throw new invalid_parameter_exception('Exactly one user or group subject is required');
}
if (!has_capability('mod/labdefence:viewalltrainerlanes', $context, $USER, false)) {
    if ($slotid <= 0) {
        throw new moodle_exception('evaluationlaneaccessdenied', 'labdefence');
    }
    labdefence_get_owned_slot_or_fail($slotid, (int)$labdefence->id);
    $params = [
        'slotid' => $slotid,
        'labdefenceid' => (int)$labdefence->id,
        'labitemid' => $labitemid,
    ];
    if ($userid > 0) {
        $subjectwhere = 'a.userid = :subjectuserid';
        $params['subjectuserid'] = $userid;
    } else {
        $subjectwhere = 'a.groupid = :subjectgroupid';
        $params['subjectgroupid'] = $groupid;
    }
    $appointments = $DB->get_records_sql(
        "SELECT a.*
           FROM {labdefence_slot_appointments} a
           JOIN {labdefence_slots} s ON s.id = a.slotid
          WHERE a.slotid = :slotid AND s.labdefenceid = :labdefenceid
            AND {$subjectwhere}
       ORDER BY a.id ASC",
        $params
    );
    if (!$appointments) {
        throw new moodle_exception('evaluationlaneaccessdenied', 'labdefence');
    }
    if ($groupid > 0) {
        $grouplabitemid = labdefence_labdefence_assert_logical_group_integrity($appointments, true);
        if ((int)$grouplabitemid !== (int)$labitemid) {
            throw new moodle_exception('labgroupintegrityerror', 'labdefence');
        }
    } else {
        $appointment = reset($appointments);
        if ((int)$appointment->labitemid !== (int)$labitemid) {
            throw new moodle_exception('evaluationlaneaccessdenied', 'labdefence');
        }
    }
    labdefence_assert_evaluation_lane_access($labdefence, reset($appointments), $context, (int)$USER->id);
}
if (!labdefence_labdefence_has_graded_lab((int)$labdefence->id, $labitemid,
        $groupid ? null : $userid, $groupid ?: null)) {
    throw new moodle_exception('labreopenfailed', 'labdefence');
}

$returnparams = ['id' => $cmid, 'mode' => $mode];
if ($slotid > 0) {
    $returnparams['slot'] = $slotid;
}
$returnurl = new moodle_url('/mod/labdefence/slots_eval.php', $returnparams);

if (!$confirm || !data_submitted()) {
    $PAGE->set_url(new moodle_url('/mod/labdefence/labreopen.php', [
        'id' => $cmid,
        'labitemid' => $labitemid,
        'userid' => $userid,
        'groupid' => $groupid,
        'slot' => $slotid,
        'mode' => $mode,
    ]));
    $PAGE->set_context($context);
    $PAGE->set_title(get_string('labreopen', 'labdefence'));
    $PAGE->set_heading(format_string($course->fullname));
    echo $OUTPUT->header();
    echo $OUTPUT->heading(get_string('labreopen', 'labdefence'));
    echo $OUTPUT->notification(get_string('labreopenconfirm', 'labdefence'), 'warning');
    $form = html_writer::start_tag('form', [
        'method' => 'post',
        'action' => (new moodle_url('/mod/labdefence/labreopen.php'))->out(false),
        'class' => 'mb-3',
    ]);
    foreach ([
        'id' => $cmid,
        'labitemid' => $labitemid,
        'userid' => $userid,
        'groupid' => $groupid,
        'slot' => $slotid,
        'mode' => $mode,
        'confirm' => 1,
        'sesskey' => sesskey(),
    ] as $fieldname => $fieldvalue) {
        $form .= html_writer::empty_tag('input', [
            'type' => 'hidden', 'name' => $fieldname, 'value' => $fieldvalue,
        ]);
    }
    $form .= html_writer::tag('button', get_string('continue'), [
        'type' => 'submit', 'class' => 'btn btn-primary mr-2',
    ]);
    $form .= html_writer::link($returnurl, get_string('cancel'), ['class' => 'btn btn-secondary']);
    $form .= html_writer::end_tag('form');
    echo $form;
    echo $OUTPUT->footer();
    exit;
}

require_sesskey();
labdefence_labdefence_allow_redefence((int)$labdefence->id, $labitemid,
    $groupid ? null : $userid, $groupid ?: null, (int)$USER->id);
redirect($returnurl, get_string('labreopened', 'labdefence'), null,
    \core\output\notification::NOTIFY_SUCCESS);
