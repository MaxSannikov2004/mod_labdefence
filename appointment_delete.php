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
 * appointment_delete.php
 *
 * @package   mod_labdefence
 * @author    Andreas Hruska (andreas.hruska@tuwien.ac.at)
 * @author    Katarzyna Potocka (katarzyna.potocka@tuwien.ac.at)
 * @author    Thomas Niedermaier (thomas.niedermaier@meduniwien.ac.at)
 * @author    Andreas Windbichler
 * @author    Ivan Šakić
 * @copyright 2014 Academic Moodle Cooperation {@link http://www.academic-moodle-cooperation.org}
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require_once(dirname(dirname(dirname(__FILE__))) . '/config.php');
require_once(__DIR__ . '/constants.php');
require_once(dirname(__FILE__) . '/locallib.php');
require_once(dirname(__FILE__) . '/appointment_delete_form.php');
require_once(dirname(__FILE__) . '/view_lib.php');

$appid = optional_param('appid', null, PARAM_INT);
$id = optional_param('id', null, PARAM_INT);

list($cm, $course, $labdefence, $context) = labdefence_get_course_module_data();

require_login($course, false, $cm);

require_capability('mod/labdefence:deleteappointments', $context);

$appointment = labdefence_get_owned_appointment_or_fail((int)$appid, (int)$labdefence->id);
$slotid = (int)$appointment->slotid;
if (!labdefence_user_can_manage_slot($slotid, $context, (int)$labdefence->id)) {
    throw new moodle_exception('nopermissions', 'error', '', 'delete foreign labdefence appointments');
}

$redirecturl = new moodle_url('/mod/labdefence/view.php');
$redirecturl->param('id', $cm->id);
$redirecturl->param('mode', '3');

$url = new moodle_url('/mod/labdefence/appointment_delete.php', array('id' => $id, 'appid' => $appid));
$PAGE->set_url($url);

$params['limitedwidth'] = labdefence_get_limitedwidth();

$mform = new labdefence_delete_appointment_form(null, array('id' => $cm->id, 'appid' => $appid));

if ($data = $mform->get_data()) {
    $infoboxmessage = "";
    if ($labdefence->isgrouplabdefence == LABDEFENCE_GROUPMODE_EXISTINGGROUPS) {
        $app = labdefence_get_owned_appointment_or_fail((int)$data->appid, (int)$labdefence->id);
        if (labdefence_delete_appointment_group($app->slotid, $app->groupid)) {
            $event = \mod_labdefence\event\appointment_deleted::create(
                array(
                    'objectid' => $cm->id,
                    'context' => $context,
                )
            );
            $groupname = labdefence_fetch_groupname($app->groupid);
            $infoboxmessage .= $OUTPUT->notification(get_string('message_info_appointment_deleted_group', 'labdefence'),
                'success');
        } else {
            $infoboxmessage .= $OUTPUT->notification(get_string('message_info_appointment_not_deleted', 'labdefence'),
                'error');
        }
    } else {
        labdefence_get_owned_appointment_or_fail((int)$data->appid, (int)$labdefence->id);
        if (labdefence_delete_appointment($data->appid)) {
            $event = \mod_labdefence\event\appointment_deleted::create(
                array(
                    'objectid' => $cm->id,
                    'context' => $context,
                )
            );
            $infoboxmessage .= $OUTPUT->notification(get_string('message_info_appointment_deleted', 'labdefence'),
                'success');
            $redirecturl->param('messages[]', 'message_info_appointment_deleted');
        } else {
            $infoboxmessage .= $OUTPUT->notification(get_string('message_info_appointment_not_deleted', 'labdefence'),
                'error');
        }
    }
    $event->trigger();
    $SESSION->infoboxmessage = $infoboxmessage;
    redirect($redirecturl);
} else if ($mform->is_cancelled()) {
    redirect($redirecturl);
} else {
    labdefence_display_form($mform, get_string('title_delete_appointment', 'labdefence'));
}
