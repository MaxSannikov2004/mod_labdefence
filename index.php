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
 * index.php
 *
 * @package   mod_labdefence
 * @author    Andreas Hruska (andreas.hruska@tuwien.ac.at)
 * @author    Katarzyna Potocka (katarzyna.potocka@tuwien.ac.at)
 * @author    Andreas Windbichler
 * @author    Ivan Šakić
 * @copyright 2014 Academic Moodle Cooperation {@link http://www.academic-moodle-cooperation.org}
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

// Replace labdefence with the name of your module and remove this line.

require_once(dirname(dirname(dirname(__FILE__))) . '/config.php');
require_once(dirname(__FILE__) . '/lib.php');
require_once(dirname(__FILE__) . '/locallib.php');

$id = required_param('id', PARAM_INT);   // Course.

$course = $DB->get_record('course', array('id' => $id));
require_course_login($course);

$PAGE->set_pagelayout('incourse');

$event = \mod_labdefence\event\course_module_instance_list_viewed::create(
    array('context' => context_course::instance($course->id)));
$event->trigger();

// Print the header.

$PAGE->set_url('/mod/labdefence/index.php', array('id' => $course->id));
$PAGE->navbar->add(get_string("modulenameplural", "labdefence"));
$PAGE->set_title($course->fullname);
$PAGE->set_heading($course->shortname);

$params['limitedwidth'] = labdefence_get_limitedwidth();

echo $OUTPUT->header();

// Get all the appropriate data.

if (! $labdefences = get_all_instances_in_course('labdefence', $course)) {
    echo $OUTPUT->heading(get_string('nolabdefences', 'labdefence'), 2);
    echo $OUTPUT->continue_button("view.php?id=$course->id");
    echo $OUTPUT->footer();
    die();
}

$table = new html_table();

$table->head  = array();
$table->align = array();

if ($course->format == 'weeks') {
    $table->head[] = get_string('week');
    $table->align[] = 'center';
} else if ($course->format == 'topics') {
    $table->head[] = get_string('topic');
    $table->align[] = 'center';
}

$table->head[] = get_string('name');
$table->align[] = 'left';
$table->head[] = get_string('description');
$table->align[] = 'left';
$table->head[] = get_string('reg_status', 'labdefence');
$table->align[] = 'left';
$table->head[] = get_string('gradenoun');
$table->align[] = 'center';


foreach ($labdefences as $labdefence) {
    if (!$labdefence->visible) {
        // Show dimmed if the mod is hidden.
        $link = '<a class="dimmed" href="view.php?id='.$labdefence->coursemodule.'">'.format_string($labdefence->name).'</a>';
    } else {
        // Show normal if the mod is visible.
        $link = '<a href="view.php?id='.$labdefence->coursemodule.'">'.format_string($labdefence->name).'</a>';
    }

    $row = array();
    if ($course->format == 'weeks' || $course->format == 'topics') {
        $row[] = $labdefence->section;
    }

    $row[] = $link;

    $cm = get_coursemodule_from_instance('labdefence', $labdefence->id, $course->id, false, MUST_EXIST);
    $context = context_module::instance($cm->id, MUST_EXIST);

    $row[] = format_module_intro('labdefence', $labdefence, $cm->id);
    if (has_capability('mod/labdefence:viewregistrations', $context)) {
        $a = labdefence_get_counters($labdefence, $cm);
        $a->slotsmin = $labdefence->userslotsmin;
        if ($labdefence->isgrouplabdefence == LABDEFENCE_GROUPMODE_EXISTINGGROUPS) {
            $reg = get_string('mymoodle_registered_group_short', 'labdefence', $a);
            $att = get_string('mymoodle_attended_group_short', 'labdefence', $a);
            $str = '<p>'.$reg.'</p><p>'.$att.'</p>';
        } else {
            $reg = get_string('mymoodle_registered_short', 'labdefence', $a);
            $att = get_string('mymoodle_attended_short', 'labdefence', $a);
            $str = '<p>'.$reg.'</p><p>'.$att.'</p>';
        }
        $row[] = $str;
        $row[] = '-';
    } else {
        $row[] = labdefence_get_eventaction_instance_student($labdefence);
        $apps = labdefence_get_all_user_appointments($labdefence, $USER->id, false);
        $lablabels = [];
        if ($apps) {
            $labitems = $DB->get_records('labdefence_labitems', ['labdefenceid' => (int)$labdefence->id], '',
                'id,shortname,name');
            foreach ($apps as $app) {
                if ($app->grade === null || $app->grade === '') {
                    continue;
                }
                $label = isset($labitems[$app->labitemid])
                    ? format_string($labitems[$app->labitemid]->shortname ?: $labitems[$app->labitemid]->name)
                    : get_string('gradenoun');
                $lablabels[] = s($label) . ': ' . s(labdefence_clean_num($app->grade));
            }
        }
        $row[] = $lablabels ? implode(html_writer::empty_tag('br'), array_values(array_unique($lablabels))) : '-';
    }

    $table->data[] = $row;
}

echo $OUTPUT->heading(get_string('modulenameplural', 'labdefence'), 2);
echo html_writer::table($table);
echo $OUTPUT->footer();

die;
