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
 * view_action.php
 *
 * @package   mod_labdefence
 * @author    Andreas Windbichler
 * @author    Andreas Hruska (andreas.hruska@tuwien.ac.at)
 * @author    Katarzyna Potocka (katarzyna.potocka@tuwien.ac.at)
 * @copyright 2014 Academic Moodle Cooperation {@link http://www.academic-moodle-cooperation.org}
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require_once(dirname(dirname(dirname(__FILE__))) . '/config.php');
require_once(dirname(__FILE__) . '/locallib.php');
require_once(dirname(__FILE__) . '/view_action_form_comment.php');
require_once(dirname(__FILE__) . '/view_lib.php');

list($cm, $course, $labdefence, $context) = labdefence_get_course_module_data();

require_login($course, false, $cm);

$slot = optional_param('slot', null, PARAM_INT);

$url = new moodle_url('/mod/labdefence/comment_edit.php');
$url->param('id', $cm->id);

$PAGE->set_url($url);
$PAGE->set_pagelayout('standard');
$PAGE->set_title($labdefence->name);
$PAGE->set_heading($course->fullname);

$params['limitedwidth'] = labdefence_get_limitedwidth();

$redirecturl = new moodle_url('/mod/labdefence/view.php', array('id' => $cm->id));

$logurl = new moodle_url('/mod/labdefence/comment_edit.php', array('id' => $cm->id));

require_capability('mod/labdefence:comment', $context);

// labdefence_slots.labdefenceid is the activity boundary for this request.
$slotrecord = labdefence_get_owned_slot_or_fail((int)$slot, (int)$labdefence->id);

$mform = new labdefence_comment_slot_form(null, array('id' => $cm->id, 'slot' => $slotrecord->id));

if (($data = $mform->get_data()) && confirm_sesskey()) {
    $app = $DB->get_record('labdefence_slot_appointments', array(
        'slotid' => (int)$slotrecord->id,
        'userid' => (int)$USER->id,
    ), '*', MUST_EXIST);
    $app = labdefence_get_owned_appointment_or_fail((int)$app->id, (int)$labdefence->id);
    if (!empty($app->groupid)) {
        labdefence_require_group_representative((int)$app->slotid, (int)$app->groupid, (int)$USER->id);
    }
    if ((int)$app->userid !== (int)$USER->id) {
        throw new moodle_exception('invalidappointment', 'labdefence');
    }

    labdefence_update_comments($app->id, $data->comments, (int)$labdefence->id, (int)$USER->id);

    $event = \mod_labdefence\event\appointment_commented::create(
        array(
            'objectid' => $PAGE->cm->id,
            'context' => $PAGE->context,
        )
    );
    $event->trigger();

    redirect($redirecturl);
} else if ($mform->is_cancelled()) {
    redirect($redirecturl);
} else {
    labdefence_display_form($mform, get_string('title_comment', 'labdefence'));
}
