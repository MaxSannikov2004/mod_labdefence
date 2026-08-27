<?php
namespace mod_labdefence\external;

defined('MOODLE_INTERNAL') || die();

use core_external\external_function_parameters;
use core_external\external_multiple_structure;
use core_external\external_single_structure;
use core_external\external_value;
use mod_labdefence\local\schedule\meeting_resource_service;

class get_meeting_resources extends base {
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'cmid' => new external_value(PARAM_INT, 'Course module id'),
        ]);
    }

    public static function execute(int $cmid): array {
        global $USER;
        $params = self::validate_parameters(self::execute_parameters(), compact('cmid'));
        [$cm, $labdefence, $context] = self::resolve($params['cmid']);
        require_capability('mod/labdefence:managemeetingresources', $context);
        $result = [];
        foreach (meeting_resource_service::get_available($labdefence, (int)$USER->id) as $resource) {
            $result[] = [
                'id' => (int)$resource->id,
                'scope' => (string)$resource->scope,
                'name' => (string)$resource->name,
                'type' => (string)$resource->type,
                'provider' => (string)$resource->provider,
                'kind' => meeting_resource_service::kind_for_resource($resource) ?? '',
                'locationtext' => (string)$resource->locationtext,
                'url' => (string)$resource->url,
                'isdefault' => (bool)$resource->isdefault,
                'enabled' => (bool)$resource->enabled,
            ];
        }
        return $result;
    }

    public static function execute_returns(): external_multiple_structure {
        return new external_multiple_structure(new external_single_structure([
            'id' => new external_value(PARAM_INT, 'Resource id'),
            'scope' => new external_value(PARAM_ALPHA, 'Scope'),
            'name' => new external_value(PARAM_TEXT, 'Name'),
            'type' => new external_value(PARAM_ALPHA, 'Type'),
            'provider' => new external_value(PARAM_ALPHANUM, 'Provider'),
            'kind' => new external_value(PARAM_ALPHA, 'Canonical place kind: room or online'),
            'locationtext' => new external_value(PARAM_TEXT, 'Location text'),
            'url' => new external_value(PARAM_URL, 'URL', VALUE_DEFAULT, ''),
            'isdefault' => new external_value(PARAM_BOOL, 'Default flag'),
            'enabled' => new external_value(PARAM_BOOL, 'Enabled flag'),
        ]));
    }
}
