<?php
// This file is part of Moodle - http://moodle.org/.

namespace mod_labdefence\local;

defined('MOODLE_INTERNAL') || die();

/**
 * Deterministic Lab Defence evaluation stream ordering.
 *
 * The next appointment remains in the anchor trainer lane and local calendar
 * day. This keeps Save & next from jumping into another parallel defence lane.
 *
 * @package mod_labdefence
 * @copyright 2026
 * @license http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class evaluation_stream {
    /**
     * Find the next unprocessed appointment after the latest submitted anchor.
     *
     * @param \stdClass $labdefence
     * @param int[] $appointmentids
     * @param string $timezone
     * @return \stdClass|null fields appointmentid, slotid, starttime, trainerid
     */
    public static function find_next_after_ids(\stdClass $labdefence, array $appointmentids,
            string $timezone): ?\stdClass {
        global $DB;
        $appointmentids = array_values(array_unique(array_filter(array_map('intval', $appointmentids))));
        if (!$appointmentids) {
            return null;
        }
        [$insql, $params] = $DB->get_in_or_equal($appointmentids, SQL_PARAMS_NAMED, 'evalanchor');
        $params['labdefenceid'] = (int)$labdefence->id;
        $anchors = $DB->get_records_sql(
            "SELECT a.id AS appointmentid, a.slotid, a.teacherapplicantid, s.starttime
               FROM {labdefence_slot_appointments} a
               JOIN {labdefence_slots} s ON s.id = a.slotid
              WHERE a.id {$insql} AND s.labdefenceid = :labdefenceid
           ORDER BY s.starttime DESC, s.id DESC, a.id DESC",
            $params, 0, 1
        );
        if (!$anchors) {
            return null;
        }
        $anchor = reset($anchors);
        return self::find_next($labdefence, $anchor, $timezone);
    }

    /** @return \stdClass|null */
    private static function find_next(\stdClass $labdefence, \stdClass $anchor, string $timezone): ?\stdClass {
        global $DB;
        try {
            $tz = new \DateTimeZone($timezone);
        } catch (\Throwable $e) {
            $tz = new \DateTimeZone('UTC');
        }
        $local = (new \DateTimeImmutable('@' . (int)$anchor->starttime))->setTimezone($tz);
        $daystart = $local->setTime(0, 0, 0);
        $dayend = $daystart->modify('+1 day');

        $trainerid = !empty($anchor->teacherapplicantid) ? (int)$anchor->teacherapplicantid : 0;
        if (!$trainerid) {
            $trainerids = $DB->get_fieldset_select('labdefence_slot_trainer', 'trainerid', 'slotid = :slotid',
                ['slotid' => (int)$anchor->slotid]);
            $trainerids = array_values(array_unique(array_map('intval', $trainerids)));
            if (count($trainerids) === 1) {
                $trainerid = (int)reset($trainerids);
            }
        }
        // A pooled/legacy appointment without an authoritative trainer cannot safely
        // continue a lane-specific stream. Stopping is preferable to crossing into
        // another parallel trainer lane.
        if (!$trainerid) {
            return null;
        }

        $params = [
            'labdefenceid' => (int)$labdefence->id,
            'daystart' => $daystart->getTimestamp(),
            'dayend' => $dayend->getTimestamp(),
            'laststart' => (int)$anchor->starttime,
            'laststart2' => (int)$anchor->starttime,
            'lastslotid' => (int)$anchor->slotid,
            'laststart3' => (int)$anchor->starttime,
            'lastslotid2' => (int)$anchor->slotid,
            'lastappointmentid' => (int)$anchor->appointmentid,
        ];
        $lanesql = '';
        if ($trainerid > 0) {
            $lanesql = ' AND (a.teacherapplicantid = :trainerid'
                . ' OR (a.teacherapplicantid IS NULL AND EXISTS ('
                . 'SELECT 1 FROM {labdefence_slot_trainer} st'
                . ' WHERE st.slotid = s.id AND st.trainerid = :trainerid2)))';
            $params['trainerid'] = $trainerid;
            $params['trainerid2'] = $trainerid;
        }

        $sql = "SELECT a.id AS appointmentid, a.slotid, s.starttime,
                       COALESCE(a.teacherapplicantid, :zerotrainer) AS trainerid
                  FROM {labdefence_slot_appointments} a
                  JOIN {labdefence_slots} s ON s.id = a.slotid
                 WHERE s.labdefenceid = :labdefenceid
                   AND s.starttime >= :daystart AND s.starttime < :dayend
                   AND a.attended IS NULL
                   AND (s.starttime > :laststart
                        OR (s.starttime = :laststart2 AND s.id > :lastslotid)
                        OR (s.starttime = :laststart3 AND s.id = :lastslotid2 AND a.id > :lastappointmentid))
                       {$lanesql}
              ORDER BY s.starttime ASC, s.id ASC, a.id ASC";
        $params['zerotrainer'] = $trainerid;
        $rows = $DB->get_records_sql($sql, $params, 0, 1);
        if (!$rows) {
            return null;
        }
        $next = reset($rows);
        $next->trainerid = $trainerid;
        return $next;
    }
}
