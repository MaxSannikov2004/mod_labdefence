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
 * view.php
 *
 * @package   mod_labdefence
 * @author    Andreas Hruska (andreas.hruska@tuwien.ac.at)
 * @author    Katarzyna Potocka (katarzyna.potocka@tuwien.ac.at)
 * @author    Thomas Niedermaier (thomas.niedermaier@meduniwien.ac.at)
 * @author    Andreas Windbichler
 * @author    Ivan Šakić
 * @copyright 2014 Academic Moodle Cooperation {@link http://www.academic-moodle-cooperation.org}
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require_once(dirname(dirname(dirname(__FILE__))) . '/config.php');
require_once(__DIR__ . '/constants.php');
require_once(dirname(__FILE__) . '/../../calendar/lib.php');
require_once(dirname(__FILE__) . '/lib.php');
require_once(dirname(__FILE__) . '/view_lib.php');
require_once(dirname(__FILE__) . '/locallib.php');
require_once($CFG->libdir.'/completionlib.php');

$instance = labdefence_get_course_module_data_new();

require_login($instance->course, false, $instance->cm);

$params = labdefence_load_params($instance);
$canviewall = has_capability('mod/labdefence:viewallslots', $instance->context);
$canviewmy = has_capability('mod/labdefence:viewmyslots', $instance->context);

$params['onlymyteacherslots'] = (!$canviewall && $canviewmy);

if (isset($SESSION->labdefence_new_instance)) {
    if ($params['mode'] == LABDEFENCE_TAB_APPOINTMENTS_VIEW &&
            ("".$SESSION->labdefence_new_instance == "".$instance->labdefence->id)) {
        $SESSION->labdefence_new_instance = null;
        if (!empty($instance->labdefence->labdefencemode)
                && has_capability('mod/labdefence:manageschedule', $instance->context)) {
            $redirecturl = new moodle_url('/mod/labdefence/schedule.php', array('id' => $params['id'], 'view' => 'builder'));
        } else {
            $redirecturl = new moodle_url('/mod/labdefence/slots_add.php', array('id' => $params['id']));
        }
        redirect($redirecturl);
    }
}

$url = labdefence_create_url($params);
$PAGE->set_url($url);
$PAGE->set_context($instance->context);
$PAGE->set_title($instance->labdefence->name);
$PAGE->set_heading($instance->course->fullname);
$PAGE->set_activity_record($instance->labdefence);

$params['limitedwidth'] = labdefence_get_limitedwidth();
$params['labdefencemode'] = !empty($instance->labdefence->labdefencemode);
$islabdefence = !empty($instance->labdefence->labdefencemode);
$islabstaff = $islabdefence && ($canviewall || $canviewmy
    || has_capability('mod/labdefence:evalslots', $instance->context));
if ($islabstaff && $params['mode'] === LABDEFENCE_TAB_APPOINTMENTS_VIEW) {
    $PAGE->add_body_class('labdefence-labdefence-wide-page');
}

if ($instance->labdefence->hidecalendar != 1) {
    if (!$DB->record_exists('block_instances', array('parentcontextid' => $instance->context->id, 'blockname' => 'calendar_month'))) {
        $labdefenceoutput = $PAGE->get_renderer('mod_labdefence');
        if ($PAGE->blocks->is_known_block_type('calendar_month')) {
            $PAGE->blocks->add_block('calendar_month', 'side-pre', 2, 0);
        }
    }
} else {
    $DB->delete_records('block_instances', array('parentcontextid' => $instance->context->id, 'blockname' => 'calendar_month'));
}

// Completion.
$completion = new completion_info($instance->course);
$completion->set_module_viewed($instance->cm);

echo $OUTPUT->header();

echo $OUTPUT->box_start('', 'labdefence_main_cointainer');
if ($islabstaff) {
    echo html_writer::start_div('labdefence-labdefence labdefence-labdefence--coordinator mb-3');
    echo labdefence_labdefence_primary_nav((int)$instance->cm->id, 'defences', $instance->context);
    echo html_writer::end_div();
} else if (!$islabdefence && has_capability('mod/labdefence:manageschedule', $instance->context)) {
    $scheduleurl = new moodle_url('/mod/labdefence/schedule.php', ['id' => $instance->cm->id, 'view' => 'week']);
    echo html_writer::div(html_writer::link($scheduleurl, get_string('schedulemanage', 'labdefence'),
        ['class' => 'btn btn-secondary']), 'mb-3');
}
switch ($params['mode']) {
    case LABDEFENCE_TAB_APPOINTMENTS_VIEW:
        if ($canviewall || $canviewmy) {
            $event = \mod_labdefence\event\slot_viewed::create(
                array(
                    'objectid' => $PAGE->cm->id,
                    'context' => $PAGE->context,
                )
            );
            $event->trigger();
            if ($islabstaff) {
                $viewmodel = \mod_labdefence\local\presentation\coordinator_defences::build($instance);
                if (has_capability('mod/labdefence:evalslots', $instance->context)) {
                    $PAGE->requires->js_call_amd('mod_labdefence/labgrading', 'init', [(int)$instance->cm->id]);
                }
                echo $OUTPUT->render_from_template('mod_labdefence/lab/coordinator_defences', $viewmodel);
            } else {
                echo labdefence_generate_appointments_view($params, $instance);
            }
        } else {
            throw new \coding_exception('You do not have the permission to view this page!');
        }
    break;
    case LABDEFENCE_TAB_STUDENT_VIEW:
        if (has_capability('mod/labdefence:viewstudentview', $instance->context)) {
            $event = \mod_labdefence\event\course_module_viewed::create(
                array(
                    'objectid' => $PAGE->cm->instance,
                    'context' => $PAGE->context,
                )
            );
            $event->add_record_snapshot('course', $PAGE->course);
            $event->trigger();
            echo labdefence_generate_student_view($params, $instance);
        } else {
            throw new \coding_exception('You do not have the permission to view this page!');
        }
    break;
    case LABDEFENCE_TAB_REGISTRATION_STATUS_VIEW:
        if (has_capability('mod/labdefence:viewregistrations', $instance->context)) {
            $event = \mod_labdefence\event\registrations_viewed::create(
                array(
                    'objectid' => $PAGE->cm->id,
                    'context' => $PAGE->context,
                )
            );
            $event->trigger();
            echo labdefence_generate_registration_status_view($params, $instance);
        } else {
            throw new \coding_exception('You do not have the permission to view this page!');
        }
    break;
    case LABDEFENCE_ASSIGNMENT_VIEW:
        if (has_capability('mod/labdefence:assignslots', $instance->context)) {
            echo labdefence_generate_assignment_view($params, $instance);
        } else {
            throw new \coding_exception('You do not have the permission to view this page!');
        }
    break;
    default:
        throw new \coding_exception("Invalid view mode: {$params['mode']}");
    break;
}
echo $OUTPUT->box_end();
echo $OUTPUT->footer();

// Utility functions.

function labdefence_create_url($params, $short = false) {
    $url = new moodle_url('/mod/labdefence/view.php');
    $url->param('id', $params['id']);
    if (!$short) {
        if ($params['mode'] !== 0) {
            $url->param('mode', $params['mode']);
        }
        if ($params['sort'] !== 'datetime') {
            $url->param('sort', $params['sort']);
        }
        if ($params['dir'] !== 'ASC') {
            $url->param('dir', $params['dir']);
        }
        if (!empty($params['layout']) && $params['layout'] !== 'list') {
            $url->param('layout', $params['layout']);
        }
        if (!empty($params['weekstart'])) {
            $url->param('weekstart', (int)$params['weekstart']);
        }
        if (!empty($params['mentor'])) {
            $url->param('mentor', (int)$params['mentor']);
        }
    }
    return $url;
}

function labdefence_load_params($instance) {

    $params = array();
    $params['id'] = required_param('id', PARAM_INT);
    $params['mode'] = optional_param('mode', 0, PARAM_INT);
    $params['group'] = optional_param('group', 0, PARAM_INT);

    if ($params['mode'] == 0) {
        if (has_capability('mod/labdefence:addslots', $instance->context, null, true)) {
            $params['mode'] = LABDEFENCE_TAB_APPOINTMENTS_VIEW;
        } else {
            $params['mode'] = LABDEFENCE_TAB_STUDENT_VIEW;
        }
    }

    switch ($params['mode']) {
        case LABDEFENCE_TAB_APPOINTMENTS_VIEW:
        case LABDEFENCE_TAB_STUDENT_VIEW:
            $params['sort'] = optional_param('sort', 'datetime', PARAM_ALPHA);
        break;
        case LABDEFENCE_TAB_REGISTRATION_STATUS_VIEW:
            $params['sort'] = optional_param('sort', '', PARAM_ALPHA);
        break;
        case LABDEFENCE_ASSIGNMENT_VIEW:
            $params['assignid'] = required_param('assignid', PARAM_INT);
            $params['sort'] = optional_param('sort', 'datetime', PARAM_ALPHA);
        break;
    }

    // Optional layout switch.
    // If not explicitly requested, default to grid for students and for teachers in appointments view.
    $layout = optional_param('layout', '', PARAM_ALPHA);
    if ($layout === '') {
        if ($params['mode'] == LABDEFENCE_TAB_STUDENT_VIEW) {
            $layout = 'grid';
        } else if ($params['mode'] == LABDEFENCE_TAB_APPOINTMENTS_VIEW
                && has_capability('mod/labdefence:viewregistrations', $instance->context, null, false)) {
            $layout = 'grid';
        } else {
            $layout = 'list';
        }
    }
    $params['layout'] = $layout;

    // Optional week selector (used in student grid view).
    $params['weekstart'] = optional_param('weekstart', 0, PARAM_INT);

    // Optional mentor filter (used in grid views). When a curator is explicitly
    // assigned to slots, open the appointments grid on their own slots by
    // default. Passing mentor=0 still shows all slots for privileged users.
    $mentorparam = optional_param('mentor', -1, PARAM_INT);
    $params['mentor'] = ($mentorparam >= 0) ? (int)$mentorparam : 0;
    // Preserve the difference between an omitted mentor filter and an explicit mentor=0 (All mentors).
    // Student grid defaulting must not override an explicit request to show all mentors.
    $params['mentorexplicit'] = ($mentorparam >= 0);
    if ($mentorparam < 0 && $params['mode'] == LABDEFENCE_TAB_APPOINTMENTS_VIEW && $params['layout'] === 'grid') {
        global $DB, $USER;
        $hasownslots = $DB->record_exists_sql(
            "SELECT 1
               FROM {labdefence_slots} s
               JOIN {labdefence_slot_trainer} st ON st.slotid = s.id
              WHERE s.labdefenceid = :labdefenceid AND st.trainerid = :userid",
            array('labdefenceid' => (int)$instance->labdefence->id, 'userid' => (int)$USER->id)
        );
        $slotcols = $DB->get_columns('labdefence_slots');
        if (!$hasownslots && !empty($slotcols['teacherid'])) {
            $hasownslots = $DB->record_exists('labdefence_slots', array(
                'labdefenceid' => (int)$instance->labdefence->id,
                'teacherid' => (int)$USER->id,
            ));
        }
        if ($hasownslots && !has_capability('moodle/site:config', context_system::instance(), $USER, false)) {
            // Curator identity is per slot trainer row, not Moodle group
            // membership: the same user may be a listener in one group and a
            // curator of another.
            $params['mentor'] = (int)$USER->id;
        }
    }

    $params['slots'] = labdefence_get_param_slots();
    $params['pdir'] = optional_param('pdir', 'ASC', PARAM_ALPHA);
    $params['psort'] = optional_param('psort', 'name', PARAM_ALPHA);
    $params['dir'] = optional_param('dir', 'ASC', PARAM_ALPHA);
    $params['data'] = optional_param_array('data', array(), PARAM_INT);
    $params['messages'] = optional_param_array('messages', array(), PARAM_ALPHAEXT);
    $params['xmessages'] = optional_param_array('xmessages', array(), PARAM_ALPHAEXT);
    $params['usersort'] = optional_param('usersort', 'name', PARAM_ALPHA);

    return $params;
}
