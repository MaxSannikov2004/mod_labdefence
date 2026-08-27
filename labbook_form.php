<?php
// This file is part of Moodle - http://moodle.org/.

defined('MOODLE_INTERNAL') || die();

require_once($CFG->libdir . '/formslib.php');

/** Classic/list fallback form for selecting a laboratory before booking. */
class labdefence_labbook_form extends moodleform {
    protected function definition() {
        $mform = $this->_form;
        $data = $this->_customdata;

        foreach (['id', 'mode', 'weekstart', 'slot'] as $field) {
            if (isset($data[$field])) {
                $mform->addElement('hidden', $field, $data[$field]);
                $mform->setType($field, PARAM_INT);
            }
        }
        $mform->addElement('hidden', 'layout', $data['layout'] ?? 'list');
        $mform->setType('layout', PARAM_ALPHA);
        $mform->addElement('hidden', 'action', $data['action']);
        $mform->setType('action', PARAM_ALPHA);

        $options = [0 => get_string('labselectplaceholder', 'labdefence')];
        foreach ($data['labitems'] as $labitem) {
            $options[(int)$labitem->id] = format_string($labitem->name) . ' (' .
                get_string('labmaxlabel', 'labdefence', format_float((float)$labitem->grademax, 2)) . ')';
        }
        $mform->addElement('select', 'labitemid', get_string('labitem', 'labdefence'), $options);
        $mform->setType('labitemid', PARAM_INT);
        $mform->addRule('labitemid', get_string('labitemrequired', 'labdefence'), 'required', null, 'client');

        $mentors = $data['mentors'] ?? [];
        if (count($mentors) > 1) {
            $mentoroptions = [0 => get_string('grid_mentor_choose', 'labdefence')];
            foreach ($mentors as $mentor) {
                $mentoroptions[(int)$mentor->id] = fullname($mentor, true);
            }
            $mform->addElement('select', 'teacherapplicantid', get_string('grid_mentor', 'labdefence'), $mentoroptions);
            $mform->setType('teacherapplicantid', PARAM_INT);
            $mform->addRule('teacherapplicantid', get_string('message_error_mentor_required', 'labdefence'),
                'required', null, 'client');
        } else if (count($mentors) === 1) {
            $mentor = reset($mentors);
            $mform->addElement('hidden', 'teacherapplicantid', (int)$mentor->id);
            $mform->setType('teacherapplicantid', PARAM_INT);
        }

        $mform->addElement('textarea', 'comment', get_string('grid_modal_comment_label', 'labdefence'),
            ['rows' => 3, 'class' => 'w-100']);
        $mform->setType('comment', PARAM_TEXT);
        $this->add_action_buttons(true, get_string('btn_' . $data['action'], 'labdefence'));
    }

    public function validation($data, $files) {
        $errors = parent::validation($data, $files);
        if (empty($data['labitemid'])) {
            $errors['labitemid'] = get_string('labitemrequired', 'labdefence');
        }
        if (isset($this->_customdata['mentors']) && count($this->_customdata['mentors']) > 1
                && empty($data['teacherapplicantid'])) {
            $errors['teacherapplicantid'] = get_string('message_error_mentor_required', 'labdefence');
        }
        return $errors;
    }
}
