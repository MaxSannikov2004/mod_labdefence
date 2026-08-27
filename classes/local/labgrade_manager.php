<?php
// This file is part of Moodle - http://moodle.org/.

namespace mod_labdefence\local;

defined('MOODLE_INTERNAL') || die();

/**
 * Gradebook projection for Lab Defence Mode.
 *
 * labdefence_slot_appointments.grade + labitemid is the source of truth;
 * Gradebook is rebuilt from it by regrade_all().
 *
 * @package mod_labdefence
 * @copyright 2026
 * @license http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class labgrade_manager {
    public static function update_user_grade(\stdClass $labdefence, \stdClass $labitem, int $userid,
            ?float $grade, string $feedback = '', ?int $datesubmitted = null): int {
        global $CFG;
        require_once($CFG->libdir . '/gradelib.php');
        if ($grade !== null && (!is_finite($grade) || $grade < 0 || $grade > (float)$labitem->grademax)) {
            throw new \moodle_exception('labgradeoutofrange', 'labdefence');
        }
        $gradeobj = (object)[
            'userid' => $userid,
            'rawgrade' => $grade,
            'feedback' => $feedback,
            'feedbackformat' => FORMAT_PLAIN,
            'dategraded' => time(),
        ];
        if ($datesubmitted !== null) {
            $gradeobj->datesubmitted = $datesubmitted;
        }
        $itemparams = [
            'itemname' => $labdefence->name . ': ' . $labitem->name,
            'gradetype' => GRADE_TYPE_VALUE,
            'grademin' => 0,
            'grademax' => (float)$labitem->grademax,
        ];
        // Detect an item-level Gradebook lock explicitly before projection.
        // grade_update() also has a locked-item return code, but checking here makes
        // the contract deterministic across projection paths and Moodle patch levels.
        $gradeitem = \grade_item::fetch([
            'courseid' => (int)$labdefence->course,
            'itemtype' => 'mod',
            'itemmodule' => 'labdefence',
            'iteminstance' => (int)$labdefence->id,
            'itemnumber' => (int)$labitem->itemnumber,
        ]);
        if ($gradeitem && $gradeitem->is_locked()) {
            return GRADE_UPDATE_ITEM_LOCKED;
        }
        return grade_update('mod/labdefence', (int)$labdefence->course, 'mod', 'labdefence', (int)$labdefence->id,
            (int)$labitem->itemnumber, $gradeobj, $itemparams);
    }

    public static function reset_user_grade(\stdClass $labdefence, \stdClass $labitem, int $userid): int {
        return self::update_user_grade($labdefence, $labitem, $userid, null, '');
    }

    /**
     * Re-project one user's laboratory grade from the latest graded appointment.
     * This also handles changing an evaluated appointment back to no-show: an
     * older explicit re-defence grade becomes authoritative, or the Gradebook
     * value is cleared when no graded attempt remains.
     */
    public static function regrade_user_lab(\stdClass $labdefence, \stdClass $labitem, int $userid): int {
        global $DB;
        $sql = 'SELECT a.id, a.grade, a.feedback, s.starttime
                  FROM {labdefence_slot_appointments} a
                  JOIN {labdefence_slots} s ON s.id = a.slotid
                 WHERE s.labdefenceid = :labdefenceid
                   AND a.userid = :userid
                   AND a.labitemid = :labitemid
                   AND a.grade IS NOT NULL
              ORDER BY a.id DESC';
        $rows = $DB->get_records_sql($sql, [
            'labdefenceid' => (int)$labdefence->id,
            'userid' => $userid,
            'labitemid' => (int)$labitem->id,
        ], 0, 1);
        if ($rows) {
            $row = reset($rows);
            return self::update_user_grade($labdefence, $labitem, $userid, (float)$row->grade,
                (string)$row->feedback, (int)$row->starttime);
        }
        return self::reset_user_grade($labdefence, $labitem, $userid);
    }

    public static function reset_all(\stdClass $labdefence): bool {
        global $CFG;
        require_once($CFG->libdir . '/gradelib.php');
        $ok = true;
        foreach (labitem_manager::get_all((int)$labdefence->id, false) as $labitem) {
            $params = [
                'itemname' => $labdefence->name . ': ' . $labitem->name,
                'gradetype' => GRADE_TYPE_VALUE,
                'grademin' => 0,
                'grademax' => (float)$labitem->grademax,
                'reset' => true,
            ];
            $status = grade_update('mod/labdefence', (int)$labdefence->course, 'mod', 'labdefence', (int)$labdefence->id,
                (int)$labitem->itemnumber, null, $params);
            $ok = $ok && $status === GRADE_UPDATE_OK;
        }
        return $ok;
    }

    public static function delete_all_items(\stdClass $labdefence): bool {
        global $CFG;
        require_once($CFG->libdir . '/gradelib.php');
        $ok = true;
        foreach (labitem_manager::get_all((int)$labdefence->id, false) as $labitem) {
            $status = grade_update('mod/labdefence', (int)$labdefence->course, 'mod', 'labdefence', (int)$labdefence->id,
                (int)$labitem->itemnumber, null, ['deleted' => 1]);
            $ok = $ok && $status === GRADE_UPDATE_OK;
        }
        return $ok;
    }

    /**
     * Rebuild all lab grade values using the latest graded appointment id as
     * the deterministic v1 authority for each (userid, labitemid).
     */
    public static function regrade_all(\stdClass $labdefence): bool {
        global $DB;
        labitem_manager::sync_grade_items($labdefence);
        if (!self::reset_all($labdefence)) {
            return false;
        }
        $labitems = labitem_manager::get_all((int)$labdefence->id, false);
        $byid = [];
        foreach ($labitems as $labitem) {
            $byid[(int)$labitem->id] = $labitem;
        }
        if (!$byid) {
            return true;
        }
        $sql = 'SELECT a.id, a.userid, a.labitemid, a.grade, a.feedback, s.starttime
                  FROM {labdefence_slot_appointments} a
                  JOIN {labdefence_slots} s ON s.id = a.slotid
                 WHERE s.labdefenceid = :labdefenceid
                   AND a.labitemid IS NOT NULL
                   AND a.grade IS NOT NULL
              ORDER BY a.userid ASC, a.labitemid ASC, a.id DESC';
        $rows = $DB->get_records_sql($sql, ['labdefenceid' => (int)$labdefence->id]);
        $seen = [];
        $ok = true;
        foreach ($rows as $row) {
            $key = (int)$row->userid . ':' . (int)$row->labitemid;
            if (isset($seen[$key]) || !isset($byid[(int)$row->labitemid])) {
                continue;
            }
            $seen[$key] = true;
            $status = self::update_user_grade($labdefence, $byid[(int)$row->labitemid], (int)$row->userid,
                (float)$row->grade, (string)$row->feedback, (int)$row->starttime);
            $ok = $ok && $status === GRADE_UPDATE_OK;
        }
        return $ok;
    }
}
