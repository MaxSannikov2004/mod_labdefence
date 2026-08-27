<?php
// This file is part of mod_labdefence for Moodle - http://moodle.org/
//
// It is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.

/**
 * Shared Lab Defence view constants.
 *
 * Keep these definitions outside view.php because secondary controllers
 * (schedule.php, slot_import.php, etc.) are valid entry points themselves.
 *
 * @package mod_labdefence
 */

defined('MOODLE_INTERNAL') || die();

defined('LABDEFENCE_TAB_APPOINTMENTS_VIEW') || define('LABDEFENCE_TAB_APPOINTMENTS_VIEW', 1);
defined('LABDEFENCE_TAB_STUDENT_VIEW') || define('LABDEFENCE_TAB_STUDENT_VIEW', 2);
defined('LABDEFENCE_TAB_REGISTRATION_STATUS_VIEW') || define('LABDEFENCE_TAB_REGISTRATION_STATUS_VIEW', 3);
defined('LABDEFENCE_ASSIGNMENT_VIEW') || define('LABDEFENCE_ASSIGNMENT_VIEW', 4);

// Lab Defence teacher eligibility policy.
defined('LABDEFENCE_LAB_TEACHERS_ALL') || define('LABDEFENCE_LAB_TEACHERS_ALL', 0);
defined('LABDEFENCE_LAB_TEACHERS_GROUP') || define('LABDEFENCE_LAB_TEACHERS_GROUP', 1);
