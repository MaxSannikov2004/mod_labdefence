<?php
namespace mod_labdefence\external;

defined('MOODLE_INTERNAL') || die();

use core_external\external_function_parameters;
use core_external\external_multiple_structure;
use core_external\external_single_structure;
use core_external\external_value;
use mod_labdefence\local\schedule\schedule_preview_service;

/**
 * Privacy-safe trainer busy windows from Moodle calendar events.
 *
 * Event names/details are intentionally not returned. The visual schedule Builder only
 * needs to show that a trainer is busy so coordinators can spot likely timetable clashes.
 */
class get_trainer_busy_range extends base {
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'cmid' => new external_value(PARAM_INT, 'Course module id'),
            'from' => new external_value(PARAM_INT, 'Inclusive range start'),
            'to' => new external_value(PARAM_INT, 'Exclusive range end'),
            'trainerids' => new external_multiple_structure(
                new external_value(PARAM_INT, 'Trainer id'),
                'Requested trainer ids'
            ),
        ]);
    }

    public static function execute(int $cmid, int $from, int $to, array $trainerids = []): array {
        global $USER;

        $params = self::validate_parameters(self::execute_parameters(), compact('cmid', 'from', 'to', 'trainerids'));
        [$cm, $labdefence, $context] = self::resolve($params['cmid']);
        require_capability('mod/labdefence:manageschedule', $context);

        if ($params['from'] <= 0 || $params['to'] <= $params['from']
                || $params['to'] - $params['from'] > 42 * DAYSECS) {
            throw new \invalid_parameter_exception('Busy range must be positive and no longer than 42 days.');
        }

        $requested = array_values(array_unique(array_filter(array_map('intval', $params['trainerids']))));
        if (!has_capability('mod/labdefence:viewalltrainerlanes', $context)) {
            $requested = [(int)$USER->id];
        } else if ($requested) {
            // Never allow arbitrary user-id probing. A coordinator may only request people
            // who are actually eligible to lead slots in this module context.
            $eligible = get_enrolled_users($context, 'mod/labdefence:leadslots', 0, 'u.id');
            $eligibleids = array_map('intval', array_keys($eligible));
            $requested = array_values(array_intersect($requested, $eligibleids));
        }

        if (!$requested) {
            return [];
        }

        return schedule_preview_service::get_external_calendar_busy_ranges(
            $requested,
            (int)$params['from'],
            (int)$params['to'],
            (int)$labdefence->id
        );
    }

    public static function execute_returns(): external_multiple_structure {
        return new external_multiple_structure(new external_single_structure([
            'trainerid' => new external_value(PARAM_INT, 'Trainer id'),
            'starttime' => new external_value(PARAM_INT, 'Busy range start timestamp'),
            'endtime' => new external_value(PARAM_INT, 'Busy range end timestamp'),
        ]));
    }
}
