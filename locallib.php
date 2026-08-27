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
 * locallib.php
 *
 * @package   mod_labdefence
 * @author    Thomas Niedermaier (thomas.niedermaier@meduniwien.ac.at)
 * @author    Andreas Hruska (andreas.hruska@tuwien.ac.at)
 * @author    Katarzyna Potocka (katarzyna.potocka@tuwien.ac.at)
 * @author    Andreas Windbichler
 * @author    Ivan Šakić
 * @copyright 2014 Academic Moodle Cooperation {@link http://www.academic-moodle-cooperation.org}
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

require_once(dirname(__FILE__) . '/lib.php');

/**
 * Gets a slot only when the row belongs to the current Lab Defence activity.
 *
 * labdefence_slots.labdefenceid is the authoritative ownership boundary. Never
 * infer ownership from an id received in the request or from a related record.
 *
 * @param int $slotid
 * @param int $labdefenceid
 * @return stdClass
 * @throws moodle_exception
 */
function labdefence_get_owned_slot_or_fail(int $slotid, int $labdefenceid): stdClass {
    global $DB;

    $slot = $DB->get_record('labdefence_slots', array('id' => $slotid), '*', MUST_EXIST);
    if ((int)$slot->labdefenceid !== $labdefenceid) {
        throw new moodle_exception('invalidslot', 'labdefence');
    }

    return $slot;
}

/**
 * Verifies each selected slot against labdefence_slots.labdefenceid.
 *
 * @param int[] $slotids
 * @param int $labdefenceid
 * @return int[] Normalized slot IDs.
 */
function labdefence_assert_owned_slots_or_fail(array $slotids, int $labdefenceid): array {
    $ownedslotids = array();
    foreach ($slotids as $slotid) {
        $slotid = (int)$slotid;
        if ($slotid <= 0) {
            throw new moodle_exception('invalidslot', 'labdefence');
        }
        labdefence_get_owned_slot_or_fail($slotid, $labdefenceid);
        $ownedslotids[] = $slotid;
    }

    return array_values(array_unique($ownedslotids));
}

/**
 * Gets an appointment only when its slot belongs to the current Lab Defence activity.
 *
 * @param int $appointmentid
 * @param int $labdefenceid
 * @return stdClass
 * @throws moodle_exception
 */
/**
 * Serializes booking changes for one or more labdefence_slots rows.
 *
 * Moodle DML intentionally has no portable SELECT ... FOR UPDATE API. Updating
 * the dedicated bookinglock column acquires the database row lock in every
 * supported Moodle database while the caller's delegated transaction is open.
 * The slot table remains the authoritative concurrency boundary.
 *
 * @param int $slotid
 * @param int|null $labdefenceid
 * @return stdClass Fresh locked slot row.
 */
function labdefence_lock_slot_for_booking(int $slotid, ?int $labdefenceid = null): stdClass {
    global $DB;

    $slot = labdefence_get_owned_slot_or_fail($slotid, $labdefenceid ?? (int)$DB->get_field(
        'labdefence_slots', 'labdefenceid', array('id' => $slotid), MUST_EXIST));
    $DB->execute('UPDATE {labdefence_slots}
                     SET bookinglock = bookinglock + 1
                   WHERE id = :slotid', array('slotid' => (int)$slot->id));
    return labdefence_get_owned_slot_or_fail((int)$slot->id, (int)$slot->labdefenceid);
}

/**
 * Locks slots in a deterministic order to avoid reregister deadlocks.
 * Caller must have opened a delegated transaction first.
 *
 * @param int[] $slotids
 * @param int|null $labdefenceid
 * @return stdClass[]
 */
function labdefence_lock_slots_for_booking(array $slotids, ?int $labdefenceid = null): array {
    $slotids = array_values(array_unique(array_filter(array_map('intval', $slotids))));
    sort($slotids, SORT_NUMERIC);
    $locked = array();
    foreach ($slotids as $slotid) {
        $locked[$slotid] = labdefence_lock_slot_for_booking($slotid, $labdefenceid);
    }
    return $locked;
}

/**
 * Acquires a Moodle Lock API resource for the logical booking subject in one
 * Lab Defence activity. Slot-row locks protect capacity in a particular slot;
 * this second lock protects a participant's or existing-course group's state
 * across every slot in the activity.
 *
 * The resource name contains only stable numeric identifiers, so it is safe
 * for all Moodle lock backends. Callers must release the returned lock after
 * the delegated database transaction has committed or rolled back.
 *
 * @param int $labdefenceid
 * @param int $userid
 * @param int $groupid
 * @return \core\lock\lock
 * @throws moodle_exception
 */
function labdefence_acquire_activity_booking_lock(int $labdefenceid, int $userid = 0, int $groupid = 0) {
    $subjecttype = $groupid > 0 ? 'group' : 'user';
    $subjectid = $groupid > 0 ? $groupid : $userid;
    if ($labdefenceid <= 0 || $subjectid <= 0) {
        throw new \coding_exception('Lab Defence activity booking locks require a positive labdefence and subject ID.');
    }

    $factory = \core\lock\lock_config::get_lock_factory('mod_labdefence_booking');
    if (!$factory) {
        throw new moodle_exception('bookinglockunavailable', 'labdefence');
    }
    $lock = $factory->get_lock('labdefence:' . $labdefenceid . ':' . $subjecttype . ':' . $subjectid, 30);
    if (!$lock) {
        throw new moodle_exception('bookinglocktimeout', 'labdefence');
    }
    return $lock;
}

/**
 * Releases a lock obtained from labdefence_acquire_activity_booking_lock().
 * Keeping this helper untyped avoids coupling this plugin to a concrete lock
 * backend implementation.
 *
 * @param object|null $lock
 * @return void
 */
function labdefence_release_activity_booking_lock($lock): void {
    if ($lock) {
        $lock->release();
    }
}

/**
 * Serializes structural schedule mutations for one Lab Defence activity.
 *
 * The R23 visual builder and bulk services use the same lock resource. Classic
 * add/edit/reschedule/import entry points take this lock in Lab Defence Mode so
 * a concurrent legacy schedule mutation cannot slip between builder preview and
 * commit and create a same-trainer overlap. Booking capacity is still protected
 * by the existing slot-row and logical subject locks.
 *
 * @param int $labdefenceid
 * @return \core\lock\lock
 * @throws moodle_exception
 */
function labdefence_acquire_schedule_mutation_lock(int $labdefenceid) {
    if ($labdefenceid <= 0) {
        throw new \coding_exception('Lab Defence schedule locks require a positive labdefence ID.');
    }
    $factory = \core\lock\lock_config::get_lock_factory('mod_labdefence_schedule');
    if (!$factory) {
        throw new moodle_exception('schedulelockfailed', 'labdefence');
    }
    $lock = $factory->get_lock('schedule:' . $labdefenceid, 30);
    if (!$lock) {
        throw new moodle_exception('schedulelockfailed', 'labdefence');
    }
    return $lock;
}

/**
 * Release a structural schedule mutation lock.
 *
 * @param object|null $lock
 * @return void
 */
function labdefence_release_schedule_mutation_lock($lock): void {
    if ($lock) {
        $lock->release();
    }
}

/**
 * Acquires a calendar lifecycle lock for all event ownership changes of one
 * mentor in one slot. The lock is intentionally separate from the booking
 * subject lock: bookings serialize a user/group across slots, whereas calendar
 * ownership serializes a mentor across all selected-mentor scopes in this slot.
 *
 * Always acquire this mentor lock before a narrower scope lock. That ordering
 * avoids deadlocks during persistent <-> external trainer transitions, which
 * can touch more than one group scope.
 *
 * @param int $labdefenceid
 * @param int $slotid
 * @param int $trainerid
 * @return \core\lock\lock
 * @throws moodle_exception
 */
function labdefence_acquire_calendar_mentor_lock(int $labdefenceid, int $slotid, int $trainerid) {
    if ($labdefenceid <= 0 || $slotid <= 0 || $trainerid <= 0) {
        throw new \coding_exception('Lab Defence calendar mentor locks require positive labdefence, slot and trainer IDs.');
    }
    $factory = \core\lock\lock_config::get_lock_factory('mod_labdefence_calendar');
    if (!$factory) {
        throw new moodle_exception('bookinglockunavailable', 'labdefence');
    }
    $resource = 'labdefence:' . $labdefenceid . ':calendar:' . $slotid . ':trainer:' . $trainerid;
    $lock = $factory->get_lock($resource, 30);
    if (!$lock) {
        throw new moodle_exception('bookinglocktimeout', 'labdefence');
    }
    return $lock;
}

/**
 * Acquires a scope lock for one appointment-owned selected-mentor calendar
 * event. A scope is exactly (labdefence, slot, Moodle group, selected mentor).
 * The caller must already hold labdefence_acquire_calendar_mentor_lock() for
 * the same labdefence/slot/trainer.
 *
 * This lock is taken before reading anchor rows so two observer/cron requests
 * cannot both observe an empty teacherapplicanteventid and create duplicate
 * events. It is kept until the event DML and anchor updates commit.
 *
 * @param int $labdefenceid
 * @param int $slotid
 * @param int $groupid Use 0 for an individual-booking scope.
 * @param int $trainerid
 * @return \core\lock\lock
 * @throws moodle_exception
 */
function labdefence_acquire_calendar_scope_lock(int $labdefenceid, int $slotid, int $groupid, int $trainerid) {
    if ($labdefenceid <= 0 || $slotid <= 0 || $groupid < 0 || $trainerid <= 0) {
        throw new \coding_exception('Lab Defence calendar scope locks require valid labdefence, slot, group and trainer IDs.');
    }
    $factory = \core\lock\lock_config::get_lock_factory('mod_labdefence_calendar');
    if (!$factory) {
        throw new moodle_exception('bookinglockunavailable', 'labdefence');
    }
    $resource = 'labdefence:' . $labdefenceid . ':calendar:' . $slotid . ':group:' . $groupid . ':trainer:' . $trainerid;
    $lock = $factory->get_lock($resource, 30);
    if (!$lock) {
        throw new moodle_exception('bookinglocktimeout', 'labdefence');
    }
    return $lock;
}

/**
 * Releases either labdefence calendar lock. Kept separate from the booking-lock
 * helper to make calendar lifecycle ownership explicit at call sites.
 *
 * @param object|null $lock
 * @return void
 */
function labdefence_release_calendar_lock($lock): void {
    if ($lock) {
        $lock->release();
    }
}

/**
 * Returns every slot in this activity where the logical booking subject still
 * has a queue row. The caller must already hold the matching activity lock
 * before using this result to determine a slot-lock set.
 *
 * @param int $labdefenceid
 * @param int $userid
 * @param int|null $groupid
 * @return int[]
 */
function labdefence_get_entity_queue_slotids(int $labdefenceid, int $userid = 0, ?int $groupid = null): array {
    global $DB;

    if ($groupid) {
        $sql = 'SELECT q.slotid
                  FROM {labdefence_slot_queues} q
                  JOIN {labdefence_slots} s ON s.id = q.slotid
                 WHERE s.labdefenceid = :labdefenceid AND q.groupid = :groupid';
        $params = array('labdefenceid' => $labdefenceid, 'groupid' => (int)$groupid);
    } else {
        $sql = 'SELECT q.slotid
                  FROM {labdefence_slot_queues} q
                  JOIN {labdefence_slots} s ON s.id = q.slotid
                 WHERE s.labdefenceid = :labdefenceid AND q.userid = :userid';
        $params = array('labdefenceid' => $labdefenceid, 'userid' => $userid);
    }
    $records = $DB->get_records_sql($sql, $params);
    return array_values(array_unique(array_map(static fn($record) => (int)$record->slotid, $records)));
}


/**
 * Returns the only grouping member a user may act for in an existing-groups
 * Lab Defence. Zero or multiple matching groups are intentionally rejected.
 */
function labdefence_get_unique_activity_group(int $labdefenceid, int $userid): ?stdClass {
    global $DB;

    $labdefence = $DB->get_record('labdefence', array('id' => $labdefenceid), '*', MUST_EXIST);
    if ((int)$labdefence->isgrouplabdefence !== LABDEFENCE_GROUPMODE_EXISTINGGROUPS) {
        return null;
    }
    $cm = get_coursemodule_from_instance('labdefence', $labdefenceid, $labdefence->course, false, MUST_EXIST);
    if (empty($cm->groupingid)) {
        return null;
    }
    $sql = 'SELECT g.*
              FROM {groups} g
              JOIN {groupings_groups} gg ON gg.groupid = g.id
              JOIN {groups_members} gm ON gm.groupid = g.id
             WHERE gg.groupingid = :groupingid AND gm.userid = :userid
          ORDER BY g.id ASC';
    $groups = $DB->get_records_sql($sql, array('groupingid' => (int)$cm->groupingid, 'userid' => $userid));
    if (count($groups) !== 1) {
        return null;
    }
    return reset($groups);
}

/**
 * Returns the active members of a Moodle group who may register in this
 * Lab Defence module context.
 *
 * Resolving group membership first and then using Moodle's canonical
 * is_enrolled()/has_capability() checks keeps group booking on the same
 * authorization semantics as the request action itself. In particular, a
 * compound get_enrolled_users() group-and-capability query can disagree with
 * an already successful require_capability() check on some enrolment setups.
 *
 * @param context_module $context Lab Defence module context.
 * @param int $groupid Moodle group id.
 * @return array<int, stdClass> Users keyed by id, ordered by user id.
 */
function labdefence_get_active_group_register_members(context_module $context, int $groupid): array {
    global $DB;

    if ($groupid <= 0) {
        return array();
    }

    $sql = 'SELECT u.id
              FROM {groups_members} gm
              JOIN {user} u ON u.id = gm.userid
             WHERE gm.groupid = :groupid
               AND u.deleted = 0
          ORDER BY u.id ASC';
    $candidates = $DB->get_records_sql($sql, array('groupid' => $groupid));
    if (!$candidates) {
        return array();
    }

    $members = array();
    foreach ($candidates as $candidate) {
        $userid = (int)$candidate->id;
        if (!is_enrolled($context, $userid, '', true)) {
            continue;
        }
        if (!has_capability('mod/labdefence:register', $context, $userid, false)) {
            continue;
        }
        $members[$userid] = (object)array('id' => $userid);
    }
    return $members;
}

/**
 * Returns whether a user may act for a Moodle group in an existing-course-group
 * Lab Defence. The stored applicantid remains the audit/notification
 * representative, but the booking owner is now the Moodle group itself: any
 * active enrolled group member with registration rights may change the group
 * booking or queue entry.
 */
function labdefence_activity_group_member_allowed(int $labdefenceid, int $groupid, int $userid): bool {
    global $DB;

    if ($labdefenceid <= 0 || $groupid <= 0 || $userid <= 0) {
        return false;
    }
    $labdefence = $DB->get_record('labdefence', array('id' => $labdefenceid), 'id, course, isgrouplabdefence', IGNORE_MISSING);
    if (!$labdefence || (int)$labdefence->isgrouplabdefence !== LABDEFENCE_GROUPMODE_EXISTINGGROUPS) {
        return false;
    }
    $cm = get_coursemodule_from_instance('labdefence', $labdefence->id, $labdefence->course, false, MUST_EXIST);
    $context = context_module::instance($cm->id, MUST_EXIST);
    $members = labdefence_get_active_group_register_members($context, $groupid);

    return isset($members[$userid]);
}

/**
 * Slot-scoped group booking permission. Kept under its historical name because
 * existing call sites use it, but the policy is group-owned rather than
 * representative-owned.
 */
function labdefence_group_representative_allowed(int $slotid, int $groupid, int $userid,
        bool $allowempty = false): bool {
    global $DB;

    $slot = $DB->get_record('labdefence_slots', array('id' => $slotid), 'id, labdefenceid', IGNORE_MISSING);
    if ($slot && labdefence_activity_group_member_allowed((int)$slot->labdefenceid, $groupid, $userid)) {
        return true;
    }

    $fields = 'id, applicantid';
    $appointment = $DB->get_record('labdefence_slot_appointments',
        array('slotid' => $slotid, 'groupid' => $groupid), $fields, IGNORE_MULTIPLE);
    if ($appointment) {
        return false;
    }
    $queue = $DB->get_record('labdefence_slot_queues',
        array('slotid' => $slotid, 'groupid' => $groupid), $fields, IGNORE_MULTIPLE);
    if ($queue) {
        return false;
    }
    return $allowempty;
}

function labdefence_require_group_representative(int $slotid, int $groupid, int $userid,
        bool $allowempty = false): void {
    if (!labdefence_group_representative_allowed($slotid, $groupid, $userid, $allowempty)) {
        throw new moodle_exception('grouprepresentativeonly', 'labdefence');
    }
}


/**
 * Returns whether a slot already contains a booking for another existing Moodle
 * group. Existing-course-group mode deliberately permits only one Moodle group
 * per slot, independent of the raw participant capacity.
 *
 * Call this only after labdefence_lock_slot_for_booking() has locked the target
 * slot. The helper is a write-boundary guard; the Grid's full-state display is
 * advisory and must not be relied on for this rule.
 *
 * @param int $slotid
 * @param int $groupid
 * @return bool
 */
function labdefence_slot_has_other_existing_group_booking(int $slotid, int $groupid): bool {
    global $DB;

    if ($slotid <= 0 || $groupid <= 0) {
        throw new \coding_exception('Existing-course group booking checks require positive slot and group IDs.');
    }

    return $DB->record_exists_select('labdefence_slot_appointments',
        'slotid = :slotid AND groupid <> :groupid',
        array('slotid' => $slotid, 'groupid' => $groupid));
}

/**
 * Returns the immutable representative for an existing Moodle group in one
 * Lab Defence activity. Appointment rows take precedence over queue rows because
 * a promoted queue entry must retain the person who originally acted for the
 * group. Zero means no group booking/queue has been created yet.
 */
function labdefence_get_activity_group_representative_id(int $labdefenceid, int $groupid): int {
    global $DB;

    $sql = 'SELECT a.applicantid
              FROM {labdefence_slot_appointments} a
              JOIN {labdefence_slots} s ON s.id = a.slotid
             WHERE s.labdefenceid = :labdefenceid AND a.groupid = :groupid
          ORDER BY a.id ASC';
    $record = $DB->get_record_sql($sql, array('labdefenceid' => $labdefenceid, 'groupid' => $groupid));
    if (!$record) {
        $sql = 'SELECT q.applicantid
                  FROM {labdefence_slot_queues} q
                  JOIN {labdefence_slots} s ON s.id = q.slotid
                 WHERE s.labdefenceid = :labdefenceid AND q.groupid = :groupid
              ORDER BY q.id ASC';
        $record = $DB->get_record_sql($sql, array('labdefenceid' => $labdefenceid, 'groupid' => $groupid));
    }
    return $record ? (int)$record->applicantid : 0;
}

function labdefence_activity_group_representative_allowed(int $labdefenceid, int $groupid, int $userid,
        bool $allowempty = false): bool {
    if (labdefence_activity_group_member_allowed($labdefenceid, $groupid, $userid)) {
        return true;
    }

    $representativeid = labdefence_get_activity_group_representative_id($labdefenceid, $groupid);
    return $representativeid ? false : $allowempty;
}

function labdefence_require_activity_group_representative(int $labdefenceid, int $groupid, int $userid,
        bool $allowempty = false): void {
    if (!labdefence_activity_group_representative_allowed($labdefenceid, $groupid, $userid, $allowempty)) {
        throw new moodle_exception('grouprepresentativeonly', 'labdefence');
    }
}

function labdefence_get_owned_appointment_or_fail(int $appointmentid, int $labdefenceid): stdClass {
    global $DB;

    $sql = 'SELECT a.*, s.labdefenceid AS slotlabdefenceid
              FROM {labdefence_slot_appointments} a
              JOIN {labdefence_slots} s ON s.id = a.slotid
             WHERE a.id = :appointmentid';
    $appointment = $DB->get_record_sql($sql, array('appointmentid' => $appointmentid));
    if (!$appointment || (int)$appointment->slotlabdefenceid !== $labdefenceid) {
        throw new moodle_exception('invalidappointment', 'labdefence');
    }

    return $appointment;
}

/**
 * Enforce the trainer lane that owns one appointment during evaluation.
 *
 * Coordinators with viewalltrainerlanes may evaluate any row. Ordinary
 * teachers may evaluate an explicitly selected mentor row only when they are
 * that mentor. For legacy/pooled rows without teacherapplicantid they must be
 * a persistent trainer of the slot.
 *
 * @param stdClass $labdefence Lab Defence record.
 * @param stdClass $appointment Appointment containing slotid/teacherapplicantid.
 * @param context_module|null $context Activity context; resolved when omitted.
 * @param int|null $userid Acting user id; defaults to current user.
 * @throws moodle_exception
 */
function labdefence_assert_evaluation_lane_access(stdClass $labdefence, stdClass $appointment,
        ?context_module $context = null, ?int $userid = null): void {
    global $DB, $USER;

    $userid = $userid ?: (int)$USER->id;
    if ($context === null) {
        $cm = get_coursemodule_from_instance('labdefence', (int)$labdefence->id, (int)$labdefence->course,
            false, MUST_EXIST);
        $context = context_module::instance((int)$cm->id, MUST_EXIST);
    }
    $slotlabdefenceid = (int)$DB->get_field('labdefence_slots', 'labdefenceid',
        ['id' => (int)$appointment->slotid], MUST_EXIST);
    if ($slotlabdefenceid !== (int)$labdefence->id) {
        throw new moodle_exception('invalidappointment', 'labdefence');
    }
    if (has_capability('mod/labdefence:viewalltrainerlanes', $context, $userid, false)) {
        return;
    }

    $selectedmentorid = !empty($appointment->teacherapplicantid) ? (int)$appointment->teacherapplicantid : 0;
    if ($selectedmentorid > 0) {
        if ($selectedmentorid === $userid) {
            return;
        }
        throw new moodle_exception('evaluationlaneaccessdenied', 'labdefence');
    }

    if ($DB->record_exists('labdefence_slot_trainer', [
            'slotid' => (int)$appointment->slotid,
            'trainerid' => $userid,
        ])) {
        return;
    }

    throw new moodle_exception('evaluationlaneaccessdenied', 'labdefence');
}

/**
 * Enforce whether the acting teacher may open a slot in the evaluation UI.
 * Appointment-level mutation is still revalidated by
 * labdefence_assert_evaluation_lane_access().
 */
function labdefence_assert_evaluation_slot_access(stdClass $labdefence, int $slotid,
        context_module $context, ?int $userid = null): void {
    global $DB, $USER;

    $userid = $userid ?: (int)$USER->id;
    labdefence_get_owned_slot_or_fail($slotid, (int)$labdefence->id);
    if (has_capability('mod/labdefence:viewalltrainerlanes', $context, $userid, false)) {
        return;
    }
    if ($DB->record_exists('labdefence_slot_trainer', ['slotid' => $slotid, 'trainerid' => $userid])
            || $DB->record_exists('labdefence_slot_appointments', [
                'slotid' => $slotid,
                'teacherapplicantid' => $userid,
            ])) {
        return;
    }
    throw new moodle_exception('evaluationlaneaccessdenied', 'labdefence');
}

/**
 * Checks whether the current user may manage a specific slot.
 *
 * When $labdefenceid is supplied, the check is bound to the actual row in
 * labdefence_slots. A capability in activity A must never authorize a slot from
 * activity B.
 *
 * @param int $slotid
 * @param context $context
 * @param int|null $labdefenceid Expected labdefence_slots.labdefenceid.
 * @return bool
 */
function labdefence_user_can_manage_slot($slotid, $context, ?int $labdefenceid = null): bool {
    global $DB, $USER;

    $slot = $DB->get_record('labdefence_slots', array('id' => (int)$slotid), 'id, labdefenceid', IGNORE_MISSING);
    if (!$slot || ($labdefenceid !== null && (int)$slot->labdefenceid !== $labdefenceid)) {
        return false;
    }

    if (has_capability('mod/labdefence:viewallslots', $context, $USER, false)) {
        return true;
    }

    if ($trainerids = labdefence_get_slot_trainers((int)$slotid)) {
        if (in_array((int)$USER->id, array_map('intval', $trainerids), true)) {
            return true;
        }
    }

    $cols = $DB->get_columns('labdefence_slots');
    if (empty($cols['teacherid'])) {
        return false;
    }

    $slot = $DB->get_record('labdefence_slots', array('id' => (int)$slotid), 'id, labdefenceid, teacherid', IGNORE_MISSING);

    return $slot && !empty($slot->teacherid) && (int)$slot->teacherid === (int)$USER->id;
}

/**
 *
 * @param int $trainerid
 * @param int $newslotid
 * @param number $startdate
 * @param number $enddate
 * @return array
 */
function labdefence_load_eventsandslots($trainerid, $newslotid, $startdate, $enddate) {
    global $DB;

    // Get all slots of this trainer and all non-labdefence events in the given timeframe.
    $params = array('trainerid' => $trainerid, 'modulename' => 'labdefence', 'startdate1' => $startdate,
        'enddate1' => $enddate, 'startdate2' => $startdate, 'enddate2' => $enddate, 'trainerid2' => $trainerid,
        'newslotid' => $newslotid, 'startdate3' => $startdate, 'enddate3' => $enddate, 'startdate4' => $startdate,
        'enddate4' => $enddate);
    $query = "SELECT {event}.id as id, {event}.name, {event}.timestart, {event}.timeduration, 'event' as typ
              FROM {event}
              INNER JOIN {user} ON {user}.id = {event}.userid
              WHERE {event}.userid = :trainerid AND {event}.modulename <> :modulename
              AND (
                  {event}.timestart >= :startdate1 AND
                  {event}.timestart < :enddate1
                  OR
                  {event}.timestart + {event}.timeduration >= :startdate2 AND
                  {event}.timestart + {event}.timeduration < :enddate2
                  )

              UNION

              SELECT {labdefence_slots}.id as id, {labdefence_slots}.location as name, {labdefence_slots}.starttime as timestart,
              {labdefence_slots}.duration as timeduration, 'slot' as typ
              FROM {labdefence_slots}
              INNER JOIN {labdefence_slot_trainer} ON {labdefence_slot_trainer}.slotid = {labdefence_slots}.id
              WHERE {labdefence_slot_trainer}.trainerid = :trainerid2
              AND {labdefence_slots}.id <> :newslotid
              AND (
                  {labdefence_slots}.starttime >= :startdate3 AND
                  {labdefence_slots}.starttime < :enddate3
                  OR {labdefence_slots}.starttime + {labdefence_slots}.duration >= :startdate4 AND
                  {labdefence_slots}.starttime + {labdefence_slots}.duration < :enddate4
                  )
              ";

    return $DB->get_records_sql($query, $params);
}

/**
 *
 * @param number $user
 * @return boolean|string
 */
function labdefence_get_name_link($user = 0) {
    global $DB, $USER, $COURSE;
    if (!$user) {
        $user = $USER;
    } else if (is_number($user)) {
        $user = $DB->get_record('user', array('id' => $user));
    } else if (!($user instanceof stdClass)) {
        return false;
    }

    $profileurl = new moodle_url('/user/view.php', array('id' => $user->id, 'course' => $COURSE->id));
    $name = get_string('fullname_template', 'labdefence', $user);
    return html_writer::link($profileurl, $name);
}

function labdefence_get_userpicture_link($user = 0) {
    global $DB, $USER, $COURSE;
    if (!$user) {
        $user = $USER;
    } else if (is_number($user)) {
        $user = $DB->get_record('user', array('id' => $user));
    } else if (!($user instanceof stdClass)) {
        return false;
    }

    $initials = mb_strtoupper(
        mb_substr($user->firstname, 0, 1, 'UTF-8') .
        mb_substr($user->lastname, 0, 1, 'UTF-8'),
        'UTF-8');
    $profileurl = new moodle_url('/user/view.php', array('id' => $user->id, 'course' => $COURSE->id));
    $name = get_string('fullname_template', 'labdefence', $user);
    $spaninit = html_writer::span($initials, 'userinitials size-35');
    $spantext = html_writer::span($name, 'userinitialstext');
    return html_writer::link($profileurl, $spaninit.$spantext, array('title' => $name, 'class' => 'd-inline-block aabtn'));
}

/**
 * Checks if the given events are in the given time frame.
 *
 * @param  number    $from
 * @param  number to
 * @return array an array of events
 */
function labdefence_check_collision($from, $to, $eventsandslots) {
    $collidingevents = array();
    foreach ($eventsandslots as $event) {
        $eventfrom = $event->timestart;
        $eventto = $eventfrom + $event->timeduration;

        if (labdefence_between($from, $eventfrom, $eventto) || labdefence_between($to, $eventfrom, $eventto)
            || labdefence_between($eventfrom, $from, $to) || labdefence_between($eventto, $from, $to)
            || $from == $eventfrom || $eventfrom == $eventto
        ) {
            $collidingevents[] = $event;
        }
    }
    return $collidingevents;
}
/**
 *
 * @param number $num
 * @param number $lower
 * @param number $upper
 * @return boolean
 */
function labdefence_between($num, $lower, $upper) {
    return $num > $lower && $num < $upper;
}
/**
 *
 * @param array $data
 * @return array|number[]|string[]|NULL[][]
 */
function labdefence_add_new_slots($data) {
    global $DB;

    $count = array();

    $cm = get_coursemodule_from_id('labdefence', $data->id);
    $labdefence = $DB->get_record('labdefence', array('id' => $cm->instance));
    $labdefenceconfig = get_config('labdefence');
    $relativedeadline = $labdefence->relativedeadline;

    if (!isset($data->newslots)) {
        return $count;
    }

    // The unique (slotid, trainerid) index is an integrity guard, not form
    // validation. Normalize a repeated trainer selector before any slot row
    // is inserted so malformed POST data cannot leave partial slot state.
    $trainerids = isset($data->trainerid) && is_array($data->trainerid)
        ? array_values(array_unique(array_filter(array_map('intval', $data->trainerid)))) : array();

    $collisionmessages = "";
    $startdate = $data->startdate;
    $enddate = $data->enddate + 86400;
    $date = time();
    $slotsnotcreatedduetodeadline = 0;
    $slotsnotcreatedduetopasttime = 0;

    for ($daydate = $startdate; $daydate <= $enddate; $daydate = strtotime('+1 day', $daydate)) {

        $weekday = date('N', $daydate) - 1;
        foreach ($data->newslots as $slot) {
            if ($slot['day'] != $weekday || $slot['day'] == -1 || $slot['dayto'] == -1 ) {
                continue;
            }
            $slot['from'] = $slot['fromh'] + $slot['fromm'];
            $slot['to'] = $slot['toh'] + $slot['tom'];
            $slot['datefrom'] = $daydate + $slot['from'];
            $slot['dateto'] = labdefence_get_dayto($slot['dayto'], $daydate);
            $slot['dateto'] = $slot['dateto'] + $slot['to'];
            if ($slot['datefrom'] < $startdate || $slot['datefrom'] > $enddate) {
                continue;
            }
            while ($slot['dateto'] < $slot['datefrom']) {
                $slot['dateto'] += (7 * 86400);
            }

            $newslot = new stdClass();
            $newslot->maxparticipants = $data->maxparticipants;
            $newslot->visibility = $data->visibility;
            $newslot->timemodified = time();
            $newslot->teachervisible = isset($data->teachervisible) ? 1 : 0;
            $newslot->availablefrom = isset($data->availablefrom) ? $data->availablefrom : 0;
            $newslot->location = $data->location;
            $newslot->locationlink = $data->locationlink;
            $newslot->isgroupappointment = $labdefence->isgrouplabdefence;
            $newslot->duration = $data->duration;
            $newslot->comments = (isset($data->comments)) ? $data->comments : '';
            $newslot->labdefenceid = $labdefence->id;
            $newslot->visible = $slot['visible'];

            if (!isset($data->duration) || $data->duration < 1) {
                throw new \coding_exception('Duration is invalid (not set or < 1). No slots will be added.');
            }

            if (!isset($data->gap) || $data->gap < 0) {
                throw new \coding_exception('Gap is invalid (not set or < 0). No slots will be added. Contact support!');
            }

            $dateto = $enddate < $slot['dateto'] ? $enddate : $slot['dateto'];
            for ($time = $slot['datefrom']; $time + $data->duration <= $dateto; $time += ($data->duration + $data->gap)) {

                if ($time - $date < $relativedeadline && $time - $date > 0 ) {
                    $slotsnotcreatedduetodeadline++;
                } else if ($time - $date < 0 && $labdefenceconfig->allowcreationofpasttimeslots == false) {
                    $slotsnotcreatedduetopasttime++;
                } else {
                    $newslot->starttime = $time;
                    // A slot row, all trainer rows, and their empty-slot
                    // calendar events form one atomic creation unit.
                    $transaction = $DB->start_delegated_transaction();
                    try {
                        $newslot->id = $DB->insert_record('labdefence_slots', $newslot);

                        $newtrainerslot = new stdClass();
                        foreach ($trainerids as $trainerid) {
                            $newtrainerslot = new stdClass();
                            $newtrainerslot->slotid = $newslot->id;
                            $newtrainerslot->trainerid = $trainerid;
                            $newtrainerslot->id = $DB->insert_record('labdefence_slot_trainer', $newtrainerslot);
                            // If empty slots generate events -> an event per trainer is created.
                            // And eventid is stored in table labdefence_slot_trainer.
                            if (!isset($labdefence->nocalendareventslotcreation) || !$labdefence->nocalendareventslotcreation) {
                                $newtrainerslot->eventid = labdefence_add_event_slot($data->id, $newslot, $trainerid);
                                $DB->update_record('labdefence_slot_trainer', $newtrainerslot);
                            }
                            $eventsandslots = labdefence_load_eventsandslots($trainerid, $newslot->id, $newslot->starttime,
                                $newslot->starttime + $newslot->duration);
                            if ($collisions = labdefence_check_collision($newslot->starttime,
                                $newslot->starttime + $newslot->duration, $eventsandslots)) {
                                $head = true;
                                $collisionmessage = "";
                                foreach ($collisions as $collision) {
                                    if ($head) {
                                        $collisionmessage .= '<span class="warning">' .
                                            get_string('collision', 'labdefence') . '</span><br />';
                                        $head = false;
                                    }
                                    if ($collision->typ == 'slot') {
                                        $name = "<strong>" . get_string('timeslot', 'labdefence') . "</strong> " .
                                            get_string('location', 'labdefence') . ': ' . $collision->name;
                                    } else {
                                        $name = "<strong>" . get_string('event', 'labdefence') . " '" . $collision->name . "'</strong>";
                                    }
                                    $collisionmessage .= $name .
                                        ' ' . get_string('fromdate') . ': ' . userdate($collision->timestart,
                                            get_string('fulldatetimetemplate', 'labdefence')) .
                                        ' ' . get_string('todate') . ': ' . userdate($collision->timestart + $collision->timeduration,
                                            get_string('fulldatetimetemplate', 'labdefence')) .
                                        '<br />';
                                }
                                $collisionmessages .= $collisionmessage;
                            }
                        }
                        if ($labdefence->isgrouplabdefence == LABDEFENCE_GROUPMODE_NEWGROUPSLOT) {
                            labdefence_create_coursegroup($newslot);
                        }
                        $count[] = $newslot->id;
                        $transaction->allow_commit();
                    } catch (Throwable $e) {
                        $transaction->rollback($e);
                        throw $e;
                    }
                }
            }
        } // End foreach slot
    } // End for week

    return array($count, $slotsnotcreatedduetodeadline, $slotsnotcreatedduetopasttime, $collisionmessages);
}
/**
 *
 * @param int $slotdate
 * @param int $time
 * @return number
 */
function labdefence_get_slotstarttime($slotdate, $time) {
    $t = new DateTime();
    $t->setTimestamp($slotdate); // Sets the day.
    $h = $time / 3600 % 24;
    $m = $time / 60 % 60;
    $s = $time % 60;
    $t->setTime($h, $m, $s); // Set time of day.
    $starttime = $t->getTimestamp();
    return $starttime;
}
/**
 *
 * @param int $dayto
 * @param number $dateday
 * @return NULL
 */
function labdefence_get_dayto($dayto, $dateday) {

    switch($dayto) {
        case 0:  // Monday.
            if (date('l', $dateday) == 'Monday') {
                $date = $dateday;
            } else {
                $date = strtotime("next Monday", $dateday);
            }
        break;
        case 1:  // Tuesday.
            if (date('l', $dateday) == 'Tuesday') {
                $date = $dateday;
            } else {
                $date = strtotime("next Tuesday", $dateday);
            }
        break;
        case 2:  // Wednesday.
            if (date('l', $dateday) == 'Wednesday') {
                $date = $dateday;
            } else {
                $date = strtotime("next Wednesday", $dateday);
            }
        break;
        case 3:  // Thursday.
            if (date('l', $dateday) == 'Thursday') {
                $date = $dateday;
            } else {
                $date = strtotime("next Thursday", $dateday);
            }
        break;
        case 4:  // Friday.
            if (date('l', $dateday) == 'Friday') {
                $date = $dateday;
            } else {
                $date = strtotime("next Friday", $dateday);
            }
        break;
        case 5:  // Saturday.
            if (date('l', $dateday) == 'Saturday') {
                $date = $dateday;
            } else {
                $date = strtotime("next Saturday", $dateday);
            }
        break;
        case 6:  // Sunday.
            if (date('l', $dateday) == 'Sunday') {
                $date = $dateday;
            } else {
                $date = strtotime("next Sunday", $dateday);
            }
        break;
        default:
            $date = null;
    }

    return $date;
}

function labdefence_add_day_to_date($date, $days) {

}

/**
 * Return the current participant ids represented by appointment rows.
 *
 * Calendar content must be built from labdefence_slot_appointments, never from
 * the current Moodle group membership. A group can retain members after their
 * appointment has been cancelled, deleted by cron, or rejected by capability
 * changes. The appointment table is the booking source of truth.
 *
 * @param int $slotid
 * @param int $groupid Use 0 for non-group appointments.
 * @param int|null $teacherapplicantid Restrict to one selected mentor.
 * @param bool $includelegacy Include teacherapplicantid IS NULL rows for the
 *     documented shared legacy policy. Never use this for existing-course groups.
 * @return int[]
 */
function labdefence_get_appointment_userids_for_calendar(int $slotid, int $groupid = 0,
        ?int $teacherapplicantid = null, bool $includelegacy = false): array {
    global $DB;

    $params = array('slotid' => $slotid);
    $where = 'slotid = :slotid';
    if ($groupid > 0) {
        $where .= ' AND groupid = :groupid';
        $params['groupid'] = $groupid;
    }
    if ($teacherapplicantid !== null && $teacherapplicantid > 0) {
        $where .= ' AND (teacherapplicantid = :teacherapplicantid';
        $params['teacherapplicantid'] = $teacherapplicantid;
        if ($includelegacy) {
            $where .= ' OR teacherapplicantid IS NULL';
        }
        $where .= ')';
    }

    $userids = $DB->get_fieldset_select('labdefence_slot_appointments', 'userid', $where, $params);
    return array_values(array_unique(array_map('intval', $userids)));
}

/**
 * Format an appointment-table participant list for a calendar event.
 *
 * @param int $slotid
 * @param int $groupid
 * @param int|null $teacherapplicantid
 * @param bool $includelegacy
 * @return string
 */
function labdefence_get_appointment_participants_for_calendar(int $slotid, int $groupid = 0,
        ?int $teacherapplicantid = null, bool $includelegacy = false): string {
    $participants = array();
    foreach (labdefence_get_appointment_userids_for_calendar($slotid, $groupid,
            $teacherapplicantid, $includelegacy) as $userid) {
        $participants[] = labdefence_get_name_link($userid);
    }
    return implode(', ', $participants);
}

/**
 * Format the currently booked members of an existing-course group for calendar
 * text. The Moodle group name is metadata only; its membership is deliberately
 * not used as the participant source.
 *
 * @param int $slotid
 * @param int $groupid
 * @param int|null $teacherapplicantid
 * @param bool $includelegacy
 * @return string
 */
function labdefence_get_group_appointment_participants_for_calendar(int $slotid, int $groupid,
        ?int $teacherapplicantid = null, bool $includelegacy = false): string {
    $participants = labdefence_get_appointment_participants_for_calendar($slotid, $groupid,
        $teacherapplicantid, $includelegacy);
    $group = groups_get_group($groupid);
    if ($group) {
        return trim($participants . ' ' . $group->name);
    }
    return $participants;
}


/**
 * Rebuild every participant-owned event for one existing-course group booking.
 *
 * Participant events intentionally use the persisted appointment rows as their
 * attendee source. This refresh is called only after the booking transaction
 * commits, so each participant receives the complete, current group scope
 * rather than the partial list visible while individual rows were inserted.
 *
 * @param int $labdefenceid
 * @param int $slotid
 * @param int $groupid
 * @return void
 */
function labdefence_refresh_group_participant_calendar_events(int $labdefenceid, int $slotid, int $groupid): void {
    global $DB;

    if ($labdefenceid <= 0 || $slotid <= 0 || $groupid <= 0) {
        return;
    }

    labdefence_get_owned_slot_or_fail($slotid, $labdefenceid);
    $labdefence = $DB->get_record('labdefence', array('id' => $labdefenceid), 'id, course', MUST_EXIST);
    $cm = get_coursemodule_from_instance('labdefence', $labdefence->id, $labdefence->course, false, MUST_EXIST);
    $appointments = $DB->get_records('labdefence_slot_appointments',
        array('slotid' => $slotid, 'groupid' => $groupid), 'id ASC');

    foreach ($appointments as $appointment) {
        labdefence_add_event_appointment((int)$cm->id, $appointment);
    }
}

function labdefence_add_event_slot($cmid, $slot, $userid = null, $eventid = null) {
    global $DB;

    if (is_number($slot)) {
        $slot = $DB->get_record('labdefence_slots', array('id' => $slot));
    }

    $cm = get_coursemodule_from_id('labdefence', $cmid);
    $course = $DB->get_record('course', array('id' => $cm->course));
    $labdefence = $DB->get_record('labdefence', array('id' => $cm->instance));

    $a = new stdClass();

    $courseurl = new moodle_url("/course/view.php?id={$course->id}");
    $coursename = labdefence_filter_text($course->fullname);
    $a->coursename = $coursename;
    $a->courselink = html_writer::link($courseurl, $coursename);

    $labdefenceurl = new moodle_url("/mod/labdefence/view.php?id={$cm->id}");
    $labdefencename = labdefence_filter_text($labdefence->name);
    $a->labdefencename = $labdefencename;
    $a->labdefencelink = html_writer::link($labdefenceurl, $labdefencename);

    // A slot event belongs to a trainer when $userid is set. In that case it
    // may only expose appointments which selected that trainer. Calendar event
    // content always comes from appointment rows, never from Moodle group
    // membership, so removed/suspended members cannot reappear after refresh.
    $mentorid = ($userid && $DB->record_exists('labdefence_slot_trainer', array(
        'slotid' => $slot->id, 'trainerid' => $userid))) ? (int)$userid : null;
    $params = array('slotid' => (int)$slot->id);
    $where = 'slotid = :slotid';
    if ($mentorid) {
        $where .= ' AND teacherapplicantid = :teacherapplicantid';
        $params['teacherapplicantid'] = $mentorid;
    }
    $apps = $DB->get_records_select('labdefence_slot_appointments', $where, $params, 'id ASC');
    $app = $apps ? reset($apps) : false;

    if ($labdefence->isgrouplabdefence == LABDEFENCE_GROUPMODE_EXISTINGGROUPS) {
        $a->appwith = get_string('eventappwith:group', 'labdefence');
        if ($app && $eventid) {
            $a->with = get_string('eventwith', 'labdefence');
            $a->participants = labdefence_get_group_appointment_participants_for_calendar(
                (int)$slot->id, (int)$app->groupid, $mentorid
            );
        } else {
            $a->with = "-";
            $a->participants = get_string('eventnoparticipants', 'labdefence');
        }
    } else {
        $a->appwith = get_string('eventappwith:single', 'labdefence');
        if ($apps && $eventid) {
            $a->with = get_string('eventwith', 'labdefence');
            $a->participants = labdefence_get_appointment_participants_for_calendar(
                (int)$slot->id, 0, $mentorid, false
            );
        } else {
            $a->with = "-";
            $a->participants = get_string('eventnoparticipants', 'labdefence');
        }
    }

    if ($slot->locationlink) {
        $a->location = html_writer::link($slot->locationlink, $slot->location);
    } else {
        $a->location = $slot->location;
    }

    $eventtitle = get_string('eventtitle', 'labdefence', $a);
    $eventdescription = get_string('eventtemplatewithoutlinks', 'labdefence', $a);
    if ($slot->comments != "") {
        $eventdescription .= get_string('eventtemplatecomment', 'labdefence', $slot->comments);
    }

    if ($eventid) {
        return labdefence_change_calendarevent(
            array($eventid), $labdefence, $eventtitle, $eventdescription, LABDEFENCE_CALENDAR_EVENTTYPE_SLOT,
            $userid, $slot->starttime, $slot->duration, 0, $slot->id
        );
    } else {
        return labdefence_create_calendarevent(
            $labdefence, $eventtitle, $eventdescription, LABDEFENCE_CALENDAR_EVENTTYPE_SLOT,
                $userid, $slot->starttime, $slot->duration, 0, $slot->id
        );
    }
}


function labdefence_add_event_appointment($cmid, $appointment) {
    global $DB;

    if (is_number($appointment)) {
        $appointment = $DB->get_record('labdefence_slot_appointments', array('id' => $appointment));
    }

    $cm = get_coursemodule_from_id('labdefence', $cmid);
    $course = $DB->get_record('course', array('id' => $cm->course));
    $slot = $DB->get_record('labdefence_slots', array('id' => $appointment->slotid));
    $labdefence = $DB->get_record('labdefence', array('id' => $cm->instance));

    $a = labdefence_add_event_appointment_strings($course, $labdefence, $cm, $slot);

    // Calendar events for participants info fields.
    if ($labdefence->isgrouplabdefence == LABDEFENCE_GROUPMODE_EXISTINGGROUPS) {
        $a->appwith = get_string('eventappwith:group', 'labdefence');
        $a->with = get_string('eventwith', 'labdefence');
        $groupid = (int)$appointment->groupid;
        $group = $groupid ? groups_get_group($groupid) : false;
        $groupname = $group ? $group->name : '';
        $memberlist = "";
        if ($slot->teachervisible) {
            $conn = "";
            $trainers = !empty($appointment->teacherapplicantid)
                ? array((int)$appointment->teacherapplicantid) : labdefence_get_slot_trainers($slot->id);
            foreach ($trainers as $trainerid) {
                $memberlist .= $conn . labdefence_get_name_link($trainerid);
                $conn = ", ";
            }
            $memberlist .= " {$groupname} ";
        } else {
            $memberlist = get_string('eventteacheranonymous', 'labdefence') . " {$groupname} ";
        }
        $a->with = $memberlist;
        $a->participants = labdefence_get_appointment_participants_for_calendar($slot->id, $groupid);
    } else {
        $groupid = 0;
        $a->appwith = get_string('eventappwith:single', 'labdefence');
        $a->with = get_string('eventwith', 'labdefence');
        if ($slot->teachervisible) {
            $conn = "";
            $trainers = !empty($appointment->teacherapplicantid)
                ? array((int)$appointment->teacherapplicantid) : labdefence_get_slot_trainers($slot->id);
            $trainerlist = "";
            foreach ($trainers as $trainerid) {
                $trainerlist .= $conn . labdefence_get_name_link($trainerid);
                $conn = ", ";
            }
            $a->participants = $trainerlist;
        } else {
            $a->participants = get_string('eventteacheranonymous', 'labdefence');
        }
    }

    $eventtitle = get_string('eventtitle', 'labdefence', $a);
    $eventdescription = get_string('eventtemplatewithoutlinks', 'labdefence', $a);

    // Create new appointment event or update existent appointment event for participants.
    if (!isset($appointment->eventid) || !$appointment->eventid) {
        $eventid = labdefence_create_calendarevent(
            $labdefence, $eventtitle, $eventdescription, LABDEFENCE_CALENDAR_EVENTTYPE_APPOINTMENT,
            $appointment->userid, $slot->starttime, $slot->duration, $groupid, $appointment->id
        );
    } else {
        $eventid = labdefence_change_calendarevent(
            array($appointment->eventid), $labdefence, $eventtitle, $eventdescription,
            LABDEFENCE_CALENDAR_EVENTTYPE_APPOINTMENT, $appointment->userid, $slot->starttime,
                $slot->duration, $groupid, $appointment->id
        );
    }

    return $eventid;

}

/**
 * Return all appointment rows represented by one selected-mentor event.
 *
 * External selected-mentor calendar events are scoped to exactly one logical
 * booking: slot + group (or group 0 for an individual booking) + mentor. This
 * is deliberately narrower than a slot-trainer event so that two mentors never
 * see each other's participants.
 *
 * @param int $slotid
 * @param int $trainerid
 * @param int $groupid
 * @return stdClass[] keyed by appointment id
 */
function labdefence_get_selected_mentor_appointments(int $slotid, int $trainerid, int $groupid = 0): array {
    global $DB;

    $params = array('slotid' => $slotid, 'trainerid' => $trainerid, 'groupid' => $groupid);
    return $DB->get_records_select('labdefence_slot_appointments',
        'slotid = :slotid AND teacherapplicantid = :trainerid AND groupid = :groupid',
        $params, 'id ASC');
}

/**
 * Return group ids which still have appointment rows for one selected mentor.
 * A zero group id is the explicit individual-booking scope.
 *
 * @param int $slotid
 * @param int $trainerid
 * @return int[] ascending and unique
 */
function labdefence_get_selected_mentor_groupids(int $slotid, int $trainerid): array {
    global $DB;

    $groupids = $DB->get_fieldset_sql(
        'SELECT DISTINCT groupid
           FROM {labdefence_slot_appointments}
          WHERE slotid = :slotid AND teacherapplicantid = :trainerid
       ORDER BY groupid ASC',
        array('slotid' => $slotid, 'trainerid' => $trainerid));
    return array_values(array_unique(array_map('intval', $groupids)));
}

/**
 * Clear appointment-owned selected-mentor events when that mentor has become a
 * persistent slot trainer. The persistent trainer row is the only canonical
 * owner after the transition. This removes r8-era duplicate external events
 * before the persistent event is rebuilt from appointment data.
 *
 * @param stdClass $slottrainer
 * @return void
 */
function labdefence_clear_external_selected_mentor_events_for_persistent_trainer(stdClass $slottrainer): void {
    global $DB;

    $appointments = $DB->get_records('labdefence_slot_appointments', array(
        'slotid' => (int)$slottrainer->slotid,
        'teacherapplicantid' => (int)$slottrainer->trainerid,
    ));
    $preserveeventid = !empty($slottrainer->eventid) ? (int)$slottrainer->eventid : 0;
    $eventids = array();
    foreach ($appointments as $appointment) {
        if (!empty($appointment->teacherapplicanteventid)) {
            $eventid = (int)$appointment->teacherapplicanteventid;
            if ($eventid !== $preserveeventid) {
                $eventids[$eventid] = $eventid;
            }
        }
        if (!empty($appointment->teacherapplicanteventid)) {
            $DB->set_field('labdefence_slot_appointments', 'teacherapplicanteventid', null,
                array('id' => (int)$appointment->id));
        }
    }
    foreach ($eventids as $eventid) {
        labdefence_calendar_delete_events(array('id' => $eventid));
    }
}

/**
 * Create or update the single appointment-owned event for an external selected
 * mentor. It also repairs duplicate anchors left by older releases: one event
 * is retained, all duplicate events are deleted, and all non-anchor rows are
 * reset to teacherapplicanteventid = NULL.
 *
 * @param int $trainerid
 * @param stdClass $course
 * @param stdClass $cm
 * @param stdClass $labdefence
 * @param stdClass $slot
 * @param int $groupid
 * @param int $carriedeventid Event carried from a deleted/removed anchor.
 * @return void
 */
function labdefence_sync_external_selected_mentor_calendar_event(int $trainerid, stdClass $course, stdClass $cm,
        stdClass $labdefence, stdClass $slot, int $groupid = 0, int $carriedeventid = 0): void {
    global $DB;

    $appointments = labdefence_get_selected_mentor_appointments((int)$slot->id, $trainerid, $groupid);
    if (!$appointments) {
        if ($carriedeventid > 0) {
            labdefence_calendar_delete_events(array('id' => $carriedeventid));
        }
        return;
    }

    // Prefer a valid carried event from a removed persistent trainer. Otherwise
    // retain the first existing appointment-owned event in deterministic order.
    $eventid = 0;
    if ($carriedeventid > 0 && $DB->record_exists('event', array('id' => $carriedeventid))) {
        $eventid = $carriedeventid;
    }
    if (!$eventid) {
        foreach ($appointments as $candidate) {
            if (!empty($candidate->teacherapplicanteventid) && $DB->record_exists('event',
                    array('id' => (int)$candidate->teacherapplicanteventid))) {
                $eventid = (int)$candidate->teacherapplicanteventid;
                break;
            }
        }
    }

    $primary = reset($appointments);
    foreach ($appointments as $candidate) {
        if ($eventid > 0 && (int)$candidate->teacherapplicanteventid === $eventid) {
            $primary = $candidate;
            break;
        }
    }

    // One stable anchor owns the event. Delete duplicate appointment-owned
    // events, including stale r8 duplicates attached to non-anchor rows.
    $duplicateeventids = array();
    foreach ($appointments as $candidate) {
        $candidateeventid = !empty($candidate->teacherapplicanteventid)
            ? (int)$candidate->teacherapplicanteventid : 0;
        if ((int)$candidate->id !== (int)$primary->id) {
            if ($candidateeventid > 0 && $candidateeventid !== $eventid) {
                $duplicateeventids[$candidateeventid] = $candidateeventid;
            }
            if ($candidateeventid > 0) {
                $DB->set_field('labdefence_slot_appointments', 'teacherapplicanteventid', null,
                    array('id' => (int)$candidate->id));
            }
        }
    }
    foreach ($duplicateeventids as $duplicateeventid) {
        labdefence_calendar_delete_events(array('id' => $duplicateeventid));
    }

    if ($eventid > 0 && (int)$primary->teacherapplicanteventid !== $eventid) {
        $primary->teacherapplicanteventid = $eventid;
        $DB->set_field('labdefence_slot_appointments', 'teacherapplicanteventid', $eventid,
            array('id' => (int)$primary->id));
    } else if ($eventid === 0 && !empty($primary->teacherapplicanteventid)) {
        // The old anchor can point at an event already removed by an interrupted
        // cleanup. Clear it so the create branch below restores one live event.
        $primary->teacherapplicanteventid = null;
        $DB->set_field('labdefence_slot_appointments', 'teacherapplicanteventid', null,
            array('id' => (int)$primary->id));
    }

    $stringman = get_string_manager();
    $a = labdefence_add_event_appointment_strings($course, $labdefence, $cm, $slot);
    $trainerlang = $DB->get_field('user', 'lang', array('id' => $trainerid));
    if ($labdefence->isgrouplabdefence == LABDEFENCE_GROUPMODE_EXISTINGGROUPS) {
        $a->appwith = $stringman->get_string('eventappwith:group', 'labdefence', null, $trainerlang);
        $a->with = $stringman->get_string('eventwith', 'labdefence', null, $trainerlang);
        $a->participants = labdefence_get_group_appointment_participants_for_calendar(
            (int)$slot->id, $groupid, $trainerid
        );
    } else {
        $a->appwith = $stringman->get_string('eventappwith:single', 'labdefence', null, $trainerlang);
        $a->with = $stringman->get_string('eventwith', 'labdefence', null, $trainerlang);
        $a->participants = labdefence_get_users_of_slot($slot->id, $trainerid, false);
    }
    $eventtitle = $stringman->get_string('eventtitle', 'labdefence', $a, $trainerlang);
    $eventdescription = $stringman->get_string('eventtemplatewithoutlinks', 'labdefence', $a, $trainerlang);

    if (!empty($primary->teacherapplicanteventid)) {
        labdefence_change_calendarevent(
            array((int)$primary->teacherapplicanteventid), $labdefence, $eventtitle, $eventdescription,
            LABDEFENCE_CALENDAR_EVENTTYPE_APPOINTMENT, $trainerid, $slot->starttime, $slot->duration, 0,
            (int)$primary->id
        );
    } else {
        $primary->teacherapplicanteventid = labdefence_create_calendarevent(
            $labdefence, $eventtitle, $eventdescription, LABDEFENCE_CALENDAR_EVENTTYPE_APPOINTMENT,
            $trainerid, $slot->starttime, $slot->duration, 0, (int)$primary->id
        );
        $DB->set_field('labdefence_slot_appointments', 'teacherapplicanteventid',
            (int)$primary->teacherapplicanteventid, array('id' => (int)$primary->id));
    }
}

/**
 * Compatibility wrapper for existing callers. The implementation is scope
 * based rather than row based so a group cannot create duplicate external
 * mentor events when one non-anchor member is removed.
 */
function labdefence_change_calendarevent_selected_mentor($trainerid, $course, $cm, $labdefence, $appointment, $slot): void {
    // Compatibility entry point. Never mutate appointment-owned event anchors
    // directly here: the public refresher acquires the mentor and scope locks
    // before reading rows, which prevents concurrent callers from creating two
    // canonical events for the same scope.
    labdefence_refresh_selected_mentor_calendar_event((int)$labdefence->id, (int)$slot->id, (int)$trainerid,
        (int)$appointment->groupid, !empty($appointment->teacherapplicanteventid)
            ? (int)$appointment->teacherapplicanteventid : 0);
}

/**
 * Rebuilds a persistent slot-trainer event while the caller holds the calendar
 * mentor lock for (labdefence, slot, trainer). This is the internal half of
 * labdefence_refresh_slot_trainer_calendar_event(); keeping it separate lets
 * labdefence_refresh_selected_mentor_calendar_event() perform an external ->
 * persistent transition without attempting to re-acquire a non-reentrant lock.
 *
 * @param stdClass $cm
 * @param stdClass $labdefence
 * @param int $slotid
 * @param int $trainerid
 * @return void
 */
function labdefence_refresh_slot_trainer_calendar_event_locked(stdClass $cm, stdClass $labdefence,
        int $slotid, int $trainerid): void {
    global $DB;

    $slottrainer = $DB->get_record('labdefence_slot_trainer',
        array('slotid' => $slotid, 'trainerid' => $trainerid));
    if (!$slottrainer) {
        return;
    }

    // Keep the external -> persistent ownership transition atomic. A failed
    // Calendar write must not leave an existing booking without any mentor
    // event after its appointment-owned anchors have been cleared.
    $transaction = $DB->start_delegated_transaction();
    try {
        // A trainer row is the canonical calendar owner. If this mentor was
        // previously external, remove any appointment-owned duplicate event
        // before rebuilding the persistent event from appointment rows.
        labdefence_clear_external_selected_mentor_events_for_persistent_trainer($slottrainer);

        $course = $DB->get_record('course', array('id' => $cm->course), '*', MUST_EXIST);
        $slot = labdefence_get_owned_slot_or_fail($slotid, (int)$labdefence->id);
        $appointment = $DB->get_record('labdefence_slot_appointments',
            array('slotid' => $slotid, 'teacherapplicantid' => $trainerid),
            'id, slotid, userid, groupid, eventid, teacherapplicantid, teacherapplicanteventid');
        if (!$appointment) {
            // Preserve the documented shared legacy behavior for pre-mentor-choice
            // rows. They are visible only to persistent trainers.
            $appointment = $DB->get_record_select('labdefence_slot_appointments',
                'slotid = :slotid AND teacherapplicantid IS NULL', array('slotid' => $slotid),
                'id, slotid, userid, groupid, eventid, teacherapplicantid, teacherapplicanteventid', IGNORE_MISSING);
        }
        if ($appointment) {
            // Call the persistent event builder directly. Routing through
            // labdefence_add_event_appointment_trainer() would re-enter this
            // refresh function for persistent trainers.
            labdefence_change_calendarevent_trainer($trainerid, $course, $cm, $labdefence, $appointment, $slot);
            $transaction->allow_commit();
            return;
        }

        labdefence_calendar_delete_events(array('id' => $slottrainer->eventid));
        if (!isset($labdefence->nocalendareventslotcreation) || !$labdefence->nocalendareventslotcreation) {
            $slottrainer->eventid = labdefence_add_event_slot($cm->id, $slotid, $trainerid);
        } else {
            $slottrainer->eventid = null;
        }
        $DB->update_record('labdefence_slot_trainer', $slottrainer);
        $transaction->allow_commit();
    } catch (Throwable $e) {
        $transaction->rollback($e);
        throw $e;
    }
}

/**
 * Restores or updates the event for one persistent slot trainer after a booking
 * is removed. The mentor lock serializes this with external selected-mentor
 * scope refreshes and trainer-role transitions in the same slot.
 *
 * @param int $cmid
 * @param int $slotid
 * @param int $trainerid
 * @return void
 */
function labdefence_refresh_slot_trainer_calendar_event(int $cmid, int $slotid, int $trainerid): void {
    global $DB;

    if ($slotid <= 0 || $trainerid <= 0) {
        return;
    }
    $cm = get_coursemodule_from_id('labdefence', $cmid, 0, false, MUST_EXIST);
    $labdefence = $DB->get_record('labdefence', array('id' => $cm->instance), '*', MUST_EXIST);
    $mentorlock = labdefence_acquire_calendar_mentor_lock((int)$labdefence->id, $slotid, $trainerid);
    try {
        // All reads that decide persistent event ownership happen after the
        // mentor lifecycle lock has been acquired.
        labdefence_refresh_slot_trainer_calendar_event_locked($cm, $labdefence, $slotid, $trainerid);
    } finally {
        labdefence_release_calendar_lock($mentorlock);
    }
}

/**
 * Refreshes the calendar event for a mentor selected on an appointment.
 *
 * A persistent labdefence_slot_trainer uses the existing slot-trainer event. A
 * mentor selected by a group rule but not stored in labdefence_slot_trainer uses
 * one appointment-owned event. The latter is deliberately moved to a remaining
 * appointment before an anchor row is deleted, so group membership updates do
 * not leave a stale event or expose removed participants.
 *
 * Calendar ownership is serialized in two layers:
 * - mentor lock: all lifecycle changes for one (labdefence, slot, trainer);
 * - scope lock: one external (labdefence, slot, group, trainer) event.
 *
 * Both are acquired before the first appointment/anchor read and are held until
 * event DML and teacherapplicanteventid updates commit.
 *
 * @param int $labdefenceid
 * @param int $slotid
 * @param int $trainerid
 * @param int $groupid
 * @param int $eventid Event id carried by an appointment that was just removed.
 * @return void
 */
function labdefence_refresh_selected_mentor_calendar_event(int $labdefenceid, int $slotid, int $trainerid,
        int $groupid = 0, int $eventid = 0): void {
    global $DB;

    if ($labdefenceid <= 0 || $slotid <= 0 || $trainerid <= 0 || $groupid < 0) {
        return;
    }

    // Acquire before reading slot/trainer/appointment rows. A delegated DB
    // transaction alone cannot serialize two web or observer requests that
    // start after the corresponding booking transaction has committed.
    $mentorlock = labdefence_acquire_calendar_mentor_lock($labdefenceid, $slotid, $trainerid);
    $scopelock = null;
    try {
        $slot = labdefence_get_owned_slot_or_fail($slotid, $labdefenceid);
        $labdefence = $DB->get_record('labdefence', array('id' => $labdefenceid), '*', MUST_EXIST);
        $cm = get_coursemodule_from_instance('labdefence', $labdefence->id, $labdefence->course, false, MUST_EXIST);
        $course = $DB->get_record('course', array('id' => $labdefence->course), '*', MUST_EXIST);

        if ($DB->record_exists('labdefence_slot_trainer', array('slotid' => $slotid, 'trainerid' => $trainerid))) {
            // Explicit external -> persistent transition. The persistent event
            // becomes canonical and all appointment-owned anchors are removed.
            labdefence_refresh_slot_trainer_calendar_event_locked($cm, $labdefence, $slotid, $trainerid);
            return;
        }

        $scopelock = labdefence_acquire_calendar_scope_lock($labdefenceid, $slotid, $groupid, $trainerid);
        // Canonicalising external anchors can delete stale duplicate events and
        // create/update one replacement. Keep the scope atomic after both
        // lifecycle locks are held.
        $transaction = $DB->start_delegated_transaction();
        try {
            labdefence_sync_external_selected_mentor_calendar_event($trainerid, $course, $cm, $labdefence, $slot,
                $groupid, $eventid);
            $transaction->allow_commit();
        } catch (Throwable $e) {
            $transaction->rollback($e);
            throw $e;
        }
    } finally {
        labdefence_release_calendar_lock($scopelock);
        labdefence_release_calendar_lock($mentorlock);
    }
}

function labdefence_add_event_appointment_trainer($cmid, $appointment, $trainerid = null) {
    global $DB;

    if (is_number($appointment)) {
        $appointment = $DB->get_record('labdefence_slot_appointments', array('id' => $appointment), '*', MUST_EXIST);
    }
    $slotid = (int)$appointment->slotid;

    if (!$trainerid) {
        // Legacy/shared appointments are represented only by persistent slot
        // trainers. Refresh each canonical trainer event once.
        foreach (labdefence_get_slot_trainers($slotid) as $persistenttrainerid) {
            labdefence_refresh_slot_trainer_calendar_event((int)$cmid, $slotid, (int)$persistenttrainerid);
        }
    } else if ($DB->record_exists('labdefence_slot_trainer', array('slotid' => $slotid, 'trainerid' => (int)$trainerid))) {
        labdefence_refresh_slot_trainer_calendar_event((int)$cmid, $slotid, (int)$trainerid);
    } else {
        $cm = get_coursemodule_from_id('labdefence', $cmid, 0, false, MUST_EXIST);
        $labdefence = $DB->get_record('labdefence', array('id' => $cm->instance), '*', MUST_EXIST);
        labdefence_refresh_selected_mentor_calendar_event((int)$labdefence->id, $slotid, (int)$trainerid,
            (int)$appointment->groupid, !empty($appointment->teacherapplicanteventid)
                ? (int)$appointment->teacherapplicanteventid : 0);
    }

    return true;
}

/**
 * Updates a comment only for an appointment owned by the expected activity and
 * by the participant performing the action.
 *
 * @param int $appid
 * @param string|null $comments
 * @param int $labdefenceid
 * @param int $userid
 * @return bool
 */
function labdefence_update_comments($appid, $comments, $labdefenceid, $userid) {
    global $DB;

    $appointment = labdefence_get_owned_appointment_or_fail((int)$appid, (int)$labdefenceid);
    if ((int)$appointment->userid !== (int)$userid) {
        throw new moodle_exception('invalidappointment', 'labdefence');
    }
    $appointment->comments = isset($comments) ? $comments : '';
    return $DB->update_record('labdefence_slot_appointments', $appointment);
}

function labdefence_update_slot($data) {
    global $DB;

    $slot = new stdClass();

    $modified = false;
    $trainermodified = false;
    if ($data->mod_visible == 1) {
        $allslotsvisible = $data->visible;
        $modified = true;
    }
    if ($data->mod_trainerid == 1) {
        $trainermodified = true;
    }
    if ($data->mod_visibility == 1) {
        $slot->visibility = $data->visibility;
        $modified = true;
    }
    if ($data->mod_location == 1) {
        $slot->location = $data->location;
        $modified = true;
    }
    if ($data->mod_locationlink == 1) {
        $slot->locationlink = $data->locationlink;
        $modified = true;
    }
    if ($data->mod_maxparticipants == 1) {
        $slot->maxparticipants = $data->maxparticipants;
        $modified = true;
    }
    if ($data->mod_availablefrom == 1) {
        if (is_array($data->availablefrom)) {
            $slot->availablefrom = 0;
        } else {
            $slot->availablefrom = $data->availablefrom;
        }
        $modified = true;
    }
    if ($data->mod_teachervisible == 1) {
        $slot->teachervisible = $data->teachervisible;
        $modified = true;
    }
    if ($data->mod_comments == 1) {
        $slot->comments = $data->comments;
        $modified = true;
    }

    if ($modified || $trainermodified) {
        $labdefence = labdefence_get_labdefence();
        $requestedtrainerids = $trainermodified && isset($data->trainerid) && is_array($data->trainerid)
            ? array_values(array_unique(array_filter(array_map('intval', $data->trainerid)))) : array();
        foreach ($data->slots as $slotid) {
            $slot->id = $slotid;
            if ($data->mod_maxparticipants == 1) {
                // $slot is reused across the bulk loop; reset the requested raw
                // value after a previous slot may have retained its old value.
                $slot->maxparticipants = (int)$data->maxparticipants;
            }
            $capacitytransaction = null;
            $freeslots = 0;
            $trainerfreeslots = 0;
            $insertedtrainerids = array();
            // Removed persistent trainer events are transitioned after commit
            // into appointment-owned selected-mentor events where bookings
            // still select that mentor. Keep the old event id until the new
            // canonical owner has been recorded.
            $removedtrainercontexts = array();
            if ($data->mod_maxparticipants == 1) {
                $capacitytransaction = $DB->start_delegated_transaction();
                $lockedslot = labdefence_lock_slot_for_booking((int)$slotid, (int)$labdefence->id);
                $maxparticipants = (int)$lockedslot->maxparticipants;
                $oldcapacity = labdefence_get_effective_slot_capacity($lockedslot);
            } else {
                $maxparticipants = $DB->get_field('labdefence_slots', 'maxparticipants', array('id' => $slotid));
            }
            $appcount = labdefence_count_slotappointments(array($slotid));
            $slotmodified = (int)$maxparticipants != (int)$data->maxparticipants;
            // Do not lower *effective* capacity below current bookings. The
            // raw maxparticipants field can remain 1 with two trainers, because
            // the shared helper supplies the second parallel place.
            if ($data->mod_maxparticipants == 1) {
                $prospective = clone $lockedslot;
                $prospective->maxparticipants = (int)$data->maxparticipants;
                $newcapacity = labdefence_get_effective_slot_capacity($prospective);
                if ($newcapacity > 0 && $appcount > $newcapacity) {
                    $slot->maxparticipants = $maxparticipants;
                } else if ($newcapacity > $oldcapacity) {
                    // Promotion is deliberately deferred until after the locked
                    // capacity update commits; it then re-locks and rechecks.
                    $freeslots = max(0, $newcapacity - (int)$appcount);
                }
            }
            if ($appcount) {
                $slot->visible = 1;
                $slotmodified = true;
            } else {
                if (isset($allslotsvisible)) {
                    $slot->visible = $allslotsvisible;
                    $slotmodified = true;
                } else {
                    unset($slot->visible);
                }
            }

            if ($slotmodified  || $modified) {
                $DB->update_record('labdefence_slots', $slot);
            }
            if ($capacitytransaction) {
                $capacitytransaction->allow_commit();
                $capacitytransaction = null;
            }
            if ($freeslots > 0 && labdefence_hasqueue($labdefence->id)) {
                for ($i = 0; $i < $freeslots; $i++) {
                    $promotion = labdefence_promote_next_queue_entry((int)$slotid);
                    if ($promotion['status'] !== 'booked') {
                        break;
                    }
                }
            }

            if ($trainermodified) {
                // Trainer rows and their calendar representations must change
                // atomically under the same slot lock used by bookings.
                $trainertransaction = $DB->start_delegated_transaction();
                try {
                    $lockedtrainerslot = labdefence_lock_slot_for_booking((int)$slotid, (int)$labdefence->id);
                    $trainers = labdefence_get_slot_trainers($slot->id);
                    $trainercapacitybefore = labdefence_get_effective_slot_capacity($lockedtrainerslot, count($trainers));
                    $trainerappcount = labdefence_count_slotappointments(array($slotid));
                    $requestedcapacity = labdefence_get_effective_slot_capacity($lockedtrainerslot,
                        count($requestedtrainerids));
                    if ($requestedcapacity > 0 && $trainerappcount > $requestedcapacity) {
                        // Do not let a trainer removal make an already booked
                        // slot over-capacity. Retain capacity through the raw
                        // setting rather than creating an invalid state.
                        $lockedtrainerslot->maxparticipants = max((int)$lockedtrainerslot->maxparticipants,
                            $trainerappcount);
                        $DB->update_record('labdefence_slots', (object)array(
                            'id' => (int)$slotid,
                            'maxparticipants' => (int)$lockedtrainerslot->maxparticipants,
                        ));
                    }
                if ($deletions = array_diff($trainers, $requestedtrainerids)) {
                    list($insql, $inparams) = $DB->get_in_or_equal($deletions, SQL_PARAMS_NAMED);
                    $removedtrainers = $DB->get_records_select('labdefence_slot_trainer',
                        'slotid = ' . (int)$slot->id . ' AND trainerid ' . $insql, $inparams, '', 'trainerid, eventid');
                    foreach ($removedtrainers as $removedtrainer) {
                        $removedtrainercontexts[(int)$removedtrainer->trainerid] = !empty($removedtrainer->eventid)
                            ? (int)$removedtrainer->eventid : 0;
                    }
                    // Do not delete the old calendar event yet. After commit it
                    // is either moved to one external selected-mentor anchor or
                    // deleted only when no retained appointment selects this
                    // trainer. This prevents a live booking silently vanishing
                    // from the mentor's calendar.
                    $DB->delete_records_select(
                        'labdefence_slot_trainer', 'slotid = ' . (int)$slot->id . ' AND trainerid ' . $insql, $inparams
                    );
                    if ($labdefence->includetraineringroups && ($labdefence->isgrouplabdefence == LABDEFENCE_GROUPMODE_NEWGROUPBOOKING ||
                        $labdefence->isgrouplabdefence == LABDEFENCE_GROUPMODE_NEWGROUPSLOT)) {
                        foreach ($deletions as $trainerid) {
                            labdefence_groupsynchronization($slot->id, $trainerid, 'remove');
                        }
                    }
                }
                if ($inserts = array_diff($requestedtrainerids, $trainers)) {
                    $record = new stdClass();
                    foreach ($inserts as $trainerid) {
                        $record->slotid = $slotid;
                        $record->trainerid = $trainerid;
                        $DB->insert_record('labdefence_slot_trainer', $record);
                        // Do not rebuild an appointment event from an arbitrary
                        // existing booking here. A newly persistent trainer may
                        // not be the mentor selected by those participants. The
                        // post-commit refresh below creates an empty slot event
                        // unless appointment rows explicitly select this trainer.
                        $insertedtrainerids[] = (int)$trainerid;
                        if ($labdefence->includetraineringroups && ($labdefence->isgrouplabdefence == LABDEFENCE_GROUPMODE_NEWGROUPBOOKING ||
                                $labdefence->isgrouplabdefence == LABDEFENCE_GROUPMODE_NEWGROUPSLOT)) {
                            labdefence_groupsynchronization($slot->id, $trainerid, 'add');
                        }
                    }
                }
                $trainercapacityafter = labdefence_get_effective_slot_capacity($lockedtrainerslot, count($requestedtrainerids));
                $trainertransaction->allow_commit();
                // Adding trainer rows can increase effective capacity even when
                // raw maxparticipants is unchanged. Promote only after the DML
                // transaction commits; each promotion takes fresh locks.
                if ($trainercapacityafter > $trainercapacitybefore) {
                    $currentappcount = labdefence_count_slotappointments(array($slotid));
                    $trainerfreeslots = max(0, $trainercapacityafter - $currentappcount);
                }
                } catch (Throwable $e) {
                    $trainertransaction->rollback($e);
                    throw $e;
                }
            }
            // Persistent -> external selected-mentor transition. Existing
            // appointments retain their chosen mentor after that trainer is
            // removed from labdefence_slot_trainer. Removing the persistent
            // role does not retroactively cancel those bookings; any future
            // selection is governed by the current resolver/group-rule policy.
            // Move (or create) one appointment-owned event per booking scope before the obsolete
            // persistent event is discarded.
            foreach ($removedtrainercontexts as $removedtrainerid => $oldtrainereventid) {
                $groupids = labdefence_get_selected_mentor_groupids((int)$slotid, (int)$removedtrainerid);
                if (!$groupids) {
                    if ($oldtrainereventid > 0) {
                        labdefence_calendar_delete_events(array('id' => $oldtrainereventid));
                    }
                    continue;
                }
                $carriedeventid = (int)$oldtrainereventid;
                foreach ($groupids as $groupid) {
                    labdefence_refresh_selected_mentor_calendar_event((int)$labdefence->id, (int)$slotid,
                        (int)$removedtrainerid, (int)$groupid, $carriedeventid);
                    // A persistent slot event can be rehomed only once. Further
                    // group scopes receive their own canonical event.
                    $carriedeventid = 0;
                }
            }

            if ($trainerfreeslots > 0 && labdefence_hasqueue($labdefence->id)) {
                for ($i = 0; $i < $trainerfreeslots; $i++) {
                    $promotion = labdefence_promote_next_queue_entry((int)$slotid);
                    if ($promotion['status'] !== 'booked') {
                        break;
                    }
                }
            }
            // The slot-trainer refresh reads appointment rows scoped to the
            // trainer. It therefore cannot disclose a group that selected a
            // different mentor when a manager adds a new trainer.
            foreach ($insertedtrainerids as $trainerid) {
                labdefence_refresh_slot_trainer_calendar_event((int)$data->id, (int)$slotid, (int)$trainerid);
            }
            if ($apps = $DB->get_records('labdefence_slot_appointments', array('slotid' => $slotid))) {
                // Add or update appointment events for participants.
                foreach ($apps as $app) {
                    labdefence_add_event_appointment($data->id, $app);
                }
            } else {
                // If empty slots events are activated create them now for this slot.
                $updatedslot = $DB->get_record('labdefence_slots', array('id' => $slotid));
                if (!$nocalendareventslotcreation = $DB->get_field('labdefence', 'nocalendareventslotcreation',
                    array('id' => $updatedslot->labdefenceid))) {
                    $trainers = $DB->get_records('labdefence_slot_trainer', array('slotid' => $slotid));
                    foreach ($trainers as $trainer) {
                        labdefence_add_event_slot($data->id, $updatedslot, $trainer->trainerid, $trainer->eventid);
                    }
                }
            }
        }
    }

    return $data->slots;
}


/**
 * Move a slot in time and rebuild every related calendar event.
 *
 * This keeps the existing labdefence_slot_appointments rows, comments,
 * selected mentors, trainer rows, queues and representative policy intact. It
 * is intended for small timetable corrections where recreating a consultation
 * would be noisy and error-prone.
 *
 * @param int $slotid Slot to move.
 * @param int $starttime New unix start timestamp.
 * @param int $duration New duration in seconds.
 * @param int $labdefenceid Owning Lab Defence id.
 * @param int $cmid Course-module id, used for event rebuilds.
 * @return bool
 */
function labdefence_reschedule_slot(int $slotid, int $starttime, int $duration, int $labdefenceid, int $cmid): bool {
    global $DB;

    if ($slotid <= 0 || $labdefenceid <= 0 || $cmid <= 0 || $starttime <= 0 || $duration <= 0) {
        return false;
    }

    $transaction = $DB->start_delegated_transaction();
    try {
        $slot = labdefence_lock_slot_for_booking($slotid, $labdefenceid);
        $slot->starttime = $starttime;
        $slot->duration = $duration;
        $DB->update_record('labdefence_slots', (object)array(
            'id' => $slotid,
            'starttime' => $starttime,
            'duration' => $duration,
        ));
        $transaction->allow_commit();
    } catch (Throwable $e) {
        $transaction->rollback($e);
        throw $e;
    }

    $labdefence = $DB->get_record('labdefence', array('id' => $labdefenceid), '*', MUST_EXIST);

    // Rebuild participant, persistent-trainer and selected-mentor calendar
    // events from the persisted appointment rows. This handles empty slots too:
    // labdefence_refresh_slot_calendar_after_unregistration recreates slot-owned
    // trainer events when there are no appointments and empty slot events are enabled.
    labdefence_refresh_slot_calendar_after_unregistration($slotid, $labdefence);

    return true;
}

function labdefence_delete_appointment_slot($id) {
    global $DB, $USER;

    $slot = $DB->get_record('labdefence_slots', array('id' => (int)$id), '*', IGNORE_MISSING);
    if (!$slot) {
        return false;
    }
    $labdefence = $DB->get_record('labdefence', array('id' => $slot->labdefenceid), '*', MUST_EXIST);
    $transaction = $DB->start_delegated_transaction();
    try {
        labdefence_lock_slot_for_booking((int)$slot->id, (int)$labdefence->id);
        $appointments = $DB->get_records('labdefence_slot_appointments', array('slotid' => (int)$slot->id));
        $notifiedusers = 0;
        $slotx = new labdefence_slot((int)$slot->id);
        foreach ($appointments as $appointment) {
            labdefence_calendar_delete_events(array('id' => $appointment->eventid));
            if (!empty($appointment->teacherapplicanteventid)) {
                labdefence_calendar_delete_events(array('id' => $appointment->teacherapplicanteventid));
            }
            $notifiedusers++;
        }
        foreach ($DB->get_records('labdefence_slot_queues', array('slotid' => (int)$slot->id)) as $queueentry) {
            labdefence_calendar_delete_events(array('id' => $queueentry->eventid));
        }
        foreach ($DB->get_records('labdefence_slot_trainer', array('slotid' => (int)$slot->id)) as $slottrainer) {
            labdefence_calendar_delete_events(array('id' => $slottrainer->eventid));
        }
        $DB->delete_records('labdefence_slot_appointments', array('slotid' => (int)$slot->id));
        $DB->delete_records('labdefence_slot_queues', array('slotid' => (int)$slot->id));
        $DB->delete_records('labdefence_slot_trainer', array('slotid' => (int)$slot->id));
        $DB->delete_records('labdefence_slots', array('id' => (int)$slot->id));
        $transaction->allow_commit();
        return $notifiedusers;
    } catch (Throwable $e) {
        $transaction->rollback($e);
        throw $e;
    }
}

function labdefence_delete_appointment($id) {
    global $DB, $USER;

    $appointment = $DB->get_record('labdefence_slot_appointments', array('id' => (int)$id), '*', IGNORE_MISSING);
    if (!$appointment) {
        return false;
    }
    $slot = $DB->get_record('labdefence_slots', array('id' => $appointment->slotid), '*', MUST_EXIST);
    $labdefence = $DB->get_record('labdefence', array('id' => $slot->labdefenceid), '*', MUST_EXIST);
    $groupid = (int)$appointment->groupid;
    $entitylock = labdefence_acquire_activity_booking_lock((int)$labdefence->id, (int)$appointment->userid, $groupid);
    try {
        $transaction = $DB->start_delegated_transaction();
        try {
            labdefence_lock_slot_for_booking((int)$slot->id, (int)$labdefence->id);
            $appointment = $DB->get_record('labdefence_slot_appointments', array('id' => (int)$id), '*', IGNORE_MISSING);
            if (!$appointment) {
                $transaction->allow_commit();
                return false;
            }
            $selectedmentorid = !empty($appointment->teacherapplicantid) ? (int)$appointment->teacherapplicantid : 0;
            $selectedmentoreventid = !empty($appointment->teacherapplicanteventid) ? (int)$appointment->teacherapplicanteventid : 0;
            if (!empty($appointment->eventid)) {
                labdefence_calendar_delete_events(array('id' => $appointment->eventid));
            }
            $DB->delete_records('labdefence_slot_appointments', array('id' => $appointment->id));
            $transaction->allow_commit();
        } catch (Throwable $e) {
            $transaction->rollback($e);
            throw $e;
        }
    } finally {
        labdefence_release_activity_booking_lock($entitylock);
    }
    if ($selectedmentorid) {
        labdefence_refresh_selected_mentor_calendar_event((int)$labdefence->id, (int)$slot->id, $selectedmentorid,
            $groupid, $selectedmentoreventid);
    }
    labdefence_refresh_slot_calendar_after_unregistration((int)$slot->id, $labdefence);
    return true;
}

function labdefence_delete_appointment_group($slotid, $groupid) {
    global $DB, $USER;

    $slot = $DB->get_record('labdefence_slots', array('id' => (int)$slotid), '*', MUST_EXIST);
    $labdefence = $DB->get_record('labdefence', array('id' => $slot->labdefenceid), '*', MUST_EXIST);
    $groupid = (int)$groupid;
    $entitylock = labdefence_acquire_activity_booking_lock((int)$labdefence->id, 0, $groupid);
    try {
        $mentorcontexts = array();
        $transaction = $DB->start_delegated_transaction();
        try {
            labdefence_lock_slot_for_booking((int)$slotid, (int)$labdefence->id);
            $appointments = $DB->get_records('labdefence_slot_appointments', array('slotid' => (int)$slotid, 'groupid' => $groupid));
            if (!$appointments) {
                $transaction->allow_commit();
                return false;
            }
            foreach ($appointments as $appointment) {
                if (!empty($appointment->eventid)) {
                    labdefence_calendar_delete_events(array('id' => $appointment->eventid));
                }
                if (!empty($appointment->teacherapplicantid)) {
                    $mentorid = (int)$appointment->teacherapplicantid;
                    if (!isset($mentorcontexts[$mentorid])) {
                        $mentorcontexts[$mentorid] = array();
                    }
                    if (!empty($appointment->teacherapplicanteventid)) {
                        // r8 could have left more than one anchor for the same
                        // logical group booking. All appointment rows are being
                        // removed here, so remove every appointment-owned event
                        // rather than carrying only an arbitrary one forward.
                        $mentorcontexts[$mentorid][(int)$appointment->teacherapplicanteventid] =
                            (int)$appointment->teacherapplicanteventid;
                    }
                }
                $DB->delete_records('labdefence_slot_appointments', array('id' => $appointment->id));
            }
            $transaction->allow_commit();
        } catch (Throwable $e) {
            $transaction->rollback($e);
            throw $e;
        }
    } finally {
        labdefence_release_activity_booking_lock($entitylock);
    }
    foreach ($mentorcontexts as $eventids) {
        foreach ($eventids as $eventid) {
            labdefence_calendar_delete_events(array('id' => (int)$eventid));
        }
    }
    labdefence_refresh_slot_calendar_after_unregistration((int)$slotid, $labdefence);
    return true;
}

function labdefence_delete_queue_entry(int $queueid): bool {
    global $DB;

    $entry = $DB->get_record('labdefence_slot_queues', array('id' => $queueid));
    if (!$entry) {
        return false;
    }
    if (!empty($entry->eventid)) {
        labdefence_calendar_delete_events(array('id' => $entry->eventid));
    }
    return (bool)$DB->delete_records('labdefence_slot_queues', array('id' => $queueid));
}

function labdefence_delete_from_queue($slotid, $userid, $groupid = null, $entitylock = null) {
    global $DB;

    $slot = $DB->get_record('labdefence_slots', array('id' => (int)$slotid), '*', IGNORE_MISSING);
    if (!$slot) {
        return false;
    }
    $groupid = $groupid ? (int)$groupid : 0;
    $userid = (int)$userid;
    $ownlock = false;
    if (!$entitylock) {
        $entitylock = labdefence_acquire_activity_booking_lock((int)$slot->labdefenceid, $userid, $groupid);
        $ownlock = true;
    }
    $transaction = $DB->start_delegated_transaction();
    try {
        labdefence_lock_slot_for_booking((int)$slotid, (int)$slot->labdefenceid);
        $conditions = array('slotid' => (int)$slotid);
        if ($groupid) {
            $conditions['groupid'] = $groupid;
        } else {
            $conditions['userid'] = $userid;
        }
        $queueentries = $DB->get_records('labdefence_slot_queues', $conditions);
        if (!$queueentries) {
            $transaction->allow_commit();
            return false;
        }
        foreach ($queueentries as $entry) {
            if (!empty($entry->eventid)) {
                labdefence_calendar_delete_events(array('id' => $entry->eventid));
            }
        }
        $DB->delete_records('labdefence_slot_queues', $conditions);
        $transaction->allow_commit();
        return true;
    } catch (Throwable $e) {
        $transaction->rollback($e);
        throw $e;
    } finally {
        if ($ownlock) {
            labdefence_release_activity_booking_lock($entitylock);
        }
    }
}

function labdefence_delete_user_from_any_queue($labdefenceid, $userid, $groupid = null,
        $entitylock = null, bool $slotsalreadylocked = false, ?int $labitemid = null) {
    global $DB;

    $labdefenceid = (int)$labdefenceid;
    $userid = (int)$userid;
    $groupid = $groupid ? (int)$groupid : 0;
    $ownlock = false;
    if (!$entitylock) {
        $entitylock = labdefence_acquire_activity_booking_lock($labdefenceid, $userid, $groupid);
        $ownlock = true;
    }

    $loadentries = static function() use ($DB, $labdefenceid, $userid, $groupid, $labitemid): array {
        $labwhere = $labitemid ? ' AND q.labitemid = :labitemid' : '';
        if ($groupid) {
            $sql = 'SELECT q.id, q.eventid, q.slotid
                      FROM {labdefence_slot_queues} q
                      JOIN {labdefence_slots} s ON s.id = q.slotid
                     WHERE s.labdefenceid = :labdefenceid AND q.groupid = :groupid' . $labwhere;
            $params = array('labdefenceid' => $labdefenceid, 'groupid' => $groupid);
        } else {
            $sql = 'SELECT q.id, q.eventid, q.slotid
                      FROM {labdefence_slot_queues} q
                      JOIN {labdefence_slots} s ON s.id = q.slotid
                     WHERE s.labdefenceid = :labdefenceid AND q.userid = :userid' . $labwhere;
            $params = array('labdefenceid' => $labdefenceid, 'userid' => $userid);
        }
        if ($labitemid) {
            $params['labitemid'] = (int)$labitemid;
        }
        return $DB->get_records_sql($sql, $params);
    };

    $transaction = $DB->start_delegated_transaction();
    try {
        $entries = $loadentries();
        if (!$entries) {
            $transaction->allow_commit();
            return true;
        }
        if (!$slotsalreadylocked) {
            $slotids = array_map(static fn($entry) => (int)$entry->slotid, $entries);
            labdefence_lock_slots_for_booking($slotids, $labdefenceid);
            // The activity lock prevents new rows for this subject. Re-read after
            // the deterministic slot locks so a stale caller cannot delete rows
            // that were already consumed by another promotion.
            $entries = $loadentries();
        }
        foreach ($entries as $entry) {
            if (!empty($entry->eventid)) {
                labdefence_calendar_delete_events(array('id' => $entry->eventid));
            }
            $DB->delete_records('labdefence_slot_queues', array('id' => (int)$entry->id));
        }
        $transaction->allow_commit();
        return true;
    } catch (Throwable $e) {
        $transaction->rollback($e);
        throw $e;
    } finally {
        if ($ownlock) {
            labdefence_release_activity_booking_lock($entitylock);
        }
    }
}


/**
 * Whether the activity uses Lab Defence routing.
 */
function labdefence_labdefence_enabled(stdClass $labdefence): bool {
    return true;
}

/**
 * Product policy for new Lab Defence queue intents.
 *
 * Historical queue rows remain readable/promotable for compatibility, while new
 * Lab Defence bookings use explicit direct booking only. Legacy Lab Defence keeps
 * its configured queue behaviour unchanged.
 */
function labdefence_labdefence_queue_enabled(stdClass $labdefence): bool {
    return false;
}

/** Lab Defence R23.8.2 requires an explicit concrete teacher selection. */
function labdefence_labdefence_any_trainer_enabled(stdClass $labdefence): bool {
    return false;
}

/**
 * Count active logical defence intents. Historical attended/no-show rows do not count.
 * Queue rows are active while they exist. Existing Moodle group physical member rows
 * are collapsed by slot id.
 *
 * @param int $labdefenceid
 * @param int|null $userid
 * @param int|null $groupid
 * @param int $excludequeueslotid Queue slot to ignore while promoting its own entry.
 */
function labdefence_labdefence_count_active_bookings(int $labdefenceid, ?int $userid = null,
        ?int $groupid = null, int $excludequeueslotid = 0, ?int $labitemid = null,
        int $excludeappointmentslotid = 0): int {
    global $DB;

    $subjectid = $groupid ? (int)$groupid : (int)$userid;
    if ($subjectid <= 0) {
        return 0;
    }

    $params = ['labdefenceid' => $labdefenceid, 'subjectid' => $subjectid];
    $subjectwhere = $groupid ? 'a.groupid = :subjectid' : 'a.userid = :subjectid';
    $appointmentextra = '';
    if ($labitemid) {
        $appointmentextra .= ' AND a.labitemid = :alabitemid';
        $params['alabitemid'] = (int)$labitemid;
    }
    if ($excludeappointmentslotid > 0) {
        $appointmentextra .= ' AND a.slotid <> :excludeappointmentslotid';
        $params['excludeappointmentslotid'] = $excludeappointmentslotid;
    }
    $activeappointments = $DB->get_fieldset_sql(
        'SELECT DISTINCT a.slotid
           FROM {labdefence_slot_appointments} a
           JOIN {labdefence_slots} s ON s.id = a.slotid
          WHERE s.labdefenceid = :labdefenceid
            AND ' . $subjectwhere . '
            AND a.attended IS NULL' . $appointmentextra,
        $params
    );

    $queueparams = ['qlabdefenceid' => $labdefenceid, 'qsubjectid' => $subjectid];
    $queuesubjectwhere = $groupid ? 'q.groupid = :qsubjectid' : 'q.userid = :qsubjectid';
    $queueextra = '';
    if ($labitemid) {
        $queueextra .= ' AND q.labitemid = :qlabitemid';
        $queueparams['qlabitemid'] = (int)$labitemid;
    }
    if ($excludequeueslotid > 0) {
        $queueextra .= ' AND q.slotid <> :excludequeueslotid';
        $queueparams['excludequeueslotid'] = $excludequeueslotid;
    }
    $activequeues = $DB->get_fieldset_sql(
        'SELECT DISTINCT q.slotid
           FROM {labdefence_slot_queues} q
           JOIN {labdefence_slots} s ON s.id = q.slotid
          WHERE s.labdefenceid = :qlabdefenceid
            AND ' . $queuesubjectwhere . $queueextra,
        $queueparams
    );

    return count($activeappointments) + count($activequeues);
}

/**
 * Return the first active appointment/queue that overlaps a target interval.
 * Queue intents are treated as time reservations as well: a later promotion
 * must never produce two simultaneous defences for one logical subject.
 *
 * @return array{kind:string,slotid:int,labitemid:int,starttime:int,duration:int}|null
 */
function labdefence_labdefence_find_time_conflict(int $labdefenceid, int $starttime, int $duration,
        ?int $userid = null, ?int $groupid = null, int $excludeappointmentslotid = 0,
        int $excludequeueslotid = 0): ?array {
    global $DB;

    $subjectid = $groupid ? (int)$groupid : (int)$userid;
    if ($subjectid <= 0 || $duration <= 0) {
        return null;
    }
    $endtime = $starttime + $duration;

    $params = [
        'labdefenceid' => $labdefenceid,
        'subjectid' => $subjectid,
        'targetstart' => $starttime,
        'targetend' => $endtime,
    ];
    $subjectwhere = $groupid ? 'a.groupid = :subjectid' : 'a.userid = :subjectid';
    $exclude = '';
    if ($excludeappointmentslotid > 0) {
        $exclude = ' AND a.slotid <> :excludeappointmentslotid';
        $params['excludeappointmentslotid'] = $excludeappointmentslotid;
    }
    $appointment = $DB->get_record_sql(
        'SELECT a.id, a.slotid, a.labitemid, s.starttime, s.duration
           FROM {labdefence_slot_appointments} a
           JOIN {labdefence_slots} s ON s.id = a.slotid
          WHERE s.labdefenceid = :labdefenceid
            AND ' . $subjectwhere . '
            AND a.attended IS NULL
            AND s.starttime < :targetend
            AND (s.starttime + s.duration) > :targetstart' . $exclude . '
       ORDER BY s.starttime ASC, a.id ASC',
        $params, IGNORE_MULTIPLE
    );
    if ($appointment) {
        return [
            'kind' => 'appointment',
            'slotid' => (int)$appointment->slotid,
            'labitemid' => (int)$appointment->labitemid,
            'starttime' => (int)$appointment->starttime,
            'duration' => (int)$appointment->duration,
        ];
    }

    $params = [
        'labdefenceid' => $labdefenceid,
        'subjectid' => $subjectid,
        'targetstart' => $starttime,
        'targetend' => $endtime,
    ];
    $subjectwhere = $groupid ? 'q.groupid = :subjectid' : 'q.userid = :subjectid';
    $exclude = '';
    if ($excludequeueslotid > 0) {
        $exclude = ' AND q.slotid <> :excludequeueslotid';
        $params['excludequeueslotid'] = $excludequeueslotid;
    }
    $queue = $DB->get_record_sql(
        'SELECT q.id, q.slotid, q.labitemid, s.starttime, s.duration
           FROM {labdefence_slot_queues} q
           JOIN {labdefence_slots} s ON s.id = q.slotid
          WHERE s.labdefenceid = :labdefenceid
            AND ' . $subjectwhere . '
            AND s.starttime < :targetend
            AND (s.starttime + s.duration) > :targetstart' . $exclude . '
       ORDER BY s.starttime ASC, q.id ASC',
        $params, IGNORE_MULTIPLE
    );
    if ($queue) {
        return [
            'kind' => 'queue',
            'slotid' => (int)$queue->slotid,
            'labitemid' => (int)$queue->labitemid,
            'starttime' => (int)$queue->starttime,
            'duration' => (int)$queue->duration,
        ];
    }
    return null;
}

/**
 * Return true when the logical subject already has a persisted successful grade
 * for this laboratory. A dedicated reopen record explicitly overrides this.
 */
function labdefence_labdefence_has_graded_lab(int $labdefenceid, int $labitemid, ?int $userid = null,
        ?int $groupid = null): bool {
    global $DB;
    $params = ['labdefenceid' => $labdefenceid, 'labitemid' => $labitemid];
    if ($groupid) {
        $where = 'a.groupid = :subjectid';
        $params['subjectid'] = (int)$groupid;
    } else {
        $where = 'a.userid = :subjectid';
        $params['subjectid'] = (int)$userid;
    }
    return $DB->record_exists_sql(
        'SELECT 1
           FROM {labdefence_slot_appointments} a
           JOIN {labdefence_slots} s ON s.id = a.slotid
          WHERE s.labdefenceid = :labdefenceid
            AND a.labitemid = :labitemid
            AND ' . $where . '
            AND a.grade IS NOT NULL
            AND a.grade >= 0',
        $params
    );
}

function labdefence_labdefence_is_reopened(int $labdefenceid, int $labitemid, ?int $userid = null,
        ?int $groupid = null): bool {
    global $DB;
    $subjecttype = $groupid ? 'group' : 'user';
    $subjectid = $groupid ? (int)$groupid : (int)$userid;
    return $subjectid > 0 && $DB->record_exists('labdefence_lab_reopens', [
        'labdefenceid' => $labdefenceid,
        'labitemid' => $labitemid,
        'subjecttype' => $subjecttype,
        'subjectid' => $subjectid,
    ]);
}

/** Explicit staff action that permits another graded attempt without rewriting history. */
function labdefence_labdefence_allow_redefence(int $labdefenceid, int $labitemid, ?int $userid = null,
        ?int $groupid = null, ?int $allowedby = null): void {
    global $DB, $USER;
    \mod_labdefence\local\labitem_manager::validate_for_labdefence($labdefenceid, $labitemid, false);
    $subjecttype = $groupid ? 'group' : 'user';
    $subjectid = $groupid ? (int)$groupid : (int)$userid;
    if ($subjectid <= 0) {
        throw new invalid_parameter_exception('A user or group subject is required');
    }
    $conditions = [
        'labdefenceid' => $labdefenceid,
        'labitemid' => $labitemid,
        'subjecttype' => $subjecttype,
        'subjectid' => $subjectid,
    ];
    $now = time();
    if ($existing = $DB->get_record('labdefence_lab_reopens', $conditions)) {
        $existing->allowedby = $allowedby ?? (int)$USER->id;
        $existing->timemodified = $now;
        $DB->update_record('labdefence_lab_reopens', $existing);
        return;
    }
    $record = (object)($conditions + [
        'allowedby' => $allowedby ?? (int)$USER->id,
        'timecreated' => $now,
        'timemodified' => $now,
    ]);
    $DB->insert_record('labdefence_lab_reopens', $record);
}

/** Consume reopen permission only after a new successful grade is committed. */
function labdefence_labdefence_consume_reopen(int $labdefenceid, int $labitemid, ?int $userid = null,
        ?int $groupid = null): void {
    global $DB;
    $subjecttype = $groupid ? 'group' : 'user';
    $subjectid = $groupid ? (int)$groupid : (int)$userid;
    if ($subjectid <= 0) {
        return;
    }
    $DB->delete_records('labdefence_lab_reopens', [
        'labdefenceid' => $labdefenceid,
        'labitemid' => $labitemid,
        'subjecttype' => $subjecttype,
        'subjectid' => $subjectid,
    ]);
}

/**
 * Check the activity-level Lab Defence teacher eligibility policy.
 *
 * Open mode accepts every trainer materialised on the slot. Group mode is strict:
 * the selected trainer must share a Moodle group with the student in the activity
 * grouping, or be a member of the authoritative group for group bookings.
 */
function labdefence_labdefence_teacher_allowed(stdClass $labdefence, int $teacherid,
        ?int $userid = null, ?int $groupid = null): bool {
    if (!labdefence_labdefence_enabled($labdefence)) {
        return true;
    }
    $policy = (int)($labdefence->labdefenceteacherpolicy ?? LABDEFENCE_LAB_TEACHERS_ALL);
    if ($policy === LABDEFENCE_LAB_TEACHERS_ALL) {
        return true;
    }
    if ($policy !== LABDEFENCE_LAB_TEACHERS_GROUP || $teacherid <= 0) {
        return false;
    }
    if ($groupid && $groupid > 0) {
        return groups_is_member((int)$groupid, $teacherid);
    }
    if (!$userid || $userid <= 0) {
        return false;
    }
    $cm = get_coursemodule_from_instance('labdefence', (int)$labdefence->id, (int)$labdefence->course,
        false, IGNORE_MISSING);
    if (!$cm) {
        return false;
    }
    $groupingid = !empty($cm->groupingid) ? (int)$cm->groupingid : 0;
    $studentgroups = groups_get_all_groups((int)$labdefence->course, (int)$userid, $groupingid, 'g.id');
    if (!$studentgroups) {
        return false;
    }
    $teachergroups = groups_get_all_groups((int)$labdefence->course, $teacherid, $groupingid, 'g.id');
    if (!$teachergroups) {
        return false;
    }
    return (bool)array_intersect(array_map('intval', array_keys($studentgroups)),
        array_map('intval', array_keys($teachergroups)));
}

/**
 * Validate lab identity and booking eligibility while the logical subject lock is held.
 *
 * @return array{ok:bool,labitem:?stdClass,labvariant:?stdClass,reason:?string}
 */
function labdefence_labdefence_validate_booking(stdClass $labdefence, ?int $labitemid, ?int $userid = null,
        ?int $groupid = null, int $excludequeueslotid = 0, ?stdClass $targetslot = null,
        int $excludeappointmentslotid = 0): array {
    if (!labdefence_labdefence_enabled($labdefence)) {
        return ['ok' => true, 'labitem' => null, 'labvariant' => null, 'reason' => null, 'conflict' => null];
    }
    if (!$labitemid) {
        return ['ok' => false, 'labitem' => null, 'labvariant' => null, 'reason' => 'labitemrequired', 'conflict' => null];
    }
    try {
        $labitem = \mod_labdefence\local\labitem_manager::validate_for_labdefence(
            (int)$labdefence->id, (int)$labitemid, true
        );
    } catch (\Throwable $e) {
        return ['ok' => false, 'labitem' => null, 'labvariant' => null, 'reason' => 'labiteminvalid', 'conflict' => null];
    }
    if (labdefence_labdefence_has_graded_lab((int)$labdefence->id, (int)$labitemid, $userid, $groupid) &&
            !labdefence_labdefence_is_reopened((int)$labdefence->id, (int)$labitemid, $userid, $groupid)) {
        return ['ok' => false, 'labitem' => $labitem, 'labvariant' => null, 'reason' => 'labalreadygraded', 'conflict' => null];
    }

    // Product rule: exactly one active intent per laboratory, not one per Lab Defence.
    $activeforthislab = labdefence_labdefence_count_active_bookings(
        (int)$labdefence->id, $userid, $groupid, $excludequeueslotid, (int)$labitemid, $excludeappointmentslotid
    );
    if ($activeforthislab > 0) {
        return ['ok' => false, 'labitem' => $labitem, 'labvariant' => null, 'reason' => 'labactiveforthislab', 'conflict' => null];
    }

    if ($targetslot) {
        $conflict = labdefence_labdefence_find_time_conflict(
            (int)$labdefence->id,
            (int)$targetslot->starttime,
            (int)$targetslot->duration,
            $userid,
            $groupid,
            $excludeappointmentslotid,
            $excludequeueslotid
        );
        if ($conflict) {
            return ['ok' => false, 'labitem' => $labitem, 'labvariant' => null, 'reason' => 'labtimeconflict', 'conflict' => $conflict];
        }
    }

    $labvariant = null;
    if (class_exists('\mod_labdefence\local\lab_report_readiness_service')) {
        $readiness = \mod_labdefence\local\lab_report_readiness_service::check(
            $labdefence, $labitem, $userid, $groupid
        );
        if (!$readiness['ok']) {
            return ['ok' => false, 'labitem' => $labitem, 'labvariant' => null,
                'reason' => $readiness['reason'], 'conflict' => null];
        }
        if (!empty($readiness['labvariantid']) && class_exists('\mod_labdefence\local\labvariant_manager')) {
            try {
                $labvariant = \mod_labdefence\local\labvariant_manager::get(
                    (int)$labitem->id, (int)$readiness['labvariantid'], true
                );
            } catch (\Throwable $e) {
                return ['ok' => false, 'labitem' => $labitem, 'labvariant' => null,
                    'reason' => 'labvariantinvalid', 'conflict' => null];
            }
        }
    }

    return ['ok' => true, 'labitem' => $labitem, 'labvariant' => $labvariant, 'reason' => null, 'conflict' => null];
}

/**
 * Stable server-side hard-rule gate shared by Lab Defence read/write paths.
 * Capacity and laboratory-specific rules are checked separately.
 */
function labdefence_labdefence_slot_hard_rule_reason(stdClass $labdefence, stdClass $slot,
        ?int $userid = null, ?int $groupid = null, array $excludeappointmentslotids = []): ?string {
    $now = time();
    if (empty($slot->visible)) {
        return 'slotnotvisible';
    }
    if ((int)$slot->starttime <= $now) {
        return 'slotpast';
    }
    if (!empty($labdefence->allowregistrationsfromdate) && (int)$labdefence->allowregistrationsfromdate > $now) {
        return 'labdefenceunavailable';
    }
    if (!empty($labdefence->duedate) && (int)$labdefence->duedate < $now) {
        return 'labdefenceexpired';
    }
    if (!empty($slot->availablefrom) && ((int)$slot->starttime - (int)$slot->availablefrom) > $now) {
        return 'slotnotopen';
    }
    $cfg = get_config('labdefence');
    $deadline = !empty($cfg->forcedeadline) && (int)$cfg->forcedeadline > 0
        ? (int)$cfg->forcedeadline : (int)($labdefence->relativedeadline ?? 0);
    if ($deadline > 0 && (int)$slot->starttime <= ($now + $deadline)) {
        return 'slotdeadline';
    }
    if ((int)$labdefence->isgrouplabdefence === LABDEFENCE_GROUPMODE_EXISTINGGROUPS && !$groupid) {
        return 'groupaccessdenied';
    }
    if (labdefence_userslotsdailylimitreached($labdefence, $groupid ? 0 : (int)$userid, (int)$groupid,
            $excludeappointmentslotids)) {
        return 'dailylimitreached';
    }
    return null;
}

/**
 * Return one authoritative labitemid for physical rows of a logical booking.
 * Mixed non-null values are corruption and must never be guessed.
 */
function labdefence_labdefence_consistent_labitemid(array $rows, bool $required = false): ?int {
    $ids = [];
    foreach ($rows as $row) {
        $id = !empty($row->labitemid) ? (int)$row->labitemid : 0;
        if ($id > 0) {
            $ids[$id] = true;
        }
    }
    if (count($ids) > 1) {
        throw new moodle_exception('labgroupintegrityerror', 'labdefence');
    }
    $id = $ids ? (int)array_key_first($ids) : null;
    if ($required && !$id) {
        throw new moodle_exception('labitemrequired', 'labdefence');
    }
    return $id;
}

/**
 * Return one authoritative automatically detected report variant for a logical booking.
 * A mix of variant/non-variant physical rows is corruption once any variant is present.
 */
function labdefence_labdefence_consistent_labvariantid(array $rows, bool $required = false): ?int {
    $ids = [];
    $missing = 0;
    foreach ($rows as $row) {
        $id = !empty($row->labvariantid) ? (int)$row->labvariantid : 0;
        if ($id > 0) {
            $ids[$id] = true;
        } else {
            $missing++;
        }
    }
    if (count($ids) > 1 || ($ids && $missing > 0)) {
        throw new moodle_exception('labgroupintegrityerror', 'labdefence');
    }
    $id = $ids ? (int)array_key_first($ids) : null;
    if ($required && !$id) {
        throw new moodle_exception('labvariantrequired', 'labdefence');
    }
    return $id;
}

/**
 * Validate lab and mentor-lane identity across physical rows of one logical group booking.
 *
 * A Lab Defence group booking is materialized as one row per participant. Those rows must
 * retain both one laboratory identity and one mentor scope. Mixed state is corruption; do
 * not repair it implicitly during grading, reopen, transfer, or another mutation.
 *
 * @param array $rows Appointment or queue rows belonging to one slot/group logical booking.
 * @param bool $requiredlab Whether a laboratory identity must be present.
 * @return int|null The authoritative labitemid.
 */
function labdefence_labdefence_assert_logical_group_integrity(array $rows, bool $requiredlab = true): ?int {
    if (!$rows) {
        if ($requiredlab) {
            throw new moodle_exception('labitemrequired', 'labdefence');
        }
        return null;
    }

    $labitemid = labdefence_labdefence_consistent_labitemid($rows, $requiredlab);
    labdefence_labdefence_consistent_labvariantid($rows, false);
    $mentorscopes = [];
    foreach ($rows as $row) {
        $mentorid = !empty($row->teacherapplicantid) ? (int)$row->teacherapplicantid : 0;
        $mentorscopes[$mentorid > 0 ? 'mentor:' . $mentorid : 'persistent'] = true;
    }
    if (count($mentorscopes) > 1) {
        throw new moodle_exception('labgroupintegrityerror', 'labdefence');
    }

    return $labitemid;
}

/** Enabled labs available to one logical subject; server validation still remains authoritative. */
/** Return whether the logical subject currently has an unprocessed appointment. */

/**
 * Return the authoritative booking policy for one logical Lab Defence subject.
 *
 * Lab Defence deliberately ignores legacy userslotsmin/userslotsmax when deciding
 * whether a new active intent may be created. Historical appointments therefore
 * never force the UI into a synthetic reregister action. Legacy Lab Defence keeps
 * the old policy unchanged.
 *
 * @param stdClass $labdefence
 * @param int|null $userid
 * @param int|null $groupid
 * @return array{lefttobook:bool,hasactiveappointment:bool,active:int,maxactive:int}
 */
/**
 * Render the Lab Defence coordinator primary navigation.
 *
 * This is deliberately content-area navigation only: Moodle keeps ownership of the global
 * application shell, breadcrumbs and user navigation.
 */
function labdefence_labdefence_primary_nav(int $cmid, string $active, context_module $context): string {
    $items = [];
    // Defences is the operational home for Lab Defence staff: grading, meeting links
    // and booking outcomes live here. Schedule is a coordinator planning surface.
    $items['defences'] = [
        new moodle_url('/mod/labdefence/view.php', ['id' => $cmid, 'mode' => LABDEFENCE_TAB_APPOINTMENTS_VIEW]),
        get_string('labdefencesnav', 'labdefence'),
    ];
    if (has_capability('mod/labdefence:manageschedule', $context)
            && has_capability('mod/labdefence:viewalltrainerlanes', $context)) {
        $items['schedule'] = [
            new moodle_url('/mod/labdefence/schedule.php', ['id' => $cmid, 'view' => 'week']),
            get_string('schedulemanage', 'labdefence'),
        ];
    }
    if (has_capability('mod/labdefence:managelabitems', $context)) {
        $items['labs'] = [
            new moodle_url('/mod/labdefence/labitems.php', ['id' => $cmid]),
            get_string('labitems', 'labdefence'),
        ];
    }
    if (has_capability('mod/labdefence:managemeetingresources', $context)) {
        $items['resources'] = [
            new moodle_url('/mod/labdefence/meetingresources.php', ['id' => $cmid]),
            get_string('meetingresources', 'labdefence'),
        ];
    }

    $out = html_writer::start_div('labdefence-labdefence-nav labdefence-labdefence-primary-nav', [
        'role' => 'navigation',
        'aria-label' => get_string('labcoordinatornav', 'labdefence'),
    ]);
    foreach ($items as $key => [$url, $label]) {
        $attrs = [];
        if ($key === $active) {
            $attrs['class'] = 'is-active';
            $attrs['aria-current'] = 'page';
        }
        $out .= html_writer::link($url, $label, $attrs);
    }
    return $out . html_writer::end_div();
}

function labdefence_subject_booking_policy(stdClass $labdefence, ?int $userid = null, ?int $groupid = null): array {
    if (labdefence_labdefence_enabled($labdefence)) {
        $active = labdefence_labdefence_count_active_bookings((int)$labdefence->id, $userid, $groupid);
        $availablelabs = labdefence_labdefence_get_available_labitems($labdefence, $userid, $groupid);
        $lefttobook = false;
        foreach ($availablelabs as $labitem) {
            if (labdefence_labdefence_count_active_bookings((int)$labdefence->id, $userid, $groupid,
                    0, (int)$labitem->id) === 0) {
                $lefttobook = true;
                break;
            }
        }
        return [
            'lefttobook' => $lefttobook,
            'hasactiveappointment' => labdefence_labdefence_has_active_appointment(
                (int)$labdefence->id, $userid, $groupid
            ),
            'active' => $active,
            // Compatibility metadata only. Lab Defence no longer enforces a configurable global cap.
            'maxactive' => count($availablelabs),
        ];
    }

    if ($groupid) {
        $left = (bool)labdefence_multiplebookings_slotslefttobook($labdefence, null, $groupid);
        $hasappointment = (bool)labdefence_get_all_group_appointments($labdefence, $groupid);
    } else {
        $left = (bool)labdefence_multiplebookings_slotslefttobook($labdefence, $userid);
        $hasappointment = (bool)labdefence_get_last_user_appointment($labdefence);
    }
    return [
        'lefttobook' => $left,
        'hasactiveappointment' => $hasappointment,
        'active' => $hasappointment ? 1 : 0,
        'maxactive' => max(1, (int)($labdefence->userslotsmax ?? 1)),
    ];
}

function labdefence_labdefence_has_active_appointment(int $labdefenceid, ?int $userid = null,
        ?int $groupid = null): bool {
    global $DB;
    $params = ['labdefenceid' => $labdefenceid];
    if ($groupid) {
        $subjectwhere = 'a.groupid = :subjectid';
        $params['subjectid'] = (int)$groupid;
    } else {
        $subjectwhere = 'a.userid = :subjectid';
        $params['subjectid'] = (int)$userid;
    }
    return $DB->record_exists_sql(
        'SELECT 1
           FROM {labdefence_slot_appointments} a
           JOIN {labdefence_slots} s ON s.id = a.slotid
          WHERE s.labdefenceid = :labdefenceid
            AND ' . $subjectwhere . '
            AND a.attended IS NULL',
        $params
    );
}

function labdefence_labdefence_get_available_labitems(stdClass $labdefence, ?int $userid = null,
        ?int $groupid = null): array {
    $items = \mod_labdefence\local\labitem_manager::get_all((int)$labdefence->id, true);
    $result = [];
    foreach ($items as $item) {
        $graded = labdefence_labdefence_has_graded_lab((int)$labdefence->id, (int)$item->id, $userid, $groupid);
        if ($graded && !labdefence_labdefence_is_reopened((int)$labdefence->id, (int)$item->id, $userid, $groupid)) {
            continue;
        }
        $result[] = $item;
    }
    return $result;
}

function labdefence_add_to_queue(labdefence_slot $slotobj, $groupid = 0, $userid = 0,
        $teacherapplicantid = null, $entitylock = null, $applicantid = null, ?int $labitemid = null) {
    global $DB, $USER;

    $userid = $userid ? (int)$userid : (int)$USER->id;
    $groupid = (int)$groupid;
    $applicantid = $applicantid ? (int)$applicantid : $userid;
    $labdefence = $slotobj->get_labdefence();
    $labvariantid = null;
    if (!labdefence_labdefence_queue_enabled($labdefence)) {
        return false;
    }
    $slotid = (int)$slotobj->get_slot()->id;
    $ownlock = false;
    if (!$entitylock) {
        $entitylock = labdefence_acquire_activity_booking_lock((int)$labdefence->id, $userid, $groupid);
        $ownlock = true;
    }

    $transaction = $DB->start_delegated_transaction();
    try {
        labdefence_lock_slot_for_booking($slotid, (int)$labdefence->id);

        if (labdefence_labdefence_enabled($labdefence)) {
            $hardreason = labdefence_labdefence_slot_hard_rule_reason(
                $labdefence, $slotobj->get_slot(), $groupid ? null : $userid, $groupid ?: null
            );
            if ($hardreason !== null) {
                $transaction->allow_commit();
                return false;
            }

            // labdefence_add_to_queue() is also a public booking-layer boundary.
            // Do not rely on callers having validated the laboratory first.
            // Preserve idempotency for an already-persisted queue intent in this
            // slot; otherwise enforce the same active/lab policy as registration.
            $existingrows = $groupid
                ? $DB->get_records('labdefence_slot_queues', ['slotid' => $slotid, 'groupid' => $groupid])
                : $DB->get_records('labdefence_slot_queues', ['slotid' => $slotid, 'userid' => $userid]);
            if (!$existingrows) {
                // Queue V1 is lane-specific. Do not persist an ambiguous "any teacher" queue:
                // the user must choose a concrete trainer and that lane must actually be full.
                $slotrecord = $slotobj->get_slot();
                $cm = get_coursemodule_from_instance('labdefence', $labdefence->id, $labdefence->course, false, MUST_EXIST);
                $mentor = labdefence_resolve_slot_mentor($slotrecord, $cm, $userid,
                    $teacherapplicantid === null ? null : (int)$teacherapplicantid, true);
                if (!$mentor['ok'] || empty($mentor['mentorid'])) {
                    $transaction->allow_commit();
                    return false;
                }
                $teacherapplicantid = (int)$mentor['mentorid'];

                if ((int)$labdefence->isgrouplabdefence === LABDEFENCE_GROUPMODE_EXISTINGGROUPS && $groupid) {
                    $lanefull = labdefence_slot_has_other_existing_group_booking($slotid, $groupid);
                } else {
                    $candidates = labdefence_get_slot_mentor_candidates($slotrecord, $cm, $userid);
                    $capacity = labdefence_get_effective_slot_capacity($slotrecord, count($candidates));
                    $totalfull = $capacity > 0 && labdefence_count_slotappointments([$slotid]) >= $capacity;
                    $mentorcapacity = labdefence_get_effective_mentor_capacity($slotrecord, count($candidates));
                    $mentorbookings = $DB->count_records('labdefence_slot_appointments', [
                        'slotid' => $slotid,
                        'teacherapplicantid' => $teacherapplicantid,
                    ]);
                    $mentorfull = $mentorcapacity > 0 && $mentorbookings >= $mentorcapacity;
                    $lanefull = $totalfull || $mentorfull;
                }
                if (!$lanefull) {
                    $transaction->allow_commit();
                    return false;
                }

                $labcheck = labdefence_labdefence_validate_booking(
                    $labdefence,
                    $labitemid,
                    $groupid ? null : $userid,
                    $groupid ?: null,
                    0,
                    $slotrecord
                );
                if (!$labcheck['ok']) {
                    $transaction->allow_commit();
                    return false;
                }
                $labitemid = (int)$labcheck['labitem']->id;
                $labvariantid = !empty($labcheck['labvariant']) ? (int)$labcheck['labvariant']->id : null;
            } else {
                $persistedlabitemid = labdefence_labdefence_consistent_labitemid($existingrows, true);
                if (!$labitemid || (int)$labitemid !== (int)$persistedlabitemid) {
                    // Never let a repeated request relabel a persisted queue intent.
                    $transaction->allow_commit();
                    return false;
                }
                $labitemid = (int)$persistedlabitemid;
                $persistedlabvariantid = labdefence_labdefence_consistent_labvariantid($existingrows, false);
                if ($labvariantid && $persistedlabvariantid && (int)$labvariantid !== (int)$persistedlabvariantid) {
                    $transaction->allow_commit();
                    return false;
                }
                $labvariantid = $persistedlabvariantid;
            }
        }

        if ((int)$labdefence->isgrouplabdefence === LABDEFENCE_GROUPMODE_EXISTINGGROUPS && $groupid) {
            // This is the authoritative group ownership check. The UI check is
            // only advisory; the activity/group lock makes the first creation
            // deterministic across different slots.
            if ((int)$USER->id === $userid) {
                labdefence_require_activity_group_representative((int)$labdefence->id, $groupid, (int)$USER->id, true);
            }
            $cm = get_coursemodule_from_instance('labdefence', $labdefence->id, $labdefence->course, false, MUST_EXIST);
            $context = context_module::instance($cm->id, MUST_EXIST);
            $members = labdefence_get_active_group_register_members($context, (int)$groupid);
            if (!$members) {
                $transaction->allow_commit();
                return false;
            }
            // Resolve once while the activity/group lock is held. A promoted
            // group queue passes its stored applicantid for audit/notifications
            // even though any active group member may manage the group booking.
            $representativeid = labdefence_get_activity_group_representative_id((int)$labdefence->id, $groupid);
            if ($representativeid) {
                $applicantid = $representativeid;
            }
            $queueid = 0;
            foreach ($members as $member) {
                $queueid = labdefence_queue_single_appointment($slotid, (int)$member->id, $applicantid, $groupid,
                    $teacherapplicantid, $labitemid, $labvariantid);
                if (!$queueid) {
                    throw new moodle_exception('groupbookingfailed', 'labdefence');
                }
            }
        } else {
            $queueid = labdefence_queue_single_appointment($slotid, $userid, 0, 0, $teacherapplicantid, $labitemid,
                $labvariantid);
        }
        $transaction->allow_commit();
        return $queueid;
    } catch (Throwable $e) {
        $transaction->rollback($e);
        throw $e;
    } finally {
        if ($ownlock) {
            labdefence_release_activity_booking_lock($entitylock);
        }
    }
}

function labdefence_get_slot_mentor_candidates(stdClass $slot, stdClass $cm, int $userid): array {
    $trainers = labdefence_get_slot_trainers((int)$slot->id);
    $trainers = is_array($trainers) ? array_map('intval', $trainers) : array();

    if (!$trainers && property_exists($slot, 'teacherid') && !empty($slot->teacherid)) {
        $trainers[] = (int)$slot->teacherid;
    }
    $trainers = array_values(array_unique(array_filter($trainers)));
    if ($trainers) {
        sort($trainers);
        return $trainers;
    }

    $cfg = get_config('labdefence');
    if (empty($cfg->restrictmentorsbygroup)) {
        // A generic unrestricted slot does not accept a client-selected mentor.
        return array();
    }

    $allowed = labdefence_get_allowed_mentor_ids_for_user($cm, (int)$slot->labdefenceid, $userid);
    $allowed = is_array($allowed) ? array_map('intval', $allowed) : array();
    $allowed = array_values(array_unique(array_filter($allowed)));
    sort($allowed);

    return $allowed;
}

/**
 * Validates and resolves a mentor selection for an appointment.
 *
 * @return array{ok:bool,mentorid:?int,error:?string}
 */
function labdefence_resolve_slot_mentor(stdClass $slot, stdClass $cm, int $userid, ?int $requestedmentorid,
        bool $requireselection = false): array {
    $requestedmentorid = (int)$requestedmentorid;
    $candidates = labdefence_get_slot_mentor_candidates($slot, $cm, $userid);
    $cfg = get_config('labdefence');

    if (!$candidates) {
        if (!empty($cfg->restrictmentorsbygroup)) {
            // Group restriction is a restriction, not a best-effort filter.
            return array('ok' => false, 'mentorid' => null, 'error' => 'message_error_mentor_not_allowed');
        }
        if ($requestedmentorid > 0) {
            return array('ok' => false, 'mentorid' => null, 'error' => 'message_error_mentor_not_allowed');
        }
        return array('ok' => true, 'mentorid' => null, 'error' => null);
    }

    if ($requestedmentorid <= 0) {
        if (count($candidates) === 1) {
            return array('ok' => true, 'mentorid' => (int)reset($candidates), 'error' => null);
        }
        if ($requireselection) {
            return array('ok' => false, 'mentorid' => null, 'error' => 'message_error_mentor_required');
        }
        // Staff assignment and legacy flows can deliberately keep all listed trainers.
        return array('ok' => true, 'mentorid' => null, 'error' => null);
    }

    if (!in_array($requestedmentorid, $candidates, true)) {
        return array('ok' => false, 'mentorid' => null, 'error' => 'message_error_mentor_not_allowed');
    }

    return array('ok' => true, 'mentorid' => $requestedmentorid, 'error' => null);
}

/**
 * Maps a write-boundary registration result to a user-facing language key.
 *
 * Grid/table state is advisory; this map prevents a free slot from being
 * incorrectly reported as full when an independent group or limit condition
 * rejected the write request.
 *
 * @param string|null $reason
 * @param bool $isgroup
 * @return string
 */
function labdefence_registration_failure_message_key(?string $reason, bool $isgroup): string {
    $map = array(
        'groupmembersmissing' => 'message_error_group_members_missing',
        'alreadybooked' => 'message_error_already_booked',
        'othergroupbooked' => 'message_error_slot_taken_by_other_group',
        'bookinglimitreached' => 'message_error_booking_limit_reached',
        'dailylimitreached' => 'message_error_daily_limit_reached',
        'mentorfull' => 'message_error_mentor_full',
        'slotfull' => $isgroup ? 'message_error_slot_full_group' : 'message_error_slot_full_single',
        'message_error_mentor_required' => 'message_error_mentor_required',
        'message_error_mentor_not_allowed' => 'message_error_mentor_not_allowed',
        'labitemrequired' => 'labitemrequired',
        'labiteminvalid' => 'labiteminvalid',
        'labalreadygraded' => 'labalreadygraded',
        'labactivebookinglimit' => 'labactivebookinglimit',
        'labactiveforthislab' => 'labactiveforthislab',
        'labtimeconflict' => 'labtimeconflict',
        'labreportnotsubmitted' => 'labreportnotsubmitted',
        'labreportnotgraded' => 'labreportnotgraded',
        'labassignmentmissing' => 'labassignmentmissing',
        'labvariantinvalid' => 'labvariantinvalid',
        'labvariantrequired' => 'labvariantrequired',
        'labvariantdisabled' => 'labvariantdisabled',
        'labconcreteteacherrequired' => 'labconcreteteacherrequired',
        'labteacherpolicydenied' => 'labteacherpolicydenied',
        'slotnotvisible' => 'labtimeunavailable',
        'slotnotopen' => 'labslotnotopen',
        'slotpast' => 'labtimeunavailable',
        'slotdeadline' => 'labslotdeadline',
        'labdefenceunavailable' => 'labregistrationnotopen',
        'labdefenceexpired' => 'labregistrationclosed',
        'groupaccessdenied' => 'labgroupaccessdenied',
    );
    return $map[$reason] ?? ($isgroup ? 'message_error_slot_full_group' : 'message_error_slot_full_single');
}

function labdefence_register_appointment($slotid, $groupid = 0, $userid = 0, $sendmessage = false,
                                        $teacherapplicantid = null, $slotnotfull = false, $fromqueue = false,
                                        $entitylock = null, $applicantid = null, ?string &$failurereason = null,
                                        ?int $labitemid = null, bool $allowqueuefallback = true) {
    // Direct HTTP flows used to receive only a boolean false and therefore showed
    // the misleading generic "slot already taken" notice for every rejected
    // write-side precondition. Keep the established return values for callers,
    // but expose a stable reason code to the UI when it asks for one.
    $failurereason = null;
    global $DB, $USER;

    $slotid = (int)$slotid;
    $userid = $userid ? (int)$userid : (int)$USER->id;
    $groupid = (int)$groupid;
    // For existing Moodle groups this is the immutable person who initially
    // acted for the group. Queue promotion supplies its stored applicantid;
    // direct flows default to the initiating user.
    $applicantid = $applicantid ? (int)$applicantid : $userid;
    $slotrecord = $DB->get_record('labdefence_slots', array('id' => $slotid), '*', MUST_EXIST);
    $labdefence = $DB->get_record('labdefence', array('id' => $slotrecord->labdefenceid), '*', MUST_EXIST);
    $labvariantid = null;
    if (labdefence_labdefence_enabled($labdefence) && !$fromqueue) {
        // R23.8.2 Lab Defence is direct-booking only. Historical queues may still
        // promote, but a new direct booking never falls back into a queue.
        $allowqueuefallback = false;
    }
    $cm = get_coursemodule_from_instance('labdefence', $labdefence->id, $labdefence->course, false, MUST_EXIST);
    $context = context_module::instance($cm->id, MUST_EXIST);

    $members = array();
    $mentorvalidationuserid = $userid;
    if ((int)$labdefence->isgrouplabdefence === LABDEFENCE_GROUPMODE_EXISTINGGROUPS && $groupid) {
        $members = labdefence_get_active_group_register_members($context, (int)$groupid);
        if (!$members) {
            $failurereason = 'groupmembersmissing';
            return $fromqueue ? 'rejected' : false;
        }
        $mentorvalidationuserid = (int)reset($members)->id;
    }

    $ownlock = false;
    if (!$entitylock) {
        $entitylock = labdefence_acquire_activity_booking_lock((int)$labdefence->id, $userid, $groupid);
        $ownlock = true;
    }

    try {
        // Queue rows in other slots must be locked with the target slot before
        // any booking count is read or queue cleanup can occur.
        $queueslotids = labdefence_get_entity_queue_slotids((int)$labdefence->id, $userid, $groupid ?: null);
        $transaction = $DB->start_delegated_transaction();
        try {
            $locked = labdefence_lock_slots_for_booking(array_merge(array($slotid), $queueslotids), (int)$labdefence->id);
            $slotrecord = $locked[$slotid];

            if ((int)$labdefence->isgrouplabdefence === LABDEFENCE_GROUPMODE_EXISTINGGROUPS && $groupid &&
                    (int)$USER->id === $userid) {
                labdefence_require_activity_group_representative((int)$labdefence->id, $groupid, (int)$USER->id, true);
            }
            // Re-read enrolled members after the group lock; a synchronisation
            // observer uses the same logical group lock for its mutations.
            if ((int)$labdefence->isgrouplabdefence === LABDEFENCE_GROUPMODE_EXISTINGGROUPS && $groupid) {
                $members = labdefence_get_active_group_register_members($context, (int)$groupid);
                if (!$members) {
                    $transaction->allow_commit();
                    $failurereason = 'groupmembersmissing';
                    return $fromqueue ? 'rejected' : false;
                }
                $mentorvalidationuserid = (int)reset($members)->id;
                // The existing queue/appointment row is authoritative for the
                // audit representative. Never replace it with the arbitrary
                // member row selected by FIFO loading.
                $representativeid = labdefence_get_activity_group_representative_id((int)$labdefence->id, $groupid);
                if ($representativeid) {
                    $applicantid = $representativeid;
                }
            }
            $mentor = labdefence_resolve_slot_mentor($slotrecord, $cm, $mentorvalidationuserid,
                $teacherapplicantid === null ? null : (int)$teacherapplicantid);
            if (!$mentor['ok']) {
                $transaction->allow_commit();
                $failurereason = (string)$mentor['error'];
                return $fromqueue ? 'rejected' : false;
            }
            $teacherapplicantid = $mentor['mentorid'];
            if (labdefence_labdefence_enabled($labdefence) && !empty($teacherapplicantid) &&
                    !labdefence_labdefence_teacher_allowed($labdefence, (int)$teacherapplicantid,
                        $groupid ? null : $userid, $groupid ?: null)) {
                $transaction->allow_commit();
                $failurereason = 'labteacherpolicydenied';
                return $fromqueue ? 'rejected' : false;
            }

            if ((int)$labdefence->isgrouplabdefence !== LABDEFENCE_GROUPMODE_EXISTINGGROUPS &&
                    $DB->record_exists('labdefence_slot_appointments', array('slotid' => $slotid, 'userid' => $userid))) {
                $transaction->allow_commit();
                return $fromqueue ? 'booked' : false;
            }
            if ((int)$labdefence->isgrouplabdefence === LABDEFENCE_GROUPMODE_EXISTINGGROUPS && $members) {
                $allbooked = true;
                foreach ($members as $member) {
                    if (!$DB->record_exists('labdefence_slot_appointments', array('slotid' => $slotid, 'userid' => (int)$member->id))) {
                        $allbooked = false;
                        break;
                    }
                }
                if ($allbooked) {
                    $transaction->allow_commit();
                    $failurereason = 'alreadybooked';
                    return $fromqueue ? 'booked' : false;
                }

            }


            // Lab Defence read and write paths share the same hard slot gate.
            if (labdefence_labdefence_enabled($labdefence)) {
                $hardreason = labdefence_labdefence_slot_hard_rule_reason(
                    $labdefence, $slotrecord, $groupid ? null : $userid, $groupid ?: null
                );
                if ($hardreason !== null) {
                    $transaction->allow_commit();
                    $failurereason = $hardreason;
                    return $fromqueue ? 'stillqueued' : false;
                }
            }

            // Lab Defence Mode has its own activity-wide policy. Run it only
            // after idempotent same-slot checks and while the logical user/group
            // lock is held. Queue promotion excludes the queue row it is about
            // to consume from the active intent count.
            if (labdefence_labdefence_enabled($labdefence)) {
                $labcheck = labdefence_labdefence_validate_booking(
                    $labdefence,
                    $labitemid,
                    $groupid ? null : $userid,
                    $groupid ?: null,
                    $fromqueue ? $slotid : 0,
                    $slotrecord
                );
                if (!$labcheck['ok']) {
                    $transaction->allow_commit();
                    $failurereason = (string)$labcheck['reason'];
                    return $fromqueue ? 'rejected' : false;
                }
                $labitemid = (int)$labcheck['labitem']->id;
                $labvariantid = !empty($labcheck['labvariant']) ? (int)$labcheck['labvariant']->id : null;
            }

            // An existing-course-group slot is one logical group booking,
            // not a participant-capacity pool. Lab validation deliberately runs
            // first so a direct POST cannot hide an invalid lab behind a queue path.
            if ($groupid && labdefence_slot_has_other_existing_group_booking($slotid, $groupid)) {
                $transaction->allow_commit();
                if ($fromqueue) {
                    return 'stillqueued';
                }
                if (!$allowqueuefallback) {
                    $failurereason = 'othergroupbooked';
                    return false;
                }
                $queued = labdefence_add_to_queue(new labdefence_slot($slotrecord), $groupid, $userid,
                    $teacherapplicantid, $entitylock, $applicantid, $labitemid);
                if (!$queued) {
                    $failurereason = 'othergroupbooked';
                }
                return $queued;
            }

            if (!labdefence_labdefence_enabled($labdefence)) {
                // Legacy Lab Defence keeps the existing userslotsmax behaviour.
                $booked = $groupid ? labdefence_count_bookedslots((int)$labdefence->id, null, $groupid)
                    : labdefence_count_bookedslots((int)$labdefence->id, $userid, null);
                if (labdefence_multiplebookings_status($booked, $labdefence) === LABDEFENCE_USERSLOTS_MAX_REACHED) {
                    $transaction->allow_commit();
                    if ($fromqueue) {
                        return 'stillqueued';
                    }
                    if (!$allowqueuefallback) {
                        $failurereason = 'bookinglimitreached';
                        return false;
                    }
                    $queued = labdefence_add_to_queue(new labdefence_slot($slotrecord), $groupid, $userid,
                        $teacherapplicantid, $entitylock, $applicantid, $labitemid);
                    if (!$queued) {
                        $failurereason = 'bookinglimitreached';
                    }
                    return $queued;
                }
            }

            $slotx = new labdefence_slot($slotrecord);
            $candidates = labdefence_get_slot_mentor_candidates($slotrecord, $cm, $mentorvalidationuserid);
            if ($teacherapplicantid && count($candidates) > 1 &&
                    (int)$labdefence->isgrouplabdefence !== LABDEFENCE_GROUPMODE_EXISTINGGROUPS) {
                $mentorcapacity = labdefence_get_effective_mentor_capacity($slotrecord, count($candidates));
                $mentorbookings = $DB->count_records('labdefence_slot_appointments', array(
                    'slotid' => $slotid, 'teacherapplicantid' => (int)$teacherapplicantid));
                if ($mentorcapacity > 0 && $mentorbookings >= $mentorcapacity) {
                    $transaction->allow_commit();
                    if ($fromqueue) {
                        return 'stillqueued';
                    }
                    if (!$allowqueuefallback) {
                        $failurereason = 'mentorfull';
                        return false;
                    }
                    $queued = labdefence_add_to_queue($slotx, $groupid, $userid,
                        $teacherapplicantid, $entitylock, $applicantid, $labitemid);
                    if (!$queued) {
                        $failurereason = 'mentorfull';
                    }
                    return $queued;
                }
            }
            $capacity = labdefence_get_effective_slot_capacity($slotrecord);
            if (!$slotnotfull && $capacity > 0 && labdefence_count_slotappointments(array($slotid)) >= $capacity) {
                $transaction->allow_commit();
                if ($fromqueue) {
                    return 'stillqueued';
                }
                if (!$allowqueuefallback) {
                    $failurereason = 'slotfull';
                    return false;
                }
                $queued = labdefence_add_to_queue($slotx, $groupid, $userid,
                    $teacherapplicantid, $entitylock, $applicantid, $labitemid);
                if (!$queued) {
                    $failurereason = 'slotfull';
                }
                return $queued;
            }

            // The UI is advisory. Enforce userslotsdailymax only when this
            // request is about to create an appointment. A manually queued
            // request remains permitted; a queued promotion waits until the
            // daily window permits it, preserving FIFO position.
            if (labdefence_userslotsdailylimitreached($labdefence, $groupid ? 0 : $userid, $groupid)) {
                $transaction->allow_commit();
                $failurereason = 'dailylimitreached';
                return $fromqueue ? 'stillqueued' : false;
            }

            $created = array();
            if ((int)$labdefence->isgrouplabdefence === LABDEFENCE_GROUPMODE_EXISTINGGROUPS) {
                $generatetrainerevents = true;
                foreach ($members as $member) {
                    if ($DB->record_exists('labdefence_slot_appointments', array('slotid' => $slotid, 'userid' => (int)$member->id))) {
                        throw new moodle_exception('groupbookingfailed', 'labdefence');
                    }
                    $created[] = labdefence_register_single_appointment($slotid, (int)$member->id, $applicantid, $groupid,
                        $teacherapplicantid, $generatetrainerevents, $teacherapplicantid, (int)$labdefence->id,
                        $entitylock, true, $labitemid, $labvariantid);
                    $generatetrainerevents = false;
                }
            } else {
                $created[] = labdefence_register_single_appointment($slotid, $userid, 0, 0, $teacherapplicantid, true,
                    $teacherapplicantid, (int)$labdefence->id, $entitylock, true, $labitemid, $labvariantid);
            }
            labdefence_calendar_delete_events(array('modulename' => 'labdefence', 'eventtype' => 'Slot', 'uuid' => $slotid));
            $transaction->allow_commit();
        } catch (Throwable $e) {
            $transaction->rollback($e);
            throw $e;
        }

        // The first participant event is created while group rows are inserted.
        // Rebuild every group participant event after commit so each event sees
        // the complete persisted appointment scope, not an insertion prefix.
        if ($groupid) {
            labdefence_refresh_group_participant_calendar_events((int)$labdefence->id, $slotid, $groupid);
        }

        // Group registration creates the trainer event on the first row so
        // Calendar has a stable anchor. Refresh after the whole transaction has
        // committed, using appointment rows as the complete participant source.
        if ($groupid && !empty($teacherapplicantid)) {
            labdefence_refresh_selected_mentor_calendar_event((int)$labdefence->id, $slotid,
                (int)$teacherapplicantid, $groupid);
        }

        // Outbound notifications were removed in R23.8.17.
        return $fromqueue ? 'booked' : true;
    } finally {
        if ($ownlock) {
            labdefence_release_activity_booking_lock($entitylock);
        }
    }
}


/**
 * Register a Lab Defence at a wall-clock interval without trusting a client-side slot choice.
 *
 * Candidate slots are resolved server-side. Each concrete booking attempt disables queue fallback,
 * so a concurrent fill of the first candidate causes the service to try the next trainer instead
 * of silently placing the student into the wrong queue.
 *
 * @return array{ok:bool,slotid:int,teacherid:int,reason:string}
 */
function labdefence_labdefence_register_any_trainer(stdClass $labdefence, stdClass $cm, context_module $context,
        int $starttime, int $duration, int $labitemid, string $comment = ''): array {
    global $DB, $USER;

    require_capability('mod/labdefence:register', $context);
    if (!labdefence_labdefence_enabled($labdefence)) {
        throw new moodle_exception('labdefencemoderequired', 'labdefence');
    }
    if (!labdefence_labdefence_any_trainer_enabled($labdefence)) {
        return ['ok' => false, 'slotid' => 0, 'teacherid' => 0, 'reason' => 'labconcreteteacherrequired'];
    }
    if ($starttime <= 0 || $duration <= 0) {
        throw new invalid_parameter_exception('Invalid defence interval.');
    }

    $groupid = 0;
    if ((int)$labdefence->isgrouplabdefence === LABDEFENCE_GROUPMODE_EXISTINGGROUPS) {
        $group = labdefence_fetch_user_group((int)$USER->id, (int)$labdefence->id);
        if (!$group) {
            return ['ok' => false, 'slotid' => 0, 'teacherid' => 0, 'reason' => 'ambiguousgroupmembership'];
        }
        $groupid = (int)$group->id;
    }

    $slots = $DB->get_records('labdefence_slots', [
        'labdefenceid' => (int)$labdefence->id,
        'starttime' => $starttime,
        'duration' => $duration,
        'visible' => 1,
    ], 'id ASC');
    if (!$slots) {
        return ['ok' => false, 'slotid' => 0, 'teacherid' => 0, 'reason' => 'labtimeunavailable'];
    }

    // Prefer rows with more remaining capacity, but never expose participant identities.
    $ranked = [];
    foreach ($slots as $slot) {
        $slotx = new labdefence_slot($slot);
        if ($slotx->is_past_due() || $slotx->is_past_deadline() || $slotx->labdefence_unavailable()
                || $slotx->labdefence_expired() || $slotx->is_evaluated()
                || !$slotx->labdefence_groupmode_user_has_access()) {
            continue;
        }
        $capacity = max(0, labdefence_get_effective_slot_capacity($slot));
        $occupied = labdefence_count_slotappointments([(int)$slot->id]);
        $ranked[] = ['slot' => $slot, 'remaining' => $capacity > 0 ? max(0, $capacity - $occupied) : PHP_INT_MAX];
    }
    usort($ranked, static function(array $a, array $b): int {
        if ($a['remaining'] === $b['remaining']) {
            return (int)$a['slot']->id <=> (int)$b['slot']->id;
        }
        return $b['remaining'] <=> $a['remaining'];
    });

    $terminalreasons = ['labitemrequired', 'labiteminvalid', 'labalreadygraded', 'labactiveforthislab',
        'labtimeconflict', 'labreportnotsubmitted', 'labreportnotgraded', 'labassignmentmissing', 'dailylimitreached',
        'groupmembersmissing', 'bookinglimitreached', 'groupaccessdenied', 'labteacherpolicydenied', 'labdefenceunavailable',
        'labdefenceexpired'];
    foreach ($ranked as $entry) {
        $slot = $entry['slot'];
        $mentorids = labdefence_get_slot_mentor_candidates($slot, $cm, (int)$USER->id);
        $mentorattempts = $mentorids ?: [null];
        foreach ($mentorattempts as $mentorid) {
            $failure = null;
            $success = labdefence_register_appointment((int)$slot->id, $groupid, 0, false,
                $mentorid === null ? null : (int)$mentorid, false, false, null, null, $failure,
                $labitemid, false);
            if ($success === true) {
                if (has_capability('mod/labdefence:comment', $context)) {
                    labdefence_update_appointment_comment((int)$slot->id, $groupid, $comment);
                }
                $event = \mod_labdefence\event\appointment_added::create([
                    'objectid' => (int)$cm->id,
                    'context' => $context,
                ]);
                $event->trigger();
                return ['ok' => true, 'slotid' => (int)$slot->id,
                    'teacherid' => $mentorid === null ? 0 : (int)$mentorid, 'reason' => ''];
            }
            if ($failure !== null && in_array($failure, $terminalreasons, true)) {
                return ['ok' => false, 'slotid' => 0, 'teacherid' => 0, 'reason' => $failure];
            }
        }
    }
    return ['ok' => false, 'slotid' => 0, 'teacherid' => 0, 'reason' => 'labtimeunavailable'];
}


/**
 * Update the current user's (or group's) appointment comment for a given slot.
 *
 * @param int $slotid
 * @param int $groupid
 * @param string $comment
 * @param bool $explicit Whether this is an explicit "comment" action (do not fail silently)
 * @return bool
 */
function labdefence_update_appointment_comment(int $slotid, int $groupid, string $comment, bool $explicit = false): bool {
    global $DB, $USER;

    // Normalize line endings.
    $comment = trim(str_replace("\r\n", "\n", $comment));

    $conditions = array('slotid' => $slotid);
    if ($groupid) {
        labdefence_require_group_representative($slotid, $groupid, (int)$USER->id);
        $conditions['groupid'] = $groupid;
        $appts = $DB->get_records('labdefence_slot_appointments', $conditions, '', 'id');
        if (!$appts) {
            return $explicit ? false : true;
        }
        foreach ($appts as $a) {
            $rec = (object)array('id' => (int)$a->id, 'comments' => $comment);
            $DB->update_record('labdefence_slot_appointments', $rec);
        }
        return true;
    }

    $conditions['userid'] = (int)$USER->id;
    $appt = $DB->get_record('labdefence_slot_appointments', $conditions, 'id', IGNORE_MULTIPLE);
    if (!$appt) {
        return $explicit ? false : true;
    }
    $rec = (object)array('id' => (int)$appt->id, 'comments' => $comment);
    $DB->update_record('labdefence_slot_appointments', $rec);
    return true;
}

function labdefence_reject_queue_entry(int $slotid, stdClass $entry, $entitylock = null): bool {
    global $DB;

    $groupid = !empty($entry->groupid) ? (int)$entry->groupid : 0;
    if ($groupid) {
        $deleted = labdefence_delete_from_queue($slotid, null, $groupid, $entitylock);
    } else if (!empty($entry->userid)) {
        $deleted = labdefence_delete_from_queue($slotid, (int)$entry->userid, null, $entitylock);
    } else {
        $deleted = false;
    }

    return (bool)$deleted;
}

function labdefence_promote_queue_entry(int $slotid, stdClass $entry, bool $slotnotfull = false): string {
    global $DB;

    $slotid = (int)$slotid;
    $groupid = !empty($entry->groupid) ? (int)$entry->groupid : 0;
    $userid = !empty($entry->userid) ? (int)$entry->userid : 0;
    $slot = $DB->get_record('labdefence_slots', array('id' => $slotid), 'id, labdefenceid', MUST_EXIST);
    $entitylock = labdefence_acquire_activity_booking_lock((int)$slot->labdefenceid, $userid, $groupid);
    try {
        // The head may have been removed by a successful promotion in another
        // slot while this worker was waiting for the logical subject lock.
        if ($groupid) {
            $current = $DB->get_record('labdefence_slot_queues', array('slotid' => $slotid, 'groupid' => $groupid), '*', IGNORE_MULTIPLE);
        } else {
            $current = !empty($entry->id)
                ? $DB->get_record('labdefence_slot_queues', array('id' => (int)$entry->id), '*', IGNORE_MISSING) : false;
        }
        if (!$current) {
            return 'none';
        }
        $mentorid = !empty($current->teacherapplicantid) ? (int)$current->teacherapplicantid : null;
        $labitemid = !empty($current->labitemid) ? (int)$current->labitemid : null;
        // The queue stores the logical group's original initiator on every
        // physical member row. Carry it into the appointment rows instead of
        // using current->userid, which is only the FIFO row's member.
        $applicantid = !empty($current->applicantid) ? (int)$current->applicantid : null;
        $promotionfailure = null;
        $result = labdefence_register_appointment($slotid, $groupid, (int)$current->userid, true, $mentorid,
            $slotnotfull, true, $entitylock, $applicantid, $promotionfailure, $labitemid);
        if (!in_array($result, array('booked', 'stillqueued', 'rejected'), true)) {
            $result = 'rejected';
        }

        if ($result === 'booked') {
            if ($groupid) {
                labdefence_delete_from_queue($slotid, null, $groupid, $entitylock);
            } else if (!empty($current->userid)) {
                labdefence_delete_from_queue($slotid, (int)$current->userid, null, $entitylock);
            }
        } else if ($result === 'rejected') {
            labdefence_reject_queue_entry($slotid, $current, $entitylock);
        }
        return $result;
    } finally {
        labdefence_release_activity_booking_lock($entitylock);
    }
}

/**
 * Promotes the current FIFO head while skipping terminally rejected entries.
 *
 * The loop is bounded by the queue size observed at entry. A stillqueued entry is
 * deliberately retained and stops processing because its state can become valid
 * without changing its FIFO position. The returned entry is the entry actually
 * booked, which callers use for post-booking queue cleanup.
 *
 * @param int $slotid
 * @param bool $slotnotfull
 * @return array{status:string,entry:?stdClass}
 */
function labdefence_promote_next_queue_entry(int $slotid, bool $slotnotfull = false): array {
    global $DB;

    $maxattempts = max(1, (int)$DB->count_records('labdefence_slot_queues', array('slotid' => $slotid)));
    for ($attempt = 0; $attempt < $maxattempts; $attempt++) {
        $slotx = new labdefence_slot($slotid);
        $labdefence = $slotx->get_labdefence();
        $entry = $labdefence->isgrouplabdefence == LABDEFENCE_GROUPMODE_EXISTINGGROUPS
            ? $slotx->get_next_in_queue_group() : $slotx->get_next_in_queue();
        if (!$entry) {
            return array('status' => 'none', 'entry' => null);
        }

        $status = labdefence_promote_queue_entry($slotid, $entry, $slotnotfull);
        if ($status === 'rejected' || $status === 'none') {
            // A rejected row was terminally removed. A missing row was consumed
            // by a concurrent promotion in another slot; refresh the FIFO head.
            continue;
        }
        return array('status' => $status, 'entry' => $entry);
    }

    return array('status' => 'none', 'entry' => null);
}

function labdefence_register_single_appointment($slotid, $userid, $applicantid = 0, $groupid = 0,
                                               $teacherapplicantid = null, $trainerevents = false, $trainerid = null,
                                               $ogranizerid = null, $entitylock = null, bool $queuesalreadylocked = false,
                                               ?int $labitemid = null, ?int $labvariantid = null) {
    global $DB;

    list($cm, , $labdefence, ) = labdefence_get_course_module_data(null, $ogranizerid);
    if ($existing = $DB->get_record('labdefence_slot_appointments',
        array('slotid' => (int)$slotid, 'userid' => (int)$userid), 'id', IGNORE_MISSING)) {
        return (int)$existing->id;
    }

    $appointment = new stdClass();
    $appointment->slotid = (int)$slotid;
    $appointment->userid = (int)$userid;
    // Persist the logical Moodle group before creating the participant event.
    // labdefence_add_event_appointment() reads appointment->groupid to render
    // the event group id/name and to scope participant data. Writing 0 first
    // caused r9 group events to be created as ungrouped and then never repaired.
    $appointment->groupid = (int)$groupid;
    $appointment->applicantid = $applicantid ? (int)$applicantid : (int)$userid;

    $appointment->attended = null;
    $appointment->grade = null;
    $appointment->feedback = '';
    $appointment->comments = '';
    $appointment->registrationtime = time();
    if (labdefence_labdefence_enabled($labdefence)) {
        if (!$labitemid) {
            throw new moodle_exception('labitemrequired', 'labdefence');
        }
        $labitem = \mod_labdefence\local\labitem_manager::validate_for_labdefence(
            (int)$labdefence->id, (int)$labitemid, true
        );
        $appointment->labitemid = (int)$labitemid;
        if ($labvariantid) {
            \mod_labdefence\local\labvariant_manager::get((int)$labitemid, (int)$labvariantid, false);
            $appointment->labvariantid = (int)$labvariantid;
        } else {
            $resolvedvariant = \mod_labdefence\local\lab_report_readiness_service::resolve_variant(
                $labdefence, $labitem, $groupid ? null : (int)$userid, $groupid ?: null
            );
            if (!empty($resolvedvariant['variant'])) {
                $appointment->labvariantid = (int)$resolvedvariant['variant']->id;
            } else if (\mod_labdefence\local\labvariant_manager::get_all((int)$labitemid, true)) {
                throw new moodle_exception((string)($resolvedvariant['reason'] ?: 'labvariantrequired'), 'labdefence');
            }
        }
    } else {
        if ($labitemid) {
            $appointment->labitemid = (int)$labitemid;
        }
        if ($labvariantid) {
            $appointment->labvariantid = (int)$labvariantid;
        }
    }
    if ($teacherapplicantid) {
        $appointment->teacherapplicantid = (int)$teacherapplicantid;
        $appointment->teacherapplicanttimemodified = time();
    }

    $appointment->id = $DB->insert_record('labdefence_slot_appointments', $appointment);
    $appointment->eventid = labdefence_add_event_appointment($cm->id, $appointment);
    if ($trainerevents) {
        labdefence_add_event_appointment_trainer($cm->id, $appointment, $trainerid);
    }
    $DB->update_record('labdefence_slot_appointments', $appointment);

    if (labdefence_hasqueue($labdefence->id)) {
        if (labdefence_labdefence_enabled($labdefence)) {
            // A successful appointment consumes only the active intent for this laboratory.
            // Queues for other laboratories are independent and must be preserved.
            labdefence_delete_user_from_any_queue($labdefence->id, $groupid ? null : $userid, $groupid ?: null,
                $entitylock, $queuesalreadylocked, $labitemid);
        } else {
            $booked = $groupid ? labdefence_count_bookedslots($labdefence->id, null, $groupid)
                : labdefence_count_bookedslots($labdefence->id, $userid, null);
            if (labdefence_multiplebookings_status($booked, $labdefence) == LABDEFENCE_USERSLOTS_MAX_REACHED) {
                labdefence_delete_user_from_any_queue($labdefence->id, $groupid ? null : $userid, $groupid ?: null,
                    $entitylock, $queuesalreadylocked);
            }
        }
    }
    if ($labdefence->isgrouplabdefence == LABDEFENCE_GROUPMODE_NEWGROUPBOOKING ||
            $labdefence->isgrouplabdefence == LABDEFENCE_GROUPMODE_NEWGROUPSLOT) {
        labdefence_groupsynchronization($slotid, $userid, 'add');
    }
    return (int)$appointment->id;
}

function labdefence_queue_single_appointment($slotid, $userid, $applicantid = 0, $groupid = 0,
        $teacherapplicantid = null, ?int $labitemid = null, ?int $labvariantid = null) {
    global $DB;

    // The unique table index is the final guard; this precheck preserves the
    // existing queue position when a repeated HTTP request reaches the server.
    if ($existing = $DB->get_record('labdefence_slot_queues', array('slotid' => (int)$slotid, 'userid' => (int)$userid),
        'id', IGNORE_MISSING)) {
        return (int)$existing->id;
    }

    $appointment = new stdClass();
    $appointment->slotid = (int)$slotid;
    $appointment->userid = (int)$userid;
    $appointment->groupid = (int)$groupid;
    $appointment->applicantid = $applicantid ? (int)$applicantid : (int)$userid;

    if ($labitemid) {
        $appointment->labitemid = (int)$labitemid;
    }
    if ($labvariantid) {
        $appointment->labvariantid = (int)$labvariantid;
    }
    if ($teacherapplicantid) {
        $appointment->teacherapplicantid = (int)$teacherapplicantid;
    }

    return $DB->insert_record('labdefence_slot_queues', $appointment);
}


/**
 * Moves an existing participant or existing-course Moodle group booking to another slot.
 *
 * This is the staff-side equivalent of reregister: it is used by the native
 * assignment flow when a teacher/admin selects a participant/group that is
 * already booked elsewhere in the same Lab Defence. It preserves the group
 * representative (applicantid), comments are intentionally not carried between
 * slots, and all appointment/calendar mutations run under the same logical
 * user/group lock plus deterministic slot-row locks as normal registration.
 *
 * @param int $slotid Target slot id.
 * @param int $groupid Existing Moodle group id, or 0 for single-user mode.
 * @param int $userid User id in single-user mode.
 * @param int|null $teacherapplicantid Selected mentor id, if known.
 * @return bool
 */
function labdefence_move_appointment_to_slot($slotid, $groupid = 0, $userid = 0, $teacherapplicantid = null): bool {
    global $DB, $USER;

    $slotid = (int)$slotid;
    $groupid = (int)$groupid;
    $userid = (int)$userid;
    $slotrecord = $DB->get_record('labdefence_slots', array('id' => $slotid), '*', MUST_EXIST);
    $labdefence = $DB->get_record('labdefence', array('id' => (int)$slotrecord->labdefenceid), '*', MUST_EXIST);
    $cm = get_coursemodule_from_instance('labdefence', $labdefence->id, $labdefence->course, false, MUST_EXIST);
    $context = context_module::instance($cm->id, MUST_EXIST);

    $members = array();
    if ((int)$labdefence->isgrouplabdefence === LABDEFENCE_GROUPMODE_EXISTINGGROUPS && $groupid) {
        $members = labdefence_get_active_group_register_members($context, $groupid);
        if (!$members) {
            return false;
        }
        $userids = array_map(static fn($m) => (int)$m->id, $members);
        $mentorvalidationuserid = (int)reset($members)->id;
        $lockuserid = 0;
    } else {
        if ($userid <= 0) {
            return false;
        }
        $participant = core_user::get_user($userid);
        if (!$participant || !is_enrolled($context, $participant, 'mod/labdefence:register', true)) {
            return false;
        }
        $userids = array($userid);
        $mentorvalidationuserid = $userid;
        $lockuserid = $userid;
    }

    $entitylock = labdefence_acquire_activity_booking_lock((int)$labdefence->id, $lockuserid, $groupid ?: 0);
    $oldslotids = array();
    try {
        $activewhere = labdefence_labdefence_enabled($labdefence) ? ' AND a.attended IS NULL' : '';
        $loadold = static function() use ($DB, $labdefence, $groupid, $userids, $activewhere): array {
            if ($groupid) {
                return $DB->get_records_sql('SELECT a.*
                                              FROM {labdefence_slot_appointments} a
                                              JOIN {labdefence_slots} s ON s.id = a.slotid
                                             WHERE s.labdefenceid = :labdefenceid AND a.groupid = :groupid' . $activewhere,
                    array('labdefenceid' => (int)$labdefence->id, 'groupid' => (int)$groupid));
            }
            list($insql, $params) = $DB->get_in_or_equal($userids, SQL_PARAMS_NAMED);
            $params['labdefenceid'] = (int)$labdefence->id;
            return $DB->get_records_sql('SELECT a.*
                                          FROM {labdefence_slot_appointments} a
                                          JOIN {labdefence_slots} s ON s.id = a.slotid
                                         WHERE s.labdefenceid = :labdefenceid AND a.userid ' . $insql . $activewhere, $params);
        };

        $oldapps = $loadold();
        $oldslotids = array_values(array_unique(array_map(static fn($app) => (int)$app->slotid, $oldapps)));
        if ($oldapps && count($oldslotids) === 1 && (int)reset($oldslotids) === $slotid) {
            return true;
        }
        $queueslotids = labdefence_get_entity_queue_slotids((int)$labdefence->id, $userid, $groupid ?: null);

        $transaction = $DB->start_delegated_transaction();
        try {
            $locked = labdefence_lock_slots_for_booking(array_merge(array($slotid), $oldslotids, $queueslotids),
                (int)$labdefence->id);
            $slotrecord = $locked[$slotid];

            if ($groupid) {
                $members = labdefence_get_active_group_register_members($context, $groupid);
                if (!$members) {
                    $transaction->allow_commit();
                    return false;
                }
                $userids = array_map(static fn($m) => (int)$m->id, $members);
                $mentorvalidationuserid = (int)reset($members)->id;
            }

            $oldapps = $loadold();
            $oldslotids = array_values(array_unique(array_map(static fn($app) => (int)$app->slotid, $oldapps)));
            if ($oldapps && count($oldslotids) === 1 && (int)reset($oldslotids) === $slotid) {
                $transaction->allow_commit();
                return true;
            }
            if (!$oldapps) {
                $transaction->allow_commit();
                return false;
            }
            $preservedlabitemid = labdefence_labdefence_enabled($labdefence)
                ? labdefence_labdefence_consistent_labitemid($oldapps, true)
                : null;
            $preservedlabvariantid = labdefence_labdefence_enabled($labdefence)
                ? labdefence_labdefence_consistent_labvariantid($oldapps, false)
                : null;

            $mentor = labdefence_resolve_slot_mentor($slotrecord, $cm, $mentorvalidationuserid,
                $teacherapplicantid === null ? null : (int)$teacherapplicantid, false);
            if (!$mentor['ok']) {
                $transaction->allow_commit();
                return false;
            }
            $teacherapplicantid = $mentor['mentorid'];

            if ($groupid && labdefence_slot_has_other_existing_group_booking($slotid, $groupid)) {
                $transaction->allow_commit();
                return false;
            }

            $oldtargetids = array();
            foreach ($oldapps as $oldapp) {
                if ((int)$oldapp->slotid === $slotid) {
                    $oldtargetids[(int)$oldapp->id] = true;
                }
            }
            $targetcount = labdefence_count_slotappointments(array($slotid)) - count($oldtargetids);
            $capacity = $groupid ? 1 : labdefence_get_effective_slot_capacity($slotrecord);
            if ($capacity > 0 && $targetcount >= $capacity) {
                $transaction->allow_commit();
                return false;
            }

            if (labdefence_userslotsdailylimitreached($labdefence, $groupid ? 0 : $userid,
                    $groupid, $oldslotids)) {
                $transaction->allow_commit();
                return false;
            }

            $applicantid = 0;
            if ($groupid) {
                $applicantid = labdefence_get_activity_group_representative_id((int)$labdefence->id, $groupid);
                if (!$applicantid) {
                    foreach ($oldapps as $oldapp) {
                        if (!empty($oldapp->applicantid)) {
                            $applicantid = (int)$oldapp->applicantid;
                            break;
                        }
                    }
                }
                if (!$applicantid) {
                    $applicantid = (int)$USER->id;
                }
            }

            foreach ($oldapps as $oldapp) {
                labdefence_unregister_single_appointment((int)$oldapp->slotid, (int)$oldapp->userid, $labdefence, false);
            }

            $generatetrainerevents = true;
            foreach ($userids as $memberuserid) {
                $createdid = labdefence_register_single_appointment($slotid, (int)$memberuserid,
                    $groupid ? $applicantid : 0, $groupid, $teacherapplicantid,
                    $generatetrainerevents, $teacherapplicantid, (int)$labdefence->id, $entitylock, true,
                    $preservedlabitemid, $preservedlabvariantid);
                if (!$createdid) {
                    throw new moodle_exception('groupbookingfailed', 'labdefence');
                }
                $generatetrainerevents = false;
            }
            $transaction->allow_commit();
        } catch (Throwable $e) {
            $transaction->rollback($e);
            throw $e;
        }
    } finally {
        labdefence_release_activity_booking_lock($entitylock);
    }

    if ($groupid) {
        labdefence_refresh_group_participant_calendar_events((int)$labdefence->id, $slotid, $groupid);
    }
    if ($groupid && !empty($teacherapplicantid)) {
        labdefence_refresh_selected_mentor_calendar_event((int)$labdefence->id, $slotid,
            (int)$teacherapplicantid, $groupid);
    }
    foreach (array_unique($oldslotids) as $oldslotid) {
        if ((int)$oldslotid !== $slotid) {
            labdefence_refresh_slot_calendar_after_unregistration((int)$oldslotid, $labdefence);
            if (labdefence_hasqueue((int)$labdefence->id)) {
                labdefence_promote_next_queue_entry((int)$oldslotid);
            }
        }
    }

    return true;
}

function labdefence_reregister_appointment($slotid, $groupid = 0, $teacherapplicantid = null, $sourceappointmentid = 0) {
    global $DB, $USER;

    $slotid = (int)$slotid;
    $groupid = (int)$groupid;
    $slotrecord = $DB->get_record('labdefence_slots', array('id' => $slotid), '*', MUST_EXIST);
    $labdefence = $DB->get_record('labdefence', array('id' => $slotrecord->labdefenceid), '*', MUST_EXIST);
    $cm = get_coursemodule_from_instance('labdefence', $labdefence->id, $labdefence->course, false, MUST_EXIST);
    $context = context_module::instance($cm->id, MUST_EXIST);
    $members = array();
    $mentorvalidationuserid = (int)$USER->id;
    if ((int)$labdefence->isgrouplabdefence === LABDEFENCE_GROUPMODE_EXISTINGGROUPS && $groupid) {
        $members = labdefence_get_active_group_register_members($context, (int)$groupid);
        if (!$members) {
            return false;
        }
        $mentorvalidationuserid = (int)reset($members)->id;
    }

    $entitylock = labdefence_acquire_activity_booking_lock((int)$labdefence->id, (int)$USER->id, $groupid);
    try {
        if ($groupid) {
            labdefence_require_activity_group_representative((int)$labdefence->id, $groupid, (int)$USER->id, true);
        }
        $mentor = labdefence_resolve_slot_mentor($slotrecord, $cm, $mentorvalidationuserid,
            $teacherapplicantid === null ? null : (int)$teacherapplicantid, true);
        if (!$mentor['ok']) {
            return false;
        }
        $teacherapplicantid = $mentor['mentorid'];
        if (labdefence_labdefence_enabled($labdefence) && !empty($teacherapplicantid) &&
                !labdefence_labdefence_teacher_allowed($labdefence, (int)$teacherapplicantid,
                    $groupid ? null : (int)$USER->id, $groupid ?: null)) {
            return false;
        }
        $userids = $members ? array_map(static fn($m) => (int)$m->id, $members) : array((int)$USER->id);
        $sourceappointmentid = (int)$sourceappointmentid;
        $sourceslotid = 0;
        if (labdefence_labdefence_enabled($labdefence)) {
            if ($sourceappointmentid <= 0) {
                return false;
            }
            $sourceparams = [
                'appointmentid' => $sourceappointmentid,
                'labdefenceid' => (int)$labdefence->id,
                'subjectid' => $groupid ? $groupid : (int)$USER->id,
            ];
            $sourcewhere = $groupid ? 'a.groupid = :subjectid' : 'a.userid = :subjectid';
            $source = $DB->get_record_sql(
                'SELECT a.*
                   FROM {labdefence_slot_appointments} a
                   JOIN {labdefence_slots} s ON s.id = a.slotid
                  WHERE a.id = :appointmentid
                    AND s.labdefenceid = :labdefenceid
                    AND ' . $sourcewhere . '
                    AND a.attended IS NULL',
                $sourceparams, IGNORE_MISSING
            );
            if (!$source) {
                return false;
            }
            $sourceslotid = (int)$source->slotid;
            $loadold = static function() use ($DB, $labdefence, $sourceslotid, $groupid, $USER): array {
                $params = [
                    'labdefenceid' => (int)$labdefence->id,
                    'sourceslotid' => $sourceslotid,
                    'subjectid' => $groupid ? $groupid : (int)$USER->id,
                ];
                $where = $groupid ? 'a.groupid = :subjectid' : 'a.userid = :subjectid';
                return $DB->get_records_sql(
                    'SELECT a.*
                       FROM {labdefence_slot_appointments} a
                       JOIN {labdefence_slots} s ON s.id = a.slotid
                      WHERE s.labdefenceid = :labdefenceid
                        AND a.slotid = :sourceslotid
                        AND ' . $where . '
                        AND a.attended IS NULL',
                    $params
                );
            };
        } else {
            list($insql, $params) = $DB->get_in_or_equal($userids, SQL_PARAMS_NAMED);
            $params['labdefenceid'] = (int)$labdefence->id;
            $loadold = static function() use ($DB, $insql, $params): array {
                return $DB->get_records_sql('SELECT a.*
                                              FROM {labdefence_slot_appointments} a
                                              JOIN {labdefence_slots} s ON s.id = a.slotid
                                             WHERE a.userid ' . $insql . ' AND s.labdefenceid = :labdefenceid',
                    $params);
            };
        }
        $oldapps = $loadold();
        $oldslotids = array_map(static fn($app) => (int)$app->slotid, $oldapps);
        $queueslotids = labdefence_get_entity_queue_slotids((int)$labdefence->id, (int)$USER->id, $groupid ?: null);

        $transaction = $DB->start_delegated_transaction();
        try {
            $locked = labdefence_lock_slots_for_booking(array_merge(array($slotid), $oldslotids, $queueslotids),
                (int)$labdefence->id);
            $slotrecord = $locked[$slotid];
            // Revalidate the selected mentor after locking the slot. A manager
            // may have changed labdefence_slot_trainer while this request waited.
            $mentor = labdefence_resolve_slot_mentor($slotrecord, $cm, $mentorvalidationuserid,
                $teacherapplicantid === null ? null : (int)$teacherapplicantid, true);
            if (!$mentor['ok']) {
                $transaction->allow_commit();
                return false;
            }
            $teacherapplicantid = $mentor['mentorid'];
            if (labdefence_labdefence_enabled($labdefence) && !empty($teacherapplicantid) &&
                    !labdefence_labdefence_teacher_allowed($labdefence, (int)$teacherapplicantid,
                        $groupid ? null : (int)$USER->id, $groupid ?: null)) {
                $transaction->allow_commit();
                return false;
            }
            // Re-read only after the logical and all relevant slot locks have
            // been acquired. Two concurrent reregister requests now serialize
            // as X→A followed by A→B rather than creating both A and B.
            $oldapps = $loadold();
            $oldslotids = array_map(static fn($app) => (int)$app->slotid, $oldapps);
            if (!$oldapps) {
                $transaction->allow_commit();
                return false;
            }
            $preservedlabitemid = labdefence_labdefence_enabled($labdefence)
                ? labdefence_labdefence_consistent_labitemid($oldapps, true)
                : null;
            $preservedlabvariantid = labdefence_labdefence_enabled($labdefence)
                ? labdefence_labdefence_consistent_labvariantid($oldapps, false)
                : null;
            if (labdefence_labdefence_enabled($labdefence)) {
                $hardreason = labdefence_labdefence_slot_hard_rule_reason(
                    $labdefence, $slotrecord, $groupid ? null : (int)$USER->id, $groupid ?: null, [$sourceslotid]
                );
                if ($hardreason !== null) {
                    $transaction->allow_commit();
                    return false;
                }
                $labcheck = labdefence_labdefence_validate_booking(
                    $labdefence,
                    $preservedlabitemid,
                    $groupid ? null : (int)$USER->id,
                    $groupid ?: null,
                    0,
                    $slotrecord,
                    $sourceslotid
                );
                if (!$labcheck['ok']) {
                    $transaction->allow_commit();
                    return false;
                }
            }
            if ($groupid && labdefence_slot_has_other_existing_group_booking($slotid, $groupid)) {
                // A target slot may contain this group during an idempotent
                // retry, but never a different existing Moodle group. Keep the
                // server-side rule aligned with labdefence_slot::is_full().
                $transaction->allow_commit();
                return false;
            }
            $capacity = labdefence_get_effective_slot_capacity($slotrecord);
            $currentoccupancy = labdefence_count_slotappointments(array($slotid));
            if ($slotid === $sourceslotid) {
                $currentoccupancy = max(0, $currentoccupancy - count($oldapps));
            }
            if ($capacity > 0 && $currentoccupancy >= $capacity) {
                $transaction->allow_commit();
                return false;
            }
            if ($teacherapplicantid && (int)$labdefence->isgrouplabdefence !== LABDEFENCE_GROUPMODE_EXISTINGGROUPS) {
                $candidates = labdefence_get_slot_mentor_candidates($slotrecord, $cm, $mentorvalidationuserid);
                if (count($candidates) > 1) {
                    $mentorcapacity = labdefence_get_effective_mentor_capacity($slotrecord, count($candidates));
                    $mentorbookings = $DB->count_records('labdefence_slot_appointments', array(
                        'slotid' => $slotid, 'teacherapplicantid' => (int)$teacherapplicantid));
                    if ($slotid === $sourceslotid) {
                        foreach ($oldapps as $oldapp) {
                            if ((int)($oldapp->teacherapplicantid ?? 0) === (int)$teacherapplicantid) {
                                $mentorbookings = max(0, $mentorbookings - 1);
                            }
                        }
                    }
                    if ($mentorcapacity > 0 && $mentorbookings >= $mentorcapacity) {
                        $transaction->allow_commit();
                        return false;
                    }
                }
            }
            // Reregister removes these old rows in the same transaction. Count
            // only appointments that will remain when deciding whether this is
            // an additional booking in the rolling daily window.
            if (labdefence_userslotsdailylimitreached($labdefence, $groupid ? 0 : (int)$USER->id,
                    $groupid, $oldslotids)) {
                $transaction->allow_commit();
                return false;
            }
            $groupapplicantid = 0;
            if ($groupid) {
                $groupapplicantid = labdefence_get_activity_group_representative_id((int)$labdefence->id, $groupid);
                if (!$groupapplicantid) {
                    $groupapplicantid = (int)$USER->id;
                }
            }
            foreach ($oldapps as $oldapp) {
                labdefence_unregister_single_appointment((int)$oldapp->slotid, (int)$oldapp->userid, $labdefence, false);
            }
            $generatetrainerevents = true;
            foreach ($userids as $userid) {
                $id = labdefence_register_single_appointment($slotid, $userid,
                    $groupid ? $groupapplicantid : 0, $groupid, $teacherapplicantid,
                    $generatetrainerevents, $teacherapplicantid, (int)$labdefence->id, $entitylock, true,
                    $preservedlabitemid, $preservedlabvariantid);
                if (!$id) {
                    throw new moodle_exception('groupbookingfailed', 'labdefence');
                }
                $generatetrainerevents = false;
            }
            $transaction->allow_commit();
        } catch (Throwable $e) {
            $transaction->rollback($e);
            throw $e;
        }
    } finally {
        labdefence_release_activity_booking_lock($entitylock);
    }
    if ($groupid) {
        labdefence_refresh_group_participant_calendar_events((int)$labdefence->id, $slotid, $groupid);
    }
    if ($groupid && !empty($teacherapplicantid)) {
        labdefence_refresh_selected_mentor_calendar_event((int)$labdefence->id, $slotid,
            (int)$teacherapplicantid, $groupid);
    }
    foreach (array_unique($oldslotids) as $oldslotid) {
        if ($oldslotid !== $slotid) {
            labdefence_refresh_slot_calendar_after_unregistration($oldslotid, $labdefence);
            if (labdefence_hasqueue($labdefence->id)) {
                labdefence_promote_next_queue_entry($oldslotid);
            }
        }
    }
    return true;
}

/**
 * Rebuilds the appropriate trainer/selected-mentor calendar representation
 * after committed appointment deletion. It runs outside the booking lock so
 * Calendar writes do not extend the critical registration transaction.
 */
function labdefence_refresh_slot_calendar_after_unregistration(int $slotid, stdClass $labdefence): void {
    global $DB;

    $course = $DB->get_record('course', array('id' => $labdefence->course), 'id', MUST_EXIST);
    $cm = get_coursemodule_from_instance('labdefence', $labdefence->id, $course->id, false, MUST_EXIST);
    $apps = $DB->get_records('labdefence_slot_appointments', array('slotid' => $slotid));
    if ($apps) {
        // Participant events also render the current group id and the current
        // appointment-row participant list. Refresh them after a deletion so
        // they cannot retain a removed group member or an old groupid=0 event.
        foreach ($apps as $appointment) {
            labdefence_add_event_appointment($cm->id, $appointment);
        }

        // Persistent trainer events are slot-owned and refreshed once each.
        $persistenttrainers = labdefence_get_slot_trainers($slotid);
        foreach ($persistenttrainers as $trainerid) {
            labdefence_refresh_slot_trainer_calendar_event($cm->id, $slotid, (int)$trainerid);
        }

        // External selected mentors are appointment-owned but logically scoped
        // by (slot, group, mentor). Never create an event per remaining row:
        // that was the r8 duplicate/stale-event regression.
        $scopes = $DB->get_records_sql(
            'SELECT MIN(id) AS id, groupid, teacherapplicantid
               FROM {labdefence_slot_appointments}
              WHERE slotid = :slotid AND teacherapplicantid IS NOT NULL
           GROUP BY groupid, teacherapplicantid
           ORDER BY groupid ASC, teacherapplicantid ASC',
            array('slotid' => $slotid));
        foreach ($scopes as $scope) {
            if (in_array((int)$scope->teacherapplicantid, $persistenttrainers, true)) {
                continue;
            }
            labdefence_refresh_selected_mentor_calendar_event((int)$labdefence->id, $slotid,
                (int)$scope->teacherapplicantid, (int)$scope->groupid);
        }
        return;
    }
    if (!empty($labdefence->nocalendareventslotcreation)) {
        return;
    }
    foreach (labdefence_get_slot_trainers($slotid) as $trainerid) {
        $record = $DB->get_record('labdefence_slot_trainer', array('slotid' => $slotid, 'trainerid' => $trainerid), '*', IGNORE_MISSING);
        if (!$record) {
            $record = (object)array('slotid' => $slotid, 'trainerid' => $trainerid, 'eventid' => null);
            $record->id = $DB->insert_record('labdefence_slot_trainer', $record);
        }
        if (!empty($record->eventid)) {
            labdefence_calendar_delete_events(array('id' => $record->eventid));
        }
        $record->eventid = labdefence_add_event_slot($cm->id, $slotid, $trainerid);
        $DB->update_record('labdefence_slot_trainer', $record);
    }
}

function labdefence_unregister_appointment($slotid, $groupid, $labdefenceid) {
    global $DB, $USER;

    $slotid = (int)$slotid;
    $groupid = (int)$groupid;
    $labdefence = $DB->get_record('labdefence', array('id' => (int)$labdefenceid), '*', MUST_EXIST);
    $entitylock = labdefence_acquire_activity_booking_lock((int)$labdefence->id, (int)$USER->id, $groupid);
    try {
        if ($groupid) {
            labdefence_require_activity_group_representative((int)$labdefence->id, $groupid, (int)$USER->id);
        }
        $transaction = $DB->start_delegated_transaction();
        try {
            labdefence_lock_slot_for_booking($slotid, (int)$labdefence->id);
            $conditions = array('slotid' => $slotid);
            if ($groupid) {
                $conditions['groupid'] = $groupid;
            } else {
                $conditions['userid'] = (int)$USER->id;
            }
            $appointments = $DB->get_records('labdefence_slot_appointments', $conditions);
            if (!$appointments) {
                $transaction->allow_commit();
                return false;
            }
            foreach ($appointments as $appointment) {
                labdefence_unregister_single_appointment($slotid, (int)$appointment->userid, $labdefence, false);
            }
            $transaction->allow_commit();
        } catch (Throwable $e) {
            $transaction->rollback($e);
            throw $e;
        }
    } finally {
        labdefence_release_activity_booking_lock($entitylock);
    }
    labdefence_refresh_slot_calendar_after_unregistration($slotid, $labdefence);
    if (labdefence_hasqueue($labdefence->id)) {
        labdefence_promote_next_queue_entry($slotid);
    }
    return true;
}

function labdefence_unregister_single_appointment($slotid, $userid, $labdefence = null, bool $lockslot = true) {
    global $DB;

    if (empty($labdefence)) {
        $labdefence = labdefence_get_labdefence();
    }
    $transaction = null;
    if ($lockslot) {
        $transaction = $DB->start_delegated_transaction();
        labdefence_lock_slot_for_booking((int)$slotid, (int)$labdefence->id);
    }
    try {
        $appointment = $DB->get_record('labdefence_slot_appointments', array('userid' => (int)$userid, 'slotid' => (int)$slotid));
        if (!$appointment) {
            if ($transaction) { $transaction->allow_commit(); }
            return false;
        }
        $selectedtrainerid = !empty($appointment->teacherapplicantid) ? (int)$appointment->teacherapplicantid : 0;
        $selectedmentoreventid = !empty($appointment->teacherapplicanteventid) ? (int)$appointment->teacherapplicanteventid : 0;
        labdefence_calendar_delete_events(array('id' => $appointment->eventid));
        $ok = $DB->delete_records('labdefence_slot_appointments', array('id' => (int)$appointment->id));
        if ($ok && $selectedtrainerid) {
            labdefence_refresh_selected_mentor_calendar_event((int)$labdefence->id, (int)$slotid, $selectedtrainerid,
                (int)$appointment->groupid, $selectedmentoreventid);
        }
        if (!$DB->record_exists('labdefence_slot_appointments', array('slotid' => (int)$slotid))) {
            labdefence_calendar_delete_events(array('modulename' => 'labdefence', 'eventtype' => 'Appointment',
                'uuid' => $appointment->id));
        }
        if ($labdefence->isgrouplabdefence == LABDEFENCE_GROUPMODE_NEWGROUPBOOKING ||
                $labdefence->isgrouplabdefence == LABDEFENCE_GROUPMODE_NEWGROUPSLOT) {
            labdefence_groupsynchronization($slotid, $userid, 'remove');
        }
        if ($transaction) {
            $transaction->allow_commit();
            labdefence_refresh_slot_calendar_after_unregistration((int)$slotid, $labdefence);
        }
        return (bool)$ok;
    } catch (Throwable $e) {
        if ($transaction) { $transaction->rollback($e); }
        throw $e;
    }
}

function labdefence_evaluate_slots($data, ?stdClass $labdefence = null) {
    global $DB;

    $labdefence = $labdefence ?? labdefence_get_labdefence();
    $slotids = array();

    if (!isset($data->apps) || !is_array($data->apps) || empty($data->slotenable)) {
        return $slotids;
    }

    $islabmode = labdefence_labdefence_enabled($labdefence);
    $transaction = $islabmode ? $DB->start_delegated_transaction() : null;
    $groupintegritycache = [];
    try {
        foreach ($data->apps as $appid => $app) {
            $newapp = $DB->get_record('labdefence_slot_appointments', array('id' => (int)$appid));
            if (!$newapp || empty($data->slotenable[$newapp->slotid])) {
                continue;
            }
            $slot = $DB->get_record('labdefence_slots', [
                'id' => (int)$newapp->slotid,
                'labdefenceid' => (int)$labdefence->id,
            ]);
            if (!$slot) {
                // Never allow an appointment id from another Lab Defence to piggyback
                // on a valid evaluation form submission.
                throw new moodle_exception('message_error_action_notallowed', 'labdefence');
            }

            if ($islabmode) {
                if (!empty($newapp->groupid)) {
                    $groupkey = (int)$newapp->slotid . ':' . (int)$newapp->groupid;
                    if (!array_key_exists($groupkey, $groupintegritycache)) {
                        $grouprows = $DB->get_records('labdefence_slot_appointments', [
                            'slotid' => (int)$newapp->slotid,
                            'groupid' => (int)$newapp->groupid,
                        ], 'id ASC', 'id, labitemid, labvariantid, teacherapplicantid');
                        $groupintegritycache[$groupkey] = labdefence_labdefence_assert_logical_group_integrity(
                            $grouprows, true
                        );
                    }
                    if ((int)$newapp->labitemid !== (int)$groupintegritycache[$groupkey]) {
                        throw new moodle_exception('labgroupintegrityerror', 'labdefence');
                    }
                }
                labdefence_assert_evaluation_lane_access($labdefence, $newapp);
                if (empty($newapp->labitemid)) {
                    throw new moodle_exception('labitemrequired', 'labdefence');
                }
                $labitem = \mod_labdefence\local\labitem_manager::validate_for_labdefence(
                    (int)$labdefence->id, (int)$newapp->labitemid, false
                );
                $attended = !empty($app['attended']) ? 1 : 0;
                $feedback = isset($app['feedback']) ? clean_param($app['feedback'], PARAM_TEXT) : '';
                $grade = null;
                if ($attended) {
                    $rawgrade = $app['grade'] ?? null;
                    if ($rawgrade === '' || $rawgrade === null || !is_numeric($rawgrade)) {
                        throw new moodle_exception('labgradeoutofrange', 'labdefence');
                    }
                    $grade = (float)$rawgrade;
                    if (!is_finite($grade) || $grade < 0 || $grade > (float)$labitem->grademax) {
                        throw new moodle_exception('labgradeoutofrange', 'labdefence');
                    }
                }

                $newapp->attended = $attended;
                $newapp->grade = $grade;
                $newapp->feedback = $feedback;
                $DB->update_record('labdefence_slot_appointments', $newapp);

                $status = \mod_labdefence\local\labgrade_manager::regrade_user_lab(
                    $labdefence, $labitem, (int)$newapp->userid
                );
                if ($status !== GRADE_UPDATE_OK) {
                    if (defined('GRADE_UPDATE_ITEM_LOCKED') && $status === GRADE_UPDATE_ITEM_LOCKED) {
                        throw new moodle_exception('labgradebooklocked', 'labdefence');
                    }
                    throw new moodle_exception('labgradebookerror', 'labdefence');
                }
                if ($attended && $grade !== null) {
                    labdefence_labdefence_consume_reopen(
                        (int)$labdefence->id,
                        (int)$labitem->id,
                        !empty($newapp->groupid) ? null : (int)$newapp->userid,
                        !empty($newapp->groupid) ? (int)$newapp->groupid : null
                    );
                }
            } else {
                // Preserve the legacy aggregate grading semantics outside Lab Defence Mode.
                $newapp->attended = $app['attended'];
                if ($labdefence->grade > 0) {
                    $newapp->grade = isset($app['grade']) ? $app['grade'] : -1;
                } else {
                    $newapp->grade = isset($app['grade']) ? $app['grade'] : 0;
                }
                $newapp->feedback = isset($app['feedback']) ? $app['feedback'] : '';
                $DB->update_record('labdefence_slot_appointments', $newapp);
                labdefence_update_grades($labdefence, $newapp->userid);
            }

            $slotids[] = (int)$newapp->slotid;
        }

        if ($transaction) {
            $transaction->allow_commit();
        }
    } catch (Throwable $e) {
        if ($transaction) {
            $transaction->rollback($e);
        }
        throw $e;
    }

    return array_values(array_unique($slotids));
}

function labdefence_get_course_module_data($id = null, $n = null) {
    global $DB;

    $id = $id === null ? optional_param('id', 0, PARAM_INT) : $id; // Course_module ID, or.
    $n = $n == null ? optional_param('o', 0, PARAM_INT) : $n; // Lab Defence instance ID.

    if ($id) {
        $cm = get_coursemodule_from_id('labdefence', $id, 0, false, MUST_EXIST);
        $course = $DB->get_record('course', array('id' => $cm->course), '*', MUST_EXIST);
        $labdefence = $DB->get_record('labdefence', array('id' => $cm->instance), '*', MUST_EXIST);
    } else if ($n) {
        $labdefence = $DB->get_record('labdefence', array('id' => $n), '*', MUST_EXIST);
        $course = $DB->get_record('course', array('id' => $labdefence->course), '*', MUST_EXIST);
        $cm = get_coursemodule_from_instance('labdefence', $labdefence->id, $course->id, false, MUST_EXIST);
    } else {
        throw new \coding_exception('labdefence_get_course_module_data: You must specify a course_module ID or an instance ID');
    }

    $context = context_module::instance($cm->id, MUST_EXIST);

    return array($cm, $course, $labdefence, $context);
}

function labdefence_get_course_module_data_new() {
    global $DB;

    $id = optional_param('id', 0, PARAM_INT); // Course_module ID, or.
    $n = optional_param('o', 0, PARAM_INT); // Lab Defence instance ID - it should be named as the first character of the module.

    $instance = new stdClass();

    if ($id) {
        $instance->cm = get_coursemodule_from_id('labdefence', $id, 0, false, MUST_EXIST);
        $instance->course = $DB->get_record('course', array('id' => $instance->cm->course), '*', MUST_EXIST);
        $instance->labdefence = $DB->get_record('labdefence', array('id' => $instance->cm->instance), '*', MUST_EXIST);
    } else if ($n) {
        $instance->labdefence = $DB->get_record('labdefence', array('id' => $n), '*', MUST_EXIST);
        $instance->course = $DB->get_record('course', array('id' => $instance->labdefence->course), '*', MUST_EXIST);
        $instance->cm = get_coursemodule_from_instance(
            'labdefence', $instance->labdefence->id, $instance->course->id,
            false, MUST_EXIST
        );
    } else {
        throw new \coding_exception('labdefence_get_course_module_data_new: You must specify a course_module ID or an instance ID');
    }

    $instance->context = context_module::instance($instance->cm->id, MUST_EXIST);

    return $instance;
}

function labdefence_get_labdefence() {
    global $DB;

    $id = optional_param('id', 0, PARAM_INT); // Course_module ID, or.
    $n = optional_param('o', 0, PARAM_INT); // Lab Defence instance ID - it should be named as the first character of the module.

    if ($id) {
        $cm = get_coursemodule_from_id('labdefence', $id, 0, false, MUST_EXIST);
        $labdefence = $DB->get_record('labdefence', array('id' => $cm->instance), '*', MUST_EXIST);
    } else if ($n) {
        $labdefence = $DB->get_record('labdefence', array('id' => $n), '*', MUST_EXIST);
    } else {
        throw new \coding_exception('labdefence_get_labdefence: You must specify a course_module ID or an instance ID');
    }

    return $labdefence;
}

function labdefence_get_cm() {
    global $DB;

    $id = optional_param('id', 0, PARAM_INT); // Course_module ID, or.
    $n = optional_param('o', 0, PARAM_INT); // Lab Defence instance ID - it should be named as the first character of the module.

    if ($id) {
        $cm = get_coursemodule_from_id('labdefence', $id, 0, false, MUST_EXIST);
    } else if ($n) {
        $labdefence = $DB->get_record('labdefence', array('id' => $n), '*', MUST_EXIST);
        $course = $DB->get_record('course', array('id' => $labdefence->course), '*', MUST_EXIST);
        $cm = get_coursemodule_from_instance('labdefence', $labdefence->id, $course->id, false, MUST_EXIST);
    } else {
        throw new \coding_exception('labdefence_get_cm: You must specify a course_module ID or an instance ID');
    }

    return $cm;
}

function labdefence_get_context() {
    global $DB;

    $id = optional_param('id', 0, PARAM_INT); // Course_module ID, or.
    $n = optional_param('o', 0, PARAM_INT); // Lab Defence instance ID - it should be named as the first character of the module.

    if ($id) {
        $cm = get_coursemodule_from_id('labdefence', $id, 0, false, MUST_EXIST);
    } else if ($n) {
        $labdefence = $DB->get_record('labdefence', array('id' => $n), '*', MUST_EXIST);
        $course = $DB->get_record('course', array('id' => $labdefence->course), '*', MUST_EXIST);
        $cm = get_coursemodule_from_instance('labdefence', $labdefence->id, $course->id, false, MUST_EXIST);
    } else {
        throw new \coding_exception('labdefence_get_context: You must specify a course_module ID or an instance ID');
    }

    $context = context_module::instance($cm->id, MUST_EXIST);

    return $context;
}


function labdefence_is_group_mode() {
    global $DB;
    $id = optional_param('id', 0, PARAM_INT);
    $cm = get_coursemodule_from_id('labdefence', $id, 0, false, MUST_EXIST);
    $labdefence = $DB->get_record('labdefence', array('id' => $cm->instance), '*', MUST_EXIST);
    return $labdefence->isgrouplabdefence == LABDEFENCE_GROUPMODE_EXISTINGGROUPS;
}

function labdefence_is_queueable() {
    return false;
}

function labdefence_fetch_my_group() {
    global $DB, $USER;

    if (!labdefence_is_group_mode()) {
        return false;
    }
    $id = optional_param('id', 0, PARAM_INT);
    $cm = get_coursemodule_from_id('labdefence', $id, 0, false, MUST_EXIST);
    return labdefence_get_unique_activity_group((int)$cm->instance, (int)$USER->id) ?: false;
}

function labdefence_fetch_user_group($userid, $id = null) {
    return labdefence_get_unique_activity_group((int)$id, (int)$userid) ?: false;
}

function labdefence_fetch_hidecalendar() {
    global $DB;
    $id = optional_param('id', 0, PARAM_INT);
    $cm = get_coursemodule_from_id('labdefence', $id, 0, false, MUST_EXIST);
    $hidecalendar = $DB->get_field('labdefence', 'hidecalendar', array('id' => $cm->instance), MUST_EXIST);
    return $hidecalendar;
}


function labdefence_fetch_table_entries($slots, $orderby="") {
    global $DB;

    if (empty($slots)) {
        $slots = array(0);
    }
    list($insql, $inparams) = $DB->get_in_or_equal($slots, SQL_PARAMS_NAMED);

    $params = array();
    $query = "SELECT CONCAT(s.id, COALESCE(a.id, 0)) AS mainid,
    s.id AS slotid,
    a.id,
    a.attended,
    a.grade,
    a.feedback,
    a.comments,
    s.starttime,
    s.duration,
    s.gap,
    s.location,
    s.comments AS teachercomments,
    u.firstname,
    u.lastname,
	u.email,
    u.idnumber,
    g.name AS groupname,
    CASE (SELECT COUNT(a2.slotid) FROM {labdefence_slot_appointments} a2 WHERE a2.slotid = a.slotid)
    WHEN 0 THEN 1
    ELSE (SELECT COUNT(a2.slotid) FROM {labdefence_slot_appointments} a2 WHERE a2.slotid = a.slotid)
    END AS rowspan,
	a.teacherapplicantid

    FROM {labdefence_slots} s
    LEFT JOIN {labdefence_slot_appointments} a ON a.slotid = s.id
    LEFT JOIN {user} u ON a.userid = u.id
    LEFT JOIN {groups} g ON a.groupid = g.id

    WHERE s.id $insql
    ";

    $orderby = trim((string)$orderby);
    // Keep this legacy helper safe even if a future caller passes request-derived input.
    // Current print callers already whitelist columns, but the SQL boundary should not rely on that.
    $allowedorderfields = [
        'starttime', 's.location', 'groupname', 'u.lastname', 'u.email', 'u.idnumber',
        'a.attended', 'a.grade', 'a.feedback',
    ];
    $orderparts = preg_split('/\s+/', $orderby, 2);
    $orderfield = $orderparts[0] ?? '';
    $orderdirection = strtoupper($orderparts[1] ?? '');
    if (!in_array($orderfield, $allowedorderfields, true)
            || ($orderdirection !== '' && $orderdirection !== 'ASC' && $orderdirection !== 'DESC')) {
        $orderby = '';
    } else if ($orderby !== '') {
        $orderby = $orderfield . ($orderdirection !== '' ? ' ' . $orderdirection : '');
    }

    if ($orderby === '') {
        $query .= "ORDER BY s.starttime ASC, s.id,
        u.lastname ASC,
        u.firstname ASC";
    } else {
        $query .= "ORDER BY " . $orderby;
    }

    $params = array_merge($params, $inparams);
    return $DB->get_records_sql($query, $params);
}

/**
 * Waiting list
 * Checks whether an labdefence instance supports waiting queues.
 *
 * @param  int $labdefenceid The ID of the labdefence instance.
 * @return boolean
 */
function labdefence_hasqueue($labdefenceid) {
    global $DB;

    $result = false;
    if ($DB->get_field('labdefence', 'queue', array('id' => $labdefenceid))) {
        $result = true;
    }
    return $result;
}

function labdefence_with_grading() {
    global $DB;
    $id = optional_param('id', 0, PARAM_INT);
    $cm = get_coursemodule_from_id('labdefence', $id, 0, false, MUST_EXIST);
    $labdefence = $DB->get_record('labdefence', array('id' => $cm->instance), '*', MUST_EXIST);
    if ($labdefence->grade != 0) {
        return 1;
    } else {
        return 0;
    }
}

function labdefence_get_teacherapplicant_output($teacherapplicantid, $teacherapplicanttimemodified=null, $printable=false) {
    global $DB;

    $output = "";

    if (is_numeric($teacherapplicantid)) {
        if (!$printable) {
            $timestampstring = $teacherapplicanttimemodified != null ? "\n" .
                    userdate($teacherapplicanttimemodified, get_string('fulldatetimetemplate', 'labdefence')) : "";
            if ($trainer = $DB->get_record('user', array('id' => $teacherapplicantid), 'lastname,firstname')) {
                $output = " <span style= 'cursor:help;' title='" . get_string('slotassignedby', 'labdefence') . " " .
                $trainer->firstname . " " . $trainer->lastname . $timestampstring ."'>[" . $trainer->firstname[0] .
                        $trainer->lastname[0] . "]</span>";
            }
        } else {
            if ($trainer = $DB->get_record('user', array('id' => $teacherapplicantid), 'lastname,firstname')) {
                $output = "[" . $trainer->firstname[0] . $trainer->lastname[0] . "]";
            }
        }
    }

    return $output;

}

function labdefence_fetch_groupname($groupid) {
    global $DB;

    $groupname = $DB->get_field('groups', 'name', array('id' => $groupid));

    return $groupname;
}

function labdefence_fetch_groupusers($groupid) {
    global $DB;

    $query = "SELECT u.id, u.lastname,u.firstname FROM {groups_members} g
            INNER JOIN {user} u ON u.id = g.userid
            WHERE g.groupid = :groupid";
    $par = array('groupid' => $groupid);
    $users = $DB->get_records_sql($query, $par);

    if (!$users || count($users) == 0) {
        return array();
    }

    return $users;
}

/*
 * Are there appointments for this slot?.
 */
function labdefence_count_slotappointments($slots) {
    global $DB;

    $apps = 0;
    foreach ($slots as $slot) {
        $apps += $DB->count_records('labdefence_slot_appointments', array('slotid' => $slot));
    }

    return $apps;
}

function labdefence_sortout_hiddenslots($slots) {
    global $DB;

    foreach ($slots as $slot) {
        if (!$visible = $DB->get_field('labdefence_slots', 'visible', array('id' => $slot))) {
            if (($key = array_search($slot, $slots)) !== false) {
                unset($slots[$key]);
            }
        }
    }

    return $slots;
}

function labdefence_get_user_identity($user) {
    global $CFG, $DB;

    if (get_config('labdefence', 'dontshowidentity')) {
        return "";
    }
    if (is_object($user)) {
        $id = $user->id;
    } else {
        if (is_numeric($user)) {
            $id = $user;
        } else {
            return "";
        }
    }

    $identity = "";
    $identityfields = explode(',', $CFG->showuseridentity);
    if (in_array('idnumber', $identityfields)) {
        $identity = $DB->get_field_select('user', 'idnumber', "id = {$id}");
    } else {
        if (in_array('email', $identityfields)) {
            $identity = $DB->get_field_select('user', 'email', "id = {$id}");
        }
    }

    return $identity;

}

/**
 * Call only if group creation from slots is active!
 * Add or remove trainer or participant to/from the slot group.
 * Create slot group if there is none.
 *
 * @param $slotid ID of slot
 * @param $userid participant or trainer ID
 * @param $action 'add' to group or 'remove' from group
 * @return bool default: true
 * @throws coding_exception
 * @throws dml_exception
 */
function labdefence_groupsynchronization($slotid, $userid, $action) {
    global $DB, $CFG;

    require_once($CFG->dirroot.'/group/lib.php');

    $slot = $DB->get_record('labdefence_slots', array('id' => $slotid));
    if ($slot->coursegroup) {
        $coursegroup = $DB->get_field('groups', 'id', array('id' => $slot->coursegroup));
    } else {
        $coursegroup = false;
    }
    // If there is no group create a new one.
    if (!$coursegroup) {
        $coursegroup = labdefence_create_coursegroup($slot);
        // Present slot trainers included, makes trainer 'add' redundant.
    }
    if ($action == 'add') {
        groups_add_member($coursegroup, $userid);
    } else {
        groups_remove_member($coursegroup, $userid);
    }

    return true;

}

function labdefence_create_coursegroup($slot) {
    global $DB, $CFG;

    require_once($CFG->dirroot.'/group/lib.php');

    $labdefence = $DB->get_record('labdefence', array('id' => $slot->labdefenceid), 'name,course,includetraineringroups');
    $group = new stdClass();
    $group->courseid = $labdefence->course;
    $group->name = labdefence_create_coursegroupname($labdefence->name, $slot->starttime, $labdefence->course);
    $time = time();
    $group->timecreated = $time;
    $group->timemodified = $time;
    if ($groupid = groups_create_group($group)) {
        $DB->set_field('labdefence_slots', 'coursegroup', $groupid, array('id' => $slot->id));
        if ($labdefence->includetraineringroups) {
            $trainers = labdefence_get_slot_trainers($slot->id);
            foreach ($trainers as $trainerid) {
                groups_add_member($groupid, $trainerid);
            }
        }
    }

    return $groupid;
}

function labdefence_create_coursegroupname($name, $time, $courseid) {
    global $DB;

    $coursename = str_replace("_", "-", $name) . " ";
    $coursename .= date('Y-m-d H:i', $time);
    $params = array('coursename' => '%' . $coursename . '%', 'courseid' => $courseid);
    $query = "SELECT name FROM {groups}
              WHERE courseid = :courseid AND " . $DB->sql_like('name', ':coursename') . "
              ORDER BY name ASC";

    $records = $DB->get_records_sql($query, $params);
    $max = 0;
    foreach ($records as $id => $record) {
        $namearr = explode("__", $record->name);
        if (count($namearr) == 2) {
            if (is_number($namearr[1])) {
                if ($namearr[1] > $max) {
                    $max = $namearr[1];
                }
            }

        }
    }
    $max++;
    $coursename .= "__" . (string) $max;

    return $coursename;
}

function labdefence_delete_coursegroup($groupid, $slotid=null) {
    global $DB, $CFG;

    require_once($CFG->dirroot.'/group/lib.php');

    $ok = false;
    if (is_number($slotid)) {
        $params = array('slotid' => $slotid);
        $query = "SELECT s.coursegroup FROM {labdefence_slots} s
                  WHERE s.id = :slotid ";
        $groupid = $DB->get_field_sql($query, $params);
    }
    if (is_number($groupid)) {
        $ok = groups_delete_group($groupid);
    }
        return $ok;
}

function labdefence_fetch_allslots($labdefenceid) {
    global $DB;

    $slots = $DB->get_records_select('labdefence_slots', 'labdefenceid = :labdefenceid', array('labdefenceid' => $labdefenceid));

    return $slots;
}

function labdefence_fetch_allappointments($labdefenceid) {
    global $DB;

    $params = array('labdefenceid' => $labdefenceid);
    $query = "SELECT a.id, a.groupid, a.userid, a.eventid FROM {labdefence_slots} s INNER JOIN {labdefence_slot_appointments} a
              ON s.id = a.slotid
              WHERE s.labdefenceid = :labdefenceid ";
    $apps = $DB->get_records_sql($query, $params);

    return $apps;
}

function labdefence_fetch_slotparticipants($slotid) {
    global $DB;

    $participants = $DB->get_fieldset_select('labdefence_slot_appointments', 'userid',
        'slotid = :slotid', array('slotid' => $slotid));

    return $participants;
}

/**
 * Collection of printable fields of choice.
 * Used with labdefence instance settings (mod_form) and as a sitewide default setting in labdefence settings as well.
 *
 * @param bool $nochoiceoption ... whether there should be a no-choice option at the top of the list, default false
 * @return array ... all the choosable print options
 * @throws coding_exception
 * @throws dml_exception
 */
function labdefence_printslotuserfields($nochoiceoption=false) {
    global $CFG;

    require_once($CFG->dirroot . '/user/profile/lib.php');

    $profilefields['lastname'] = labdefence_filter_text(get_string('lastname'));
    $profilefields['firstname'] = labdefence_filter_text(get_string('firstname'));
    $profilefields['email'] = labdefence_filter_text(get_string('email'));
    $profilefields['idnumber'] = labdefence_filter_text(get_string('idnumber'));
    $profilefields['attended'] = labdefence_filter_text(get_string('attended', 'labdefence'));
    $profilefields['grade'] = labdefence_filter_text(get_string('gradenoun'));
    $profilefields['feedback'] = labdefence_filter_text(get_string('feedback'));
    $profilefields['signature'] = labdefence_filter_text(get_string('signature', 'labdefence'));
    $profilefields['fullnameuser'] = labdefence_filter_text(get_string('fullnameuser', 'moodle'));
    $profilefields['icq'] = labdefence_filter_text(get_string('icqnumber', 'profilefield_social'));
    $profilefields['skype'] = labdefence_filter_text(get_string('skypeid', 'profilefield_social'));
    $profilefields['yahoo'] = labdefence_filter_text(get_string('yahooid', 'profilefield_social'));
    $profilefields['aim'] = labdefence_filter_text(get_string('aimid', 'profilefield_social'));
    $profilefields['msn'] = labdefence_filter_text(get_string('msnid', 'profilefield_social'));
    $profilefields['phone1'] = labdefence_filter_text(get_string('phone1', 'moodle'));
    $profilefields['phone2'] = labdefence_filter_text(get_string('phone2', 'moodle'));
    $profilefields['institution'] = labdefence_filter_text(get_string('institution', 'moodle'));
    $profilefields['department'] = labdefence_filter_text(get_string('department', 'moodle'));
    $profilefields['address'] = labdefence_filter_text(get_string('address', 'moodle'));
    $profilefields['city'] = labdefence_filter_text(get_string('city', 'moodle'));
    $profilefields['country'] = labdefence_filter_text(get_string('country', 'moodle'));
    $profilefields['lang'] = labdefence_filter_text(get_string('language', 'moodle'));
    $profilefields['timezone'] = labdefence_filter_text(get_string('timezone', 'moodle'));
    $profilefields['description'] = labdefence_filter_text(get_string('userdescription', 'moodle'));
    foreach (profile_get_custom_fields() as $customfield) {
        $profilefields[$customfield->id] = labdefence_filter_text($customfield->name);
    }

    return $profilefields;
}


function labdefence_get_allowed_printslotuserfields() {
    $selectableprofilefields = labdefence_printslotuserfields();
    $selectedprofilefields = array();

    $labdefenceconfig = get_config('labdefence');
    if (isset($labdefenceconfig->allowedprofilefieldsprint)) {
        $selectedprofilefields = array('' => '--');
        if ($allowedprofilefieldsprint = explode(",", $labdefenceconfig->allowedprofilefieldsprint)) {
            foreach ($selectableprofilefields as $key => $value) {
                if (in_array($key, $allowedprofilefieldsprint)) {
                    $selectedprofilefields[$key] = $value;
                }
            }
        }
    } else {
        $selectedprofilefields[''] = '--';
        $selectedprofilefields['lastname'] = get_string('lastname');
        $selectedprofilefields['firstname'] = get_string('firstname');
        $selectedprofilefields['email'] = get_string('email');
        $selectedprofilefields['idnumber'] = get_string('idnumber');
        $selectedprofilefields['attended'] = get_string('attended', 'labdefence');
        $selectedprofilefields['grade'] = get_string('gradenoun');
        $selectedprofilefields['feedback'] = get_string('feedback');
        $selectedprofilefields['signature'] = get_string('signature', 'labdefence');
    }
    return $selectedprofilefields;
}

function labdefence_fetch_printdetail_entries($slot) {
    global $DB;

    $params = ['slotid' => $slot];

    $socialfields = ['icq', 'skype', 'yahoo', 'msn', 'aim'];
    $socialfields = $DB->get_records_list('user_info_field', 'shortname', $socialfields);
    $socialselect = '';
    $socialjoin = '';
    foreach ($socialfields as $socialfield) {
        $tablename = 'u_' . $socialfield->shortname;
        $fieldname = $socialfield->shortname;
        $paramname = 'u_' . $fieldname . '_fieldid';
        $socialselect .= "$tablename.data AS $fieldname, ";
        $socialjoin .= " LEFT JOIN {user_info_data} $tablename ON $tablename.userid = a.userid AND $tablename.fieldid = :$paramname";
        $params[$paramname] = $socialfield->id;
    }

    $query = "SELECT u.id,
                    u.firstname,
                    u.lastname,
                    u.email,
                    u.idnumber,
                    a.attended,
                    a.grade,
                    a.feedback,
                    g.name AS groupname,
                    $socialselect
                    u.phone1,
                    u.phone2,
                    u.institution,
                    u.department,
                    u.address,
                    u.city,
                    u.country,
                    u.lang,
                    u.timezone,
                    u.description
                    FROM {labdefence_slots} s
                    LEFT JOIN {labdefence_slot_appointments} a ON a.slotid = s.id
                    LEFT JOIN {user} u ON a.userid = u.id
                    $socialjoin
                    LEFT JOIN {groups} g ON a.groupid = g.id
                    WHERE s.id = :slotid
                    ORDER BY lastname, firstname
                  ";
    return $DB->get_records_sql($query, $params);
}

function labdefence_filter_text($text) {
    global $PAGE;

    $context = $PAGE->context;
    $filtermanager = filter_manager::instance();
    $filtermanager->setup_page_for_filters($PAGE, $context); // Setup global stuff filters may have.
    $text = $filtermanager->filter_string($text, $context);

    return $text;
}

/**
 * Builds a participant list for a trainer calendar event.
 *
 * A selected mentor receives only their own appointments. Old appointments
 * with teacherapplicantid IS NULL were shared before mentor choice existed;
 * they may be displayed only to persistent slot trainers, never to an ad-hoc
 * selected mentor.
 *
 * @param int $slotid
 * @param int|null $teacherapplicantid
 * @param bool $includelegacy
 * @return string
 */
function labdefence_get_users_of_slot($slotid, $teacherapplicantid = null, $includelegacy = false) {
    global $DB;

    return labdefence_get_appointment_participants_for_calendar((int)$slotid, 0,
        !empty($teacherapplicantid) ? (int)$teacherapplicantid : null, (bool)$includelegacy);
}

/**
 * Generate object with strings used for an appointment event.
 *
 * @param object $course
 * @param object $labdefence
 * @param object $cm
 * @param object $slot
 * @return stdClass
 * @throws moodle_exception
 */
function labdefence_add_event_appointment_strings($course, $labdefence, $cm, $slot) {

    $a = new stdClass();
    $a->coursename = labdefence_filter_text($course->fullname);
    $a->courselink = html_writer::link(new moodle_url("/course/view.php?id={$course->id}"), $course->fullname);
    $a->labdefencename = labdefence_filter_text($labdefence->name);
    $a->labdefencelink = html_writer::link(new moodle_url("/mod/labdefence/view.php?id={$cm->id}"), $labdefence->name);
    $a->description = $slot->comments;
    if ($slot->locationlink) {
        $a->location = html_writer::link($slot->locationlink, $slot->location);
    } else {
        $a->location = $slot->location;
    }

    return $a;
}

/**
 * Create or change an appointment event per trainer.
 *
 * @param int $trainerid
 * @param object $course
 * @param object $cm
 * @param object $labdefence
 * @param object $appointment
 * @param object $slot
 * @throws dml_exception
 * @throws moodle_exception
 */
function labdefence_change_calendarevent_trainer($trainerid, $course, $cm, $labdefence, $appointment, $slot) {
    global $DB;

    $stringman = get_string_manager();

    $a = labdefence_add_event_appointment_strings($course, $labdefence, $cm, $slot);
    // Use the trainer's language.
    $trainerlang = $DB->get_field('user', 'lang', array('id' => $trainerid));
    // Calendar events for trainers info fields.
    if ($labdefence->isgrouplabdefence == LABDEFENCE_GROUPMODE_EXISTINGGROUPS) {
        $a->appwith = $stringman->get_string('eventappwith:group', 'labdefence', null, $trainerlang);
        $a->with = $stringman->get_string('eventwith', 'labdefence', null, $trainerlang);
        $a->participants = labdefence_get_group_appointment_participants_for_calendar(
            (int)$slot->id, (int)$appointment->groupid, (int)$trainerid
        );
    } else {
        $a->appwith = $stringman->get_string('eventappwith:single', 'labdefence', null, $trainerlang);
        $a->with = $stringman->get_string('eventwith', 'labdefence', null, $trainerlang);
        // Keep a documented legacy policy for older shared appointments,
        // but never include appointments selected for another mentor.
        $a->participants = labdefence_get_users_of_slot($slot->id, (int)$trainerid, true);
    }
    $eventtitle = $stringman->get_string('eventtitle', 'labdefence', $a, $trainerlang);
    $eventdescription = $stringman->get_string('eventtemplatewithoutlinks', 'labdefence', $a, $trainerlang);

    // Create or transform to appointment events for the slot for this trainer.
    $params = array ('slotid' => $slot->id, 'trainerid' => $trainerid);
    $query = "SELECT e.id FROM {event} e
                  INNER JOIN {labdefence_slot_trainer} t ON e.id = t.eventid
                  WHERE t.slotid = :slotid AND t.trainerid = :trainerid";
    // Create new appointment event or update existent appointment event for trainers.
    if (!$teventid = $DB->get_field_sql($query, $params)) {
        $teventid = labdefence_create_calendarevent(
            $labdefence, $eventtitle, $eventdescription, LABDEFENCE_CALENDAR_EVENTTYPE_APPOINTMENT,
            $trainerid, $slot->starttime, $slot->duration, 0, $appointment->id
        );
        $DB->set_field('labdefence_slot_trainer', 'eventid', $teventid, array ('slotid' => $slot->id, 'trainerid' => $trainerid));
    } else {
        labdefence_change_calendarevent(
            array($teventid), $labdefence, $eventtitle, $eventdescription,
            LABDEFENCE_CALENDAR_EVENTTYPE_APPOINTMENT, $trainerid, $slot->starttime, $slot->duration, 0, $appointment->id
        );
    }
}

/**
 * Define format and generate table for printing.
 *
 * @param object $mpdftable
 * @param string $filename
 * @throws coding_exception
 */
function labdefence_format_and_print($mpdftable, $filename) {

    $format = optional_param('format', 'pdf', PARAM_TEXT);

    switch($format) {
        case 'xlsx':
            $mpdftable->setOutputFormat(\mod_labdefence\MTablePDF::OUTPUT_FORMAT_XLSX);
            break;
        case 'xls':
            $mpdftable->setOutputFormat(\mod_labdefence\MTablePDF::OUTPUT_FORMAT_XLS);
            break;
        case 'ods':
            $mpdftable->setOutputFormat(\mod_labdefence\MTablePDF::OUTPUT_FORMAT_ODS);
            break;
        case 'csv_comma':
            $mpdftable->setOutputFormat(\mod_labdefence\MTablePDF::OUTPUT_FORMAT_CSV_COMMA);
            break;
        case 'csv_tab':
            $mpdftable->setOutputFormat(\mod_labdefence\MTablePDF::OUTPUT_FORMAT_CSV_TAB);
            break;
        default:
            $mpdftable->setOutputFormat(\mod_labdefence\MTablePDF::OUTPUT_FORMAT_PDF);
            break;
    }

    $mpdftable->generate($filename);
    die();
}

/**
 * Sets userprefs for this user according to the form values transmitted and triggers a print event.
 *
 * @param object $data
 * @param object $cm
 * @param object $context
 * @return bool
 * @throws coding_exception
 * @throws dml_exception
 * @throws required_capability_exception
 */
function labdefence_print_setuserprefs_and_triggerevent($data, $cm, $context) {
    global $DB, $PAGE;

    set_user_preference('labdefence_printperpage', $data->entriesperpage);
    set_user_preference('labdefence_printperpage_optimal', $data->printperpage_optimal);
    set_user_preference('labdefence_textsize', $data->textsize);
    set_user_preference('labdefence_pageorientation', $data->pageorientation);
    set_user_preference('labdefence_headerfooter', $data->headerfooter);

    if ($data->printperpage_optimal == 1) {
        $ppp = false;
    } else {
        $ppp = $data->entriesperpage;
    }

    $labdefence = $DB->get_record('labdefence', array('id' => $cm->instance));

    require_capability('mod/labdefence:printslots', $context);

    $event = \mod_labdefence\event\appointment_list_printed::create(
        array(
            'objectid' => $PAGE->cm->id,
            'context' => $PAGE->context,
        )
    );
    $event->trigger();

    return $ppp;
}

/**
 * Returns the entries for the registration view.
 *
 * @param $groupmode ... whether labdefence instance is group mode or single mode
 * @param $params
 * @return array|moodle_recordset  ... the entries
 * @throws coding_exception
 * @throws dml_exception
 */
function labdefence_get_registrationview_entries($groupmode, $params) {
    if ($groupmode) {
        $entries = labdefence_get_reg_status_table_entries_group($params);
    } else {
        $entries = labdefence_get_reg_status_table_entries($params);
    }
    return $entries;
}

/**
 * Obtains slots parameters if present
 *
 * @return array slots
 */
function labdefence_get_param_slots() {
    $slots = optional_param_array('slots', null, PARAM_INT);
    if ($slots !== null) {
        return array_values(array_filter(array_map('intval', $slots), static fn($id) => $id > 0));
    }
    $sequence = optional_param('slots', '', PARAM_SEQUENCE);
    if ($sequence === '') {
        return [];
    }
    return array_values(array_filter(array_map('intval', explode(',', $sequence)), static fn($id) => $id > 0));
}

/**
 * How many slots a participant has booked
 *
 * @param int $labdefenceid  ID of labdefence instance
 * @param int $userid ID of user
 * @param int $groupid ID of group (if instance is groupmode)
 *
 * @return int $slots
 */
function labdefence_count_bookedslots($labdefenceid, $userid = null, $groupid = null) {
    global $DB, $USER;

    if ($userid == null && $groupid == null) {
        $userid = $USER->id;
    }
    if ($userid) {
        $paramssql = array('userid' => $userid, 'labdefenceid' => $labdefenceid);
        $query = "SELECT count(*) FROM {labdefence_slot_appointments} a
            INNER JOIN {labdefence_slots} s ON a.slotid = s.id
            WHERE s.labdefenceid = :labdefenceid AND a.userid = :userid";
    } else {
        $paramssql = array('groupid' => $groupid, 'labdefenceid' => $labdefenceid);
        $query = "SELECT count(DISTINCT s.id) FROM {labdefence_slot_appointments} a
            INNER JOIN {labdefence_slots} s ON a.slotid = s.id
            WHERE s.labdefenceid = :labdefenceid AND a.groupid = :groupid";
    }
    $slots = $DB->count_records_sql($query, $paramssql);

    return $slots;
}

/**
 * What is the multiple slots bookings status for the given amount of user bookings in this labdefence instance
 *
 * @param int $slotsbooked amount of booked slots of a user
 * @param object $labdefence this labdefence instance
 *
 * @return int $status 0 for min not reached, 1 for min reached, 2 for max_reached
 */
function labdefence_multiplebookings_status($slotsbooked, $labdefence) {
    global $DB;

    if (is_number($labdefence)) {
        $labdefence = $DB->get_record('labdefence', array('id' => $labdefence), 'userslotsmin, userslotsmax', MUST_EXIST);
    }

    if ($slotsbooked >= $labdefence->userslotsmax) {
        $status = LABDEFENCE_USERSLOTS_MAX_REACHED;
    } else if ($slotsbooked >= $labdefence->userslotsmin) {
        $status = LABDEFENCE_USERSLOTS_MIN_REACHED;
    } else {
        $status = LABDEFENCE_USERSLOTS_MIN_NOT_REACHED;
    }
    return $status;
}

/**
 * How many bookings a participant has left
 *
 * @param object $labdefence  labdefence instance
 * @param int $userid ID of user
 * @param int $groupid ID of group (if instance is groupmode)
 *
 * @return int $slotsleft
 */
function labdefence_multiplebookings_slotslefttobook($labdefence, $userid = null, $groupid = null) {
    global $DB, $USER;

    if ($userid == null && $groupid == null) {
        $userid = $USER->id;
    }

    if ($userid) {
        $paramssql = array('userid' => $userid, 'labdefenceid' => $labdefence->id);
        $query = "SELECT count(*) FROM {labdefence_slot_appointments} a
            INNER JOIN {labdefence_slots} s ON a.slotid = s.id
            WHERE s.labdefenceid = :labdefenceid AND a.userid = :userid";
    } else {
        $paramssql = array('groupid' => $groupid, 'labdefenceid' => $labdefence->id);
        $query = "SELECT count(DISTINCT s.id) FROM {labdefence_slot_appointments} a
            INNER JOIN {labdefence_slots} s ON a.slotid = s.id
            WHERE s.labdefenceid = :labdefenceid AND a.groupid = :groupid";
    }
    $bookedslots = $DB->count_records_sql($query, $paramssql);

    $slotsleft = $labdefence->userslotsmax - $bookedslots;

    return $slotsleft < 0 ? 0 : $slotsleft;
}

/**
 * Returns amount of course participants who have not booked the minimum of slots and have booked the maximum of slots.
 *
 * @param object $labdefence labdefence instance
 * @param boolean $groupmode is labdefence instance in groupmode
 * @param objects $entries of registration view
 * @param int $min required minimum of slots a user/group has to book
 * @param int $max maximum of slots a user/group is allowed to book
 *
 * @return array $entries, $underminimum: participants booked under minimum, $maxreached: participants
 * who have reached the max
 */
function labdefence_registration_statistics($labdefence, $groupmode, $entries, $min, $max) {
    global $DB;

    $countentries = 0;
    $underminimum = 0;
    $maxreached = 0;

    $context = context_course::instance($labdefence->course);
    $entryids = array();
    if ($groupmode) {
        $currentgroup = 0;
        foreach ($entries as $entry) {
            $entryids[] = $entry->id;
            if ($entry->id != $currentgroup) {
                if (count_enrolled_users($context, 'mod/labdefence:register', $entry->id, true)) {
                    $countentries++;
                }
                $currentgroup = $entry->id;
            }
        }
    } else {
        foreach ($entries as $entry) {
            // Count participants and not bookings.
            if (!in_array($entry->id, $entryids)) {
                $entryids[] = $entry->id;
                $countentries++;
            }
        }
    }
    if (empty($entryids)) {
        $entryids = array(0);
    }
    list($insql, $paramssql) = $DB->get_in_or_equal($entryids, SQL_PARAMS_NAMED);

    if ($groupmode) {
        $where = 's.labdefenceid = ' . $labdefence->id . ' AND a.groupid ' . $insql;
        $query = "SELECT a.groupid, count(DISTINCT s.id) as apps FROM {labdefence_slot_appointments} a
            INNER JOIN {labdefence_slots} s ON a.slotid = s.id
            WHERE $where
            GROUP BY a.groupid";
    } else {
        $where = 's.labdefenceid = ' . $labdefence->id . ' AND a.userid ' . $insql;
        $query = "SELECT a.userid, count(DISTINCT a.id) as apps FROM {labdefence_slot_appointments} a
            INNER JOIN {labdefence_slots} s ON a.slotid = s.id
            WHERE $where
            GROUP BY a.userid";
    }
    $groupedentries = $DB->get_recordset_sql($query, $paramssql);
    $countgroupedentries = 0;
    foreach ($groupedentries as $entry) {
        $countgroupedentries++;
        if ($entry->apps < $min) {
            $underminimum++;
        } else if ($entry->apps >= $max) {
            $maxreached++;
        }
    }
    $underminimum += $countentries - $countgroupedentries;

    return [$countentries, $underminimum, $maxreached];
}

/**
 * Returns amount of course participants who have not booked the minimum of slots yet.
 *
 * @param object $labdefence labdefence instance
 * @param object $cm course module data of instance
 *
 * @return object with strings: registered, attended, total
 */
function labdefence_get_counters($labdefence, $cm = null) {
    global $DB;

    if (!$cm) {
        $cm = get_coursemodule_from_instance('labdefence', $labdefence->id, $labdefence->course, false, MUST_EXIST);
    }
    if ($labdefence->isgrouplabdefence == LABDEFENCE_GROUPMODE_EXISTINGGROUPS) {
        $params = array('groupingid' => $cm->groupingid);
        $query = 'SELECT {groups}.id FROM {groups}
                INNER JOIN {groupings_groups} ON {groups}.id = {groupings_groups}.groupid
                WHERE {groupings_groups}.groupingid = :groupingid';
        $groups = $DB->get_records_sql($query, $params);
        $attended = 0;
        $registered = 0;
        foreach ($groups as $group) {
            $apps = labdefence_get_all_group_appointments($labdefence, $group->id);
            if (labdefence_multiplebookings_status(count($apps), $labdefence) != LABDEFENCE_USERSLOTS_MIN_NOT_REACHED) {
                $registered ++;
            }
            foreach ($apps as $app) {
                if ($app->attended == 1) {
                    $attended++;
                    break;
                }
            }
        }
        $total = count($groups);
        $a = new stdClass();
        $a->registered = $registered;
        $a->attended = $attended;
        $a->total = $total;
    } else {
        $context = context_module::instance($cm->id, MUST_EXIST);
        $students = get_enrolled_users($context, 'mod/labdefence:register', null, 'u.id', null, 0, 0, true);
        $info = new \core_availability\info_module(cm_info::create($cm));
        $filtered = $info->filter_user_list($students);
        $studentids = array_keys($filtered);
        $havebookings = $DB->get_fieldset_sql('SELECT DISTINCT sa.userid
        FROM {labdefence_slot_appointments} sa INNER JOIN {labdefence_slots} s ON sa.slotid = s.id
        WHERE s.labdefenceid = :labdefenceid', ['labdefenceid' => $labdefence->id]
        );
        $participants = array_merge($studentids, $havebookings);
        $attended = 0;
        $registered = 0;
        foreach ($participants as $participant) {
            $apps = labdefence_get_all_user_appointments($labdefence, $participant);
            if (labdefence_multiplebookings_status(count($apps), $labdefence) != LABDEFENCE_USERSLOTS_MIN_NOT_REACHED) {
                $registered ++;
            }
            foreach ($apps as $app) {
                if ($app->attended == 1) {
                    $attended++;
                    break;
                }
            }
        }
        $total = count($participants);
        $a = new stdClass();
        $a->registered = $registered;
        $a->attended = $attended;
        $a->total = $total;
    }

    return $a;
}

/**
 * Returns the html of a status bar indicating the user's status regarding his bookings.
 *
 * @param int $bookings amount of user bookings
 * @param int $max max amount of bookings per user
 * @param boolean $minreached if user has reached minimum of bookings
 * @param string $statusmsg to be written
 * @param string $msg for the tooltip
 *
 * @return object $out html output of status bar
 */
function labdefence_userstatus_bar($bookings, $max, $minreached, $statusmsg, $msg) {

    $out = html_writer::start_div('userstatusbar_tr', array('title' => $msg));
    if ($minreached) {
        $classstrfull = 'fa fa-check-circle fa-2x mr-2 text-success';
        $classstrempty = 'fa fa-circle-thin fa-2x mr-2 text-success';
        $classstatusmsg = 'text-success font-weight-bolder';
    } else {
        $classstrfull = 'fa fa-check-circle fa-2x mr-1 text-info';
        $classstrempty = 'fa fa-circle-thin fa-2x mr-1 text-info';
        $classstatusmsg = 'text-info font-weight-bolder';
    }
    $i = 1;
    while ($i <= (int) $bookings) {
        $out .= labdefence_get_fa_icon($classstrfull, $statusmsg);
        $i++;
    }
    while ($i <= (int) $max) {
        $out .= labdefence_get_fa_icon($classstrempty, $statusmsg);
        $i++;
    }
    $out .= html_writer::span($statusmsg, $classstatusmsg);
    $out .= html_writer::span($msg, 'ml-1 font-italic');
    $out .= html_writer::end_div();

    return $out;

}

function labdefence_date_time_plain($slot) {
    if (!isset($slot) || !isset($slot->starttime)) {
        return '-';
    }

    list($unitname, $value) = labdefence_figure_out_unit($slot->duration);
    $duration = ($slot->duration / $value) . ' ' . $unitname;

    // If slot is within a day.
    if (userdate($slot->starttime, get_string('datetemplate', 'labdefence')) ==
        userdate($slot->starttime + $slot->duration, get_string('datetemplate', 'labdefence'))) {
        $datefrom = userdate($slot->starttime, get_string('datetemplate', 'labdefence')) . " " .
            userdate($slot->starttime, get_string('timetemplate', 'labdefence'));
        $dateto = userdate($slot->starttime + $slot->duration, get_string('timetemplate', 'labdefence'));
    } else {
        $datefrom = userdate($slot->starttime, get_string('fulldatetemplate', 'labdefence')) . " " .
            userdate($slot->starttime, get_string('timetemplate', 'labdefence'));
        $dateto = userdate($slot->starttime + $slot->duration, get_string('fulldatetemplate', 'labdefence')) . " " .
            userdate($slot->starttime + $slot->duration, get_string('timetemplate', 'labdefence'));
    }
    $datestr = "$datefrom-$dateto";
    return $datestr;

}
function labdefence_get_limitedwidth() {
    global $PAGE;
    $labdefenceconfig = get_config('labdefence');
    if (isset($labdefenceconfig->limitedwidth) && $labdefenceconfig->limitedwidth == 1) {
        $PAGE->add_body_class('limitedwidth');
        return true;
    } else {
        return false;
    }
}

/**
 * Returns whether the logical participant has reached the rolling 24-hour
 * booking cap. $excludeslotids is used by reregister: appointments that will
 * be atomically replaced are excluded from the pre-write count, so moving an
 * existing booking does not consume an additional daily place.
 *
 * @param stdClass $labdefence
 * @param int $userid
 * @param int $groupid
 * @param int[] $excludeslotids
 * @return bool
 */
function labdefence_userslotsdailylimitreached($labdefence, $userid, $groupid, array $excludeslotids = array()): bool {
    global $DB;

    if (empty($labdefence->userslotsdailymax)) {
        return false;
    }

    $today = strtotime('-1 day');
    $params = array('labdefenceid' => (int)$labdefence->id, 'today' => $today);
    $excludeslotids = array_values(array_unique(array_filter(array_map('intval', $excludeslotids))));
    $excludesql = '';
    if ($excludeslotids) {
        list($insql, $inparams) = $DB->get_in_or_equal($excludeslotids, SQL_PARAMS_NAMED, 'excludedslot', false);
        $excludesql = ' AND a.slotid ' . $insql;
        $params = array_merge($params, $inparams);
    }

    if ($groupid) {
        $params['groupid'] = (int)$groupid;
        $query = 'SELECT COUNT(DISTINCT s.id)
                    FROM {labdefence_slot_appointments} a
                    JOIN {labdefence_slots} s ON s.id = a.slotid
                   WHERE a.groupid = :groupid
                     AND s.labdefenceid = :labdefenceid
                     AND a.registrationtime >= :today' . $excludesql;
    } else {
        $params['userid'] = (int)$userid;
        $query = 'SELECT COUNT(a.id)
                    FROM {labdefence_slot_appointments} a
                    JOIN {labdefence_slots} s ON s.id = a.slotid
                   WHERE a.userid = :userid
                     AND s.labdefenceid = :labdefenceid
                     AND a.registrationtime >= :today' . $excludesql;
    }

    return $DB->count_records_sql($query, $params) >= (int)$labdefence->userslotsdailymax;
}

/**
 * Returns all mentor user IDs used by this labdefence (trainers on slots or legacy teacherid).
 *
 * @param int $labdefenceid
 * @return int[]
 */
function labdefence_get_labdefence_mentor_ids(int $labdefenceid): array {
    global $DB;

    $ids = array();

    $sql = "SELECT DISTINCT t.trainerid
              FROM {labdefence_slot_trainer} t
              JOIN {labdefence_slots} s ON s.id = t.slotid
             WHERE s.labdefenceid = :oid";
    $trainerids = $DB->get_fieldset_sql($sql, array('oid' => $labdefenceid));
    foreach ($trainerids as $id) {
        $ids[(int)$id] = true;
    }

    // Legacy fallback: older Lab Defence forks had labdefence_slots.teacherid.
    // Some installations do not have this column at all.
    $cols = $DB->get_columns('labdefence_slots');
    if (!empty($cols['teacherid'])) {
        $sql = "SELECT DISTINCT teacherid
                  FROM {labdefence_slots}
                 WHERE labdefenceid = :oid AND teacherid IS NOT NULL AND teacherid > 0";
        $teacherids = $DB->get_fieldset_sql($sql, array('oid' => $labdefenceid));
        foreach ($teacherids as $id) {
            $ids[(int)$id] = true;
        }
    }

    return array_values(array_keys($ids));
}

/**
 * Returns the list of mentor IDs a given user is allowed to book with.
 *
 * Restriction is based on Moodle groups: the user may only see mentors who are members
 * of at least one of the user's groups in the activity grouping (if set).
 *
 * Configuration:
 * - labdefence/restrictmentorsbygroup (0/1)
 *
 * @param stdClass $cm
 * @param int $labdefenceid
 * @param int $userid
 * @return int[]|null  Null means the setting is disabled; an empty array means no mentor is allowed.
 */
function labdefence_get_allowed_mentor_ids_for_user(stdClass $cm, int $labdefenceid, int $userid) {
    global $CFG, $DB;

    $cfg = get_config('labdefence');
    if (empty($cfg->restrictmentorsbygroup)) {
        return null;
    }

    require_once($CFG->dirroot . '/group/lib.php');

    $courseid = (int)$cm->course;
    $groupingid = !empty($cm->groupingid) ? (int)$cm->groupingid : 0;

    // Groups the user belongs to (optionally within the activity grouping).
    $groups = groups_get_all_groups($courseid, $userid, $groupingid, 'g.id');
    if (!$groups) {
        // The restriction is enabled, so absence of a group mapping means no eligible mentor.
        return array();
    }

    $groupids = array();
    foreach ($groups as $g) {
        $groupids[] = (int)$g->id;
    }

    list($ginsql, $gparams) = $DB->get_in_or_equal($groupids, SQL_PARAMS_NAMED);
    $memberids = $DB->get_fieldset_sql(
        "SELECT DISTINCT gm.userid
           FROM {groups_members} gm
          WHERE gm.groupid $ginsql",
        $gparams
    );

    if (!$memberids) {
        return array();
    }

    // Keep only those group-mates who can act as mentors in this module.
    $context = context_module::instance((int)$cm->id, MUST_EXIST);
    $candidates = array();
    foreach ($memberids as $mid) {
        $mid = (int)$mid;
        if ($mid <= 0 || $mid === (int)$userid) {
            continue;
        }
        $ismentor = has_capability('mod/labdefence:viewregistrations', $context, $mid, false)
            || has_capability('mod/labdefence:viewallslots', $context, $mid, false)
            || has_capability('mod/labdefence:viewmyslots', $context, $mid, false)
            || has_capability('mod/labdefence:addslots', $context, $mid, false);
        if ($ismentor) {
            $candidates[$mid] = true;
        }
    }
    if (!$candidates) {
        return array();
    }

    // Mentoring workflow in this fork: group membership is the source of truth.
    // Do NOT intersect with labdefence-wide mentor IDs derived from slot trainers.
    // Otherwise, students may end up with an empty mentor set if the admin
    // creates generic room slots without assigning trainers to each slot.
    $allowed = array_values(array_keys($candidates));
    sort($allowed);
    return $allowed;
}

/**
 * Returns the list of student user IDs that a given mentor is associated with based on groups.
 *
 * A mentor can see students who share at least one group with the mentor in the activity grouping.
 *
 * @param stdClass $cm
 * @param int $mentorid
 * @return array{groupids:int[], userids:int[]}
 */
function labdefence_get_students_for_mentor(stdClass $cm, int $mentorid): array {
    global $CFG, $DB;

    require_once($CFG->dirroot . '/group/lib.php');

    $courseid = (int)$cm->course;
    $groupingid = !empty($cm->groupingid) ? (int)$cm->groupingid : 0;

    $groups = groups_get_all_groups($courseid, $mentorid, $groupingid, 'g.id');
    if (!$groups) {
        return array('groupids' => array(), 'userids' => array());
    }

    $groupids = array();
    foreach ($groups as $g) {
        $groupids[] = (int)$g->id;
    }

    list($ginsql, $gparams) = $DB->get_in_or_equal($groupids, SQL_PARAMS_NAMED);
    $userids = $DB->get_fieldset_sql(
        "SELECT DISTINCT gm.userid
           FROM {groups_members} gm
          WHERE gm.groupid $ginsql",
        $gparams
    );

    $userids = $userids ? array_values(array_unique(array_map('intval', $userids))) : array();
    sort($userids);

    return array('groupids' => $groupids, 'userids' => $userids);
}

/**
 * Normalises external URLs used by labdefence slots and e-mails.
 *
 * @param string $url
 * @return string
 */
function labdefence_normalize_external_url(string $url): string {
    $url = trim(html_entity_decode($url, ENT_QUOTES | ENT_HTML5, 'UTF-8'));
    if ($url === '') {
        return '';
    }

    $url = preg_replace('~^(?:https?://)+~i', '', $url);
    if (!preg_match('~^[a-z][a-z0-9+.-]*://~i', $url)) {
        $url = 'https://' . ltrim($url, '/');
    }

    return filter_var($url, FILTER_VALIDATE_URL) ? $url : '';
}

/**
 * Returns a plain meeting URL for a slot (validated and normalised).
 *
 * @param stdClass $slot
 * @return string
 */
function labdefence_location_url(stdClass $slot): string {
    if (empty($slot->locationlink)) {
        return '';
    }

    return labdefence_normalize_external_url((string)$slot->locationlink);
}

