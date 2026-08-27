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

/**
 * backup/moodle2/backup_labdefence_activity_task.class.php
 *
 * @package   mod_labdefence
 * @author    Andreas Hruska (andreas.hruska@tuwien.ac.at)
 * @author    Katarzyna Potocka (katarzyna.potocka@tuwien.ac.at)
 * @author    Andreas Windbichler
 * @author    Ivan Šakić
 * @copyright 2014 Academic Moodle Cooperation {@link http://www.academic-moodle-cooperation.org}
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

require_once($CFG->dirroot . '/mod/labdefence/backup/moodle2/backup_labdefence_stepslib.php'); // Because it exists (must).

/**
 * labdefence backup task that provides all the settings and steps to perform one
 * complete backup of the activity
 */
class backup_labdefence_activity_task extends backup_activity_task {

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
        $this->add_step(new backup_labdefence_activity_structure_step('labdefence_structure', 'labdefence.xml'));
    }

    /**
     * Code the transformations to perform in the activity in
     * order to get transportable (encoded) links
     */
    public static function encode_content_links($content) {
        global $CFG;

        $base = preg_quote($CFG->wwwroot, "/");

        // Link to the list of labdefences.
        $search = "/(" . $base . "\/mod\/labdefence\/index.php\?id\=)([0-9]+)/";
        $content = preg_replace($search, '$@LABDEFENCEINDEX*$2@$', $content);

        // Link to labdefence view by moduleid.
        $search = "/(" . $base . "\/mod\/labdefence\/view.php\?id\=)([0-9]+)/";
        $content = preg_replace($search, '$@LABDEFENCEVIEWBYID*$2@$', $content);

        return $content;
    }
}
