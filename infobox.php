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
 * infobox.php
 *
 * @package       mod_labdefence
 * @author        Andreas Hruska (andreas.hruska@tuwien.ac.at)
 * @author        Katarzyna Potocka (katarzyna.potocka@tuwien.ac.at)
 * @author        Thomas Niedermaier (thomas.niedermaier@meduniwien.ac.at)
 * @author        Andreas Windbichler
 * @author        Ivan Šakić
 * @copyright     2014 Academic Moodle Cooperation {@link http://www.academic-moodle-cooperation.org}
 * @license       http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

require_once(dirname(__FILE__) . '/locallib.php');
require_once(dirname(__FILE__) . '/slotlib.php');

function labdefence_make_infobox($params, $labdefence, $context, $labdefenceexpired = null) {
    global $PAGE, $USER;

    $output = '';

    // Display messages here.
    $output .= labdefence_make_messages_section($params);

    // Keep the student grid UI minimal (even for admins/teachers viewing the student tab).
    $layout = $params['layout'] ?? 'list';
    $isstudentgrid = ($params['mode'] ?? 0) == LABDEFENCE_TAB_STUDENT_VIEW && $layout === 'grid';
    $islabappointments = !empty($labdefence->labdefencemode)
        && ($params['mode'] ?? 0) == LABDEFENCE_TAB_APPOINTMENTS_VIEW;

    // Module description section.
    if (!$isstudentgrid && !$islabappointments) {
        $output .= labdefence_make_description_section($labdefence);
    }

    $jsparams = new stdClass();
    $jsparams->studentview = 0;
    $jsparams->registrationview = 0;

    switch($params['mode']) {
        case LABDEFENCE_TAB_APPOINTMENTS_VIEW:
            // Lab Defence has one authoritative schedule-management surface. Do not duplicate
            // legacy Add slots / CSV controls on the activity page.
            if (!$islabappointments) {
                $output .= labdefence_make_addslotbutton_section($params, $labdefenceexpired);
            }
        break;
        case LABDEFENCE_TAB_STUDENT_VIEW:
            // My own booking information section.
            // In the student grid UI we hide the "My slots" block entirely.
            if (!$isstudentgrid) {
                $output .= labdefence_make_myapp_section($params, $labdefence,
                    labdefence_get_all_user_appointments($labdefence));
                $jsparams->studentview = 1;
            }
        break;
        case LABDEFENCE_TAB_REGISTRATION_STATUS_VIEW:
            $entries = labdefence_get_registrationview_entries(
                $labdefence->isgrouplabdefence == LABDEFENCE_GROUPMODE_EXISTINGGROUPS, $params);
            $output .= labdefence_make_registrationstatistic_section($labdefence, $entries);
            $jsparams->registrationview = 1;
        break;
    }
    if ($params['mode'] != LABDEFENCE_TAB_REGISTRATION_STATUS_VIEW) {
        // Display section with predefined filter view options like "hidden slots only" etc..
        // In grid layout we deliberately hide these JS-driven filters to avoid confusing behaviour.
        $showfilters = true;
        if ($isstudentgrid) {
            $showfilters = false;
        }
        if ($showfilters && !$isstudentgrid && !$islabappointments) {
            $output .= labdefence_make_slotoptions_section($params['mode'], $labdefence);
            $output .= labdefence_make_filtersection($params['mode']);
        }
    } else {
        $output .= labdefence_make_appointmentsstatus_section($labdefence);
        $output .= labdefence_make_filtersection_reg($labdefence->isgrouplabdefence ==
            LABDEFENCE_GROUPMODE_EXISTINGGROUPS);
    }

    if (!$isstudentgrid) {
        $PAGE->requires->js_call_amd('mod_labdefence/initinfobox', 'init', array($jsparams->studentview,
            $jsparams->registrationview, $USER->id));
    }

    return $output;
}
function labdefence_make_section($name, $content, $hidden = false) {
    $output = "";
    if ($name) {
        if ($name != 'infobox_messages' && $name != 'infobox_messaging') {
            $output = '<div id="' . $name . '_box" class="block_course_overview block"' .
                ($hidden ? ' style="display: none;"' : '') . '>';
            $output .= '<div id="' . $name . '_header" class="header"><div class="title"><h2>'
                . get_string("{$name}_title", "labdefence") . '</h2></div></div>';
            $output .= '</div>';
        }
    }
    $output .= '<div id="' . $name . '_content" class="content mt-1">';
    $output .= $content;
    $output .= '</div>';
    return $output;
}
function labdefence_make_messages_section($params) {
    global $OUTPUT, $SESSION;

    $output = '';
    $infoboxmessage = isset($SESSION->infoboxmessage) ? $SESSION->infoboxmessage : '';
    if ($infoboxmessage) {
        $output .= $infoboxmessage;
        $SESSION->infoboxmessage = '';
    } else {
        if (isset($params['messages'])) {
            $a = new stdClass();
            if (isset($params['data'])) {
                foreach ($params['data'] as $key => $value) {
                    $a->{$key} = $value;
                }
            }
            foreach ($params['messages'] as $message) {
                $output .= $OUTPUT->notification(get_string($message, 'labdefence', $a), 'info');
            }
        }
    }
    if ($output) {
        return labdefence_make_section('infobox_messages', $output);
    } else {
        return '';
    }
}
function labdefence_make_description_section($labdefence) {
    global $OUTPUT;

    $output = "";
    if ($labdefence->isgrouplabdefence == LABDEFENCE_GROUPMODE_EXISTINGGROUPS) {
        $group = labdefence_fetch_my_group();
        if ($group) {
            $a = new stdClass();
            $a->groupname = $group->name;
            $infotxt = get_string('grouplabdefence_desc_hasgroup', 'labdefence', $a);
            $output .= labdefence_get_icon_msg('group', $infotxt);
        } else {
            $infotxt = get_string('grouplabdefence_desc_novalidgroup', 'labdefence');
            $output .= labdefence_get_icon_msg('nogroup', $infotxt);
        }
    }
    if (isset($labdefence->duedate)) {
        $a = new stdClass();
        $a->date = userdate($labdefence->duedate, get_string('fulldatetemplate', 'labdefence'));
        $a->time = userdate($labdefence->duedate, get_string('timetemplate', 'labdefence'));
        if ($labdefence->duedate > time()) {
            $infotxt = get_string('infobox_labdefence_expires', 'labdefence', $a);
            $output .= labdefence_get_icon_msg('expires', $infotxt);
        } else {
            $infotxt = get_string('infobox_labdefence_expired', 'labdefence', $a);
            $output .= labdefence_get_icon_msg('expired', $infotxt);
        }
    } else {
        $infotxt = get_string('infobox_labdefence_never_expires', 'labdefence');
        $output .= labdefence_get_icon_msg('neverexpires', $infotxt);
    }
    if ($labdefence->grade != 0) {
        $infotxt = get_string('grading_desc_grade', 'labdefence');
        $output .= labdefence_get_icon_msg('grade', $infotxt);
    } else {
        $infotxt = get_string('grading_desc_nograde', 'labdefence');
        $output .= labdefence_get_icon_msg('nograde', $infotxt);
    }
    if ($labdefence->queue != 0) {
        $infotxt = get_string('waitinglists_desc_active', 'labdefence');
        $output .= labdefence_get_icon_msg('queues', $infotxt);
    } else {
        $infotxt = get_string('waitinglists_desc_notactive', 'labdefence');
        $output .= labdefence_get_icon_msg('noqueues', $infotxt);
    }
    $a = new stdClass();
    $a->min = $labdefence->userslotsmin;
    $a->max = $labdefence->userslotsmax;
    $infotxt = get_string('infobox_minmax', 'labdefence', $a);
    if ($a->max == 1) {
        $output .= labdefence_get_icon_msg('minmax1', $infotxt);
    } else {
        $output .= labdefence_get_icon_msg('minmax', $infotxt);
    }

    return $OUTPUT->box($output, 'generalbox', 'intro');
}
function labdefence_make_myapp_section($params, $labdefence, $apps) {
    global $USER;

    $output = "";
    $groupstr = "";
    $novalidgroup = false;
    if (labdefence_is_group_mode()) {
        if (!$group = labdefence_fetch_user_group($USER->id, $labdefence->id)) {
            $novalidgroup = true;
        }
        $groupstr = "_group";
    }
    if (!$novalidgroup) {
        $a = new stdClass();
        $a->booked = labdefence_count_bookedslots($labdefence->id, isset($group->id) ? null : $USER->id, $group->id ?? null);
        $userslotsstate = labdefence_multiplebookings_status($a->booked, $labdefence);
        $a->max = $labdefence->userslotsmax;
        $a->min = $labdefence->userslotsmin;
        $a->left = $labdefence->userslotsmax - $a->booked;
        $statusbarmsg = "";
        $minreached = false;
        $statusbarstatusmsg = get_string('infobox_myslot_userslots_status', 'labdefence', $a);
        if ($userslotsstate == LABDEFENCE_USERSLOTS_MIN_NOT_REACHED) {
            $statusbarmsg .= get_string('infobox_myslot_userslots_min_not_reached'.$groupstr, 'labdefence', $a);
        } else if ($userslotsstate == LABDEFENCE_USERSLOTS_MAX_REACHED) {
            $minreached = true;
            $statusbarmsg .= get_string('infobox_myslot_userslots_max_reached'.$groupstr, 'labdefence', $a);
        } else {
            $minreached = true;
            $statusbarmsg .= get_string('infobox_myslot_userslots_min_reached'.$groupstr, 'labdefence', $a).
                ' '.get_string('infobox_myslot_userslots_left'.$groupstr, 'labdefence', $a);
        }
        $statusbar = labdefence_userstatus_bar($a->booked, $a->max, $minreached, $statusbarstatusmsg, $statusbarmsg);
        $output .= $statusbar;
    }
    if (count($apps) > 0) {
        if ($params['limitedwidth']) {
            $columns = array('datetime', 'participants', 'teacher', 'status', 'actions');
            $align = array('left', 'left', 'left', 'center', 'center');
        } else {
            $columns = array('datetime', 'location', 'participants', 'teacher', 'status', 'actions');
            $align = array('left', 'left', 'left', 'left', 'center', 'center');
        }
        $params['participantslist'] = 'notcollapsed';
        $sortable = array();
        $table = new html_table();
        $table->id = 'my_slot_overview';
        $table->attributes['class'] = 'generaltable boxaligncenter overview';
        $table->head = labdefence_generate_table_header($columns, $sortable, $params);
        $table->data = labdefence_generate_table_content($columns, $params, $labdefence, true);
        $table->align = $align;
        $output .= labdefence_render_table_with_footer($table, false);
    }
    return labdefence_make_section('infobox_myslot', $output);
}
function labdefence_make_registrationstatistic_section($labdefence, $entries) {
    $barwidth = 25;
    $a = new stdClass();
    $a->min = $labdefence->userslotsmin;
    $a->max = $labdefence->userslotsmax;
    if ($labdefence->isgrouplabdefence == LABDEFENCE_GROUPMODE_EXISTINGGROUPS) {
        list($a->entries, $undermin, $a->maxreached) =
            labdefence_registration_statistics($labdefence, true, $entries,
                $labdefence->userslotsmin, $labdefence->userslotsmax);
        $a->minreached = (int) $a->entries - (int) $undermin;
        $messageminreached = get_string('infobox_statistic_minreached_group', 'labdefence', $a);
        $messagemaxreached = get_string('infobox_statistic_maxreached_group', 'labdefence', $a);
    } else {
        list($a->entries, $undermin, $a->maxreached) =
            labdefence_registration_statistics($labdefence, false, $entries,
                $labdefence->userslotsmin, $labdefence->userslotsmax);
        $a->minreached = (int) $a->entries - (int) $undermin;
        $messageminreached = get_string('infobox_statistic_minreached', 'labdefence', $a);
        $messagemaxreached = get_string('infobox_statistic_maxreached', 'labdefence', $a);
    }
    $allminreached = $undermin ? false : true;
    $allmaxreached = (int) $a->entries == (int) $a->maxreached ? true : false;

    $out = "";

    // Minreached bar.
    $out .= html_writer::start_div('registrationstatusbar mb-3 w-100', array('title' => $messageminreached));
    if ($allminreached) {
        $out .= html_writer::div(' ',
            'registrationstatusbarleg align-middle border border-success bg-success rounded-left rounded-right',
            array('style' => "width: $barwidth%"));
    } else {
        $partialfullwidth = $a->minreached * 100 / $a->entries * $barwidth / 100;
        $partialemptywidth = $barwidth - $partialfullwidth;
        if ($partialfullwidth > 0) {
            $out .= html_writer::div(' ',
                'registrationstatusbarleg align-middle border border-info bg-info rounded-left',
                array('style' => "width: $partialfullwidth%"));
            $out .= html_writer::div(' ', 'registrationstatusbarleg align-middle border border-info rounded-right',
                array('style' => "width: $partialemptywidth%"));
        } else {
            $out .= html_writer::div(' ',
                'registrationstatusbarleg align-middle border border-info rounded-right rounded-left',
                array('style' => "width: $partialemptywidth%"));
        }
    }
    $out .= html_writer::div($messageminreached, 'd-inline ml-3');
    $out .= html_writer::end_div();

    // Maxreached bar.
    if ($labdefence->userslotsmin != $labdefence->userslotsmax) {
        $out .= html_writer::start_div('registrationstatusbar mb-4 w-100', array('title' => $messagemaxreached));
        if ($allmaxreached) {
            $out .= html_writer::div(' ',
                'registrationstatusbarleg align-middle border border-success bg-success rounded-left rounded-right',
                array('style' => "width: $barwidth%"));
        } else {
            $partialfullwidth = $a->maxreached * 100 / $a->entries * $barwidth / 100;
            $partialemptywidth = $barwidth - $partialfullwidth;
            if ($partialfullwidth > 0) {
                $out .= html_writer::div(' ',
                    'registrationstatusbarleg align-middle border border-info bg-info rounded-left',
                    array('style' => "width: $partialfullwidth%"));
                $out .= html_writer::div(' ', 'registrationstatusbarleg align-middle border border-info rounded-right',
                    array('style' => "width: $partialemptywidth%"));
            } else {
                $out .= html_writer::div(' ',
                    'registrationstatusbarleg align-middle border border-info rounded-right rounded-left',
                    array('style' => "width: $partialemptywidth%"));
            }
        }
        $out .= html_writer::div($messagemaxreached, 'd-inline-block ml-3');
        $out .= html_writer::end_div();
    }

    return labdefence_make_section('infobox_registrationstatistic', $out);
}
function labdefence_make_filtersection($mode) {
    global $OUTPUT;

    // Display filter - options.
    $output = html_writer::start_div('labdefence_filterblock pt-1');
    $output .= html_writer::start_span('', array('id' => 'labdefence_filterfield')).
        get_string('searchfilter', 'labdefence').$OUTPUT->help_icon('filtertable', 'labdefence', '');
    $output .= html_writer::tag('input', null,
        array('type' => 'text', 'name' => 'filterparticipants', 'class' => 'labdefence_filtertable'));
    $output .= html_writer::end_span();

    $displaymyslotsonly = true;
    $displayregistrationsonly = $displayfreeslots = $displayallparticipants =
        true;
    if ($prefs = get_user_preferences('mod_labdefence_slotsviewoptions', false)) {
        $showmyslotsonly = substr($prefs, 0, 1) ? true : false;
        $showfreeslotsonly = substr($prefs, 1, 1) ? true : false;
        $showregistrationsonly = substr($prefs, 4, 1) ? true : false;
        $showallparticipants = substr($prefs, 5, 1) ? true : false;
    } else {
        $showmyslotsonly = $showfreeslotsonly = $showregistrationsonly = false;
        $showallparticipants = true;
    }
    if ($mode != LABDEFENCE_TAB_STUDENT_VIEW) {
        if ($displaymyslotsonly) {
            $output .= html_writer::checkbox('show_my_slots_only', '1', $showmyslotsonly,
                get_string('infobox_showmyslotsonly', 'labdefence'),
                array('id' => 'show_my_slots_only', 'class' => 'slotoptions'));
        }
    }
    if ($displayfreeslots) {
        $output .= html_writer::checkbox('show_free_slots_only', '1', $showfreeslotsonly,
            get_string('infobox_showfreeslots', 'labdefence'),
            array('id' => 'show_free_slots_only', 'class' => 'slotoptions'));
    }
    if ($displayregistrationsonly) {
        $output .= html_writer::checkbox('show_registrations_only', '1', $showregistrationsonly,
            get_string('infobox_showregistrationsonly', 'labdefence'),
            array('id' => 'show_registrations_only', 'class' => 'slotoptions'));
    }
    $output .= html_writer::end_div();

    // Write empty slotcounter.
    $output .= html_writer::start_div();
    $output .= html_writer::span('', 'text-info', array('id' => 'counttabrows'));
    $output .= html_writer::span(get_string('infobox_counter_slotrows', 'mod_labdefence'), 'ml-1 text-info');
    if ($displayallparticipants) {
        $output .= html_writer::checkbox('show_all_participants', '1', $showallparticipants,
            get_string('infobox_showallparticipants', 'labdefence'),
            array('id' => 'show_all_participants', 'class' => 'slotoptions'));
    }
    $output .= html_writer::end_div();

    $output .= html_writer::div('', 'clearer');

    return $output;
}
function labdefence_make_filtersection_reg($groupmode) {
    global $OUTPUT, $PAGE;

    $output = html_writer::start_div('row labdefence_filterblock_reg');

    $groupselectorstyle = $groupmode ? "span6" : "";
    // Display filter - options and input field.
    $output .= html_writer::start_div("$groupselectorstyle pt-3");
    $output .= html_writer::start_span('', array('id' => 'labdefence_filterfield')).
        get_string('searchfilter', 'labdefence').$OUTPUT->help_icon('filtertable', 'labdefence', '');
    $output .= html_writer::tag('input', null,
        array('type' => 'text', 'name' => 'filterparticipants', 'class' => 'labdefence_filtertable'));
    $output .= html_writer::end_span();
    $output .= html_writer::end_div();  // Filter options.

    if ($groupmode) {
        $pagebodyclasses = $PAGE->bodyclasses;
        if (strpos($pagebodyclasses, 'limitedwidth')) {
            $output .= html_writer::start_div("$groupselectorstyle pt-2");
        } else {
            $output .= html_writer::start_div("$groupselectorstyle ml-5 pt-2");
        }
        $output .= groups_print_activity_menu($PAGE->cm, $PAGE->url, true);
        $output .= html_writer::end_div();
    }

    $output .= html_writer::end_div(); // Row.

    $output .= html_writer::div('', 'clearer');

    return $output;
}
function labdefence_make_slotoptions_section($mode, $labdefence) {
    global $OUTPUT;

    if ($mode == LABDEFENCE_TAB_APPOINTMENTS_VIEW) {
        $output = labdefence_appointmentsstatus_bar($labdefence);
    } else {
        $output = "";
    }

    // Display show more - options.
    $output .= html_writer::start_div('mt-3');
    $output .= html_writer::span(get_string('showmore', 'labdefence').
        $OUTPUT->help_icon('slotoptionstable', 'labdefence'));
    $displayhiddenslots = $mode == LABDEFENCE_TAB_APPOINTMENTS_VIEW;
    $displaypastslots = true;
    if ($prefs = get_user_preferences('mod_labdefence_slotsviewoptions', false)) {
        $showhiddenslots = substr($prefs, 2, 1) ? true : false;
        $showpastslots = substr($prefs, 3, 1) ? true : false;
    } else {
        $showhiddenslots = $showpastslots = false;
    }
    if ($displayhiddenslots) {
        $output .= html_writer::checkbox('show_hidden_slots', '1', $showhiddenslots,
            get_string('infobox_showhiddenslots', 'labdefence'),
            array('id' => 'show_hidden_slots', 'class' => 'slotoptions'));
    }
    if ($displaypastslots) {
        $output .= html_writer::checkbox('show_past_slots', '1', $showpastslots,
            get_string('infobox_showslots', 'labdefence'),
            array('id' => 'show_past_slots', 'class' => 'slotoptions'));
    }
    $output .= html_writer::end_div();

    return labdefence_make_section('infobox_slotoverview', $output);
}
function labdefence_make_addslotbutton_section($params, $labdefenceexpired) {

    $output = html_writer::start_div('mb-3 mt-1');

    $slotsaddurl = new moodle_url('/mod/labdefence/slots_add.php', array('id' => $params['id']));
    $output .= '<input class="btn btn-primary" type="submit" value="' . get_string('btn_add', 'labdefence') .
        '" onClick="this.parentNode.parentNode.setAttribute(\'action\', \'' . $slotsaddurl . '\');" ' .
        ($labdefenceexpired ? 'disabled ' : '') . '/>';

    $slotimporturl = new moodle_url('/mod/labdefence/slot_import.php', array('id' => $params['id'], 'mode' => $params['mode']));
    $output .= ' ' . html_writer::link($slotimporturl, get_string('slotimport_btn', 'labdefence'),
        array('class' => 'btn btn-secondary' . ($labdefenceexpired ? ' disabled' : '')));

    $output .= html_writer::end_div();

    return $output;
}
function labdefence_make_appointmentsstatus_section($labdefence) {
    $output = html_writer::div(labdefence_appointmentsstatus_bar($labdefence), 'mb-3 mt-1');
    return labdefence_make_section("", $output);
}
