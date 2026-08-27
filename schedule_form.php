<?php
// This file is part of Moodle - http://moodle.org/.

defined('MOODLE_INTERNAL') || die();

require_once($CFG->libdir . '/formslib.php');

/** Accessible non-JS fallback for R23 Visual Schedule Builder. */
class labdefence_schedule_form extends moodleform {
    protected function definition() {
        $mform = $this->_form;
        $custom = $this->_customdata;

        $mform->addElement('hidden', 'id', (int)$custom['cmid']);
        $mform->setType('id', PARAM_INT);
        $mform->addElement('hidden', 'view', 'builder');
        $mform->setType('view', PARAM_ALPHA);
        $mform->addElement('hidden', 'requesttoken', $custom['requesttoken']);
        $mform->setType('requesttoken', PARAM_ALPHANUMEXT);
        $mform->addElement('hidden', 'previewid', (string)($custom['previewid'] ?? ''));
        $mform->setType('previewid', PARAM_ALPHANUMEXT);
        $mform->addElement('hidden', 'previewhash', (string)($custom['previewhash'] ?? ''));
        $mform->setType('previewhash', PARAM_ALPHANUMEXT);

        $mform->addElement('header', 'periodheader', get_string('scheduleperiodsettings', 'labdefence'));
        $mform->setExpanded('periodheader', true);
        $mform->addElement('select', 'schedulemode', get_string('schedulemode', 'labdefence'), [
            'single' => get_string('schedulemodesingle', 'labdefence'),
            'weekly' => get_string('schedulemodeweekly', 'labdefence'),
        ]);
        $mform->setType('schedulemode', PARAM_ALPHA);
        $mform->setDefault('schedulemode', 'weekly');
        $mform->addElement('text', 'periodfrom', get_string('scheduleperiodfrom', 'labdefence'), ['placeholder' => 'ДД.ММ.ГГГГ', 'inputmode' => 'numeric', 'autocomplete' => 'off']);
        $mform->setType('periodfrom', PARAM_TEXT);
        $mform->addRule('periodfrom', null, 'required', null, 'server');
        $mform->addElement('text', 'periodto', get_string('scheduleperiodto', 'labdefence'), ['placeholder' => 'ДД.ММ.ГГГГ', 'inputmode' => 'numeric', 'autocomplete' => 'off']);
        $mform->setType('periodto', PARAM_TEXT);
        $mform->addElement('static', 'periodmeaning', '', get_string('scheduleguidedperiodhint', 'labdefence'));

        $days = [];
        for ($day = 1; $day <= 7; $day++) {
            $days[$day] = get_string('scheduleweekday' . $day, 'labdefence');
        }
        $mform->addElement('select', 'weekdays', get_string('scheduleweekdays', 'labdefence'), $days,
            ['multiple' => 'multiple', 'size' => 7]);

        $mform->addElement('text', 'timefrom', get_string('scheduletimefrom', 'labdefence'), ['type' => 'time', 'step' => 300]);
        $mform->setType('timefrom', PARAM_TEXT);
        $mform->addRule('timefrom', null, 'required', null, 'server');
        $mform->hideIf('periodto', 'schedulemode', 'eq', 'single');
        $mform->hideIf('weekdays', 'schedulemode', 'eq', 'single');

        $mform->addElement('text', 'timeto', get_string('scheduletimeto', 'labdefence'), ['type' => 'time', 'step' => 300]);
        $mform->setType('timeto', PARAM_TEXT);
        $mform->addRule('timeto', null, 'required', null, 'server');

        $mform->addElement('header', 'slotheader', get_string('scheduleslotsettings', 'labdefence'));
        $mform->setExpanded('slotheader', true);
        $mform->addElement('text', 'durationminutes', get_string('scheduledurationminutes', 'labdefence'));
        $mform->setType('durationminutes', PARAM_INT);
        $mform->setDefault('durationminutes', 15);
        $mform->addElement('text', 'gapminutes', get_string('schedulegapminutes', 'labdefence'));
        $mform->setType('gapminutes', PARAM_INT);
        $mform->setDefault('gapminutes', 0);

        $mform->addElement('autocomplete', 'trainerids', get_string('scheduletrainers', 'labdefence'),
            $custom['trainers'], ['multiple' => true]);
        $mform->addRule('trainerids', null, 'required', null, 'server');
        $mform->addElement('static', 'trainerhelp', '', get_string('scheduleguidedtrainerhint', 'labdefence'));
        if (!empty($custom['labdefencemode'])) {
            // Lab Defence uses concrete teacher lanes. Keep the backend field for the
            // proven preview contract, but do not expose the legacy pooled mode.
            $mform->addElement('hidden', 'parallelmode', 'pertrainer');
            $mform->setType('parallelmode', PARAM_ALPHA);
        } else {
            $mform->addElement('select', 'parallelmode', get_string('scheduleparallelmode', 'labdefence'), [
                'pertrainer' => get_string('scheduleparallelpertrainer', 'labdefence'),
                'pooled' => get_string('scheduleparallelpooled', 'labdefence'),
            ]);
            $mform->setDefault('parallelmode', 'pertrainer');
        }

        $mform->addElement('text', 'maxparticipants', get_string('schedulecapacity', 'labdefence'));
        $mform->setType('maxparticipants', PARAM_INT);
        $mform->setDefault('maxparticipants', 1);

        $hasmeetingchoice = empty($custom['labdefencemode']) || count((array)$custom['resources']) > 1;
        if ($hasmeetingchoice) {
            $mform->addElement('header', 'meetingheader', get_string('schedulemeetingsettings', 'labdefence'));
            $mform->setExpanded('meetingheader', true);
            $mform->addElement('select', 'meetingresourceid', get_string('schedulemeetingresource', 'labdefence'),
                $custom['resources']);
            $mform->setType('meetingresourceid', PARAM_INT);
            $mform->addElement('text', 'location', get_string('schedulemanualroom', 'labdefence'));
            $mform->setType('location', PARAM_TEXT);
            if (empty($custom['labdefencemode'])) {
                $mform->addElement('text', 'locationlink', get_string('locationlink', 'labdefence'));
                $mform->setType('locationlink', PARAM_URL);
            } else {
                // Lab Defence online locations must be reusable KonturTalk resources.
                // Keep a hidden empty compatibility field for the existing payload contract.
                $mform->addElement('hidden', 'locationlink', '');
                $mform->setType('locationlink', PARAM_URL);
                $mform->addElement('static', 'lablocationpolicy', '', get_string('schedulelablocationpolicy', 'labdefence'));
            }
        } else {
            // When no reusable room/KonturTalk resource is configured, there is no
            // meaningful choice to make. Keep the backend contract, but do not show a
            // redundant "Where" step containing only "Automatic".
            $mform->addElement('hidden', 'meetingresourceid', 0);
            $mform->setType('meetingresourceid', PARAM_INT);
            $mform->addElement('hidden', 'location', '');
            $mform->setType('location', PARAM_TEXT);
            $mform->addElement('hidden', 'locationlink', '');
            $mform->setType('locationlink', PARAM_URL);
        }
        $mform->addElement('header', 'advancedheader', get_string('scheduleadvancedsettings', 'labdefence'));
        $mform->setExpanded('advancedheader', false);
        $mform->addElement('text', 'batchname', get_string('schedulebatchname', 'labdefence'));
        $mform->setType('batchname', PARAM_TEXT);
        $mform->addElement('text', 'availablefromdays', get_string('scheduleavailablefromdays', 'labdefence'));
        $mform->setType('availablefromdays', PARAM_INT);
        $mform->setDefault('availablefromdays', 0);
        $mform->addHelpButton('availablefromdays', 'scheduleavailablefromdays', 'labdefence');
        $mform->addElement('text', 'excludedates', get_string('scheduleexcludedates', 'labdefence'));
        $mform->setType('excludedates', PARAM_TEXT);
        $mform->addHelpButton('excludedates', 'scheduleexcludedates', 'labdefence');

        $mform->addElement('advcheckbox', 'visible', get_string('visible', 'labdefence'));
        $mform->setDefault('visible', 1);
        $mform->addElement('select', 'visibility', get_string('scheduleparticipantvisibility', 'labdefence'), [
            0 => get_string('visibility_all', 'labdefence'),
            1 => get_string('visibility_anonymous', 'labdefence'),
            2 => get_string('visibility_slot', 'labdefence'),
        ]);
        $mform->setType('visibility', PARAM_INT);
        $mform->setDefault('visibility', (int)($custom['defaultvisibility'] ?? 2));
        $mform->addHelpButton('visibility', 'scheduleparticipantvisibility', 'labdefence');
        $mform->addElement('textarea', 'comments', get_string('comments', 'labdefence'), ['rows' => 2, 'cols' => 60]);
        $mform->setType('comments', PARAM_TEXT);

        // Close the collapsed Advanced section before the primary actions. In Moodle
        // QuickForm a new header starts a new section; without this the Preview/Create
        // buttons are hidden whenever "Advanced" is collapsed.
        $mform->addElement('header', 'reviewheader', get_string('scheduleguidedreviewtitle', 'labdefence'));
        $mform->setExpanded('reviewheader', true);

        $buttons = [];
        $buttons[] = $mform->createElement('submit', 'preview', get_string('schedulepreview', 'labdefence'));
        $createattrs = !empty($custom['previewready']) ? [] : ['disabled' => 'disabled'];
        $buttons[] = $mform->createElement('submit', 'createschedule', get_string('schedulecreate', 'labdefence'), $createattrs);
        $mform->addGroup($buttons, 'actions', '', [' '], false);
    }

    public function validation($data, $files) {
        $errors = parent::validation($data, $files);
        $mode = (string)($data['schedulemode'] ?? 'weekly');
        if (!in_array($mode, ['single', 'weekly'], true)) {
            $errors['schedulemode'] = get_string('invaliddata');
        }
        if ($mode === 'weekly') {
            if (trim((string)($data['periodto'] ?? '')) === '') {
                $errors['periodto'] = get_string('required');
            }
            if (empty($data['weekdays'])) {
                $errors['weekdays'] = get_string('required');
            }
        }

        if ((int)($data['durationminutes'] ?? 0) < 1) {
            $errors['durationminutes'] = get_string('scheduledurationinvalid', 'labdefence');
        }
        if ((int)($data['gapminutes'] ?? 0) < 0) {
            $errors['gapminutes'] = get_string('scheduledurationinvalid', 'labdefence');
        }
        if ((int)($data['maxparticipants'] ?? 0) < 1) {
            $errors['maxparticipants'] = get_string('schedulecapacityinvalid', 'labdefence');
        }
        if ((int)($data['availablefromdays'] ?? 0) < 0) {
            $errors['availablefromdays'] = get_string('schedulenonnegative', 'labdefence');
        }
        if (!in_array((int)($data['visibility'] ?? -1), [0, 1, 2], true)) {
            $errors['visibility'] = get_string('schedulevisibilityinvalid', 'labdefence');
        }
        return $errors;
    }
}
