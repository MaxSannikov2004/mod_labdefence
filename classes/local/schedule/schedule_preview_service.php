<?php
// This file is part of Moodle - http://moodle.org/.

namespace mod_labdefence\local\schedule;

defined('MOODLE_INTERNAL') || die();

/**
 * Authoritative R23 schedule expansion and collision preview.
 *
 * The browser sends compact recurrence-like rules; this service materializes
 * concrete wall-clock candidates using DateTimeZone. It is also called by the
 * commit service, so preview and create share one source of truth.
 *
 * @package mod_labdefence
 * @copyright 2026
 * @license http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class schedule_preview_service {
    public const PARALLEL_PER_TRAINER = 'pertrainer';
    public const PARALLEL_POOLED = 'pooled';
    public const MAX_BATCH_SLOTS = 2000;
    public const MAX_RECURRENCE_SPAN_DAYS = 730;
    public const MAX_TRAINERS = 100;
    public const MAX_RULES = 100;
    public const MAX_EXCLUDED_DATES = 1000;

    /**
     * Normalize, expand and compare a compact batch request with live slots.
     *
     * @param \stdClass $labdefence
     * @param \context_module $context
     * @param int $userid
     * @param array $input
     * @return array
     */
    public static function preview(\stdClass $labdefence, \context_module $context, int $userid, array $input): array {
        global $DB;
        $normalized = self::normalize($labdefence, $context, $userid, $input);
        $candidates = self::expand($labdefence, $userid, $normalized);
        if (count($candidates) > self::MAX_BATCH_SLOTS) {
            throw new \moodle_exception('schedulebatchtoolarge', 'labdefence', '', self::MAX_BATCH_SLOTS);
        }

        $from = $candidates ? min(array_column($candidates, 'starttime')) : 0;
        $to = $candidates ? max(array_map(static function(array $candidate): int {
            return $candidate['starttime'] + $candidate['duration'];
        }, $candidates)) : 0;
        $existing = ($from && $to)
            ? slot_repository::get_range((int)$labdefence->id, $from - 86400, $to + 86400)
            : [];
        $slotids = array_map(static function($slot): int {
            return (int)$slot->id;
        }, $existing);
        $trainersbyslot = slot_repository::get_trainers_by_slot($slotids);
        $busytrainersbyslot = slot_repository::get_busy_trainers_by_slot($slotids);
        $columns = $DB->get_columns('labdefence_slots');
        foreach ($existing as $slot) {
            if (empty($trainersbyslot[(int)$slot->id]) && !empty($columns['teacherid']) && !empty($slot->teacherid)) {
                $trainersbyslot[(int)$slot->id] = [(int)$slot->teacherid];
            }
            if (empty($busytrainersbyslot[(int)$slot->id]) && !empty($columns['teacherid']) && !empty($slot->teacherid)) {
                $busytrainersbyslot[(int)$slot->id] = [(int)$slot->teacherid];
            }
        }

        $calendar = ($from && $to) ? self::load_external_calendar_events(
            $normalized['trainerids'], $from, $to, (int)$labdefence->id
        ) : [];
        $items = [];
        $summary = [
            'total' => count($candidates),
            'create' => 0,
            'exactduplicates' => 0,
            'conflicts' => 0,
            'calendarwarnings' => 0,
            'past' => 0,
            'deadline' => 0,
        ];
        $internal = self::classify_internal_collisions($candidates);
        foreach ($candidates as $index => $candidate) {
            if (isset($internal[$index])) {
                $result = $candidate + $internal[$index] + [
                    'existingid' => 0,
                    'calendarwarning' => false,
                    'calendareventids' => [],
                ];
            } else {
                $result = self::classify_candidate($candidate, $existing, $trainersbyslot, $busytrainersbyslot,
                    $calendar, $labdefence, $normalized);
            }
            $items[] = $result;
            if (isset($summary[$result['status']])) {
                $summary[$result['status']]++;
            } else if ($result['status'] === 'create') {
                $summary['create']++;
            }
            if (!empty($result['calendarwarning'])) {
                $summary['calendarwarnings']++;
            }
        }

        // Unique materialized start times are useful in the preview when each trainer gets a separate row.
        $uniquetimes = [];
        foreach ($candidates as $candidate) {
            $uniquetimes[(string)$candidate['starttime']] = true;
        }
        $summary['uniquetimes'] = count($uniquetimes);
        $summary['trainers'] = count($normalized['trainerids']);

        return [
            'normalized' => $normalized,
            'summary' => $summary,
            'items' => $items,
        ];
    }


    /**
     * Persist a short-lived server-side proof that this exact normalized payload
     * was previewed by the current user. The token contains no schedule data;
     * the authoritative hash stays in the Moodle session.
     *
     * @return array{previewid:string,previewhash:string}
     */
    public static function issue_preview_token(\stdClass $labdefence, int $userid, array $input, array $preview): array {
        global $SESSION;
        $previewid = bin2hex(random_bytes(16));
        $previewhash = self::preview_payload_hash($preview, $input);
        if (empty($SESSION->labdefence_schedule_previews) || !is_array($SESSION->labdefence_schedule_previews)) {
            $SESSION->labdefence_schedule_previews = [];
        }
        $now = time();
        foreach ($SESSION->labdefence_schedule_previews as $id => $record) {
            if (empty($record['expires']) || (int)$record['expires'] < $now) {
                unset($SESSION->labdefence_schedule_previews[$id]);
            }
        }
        // Bound session growth even when a user repeatedly previews a visual grid.
        if (count($SESSION->labdefence_schedule_previews) >= 20) {
            uasort($SESSION->labdefence_schedule_previews, static function(array $a, array $b): int {
                return ((int)($a['created'] ?? 0)) <=> ((int)($b['created'] ?? 0));
            });
            while (count($SESSION->labdefence_schedule_previews) >= 20) {
                array_shift($SESSION->labdefence_schedule_previews);
            }
        }
        $SESSION->labdefence_schedule_previews[$previewid] = [
            'labdefenceid' => (int)$labdefence->id,
            'userid' => $userid,
            'hash' => $previewhash,
            'created' => $now,
            'expires' => $now + HOURSECS,
        ];
        return ['previewid' => $previewid, 'previewhash' => $previewhash];
    }

    /**
     * Verify that Create is committing the same normalized payload the user
     * previewed. A fresh authoritative preview is supplied so this validation
     * also shares normalization with the write path.
     */
    public static function verify_preview_token(\stdClass $labdefence, int $userid, string $previewid,
            string $previewhash, array $input, array $preview): void {
        global $SESSION;
        $previewid = trim($previewid);
        $previewhash = trim($previewhash);
        if (!preg_match('/^[a-f0-9]{32}$/', $previewid) || !preg_match('/^[a-f0-9]{64}$/', $previewhash)) {
            throw new \moodle_exception('schedulepreviewrequired', 'labdefence');
        }
        $record = $SESSION->labdefence_schedule_previews[$previewid] ?? null;
        if (!$record || (int)($record['expires'] ?? 0) < time()
                || (int)($record['labdefenceid'] ?? 0) !== (int)$labdefence->id
                || (int)($record['userid'] ?? 0) !== $userid) {
            throw new \moodle_exception('schedulepreviewexpired', 'labdefence');
        }
        $livehash = self::preview_payload_hash($preview, $input);
        if (!hash_equals((string)$record['hash'], $previewhash) || !hash_equals((string)$record['hash'], $livehash)) {
            throw new \moodle_exception('schedulepreviewchanged', 'labdefence');
        }
    }

    /** Consume a preview after a successful new commit. */
    public static function consume_preview_token(string $previewid): void {
        global $SESSION;
        if (!empty($SESSION->labdefence_schedule_previews[$previewid])) {
            unset($SESSION->labdefence_schedule_previews[$previewid]);
        }
    }

    /** Stable hash of semantically normalized schedule input. */
    private static function preview_payload_hash(array $preview, array $input): string {
        $normalized = $preview['normalized'];
        unset($normalized['now']);
        // These write fields are intentionally outside normalize() but still
        // belong to the submitted payload and therefore invalidate a preview.
        $normalized['batchname'] = trim(clean_param((string)($input['batchname'] ?? ''), PARAM_TEXT));
        $normalized['sourcebatchid'] = (int)($input['sourcebatchid'] ?? 0);
        self::canonicalize_hash_value($normalized);
        return hash('sha256', json_encode($normalized, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    }

    /** Sort associative keys recursively while preserving list order. */
    private static function canonicalize_hash_value(array &$value): void {
        foreach ($value as &$item) {
            if (is_array($item)) {
                self::canonicalize_hash_value($item);
            }
        }
        unset($item);
        if (array_keys($value) !== range(0, count($value) - 1)) {
            ksort($value);
        }
    }

    /**
     * Normalize request fields and validate trainers/resource ownership.
     */
    public static function normalize(\stdClass $labdefence, \context_module $context, int $userid, array $input): array {
        $timezoneid = trim((string)($input['timezone'] ?? ''));
        if ($timezoneid === '') {
            $timezoneuser = \core_user::get_user($userid, '*', MUST_EXIST);
            $timezoneid = \core_date::get_user_timezone($timezoneuser);
        }
        try {
            $timezone = new \DateTimeZone($timezoneid);
        } catch (\Throwable $e) {
            throw new \moodle_exception('scheduletimezoneinvalid', 'labdefence');
        }

        $periodfrom = self::normalize_date_input(trim((string)($input['periodfrom'] ?? '')));
        $periodto = self::normalize_date_input(trim((string)($input['periodto'] ?? '')));
        if ($periodfrom === '' || $periodto === '' || $periodfrom > $periodto) {
            throw new \moodle_exception('scheduleperiodinvalid', 'labdefence');
        }
        $fromdate = new \DateTimeImmutable($periodfrom . ' 00:00:00', $timezone);
        $todate = new \DateTimeImmutable($periodto . ' 00:00:00', $timezone);
        $span = $fromdate->diff($todate);
        if ($span->days !== false && $span->days > self::MAX_RECURRENCE_SPAN_DAYS) {
            throw new \moodle_exception('scheduleperiodtoolong', 'labdefence', '', self::MAX_RECURRENCE_SPAN_DAYS);
        }

        $duration = (int)($input['duration'] ?? 0);
        $gap = (int)($input['gap'] ?? 0);
        if ($duration < 60 || $duration > 86400 || $gap < 0 || $gap > 86400) {
            throw new \moodle_exception('scheduledurationinvalid', 'labdefence');
        }
        $maxparticipants = max(1, (int)($input['maxparticipants'] ?? 1));
        $parallelmode = (string)($input['parallelmode'] ?? self::PARALLEL_PER_TRAINER);
        if (!in_array($parallelmode, [self::PARALLEL_PER_TRAINER, self::PARALLEL_POOLED], true)) {
            throw new \moodle_exception('scheduleparallelmodeinvalid', 'labdefence');
        }
        if ($parallelmode !== self::PARALLEL_PER_TRAINER) {
            throw new \moodle_exception('scheduleparallelmodeinvalid', 'labdefence');
        }

        $trainerids = array_values(array_unique(array_filter(array_map('intval', (array)($input['trainerids'] ?? [])))));
        if (!$trainerids) {
            throw new \moodle_exception('scheduletrainersrequired', 'labdefence');
        }
        if (count($trainerids) > self::MAX_TRAINERS) {
            throw new \moodle_exception('scheduletoomanytrainers', 'labdefence', '', self::MAX_TRAINERS);
        }
        $canmanagealltrainers = has_capability('mod/labdefence:viewalltrainerlanes', $context, $userid, false);
        foreach ($trainerids as $trainerid) {
            if (!$canmanagealltrainers && $trainerid !== $userid) {
                throw new \moodle_exception('scheduletraineroutsideownership', 'labdefence');
            }
            if (!has_capability('mod/labdefence:leadslots', $context, $trainerid, false)
                    && !has_capability('mod/labdefence:addslots', $context, $trainerid, false)) {
                throw new \moodle_exception('scheduletrainerinvalid', 'labdefence', '', $trainerid);
            }
        }

        $rules = (array)($input['rules'] ?? []);
        if (count($rules) > self::MAX_RULES) {
            throw new \moodle_exception('scheduletoomanyrules', 'labdefence', '', self::MAX_RULES);
        }
        $normalizedrules = [];
        foreach ($rules as $rule) {
            if (is_object($rule)) {
                $rule = (array)$rule;
            }
            $weekday = (int)($rule['weekday'] ?? 0);
            $from = trim((string)($rule['from'] ?? ''));
            $to = trim((string)($rule['to'] ?? ''));
            if ($weekday < 1 || $weekday > 7 || !self::is_hhmm($from) || !self::is_hhmm($to) || $from >= $to) {
                throw new \moodle_exception('scheduleruleinvalid', 'labdefence');
            }
            $normalizedrules[] = ['weekday' => $weekday, 'from' => $from, 'to' => $to];
        }
        if (!$normalizedrules) {
            throw new \moodle_exception('schedulerulesrequired', 'labdefence');
        }

        $excludedinput = (array)($input['excludedates'] ?? []);
        if (count($excludedinput) > self::MAX_EXCLUDED_DATES) {
            throw new \moodle_exception('scheduletoomanyexcludedates', 'labdefence', '', self::MAX_EXCLUDED_DATES);
        }
        $excluded = [];
        foreach ($excludedinput as $date) {
            $date = trim((string)$date);
            if (!self::is_iso_date($date)) {
                throw new \moodle_exception('scheduleexcludedateinvalid', 'labdefence');
            }
            $excluded[$date] = true;
        }

        $resourceid = !empty($input['meetingresourceid']) ? (int)$input['meetingresourceid'] : 0;
        $resource = $resourceid ? meeting_resource_service::get_for_labdefence($resourceid, $labdefence, $userid) : null;
        if (!$resource && trim((string)($input['locationlink'] ?? '')) !== '') {
            throw new \moodle_exception('schedulelabdirecturlforbidden', 'labdefence');
        }
        if ($parallelmode === self::PARALLEL_POOLED && !$resource && count($trainerids) > 1) {
            // A direct one-off location/link is allowed; per-trainer defaults are not because a pooled row has one snapshot.
            $directlocation = trim((string)($input['location'] ?? ''));
            $directurl = trim((string)($input['locationlink'] ?? ''));
            if ($directlocation === '' && $directurl === '') {
                throw new \moodle_exception('schedulepooledresourcerequired', 'labdefence');
            }
        }

        $visibility = isset($input['visibility']) ? (int)$input['visibility']
            : (isset($labdefence->visibility) ? (int)$labdefence->visibility : 2);
        // Lab Defence visibility values are stable legacy schema values: all=0, anonymous=1, slot=2.
        // Keep this service independent of locallib.php because AJAX preview can autoload it directly.
        if (!in_array($visibility, [0, 1, 2], true)) {
            throw new \moodle_exception('schedulevisibilityinvalid', 'labdefence');
        }

        $now = time();
        $availablefrom = isset($input['availablefrom']) ? (int)$input['availablefrom'] : 0;
        return [
            'periodfrom' => $periodfrom,
            'periodto' => $periodto,
            'timezone' => $timezone->getName(),
            'rules' => $normalizedrules,
            'duration' => $duration,
            'gap' => $gap,
            'trainerids' => $trainerids,
            'parallelmode' => $parallelmode,
            'maxparticipants' => $maxparticipants,
            'visibility' => $visibility,
            'visible' => array_key_exists('visible', $input) ? (!empty($input['visible']) ? 1 : 0) : 1,
            'teachervisible' => array_key_exists('teachervisible', $input) ? (!empty($input['teachervisible']) ? 1 : 0) : 1,
            'availablefrom' => max(0, $availablefrom),
            'comments' => clean_param((string)($input['comments'] ?? ''), PARAM_TEXT),
            'meetingresourceid' => $resourceid,
            'location' => clean_param((string)($input['location'] ?? ''), PARAM_TEXT),
            'locationlink' => trim((string)($input['locationlink'] ?? '')),
            'excludedates' => array_keys($excluded),
            'now' => $now,
        ];
    }

    /**
     * Expand local wall-clock rules into concrete timestamps.
     */
    public static function expand(\stdClass $labdefence, int $userid, array $normalized): array {
        $tz = new \DateTimeZone($normalized['timezone']);
        $day = new \DateTimeImmutable($normalized['periodfrom'] . ' 00:00:00', $tz);
        $last = new \DateTimeImmutable($normalized['periodto'] . ' 00:00:00', $tz);
        $excluded = array_flip($normalized['excludedates']);
        $candidates = [];
        $rulesbyday = [];
        foreach ($normalized['rules'] as $rule) {
            $rulesbyday[$rule['weekday']][] = $rule;
        }

        // Resolve reusable resources once per expansion. Without this cache a 2000-slot
        // preview could execute the same personal-default lookup thousands of times.
        $explicitresource = null;
        $defaultresources = [];
        if (!empty($normalized['meetingresourceid'])) {
            $explicitresource = meeting_resource_service::get_for_labdefence(
                (int)$normalized['meetingresourceid'], $labdefence, $userid
            );
        } else if ($normalized['parallelmode'] === self::PARALLEL_PER_TRAINER) {
            $defaultresources = meeting_resource_service::get_defaults_for_users($normalized['trainerids']);
        }

        $stepseconds = (int)$normalized['duration'] + (int)$normalized['gap'];
        while ($day <= $last) {
            $datestr = $day->format('Y-m-d');
            $weekday = (int)$day->format('N');
            if (empty($excluded[$datestr]) && !empty($rulesbyday[$weekday])) {
                foreach ($rulesbyday[$weekday] as $rule) {
                    $fromseconds = self::wall_clock_seconds($rule['from']);
                    $toseconds = self::wall_clock_seconds($rule['to']);
                    for ($wallseconds = $fromseconds;
                            $wallseconds + (int)$normalized['duration'] <= $toseconds;
                            $wallseconds += $stepseconds) {
                        $localtimestr = self::wall_clock_datetime_string($datestr, $wallseconds);
                        $cursor = new \DateTimeImmutable($localtimestr, $tz);
                        // PHP normalizes nonexistent wall-clock times during a spring DST jump.
                        // Reject that rule occurrence explicitly rather than silently moving it.
                        if ($cursor->format('Y-m-d H:i:s') !== $localtimestr) {
                            throw new \moodle_exception('scheduledstinvalidtime', 'labdefence', '', $localtimestr);
                        }

                        if ($normalized['parallelmode'] === self::PARALLEL_PER_TRAINER) {
                            foreach ($normalized['trainerids'] as $trainerid) {
                                $resource = $explicitresource ?? ($defaultresources[(int)$trainerid] ?? null);
                                $snapshot = meeting_resource_service::snapshot(
                                    $resource,
                                    $normalized['location'],
                                    $normalized['locationlink']
                                );
                                $candidates[] = self::candidate($cursor->getTimestamp(), [(int)$trainerid],
                                    $normalized, $snapshot);
                                if (count($candidates) > self::MAX_BATCH_SLOTS) {
                                    throw new \moodle_exception('schedulebatchtoolarge', 'labdefence', '',
                                        self::MAX_BATCH_SLOTS);
                                }
                            }
                        } else {
                            $snapshot = meeting_resource_service::snapshot(
                                $explicitresource,
                                $normalized['location'],
                                $normalized['locationlink']
                            );
                            $candidates[] = self::candidate($cursor->getTimestamp(), $normalized['trainerids'],
                                $normalized, $snapshot);
                            if (count($candidates) > self::MAX_BATCH_SLOTS) {
                                throw new \moodle_exception('schedulebatchtoolarge', 'labdefence', '',
                                    self::MAX_BATCH_SLOTS);
                            }
                        }
                    }
                }
            }
            // Date arithmetic is performed in the configured local timezone, so a recurring
            // Tuesday 16:00 remains Tuesday 16:00 on both sides of a DST transition.
            $day = $day->modify('+1 day');
        }
        return $candidates;
    }

    /**
     * Convert an already validated H:i wall-clock value to seconds since local midnight.
     */
    private static function wall_clock_seconds(string $time): int {
        [$hour, $minute] = array_map('intval', explode(':', $time, 2));
        return ($hour * 3600) + ($minute * 60);
    }

    /**
     * Build a local wall-clock date-time without adding epoch seconds across DST transitions.
     */
    private static function wall_clock_datetime_string(string $date, int $seconds): string {
        $hour = intdiv($seconds, 3600);
        $minute = intdiv($seconds % 3600, 60);
        $second = $seconds % 60;
        return sprintf('%s %02d:%02d:%02d', $date, $hour, $minute, $second);
    }

    private static function candidate(int $starttime, array $trainerids, array $normalized, array $snapshot): array {
        sort($trainerids, SORT_NUMERIC);
        return [
            'starttime' => $starttime,
            'duration' => $normalized['duration'],
            'trainerids' => array_values($trainerids),
            'maxparticipants' => $normalized['maxparticipants'],
            'visibility' => $normalized['visibility'],
            'visible' => $normalized['visible'],
            'teachervisible' => $normalized['teachervisible'],
            'availablefrom' => $normalized['availablefrom'],
            'comments' => $normalized['comments'],
            'meetingresourceid' => $snapshot['meetingresourceid'],
            'location' => $snapshot['location'],
            'locationlink' => $snapshot['locationlink'],
        ];
    }

    /**
     * Detect duplicate/overlapping rules inside the same request before touching the database.
     *
     * @param array $candidates
     * @return array<int, array{status:string,reason:string}>
     */
    private static function classify_internal_collisions(array $candidates): array {
        $result = [];
        $seenexact = [];
        $acceptedbytrainer = [];
        foreach ($candidates as $index => $candidate) {
            $trainerids = array_values($candidate['trainerids']);
            sort($trainerids, SORT_NUMERIC);
            $exactkey = (int)$candidate['starttime'] . ':' . (int)$candidate['duration'] . ':' . implode(',', $trainerids);
            if (isset($seenexact[$exactkey])) {
                $result[$index] = ['status' => 'exactduplicates', 'reason' => 'batchduplicate'];
                continue;
            }

            $start = (int)$candidate['starttime'];
            $end = $start + (int)$candidate['duration'];
            $conflict = false;
            foreach ($trainerids as $trainerid) {
                foreach ($acceptedbytrainer[$trainerid] ?? [] as $interval) {
                    if ($start < $interval['end'] && $interval['start'] < $end) {
                        $conflict = true;
                        break 2;
                    }
                }
            }
            if ($conflict) {
                $result[$index] = ['status' => 'conflicts', 'reason' => 'batchtrainerconflict'];
                continue;
            }

            $seenexact[$exactkey] = true;
            foreach ($trainerids as $trainerid) {
                $acceptedbytrainer[$trainerid][] = ['start' => $start, 'end' => $end];
            }
        }
        return $result;
    }

    private static function classify_candidate(array $candidate, array $existing, array $trainersbyslot,
            array $busytrainersbyslot, array $calendar, \stdClass $labdefence, array $normalized): array {
        $status = 'create';
        $reason = '';
        $existingid = 0;
        $candidateend = $candidate['starttime'] + $candidate['duration'];

        if ($candidate['starttime'] < $normalized['now']) {
            $status = 'past';
            $reason = 'past';
        } else if (!empty($labdefence->relativedeadline)
                && $candidate['starttime'] - $normalized['now'] < (int)$labdefence->relativedeadline) {
            $status = 'deadline';
            $reason = 'registrationdeadline';
        } else {
            foreach ($existing as $slot) {
                $slottrainers = $trainersbyslot[(int)$slot->id] ?? [];
                $busytrainers = $busytrainersbyslot[(int)$slot->id] ?? $slottrainers;
                if (!array_intersect($candidate['trainerids'], $busytrainers)) {
                    continue;
                }
                $slotend = (int)$slot->starttime + (int)$slot->duration;
                $overlap = $candidate['starttime'] < $slotend && (int)$slot->starttime < $candidateend;
                if (!$overlap) {
                    continue;
                }
                $same = (int)$slot->starttime === $candidate['starttime']
                    && (int)$slot->duration === $candidate['duration'];
                $sortedexisting = array_values($slottrainers);
                sort($sortedexisting, SORT_NUMERIC);
                if ($same && $sortedexisting === $candidate['trainerids']) {
                    $status = 'exactduplicates';
                    $reason = 'exactduplicate';
                    $existingid = (int)$slot->id;
                    break;
                }
                $status = 'conflicts';
                $reason = 'trainerconflict';
                $existingid = (int)$slot->id;
                break;
            }
        }

        $calendarwarning = false;
        $calendarids = [];
        foreach ($candidate['trainerids'] as $trainerid) {
            foreach ($calendar[$trainerid] ?? [] as $event) {
                $eventend = (int)$event->timestart + max(1, (int)$event->timeduration);
                if ($candidate['starttime'] < $eventend && (int)$event->timestart < $candidateend) {
                    $calendarwarning = true;
                    $calendarids[] = (int)$event->id;
                }
            }
        }
        return $candidate + [
            'status' => $status,
            'reason' => $reason,
            'existingid' => $existingid,
            'calendarwarning' => $calendarwarning,
            'calendareventids' => array_values(array_unique($calendarids)),
        ];
    }

    /**
     * Return privacy-safe busy ranges from trainers' Moodle calendars.
     *
     * Event names are deliberately not exposed to the Builder. Coordinators only need
     * to know that a trainer is busy in a time range; the authoritative Preview still
     * performs the same collision check before schedule creation.
     *
     * @param int[] $trainerids
     * @return array<int,array{trainerid:int,starttime:int,endtime:int}>
     */
    public static function get_external_calendar_busy_ranges(array $trainerids, int $from, int $to,
            int $labdefenceid): array {
        $events = self::load_external_calendar_events($trainerids, $from, $to, $labdefenceid);
        $ranges = [];
        foreach ($events as $trainerid => $items) {
            foreach ($items as $event) {
                $start = (int)$event->timestart;
                $end = $start + max(1, (int)$event->timeduration);
                $ranges[] = [
                    'trainerid' => (int)$trainerid,
                    'starttime' => $start,
                    'endtime' => $end,
                ];
            }
        }
        usort($ranges, static function(array $left, array $right): int {
            return $left['starttime'] <=> $right['starttime']
                ?: $left['trainerid'] <=> $right['trainerid'];
        });
        return $ranges;
    }

    /**
     * External calendar conflicts are warnings only; Lab Defence slot collisions are handled separately.
     */
    private static function load_external_calendar_events(array $trainerids, int $from, int $to, int $labdefenceid): array {
        global $DB;
        if (!$trainerids) {
            return [];
        }
        [$insql, $params] = $DB->get_in_or_equal($trainerids, SQL_PARAMS_NAMED, 'calendartrainer');
        $params['fromtime'] = $from;
        $params['totime'] = $to;
        $params['labdefenceid'] = $labdefenceid;
        $sql = "SELECT id, userid, timestart, timeduration, name
                  FROM {event}
                 WHERE userid {$insql}
                   AND timestart < :totime
                   AND (timestart + timeduration) >= :fromtime
                   AND (modulename IS NULL OR modulename <> 'labdefence' OR instance <> :labdefenceid)";
        $result = [];
        foreach ($DB->get_records_sql($sql, $params) as $event) {
            $result[(int)$event->userid][] = $event;
        }
        return $result;
    }

    /** Accept the localized Builder date while keeping the normalized backend payload ISO. */
    private static function normalize_date_input(string $value): string {
        if (self::is_iso_date($value)) {
            return $value;
        }
        if (preg_match('/^(\d{2})\.(\d{2})\.(\d{4})$/', $value, $m)) {
            $candidate = $m[3] . '-' . $m[2] . '-' . $m[1];
            if (self::is_iso_date($candidate)) {
                return $candidate;
            }
        }
        return '';
    }

    private static function is_iso_date(string $value): bool {
        $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $value);
        return $date && $date->format('Y-m-d') === $value;
    }

    private static function is_hhmm(string $value): bool {
        return (bool)preg_match('/^(?:[01]\\d|2[0-3]):[0-5]\\d$/', $value);
    }
}
