<?php
namespace mod_labdefence\local\presentation;

defined('MOODLE_INTERNAL') || die();

use mod_labdefence\local\labitem_manager;
use mod_labdefence\local\lab_report_readiness_service;

/** Operational, server-paginated Lab Defence list for teachers and coordinators. */
class coordinator_defences {
    public static function build(\stdClass $instance): array {
        global $DB, $OUTPUT, $USER;

        $labdefence = $instance->labdefence;
        $cmid = (int)$instance->cm->id;
        $page = max(0, optional_param('page', 0, PARAM_INT));
        $perpage = optional_param('perpage', 50, PARAM_INT);
        if (!in_array($perpage, [25, 50, 100], true)) {
            $perpage = 50;
        }
        $datefrom = optional_param('datefrom', '', PARAM_RAW_TRIMMED);
        $dateto = optional_param('dateto', '', PARAM_RAW_TRIMMED);
        $teacherid = optional_param('teacherid', 0, PARAM_INT);
        $labitemid = optional_param('labitemid', 0, PARAM_INT);
        $status = optional_param('defencestatus', '', PARAM_ALPHA);
        $search = trim(optional_param('q', '', PARAM_TEXT));
        $canalllanes = has_capability('mod/labdefence:viewalltrainerlanes', $instance->context);
        $cangrade = has_capability('mod/labdefence:evalslots', $instance->context);
        $cancreateschedule = has_capability('mod/labdefence:manageschedule', $instance->context);

        // Ordinary teachers always work in their own authoritative lane. They also
        // default to today's defences so the operational page stays compact even
        // when the activity contains a semester-long schedule.
        if (!$canalllanes) {
            $teacherid = (int)$USER->id;
            if ($datefrom === '' && $dateto === '' && $status === '' && $search === '' && $labitemid === 0) {
                $today = (new \DateTimeImmutable('now', \core_date::get_user_timezone_object()))->format('Y-m-d');
                $datefrom = $today;
                $dateto = $today;
            }
        }

        $appointments = "SELECT CONCAT('a-', MIN(a.id)) AS rowkey,
                                MIN(a.id) AS sourceid, 'appointment' AS kind, s.id AS slotid,
                                s.starttime, s.duration, a.labitemid, a.labvariantid,
                                COALESCE(a.teacherapplicantid, 0) AS teacherid,
                                a.groupid, CASE WHEN a.groupid = 0 THEN a.userid ELSE 0 END AS userid,
                                a.attended, a.grade, a.feedback, s.location, s.locationlink
                           FROM {labdefence_slot_appointments} a
                           JOIN {labdefence_slots} s ON s.id = a.slotid
                          WHERE s.labdefenceid = :labdefenceida
                       GROUP BY s.id, s.starttime, s.duration, a.labitemid, a.labvariantid, a.teacherapplicantid,
                                a.groupid, CASE WHEN a.groupid = 0 THEN a.userid ELSE 0 END,
                                a.attended, a.grade, a.feedback, s.location, s.locationlink";
        $queues = "SELECT CONCAT('q-', MIN(q.id)) AS rowkey,
                          MIN(q.id) AS sourceid, 'queue' AS kind, s.id AS slotid,
                          s.starttime, s.duration, q.labitemid, q.labvariantid,
                          COALESCE(q.teacherapplicantid, 0) AS teacherid,
                          q.groupid, CASE WHEN q.groupid = 0 THEN q.userid ELSE 0 END AS userid,
                          NULL AS attended, NULL AS grade, NULL AS feedback, s.location, NULL AS locationlink
                     FROM {labdefence_slot_queues} q
                     JOIN {labdefence_slots} s ON s.id = q.slotid
                    WHERE s.labdefenceid = :labdefenceidq
                 GROUP BY s.id, s.starttime, s.duration, q.labitemid, q.labvariantid, q.teacherapplicantid,
                          q.groupid, CASE WHEN q.groupid = 0 THEN q.userid ELSE 0 END,
                          s.location";

        $base = " FROM (($appointments) UNION ALL ($queues)) x
             LEFT JOIN {labdefence_labitems} li ON li.id = x.labitemid
             LEFT JOIN {user} participant ON participant.id = x.userid
             LEFT JOIN {groups} grp ON grp.id = x.groupid
             LEFT JOIN {user} teacher ON teacher.id = x.teacherid
                 WHERE 1 = 1";
        $where = '';
        $params = ['labdefenceida' => (int)$labdefence->id, 'labdefenceidq' => (int)$labdefence->id];

        $tz = \core_date::get_user_timezone_object();

        // Compact teacher dashboard metrics. These deliberately ignore the list filters and
        // always describe today's authoritative lane scope.
        $summarystart = (new \DateTimeImmutable('today', $tz))->getTimestamp();
        $summaryend = (new \DateTimeImmutable('tomorrow', $tz))->getTimestamp();
        $summarywhere = ' AND x.starttime >= :summarystart AND x.starttime < :summaryend';
        $summaryparams = [
            'labdefenceida' => (int)$labdefence->id,
            'labdefenceidq' => (int)$labdefence->id,
            'summarystart' => $summarystart,
            'summaryend' => $summaryend,
        ];
        if ($teacherid > 0) {
            $summarywhere .= ' AND (x.teacherid = :summaryteacher'
                . ' OR (x.teacherid = 0'
                . ' AND (SELECT COUNT(1) FROM {labdefence_slot_trainer} sftc WHERE sftc.slotid = x.slotid) = 1'
                . ' AND EXISTS (SELECT 1 FROM {labdefence_slot_trainer} sfte'
                . ' WHERE sfte.slotid = x.slotid AND sfte.trainerid = :summaryteacher2)))';
            $summaryparams['summaryteacher'] = $teacherid;
            $summaryparams['summaryteacher2'] = $teacherid;
        }
        $summarytoday = (int)$DB->count_records_sql('SELECT COUNT(1)' . $base . $summarywhere, $summaryparams);
        $summaryungraded = (int)$DB->count_records_sql(
            'SELECT COUNT(1)' . $base . $summarywhere . " AND x.kind = 'appointment' AND x.attended IS NULL",
            $summaryparams
        );
        $summarygraded = (int)$DB->count_records_sql(
            'SELECT COUNT(1)' . $base . $summarywhere . " AND x.kind = 'appointment' AND x.attended = 1",
            $summaryparams
        );
        if ($datefrom !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $datefrom)) {
            $where .= ' AND x.starttime >= :datefrom';
            $params['datefrom'] = (new \DateTimeImmutable($datefrom . ' 00:00:00', $tz))->getTimestamp();
        }
        if ($dateto !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateto)) {
            $where .= ' AND x.starttime < :dateto';
            $params['dateto'] = (new \DateTimeImmutable($dateto . ' 00:00:00', $tz))->modify('+1 day')->getTimestamp();
        }
        if ($teacherid > 0) {
            $where .= ' AND (x.teacherid = :filterteacher
                OR (x.teacherid = 0
                    AND (SELECT COUNT(1) FROM {labdefence_slot_trainer} ftc WHERE ftc.slotid = x.slotid) = 1
                    AND EXISTS (SELECT 1 FROM {labdefence_slot_trainer} fte
                                 WHERE fte.slotid = x.slotid AND fte.trainerid = :filterteacher2)))';
            $params['filterteacher'] = $teacherid;
            $params['filterteacher2'] = $teacherid;
        }
        if ($labitemid > 0) {
            $where .= ' AND x.labitemid = :filterlab';
            $params['filterlab'] = $labitemid;
        }
        if ($status === 'booked') {
            $where .= " AND x.kind = 'appointment' AND x.attended IS NULL";
        } else if ($status === 'queue') {
            $where .= " AND x.kind = 'queue'";
        } else if ($status === 'completed') {
            $where .= " AND x.kind = 'appointment' AND x.attended = 1";
        } else if ($status === 'noshow') {
            $where .= " AND x.kind = 'appointment' AND x.attended = 0";
        }
        if ($search !== '') {
            $like = $DB->sql_like('participant.firstname', ':q1', false)
                . ' OR ' . $DB->sql_like('participant.lastname', ':q2', false)
                . ' OR ' . $DB->sql_like('grp.name', ':q3', false)
                . ' OR ' . $DB->sql_like('li.shortname', ':q4', false)
                . ' OR ' . $DB->sql_like('li.name', ':q5', false);
            $where .= " AND ($like)";
            foreach (range(1, 5) as $i) {
                $params['q' . $i] = '%' . $DB->sql_like_escape($search) . '%';
            }
        }

        $select = "SELECT x.rowkey, x.*, li.id AS labitemrowid, li.shortname AS labshortname, li.name AS labname,
                          li.grademax AS labgrademax, li.assignmentcmid, li.reportreadiness,
                          participant.firstname AS pfirstname, participant.lastname AS plastname,
                          grp.name AS groupname, teacher.firstname AS tfirstname, teacher.lastname AS tlastname";
        $total = (int)$DB->count_records_sql('SELECT COUNT(1)' . $base . $where, $params);
        $rows = $DB->get_records_sql($select . $base . $where . ' ORDER BY x.starttime ASC, x.rowkey ASC',
            $params, $page * $perpage, $perpage);

        $fallbackteachers = [];
        $pageslotids = array_values(array_unique(array_map(static fn($row): int => (int)$row->slotid, $rows)));
        if ($pageslotids) {
            [$slotsql, $slotparams] = $DB->get_in_or_equal($pageslotids, SQL_PARAMS_NAMED, 'defslot');
            $trainerrows = $DB->get_records_sql(
                "SELECT st.id, st.slotid, u.id AS userid, u.firstname, u.lastname
                   FROM {labdefence_slot_trainer} st
                   JOIN {user} u ON u.id = st.trainerid
                  WHERE st.slotid {$slotsql}
               ORDER BY st.slotid, u.lastname, u.firstname, u.id", $slotparams);
            foreach ($trainerrows as $trainerrow) {
                $fallbackteachers[(int)$trainerrow->slotid][] = fullname((object)[
                    'id' => (int)$trainerrow->userid,
                    'firstname' => $trainerrow->firstname,
                    'lastname' => $trainerrow->lastname,
                ], true);
            }
        }

        $items = [];
        foreach ($rows as $row) {
            $isqueue = $row->kind === 'queue';
            if ($isqueue) {
                $statuskey = 'queue';
            } else if ($row->attended === null) {
                $statuskey = 'booked';
            } else if ((int)$row->attended === 0) {
                $statuskey = 'noshow';
            } else {
                $statuskey = 'completed';
            }
            $participant = !empty($row->groupid)
                ? format_string((string)$row->groupname)
                : fullname((object)['firstname' => $row->pfirstname, 'lastname' => $row->plastname]);
            if (!empty($row->teacherid)) {
                $teacher = fullname((object)['firstname' => $row->tfirstname, 'lastname' => $row->tlastname]);
            } else {
                $slotteachers = $fallbackteachers[(int)$row->slotid] ?? [];
                $teacher = count($slotteachers) === 1
                    ? reset($slotteachers) : get_string('scheduleunassignedlane', 'labdefence');
            }
            $statusclass = [
                'booked' => 'info',
                'queue' => 'warning',
                'completed' => 'success',
                'noshow' => 'caution',
            ][$statuskey] ?? 'neutral';
            $labclass = 'lab-' . (((max(1, (int)$row->labitemid) - 1) % 6) + 1);
            $meetingurl = trim((string)($row->locationlink ?? ''));
            $grademax = $row->labgrademax === null ? null : (float)$row->labgrademax;
            $rowcangrade = $cangrade && !$isqueue && $grademax !== null;
            $displaygrade = $row->grade === null ? '—' : format_float((float)$row->grade, 2, true, true);
            $grademaxdisplay = $grademax === null ? '' : rtrim(rtrim(number_format($grademax, 5, '.', ''), '0'), '.');
            $gradeactionlabel = $row->grade === null ? get_string('scheduleevaluate', 'labdefence')
                : $displaygrade . ($grademaxdisplay !== '' ? ' / ' . $grademaxdisplay : '');
            $report = [
                'linked' => false, 'statuslabel' => '', 'gradelabel' => '', 'variantlabel' => '',
                'variantname' => '', 'currentvariantlabel' => '', 'hascurrentvariantchange' => false,
                'reporturl' => '', 'hasreporturl' => false,
            ];
            if (!$isqueue && !empty($row->labitemid)) {
                $labrecord = (object)[
                    'id' => (int)$row->labitemid,
                    'assignmentcmid' => !empty($row->assignmentcmid) ? (int)$row->assignmentcmid : null,
                    'reportreadiness' => (int)($row->reportreadiness ?? 0),
                ];
                $report = lab_report_readiness_service::details(
                    $labdefence,
                    $labrecord,
                    !empty($row->groupid) ? null : (int)$row->userid,
                    !empty($row->groupid) ? (int)$row->groupid : null,
                    !empty($row->labvariantid) ? (int)$row->labvariantid : null
                );
            }
            $items[] = [
                'appointmentid' => $isqueue ? 0 : (int)$row->sourceid,
                'date' => userdate((int)$row->starttime, '%d.%m.%Y'),
                'time' => userdate((int)$row->starttime, '%H:%M') . '–' . userdate((int)$row->starttime + (int)$row->duration, '%H:%M'),
                'teacher' => $teacher,
                'participant' => $participant,
                'lab' => format_string((string)($row->labshortname ?: $row->labname ?: '—')),
                'labclass' => $labclass,
                'status' => get_string('labdefencestatus' . $statuskey, 'labdefence'),
                'statuskey' => $statuskey,
                'statusclass' => $statusclass,
                'grade' => $displaygrade,
                'cangrade' => $rowcangrade,
                'gradelabel' => $row->grade === null ? get_string('scheduleevaluate', 'labdefence') : get_string('labgradeedit', 'labdefence'),
                'gradeactionlabel' => $gradeactionlabel,
                'grademax' => $grademaxdisplay,
                'graderaw' => $row->grade === null ? '' : rtrim(rtrim(number_format((float)$row->grade, 5, '.', ''), '0'), '.'),
                'feedback' => (string)($row->feedback ?? ''),
                'labshortname' => format_string((string)($row->labshortname ?? '')),
                'labname' => format_string((string)($row->labname ?? '')),
                'reportstatus' => (string)($report['statuslabel'] ?? ''),
                'reportgrade' => (string)($report['gradelabel'] ?? ''),
                'labvariantlabel' => (string)($report['variantlabel'] ?? ''),
                'haslabvariant' => trim((string)($report['variantlabel'] ?? '')) !== '',
                'labvariantname' => (string)($report['variantname'] ?? ''),
                'currentvariantlabel' => (string)($report['currentvariantlabel'] ?? ''),
                'hasvariantchange' => !empty($report['hascurrentvariantchange']),
                'reporturl' => (string)($report['reporturl'] ?? ''),
                'hasreporturl' => !empty($report['hasreporturl']),
                'place' => $meetingurl !== '' ? get_string('labmeetinglink', 'labdefence') :
                    (trim((string)$row->location) !== '' ? format_string($row->location) : '—'),
                'placeurl' => $meetingurl,
                'hasplaceurl' => $meetingurl !== '',
            ];
        }

        $teachers = $DB->get_records_sql(
            "SELECT DISTINCT u.id, u.firstname, u.lastname
               FROM {labdefence_slot_trainer} st
               JOIN {labdefence_slots} s ON s.id = st.slotid
               JOIN {user} u ON u.id = st.trainerid
              WHERE s.labdefenceid = :labdefenceid
           ORDER BY u.lastname, u.firstname, u.id", ['labdefenceid' => (int)$labdefence->id]);
        $teacheroptions = [];
        if ($canalllanes) {
            $teacheroptions[] = ['id' => 0, 'name' => get_string('all'), 'selected' => $teacherid === 0];
            foreach ($teachers as $teacherrow) {
                $teacheroptions[] = ['id' => (int)$teacherrow->id, 'name' => fullname($teacherrow),
                    'selected' => (int)$teacherrow->id === $teacherid];
            }
        }
        $laboptions = [['id' => 0, 'name' => get_string('all'), 'selected' => $labitemid === 0]];
        foreach (labitem_manager::get_all((int)$labdefence->id, false) as $lab) {
            $laboptions[] = ['id' => (int)$lab->id, 'name' => format_string($lab->shortname),
                'selected' => (int)$lab->id === $labitemid];
        }
        $statusoptions = [];
        foreach (['' => get_string('all'), 'booked' => get_string('labdefencestatusbooked', 'labdefence'),
                     'completed' => get_string('labdefencestatuscompleted', 'labdefence'),
                     'noshow' => get_string('labdefencestatusnoshow', 'labdefence')] as $value => $label) {
            $statusoptions[] = ['value' => $value, 'label' => $label, 'selected' => $value === $status];
        }
        $perpageoptions = [];
        foreach ([25, 50, 100] as $value) {
            $perpageoptions[] = ['value' => $value, 'selected' => $value === $perpage];
        }

        $pageurl = new \moodle_url('/mod/labdefence/view.php', [
            'id' => $cmid, 'mode' => LABDEFENCE_TAB_APPOINTMENTS_VIEW, 'datefrom' => $datefrom, 'dateto' => $dateto,
            'teacherid' => $teacherid, 'labitemid' => $labitemid, 'defencestatus' => $status, 'q' => $search,
            'perpage' => $perpage,
        ]);
        $myurl = (new \moodle_url('/mod/labdefence/view.php', [
            'id' => $cmid,
            'mode' => LABDEFENCE_TAB_APPOINTMENTS_VIEW,
            'teacherid' => (int)$USER->id,
        ]))->out(false);
        $allurl = (new \moodle_url('/mod/labdefence/view.php', [
            'id' => $cmid,
            'mode' => LABDEFENCE_TAB_APPOINTMENTS_VIEW,
            'teacherid' => 0,
        ]))->out(false);
        $todayvalue = (new \DateTimeImmutable('now', $tz))->format('Y-m-d');
        $todayurl = (new \moodle_url('/mod/labdefence/view.php', [
            'id' => $cmid,
            'mode' => LABDEFENCE_TAB_APPOINTMENTS_VIEW,
            'teacherid' => $canalllanes ? $teacherid : (int)$USER->id,
            'datefrom' => $todayvalue,
            'dateto' => $todayvalue,
        ]))->out(false);
        $tomorrowvalue = (new \DateTimeImmutable('tomorrow', $tz))->format('Y-m-d');
        $tomorrowurl = (new \moodle_url('/mod/labdefence/view.php', [
            'id' => $cmid,
            'mode' => LABDEFENCE_TAB_APPOINTMENTS_VIEW,
            'teacherid' => $canalllanes ? $teacherid : (int)$USER->id,
            'datefrom' => $tomorrowvalue,
            'dateto' => $tomorrowvalue,
        ]))->out(false);
        $weekstart = (new \DateTimeImmutable('today', $tz))->modify('monday this week')->format('Y-m-d');
        $weekend = (new \DateTimeImmutable($weekstart . ' 00:00:00', $tz))->modify('+6 days')->format('Y-m-d');
        $weekurl = (new \moodle_url('/mod/labdefence/view.php', [
            'id' => $cmid,
            'mode' => LABDEFENCE_TAB_APPOINTMENTS_VIEW,
            'teacherid' => $canalllanes ? $teacherid : (int)$USER->id,
            'datefrom' => $weekstart,
            'dateto' => $weekend,
        ]))->out(false);
        $ungradedurl = (new \moodle_url('/mod/labdefence/view.php', [
            'id' => $cmid,
            'mode' => LABDEFENCE_TAB_APPOINTMENTS_VIEW,
            'teacherid' => $canalllanes ? $teacherid : (int)$USER->id,
            'defencestatus' => 'booked',
        ]))->out(false);
        $gradedurl = (new \moodle_url('/mod/labdefence/view.php', [
            'id' => $cmid,
            'mode' => LABDEFENCE_TAB_APPOINTMENTS_VIEW,
            'teacherid' => $canalllanes ? $teacherid : (int)$USER->id,
            'defencestatus' => 'completed',
        ]))->out(false);

        return [
            'cmid' => $cmid,
            'canalllanes' => $canalllanes,
            'cangrade' => $cangrade,
            'cancreateschedule' => $cancreateschedule,
            'createscheduleurl' => (new \moodle_url('/mod/labdefence/schedule.php', [
                'id' => $cmid, 'view' => 'builder',
            ]))->out(false),
            'showteachercolumn' => $canalllanes,
            'summarytoday' => $summarytoday,
            'summaryungraded' => $summaryungraded,
            'summarygraded' => $summarygraded,
            'emptycolspan' => 7 + ($canalllanes ? 1 : 0),
            'todayurl' => $todayurl,
            'tomorrowurl' => $tomorrowurl,
            'weekurl' => $weekurl,
            'ungradedurl' => $ungradedurl,
            'gradedurl' => $gradedurl,
            'myteacherurl' => $myurl,
            'allteacherurl' => $allurl,
            'myteacherselected' => $teacherid === (int)$USER->id,
            'allteacherselected' => $teacherid === 0,
            'datefrom' => $datefrom,
            'dateto' => $dateto,
            'q' => $search,
            'teachers' => $teacheroptions,
            'labs' => $laboptions,
            'statuses' => $statusoptions,
            'perpages' => $perpageoptions,
            'rows' => $items,
            'hasrows' => !empty($items),
            'total' => $total,
            'pagingbar' => $OUTPUT->paging_bar($total, $page, $perpage, $pageurl),
            'clearurl' => (new \moodle_url('/mod/labdefence/view.php', [
                'id' => $cmid, 'mode' => LABDEFENCE_TAB_APPOINTMENTS_VIEW,
            ]))->out(false),
        ];
    }
}
