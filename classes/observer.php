<?php
// This file is part of Moodle - http://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.
//
// Moodle is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with Moodle.  If not, see <http://www.gnu.org/licenses/>.

/**
 * Event observers used in labdefence.
 *
 * @package    mod_labdefence
 * @author Simeon Naydenov (moninaydenov@gmail.com)
 * @author Thomas Niedermaier (thomas.niedermaier@meduniwien.ac.at)
 * @copyright 2022 Academic Moodle Cooperation {@link https://www.academic-moodle-cooperation.org/}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use mod_grouptool\event\registration_created;
use mod_grouptool\event\registration_deleted;

defined('MOODLE_INTERNAL') || die();

/**
 * Event observer for mod_labdefence.
 */
class mod_labdefence_observer {

    /**
     * Triggered via user_enrolment_deleted event.
     *
     * @param \core\event\user_enrolment_deleted $event
     */
    public static function user_enrolment_deleted(/*\core\event\user_enrolment_deleted*/ $event) {
        global $DB;
        require_once(__DIR__ . '/../locallib.php');

        // NOTE: this has to be as fast as possible.
        // Get user enrolment info from event.
        $cp = (object)$event->other['userenrolment'];
        if ($cp->lastenrol) {
            if (!$labdefences = $DB->get_records('labdefence', array('course' => $cp->courseid))) {
                return;
            }
            list($labdefenceselect, $params) = $DB->get_in_or_equal(array_keys($labdefences), SQL_PARAMS_NAMED);

            // Handle queues.
            foreach ($labdefences as $labdefence) {
                labdefence_delete_user_from_any_queue($labdefence->id, $cp->userid);
            }

            // Handle slots.
            if ($slots = $DB->get_records_select('labdefence_slots', 'labdefenceid ' . $labdefenceselect, $params)) {
                list($slotselect, $slotparams) = $DB->get_in_or_equal(array_keys($slots), SQL_PARAMS_NAMED);
                $slotparams['userid'] = $cp->userid;

                $slotappointments = $DB->get_records_select('labdefence_slot_appointments',
                    'userid = :userid AND slotid ' . $slotselect, $slotparams);

                foreach ($slotappointments as $slotappointment) {
                    $slot = $slots[$slotappointment->slotid];
                    $labdefence = $labdefences[$slot->labdefenceid];
                    $success = labdefence_unregister_single_appointment($slot->id, $cp->userid, $labdefence);
                    if ($success) {
                        if ($labdefence->queue == '1') {
                            if ($labdefence->isgrouplabdefence != LABDEFENCE_GROUPMODE_EXISTINGGROUPS) {
                                $promotion = labdefence_promote_next_queue_entry((int)$slot->id);
                                $next = $promotion['entry'];
                                if ($promotion['status'] === 'booked' && $next) {
                                    $booked = labdefence_count_bookedslots($labdefence->id, $next->userid, null);
                                    if (labdefence_multiplebookings_status($booked, $labdefence->id)
                                        == LABDEFENCE_USERSLOTS_MAX_REACHED) {
                                        labdefence_delete_user_from_any_queue($labdefence->id, $next->userid, null);
                                    }
                                }
                            }
                        }
                    }
                }
            }
        }
    }

    /**
     * group_member_added
     *
     * @param \core\event\group_member_added $event Event object containing useful data
     * @return bool true if success
     * @throws \coding_exception
     * @throws \dml_exception
     */
    public static function group_member_added(\core\event\group_member_added $event) {
        global $DB;

        $groupid = $event->objectid;
        $userid = $event->relateduserid;

        $params = array('groupid' => $groupid, 'groupmode' => LABDEFENCE_GROUPMODE_EXISTINGGROUPS);
        if ($groupapps = $DB->get_records_sql(
            'SELECT DISTINCT a.id, a.slotid, a.applicantid, a.teacherapplicantid, s.labdefenceid
            FROM {labdefence_slot_appointments} a
            INNER JOIN {labdefence_slots} s ON a.slotid = s.id
            INNER JOIN {labdefence} o ON o.id = s.labdefenceid
            WHERE a.groupid = :groupid AND o.isgrouplabdefence = :groupmode
            AND o.synchronizegroupmembers = 1
            ORDER BY a.slotid ASC', $params
        )) {
                require_once(__DIR__ . '/../locallib.php');
            $slotid = 0;
            foreach ($groupapps as $groupapp) {
                if ($groupapp->slotid != $slotid) {
                    // Keep group synchronisation in the same activity/group
                    // critical section as booking and representative changes.
                    $entitylock = labdefence_acquire_activity_booking_lock((int)$groupapp->labdefenceid, 0, (int)$groupid);
                    $appointmentadded = false;
                    $transaction = $DB->start_delegated_transaction();
                    try {
                        labdefence_lock_slot_for_booking((int)$groupapp->slotid, (int)$groupapp->labdefenceid);
                        // The event only proves that Moodle added the account to
                        // the group. Do not create an Lab Defence appointment until
                        // the user is actively enrolled in this module context and
                        // currently has the same register capability required by a
                        // normal group booking.
                        $cm = get_coursemodule_from_instance('labdefence', (int)$groupapp->labdefenceid,
                            0, false, IGNORE_MISSING);
                        if (!$cm) {
                            $transaction->allow_commit();
                            continue;
                        }
                        $context = \context_module::instance((int)$cm->id);
                        if (!is_enrolled($context, $userid, 'mod/labdefence:register', true)
                                || !has_capability('mod/labdefence:register', $context, $userid)) {
                            $transaction->allow_commit();
                            // All rows for this group/slot represent the same
                            // logical synchronization target. Mark it handled
                            // so an ineligible account cannot cause needless
                            // repeated checks through duplicate member rows.
                            $slotid = (int)$groupapp->slotid;
                            continue;
                        }
                        if (!$DB->get_field('labdefence_slot_appointments', 'id', ['slotid' => $groupapp->slotid,
                            'userid' => $userid])) {
                            $labdefence = $DB->get_record('labdefence', ['id' => (int)$groupapp->labdefenceid],
                                '*', MUST_EXIST);
                            $labitemid = null;
                            $labvariantid = null;
                            if (labdefence_labdefence_enabled($labdefence)) {
                                $canonicalrows = $DB->get_records('labdefence_slot_appointments', [
                                    'slotid' => (int)$groupapp->slotid,
                                    'groupid' => (int)$groupid,
                                ]);
                                $labitemid = labdefence_labdefence_consistent_labitemid($canonicalrows, true);
                                $labvariantid = labdefence_labdefence_consistent_labvariantid($canonicalrows, false);
                            }
                            $appointmentadded = (bool)labdefence_register_single_appointment($groupapp->slotid, $userid,
                                $groupapp->applicantid, $groupid, $groupapp->teacherapplicantid,
                                false, null, $groupapp->labdefenceid, $entitylock, false, $labitemid, $labvariantid
                            );
                        }
                        $transaction->allow_commit();
                    } catch (\Throwable $e) {
                        $transaction->rollback($e);
                        throw $e;
                    } finally {
                        labdefence_release_activity_booking_lock($entitylock);
                    }
                    if ($appointmentadded) {
                        // The newly inserted participant event is current, but
                        // participant events already owned by this group were
                        // rendered before the new row existed. Rebuild the whole
                        // persisted group scope after commit for a consistent list.
                        labdefence_refresh_group_participant_calendar_events((int)$groupapp->labdefenceid,
                            (int)$groupapp->slotid, (int)$groupid);
                    }
                    if (!empty($groupapp->teacherapplicantid)) {
                        labdefence_refresh_selected_mentor_calendar_event((int)$groupapp->labdefenceid,
                            (int)$groupapp->slotid, (int)$groupapp->teacherapplicantid, (int)$groupid);
                    }
                    $slotid = $groupapp->slotid;
                }
            }
        }

        return true;
    }

    /**
     * group_remove_member_handler
     * event:       groups_member_removed
     * schedule:    instant
     *
     * @param \core\event\group_member_removed $event Event object containing useful data
     * @return bool true if success
     * @throws \coding_exception
     * @throws \dml_exception
     * @throws \moodle_exception
     */
    public static function group_member_removed(\core\event\group_member_removed $event) {
        global $DB;

        $groupid = $event->objectid;
        $userid = $event->relateduserid;

        $params = array('groupid' => $groupid, 'userid' => $userid, 'groupmode' => LABDEFENCE_GROUPMODE_EXISTINGGROUPS);
        if ($apps = $DB->get_records_sql(
            'SELECT DISTINCT a.id
            FROM {labdefence_slot_appointments} a
            INNER JOIN {labdefence_slots} s ON a.slotid = s.id
            INNER JOIN {labdefence} o ON o.id = s.labdefenceid
            WHERE a.groupid = :groupid AND a.userid = :userid AND o.isgrouplabdefence = :groupmode
            AND o.synchronizegroupmembers = 1', $params
        )) {
                require_once(__DIR__ . '/../locallib.php');
            foreach ($apps as $app) {
                labdefence_delete_appointment($app->id);
            }
        }

        return true;
    }

}
