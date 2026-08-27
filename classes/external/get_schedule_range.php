<?php
namespace mod_labdefence\external;

defined('MOODLE_INTERNAL') || die();

use core_external\external_function_parameters;
use core_external\external_multiple_structure;
use core_external\external_single_structure;
use core_external\external_value;
use mod_labdefence\local\schedule\slot_repository;

class get_schedule_range extends base {
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'cmid' => new external_value(PARAM_INT, 'Course module id'),
            'from' => new external_value(PARAM_INT, 'Inclusive range start'),
            'to' => new external_value(PARAM_INT, 'Exclusive range end'),
            'trainerid' => new external_value(PARAM_INT, 'Optional trainer id', VALUE_DEFAULT, 0),
        ]);
    }

    public static function execute(int $cmid, int $from, int $to, int $trainerid = 0): array {
        global $USER;
        $params = self::validate_parameters(self::execute_parameters(), compact('cmid', 'from', 'to', 'trainerid'));
        [$cm, $labdefence, $context] = self::resolve($params['cmid']);
        require_capability('mod/labdefence:manageschedule', $context);
        if ($params['from'] <= 0 || $params['to'] <= $params['from']
                || $params['to'] - $params['from'] > 42 * DAYSECS) {
            throw new \invalid_parameter_exception('Schedule range must be positive and no longer than 42 days.');
        }
        if (!has_capability('mod/labdefence:viewalltrainerlanes', $context)) {
            $params['trainerid'] = (int)$USER->id;
        }
        $slots = slot_repository::get_range((int)$labdefence->id, $params['from'], $params['to'], $params['trainerid']);
        $trainers = slot_repository::get_busy_trainers_by_slot(array_map(static function($slot): int {
            return (int)$slot->id;
        }, $slots));
        if ($params['trainerid'] > 0) {
            foreach ($trainers as $slotid => $trainerids) {
                $trainers[$slotid] = in_array((int)$params['trainerid'], array_map('intval', $trainerids), true)
                    ? [(int)$params['trainerid']] : [];
            }
        }
        $result = [];
        foreach ($slots as $slot) {
            $result[] = [
                'id' => (int)$slot->id,
                'starttime' => (int)$slot->starttime,
                'duration' => (int)$slot->duration,
                'maxparticipants' => (int)$slot->maxparticipants,
                'visible' => (int)$slot->visible,
                'batchid' => !empty($slot->batchid) ? (int)$slot->batchid : 0,
                'meetingresourceid' => !empty($slot->meetingresourceid) ? (int)$slot->meetingresourceid : 0,
                'location' => (string)$slot->location,
                'locationlink' => (string)$slot->locationlink,
                'trainerids' => $trainers[(int)$slot->id] ?? [],
            ];
        }
        return $result;
    }

    public static function execute_returns(): external_multiple_structure {
        return new external_multiple_structure(new external_single_structure([
            'id' => new external_value(PARAM_INT, 'Slot id'),
            'starttime' => new external_value(PARAM_INT, 'Start timestamp'),
            'duration' => new external_value(PARAM_INT, 'Duration seconds'),
            'maxparticipants' => new external_value(PARAM_INT, 'Capacity'),
            'visible' => new external_value(PARAM_INT, 'Visible flag'),
            'batchid' => new external_value(PARAM_INT, 'Batch id, zero if none'),
            'meetingresourceid' => new external_value(PARAM_INT, 'Resource provenance id, zero if none'),
            'location' => new external_value(PARAM_TEXT, 'Location snapshot'),
            'locationlink' => new external_value(PARAM_URL, 'Meeting link snapshot', VALUE_DEFAULT, ''),
            'trainerids' => new external_multiple_structure(new external_value(PARAM_INT, 'Trainer id')),
        ]));
    }
}
