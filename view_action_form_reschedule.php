<?php
// This file is part of mod_labdefence for Moodle - http://moodle.org/.

defined('MOODLE_INTERNAL') || die();

require_once($CFG->libdir . '/formslib.php');

/**
 * Form for moving an existing slot in time without recreating appointments.
 *
 * @package mod_labdefence
 */
class labdefence_reschedule_slot_form extends moodleform {
    protected function definition() {
        global $DB;

        $mform = $this->_form;
        $data = $this->_customdata;
        $slot = $DB->get_record('labdefence_slots', array('id' => (int)$data['slot']), '*', MUST_EXIST);

        $mform->addElement('hidden', 'id', (int)$data['id']);
        $mform->setType('id', PARAM_INT);
        $mform->addElement('hidden', 'mode', (int)$data['mode']);
        $mform->setType('mode', PARAM_INT);
        $mform->addElement('hidden', 'slot', (int)$data['slot']);
        $mform->setType('slot', PARAM_INT);

        $mform->addElement('header', 'rescheduleheader', get_string('reschedule_slot', 'labdefence'));

        $mform->addElement('date_time_selector', 'starttime', get_string('reschedule_starttime', 'labdefence'));
        $mform->setDefault('starttime', (int)$slot->starttime);

        $mform->addElement('duration', 'duration', get_string('duration', 'labdefence'), array('optional' => false));
        $mform->setType('duration', PARAM_INT);
        $mform->setDefault('duration', (int)$slot->duration);
        $duration = $mform->getElement('duration')->getElements();
        if (isset($duration[1])) {
            $duration[1]->removeOption(1);
            $duration[1]->removeOption(604800);
        }

        $mform->addElement('static', 'reschedulenote', '', get_string('reschedule_note', 'labdefence'));

        $this->add_action_buttons(true, get_string('reschedule_submit', 'labdefence'));
    }

    public function validation($data, $files) {
        $errors = parent::validation($data, $files);
        $duration = isset($data['duration']) ? (int)$data['duration'] : 0;
        if ($duration <= 0) {
            $errors['duration'] = get_string('err_fullminute', 'labdefence');
        } else if ($duration % 60 !== 0) {
            $errors['duration'] = get_string('err_fullminute', 'labdefence');
        }
        return $errors;
    }
}
