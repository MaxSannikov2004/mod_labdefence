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
 * mod_form.php
 *
 * @package   mod_labdefence
 * @author    Andreas Hruska (andreas.hruska@tuwien.ac.at)
 * @author    Katarzyna Potocka (katarzyna.potocka@tuwien.ac.at)
 * @author    Andreas Windbichler
 * @author    Ivan Šakić
 * @copyright 2014 Academic Moodle Cooperation {@link http://www.academic-moodle-cooperation.org}
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

require_once($CFG->dirroot . '/course/moodleform_mod.php');
require_once(dirname(__FILE__) . '/locallib.php');
use core_grades\component_gradeitems;

class mod_labdefence_mod_form extends moodleform_mod {

    public function definition_after_data() {
        global $PAGE;

        $activateduedatecheckbox = false;
        if (empty($this->_instance)) {
            $labdefenceconfig = get_config('labdefence');
            $activateduedatecheckbox = (($labdefenceconfig->absolutedeadline ?? '') !== 'never');
        }

        $params = new \stdClass();
        $params->activatecheckbox = $activateduedatecheckbox;
        $PAGE->requires->js_call_amd('mod_labdefence/modform', 'init', array($params));

        // Rendering the edit form must be side-effect free. Any group synchronisation
        // caused by a mode change is performed only after a successful update_instance().
        parent::definition_after_data();
    }

    public function definition() {
        global $PAGE, $CFG, $DB;

        $labdefenceconfig = get_config('labdefence');
        $mform = &$this->_form;

        // Header.
        $mform->addElement('header', 'general', get_string('general', 'form'));

        // Name.
        $mform->addElement('text', 'name', get_string('labdefencename', 'labdefence'), array('size' => '64'));
        if (!empty($CFG->formatstringstriptags)) {
            $mform->setType('name', PARAM_TEXT);
        } else {
            $mform->setType('name', PARAM_CLEAN);
        }
        $mform->addRule('name', null, 'required', null, 'client');
        $mform->addRule('name', get_string('maximumchars', '', 255), 'maxlength', 255, 'client');

        // Intro.
        $this->standard_intro_elements();

        // Header reg dates.
        $mform->addElement('header', 'availability', get_string('availability', 'labdefence'));

        // Registration dates.
        $mform->addElement(
            'date_time_selector', 'allowregistrationsfromdate', get_string('allowsubmissionsfromdate', 'labdefence'),
            array('optional' => true)
        );
        $mform->setDefault('allowregistrationsfromdate', mktime(0, 0, 0, date('m'), date('d'), date('y')));
        $mform->setType('allowregistrationsfromdate', PARAM_INT);
        $mform->addHelpButton('allowregistrationsfromdate', 'allowsubmissionsfromdate', 'labdefence');
        $mform->addElement(
            'date_time_selector', 'duedate', get_string('absolutedeadline', 'labdefence'),
            array('optional' => true)
        );
        $mform->setDefault('duedate', mktime(0, 0, 0, date('m'), date('d'), date('y') + 1) - (5 * 60));
        $mform->setType('duedate', PARAM_INT);
        $mform->addHelpButton('duedate', 'absolutedeadline', 'labdefence');
        if (isset($labdefenceconfig->absolutedeadline) && $labdefenceconfig->absolutedeadline != 'never') {
            $absdefault = strtotime($labdefenceconfig->absolutedeadline);
            $mform->setDefault('duedate', $absdefault);
        }

        // Show description.
        $mform->addElement('advcheckbox', 'alwaysshowdescription', get_string('alwaysshowdescription', 'labdefence'), '');
        $mform->addHelpButton('alwaysshowdescription', 'alwaysshowdescription', 'labdefence');
        $mform->setDefault('alwaysshowdescription', 1);
        $mform->disabledif ('alwaysshowdescription', 'allowregistrationsfromdate[enabled]', 'notchecked');

        $mform->setExpanded('availability');

        // Header labdefence settings.
        $mform->addElement('header', 'labdefencecommon', get_string('labdefencecommon', 'labdefence'));

        // Lab Defence is a standalone activity. Legacy Organizer compatibility fields
        // remain internal only and are always normalised to their Lab Defence values.
        $mform->addElement('hidden', 'labdefencemode', 1);
        $mform->setType('labdefencemode', PARAM_INT);
        $mform->addElement('hidden', 'labdefencemaxactive', 1);
        $mform->setType('labdefencemaxactive', PARAM_INT);
        $mform->addElement('hidden', 'userslotsmin', 0);
        $mform->setType('userslotsmin', PARAM_INT);
        $mform->addElement('hidden', 'userslotsmax', 0);
        $mform->setType('userslotsmax', PARAM_INT);
        $mform->addElement('hidden', 'queue', 0);
        $mform->setType('queue', PARAM_INT);
        $mform->addElement('hidden', 'gradeaggregationmethod', 0);
        $mform->setType('gradeaggregationmethod', PARAM_INT);

        $mform->addElement('select', 'labdefenceteacherpolicy',
            get_string('labdefenceteacherpolicy', 'labdefence'), [
                LABDEFENCE_LAB_TEACHERS_ALL => get_string('labdefenceteacherpolicyall', 'labdefence'),
                LABDEFENCE_LAB_TEACHERS_GROUP => get_string('labdefenceteacherpolicygroup', 'labdefence'),
            ]);
        $mform->setType('labdefenceteacherpolicy', PARAM_INT);
        $mform->setDefault('labdefenceteacherpolicy', LABDEFENCE_LAB_TEACHERS_ALL);
        $mform->addHelpButton('labdefenceteacherpolicy', 'labdefenceteacherpolicy', 'labdefence');

        // Allowed bookings per user/group and day.
        $mform->addElement('text', 'userslotsdailymax', get_string('userslotsdailymax', 'labdefence'),
            array('size' => '2', 'class' => 'text-center'));
        $mform->setType('userslotsdailymax', PARAM_INT);
        $mform->addHelpButton('userslotsdailymax', 'userslotsdailymax', 'labdefence');
        $mform->setDefault('userslotsdailymax', 0);
        $mform->addRule('userslotsdailymax', null, 'numeric', null, 'client');
        $mform->addRule('userslotsdailymax', get_string('maximumchars', '', 2), 'maxlength', 2, 'client');

        // Relative Deadline.
        $mform->addElement('duration', 'relativedeadline', get_string('relativedeadline', 'labdefence'));
        $mform->setType('relativedeadline', PARAM_INT);
        if (isset($labdefenceconfig->relativedeadline)) {
            $mform->setDefault('relativedeadline', $labdefenceconfig->relativedeadline);
        }
        $mform->addHelpButton('relativedeadline', 'relativedeadline', 'labdefence');

        // Grouplabdefence.
        $mform->addElement('select', 'isgrouplabdefence', get_string('isgrouplabdefence', 'labdefence'), $this->_get_groupmodes());
        $mform->setDefault('isgrouplabdefence', 0);
        $mform->addHelpButton('isgrouplabdefence', 'isgrouplabdefence', 'labdefence');
        // Include trainers.
        $mform->addElement(
                'advcheckbox', 'includetraineringroups', get_string('includetraineringroups', 'labdefence'), '',
                null, array(0, 1)
        );
        $mform->addHelpButton('includetraineringroups', 'includetraineringroups', 'labdefence');
        $mform->setType('includetraineringroups', PARAM_INT);
        $mform->setDefault('includetraineringroups', 0);
        $mform->disabledif ('includetraineringroups', 'isgrouplabdefence', 'eq', 0);
        $mform->disabledif ('includetraineringroups', 'isgrouplabdefence', 'eq', 1);

        // Synchronize Moodle group members.
        $mform->addElement(
            'advcheckbox', 'synchronizegroupmembers', get_string('synchronizegroupmembers', 'labdefence'), null,
            null, array(0, 1)
        );
        $mform->addHelpButton('synchronizegroupmembers', 'synchronizegroupmembers', 'labdefence');
        $mform->setType('synchronizegroupmembers', PARAM_INT);
        $mform->setDefault('synchronizegroupmembers', $labdefenceconfig->synchronizegroupmembers ?? 0);
        $mform->disabledif ('synchronizegroupmembers', 'isgrouplabdefence', 'neq', 1);

        // Member visibility.
        $mform->addElement('select', 'visibility', get_string('visibility', 'labdefence'), $this->_get_visibilities());
        $mform->setType('visibility', PARAM_INT);
        $mform->setDefault('visibility', LABDEFENCE_VISIBILITY_SLOT);
        $mform->addHelpButton('visibility', 'visibility', 'labdefence');


        // Hidecalendar.
        $mform->addElement(
                'advcheckbox', 'hidecalendar', get_string('hidecalendar', 'labdefence'), null, null, array(0, 1)
        );
        $mform->setType('hidecalendar', PARAM_INT);
        $mform->setDefault('hidecalendar', 1);
        $mform->addHelpButton('hidecalendar', 'hidecalendar', 'labdefence');

        // Calendar events.
        $mform->addElement(
                'advcheckbox', 'nocalendareventslotcreation',
                get_string('nocalendareventslotcreation', 'labdefence'), null, null, array(0, 1)
        );
        $mform->setType('nocalendareventslotcreation', PARAM_INT);
        $mform->setDefault('nocalendareventslotcreation', 1);
        $mform->addHelpButton('nocalendareventslotcreation', 'nocalendareventslotcreation', 'labdefence');
        if ($this->_instance) {
            $mform->disabledIf('nocalendareventslotcreation', 'sesskey', 'neq', '');
        }

        // Grading.
        $this->standard_grading_coursemodule_elements();
        $itemnumber = 0;
        $component = "mod_labdefence";
        $gradefieldname = component_gradeitems::get_field_name_for_itemnumber($component, $itemnumber, 'grade');
        if (isset($labdefenceconfig->maximumgrade) && $mform->elementExists($gradefieldname)) {
            $mform->setDefault($gradefieldname, $labdefenceconfig->maximumgrade);
        }

        // Print slot userfields.
        // Header.
        $mform->addElement('header', 'printslotuserfields', get_string('singleslotprintfields', 'labdefence'));
        $mform->addHelpButton('printslotuserfields', 'singleslotprintfields', 'labdefence');

        // Select print slot userfields.
        $selectableprofilefields = labdefence_printslotuserfields();
        $allowedprofilefields = labdefence_get_allowed_printslotuserfields();
        $allowslotprofilefieldchange = isset($labdefenceconfig->enableprintslotuserfields) && $labdefenceconfig->enableprintslotuserfields;
        $selectableprofilefields = ['' => '--'] + $selectableprofilefields;
        for ($i = 0; $i <= LABDEFENCE_PRINTSLOTUSERFIELDS; $i++) {
            $fieldname = 'singleslotprintfield' . $i;
            $fieldlabel = $i + 1 . '. ' . get_string('singleslotprintfield', 'labdefence');
            if (isset($labdefenceconfig->{'singleslotprintfield' . $i})) {
                $default = $labdefenceconfig->{'singleslotprintfield' . $i};
            } else {
                $default = "";
            }
            if ($allowslotprofilefieldchange) {
                $mform->addElement('select', $fieldname, $fieldlabel, $allowedprofilefields);
                $mform->setType($fieldname, PARAM_TEXT);
                $mform->setDefault($fieldname, $default);
            } else {
                $mform->addElement('static', $fieldname . 'static', $fieldlabel, $selectableprofilefields[$default]);
            }
        }
        if ($allowslotprofilefieldchange) {
            $mform->addHelpButton('singleslotprintfield0', 'singleslotprintfield0', 'labdefence');
        }

        // Standard course module fields.
        $this->standard_coursemodule_elements();

        // Action buttons.
        $this->add_action_buttons();


        // Insert grouping-ID warning.
        $warning = $mform->createElement(
            'static', '', '',
            '<span id="groupingid_warning">' . get_string('warning_groupingid', 'labdefence') . '</span>'
        );
        $mform->insertElementBefore($warning, 'groupingid');

        // Add warning popup/noscript tag, if grades are changed by user.
        $hasgrade = false;
        if (!empty($this->_instance)) {
            $hasgrade = $DB->record_exists_sql(
                'SELECT *
                    FROM {labdefence_slots} slots
                    JOIN {labdefence_slot_appointments} apps
                    ON slots.id = apps.slotid
                    WHERE slots.labdefenceid=? and NOT grade IS NULL',
                array($this->_instance)
            );
        }
        if ($mform->elementExists('grade') && $hasgrade) {
            $param = new \stdClass();
            $param->changegradewarning = get_string('changegradewarning', 'labdefence');
            $PAGE->requires->js_call_amd('mod_labdefence/modform', 'init_gradechange', array($param));
            // Add noscript tag in case.
            $noscriptwarning = $mform->createElement(
                'static',
                'warning',
                null,
                html_writer::tag(
                    'noscript',
                    get_string('changegradewarning', 'mod_labdefence')
                )
            );
            $mform->insertElementBefore($noscriptwarning, 'grade');
        }

        $mform->setExpanded('labdefencecommon');
        $mform->setExpanded('modstandardelshdr');

    }

    public function validation($data, $files) {
        global $DB;

        $errors = parent::validation($data, $files);

        if ($data['allowregistrationsfromdate'] && $data['duedate']) {
            if ($data['allowregistrationsfromdate'] > $data['duedate']) {
                $errors['duedate'] = get_string('duedateerror', 'labdefence');
            }
        }

        if ($data['isgrouplabdefence'] == 1 && $data['groupmode'] == 0) {
            $errors['groupmode'] = get_string('warninggroupmode', 'labdefence');
        } else if ($data['isgrouplabdefence'] == 1 && $data['groupingid'] == 0) {
            $errors['isgrouplabdefence'] = get_string('invalidgrouping', 'labdefence');
        }

        if ($data['groupmode'] != 0 && $data['groupingid'] == 0) {
            $errormsg = get_string('invalidgrouping', 'labdefence');
            $errors['groupingid'] = $errormsg;
        } else if ($data['groupmode'] != 0 && $data['groupingid'] != 0) {
            $errormsg = '';
            $error = false;
            $memberships = $this->_get_memberships($data['course'], $data['groupingid']);
            foreach ($memberships as $userid => $groups) {
                if (count($groups) > 1) {
                    if (!has_capability("mod/labdefence:editslots", context_module::instance($data['coursemodule']),
                        $userid)) {
                        $error = true;
                        $a = new stdClass();
                        $user = $DB->get_record('user', array('id' => $userid));
                        $a->username = fullname($user);
                        $identity = $DB->get_field_select('user', 'idnumber', "id = {$userid}");
                        $a->idnumber = $identity != "" ? "({$identity})" : "";
                        $grouplist = "";
                        $first = true;
                        foreach ($groups as $group) {
                            if ($first) {
                                $grouplist .= "$group->name";
                                $first = false;
                            } else {
                                $grouplist .= ", $group->name";
                            }
                        }
                        $a->groups = $grouplist;
                        $errormsg .= get_string('multimemberspecific', 'labdefence', $a) . "<br />";
                    }
                }
            }

            if ($error) {
                $errors['groupingid'] = $errormsg . get_string('multimember', 'labdefence');
            }
        }

        if (!in_array((int)($data['labdefenceteacherpolicy'] ?? -1),
                [LABDEFENCE_LAB_TEACHERS_ALL, LABDEFENCE_LAB_TEACHERS_GROUP], true)) {
            $errors['labdefenceteacherpolicy'] = get_string('invaliddata', 'error');
        }

        return $errors;
    }

    private function _get_memberships($courseid, $groupingid) {

        $groups = groups_get_all_groups($courseid, 0, $groupingid, 'g.*', true);
        $memberships = array();
        foreach ($groups as $group) {
            foreach ($group->members as $member) {
                if (!isset($memberships[$member])) {
                    $memberships[$member] = array($group);
                } else {
                    $memberships[$member][] = $group;
                }
            }
        }

        return $memberships;
    }

    private function _get_visibilities() {

        $visibilities = array();
        $visibilities[LABDEFENCE_VISIBILITY_ALL] = get_string('visibility_all', 'labdefence');
        $visibilities[LABDEFENCE_VISIBILITY_ANONYMOUS] = get_string('visibility_anonymous', 'labdefence');
        $visibilities[LABDEFENCE_VISIBILITY_SLOT] = get_string('visibility_slot', 'labdefence');

        return $visibilities;
    }

    private function _get_groupmodes() {

        $groupmodes = array();
        $groupmodes[LABDEFENCE_GROUPMODE_NOGROUPS] = get_string('groupmodenogroups', 'labdefence');
        $groupmodes[LABDEFENCE_GROUPMODE_EXISTINGGROUPS] = get_string('groupmodeexistingcoursegroups', 'labdefence');
        $groupmodes[LABDEFENCE_GROUPMODE_NEWGROUPSLOT] = get_string('groupmodeslotgroups', 'labdefence');
        $groupmodes[LABDEFENCE_GROUPMODE_NEWGROUPBOOKING] = get_string('groupmodeslotgroupsappointment', 'labdefence');

        return $groupmodes;
    }

}
