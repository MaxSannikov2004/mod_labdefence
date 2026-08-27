<?php
// This file is part of Moodle - http://moodle.org/.

namespace mod_labdefence\local\schedule;

defined('MOODLE_INTERNAL') || die();

/**
 * Batch data loader for Week, Day × trainers and Agenda staff views.
 *
 * @package mod_labdefence
 * @copyright 2026
 * @license http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class schedule_query {
    /**
     * Return enriched slot DTOs for a bounded range without per-slot SQL.
     *
     * @param \stdClass $labdefence
     * @param int $from
     * @param int $to
     * @param int $trainerfilter
     * @return array
     */
    public static function get_range(\stdClass $labdefence, int $from, int $to, int $trainerfilter = 0): array {
        global $DB;
        $slots = slot_repository::get_range((int)$labdefence->id, $from, $to, $trainerfilter);
        if (!$slots) {
            return [];
        }
        $slotids = array_map(static function($slot): int { return (int)$slot->id; }, $slots);
        [$insql, $params] = $DB->get_in_or_equal($slotids, SQL_PARAMS_NAMED, 'scheduleids');

        $trainers = [];
        $persistenttrainercounts = [];
        $trainerparams = $params;
        $trainerwhere = "st.slotid {$insql}";
        if ($trainerfilter > 0) {
            $trainerwhere .= ' AND st.trainerid = :persistenttrainerfilter';
            $trainerparams['persistenttrainerfilter'] = $trainerfilter;
        }
        $trainerrows = $DB->get_records_sql(
            "SELECT st.id, st.slotid, st.trainerid, u.id AS personid, u.firstname, u.lastname
               FROM {labdefence_slot_trainer} st
               JOIN {user} u ON u.id = st.trainerid
              WHERE {$trainerwhere}
           ORDER BY st.slotid ASC, u.lastname ASC, u.firstname ASC",
            $trainerparams
        );
        foreach ($trainerrows as $row) {
            $persistenttrainercounts[(int)$row->slotid] = ($persistenttrainercounts[(int)$row->slotid] ?? 0) + 1;
            $trainers[(int)$row->slotid][] = [
                'id' => (int)$row->trainerid,
                'name' => fullname((object)['id' => (int)$row->personid, 'firstname' => $row->firstname,
                    'lastname' => $row->lastname], true),
            ];
        }

        $appointments = [];
        $appointmentparams = $params;
        $appointmentwhere = "a.slotid {$insql}";
        if ($trainerfilter > 0) {
            // Match the same appointment-level lane rule used by evaluation:
            // explicitly selected mentor owns that row; otherwise a persistent
            // slot trainer owns the unassigned/legacy row.
            $appointmentwhere .= ' AND (a.teacherapplicantid = :appointmentfilter'
                . ' OR ((a.teacherapplicantid IS NULL OR a.teacherapplicantid = 0)'
                . ' AND EXISTS (SELECT 1 FROM {labdefence_slot_trainer} ast'
                . ' WHERE ast.slotid = a.slotid AND ast.trainerid = :appointmentpersistentfilter)))';
            $appointmentparams['appointmentfilter'] = $trainerfilter;
            $appointmentparams['appointmentpersistentfilter'] = $trainerfilter;
        }
        $appointmentrows = $DB->get_records_sql(
            "SELECT a.id, a.slotid, a.userid, a.groupid, a.attended, a.grade, a.feedback, a.labitemid,
                    a.teacherapplicantid, u.id AS personid, u.firstname, u.lastname, g.name AS groupname,
                    li.name AS labname, li.shortname AS labshortname, li.grademax AS labgrademax
               FROM {labdefence_slot_appointments} a
          LEFT JOIN {user} u ON u.id = a.userid
          LEFT JOIN {groups} g ON g.id = a.groupid
          LEFT JOIN {labdefence_labitems} li ON li.id = a.labitemid
              WHERE {$appointmentwhere}
           ORDER BY a.slotid ASC, a.id ASC",
            $appointmentparams
        );
        foreach ($appointmentrows as $row) {
            $appointments[(int)$row->slotid][] = [
                'id' => (int)$row->id,
                'userid' => (int)$row->userid,
                'groupid' => (int)$row->groupid,
                'participant' => !empty($row->groupid) && !empty($row->groupname)
                    ? (string)$row->groupname : fullname((object)['id' => (int)$row->personid,
                        'firstname' => $row->firstname, 'lastname' => $row->lastname], true),
                'attended' => $row->attended === null ? null : (int)$row->attended,
                'grade' => $row->grade === null ? null : (float)$row->grade,
                'feedback' => (string)($row->feedback ?? ''),
                'labitemid' => !empty($row->labitemid) ? (int)$row->labitemid : 0,
                'labname' => (string)($row->labname ?? ''),
                'labshortname' => (string)($row->labshortname ?? ''),
                'labgrademax' => $row->labgrademax === null ? null : (float)$row->labgrademax,
                'teacherapplicantid' => !empty($row->teacherapplicantid) ? (int)$row->teacherapplicantid : 0,
            ];
        }

        $queues = [];
        $queueparams = $params;
        $queuewhere = "q.slotid {$insql}";
        if ($trainerfilter > 0) {
            $queuewhere .= ' AND (q.teacherapplicantid = :queuefilter'
                . ' OR ((q.teacherapplicantid IS NULL OR q.teacherapplicantid = 0)'
                . ' AND EXISTS (SELECT 1 FROM {labdefence_slot_trainer} qst'
                . ' WHERE qst.slotid = q.slotid AND qst.trainerid = :queuepersistentfilter)))';
            $queueparams['queuefilter'] = $trainerfilter;
            $queueparams['queuepersistentfilter'] = $trainerfilter;
        }
        $queuerows = $DB->get_records_sql(
            "SELECT q.id, q.slotid, q.teacherapplicantid
               FROM {labdefence_slot_queues} q
              WHERE {$queuewhere}",
            $queueparams
        );
        foreach ($queuerows as $row) {
            $queues[(int)$row->slotid] = ($queues[(int)$row->slotid] ?? 0) + 1;
        }

        // Selected mentors are operational lanes even when they are not persistent
        // labdefence_slot_trainer rows. Merge only ids visible through the already
        // lane-filtered appointment/queue queries above.
        $selectedbyslot = [];
        $selectedids = [];
        foreach ($appointmentrows as $row) {
            if (!empty($row->teacherapplicantid)) {
                $selectedbyslot[(int)$row->slotid][(int)$row->teacherapplicantid] = true;
                $selectedids[(int)$row->teacherapplicantid] = true;
            }
        }
        foreach ($queuerows as $row) {
            if (!empty($row->teacherapplicantid)) {
                $selectedbyslot[(int)$row->slotid][(int)$row->teacherapplicantid] = true;
                $selectedids[(int)$row->teacherapplicantid] = true;
            }
        }
        if ($selectedids) {
            $mentorusers = $DB->get_records_list('user', 'id', array_keys($selectedids), '',
                'id,firstname,lastname,firstnamephonetic,lastnamephonetic,middlename,alternatename');
            foreach ($selectedbyslot as $slotid => $mentorids) {
                $existingids = array_column($trainers[$slotid] ?? [], 'id');
                foreach (array_keys($mentorids) as $mentorid) {
                    if (in_array((int)$mentorid, array_map('intval', $existingids), true) || empty($mentorusers[$mentorid])) {
                        continue;
                    }
                    $trainers[$slotid][] = [
                        'id' => (int)$mentorid,
                        'name' => fullname($mentorusers[$mentorid], true),
                    ];
                }
            }
        }

        $result = [];
        foreach ($slots as $slot) {
            $sid = (int)$slot->id;
            $slotapps = $appointments[$sid] ?? [];
            $statusobjects = array_map(static function(array $app): \stdClass {
                return (object)[
                    'attended' => $app['attended'],
                    'grade' => $app['grade'],
                ];
            }, $slotapps);
            $result[] = [
                'slot' => $slot,
                'trainers' => $trainers[$sid] ?? [],
                'persistenttrainercount' => (int)($persistenttrainercounts[$sid] ?? 0),
                'appointments' => $slotapps,
                'queuecount' => (int)($queues[$sid] ?? 0),
                'status' => status_resolver::resolve($slot, $statusobjects, (int)($queues[$sid] ?? 0)),
            ];
        }
        return $result;
    }

    /**
     * Paginated Agenda query. Slot rows are paginated first, then enriched in a bounded second query.
     *
     * @return array{total:int,rows:array}
     */
    public static function get_agenda(\stdClass $labdefence, int $page, int $perpage, int $from = 0,
            int $to = 0, int $trainerfilter = 0): array {
        global $DB;
        $page = max(0, $page);
        $perpage = max(1, min(200, $perpage));
        $params = ['labdefenceid' => (int)$labdefence->id];
        $where = 's.labdefenceid = :labdefenceid';
        if ($from > 0) {
            $where .= ' AND s.starttime >= :fromtime';
            $params['fromtime'] = $from;
        }
        if ($to > 0) {
            $where .= ' AND s.starttime < :totime';
            $params['totime'] = $to;
        }
        if ($trainerfilter > 0) {
            $where .= ' AND (EXISTS (SELECT 1 FROM {labdefence_slot_trainer} st'
                . ' WHERE st.slotid = s.id AND st.trainerid = :trainerid)'
                . ' OR EXISTS (SELECT 1 FROM {labdefence_slot_appointments} a'
                . ' WHERE a.slotid = s.id AND a.teacherapplicantid = :agendappointmenttrainer)'
                . ' OR EXISTS (SELECT 1 FROM {labdefence_slot_queues} q'
                . ' WHERE q.slotid = s.id AND q.teacherapplicantid = :agendaqueuetrainer))';
            $params['trainerid'] = $trainerfilter;
            $params['agendappointmenttrainer'] = $trainerfilter;
            $params['agendaqueuetrainer'] = $trainerfilter;
        }
        $total = (int)$DB->count_records_sql("SELECT COUNT(1) FROM {labdefence_slots} s WHERE {$where}", $params);
        $ids = $DB->get_fieldset_sql(
            "SELECT s.id FROM {labdefence_slots} s WHERE {$where} ORDER BY s.starttime ASC, s.id ASC",
            $params,
            $page * $perpage,
            $perpage
        );
        if (!$ids) {
            return ['total' => $total, 'rows' => []];
        }
        [$insql, $idparams] = $DB->get_in_or_equal(array_map('intval', $ids), SQL_PARAMS_NAMED, 'agendaid');
        $selected = $DB->get_records_select('labdefence_slots', "id {$insql}", $idparams,
            'starttime ASC, id ASC', 'id,starttime,duration');
        $min = PHP_INT_MAX;
        $max = 0;
        foreach ($selected as $slot) {
            $min = min($min, (int)$slot->starttime);
            $max = max($max, (int)$slot->starttime + (int)$slot->duration + 1);
        }
        if ($min === PHP_INT_MAX) {
            return ['total' => $total, 'rows' => []];
        }
        $rows = self::get_range($labdefence, max(1, $min), $max, $trainerfilter);
        $idset = array_flip(array_map('intval', $ids));
        $rows = array_values(array_filter($rows, static function(array $row) use ($idset): bool {
            return isset($idset[(int)$row['slot']->id]);
        }));
        usort($rows, static function(array $a, array $b): int {
            $cmp = (int)$a['slot']->starttime <=> (int)$b['slot']->starttime;
            return $cmp ?: ((int)$a['slot']->id <=> (int)$b['slot']->id);
        });
        return ['total' => $total, 'rows' => $rows];
    }
}
