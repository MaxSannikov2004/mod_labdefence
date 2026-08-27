<?php
// This file is part of mod_labdefence for Moodle.

/**
 * Import Lab Defence slots from CSV.
 *
 * @package   mod_labdefence
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require_once(dirname(dirname(dirname(__FILE__))) . '/config.php');
require_once(__DIR__ . '/constants.php');
require_once(dirname(__FILE__) . '/locallib.php');
require_once(dirname(__FILE__) . '/view_lib.php');
require_once(dirname(__FILE__) . '/slot_import_form.php');
require_once(dirname(__FILE__) . '/slot_import_lib.php');

// slot_import.php is an entry point, not loaded through view.php where these
// tab constants are normally defined. Keep the import page independent from
// view.php so it can be opened directly from the management UI.

$mode = optional_param('mode', LABDEFENCE_TAB_APPOINTMENTS_VIEW, PARAM_INT);

list($cm, $course, $labdefence, $context, $redirecturl) = labdefence_slotpages_header();
$PAGE->set_url(new moodle_url('/mod/labdefence/slot_import.php', array('id' => $cm->id, 'mode' => $mode)));

require_capability('mod/labdefence:addslots', $context);

$mform = new labdefence_slot_import_form(null, array('id' => $cm->id, 'mode' => $mode));

if ($mform->is_cancelled()) {
    redirect(new moodle_url('/mod/labdefence/view.php', array('id' => $cm->id, 'mode' => $mode)));
}

if ($data = $mform->get_data()) {
    require_sesskey();
    $content = $mform->get_file_content('csvfile');
    $options = (object)array(
        'defaulttitle' => $data->defaulttitle,
        'defaultmaxparticipants' => (int)$data->defaultmaxparticipants,
    );
    $parsed = labdefence_slot_import_parse_csv($content, $options, $context);

    echo $OUTPUT->header();
    echo $OUTPUT->heading(get_string('slotimport', 'labdefence'));

    if ($parsed['errors']) {
        echo $OUTPUT->notification(html_writer::alist($parsed['errors']), 'error');
    }
    if ($parsed['warnings']) {
        echo $OUTPUT->notification(html_writer::alist($parsed['warnings']), 'warning');
    }

    $table = new html_table();
    $table->head = array(
        get_string('slotimport_col_line', 'labdefence'),
        get_string('slotimport_col_mentor', 'labdefence'),
        get_string('slotimport_col_time', 'labdefence'),
        get_string('slotimport_col_url', 'labdefence'),
        get_string('slotimport_col_status', 'labdefence'),
    );
    foreach ($parsed['rows'] as $row) {
        $status = labdefence_slot_import_existing_slot((int)$labdefence->id, (int)$row->mentorid,
            (int)$row->starttime, (int)$row->duration) ? get_string('slotimport_status_exists', 'labdefence') :
            get_string('slotimport_status_ready', 'labdefence');
        $table->data[] = array(
            $row->line,
            s($row->mentorname !== '' ? $row->mentorname : $row->mentoremail),
            userdate($row->starttime, get_string('fulldatetimetemplate', 'labdefence')) . ' – ' .
                userdate($row->starttime + $row->duration, get_string('timetemplate', 'labdefence')),
            s($row->locationlink),
            $status,
        );
    }
    if (!empty($table->data)) {
        echo html_writer::table($table);
    }

    if (empty($data->previewonly) && !$parsed['errors']) {
        $schedulelock = !empty($labdefence->labdefencemode)
            ? labdefence_acquire_schedule_mutation_lock((int)$labdefence->id) : null;
        try {
            $result = labdefence_slot_import_create_slots(
                $cm, $labdefence, $parsed['rows'], !empty($data->skipexisting));
        } finally {
            labdefence_release_schedule_mutation_lock($schedulelock);
        }
        if ($result['errors']) {
            echo $OUTPUT->notification(html_writer::alist($result['errors']), 'error');
        }
        if ($result['skipped']) {
            echo $OUTPUT->notification(html_writer::alist($result['skipped']), 'warning');
        }
        $a = (object)array('count' => count($result['created']));
        echo $OUTPUT->notification(get_string('slotimport_created', 'labdefence', $a), 'success');
    } else if (!empty($data->previewonly)) {
        echo $OUTPUT->notification(get_string('slotimport_preview_notice', 'labdefence'), 'info');
    }

    echo html_writer::link(new moodle_url('/mod/labdefence/slot_import.php', array('id' => $cm->id, 'mode' => $mode)),
        get_string('slotimport_back', 'labdefence'), array('class' => 'btn btn-secondary mr-2'));
    echo html_writer::link(new moodle_url('/mod/labdefence/view.php', array('id' => $cm->id, 'mode' => $mode)),
        get_string('continue'), array('class' => 'btn btn-primary'));
    echo $OUTPUT->footer();
    die();
}

labdefence_display_form($mform, get_string('slotimport', 'labdefence'));
