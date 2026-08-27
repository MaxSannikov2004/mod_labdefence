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
 * db/access.php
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

$capabilities = array(
    'mod/labdefence:addinstance' => array('captype' => 'write',
        'contextlevel' => CONTEXT_MODULE,
        'archetypes' => array('editingteacher' => CAP_ALLOW,
            'manager' => CAP_ALLOW)),
    'mod/labdefence:register' => array('captype' => 'write',
        'contextlevel' => CONTEXT_MODULE,
        'archetypes' => array('student' => CAP_ALLOW)),
    'mod/labdefence:unregister' => array('captype' => 'write',
        'contextlevel' => CONTEXT_MODULE,
        'archetypes' => array('student' => CAP_ALLOW)),
    'mod/labdefence:comment' => array('captype' => 'write',
        'contextlevel' => CONTEXT_MODULE,
        'archetypes' => array('student' => CAP_ALLOW)),
    'mod/labdefence:viewallslots' => array('captype' => 'read',
        'contextlevel' => CONTEXT_MODULE,
        'archetypes' => array('teacher' => CAP_ALLOW,
            'editingteacher' => CAP_ALLOW,
            'manager' => CAP_ALLOW)),
    'mod/labdefence:viewmyslots' => array('captype' => 'read',
        'contextlevel' => CONTEXT_MODULE,
        'archetypes' => array('teacher' => CAP_ALLOW,
            'editingteacher' => CAP_ALLOW,
            'manager' => CAP_ALLOW)),
    'mod/labdefence:viewregistrations' => array('captype' => 'read',
        'contextlevel' => CONTEXT_MODULE,
        'archetypes' => array('teacher' => CAP_ALLOW,
            'editingteacher' => CAP_ALLOW,
            'manager' => CAP_ALLOW)),
    'mod/labdefence:viewstudentview' => array('captype' => 'read',
        'contextlevel' => CONTEXT_MODULE,
        'archetypes' => array('student' => CAP_ALLOW,
            'teacher' => CAP_ALLOW,
            'editingteacher' => CAP_ALLOW,
            'manager' => CAP_ALLOW)),
    'mod/labdefence:managelabitems' => array('captype' => 'write',
        'contextlevel' => CONTEXT_MODULE,
        'archetypes' => array('editingteacher' => CAP_ALLOW,
            'manager' => CAP_ALLOW)),
    'mod/labdefence:manageschedule' => array('captype' => 'write',
        'contextlevel' => CONTEXT_MODULE,
        'archetypes' => array('teacher' => CAP_ALLOW,
            'editingteacher' => CAP_ALLOW,
            'manager' => CAP_ALLOW)),
    'mod/labdefence:managemeetingresources' => array('captype' => 'write',
        'contextlevel' => CONTEXT_MODULE,
        'archetypes' => array('teacher' => CAP_ALLOW,
            'editingteacher' => CAP_ALLOW,
            'manager' => CAP_ALLOW)),
    'mod/labdefence:bulkeditslots' => array('captype' => 'write',
        'contextlevel' => CONTEXT_MODULE,
        'archetypes' => array('editingteacher' => CAP_ALLOW,
            'manager' => CAP_ALLOW)),
    'mod/labdefence:viewalltrainerlanes' => array('captype' => 'read',
        'contextlevel' => CONTEXT_MODULE,
        'archetypes' => array('editingteacher' => CAP_ALLOW,
            'manager' => CAP_ALLOW)),
    'mod/labdefence:addslots' => array('captype' => 'write',
        'contextlevel' => CONTEXT_MODULE,
        'archetypes' => array('teacher' => CAP_ALLOW,
            'editingteacher' => CAP_ALLOW,
            'manager' => CAP_ALLOW)),
    'mod/labdefence:leadslots' => array('captype' => 'read',
        'contextlevel' => CONTEXT_MODULE,
        'archetypes' => array('teacher' => CAP_ALLOW,
            'editingteacher' => CAP_ALLOW),
        'clonepermissionsfrom' => 'mod/labdefence:addslots'),
    'mod/labdefence:editslots' => array('captype' => 'write',
        'contextlevel' => CONTEXT_MODULE,
        'archetypes' => array('teacher' => CAP_ALLOW,
            'editingteacher' => CAP_ALLOW,
            'manager' => CAP_ALLOW)),
    'mod/labdefence:evalslots' => array('captype' => 'write',
        'contextlevel' => CONTEXT_MODULE,
        'archetypes' => array('teacher' => CAP_ALLOW,
            'editingteacher' => CAP_ALLOW,
            'manager' => CAP_ALLOW)),
    'mod/labdefence:deleteslots' => array('captype' => 'write',
        'contextlevel' => CONTEXT_MODULE,
        'archetypes' => array('teacher' => CAP_ALLOW,
            'editingteacher' => CAP_ALLOW,
            'manager' => CAP_ALLOW)),
    'mod/labdefence:deleteappointments' => array('captype' => 'write',
        'contextlevel' => CONTEXT_MODULE,
        'archetypes' => array('teacher' => CAP_ALLOW,
            'editingteacher' => CAP_ALLOW,
            'manager' => CAP_ALLOW)),
    'mod/labdefence:assignslots' => array('captype' => 'write',
        'contextlevel' => CONTEXT_MODULE,
        'archetypes' => array('teacher' => CAP_ALLOW,
            'editingteacher' => CAP_ALLOW,
            'manager' => CAP_ALLOW)),
    'mod/labdefence:printslots' => array('captype' => 'write',
        'contextlevel' => CONTEXT_MODULE,
        'archetypes' => array('teacher' => CAP_ALLOW,
            'editingteacher' => CAP_ALLOW,
            'manager' => CAP_ALLOW)),
);
