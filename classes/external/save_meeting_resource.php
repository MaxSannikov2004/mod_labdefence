<?php
namespace mod_labdefence\external;

defined('MOODLE_INTERNAL') || die();

use core_external\external_function_parameters;
use core_external\external_single_structure;
use core_external\external_value;
use mod_labdefence\local\schedule\meeting_resource_service;

class save_meeting_resource extends base {
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'cmid' => new external_value(PARAM_INT, 'Course module id'),
            'resourcejson' => new external_value(PARAM_RAW, 'Resource DTO JSON'),
        ]);
    }

    public static function execute(int $cmid, string $resourcejson): array {
        global $USER;
        $params = self::validate_parameters(self::execute_parameters(), compact('cmid', 'resourcejson'));
        [$cm, $labdefence, $context] = self::resolve($params['cmid']);
        $id = meeting_resource_service::save($labdefence, $context, (int)$USER->id,
            self::decode_payload($params['resourcejson']));
        return ['id' => $id];
    }

    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'id' => new external_value(PARAM_INT, 'Saved resource id'),
        ]);
    }
}
