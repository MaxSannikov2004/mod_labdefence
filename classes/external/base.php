<?php
// This file is part of Moodle - http://moodle.org/.

namespace mod_labdefence\external;

defined('MOODLE_INTERNAL') || die();

/** Internal helper shared by R23 external functions. */
abstract class base extends \core_external\external_api {
    /**
     * Resolve and validate a course-module Lab Defence.
     *
     * @return array{0:\stdClass,1:\stdClass,2:\context_module}
     */
    protected static function resolve(int $cmid): array {
        global $DB;
        $cm = get_coursemodule_from_id('labdefence', $cmid, 0, false, MUST_EXIST);
        $context = \context_module::instance($cmid);
        // External functions run inside Moodle's External API authentication layer.
        // validate_context() is the supported context/access setup here; require_login()
        // is page-script API and must not be used from external functions.
        self::validate_context($context);
        $labdefence = $DB->get_record('labdefence', ['id' => $cm->instance], '*', MUST_EXIST);
        return [$cm, $labdefence, $context];
    }

    protected static function decode_payload(string $payloadjson): array {
        // AJAX payloads are small configuration DTOs. Reject oversized raw JSON
        // before decoding to avoid avoidable memory/CPU amplification.
        if (strlen($payloadjson) > 1048576) {
            throw new \invalid_parameter_exception('JSON payload is too large.');
        }
        $payload = json_decode($payloadjson, true);
        if (!is_array($payload)) {
            throw new \invalid_parameter_exception('Invalid JSON payload.');
        }
        return $payload;
    }
}
