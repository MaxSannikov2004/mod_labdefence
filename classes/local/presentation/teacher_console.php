<?php
namespace mod_labdefence\local\presentation;

defined('MOODLE_INTERNAL') || die();

use mod_labdefence\local\lab_report_readiness_service;

/** Privacy-filtered read model for the Lab Defence teacher console. */
class teacher_console {
    public static function build(\stdClass $instance, int $userid): array {
        global $DB;

        $labdefence = $instance->labdefence;
        $tz = \core_date::get_user_timezone_object();
        $requested = optional_param('defencedate', '', PARAM_RAW_TRIMMED);
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $requested)) {
            $requested = (new \DateTimeImmutable('today', $tz))->format('Y-m-d');
        }
        try {
            $day = new \DateTimeImmutable($requested . ' 00:00:00', $tz);
        } catch (\Throwable $e) {
            $day = new \DateTimeImmutable('today', $tz);
        }
        $dayend = $day->modify('+1 day');
        $lanecondition = "(a.teacherapplicantid = :trainerid
             OR (a.teacherapplicantid IS NULL
                 AND (SELECT COUNT(1) FROM {labdefence_slot_trainer} sc WHERE sc.slotid = s.id) = 1
                 AND EXISTS (SELECT 1 FROM {labdefence_slot_trainer} st
                              WHERE st.slotid = s.id AND st.trainerid = :trainerid2)))";
        $params = [
            'labdefenceid' => (int)$labdefence->id,
            'daystart' => $day->getTimestamp(),
            'dayend' => $dayend->getTimestamp(),
            'trainerid' => $userid,
            'trainerid2' => $userid,
        ];
        $rows = $DB->get_records_sql(
            "SELECT a.id AS appointmentid, a.slotid, a.userid, a.groupid, a.teacherapplicantid,
                    a.grade, a.feedback, a.labvariantid, s.starttime, s.duration, s.location, s.locationlink,
                    li.id AS labitemid, li.shortname AS labshortname, li.name AS labname, li.grademax,
                    li.assignmentcmid, li.reportreadiness,
                    u.firstname, u.lastname, g.name AS groupname
               FROM {labdefence_slot_appointments} a
               JOIN {labdefence_slots} s ON s.id = a.slotid
               JOIN {labdefence_labitems} li ON li.id = a.labitemid
               JOIN {user} u ON u.id = a.userid
          LEFT JOIN {groups} g ON g.id = a.groupid
              WHERE s.labdefenceid = :labdefenceid
                AND s.starttime >= :daystart AND s.starttime < :dayend
                AND a.attended IS NULL AND {$lanecondition}
           ORDER BY s.starttime ASC, s.id ASC, a.id ASC",
            $params
        );

        $appointments = [];
        $seen = [];
        foreach ($rows as $row) {
            $logicalkey = !empty($row->groupid)
                ? ((int)$row->slotid . ':g:' . (int)$row->groupid . ':' . (int)$row->labitemid)
                : ((int)$row->slotid . ':u:' . (int)$row->userid . ':' . (int)$row->labitemid);
            if (isset($seen[$logicalkey])) {
                continue;
            }
            $seen[$logicalkey] = true;
            $max = (float)$row->grademax;
            $quick = [];
            if ($max <= 10.0) {
                for ($grade = 0; $grade <= (int)floor($max); $grade++) {
                    $quick[] = ['value' => (string)$grade, 'label' => (string)$grade];
                }
                if (abs($max - floor($max)) > 0.00001) {
                    $quick[] = ['value' => self::number($max), 'label' => self::number($max)];
                }
            }
            $participant = !empty($row->groupid)
                ? format_string((string)$row->groupname)
                : fullname((object)['id' => (int)$row->userid, 'firstname' => $row->firstname,
                    'lastname' => $row->lastname], true);
            $report = lab_report_readiness_service::details($labdefence, $row,
                !empty($row->groupid) ? null : (int)$row->userid,
                !empty($row->groupid) ? (int)$row->groupid : null,
                !empty($row->labvariantid) ? (int)$row->labvariantid : null);
            $appointments[] = [
                'appointmentid' => (int)$row->appointmentid,
                'slotid' => (int)$row->slotid,
                'time' => userdate((int)$row->starttime, '%H:%M'),
                'endtime' => userdate((int)$row->starttime + (int)$row->duration, '%H:%M'),
                'displaydate' => userdate((int)$row->starttime, '%d.%m.%Y'),
                'displaytime' => userdate((int)$row->starttime, '%H:%M') . '–'
                    . userdate((int)$row->starttime + (int)$row->duration, '%H:%M'),
                'participant' => $participant,
                'isgroup' => !empty($row->groupid),
                'labname' => format_string((string)$row->labname),
                'labshortname' => format_string((string)$row->labshortname),
                'labclass' => 'lab-' . (((max(1, (int)$row->labitemid) - 1) % 6) + 1),
                'grademax' => self::number($max),
                'grade' => $row->grade === null ? '' : self::number((float)$row->grade),
                'feedback' => (string)($row->feedback ?? ''),
                'meetingurl' => trim((string)($row->locationlink ?? '')),
                'hasmeeting' => trim((string)($row->locationlink ?? '')) !== '',
                'meetinglabel' => trim((string)($row->locationlink ?? '')) !== ''
                    ? get_string('labmeetinglink', 'labdefence')
                    : (trim((string)($row->location ?? '')) !== '' ? format_string((string)$row->location) : ''),
                'haslocation' => trim((string)($row->location ?? '')) !== '' && trim((string)($row->locationlink ?? '')) === '',
                'gradeurl' => (new \moodle_url('/mod/labdefence/slots_eval.php', [
                    'id' => (int)$instance->cm->id, 'slot' => (int)$row->slotid,
                ]))->out(false),
                'quickgrades' => $quick,
                'hasreport' => !empty($report['linked']),
                'reportstatus' => (string)($report['statuslabel'] ?? ''),
                'reportgrade' => (string)($report['gradelabel'] ?? ''),
                'labvariantlabel' => (string)($report['variantlabel'] ?? ''),
                'haslabvariant' => trim((string)($report['variantlabel'] ?? '')) !== '',
                'labvariantname' => (string)($report['variantname'] ?? ''),
                'currentvariantlabel' => (string)($report['currentvariantlabel'] ?? ''),
                'hasvariantchange' => !empty($report['hascurrentvariantchange']),
                'reporturl' => (string)($report['reporturl'] ?? ''),
                'hasreporturl' => !empty($report['hasreporturl']),
            ];
        }

        $baseurl = ['id' => (int)$instance->cm->id, 'mode' => LABDEFENCE_TAB_APPOINTMENTS_VIEW];
        $today = new \DateTimeImmutable('today', $tz);
        $next = null;
        if (!$appointments) {
            $nextrow = $DB->get_record_sql(
                "SELECT a.id, s.starttime
                   FROM {labdefence_slot_appointments} a
                   JOIN {labdefence_slots} s ON s.id = a.slotid
                  WHERE s.labdefenceid = :nextlabdefenceid AND s.starttime >= :aftertime
                    AND a.attended IS NULL
                    AND (a.teacherapplicantid = :nexttrainerid
                         OR (a.teacherapplicantid IS NULL
                             AND (SELECT COUNT(1) FROM {labdefence_slot_trainer} sc WHERE sc.slotid = s.id) = 1
                             AND EXISTS (SELECT 1 FROM {labdefence_slot_trainer} st
                                          WHERE st.slotid = s.id AND st.trainerid = :nexttrainerid2)))
               ORDER BY s.starttime ASC, a.id ASC",
                ['nextlabdefenceid' => (int)$labdefence->id, 'aftertime' => $dayend->getTimestamp(),
                    'nexttrainerid' => $userid, 'nexttrainerid2' => $userid], IGNORE_MULTIPLE
            );
            if ($nextrow) {
                $nextdate = userdate((int)$nextrow->starttime, '%Y-%m-%d');
                $next = [
                    'label' => userdate((int)$nextrow->starttime, '%d.%m.%Y, %H:%M'),
                    'url' => (new \moodle_url('/mod/labdefence/view.php', $baseurl + ['defencedate' => $nextdate]))->out(false),
                ];
            }
        }

        return [
            'cmid' => (int)$instance->cm->id,
            'date' => userdate($day->getTimestamp(), '%A, %d.%m.%Y'),
            'appointments' => $appointments,
            'hasappointments' => !empty($appointments),
            'prevurl' => (new \moodle_url('/mod/labdefence/view.php', $baseurl + ['defencedate' => $day->modify('-1 day')->format('Y-m-d')]))->out(false),
            'todayurl' => (new \moodle_url('/mod/labdefence/view.php', $baseurl + ['defencedate' => $today->format('Y-m-d')]))->out(false),
            'nexturl' => (new \moodle_url('/mod/labdefence/view.php', $baseurl + ['defencedate' => $day->modify('+1 day')->format('Y-m-d')]))->out(false),
            'nextappointment' => $next,
            'scheduleurl' => (new \moodle_url('/mod/labdefence/schedule.php', [
                'id' => (int)$instance->cm->id,
                'view' => 'day',
                'date' => $day->format('Y-m-d'),
            ]))->out(false),
        ];
    }

    private static function number(float $value): string {
        return rtrim(rtrim(number_format($value, 5, '.', ''), '0'), '.');
    }
}
