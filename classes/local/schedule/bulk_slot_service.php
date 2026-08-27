<?php
// This file is part of Moodle - http://moodle.org/.

namespace mod_labdefence\local\schedule;

defined('MOODLE_INTERNAL') || die();

/**
 * Safe bulk operations for R23. Default mutations are restricted to free future slots.
 *
 * @package mod_labdefence
 * @copyright 2026
 * @license http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class bulk_slot_service {
    private const MAX_BULK_SLOTS = 2000;

    /**
     * Split selected slot ids into safe free-future and occupied/unsafe sets.
     *
     * @return array{free:int[],occupied:int[],missing:int[]}
     */
    public static function partition(int $labdefenceid, array $slotids): array {
        global $DB;
        $slotids = array_values(array_unique(array_filter(array_map('intval', $slotids))));
        if (count($slotids) > self::MAX_BULK_SLOTS) {
            throw new \moodle_exception('schedulebulktoolarge', 'labdefence', '', self::MAX_BULK_SLOTS);
        }
        if (!$slotids) {
            return ['free' => [], 'occupied' => [], 'missing' => []];
        }
        [$insql, $params] = $DB->get_in_or_equal($slotids, SQL_PARAMS_NAMED, 'bulkid');
        $params['labdefenceid'] = $labdefenceid;
        $slots = $DB->get_records_select('labdefence_slots', "labdefenceid = :labdefenceid AND id {$insql}", $params,
            '', 'id,starttime');
        $missing = array_values(array_diff($slotids, array_map('intval', array_keys($slots))));
        $occupiedids = [];
        if ($slots) {
            [$slotinsql, $slotparams] = $DB->get_in_or_equal(array_map('intval', array_keys($slots)),
                SQL_PARAMS_NAMED, 'occupiedslot');
            foreach ($DB->get_fieldset_select('labdefence_slot_appointments', 'DISTINCT slotid', "slotid {$slotinsql}",
                    $slotparams) as $slotid) {
                $occupiedids[(int)$slotid] = true;
            }
            foreach ($DB->get_fieldset_select('labdefence_slot_queues', 'DISTINCT slotid', "slotid {$slotinsql}",
                    $slotparams) as $slotid) {
                $occupiedids[(int)$slotid] = true;
            }
        }
        $free = [];
        $occupied = [];
        $now = time();
        foreach ($slots as $slot) {
            $id = (int)$slot->id;
            if ((int)$slot->starttime > $now && empty($occupiedids[$id])) {
                $free[] = $id;
            } else {
                $occupied[] = $id;
            }
        }
        return ['free' => $free, 'occupied' => $occupied, 'missing' => $missing];
    }

    /**
     * Delete only free future slots; occupied/past selections are reported and left untouched.
     */
    public static function delete_free(\stdClass $cm, \stdClass $labdefence, \context_module $context,
            array $slotids): array {
        global $CFG, $DB;
        require_once($CFG->dirroot . '/mod/labdefence/locallib.php');
        require_capability('mod/labdefence:bulkeditslots', $context);
        require_capability('mod/labdefence:viewalltrainerlanes', $context);

        $partition = self::partition((int)$labdefence->id, $slotids);
        $lock = labdefence_acquire_schedule_mutation_lock((int)$labdefence->id);
        try {
            $deleted = [];
            foreach ($partition['free'] as $slotid) {
                // Use the booking engine's slot-row lock, not only the schedule Lock API.
                // A registration request takes this same row lock before inserting an
                // appointment/queue row, so the occupancy check and mutation are atomic
                // with respect to concurrent student bookings.
                $transaction = $DB->start_delegated_transaction();
                try {
                    $lockedslot = labdefence_lock_slot_for_booking((int)$slotid, (int)$labdefence->id);
                    $occupiednow = (int)$lockedslot->starttime <= time()
                        || $DB->record_exists('labdefence_slot_appointments', ['slotid' => (int)$slotid])
                        || $DB->record_exists('labdefence_slot_queues', ['slotid' => (int)$slotid]);
                    if ($occupiednow) {
                        $partition['occupied'][] = (int)$slotid;
                        $transaction->allow_commit();
                        continue;
                    }
                    if ((int)$labdefence->isgrouplabdefence === LABDEFENCE_GROUPMODE_NEWGROUPSLOT) {
                        labdefence_delete_coursegroup(null, $slotid);
                    }
                    labdefence_delete_appointment_slot($slotid);
                    $deleted[] = (int)$slotid;
                    $transaction->allow_commit();
                } catch (\Throwable $e) {
                    $transaction->rollback($e);
                    throw $e;
                }
            }
            if ($deleted) {
                \mod_labdefence\event\slots_bulk_updated::create([
                    'context' => $context,
                    'objectid' => (int)$labdefence->id,
                    'other' => ['operation' => 'delete', 'affected' => count($deleted)],
                ])->trigger();
            }
            return [
                'deleted' => $deleted,
                'occupied' => array_values(array_unique(array_map('intval', $partition['occupied']))),
                'missing' => $partition['missing'],
            ];
        } finally {
            $lock->release();
        }
    }

    /**
     * Apply a meeting-resource snapshot and/or visibility to free future slots.
     */
    public static function update_free(\stdClass $cm, \stdClass $labdefence, \context_module $context,
            int $userid, array $slotids, array $changes): array {
        global $CFG, $DB;
        require_once($CFG->dirroot . '/mod/labdefence/locallib.php');
        require_capability('mod/labdefence:bulkeditslots', $context);
        require_capability('mod/labdefence:viewalltrainerlanes', $context);

        $partition = self::partition((int)$labdefence->id, $slotids);
        $update = [];
        if (array_key_exists('visible', $changes)) {
            $update['visible'] = !empty($changes['visible']) ? 1 : 0;
        }
        if (array_key_exists('teachervisible', $changes)) {
            $update['teachervisible'] = !empty($changes['teachervisible']) ? 1 : 0;
        }
        if (array_key_exists('visibility', $changes)) {
            $visibility = (int)$changes['visibility'];
            if (!in_array($visibility, [
                    LABDEFENCE_VISIBILITY_ALL,
                    LABDEFENCE_VISIBILITY_ANONYMOUS,
                    LABDEFENCE_VISIBILITY_SLOT,
                ], true)) {
                throw new \moodle_exception('schedulevisibilityinvalid', 'labdefence');
            }
            $update['visibility'] = $visibility;
        }
        if (array_key_exists('meetingresourceid', $changes)) {
            $resourceid = (int)$changes['meetingresourceid'];
            $resource = $resourceid
                ? meeting_resource_service::get_for_labdefence($resourceid, $labdefence, $userid)
                : null;
            $snapshot = meeting_resource_service::snapshot(
                $resource,
                (string)($changes['location'] ?? ''),
                (string)($changes['locationlink'] ?? '')
            );
            $update += $snapshot;
        }
        if (!$update) {
            throw new \moodle_exception('schedulebulknochanges', 'labdefence');
        }

        $lock = labdefence_acquire_schedule_mutation_lock((int)$labdefence->id);
        $updated = [];
        try {
            foreach ($partition['free'] as $slotid) {
                $transaction = $DB->start_delegated_transaction();
                try {
                    $lockedslot = labdefence_lock_slot_for_booking((int)$slotid, (int)$labdefence->id);
                    $occupiednow = (int)$lockedslot->starttime <= time()
                        || $DB->record_exists('labdefence_slot_appointments', ['slotid' => (int)$slotid])
                        || $DB->record_exists('labdefence_slot_queues', ['slotid' => (int)$slotid]);
                    if ($occupiednow) {
                        $partition['occupied'][] = (int)$slotid;
                        $transaction->allow_commit();
                        continue;
                    }
                    $record = (object)(['id' => (int)$slotid, 'timemodified' => time()] + $update);
                    $DB->update_record('labdefence_slots', $record);
                    // Empty-slot trainer events carry the location snapshot, so rebuild them after the update.
                    labdefence_refresh_slot_calendar_after_unregistration((int)$slotid, $labdefence);
                    $updated[] = (int)$slotid;
                    $transaction->allow_commit();
                } catch (\Throwable $e) {
                    $transaction->rollback($e);
                    throw $e;
                }
            }
        } finally {
            $lock->release();
        }
        if ($updated) {
            \mod_labdefence\event\slots_bulk_updated::create([
                'context' => $context,
                'objectid' => (int)$labdefence->id,
                'other' => ['operation' => 'update', 'affected' => count($updated)],
            ])->trigger();
        }
        return [
            'updated' => $updated,
            'occupied' => array_values(array_unique(array_map('intval', $partition['occupied']))),
            'missing' => $partition['missing'],
        ];
    }
}
