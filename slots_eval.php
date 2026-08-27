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
 * @author    Andreas Hruska (andreas.hruska@tuwien.ac.at)
 * @author    Katarzyna Potocka (katarzyna.potocka@tuwien.ac.at)
 * @author    Thomas Niedermaier (thomas.niedermaier@meduniwien.ac.at)
 * @author    Ivan Šakić
 * @copyright 2014 Academic Moodle Cooperation {@link http://www.academic-moodle-cooperation.org}
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require_once(dirname(dirname(dirname(__FILE__))) . '/config.php');
require_once(dirname(__FILE__) . '/locallib.php');
require_once(dirname(__FILE__) . '/view_action_form_eval.php');
require_once(dirname(__FILE__) . '/view_lib.php');

$mode = optional_param('mode', null, PARAM_INT);
$action = optional_param('action', null, PARAM_ALPHANUMEXT);
$slot = optional_param('slot', null, PARAM_INT);
$slots = labdefence_get_param_slots();

list($cm, $course, $labdefence, $context, $redirecturl) = labdefence_slotpages_header();

$params['limitedwidth'] = labdefence_get_limitedwidth();

require_login($course, false, $cm);

$logurl = 'view_action.php?id=' . $cm->id . '&mode=' . $mode . '&action=' . $action;

require_capability('mod/labdefence:evalslots', $context);

if (!is_null($slot)) {
    $slots = array($slot);
}

if ($slots) {
    $slots = labdefence_assert_owned_slots_or_fail($slots, (int)$labdefence->id);
    if (labdefence_labdefence_enabled($labdefence)) {
        foreach ($slots as $evaluationslotid) {
            labdefence_assert_evaluation_slot_access($labdefence, (int)$evaluationslotid, $context);
        }
    }
}

if (!$slots) {
    $SESSION->infoboxmessage = $OUTPUT->notification(get_string('message_warning_no_slots_selected', 'labdefence'),
        'error');
    redirect($redirecturl);
}

$slots = labdefence_sortout_hiddenslots($slots);

if (count($slots) == 0) {
    $SESSION->infoboxmessage = $OUTPUT->notification(get_string('message_warning_no_visible_slots_selected',
        'labdefence'), 'error');
    redirect($redirecturl);
}
$mform = new labdefence_evaluate_slots_form(null, array('id' => $cm->id, 'mode' => $mode, 'slots' => $slots));

if ($data = $mform->get_data()) {
    $data->slots = labdefence_assert_owned_slots_or_fail((array)$data->slots, (int)$labdefence->id);
    $slotids = labdefence_evaluate_slots($data, $labdefence);

    $a = new stdClass();
    $a->count = count($slotids);
    if ($a->count == 1) {
        $SESSION->infoboxmessage = $OUTPUT->notification(get_string('message_info_slots_evaluated_sg',
            'labdefence', $a), 'success');
    } else {
        $SESSION->infoboxmessage = $OUTPUT->notification(get_string('message_info_slots_evaluated_pl',
            'labdefence', $a), 'success');
    }

    $redirecturl->param('slots', implode(',', array_values($slotids)));
    $newurl = $redirecturl->out();
    if (labdefence_labdefence_enabled($labdefence) && !empty($data->saveandnext) && $slotids) {
        $next = \mod_labdefence\local\evaluation_stream::find_next_after_ids(
            $labdefence,
            array_keys((array)$data->apps),
            \core_date::get_user_timezone()
        );
        if ($next) {
            $newurl = (new moodle_url('/mod/labdefence/slots_eval.php', [
                'id' => (int)$cm->id,
                'mode' => $mode,
                'slot' => (int)$next->slotid,
            ]))->out(false);
        }
    }

    $event = \mod_labdefence\event\appointment_evaluated::create(
        array(
            'objectid' => $PAGE->cm->id,
            'context' => $PAGE->context,
        )
    );
    $event->trigger();

    redirect($newurl);
} else if ($mform->is_cancelled()) {
    redirect($redirecturl);
} else {
    labdefence_display_form($mform, get_string('title_eval', 'labdefence'));
}
throw new \coding_exception('If you see this, something went wrong with edit action!');

die;
