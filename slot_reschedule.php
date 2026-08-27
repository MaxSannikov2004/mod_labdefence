<?php
// This file is part of mod_labdefence for Moodle - http://moodle.org/.

/**
 * Move one Lab Defence slot in time without recreating its appointments.
 *
 * @package mod_labdefence
 */

require_once(dirname(dirname(dirname(__FILE__))) . '/config.php');
require_once(dirname(__FILE__) . '/locallib.php');
require_once(dirname(__FILE__) . '/view_lib.php');
require_once(dirname(__FILE__) . '/view_action_form_reschedule.php');

list($cm, $course, $labdefence, $context) = labdefence_get_course_module_data();

require_login($course, false, $cm);
require_capability('mod/labdefence:editslots', $context);

$mode = optional_param('mode', 1, PARAM_INT);
$slotid = required_param('slot', PARAM_INT);

$slot = labdefence_get_owned_slot_or_fail($slotid, (int)$labdefence->id);
if (!labdefence_user_can_manage_slot((int)$slotid, $context, (int)$labdefence->id)) {
    throw new moodle_exception('nopermissions', 'error', '', 'edit foreign labdefence slots');
}

$url = new moodle_url('/mod/labdefence/slot_reschedule.php', array('id' => $cm->id, 'slot' => $slotid, 'mode' => $mode));
$PAGE->set_url($url);
$PAGE->set_pagelayout('standard');
$PAGE->set_title($labdefence->name);
$PAGE->set_heading($course->fullname);

$redirecturl = new moodle_url('/mod/labdefence/view.php', array('id' => $cm->id, 'mode' => $mode, 'slots' => $slotid));

$mform = new labdefence_reschedule_slot_form(null, array('id' => $cm->id, 'mode' => $mode, 'slot' => $slotid));
if ($mform->is_cancelled()) {
    redirect($redirecturl);
} else if ($data = $mform->get_data()) {
    require_sesskey();
    $schedulelock = !empty($labdefence->labdefencemode)
        ? labdefence_acquire_schedule_mutation_lock((int)$labdefence->id) : null;
    try {
        labdefence_reschedule_slot((int)$slotid, (int)$data->starttime, (int)$data->duration,
            (int)$labdefence->id, (int)$cm->id);
    } finally {
        labdefence_release_schedule_mutation_lock($schedulelock);
    }

    $SESSION->infoboxmessage = $OUTPUT->notification(get_string('reschedule_success', 'labdefence'), 'success');

    $event = \mod_labdefence\event\slot_updated::create(array(
        'objectid' => $PAGE->cm->id,
        'context' => $PAGE->context,
    ));
    $event->trigger();

    redirect($redirecturl);
} else {
    labdefence_display_form($mform, get_string('reschedule_slot', 'labdefence'));
}

throw new \coding_exception('If you see this, something went wrong with reschedule action!');
