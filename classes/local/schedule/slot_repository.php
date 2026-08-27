<?php
// This file is part of Moodle - http://moodle.org/.

namespace mod_labdefence\local\schedule;

defined('MOODLE_INTERNAL') || die();

/**
 * Range-scoped slot queries used by R23 schedule views and services.
 *
 * @package mod_labdefence
 * @copyright 2026
 * @license http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class slot_repository {
    /**
     * Return slots whose start time is inside [from, to).
     *
     * @param int $labdefenceid
     * @param int $from
     * @param int $to
     * @param int $trainerid Optional trainer filter.
     * @param bool $visibleonly
     * @return array
     */
    public static function get_range(int $labdefenceid, int $from, int $to, int $trainerid = 0,
            bool $visibleonly = false): array {
        global $DB;

        if ($labdefenceid <= 0 || $from <= 0 || $to <= $from) {
            return [];
        }
        $params = [
            'labdefenceid' => $labdefenceid,
            'fromtime' => $from,
            'totime' => $to,
        ];
        $where = 's.labdefenceid = :labdefenceid AND s.starttime >= :fromtime AND s.starttime < :totime';
        if ($visibleonly) {
            $where .= ' AND s.visible = 1';
        }
        if ($trainerid > 0) {
            $where .= ' AND (EXISTS (SELECT 1 FROM {labdefence_slot_trainer} st'
                . ' WHERE st.slotid = s.id AND st.trainerid = :trainerid)'
                . ' OR EXISTS (SELECT 1 FROM {labdefence_slot_appointments} a'
                . ' WHERE a.slotid = s.id AND a.teacherapplicantid = :appointmenttrainerid)'
                . ' OR EXISTS (SELECT 1 FROM {labdefence_slot_queues} q'
                . ' WHERE q.slotid = s.id AND q.teacherapplicantid = :queuetrainerid)';
            $params['trainerid'] = $trainerid;
            $params['appointmenttrainerid'] = $trainerid;
            $params['queuetrainerid'] = $trainerid;
            $columns = $DB->get_columns('labdefence_slots');
            if (!empty($columns['teacherid'])) {
                $where .= ' OR s.teacherid = :legacytrainerid';
                $params['legacytrainerid'] = $trainerid;
            }
            $where .= ')';
        }
        return array_values($DB->get_records_sql(
            "SELECT s.* FROM {labdefence_slots} s WHERE {$where} ORDER BY s.starttime ASC, s.id ASC",
            $params
        ));
    }

    /**
     * Load trainer ids for a set of slots in one query.
     *
     * @param int[] $slotids
     * @return array<int, int[]>
     */
    public static function get_trainers_by_slot(array $slotids): array {
        global $DB;
        $slotids = array_values(array_unique(array_filter(array_map('intval', $slotids))));
        if (!$slotids) {
            return [];
        }
        [$insql, $params] = $DB->get_in_or_equal($slotids, SQL_PARAMS_NAMED, 'sid');
        $rows = $DB->get_records_select('labdefence_slot_trainer', "slotid {$insql}", $params,
            'slotid ASC, trainerid ASC', 'id,slotid,trainerid');
        $result = [];
        foreach ($rows as $row) {
            $result[(int)$row->slotid][] = (int)$row->trainerid;
        }
        return $result;
    }

    /**
     * Load every trainer who is already busy in a slot.
     *
     * Persistent trainer rows describe slot lanes. A selected mentor may instead
     * exist only on an appointment through teacherapplicantid; that mentor is
     * still busy for collision purposes and must not receive an overlapping
     * generated slot.
     *
     * @param int[] $slotids
     * @return array<int, int[]>
     */
    public static function get_busy_trainers_by_slot(array $slotids): array {
        global $DB;

        $slotids = array_values(array_unique(array_filter(array_map('intval', $slotids))));
        if (!$slotids) {
            return [];
        }

        $result = self::get_trainers_by_slot($slotids);
        [$insql, $params] = $DB->get_in_or_equal($slotids, SQL_PARAMS_NAMED, 'busysid');
        $rows = $DB->get_records_sql(
            "SELECT MIN(a.id) AS id, a.slotid, a.teacherapplicantid
               FROM {labdefence_slot_appointments} a
              WHERE a.slotid {$insql} AND a.teacherapplicantid IS NOT NULL
           GROUP BY a.slotid, a.teacherapplicantid",
            $params
        );
        foreach ($rows as $row) {
            $slotid = (int)$row->slotid;
            $trainerid = (int)$row->teacherapplicantid;
            if ($trainerid > 0) {
                $result[$slotid][] = $trainerid;
            }
        }

        // A queued selected mentor is not yet a confirmed appointment, but the queue intent
        // can be promoted later while preserving teacherapplicantid. Reserve that trainer for
        // collision purposes so schedule generation cannot create a future double assignment.
        [$queueinsql, $queueparams] = $DB->get_in_or_equal($slotids, SQL_PARAMS_NAMED, 'busyqsid');
        $queuerows = $DB->get_records_sql(
            "SELECT MIN(q.id) AS id, q.slotid, q.teacherapplicantid
               FROM {labdefence_slot_queues} q
              WHERE q.slotid {$queueinsql} AND q.teacherapplicantid IS NOT NULL
           GROUP BY q.slotid, q.teacherapplicantid",
            $queueparams
        );
        foreach ($queuerows as $row) {
            $slotid = (int)$row->slotid;
            $trainerid = (int)$row->teacherapplicantid;
            if ($trainerid > 0) {
                $result[$slotid][] = $trainerid;
            }
        }
        foreach ($result as $slotid => $trainerids) {
            $trainerids = array_values(array_unique(array_map('intval', $trainerids)));
            sort($trainerids, SORT_NUMERIC);
            $result[$slotid] = $trainerids;
        }
        return $result;
    }

    /**
     * Compute a bounded week window without fixed 86400-day arithmetic.
     * The returned range spans previous, selected and next week.
     *
     * @param int $weekstart Requested week timestamp, or 0 for current week.
     * @param \DateTimeZone $timezone
     * @return array{from:int,to:int,selected:int}
     */
    public static function get_three_week_window(int $weekstart, \DateTimeZone $timezone): array {
        if ($weekstart > 0) {
            $selected = new \DateTimeImmutable('@' . $weekstart);
            $selected = $selected->setTimezone($timezone);
        } else {
            $selected = new \DateTimeImmutable('now', $timezone);
        }
        $selected = $selected->setTime(0, 0, 0)->modify('monday this week');
        $from = $selected->modify('-7 days');
        $to = $selected->modify('+14 days');
        return [
            'from' => $from->getTimestamp(),
            'to' => $to->getTimestamp(),
            'selected' => $selected->getTimestamp(),
        ];
    }
}
