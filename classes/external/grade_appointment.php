<?php
// This file is part of Moodle - http://moodle.org/.

namespace mod_labdefence\external;

defined('MOODLE_INTERNAL') || die();

use core_external\external_function_parameters;
use core_external\external_single_structure;
use core_external\external_value;
use mod_labdefence\local\evaluation_stream;

/** Grade one Lab Defence appointment and return the next appointment in the same lane/day. */
class grade_appointment extends base {
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'cmid' => new external_value(PARAM_INT, 'Course module id'),
            'appointmentid' => new external_value(PARAM_INT, 'Appointment id'),
            'attended' => new external_value(PARAM_BOOL, 'Attendance flag'),
            'grade' => new external_value(PARAM_RAW_TRIMMED, 'Numeric grade; empty for no-show', VALUE_DEFAULT, ''),
            'feedback' => new external_value(PARAM_TEXT, 'Plain-text feedback', VALUE_DEFAULT, ''),
        ]);
    }

    public static function execute(int $cmid, int $appointmentid, bool $attended,
            string $grade = '', string $feedback = ''): array {
        global $CFG, $DB, $USER;
        require_once($CFG->dirroot . '/mod/labdefence/locallib.php');
        $params = self::validate_parameters(self::execute_parameters(), compact(
            'cmid', 'appointmentid', 'attended', 'grade', 'feedback'
        ));
        [$cm, $labdefence, $context] = self::resolve($params['cmid']);
        require_capability('mod/labdefence:evalslots', $context);
        if (!labdefence_labdefence_enabled($labdefence)) {
            throw new \moodle_exception('labdefencemodedisabled', 'labdefence');
        }
        $appointment = $DB->get_record_sql(
            'SELECT a.*, s.labdefenceid
               FROM {labdefence_slot_appointments} a
               JOIN {labdefence_slots} s ON s.id = a.slotid
              WHERE a.id = :appointmentid AND s.labdefenceid = :labdefenceid',
            ['appointmentid' => $params['appointmentid'], 'labdefenceid' => (int)$labdefence->id],
            MUST_EXIST
        );
        labdefence_assert_evaluation_lane_access($labdefence, $appointment, $context, (int)$USER->id);

        // One Lab Defence group booking is stored as one physical appointment row per participant,
        // while the grading UI intentionally presents it as one logical card. Expand that logical
        // submission back to every member before entering the transactional grading pipeline.
        $appointmentids = [(int)$appointment->id];
        if (!empty($appointment->groupid)) {
            $grouprows = $DB->get_records('labdefence_slot_appointments', [
                'slotid' => (int)$appointment->slotid,
                'groupid' => (int)$appointment->groupid,
            ], 'id ASC');
            labdefence_labdefence_assert_logical_group_integrity($grouprows, true);
            $appointmentids = array_values(array_map('intval', array_keys($grouprows)));
        }

        $apps = [];
        foreach ($appointmentids as $groupappointmentid) {
            $apps[$groupappointmentid] = [
                'attended' => $params['attended'] ? 1 : 0,
                'grade' => $params['grade'],
                'feedback' => $params['feedback'],
            ];
        }
        $data = (object)[
            'apps' => $apps,
            'slotenable' => [(int)$appointment->slotid => 1],
        ];
        labdefence_evaluate_slots($data, $labdefence);
        \mod_labdefence\event\appointment_evaluated::create([
            'context' => $context,
            'objectid' => (int)$cm->id,
        ])->trigger();
        $next = evaluation_stream::find_next_after_ids($labdefence, $appointmentids,
            \core_date::get_user_timezone());
        return [
            'appointmentid' => (int)$appointment->id,
            'slotid' => (int)$appointment->slotid,
            'saved' => true,
            'nextappointmentid' => $next ? (int)$next->appointmentid : 0,
            'nextslotid' => $next ? (int)$next->slotid : 0,
        ];
    }

    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'appointmentid' => new external_value(PARAM_INT, 'Saved appointment id'),
            'slotid' => new external_value(PARAM_INT, 'Saved slot id'),
            'saved' => new external_value(PARAM_BOOL, 'Saved successfully'),
            'nextappointmentid' => new external_value(PARAM_INT, 'Next appointment in lane/day, zero if none'),
            'nextslotid' => new external_value(PARAM_INT, 'Next slot in lane/day, zero if none'),
        ]);
    }
}
