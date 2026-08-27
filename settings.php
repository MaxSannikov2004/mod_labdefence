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
 * settings.php
 *
 * @package   mod_labdefence
 * @author    Andreas Hruska (andreas.hruska@tuwien.ac.at)
 * @author    Katarzyna Potocka (katarzyna.potocka@tuwien.ac.at)
 * @author    Thomas Niedermaier (thomas.niedermaier@gmail.com)
 * @author    Ivan Šakić
 * @copyright 2014 Academic Moodle Cooperation {@link http://www.academic-moodle-cooperation.org}
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

if ($ADMIN->fulltree) {
    require_once($CFG->dirroot . '/mod/labdefence/locallib.php');

    // Introductory explanation that all the settings are defaults for the add quiz form.
    $settings->add(new admin_setting_heading('labdefenceintro', '', get_string('configintro', 'labdefence')));

    // Maximumgrade.
    $settings->add(new admin_setting_configtext('labdefence/maximumgrade',
            get_string('maximumgrade'),
            get_string('configmaximumgrade', 'labdefence'), 0, PARAM_INT));

    // Restrict visible mentors for students by group membership.
    $settings->add(new admin_setting_configcheckbox(
        'labdefence/restrictmentorsbygroup',
        get_string('cfg_restrictmentorsbygroup', 'labdefence'),
        get_string('cfg_restrictmentorsbygroup_desc', 'labdefence'),
        0
    ));


    $legacyresourcecount = (int)get_config('labdefence', 'legacymeetingresourcescount');
    if ($legacyresourcecount > 0) {
        $settings->add(new admin_setting_heading(
            'labdefencelegacymeetingresources',
            get_string('cfg_legacymeetingresources', 'labdefence'),
            get_string('cfg_legacymeetingresources_desc', 'labdefence', $legacyresourcecount)
        ));
    }

    // Registration end after regsistration start.
    $abschoices = array();
    $abschoices['never'] = get_string('confignever', 'labdefence');
    $abschoices['+1 week'] = '1 ' . get_string('configweek', 'labdefence');
    $abschoices['+2 weeks'] = '2 ' . get_string('configweeks', 'labdefence');
    $abschoices['+3 weeks'] = '3 ' . get_string('configweeks', 'labdefence');
    $abschoices['+1 month'] = '1 ' . get_string('configmonth', 'labdefence');
    $abschoices['+2 month'] = '2 ' . get_string('configmonths', 'labdefence');
    $abschoices['+3 month'] = '3 ' . get_string('configmonths', 'labdefence');
    $abschoices['+4 month'] = '4 ' . get_string('configmonths', 'labdefence');
    $abschoices['+5 month'] = '5 ' . get_string('configmonths', 'labdefence');
    $abschoices['+6 month'] = '6 ' . get_string('configmonths', 'labdefence');
    $abschoices['+1 year'] = '1 ' . get_string('configyear', 'labdefence');

    $settings->add(
            new admin_setting_configselect('labdefence/absolutedeadline',
                    get_string('absolutedeadline', 'labdefence'),
                    get_string('configabsolutedeadline', 'labdefence'), 'never', $abschoices));

    // Relative registration deadline choices reused by activity defaults and the global override.
    $relchoices = array();
    $relchoices[60 * 1] = '1 ' . get_string('configminute', 'labdefence') . ' ' . get_string('configahead', 'labdefence');
    $relchoices[60 * 5] = '5 ' . get_string('configminutes', 'labdefence') . ' ' . get_string('configahead', 'labdefence');
    $relchoices[60 * 15] = '15 ' . get_string('configminutes', 'labdefence') . ' ' . get_string('configahead', 'labdefence');
    $relchoices[60 * 30] = '30 ' . get_string('configminutes', 'labdefence') . ' ' . get_string('configahead', 'labdefence');
    $relchoices[3600 * 1] = '1 ' . get_string('confighour', 'labdefence') . ' ' . get_string('configahead', 'labdefence');
    $relchoices[3600 * 2] = '2 ' . get_string('confighours', 'labdefence') . ' ' . get_string('configahead', 'labdefence');
    $relchoices[3600 * 3] = '3 ' . get_string('confighours', 'labdefence') . ' ' . get_string('configahead', 'labdefence');
    $relchoices[3600 * 6] = '6 ' . get_string('confighours', 'labdefence') . ' ' . get_string('configahead', 'labdefence');
    $relchoices[3600 * 12] = '12 ' . get_string('confighours', 'labdefence') . ' ' . get_string('configahead', 'labdefence');
    $relchoices[3600 * 18] = '18 ' . get_string('confighours', 'labdefence') . ' ' . get_string('configahead', 'labdefence');
    $relchoices[86400 * 1] = '1 ' . get_string('configday', 'labdefence') . ' ' . get_string('configahead', 'labdefence');
    $relchoices[86400 * 2] = '2 ' . get_string('configdays', 'labdefence') . ' ' . get_string('configahead', 'labdefence');

    $settings->add(
            new admin_setting_configselect('labdefence/relativedeadline',
                    get_string('relativedeadline', 'labdefence'),
                    get_string('configrelativedeadline', 'labdefence'), 86400, $relchoices));

    // Global forced registration deadline (0 = use labdefence instance setting).
    $forcedchoices = array(0 => get_string('cfg_forcedeadline_off', 'labdefence')) + $relchoices;
    $settings->add(
        new admin_setting_configselect(
            'labdefence/forcedeadline',
            get_string('cfg_forcedeadline', 'labdefence'),
            get_string('cfg_forcedeadline_desc', 'labdefence'),
            86400,
            $forcedchoices
        )
    );

    $yesno = array ('0' => get_string('no'), '1' => get_string('yes'));
    $settings->add(
            new admin_setting_configselect('labdefence/allowcreationofpasttimeslots',
                    get_string('allowcreationofpasttimeslots', 'labdefence'),
                    get_string('configallowcreationofpasttimeslots', 'labdefence'), 0, $yesno));

    // Show participant's identity in registration view
    $settings->add(new admin_setting_configcheckbox('labdefence/dontshowidentity', get_string('cfg_dontshowidentity', 'labdefence'),
        get_string('cfg_dontshowidentity_desc', 'labdefence'), 0));

    // Use moodle 4.x smaller content design.
    $settings->add(new admin_setting_configcheckbox('labdefence/limitedwidth', get_string('cfg_limitedwidth', 'labdefence'),
        get_string('cfg_limitedwidth_desc', 'labdefence'), 0));

    // Synchronize labdefence slots with Moodle group changes.
    $settings->add(new admin_setting_configcheckbox('labdefence/synchronizegroupmembers', get_string('synchronizegroupmembers', 'labdefence'),
        get_string('synchronizegroupmembers_help', 'labdefence'), 0));

    // Predefine locations for slots, make location mandatory.
    $settings->add(new admin_setting_heading('labdefencelocationsettings', '',
        get_string('locationsettings', 'labdefence')));

    $settings->add(
        new admin_setting_configcheckbox('labdefence/locationmandatory',
            get_string('locationmandatory', 'labdefence'), null, 0));

    $settings->add(new admin_setting_configtextarea('mod_labdefence/locations', get_string('configlocationslist', 'labdefence'),
            get_string('configlocationslist_desc', 'labdefence'), '', PARAM_TEXT, '60', '8'));


    // User profile fields for printing single slots.

    $selectableprofilefields = labdefence_printslotuserfields();

    // Allowed User profile fields for printing single slots.
    $settings->add(new admin_setting_heading('allowedprofilefieldsprint', '',
        get_string('allowedprofilefieldsprint', 'labdefence')));

    $settings->add(
        new admin_setting_configcheckbox('labdefence/enableprintslotuserfields',
            get_string('enableprintslotuserfields', 'labdefence'),
            get_string('enableprintslotuserfieldsdesc', 'labdefence'), 1));
    $settings->add(
        new admin_setting_configmultiselect('labdefence/allowedprofilefieldsprint',
           get_string('allowedprofilefieldsprint', 'labdefence'),
            get_string('allowedprofilefieldsprint2', 'labdefence'),
            array_keys($selectableprofilefields), $selectableprofilefields));


    $settings->add(new admin_setting_heading('labdefencesingleslotprintfields', '',
        get_string('defaultsingleslotprintfields', 'labdefence')));


    $selectableprofilefields = ['' => '--'] + $selectableprofilefields;

    for ($i = 0; $i <= LABDEFENCE_PRINTSLOTUSERFIELDS; $i++) {
        $settings->add(
            new admin_setting_configselect('labdefence/singleslotprintfield' . $i,
                $i + 1 . '. ' . get_string('singleslotprintfield', 'labdefence'),
                null, '', $selectableprofilefields));
    }

}
