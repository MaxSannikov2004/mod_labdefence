<?php
namespace mod_labdefence\external;

defined('MOODLE_INTERNAL') || die();

use core_external\external_function_parameters;
use core_external\external_multiple_structure;
use core_external\external_single_structure;
use core_external\external_value;
use mod_labdefence\local\schedule\bulk_slot_service;

class delete_free_slots extends base {
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'cmid' => new external_value(PARAM_INT, 'Course module id'),
            'slotids' => new external_multiple_structure(new external_value(PARAM_INT, 'Slot id')),
        ]);
    }

    public static function execute(int $cmid, array $slotids): array {
        $params = self::validate_parameters(self::execute_parameters(), compact('cmid', 'slotids'));
        [$cm, $labdefence, $context] = self::resolve($params['cmid']);
        return bulk_slot_service::delete_free($cm, $labdefence, $context, $params['slotids']);
    }

    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'deleted' => new external_multiple_structure(new external_value(PARAM_INT, 'Deleted slot id')),
            'occupied' => new external_multiple_structure(new external_value(PARAM_INT, 'Skipped occupied/past slot id')),
            'missing' => new external_multiple_structure(new external_value(PARAM_INT, 'Unknown/out-of-labdefence slot id')),
        ]);
    }
}
