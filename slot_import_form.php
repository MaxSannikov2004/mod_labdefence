<?php
// This file is part of mod_labdefence for Moodle.

/**
 * CSV slot import form.
 *
 * @package   mod_labdefence
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

require_once(dirname(__FILE__) . '/../../lib/formslib.php');

/**
 * Form for importing slots from CSV.
 */
class labdefence_slot_import_form extends moodleform {

    /** @var int Course module id. */
    private $cmid;

    /**
     * Define the form.
     */
    protected function definition() {
        $mform = $this->_form;
        $data = $this->_customdata;
        $this->cmid = (int)$data['id'];

        $mform->addElement('hidden', 'id', $this->cmid);
        $mform->setType('id', PARAM_INT);
        $mform->addElement('hidden', 'mode', isset($data['mode']) ? (int)$data['mode'] : 1);
        $mform->setType('mode', PARAM_INT);

        $mform->addElement('header', 'importheader', get_string('slotimport', 'labdefence'));
        $mform->addElement('static', 'formathelp', '', get_string('slotimport_help', 'labdefence'));

        $mform->addElement('filepicker', 'csvfile', get_string('slotimport_file', 'labdefence'), null,
            array('maxbytes' => 1048576, 'accepted_types' => array('.csv', '.txt')));
        $mform->addRule('csvfile', null, 'required');

        $mform->addElement('advcheckbox', 'previewonly', get_string('slotimport_previewonly', 'labdefence'));
        $mform->setType('previewonly', PARAM_BOOL);
        $mform->setDefault('previewonly', 1);

        $mform->addElement('text', 'defaulttitle', get_string('slotimport_defaulttitle', 'labdefence'), array('size' => 48));
        $mform->setType('defaulttitle', PARAM_TEXT);
        $mform->setDefault('defaulttitle', get_string('slotimport_defaulttitle_value', 'labdefence'));

        $mform->addElement('text', 'defaultmaxparticipants', get_string('slotimport_defaultmaxparticipants', 'labdefence'), array('size' => 4));
        $mform->setType('defaultmaxparticipants', PARAM_INT);
        $mform->setDefault('defaultmaxparticipants', 1);

        $mform->addElement('advcheckbox', 'skipexisting', get_string('slotimport_skipexisting', 'labdefence'));
        $mform->setType('skipexisting', PARAM_BOOL);
        $mform->setDefault('skipexisting', 1);

        $this->add_action_buttons(true, get_string('slotimport_submit', 'labdefence'));
    }

    /**
     * Validate form fields.
     *
     * @param array $data Submitted data.
     * @param array $files Submitted files.
     * @return array
     */
    public function validation($data, $files) {
        $errors = parent::validation($data, $files);
        if (!isset($data['defaultmaxparticipants']) || (int)$data['defaultmaxparticipants'] < 1) {
            $errors['defaultmaxparticipants'] = get_string('err_posint', 'labdefence');
        }
        return $errors;
    }
}
