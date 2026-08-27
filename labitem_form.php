<?php
// This file is part of Moodle - http://moodle.org/.

defined('MOODLE_INTERNAL') || die();

require_once($CFG->libdir . '/formslib.php');

/** Form for one Lab Defence grade definition. */
class labdefence_labitem_form extends moodleform {
    protected function definition() {
        $mform = $this->_form;
        $data = $this->_customdata;

        $mform->addElement('hidden', 'id', (int)$data['cmid']);
        $mform->setType('id', PARAM_INT);
        $mform->addElement('hidden', 'labitemid', (int)($data['labitemid'] ?? 0));
        $mform->setType('labitemid', PARAM_INT);

        $mform->addElement('text', 'shortname', get_string('labitemshortname', 'labdefence'), ['maxlength' => 100]);
        $mform->setType('shortname', PARAM_TEXT);
        $mform->addRule('shortname', null, 'required', null, 'client');
        $mform->addRule('shortname', get_string('maximumchars', '', 100), 'maxlength', 100, 'client');

        $mform->addElement('text', 'name', get_string('labitemname', 'labdefence'), ['maxlength' => 255, 'size' => 60]);
        $mform->setType('name', PARAM_TEXT);
        $mform->addRule('name', null, 'required', null, 'client');
        $mform->addRule('name', get_string('maximumchars', '', 255), 'maxlength', 255, 'client');

        $mform->addElement('text', 'grademax', get_string('labitemgrademax', 'labdefence'));
        $mform->setType('grademax', PARAM_FLOAT);
        $mform->addRule('grademax', null, 'required', null, 'client');
        $mform->addRule('grademax', null, 'numeric', null, 'client');

        $mform->addElement('autocomplete', 'assignmentcmids', get_string('labassignments', 'labdefence'),
            $data['assignments'] ?? [], ['multiple' => true, 'noselectionstring' => get_string('labassignmentnone', 'labdefence')]);
        $mform->setType('assignmentcmids', PARAM_INT);
        $mform->addHelpButton('assignmentcmids', 'labassignments', 'labdefence');

        $mform->addElement('select', 'reportreadiness', get_string('labreportreadiness', 'labdefence'), [
            0 => get_string('labreportreadinessnone', 'labdefence'),
            1 => get_string('labreportreadinesssubmitted', 'labdefence'),
            2 => get_string('labreportreadinessgraded', 'labdefence'),
        ]);
        $mform->setType('reportreadiness', PARAM_INT);
        $mform->setDefault('reportreadiness', 0);
        $mform->addHelpButton('reportreadiness', 'labreportreadiness', 'labdefence');

        $mform->addElement('text', 'sortorder', get_string('labitemsortorder', 'labdefence'));
        $mform->setType('sortorder', PARAM_INT);
        $mform->setDefault('sortorder', (int)($data['sortorder'] ?? 0));

        $mform->addElement('advcheckbox', 'enabled', get_string('labitemenabled', 'labdefence'), null, null, [0, 1]);
        $mform->setType('enabled', PARAM_INT);
        $mform->setDefault('enabled', 1);

        $this->add_action_buttons(true, get_string('savechanges'));
    }

    public function validation($data, $files) {
        $errors = parent::validation($data, $files);
        if (!isset($data['grademax']) || !is_numeric($data['grademax']) || (float)$data['grademax'] <= 0) {
            $errors['grademax'] = get_string('labgrademaxinvalid', 'labdefence');
        }
        $readiness = (int)($data['reportreadiness'] ?? 0);
        if (!in_array($readiness, [0, 1, 2], true)) {
            $errors['reportreadiness'] = get_string('labreportreadinessinvalid', 'labdefence');
        } else {
            $assignmentcmids = array_values(array_filter(array_map('intval', (array)($data['assignmentcmids'] ?? []))));
            if ($readiness > 0 && !$assignmentcmids) {
                $errors['assignmentcmids'] = get_string('labassignmentrequired', 'labdefence');
            } else if (count($assignmentcmids) > 1 && $readiness === 0) {
                $errors['reportreadiness'] = get_string('labvariantsreadinessrequired', 'labdefence');
            }
        }
        return $errors;
    }
}
