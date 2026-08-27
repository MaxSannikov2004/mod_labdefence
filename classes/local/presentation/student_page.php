<?php
namespace mod_labdefence\local\presentation;

defined('MOODLE_INTERNAL') || die();

use mod_labdefence\local\lab_report_readiness_service;
use mod_labdefence\local\labitem_manager;

/**
 * Privacy-filtered read model for the Lab Defence student workspace.
 *
 * All availability flags are derived from the same server-side policy helpers
 * that guard writes. The browser never receives participant identities or a
 * protected meeting URL before the booking belongs to the current subject.
 */
class student_page {
    /** Build the student page DTO. */
    public static function build(\stdClass $instance): array {
        global $DB, $USER;

        $labdefence = $instance->labdefence;
        $cm = $instance->cm;
        $context = $instance->context;
        $userid = (int)$USER->id;
        $groupid = 0;
        if ((int)$labdefence->isgrouplabdefence === LABDEFENCE_GROUPMODE_EXISTINGGROUPS) {
            $group = labdefence_fetch_user_group($userid, (int)$labdefence->id);
            $groupid = $group ? (int)$group->id : 0;
        }

        $bookings = self::active_bookings($labdefence, $userid, $groupid);
        $activebylab = [];
        foreach ($bookings as $booking) {
            $activebylab[(int)$booking['labitemid']] = $booking;
        }

        $requestedlabid = optional_param('labitemid', 0, PARAM_INT);
        $sourceappointmentid = optional_param('sourceappointmentid', 0, PARAM_INT);
        $requestedweekoffset = optional_param('weekoffset', -1, PARAM_INT);
        $weekoffset = $requestedweekoffset < 0 ? 0 : max(0, min(5, $requestedweekoffset));
        $sourceslotid = 0;
        $reregisterlabid = 0;
        if ($sourceappointmentid > 0) {
            foreach ($bookings as $booking) {
                if ($booking['kind'] === 'appointment' && (int)$booking['appointmentid'] === $sourceappointmentid) {
                    $sourceslotid = (int)$booking['slotid'];
                    $reregisterlabid = (int)$booking['labitemid'];
                    break;
                }
            }
            if (!$sourceslotid) {
                $sourceappointmentid = 0;
            }
        }

        $labrecords = labitem_manager::get_all((int)$labdefence->id, false);
        $labs = [];
        $firstavailable = 0;
        foreach ($labrecords as $lab) {
            $labid = (int)$lab->id;
            $graded = labdefence_labdefence_has_graded_lab((int)$labdefence->id, $labid,
                $groupid ? null : $userid, $groupid ?: null);
            $reopened = $graded && labdefence_labdefence_is_reopened((int)$labdefence->id, $labid,
                $groupid ? null : $userid, $groupid ?: null);
            $completed = $graded && !$reopened;
            $active = $activebylab[$labid] ?? null;
            $readiness = lab_report_readiness_service::check($labdefence, $lab, $groupid ? null : $userid, $groupid ?: null);

            if ($active) {
                $state = 'active';
            } else if ($completed) {
                $state = 'completed';
            } else if (empty($lab->enabled)) {
                $state = 'blockeddisabled';
            } else if (!$readiness['ok']) {
                if ($readiness['reason'] === 'labassignmentmissing') {
                    $state = 'blockedassignmentmissing';
                } else {
                    $state = $readiness['reason'] === 'labreportnotgraded'
                        ? 'blockedreportnotgraded' : 'blockedreportnotsubmitted';
                }
            } else {
                $state = 'available';
                if (!$firstavailable) {
                    $firstavailable = $labid;
                }
            }
            $selectable = in_array($state, ['available', 'active'], true);
            $labs[] = [
                'id' => $labid,
                'shortname' => format_string($lab->shortname),
                'name' => format_string($lab->name),
                'grademax' => (float)$lab->grademax,
                'state' => $state,
                'stateclass' => self::lab_state_class($state),
                'statelabel' => get_string('labstudentstate' . $state, 'labdefence'),
                'selectable' => $selectable,
                'selected' => false,
                'selecturl' => (new \moodle_url('/mod/labdefence/view.php', [
                    'id' => (int)$cm->id,
                    'mode' => LABDEFENCE_TAB_STUDENT_VIEW,
                    'labitemid' => $labid,
                    'weekoffset' => $weekoffset,
                ]))->out(false),
            ];
        }

        $selectedlabid = $reregisterlabid ?: $requestedlabid;
        $validselected = false;
        foreach ($labrecords as $labrecord) {
            if ((int)$labrecord->id === $selectedlabid) {
                $validselected = true;
                break;
            }
        }
        if (!$selectedlabid || !$validselected) {
            $selectedlabid = $firstavailable;
            if (!$selectedlabid && $bookings) {
                $selectedlabid = (int)reset($bookings)['labitemid'];
            }
        }
        // Selecting a lab that already has an active appointment keeps its availability visible.
        // Other eligible times become explicit reregister targets instead of disappearing.
        if ($sourceappointmentid === 0 && $selectedlabid > 0 && !empty($activebylab[$selectedlabid])
                && ($activebylab[$selectedlabid]['kind'] ?? '') === 'appointment') {
            $sourceappointmentid = (int)$activebylab[$selectedlabid]['appointmentid'];
            $sourceslotid = (int)$activebylab[$selectedlabid]['slotid'];
            $reregisterlabid = $selectedlabid;
        }

        $selectedlabname = '';
        foreach ($labs as &$labdto) {
            $labdto['selected'] = (int)$labdto['id'] === $selectedlabid;
            if ($labdto['selected']) {
                $selectedlabname = $labdto['name'];
            }
        }
        unset($labdto);

        $availabledates = self::calendar_available_dates($labdefence, $userid, $groupid, $selectedlabid, $sourceslotid);
        if ($requestedweekoffset < 0) {
            $weekoffset = self::initial_week_offset($availabledates, $bookings);
        }
        // Keep lab-switch links on the currently visible Monday–Sunday week.
        foreach ($labs as &$labdto) {
            $labdto['selecturl'] = (new \moodle_url('/mod/labdefence/view.php', [
                'id' => (int)$cm->id,
                'mode' => LABDEFENCE_TAB_STUDENT_VIEW,
                'labitemid' => (int)$labdto['id'],
                'weekoffset' => $weekoffset,
            ]))->out(false);
        }
        unset($labdto);
        $availability = self::availability($labdefence, $cm, $context, $userid, $groupid, $selectedlabid,
            $weekoffset, $sourceslotid);
        $minicalendar = self::mini_calendar($cm, $selectedlabid, $sourceappointmentid, $weekoffset,
            $bookings, $availabledates);
        $nearestweekoffset = self::nearest_available_week_offset($availabledates, $weekoffset);
        $nearestavailableurl = '';
        if ($nearestweekoffset !== null && $nearestweekoffset !== $weekoffset) {
            $nearestparams = [
                'id' => (int)$cm->id,
                'mode' => LABDEFENCE_TAB_STUDENT_VIEW,
                'labitemid' => $selectedlabid,
                'weekoffset' => $nearestweekoffset,
            ];
            if ($sourceappointmentid > 0) {
                $nearestparams['sourceappointmentid'] = $sourceappointmentid;
            }
            $nearestavailableurl = (new \moodle_url('/mod/labdefence/view.php', $nearestparams))->out(false);
        }

        foreach ($bookings as &$booking) {
            if ($booking['kind'] === 'appointment') {
                $booking['reregisterurl'] = (new \moodle_url('/mod/labdefence/view.php', [
                    'id' => (int)$cm->id,
                    'mode' => LABDEFENCE_TAB_STUDENT_VIEW,
                    'labitemid' => (int)$booking['labitemid'],
                    'sourceappointmentid' => (int)$booking['appointmentid'],
                    'weekoffset' => $weekoffset,
                ]))->out(false);
            }
        }
        unset($booking);

        return [
            'cmid' => (int)$cm->id,
            'labdefenceid' => (int)$labdefence->id,
            'groupmode' => $groupid > 0,
            'grouplabel' => $groupid > 0 ? get_string('labstudentgroup', 'labdefence', format_string((string)groups_get_group_name($groupid))) : '',
            'hasbookings' => !empty($bookings),
            'bookings' => array_values($bookings),
            'selectedlabid' => $selectedlabid,
            'selectedlabname' => $selectedlabname,
            'reregisterappointmentid' => $sourceappointmentid,
            'reregisterslotid' => $sourceslotid,
            'isreregister' => $sourceappointmentid > 0,
            'labs' => $labs,
            'agenda' => $availability['agenda'],
            'matrixdates' => $availability['matrixdates'],
            'matrixrows' => $availability['matrixrows'],
            'matrixcompactrows' => $availability['matrixcompactrows'],
            'availabilityteachers' => $availability['teachers'],
            'hasavailabilityteachers' => !empty($availability['teachers']),
            'hasmatrix' => !empty($availability['matrixrows']),
            'hasavailability' => $availability['hasavailability'],
            'weeklabel' => $availability['weeklabel'],
            'prevweekurl' => $availability['prevweekurl'],
            'hasprevweek' => $weekoffset > 0,
            'nextweekurl' => $availability['nextweekurl'],
            'hasnextweek' => $weekoffset < 5,
            'weekoffset' => $weekoffset,
            'minicalendarlabel' => $minicalendar['label'],
            'minicalendarweekdays' => $minicalendar['weekdays'],
            'minicalendardays' => $minicalendar['days'],
            'hasnearestavailableweek' => $nearestavailableurl !== '',
            'nearestavailableurl' => $nearestavailableurl,
            'sesskey' => sesskey(),
            'actionurl' => (new \moodle_url('/mod/labdefence/view_action.php'))->out(false),
        ];
    }

    /** Return all active logical appointments for the current subject. */
    private static function active_bookings(\stdClass $labdefence, int $userid, int $groupid): array {
        global $DB;

        $subjectsql = $groupid ? 'a.groupid = :subjectid' : 'a.userid = :subjectid';
        $rows = $DB->get_records_sql(
            "SELECT a.id, a.slotid, a.labitemid, a.teacherapplicantid,
                    s.starttime, s.duration, s.location, s.locationlink, s.teachervisible, li.name AS labname
               FROM {labdefence_slot_appointments} a
               JOIN {labdefence_slots} s ON s.id = a.slotid
          LEFT JOIN {labdefence_labitems} li ON li.id = a.labitemid
              WHERE s.labdefenceid = :labdefenceid AND {$subjectsql} AND a.attended IS NULL
           ORDER BY s.starttime ASC, a.id ASC",
            ['labdefenceid' => (int)$labdefence->id, 'subjectid' => $groupid ?: $userid]
        );
        $result = [];
        $seen = [];
        foreach ($rows as $row) {
            $key = 'a:' . (int)$row->slotid . ':' . (int)$row->labitemid . ':' . ($groupid ?: (int)$row->id);
            if ($groupid && isset($seen[$key])) {
                continue;
            }
            $seen[$key] = true;
            $teacher = !empty($row->teachervisible)
                ? self::teacher_name((int)$row->teacherapplicantid, (int)$row->slotid) : '';
            $result[] = [
                'kind' => 'appointment',
                'appointmentid' => (int)$row->id,
                'slotid' => (int)$row->slotid,
                'labitemid' => (int)$row->labitemid,
                'labname' => format_string((string)($row->labname ?? '')),
                'when' => self::when_label((int)$row->starttime, (int)$row->duration),
                'sorttime' => (int)$row->starttime,
                'teacher' => $teacher,
                'location' => trim((string)$row->location),
                'meetingurl' => trim((string)$row->locationlink),
                'statuslabel' => get_string('labstudentbooked', 'labdefence'),
                'action' => 'unregister',
                'canceltext' => get_string('unregister', 'labdefence'),
                'isappointment' => true,
            ];
        }

        usort($result, static function(array $a, array $b): int {
            return ($a['sorttime'] <=> $b['sorttime']) ?: (($a['labitemid'] ?? 0) <=> ($b['labitemid'] ?? 0));
        });
        return $result;
    }

    /** Build one authoritative seven-day slice from the bounded 42-day availability window. */
    private static function availability(\stdClass $labdefence, \stdClass $cm, \context_module $context,
            int $userid, int $groupid, int $labitemid, int $weekoffset, int $sourceslotid): array {
        global $DB;

        $empty = [
            'agenda' => [], 'matrixdates' => [], 'matrixrows' => [], 'matrixcompactrows' => [],
            'teachers' => [], 'hasavailability' => false,
            'weeklabel' => '', 'prevweekurl' => '', 'nextweekurl' => '',
        ];
        if (!$labitemid) {
            return $empty;
        }
        $labitem = labitem_manager::get((int)$labdefence->id, $labitemid, false);
        if (!$labitem) {
            return $empty;
        }
        $lablabels = [];
        foreach (labitem_manager::get_all((int)$labdefence->id, false) as $item) {
            $lablabels[(int)$item->id] = format_string((string)($item->shortname ?: $item->name));
        }

        $base = labdefence_labdefence_validate_booking($labdefence, $labitemid, $groupid ? null : $userid,
            $groupid ?: null, null, $sourceslotid);
        if (!$base['ok']) {
            return self::week_shell($cm, $weekoffset, $empty);
        }

        [$from, $to] = self::week_bounds($weekoffset);
        $slots = $DB->get_records_select('labdefence_slots',
            'labdefenceid = :labdefenceid AND starttime >= :fromtime AND starttime < :totime',
            ['labdefenceid' => (int)$labdefence->id, 'fromtime' => $from, 'totime' => $to],
            'starttime ASC, id ASC');
        if (!$slots) {
            return self::week_shell($cm, $weekoffset, $empty);
        }
        // Preload the subject's active appointments once for the visible week. Calling
        // labdefence_labdefence_find_time_conflict() for every slot caused a classic N+1
        // on dense 5/10/15-minute schedules.
        $subjectconflicts = self::subject_active_conflicts(
            $labdefence, $userid, $groupid, $from, $to, $sourceslotid
        );
        $slotids = array_map('intval', array_keys($slots));
        [$insql, $inparams] = $DB->get_in_or_equal($slotids, SQL_PARAMS_NAMED, 'studentavail');

        $trainerrows = $DB->get_records_sql(
            "SELECT t.id, t.slotid, t.trainerid, u.firstname, u.lastname
               FROM {labdefence_slot_trainer} t
               JOIN {user} u ON u.id = t.trainerid
              WHERE t.slotid {$insql}
           ORDER BY t.slotid, u.lastname, u.firstname, u.id", $inparams);
        $trainers = [];
        foreach ($trainerrows as $row) {
            $trainers[(int)$row->slotid][] = [
                'id' => (int)$row->trainerid,
                'name' => fullname((object)['id' => (int)$row->trainerid, 'firstname' => $row->firstname,
                    'lastname' => $row->lastname], true),
            ];
        }

        $occupied = [];
        if ((int)$labdefence->isgrouplabdefence === LABDEFENCE_GROUPMODE_EXISTINGGROUPS) {
            $rows = $DB->get_records_sql("SELECT slotid, COUNT(DISTINCT groupid) c
                                            FROM {labdefence_slot_appointments}
                                           WHERE slotid {$insql} GROUP BY slotid", $inparams);
        } else {
            $rows = $DB->get_records_sql("SELECT slotid, COUNT(id) c
                                            FROM {labdefence_slot_appointments}
                                           WHERE slotid {$insql} GROUP BY slotid", $inparams);
        }
        foreach ($rows as $row) {
            $occupied[(int)$row->slotid] = (int)$row->c;
        }
        $mentorused = [];
        $mentorcount = (int)$labdefence->isgrouplabdefence === LABDEFENCE_GROUPMODE_EXISTINGGROUPS
            ? 'COUNT(DISTINCT groupid)' : 'COUNT(id)';
        $rows = $DB->get_records_sql("SELECT CONCAT(slotid, '-', teacherapplicantid) id, slotid, teacherapplicantid,
                                             {$mentorcount} c
                                        FROM {labdefence_slot_appointments}
                                       WHERE slotid {$insql} AND teacherapplicantid IS NOT NULL
                                    GROUP BY slotid, teacherapplicantid", $inparams);
        foreach ($rows as $row) {
            $mentorused[(int)$row->slotid][(int)$row->teacherapplicantid] = (int)$row->c;
        }

        $intervals = [];
        foreach ($slots as $slot) {
            $hardreason = labdefence_labdefence_slot_hard_rule_reason($labdefence, $slot,
                $groupid ? null : $userid, $groupid ?: null, $sourceslotid ? [$sourceslotid] : []);
            if ($hardreason !== null) {
                continue;
            }
            $conflict = self::preloaded_time_conflict(
                $subjectconflicts, (int)$slot->starttime, (int)$slot->duration
            );
            $key = (int)$slot->starttime . ':' . (int)$slot->duration;
            if (!isset($intervals[$key])) {
                $end = (int)$slot->starttime + (int)$slot->duration;
                $intervals[$key] = [
                    'starttime' => (int)$slot->starttime,
                    'duration' => (int)$slot->duration,
                    'datekey' => userdate((int)$slot->starttime, '%Y-%m-%d'),
                    'datelabel' => userdate((int)$slot->starttime, '%A, %d %B'),
                    'daylabel' => userdate((int)$slot->starttime, '%d %B'),
                    'weekdaylabel' => userdate((int)$slot->starttime, '%A'),
                    'timelabel' => userdate((int)$slot->starttime, '%H:%M') . '–' . userdate($end, '%H:%M'),
                    'available' => 0, 'canbook' => false, 'canqueue' => false, 'conflict' => false,
                    'currentappointment' => false, 'conflictlabel' => '', 'options' => [],
                    'intervalkey' => $key,
                ];
            }
            if ($sourceslotid > 0 && $sourceslotid === (int)$slot->id) {
                $intervals[$key]['currentappointment'] = true;
            }
            if ($conflict) {
                $conflictlab = $lablabels[(int)($conflict['labitemid'] ?? 0)] ?? '';
                $intervals[$key]['conflict'] = true;
                $intervals[$key]['conflictlabel'] = (($conflict['kind'] ?? '') === 'appointment' && $conflictlab !== '')
                    ? get_string('labslotbusywithlab', 'labdefence', $conflictlab)
                    : get_string('labslotbusyother', 'labdefence');
                continue;
            }

            $slottrainers = $trainers[(int)$slot->id] ?? [];
            if ((int)($labdefence->labdefenceteacherpolicy ?? LABDEFENCE_LAB_TEACHERS_ALL) === LABDEFENCE_LAB_TEACHERS_GROUP) {
                $slottrainers = array_values(array_filter($slottrainers, static function(array $trainer) use ($labdefence, $userid, $groupid): bool {
                    return labdefence_labdefence_teacher_allowed($labdefence, (int)$trainer['id'],
                        $groupid ? null : $userid, $groupid ?: null);
                }));
            }
            // R23.8.2 requires an explicit visible concrete teacher. Hidden/no-trainer
            // slots stay unavailable instead of silently falling back to auto assignment.
            if (!$slottrainers || empty($slot->teachervisible)) {
                continue;
            }
            $trainercount = count($slottrainers);
            $capacity = max(1, labdefence_get_effective_slot_capacity($slot, $trainercount));
            $used = $occupied[(int)$slot->id] ?? 0;
            if ($sourceslotid === (int)$slot->id) {
                $used = max(0, $used - 1);
            }
            $remaining = max(0, $capacity - $used);
            $mentorcapacity = max(1, labdefence_get_effective_mentor_capacity($slot, $trainercount));
            $hasfreelane = false;
            foreach ($slottrainers as $trainer) {
                $teacherused = $mentorused[(int)$slot->id][(int)$trainer['id']] ?? 0;
                if ($sourceslotid === (int)$slot->id) {
                    $teacherused = max(0, $teacherused - 1);
                }
                $free = $remaining > 0 && $teacherused < $mentorcapacity;
                $hasfreelane = $hasfreelane || $free;
                if (!empty($slot->teachervisible)) {
                    $intervals[$key]['options'][] = [
                        'slotid' => (int)$slot->id,
                        'teacherid' => (int)$trainer['id'],
                        'teacher' => $trainer['name'],
                        'free' => $free,
                        'location' => self::public_location_label($slot),
                        'starttime' => (int)$slot->starttime,
                        'duration' => (int)$slot->duration,
                        'timelabel' => $intervals[$key]['timelabel'],
                    ];
                }
            }
            if ($hasfreelane) {
                $intervals[$key]['available'] += $remaining;
                $intervals[$key]['canbook'] = true;
            }
        }

        $agenda = [];
        $byday = [];
        foreach ($intervals as &$interval) {
            if (!empty($interval['currentappointment'])) {
                $interval['availablelabel'] = get_string('labslotcurrentbooking', 'labdefence');
                $interval['canbook'] = false;
            } else if ($interval['conflict']) {
                $interval['availablelabel'] = $interval['conflictlabel'];
            } else if ($interval['canbook']) {
                $interval['availablelabel'] = self::places_label((int)$interval['available']);
            } else {
                $interval['availablelabel'] = get_string('labplacesfull', 'labdefence');
            }
            $byday[$interval['datekey']][] = $interval;
        }
        unset($interval);
        $agenda = self::agenda_days($from, $byday);

        // Keep the precise intervals for the list/modal, but aggregate the desktop matrix by
        // visible start time. Parallel slots with different durations must never disappear behind
        // the first matching row. A second 30-minute matrix is the default compact view: slot
        // granularity (5/10/15 minutes) no longer determines the page height.
        foreach ($intervals as &$interval) {
            $freeoptions = array_values(array_filter($interval['options'], static function(array $option): bool {
                return !empty($option['free']);
            }));
            $interval['intervalkeys'] = (string)$interval['intervalkey'];
            $interval['freeoptioncount'] = count($freeoptions);
            $interval['teacherids'] = implode(',', array_values(array_unique(array_map(static function(array $option): int {
                return (int)$option['teacherid'];
            }, $freeoptions))));
            $interval['teachersummary'] = self::teacher_summary($freeoptions);
            $interval['optionlabel'] = count($freeoptions) > 1
                ? get_string('laboptionscount', 'labdefence', count($freeoptions))
                : $interval['availablelabel'];
        }
        unset($interval);

        $teacheroptions = [];
        foreach ($intervals as $interval) {
            foreach ($interval['options'] as $option) {
                $teacherid = (int)($option['teacherid'] ?? 0);
                if ($teacherid > 0 && !isset($teacheroptions[$teacherid])) {
                    $teacheroptions[$teacherid] = [
                        'id' => $teacherid,
                        'name' => (string)$option['teacher'],
                    ];
                }
            }
        }
        uasort($teacheroptions, static function(array $a, array $b): int {
            return strcasecmp($a['name'], $b['name']);
        });

        $dates = self::matrix_dates($from);
        $times = [];
        $buckets = [];
        foreach ($intervals as $interval) {
            $startlabel = userdate((int)$interval['starttime'], '%H:%M');
            $times[$startlabel] = $startlabel;
            [$hour, $minute] = array_map('intval', explode(':', $startlabel));
            $startminute = $hour * 60 + $minute;
            $bucketstart = intdiv($startminute, 30) * 30;
            $buckets[$bucketstart] = $bucketstart;
        }
        ksort($times, SORT_STRING);
        ksort($buckets, SORT_NUMERIC);

        $matrixrows = [];
        foreach ($times as $timelabel) {
            $cells = [];
            foreach ($dates as $date) {
                $matches = array_values(array_filter($intervals, static function(array $interval) use ($date, $timelabel): bool {
                    return $interval['datekey'] === $date['datekey']
                        && userdate((int)$interval['starttime'], '%H:%M') === $timelabel;
                }));
                $cells[] = self::matrix_cell($matches);
            }
            $matrixrows[] = ['timelabel' => $timelabel, 'cells' => $cells];
        }

        $matrixcompactrows = [];
        foreach ($buckets as $bucketstart) {
            $bucketend = $bucketstart + 30;
            $cells = [];
            foreach ($dates as $date) {
                $matches = array_values(array_filter($intervals, static function(array $interval) use ($date, $bucketstart, $bucketend): bool {
                    if ($interval['datekey'] !== $date['datekey']) {
                        return false;
                    }
                    $label = userdate((int)$interval['starttime'], '%H:%M');
                    [$hour, $minute] = array_map('intval', explode(':', $label));
                    $startminute = $hour * 60 + $minute;
                    return $startminute >= $bucketstart && $startminute < $bucketend;
                }));
                $cells[] = self::matrix_cell($matches);
            }
            $matrixcompactrows[] = [
                'timelabel' => self::minute_label($bucketstart) . '–' . self::minute_label($bucketend),
                'cells' => $cells,
            ];
        }

        $empty['agenda'] = $agenda;
        $empty['matrixdates'] = $dates;
        $empty['matrixrows'] = $matrixrows;
        $empty['matrixcompactrows'] = $matrixcompactrows;
        $empty['teachers'] = array_values($teacheroptions);
        $empty['hasavailability'] = !empty($intervals);
        return self::week_shell($cm, $weekoffset, $empty);
    }

    /**
     * Load active subject appointments that can conflict with a bounded availability range.
     *
     * @return array<int,array{kind:string,slotid:int,labitemid:int,starttime:int,duration:int}>
     */
    private static function subject_active_conflicts(\stdClass $labdefence, int $userid, int $groupid,
            int $from, int $to, int $excludeappointmentslotid): array {
        global $DB;

        $subjectid = $groupid ? $groupid : $userid;
        if ($subjectid <= 0 || $to <= $from) {
            return [];
        }
        $params = [
            'labdefenceid' => (int)$labdefence->id,
            'subjectid' => $subjectid,
            'rangestart' => $from,
            'rangeend' => $to,
        ];
        $subjectwhere = $groupid ? 'a.groupid = :subjectid' : 'a.userid = :subjectid';
        $exclude = '';
        if ($excludeappointmentslotid > 0) {
            $exclude = ' AND a.slotid <> :excludeappointmentslotid';
            $params['excludeappointmentslotid'] = $excludeappointmentslotid;
        }
        $rows = $DB->get_records_sql(
            'SELECT a.id, a.slotid, a.labitemid, s.starttime, s.duration
               FROM {labdefence_slot_appointments} a
               JOIN {labdefence_slots} s ON s.id = a.slotid
              WHERE s.labdefenceid = :labdefenceid
                AND ' . $subjectwhere . '
                AND a.attended IS NULL
                AND s.starttime < :rangeend
                AND (s.starttime + s.duration) > :rangestart' . $exclude . '
           ORDER BY s.starttime ASC, a.id ASC',
            $params
        );
        $result = [];
        foreach ($rows as $row) {
            $result[] = [
                'kind' => 'appointment',
                'slotid' => (int)$row->slotid,
                'labitemid' => (int)$row->labitemid,
                'starttime' => (int)$row->starttime,
                'duration' => (int)$row->duration,
            ];
        }
        return $result;
    }

    /** Return the first overlap from a preloaded conflict list. */
    private static function preloaded_time_conflict(array $conflicts, int $starttime, int $duration): ?array {
        if ($duration <= 0) {
            return null;
        }
        $endtime = $starttime + $duration;
        foreach ($conflicts as $conflict) {
            $conflictstart = (int)$conflict['starttime'];
            if ($conflictstart >= $endtime) {
                break;
            }
            if ($conflictstart + (int)$conflict['duration'] > $starttime) {
                return $conflict;
            }
        }
        return null;
    }

    /** Aggregate one or more precise intervals into a single matrix cell. */
    private static function matrix_cell(array $intervals): array {
        if (!$intervals) {
            return [
                'hasinterval' => false,
                'availablelabel' => get_string('labslotnone', 'labdefence'),
                'optionlabel' => '',
                'teachersummary' => '',
                'intervalkeys' => '',
                'teacherids' => '',
                'canbook' => false,
                'currentappointment' => false,
                'conflict' => false,
            ];
        }

        $freeoptions = [];
        $keys = [];
        $available = 0;
        $canbook = false;
        $current = false;
        $hasconflict = false;
        $conflictlabel = '';
        foreach ($intervals as $interval) {
            $keys[] = (string)$interval['intervalkey'];
            $available += max(0, (int)($interval['available'] ?? 0));
            $canbook = $canbook || !empty($interval['canbook']);
            $current = $current || !empty($interval['currentappointment']);
            if (!empty($interval['conflict'])) {
                $hasconflict = true;
                if ($conflictlabel === '') {
                    $conflictlabel = (string)($interval['conflictlabel'] ?? '');
                }
            }
            foreach ($interval['options'] as $option) {
                if (!empty($option['free'])) {
                    $freeoptions[] = $option;
                }
            }
        }
        $teacherids = array_values(array_unique(array_map(static function(array $option): int {
            return (int)$option['teacherid'];
        }, $freeoptions)));
        $optioncount = count($freeoptions);
        if ($canbook) {
            $availablelabel = self::places_label($available);
            $optionlabel = $optioncount > 1
                ? get_string('laboptionscount', 'labdefence', $optioncount)
                : $availablelabel;
        } else if ($current) {
            $availablelabel = get_string('labslotcurrentbooking', 'labdefence');
            $optionlabel = $availablelabel;
        } else if ($hasconflict) {
            $availablelabel = $conflictlabel ?: get_string('labslotbusyother', 'labdefence');
            $optionlabel = $availablelabel;
        } else {
            $availablelabel = get_string('labplacesfull', 'labdefence');
            $optionlabel = $availablelabel;
        }
        return [
            'hasinterval' => true,
            'canbook' => $canbook,
            'currentappointment' => $current && !$canbook,
            'conflict' => $hasconflict && !$canbook,
            'availablelabel' => $availablelabel,
            'optionlabel' => $optionlabel,
            'teachersummary' => self::teacher_summary($freeoptions),
            'intervalkeys' => implode(',', $keys),
            'teacherids' => implode(',', $teacherids),
            'freeoptioncount' => $optioncount,
        ];
    }

    /** Compact teacher line for a matrix cell. */
    private static function teacher_summary(array $options): string {
        $names = [];
        foreach ($options as $option) {
            $name = trim((string)($option['teacher'] ?? ''));
            if ($name !== '' && !in_array($name, $names, true)) {
                $names[] = $name;
            }
        }
        if (!$names) {
            return '';
        }
        $visible = array_slice($names, 0, 2);
        $summary = implode(', ', $visible);
        if (count($names) > 2) {
            $summary .= ' +' . (count($names) - 2);
        }
        return $summary;
    }

    /** Convert minutes since midnight to HH:MM without binding display density to slot duration. */
    private static function minute_label(int $minute): string {
        $minute = max(0, min(24 * 60, $minute));
        return sprintf('%02d:%02d', intdiv($minute, 60), $minute % 60);
    }

    /** Add week navigation metadata. */
    private static function week_shell(\stdClass $cm, int $weekoffset, array $data): array {
        [$from, $to] = self::week_bounds($weekoffset);
        if (empty($data['agenda'])) {
            $data['agenda'] = self::agenda_days($from, []);
        }
        $data['weeklabel'] = userdate($from, '%d.%m.%Y') . ' – ' . userdate($to - 1, '%d.%m.%Y');
        $base = ['id' => (int)$cm->id, 'mode' => LABDEFENCE_TAB_STUDENT_VIEW];
        $labitemid = optional_param('labitemid', 0, PARAM_INT);
        $sourceappointmentid = optional_param('sourceappointmentid', 0, PARAM_INT);
        if ($labitemid) {
            $base['labitemid'] = $labitemid;
        }
        if ($sourceappointmentid) {
            $base['sourceappointmentid'] = $sourceappointmentid;
        }
        $data['prevweekurl'] = (new \moodle_url('/mod/labdefence/view.php', $base + [
            'weekoffset' => max(0, $weekoffset - 1),
        ]))->out(false);
        $data['nextweekurl'] = (new \moodle_url('/mod/labdefence/view.php', $base + [
            'weekoffset' => min(5, $weekoffset + 1),
        ]))->out(false);
        return $data;
    }

    /** Return exact user-timezone week bounds for a 0..5 offset. */
    private static function week_bounds(int $weekoffset): array {
        $tz = \core_date::get_user_timezone_object();
        $start = new \DateTime('now', $tz);
        $start->setTime(0, 0, 0);
        $start->modify('monday this week');
        if ($weekoffset > 0) {
            $start->modify('+' . $weekoffset . ' weeks');
        }
        $end = clone $start;
        $end->modify('+1 week');
        return [$start->getTimestamp(), $end->getTimestamp()];
    }

    /** Pick the first useful week on initial load: availability first, then an active booking, then current week. */
    private static function initial_week_offset(array $availabledates, array $bookings): int {
        $candidates = array_keys(array_filter($availabledates));
        sort($candidates, SORT_STRING);
        if (!$candidates) {
            foreach ($bookings as $booking) {
                if (!empty($booking['sorttime'])) {
                    $candidates[] = userdate((int)$booking['sorttime'], '%Y-%m-%d');
                }
            }
            sort($candidates, SORT_STRING);
        }
        if (!$candidates) {
            return 0;
        }
        $target = reset($candidates);
        for ($offset = 0; $offset <= 5; $offset++) {
            [$from, $to] = self::week_bounds($offset);
            $fromkey = userdate($from, '%Y-%m-%d');
            $tokey = userdate($to - 1, '%Y-%m-%d');
            if ($target >= $fromkey && $target <= $tokey) {
                return $offset;
            }
        }
        return 0;
    }

    /** Return dates in the six-week window that contain at least one authoritative bookable lane. */
    private static function calendar_available_dates(\stdClass $labdefence, int $userid, int $groupid,
            int $labitemid, int $sourceslotid): array {
        global $DB;

        if (!$labitemid) {
            return [];
        }
        $labitem = labitem_manager::get((int)$labdefence->id, $labitemid, false);
        if (!$labitem) {
            return [];
        }
        $base = labdefence_labdefence_validate_booking($labdefence, $labitemid, $groupid ? null : $userid,
            $groupid ?: null, null, $sourceslotid);
        if (!$base['ok']) {
            return [];
        }
        [$from] = self::week_bounds(0);
        [, $to] = self::week_bounds(5);
        $slots = $DB->get_records_select('labdefence_slots',
            'labdefenceid = :labdefenceid AND starttime >= :fromtime AND starttime < :totime',
            ['labdefenceid' => (int)$labdefence->id, 'fromtime' => $from, 'totime' => $to],
            'starttime ASC, id ASC');
        if (!$slots) {
            return [];
        }
        $subjectconflicts = self::subject_active_conflicts(
            $labdefence, $userid, $groupid, $from, $to, $sourceslotid
        );
        $slotids = array_map('intval', array_keys($slots));
        [$insql, $inparams] = $DB->get_in_or_equal($slotids, SQL_PARAMS_NAMED, 'calavail');

        $trainers = [];
        $trainerrows = $DB->get_records_sql(
            "SELECT st.id, st.slotid, st.trainerid
               FROM {labdefence_slot_trainer} st
              WHERE st.slotid {$insql}", $inparams);
        foreach ($trainerrows as $row) {
            $trainers[(int)$row->slotid][] = (int)$row->trainerid;
        }

        $occupied = [];
        if ((int)$labdefence->isgrouplabdefence === LABDEFENCE_GROUPMODE_EXISTINGGROUPS) {
            $rows = $DB->get_records_sql("SELECT slotid, COUNT(DISTINCT groupid) c
                                            FROM {labdefence_slot_appointments}
                                           WHERE slotid {$insql} GROUP BY slotid", $inparams);
        } else {
            $rows = $DB->get_records_sql("SELECT slotid, COUNT(id) c
                                            FROM {labdefence_slot_appointments}
                                           WHERE slotid {$insql} GROUP BY slotid", $inparams);
        }
        foreach ($rows as $row) {
            $occupied[(int)$row->slotid] = (int)$row->c;
        }

        $mentorused = [];
        $mentorcount = (int)$labdefence->isgrouplabdefence === LABDEFENCE_GROUPMODE_EXISTINGGROUPS
            ? 'COUNT(DISTINCT groupid)' : 'COUNT(id)';
        $rows = $DB->get_records_sql("SELECT CONCAT(slotid, '-', teacherapplicantid) id, slotid, teacherapplicantid,
                                             {$mentorcount} c
                                        FROM {labdefence_slot_appointments}
                                       WHERE slotid {$insql} AND teacherapplicantid IS NOT NULL
                                    GROUP BY slotid, teacherapplicantid", $inparams);
        foreach ($rows as $row) {
            $mentorused[(int)$row->slotid][(int)$row->teacherapplicantid] = (int)$row->c;
        }

        $dates = [];
        foreach ($slots as $slot) {
            if (labdefence_labdefence_slot_hard_rule_reason($labdefence, $slot,
                    $groupid ? null : $userid, $groupid ?: null, $sourceslotid ? [$sourceslotid] : []) !== null) {
                continue;
            }
            if (self::preloaded_time_conflict(
                    $subjectconflicts, (int)$slot->starttime, (int)$slot->duration)) {
                continue;
            }
            $slottrainers = $trainers[(int)$slot->id] ?? [];
            if ((int)($labdefence->labdefenceteacherpolicy ?? LABDEFENCE_LAB_TEACHERS_ALL) === LABDEFENCE_LAB_TEACHERS_GROUP) {
                $slottrainers = array_values(array_filter($slottrainers, static function(int $teacherid) use ($labdefence, $userid, $groupid): bool {
                    return labdefence_labdefence_teacher_allowed($labdefence, $teacherid,
                        $groupid ? null : $userid, $groupid ?: null);
                }));
            }
            if (!$slottrainers || empty($slot->teachervisible)) {
                continue;
            }
            $trainercount = count($slottrainers);
            $capacity = max(1, labdefence_get_effective_slot_capacity($slot, $trainercount));
            $used = $occupied[(int)$slot->id] ?? 0;
            if ($sourceslotid === (int)$slot->id) {
                $used = max(0, $used - 1);
            }
            if ($capacity - $used <= 0) {
                continue;
            }
            $mentorcapacity = max(1, labdefence_get_effective_mentor_capacity($slot, $trainercount));
            foreach ($slottrainers as $teacherid) {
                $teacherused = $mentorused[(int)$slot->id][$teacherid] ?? 0;
                if ($sourceslotid === (int)$slot->id) {
                    $teacherused = max(0, $teacherused - 1);
                }
                if ($teacherused < $mentorcapacity) {
                    $dates[userdate((int)$slot->starttime, '%Y-%m-%d')] = true;
                    break;
                }
            }
        }
        return $dates;
    }

    /** Build a compact 42-day Monday-first date picker with availability/booking markers. */
    private static function mini_calendar(\stdClass $cm, int $labitemid, int $sourceappointmentid,
            int $selectedweekoffset, array $bookings, array $availabledates): array {
        [$from] = self::week_bounds(0);
        [, $to] = self::week_bounds(5);
        $bookingdates = [];
        foreach ($bookings as $booking) {
            if (!empty($booking['sorttime'])) {
                $bookingdates[userdate((int)$booking['sorttime'], '%Y-%m-%d')] = true;
            }
        }
        $tz = \core_date::get_user_timezone_object();
        $cursor = (new \DateTimeImmutable('@' . $from))->setTimezone($tz);
        $today = (new \DateTimeImmutable('now', $tz))->format('Y-m-d');
        $base = [
            'id' => (int)$cm->id,
            'mode' => LABDEFENCE_TAB_STUDENT_VIEW,
            'labitemid' => $labitemid,
        ];
        if ($sourceappointmentid > 0) {
            $base['sourceappointmentid'] = $sourceappointmentid;
        }
        $days = [];
        for ($i = 0; $i < 42; $i++) {
            $datekey = $cursor->format('Y-m-d');
            $weekoffset = intdiv($i, 7);
            $days[] = [
                'datekey' => $datekey,
                'day' => $cursor->format('j'),
                'aria' => userdate($cursor->getTimestamp(), '%A, %d %B %Y'),
                'url' => (new \moodle_url('/mod/labdefence/view.php', $base + ['weekoffset' => $weekoffset]))->out(false),
                'hasbooking' => !empty($bookingdates[$datekey]),
                'hasavailable' => !empty($availabledates[$datekey]),
                'iscurrentweek' => $weekoffset === $selectedweekoffset,
                'istoday' => $datekey === $today,
            ];
            $cursor = $cursor->modify('+1 day');
        }
        $weekdays = [];
        $weekdaycursor = (new \DateTimeImmutable('@' . $from))->setTimezone($tz);
        for ($i = 0; $i < 7; $i++) {
            $weekdays[] = ['label' => userdate($weekdaycursor->getTimestamp(), '%a')];
            $weekdaycursor = $weekdaycursor->modify('+1 day');
        }
        return [
            'label' => userdate($from, '%d %B') . ' – ' . userdate($to - 1, '%d %B %Y'),
            'weekdays' => $weekdays,
            'days' => $days,
        ];
    }

    /** Return a semantic business-state class for the lab picker. */
    private static function lab_state_class(string $state): string {
        if ($state === 'completed') {
            return 'completed';
        }
        if ($state === 'active') {
            return 'active';
        }
        if ($state === 'available') {
            return 'available';
        }
        return 'blocked';
    }

    /** Locate the closest different week that has at least one eligible date. */
    private static function nearest_available_week_offset(array $availabledates, int $selectedoffset): ?int {
        if (!$availabledates) {
            return null;
        }
        $offsets = [];
        foreach (array_keys($availabledates) as $datekey) {
            for ($offset = 0; $offset <= 5; $offset++) {
                [$from, $to] = self::week_bounds($offset);
                $fromkey = userdate($from, '%Y-%m-%d');
                $tokey = userdate($to - 1, '%Y-%m-%d');
                if ($datekey >= $fromkey && $datekey <= $tokey) {
                    $offsets[$offset] = true;
                    break;
                }
            }
        }
        if (!$offsets) {
            return null;
        }
        $keys = array_keys($offsets);
        usort($keys, static function(int $a, int $b) use ($selectedoffset): int {
            return (abs($a - $selectedoffset) <=> abs($b - $selectedoffset)) ?: ($a <=> $b);
        });
        return reset($keys);
    }

    /** Build all seven mobile days so arrows never depend on slot presence. */
    private static function agenda_days(int $from, array $byday): array {
        $tz = \core_date::get_user_timezone_object();
        $date = (new \DateTimeImmutable('@' . $from))->setTimezone($tz);
        $today = (new \DateTimeImmutable('now', $tz))->format('Y-m-d');
        $agenda = [];
        for ($i = 0; $i < 7; $i++) {
            $datekey = $date->format('Y-m-d');
            $slots = array_values($byday[$datekey] ?? []);
            $agenda[] = [
                'datekey' => $datekey,
                'datelabel' => userdate($date->getTimestamp(), '%A, %d %B'),
                'daylabel' => userdate($date->getTimestamp(), '%d %B'),
                'weekdaylabel' => userdate($date->getTimestamp(), '%A'),
                'slots' => $slots,
                'haslots' => !empty($slots),
                'isempty' => empty($slots),
                'istoday' => $datekey === $today,
            ];
            $date = $date->modify('+1 day');
        }
        return $agenda;
    }

    private static function matrix_dates(int $from): array {
        $tz = \core_date::get_user_timezone_object();
        $date = new \DateTime('@' . $from);
        $date->setTimezone($tz);
        $dates = [];
        for ($i = 0; $i < 7; $i++) {
            $dates[] = [
                'datekey' => $date->format('Y-m-d'),
                'weekday' => userdate($date->getTimestamp(), '%a'),
                'day' => userdate($date->getTimestamp(), '%d.%m'),
            ];
            $date->add(new \DateInterval('P1D'));
        }
        return $dates;
    }

    private static function places_label(int $count): string {
        if ($count === 1) {
            return get_string('labplacesone', 'labdefence');
        }
        if ($count > 1 && $count < 5) {
            return get_string('labplacestwofour', 'labdefence', $count);
        }
        return get_string('labplacesmany', 'labdefence', $count);
    }

    private static function public_location_label(\stdClass $slot): string {
        if (!empty($slot->locationlink)) {
            return get_string('meetingresourcekindonline', 'labdefence');
        }
        return trim((string)$slot->location) !== '' ? trim((string)$slot->location) : get_string('location', 'labdefence');
    }

    private static function teacher_name(int $teacherid, int $slotid): string {
        global $DB;
        if ($teacherid > 0) {
            $user = $DB->get_record('user', ['id' => $teacherid], 'id,firstname,lastname');
            return $user ? fullname($user, true) : '';
        }
        $users = $DB->get_records_sql(
            "SELECT u.id, u.firstname, u.lastname
               FROM {labdefence_slot_trainer} t
               JOIN {user} u ON u.id = t.trainerid
              WHERE t.slotid = :slotid
           ORDER BY u.lastname, u.firstname, u.id", ['slotid' => $slotid], 0, 1);
        return $users ? fullname(reset($users), true) : '';
    }

    private static function when_label(int $starttime, int $duration): string {
        return userdate($starttime, '%A, %d %B · %H:%M') . '–' . userdate($starttime + $duration, '%H:%M');
    }
}
