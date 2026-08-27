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
 * view_lib.php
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

defined('MOODLE_INTERNAL') || die();

define('LABDEFENCE_APP_STATUS_INVALID', -1);
define('LABDEFENCE_APP_STATUS_ATTENDED', 0);
define('LABDEFENCE_APP_STATUS_PENDING', 2);
define('LABDEFENCE_APP_STATUS_REGISTERED', 3);
define('LABDEFENCE_APP_STATUS_NOT_ATTENDED', 4);
define('LABDEFENCE_APP_STATUS_NOT_REGISTERED', 6);

require_once(dirname(__FILE__) . '/../../course/lib.php');
require_once(dirname(__FILE__) . '/../../calendar/lib.php');
require_once(dirname(__FILE__) . '/infobox.php');
require_once(dirname(__FILE__) . '/custom_table_renderer.php');

function labdefence_display_form(moodleform $mform, $title) {
    global $OUTPUT;

    if (labdefence_fetch_hidecalendar() != 1) {
        labdefence_add_calendar();
    }

    echo $OUTPUT->header();
    echo $OUTPUT->heading($title);
    echo $OUTPUT->box_start('', 'labdefence_main_cointainer');
    $mform->display();
    echo $OUTPUT->box_end();
    echo $OUTPUT->footer();

    die();
}

function labdefence_add_calendar($courseid = false) {
    global $PAGE, $CFG;

    if (!$courseid) {
        $courseid = $PAGE->course->id;
    }
    $calendar = \calendar_information::create(time(), $courseid);
    list($data, $template) = calendar_get_view($calendar, 'monthblock', isloggedin());

    $renderer = $PAGE->get_renderer('core_calendar');
    $content = $renderer->render_from_template($template, $data);

    $options = [
        'showfullcalendarlink' => true,
    ];
    list($footerdata, $footertemplate) = calendar_get_footer_options($calendar, $options);
    $content .= $renderer->render_from_template($footertemplate, $footerdata);
    $content .= $renderer->complete_layout();

    $PAGE->requires->js_call_amd('core_calendar/popover');

    $block = new block_contents;
    $block->content = $content;
    $block->footer = '';
    $block->title = get_string('monthlyview', 'labdefence');
    $renderer->add_pretend_calendar_block($block, BLOCK_POS_RIGHT);
}

function labdefence_generate_appointments_view($params, $instance) {
    global $PAGE, $OUTPUT, $USER;
    $PAGE->requires->js_call_amd('mod_labdefence/initcheckboxes', 'init', array(false));

    if (labdefence_labdefence_enabled($instance->labdefence)
            && has_capability('mod/labdefence:evalslots', $instance->context, $USER, false)
            && !has_capability('mod/labdefence:viewalltrainerlanes', $instance->context, $USER, false)
            && !optional_param('legacystaffview', 0, PARAM_BOOL)) {
        $viewmodel = \mod_labdefence\local\presentation\teacher_console::build($instance, (int)$USER->id);
        $PAGE->requires->js_call_amd('mod_labdefence/labgrading', 'init', [(int)$instance->cm->id]);
        return $OUTPUT->render_from_template('mod_labdefence/lab/teacher_console', $viewmodel);
    }

    $labdefenceexpired = isset($instance->labdefence->duedate) && $instance->labdefence->duedate - time() < 0;

    $output = labdefence_generate_tab_row($params, $instance->context);
    $output .= labdefence_begin_form($params);
    $output .= labdefence_make_infobox($params, $instance->labdefence, $instance->context, $labdefenceexpired);

    // In Lab Defence Mode ordinary teachers are lane-scoped. The legacy list renderer
    // predates selected-mentor lanes and can aggregate the whole slot, so only coordinators
    // may use it; ordinary teachers are routed through the lane-filtered grid.
    $lablanerestricted = labdefence_labdefence_enabled($instance->labdefence)
        && !has_capability('mod/labdefence:viewalltrainerlanes', $instance->context);
    if ($lablanerestricted) {
        $params['layout'] = 'grid';
    } else {
        // Layout toggle (coordinators/admins may prefer a week grid as well).
        $output .= labdefence_render_layout_selector($params);
    }

    if (!empty($params['layout']) && $params['layout'] === 'grid') {
        $output .= labdefence_generate_trainer_grid_view($params, $instance);
        $output .= labdefence_end_form();
        return $output;
    }

    if ($params['limitedwidth']) {
        $columns = array('select', 'singleslotcommands', 'datetime', 'participants', 'teacher', 'details');
        $align = array('center', 'center', 'left', 'left', 'left', 'center');
        $sortable = array('datetime', 'participants');
    } else {
        $columns = array('select', 'singleslotcommands', 'datetime', 'location', 'participants', 'teacher', 'details');
        $align = array('center', 'center', 'left', 'left', 'left', 'left', 'center');
        $sortable = array('datetime', 'location', 'participants');
    }

    $table = new html_table();
    $table->id = 'slot_overview';
    $table->attributes['class'] = 'generaltable boxaligncenter overview';
    $table->head = labdefence_generate_table_header($columns, $sortable, $params);
    $table->data = labdefence_generate_table_content($columns, $params, $instance->labdefence);
    $table->align = $align;

    $output .= labdefence_render_table_with_footer($table);
    $output .= labdefence_generate_actionlink_bar($instance->context, $labdefenceexpired, $instance->labdefence);
    $output .= labdefence_end_form();

    return $output;
}

function labdefence_generate_student_view($params, $instance) {
    global $USER;

    $context = $instance->context;

    // Force compact grid-only UI for students (no layout toggle, no list view).
    $issimplestudent = has_capability('mod/labdefence:register', $context, $USER, false)
        && !has_capability('mod/labdefence:viewallslots', $context, $USER, false)
        && !has_capability('mod/labdefence:viewregistrations', $context, $USER, false)
        && !has_capability('mod/labdefence:addslots', $context, $USER, false)
        && !has_capability('mod/labdefence:assignslots', $context, $USER, false);
    if ($issimplestudent && labdefence_labdefence_enabled($instance->labdefence)
            && !optional_param('legacygrid', 0, PARAM_BOOL)) {
        global $PAGE, $OUTPUT;
        $viewmodel = \mod_labdefence\local\presentation\student_page::build($instance);
        $PAGE->requires->js_call_amd('mod_labdefence/studentbooking', 'init', [
            (int)$instance->cm->id,
            $viewmodel,
        ]);
        return $OUTPUT->render_from_template('mod_labdefence/lab/student_page', $viewmodel);
    }
    if ($issimplestudent) {
        $params['layout'] = 'grid';
    }

    $output = labdefence_generate_tab_row($params, $context);
    $output .= labdefence_make_infobox($params, $instance->labdefence, $context);

    // Layout selector (list / grid) is hidden for students.
    if (!$issimplestudent) {
        $output .= labdefence_render_layout_selector($params);
    }

    if (time() > $instance->labdefence->allowregistrationsfromdate ) {
        if (!empty($params['layout']) && $params['layout'] === 'grid') {
            $output .= labdefence_generate_student_grid_view($params, $instance);
            return $output;
        }

        if ($params['limitedwidth']) {
            $columns = array('datetime', 'participants', 'teacher', 'status', 'actions');
            $align = array('left', 'left', 'left', 'center', 'center');
            $sortable = array('datetime');
        } else {
            $columns = array('datetime', 'location', 'participants', 'teacher', 'status', 'actions');
            $align = array('left', 'left', 'left', 'left', 'center', 'center');
            $sortable = array('datetime', 'location');
        }

        $table = new html_table();
        $table->id = 'slot_overview';
        $table->attributes['class'] = 'generaltable boxaligncenter overview';
        $table->head = labdefence_generate_table_header($columns, $sortable, $params);
        $table->data = labdefence_generate_table_content($columns, $params, $instance->labdefence);
        $table->align = $align;

        $output .= labdefence_render_table_with_footer($table);
    } else {
        if ($instance->labdefence->alwaysshowdescription) {
            $message = get_string(
                'allowsubmissionsfromdatesummary', 'labdefence',
                userdate($instance->labdefence->allowregistrationsfromdate)
            );
        } else {
            $message = get_string(
                'allowsubmissionsanddescriptionfromdatesummary', 'labdefence',
                userdate($instance->labdefence->allowregistrationsfromdate)
            );
        }
        $output .= html_writer::div($message, 'alert alert-info', array('id' => 'intro'));
    }

    return $output;
}

/**
 * Renders a simple layout toggle for student view.
 *
 * @param array $params
 * @return string
 */
function labdefence_render_layout_selector(array $params): string {
    // Supported in student view and appointments view.
    if (empty($params['mode']) || !in_array((int)$params['mode'], array(LABDEFENCE_TAB_STUDENT_VIEW, LABDEFENCE_TAB_APPOINTMENTS_VIEW), true)) {
        return '';
    }

    $layout = !empty($params['layout']) ? $params['layout'] : 'list';

    $listurl = new moodle_url('/mod/labdefence/view.php', array(
        'id' => $params['id'],
        'mode' => (int)$params['mode'],
        'layout' => 'list',
        'weekstart' => !empty($params['weekstart']) ? (int)$params['weekstart'] : 0,
        'mentor' => !empty($params['mentor']) ? (int)$params['mentor'] : 0,
    ));
    $gridurl = new moodle_url('/mod/labdefence/view.php', array(
        'id' => $params['id'],
        'mode' => (int)$params['mode'],
        'layout' => 'grid',
        'weekstart' => !empty($params['weekstart']) ? (int)$params['weekstart'] : 0,
        'mentor' => !empty($params['mentor']) ? (int)$params['mentor'] : 0,
    ));

    $listclass = 'btn ' . ($layout === 'list' ? 'btn-primary' : 'btn-secondary');
    $gridclass = 'btn ' . ($layout === 'grid' ? 'btn-primary' : 'btn-secondary');

    $out = html_writer::start_div('labdefence-layout-toggle mb-3');
    $out .= html_writer::link($listurl, get_string('layout_list', 'labdefence'), array('class' => $listclass));
    $out .= html_writer::span(' ', 'mx-1');
    $out .= html_writer::link($gridurl, get_string('layout_grid', 'labdefence'), array('class' => $gridclass));
    $out .= html_writer::end_div();

    return $out;
}

/**
 * Fetch all slots for an labdefence instance.
 *
 * This helper intentionally mirrors the basic slot selection logic from
 * labdefence_generate_table_content() (student view only sees visible slots).
 *
 * @param int $labdefenceid
 * @param array $params
 * @return array<int, stdClass> List of slot records.
 */
function labdefence_get_all_slots(int $labdefenceid, array $params): array {
    global $DB, $USER;

    $sqlparams = array('labdefenceid' => $labdefenceid);
    $where = 's.labdefenceid = :labdefenceid';
    if (!empty($params['onlymyteacherslots']) && !empty($params['mode'])
            && (int)$params['mode'] === LABDEFENCE_TAB_APPOINTMENTS_VIEW) {
        $cols = $DB->get_columns('labdefence_slots');
        $hasteacherid = !empty($cols['teacherid']);
        $where .= ' AND (EXISTS (
                        SELECT 1
                          FROM {labdefence_slot_trainer} st
                         WHERE st.slotid = s.id AND st.trainerid = :trainerid
                    )';
        $sqlparams['trainerid'] = (int)$USER->id;
        if ($hasteacherid) {
            $where .= ' OR (s.teacherid IS NOT NULL AND s.teacherid = :legacyteacherid)';
            $sqlparams['legacyteacherid'] = (int)$USER->id;
        }
        $where .= ')';
    }
    if (!empty($params['mode']) && (int)$params['mode'] === LABDEFENCE_TAB_STUDENT_VIEW) {
        $where .= ' AND s.visible = 1';
    }

    // R23: week grids must never fetch the whole semester. Load only the previous,
    // selected and next local week. Navigation re-queries a new bounded window.
    $basewhere = $where;
    $baseparams = $sqlparams;
    $window = null;
    if (($params['layout'] ?? '') === 'grid') {
        $window = \mod_labdefence\local\schedule\slot_repository::get_three_week_window(
            !empty($params['weekstart']) ? (int)$params['weekstart'] : 0,
            \core_date::get_user_timezone_object()
        );
        $where .= ' AND s.starttime >= :gridfrom AND s.starttime < :gridto';
        $sqlparams['gridfrom'] = (int)$window['from'];
        $sqlparams['gridto'] = (int)$window['to'];
    }

    // Grid view uses starttime ordering; grouping is done afterwards.
    $query = "SELECT s.* FROM {labdefence_slots} s WHERE $where ORDER BY s.starttime ASC";
    $records = $DB->get_records_sql($query, $sqlparams);
    if (!$records && $window) {
        // Preserve discoverability when the selected/current three-week window is empty.
        // Fetch only one nearest anchor timestamp, then reload a bounded window around it.
        $futureparams = $baseparams + ['seekfrom' => (int)$window['to']];
        $future = $DB->get_records_sql(
            "SELECT s.id, s.starttime FROM {labdefence_slots} s WHERE {$basewhere} AND s.starttime >= :seekfrom"
                . ' ORDER BY s.starttime ASC, s.id ASC',
            $futureparams, 0, 1
        );
        $anchor = $future ? (int)reset($future)->starttime : 0;
        if (!$anchor) {
            $pastparams = $baseparams + ['seekto' => (int)$window['from']];
            $past = $DB->get_records_sql(
                "SELECT s.id, s.starttime FROM {labdefence_slots} s WHERE {$basewhere} AND s.starttime < :seekto"
                    . ' ORDER BY s.starttime DESC, s.id DESC',
                $pastparams, 0, 1
            );
            $anchor = $past ? (int)reset($past)->starttime : 0;
        }
        if ($anchor) {
            $nearest = \mod_labdefence\local\schedule\slot_repository::get_three_week_window(
                $anchor, \core_date::get_user_timezone_object()
            );
            $nearestparams = $baseparams + [
                'gridfrom' => (int)$nearest['from'],
                'gridto' => (int)$nearest['to'],
            ];
            $records = $DB->get_records_sql(
                "SELECT s.* FROM {labdefence_slots} s WHERE {$basewhere}"
                    . ' AND s.starttime >= :gridfrom AND s.starttime < :gridto ORDER BY s.starttime ASC',
                $nearestparams
            );
        }
    }
    if (!$records) {
        return array();
    }
    return array_values($records);
}

/**
 * Student grid view: weekdays as columns, time slots as rows.
 *
 * Cells are colour-coded:
 * - free slot (bookable): light green
 * - occupied/unavailable: light red
 * - occupied by current user: light yellow
 * - no slot defined for that day/time: light grey
 *
 * @param array $params
 * @param stdClass $instance labdefence_get_course_module_data_new() result
 * @return string
 */
function labdefence_generate_student_grid_view(array $params, stdClass $instance): string {
    global $DB, $USER, $PAGE;

    $labdefence = $instance->labdefence;
    $context = $instance->context;
    $isexistinggrouplabdefence = (int)$labdefence->isgrouplabdefence === LABDEFENCE_GROUPMODE_EXISTINGGROUPS;
    $labsubjectgroupid = 0;
    if ($isexistinggrouplabdefence) {
        $labsubjectgroup = labdefence_fetch_user_group($USER->id, $labdefence->id);
        $labsubjectgroupid = $labsubjectgroup ? (int)$labsubjectgroup->id : 0;
    }
    $availablelabitems = labdefence_labdefence_enabled($labdefence)
        ? labdefence_labdefence_get_available_labitems(
            $labdefence,
            $labsubjectgroupid ? null : (int)$USER->id,
            $labsubjectgroupid ?: null
        )
        : array();
    $labconfig = array();
    foreach ($availablelabitems as $labitem) {
        $labconfig[] = array(
            'id' => (int)$labitem->id,
            'shortname' => (string)$labitem->shortname,
            'name' => format_string($labitem->name),
            'grademax' => (float)$labitem->grademax,
        );
    }
    $labnamemap = array();
    if (labdefence_labdefence_enabled($labdefence)) {
        foreach (\mod_labdefence\local\labitem_manager::get_all((int)$labdefence->id, false) as $labitem) {
            $labnamemap[(int)$labitem->id] = format_string($labitem->name);
        }
    }

    // Current active defence is preserved when the student moves an existing booking.
    // Surface it explicitly in the modal instead of making reregister look like a new defence.
    $activelabconfig = null;
    if (labdefence_labdefence_enabled($labdefence)) {
        $activeparams = ['activelabdefenceid' => (int)$labdefence->id];
        if ($labsubjectgroupid) {
            $activesubject = 'a.groupid = :activesubjectid';
            $activeparams['activesubjectid'] = (int)$labsubjectgroupid;
        } else {
            $activesubject = 'a.userid = :activesubjectid';
            $activeparams['activesubjectid'] = (int)$USER->id;
        }
        $activeappointments = $DB->get_records_sql(
            "SELECT a.id, a.labitemid
               FROM {labdefence_slot_appointments} a
               JOIN {labdefence_slots} s ON s.id = a.slotid
              WHERE s.labdefenceid = :activelabdefenceid
                AND {$activesubject}
                AND a.attended IS NULL
                AND a.labitemid IS NOT NULL
           ORDER BY a.id DESC",
            $activeparams, 0, 1
        );
        $activelabid = $activeappointments ? (int)reset($activeappointments)->labitemid : 0;
        if ($activelabid > 0 && !empty($labnamemap[$activelabid])) {
            $activelabconfig = ['id' => $activelabid, 'name' => $labnamemap[$activelabid]];
        }
    }

    // Load slots similarly to the list view.
    $slots = labdefence_get_all_slots($labdefence->id, $params);
    if (!$slots) {
        return '';
    }

    // Keep an unfiltered copy for mentor lists (even if some slots are hidden later).
    $allslots = $slots;

    // Prepare slot ids.
    $slotids = array_values(array_unique(array_map(function($s) { return (int)$s->id; }, $slots)));
    if (!$slotids) {
        return '';
    }
    list($insql, $inparams) = $DB->get_in_or_equal($slotids, SQL_PARAMS_NAMED);

    // Optional legacy teacherid (some forks had it; our installation may not).
    $teacherids = array();
    foreach ($slots as $slot) {
        if (property_exists($slot, 'teacherid') && !empty($slot->teacherid)) {
            $teacherids[] = (int)$slot->teacherid;
        }
    }
    $teacherids = array_values(array_unique(array_filter($teacherids)));
    $teachermap = array();
    if ($teacherids) {
        list($tinsql, $tinparams) = $DB->get_in_or_equal($teacherids, SQL_PARAMS_NAMED);
        $teachers = $DB->get_records_select('user', "id $tinsql", $tinparams, '', 'id, firstname, lastname');
        foreach ($teachers as $t) {
            $teachermap[(int)$t->id] = fullname($t, true);
        }
    }

    // Appointments count per slot. Existing-course groups create one row per
    // participant, but represent one logical booking scope. Count the scope,
    // not rows, so a three-person group correctly displays 1/1 rather than 3/1.
    $appcounts = array();
    if ($isexistinggrouplabdefence) {
        $scopes = array();
        $rs = $DB->get_recordset_sql(
            "SELECT sa.slotid, sa.groupid, sa.userid
               FROM {labdefence_slot_appointments} sa
              WHERE sa.slotid $insql",
            $inparams
        );
        foreach ($rs as $record) {
            $slotid = (int)$record->slotid;
            $scopekey = !empty($record->groupid) ? 'g' . (int)$record->groupid : 'u' . (int)$record->userid;
            $scopes[$slotid][$scopekey] = true;
        }
        $rs->close();
        foreach ($scopes as $slotid => $slotscopes) {
            $appcounts[(int)$slotid] = count($slotscopes);
        }
    } else {
        $sql = "SELECT sa.slotid, COUNT(sa.id) AS c
                  FROM {labdefence_slot_appointments} sa
                 WHERE sa.slotid $insql
              GROUP BY sa.slotid";
        $counts = $DB->get_records_sql($sql, $inparams);
        foreach ($counts as $c) {
            $appcounts[(int)$c->slotid] = (int)$c->c;
        }
    }

    // Determine which slots are booked by current user + fetch their comments.
    $userslotmap = array(); // slotid => true
    $usercomments = array(); // slotid => string
    $usermentor = array(); // slotid => mentorid (teacherapplicantid)
    $userlabitem = array(); // slotid => labitemid for the current logical subject.
    if ($labdefence->isgrouplabdefence == LABDEFENCE_GROUPMODE_EXISTINGGROUPS) {
        $group = labdefence_fetch_user_group($USER->id, $labdefence->id);
        $groupid = $group ? (int)$group->id : 0;
        if ($groupid) {
            $sql = "SELECT sa.slotid, sa.comments, sa.teacherapplicantid, sa.labitemid
                      FROM {labdefence_slot_appointments} sa
                     WHERE sa.groupid = :gid AND sa.slotid $insql";
            $gparams = array('gid' => $groupid) + $inparams;
            $recs = $DB->get_records_sql($sql, $gparams);
            foreach ($recs as $r) {
                $sid = (int)$r->slotid;
                $userslotmap[$sid] = true;
                $usercomments[$sid] = (string)($r->comments ?? '');
                if (!empty($r->teacherapplicantid)) {
                    $usermentor[$sid] = (int)$r->teacherapplicantid;
                }
                if (!empty($r->labitemid)) {
                    $userlabitem[$sid] = (int)$r->labitemid;
                }
            }
        }
    } else {
        $sql = "SELECT sa.slotid, sa.comments, sa.teacherapplicantid, sa.labitemid
                  FROM {labdefence_slot_appointments} sa
                 WHERE sa.userid = :uid AND sa.slotid $insql";
        $uparams = array('uid' => (int)$USER->id) + $inparams;
        $recs = $DB->get_records_sql($sql, $uparams);
        foreach ($recs as $r) {
            $sid = (int)$r->slotid;
            $userslotmap[$sid] = true;
            $usercomments[$sid] = (string)($r->comments ?? '');
            if (!empty($r->teacherapplicantid)) {
                $usermentor[$sid] = (int)$r->teacherapplicantid;
            }
            if (!empty($r->labitemid)) {
                $userlabitem[$sid] = (int)$r->labitemid;
            }
        }
    }

    if (labdefence_labdefence_enabled($labdefence)) {
        if ($labsubjectgroupid) {
            $sql = "SELECT q.slotid, q.labitemid
                      FROM {labdefence_slot_queues} q
                     WHERE q.groupid = :gid AND q.slotid $insql";
            $qparams = array('gid' => $labsubjectgroupid) + $inparams;
        } else {
            $sql = "SELECT q.slotid, q.labitemid
                      FROM {labdefence_slot_queues} q
                     WHERE q.userid = :uid AND q.slotid $insql";
            $qparams = array('uid' => (int)$USER->id) + $inparams;
        }
        foreach ($DB->get_records_sql($sql, $qparams) as $row) {
            if (!empty($row->labitemid) && empty($userlabitem[(int)$row->slotid])) {
                $userlabitem[(int)$row->slotid] = (int)$row->labitemid;
            }
        }
    }

    // Keep the same slot visibility as the list view.

    $selectedmentor = !empty($params['mentor']) ? (int)$params['mentor'] : 0;

    // Prepare trainer names/ids for all slots to avoid N+1 queries.
    $slottrainers = array();   // slotid => [fullname, ...]
    $slottrainerids = array(); // slotid => [trainerid, ...]
    $rs = $DB->get_recordset_sql(
        "SELECT t.slotid, t.trainerid, u.firstname, u.lastname
           FROM {labdefence_slot_trainer} t
           JOIN {user} u ON u.id = t.trainerid
          WHERE t.slotid $insql",
        $inparams
    );
    foreach ($rs as $r) {
        if (!isset($slottrainers[$r->slotid])) {
            $slottrainers[$r->slotid] = array();
        }
        if (!isset($slottrainerids[$r->slotid])) {
            $slottrainerids[$r->slotid] = array();
        }
        $slottrainerids[$r->slotid][] = (int)$r->trainerid;
        $slottrainers[$r->slotid][] = fullname((object)array(
            'id' => $r->trainerid, 'firstname' => $r->firstname, 'lastname' => $r->lastname
        ), true);
    }
    $rs->close();

    // Mentors occupancy per slot (teacherapplicantid = chosen mentor).
    // Used to decide which mentors are still available in multi-trainer slots.
    $mentorcounts = array(); // slotid => [mentorid => logical booking count]
    $mentorcountsql = $isexistinggrouplabdefence
        ? "SELECT slotid, teacherapplicantid, COUNT(DISTINCT groupid) AS cnt
             FROM {labdefence_slot_appointments}
            WHERE slotid $insql AND teacherapplicantid IS NOT NULL
         GROUP BY slotid, teacherapplicantid"
        : "SELECT slotid, teacherapplicantid, COUNT(*) AS cnt
             FROM {labdefence_slot_appointments}
            WHERE slotid $insql AND teacherapplicantid IS NOT NULL
         GROUP BY slotid, teacherapplicantid";
    $rs = $DB->get_recordset_sql($mentorcountsql, $inparams);
    foreach ($rs as $r) {
        $sid = (int)$r->slotid;
        $mid = (int)$r->teacherapplicantid;
        if (!isset($mentorcounts[$sid])) {
            $mentorcounts[$sid] = array();
        }
        $mentorcounts[$sid][$mid] = (int)$r->cnt;
    }
    $rs->close();

    // Mentor list for filter dropdown.
    // Default source: slot trainers. For mentoring workflows (restrictmentorsbygroup) we may also
    // allow mentors derived from group membership even if slots have no trainers.
    $mentorids = array();
    foreach ($slottrainerids as $ids) {
        foreach ($ids as $mid) {
            $mentorids[(int)$mid] = true;
        }
    }
    foreach ($allslots as $slot) {
        if (property_exists($slot, 'teacherid') && !empty($slot->teacherid)) {
            $mentorids[(int)$slot->teacherid] = true;
        }
    }
    $mentorlist = array(); // id => fullname
    if ($mentorids) {
        $ids = array_keys($mentorids);
        list($mins, $mparams) = $DB->get_in_or_equal($ids, SQL_PARAMS_NAMED);
        $musers = $DB->get_records_select('user', "id $mins", $mparams, 'lastname, firstname', 'id, firstname, lastname');
        foreach ($musers as $mu) {
            $mentorlist[(int)$mu->id] = fullname($mu, true);
        }
    }

    // Restrict mentors for students by group membership (optional).
    $allowedmentors = null;
    $bookedmentorids = array_values(array_unique(array_filter(array_map('intval', $usermentor))));
    if (!empty($params['mode']) && (int)$params['mode'] === LABDEFENCE_TAB_STUDENT_VIEW) {
        $allowedmentors = labdefence_get_allowed_mentor_ids_for_user($instance->cm, (int)$labdefence->id, (int)$USER->id);
        if (is_array($allowedmentors)) {
            // Always keep mentors already booked by the user (so they can still see/manage their booking).
            $allowedset = array_flip(array_map('intval', $allowedmentors));
            foreach ($bookedmentorids as $bm) {
                $allowedset[(int)$bm] = true;
            }

            // Keep explicitly assigned slot trainers visible in the student grid.
            // Group-based restriction is only used as an extra mentor source for generic slots
            // and for optional mentor preselection, but must not hide scheduled weeks.
            foreach (array_keys($mentorlist) as $mid) {
                $allowedset[(int)$mid] = true;
            }

            $ids = array_keys($allowedset);
            if ($ids) {
                $mentorlist = array();
                list($mins, $mparams) = $DB->get_in_or_equal($ids, SQL_PARAMS_NAMED);
                $musers = $DB->get_records_select('user', "id $mins", $mparams, 'lastname, firstname', 'id, firstname, lastname');
                foreach ($musers as $mu) {
                    $mentorlist[(int)$mu->id] = fullname($mu, true);
                }
            }
        }
    }

    // In student view, prefer the participant's mentor by default when it can be resolved unambiguously.
    $defaultmentorid = 0;
    if (!empty($params['mode']) && (int)$params['mode'] === LABDEFENCE_TAB_STUDENT_VIEW
            && empty($selectedmentor) && empty($params['mentorexplicit'])) {
        if (count($bookedmentorids) === 1) {
            $candidate = (int)reset($bookedmentorids);
            if (!empty($mentorlist[$candidate])) {
                $defaultmentorid = $candidate;
            }
        }
        if (!$defaultmentorid && is_array($allowedmentors)) {
            $allowedunique = array_values(array_unique(array_map('intval', $allowedmentors)));
            if (count($allowedunique) === 1) {
                $candidate = (int)reset($allowedunique);
                if (!empty($mentorlist[$candidate])) {
                    $defaultmentorid = $candidate;
                }
            }
        }
        if (!$defaultmentorid && count($mentorlist) === 1) {
            $candidate = (int)array_key_first($mentorlist);
            if ($candidate > 0) {
                $defaultmentorid = $candidate;
            }
        }
        if ($defaultmentorid) {
            $selectedmentor = $defaultmentorid;
        }
    }

    // Apply mentor filter (if selected) before grouping.
    if ($selectedmentor) {
        // In student view, ignore attempts to filter by a mentor outside the allowed set.
        if (is_array($allowedmentors) && $selectedmentor && empty($mentorlist[$selectedmentor])) {
            $selectedmentor = 0;
        }
        $slots = array_values(array_filter($slots, function($slot) use ($selectedmentor, $slottrainerids) {
            $sid = (int)$slot->id;
            if (!empty($slottrainerids[$sid]) && in_array($selectedmentor, $slottrainerids[$sid], true)) {
                return true;
            }
            if (property_exists($slot, 'teacherid') && !empty($slot->teacherid)) {
                return (int)$slot->teacherid === $selectedmentor;
            }
            // Generic slot without assigned mentors: still relevant for the selected mentor.
            return empty($slottrainerids[$sid]);
        }));
        if (!$slots) {
            // No slots for this mentor.
            return html_writer::div(get_string('grid_nomentslots', 'labdefence'), 'alert alert-warning');
        }
    }

    // If mentor restriction is active in student view, do not hide explicitly assigned mentor slots.
    // Otherwise students can get stuck on an old booked week when group mapping is narrower
    // than the actual schedule. Generic slots without assigned mentors remain visible and use the
    // allowed mentor set only inside the booking modal.
    if (!empty($params['mode']) && (int)$params['mode'] === LABDEFENCE_TAB_STUDENT_VIEW && is_array($allowedmentors)) {
        $allowedset = array_flip(array_map('intval', $allowedmentors));
        $slots = array_values(array_filter($slots, function($slot) use ($allowedset, $slottrainerids, $userslotmap) {
            $sid = (int)$slot->id;
            // Always keep the user's own booking.
            if (!empty($userslotmap[$sid])) {
                return true;
            }
            $ids = $slottrainerids[$sid] ?? array();
            if (!$ids && property_exists($slot, 'teacherid') && !empty($slot->teacherid)) {
                $ids = array((int)$slot->teacherid);
            }
            // Explicitly assigned mentor slots must stay visible for students.
            if ($ids) {
                return true;
            }
            // Generic slot without mentors stays visible; allowed mentors are offered later in the modal.
            return true;
        }));
        if (!$slots) {
            return html_writer::div(get_string('grid_nomentors_assigned', 'labdefence'), 'alert alert-warning');
        }
    }

    // Group slots by ISO-week, weekday and time-of-day.
    $tz = method_exists('\\core_date', 'get_user_timezone_object')
        ? \core_date::get_user_timezone_object()
        : new DateTimeZone(\core_date::get_user_timezone());
    $weeks = array();
    foreach ($slots as $slot) {
        $dt = new DateTime('@' . $slot->starttime);
        $dt->setTimezone($tz);

        $weekstart = clone $dt;
        $weekstart->modify('monday this week');
        $weekstart->setTime(0, 0, 0);
        $weekkey = $weekstart->format('o-W');

        $timeofday = $dt->format('H:i');
        $weekday = (int)$dt->format('N'); // 1..7 (Mon..Sun)

        if (!isset($weeks[$weekkey])) {
            $weeks[$weekkey] = array('weekstart' => $weekstart->getTimestamp(), 'slots' => array());
        }
        if (!isset($weeks[$weekkey]['slots'][$timeofday])) {
            $weeks[$weekkey]['slots'][$timeofday] = array();
        }
        if (!isset($weeks[$weekkey]['slots'][$timeofday][$weekday])) {
            $weeks[$weekkey]['slots'][$timeofday][$weekday] = array();
        }
        $weeks[$weekkey]['slots'][$timeofday][$weekday][] = $slot;
    }

    if (!$weeks) {
        return '';
    }

    // Determine selected week. When no explicit weekstart is provided, open the
    // user's current week, not the first week with slots. Keep that week in the
    // selector even if it has no slots, so a plain view.php?id=... URL is stable.
    $now = new DateTime('now', $tz);
    $now->modify('monday this week');
    $now->setTime(0, 0, 0);
    $currentweekstart = $now->getTimestamp();
    $currentweekkey = $now->format('o-W');
    if (!isset($weeks[$currentweekkey])) {
        $weeks[$currentweekkey] = array('weekstart' => $currentweekstart, 'slots' => array());
    }

    uasort($weeks, function($a, $b) {
        return $a['weekstart'] <=> $b['weekstart'];
    });

    $selectedweekstart = !empty($params['weekstart']) ? (int)$params['weekstart'] : 0;
    if ($selectedweekstart) {
        // Normalise to monday 00:00 in user timezone.
        $sdt = new DateTime('@' . $selectedweekstart);
        $sdt->setTimezone($tz);
        $sdt->modify('monday this week');
        $sdt->setTime(0, 0, 0);
        $selectedweekstart = $sdt->getTimestamp();
    } else {
        $selectedweekstart = $currentweekstart;
    }

    // Build a navigable week list.
    $weekkeys = array_keys($weeks);
    usort($weekkeys, function($a, $b) use ($weeks) {
        return ((int)$weeks[$a]['weekstart']) <=> ((int)$weeks[$b]['weekstart']);
    });

// Select the requested week (or the current week by default).
    $sdt = new DateTime('@' . $selectedweekstart);
    $sdt->setTimezone($tz);
    $selectedweekkey = $sdt->format('o-W');

    $selectedindex = array_search($selectedweekkey, $weekkeys, true);
    if ($selectedindex === false) {
        // Requested week has no slots. Jump to the next week with slots.
        $targetws = (int)$selectedweekstart;
        $selectedindex = null;
        foreach ($weekkeys as $i => $wk) {
            if ((int)$weeks[$wk]['weekstart'] >= $targetws) {
                $selectedindex = $i;
                break;
            }
        }
        if ($selectedindex === null) {
            $selectedindex = count($weekkeys) - 1;
        }
        $selectedweekkey = $weekkeys[$selectedindex];
    }
    $selectedweek = $weeks[$selectedweekkey];

    // Ensure follow-up actions keep the selected week.
    $params['weekstart'] = (int)$selectedweek['weekstart'];

    $prevweekstart = $selectedindex > 0 ? (int)$weeks[$weekkeys[$selectedindex - 1]]['weekstart'] : 0;
    $nextweekstart = $selectedindex < (count($weekkeys) - 1) ? (int)$weeks[$weekkeys[$selectedindex + 1]]['weekstart'] : 0;

// Build output.
    $out = '';

    // Compact "Next meeting" block for students (shows date/time + meeting link if configured).
    if (!empty($params['mode']) && (int)$params['mode'] === LABDEFENCE_TAB_STUDENT_VIEW) {
        $nextfrom = time();
        $nextslot = null;
        if ($labdefence->isgrouplabdefence == LABDEFENCE_GROUPMODE_EXISTINGGROUPS) {
            $group = labdefence_fetch_user_group($USER->id, $labdefence->id);
            if ($group) {
                $sql = "SELECT s.*
                          FROM {labdefence_slots} s
                          JOIN {labdefence_slot_appointments} sa ON sa.slotid = s.id
                         WHERE s.labdefenceid = :oid AND sa.groupid = :gid AND s.starttime >= :ts
                      ORDER BY s.starttime ASC";
                $nextslot = $DB->get_record_sql($sql, array('oid' => $labdefence->id, 'gid' => (int)$group->id, 'ts' => $nextfrom), IGNORE_MULTIPLE);
            }
        } else {
            $sql = "SELECT s.*
                      FROM {labdefence_slots} s
                      JOIN {labdefence_slot_appointments} sa ON sa.slotid = s.id
                     WHERE s.labdefenceid = :oid AND sa.userid = :uid AND s.starttime >= :ts
                  ORDER BY s.starttime ASC";
            $nextslot = $DB->get_record_sql($sql, array('oid' => $labdefence->id, 'uid' => (int)$USER->id, 'ts' => $nextfrom), IGNORE_MULTIPLE);
        }
        if ($nextslot) {
            $sid = (int)$nextslot->id;
            $endtime = (int)$nextslot->starttime + (int)$nextslot->duration;
            $timerange = userdate((int)$nextslot->starttime, '%d.%m.%Y %H:%M') . '–' . userdate($endtime, '%H:%M');

            // Prefer the chosen mentor stored on the appointment (teacherapplicantid).
            $appmentorid = 0;
            if ($labdefence->isgrouplabdefence == LABDEFENCE_GROUPMODE_EXISTINGGROUPS) {
                $group = labdefence_fetch_user_group($USER->id, $labdefence->id);
                if ($group) {
                    $appmentorid = (int)$DB->get_field('labdefence_slot_appointments', 'teacherapplicantid',
                        array('slotid' => $sid, 'groupid' => (int)$group->id));
                }
            } else {
                $appmentorid = (int)$DB->get_field('labdefence_slot_appointments', 'teacherapplicantid',
                    array('slotid' => $sid, 'userid' => (int)$USER->id));
            }

            if (!empty($appmentorid) && !empty($mentorlist[$appmentorid])) {
                $mentor = $mentorlist[$appmentorid];
            } else {
                $names = $slottrainers[$sid] ?? array();
                if (!$names && property_exists($nextslot, 'teacherid') && !empty($nextslot->teacherid) && !empty($teachermap[(int)$nextslot->teacherid])) {
                    $names = array($teachermap[(int)$nextslot->teacherid]);
                }
                $mentor = $names ? implode(', ', $names) : '-';
            }

            $locationlabel = trim((string)$nextslot->location);
            if ($locationlabel === '') {
                $locationlabel = '-';
            }
            $locationout = s($locationlabel);
            if (!empty($nextslot->locationlink)) {
                $locationout = html_writer::link($nextslot->locationlink, s($locationlabel), array('target' => '_blank', 'rel' => 'noopener'));
            }

            $out .= html_writer::div(
                html_writer::tag('strong', get_string('grid_nextmeeting', 'labdefence') . ' ') .
                    html_writer::span($timerange) .
                    html_writer::span(' · ' . s($mentor)) .
                    html_writer::span(' · ' . $locationout),
                'alert alert-info labdefence-nextmeeting mb-3'
            );
        }
    }

    // Legend.
    $out .= html_writer::start_div('labdefence-grid-legend mb-3');
    $out .= html_writer::tag('span', get_string('layout_legend_free', 'labdefence'),
        array('class' => 'labdefence-grid-legend-item labdefence-grid-status-free'));
    $out .= html_writer::tag('span', get_string('layout_legend_busy', 'labdefence'),
        array('class' => 'labdefence-grid-legend-item labdefence-grid-status-busy'));
    $out .= html_writer::tag('span', get_string('layout_legend_mine', 'labdefence'),
        array('class' => 'labdefence-grid-legend-item labdefence-grid-status-mine'));
    $out .= html_writer::tag('span', get_string('layout_legend_empty', 'labdefence'),
        array('class' => 'labdefence-grid-legend-item labdefence-grid-status-empty'));
    $out .= html_writer::end_div();

    // Mentor filter (optional).
    if (!empty($mentorlist) && count($mentorlist) > 1) {
        $mentorselectid = 'labdefence-grid-mentorselect';
        $mentorbaseurl = new moodle_url('/mod/labdefence/view.php', array(
            'id' => $params['id'],
            'mode' => $params['mode'],
            'layout' => 'grid',
            'weekstart' => (int)$params['weekstart'],
        ));
        $selattrs = array(
            'id' => $mentorselectid,
            'class' => 'custom-select labdefence-grid-mentorselect',
            'data-baseurl' => $mentorbaseurl->out(false),
        );
        $select = html_writer::start_tag('select', $selattrs);
        $opt = array('value' => 0);
        if (!$selectedmentor) {
            $opt['selected'] = 'selected';
        }
        $select .= html_writer::tag('option', get_string('grid_mentor_all', 'labdefence'), $opt);
        foreach ($mentorlist as $mid => $mname) {
            $opt = array('value' => (int)$mid);
            if ($selectedmentor && (int)$mid === $selectedmentor) {
                $opt['selected'] = 'selected';
            }
            $select .= html_writer::tag('option', s($mname), $opt);
        }
        $select .= html_writer::end_tag('select');
        $out .= html_writer::div(html_writer::span(get_string('grid_mentor', 'labdefence'), 'mr-2') . $select,
            'labdefence-grid-mentorbar mb-3 d-flex align-items-center');
    }

    // Week navigation.
    $nav = html_writer::start_div('labdefence-grid-weeknav mb-3 d-flex align-items-center flex-wrap');
    if ($prevweekstart) {
        $prevurl = new moodle_url('/mod/labdefence/view.php', array(
            'id' => $params['id'],
            'mode' => $params['mode'],
            'layout' => 'grid',
            'weekstart' => $prevweekstart,
            'mentor' => $selectedmentor,
        ));
        $nav .= html_writer::link($prevurl, get_string('grid_prev_week', 'labdefence'),
            array('class' => 'btn btn-secondary mr-2'));
    } else {
        $nav .= html_writer::tag('span', get_string('grid_prev_week', 'labdefence'),
            array('class' => 'btn btn-secondary mr-2 disabled'));
    }

    if ($nextweekstart) {
        $nexturl = new moodle_url('/mod/labdefence/view.php', array(
            'id' => $params['id'],
            'mode' => $params['mode'],
            'layout' => 'grid',
            'weekstart' => $nextweekstart,
            'mentor' => $selectedmentor,
        ));
        $nav .= html_writer::link($nexturl, get_string('grid_next_week', 'labdefence'),
            array('class' => 'btn btn-secondary mr-2'));
    } else {
        $nav .= html_writer::tag('span', get_string('grid_next_week', 'labdefence'),
            array('class' => 'btn btn-secondary mr-2 disabled'));
    }

    // Week select (optional).
    $selectid = 'labdefence-grid-weekselect';
    $baseurl = new moodle_url('/mod/labdefence/view.php', array(
        'id' => $params['id'],
        'mode' => $params['mode'],
        'layout' => 'grid',
        'mentor' => $selectedmentor,
    ));
    $selectattrs = array(
        'id' => $selectid,
        'class' => 'custom-select labdefence-grid-weekselect',
        'data-baseurl' => $baseurl->out(false),
    );
    $select = html_writer::start_tag('select', $selectattrs);
    foreach ($weekkeys as $i => $wk) {
        $ws = (int)$weeks[$wk]['weekstart'];
        $wst = new DateTime('@' . $ws);
        $wst->setTimezone($tz);
        $wed = clone $wst;
        $wed->modify('+6 days');
        $label = userdate($wst->getTimestamp(), get_string('strftimedateshort', 'langconfig')) .
            ' – ' . userdate($wed->getTimestamp(), get_string('strftimedateshort', 'langconfig'));
        $optattrs = array('value' => $ws);
        if ($wk === $selectedweekkey) {
            $optattrs['selected'] = 'selected';
        }
        $select .= html_writer::tag('option', s($label), $optattrs);
    }
    $select .= html_writer::end_tag('select');
    $nav .= html_writer::div(html_writer::span(get_string('grid_week', 'labdefence'), 'mr-2') . $select,
        'ml-auto d-flex align-items-center');
    $nav .= html_writer::end_div();

    // Attach JS for modal booking and week selector behaviour.
    $PAGE->requires->js_call_amd('mod_labdefence/gridbooking', 'init', array(array(
        'cmid' => (int)$params['id'],
        'mode' => (int)$params['mode'],
        'layout' => 'grid',
        'weekstart' => (int)$selectedweek['weekstart'],
        'sesskey' => sesskey(),
        'viewaction' => (new moodle_url('/mod/labdefence/view_action.php'))->out(false),
        'labdefencemode' => labdefence_labdefence_enabled($labdefence),
        'labitems' => $labconfig,
        'activelabitem' => $activelabconfig,
    )));

    $out .= $nav;

    // Render selected week as a grid.
    $weekstartts = (int)$selectedweek['weekstart'];
    $weekstartdt = new DateTime('@' . $weekstartts);
    $weekstartdt->setTimezone($tz);
    $weekenddt = clone $weekstartdt;
    $weekenddt->modify('+6 days');

    $weektitle = get_string('layout_week', 'labdefence', (object)array(
        'from' => userdate($weekstartdt->getTimestamp(), get_string('strftimedateshort', 'langconfig')),
        'to' => userdate($weekenddt->getTimestamp(), get_string('strftimedateshort', 'langconfig')),
    ));
    $out .= html_writer::tag('h4', s($weektitle), array('class' => 'labdefence-grid-weektitle mt-2'));

    $wrapperattrs = array(
        'class' => 'labdefence-grid-container',
        'data-cmid' => (int)$params['id'],
        'data-mode' => (int)$params['mode'],
        'data-layout' => 'grid',
        'data-weekstart' => (int)$selectedweek['weekstart'],
        'data-sesskey' => sesskey(),
        'data-viewaction' => (new moodle_url('/mod/labdefence/view_action.php'))->out(false),
    );
    $out .= html_writer::start_div('', $wrapperattrs);

    $table = new html_table();
    $table->attributes['class'] = 'generaltable labdefence-grid-table';

    // Header.
    $head = array();
    $head[] = new html_table_cell(get_string('layout_time', 'labdefence'));
    $daynames = array('monday', 'tuesday', 'wednesday', 'thursday', 'friday', 'saturday', 'sunday');
    for ($i = 0; $i < 7; $i++) {
        $daydt = clone $weekstartdt;
        $daydt->modify('+' . $i . ' days');
        $daylabel = get_string($daynames[$i], 'calendar') . '<br>' .
            userdate($daydt->getTimestamp(), get_string('strftimedateshort', 'langconfig'));
        $head[] = new html_table_cell($daylabel);
    }
    foreach ($head as $cell) {
        $cell->header = true;
        $cell->attributes['class'] = 'labdefence-grid-header';
    }
    $table->head = $head;

    // Sort time-of-day rows.
    $times = array_keys($selectedweek['slots']);
    usort($times, function($a, $b) {
        $am = ((int)substr($a, 0, 2)) * 60 + (int)substr($a, 3, 2);
        $bm = ((int)substr($b, 0, 2)) * 60 + (int)substr($b, 3, 2);
        return $am <=> $bm;
    });

    $rows = array();
    foreach ($times as $timekey) {
        $row = new html_table_row();
        $timecell = new html_table_cell(s($timekey));
        $timecell->attributes['class'] = 'labdefence-grid-timecell';
        $row->cells[] = $timecell;

        for ($weekday = 1; $weekday <= 7; $weekday++) {
            if (empty($selectedweek['slots'][$timekey][$weekday])) {
                $cell = new html_table_cell('');
                $cell->attributes['class'] = 'labdefence-grid-cell labdefence-grid-status-empty';
                $row->cells[] = $cell;
                continue;
            }

            $cellcontent = '';
            $hasmine = false;
            $hasfree = false;
            $hasbusy = false;
            $parallelmine = 0;
            $parallelfree = 0;
            $parallelbusy = 0;
            $parallelslotcount = count($selectedweek['slots'][$timekey][$weekday]);
            foreach ($selectedweek['slots'][$timekey][$weekday] as $slot) {
                $slotid = (int)$slot->id;
                $count = $appcounts[$slotid] ?? 0;
                // Keep the grid on the exact same total-capacity rule as the
                // write boundary. A configured maximum is never reduced by the
                // number of trainers; legacy maxparticipants = 1 still gains a
                // seat for every assigned mentor.
                $mentoridsforcap = $slottrainerids[$slotid] ?? array();
                if (!$mentoridsforcap && property_exists($slot, 'teacherid') && !empty($slot->teacherid)) {
                    $mentoridsforcap = array((int)$slot->teacherid);
                }
                // In existing-course-group mode one slot is one group booking;
                // participant rows must not inflate its displayed capacity.
                $max = $isexistinggrouplabdefence ? 1
                    : labdefence_get_effective_slot_capacity($slot, count($mentoridsforcap));
                $mentorcapacity = $isexistinggrouplabdefence ? 1
                    : labdefence_get_effective_mentor_capacity($slot, count($mentoridsforcap));

                $state = labdefence_get_slot_action_state($params, $slot);

                $statusclass = 'labdefence-grid-status-busy';
                $statustext = get_string('layout_status_busy', 'labdefence');
                if (!empty($state['isuserslot'])) {
                    $statusclass = 'labdefence-grid-status-mine';
                    $statustext = get_string('layout_status_mine', 'labdefence');
                    $hasmine = true;
                    $parallelmine++;
                } else if (in_array($state['action'], array('register', 'reregister')) && empty($state['disabled'])) {
                    $statusclass = 'labdefence-grid-status-free';
                    $statustext = get_string('layout_status_free', 'labdefence');
                    $hasfree = true;
                    $parallelfree++;
                } else {
                    $hasbusy = true;
                    $parallelbusy++;
                }

                $endtime = (int)$slot->starttime + (int)$slot->duration;
                $timerange = userdate((int)$slot->starttime, '%H:%M') . '–' . userdate($endtime, '%H:%M');

                // Mentor options (for multi-trainer slot selection in modal).
                $mentoropts = array();
                $mentorids = $slottrainerids[$slotid] ?? array();
                $mentornames = $slottrainers[$slotid] ?? array();
                $selectedmentorid = $usermentor[$slotid] ?? 0;
                if (!$mentorids && property_exists($slot, 'teacherid') && !empty($slot->teacherid)) {
                    $mentorids = array((int)$slot->teacherid);
                    $mentornames = !empty($teachermap[(int)$slot->teacherid]) ? array($teachermap[(int)$slot->teacherid]) : array('-');
                }

                // Mentoring workflow: generic slots without assigned trainers.
                // Let the student pick one of their allowed mentors.
                if (!$mentorids && !empty($params['mode']) && (int)$params['mode'] === LABDEFENCE_TAB_STUDENT_VIEW && is_array($allowedmentors)) {
                    $mentorids = array_values(array_map('intval', $allowedmentors));
                    $mentornames = array();
                    foreach ($mentorids as $mid) {
                        $mentornames[] = $mentorlist[(int)$mid] ?? ('#' . (int)$mid);
                    }
                }

                // In student view, restrict mentor options by the allowed mentor set (if enabled).
                if (!empty($params['mode']) && (int)$params['mode'] === LABDEFENCE_TAB_STUDENT_VIEW && is_array($allowedmentors)) {
                    $allowedset = array_flip(array_map('intval', $allowedmentors));
                    $fids = array();
                    $fnames = array();
                    foreach ($mentorids as $idx => $midraw) {
                        $mid = (int)$midraw;
                        if (!empty($allowedset[$mid]) || (!empty($state['isuserslot']) && !empty($selectedmentorid) && $mid === (int)$selectedmentorid)) {
                            $fids[] = $mid;
                            $fnames[] = $mentornames[$idx] ?? ('#' . $mid);
                        }
                    }
                    $mentorids = $fids;
                    $mentornames = $fnames;
                }
                if (!$selectedmentorid && !empty($defaultmentorid)) {
                    foreach ($mentorids as $midraw) {
                        if ((int)$midraw === (int)$defaultmentorid) {
                            $selectedmentorid = (int)$defaultmentorid;
                            break;
                        }
                    }
                }

                $mentorcount = count($mentorids);
                for ($i = 0; $i < $mentorcount; $i++) {
                    $mid = (int)$mentorids[$i];
                    $mname = $mentornames[$i] ?? ('#' . $mid);
                    if ($params['mode'] == LABDEFENCE_TAB_STUDENT_VIEW && empty($slot->teachervisible)) {
                        $mname = get_string('teacherinvisible', 'labdefence');
                    }
                    // Mark a mentor busy only after that mentor reached the
                    // same distributed capacity the write boundary enforces.
                    $mentorbusycount = $mentorcounts[$slotid][$mid] ?? 0;
                    $busy = ($mentorcapacity > 0 && $mentorbusycount >= $mentorcapacity &&
                        empty($state['isuserslot'])) ? 1 : 0;
                    $mentoropts[] = array('id' => $mid, 'name' => $mname, 'busy' => $busy ? 1 : 0);
                }
                // Display mentor label (for tooltip/modal). If user already booked: show chosen mentor.
                $trainerlabel = '';
                if ($params['mode'] == LABDEFENCE_TAB_STUDENT_VIEW && empty($slot->teachervisible)) {
                    $trainerlabel = get_string('teacherinvisible', 'labdefence');
                } else if (!empty($selectedmentorid) && !empty($mentorlist[$selectedmentorid])) {
                    $trainerlabel = $mentorlist[$selectedmentorid];
                } else {
                    $trainerlabel = ($mentorcount > 1) ? '-' : (($mentoropts[0]['name'] ?? '-') ?: '-');
                }

                $locationlabel = trim((string)$slot->location);
                if (empty($state['isuserslot']) && preg_match('~^https?://~i', $locationlabel)) {
                    $locationlabel = get_string('meetingresourcetypeonline', 'labdefence');
                }
                if ($locationlabel === '') {
                    $locationlabel = !empty($slot->locationlink)
                        ? get_string('meetingresourcetypeonline', 'labdefence') : '-';
                }

                $actionlabel = $state['action'] ? get_string('btn_' . $state['action'], 'labdefence') : '';
                if (labdefence_labdefence_enabled($labdefence) && $state['action'] === 'reregister') {
                    $actionlabel = get_string('labrescheduleaction', 'labdefence');
                }
                $disabled = !empty($state['disabled']);

                $comment = $usercomments[$slotid] ?? '';
                $title = trim($trainerlabel . ' · ' . $locationlabel . ' · ' . $timerange . ' · ' . ($count . '/' . $max));

                $slotattrs = array(
                    'class' => 'labdefence-grid-slot labdefence-grid-slot-meta ' . $statusclass,
                    'data-slotid' => $slotid,
                    'data-action' => (string)($state['action'] ?? ''),
                    'data-disabled' => $disabled ? '1' : '0',
                    'data-actionlabel' => (string)$actionlabel,
                    'data-teacher' => (string)$trainerlabel,
                    'data-mentorjson' => json_encode($mentoropts),
                    'data-selectedmentor' => (int)$selectedmentorid,
                    'data-labitemid' => (int)($userlabitem[$slotid] ?? 0),
                    'data-labname' => !empty($userlabitem[$slotid])
                        ? (string)($labnamemap[(int)$userlabitem[$slotid]] ?? '') : '',
                    'data-location' => (string)$locationlabel,
                    // Meeting URLs are private until this student owns the booking.
                    'data-locationlink' => !empty($state['isuserslot']) ? (string)($slot->locationlink ?? '') : '',
                    'data-timerange' => (string)$timerange,
                    'data-capacity' => (string)($count . '/' . $max),
                    'data-statustext' => (string)$statustext,
                    'data-comment' => (string)$comment,
                    'data-slotcomment' => (string)($slot->comments ?? ''),
                    'data-ismine' => !empty($state['isuserslot']) ? '1' : '0',
                    'title' => (string)$title,
                );

                // Slot meta remains hidden for JS. Parallel cells render
                // one privacy-safe status chip per materialized slot, so a mixed
                // free/busy state is never represented by one whole-cell colour.
                $cellcontent .= html_writer::tag('span', '', $slotattrs);
            }
            if ($parallelslotcount > 1) {
                $summary = get_string('gridparallelsummary', 'labdefence', (object)[
                    'total' => $parallelslotcount,
                    'free' => $parallelfree,
                    'busy' => $parallelbusy,
                    'mine' => $parallelmine,
                ]);
                $cellcontent .= html_writer::tag('span', s($summary), [
                    'class' => 'labdefence-grid-parallel-summary',
                ]);
            }

            if ($hasmine) {
                $cellstatus = 'labdefence-grid-status-mine';
            } else if ($hasfree && $hasbusy) {
                $cellstatus = 'labdefence-grid-status-mixed';
            } else {
                $cellstatus = $hasfree ? 'labdefence-grid-status-free' : 'labdefence-grid-status-busy';
            }
            $cell = new html_table_cell($cellcontent);
            $cell->attributes['class'] = 'labdefence-grid-cell labdefence-grid-cell-clickable ' . $cellstatus;
            $row->cells[] = $cell;
        }
        $rows[] = $row;
    }
    $table->data = $rows;

    $out .= html_writer::div(html_writer::table($table), 'labdefence-grid-wrapper');
    $out .= html_writer::end_div(); // labdefence-grid-container

    return $out;
}

/**
 * Week grid layout for teachers/admins (appointments tab).
 *
 * Shows the week grid but does not allow booking actions. Clicking a cell opens a modal
 * with meeting link and participants.
 *
 * @param array $params
 * @param stdClass $instance
 * @return string
 */
function labdefence_generate_trainer_grid_view(array $params, stdClass $instance): string {
    global $DB, $USER, $PAGE;

    $labdefence = $instance->labdefence;
    $isexistinggrouplabdefence = (int)$labdefence->isgrouplabdefence === LABDEFENCE_GROUPMODE_EXISTINGGROUPS;
    $tz = core_date::get_user_timezone_object();

    // Load slots.
    $slots = labdefence_get_all_slots((int)$labdefence->id, $params);
    if (!$slots) {
        return html_writer::div(get_string('message_warning_no_slots_selected', 'labdefence'), 'alert alert-warning');
    }

    $slotids = array_map(function($s) { return (int)$s->id; }, $slots);
    list($insql, $inparams) = $DB->get_in_or_equal($slotids, SQL_PARAMS_NAMED);

    // Trainers for each slot.
    $slottrainers = array();   // slotid => [fullname, ...]
    $slottrainerids = array(); // slotid => [trainerid, ...]
    $rs = $DB->get_recordset_sql(
        "SELECT t.slotid, t.trainerid, u.firstname, u.lastname
           FROM {labdefence_slot_trainer} t
           JOIN {user} u ON u.id = t.trainerid
          WHERE t.slotid $insql",
        $inparams
    );
    foreach ($rs as $r) {
        $slottrainers[$r->slotid] = $slottrainers[$r->slotid] ?? array();
        $slottrainerids[$r->slotid] = $slottrainerids[$r->slotid] ?? array();
        $slottrainerids[$r->slotid][] = (int)$r->trainerid;
        $slottrainers[$r->slotid][] = fullname((object)array(
            'id' => $r->trainerid, 'firstname' => $r->firstname, 'lastname' => $r->lastname
        ), true);
    }
    $rs->close();

    // Fallback: legacy teacherid.
    $teacherids = array();
    foreach ($slots as $slot) {
        if (property_exists($slot, 'teacherid') && !empty($slot->teacherid)) {
            $teacherids[(int)$slot->teacherid] = true;
        }
    }
    $teachermap = array();
    if ($teacherids) {
        list($tins, $tparams) = $DB->get_in_or_equal(array_keys($teacherids), SQL_PARAMS_NAMED);
        $teachers = $DB->get_records_select('user', "id $tins", $tparams, 'lastname, firstname', 'id, firstname, lastname');
        foreach ($teachers as $t) {
            $teachermap[(int)$t->id] = fullname($t, true);
        }
    }

    // Role-based visibility. Legacy Lab Defence keeps its historical capability semantics.
    // Lab Defence requires explicit all-lanes authority because ordinary teachers also have
    // addslots/editslots by default and those capabilities must not reveal parallel mentor lanes.
    $context = $instance->context;
    $lablanescope = labdefence_labdefence_enabled($labdefence);
    if ($lablanescope) {
        $isprivileged = has_capability('mod/labdefence:viewalltrainerlanes', $context, $USER, false)
            || has_capability('moodle/site:config', \context_system::instance(), $USER, false);
    } else {
        $isprivileged = has_capability('mod/labdefence:editslots', $context, $USER, false)
            || has_capability('mod/labdefence:addslots', $context, $USER, false)
            || has_capability('moodle/site:config', \context_system::instance(), $USER, false);
    }

    // Optional restriction: mentors should only see students from their groups (in activity grouping).
    $mentorstudentmap = null;
    $allowedstudentset = array();
    $allowedgroupset = array();
    $cfg = get_config('labdefence');
    if (!$isprivileged && !empty($cfg->restrictmentorsbygroup)) {
        $mentorstudentmap = labdefence_get_students_for_mentor($instance->cm, (int)$USER->id);
        $allowedstudentset = array_flip($mentorstudentmap['userids']);
        $allowedgroupset = array_flip($mentorstudentmap['groupids']);
    }
    $selectedmentorslots = [];
    if (!$isprivileged && $lablanescope) {
        [$selectedappsql, $selectedappparams] = $DB->get_in_or_equal(
            $slotids, SQL_PARAMS_NAMED, 'gridselectedappslot'
        );
        [$selectedqueuesql, $selectedqueueparams] = $DB->get_in_or_equal(
            $slotids, SQL_PARAMS_NAMED, 'gridselectedqueueslot'
        );
        $selectedparams = $selectedappparams + $selectedqueueparams + [
            'gridselectedmentor' => (int)$USER->id,
            'gridselectedqueue' => (int)$USER->id,
        ];
        $selectedmentorslots = array_fill_keys(array_map('intval', $DB->get_fieldset_sql(
            "SELECT DISTINCT a.slotid
               FROM {labdefence_slot_appointments} a
              WHERE a.slotid {$selectedappsql} AND a.teacherapplicantid = :gridselectedmentor
              UNION
             SELECT DISTINCT q.slotid
               FROM {labdefence_slot_queues} q
              WHERE q.slotid {$selectedqueuesql} AND q.teacherapplicantid = :gridselectedqueue",
            $selectedparams
        )), true);
    }
    if (!$isprivileged) {
        $slots = array_values(array_filter($slots, function($slot) use ($USER, $slottrainerids,
                $selectedmentorslots, $lablanescope) {
            $sid = (int)$slot->id;
            if (!empty($slottrainerids[$sid]) && in_array((int)$USER->id, $slottrainerids[$sid], true)) {
                return true;
            }
            if ($lablanescope && !empty($selectedmentorslots[$sid])) {
                return true;
            }
            return property_exists($slot, 'teacherid') && !empty($slot->teacherid)
                && (int)$slot->teacherid === (int)$USER->id;
        }));
        if (!$slots) {
            return html_writer::div(get_string('grid_nomentslots', 'labdefence'), 'alert alert-warning');
        }
    }

    // Mentor filter (privileged view only).
    $selectedmentor = (!$isprivileged || empty($params['mentor'])) ? 0 : (int)$params['mentor'];
    $mentorids = array();
    foreach ($slottrainerids as $ids) {
        foreach ($ids as $mid) {
            $mentorids[$mid] = true;
        }
    }
    foreach ($slots as $slot) {
        if (property_exists($slot, 'teacherid') && !empty($slot->teacherid)) {
            $mentorids[(int)$slot->teacherid] = true;
        }
    }
    $mentorlist = array();
    if ($mentorids) {
        $ids = array_keys($mentorids);
        list($mins, $mparams) = $DB->get_in_or_equal($ids, SQL_PARAMS_NAMED);
        $musers = $DB->get_records_select('user', "id $mins", $mparams, 'lastname, firstname', 'id, firstname, lastname');
        foreach ($musers as $mu) {
            $mentorlist[(int)$mu->id] = fullname($mu, true);
        }
    }
    if ($selectedmentor) {
        $slots = array_values(array_filter($slots, function($slot) use ($selectedmentor, $slottrainerids) {
            $sid = (int)$slot->id;
            if (!empty($slottrainerids[$sid]) && in_array($selectedmentor, $slottrainerids[$sid], true)) {
                return true;
            }
            return property_exists($slot, 'teacherid') && !empty($slot->teacherid) && (int)$slot->teacherid === $selectedmentor;
        }));
        if (!$slots) {
            return html_writer::div(get_string('grid_nomentslots', 'labdefence'), 'alert alert-warning');
        }
    }

    // Appointment counts per slot. Existing-course groups are counted as one
    // logical scope per Moodle group, not as one count per participant row.
    $appcounts = array();
    $countwhere = "a.slotid $insql";
    $countparams = $inparams;
    if (!$isprivileged) {
        if ($lablanescope) {
            $countwhere .= " AND (a.teacherapplicantid = :tid"
                . " OR ((a.teacherapplicantid IS NULL OR a.teacherapplicantid = 0)"
                . " AND EXISTS (SELECT 1 FROM {labdefence_slot_trainer} gst"
                . " WHERE gst.slotid = a.slotid AND gst.trainerid = :persistenttid)))";
            $countparams['tid'] = (int)$USER->id;
            $countparams['persistenttid'] = (int)$USER->id;
        } else {
            $countwhere .= " AND (a.teacherapplicantid = :tid OR a.teacherapplicantid IS NULL)";
            $countparams['tid'] = (int)$USER->id;
        }
    }
    if ($isexistinggrouplabdefence) {
        $scopes = array();
        $rs = $DB->get_recordset_sql(
            "SELECT a.slotid, a.groupid, a.userid
               FROM {labdefence_slot_appointments} a
              WHERE $countwhere",
            $countparams
        );
        foreach ($rs as $r) {
            $slotid = (int)$r->slotid;
            $scopekey = !empty($r->groupid) ? 'g' . (int)$r->groupid : 'u' . (int)$r->userid;
            $scopes[$slotid][$scopekey] = true;
        }
        $rs->close();
        foreach ($scopes as $slotid => $slotscopes) {
            $appcounts[(int)$slotid] = count($slotscopes);
        }
    } else {
        $rs = $DB->get_recordset_sql(
            "SELECT a.slotid, COUNT(*) AS cnt
               FROM {labdefence_slot_appointments} a
              WHERE $countwhere
           GROUP BY a.slotid",
            $countparams
        );
        foreach ($rs as $r) {
            $appcounts[(int)$r->slotid] = (int)$r->cnt;
        }
        $rs->close();
    }

    // Participants + comments per slot.
    $participants = array(); // slotid => [human-readable scopes]
    $participantcomments = array(); // slotid => 'Name: comment\n'
    $transferassignids = array(); // slotid => assignid for the native transfer/assignment view
    $groupentries = array(); // slotid => groupid => group metadata and booked members
    $apptwhere = "a.slotid $insql";
    $apptparams = $inparams;
    if (!$isprivileged) {
        if ($lablanescope) {
            $apptwhere .= " AND (a.teacherapplicantid = :tid"
                . " OR ((a.teacherapplicantid IS NULL OR a.teacherapplicantid = 0)"
                . " AND EXISTS (SELECT 1 FROM {labdefence_slot_trainer} ast"
                . " WHERE ast.slotid = a.slotid AND ast.trainerid = :persistenttid)))";
            $apptparams['tid'] = (int)$USER->id;
            $apptparams['persistenttid'] = (int)$USER->id;
        } else {
            $apptwhere .= " AND (a.teacherapplicantid = :tid OR a.teacherapplicantid IS NULL)";
            $apptparams['tid'] = (int)$USER->id;
        }
    }
    $rs = $DB->get_recordset_sql(
        "SELECT a.slotid, a.userid, a.groupid, a.comments, a.teacherapplicantid, u.firstname, u.lastname, g.name AS groupname, tu.firstname AS tfirstname, tu.lastname AS tlastname
           FROM {labdefence_slot_appointments} a
      LEFT JOIN {user} u ON u.id = a.userid
      LEFT JOIN {user} tu ON tu.id = a.teacherapplicantid
      LEFT JOIN {groups} g ON g.id = a.groupid
          WHERE $apptwhere
       ORDER BY a.slotid ASC",
        $apptparams
    );
    foreach ($rs as $r) {
        $sid = (int)$r->slotid;

        // If group-based restriction is active for mentors, hide appointments outside of mentor's groups.
        if ($mentorstudentmap !== null) {
            if (!empty($r->groupid)) {
                if (empty($allowedgroupset[(int)$r->groupid])) {
                    continue;
                }
            } else if (!empty($r->userid)) {
                if (empty($allowedstudentset[(int)$r->userid])) {
                    continue;
                }
            }
        }

        $participants[$sid] = $participants[$sid] ?? array();
        $participantcomments[$sid] = $participantcomments[$sid] ?? array();

        // One existing Moodle group owns one logical appointment scope. Aggregate
        // its participant rows so mentors see “Team (Alice, Bob) → Mentor” once,
        // rather than the team name repeated once per member.
        if ($isexistinggrouplabdefence && !empty($r->groupid)) {
            $groupid = (int)$r->groupid;
            if (empty($transferassignids[$sid])) {
                $transferassignids[$sid] = $groupid;
            }
            if (!isset($groupentries[$sid][$groupid])) {
                $mentorname = '';
                if (!empty($r->teacherapplicantid) && !empty($r->tfirstname)) {
                    $mentorname = fullname((object)array(
                        'id' => $r->teacherapplicantid,
                        'firstname' => $r->tfirstname,
                        'lastname' => $r->tlastname,
                    ), true);
                }
                $groupentries[$sid][$groupid] = array(
                    'groupname' => (string)($r->groupname ?? ''),
                    'mentorname' => $mentorname,
                    'members' => array(),
                    'comments' => array(),
                );
            }
            if (!empty($r->userid)) {
                $membername = fullname((object)array(
                    'id' => $r->userid,
                    'firstname' => $r->firstname,
                    'lastname' => $r->lastname,
                ), true);
                $groupentries[$sid][$groupid]['members'][$membername] = $membername;
            }
            if (trim((string)$r->comments) !== '') {
                $groupentries[$sid][$groupid]['comments'][trim((string)$r->comments)] = trim((string)$r->comments);
            }
            continue;
        }

        $name = !empty($r->userid)
            ? fullname((object)array('id' => $r->userid, 'firstname' => $r->firstname, 'lastname' => $r->lastname), true)
            : '';
        if ($name !== '') {
            $mentorname = '';
            if (!empty($r->teacherapplicantid) && !empty($r->tfirstname)) {
                $mentorname = fullname((object)array('id' => $r->teacherapplicantid, 'firstname' => $r->tfirstname, 'lastname' => $r->tlastname), true);
            }
            $namewithmentor = $name;
            if ($mentorname !== '') {
                $namewithmentor .= ' → ' . $mentorname;
            }
            $participants[$sid][] = $namewithmentor;
            if (empty($transferassignids[$sid]) && !empty($r->userid)) {
                $transferassignids[$sid] = (int)$r->userid;
            }

            if (trim((string)$r->comments) !== '') {
                $participantcomments[$sid][] = $namewithmentor . ': ' . trim((string)$r->comments);
            }
        }
    }
    $rs->close();

    // Render each existing-course group as one logical participant scope.
    foreach ($groupentries as $sid => $entries) {
        ksort($entries, SORT_NUMERIC);
        foreach ($entries as $entry) {
            $members = array_values($entry['members']);
            sort($members, SORT_NATURAL | SORT_FLAG_CASE);
            $groupname = $entry['groupname'] !== '' ? $entry['groupname'] : '-';
            $label = $groupname;
            if ($members) {
                $label .= ' (' . implode(', ', $members) . ')';
            }
            if ($entry['mentorname'] !== '') {
                $label .= ' → ' . $entry['mentorname'];
            }
            $participants[$sid][] = $label;
            foreach ($entry['comments'] as $comment) {
                $participantcomments[$sid][] = $label . ': ' . $comment;
            }
        }
    }

    // Keep counts in sync with restricted participant list.
    if ($mentorstudentmap !== null) {
        foreach ($participants as $sid => $plist) {
            $appcounts[(int)$sid] = count($plist);
        }
    }

    // Determine week range based on slot start times.
    $minstart = (int)$slots[0]->starttime;
    $maxstart = (int)$slots[count($slots) - 1]->starttime;
    foreach ($slots as $s) {
        $minstart = min($minstart, (int)$s->starttime);
        $maxstart = max($maxstart, (int)$s->starttime);
    }
    $mindt = new DateTime('@' . $minstart);
    $mindt->setTimezone($tz);
    $maxdt = new DateTime('@' . $maxstart);
    $maxdt->setTimezone($tz);

    $weekstartdt = clone $mindt;
    $weekstartdt->setTime(0, 0, 0);
    $weekstartdt->modify('monday this week');
    $weekenddt = clone $maxdt;
    $weekenddt->setTime(0, 0, 0);
    $weekenddt->modify('monday this week');

    $weeks = array();
    $cur = clone $weekstartdt;
    while ($cur <= $weekenddt) {
        $ws = $cur->getTimestamp();
        $weeks[$ws] = array('weekstart' => $ws, 'slots' => array(), 'times' => array());
        $cur->modify('+7 days');
    }

    // Group slots by week/day/time.
    foreach ($slots as $slot) {
        $sid = (int)$slot->id;
        $dt = new DateTime('@' . (int)$slot->starttime);
        $dt->setTimezone($tz);
        $wkdt = clone $dt;
        $wkdt->setTime(0, 0, 0);
        $wkdt->modify('monday this week');
        $wk = $wkdt->getTimestamp();
        if (!isset($weeks[$wk])) {
            continue;
        }
        $weekday = (int)$dt->format('N');
        $timekey = $dt->format('H:i');
        $weeks[$wk]['times'][$timekey] = true;
        if (!isset($weeks[$wk]['slots'][$timekey])) {
            $weeks[$wk]['slots'][$timekey] = array();
        }
        if (!isset($weeks[$wk]['slots'][$timekey][$weekday])) {
            $weeks[$wk]['slots'][$timekey][$weekday] = array();
        }
        $weeks[$wk]['slots'][$timekey][$weekday][] = $slot;
    }
    foreach ($weeks as $k => $w) {
        $times = array_keys($w['times']);
        sort($times);
        $weeks[$k]['times'] = $times;
    }

    // Select week. A plain view.php?id=... URL should open the user's
    // current week, not the first week in the Lab Defence. If the current week is
    // outside the slot range, add it as an empty navigable week.
    $nowdt = new DateTime('now', $tz);
    $nowwk = clone $nowdt;
    $nowwk->setTime(0, 0, 0);
    $nowwk->modify('monday this week');
    $currentweekstart = $nowwk->getTimestamp();
    if (!isset($weeks[$currentweekstart])) {
        $weeks[$currentweekstart] = array('weekstart' => $currentweekstart, 'slots' => array(), 'times' => array());
    }

    $weekkeys = array_keys($weeks);
    sort($weekkeys);
    $selectedweekstart = !empty($params['weekstart']) ? (int)$params['weekstart'] : 0;
    if ($selectedweekstart) {
        $selecteddt = new DateTime('@' . $selectedweekstart);
        $selecteddt->setTimezone($tz);
        $selecteddt->setTime(0, 0, 0);
        $selecteddt->modify('monday this week');
        $selectedweekstart = $selecteddt->getTimestamp();
        if (!isset($weeks[$selectedweekstart])) {
            $weeks[$selectedweekstart] = array('weekstart' => $selectedweekstart, 'slots' => array(), 'times' => array());
            $weekkeys = array_keys($weeks);
            sort($weekkeys);
        }
    } else {
        $selectedweekstart = $currentweekstart;
    }
    $params['weekstart'] = $selectedweekstart;
    $selectedweek = $weeks[$selectedweekstart];
    $selectedindex = array_search($selectedweekstart, $weekkeys, true);
    $prevweekstart = $selectedindex > 0 ? (int)$weeks[$weekkeys[$selectedindex - 1]]['weekstart'] : 0;
    $nextweekstart = $selectedindex < (count($weekkeys) - 1) ? (int)$weeks[$weekkeys[$selectedindex + 1]]['weekstart'] : 0;

    // Output.
    $out = '';

    // Legend.
    $out .= html_writer::start_div('labdefence-grid-legend mb-3');
    $out .= html_writer::tag('span', get_string('layout_legend_free', 'labdefence'),
        array('class' => 'labdefence-grid-legend-item labdefence-grid-status-free'));
    $out .= html_writer::tag('span', get_string('layout_legend_busy', 'labdefence'),
        array('class' => 'labdefence-grid-legend-item labdefence-grid-status-busy'));
    $out .= html_writer::tag('span', get_string('layout_legend_empty', 'labdefence'),
        array('class' => 'labdefence-grid-legend-item labdefence-grid-status-empty'));
    $out .= html_writer::end_div();

    // Mentor filter (if relevant).
    if (!empty($mentorlist) && $isprivileged) {
        $mentorbaseurl = new moodle_url('/mod/labdefence/view.php', array(
            'id' => $params['id'],
            'mode' => $params['mode'],
            'layout' => 'grid',
            'weekstart' => (int)$params['weekstart'],
        ));
        $selattrs = array(
            'class' => 'custom-select labdefence-grid-mentorselect',
            'data-baseurl' => $mentorbaseurl->out(false),
        );
        $select = html_writer::start_tag('select', $selattrs);
        $opt = array('value' => 0);
        if (!$selectedmentor) {
            $opt['selected'] = 'selected';
        }
        $select .= html_writer::tag('option', get_string('grid_mentor_all', 'labdefence'), $opt);
        foreach ($mentorlist as $mid => $mname) {
            $opt = array('value' => (int)$mid);
            if ($selectedmentor && (int)$mid === $selectedmentor) {
                $opt['selected'] = 'selected';
            }
            $select .= html_writer::tag('option', s($mname), $opt);
        }
        $select .= html_writer::end_tag('select');
        $out .= html_writer::div(html_writer::span(get_string('grid_mentor', 'labdefence'), 'mr-2') . $select,
            'labdefence-grid-mentorbar mb-3 d-flex align-items-center');
    }

    // Week navigation.
    $nav = html_writer::start_div('labdefence-grid-weeknav mb-3 d-flex align-items-center flex-wrap');
    if ($prevweekstart) {
        $prevurl = new moodle_url('/mod/labdefence/view.php', array(
            'id' => $params['id'],
            'mode' => $params['mode'],
            'layout' => 'grid',
            'weekstart' => $prevweekstart,
            'mentor' => $selectedmentor,
        ));
        $nav .= html_writer::link($prevurl, get_string('grid_prev_week', 'labdefence'),
            array('class' => 'btn btn-secondary mr-2'));
    } else {
        $nav .= html_writer::tag('span', get_string('grid_prev_week', 'labdefence'),
            array('class' => 'btn btn-secondary mr-2 disabled'));
    }
    if ($nextweekstart) {
        $nexturl = new moodle_url('/mod/labdefence/view.php', array(
            'id' => $params['id'],
            'mode' => $params['mode'],
            'layout' => 'grid',
            'weekstart' => $nextweekstart,
            'mentor' => $selectedmentor,
        ));
        $nav .= html_writer::link($nexturl, get_string('grid_next_week', 'labdefence'),
            array('class' => 'btn btn-secondary mr-2'));
    } else {
        $nav .= html_writer::tag('span', get_string('grid_next_week', 'labdefence'),
            array('class' => 'btn btn-secondary mr-2 disabled'));
    }

    // Week select.
    $baseurl = new moodle_url('/mod/labdefence/view.php', array(
        'id' => $params['id'],
        'mode' => $params['mode'],
        'layout' => 'grid',
        'mentor' => $selectedmentor,
    ));
    $selectattrs = array(
        'class' => 'custom-select labdefence-grid-weekselect',
        'data-baseurl' => $baseurl->out(false),
    );
    $select = html_writer::start_tag('select', $selectattrs);
    foreach ($weekkeys as $wk) {
        $ws = (int)$weeks[$wk]['weekstart'];
        $wst = new DateTime('@' . $ws);
        $wst->setTimezone($tz);
        $wed = clone $wst;
        $wed->modify('+6 days');
        $label = userdate($wst->getTimestamp(), get_string('strftimedateshort', 'langconfig')) .
            ' – ' . userdate($wed->getTimestamp(), get_string('strftimedateshort', 'langconfig'));
        $optattrs = array('value' => $ws);
        if ($ws === $selectedweekstart) {
            $optattrs['selected'] = 'selected';
        }
        $select .= html_writer::tag('option', s($label), $optattrs);
    }
    $select .= html_writer::end_tag('select');
    $nav .= html_writer::div(html_writer::span(get_string('grid_week', 'labdefence'), 'mr-2') . $select,
        'ml-auto d-flex align-items-center');
    $nav .= html_writer::end_div();
    $out .= $nav;

    // Container for JS (modal + week switching).
    $containerattrs = array(
        'class' => 'labdefence-grid-container',
        'data-cmid' => (int)$params['id'],
        'data-mode' => (int)$params['mode'],
        'data-layout' => 'grid',
        'data-weekstart' => (int)$params['weekstart'],
        'data-sesskey' => sesskey(),
        'data-viewaction' => (new moodle_url('/mod/labdefence/view_action.php'))->out(false),
    );
    $out .= html_writer::start_div('', $containerattrs);

    $PAGE->requires->js_call_amd('mod_labdefence/gridbooking', 'init', array(array(
        'cmid' => (int)$params['id'],
        'mode' => (int)$params['mode'],
        'layout' => 'grid',
        'weekstart' => (int)$params['weekstart'],
        'sesskey' => sesskey(),
        'viewaction' => (new moodle_url('/mod/labdefence/view_action.php'))->out(false),
    )));

    // Build table.
    $table = new html_table();
    $table->attributes['class'] = 'generaltable labdefence-grid-table';

    $head = array();
    $head[] = new html_table_cell(get_string('layout_time', 'labdefence'));
    for ($weekday = 1; $weekday <= 7; $weekday++) {
        $daydt = new DateTime('@' . (int)$params['weekstart']);
        $daydt->setTimezone($tz);
        $daydt->modify('+' . ($weekday - 1) . ' days');
        $weekdayname = userdate($daydt->getTimestamp(), '%A');
        $weekdayname = core_text::strtoupper(core_text::substr($weekdayname, 0, 1)) . core_text::substr($weekdayname, 1);
        $label = $weekdayname . html_writer::empty_tag('br') .
            userdate($daydt->getTimestamp(), get_string('strftimedateshort', 'langconfig'));
        $head[] = new html_table_cell($label);
    }
    $table->head = array_map(function($c) {
        $c->attributes['class'] = 'labdefence-grid-header';
        return $c;
    }, $head);

    $rows = array();
    foreach ($selectedweek['times'] as $timekey) {
        $row = new html_table_row();
        $timecell = new html_table_cell(s($timekey));
        $timecell->attributes['class'] = 'labdefence-grid-timecell';
        $row->cells[] = $timecell;

        for ($weekday = 1; $weekday <= 7; $weekday++) {
            if (empty($selectedweek['slots'][$timekey][$weekday])) {
                $cell = new html_table_cell('');
                $cell->attributes['class'] = 'labdefence-grid-cell labdefence-grid-status-empty';
                $row->cells[] = $cell;
                continue;
            }

            $cellcontent = '';
            $hasfree = false;
            $hasbusy = false;
            $parallelfree = 0;
            $parallelbusy = 0;
            $parallelslotcount = count($selectedweek['slots'][$timekey][$weekday]);
            foreach ($selectedweek['slots'][$timekey][$weekday] as $slot) {
                $sid = (int)$slot->id;
                $count = $appcounts[$sid] ?? 0;
                $mentoridsforcap = $slottrainerids[$sid] ?? array();
                if (!$mentoridsforcap && property_exists($slot, 'teacherid') && !empty($slot->teacherid)) {
                    $mentoridsforcap = array((int)$slot->teacherid);
                }
                $max = $isexistinggrouplabdefence ? 1
                    : labdefence_get_effective_slot_capacity($slot, count($mentoridsforcap));
                $isfull = $max > 0 && $count >= $max;
                $statusclass = $isfull ? 'labdefence-grid-status-busy' : 'labdefence-grid-status-free';
                $statustext = $isfull ? get_string('layout_status_busy', 'labdefence') : get_string('layout_status_free', 'labdefence');
                $hasfree = $hasfree || !$isfull;
                $hasbusy = $hasbusy || $isfull;
                if ($isfull) {
                    $parallelbusy++;
                } else {
                    $parallelfree++;
                }

                $end = (int)$slot->starttime + (int)$slot->duration;
                $timerange = userdate((int)$slot->starttime, '%H:%M') . '–' . userdate($end, '%H:%M');
                $names = $slottrainers[$sid] ?? array();
                if (!$names && property_exists($slot, 'teacherid') && !empty($slot->teacherid) && !empty($teachermap[(int)$slot->teacherid])) {
                    $names = array($teachermap[(int)$slot->teacherid]);
                }
                $trainerlabel = $names ? implode(', ', $names) : '-';

                $plist = $participants[$sid] ?? array();
                $ptext = $plist ? (get_string('participants', 'labdefence') . ': ' . implode(', ', $plist)) : '';
                $pcomments = !empty($participantcomments[$sid]) ? implode("\n", $participantcomments[$sid]) : '';
                $transferurl = '';
                if (!empty($transferassignids[$sid]) && has_capability('mod/labdefence:assignslots', $context, null, true)) {
                    $transferurl = (new moodle_url('/mod/labdefence/view.php', array(
                        'id' => $params['id'],
                        'mode' => '4',
                        'layout' => 'grid',
                        'sort' => 'datetime',
                        'assignid' => (int)$transferassignids[$sid],
                    )))->out(false);
                }

                $slotattrs = array(
                    'class' => 'labdefence-grid-slot labdefence-grid-slot-meta ' . $statusclass,
                    'data-slotid' => (int)$sid,
                    'data-action' => '',
                    'data-disabled' => '1',
                    'data-actionlabel' => '',
                    'data-teacher' => (string)$trainerlabel,
                    'data-location' => (string)($slot->location ?? '-'),
                    'data-locationlink' => (string)($slot->locationlink ?? ''),
                    'data-timerange' => (string)$timerange,
                    'data-capacity' => (string)($count . '/' . $max),
                    'data-statustext' => (string)$statustext,
                    'data-comment' => '',
                    'data-slotcomment' => (string)($slot->comments ?? ''),
                    'data-ismine' => '0',
                    'data-participants' => (string)$ptext,
                    'data-participantcomments' => (string)$pcomments,
                    'data-transferurl' => (string)$transferurl,
                );
                $cellcontent .= html_writer::tag('span', '', $slotattrs);
            }
            if ($parallelslotcount > 1) {
                $summary = get_string('gridstaffparallelsummary', 'labdefence', (object)[
                    'total' => $parallelslotcount,
                    'free' => $parallelfree,
                    'busy' => $parallelbusy,
                ]);
                $cellcontent .= html_writer::tag('span', s($summary), [
                    'class' => 'labdefence-grid-parallel-summary',
                ]);
            }
            $cellstatus = ($hasfree && $hasbusy) ? 'labdefence-grid-status-mixed'
                : ($hasfree ? 'labdefence-grid-status-free' : 'labdefence-grid-status-busy');
            $cell = new html_table_cell($cellcontent);
            $cell->attributes['class'] = 'labdefence-grid-cell labdefence-grid-cell-clickable ' . $cellstatus;
            $row->cells[] = $cell;
        }

        $rows[] = $row;
    }
    $table->data = $rows;

    $out .= html_writer::div(html_writer::table($table), 'labdefence-grid-wrapper');
    $out .= html_writer::end_div();

    return $out;
}

/**
 * Computes the registration-related action state for a given slot for the current user.
 * Mirrors labdefence_participants_action() logic but returns structured data for JS/UI usage.
 *
 * @param array $params
 * @param stdClass $slot
 * @return array{action:string, disabled:bool, isuserslot:bool, isalreadyinqueue:bool}
 */
function labdefence_get_slot_action_state(array $params, stdClass $slot): array {
    global $DB, $USER;

    $slotx = new labdefence_slot($slot);
    list(, , $labdefence, $context) = labdefence_get_course_module_data();

    $rightregister = has_capability('mod/labdefence:register', $context, null, false);
    $rightunregister = has_capability('mod/labdefence:unregister', $context, null, false);
    $isuserslot = labdefence_get_slot_user_appointment($slotx) ? true : false;
    $labdefencedisabled = $slotx->labdefence_unavailable() || $slotx->labdefence_expired();
    $slotexpired = $slotx->is_past_due() || $slotx->is_past_deadline();
    $slotfull = $slotx->is_full();

    $disabled = $labdefencedisabled || !$slotx->labdefence_groupmode_user_has_access() || $slotx->is_evaluated();

    if ($labdefence->isgrouplabdefence == LABDEFENCE_GROUPMODE_EXISTINGGROUPS) {
        $isalreadyinqueue = $slotx->is_group_in_queue();
        if ($group = labdefence_fetch_user_group($USER->id, $labdefence->id)) {
            $bookingpolicy = labdefence_subject_booking_policy($labdefence, null, (int)$group->id);
            $lefttobook = $bookingpolicy['lefttobook'];
            $hasbookedalready = $bookingpolicy['hasactiveappointment'];
            $dailylimitreached = labdefence_userslotsdailylimitreached($labdefence, 0, $group->id);
        } else {
            $lefttobook = 0;
            $hasbookedalready = 0;
            $dailylimitreached = true;
        }
    } else {
        $isalreadyinqueue = $slotx->is_user_in_queue($USER->id);
        $bookingpolicy = labdefence_subject_booking_policy($labdefence, (int)$USER->id, null);
        $lefttobook = $bookingpolicy['lefttobook'];
        $hasbookedalready = $bookingpolicy['hasactiveappointment'];
        $dailylimitreached = labdefence_userslotsdailylimitreached($labdefence, $USER->id, 0);
    }

    $action = '';
    $isqueueable = $labdefence->queue && !$isalreadyinqueue && !$disabled;

    if ($isuserslot) {
        $action = 'unregister';
        $disabled |= !$rightunregister || $slotexpired || $slotx->is_evaluated();
    } else if (!$slotfull) {
        $disabled |= !$rightregister || $slotexpired;
        if ($lefttobook) {
            $action = 'register';
            $disabled |= $dailylimitreached;
        } else {
            if ($hasbookedalready) {
                // Reregister atomically replaces the current appointment(s),
                // so it does not consume an extra daily booking.
                $action = 'reregister';
            } else {
                $action = '';
            }
        }
    } else if ($slotfull) {
        if ($isqueueable) {
            $action = 'queue';
            $disabled |= !$rightregister || $slotexpired || !$lefttobook;
        }
    }

    if ($isalreadyinqueue) {
        $action = 'unqueue';
        $disabled |= !$rightunregister || $slotexpired;
    }

    return array(
        'action' => $action,
        'disabled' => (bool)$disabled,
        'isuserslot' => (bool)$isuserslot,
        'isalreadyinqueue' => (bool)$isalreadyinqueue,
    );
}

function labdefence_generate_registration_status_view($params, $instance) {
    $output = labdefence_generate_tab_row($params, $instance->context);
    $output .= labdefence_make_infobox($params, $instance->labdefence, $instance->context);

    $columns = array('status');
    if ($instance->labdefence->isgrouplabdefence == LABDEFENCE_GROUPMODE_EXISTINGGROUPS) {
        $columns[] = 'group';
        $columns[] = 'participants';
    } else {
        $columns[] = 'participants';
    }
    $sortable = array('status', 'group');
    if ($params['limitedwidth']) {
        $columns = array_merge($columns, array('bookings', 'datetime', 'teacher', 'actions'));
    } else {
        $columns = array_merge($columns, array('bookings', 'datetime', 'location', 'teacher', 'actions'));
    }
    $align = array_fill(0, count($columns), 'center');
    foreach ($columns as $index => $column) {
        if (in_array($column, ['group', 'participants', 'datetime', 'location', 'teacher'], true)) {
            $align[$index] = 'left';
        }
    }

    $table = new html_table();
    $table->id = 'slot_overview';
    $table->attributes['class'] = 'generaltable boxaligncenter overview';
    $table->head = labdefence_generate_reg_table_header($columns, $sortable, $params);
    $table->data = labdefence_generate_registration_table_content(
        $columns, $params, $instance->labdefence, $instance->context
    );
    $table->align = $align;

    $output .= labdefence_render_table_with_footer($table);

    return $output;
}

function labdefence_generate_assignment_view($params, $instance) {

    if ($instance->labdefence->isgrouplabdefence == LABDEFENCE_GROUPMODE_EXISTINGGROUPS) {
        $content = get_string('availableslotsfor', 'labdefence') .' <strong>' .
                labdefence_fetch_groupname($params['assignid']) . '</strong>';
    } else {
        $content = get_string('availableslotsfor', 'labdefence') .' <strong>' .
                labdefence_get_name_link($params['assignid']) . '</strong>';
    }
    $output = labdefence_make_section('assign', $content);

    if ($params['limitedwidth']) {
        $columns = array('datetime', 'participants', 'teacher', 'actions');
        $align = array('left', 'left', 'left', 'center');
        $sortable = array('datetime');
    } else {
        $columns = array('datetime', 'location', 'participants', 'teacher', 'actions');
        $align = array('left', 'left', 'left', 'left', 'center');
        $sortable = array('datetime', 'location');
    }

    $table = new html_table();
    $table->id = 'slot_overview';
    $table->attributes['class'] = 'generaltable boxaligncenter overview';
    $table->head = labdefence_generate_table_header($columns, $sortable, $params);
    $table->data = labdefence_generate_assignment_table_content($columns, $params, $instance->labdefence);
    $table->align = $align;

    $output .= labdefence_render_table_with_footer($table);

    return $output;
}

function labdefence_begin_form($params) {
    $url = new moodle_url('/mod/labdefence/view_action.php');
    $output = '<form name="viewform" action="' . $url->out() . '" method="post">';
    $output .= '<input type="hidden" name="id" value="' . $params['id'] . '" />';
    $output .= '<input type="hidden" name="mode" value="' . $params['mode'] . '" />';
    if (!empty($params['layout'])) {
        $output .= '<input type="hidden" name="layout" value="' . s($params['layout']) . '" />';
    }
    if (!empty($params['weekstart'])) {
        $output .= '<input type="hidden" name="weekstart" value="' . (int)$params['weekstart'] . '" />';
    }
    $output .= '<input type="hidden" name="sesskey" value="' . sesskey() . '" />';

    return $output;
}

function labdefence_end_form() {
    return '</form>';
}

function labdefence_generate_tab_row($params, $context) {
    global $OUTPUT;

    $thirdnav = array();
    $thirdnavlink = array();
    $url = new moodle_url('/mod/labdefence/view.php', array('id' => $params['id']));

    if (has_capability('mod/labdefence:viewallslots', $context, null, true)
            || has_capability('mod/labdefence:viewmyslots', $context, null, true)) {
        $url->param('mode', LABDEFENCE_TAB_APPOINTMENTS_VIEW);
        $thirdnavlink[LABDEFENCE_TAB_APPOINTMENTS_VIEW] = $url->out();
        $thirdnav[$thirdnavlink[LABDEFENCE_TAB_APPOINTMENTS_VIEW]] = get_string('taballapp', 'labdefence');
    }

    if (has_capability('mod/labdefence:viewregistrations', $context, null, true)) {
        $url->param('mode', LABDEFENCE_TAB_REGISTRATION_STATUS_VIEW);
        $thirdnavlink[LABDEFENCE_TAB_REGISTRATION_STATUS_VIEW] = $url->out();
        $thirdnav[$thirdnavlink[LABDEFENCE_TAB_REGISTRATION_STATUS_VIEW]] = get_string('tabstatus', 'labdefence');
    }

    if (has_capability('mod/labdefence:viewstudentview', $context, null, true)) {
        $url->param('mode', LABDEFENCE_TAB_STUDENT_VIEW);
        $thirdnavlink[LABDEFENCE_TAB_STUDENT_VIEW] = $url->out();
        $thirdnav[$thirdnavlink[LABDEFENCE_TAB_STUDENT_VIEW]] = get_string('tabstud', 'labdefence');
    }

    if (count($thirdnavlink) > 1) {
        if (!empty($params['labdefencemode'])) {
            $labels = [
                LABDEFENCE_TAB_APPOINTMENTS_VIEW => get_string('labtabappointments', 'labdefence'),
                LABDEFENCE_TAB_REGISTRATION_STATUS_VIEW => get_string('labtabstatus', 'labdefence'),
                LABDEFENCE_TAB_STUDENT_VIEW => get_string('labtabstudent', 'labdefence'),
            ];
            $tabs = '';
            foreach ($thirdnavlink as $mode => $link) {
                $class = 'btn ' . ((int)$mode === (int)$params['mode'] ? 'btn-primary' : 'btn-secondary');
                $tabs .= html_writer::link($link, $labels[(int)$mode] ?? ($thirdnav[$link] ?? ''), ['class' => $class]);
            }
            return html_writer::div($tabs, 'labdefence-labdefence-tabs d-flex flex-wrap mb-3');
        }
        $urlselector = new \url_select($thirdnav, $thirdnavlink[$params['mode']]);
        return $OUTPUT->render($urlselector);
    } else {
        return ''; // If only one select option is enabled, hide the selector altogether.
    }
}

function labdefence_generate_actionlink_bar($context, $labdefenceexpired, $labdefence) {

    $output = '<div name="actionlink_bar" class="buttons mdl-align">';

    $output .= html_writer::span(get_string('selectedslots', 'labdefence'));

    $actions = [];
    if (has_capability("mod/labdefence:editslots", $context, null, true) && !$labdefenceexpired) {
        $actions['edit'] = get_string('actionlink_edit', 'labdefence');
    }
    if (has_capability("mod/labdefence:deleteslots", $context, null, true) && !$labdefenceexpired) {
        $actions['delete'] = get_string('actionlink_delete', 'labdefence');
    }
    if (has_capability("mod/labdefence:printslots", $context, null, true)) {
        $actions['print'] = get_string('actionlink_print', 'labdefence');
    }
    if (has_capability("mod/labdefence:evalslots", $context, null, true) && $labdefence->grade) {
        $actions['eval'] = get_string('actionlink_eval', 'labdefence');
    }

    $output .= html_writer::select(
        $actions, 'bulkaction', array('edit' => get_string('actionlink_edit', 'labdefence')), null,
        array('style' => 'margin-left:0.3em;margin-right:0.3em;')
    );
    $output .= '<input type="submit" id="bulkactionbutton" disabled class="btn btn-primary" value="' .
        get_string('btn_start', 'labdefence') . '"/>';

    $output .= '</div>';

    return $output;
}

function labdefence_generate_table_header($columns, $sortable, $params) {
    global $OUTPUT;

    $header = array();
    foreach ($columns as $column) {
        $columnhelpicon = $OUTPUT->help_icon($column, 'labdefence', '');
        if (in_array($column, $sortable)) {
            if ($params['sort'] != $column) {
                $columnicon = '';
                $columndir = 'ASC';
            } else {
                $columndir = $params['dir'] == 'ASC' ? 'DESC' : 'ASC';
                $icon = $params['dir'] == 'ASC' ? 'fa-sort-up' : 'fa-sort-down';
                $columnstr = $params['dir'] == 'ASC' ? 'up' : 'down';
                $columnicon = labdefence_get_fa_icon("fa $icon ml-1", get_string($columnstr));
            }
            $viewurl = new moodle_url(
                '/mod/labdefence/view.php',
                array('id' => $params['id'], 'mode' => $params['mode'], 'sort' => $column, 'dir' => $columndir,
                'psort' => $params['psort'], 'pdir' => $params['pdir'])
            );
            $cell = new html_table_cell(
                html_writer::link($viewurl, get_string("th_{$column}", 'labdefence')) . $columnicon . $columnhelpicon);
        } else if ($column == 'select') {
            $cell = new html_table_cell(
                html_writer::checkbox(
                    'select', null, false, '',
                    array('title' => get_string('select_all_slots', 'labdefence'))
                )
            );
        } else if ($column == 'singleslotcommands') {
            $cell = new html_table_cell(get_string("th_actions", 'labdefence') . $columnhelpicon);
        } else if ($column == 'participants') {
            $cell = labdefence_get_participants_tableheadercell($params, $column, $columnhelpicon);
        } else {
            $cell = new html_table_cell(get_string("th_{$column}", 'labdefence') . $columnhelpicon);
        }
        $cell->header = true;
        $header[] = $cell;
    }
    return $header;
}

function labdefence_generate_reg_table_header($columns, $sortable, $params) {

    $header = array();
    foreach ($columns as $column) {
        if ($column != 'group' && $column != 'participants' && in_array($column, $sortable)) {
            if ($params['sort'] != $column) {
                $columnicon = '';
                $columndir = 'ASC';
            } else {
                $columndir = $params['dir'] == 'ASC' ? 'DESC' : 'ASC';
                $icon = $params['dir'] == 'ASC' ? 'fa-sort-up' : 'fa-sort-down';
                $columnstr = $params['dir'] == 'ASC' ? 'up' : 'down';
                $columnicon = labdefence_get_fa_icon("fa $icon ml-1", get_string($columnstr));
            }

            $viewurl = new moodle_url(
                '/mod/labdefence/view.php',
                array('id' => $params['id'], 'mode' => $params['mode'], 'sort' => $column, 'dir' => $columndir)
            );
            $cell = new html_table_cell(
                html_writer::link($viewurl, get_string("th_{$column}", 'labdefence')) . $columnicon
            );
        } else if ($column == 'group') {

            if ($params['sort'] != $column) {
                $columnicon = '';
                $columndir = 'ASC';
            } else {
                $columndir = $params['dir'] == 'ASC' ? 'DESC' : 'ASC';
                $icon = $params['dir'] == 'ASC' ? 'fa-sort-up' : 'fa-sort-down';
                $columnstr = $params['dir'] == 'ASC' ? 'up' : 'down';
                $columnicon = labdefence_get_fa_icon("fa $icon ml-1", get_string($columnstr));
            }
            $viewurl = new moodle_url(
                '/mod/labdefence/view.php',
                array('id' => $params['id'], 'mode' => $params['mode'], 'sort' => 'group', 'dir' => $columndir)
            );
            if ($params['sort'] == 'name') {
                $namedir = $params['dir'] == 'ASC' ? 'DESC' : 'ASC';
                $icon = $params['dir'] == 'ASC' ? 'fa-sort-up' : 'fa-sort-down';
                $namestr = $params['dir'] == 'ASC' ? 'up' : 'down';
                $nameicon = labdefence_get_fa_icon("fa $icon ml-1", get_string($namestr));

            } else {
                $namedir = 'ASC';
                $nameicon = '';
            }

            if ($params['sort'] == 'id') {
                $iddir = $params['dir'] == 'ASC' ? 'DESC' : 'ASC';
                $icon = $params['dir'] == 'ASC' ? 'fa-sort-up' : 'fa-sort-down';
                $idstr = $params['dir'] == 'ASC' ? 'up' : 'down';
                $idicon = labdefence_get_fa_icon("fa $icon ml-1", get_string($idstr));
            } else {
                $iddir = 'ASC';
                $idicon = '';
            }

            $urln = new moodle_url(
                '/mod/labdefence/view.php',
                array('id' => $params['id'], 'mode' => $params['mode'], 'sort' => 'name',
                'dir' => $namedir)
            );
            $urli = new moodle_url(
                '/mod/labdefence/view.php',
                array('id' => $params['id'], 'mode' => $params['mode'], 'sort' => 'id',
                'dir' => $iddir)
            );
            $links = "(" . html_writer::link($urln, get_string('name')) . $nameicon . "/"
                    . html_writer::link($urli, get_string('id', 'labdefence')) . $idicon . ")";

            $cell = new html_table_cell(
                html_writer::link($viewurl, get_string("th_{$column}", 'labdefence')) . $columnicon . " " . $links
            );
        } else if ($column == 'participants') {
            $columnhelpicon = "";
            $cell = labdefence_get_participants_tableheadercell($params, $column, $columnhelpicon);
        } else if ($column == 'select') {
            $cell = new html_table_cell(
                html_writer::checkbox(
                    'select', null, false, '',
                    array('title' => get_string('select_all_entries', 'labdefence'))
                )
            );
        } else {
            $cell = new html_table_cell(get_string("th_{$column}", 'labdefence'));
        }
        $cell->header = true;
        $cell->style = 'text-align: center; vertical-align: middle;';
        $header[] = $cell;
    }
    return $header;
}

function labdefence_generate_table_content($columns, $params, $labdefence, $onlyownslots = false) {
    global $DB, $USER;

    $translate = array('datetime' => "starttime {$params['dir']}", 'location' => "location {$params['dir']}",
            'teacher' => "lastname {$params['dir']}, firstname {$params['dir']}");

    if ($params['sort'] != 'participants') {
        $order = $translate[$params['sort']];
    } else {
        $order = "starttime ASC";
    }

    $apps = labdefence_get_all_user_appointments($labdefence);
    $userslots = array_column($apps, 'slotid', 'id');

    $sqlparams = array('labdefenceid' => $labdefence->id);
    if (!empty($params['onlymyteacherslots']) && $params['mode'] == LABDEFENCE_TAB_APPOINTMENTS_VIEW) {
        $cols = $DB->get_columns('labdefence_slots');
        $hasteacherid = !empty($cols['teacherid']);
        $mentorcondition = 'st.trainerid = :trainerid';
        $sqlparams['trainerid'] = (int)$USER->id;
        if ($hasteacherid) {
            $mentorcondition .= ' OR (s.teacherid IS NOT NULL AND s.teacherid = :legacyteacherid)';
            $sqlparams['legacyteacherid'] = (int)$USER->id;
        }
        $query = "SELECT DISTINCT s.*
                    FROM {labdefence_slots} s
               LEFT JOIN {labdefence_slot_trainer} st ON st.slotid = s.id
                   WHERE s.labdefenceid = :labdefenceid
                     AND ($mentorcondition)
                ORDER BY $order";
    } else if ($params['mode'] != LABDEFENCE_TAB_STUDENT_VIEW) {
        $query = "SELECT s.* FROM {labdefence_slots} s WHERE s.labdefenceid = :labdefenceid ORDER BY $order";
    } else {
        $query = "SELECT s.* FROM {labdefence_slots} s WHERE s.labdefenceid = :labdefenceid AND s.visible = 1 ORDER BY $order";
    }
    $slots = $DB->get_records_sql($query, $sqlparams);

    $showpasttimeslots = false;
    $showonlymyslots = false;
    $showonlyfreeslots = false;
    $showpastslots = false;
    $showmyslotsonly = false;

    $onlyownslotsmsg = "";

    $rows = array();
    if (count($slots) != 0) {
        $numshown = 0;
        $weekbefore = -1;
        foreach ($slots as $slot) {
            if ($isuserslot = array_search($slot->id, $userslots)) {
                $app = $apps[$isuserslot];
                if ($onlyownslots) {
                    $onlyownslotsmsg = "";
                    // App occured.
                    if ($slot->starttime - time() < 0) {
                        $textclass = "";
                        if ($slot->starttime + $slot->duration - time() < 0) {
                            $infotxt = get_string('infobox_app_occured', 'labdefence');
                        } else {
                            $infotxt = get_string('infobox_app_inprogress', 'labdefence');
                        }
                        $onlyownslotsmsg .= labdefence_get_icon_msg($infotxt, 'message_info', $textclass);
                    } else {
                        // Deadline countdown on.
                        if ($slot->starttime - $labdefence->relativedeadline - time() > 0) {
                            $a = new stdClass();
                            list($a->days, $a->hours, $a->minutes, $a->seconds) = labdefence_get_countdown(
                                $slot->starttime - $labdefence->relativedeadline - time());
                            $textclass = $a->days > 1 ? "" : ($a->hours > 1 ? "text-info" : "text-danger");
                            $infotxt = get_string('infobox_deadline_countdown', 'labdefence', $a);
                            $onlyownslotsmsg .= labdefence_get_fa_icon("fa fa-bell-o fa-xs $textclass", $infotxt);
                        } else { // Deadline passed.
                            $textclass = "text-danger";
                            $infotxt = get_string('infobox_deadline_passed', 'labdefence');
                            $onlyownslotsmsg .= labdefence_get_fa_icon("fa fa-bell-slash-o fa-xs $textclass", $infotxt);
                        }
                        // App countdown on.
                        $a = new stdClass();
                        list($a->days, $a->hours, $a->minutes, $a->seconds) =
                            labdefence_get_countdown($slot->starttime - time());
                        $textclass = $a->days > 1 ? "" : ($a->hours > 1 ? "text-info" : "text-danger");
                        $infotxt = get_string('infobox_app_countdown', 'labdefence', $a);
                        $onlyownslotsmsg .= labdefence_get_fa_icon("fa fa-bell fa-xs $textclass", $infotxt);
                    }
                }
            } else {
                if ($onlyownslots) {
                    continue;
                } else {
                    $app = null;
                }
            }
            $slotx = new labdefence_slot($slot);
            if ($labdefence->isgrouplabdefence == LABDEFENCE_GROUPMODE_EXISTINGGROUPS) {
                      $alreadyinqueue = $slotx->is_group_in_queue();
            } else {
                      $alreadyinqueue = $slotx->is_user_in_queue($USER->id);
            }
            if (!$slotx->is_available()) {
                if ($params['mode'] != LABDEFENCE_TAB_STUDENT_VIEW || $isuserslot) {
                    $row = $rows[] = new html_table_row();
                    $row->attributes['class'] = 'unavailable';
                } else {
                    continue; // Slot isn't available yet.
                }
            } else {
                if ($labdefence->queue && $alreadyinqueue) {
                    $row = $rows[] = new html_table_row();
                    $row->attributes['class'] = 'queueing';
                } else {
                    $row = $rows[] = new html_table_row();
                    $row->attributes['class'] = '';
                }
            }
            if ($slotx->has_participants()) {
                $row->attributes['class'] .= 'registered';
            } else {
                $row->attributes['class'] .= 'not_registered';
            }
            $slotpastdue = $slotx->is_past_due();
            $myslotastrainer = false;
            if ($trainerids = labdefence_get_slot_trainers($slot->id)) {
                if (in_array($USER->id, $trainerids)) {
                    $myslotastrainer = true;
                }
            }
            if ($params['sort'] == 'datetime') {
                $week = (int)date('W', $slot->starttime);
                if ($weekbefore != -1 && $week != $weekbefore) {
                    $row->attributes['class'] .= ' newweek';
                }
                $weekbefore = $week;
            }
            $slotvisible = $slot->visible;
            $hidden = false;
            if ($slotpastdue) {
                $row->attributes['class'] .= ' past_due';
                if (!$showpasttimeslots && !$onlyownslots) {
                    $row->style = 'display: none;';
                    $hidden = true;
                }
            } else {
                $row->attributes['class'] .= ' not_past_due';
            }
            if ($myslotastrainer) {
                $row->attributes['class'] .= ' my_slot';
            } else {
                if ($showonlymyslots && $params['mode'] == LABDEFENCE_TAB_APPOINTMENTS_VIEW) {
                    $row->style = 'display: none;';
                    $hidden = true;
                }
                $row->attributes['class'] .= ' not_my_slot';
            }
            if (!$slotx->is_full()) {
                $row->attributes['class'] .= ' free_slot';
            } else {
                if ($showonlyfreeslots) {
                    $row->style = 'display: none;';
                    $hidden = true;
                }
                $row->attributes['class'] .= ' not_free_slot';
            }
            if (!$slotvisible && $params['mode'] == LABDEFENCE_TAB_APPOINTMENTS_VIEW) {
                $row->attributes['class'] .= ' unavailable';
            } else {
                if (!$slotvisible && $params['mode'] == LABDEFENCE_TAB_STUDENT_VIEW) {
                    $row->style = 'display: none;';
                    $hidden = true;
                }
                $row->attributes['class'] .= ' not_unavailable';
            }
            if (!$hidden) {
                $numshown++;
            }
            if (array_search($slot->id, $params['slots']) !== false) {
                $row->attributes['class'] .= ' affected_slot';
            }
            if (($params['mode'] == LABDEFENCE_TAB_STUDENT_VIEW) && $isuserslot) {
                $row->attributes['class'] .= ' registered_slot';
            }
            foreach ($columns as $column) {
                switch ($column) {
                    case 'select':
                        $cell = $row->cells[] = new html_table_cell(
                        html_writer::checkbox('slots[]', $slot->id, false, '',
                            array('class' => 'checkbox_slot')
                        )
                            );
                    break;
                    case 'singleslotcommands':
                        $cell = $row->cells[] = new html_table_cell(labdefence_slot_commands($slot->id, $params,
                            $labdefence->grade));
                    break;
                    case 'datetime':
                        if ($params['limitedwidth']) {
                            $showmeetinglink = !($params['mode'] == LABDEFENCE_TAB_STUDENT_VIEW && !$isuserslot);
                            $llink = $showmeetinglink ? labdefence_location_link($slot) : labdefence_location_label($slot);
                            $text = labdefence_date_time($slot, true);
                            if ($llink != "-") {
                                $text .= "<br>".$llink;
                            }
                            $cell = $row->cells[] = new html_table_cell($text);
                        } else {
                            $cell = $row->cells[] = new html_table_cell(labdefence_date_time($slot, true));
                        }
                    break;
                    case 'location':
                        $showmeetinglink = !($params['mode'] == LABDEFENCE_TAB_STUDENT_VIEW && !$isuserslot);
                        $locationout = $showmeetinglink ? labdefence_location_link($slot) : labdefence_location_label($slot);
                        $cell = $row->cells[] = new html_table_cell($locationout);
                    break;
                    case 'participants':
                        $cell = $row->cells[] = new html_table_cell(
                                labdefence_get_participant_list($params, $slot, $app));
                    break;
                    case 'teacher':
                        $cell = $row->cells[] = new html_table_cell(labdefence_trainer_data($params, $slot, $trainerids));
                    break;
                    case 'details':
                        $cell = $row->cells[] = new html_table_cell(labdefence_slot_status($params, $slot));
                    break;
                    case 'status':
                        $cell = $row->cells[] = new html_table_cell(labdefence_slot_reg_status($labdefence, $slot, $onlyownslotsmsg));
                    break;
                    case 'actions':
                        $cell = $row->cells[] = new html_table_cell(labdefence_participants_action($params, $slot));
                    break;
                    default:
                        throw new \coding_exception("Unrecognized column type: $column");
                }
                $cell->style .= ' vertical-align: middle;';
            }
        }
        $inforownames = array('no_slots', 'no_due_slots', 'no_my_slots', 'no_due_my_slots');
        foreach ($inforownames as $inforowname) {
            $defaultrow = $rows[] = new html_table_row();
            $defaultrow->attributes['class'] = "info $inforowname";
            $defaultrow->cells[] = labdefence_get_span_cell(get_string($inforowname, 'labdefence'), count($columns));
            $defaultrow->style = '';
            if ($numshown == 0) {
                switch ($inforowname) {
                    case 'no_slots':
                        $defaultrow->style = ($showpastslots && !$showmyslotsonly) ? '' : 'display: none;';
                    break;
                    case 'no_due_slots':
                        $defaultrow->style = (!$showpastslots && !$showmyslotsonly) ? '' : 'display: none;';
                    break;
                    case 'no_my_slots':
                        $defaultrow->style = ($showpastslots && $showmyslotsonly) ? '' : 'display: none;';
                    break;
                    case 'no_due_my_slots':
                        $defaultrow->style = (!$showpastslots && $showmyslotsonly) ? '' : 'display: none;';
                    break;
                    default:
                        throw new \coding_exception("This shouldn't happen @ generating no slot rows");
                }
            } else {
                $defaultrow->style = 'display: none;';
            }
        }
    } else {
        $defaultrow = $rows[] = new html_table_row();
        if ($params['mode'] == LABDEFENCE_TAB_APPOINTMENTS_VIEW) {
            $url = new moodle_url('/mod/labdefence/slots_add.php', array('id' => $params['id']));
            $a = new stdClass();
            $a->link = $url->out();
            $message = get_string('no_slots_defined_teacher', 'labdefence', $a);
        } else {
            $message = get_string('no_slots_defined', 'labdefence');
        }
        $defaultrow->cells[] = labdefence_get_span_cell($message, count($columns));
        $defaultrow->attributes['class'] = "info no_slots_defined";
    }
    return $rows;
}

function labdefence_get_span_cell($text, $colspan) {
    $cell = new html_table_cell();
    $cell->colspan = $colspan;
    $cell->style = 'text-align: center; vertical-align: middle;';
    $cell->text = $text;

    return $cell;
}

function labdefence_get_reg_status_table_entries_group($params) {
    global $DB;
    list($cm, , $labdefence, ) = labdefence_get_course_module_data();

    if ($params['group'] == 0) {
        $groups = groups_get_all_groups($cm->course, 0, $cm->groupingid, 'g.id');
        $groupids = array_keys($groups);
    } else {
        $groupids = array($params['group']);
    }

    // If the current user is a trainer and does not have "view all" capability, show only groups registered to their slots.
    list(, , , $context) = labdefence_get_course_module_data();
    $teachersonly = has_capability('mod/labdefence:viewregistrations', $context, null, false)
        && !has_capability('mod/labdefence:viewallslots', $context, null, false);
    if ($teachersonly) {
        global $USER;

        // Some installations do not have labdefence_slots.teacherid.
        $cols = $DB->get_columns('labdefence_slots');
        $hasteacherid = !empty($cols['teacherid']);
        $mentorcond1 = $hasteacherid ? '(s.teacherid = :tid OR t.trainerid = :tid)' : '(t.trainerid = :tid)';
        $mentorcond2 = $hasteacherid ? '(s2.teacherid = :tid2 OR t2.trainerid = :tid2)' : '(t2.trainerid = :tid2)';

        $mygroupids = $DB->get_fieldset_sql(
            "SELECT DISTINCT sa.groupid
                 FROM {labdefence_slot_appointments} sa
                 JOIN {labdefence_slots} s ON s.id = sa.slotid
            LEFT JOIN {labdefence_slot_trainer} t ON t.slotid = s.id
                WHERE s.labdefenceid = :orgid AND sa.groupid IS NOT NULL AND sa.groupid > 0
                  AND $mentorcond1
              UNION
             SELECT DISTINCT q.groupid
                 FROM {labdefence_slot_queues} q
                 JOIN {labdefence_slots} s2 ON s2.id = q.slotid
            LEFT JOIN {labdefence_slot_trainer} t2 ON t2.slotid = s2.id
                WHERE s2.labdefenceid = :orgid2 AND q.groupid IS NOT NULL AND q.groupid > 0
                  AND $mentorcond2",
            array('orgid' => $labdefence->id, 'tid' => $USER->id, 'orgid2' => $labdefence->id, 'tid2' => $USER->id)
        );
        if (!$mygroupids) {
            return array();
        }
        // Intersect with selected group (if any).
        $groupids = array_values(array_intersect($groupids, array_map('intval', $mygroupids)));
        if (!$groupids) {
            return array();
        }
    }
    if (!$groupids || count($groupids) == 0) {
        return array();
    }
    list($insql, $inparams) = $DB->get_in_or_equal($groupids, SQL_PARAMS_NAMED);

    $dir = isset($params['dir']) ? $params['dir'] : 'ASC';

    if ($params['sort'] == 'status') {
        $orderby = "ORDER BY status $dir, g.name ASC";
    } else if ($params['sort'] == 'group') {
        $orderby = "ORDER BY g.name $dir, status ASC";
    } else if ($params['sort'] == 'datetime') {
        $orderby = "ORDER BY a2.starttime $dir";
    } else if ($params['sort'] == 'name') {
        $orderby = "ORDER BY g.name $dir";
    } else if ($params['sort'] == 'id') {
        $orderby = "ORDER BY g.idnumber $dir";
    } else {
        $orderby = "ORDER BY g.name ASC, status ASC";
    }

    $par = array('now1' => time(), 'now2' => time(), 'labdefenceid' => $labdefence->id);
    $par = array_merge($par, $inparams);

    $query = "SELECT DISTINCT
        g.id,
        g.name,
        g.idnumber,
        a2.id AS appid,
        CASE
            WHEN a2.id IS NOT NULL AND a2.attended = 1
                THEN " . LABDEFENCE_APP_STATUS_ATTENDED . "
            WHEN a2.id IS NOT NULL AND (a2.attended IS NULL OR a2.attended = 0) AND a2.starttime <= :now1
                THEN " . LABDEFENCE_APP_STATUS_PENDING . "
            WHEN a2.id IS NOT NULL AND (a2.attended IS NULL OR a2.attended = 0) AND a2.starttime > :now2
                THEN " . LABDEFENCE_APP_STATUS_REGISTERED . "
            WHEN a2.id IS NULL
                THEN " . LABDEFENCE_APP_STATUS_NOT_REGISTERED . "
            ELSE " . LABDEFENCE_APP_STATUS_INVALID . "
        END AS status,
        a2.starttime,
        a2.duration,
        a2.location,
        a2.locationlink,
        a2.applicantid,
        a2.teachercomments,
        a2.comments,
        a2.teachervisible,
        a2.slotid,
        a2.allownewappointments,
        a2.teacherapplicantid,
        a2.teacherapplicanttimemodified
        FROM {groups} g
        LEFT JOIN
        (
            SELECT
            a.id,
            a.groupid,
            a.allownewappointments,
            s.id as slotid,
            s.starttime,
            s.location,
            s.locationlink,
            s.teachervisible,
            s.duration,
            a.applicantid,
            a.comments,
            s.comments AS teachercomments,
            a.teacherapplicantid,
            a.teacherapplicanttimemodified,
            (
                SELECT MAX(a3.attended)
                FROM {labdefence_slot_appointments} a3
                WHERE a3.groupid = a.groupid
                GROUP BY a3.slotid
                ORDER BY a3.slotid DESC
                LIMIT 1
            ) AS attended
            FROM {labdefence_slot_appointments} a INNER JOIN {labdefence_slots} s ON a.slotid = s.id
            WHERE s.labdefenceid = :labdefenceid
            ORDER BY a.id DESC
        ) a2 ON g.id = a2.groupid
        WHERE g.id $insql
        $orderby, a2.slotid ASC";

    $rs = $DB->get_recordset_sql($query, $par);

    return $rs;
}

/**
 * Returns all the participants of this labdefence instance including data which indicates the booking status.
 *
 * @param $params ... the sort and dir parameter of these parameters is used here
 * @return array|moodle_recordset   ... one record for each participant
 * @throws coding_exception
 * @throws dml_exception
 */
function labdefence_get_reg_status_table_entries($params) {
    global $DB;
    list($cm, , $labdefence, $context) = labdefence_get_course_module_data();

    $students = get_enrolled_users($context, 'mod/labdefence:register', $params['group'], 'u.id', null, 0, 0, true);
    // If the current user is a trainer and does not have "view all" capability, show only their own registrants.
    $teachersonly = has_capability('mod/labdefence:viewregistrations', $context, null, false)
        && !has_capability('mod/labdefence:viewallslots', $context, null, false);
    if ($teachersonly) {
        global $USER;
        $cols = $DB->get_columns('labdefence_slots');
        $hasteacherid = !empty($cols['teacherid']);
        $mentorcond1 = $hasteacherid ? '(s.teacherid = :tid OR t.trainerid = :tid)' : '(t.trainerid = :tid)';
        $mentorcond2 = $hasteacherid ? '(s2.teacherid = :tid2 OR t2.trainerid = :tid2)' : '(t2.trainerid = :tid2)';
        $studentids = $DB->get_fieldset_sql(
            "SELECT DISTINCT sa.userid
                 FROM {labdefence_slot_appointments} sa
                 JOIN {labdefence_slots} s ON s.id = sa.slotid
            LEFT JOIN {labdefence_slot_trainer} t ON t.slotid = s.id
                WHERE s.labdefenceid = :orgid AND $mentorcond1
              UNION
             SELECT DISTINCT q.userid
                 FROM {labdefence_slot_queues} q
                 JOIN {labdefence_slots} s2 ON s2.id = q.slotid
            LEFT JOIN {labdefence_slot_trainer} t2 ON t2.slotid = s2.id
                WHERE s2.labdefenceid = :orgid2 AND $mentorcond2",
            array('orgid' => $labdefence->id, 'tid' => $USER->id, 'orgid2' => $labdefence->id, 'tid2' => $USER->id)
        );
        if (!$studentids) {
            return array();
        }
        // For trainers we do not list non-registered participants.
        $filtered = array();
        foreach ($studentids as $sid) {
            $filtered[(int)$sid] = (object)array('id' => (int)$sid);
        }
        $students = $filtered;
    }
    if ($teachersonly) {
        $studentids = array_keys($students);
    } else {
        $info = new \core_availability\info_module(cm_info::create($cm));
        $filtered = $info->filter_user_list($students);
        $studentids = array_keys($filtered);
    }
    if (!$teachersonly) {
        $havebookings = $DB->get_fieldset_sql('SELECT DISTINCT sa.userid
            FROM {labdefence_slot_appointments} sa INNER JOIN {labdefence_slots} s ON sa.slotid = s.id
            WHERE s.labdefenceid = :labdefenceid', ['labdefenceid' => $labdefence->id]
        );
        $studentids = array_merge($studentids, $havebookings);
    }
    if (!$studentids || count($studentids) == 0) {
        return array();
    }

    list($insql, $inparams) = $DB->get_in_or_equal($studentids, SQL_PARAMS_NAMED);

    $dir = isset($params['dir']) ? $params['dir'] : 'ASC';

    if ($params['sort'] == 'status') {
        $orderby = "ORDER BY status $dir, u.lastname ASC, u.firstname ASC, u.idnumber ASC";
    } else if ($params['psort'] == 'name') {
        $pdir = isset($params['pdir']) ? $params['pdir'] : 'ASC';
        $orderby = "ORDER BY u.lastname $pdir, u.firstname $pdir, status ASC, u.idnumber ASC";
    } else if ($params['sort'] == 'id') {
        $orderby = "ORDER BY u.idnumber $dir, status ASC, u.lastname ASC, u.firstname ASC";
    } else if ($params['sort'] == 'participant') {
        $orderby = "ORDER BY u.lastname $dir, u.firstname ASC, status ASC, u.idnumber ASC";
    } else {
        $orderby = "ORDER BY u.lastname ASC, u.firstname ASC, status ASC, u.idnumber ASC";
    }

    $par = array('now1' => time(), 'now2' => time(), 'labdefenceid' => $labdefence->id);
    $par = array_merge($par, $inparams);

    $query = "SELECT DISTINCT
        u.id,
        u.firstname,
        u.lastname,
        u.idnumber,
        CASE
            WHEN a2.id IS NOT NULL AND a2.attended = 1
                THEN " . LABDEFENCE_APP_STATUS_ATTENDED . "
            WHEN a2.id IS NOT NULL AND NULLIF(a2.attended, 0) IS NULL AND a2.starttime <= :now1
                THEN " . LABDEFENCE_APP_STATUS_PENDING . "
            WHEN a2.id IS NOT NULL AND NULLIF(a2.attended, 0) IS NULL AND a2.starttime > :now2
                THEN " . LABDEFENCE_APP_STATUS_REGISTERED . "
            WHEN a2.id IS NULL
                THEN " . LABDEFENCE_APP_STATUS_NOT_REGISTERED . "
            ELSE " . LABDEFENCE_APP_STATUS_INVALID . "
        END AS status,
        a2.starttime,
        a2.duration,
        a2.attended,
        a2.location,
        a2.locationlink,
        a2.grade,
        a2.comments,
        a2.teachercomments,
        a2.feedback,
        a2.userid,
        a2.teachervisible,
        a2.slotid,
        a2.id AS appid,
        a2.teacherapplicantid,
        a2.teacherapplicanttimemodified
        FROM {user} u
        LEFT JOIN
        (
            SELECT
                a.id,
                a.attended,
                a.grade,
                a.feedback,
                a.comments,
                a.userid,
                a.allownewappointments,
                s.starttime,
                s.location,
                s.locationlink,
                s.comments AS teachercomments,
                s.duration,
                s.teachervisible,
                s.id AS slotid,
                a.teacherapplicantid,
                a.teacherapplicanttimemodified
            FROM {labdefence_slot_appointments} a INNER JOIN {labdefence_slots} s ON a.slotid = s.id
            WHERE s.labdefenceid = :labdefenceid
            ORDER BY a.id DESC
        ) a2 ON u.id = a2.userid
        WHERE u.id $insql
        GROUP BY u.id, a2.id, u.firstname, u.lastname, u.idnumber, status,
        a2.starttime, a2.duration, a2.attended, a2.location, a2.locationlink,
        a2.grade, a2.comments, a2.teachercomments, a2.feedback,
        a2.userid, a2.teachervisible, a2.slotid, a2.allownewappointments,
        a2.teacherapplicantid, a2.teacherapplicanttimemodified
        $orderby";

    $rs = $DB->get_recordset_sql($query, $par);

    return $rs;
}

/**
 * Returns the table rows of the registration view entries.
 *
 * @param $columns ... table columns to show
 * @param $params
 * @param $labdefence  ... labdefence instance data
 * @param $context    ... context data
 * @return array      ... html table rows, each for each entry
 * @throws coding_exception
 * @throws dml_exception
 */
function labdefence_generate_registration_table_content($columns, $params, $labdefence, $context) {

    $groupmode = $labdefence->isgrouplabdefence == LABDEFENCE_GROUPMODE_EXISTINGGROUPS;

    $entries = labdefence_get_registrationview_entries($groupmode, $params);

    if ($entries) {
        if ($entries->valid()) {
            $rows = array();
            $queueable = labdefence_is_queueable();
            if ($groupmode) {
                $slotswitch = "";
                $groupswitch = "";
                foreach ($entries as $entry) {
                    if ($entry->status == LABDEFENCE_APP_STATUS_INVALID) {
                        continue;
                    }
                    $bookingnotpossible = labdefence_bookingnotpossible($groupmode, $labdefence, $entry->id);
                    if ($params['psort'] == 'id') {
                        $orderby = "idnumber {$params['pdir']}, lastname ASC, firstname ASC";
                    } else {
                        $orderby = "lastname {$params['pdir']}, firstname {$params['pdir']}, idnumber ASC";
                    }
                    if (!$groupmembers = get_enrolled_users($context, 'mod/labdefence:register',
                        $entry->id, 'u.id', $orderby, 0, 0, true)) {
                        continue;
                    }
                    if ($slotswitch != $entry->slotid || $groupswitch != $entry->id) {
                        $slotswitch = $entry->slotid;
                        $groupswitch = $entry->id;
                        $row = new html_table_row();
                        $rowclass = '';
                        $slotevaluated = false;
                        if ($entry->slotid) {
                            $slotx = new labdefence_slot($entry->slotid);
                            if ($slotx->is_past_due()) {
                                $rowclass .= ' past_due_reg';
                            }
                            $slotevaluated = $slotx->is_evaluated();
                        }
                        if ($entry->starttime) {
                            $rowclass .= ' registered';
                        }
                        $row->attributes['class'] = $rowclass;
                        foreach ($columns as $column) {
                            switch ($column) {
                                case 'select':
                                    $attributes = array('class' => 'checkbox_slot');
                                    if ($bookingnotpossible) {
                                        $attributes['disabled'] = true;
                                    }
                                    $cell = $row->cells[] = new html_table_cell(
                                        html_writer::checkbox('recipients[]', $entry->id, false, '',
                                            $attributes
                                        )
                                    );
                                    break;
                                case 'group':
                                    $list = $entry->name;
                                    if ($entry->idnumber) {
                                        $list .= " (". $entry->idnumber . ")";
                                    }
                                    if ($entry->starttime) {
                                        $list .= labdefence_get_teacherapplicant_output(
                                            $entry->teacherapplicantid,
                                            $entry->teacherapplicanttimemodified
                                        );
                                    }
                                    if ($queueable) {
                                        $list .= "<span style='display: table-cell'>" .
                                            labdefence_reg_waitinglist_status($labdefence->id, null, $entry->id)
                                            . "</span>";
                                    }
                                    $cell = $row->cells[] = new html_table_cell($list);
                                    break;
                                case 'participants':
                                    $members = array_keys($groupmembers);
                                    $list = "<span style='display: table'>";
                                    foreach ($members as $member) {
                                        $list .= "<span style='display: table-row'>";
                                        $identity = labdefence_get_user_identity($member);
                                        $identity = $identity != "" ?
                                            "<span class='labdefence_identity ml-1'>({$identity})</span>" : "";
                                        $list .= "<span style='display: table-cell'> ".labdefence_get_name_link($member);
                                        if ($entry->starttime) {
                                            if ($member == $entry->applicantid) {
                                                $list .= labdefence_get_fa_icon('fa fa-star fa-2xs ml-1',
                                                    get_string('applicant', 'labdefence'));
                                            } else {
                                                $list .= " ";
                                            }
                                        }
                                        $list .= "$identity</span>";
                                        $list .= "<span style='display: table-cell'>" .
                                            labdefence_reg_labdefence_app_details($labdefence, $groupmode, $entry->slotid,
                                                $member)
                                            . "</span>";
                                        $list .= "</span>";
                                    }
                                    $list .= "</span>";
                                    $cell = $row->cells[] = new html_table_cell($list);
                                    $cell->style .= " text-align: left;";
                                    break;
                                case 'status':
                                    if ($entry->starttime) {
                                        $cell = $row->cells[] = new html_table_cell(
                                            labdefence_get_status_icon_reg($entry->status, $labdefence, $slotevaluated));
                                    } else {
                                        $cell = $row->cells[] = new html_table_cell(
                                        labdefence_get_status_icon_reg(LABDEFENCE_APP_STATUS_NOT_REGISTERED,
                                            $labdefence, $slotevaluated));
                                    }
                                    $cell->style .= " text-align: center;";
                                    break;
                                case 'bookings':
                                    $cell = $row->cells[] = new html_table_cell(
                                        "#".labdefence_count_bookedslots($labdefence->id, null, $entry->id));
                                    $cell->style .= " text-align: center;";
                                    break;
                                case 'datetime':
                                    if ($params['limitedwidth']) {
                                        if ($entry->starttime) {
                                            $text = labdefence_date_time($entry, true);
                                            $llink = labdefence_location_link($entry);
                                            if ($llink != "-") {
                                                $text .= "<br>".$llink;
                                            }
                                        } else {
                                            $text = "-";
                                        }
                                        $cell = $row->cells[] = new html_table_cell($text);
                                        if ($text == "-") {
                                            $cell->style .= " text-align: center;";
                                        }
                                    } else {
                                        if ($entry->starttime) {
                                            $cell = $row->cells[] = new html_table_cell(labdefence_date_time($entry, true));
                                        } else {
                                            $cell = $row->cells[] = new html_table_cell('-');
                                            $cell->style .= " text-align: center;";
                                        }
                                    }
                                    break;
                                case 'location':
                                    if ($entry->starttime) {
                                        $cell = $row->cells[] = new html_table_cell(labdefence_location_link($entry));
                                        $cell->style .= " text-align: left;";
                                    } else {
                                        $cell = $row->cells[] = new html_table_cell('-');
                                        $cell->style .= " text-align: center;";
                                    }
                                    break;
                                case 'teacher':
                                    if ($entry->starttime) {
                                        $cell = $row->cells[] = new html_table_cell(
                                            labdefence_trainer_data($params, $entry, labdefence_get_slot_trainers($entry->slotid)));
                                        $cell->style .= " text-align: left;";
                                    } else {
                                        $cell = $row->cells[] = new html_table_cell('-');
                                        $cell->style .= " text-align: center;";
                                    }
                                    break;
                                case 'actions':
                                    $cell = $row->cells[] = new html_table_cell(
                                        labdefence_teacher_action($params, $entry, $context, $labdefence, $groupmode)
                                    );
                                    $cell->style .= " text-align: center;";
                                    break;
                            }
                            $cell->style .= ' vertical-align: middle;';
                        }  // Foreach column.
                        $rows[] = $row;
                    }// Slotswitch and groupswitch.
                }  // Foreach entry.
            } else {  // No groupmode.
                foreach ($entries as $entry) {
                    $bookingnotpossible = labdefence_bookingnotpossible($groupmode, $labdefence, $entry->id);
                    $row = new html_table_row();
                    $rowclass = '';
                    $slotevaluated = false;
                    if ($entry->slotid) {
                        $slotx = new labdefence_slot($entry->slotid);
                        if ($slotx->is_past_due()) {
                            $rowclass .= ' past_due_reg';
                        }
                        $slotevaluated = $entry->attended || $entry->grade || $entry->feedback;
                    }
                    if ($entry->starttime) {
                        $rowclass .= ' registered';
                    }
                    $row->attributes['class'] = $rowclass;
                    foreach ($columns as $column) {
                        switch ($column) {
                            case 'select':
                                $attributes = array('class' => 'checkbox_slot');
                                if ($bookingnotpossible) {
                                    $attributes['disabled'] = true;
                                }
                                $cell = $row->cells[] = new html_table_cell(
                                    html_writer::checkbox('recipients[]', $entry->id, false, '',
                                        $attributes
                                    )
                                );
                                break;
                            case 'group':
                            case 'participants':
                                $identity = labdefence_get_user_identity($entry);
                                $identity = $identity != "" ? " ({$identity})" : "";
                                $text = labdefence_get_name_link($entry->id) . $identity .
                                    labdefence_get_teacherapplicant_output($entry->teacherapplicantid,
                                        $entry->teacherapplicanttimemodified);
                                if ($entry->appid) {
                                    $text .= labdefence_reg_labdefence_app_details($labdefence, null,
                                        $entry->slotid, $entry->id);
                                }
                                $cell = $row->cells[] = new html_table_cell($text);
                                break;
                            case 'status':
                                $cell = $row->cells[] = new
                                    html_table_cell(labdefence_get_status_icon_reg($entry->status,
                                    $labdefence, $slotevaluated));
                                break;
                            case 'bookings':
                                $cell = $row->cells[] = new html_table_cell(
                                        "#".labdefence_count_bookedslots($labdefence->id, $entry->id));
                                $cell->style .= " text-align: center;";
                                break;
                            case 'datetime':
                                if ($params['limitedwidth']) {
                                    if ($entry->starttime) {
                                        $text = labdefence_date_time($entry, true);
                                        $llink = labdefence_location_link($entry);
                                        if ($llink != "_") {
                                            $text .= "<br>".$llink;
                                        }
                                    } else {
                                        $text = "-";
                                    }
                                    $cell = $row->cells[] = new html_table_cell($text);
                                    if ($text == "-") {
                                        $cell->style .= " text-align: center;";
                                    }
                                } else {
                                    if ($entry->starttime) {
                                        $cell = $row->cells[] = new html_table_cell(labdefence_date_time($entry, true));
                                    } else {
                                        $cell = $row->cells[] = new html_table_cell('-');
                                        $cell->style .= " text-align: center;";
                                    }
                                }
                                break;
                            case 'appdetails':
                                if ($queueable) {
                                    $outcell = labdefence_reg_waitinglist_status($labdefence->id, $entry->id);
                                } else {
                                    $outcell = '';
                                }
                                $outcell .= labdefence_reg_labdefence_app_details($labdefence, $groupmode, $entry->appid);
                                $outcell = trim($outcell);
                                if ($outcell != "-" && $outcell != "") {
                                    $cell = $row->cells[] = new html_table_cell($outcell);
                                    $cell->style = " text-align: left;";
                                } else {
                                    $cell = $row->cells[] = new html_table_cell("-");
                                    $cell->style = " text-align: center;";
                                }
                                break;
                            case 'location':
                                $text = labdefence_location_link($entry);
                                if ($text != "-") {
                                    $cell = $row->cells[] = new html_table_cell($text);
                                    $cell->style = " text-align: left;";
                                } else {
                                    $cell = $row->cells[] = new html_table_cell("-");
                                    $cell->style = " text-align: center;";
                                }
                                break;
                            case 'teacher':
                                if ($entry->slotid) {
                                    $trainerdata = labdefence_trainer_data($params, $entry,
                                        labdefence_get_slot_trainers($entry->slotid));
                                    if ($trainerdata != "-") {
                                        $cell = $row->cells[] = new html_table_cell($trainerdata);
                                        $cell->style = " text-align: left;";
                                    } else {
                                        $cell = $row->cells[] = new html_table_cell("-");
                                        $cell->style = " text-align: center;";
                                    }
                                } else {
                                    $cell = $row->cells[] = new html_table_cell("-");
                                    $cell->style = " text-align: center;";
                                }
                                break;
                            case 'actions':
                                $cell = $row->cells[] = new html_table_cell(
                                    labdefence_teacher_action($params, $entry, $context, $labdefence, $groupmode));
                                $cell->style .= " text-align: center;";
                                break;
                        }
                        $cell->style .= ' vertical-align: middle;';
                    }
                    $rows[] = $row;
                }  // Foreach entry.
            } // Groupmode or not.
            $entries->close();
        } else {
            $row = new html_table_row();
            $cell = $row->cells[] = new html_table_cell(get_string('novalidparticipants', 'labdefence'));
            $cell->colspan = count($columns);
            $rows[] = $row;
        }
    } else {  // No entries - course has no participants.
        $row = new html_table_row();
        $cell = $row->cells[] = new html_table_cell(get_string('noparticipants', 'labdefence'));
        $cell->colspan = count($columns);
        $rows[] = $row;
    }
    return $rows;
}

function labdefence_generate_assignment_table_content($columns, $params, $labdefence) {
    global $DB;

    $translate = array('datetime' => "starttime {$params['dir']}", 'location' => "location {$params['dir']}");

    $order = $translate[$params['sort']];
    $assignid = $params['assignid'];

    $sqlparams = array('labdefenceid' => $labdefence->id);
    $query = "SELECT s.* FROM {labdefence_slots} s WHERE s.labdefenceid = :labdefenceid ORDER BY $order";
    $slots = $DB->get_records_sql($query, $sqlparams);

    $rows = array();
    if (count($slots) != 0) {
        $numshown = 0;
        foreach ($slots as $slot) {
            if (labdefence_slot_is_free($slot, $assignid, true)) {
                $row = new html_table_row();
                foreach ($columns as $column) {
                    switch ($column) {
                        case 'datetime':
                            $text = labdefence_date_time($slot, true);
                            if ($params['limitedwidth']) {
                                $llink = labdefence_location_link($slot);
                                if ($llink != "-") {
                                    $text .= "<br>".$llink;
                                }
                            }
                            $cell = $row->cells[] = new html_table_cell($text);
                            if ($text == '-') {
                                $cell->style .= " text-align:center;";
                            }
                        break;
                        case 'location':
                            $cell = $row->cells[] = new html_table_cell(labdefence_location_link($slot));
                        break;
                        case 'participants':
                            $cell = $row->cells[] = new html_table_cell(
                            labdefence_get_participant_list($params, $slot, null)
                                );
                        break;
                        case 'teacher':
                            $cell = $row->cells[] = new html_table_cell(
                                    labdefence_trainer_data($params, $slot, labdefence_get_slot_trainers($slot->id))
                            );
                        break;
                        case 'details':
                            $cell = $row->cells[] = new html_table_cell(labdefence_slot_status($params, $slot));
                        break;
                        case 'actions':
                            $cell = $row->cells[] = new html_table_cell(labdefence_get_assign_button($slot->id, $params));
                        break;
                        default:
                            throw new \coding_exception("Unrecognized column type: $column");
                    }  // End switch.

                    $cell->style .= ' vertical-align: middle;';
                } // End foreach column.
                $numshown++;
                $rows[] = $row;
            } // End is_free_slot.
        } // End foreach slot.
    } // End if slots.

    if ($numshown == 0) { // If no slots shown.
        $row = new html_table_row();
        $cell = new html_table_cell(get_string('slotlistempty', 'labdefence'));
        $cell->colspan = count($columns);
        $row->cells[] = $cell;
        $rows[] = $row;
    } // End if no slots shown.
    return $rows;
}

function labdefence_app_details($appointment) {

    if (!isset($appointment)) {
        return '';
    }

    $labdefence = labdefence_get_labdefence();

    $list = '<span style="display: table-cell;">';
    if ($appointment->comments) {
        $list .= labdefence_get_fa_icon('fa fa-comment text-primary ml-1', labdefence_filter_text($appointment->comments));
    }
    $list .= '</span>';

    if ($labdefence->grade != 0) {

        $list .= '<span style="display: table-cell;">';
        $list .= labdefence_get_attended_icon($appointment, $labdefence->grade);
        $list .= '</span>';

        $grade = labdefence_display_grade($labdefence, $appointment->grade, $appointment->userid);
        if ($grade != get_string("nograde")) {
            $list .= '<span style="display: table-cell;" class="text-right mr-1">';
            $list .= $grade;
            $list .= '</span>';
        }
    }

    $list .= '<span style="display: table-cell">';
    $list .= $appointment->feedback ? labdefence_get_fa_icon('fa fa-file-text-o ml-1', $appointment->feedback) : "";
    $list .= '</span>';

    return $list;
}

function labdefence_registration_allowed($labdefence, $userid = null) {
    $app = labdefence_get_last_user_appointment($labdefence, $userid);
    if ($app) { // Appointment made, check the flag.
        $slotx = new labdefence_slot($app->slotid);
        if ($slotx->is_past_deadline()) {
            return isset($app->allownewappointments) && $app->allownewappointments;
        } else {
            return !isset($app->allownewappointments) || $app->allownewappointments;
        }
    } else { // No appointment made, allowed.
        return true;
    }
}

// Content generating functions.

function labdefence_date_time($slot, $nobreak = false) {
    if (!isset($slot) || !isset($slot->starttime)) {
        return '-';
    }

    list($unitname, $value) = labdefence_figure_out_unit($slot->duration);
    $duration = ($slot->duration / $value) . ' ' . $unitname;

    // If slot is within a day.
    if (labdefence_userdate($slot->starttime, get_string('datetemplate', 'labdefence')) ==
        labdefence_userdate($slot->starttime + $slot->duration, get_string('datetemplate', 'labdefence'))) {
        $datefrom = html_writer::span(labdefence_userdate($slot->starttime, '%a'), 'badge badge-info font-big mr-1');
        $datefrom .= labdefence_userdate($slot->starttime, get_string('datetemplate', 'labdefence')) . " " .
            html_writer::span(labdefence_userdate($slot->starttime, get_string('timetemplate', 'labdefence')),
                'badge badge-dark font-big mr-1');
        $dateto = html_writer::span(labdefence_userdate($slot->starttime + $slot->duration,
            get_string('timetemplate', 'labdefence')), 'badge badge-dark font-big ml-1');
    } else {
        $datefrom = html_writer::span(labdefence_userdate($slot->starttime, '%a'), 'badge badge-info font-big mr-1');
        $datefrom .= labdefence_userdate($slot->starttime, get_string('datetemplate', 'labdefence')) . " " .
            html_writer::span(labdefence_userdate($slot->starttime, get_string('timetemplate', 'labdefence')),
                'badge badge-dark font-big mr-1');
        $slotendtime = $slot->starttime + $slot->duration;
        $dateto = html_writer::span(labdefence_userdate($slotendtime, '%a'), 'badge badge-info font-big mr-1');
        $dateto .= labdefence_userdate($slotendtime, get_string('datetemplate', 'labdefence')) .
            html_writer::span(labdefence_userdate($slotendtime, get_string('timetemplate', 'labdefence')),
                'badge badge-dark font-big ml-1');
    }

    if ($nobreak) {
        $datestr = html_writer::span("$datefrom-$dateto", "slotdates text-nowrap", array("title" => $duration));
    } else {
        $datestr = html_writer::span("$datefrom-<br />$dateto", "slotdates", array("title" => $duration));
    }
    return $datestr;

}

function labdefence_userdate($date, $format) {
    return userdate($date, $format, null, false, false);
}

function labdefence_trainer_data($params, $slot, $trainerids = null) {
    global $USER, $DB;

    if (!isset($slot) || !$trainerids) {
        return '-';
    }

    $limitedwidth = isset($params['limitedwidth']) ? $params['limitedwidth'] : false;

    $query = "SELECT a.*
    FROM {labdefence_slot_appointments} a
    WHERE a.slotid = :slotid";
    $param = array('slotid' => $slot->id);
    $appointments = $DB->get_records_sql($query, $param);

    $context = labdefence_get_context();

    $canregister = has_capability('mod/labdefence:register', $context, null, false);
    $canunregister = has_capability('mod/labdefence:unregister', $context, null, false);

    $slotx = new labdefence_slot($slot);

    $wasownslot = false;
    foreach ($appointments as $someapp) {
        if ($someapp->userid == $USER->id) {
            $wasownslot = true;
            break;
        }
    }

    $labdefencedisabled = $slotx->labdefence_unavailable() || $slotx->labdefence_expired();
    $slotdisabled = $slotx->is_past_due() || $slotx->is_past_deadline();
    $myslotpending = $wasownslot && $slotx->is_past_deadline() && !$slotx->is_evaluated();

    $showteacher = $myslotpending || $labdefencedisabled || $slotdisabled ||
        !$slotx->labdefence_groupmode_user_has_access() || $slotx->is_evaluated();

    if ($wasownslot) {
        if (!$slotdisabled) {
               $showteacher |= !$canunregister;
        }
    }

    if ($params['mode'] == LABDEFENCE_TAB_STUDENT_VIEW && !$slot->teachervisible) {
        $output = '<em>' . get_string('teacherinvisible', 'labdefence') . '</em>';
    } else if ($params['mode'] != LABDEFENCE_TAB_STUDENT_VIEW || $slot->teachervisible || $showteacher) {
        $output = "";
        $connector = "";
        foreach ($trainerids as $trainerid) {
            if ($limitedwidth) {
                $output .= labdefence_get_userpicture_link($trainerid);
            } else {
                $output .= $connector . labdefence_get_name_link($trainerid);
                $connector = "<br>";
            }
        }
    } else {
        $output = '<em>' . get_string('teacherinvisible', 'labdefence') . '</em>';
    }

    if (isset($slot->teachercomments)) {
        if ($slot->teachercomments) {
            $output .= labdefence_get_fa_icon('fa fa-comment text-primary ml-1',
                labdefence_filter_text($slot->teachercomments));
        }
    } else {
        if ($slot->comments) {
            $output .= labdefence_get_fa_icon('fa fa-comment text-primary ml-1',
                labdefence_filter_text($slot->comments));
        }
    }

    if ($params['mode'] != LABDEFENCE_TAB_STUDENT_VIEW && !$slot->teachervisible) {
        $output .= '<br /><em>' . get_string('teacherinvisible', 'labdefence') . '</em>';
    }

    return $output;
}

function labdefence_reg_labdefence_app_details($labdefence, $groupmode, $id, $userid = null) {
    global $DB;

    $list = '';
    // Groupmode with userid: id=slotid, no groupmode when no userid: id=appid
    if ($userid) {
        $appointment = $DB->get_record('labdefence_slot_appointments', array('slotid' => $id, 'userid' => $userid));
    } else {
        $appointment = $DB->get_record('labdefence_slot_appointments', array('id' => $id));
    }
    if ($appointment) {
        if ($labdefence->grade > 0) {
            $list .= labdefence_get_attended_icon($appointment, $labdefence->grade);
            $grade = labdefence_display_grade($labdefence, $appointment->grade, $appointment->userid);
            if ($grade != get_string("nograde")) {
                $list .= $grade;
            }
        }
        if (isset($appointment->feedback) && $appointment->feedback != '') {
            $list .= $appointment->feedback ? labdefence_get_fa_icon('fa fa-file-text-o ml-1',
                $appointment->feedback) : "";
        }
        if (isset($appointment->comments) && $appointment->comments != '') {
            $list .= labdefence_get_fa_icon('fa fa-comment text-primary ml-1', labdefence_filter_text($appointment->comments));
        }
    }

    return $list;
}

function labdefence_reg_waitinglist_status($labdefenceid, $userid = 0, $groupid = 0) {
    global $DB;

    $list = "";
    if ($groupid) {
        $query = "SELECT DISTINCT s.id, s.starttime, s.duration, s.location
                FROM {labdefence_slot_queues} q
				INNER JOIN {labdefence_slots} s ON s.id = q.slotid
				WHERE q.groupid = :groupid and s.labdefenceid = :labdefenceid";
        $par = array('groupid' => $groupid, 'labdefenceid' => $labdefenceid);
    } else {
        $query = "SELECT DISTINCT s.id, s.starttime, s.duration, s.location FROM {user} u
				INNER JOIN {labdefence_slot_queues} q ON q.userid = u.id
				INNER JOIN {labdefence_slots} s ON s.id = q.slotid
				WHERE u.id = :userid and s.labdefenceid = :labdefenceid";
        $par = array('userid' => $userid, 'labdefenceid' => $labdefenceid);
    }
    if ($slot = $DB->get_record_sql($query, $par)) {
        $slotx = new labdefence_slot($slot->id);
        if ($groupid) {
            $position = $slotx->is_group_in_queue($groupid);
        } else {
            $position = $slotx->is_user_in_queue($userid);
        }
        $list = html_writer::span(get_string('inwaitingqueue', 'labdefence'), 'font-italic');
        $slotinfo = str_replace("<br />", " ", labdefence_date_time($slot));
        $slotinfo .= "<br>" . get_string('teacherid', 'labdefence') . ": ";
        $trainerstr = "";
        if ($trainers = labdefence_get_slot_trainers($slot->id, true)) {
            $conn = "";
            foreach ($trainers as $trainer) {
                $trainerstr .= $conn . $trainer->firstname . " " . $trainer->lastname;
                $conn = ", ";
            }
        }
        $slotinfo .= $trainerstr ?? "-";
        $slotinfo .= "<br>" . get_string('location', 'labdefence') . ": ";
        $slotinfo .= $slot->location ?? "-";
        $slotinfo .= "<br>" . get_string('position', 'labdefence') . ": ";
        $slotinfo .= $position;
        $list .= "<span style=\"cursor:help;\"> " .
            labdefence_get_fa_icon('fa fa-info-circle', $slotinfo) . "</span>";
    }

    return $list;

}

function labdefence_teacher_action($params, $entry, $context, $labdefence, $groupmode) {

    $evalurl = new moodle_url(
        '/mod/labdefence/slots_eval.php',
        array('id' => $params['id'], 'slots[]' => $entry->slotid, 'mode' => '3')
    );
    $assignurl = new moodle_url(
        '/mod/labdefence/view.php',
        array('id' => $params['id'], 'sort' => 'datetime', 'mode' => '4', 'assignid' => $entry->id)
    );
    $deleteurl = new moodle_url(
        '/mod/labdefence/appointment_delete.php',
        array('id' => $params['id'], 'appid' => $entry->appid)
    );

    $buttons = array();

    // Grade button.
    if ($labdefence->grade) {
        $button = new stdClass();
        $button->text = get_string("btn_eval_short", 'labdefence');
        $button->url = $evalurl;
        // If entry is appointment => grade button active.
        $button->disabled = !has_capability('mod/labdefence:evalslots', $context, null, true)
            || $entry->status == LABDEFENCE_APP_STATUS_NOT_REGISTERED;
        $button->icon = "fa fa-th-list";
        $buttons[] = $button;
    }

    $labdefenceconfig = get_config('labdefence');
    if (isset($labdefenceconfig->allowcreationofpasttimeslots) &&
        $labdefenceconfig->allowcreationofpasttimeslots == 1) {
        $allowexpiredslotsassignment = true;
    } else {
        $allowexpiredslotsassignment = false;
    }

    // Assign / transfer button. For an already booked appointment, this is a
    // transfer action: selecting another slot moves the same user/group instead
    // of creating a second booking and should not be disabled by booking caps.
    $isbookedentry = isset($entry->appid) && intval($entry->appid);
    $button = new stdClass();
    $button->text = $isbookedentry ? get_string("btn_transfer", 'labdefence') : get_string("btn_assign", 'labdefence');
    $button->url = $assignurl;
    $button->icon = $isbookedentry ? "fa fa-random fw" : "fa fa-calendar-plus-o fw";
    $button->disabled = !has_capability('mod/labdefence:assignslots', $context, null, true) ||
        (!$isbookedentry && labdefence_bookingnotpossible($groupmode, $labdefence, $entry->id, $allowexpiredslotsassignment));
    $buttons[] = $button;

    // Delete appointment button.
    if (isset($entry->appid) && intval($entry->appid)) {
        $button = new stdClass();
        $button->text = get_string("btn_deleteappointment", 'labdefence');
        $button->url = $deleteurl;
        $button->icon = "fa fa-trash fw";
        // If it is an appointment show button for deleting the appointment.
        $button->disabled = !has_capability('mod/labdefence:deleteappointments', $context, null, true);
        $buttons[] = $button;
    }

    $output = "";

    foreach ($buttons as $button) {
        if ($button->disabled) {
            $button->icon .= " d-inline-block icon text-secondary";
            $output .= labdefence_get_fa_icon($button->icon, $button->text);
        } else {
            $button->icon .= " d-inline-block icon text-primary";
            $output .= '<a href="' . $button->url . '">' .
                labdefence_get_fa_icon($button->icon, $button->text) . '</a>';
        }
    }

    return $output;
}

function labdefence_get_participant_list($params, $slot, $app) {
    global $DB, $USER;

    // Fetch relevant data.
    $dir = isset($params['pdir']) ? $params['pdir'] : 'ASC';
    if (isset($params['sort']) && $params['sort'] == 'participants') {
        $orderby = " ORDER BY u.lastname ASC, u.firstname ".$params['dir'];
    } else if (isset($params['psort']) && $params['psort'] == 'name') {
        $orderby = " ORDER BY u.lastname $dir, u.firstname $dir, u.idnumber ASC";
    } else if (isset($params['psort']) && $params['psort'] == 'id') {
        $orderby = " ORDER BY u.idnumber $dir, u.lastname ASC, u.firstname ASC";
    } else {
        $orderby = " ORDER BY u.lastname $dir, u.firstname $dir, u.idnumber ASC";
    }
    $query = "SELECT a.*, u.firstname, u.lastname, u.idnumber
        FROM {labdefence_slot_appointments} a
        INNER JOIN {user} u ON a.userid = u.id
        WHERE a.slotid = :slotid $orderby";
    $param = array('slotid' => $slot->id);
    $appointments = $DB->get_records_sql($query, $param);
    $countapps = count($appointments);
    $ismyslot = $app && ($app->slotid == $slot->id);
    if (!(($slot->availablefrom == 0) || ($slot->starttime - $slot->availablefrom <= time()))) {
        $when = userdate($slot->starttime - $slot->availablefrom, get_string('fulldatetimetemplate', 'labdefence'));
        return "<em>" . get_string('unavailableslot', 'labdefence') . "<br/>{$when}</em>";
    }
    $studentview = (isset($params['mode']) ? $params['mode'] : '') == LABDEFENCE_TAB_STUDENT_VIEW;
    $groupmode = labdefence_is_group_mode();
    if ($slot->visibility == LABDEFENCE_VISIBILITY_ANONYMOUS) {
        $slotvisibilitystr = labdefence_get_fa_icon('fa fa-user-secret', get_string('slot_anonymous', 'labdefence'));
    } else if ($slot->visibility == LABDEFENCE_VISIBILITY_SLOT) {
        $slotvisibilitystr = labdefence_get_fa_icon('fa fa-user-times', get_string('slot_slotvisible', 'labdefence'));
    } else {
        $slotvisibilitystr = "";
    }

    $content = '';

    // Compose first summary line.
    $firstline = "";
    $notcollapsed = (isset($params['participantslist']) ? $params['participantslist'] : '') == 'notcollapsed';
    if (!$groupmode) {
        $maxparticipants = labdefence_get_effective_slot_capacity($slot);
        $a = new stdClass();
        $a->numtakenplaces = $countapps;
        $a->totalplaces = $maxparticipants;
        if ($maxparticipants - $countapps != 0) {
            if ($maxparticipants == 1) {
                $firstline .= html_writer::span(get_string('places_taken_sg', 'labdefence', $a), 'font-italic mr-1');
            } else {
                $firstline .= html_writer::span(get_string('places_taken_pl', 'labdefence', $a), 'font-italic mr-1');
            }
        } else {
            if ($maxparticipants == 1) {
                $firstline .= html_writer::span(get_string('places_taken_sg', 'labdefence', $a), 'font-italic text-danger mr-1');
            } else {
                $firstline .= html_writer::span(get_string('places_taken_pl', 'labdefence', $a), 'font-italic text-danger mr-1');
            }
            if (labdefence_is_queueable()) {
                $inqueue = count($DB->get_records('labdefence_slot_queues', array('slotid' => $slot->id)));
                if ($inqueue) {
                    $a->inqueue = $inqueue;
                    $slotx = new labdefence_slot($slot);
                    if ($a->queueposition = $slotx->is_user_in_queue($USER->id)) {
                        $firstline .= labdefence_write_places_inqueue_position($a);
                    } else {
                        $firstline .= labdefence_write_places_inqueue($a, $slot, $params);
                    }
                }
            }
        }
        if ($studentview) {
            $participantsvisible = $countapps && !$notcollapsed &&
                ($slot->visibility == LABDEFENCE_VISIBILITY_ALL ||
                    ($slot->visibility == LABDEFENCE_VISIBILITY_SLOT && $ismyslot));
        } else {
            $participantsvisible = $countapps;
        }
        if ($participantsvisible) {
            $firstline = labdefence_get_icon('plus-square', get_string('clicktohideshow'), null, null, 'collapseicon').$firstline.$slotvisibilitystr;
            $firstline = html_writer::div($firstline, 'collapseclick text-nowrap', array( 'data-target' => '.s'.$slot->id));
        } else {
            $firstline = html_writer::div($firstline.$slotvisibilitystr, 'text-nowrap');
        }
    } else { // If groupmode.
        if ($countapps == 0) {
            $firstline .= html_writer::span(get_string('group_slot_available', 'labdefence'), 'font-italic mr-1');
        } else {
            $firstline .= html_writer::span(get_string('group_slot_full', 'labdefence'), 'font-italic text-danger mr-1');
            if (labdefence_is_queueable()) {
                $sql = "SELECT COUNT(distinct q.groupid) FROM {labdefence_slot_queues} q
                        WHERE q.slotid = :slotid";
                $paramssql = array('slotid' => $slot->id);
                $inqueues = $DB->count_records_sql($sql, $paramssql);
                if ($inqueues) {
                    $a = new stdClass();
                    $a->inqueue = $inqueues;
                    $slotx = new labdefence_slot($slot);
                    if ($a->queueposition = $slotx->is_group_in_queue()) {
                        $firstline .= labdefence_write_places_inqueue_position($a);
                    } else {
                        $firstline .= labdefence_write_places_inqueue($a, $slot, $params);
                    }
                }
            }
        }
        $firstline = html_writer::div($firstline.$slotvisibilitystr, 'text-nowrap');
    }
    $content .= $firstline;

    // Write participant's list.
    if ($studentview) {
        if ($slot->visibility == LABDEFENCE_VISIBILITY_ANONYMOUS) {
            if ($ismyslot) {
                $content .= labdefence_get_name_link($app->userid);
                $content .= labdefence_get_teacherapplicant_output($app->teacherapplicantid,
                        $app->teacherapplicanttimemodified) . '&nbsp;';
                if ($app->comments) {
                    $content .= labdefence_get_fa_icon('fa fa-comment text-primary ml-1',
                            labdefence_filter_text($app->comments)) . "<br />";
                } else {
                    $content .= "<br />";
                }
            }
        } else { // Not anonymous.
            if ($groupmode) {
                $app = reset($appointments);
                if ($app === false) {
                    $content .= html_writer::span(get_string('nogroup', 'labdefence'), 'font-italic ml-1');
                } else {
                    $groupname = $DB->get_field('groups', 'name', array('id' => $app->groupid));
                    $content .= html_writer::span($groupname, 'font-italic');
                    $content .= html_writer::span(labdefence_get_teacherapplicant_output($app->teacherapplicantid,
                            $app->teacherapplicanttimemodified));
                }
            }
            $showparticipants = ($slot->visibility == LABDEFENCE_VISIBILITY_ALL) || $ismyslot;
            if ($showparticipants) {
                $content .= html_writer::start_span('', array('style' => 'display: table'));
                $apps = count($appointments);
                foreach ($appointments as $appointment) {
                    $class = $apps || $groupmode ? 'mycollapse s'.$slot->id : '';
                    $content .= html_writer::start_span($class, array('style' => 'display: table-row'));
                    $namelink = labdefence_get_name_link($appointment->userid);
                    if ($groupmode) {
                        if ($appointment->userid == $appointment->applicantid) {
                            $namelink .= labdefence_get_fa_icon('fa fa-star fa-2xs',
                                get_string('applicant', 'labdefence'));
                        }
                    } else {
                        $namelink .= labdefence_get_teacherapplicant_output($appointment->teacherapplicantid,
                            $appointment->teacherapplicanttimemodified);
                    }
                    $content .= html_writer::span($namelink, '', array('style' => 'display: table-cell'));
                    $content .= labdefence_app_details($appointment);
                    $content .= html_writer::end_span();
                }
                $content .= html_writer::end_span();
            }
        }
    } else {  // Not studentview.
        if ($countapps == 0) {
            $content .= $groupmode ? ('<em>' . get_string('nogroup', 'labdefence') .
                    '</em><br />') : ('<em>' . get_string('noparticipants', 'labdefence') . '</em><br />');
        } else {
            $list = "";
            if ($groupmode) {
                $app = reset($appointments);
                if ($app !== false) {
                    $groupname = $DB->get_field('groups', 'name', array('id' => $app->groupid));
                    if (!$notcollapsed) {
                        $groupnameline = labdefence_get_icon('plus-square',
                                get_string('clicktohideshow'), null, null, 'collapseicon').$groupname;
                        $groupnameline .= html_writer::span(labdefence_get_teacherapplicant_output($app->teacherapplicantid,
                            $app->teacherapplicanttimemodified));
                        $groupnameline = html_writer::div($groupnameline, 'collapseclick font-italic',
                            array( 'data-target' => '.s'.$slot->id));
                    } else {
                        $groupnameline = $groupname;
                        $groupnameline .= html_writer::span(labdefence_get_teacherapplicant_output($app->teacherapplicantid,
                            $app->teacherapplicanttimemodified));
                        $groupnameline = html_writer::div($groupnameline);
                    }
                    $content .= $groupnameline;
                }
            }

            $list .= html_writer::start_span('', array('style' => 'display: table'));
            $apps = count($appointments);
            foreach ($appointments as $appointment) {
                $class = $apps || $groupmode ? 'mycollapse s'.$slot->id : '';
                $list .= html_writer::start_span($class, array('style' => 'display: table-row'));
                $list .= html_writer::start_span('', array('style' => 'display: table-cell'));
                $identity = labdefence_get_user_identity($appointment->userid);
                $identity = $identity ? "<span class='labdefence_identity ml-1'>({$identity})</span>" : "";
                $list .= labdefence_get_name_link($appointment->userid);
                if ($groupmode) {
                    if (labdefence_is_group_mode() && $appointment->userid == $appointment->applicantid) {
                        $list .= labdefence_get_fa_icon('fa fa-star fa-2xs', get_string('applicant', 'labdefence'));
                    }
                } else {
                    $list .= labdefence_get_teacherapplicant_output(
                        $appointment->teacherapplicantid,
                        $appointment->teacherapplicanttimemodified
                    );
                }
                $list .= $identity;
                $list .= html_writer::end_span();
                $list .= labdefence_app_details($appointment);
                $list .= html_writer::end_span();
            }
            $list .= html_writer::end_span();
            $content .= $list;
        }
    }
    return $content;
}

function labdefence_get_attended_icon($appointment, $gradeactive) {
    if (isset($appointment->attended) && $appointment->attended == 1) {
        return labdefence_get_fa_icon('fa fa-circle fa-xs ml-1 mr-1 green',
            get_string('reg_status_slot_attended', 'labdefence'));
    } else {
        if ($gradeactive) {
            return labdefence_get_fa_icon('fa fa-circle-o fa-xs ml-1 mr-1',
                get_string('reg_status_slot_not_attended', 'labdefence'));
        } else {
            return "";
        }
    }
}

/**
 * Return a privacy-safe location label without exposing the meeting URL.
 *
 * Used for unbooked student rows. The actual locationlink is revealed only
 * after the student owns the booking (or to authorized staff).
 */
function labdefence_location_label($slot) {
    if (!isset($slot)) {
        return '-';
    }
    $label = isset($slot->location) ? trim((string)$slot->location) : '';
    if ($label !== '' && preg_match('~^https?://~i', $label)) {
        $label = get_string('meetingresourcetypeonline', 'labdefence');
    } else if ($label === '' && !empty($slot->locationlink)) {
        $label = get_string('meetingresourcetypeonline', 'labdefence');
    }
    return $label === '' ? '-' : s($label);
}

function labdefence_location_link($slot) {
    if (!isset($slot) || !isset($slot->location) || $slot->location == '') {
        return '-';
    }

    if (isset($slot->locationlink)) {
        $link = labdefence_normalize_external_url((string)$slot->locationlink);
        if ($link !== '') {
            return html_writer::link($link, $slot->location, array('target' => '_blank'));
        }
    }

    return $slot->location;
}

function labdefence_get_img($src, $alt, $title, $id = '', $other = '') {
    return '<img src="' . $src . '" alt="' . $alt . '" title="' . $title . '" id="' . $id . '" ' . $other . ' />';
}

function labdefence_get_icon_msg($name, $infotxt) {
    $out = "";
    switch ($name) {
        case 'group':
            $out = labdefence_get_fa_icon_stacked('fa-circle-thin fa-stack-2x text-primary',
                'fa-group fa-stack-1x text-primary', $infotxt);
            break;
        case 'nogroup':
            $out = labdefence_get_fa_icon_stacked('fa-circle-thin fa-stack-2x text-danger',
                'fa-group fa-stack-1x text-danger', $infotxt);
            break;
        case 'expires':
            $out = labdefence_get_fa_icon_stacked('fa-circle-thin fa-stack-2x text-primary',
                'fa-hourglass-3 fa-stack-1x text-primary', $infotxt);
            break;
        case 'expired':
            $out = labdefence_get_fa_icon_stacked('fa-hourglass fa-stack-1x text-danger',
                'fa-ban fa-stack-2x text-danger', $infotxt);
            break;
        case 'neverexpires':
            $out = labdefence_get_fa_icon_stacked('fa-circle-thin fa-stack-2x text-secondary',
                'fa-hourglass fa-stack-1x text-secondary', $infotxt);
            break;
        case 'grade':
            $out = labdefence_get_fa_icon_stacked('fa-circle-thin fa-stack-2x text-primary',
                'fa-th-list fa-stack-1x text-primary', $infotxt);
            break;
        case 'nograde':
            $out = labdefence_get_fa_icon_stacked('fa-th-list fa-stack-1x text-primary',
                'fa-ban fa-stack-2x text-primary', $infotxt);
            break;
        case 'queues':
            $out = labdefence_get_fa_icon_stacked('fa-circle-thin fa-stack-2x text-primary',
                'fa-coffee fa-stack-1x text-primary', $infotxt);
            break;
        case 'noqueues':
            $out = labdefence_get_fa_icon_stacked('fa-coffee fa-stack-1x text-primary',
                'fa-ban fa-stack-2x text-primary', $infotxt);
            break;
        case 'minmax1':
            $out = "";
            break;
        case 'minmax':
            $out = labdefence_get_fa_icon_stacked('fa-circle-thin fa-stack-2x text-primary',
                    'fa-files-o fa-stack-1x text-primary', $infotxt).$infotxt;
            break;
        case 'enoughplaces':
            $out = labdefence_get_fa_icon('fa fa-check-circle text-success mr-1', $infotxt).$infotxt;
            break;
        case 'notenoughplaces':
            $out = labdefence_get_fa_icon('fa fa-exclamation-circle text-warning mr-1', $infotxt).$infotxt;
            break;
    }
    return $out;
}
function labdefence_get_fa_icon($classes, $tooltiptext = "", $other = "") {
    if ($tooltiptext) {
        $other .= $tooltiptext ?
            "data-toggle='tooltip' data-html='true' title='$tooltiptext' aria-label='$tooltiptext'" : '';
    }
    return "<i class='$classes' $other></i>";
}

function labdefence_get_fa_icon_stacked($classesback, $classesfront, $tooltiptext = "", $other = "") {
    if ($tooltiptext) {
        $other .= $tooltiptext ?
            "data-toggle='tooltip' data-html='true' title='$tooltiptext' aria-label='$tooltiptext'" : '';
    }
    $out = "<span class='fa-stack fa-lg' $other>";
    $out .= "<i class='fa $classesback'></i>";
    $out .= "<i class='fa $classesfront'></i>";
    $out .= '</span>';
    return $out;
}

function labdefence_get_icon($iconname, $string, $size="small", $id="", $class="") {
    global $OUTPUT;

    $attributes = $id != '' ? array('id' => $id) : array();
    $alt = "";
    if ($string) {
        $attributes['data-toggle'] = "tooltip";
        $attributes['title'] = $string;
        $attributes['aria-label'] = $string;
        $attributes['class'] = $class;
        $alt = $string;
    }
    return $icon = $OUTPUT->pix_icon($iconname, $alt, 'mod_labdefence', $attributes);
}


function labdefence_slot_status($params, $slot) {
    $slotx = new labdefence_slot($slot);

    $slotisfull = $slotx->is_full();
    $slotevaluated = $slotx->is_evaluated();
    $slotpastdue = $slotx->is_past_due();
    $slotpastdeadline = $slotx->is_past_deadline();
    $slothasparticipants = $slotx->has_participants();
    $gradingactive = $slotx->gradingisactive();

    $slotpending = $slotpastdue && $slothasparticipants && $gradingactive;

    $actionurl = new moodle_url(
        '/mod/labdefence/slots_eval.php',
        array('id' => $params['id'], 'slot' => $slot->id)
    );

    if ($params['limitedwidth']) {
        $sizeclass = "1x";
    } else {
        $sizeclass = "2x";
    }
    if ($slotpastdue) {  // Slot starttime has passed.
        if ($slotevaluated) {
            return '<a href="' . $actionurl->out(false) . '">'
                . labdefence_get_fa_icon("fa fa-check-square fa-$sizeclass text-primary",
                get_string('img_title_evaluated', 'labdefence'));
        } else {
            if ($slotpending) {
                return '<a href="'.$actionurl->out(false).'">'.
                    labdefence_get_fa_icon("fa fa-flag-o fa-$sizeclass text-primary",
                    get_string('img_title_pending', 'labdefence')) . '</a>';
            } else {
                if ($slotisfull) {
                    return labdefence_get_fa_icon("fa fa-circle fa-$sizeclass text-primary",
                        get_string('img_title_full', 'labdefence'));
                } else if ($slothasparticipants) {
                    return labdefence_get_fa_icon("fa fa-dot-circle-o fa-$sizeclass text-primary",
                        get_string('img_title_past_deadline', 'labdefence'));
                } else {
                    return labdefence_get_fa_icon("fa fa-ban fa-$sizeclass text-primary",
                        get_string('img_title_no_participants', 'labdefence'));
                }
            }
        }
    } else { // Slot starttime not reached.
        $slotcolor = $slotpastdeadline ? "slotovercolor" : "slotactivecolor";
        if ($slotisfull) {
            return labdefence_get_fa_icon("fa fa-circle fa-$sizeclass $slotcolor",
                get_string('img_title_full', 'labdefence'));
        } else {
            $imgtitle = $slotpastdeadline ? "img_title_past_deadline" : "img_title_due";
            if ($slothasparticipants) {
                return labdefence_get_fa_icon("fa fa-dot-circle-o fa-$sizeclass $slotcolor",
                    get_string($imgtitle, 'labdefence'));
            } else {
                return labdefence_get_fa_icon("fa fa-circle-o fa-$sizeclass $slotcolor",
                    get_string($imgtitle, 'labdefence'));
            }
        }
    }
}

function labdefence_slot_commands($slotid, $params, $grades) {
    global $PAGE;

    $outstr = "";

    $context = $PAGE->context;

    // EDIT.
    if (has_capability("mod/labdefence:editslots", $context)) {
        $actionurl = new moodle_url(
                '/mod/labdefence/slots_edit.php',
                array('id' => $params['id'], 'slots[]' => $slotid, 'mode' => $params['mode'])
        );
        $outstr .= \html_writer::link($actionurl, labdefence_get_fa_icon(
            "fa fa-pencil fa-fw", get_string('btn_editsingle', 'labdefence'))
        );

        $actionurl = new moodle_url(
                '/mod/labdefence/slot_reschedule.php',
                array('id' => $params['id'], 'slot' => $slotid, 'mode' => $params['mode'])
        );
        $outstr .= \html_writer::link($actionurl, labdefence_get_fa_icon(
            "fa fa-clock-o fa-fw", get_string('btn_reschedule_slot', 'labdefence'))
        );
    }

    // DELETE.
    if (has_capability("mod/labdefence:deleteslots", $context)) {
        $actionurl = new moodle_url(
                '/mod/labdefence/slots_delete.php',
                array('id' => $params['id'], 'slots[]' => $slotid, 'mode' => $params['mode'])
        );
        $outstr .= \html_writer::link($actionurl, labdefence_get_fa_icon(
                "fa fa-trash fa-fw", get_string('btn_deletesingle', 'labdefence'))
        );
    }

    // PRINT.
    if (has_capability("mod/labdefence:printslots", $context)) {
        $actionurl = new moodle_url(
                '/mod/labdefence/slots_printdetail.php',
                array('id' => $params['id'], 'slot' => $slotid, 'mode' => $params['mode'])
        );
        $outstr .= \html_writer::link($actionurl, labdefence_get_fa_icon(
                "fa fa-print fa-fw", get_string('btn_printsingle', 'labdefence'))
        );
    }

    // GRADE/EVALUATE.
    if (has_capability("mod/labdefence:evalslots", $context) && $grades) {
        $actionurl = new moodle_url(
                '/mod/labdefence/slots_eval.php',
                array('id' => $params['id'], 'slots[]' => $slotid, 'mode' => $params['mode'])
        );
        $outstr .= \html_writer::link($actionurl, labdefence_get_fa_icon(
                "fa fa-th-list fa-fw", get_string('btn_evalsingle', 'labdefence'))
        );
    }

    return $outstr;
}

function labdefence_slot_reg_status($labdefence, $slot, $onlyownslotsmsg = null) {
    global $PAGE;

    $slotx = new labdefence_slot($slot);

    $app = labdefence_get_slot_user_appointment($slotx);

    $pagebodyclasses = $PAGE->bodyclasses;
    if (strpos($pagebodyclasses, 'limitedwidth') && !$onlyownslotsmsg) {
        $sizeclass = "1x";
    } else {
        $sizeclass = "2x";
    }

    if ($slotx->labdefence_expired()) {
        $output = labdefence_get_fa_icon("fa fa-calendar-times-o fa-$sizeclass",
            get_string('reg_status_labdefence_expired', 'labdefence'));
    } else if ($slotx->is_past_due()) {
        if ($app) {
            if (!isset($app->attended)) {
                if ($labdefence->grade != 0) {
                    $output = labdefence_get_fa_icon("fa fa-flag-o fa-$sizeclass slotovercolor",
                        get_string('reg_status_slot_pending', 'labdefence'));
                } else {
                    $output = labdefence_get_fa_icon("fa fa-circle fa-$sizeclass slotovercolor",
                        get_string('reg_status_slot_expired', 'labdefence'));
                }
            } else if ($app->attended == 0) {
                $output = labdefence_get_fa_icon("fa fa-check-square-o fa-$sizeclass slotovercolor",
                    get_string('reg_status_slot_not_attended', 'labdefence'));
            } else if ($app->attended == 1) {
                $output = labdefence_get_fa_icon("fa fa-check-square fa-$sizeclass slotovercolor",
                    get_string('reg_status_slot_attended', 'labdefence'));
            }
        } else {
            $output = labdefence_get_fa_icon("fa fa-remove fa-$sizeclass slotovercolor",
                get_string('reg_status_slot_expired', 'labdefence'), "big");
        }
    } else if ($slotx->is_past_deadline()) {
        $output = labdefence_get_fa_icon("fa fa-calendar-times-o fa-$sizeclass slotovercolor",
            get_string('reg_status_slot_past_deadline', 'labdefence'));
    } else {
        if ($slotx->is_full()) {
            if ($app) {
                $output = labdefence_get_fa_icon("fa fa-check-circle fa-$sizeclass slotactivecolor",
                    get_string('reg_not_occured', 'labdefence'));
            } else {
                $output = labdefence_get_fa_icon("fa fa-circle fa-$sizeclass slotactivecolor",
                    get_string('reg_status_slot_full', 'labdefence'));
            }
        } else {
            $output = labdefence_get_fa_icon("fa fa-circle-o fa-$sizeclass slotactivecolor",
                get_string('reg_status_slot_available', 'labdefence'));
        }
    }

    if ($onlyownslotsmsg) {
        $output .= "<br>".$onlyownslotsmsg;
    }
    return $output;
}

function labdefence_participants_action($params, $slot) {
    global $USER;

    $slotx = new labdefence_slot($slot);
    list(, , $labdefence, $context) = labdefence_get_course_module_data();
    $action = "";

    $state = labdefence_get_slot_action_state($params, $slot);
    $action = (string)$state['action'];
    $disabled = (bool)$state['disabled'];
    $isuserslot = (bool)$state['isuserslot'];
    $labdefencedisabled = $slotx->labdefence_unavailable() || $slotx->labdefence_expired();

    // Show slot comments if user is owner.
    $commentbtn = "";
    if ($isuserslot) {
        $commenturl = new moodle_url(
            '/mod/labdefence/comment_edit.php',
            array('id' => $params['id'], 'slot' => $slotx->get_id())
        );
        $commentbtndisabled = $labdefencedisabled || !$slotx->labdefence_groupmode_user_has_access();
        $commentlabel = get_string("btn_comment", 'labdefence');
        if ($commentbtndisabled) {
            $commentbtn = '<a href="#" class="action disabled">' . $commentlabel .
                labdefence_get_fa_icon('fa fa-commenting text-secondary ml-1', $commentlabel) . '</a>';
        } else {
            $commentbtn = '<a href="' . $commenturl . '" class="action">' . $commentlabel .
                labdefence_get_fa_icon('fa fa-commenting ml-1', $commentlabel)  . '</a>';
        }
    }

    return labdefence_get_reg_button($action, $slotx->get_id(), $params, $disabled).$commentbtn;

}

function labdefence_get_reg_button($action, $slotid, $params, $disabled = false) {
    global $OUTPUT;

    $out = "";
    if ($action) {
        $actionparams = array('id' => $params['id'], 'mode' => $params['mode'], 'action' => $action, 'slot' => $slotid);
        if (!empty($params['layout'])) {
            $actionparams['layout'] = $params['layout'];
        }
        if (!empty($params['weekstart'])) {
            $actionparams['weekstart'] = (int)$params['weekstart'];
        }
        list(, , $labdefence) = labdefence_get_course_module_data();
        $useslabselector = labdefence_labdefence_enabled($labdefence) && in_array($action, array('register', 'queue'), true);
        $actionurl = new moodle_url(
            $useslabselector ? '/mod/labdefence/labbook.php' : '/mod/labdefence/view_action.php',
            $actionparams
        );

        $out = $OUTPUT->single_button(
            $actionurl, get_string("btn_$action", 'labdefence'), $useslabselector ? 'get' : 'post',
            array('disabled' => $disabled)
        );
        $out = str_replace("btn-secondary", "btn-primary mb-2", $out);
    }
    return $out;
}

function labdefence_get_assign_button($slotid, $params) {
    global $OUTPUT;

    $actionurl = new moodle_url(
        '/mod/labdefence/slot_assign.php',
        array('id' => $params['id'], 'mode' => $params['mode'], 'assignid' => $params['assignid'], 'slot' => $slotid,
            'sesskey' => sesskey())
    );

    $out = $OUTPUT->single_button($actionurl, get_string("btn_assign", 'labdefence'), 'post');
    $out = str_replace(" id=", " name=", str_replace("btn-secondary", "btn-primary", $out));

    return $out;
}

function labdefence_get_status_icon_reg($status, $labdefence, $slotevaluated = false) {
    global $PAGE;

    $pagebodyclasses = $PAGE->bodyclasses;
    if (strpos($pagebodyclasses, 'limitedwidth')) {
        $sizeclass = "1x";
    } else {
        $sizeclass = "2x";
    }

    if ($slotevaluated) {
        return labdefence_get_fa_icon("fa fa-check-square fa-$sizeclass text-primary",
            get_string('img_title_evaluated', 'labdefence'));
    } else {
        switch ($status) {
            case LABDEFENCE_APP_STATUS_ATTENDED:
                return labdefence_get_fa_icon("fa fa-check-square-o fa-$sizeclass slotovercolor",
                    get_string('reg_status_slot_attended', 'labdefence'));
            case LABDEFENCE_APP_STATUS_PENDING:
                if ($labdefence->grade) {
                    return labdefence_get_fa_icon("fa fa-flag-o fa-$sizeclass slotovercolor",
                        get_string('reg_status_slot_pending', 'labdefence'));
                } else {
                    return labdefence_get_fa_icon("fa fa-circle fa-$sizeclass slotovercolor",
                        get_string('reg_status_registered', 'labdefence'));
                }
            case LABDEFENCE_APP_STATUS_REGISTERED:
                return labdefence_get_fa_icon("fa fa-circle fa-$sizeclass slotactivecolor",
                    get_string('reg_status_registered', 'labdefence'));
            case LABDEFENCE_APP_STATUS_NOT_REGISTERED:
                return labdefence_get_fa_icon("fa fa-circle-thin fa-$sizeclass slotovercolor",
                    get_string('reg_status_not_registered', 'labdefence'));
        }
    }
}

function labdefence_figure_out_unit($time) {
    if ($time % 86400 == 0) {
        $out = (($time / 86400) == 1) ? get_string('day', 'labdefence') : get_string('day_pl', 'labdefence');
        return array($out, 86400);
    } else if ($time % 3600 == 0) {
        $out = (($time / 3600) == 1) ? get_string('hour', 'labdefence') : get_string('hour_pl', 'labdefence');
        return array($out, 3600);
    } else if ($time % 60 == 0) {
        $out = (($time / 60) == 1) ? get_string('min', 'labdefence') : get_string('min_pl', 'labdefence');
        return array($out, 60);
    } else {
        $out = (($time == 1) ? get_string('sec', 'labdefence') : get_string('sec_pl', 'labdefence'));
        return array($out, 1);
    }
}

function labdefence_get_countdown($time) {
    $secsinday = 24 * ($secsinhour = 60 * ($secsinmin = 60));
    $days = intval($time / $secsinday);
    $hrs = intval(($time % $secsinday) / $secsinhour);
    $min = intval(($time % $secsinhour) / $secsinmin);
    $sec = intval($time % $secsinmin);
    return array($days, $hrs, $min, $sec);
}

function labdefence_slot_is_free($slot, $userid, $assignmentview = null) {
    global $DB;

    $slotx = new labdefence_slot($slot);
    if ($assignmentview) {
        $labdefenceconfig = get_config('labdefence');
        if (isset($labdefenceconfig->allowcreationofpasttimeslots) &&
            $labdefenceconfig->allowcreationofpasttimeslots != 1) {
            $ispastdue = $slotx->is_past_due();
        } else {
            $ispastdue = false;
        }
    }
    if (!$ispastdue && !$slotx->is_full() && $slotx->is_available() ) {
        if (labdefence_is_group_mode()) {
            $labdefence = $DB->get_record('labdefence', array('id' => (int)$slot->labdefenceid), '*', MUST_EXIST);
            $apps = labdefence_get_all_group_appointments($labdefence, (int)$userid);
        } else {
            $apps = labdefence_get_all_user_appointments($slot->labdefenceid, $userid);
        }
        foreach ($apps as $app) {  // Is own slot?
            if ($app->slotid == $slot->id) {
                return false;
            }
        }
        return true;
    }
    return false;
}

function labdefence_register_popup() {
    static $id = 0;
    $elementid = "labdefence_popup_icon_{$id}";
    $id++;
    return $elementid;
}

function labdefence_write_places_inqueue_position($a) {
    $output = "";
    $output .= labdefence_get_fa_icon("fa fa-coffee mr-1 ml-1")."<span class='mr-1 text-danger font-italic'>" .
        get_string('places_inqueue_withposition', 'labdefence', $a) . "</span>";
    return $output;
}

function labdefence_write_places_inqueue($a, $slot, $params) {
    $output = "";
    $output .= "<span class='mr-1 font-italic'>" . get_string('places_inqueue', 'labdefence', $a);
    if ($params['mode'] != LABDEFENCE_TAB_STUDENT_VIEW || $slot->visibility == LABDEFENCE_VISIBILITY_ALL) {
        if (labdefence_is_group_mode()) {
            $wlinfo = labdefence_get_entries_queue_group($slot);
        } else {
            $wlinfo = labdefence_get_entries_queue($slot);
        }
            $output .= labdefence_get_fa_icon('fa fa-info-circle ml-1', $wlinfo);
    }
    $output .= "</span>";
    return $output;
}

function labdefence_get_entries_queue($slot) {
    global $DB;

    $output = "";
    $paramssql = array('slotid' => $slot->id);
    $slotquery = 'SELECT u.id, u.firstname, u.lastname, q.id
				FROM {labdefence_slots} s
				INNER JOIN {labdefence_slot_queues} q ON s.id = q.slotid
				INNER JOIN {user} u ON u.id = q.userid
				WHERE s.id = :slotid
				ORDER BY q.id';

    if ($queueentries = $DB->get_records_sql($slotquery, $paramssql)) {
        $i = 0;
        $lf = "";
        foreach ($queueentries as $qe) {
            $i++;
            $output .= $lf . $i . ". " . $qe->firstname . " " . $qe->lastname;
            $lf = "<br>";
        }
    }

    return $output;
}

function labdefence_get_entries_queue_group($slot) {
    global $DB;

    $output = "";
    $paramssql = array('slotid' => $slot->id);
    $slotquery = 'SELECT DISTINCT g.id, g.name as gname, q.id
				FROM {labdefence_slots} s
				INNER JOIN {labdefence_slot_queues} q ON s.id = q.slotid
				INNER JOIN {groups} g ON g.id = q.groupid
				WHERE s.id = :slotid
				ORDER BY q.id';

    if ($queueentries = $DB->get_records_sql($slotquery, $paramssql)) {
        $i = 0;
        $lf = "";
        foreach ($queueentries as $qe) {
            $i++;
            $output .= $lf . $i . ". " . $qe->gname;
            $lf = "<br>";
        }
    }

    return $output;
}

/**
 * Same codelines in the header for slots_print, slots_delete, slots_add, slots_eval.
 *
 * @return array
 * @throws coding_exception
 * @throws moodle_exception
 * @throws require_login_exception
 */
function labdefence_slotpages_header() {
    global $PAGE;

    $mode = optional_param('mode', null, PARAM_INT);
    $action = optional_param('action', null, PARAM_ALPHANUMEXT);

    list($cm, $course, $labdefence, $context) = labdefence_get_course_module_data();

    require_login($course, false, $cm);

    $url = new moodle_url('/mod/labdefence/view_action.php');
    $url->param('id', $cm->id);
    $url->param('mode', $mode);
    $url->param('action', $action);
    $url->param('sesskey', sesskey());

    $PAGE->set_url($url);
    $PAGE->set_pagelayout('standard');
    $PAGE->set_title($labdefence->name);
    $PAGE->set_heading($course->fullname);

    $redirecturl = new moodle_url('/mod/labdefence/view.php', array('id' => $cm->id, 'mode' => $mode, 'action' => $action));

    return array($cm, $course, $labdefence, $context, $redirecturl);
}

function labdefence_get_participants_tableheadercell($params, $column, $columnhelpicon) {

    if ($params['sort'] == 'participant') {
        $participantdir = $params['dir'] == 'ASC' ? 'DESC' : 'ASC';
        $icon = $params['dir'] == 'ASC' ? 'fa-sort-up' : 'fa-sort-down';
        $participantstr = $params['dir'] == 'ASC' ? 'up' : 'down';
        $participanticon = labdefence_get_fa_icon("fa $icon ml-1", get_string($participantstr));
        $urlp = new moodle_url(
            '/mod/labdefence/view.php',
            array('id' => $params['id'], 'mode' => $params['mode'], 'sort' => 'participant',
                'dir' => $participantdir)
        );
        $links = html_writer::link($urlp, get_string("th_{$column}", 'labdefence')) . $participanticon . " ";
    } else if ($params['psort'] == 'name') {
        $namedir = $params['pdir'] == 'ASC' ? 'DESC' : 'ASC';
        $icon = $params['pdir'] == 'ASC' ? 'fa-sort-up' : 'fa-sort-down';
        $namestr = $params['pdir'] == 'ASC' ? 'up' : 'down';
        $nameicon = labdefence_get_fa_icon("fa $icon ml-1", get_string($namestr));
        $urln = new moodle_url(
            '/mod/labdefence/view.php',
            array('id' => $params['id'], 'mode' => $params['mode'], 'psort' => 'name', 'pdir' => $namedir)
        );
        $links = html_writer::link($urln, get_string("th_{$column}", 'labdefence')) . $nameicon;
    }

    $cell = new html_table_cell($links . $columnhelpicon);

    return $cell;
}

/**
 * Returns the html of a status bar indicating the user's status regarding his bookings.
 *
 * @param int $bookings amount of user bookings
 * @param int $max max amount of bookings per user
 * @param boolean $minreached if user has reached minimum of bookings
 * @param string $statusmsg to be written
 * @param string $msg for the tooltip
 *
 * @return object $out html output of status bar
 */
function labdefence_appointmentsstatus_bar($labdefence) {
    global $DB;

    $cm = get_coursemodule_from_instance('labdefence', $labdefence->id, $labdefence->course, false, MUST_EXIST);
    $context = context_module::instance($cm->id, MUST_EXIST);

    $a = new stdClass();
    $min = $labdefence->userslotsmin;
    $tooless = 0;
    if ($labdefence->isgrouplabdefence == LABDEFENCE_GROUPMODE_EXISTINGGROUPS) {
        $params = array('groupingid' => $cm->groupingid);
        $query = 'SELECT {groups}.id FROM {groups}
                INNER JOIN {groupings_groups} ON {groups}.id = {groupings_groups}.groupid
                WHERE {groupings_groups}.groupingid = :groupingid';
        $groups = $DB->get_records_sql($query, $params);
        foreach ($groups as $group) {
            if (!get_enrolled_users($context, 'mod/labdefence:register', $group->id, 'u.id', null, 0, 0, true)) {
                continue;
            }
            $apps = labdefence_get_all_group_appointments($labdefence, $group->id);
            $diff = $min - count($apps);
            $tooless += $diff > 0 ? $diff : 0;
        }
        $a->tooless = $tooless;
    } else {
        $students = get_enrolled_users($context, 'mod/labdefence:register', 0, 'u.id', null, 0, 0, true);
        $info = new \core_availability\info_module(cm_info::create($cm));
        $filtered = $info->filter_user_list($students);
        $studentids = array_keys($filtered);
        $havebookings = $DB->get_fieldset_sql('SELECT DISTINCT sa.userid
        FROM {labdefence_slot_appointments} sa INNER JOIN {labdefence_slots} s ON sa.slotid = s.id
        WHERE s.labdefenceid = :labdefenceid', ['labdefenceid' => $labdefence->id]
        );
        $studentids = array_merge($studentids, $havebookings);
        foreach ($studentids as $studentid) {
            $apps = labdefence_get_all_user_appointments($labdefence, $studentid);
            $diff = $min - count($apps);
            $tooless += $diff > 0 ? $diff : 0;
        }
        $a->tooless = $tooless;
    }

    list ($slotscount, $places) = labdefence_get_freeplaces($labdefence);

    $a->slots = $slotscount;
    $a->places = $places;
    if ($a->places == 1) {
        $msg = get_string('infobox_appointmentsstatus_sg', 'mod_labdefence', $a);
    } else {
        $msg = get_string('infobox_appointmentsstatus_pl', 'mod_labdefence', $a);
    }
    if ($places >= $tooless) {
        $output = labdefence_get_icon_msg('enoughplaces', $msg);
    } else {
        $output = labdefence_get_icon_msg('notenoughplaces', $msg);
    }

    return $output;

}

function labdefence_get_freeplaces($labdefence, $allowexpiredslotsassignment = false) {
    global $DB;

    $slotscount = 0;
    $places = 0;
    $paramssql = array('labdefenceid' => $labdefence->id);
    $query = "SELECT s.id, s.starttime, s.maxparticipants, COUNT(t.id) AS trainercount
                FROM {labdefence_slots} s
           LEFT JOIN {labdefence_slot_trainer} t ON t.slotid = s.id
               WHERE s.labdefenceid = :labdefenceid
            GROUP BY s.id, s.starttime, s.maxparticipants";
    $slots = $DB->get_records_sql($query, $paramssql);
    foreach ($slots as $slot) {
        if ($slot->starttime <= time() && !$allowexpiredslotsassignment) {
            continue;
        } else {
            $slotscount++;
            $apps = $DB->count_records('labdefence_slot_appointments', array('slotid' => $slot->id));
            $capacity = labdefence_get_effective_slot_capacity($slot, (int)$slot->trainercount);
            $diff = $capacity - $apps;
            $places += $diff > 0 ? $diff : 0;
        }
    }
    return [$slotscount, $places];
}

function labdefence_bookingnotpossible($groupmode, $labdefence, $entryid, $allowexpiredslotsassignment = false) {

    if ($groupmode) {
        $booked = labdefence_count_bookedslots($labdefence->id, null, $entryid);
    } else {
        $booked = labdefence_count_bookedslots($labdefence->id, $entryid, null);
    }
    $maxnotreached = labdefence_multiplebookings_status($booked, $labdefence) != LABDEFENCE_USERSLOTS_MAX_REACHED;
    list (, $places) = labdefence_get_freeplaces($labdefence, $allowexpiredslotsassignment);

    // In the staff Assignment view an already booked user/group may be moved to
    // a different free slot. Do not disable Assign merely because the activity
    // booking cap is already reached by the booking that is about to be moved.
    if ($booked > 0) {
        return !$places;
    }

    return !$maxnotreached || !$places;
}
