<?php
namespace mod_labdefence\external;

defined('MOODLE_INTERNAL') || die();

use core_external\external_function_parameters;
use core_external\external_multiple_structure;
use core_external\external_single_structure;
use core_external\external_value;
use mod_labdefence\local\schedule\bulk_slot_service;

class bulk_update_slots extends base {
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'cmid' => new external_value(PARAM_INT, 'Course module id'),
            'slotids' => new external_multiple_structure(new external_value(PARAM_INT, 'Slot id')),
            'changesjson' => new external_value(PARAM_RAW, 'Whitelisted changes JSON'),
        ]);
    }

    public static function execute(int $cmid, array $slotids, string $changesjson): array {
        global $USER;
        $params = self::validate_parameters(self::execute_parameters(), compact('cmid', 'slotids', 'changesjson'));
        [$cm, $labdefence, $context] = self::resolve($params['cmid']);
        return bulk_slot_service::update_free($cm, $labdefence, $context, (int)$USER->id, $params['slotids'],
            self::decode_payload($params['changesjson']));
    }

    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'updated' => new external_multiple_structure(new external_value(PARAM_INT, 'Updated slot id')),
            'occupied' => new external_multiple_structure(new external_value(PARAM_INT, 'Skipped occupied/past slot id')),
            'missing' => new external_multiple_structure(new external_value(PARAM_INT, 'Unknown/out-of-labdefence slot id')),
        ]);
    }
}
