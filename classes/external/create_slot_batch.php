<?php
namespace mod_labdefence\external;

defined('MOODLE_INTERNAL') || die();

use core_external\external_function_parameters;
use core_external\external_single_structure;
use core_external\external_value;
use mod_labdefence\local\schedule\schedule_builder;

class create_slot_batch extends base {
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'cmid' => new external_value(PARAM_INT, 'Course module id'),
            'requesttoken' => new external_value(PARAM_ALPHANUMEXT, 'Idempotency token'),
            'previewid' => new external_value(PARAM_ALPHANUMEXT, 'Preview id'),
            'previewhash' => new external_value(PARAM_ALPHANUMEXT, 'Preview payload hash'),
            'payloadjson' => new external_value(PARAM_RAW, 'Compact schedule rules JSON'),
        ]);
    }

    public static function execute(int $cmid, string $requesttoken, string $previewid, string $previewhash, string $payloadjson): array {
        global $USER;
        $params = self::validate_parameters(self::execute_parameters(), compact('cmid', 'requesttoken', 'previewid', 'previewhash', 'payloadjson'));
        [$cm, $labdefence, $context] = self::resolve($params['cmid']);
        return schedule_builder::create($cm, $labdefence, $context, (int)$USER->id, $params['requesttoken'],
            self::decode_payload($params['payloadjson']), $params['previewid'], $params['previewhash']);
    }

    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'batchid' => new external_value(PARAM_INT, 'Created/existing batch id'),
            'created' => new external_value(PARAM_INT, 'Created slot count'),
            'skipped' => new external_value(PARAM_INT, 'Skipped candidate count'),
            'warnings' => new external_value(PARAM_INT, 'Calendar warning count'),
            'replayed' => new external_value(PARAM_BOOL, 'Whether token was already committed'),
        ]);
    }
}
