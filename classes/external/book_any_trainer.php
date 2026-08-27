<?php
namespace mod_labdefence\external;

defined('MOODLE_INTERNAL') || die();

use core_external\external_function_parameters;
use core_external\external_single_structure;
use core_external\external_value;

/** Book a Lab Defence interval and let the server choose a currently-free trainer lane. */
class book_any_trainer extends base {
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'cmid' => new external_value(PARAM_INT, 'Course module id'),
            'starttime' => new external_value(PARAM_INT, 'Selected interval start timestamp'),
            'duration' => new external_value(PARAM_INT, 'Selected interval duration in seconds'),
            'labitemid' => new external_value(PARAM_INT, 'Laboratory item id'),
            'comment' => new external_value(PARAM_TEXT, 'Optional participant comment', VALUE_DEFAULT, ''),
        ]);
    }

    public static function execute(int $cmid, int $starttime, int $duration, int $labitemid,
            string $comment = ''): array {
        global $CFG;
        $params = self::validate_parameters(self::execute_parameters(), compact(
            'cmid', 'starttime', 'duration', 'labitemid', 'comment'
        ));
        [$cm, $labdefence, $context] = self::resolve((int)$params['cmid']);
        require_capability('mod/labdefence:register', $context);
        require_once($CFG->dirroot . '/mod/labdefence/locallib.php');
        $result = labdefence_labdefence_register_any_trainer(
            $labdefence,
            $cm,
            $context,
            (int)$params['starttime'],
            (int)$params['duration'],
            (int)$params['labitemid'],
            (string)$params['comment']
        );
        return [
            'ok' => !empty($result['ok']),
            'slotid' => (int)($result['slotid'] ?? 0),
            'teacherid' => (int)($result['teacherid'] ?? 0),
            'reason' => (string)($result['reason'] ?? ''),
        ];
    }

    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'ok' => new external_value(PARAM_BOOL, 'Whether booking succeeded'),
            'slotid' => new external_value(PARAM_INT, 'Concrete slot chosen by the server'),
            'teacherid' => new external_value(PARAM_INT, 'Concrete trainer id when applicable'),
            'reason' => new external_value(PARAM_ALPHANUMEXT, 'Stable failure reason code'),
        ]);
    }
}
