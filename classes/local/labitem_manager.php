<?php
// This file is part of Moodle - http://moodle.org/.

namespace mod_labdefence\local;

defined('MOODLE_INTERNAL') || die();

/**
 * Domain service for Lab Defence laboratory definitions.
 *
 * itemnumber is an immutable Gradebook identity. sortorder and names may change
 * without changing itemnumber.
 *
 * @package mod_labdefence
 * @copyright 2026
 * @license http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class labitem_manager {
    /** @return \stdClass[] */
    public static function get_all(int $labdefenceid, bool $enabledonly = true): array {
        global $DB;
        $conditions = ['labdefenceid' => $labdefenceid];
        if ($enabledonly) {
            $conditions['enabled'] = 1;
        }
        return array_values($DB->get_records('labdefence_labitems', $conditions, 'sortorder ASC, itemnumber ASC, id ASC'));
    }

    public static function get(int $labdefenceid, int $labitemid): \stdClass {
        global $DB;
        return $DB->get_record('labdefence_labitems', ['id' => $labitemid, 'labdefenceid' => $labdefenceid], '*', MUST_EXIST);
    }

    public static function validate_for_labdefence(int $labdefenceid, int $labitemid, bool $requireenabled = true): \stdClass {
        $labitem = self::get($labdefenceid, $labitemid);
        if ($requireenabled && empty($labitem->enabled)) {
            throw new \moodle_exception('labitemdisabled', 'labdefence');
        }
        return $labitem;
    }

    public static function create(int $labdefenceid, string $shortname, string $name, float $grademax,
            ?int $sortorder = null, ?int $assignmentcmid = null, int $reportreadiness = 0,
            ?array $assignmentcmids = null): int {
        global $DB;
        $labdefence = $DB->get_record('labdefence', ['id' => $labdefenceid], '*', MUST_EXIST);
        self::validate_definition($shortname, $name, $grademax);
        [$assignmentcmid, $assignmentcmids] = self::prepare_report_links(
            $labdefence, $assignmentcmid, $reportreadiness, $assignmentcmids
        );

        $factory = \core\lock\lock_config::get_lock_factory('mod_labdefence_labitems');
        $lock = $factory->get_lock('labitems:' . $labdefenceid, 30);
        if (!$lock) {
            throw new \moodle_exception('labitemlockfailed', 'labdefence');
        }
        try {
            $transaction = $DB->start_delegated_transaction();
            try {
                self::assert_shortname_unique($labdefenceid, $shortname);
                $maxitemnumber = (int)$DB->get_field_sql(
                    'SELECT COALESCE(MAX(itemnumber), 0) FROM {labdefence_labitems} WHERE labdefenceid = :labdefenceid',
                    ['labdefenceid' => $labdefenceid]
                );
                if ($sortorder === null) {
                    $sortorder = (int)$DB->get_field_sql(
                        'SELECT COALESCE(MAX(sortorder), -1) + 1 FROM {labdefence_labitems} WHERE labdefenceid = :labdefenceid',
                        ['labdefenceid' => $labdefenceid]
                    );
                }
                $now = time();
                $record = (object)[
                    'labdefenceid' => $labdefenceid,
                    'itemnumber' => $maxitemnumber + 1,
                    'shortname' => trim($shortname),
                    'name' => trim($name),
                    'grademax' => $grademax,
                    'assignmentcmid' => $assignmentcmid,
                    'reportreadiness' => $reportreadiness,
                    'sortorder' => $sortorder,
                    'enabled' => 1,
                    'timecreated' => $now,
                    'timemodified' => $now,
                ];
                $id = (int)$DB->insert_record('labdefence_labitems', $record);
                $record->id = $id;
                if ($assignmentcmids !== null) {
                    labvariant_manager::sync_assignments($labdefence, $id, $assignmentcmids);
                }
                self::assert_grade_status(self::sync_grade_item($labdefence, $record));
                $transaction->allow_commit();
                return $id;
            } catch (\Throwable $e) {
                $transaction->rollback($e);
                throw $e;
            }
        } finally {
            $lock->release();
        }
    }

    public static function update(int $labdefenceid, int $labitemid, string $shortname, string $name,
            float $grademax, int $sortorder, bool $enabled = true, ?int $assignmentcmid = null,
            int $reportreadiness = 0, ?array $assignmentcmids = null): void {
        global $DB;
        $labdefence = $DB->get_record('labdefence', ['id' => $labdefenceid], '*', MUST_EXIST);
        self::validate_definition($shortname, $name, $grademax);
        [$assignmentcmid, $assignmentcmids] = self::prepare_report_links(
            $labdefence, $assignmentcmid, $reportreadiness, $assignmentcmids
        );

        $factory = \core\lock\lock_config::get_lock_factory('mod_labdefence_labitems');
        $lock = $factory->get_lock('labitems:' . $labdefenceid, 30);
        if (!$lock) {
            throw new \moodle_exception('labitemlockfailed', 'labdefence');
        }
        try {
            $labitem = self::get($labdefenceid, $labitemid);
            self::assert_shortname_unique($labdefenceid, $shortname, $labitemid);
            $maxgrade = self::get_max_existing_grade($labdefence, $labitem);
            if ($maxgrade !== null && $grademax + 0.000001 < $maxgrade) {
                throw new \moodle_exception('labgrademaxbelowexisting', 'labdefence', '', $maxgrade);
            }

            $labitem->shortname = trim($shortname);
            $labitem->name = trim($name);
            $labitem->grademax = $grademax;
            $labitem->assignmentcmid = $assignmentcmid;
            $labitem->reportreadiness = $reportreadiness;
            $labitem->sortorder = $sortorder;
            $labitem->enabled = $enabled ? 1 : 0;
            $labitem->timemodified = time();

            $transaction = $DB->start_delegated_transaction();
            try {
                $DB->update_record('labdefence_labitems', $labitem);
                if ($assignmentcmids !== null) {
                    labvariant_manager::sync_assignments($labdefence, $labitemid, $assignmentcmids);
                }
                self::assert_grade_status(self::sync_grade_item($labdefence, $labitem));
                $transaction->allow_commit();
            } catch (\Throwable $e) {
                $transaction->rollback($e);
                throw $e;
            }
        } finally {
            $lock->release();
        }
    }

    public static function disable(int $labdefenceid, int $labitemid): void {
        global $DB;
        $lock = self::acquire_structure_lock($labdefenceid);
        try {
            $labitem = self::get($labdefenceid, $labitemid);
            $labitem->enabled = 0;
            $labitem->timemodified = time();
            $DB->update_record('labdefence_labitems', $labitem);
        } finally {
            $lock->release();
        }
    }

    public static function enable(int $labdefenceid, int $labitemid): void {
        global $DB;
        $lock = self::acquire_structure_lock($labdefenceid);
        try {
            $labdefence = $DB->get_record('labdefence', ['id' => $labdefenceid], '*', MUST_EXIST);
            $labitem = self::get($labdefenceid, $labitemid);
            $labitem->enabled = 1;
            $labitem->timemodified = time();
            $transaction = $DB->start_delegated_transaction();
            try {
                $DB->update_record('labdefence_labitems', $labitem);
                self::assert_grade_status(self::sync_grade_item($labdefence, $labitem));
                $transaction->allow_commit();
            } catch (\Throwable $e) {
                $transaction->rollback($e);
                throw $e;
            }
        } finally {
            $lock->release();
        }
    }

    /**
     * Hard-deletes only a never-used definition with no Gradebook values.
     */
    public static function delete_if_unused(int $labdefenceid, int $labitemid): bool {
        global $DB;
        $lock = self::acquire_structure_lock($labdefenceid);
        try {
            $labdefence = $DB->get_record('labdefence', ['id' => $labdefenceid], '*', MUST_EXIST);
            $labitem = self::get($labdefenceid, $labitemid);
            if ($DB->record_exists('labdefence_slot_appointments', ['labitemid' => $labitemid]) ||
                    $DB->record_exists('labdefence_slot_queues', ['labitemid' => $labitemid]) ||
                    self::grade_item_has_values($labdefence, $labitem)) {
                $labitem->enabled = 0;
                $labitem->timemodified = time();
                $DB->update_record('labdefence_labitems', $labitem);
                return false;
            }
            $transaction = $DB->start_delegated_transaction();
            try {
                $DB->delete_records('labdefence_lab_reopens', ['labitemid' => $labitemid]);
                $DB->delete_records('labdefence_labvariants', ['labitemid' => $labitemid]);
                self::assert_grade_status(self::delete_grade_item($labdefence, $labitem));
                $DB->delete_records('labdefence_labitems', ['id' => $labitemid]);
                $transaction->allow_commit();
                return true;
            } catch (\Throwable $e) {
                $transaction->rollback($e);
                throw $e;
            }
        } finally {
            $lock->release();
        }
    }

    /** Acquire the activity-wide structural lock used by every lab definition mutation. */
    private static function acquire_structure_lock(int $labdefenceid): \core\lock\lock {
        $factory = \core\lock\lock_config::get_lock_factory('mod_labdefence_labitems');
        $lock = $factory->get_lock('labitems:' . $labdefenceid, 30);
        if (!$lock) {
            throw new \moodle_exception('labitemlockfailed', 'labdefence');
        }
        return $lock;
    }

    /**
     * Validate report readiness and normalize legacy single-Assignment versus
     * multi-Assignment variant configuration.
     *
     * @return array{0:?int,1:?array}
     */
    private static function prepare_report_links(\stdClass $labdefence, ?int $assignmentcmid,
            int $reportreadiness, ?array $assignmentcmids): array {
        if (!in_array($reportreadiness, [
                lab_report_readiness_service::NONE,
                lab_report_readiness_service::SUBMITTED,
                lab_report_readiness_service::GRADED,
            ], true)) {
            throw new \moodle_exception('labreportreadinessinvalid', 'labdefence');
        }

        if ($assignmentcmids !== null) {
            $assignmentcmids = array_values(array_unique(array_filter(array_map('intval', $assignmentcmids))));
            foreach ($assignmentcmids as $cmid) {
                lab_report_readiness_service::validate_assignmentcm($labdefence, $cmid);
            }
            if ($reportreadiness !== lab_report_readiness_service::NONE && !$assignmentcmids) {
                throw new \moodle_exception('labassignmentrequired', 'labdefence');
            }
            if (count($assignmentcmids) > 1 && $reportreadiness === lab_report_readiness_service::NONE) {
                throw new \moodle_exception('labvariantsreadinessrequired', 'labdefence');
            }
            // Preserve the established single-Assignment semantics (including
            // readiness NONE). The variant table is only authoritative when a
            // logical lab actually has multiple report levels.
            if (count($assignmentcmids) <= 1) {
                return [$assignmentcmids ? (int)reset($assignmentcmids) : null, []];
            }
            return [null, $assignmentcmids];
        }

        $assignmentcmid = lab_report_readiness_service::validate_assignmentcm($labdefence, $assignmentcmid);
        if ($reportreadiness !== lab_report_readiness_service::NONE && !$assignmentcmid) {
            throw new \moodle_exception('labassignmentrequired', 'labdefence');
        }
        return [$assignmentcmid, null];
    }

    public static function sync_grade_items(\stdClass $labdefence): void {
        foreach (self::get_all((int)$labdefence->id, false) as $labitem) {
            self::assert_grade_status(self::sync_grade_item($labdefence, $labitem));
        }
    }

    public static function sync_grade_item(\stdClass $labdefence, \stdClass $labitem): int {
        global $CFG;
        require_once($CFG->libdir . '/gradelib.php');
        $params = [
            'itemname' => $labdefence->name . ': ' . $labitem->name,
            'gradetype' => GRADE_TYPE_VALUE,
            'grademin' => 0,
            'grademax' => (float)$labitem->grademax,
        ];
        return grade_update('mod/labdefence', (int)$labdefence->course, 'mod', 'labdefence', (int)$labdefence->id,
            (int)$labitem->itemnumber, null, $params);
    }

    private static function delete_grade_item(\stdClass $labdefence, \stdClass $labitem): int {
        global $CFG;
        require_once($CFG->libdir . '/gradelib.php');
        return grade_update('mod/labdefence', (int)$labdefence->course, 'mod', 'labdefence', (int)$labdefence->id,
            (int)$labitem->itemnumber, null, ['deleted' => 1]);
    }

    private static function assert_grade_status(int $status): void {
        if ($status === GRADE_UPDATE_OK) {
            return;
        }
        if ($status === GRADE_UPDATE_ITEM_LOCKED) {
            throw new \moodle_exception('labgradeitemlocked', 'labdefence');
        }
        throw new \moodle_exception('labgradebookupdatefailed', 'labdefence', '', $status);
    }

    private static function validate_definition(string $shortname, string $name, float $grademax): void {
        $shortname = trim($shortname);
        $name = trim($name);
        if ($shortname === '' || $name === '') {
            throw new \moodle_exception('labitemnamerequired', 'labdefence');
        }
        if (\core_text::strlen($shortname) > 100 || \core_text::strlen($name) > 255) {
            throw new \moodle_exception('labitemnametoolong', 'labdefence');
        }
        if (!is_finite($grademax) || $grademax <= 0 || $grademax > 99999.99999) {
            throw new \moodle_exception('labgrademaxinvalid', 'labdefence');
        }
    }

    private static function assert_shortname_unique(int $labdefenceid, string $shortname, int $excludeid = 0): void {
        global $DB;
        $params = [
            'labdefenceid' => $labdefenceid,
            'shortname' => \core_text::strtolower(trim($shortname)),
        ];
        $where = 'labdefenceid = :labdefenceid AND LOWER(shortname) = :shortname';
        if ($excludeid > 0) {
            $where .= ' AND id <> :excludeid';
            $params['excludeid'] = $excludeid;
        }
        if ($DB->record_exists_select('labdefence_labitems', $where, $params)) {
            throw new \moodle_exception('labitemshortnameduplicate', 'labdefence');
        }
    }

    private static function get_grade_item(\stdClass $labdefence, \stdClass $labitem) {
        global $CFG;
        require_once($CFG->libdir . '/gradelib.php');
        return \grade_item::fetch([
            'courseid' => (int)$labdefence->course,
            'itemtype' => 'mod',
            'itemmodule' => 'labdefence',
            'iteminstance' => (int)$labdefence->id,
            'itemnumber' => (int)$labitem->itemnumber,
        ]);
    }

    private static function get_max_existing_grade(\stdClass $labdefence, \stdClass $labitem): ?float {
        global $DB;
        $values = [];

        // Appointment data is authoritative. Do not allow a lower maximum merely because
        // the Gradebook projection is missing/stale after an interrupted operation.
        $local = $DB->get_field_sql(
            'SELECT MAX(a.grade)
               FROM {labdefence_slot_appointments} a
               JOIN {labdefence_slots} s ON s.id = a.slotid
              WHERE s.labdefenceid = :labdefenceid AND a.labitemid = :labitemid AND a.grade IS NOT NULL',
            ['labdefenceid' => (int)$labdefence->id, 'labitemid' => (int)$labitem->id]
        );
        if ($local !== false && $local !== null) {
            $values[] = (float)$local;
        }

        $item = self::get_grade_item($labdefence, $labitem);
        if ($item) {
            $gradebookraw = $DB->get_field_sql(
                'SELECT MAX(rawgrade) FROM {grade_grades} WHERE itemid = :itemid AND rawgrade IS NOT NULL',
                ['itemid' => (int)$item->id]
            );
            if ($gradebookraw !== false && $gradebookraw !== null) {
                $values[] = (float)$gradebookraw;
            }
            // A teacher can override a projected module grade in Gradebook. Treat a
            // persisted finalgrade as existing grade history too, so lowering grademax
            // cannot invalidate a value that is still visible to the course.
            $gradebookfinal = $DB->get_field_sql(
                'SELECT MAX(finalgrade) FROM {grade_grades} WHERE itemid = :itemid AND finalgrade IS NOT NULL',
                ['itemid' => (int)$item->id]
            );
            if ($gradebookfinal !== false && $gradebookfinal !== null) {
                $values[] = (float)$gradebookfinal;
            }
        }
        return $values ? max($values) : null;
    }

    private static function grade_item_has_values(\stdClass $labdefence, \stdClass $labitem): bool {
        global $DB;
        $item = self::get_grade_item($labdefence, $labitem);
        return $item && $DB->record_exists_select('grade_grades',
            'itemid = :itemid AND (rawgrade IS NOT NULL OR finalgrade IS NOT NULL OR feedback IS NOT NULL)',
            ['itemid' => (int)$item->id]);
    }
}
