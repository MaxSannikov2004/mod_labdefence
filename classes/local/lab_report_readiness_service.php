<?php
// This file is part of Moodle - http://moodle.org/.

namespace mod_labdefence\local;

defined('MOODLE_INTERNAL') || die();

/**
 * Read-only bridge from Lab Defence to linked Moodle Assignments.
 *
 * One logical laboratory may point either to the legacy single Assignment or
 * to several report variants/levels. For variants, the highest eligible report
 * is detected automatically; the student never selects a level manually.
 *
 * @package mod_labdefence
 * @copyright 2026
 * @license http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class lab_report_readiness_service {
    public const NONE = 0;
    public const SUBMITTED = 1;
    public const GRADED = 2;

    /** Validate an optional Assignment course-module reference. */
    public static function validate_assignmentcm(\stdClass $labdefence, ?int $assignmentcmid): ?int {
        global $DB;
        $assignmentcmid = (int)$assignmentcmid;
        if ($assignmentcmid <= 0) {
            return null;
        }
        $cm = get_coursemodule_from_id('assign', $assignmentcmid, (int)$labdefence->course, false, MUST_EXIST);
        if ((int)$cm->instance <= 0 || !$DB->record_exists('assign', ['id' => (int)$cm->instance,
                'course' => (int)$labdefence->course])) {
            throw new \moodle_exception('labassignmentinvalid', 'labdefence');
        }
        return (int)$cm->id;
    }

    /**
     * Resolve the currently eligible variant for a logical lab.
     *
     * Higher sortorder wins. SUBMITTED requires a submitted Assignment;
     * GRADED requires a grade. NONE still requires a submitted report when
     * variants exist, because otherwise the level cannot be inferred safely.
     *
     * @return array{variant:?\stdClass,details:?array,reason:?string}
     */
    public static function resolve_variant(\stdClass $labdefence, \stdClass $labitem, ?int $userid = null,
            ?int $groupid = null): array {
        $variants = class_exists('\\mod_labdefence\\local\\labvariant_manager')
            ? labvariant_manager::get_all((int)$labitem->id, true) : [];
        if (!$variants) {
            return ['variant' => null, 'details' => null, 'reason' => null];
        }

        $policy = (int)($labitem->reportreadiness ?? self::NONE);
        usort($variants, static function(\stdClass $a, \stdClass $b): int {
            return ((int)$b->sortorder <=> (int)$a->sortorder) ?: ((int)$b->id <=> (int)$a->id);
        });
        foreach ($variants as $variant) {
            $details = self::subject_details($labdefence, (int)$variant->assignmentcmid, $userid, $groupid);
            if (empty($details['available'])) {
                continue;
            }
            $eligible = $policy === self::GRADED ? !empty($details['graded']) : !empty($details['submitted']);
            if ($eligible) {
                return ['variant' => $variant, 'details' => $details, 'reason' => null];
            }
        }
        return [
            'variant' => null,
            'details' => null,
            'reason' => $policy === self::GRADED ? 'labreportnotgraded' : 'labreportnotsubmitted',
        ];
    }

    /**
     * Authoritative readiness check for one logical subject.
     *
     * @return array{ok:bool,reason:?string,status:string,grade:string,labvariantid:?int,variantlabel:string}
     */
    public static function check(\stdClass $labdefence, \stdClass $labitem, ?int $userid = null,
            ?int $groupid = null): array {
        $variants = class_exists('\\mod_labdefence\\local\\labvariant_manager')
            ? labvariant_manager::get_all((int)$labitem->id, true) : [];
        if ($variants) {
            $resolved = self::resolve_variant($labdefence, $labitem, $userid, $groupid);
            if (!$resolved['variant']) {
                return ['ok' => false, 'reason' => $resolved['reason'], 'status' => 'missing', 'grade' => '',
                    'labvariantid' => null, 'variantlabel' => ''];
            }
            $details = $resolved['details'];
            $variant = $resolved['variant'];
            return [
                'ok' => true,
                'reason' => null,
                'status' => !empty($details['graded']) ? 'graded' : 'submitted',
                'grade' => (string)($details['grade'] ?? ''),
                'labvariantid' => (int)$variant->id,
                'variantlabel' => format_string((string)$variant->shortname),
            ];
        }

        $policy = (int)($labitem->reportreadiness ?? self::NONE);
        $assignmentcmid = (int)($labitem->assignmentcmid ?? 0);
        if ($policy === self::NONE || $assignmentcmid <= 0) {
            return ['ok' => true, 'reason' => null, 'status' => '', 'grade' => '',
                'labvariantid' => null, 'variantlabel' => ''];
        }

        $details = self::subject_details($labdefence, $assignmentcmid, $userid, $groupid);
        if (empty($details['available'])) {
            return ['ok' => false, 'reason' => 'labassignmentmissing', 'status' => 'missing', 'grade' => '',
                'labvariantid' => null, 'variantlabel' => ''];
        }
        if ($policy === self::SUBMITTED && empty($details['submitted'])) {
            return ['ok' => false, 'reason' => 'labreportnotsubmitted', 'status' => 'missing',
                'grade' => (string)$details['grade'], 'labvariantid' => null, 'variantlabel' => ''];
        }
        if ($policy === self::GRADED && empty($details['graded'])) {
            return ['ok' => false, 'reason' => 'labreportnotgraded',
                'status' => !empty($details['submitted']) ? 'submitted' : 'missing',
                'grade' => (string)$details['grade'], 'labvariantid' => null, 'variantlabel' => ''];
        }
        return ['ok' => true, 'reason' => null,
            'status' => !empty($details['graded']) ? 'graded' : 'submitted', 'grade' => (string)$details['grade'],
            'labvariantid' => null, 'variantlabel' => ''];
    }

    /**
     * Display data for an authorized teacher/coordinator read model.
     *
     * When $labvariantid is supplied, the captured booking level is shown even
     * if a higher report became eligible later. currentvariantlabel highlights
     * that newer report without silently rewriting history.
     */
    public static function details(\stdClass $labdefence, \stdClass $labitem, ?int $userid = null,
            ?int $groupid = null, ?int $labvariantid = null): array {
        $variant = null;
        if ($labvariantid && class_exists('\\mod_labdefence\\local\\labvariant_manager')) {
            try {
                $variant = labvariant_manager::get((int)$labitem->id, $labvariantid, false);
            } catch (\Throwable $e) {
                $variant = null;
            }
        }

        $current = self::resolve_variant($labdefence, $labitem, $userid, $groupid);
        if (!$variant && !empty($current['variant'])) {
            $variant = $current['variant'];
        }

        if ($variant) {
            $rows = self::subject_details($labdefence, (int)$variant->assignmentcmid, $userid, $groupid);
            $currentlabel = '';
            if (!empty($current['variant']) && (int)$current['variant']->id !== (int)$variant->id) {
                $currentlabel = format_string((string)$current['variant']->shortname);
            }
            return self::format_details($rows, (int)$variant->assignmentcmid,
                format_string((string)$variant->shortname), format_string((string)$variant->name), $currentlabel);
        }

        $assignmentcmid = (int)($labitem->assignmentcmid ?? 0);
        if ($assignmentcmid <= 0) {
            return self::empty_details(false);
        }
        return self::format_details(self::subject_details($labdefence, $assignmentcmid, $userid, $groupid),
            $assignmentcmid, '', '', '');
    }

    /** @return array */
    private static function format_details(array $rows, int $assignmentcmid, string $variantlabel,
            string $variantname, string $currentvariantlabel): array {
        if (empty($rows['available'])) {
            $empty = self::empty_details(true);
            $empty['statuslabel'] = get_string('labassignmentmissing', 'labdefence');
            $empty['variantlabel'] = $variantlabel;
            $empty['variantname'] = $variantname;
            return $empty;
        }
        $submitted = !empty($rows['submitted']);
        $graded = !empty($rows['graded']);
        $grade = (string)($rows['grade'] ?? '');
        return [
            'linked' => true,
            'submitted' => $submitted,
            'graded' => $graded,
            'grade' => $grade,
            'statuslabel' => $submitted ? get_string('labreportstatussubmitted', 'labdefence')
                : get_string('labreportstatusmissing', 'labdefence'),
            'gradelabel' => $grade !== '' ? get_string('labreportgradelabel', 'labdefence', $grade) : '',
            'variantlabel' => $variantlabel,
            'variantname' => $variantname,
            'currentvariantlabel' => $currentvariantlabel,
            'hascurrentvariantchange' => $currentvariantlabel !== '',
            'reporturl' => self::report_url($assignmentcmid, (int)($rows['linkuserid'] ?? 0)),
            'hasreporturl' => !empty($rows['linkuserid']),
        ];
    }

    private static function empty_details(bool $linked): array {
        return [
            'linked' => $linked, 'submitted' => false, 'graded' => false, 'grade' => '',
            'statuslabel' => '', 'gradelabel' => '', 'variantlabel' => '', 'variantname' => '',
            'currentvariantlabel' => '', 'hascurrentvariantchange' => false, 'reporturl' => '',
            'hasreporturl' => false,
        ];
    }

    /** @return int[] */
    private static function subject_userids(\stdClass $labdefence, ?int $userid, ?int $groupid): array {
        global $DB;
        if ($groupid) {
            $sql = 'SELECT u.id
                      FROM {user} u
                      JOIN {groups_members} gm ON gm.userid = u.id
                     WHERE gm.groupid = :groupid AND u.deleted = 0
                  ORDER BY u.id ASC';
            return array_map('intval', array_keys($DB->get_records_sql($sql, ['groupid' => (int)$groupid])));
        }
        return $userid ? [(int)$userid] : [];
    }

    /**
     * Aggregate one Assignment across the logical subject.
     *
     * @return array{available:bool,submitted:bool,graded:bool,grade:string,linkuserid:int}
     */
    private static function subject_details(\stdClass $labdefence, int $assignmentcmid, ?int $userid,
            ?int $groupid): array {
        $userids = self::subject_userids($labdefence, $userid, $groupid);
        if (!$userids) {
            return ['available' => true, 'submitted' => false, 'graded' => false, 'grade' => '', 'linkuserid' => 0];
        }
        $details = [];
        foreach ($userids as $subjectuserid) {
            $details[] = self::user_details($labdefence, $assignmentcmid, $subjectuserid);
        }
        if (array_filter($details, static fn(array $item): bool => empty($item['available']))) {
            return ['available' => false, 'submitted' => false, 'graded' => false, 'grade' => '',
                'linkuserid' => (int)reset($userids)];
        }
        $submitted = !array_filter($details, static fn(array $item): bool => !$item['submitted']);
        $graded = !array_filter($details, static fn(array $item): bool => !$item['graded']);
        $grades = array_values(array_unique(array_filter(array_column($details, 'grade'), 'strlen')));
        $grade = count($grades) === 1 ? $grades[0] : (count($grades) > 1 ? implode(' / ', $grades) : '');
        return ['available' => true, 'submitted' => $submitted, 'graded' => $graded, 'grade' => $grade,
            'linkuserid' => (int)reset($userids)];
    }

    /** @return array{available:bool,submitted:bool,graded:bool,grade:string} */
    private static function user_details(\stdClass $labdefence, int $assignmentcmid, int $userid): array {
        global $CFG, $DB;
        require_once($CFG->dirroot . '/mod/assign/locallib.php');
        require_once($CFG->libdir . '/gradelib.php');

        static $assigncache = [];
        $cachekey = (int)$labdefence->course . ':' . $assignmentcmid;
        if (!array_key_exists($cachekey, $assigncache)) {
            try {
                $cm = get_coursemodule_from_id('assign', $assignmentcmid, (int)$labdefence->course, false, MUST_EXIST);
                $course = $DB->get_record('course', ['id' => (int)$labdefence->course], '*', MUST_EXIST);
                $context = \context_module::instance((int)$cm->id, MUST_EXIST);
                $assigncache[$cachekey] = new \assign($context, $cm, $course);
            } catch (\Throwable $e) {
                $assigncache[$cachekey] = null;
            }
        }
        $assign = $assigncache[$cachekey];
        if (!$assign) {
            return ['available' => false, 'submitted' => false, 'graded' => false, 'grade' => ''];
        }
        $submission = $assign->get_user_submission($userid, false);
        $submitted = $submission && (string)$submission->status === ASSIGN_SUBMISSION_STATUS_SUBMITTED;

        $grade = $assign->get_user_grade($userid, false);
        $graded = $grade && isset($grade->grade) && is_numeric($grade->grade) && (float)$grade->grade >= 0;
        $displaygrade = $graded ? format_float((float)$grade->grade, 5, true, true) : '';
        $maxgrade = (float)($assign->get_instance()->grade ?? 0);
        if ($graded && $maxgrade > 0) {
            $displaygrade .= ' / ' . format_float($maxgrade, 5, true, true);
        }
        return ['available' => true, 'submitted' => $submitted, 'graded' => $graded, 'grade' => $displaygrade];
    }

    private static function report_url(int $assignmentcmid, int $userid): string {
        if ($assignmentcmid <= 0 || $userid <= 0) {
            return '';
        }
        return (new \moodle_url('/mod/assign/view.php', [
            'id' => $assignmentcmid,
            'action' => 'grader',
            'userid' => $userid,
        ]))->out(false);
    }
}
