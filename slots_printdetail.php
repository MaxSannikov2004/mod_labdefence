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
 * view_action.php
 *
 * @package   mod_labdefence
 * @author    Andreas Hruska (andreas.hruska@tuwien.ac.at)
 * @author    Katarzyna Potocka (katarzyna.potocka@tuwien.ac.at)
 * @author    Andreas Windbichler
 * @author    Ivan Šakić
 * @copyright 2014 Academic Moodle Cooperation {@link http://www.academic-moodle-cooperation.org}
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require_once(dirname(dirname(dirname(__FILE__))) . '/config.php');
require_once(dirname(__FILE__) . '/locallib.php');
require_once(dirname(__FILE__) . '/view_action_form_printdetail.php');
require_once(dirname(__FILE__) . '/view_lib.php');
require_once(dirname(__FILE__) . '/slotlib.php');

list($cm, $course, $labdefence, $context) = labdefence_get_course_module_data();

require_login($course, false, $cm);

$mode = optional_param('mode', null, PARAM_INT);
$action = optional_param('action', null, PARAM_ALPHANUMEXT);
$user = optional_param('user', null, PARAM_INT);
$slot = optional_param('slot', null, PARAM_INT);
$app = optional_param('app', null, PARAM_INT);

$url = new moodle_url('/mod/labdefence/view_action.php');
$url->param('id', $cm->id);
$url->param('mode', $mode);
$url->param('action', $action);
$url->param('sesskey', sesskey());

$PAGE->set_url($url);
$PAGE->set_pagelayout('standard');
$PAGE->set_title($labdefence->name);
$PAGE->set_heading($course->fullname);

$params['limitedwidth'] = labdefence_get_limitedwidth();

$redirecturl = new moodle_url('/mod/labdefence/view.php', array('id' => $cm->id, 'mode' => $mode, 'action' => $action));


require_capability('mod/labdefence:printslots', $context);

if ($slot) {
    labdefence_get_owned_slot_or_fail((int)$slot, (int)$labdefence->id);
}

if (!$slot) {
    $SESSION->infoboxmessage = $OUTPUT->notification(get_string('message_warning_no_visible_slots_selected',
        'labdefence'), 'error');
    redirect($redirecturl);
} else {
    $SESSION->labdefence_slot = $slot;
}

$mform = new labdefence_print_slotdetail_form(null, array('id' => $cm->id, 'mode' => $mode, 'slot' => $slot),
    'post', '_blank');

if ($data = $mform->get_data()) {
    // Create pdf.

    if (!$slot) {
        $slot = $SESSION->labdefence_slot;
    }

    if (!$slot) {
        $SESSION->infoboxmessage = $OUTPUT->notification(get_string('message_warning_no_slots_selected',
            'labdefence'), 'error');
        redirect($redirecturl);
    }

    $ppp = labdefence_print_setuserprefs_and_triggerevent($data, $cm, $context);

    if (!isset($data->cols)) {
        redirect($redirecturl, get_string('nosingleslotprintfields', 'labdefence'), null,
            \core\output\notification::NOTIFY_ERROR);
    } else {
        labdefence_get_owned_slot_or_fail((int)$data->slot, (int)$labdefence->id);
        labdefence_display_printable_slotdetail_table($data->cols, $data->slot, $ppp, $data->textsize,
            $data->pageorientation, $data->headerfooter
        );
        redirect($redirecturl);
    }

} else if ($mform->is_cancelled()) {
    // Form canceled.
    unset($SESSION->labdefence_slot);
    redirect($redirecturl);

} else {
    // Display printpreview.
    if (!$slot) {
        $SESSION->infoboxmessage = $OUTPUT->notification(get_string('message_warning_no_slots_selected',
            'labdefence'), 'error');
        redirect($redirecturl);
    }

    $labdefenceconfig = get_config('labdefence');

    labdefence_display_form($mform, get_string('title_print', 'labdefence'));
}

die;

function labdefence_display_printable_slotdetail_table($columns, $slotid, $entriesperpage = false, $textsize = '10',
        $orientation = 'L', $headerfooter = true) {
    global $DB;

    list(, $course, $labdefence, ) = labdefence_get_course_module_data();

    $coursename = $course->idnumber ? $course->idnumber . " " . $course->fullname : $course->fullname;
    $coursename = labdefence_filter_text($coursename);
    $courseshortname = labdefence_filter_text($course->shortname);
    $labdefencename = labdefence_filter_text($labdefence->name);

    $slot = $DB->get_record('labdefence_slots', array('id' => $slotid));
    $trainers = labdefence_get_slot_trainers($slotid, true);
    $filename = $coursename . "-" . $labdefencename;
    $columnwitdh = array();
    $titles = array();
    $columnformats = array();

    foreach ($columns as $column) {

        switch ($column) {
            case 'lastname':
                $titles[] = labdefence_filter_text(get_string('lastname'));
                $columnwitdh[] = array('value' => 64, 'mode' => 'Relativ');
                $columnformats[] = array('fill' => 0, 'align' => 'C');
            break;
            case 'firstname':
                $titles[] = labdefence_filter_text(get_string('firstname'));
                $columnwitdh[] = array('value' => 48, 'mode' => 'Relativ');
                $columnformats[] = array('fill' => 0, 'align' => 'C');
            break;
            case 'email':
                $titles[] = labdefence_filter_text(get_string('email'));
                $columnwitdh[] = array('value' => 64, 'mode' => 'Relativ');
                $columnformats[] = array('fill' => 0, 'align' => 'C');
            break;
            case 'idnumber':
                $titles[] = labdefence_filter_text(get_string('idnumber'));
                $columnwitdh[] = array('value' => 24, 'mode' => 'Relativ');
                $columnformats[] = array('fill' => 0, 'align' => 'C');
            break;
            case 'attended':
                $titles[] = labdefence_filter_text(get_string('attended', 'labdefence'));
                $columnwitdh[] = array('value' => 12, 'mode' => 'Relativ');
                $columnformats[] = array('fill' => 0, 'align' => 'C');
            break;
            case 'grade':
                $titles[] = labdefence_filter_text(get_string('gradenoun'));
                $columnwitdh[] = array('value' => 12, 'mode' => 'Relativ');
                $columnformats[] = array('fill' => 0, 'align' => 'C');
            break;
            case 'feedback':
                $titles[] = labdefence_filter_text(get_string('feedback'));
                $columnwitdh[] = array('value' => 32, 'mode' => 'Relativ');
                $columnformats[] = array('fill' => 0, 'align' => 'C');
            break;
            case 'signature':
                $titles[] = labdefence_filter_text(get_string('signature', 'labdefence'));
                $columnwitdh[] = array('value' => 48, 'mode' => 'Relativ');
                $columnformats[] = array('fill' => 0, 'align' => 'C');
            break;
            default:
                if (is_numeric($column)) { // Custom user field.
                    $userinfofield = $DB->get_record_select('user_info_field', 'id = :id', array('id' => $column));
                    $userinfofields[$userinfofield->id] = $userinfofield->datatype;
                    $name = $userinfofield->name ? $userinfofield->name : $userinfofield->shortname;
                    $titles[] = labdefence_filter_text($name);
                    $columnwitdh[] = array('value' => 48, 'mode' => 'Relativ');
                    $columnformats[] = array('fill' => 0, 'align' => 'C');
                } else {  // Field of moodle user table.
                    switch ($column) {
                        case 'fullnameuser':
                            $titles[] = labdefence_filter_text(get_string('fullnameuser', 'moodle'));
                            $columnwitdh[] = array('value' => 48, 'mode' => 'Relativ');
                            $columnformats[] = array('fill' => 0, 'align' => 'C');
                            break;
                        case 'icq':
                            $titles[] = labdefence_filter_text(get_string('icqnumber', 'profilefield_social'));
                            $columnwitdh[] = array('value' => 48, 'mode' => 'Relativ');
                            $columnformats[] = array('fill' => 0, 'align' => 'C');
                            break;
                        case 'skype':
                            $titles[] = labdefence_filter_text(get_string('skypeid', 'profilefield_social'));
                            $columnwitdh[] = array('value' => 48, 'mode' => 'Relativ');
                            $columnformats[] = array('fill' => 0, 'align' => 'C');
                            break;
                        case 'yahoo':
                            $titles[] = labdefence_filter_text(get_string('yahooid', 'profilefield_social'));
                            $columnwitdh[] = array('value' => 48, 'mode' => 'Relativ');
                            $columnformats[] = array('fill' => 0, 'align' => 'C');
                            break;
                        case 'aim':
                            $titles[] = labdefence_filter_text(get_string('aimid', 'profilefield_social'));
                            $columnwitdh[] = array('value' => 48, 'mode' => 'Relativ');
                            $columnformats[] = array('fill' => 0, 'align' => 'C');
                            break;
                        case 'msn':
                            $titles[] = labdefence_filter_text(get_string('msnid', 'profilefield_social'));
                            $columnwitdh[] = array('value' => 48, 'mode' => 'Relativ');
                            $columnformats[] = array('fill' => 0, 'align' => 'C');
                            break;
                        case 'phone1':
                            $titles[] = labdefence_filter_text(get_string('phone1', 'moodle'));
                            $columnwitdh[] = array('value' => 48, 'mode' => 'Relativ');
                            $columnformats[] = array('fill' => 0, 'align' => 'C');
                            break;
                        case 'phone2':
                            $titles[] = labdefence_filter_text(get_string('phone2', 'moodle'));
                            $columnwitdh[] = array('value' => 48, 'mode' => 'Relativ');
                            $columnformats[] = array('fill' => 0, 'align' => 'C');
                            break;
                        case 'institution':
                            $titles[] = labdefence_filter_text(get_string('institution', 'moodle'));
                            $columnwitdh[] = array('value' => 48, 'mode' => 'Relativ');
                            $columnformats[] = array('fill' => 0, 'align' => 'C');
                            break;
                        case 'department':
                            $titles[] = labdefence_filter_text(get_string('department', 'moodle'));
                            $columnwitdh[] = array('value' => 48, 'mode' => 'Relativ');
                            $columnformats[] = array('fill' => 0, 'align' => 'C');
                            break;
                        case 'address':
                            $titles[] = labdefence_filter_text(get_string('address', 'moodle'));
                            $columnwitdh[] = array('value' => 48, 'mode' => 'Relativ');
                            $columnformats[] = array('fill' => 0, 'align' => 'C');
                            break;
                        case 'city':
                            $titles[] = labdefence_filter_text(get_string('city', 'moodle'));
                            $columnwitdh[] = array('value' => 48, 'mode' => 'Relativ');
                            $columnformats[] = array('fill' => 0, 'align' => 'C');
                            break;
                        case 'country':
                            $titles[] = labdefence_filter_text(get_string('country', 'moodle'));
                            $columnwitdh[] = array('value' => 48, 'mode' => 'Relativ');
                            $columnformats[] = array('fill' => 0, 'align' => 'C');
                            break;
                        case 'lang':
                            $titles[] = labdefence_filter_text(get_string('language', 'moodle'));
                            $columnwitdh[] = array('value' => 48, 'mode' => 'Relativ');
                            $columnformats[] = array('fill' => 0, 'align' => 'C');
                            break;
                        case 'timezone':
                            $titles[] = labdefence_filter_text(get_string('timezone', 'moodle'));
                            $columnwitdh[] = array('value' => 48, 'mode' => 'Relativ');
                            $columnformats[] = array('fill' => 0, 'align' => 'C');
                            break;
                        case 'description':
                            $titles[] = labdefence_filter_text(get_string('userdescription', 'moodle'));
                            $columnwitdh[] = array('value' => 48, 'mode' => 'Relativ');
                            $columnformats[] = array('fill' => 0, 'align' => 'C');
                            break;
                    }
                }
        }
    }

    $slotdatetime = labdefence_date_time_plain($slot);
    $slotdatetime = str_replace("<br />", " ", $slotdatetime);
    $trainerstr = "";
    $conn = "";
    foreach ($trainers as $trainer) {
        $trainerstr .= $conn . $trainer->firstname . " " . $trainer->lastname;
        $conn = ", ";
    }

    $mpdftable = new \mod_labdefence\MTablePDF($orientation, $columnwitdh);
    $mpdftable->SetTitle(
        get_string('modulename', 'labdefence') . " " . $labdefencename . " - " . get_string('printout', 'labdefence')
    );
    $mpdftable->setRowsperPage($entriesperpage);
    $mpdftable->ShowHeaderFooter($headerfooter);
    $mpdftable->SetFontSize($textsize);
    $mpdftable->setheadertext(
            get_string('course')                  . ':', $coursename,
            get_string('shortnamecourse')         . ':', $courseshortname,
            get_string('modulename', 'labdefence') . ':', $labdefencename,
            get_string('slot', 'labdefence')       . ':', $slotdatetime,
            get_string('trainer', 'labdefence')    . ':', $trainerstr,
            get_string('created', 'labdefence')    . ':', userdate(time())
    );
    $mpdftable->setTitles($titles);
    $mpdftable->setColumnFormat($columnformats);
    $entries = labdefence_fetch_printdetail_entries($slotid);
    foreach ($entries as $entry) {
        $row = array();
        foreach ($columns as $column) {

            switch ($column) {
                case 'fullnameuser':
                    $content = fullname($entry);
                    $row[] = array('data' => $content);
                    break;
                case 'lastname':
                    $content = $entry->lastname;
                    $row[] = array('data' => $content);
                    break;
                case 'firstname':
                    $content = $entry->firstname;
                    $row[] = array('data' => $content);
                    break;
                case 'email':
                    $content = $entry->email;
                    $row[] = array('data' => $content);
                    break;
                case 'idnumber':
                    $idnumber = (isset($entry->idnumber) && $entry->idnumber !== '') ? $entry->idnumber : '';
                    $content = $idnumber;
                    $row[] = array('data' => $content);
                    break;
                case 'attended':
                    $attended = $entry->attended ?? -1;
                    switch ($attended) {
                        case -1:
                            $content = '';
                            break;
                        case 0:
                            $content = get_string('no');
                            break;
                        case 1:
                            $content = get_string('yes');
                    }
                    $row[] = array('data' => $content);
                    break;
                case 'grade':
                    $grade = isset($entry->grade) && $entry->grade >= 0 ? sprintf("%01.2f", $entry->grade) : '';
                    $content = $grade;
                    $row[] = array('data' => $content);
                    break;
                case 'feedback':
                    $feedback = isset($entry->feedback) && $entry->feedback !== '' ? $entry->feedback : '';
                    $content = $feedback;
                    $row[] = array('data' => $content);
                    break;
                case 'groupname':
                    $content = $entry->groupname;
                    $row[] = array('data' => $content);
                    break;
                case 'signature':
                    $content = ' ';
                    $row[] = array('data' => $content);
                    break;
                default:
                    if (is_numeric($column)) {
                        if ($userinfodata = $DB->get_field(
                                'user_info_data', 'data', array('fieldid' => $column, 'userid' => $entry->id))
                        ) {
                            if (isset($userinfofields[$column]) &&
                                    ($userinfofields[$column] == 'text' || $userinfofields[$column] == 'textarea')
                            ) {
                                $row[] = array('data' => $userinfodata);
                            } else {
                                $row[] = array("data" => "Unsupported column type: $column");
                            }
                        } else {
                            $content = '';
                            $row[] = array('data' => $content);
                        }
                    } else {  // Field of moodle user table.
                        switch ($column) {
                            case 'icq':
                            case 'skype':
                            case 'yahoo':
                            case 'aim':
                            case 'msn':
                            case 'phone1':
                            case 'phone2':
                            case 'institution':
                            case 'department':
                            case 'address':
                            case 'city':
                            case 'country':
                            case 'lang':
                            case 'timezone':
                            case 'description':
                                $content =
                                    (isset($entry->{$column}) && $entry->{$column} !== '') ? $entry->{$column} : '';
                                $row[] = array('data' => $content);
                        }
                    }
            }

        }
        $mpdftable->addRow($row);
    }

    labdefence_format_and_print($mpdftable, $filename);
}
