<?php
// This file is part of mod_labdefence for Moodle - http://moodle.org/
//
// It is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.
//
// It is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with Moodle.  If not, see <http://www.gnu.org/licenses/>.

/**
 * slot_assign.php
 *
 * @package   mod_labdefence
 * @author    Thomas Niedermaier (thomas.niedermaier@meduniwien.ac.at)
 * @author    Andreas Hruska (andreas.hruska@tuwien.ac.at)
 * @author    Katarzyna Potocka (katarzyna.potocka@tuwien.ac.at)
 * @copyright 2014 Academic Moodle Cooperation {@link http://www.academic-moodle-cooperation.org}
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require_once(dirname(dirname(dirname(__FILE__))) . '/config.php');
require_once(dirname(__FILE__) . '/locallib.php');
require_once(dirname(__FILE__) . '/view_lib.php');

list($cm, $course, $labdefence, $context) = labdefence_get_course_module_data();

require_login($course, false, $cm);

require_capability('mod/labdefence:assignslots', $context);

$mode = required_param('mode', PARAM_INT);
$slotid = required_param('slot', PARAM_INT);
$assignid = required_param('assignid', PARAM_INT);

if (strtoupper($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    throw new moodle_exception('invalidrequest');
}
require_sesskey();

// This binds the mutable request to the actual labdefence_slots row.
$slotrecord = labdefence_get_owned_slot_or_fail($slotid, (int)$labdefence->id);

$url = new moodle_url('/mod/labdefence/slot_assign.php');
$url->param('id', $cm->id);
$url->param('mode', $mode);
$url->param('slot', $slotid);
$url->param('sesskey', sesskey());
$url->param('assignid', $assignid);

$PAGE->set_url($url);
$PAGE->set_pagelayout('standard');
$PAGE->set_title($labdefence->name);
$PAGE->set_heading($course->fullname);

$params['limitedwidth'] = labdefence_get_limitedwidth();

$redirecturl = new moodle_url('/mod/labdefence/view.php', array('id' => $cm->id, 'mode' => 3));

$groupid = null;
$participantid = null;
if ((int)$labdefence->isgrouplabdefence === LABDEFENCE_GROUPMODE_EXISTINGGROUPS) {
    $groupsql = 'SELECT g.id
                   FROM {groups} g';
    $groupparams = array('groupid' => $assignid, 'courseid' => $course->id);
    if (!empty($cm->groupingid)) {
        $groupsql .= ' JOIN {groupings_groups} gg ON gg.groupid = g.id
                       WHERE gg.groupingid = :groupingid AND g.id = :groupid AND g.courseid = :courseid';
        $groupparams['groupingid'] = (int)$cm->groupingid;
    } else {
        $groupsql .= ' WHERE g.id = :groupid AND g.courseid = :courseid';
    }
    if (!$DB->get_record_sql($groupsql, $groupparams)) {
        throw new moodle_exception('invalidassignmenttarget', 'labdefence');
    }
    $members = labdefence_get_active_group_register_members($context, (int)$assignid);
    if (!$members) {
        throw new moodle_exception('invalidassignmenttarget', 'labdefence');
    }
    $groupid = $assignid;
} else {
    $participant = core_user::get_user($assignid);
    if (!$participant || !is_enrolled($context, $participant, 'mod/labdefence:register', true)) {
        throw new moodle_exception('invalidassignmenttarget', 'labdefence');
    }
    $participantid = $assignid;
}

// A manager is not automatically a mentor. Store the current user only when the
// current labdefence_slots row explicitly lists that user as a trainer.
$trainers = labdefence_get_slot_trainers((int)$slotrecord->id);
$teacherapplicantid = in_array((int)$USER->id, array_map('intval', is_array($trainers) ? $trainers : array()), true)
    ? (int)$USER->id : null;
$moved = labdefence_move_appointment_to_slot($slotid, $groupid ?: 0, $participantid ?: 0, $teacherapplicantid);
if (!$moved) {
    throw new moodle_exception('invalidassignmenttarget', 'labdefence');
}

$data = new stdClass();
$data->selectedslot = $slotid;

if (labdefence_is_group_mode()) {
    $data->group = $groupid;
    $data->participant = false;
} else {
    $data->participant = $participantid;
    $data->group = false;
}

$SESSION->infoboxmessage = $OUTPUT->notification(
    get_string('assignsuccess', 'labdefence'), 'success'
);

$newurl = $redirecturl->out();

$event = \mod_labdefence\event\appointment_assigned::create(
    array(
        'objectid' => $PAGE->cm->id,
        'context' => $PAGE->context,
    )
);
$event->trigger();

redirect($newurl);

throw new \coding_exception('If you see this, something went wrong!');

die;
