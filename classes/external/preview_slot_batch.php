<?php
namespace mod_labdefence\external;

defined('MOODLE_INTERNAL') || die();

use core_external\external_function_parameters;
use core_external\external_single_structure;
use core_external\external_value;
use mod_labdefence\local\schedule\schedule_preview_service;

class preview_slot_batch extends base {
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'cmid' => new external_value(PARAM_INT, 'Course module id'),
            'payloadjson' => new external_value(PARAM_RAW, 'Compact schedule rules JSON'),
        ]);
    }

    public static function execute(int $cmid, string $payloadjson): array {
        global $USER;
        $params = self::validate_parameters(self::execute_parameters(), compact('cmid', 'payloadjson'));
        [$cm, $labdefence, $context] = self::resolve($params['cmid']);
        require_capability('mod/labdefence:manageschedule', $context);
        $input = self::decode_payload($params['payloadjson']);
        $preview = schedule_preview_service::preview($labdefence, $context, (int)$USER->id, $input);
        $proof = schedule_preview_service::issue_preview_token($labdefence, (int)$USER->id, $input, $preview);
        return [
            'previewid' => $proof['previewid'],
            'previewhash' => $proof['previewhash'],
            'total' => (int)$preview['summary']['total'],
            'create' => (int)$preview['summary']['create'],
            'exactduplicates' => (int)$preview['summary']['exactduplicates'],
            'conflicts' => (int)$preview['summary']['conflicts'],
            'calendarwarnings' => (int)$preview['summary']['calendarwarnings'],
            'past' => (int)$preview['summary']['past'],
            'deadline' => (int)$preview['summary']['deadline'],
            'uniquetimes' => (int)$preview['summary']['uniquetimes'],
            'trainers' => (int)$preview['summary']['trainers'],
            'detailsjson' => json_encode(array_slice($preview['items'], 0, 100), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
        ];
    }

    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'previewid' => new external_value(PARAM_ALPHANUMEXT, 'Short-lived preview id'),
            'previewhash' => new external_value(PARAM_ALPHANUMEXT, 'Hash of normalized preview payload'),
            'total' => new external_value(PARAM_INT, 'Candidate slots'),
            'create' => new external_value(PARAM_INT, 'Slots safe to create'),
            'exactduplicates' => new external_value(PARAM_INT, 'Exact duplicates skipped'),
            'conflicts' => new external_value(PARAM_INT, 'Lab Defence trainer conflicts'),
            'calendarwarnings' => new external_value(PARAM_INT, 'External calendar warnings'),
            'past' => new external_value(PARAM_INT, 'Past candidates'),
            'deadline' => new external_value(PARAM_INT, 'Candidates inside registration deadline'),
            'uniquetimes' => new external_value(PARAM_INT, 'Unique start times'),
            'trainers' => new external_value(PARAM_INT, 'Selected trainer count'),
            'detailsjson' => new external_value(PARAM_RAW, 'First preview details as JSON'),
        ]);
    }
}
