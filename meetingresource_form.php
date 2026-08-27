<?php
// This file is part of Moodle - http://moodle.org/.

defined('MOODLE_INTERNAL') || die();

require_once($CFG->libdir . '/formslib.php');

class labdefence_meetingresource_form extends moodleform {
    protected function definition() {
        $mform = $this->_form;
        $custom = $this->_customdata;
        $mform->addElement('hidden', 'id', (int)$custom['cmid']);
        $mform->setType('id', PARAM_INT);
        $mform->addElement('hidden', 'resourceid', (int)($custom['resourceid'] ?? 0));
        $mform->setType('resourceid', PARAM_INT);
        $mform->addElement('static', 'resourcehelp', '', get_string('meetingresourceformhint', 'labdefence'));
        $mform->addElement('text', 'name', get_string('meetingresourcename', 'labdefence'), [
            'placeholder' => get_string('meetingresourcenameplaceholder', 'labdefence'),
            'autocomplete' => 'off',
        ]);
        $mform->setType('name', PARAM_TEXT);
        $scopechoices = [
            'user' => get_string('meetingresourcescopeuser', 'labdefence'),
        ];
        if (!empty($custom['canmanageshared'])) {
            $scopechoices['course'] = get_string('meetingresourcescopecourse', 'labdefence');
            $scopechoices['labdefence'] = get_string('meetingresourcescopelabdefence', 'labdefence');
        }
        $mform->addElement('select', 'scope', get_string('meetingresourcescope', 'labdefence'), $scopechoices);
        $mform->addElement('select', 'resourcekind', get_string('meetingresourcekind', 'labdefence'), [
            '' => get_string('choosedots'),
            'room' => get_string('meetingresourcekindroom', 'labdefence'),
            'online' => get_string('meetingresourcekindonline', 'labdefence'),
        ]);
        $mform->setType('resourcekind', PARAM_ALPHA);
        $mform->addElement('text', 'locationtext', get_string('meetingresourceroomlabel', 'labdefence'), [
            'placeholder' => get_string('meetingresourceroomplaceholder', 'labdefence'),
            'autocomplete' => 'off',
        ]);
        $mform->setType('locationtext', PARAM_TEXT);
        $mform->hideIf('locationtext', 'resourcekind', 'neq', 'room');
        $mform->addElement('text', 'url', get_string('meetingresourceonlineurl', 'labdefence'), [
            'placeholder' => 'https://...',
            'inputmode' => 'url',
            'autocomplete' => 'off',
        ]);
        $mform->setType('url', PARAM_URL);
        $mform->hideIf('url', 'resourcekind', 'neq', 'online');
        $mform->addElement('advcheckbox', 'isdefault', get_string('meetingresourcedefault', 'labdefence'));
        $mform->addElement('advcheckbox', 'enabled', get_string('meetingresourceenabled', 'labdefence'));
        $mform->setDefault('enabled', 1);
        $this->add_action_buttons(true, get_string('savechanges'));
    }

    public function validation($data, $files) {
        $errors = parent::validation($data, $files);
        if (trim((string)($data['name'] ?? '')) === '') {
            $errors['name'] = get_string('meetingresourcenamerequired', 'labdefence');
        }
        $kind = (string)($data['resourcekind'] ?? '');
        if (!in_array($kind, ['room', 'online'], true)) {
            $errors['resourcekind'] = get_string('meetingresourceinvalid', 'labdefence');
        } else if ($kind === 'room' && trim((string)($data['locationtext'] ?? '')) === '') {
            $errors['locationtext'] = get_string('meetingresourceroomrequired', 'labdefence');
        } else if ($kind === 'online' && trim((string)($data['url'] ?? '')) === '') {
            $errors['url'] = get_string('meetingresourceonlineurlrequired', 'labdefence');
        }
        return $errors;
    }

}
