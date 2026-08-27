<?php
// This file is part of mod_labdefence for Moodle - http://moodle.org/
//
// It is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.
//
// It is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with Moodle.  If not, see <http://www.gnu.org/licenses/>.
defined('MOODLE_INTERNAL') || die();

require_once($CFG->dirroot . '/mod/labdefence/backup/moodle2/restore_labdefence_stepslib.php');


/**
 * labdefence restore task that provides all the settings and steps to perform one complete restore of the activity
 * backup/moodle2/restore_labdefence_activity_task.class.php
 *
 * @package   mod_labdefence
 * @author    Andreas Hruska (andreas.hruska@tuwien.ac.at)
 * @author    Katarzyna Potocka (katarzyna.potocka@tuwien.ac.at)
 * @author    Andreas Windbichler
 * @author    Ivan Šakić
 * @copyright 2014 Academic Moodle Cooperation {@link http://www.academic-moodle-cooperation.org}
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class restore_labdefence_activity_task extends restore_activity_task {

    /**
     * Define (add) particular settings this activity can have
     */
    protected function define_my_settings() {
        // No particular settings for this activity.
    }

    /**
     * Define (add) particular steps this activity can have
     */
    protected function define_my_steps() {
        // Lab Defence only has one structure step.
        $this->add_step(new restore_labdefence_activity_structure_step('labdefence_structure', 'labdefence.xml'));
    }

    /**
     * Define the contents in the activity that must be
     * processed by the link decoder
     */
    public static function define_decode_contents() {
        $contents = array();

        $contents[] = new restore_decode_content('labdefence', array('intro'), 'labdefence');

        return $contents;
    }

    /**
     * Define the decoding rules for links belonging
     * to the activity to be executed by the link decoder
     */
    public static function define_decode_rules() {
        $rules = array();

        $rules[] = new restore_decode_rule('LABDEFENCEVIEWBYID', '/mod/labdefence/view.php?id=$1', 'course_module');
        $rules[] = new restore_decode_rule('LABDEFENCEINDEX', '/mod/labdefence/index.php?id=$1', 'course');

        return $rules;

    }

    /**
     * Define the restore log rules that will be applied
     * by the {@link restore_logs_processor} when restoring
     * labdefence logs. It must return one array
     * of {@link restore_log_rule} objects
     */
    public static function define_restore_log_rules() {
        $rules = array();

        $rules[] = new restore_log_rule('labdefence', 'myview', 'view.php?id={course_module}', '{labdefence}');
        $rules[] = new restore_log_rule('labdefence', 'allview', 'view.php?id={course_module}', '{labdefence}');
        $rules[] = new restore_log_rule('labdefence', 'studview', 'view.php?id={course_module}', '{labdefence}');
        $rules[] = new restore_log_rule('labdefence', 'statusview', 'view.php?id={course_module}', '{labdefence}');

        $rules[] = new restore_log_rule('labdefence', 'add', 'view.php?id={course_module}', '{labdefence}');
        $rules[] = new restore_log_rule('labdefence', 'edit', 'view.php?id={course_module}', '{labdefence}');
        $rules[] = new restore_log_rule('labdefence', 'delete', 'view.php?id={course_module}', '{labdefence}');
        $rules[] = new restore_log_rule('labdefence', 'eval', 'view.php?id={course_module}', '{labdefence}');
        $rules[] = new restore_log_rule('labdefence', 'register', 'view.php?id={course_module}', '{labdefence}');
        $rules[] = new restore_log_rule('labdefence', 'reregister', 'view.php?id={course_module}', '{labdefence}');
        $rules[] = new restore_log_rule('labdefence', 'unregister', 'view.php?id={course_module}', '{labdefence}');

        return $rules;
    }

    /**
     * Define the restore log rules that will be applied
     * by the {@link restore_logs_processor} when restoring
     * course logs. It must return one array
     * of {@link restore_log_rule} objects
     *
     * Note this rules are applied when restoring course logs
     * by the restore final task, but are defined here at
     * activity level. All them are rules not linked to any module instance (cmid = 0)
     */
    public static function define_restore_log_rules_for_course() {
        $rules = array();

        return $rules;
    }

    /**
     * If there is no instance's groupingid - which can only be the case
     * if either the backup instance was not in groupmode or the backup option "no groups and groupings"
     * was selected - the groupmode is set to none.
     */
    public function after_restore() {
        global $DB;

        $labdefenceid = $this->get_activityid();
        $courseid = $this->get_courseid();
        $cm = get_coursemodule_from_instance('labdefence', $labdefenceid, $courseid, false, MUST_EXIST);
        if (!$cm->groupingid) {
            $DB->set_field_select('course_modules', 'groupmode', '0',  'id = :cmid',
                    array('cmid' => $cm->id));
            $DB->set_field_select('labdefence', 'isgrouplabdefence', '0',  'id = :labdefenceid',
                    array('labdefenceid' => $labdefenceid));
        }
    }
}
