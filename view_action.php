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
 * @author    Andreas Windbichler
 * @author    Ivan Šakić
 * @copyright 2014 Academic Moodle Cooperation {@link http://www.academic-moodle-cooperation.org}
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

define('LABDEFENCE_ACTION_REGISTER', 'register');
define('LABDEFENCE_ACTION_UNREGISTER', 'unregister');
define('LABDEFENCE_ACTION_REREGISTER', 'reregister');
define('LABDEFENCE_ACTION_COMMENT', 'comment');
define('LABDEFENCE_ACTION_QUEUE', 'queue');
define('LABDEFENCE_ACTION_UNQUEUE', 'unqueue');

require_once(dirname(dirname(dirname(__FILE__))) . '/config.php');
require_once(dirname(__FILE__) . '/view_lib.php');
require_once(dirname(__FILE__) . '/view_action_form_comment.php');
require_once(dirname(__FILE__) . '/view_action_form_print.php');
require_once($CFG->dirroot . '/mod/labdefence/classes/event/queue_added.php');
require_once($CFG->dirroot . '/mod/labdefence/classes/event/queue_removed.php');

list($cm, $course, $labdefence, $context) = labdefence_get_course_module_data();

require_login($course, false, $cm);
require_sesskey();

$mode = optional_param('mode', null, PARAM_INT);
$layout = optional_param('layout', 'list', PARAM_ALPHA);
$weekstart = optional_param('weekstart', 0, PARAM_INT);
$action = optional_param('action', null, PARAM_ALPHA);
$bulkaction = optional_param('bulkaction', null, PARAM_ALPHA);
$user = optional_param('user', null, PARAM_INT);
$slot = optional_param('slot', null, PARAM_INT);
$teacherapplicantid = optional_param('teacherapplicantid', 0, PARAM_INT);
$labitemid = optional_param('labitemid', 0, PARAM_INT);
$sourceappointmentid = optional_param('sourceappointmentid', 0, PARAM_INT);
$comment = optional_param('comment', '', PARAM_TEXT);
$slots = labdefence_get_param_slots();
$app = optional_param('app', null, PARAM_INT);
$tsort = optional_param('tsort', null, PARAM_ALPHA);

$url = new moodle_url('/mod/labdefence/view_action.php');
$url->param('id', $cm->id);
$url->param('mode', $mode);
$url->param('layout', $layout);
if (!empty($weekstart)) {
    $url->param('weekstart', (int)$weekstart);
}
$url->param('action', $action);
$url->param('sesskey', sesskey());

$PAGE->set_url($url);
$PAGE->set_pagelayout('standard');
$PAGE->set_title($labdefence->name);
$PAGE->set_heading($course->fullname);

$labdefenceconfig = get_config('labdefence');
if (isset($labdefenceconfig->limitedwidth) && $labdefenceconfig->limitedwidth == 1) {
    $PAGE->add_body_class('limitedwidth');
    $params['limitedwidth'] = true;
} else {
    $params['limitedwidth'] = false;
}

$redirecturl = new moodle_url(
    '/mod/labdefence/view.php',
    array('id' => $cm->id, 'mode' => $mode, 'action' => $action, 'layout' => $layout, 'weekstart' => $weekstart)
);

// Bulk actions slot list.
if ($bulkaction) {
    if (!$slots) { // No slots selected.
        // If an action is chosen but no slots were selected: redirect with message.
        $SESSION->infoboxmessage = $OUTPUT->notification(get_string('message_warning_no_slots_selected', 'labdefence'),
            'error');
    } else { // If bulkaction and slots.
        $slotids = implode(',', array_values($slots));

        $labdefenceexpired = isset($labdefence->duedate) && $labdefence->duedate - time() < 0;
        switch($bulkaction) {
            case 'edit':
                require_capability('mod/labdefence:editslots', $context);
                $redirecturl = new moodle_url('/mod/labdefence/slots_edit.php',
                    array('id' => $cm->id, 'mode' => $mode, 'slots' => $slotids));
            break;
            case 'delete':
                require_capability('mod/labdefence:deleteslots', $context);
                $redirecturl = new moodle_url('/mod/labdefence/slots_delete.php',
                    array('id' => $cm->id, 'mode' => $mode, 'slots' => $slotids));
            break;
            case 'print':
                require_capability('mod/labdefence:printslots', $context);
                $redirecturl = new moodle_url('/mod/labdefence/slots_print.php',
                    array('id' => $cm->id, 'mode' => $mode, 'slots' => $slotids));
            break;
            case 'eval':
                require_capability('mod/labdefence:evalslots', $context);
                $redirecturl = new moodle_url('/mod/labdefence/slots_eval.php',
                    array('id' => $cm->id, 'mode' => $mode, 'slots' => $slotids));
        }
    }
    redirect($redirecturl);
}

// ACTIONS.

// Table ownership first. The request id is not an authorization boundary.
$slotrecord = null;
if ($slot) {
    $slotrecord = labdefence_get_owned_slot_or_fail((int)$slot, (int)$labdefence->id);
}

// Check if allowed. Fires also in case the page is reloaded after an error whereas the action has been processed.
if (!$slotrecord || !labdefence_participants_action_allowed($action, $slot, $labdefence, $context)) {
    $SESSION->infoboxmessage = $OUTPUT->notification(get_string('message_error_action_notallowed',
        'labdefence'), 'error');
    redirect($redirecturl);
}

// Groupmode or not. Existing-course-group actions are rejected when a user
// belongs to zero or multiple groups in the configured grouping. This avoids
// silently acting for whichever group happened to sort first.
$group = labdefence_fetch_my_group();
$groupid = $group ? (int)$group->id : 0;
if ($labdefence->isgrouplabdefence == LABDEFENCE_GROUPMODE_EXISTINGGROUPS && !$groupid) {
    $SESSION->infoboxmessage = $OUTPUT->notification(get_string('ambiguousgroupmembership', 'labdefence'), 'error');
    redirect($redirecturl);
}
if ($groupid && !labdefence_activity_group_representative_allowed((int)$labdefence->id, $groupid, (int)$USER->id, true)) {
    $SESSION->infoboxmessage = $OUTPUT->notification(get_string('grouprepresentativeonly', 'labdefence'), 'error');
    redirect($redirecturl);
}

// Early UX validation only. labdefence_register_appointment() repeats the
// authoritative validation under the logical user/group lock.
if (labdefence_labdefence_enabled($labdefence) &&
        ($action === LABDEFENCE_ACTION_REGISTER || $action === LABDEFENCE_ACTION_QUEUE)) {
    if ($labitemid <= 0) {
        $SESSION->infoboxmessage = $OUTPUT->notification(get_string('labitemrequired', 'labdefence'), 'error');
        redirect($redirecturl);
    }
    try {
        \mod_labdefence\local\labitem_manager::validate_for_labdefence(
            (int)$labdefence->id, (int)$labitemid, true
        );
    } catch (Throwable $e) {
        $SESSION->infoboxmessage = $OUTPUT->notification(get_string('labiteminvalid', 'labdefence'), 'error');
        redirect($redirecturl);
    }
}

switch($action) {
    case LABDEFENCE_ACTION_REGISTER:
        require_capability('mod/labdefence:register', $context);
        $mentor = labdefence_resolve_slot_mentor($slotrecord, $cm, (int)$USER->id,
            $teacherapplicantid ? (int)$teacherapplicantid : null, true);
        if (!$mentor['ok']) {
            $SESSION->infoboxmessage = $OUTPUT->notification(get_string($mentor['error'], 'labdefence'), 'error');
            redirect($redirecturl);
        }
        $taid = $mentor['mentorid'];
        $failure = null;
        if ($success = labdefence_register_appointment($slot, $groupid, 0, false, $taid, false, false, null, null, $failure,
                $labitemid ?: null)) {
            if (has_capability('mod/labdefence:comment', $context)) {
                labdefence_update_appointment_comment($slot, $groupid, $comment);
            }
            if ($groupid) {
                $SESSION->infoboxmessage = $OUTPUT->notification(get_string('message_info_registered_group',
                    'labdefence'), 'success');
            } else {
                $SESSION->infoboxmessage = $OUTPUT->notification(get_string('message_info_registered',
                    'labdefence'), 'success');
            }
            $event = \mod_labdefence\event\appointment_added::create(
                array('objectid' => $PAGE->cm->id, 'context' => $PAGE->context)
            );
            $event->trigger();
            // Outbound notifications were removed in R23.8.17.
        } else { // No success.
            $messagekey = labdefence_registration_failure_message_key($failure, (bool)$groupid);
            $SESSION->infoboxmessage = $OUTPUT->notification(get_string($messagekey, 'labdefence'), 'error');
        }
        break;
    case LABDEFENCE_ACTION_QUEUE:
        require_capability('mod/labdefence:register', $context);
        if (labdefence_labdefence_enabled($labdefence)) {
            $SESSION->infoboxmessage = $OUTPUT->notification(
                get_string('labqueuedisabled', 'labdefence'), 'error');
            redirect($redirecturl);
        }
        $mentor = labdefence_resolve_slot_mentor($slotrecord, $cm, (int)$USER->id,
            $teacherapplicantid ? (int)$teacherapplicantid : null, true);
        if (!$mentor['ok']) {
            $SESSION->infoboxmessage = $OUTPUT->notification(get_string($mentor['error'], 'labdefence'), 'error');
            redirect($redirecturl);
        }
        $taid = $mentor['mentorid'];
        $failure = null;
        if ($success = labdefence_register_appointment($slot, $groupid, 0, false, $taid, false, false, null, null, $failure,
                $labitemid ?: null)) {
            if (has_capability('mod/labdefence:comment', $context)) {
                labdefence_update_appointment_comment($slot, $groupid, $comment);
            }
            if ($groupid) {
                $SESSION->infoboxmessage = $OUTPUT->notification(get_string('message_info_queued_group',
                    'labdefence'), 'success');
            } else {
                $SESSION->infoboxmessage = $OUTPUT->notification(get_string('message_info_queued',
                    'labdefence'), 'success');
            }
            $event = \mod_labdefence\event\queue_added::create(
                array('objectid' => $PAGE->cm->id, 'context' => $PAGE->context)
            );
            $event->trigger();
        } else { // No success.
            $messagekey = labdefence_registration_failure_message_key($failure, (bool)$groupid);
            $SESSION->infoboxmessage = $OUTPUT->notification(get_string($messagekey, 'labdefence'), 'error');
        }
        break;
    case LABDEFENCE_ACTION_UNREGISTER:
        require_capability('mod/labdefence:unregister', $context);
        if ($success = labdefence_unregister_appointment($slot, $groupid, $labdefence->id)) {
            if ($groupid) {
                $SESSION->infoboxmessage = $OUTPUT->notification(get_string('message_info_unregistered_group',
                    'labdefence'), 'success');
            } else {
                $SESSION->infoboxmessage = $OUTPUT->notification(get_string('message_info_unregistered',
                    'labdefence'), 'success');
            }
            $event = \mod_labdefence\event\appointment_removed::create(
                array('objectid' => $PAGE->cm->id, 'context' => $PAGE->context)
            );
            $event->trigger();
            // Outbound notifications were removed in R23.8.17.
        } else { // No success.
            $SESSION->infoboxmessage = $OUTPUT->notification(get_string('message_error_unknown_unregister',
                'labdefence'), 'error');
        }
        break;
    case LABDEFENCE_ACTION_UNQUEUE:
        require_capability('mod/labdefence:unregister', $context);
        if ($success = labdefence_delete_from_queue($slot, $USER->id, $groupid)) {
            if ($groupid) {
                $SESSION->infoboxmessage = $OUTPUT->notification(get_string('message_info_unqueued_group',
                    'labdefence'), 'success');
            } else {
                $SESSION->infoboxmessage = $OUTPUT->notification(get_string('message_info_unqueued',
                    'labdefence'), 'success');
            }
            $event = \mod_labdefence\event\queue_removed::create(
                array('objectid' => $PAGE->cm->id, 'context' => $PAGE->context)
            );
            $event->trigger();
        } else { // No success.
                $SESSION->infoboxmessage = $OUTPUT->notification(get_string('message_error_unknown_unqueue',
                    'labdefence'), 'error');
        }
        break;
    case LABDEFENCE_ACTION_REREGISTER:
        require_capability('mod/labdefence:register', $context);
        require_capability('mod/labdefence:unregister', $context);
        // Validate before the old appointment is removed. In an existing-course-group
        // workflow, resolve group restrictions from an enrolled group member rather
        // than from a manager acting on the group's behalf. The lower-level function
        // repeats this validation at its write boundary as defence in depth.
        $mentorvalidationuserid = (int)$USER->id;
        if ($labdefence->isgrouplabdefence == LABDEFENCE_GROUPMODE_EXISTINGGROUPS && $groupid) {
            $groupmembers = get_enrolled_users($context, 'mod/labdefence:register', (int)$groupid,
                'u.id', null, 0, 0, true);
            if (!$groupmembers) {
                $SESSION->infoboxmessage = $OUTPUT->notification(get_string('message_error_mentor_not_allowed', 'labdefence'),
                    'error');
                redirect($redirecturl);
            }
            $mentorvalidationuserid = (int)reset($groupmembers)->id;
        }
        $mentor = labdefence_resolve_slot_mentor($slotrecord, $cm, $mentorvalidationuserid,
            $teacherapplicantid ? (int)$teacherapplicantid : null, true);
        if (!$mentor['ok']) {
            $SESSION->infoboxmessage = $OUTPUT->notification(get_string($mentor['error'], 'labdefence'), 'error');
            redirect($redirecturl);
        }
        $taid = $mentor['mentorid'];
        if ($success = labdefence_reregister_appointment($slot, $groupid, $taid, $sourceappointmentid)) {
            if (has_capability('mod/labdefence:comment', $context)) {
                labdefence_update_appointment_comment($slot, $groupid, $comment);
            }
            if ($groupid) {
                $SESSION->infoboxmessage = $OUTPUT->notification(get_string('message_info_reregistered_group',
                    'labdefence'), 'success');
            } else {
                $SESSION->infoboxmessage = $OUTPUT->notification(get_string('message_info_reregistered',
                    'labdefence'), 'success');
            }
            $event = \mod_labdefence\event\appointment_removed::create(
                array('objectid' => $PAGE->cm->id, 'context' => $PAGE->context)
            );
            $event->trigger();
            $event = \mod_labdefence\event\appointment_added::create(
                array('objectid' => $PAGE->cm->id, 'context' => $PAGE->context)
            );
            $event->trigger();
            // Outbound notifications were removed in R23.8.17.
        } else { // No success.
            if (labdefence_is_group_mode()) {
                $SESSION->infoboxmessage = $OUTPUT->notification(get_string('message_error_slot_full_group',
                    'labdefence'), 'error');
            } else {
                $SESSION->infoboxmessage = $OUTPUT->notification(get_string('message_error_slot_full_single',
                    'labdefence'), 'error');
            }
        }
        break;
    case LABDEFENCE_ACTION_COMMENT:
        require_capability('mod/labdefence:comment', $context);
        if (labdefence_update_appointment_comment($slot, $groupid, $comment, true)) {
            $SESSION->infoboxmessage = $OUTPUT->notification(get_string('message_info_comment_saved', 'labdefence'), 'success');
        } else {
            $SESSION->infoboxmessage = $OUTPUT->notification(get_string('message_error_comment_save', 'labdefence'), 'error');
        }
        break;
    default: // No valid action.
        $SESSION->infoboxmessage = "";
}

redirect($redirecturl);

/**
 * Checks if the participant is allowed and able to process the given action on the given slot.
 *
 * @param string $action   Participant's action like register, unregister, etc...
 * @param object $slot     The slot to which the action is applied.
 * @param object $labdefence
 * @param object $context
 * @return boolean        Whether this action is allowed or possible for the participant or not
 * @throws dml_exception
 * @throws coding_exception
 */
function labdefence_participants_action_allowed($action, $slot, $labdefence, $context) {
    global $DB, $USER;

    if (!$DB->record_exists('labdefence_slots', array('id' => $slot, 'labdefenceid' => (int)$labdefence->id))) {
        return false;
    }
    $slotx = new labdefence_slot($slot);
    $rightreg = has_capability('mod/labdefence:register', $context, null, false);
    $rightunreg = has_capability('mod/labdefence:unregister', $context, null, false);
    $userslot = labdefence_get_slot_user_appointment($slotx) ? true : false;
    $slotexpired = $slotx->is_past_due() || $slotx->is_past_deadline();
    $instancedisabled = $slotx->labdefence_unavailable() || $slotx->labdefence_expired();
    $slotfull = $slotx->is_full();
    $notavailable = $instancedisabled || !$slotx->labdefence_groupmode_user_has_access() || $slotx->is_evaluated();
    if ($labdefence->isgrouplabdefence == LABDEFENCE_GROUPMODE_EXISTINGGROUPS) {
        $alreadyinqueue = $slotx->is_group_in_queue();
        $group = labdefence_fetch_user_group($USER->id, $labdefence->id);
        if (!$group) {
            return false;
        }
        $bookingpolicy = labdefence_subject_booking_policy($labdefence, null, (int)$group->id);
        $lefttobook = $bookingpolicy['lefttobook'];
        $hasactiveappointment = $bookingpolicy['hasactiveappointment'];
        $dailylimitreached = labdefence_userslotsdailylimitreached($labdefence, 0, (int)$group->id);
    } else {
        $alreadyinqueue = $slotx->is_user_in_queue($USER->id);
        $bookingpolicy = labdefence_subject_booking_policy($labdefence, (int)$USER->id, null);
        $lefttobook = $bookingpolicy['lefttobook'];
        $hasactiveappointment = $bookingpolicy['hasactiveappointment'];
        $dailylimitreached = labdefence_userslotsdailylimitreached($labdefence, (int)$USER->id, 0);
    }
    $hasactiveappointment = $hasactiveappointment ?? false;
    $queueable = $labdefence->queue && !$alreadyinqueue && !$notavailable;

    // Allow saving a comment for an existing booking.
    if ($action === LABDEFENCE_ACTION_COMMENT) {
        $cancomment = has_capability('mod/labdefence:comment', $context, null, false);
        $userslot = labdefence_get_slot_user_appointment($slotx) ? true : false;
        return $cancomment && $userslot && !$slotx->is_evaluated();
    }
    if ($userslot) {
        $allowedaction = LABDEFENCE_ACTION_UNREGISTER;
        $notavailable |= !$rightunreg || $slotexpired || $slotx->is_evaluated();
    } else if (!$slotfull) {
        $notavailable |= !$rightreg || $slotexpired;
        if ($lefttobook) {
            $allowedaction = LABDEFENCE_ACTION_REGISTER;
            // A direct registration is refused at the write boundary too.
            // Reregister atomically replaces existing rows and is not an
            // additional daily booking.
            $notavailable |= $dailylimitreached;
        } else if ($hasactiveappointment) {
            $allowedaction = LABDEFENCE_ACTION_REREGISTER;
        }
    } else if ($slotfull) {
        if ($queueable) {
            $allowedaction = LABDEFENCE_ACTION_QUEUE;
            $notavailable |= !$rightreg || $slotexpired || !$lefttobook;
        }
    }
    if ($alreadyinqueue) {
        $allowedaction = LABDEFENCE_ACTION_UNQUEUE;
        $notavailable |= !$rightunreg || $slotexpired;
    }
    return ($allowedaction == $action) && !$notavailable;
}
