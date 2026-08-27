<?php
// This file is part of Moodle - http://moodle.org/.

namespace mod_labdefence\local\schedule;

defined('MOODLE_INTERNAL') || die();

/**
 * Shared presentation-state resolver for week/day/agenda views.
 *
 * @package mod_labdefence
 * @copyright 2026
 * @license http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class status_resolver {
    public static function resolve(\stdClass $slot, array $appointments, int $queuecount = 0): string {
        $now = time();
        if (!$appointments) {
            if ((int)$slot->starttime < $now) {
                return 'past_unbooked';
            }
            if (empty($slot->visible)) {
                return 'closed';
            }
            return $queuecount > 0 ? 'queued' : 'free';
        }
        $haspending = false;
        $hasgraded = false;
        $hasungraded = false;
        $hasnoshow = false;
        foreach ($appointments as $appointment) {
            if ($appointment->attended === null) {
                $haspending = true;
            } else if ((int)$appointment->attended === 0) {
                $hasnoshow = true;
            } else if ($appointment->grade !== null) {
                $hasgraded = true;
            } else {
                $hasungraded = true;
            }
        }
        if ($haspending) {
            return 'booked';
        }
        if ($hasungraded) {
            return 'completed_ungraded';
        }
        if ($hasgraded) {
            return 'completed_graded';
        }
        if ($hasnoshow) {
            return 'no_show';
        }
        return 'booked';
    }
}
