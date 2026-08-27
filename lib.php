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
 * lib.php
 *
 * @package   mod_labdefence
 * @author    Andreas Hruska (andreas.hruska@tuwien.ac.at)
 * @author    Katarzyna Potocka (katarzyna.potocka@tuwien.ac.at)
 * @author    Thomas Niedermaier (thomas.niedermaier@meduniwien.ac.at)
 * @author    Andreas Windbichler
 * @author    Ivan Šakić
 * @copyright 2014 Academic Moodle Cooperation {@link http://www.academic-moodle-cooperation.org}
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

define('LABDEFENCE_DELETE_EVENTS', 1);

define('LABDEFENCE_VISIBILITY_ALL', 0);
define('LABDEFENCE_VISIBILITY_ANONYMOUS', 1);
define('LABDEFENCE_VISIBILITY_SLOT', 2);

define('LABDEFENCE_GROUPMODE_NOGROUPS', 0);
define('LABDEFENCE_GROUPMODE_EXISTINGGROUPS', 1);
define('LABDEFENCE_GROUPMODE_NEWGROUPSLOT', 2);
define('LABDEFENCE_GROUPMODE_NEWGROUPBOOKING', 3);

defined('LABDEFENCE_LAB_TEACHERS_ALL') || define('LABDEFENCE_LAB_TEACHERS_ALL', 0);
defined('LABDEFENCE_LAB_TEACHERS_GROUP') || define('LABDEFENCE_LAB_TEACHERS_GROUP', 1);

define('LABDEFENCE_CALENDAR_EVENTTYPE_APPOINTMENT', 'Appointment');
define('LABDEFENCE_CALENDAR_EVENTTYPE_SLOT', 'Slot');
define('LABDEFENCE_CALENDAR_EVENTTYPE_INSTANCE', 'Instance');

define('LABDEFENCE_EIGHTDAYS', 691200);
define('LABDEFENCE_PRINTSLOTUSERFIELDS', 9);

define('LABDEFENCE_USERSLOTS_MIN_NOT_REACHED', 0);
define('LABDEFENCE_USERSLOTS_MIN_REACHED', 1);
define('LABDEFENCE_USERSLOTS_MAX_REACHED', 2);

define('LABDEFENCE_GRADEAGGREGATIONMETHOD_AVERAGE', 1);
define('LABDEFENCE_GRADEAGGREGATIONMETHOD_SUM', 2);
define('LABDEFENCE_GRADEAGGREGATIONMETHOD_BEST', 3);
define('LABDEFENCE_GRADEAGGREGATIONMETHOD_WORST', 4);

require_once(dirname(__FILE__) . '/slotlib.php');


/**
 * Delete Moodle calendar events through the Calendar API.
 *
 * Direct writes to {event} bypass calendar observers and caches. Runtime code in
 * Lab Defence uses this helper instead; upgrade.php remains the only place where
 * low-level event cleanup is used while schemas are being migrated.
 *
 * @param array $conditions Moodle DML conditions for the event table.
 */
function labdefence_calendar_delete_events(array $conditions): void {
    global $CFG, $DB;

    require_once($CFG->dirroot . '/calendar/lib.php');
    $events = $DB->get_records('event', $conditions, '', 'id');
    foreach (array_keys($events) as $eventid) {
        try {
            $event = calendar_event::load((int)$eventid);
            $event->delete();
        } catch (dml_missing_record_exception $e) {
            // A concurrent cleanup may already have removed the event.
        }
    }
}

/**
 * Given an object containing all the necessary data,
 * (defined by the form in mod_form.php) this function
 * will create a new instance and return the id number
 * of the new instance.
 *
 * @param  object $labdefence An object from the form in mod_form.php
 * @return int The id of the newly inserted labdefence record
 */
function labdefence_add_instance($labdefence) {
    global $DB;

    $labdefence->timemodified = time();
    // Standalone product invariants. These compatibility columns are not user-configurable.
    $labdefence->labdefencemode = 1;
    $labdefence->labdefencemaxactive = 1;
    $labdefence->queue = 0;
    $labdefence->userslotsmin = 0;
    $labdefence->userslotsmax = 0;
    $labdefence->gradeaggregationmethod = 0;
    if (!isset($labdefence->labdefenceteacherpolicy)) {
        $labdefence->labdefenceteacherpolicy = LABDEFENCE_LAB_TEACHERS_ALL;
    }
    if (isset($labdefence->allowregistrationsfromdate) && $labdefence->allowregistrationsfromdate == 0) {
        $labdefence->allowregistrationsfromdate = null;
    }

    if (isset($labdefence->duedate) && $labdefence->duedate == 0) {
        $labdefence->duedate = null;
    }

    $labdefence->id = $DB->insert_record('labdefence', $labdefence);

    labdefence_grade_item_update($labdefence);

    labdefence_change_event_instance($labdefence);

    global $SESSION;
    $SESSION->labdefence_new_instance = $labdefence->id;

    return $labdefence->id;
}

/**
 * Whether legacy aggregate itemnumber 0 has any persisted Gradebook rows.
 *
 * Enabling Lab Defence changes item 0 to GRADE_TYPE_NONE. Even when booking
 * history was already removed, existing Gradebook rows must therefore block
 * an implicit mode migration and require an explicit migration decision.
 */
function labdefence_legacy_grade_item_has_rows(int $courseid, int $labdefenceid): bool {
    global $DB;
    return $DB->record_exists_sql(
        "SELECT 1
           FROM {grade_items} gi
           JOIN {grade_grades} gg ON gg.itemid = gi.id
          WHERE gi.courseid = :courseid
            AND gi.itemtype = :itemtype
            AND gi.itemmodule = :itemmodule
            AND gi.iteminstance = :iteminstance
            AND gi.itemnumber = :itemnumber
            AND (gg.rawgrade IS NOT NULL OR gg.finalgrade IS NOT NULL OR gg.feedback IS NOT NULL)",
        [
            'courseid' => $courseid,
            'itemtype' => 'mod',
            'itemmodule' => 'labdefence',
            'iteminstance' => $labdefenceid,
            'itemnumber' => 0,
        ]
    );
}

/**
 * Given an object containing all the necessary data,
 * (defined by the form in mod_form.php) this function
 * will update an existing instance with new data.
 *
 * @param  object $labdefence An object from the form in mod_form.php
 * @return boolean Success/Fail
 */
function labdefence_update_instance($labdefence) {
    global $DB;

    $labdefence->id = $labdefence->instance;
    $labdefence->timemodified = time();
    // Programmatic updates are subject to the same standalone invariants as the form.
    $labdefence->labdefencemode = 1;
    $labdefence->labdefencemaxactive = 1;
    $labdefence->queue = 0;
    $labdefence->userslotsmin = 0;
    $labdefence->userslotsmax = 0;
    $labdefence->gradeaggregationmethod = 0;
    if (!isset($labdefence->labdefenceteacherpolicy)) {
        $labdefence->labdefenceteacherpolicy = LABDEFENCE_LAB_TEACHERS_ALL;
    }

    if (isset($labdefence->allowregistrationsfromdate) && $labdefence->allowregistrationsfromdate == 0) {
        $labdefence->allowregistrationsfromdate = null;
    }

    if (isset($labdefence->duedate) && $labdefence->duedate == 0) {
        $labdefence->duedate = null;
    }

    $newname = $labdefence->name;
    $labdefenceold = $DB->get_record('labdefence', array('id' => $labdefence->id),
        'name, isgrouplabdefence', MUST_EXIST);
    $oldgroupmode = (int)$labdefenceold->isgrouplabdefence;

    // Keep the activity row and all Lab Defence grade-item definition changes in one
    // database unit of work. This cannot replace real Moodle runtime acceptance for
    // grade_update(), but it prevents a local activity edit from committing after a
    // Gradebook failure (and vice versa) on the normal shared DB transaction path.
    $updatetransaction = $DB->start_delegated_transaction();
    try {
        $gradestatus = labdefence_grade_item_update($labdefence);
        if ($gradestatus !== GRADE_UPDATE_OK) {
            if (defined('GRADE_UPDATE_ITEM_LOCKED') && $gradestatus === GRADE_UPDATE_ITEM_LOCKED) {
                throw new moodle_exception('labgradeitemlocked', 'labdefence');
            }
            throw new moodle_exception('labgradebookupdatefailed', 'labdefence', '', $gradestatus);
        }

        $DB->update_record('labdefence', $labdefence);
        if ($updatetransaction) {
            $updatetransaction->allow_commit();
        }
    } catch (Throwable $e) {
        if ($updatetransaction) {
            $updatetransaction->rollback($e);
        }
        throw $e;
    }


    // Update event entries.
    $params = array('modulename' => 'labdefence', 'instance' => $labdefence->id,
        'eventtype' => LABDEFENCE_CALENDAR_EVENTTYPE_INSTANCE);

    $query = 'SELECT id
              FROM {event}
              WHERE modulename = :modulename
              AND instance = :instance
              AND eventtype = :eventtype';

    $eventids = $DB->get_fieldset_sql($query, $params);

    labdefence_change_event_instance($labdefence, $eventids);

    if ($labdefenceold->name != $newname) {
        labdefence_change_eventnames($labdefence->id, $labdefenceold->name, $newname);
    }

    labdefence_sync_groups_after_mode_change($labdefence->id, $oldgroupmode, (int)$labdefence->isgrouplabdefence);

    return true;
}

/**
 * Synchronise course groups only after a successful activity update.
 *
 * @param int $labdefenceid Activity id.
 * @param int $oldmode Previous group mode.
 * @param int $newmode New group mode.
 */
function labdefence_sync_groups_after_mode_change(int $labdefenceid, int $oldmode, int $newmode): void {
    if ($oldmode === $newmode || $newmode !== LABDEFENCE_GROUPMODE_NEWGROUPSLOT) {
        return;
    }

    // Group helpers live in locallib.php. Loading it here is safe after lib.php has completed.
    require_once(__DIR__ . '/locallib.php');
    $slots = labdefence_fetch_allslots($labdefenceid);
    if (!$slots) {
        return;
    }
    foreach ($slots as $slot) {
        $participants = labdefence_fetch_slotparticipants($slot->id);
        if ($participants) {
            foreach ($participants as $participantid) {
                labdefence_groupsynchronization($slot->id, $participantid, 'add');
            }
        } else {
            labdefence_create_coursegroup($slot);
        }
    }
}

/**
 * Given an ID of an instance of this module,
 * this function will permanently delete the instance
 * and any data that depends on it.
 *
 * @param  int $id Id of the module instance
 * @return boolean Success/Failure
 */
function labdefence_delete_instance($id) {
    global $DB;

    if (!$labdefence = $DB->get_record('labdefence', array('id' => $id))) {
        return false;
    }

    $transaction = $DB->start_delegated_transaction();
    try {
        // Delete every lab grade column that exists, even if the mode was later disabled.
        // Treat Gradebook deletion as part of the same unit of work: do not leave
        // plugin data deleted while a grade column survives silently.
        if (!\mod_labdefence\local\labgrade_manager::delete_all_items($labdefence)) {
            throw new moodle_exception('labgradedeletefailed', 'labdefence', '', 'labitems');
        }
        $legacygradestatus = labdefence_grade_item_update($labdefence, 'delete');
        if ($legacygradestatus !== GRADE_UPDATE_OK) {
            throw new moodle_exception('labgradedeletefailed', 'labdefence', '', $legacygradestatus);
        }

        $slots = $DB->get_records('labdefence_slots', array('labdefenceid' => $id));
    foreach ($slots as $slot) {
        $DB->delete_records('labdefence_slot_trainer', array('slotid' => $slot->id));
        $DB->delete_records('labdefence_slot_queues', array('slotid' => $slot->id));
        $apps = $DB->get_records('labdefence_slot_appointments', array('slotid' => $slot->id));
        foreach ($apps as $app) {
            if (LABDEFENCE_DELETE_EVENTS) {
                labdefence_calendar_delete_events(array('id' => $app->eventid));
                if (!empty($app->teacherapplicanteventid)) {
                    labdefence_calendar_delete_events(array('id' => $app->teacherapplicanteventid));
                }
                labdefence_calendar_delete_events(array('uuid' => $app->id,
                    'modulename' => 'labdefence', 'instance' => $labdefence->id,
                    'eventtype' => LABDEFENCE_CALENDAR_EVENTTYPE_APPOINTMENT));
            }
            $DB->delete_records('labdefence_slot_appointments', array('id' => $app->id));
        } // Foreach app.

        if (LABDEFENCE_DELETE_EVENTS) {
            labdefence_calendar_delete_events(array('uuid' => $slot->id,
                'modulename' => 'labdefence', 'instance' => $labdefence->id, 'eventtype' => LABDEFENCE_CALENDAR_EVENTTYPE_SLOT));
        }
        $DB->delete_records('labdefence_slots', array('id' => $slot->id));
    } // Foreach slot.

    if (LABDEFENCE_DELETE_EVENTS) {
        labdefence_calendar_delete_events(array(
                'modulename' => 'labdefence', 'instance' => $labdefence->id, 'eventtype' => LABDEFENCE_CALENDAR_EVENTTYPE_INSTANCE));
    }

    // New configuration tables depend on the activity and, for slot batches,
    // must be removed only after their materialized slots are gone.
    $DB->delete_records('labdefence_lab_reopens', array('labdefenceid' => $labdefence->id));
    $DB->delete_records('labdefence_labitems', array('labdefenceid' => $labdefence->id));
    // Break same-activity self references before deleting batches. This avoids relying on
    // database-specific behaviour for a multi-row DELETE against a self-referencing FK.
    $DB->set_field_select('labdefence_slot_batches', 'sourcebatchid', null, 'labdefenceid = :labdefenceid',
        ['labdefenceid' => $labdefence->id]);
    $DB->delete_records('labdefence_slot_batches', array('labdefenceid' => $labdefence->id));
    $DB->delete_records('labdefence_meeting_resources', array('labdefenceid' => $labdefence->id));

        // Grade columns were removed before dependent records while their stable
        // itemnumbers still existed. The labdefence row can now be removed safely.
        $DB->delete_records('labdefence', array('id' => $labdefence->id));
        $transaction->allow_commit();
        return true;
    } catch (\Throwable $e) {
        $transaction->rollback($e);
        throw $e;
    }
}

/**
 * Return a small object with summary information about what a
 * user has done with a given particular instance of this module
 * Used for user activity reports.
 * $return->time = the time they did it
 * $return->info = a short text description
 *
 * @return null
 * @todo   Finish documenting this function
 */
function labdefence_user_outline($course, $user, $mod, $labdefence) {
    // Tscpr: do we need this function if it's returning just nothing?
    $return = new stdClass;
    $return->time = time();
    $return->info = '';
    return $return;
}

/**
 * Print a detailed representation of what a user has done with
 * a given particular instance of this module, for user activity reports.
 *
 * @return boolean
 * @todo   Finish documenting this function
 */
function labdefence_user_complete($course, $user, $mod, $labdefence) {
    // Tscpr: do we need this function if we don't support completions?
    return false;
}

/**
 * Given a course and a time, this module should find recent activity
 * that has occurred in labdefence activities and print it out.
 * Return true if there was output, or false is there was none.
 *
 * @return boolean
 * @todo   Finish documenting this function
 */
function labdefence_print_recent_activity($course, $viewfullnames, $timestart) {
    return false; // True if anything was printed, otherwise false.
}

function labdefence_reset_course_form_definition(&$mform) {
    $mform->addElement('header', 'labdefenceheader', get_string('modulenameplural', 'labdefence'));
    $mform->addElement('checkbox', 'reset_labdefence_all', get_string('resetlabdefenceall', 'labdefence'));
    $mform->addElement('checkbox', 'delete_labdefence_grades', get_string('deletelabdefencegrades', 'labdefence'));
}

function labdefence_reset_userdata($data) {
    global $DB;

    if (!$DB->count_records('labdefence', array('course' => $data->courseid))) {
        return array();
    }

    $componentstr = get_string('modulenameplural', 'labdefence');
    $status = array();

    if (isset($data->reset_labdefence_all)) {
        $params = array('courseid' => $data->courseid);

        $slotquery = 'SELECT s.*
                    FROM {labdefence_slots} s
                    INNER JOIN {labdefence} m ON s.labdefenceid = m.id
                    WHERE m.course = :courseid';
        $slots = $DB->get_records_sql($slotquery, $params);
        $slotids = array_keys($slots);
        $ok = true;

        if ($slotids) {
            list($slotssql, $slotsparams) = $DB->get_in_or_equal($slotids, SQL_PARAMS_NAMED, 'resetslot');
            $appointments = $DB->get_records_select('labdefence_slot_appointments', 'slotid ' . $slotssql,
                $slotsparams);

            // Delete dependent user rows first; XMLDB foreign keys must remain valid throughout reset.
            foreach ($appointments as $appointment) {
                labdefence_calendar_delete_events(array('id' => $appointment->eventid));
                if (!empty($appointment->teacherapplicanteventid)) {
                    labdefence_calendar_delete_events(array('id' => $appointment->teacherapplicanteventid));
                }
            }
            $DB->delete_records_select('labdefence_slot_appointments', 'slotid ' . $slotssql, $slotsparams);
            $DB->delete_records_select('labdefence_slot_queues', 'slotid ' . $slotssql, $slotsparams);
            $DB->delete_records_select('labdefence_slot_trainer', 'slotid ' . $slotssql, $slotsparams);

            foreach ($slots as $slot) {
                labdefence_calendar_delete_events(array('id' => $slot->eventid));
                $ok = $DB->delete_records('labdefence_slots', array('id' => $slot->id)) && $ok;
            }
        }

        // Re-defence permissions are user state; laboratory definitions and meeting resources are configuration.
        $labdefenceids = $DB->get_fieldset_select('labdefence', 'id', 'course = :courseid', $params);
        if ($labdefenceids) {
            list($orgsql, $orgparams) = $DB->get_in_or_equal($labdefenceids, SQL_PARAMS_NAMED, 'resetorg');
            $DB->delete_records_select('labdefence_lab_reopens', 'labdefenceid ' . $orgsql, $orgparams);
            // Creation batches are provenance/idempotency for the materialized slots just removed,
            // not reusable schedule configuration. Remove them on a full reset while retaining labs
            // and reusable meeting resources. Break self-references first for portable FK behaviour.
            $DB->set_field_select('labdefence_slot_batches', 'sourcebatchid', null,
                'labdefenceid ' . $orgsql, $orgparams);
            $DB->delete_records_select('labdefence_slot_batches', 'labdefenceid ' . $orgsql, $orgparams);
        }

        // Appointments are the source of truth for grades. Once they are removed, all Lab Defence grade values must reset.
        $ok = labdefence_reset_gradebook($data->courseid) && $ok;

        $status[] = array('component' => $componentstr, 'item' => get_string('reset_labdefence_all', 'labdefence'),
                'error' => !$ok);
    }

    if (isset($data->delete_labdefence_grades)) {
        // In Lab Defence Mode appointment.grade is authoritative and Gradebook is only a projection.
        // Clearing Gradebook alone would be transient: the next regrade would recreate the old values
        // and has_graded_lab() would still keep those labs closed. Clear only the lab grading payload
        // locally while preserving appointment/attendance history and legacy Lab Defence semantics.
        $lablabdefenceids = $DB->get_fieldset_select('labdefence', 'id',
            'course = :courseid AND labdefencemode = 1', ['courseid' => $data->courseid]);
        if ($lablabdefenceids) {
            [$orgsql, $orgparams] = $DB->get_in_or_equal($lablabdefenceids, SQL_PARAMS_NAMED, 'resetgradeorg');
            $labslotids = $DB->get_fieldset_select('labdefence_slots', 'id', 'labdefenceid ' . $orgsql, $orgparams);
            if ($labslotids) {
                [$slotsql, $slotparams] = $DB->get_in_or_equal($labslotids, SQL_PARAMS_NAMED, 'resetgradeslot');
                $DB->set_field_select('labdefence_slot_appointments', 'grade', null,
                    'slotid ' . $slotsql, $slotparams);
                $DB->set_field_select('labdefence_slot_appointments', 'feedback', '',
                    'slotid ' . $slotsql, $slotparams);
            }
            $DB->delete_records_select('labdefence_lab_reopens', 'labdefenceid ' . $orgsql, $orgparams);
        }
        $ok = labdefence_reset_gradebook($data->courseid);
        $status[] = array('component' => $componentstr, 'item' => get_string('delete_labdefence_grades', 'labdefence'),
                'error' => !$ok);
    }

    if ($data->timeshift) {
        $ok = shift_course_mod_dates(
            'labdefence',
            array('allowregistrationsfromdate', 'duedate'), $data->timeshift, $data->courseid
        );
        $status[] = array('component' => $componentstr, 'item' => get_string('timeshift', 'labdefence'),
                'error' => !$ok);
    }

    return $status;
}

function labdefence_reset_gradebook($courseid) {
    global $DB;

    $params = array('courseid' => $courseid);

    $sql = 'SELECT a.*, cm.idnumber as cmidnumber, a.course as courseid
              FROM {labdefence} a, {course_modules} cm, {modules} m
             WHERE m.name=\'labdefence\' AND m.id=cm.module AND cm.instance=a.id AND a.course=:courseid';

    $ok = true;
    if ($assignments = $DB->get_records_sql($sql, $params)) {
        foreach ($assignments as $assignment) {
            if (!empty($assignment->labdefencemode)) {
                $ok = \mod_labdefence\local\labgrade_manager::reset_all($assignment) && $ok;
                // Keep the reserved legacy item 0 empty as well.
                $status = labdefence_grade_item_update($assignment, 'reset');
                $ok = ($status == GRADE_UPDATE_OK) && $ok;
            } else {
                $status = labdefence_grade_item_update($assignment, 'reset');
                $ok = ($status == GRADE_UPDATE_OK) && $ok;
            }
        }
    }

    return $ok;
}

function labdefence_get_user_grade($labdefence, $userid = 0) {
    global $DB;

    $params = array('labdefenceid' => $labdefence->id, 'userid' => $userid);
    if ($userid) {
        $query = 'SELECT
                    a.id AS id,
                    a.userid AS userid,
                    a.grade AS rawgrade,
                    s.starttime AS dategraded,
                    s.starttime AS datesubmitted,
                    a.feedback AS feedback
                FROM {labdefence_slot_appointments} a
                INNER JOIN {labdefence_slots} s ON a.slotid = s.id
                WHERE s.labdefenceid = :labdefenceid AND a.userid = :userid
                ORDER BY id DESC';
        return $DB->get_records_sql($query, $params);
    } else {
        return array();
    }
}

/**
 * Update activity grades.
 *
 * @param object $labdefence
 * @param int $userid specific user only, 0 means all
 */
function labdefence_update_grades($labdefence, $userid = 0) {
    global $CFG;
    include_once($CFG->libdir . '/gradelib.php');

    if (!empty($labdefence->labdefencemode)) {
        if (!$userid) {
            return \mod_labdefence\local\labgrade_manager::regrade_all($labdefence)
                ? GRADE_UPDATE_OK : GRADE_UPDATE_FAILED;
        }
        foreach (\mod_labdefence\local\labitem_manager::get_all((int)$labdefence->id, false) as $labitem) {
            $status = \mod_labdefence\local\labgrade_manager::regrade_user_lab(
                $labdefence, $labitem, (int)$userid
            );
            if ($status !== GRADE_UPDATE_OK) {
                return $status;
            }
        }
        return GRADE_UPDATE_OK;
    }

    if ($labdefence->grade == 0) {
        return labdefence_grade_item_update($labdefence);
    } else {
        if ($grades = labdefence_get_user_grade($labdefence, $userid)) {
            $grade = reset($grades);
            if ($labdefence->grade > 0) { // Numerical.
                switch ($labdefence->gradeaggregationmethod) {
                    case LABDEFENCE_GRADEAGGREGATIONMETHOD_AVERAGE:
                        $sum = 0;
                        $i = 0;
                        foreach ($grades as $value) {
                            if ($value->rawgrade) {
                                $i++;
                                $sum += $value->rawgrade;
                            }
                        }
                        $grade->rawgrade = $i ? $sum / $i : 0;
                        break;
                    case LABDEFENCE_GRADEAGGREGATIONMETHOD_SUM:
                        $sum = 0;
                        foreach ($grades as $value) {
                            if ($value->rawgrade) {
                                $sum += $value->rawgrade;
                            }
                        }
                        $grade->rawgrade = $sum;
                        break;
                    case LABDEFENCE_GRADEAGGREGATIONMETHOD_BEST:
                        $max = 0;
                        foreach ($grades as $value) {
                            if (is_numeric($value->rawgrade)) {
                                if ((float) $value->rawgrade > (float) $max) {
                                    $max = $value->rawgrade;
                                }
                            }
                        }
                        $grade->rawgrade = $max;
                        break;
                    case LABDEFENCE_GRADEAGGREGATIONMETHOD_WORST:
                        $min = INF;
                        foreach ($grades as $value) {
                            if (is_numeric($value->rawgrade)) {
                                if ((float) $value->rawgrade < (float) $min) {
                                    $min = $value->rawgrade;
                                }
                            }
                        }
                        $grade->rawgrade = $min;
                        break;
                    default:
                        // If no grade method is selected take average method.
                        $sum = 0;
                        $i = 0;
                        foreach ($grades as $value) {
                            if ($value->rawgrade) {
                                $i++;
                                $sum += $value->rawgrade;
                            }
                        }
                        $grade->rawgrade = $i ? $sum / $i : 0;
                }
            }
            return labdefence_grade_item_update($labdefence, $grade);
        } else {
            return labdefence_grade_item_update($labdefence);
        }
    }
}

/**
 * Create/update grade items for given labdefence.
 *
 * @param stdClass $labdefence Lab Defence instance object
 * @param mixed $grades Optional array/object of grade(s); 'reset' means reset grades in gradebook
 */
function labdefence_grade_item_update($labdefence, $grades = null) {
    global $CFG;
    include_once($CFG->libdir . '/gradelib.php');

    if (!isset($labdefence->courseid)) {
        $labdefence->courseid = $labdefence->course;
    }

    if (isset($labdefence->cmidnumber)) {
        $params = array('itemname' => $labdefence->name, 'idnumber' => $labdefence->cmidnumber);
    } else {
        $params = array('itemname' => $labdefence->name);
    }

    if (!empty($labdefence->labdefencemode)) {
        // itemnumber 0 remains reserved for legacy aggregate grading. New lab
        // grades live exclusively in their stable itemnumbers 1..N.
        $params['gradetype'] = GRADE_TYPE_NONE;
    } else if (isset($labdefence->grade) && $labdefence->grade > 0) {
        $params['gradetype'] = GRADE_TYPE_VALUE;
        $params['grademax'] = $labdefence->grade;
        $params['grademin'] = 0;
    } else if (isset($labdefence->grade) && $labdefence->grade < 0) {
        $params['gradetype'] = GRADE_TYPE_SCALE;
        $params['scaleid']   = -$labdefence->grade;
    } else {
        $params['gradetype'] = GRADE_TYPE_NONE;
    }

    $deleting = ($grades === 'delete');
    if ($grades === 'reset') {
        $params['reset'] = true;
        $grades = null;
    } else if ($deleting) {
        $params['deleted'] = 1;
        $grades = null;
    }

    $status = grade_update('mod/labdefence', $labdefence->courseid, 'mod', 'labdefence', $labdefence->id, 0,
        $grades, $params);
    if ($status === GRADE_UPDATE_OK && !empty($labdefence->labdefencemode) && !$deleting) {
        \mod_labdefence\local\labitem_manager::sync_grade_items($labdefence);
    }
    return $status;
}

function labdefence_display_grade($labdefence, $grade, $userid) {
    global $DB;
    $nograde = get_string('nograde');
    static $scalegrades = array();   // Cache scales for each labdefence - they might have different scales!!

    if ($labdefence->grade > 0) {    // Normal number.
        if ($grade == -1 || $grade == null) {
            return $nograde;
        } else {
            $returnstr = labdefence_clean_num($grade) . '/' . labdefence_clean_num($labdefence->grade);
            return $returnstr;
        }
    } else {    // Scale.
        if (empty($scalegrades[$labdefence->id])) {
            if ($scale = $DB->get_record('scale', array('id' => -($labdefence->scale)))) {
                $scalegrades[$labdefence->id] = make_menu_from_list($scale->scale);
            } else {
                return $nograde;
            }
        }
        if (isset($scalegrades[$labdefence->id][intval($grade)])) {
            return $scalegrades[$labdefence->id][intval($grade)];
        } else {
            return $nograde;
        }
    }
}

function labdefence_update_all_grades($labdefenceid) {
    global $DB;

    list($cm, , $labdefence, $context) = labdefence_get_course_module_data(null, $labdefenceid);

    if (!empty($labdefence->labdefencemode)) {
        return \mod_labdefence\local\labgrade_manager::regrade_all($labdefence) ? 1 : 0;
    }

    $studentids = array();

    if ($labdefence->isgrouplabdefence != LABDEFENCE_GROUPMODE_EXISTINGGROUPS) {
        $students = get_enrolled_users($context, 'mod/labdefence:register');
        foreach ($students as $student) {
            $studentids[] = $student->id;
        }
    } else if ($cm->groupingid != 0) {
        $query = "SELECT u.id FROM {user} u
        INNER JOIN {groups_members} gm ON u.id = gm.userid
        INNER JOIN {groups} g ON gm.groupid = g.id
        INNER JOIN {groupings_groups} gg ON g.id = gg.groupid
        WHERE gg.groupingid = :grouping";
        $par = array('grouping' => $cm->groupingid);
        $studentids = $DB->get_fieldset_sql($query, $par);
    }

    foreach ($studentids as $studentid) {
        labdefence_update_grades($labdefence, $studentid);
    }

    return count($studentids);
}

// Tscpr: we can strip the trailing _labdefence in this function name...
function labdefence_make_grades_menu_labdefence($gradingtype) {
    global $DB;

    $grades = array();
    if ($gradingtype < 0) {
        if ($scale = $DB->get_record('scale', array('id' => (-$gradingtype)))) {
            $menu = make_menu_from_list($scale->scale);
            $menu['0'] = get_string('nograde');
            return $menu;
        }
    } else if ($gradingtype > 0) {
        $grades['-1'] = get_string('nograde');
        for ($i = $gradingtype; $i >= 0; $i--) {
            $grades[$i] = labdefence_clean_num($i) . ' / ' . labdefence_clean_num($gradingtype);
        }
        return $grades;
    }
    return $grades;
}

function labdefence_clean_num($num) {
    $pos = strpos($num, '.');
    if ($pos === false) { // It is integer number.
        return $num;
    } else { // It is decimal number.
        return rtrim(rtrim($num, '0'), '.');
    }
}

function labdefence_get_eventaction_instance_trainer($labdefence) {
    $a = labdefence_get_counters($labdefence);
    if ($labdefence->isgrouplabdefence == LABDEFENCE_GROUPMODE_EXISTINGGROUPS) {
        if ($a->attended == 0) {
            return get_string('mymoodle_registered_group_short', 'labdefence', $a);
        } else {
            return get_string('mymoodle_attended_group_short', 'labdefence', $a);
        }
    } else {
        if ($a->attended == 0) {
            return get_string('mymoodle_registered_short', 'labdefence', $a);
        } else {
            return get_string('mymoodle_attended_short', 'labdefence', $a);
        }
    }
}

function labdefence_get_eventaction_instance_student($labdefence) {

    $a = new stdClass();
    if ($labdefence->isgrouplabdefence == LABDEFENCE_GROUPMODE_EXISTINGGROUPS) {
        $group = labdefence_fetch_group($labdefence);
        $a->booked = labdefence_count_bookedslots($labdefence->id, null, $group->id);
        $a->groupname = $group->name;
        $a->slotsmin = $labdefence->userslotsmin;
        if (labdefence_multiplebookings_status($a->booked, $labdefence) != LABDEFENCE_USERSLOTS_MIN_NOT_REACHED) {
            $str = get_string('mymoodle_reg_slot_group', 'labdefence', $a);
        } else {
            $str = get_string('mymoodle_no_reg_slot_group', 'labdefence');
        }
    } else {
        $a->booked = labdefence_count_bookedslots($labdefence->id);
        $a->slotsmin = $labdefence->userslotsmin;
        if (labdefence_multiplebookings_status($a->booked, $labdefence) != LABDEFENCE_USERSLOTS_MIN_NOT_REACHED) {
            $str = get_string('mymoodle_reg_slot', 'labdefence', $a);
        } else {
            $str = get_string('mymoodle_no_reg_slot', 'labdefence');
        }
        if (isset($labdefence->duedate)) {
            $a = new stdClass();
            $a->date = userdate($labdefence->duedate, get_string('fulldatetemplate', 'labdefence'));
            $a->time = userdate($labdefence->duedate, get_string('timetemplate', 'labdefence'));
            if ($labdefence->duedate > time()) {
                $orgexpires = get_string('mymoodle_labdefence_expires', 'labdefence', $a);
            } else {
                $orgexpires = get_string('mymoodle_labdefence_expired', 'labdefence', $a);
            }
            $str .= " " . $orgexpires;
        }
    }

    return $str;
}

function labdefence_fetch_group($labdefence, $userid = null) {
    global $DB, $USER;

    if ($userid == null) {
        $userid = $USER->id;
    }

    if (is_number($labdefence) && $labdefence == intval($labdefence)) {
        $labdefence = $DB->get_record('labdefence', array('id' => $labdefence));
    }

    $usergrouparrays = groups_get_user_groups($labdefence->course, $userid);
    $usergroups = reset($usergrouparrays);
    $usergroup = reset($usergroups);
    $group = groups_get_group($usergroup);

    return $group;
}
/**
 * Function to be run periodically according to the moodle cron
 * Performs lightweight housekeeping for deleted or suspended users.
 * Lab Defence does not send e-mail or Moodle message notifications.
 *
 * @return bool|mixed
 * @throws coding_exception
 * @throws dml_exception
 **/
function labdefence_cron() {
    global $DB;

    include_once(__DIR__ . '/locallib.php');
    $now = time();

    // Housekeeping only: remove future appointments for deleted/suspended users.
    // Lab Defence no longer has waiting queues or outbound reminder jobs.
    $sql = "SELECT sa.id, sa.userid, s.id AS slotid, s.labdefenceid, o.isgrouplabdefence
              FROM {labdefence_slot_appointments} sa
              JOIN {labdefence_slots} s ON s.id = sa.slotid
              JOIN {labdefence} o ON o.id = s.labdefenceid
              JOIN {user} u ON u.id = sa.userid
             WHERE (u.deleted = 1 OR u.suspended = 1)
                   AND s.starttime >= :now";
    $deletedusers = $DB->get_records_sql($sql, ['now' => $now]);
    foreach ($deletedusers as $du) {
        $activity = (object)[
            'id' => (int)$du->labdefenceid,
            'isgrouplabdefence' => (int)$du->isgrouplabdefence,
        ];
        labdefence_unregister_single_appointment((int)$du->slotid, (int)$du->userid, $activity);
    }

    return true;
}


/**
 * Must return an array of users who are participants for a given instance
 * of labdefence. Must include every user involved in the instance,
 * independient of his role (student, teacher, admin...). The returned
 * objects must contain at least id property.
 * See other modules as example.
 *
 * @param  int $labdefenceid ID of an instance of this module
 * @return boolean|array false if no participants, array of objects otherwise
 */
function labdefence_get_participants($labdefenceid) {
    global $DB;

    $sql = "SELECT DISTINCT u.id, u.firstname, u.lastname
              FROM {user} u
              JOIN (
                    SELECT a.userid AS userid
                      FROM {labdefence_slot_appointments} a
                      JOIN {labdefence_slots} s ON s.id = a.slotid
                     WHERE s.labdefenceid = :appid
                    UNION
                    SELECT a.applicantid AS userid
                      FROM {labdefence_slot_appointments} a
                      JOIN {labdefence_slots} s ON s.id = a.slotid
                     WHERE s.labdefenceid = :applicantid AND a.applicantid > 0
                    UNION
                    SELECT st.trainerid AS userid
                      FROM {labdefence_slot_trainer} st
                      JOIN {labdefence_slots} s ON s.id = st.slotid
                     WHERE s.labdefenceid = :trainerid
              ) p ON p.userid = u.id
             WHERE u.deleted = 0
          ORDER BY u.lastname, u.firstname, u.id";
    $users = $DB->get_records_sql($sql, [
        'appid' => (int)$labdefenceid,
        'applicantid' => (int)$labdefenceid,
        'trainerid' => (int)$labdefenceid,
    ]);
    return $users ?: false;
}

/**
 * This function returns if a scale is being used by one labdefence
 * if it has support for grading and scales. Commented code should be
 * modified if necessary. See forum, glossary or journal modules
 * as reference.
 *
 * @param  int $labdefenceid ID of an instance of this module
 * @return mixed
 */
function labdefence_scale_used($labdefenceid, $scaleid) {
    global $DB;

    if ($labdefenceid && $scaleid && $DB->record_exists('labdefence', array('id' => $labdefenceid, 'grade' => -$scaleid))) {
        return true;
    } else {
        return false;
    }
}

/**
 * Checks if scale is being used by any instance of labdefence.
 * This function was added in 1.9
 *
 * This is used to find out if scale used anywhere
 *
 * @param  $scaleid int
 * @return boolean True if the scale is used by any labdefence
 */
function labdefence_scale_used_anywhere($scaleid) {
    global $DB;

    if ($scaleid && $DB->record_exists('labdefence', array('grade' => -$scaleid))) {
        return true;
    } else {
        return false;
    }
}

/**
 * Execute post-uninstall custom actions for the module
 * This function was added in 1.9
 *
 * @return boolean true if success, false on error
 */
function labdefence_uninstall() {
    return true;
}

function labdefence_supports(string $feature) {
    // Moodle 5.1 added an optional secondary activity purpose. Guard the constant
    // so the same plugin package remains loadable across Moodle 4.4–5.2.
    if (defined('FEATURE_MOD_OTHERPURPOSE') && $feature === constant('FEATURE_MOD_OTHERPURPOSE')) {
        return defined('MOD_PURPOSE_ASSESSMENT') ? constant('MOD_PURPOSE_ASSESSMENT') : null;
    }

    switch ($feature) {
        case FEATURE_GROUPS:
        case FEATURE_GROUPINGS:
        case FEATURE_MOD_INTRO:
        case FEATURE_COMPLETION_TRACKS_VIEWS:
        case FEATURE_GRADE_HAS_GRADE:
        case FEATURE_GRADE_OUTCOMES:
        case FEATURE_BACKUP_MOODLE2:
        case FEATURE_SHOW_DESCRIPTION:
            return true;
        case FEATURE_MOD_PURPOSE:
            // Moodle 5.x has a dedicated Administration purpose for appointment
            // scheduling. Older supported branches fall back to the legacy Other category.
            return defined('MOD_PURPOSE_ADMINISTRATION')
                ? constant('MOD_PURPOSE_ADMINISTRATION')
                : (defined('MOD_PURPOSE_OTHER') ? constant('MOD_PURPOSE_OTHER') : 'other');
        default:
            return null;
    }
}

/**
 * Add a get_coursemodule_info function in case any labdefence type wants to add 'extra' information
 * for the course (see resource).
 *
 * Given a course_module object, this function returns any "extra" information that may be needed
 * when printing this activity in a course listing.  See get_array_of_activities() in course/lib.php.
 *
 * @param  stdClass $coursemodule The coursemodule object (record).
 * @return cached_cm_info An object on information that the courses
 *                        will know about (most noticeably, an icon).
 */
function labdefence_get_coursemodule_info($coursemodule) {
    global $DB;

    $dbparams = array('id' => $coursemodule->instance);
    $fields = 'id, name, alwaysshowdescription, allowregistrationsfromdate, intro, introformat, duedate';
    if (! $labdefence = $DB->get_record('labdefence', $dbparams, $fields)) {
        return false;
    }

    $result = new cached_cm_info();
    $result->name = $labdefence->name;
    if ($coursemodule->showdescription) {
        if ($labdefence->alwaysshowdescription || time() > $labdefence->allowregistrationsfromdate) {
            // Convert intro to html. Do not filter cached version, filters run at display time.
            $result->content = format_module_intro('labdefence', $labdefence, $coursemodule->id, false);
        }
    }

    // Populate some other values that can be used in calendar or on dashboard.
    if ($labdefence->allowregistrationsfromdate) {
        $result->customdata['allowregistrationsfromdate'] = $labdefence->allowregistrationsfromdate;
    }
    if ($labdefence->duedate) {
        $result->customdata['duedate'] = $labdefence->duedate;
    }

    return $result;
}

function labdefence_remove_waitingqueueentries($labdefence) {
    global $DB;

    $query = "slotid in (select id from {labdefence_slots} where labdefenceid = ".$labdefence->id.")";
    $ok = $DB->delete_records_select('labdefence_slot_queues', $query);
    return $ok;
}


/**
 * This function receives a calendar event and returns the action associated with it, or null if there is none.
 * HOWEVER, due to significant performance issues, it always returns null.
 *
 * This is used by block_myoverview in order to display the event appropriately. If null is returned then the event
 * is not displayed on the block.
 *
 * @param  calendar_event                $event
 * @param  \core_calendar\action_factory $factory
 * @return \core_calendar\local\event\entities\action_interface|null
 */
function mod_labdefence_core_calendar_provide_event_action(calendar_event $event,
    \core_calendar\action_factory $factory
) {
    // Due to significant performance issues, it always returns null!
    return null;
}

/**
 * Is the event visible?
 *
 * This is used to determine global visibility of an event in all places throughout Moodle.
 *
 * @param  calendar_event $event
 * @return bool Returns true if the event is visible to the current user, false otherwise.
 */
function mod_labdefence_core_calendar_is_event_visible(calendar_event $event, $userid = 0) {
    global $USER, $DB, $CFG;
    $props = $event->properties();

    $labdefence = $DB->get_record('labdefence', array('id' => $props->instance), '*');

    if ($labdefence == false) {
        return false;
    }

    if ($props->eventtype == LABDEFENCE_CALENDAR_EVENTTYPE_APPOINTMENT) {
        $courseisvisible = $DB->get_field('course', 'visible', array('id' => $props->courseid));
        if (instance_is_visible('labdefence', $labdefence) && $courseisvisible) {
            if (empty($userid)) {
                $userid = $USER->id;
            }
            if (!$userid) {
                $isvisible = false;
            } else {
                $useridevent = $DB->get_field('event', 'userid', array('id' => $props->id));
                if ($userid != $useridevent) {
                    $isvisible = false;
                } else {
                    $isvisible = true;
                }
            }
        } else {
            $isvisible = false;
        }
    } else if ($props->eventtype == LABDEFENCE_CALENDAR_EVENTTYPE_SLOT) {
        $cm = get_fast_modinfo($event->courseid)->instances['labdefence'][$event->instance];
        $context = context_module::instance($cm->id, MUST_EXIST);
        if (has_capability('mod/labdefence:viewallslots', $context)) {
            $isvisible = true;
        } else {
            $isvisible = false;
        }
    } else if ($props->eventtype == LABDEFENCE_CALENDAR_EVENTTYPE_INSTANCE) {
        $cm = get_fast_modinfo($event->courseid)->instances['labdefence'][$event->instance];
        $context = context_module::instance($cm->id, MUST_EXIST);
        if (!is_enrolled($context)) {
            $isvisible = false;
        } else {
            if (has_capability('mod/labdefence:viewallslots', $context)) {
                include_once(dirname(__FILE__) . '/locallib.php');
                $a = labdefence_get_counters($labdefence, $cm);
                if ($a->total == 0) {
                    $isvisible = true;
                } else if ($labdefence->grade != 0 && $a->attended < $a->total) { // If grading is active.
                    $isvisible = true;
                } else if ($a->registered < $a->total) {
                    $isvisible = true;
                } else {
                    $isvisible = false;
                }
            } else if (has_capability('mod/labdefence:viewstudentview', $context)) {
                $courseisvisible = $DB->get_field('course', 'visible', array('id' => $props->courseid));
                if (!(instance_is_visible('labdefence', $labdefence) && $courseisvisible)) {
                    $isvisible = false;
                } else {
                    if (labdefence_get_last_user_appointment($labdefence)) {
                        $isvisible = false;
                    } else {
                        $isvisible = true;
                    }
                }
            }
        }
    } else {
        $isvisible = false;
    }

    return $isvisible;
}

function labdefence_change_event_instance($labdefence, $eventids = array()) {
    global $USER;

    $eventtitle = labdefence_filter_text($labdefence->name);
    $eventdescription = $labdefence->intro;

    if ($eventids) {
        $startdate = $labdefence->allowregistrationsfromdate ? $labdefence->allowregistrationsfromdate : 0;
        $duration = $labdefence->duedate ? $labdefence->duedate - $startdate : 0;
        return labdefence_change_calendarevent(
            $eventids, $labdefence, $eventtitle, $eventdescription, LABDEFENCE_CALENDAR_EVENTTYPE_INSTANCE,
            $USER->id, $startdate, $duration, 0, $labdefence->id
        );
    } else {
        $startdate = $labdefence->allowregistrationsfromdate ? $labdefence->allowregistrationsfromdate : 0;
        $duration = $labdefence->duedate ? $labdefence->duedate - $startdate : 0;
        return labdefence_create_calendarevent(
            $labdefence, $eventtitle, $eventdescription, LABDEFENCE_CALENDAR_EVENTTYPE_INSTANCE,
            $USER->id, $startdate, $duration, 0, $labdefence->id
        );
    }
}

function labdefence_create_calendarevent($labdefence, $eventtitle, $eventdescription, $eventtype, $userid,
    $timestart, $duration, $group, $uuid
) {
    global $CFG, $DB;

    include_once($CFG->dirroot.'/calendar/lib.php');

    $event = new stdClass();
    $event->eventtype = $eventtype;
    $intro = strip_pluginfile_content($eventdescription);
    $event->description = array(
            'text' => $intro,
            'format' => $labdefence->introformat,
    );
    $event->modulename = 'labdefence';
    $event->instance = $labdefence->id;
    $event->visible = 1;
    if ($uuid) {
        $event->uuid = $uuid;
    }

    if ($eventtype == LABDEFENCE_CALENDAR_EVENTTYPE_INSTANCE) {   // If type is instance.
        if ($timestart) {
            $event->type = CALENDAR_EVENT_TYPE_STANDARD;
            $event->timestart = $timestart;
            $event->timesort = $timestart;
            $event->timeduration = 0;
            $event->name = get_string('allowsubmissionsfromdate', 'labdefence') . ": " . $eventtitle;
            $event->courseid = $labdefence->course;
            calendar_event::create($event, false);
            unset($event->id);
        }
        if ($duration) {
            $event->type = CALENDAR_EVENT_TYPE_ACTION;
            $event->timestart = $timestart + $duration;
            $event->timesort = $timestart + $duration;
            $event->timeduration = 0;
            $event->name = get_string('allowsubmissionstodate', 'labdefence') . ": " . $eventtitle;
            $event->courseid = $labdefence->course;
            calendar_event::create($event, false);
        }
        return false;
    } else {  // Appointments or slots.
        $event->type = CALENDAR_EVENT_TYPE_ACTION;
        if ($group) {
            $event->groupid = $group;
        }
        $event->userid = $userid;
        $event->timestart = $timestart;
        $event->timesort = $timestart;
        $event->timeduration = $duration;
        $event->name = $eventtitle;
        $event->courseid = $labdefence->course;
        calendar_event::create($event, false);
    }

    // If new appointment: Delete already existent slot event, if there is one.
    if ($uuid && $eventtype == LABDEFENCE_CALENDAR_EVENTTYPE_APPOINTMENT) {
        labdefence_calendar_delete_events(array ('modulename' => 'labdefence', 'eventtype' => 'Slot', 'uuid' => $uuid));
    }

    return $event->id;
}

function labdefence_change_calendarevent($eventids, $labdefence, $eventtitle, $eventdescription, $eventtype, $userid,
    $timestart, $duration, $group, $uuid
) {
    global $CFG;

    include_once($CFG->dirroot.'/calendar/lib.php');

    $data = new stdClass();
    $data->eventtype = $eventtype;
    $intro = strip_pluginfile_content($eventdescription);
    $data->description = array(
            'text' => $intro,
            'format' => $labdefence->introformat,
    );
    if ($uuid) {
        $data->uuid = $uuid;
    }

    if ($eventtype == LABDEFENCE_CALENDAR_EVENTTYPE_INSTANCE) {   // If event is type instance.
        $event = calendar_event::load($eventids[0]);
        if ($timestart == 0) {
            $event->delete();
        } else {
            $data->timestart = $timestart;
            $data->timesort = $timestart;
            $data->timeduration = 0;
            $data->name = get_string('allowsubmissionsfromdate', 'labdefence') . ": " . $eventtitle;
            $event->update($data, false);
        }
        if (isset($eventids[1])) {
            $event2 = calendar_event::load($eventids[1]);
            if ($duration == 0) {
                $event2->delete();
            } else {
                $timedue = (int)$timestart + (int)$duration;
                $data->timestart = $timedue;
                $data->timesort = $timedue;
                $data->timeduration = 0;
                $data->name = get_string('allowsubmissionstodate', 'labdefence') . ": " . $eventtitle;
                $event2->update($data, false);
            }
        }
    } else { // If eventtype appointment or slot.
        $event = calendar_event::load($eventids[0]);
        if ($group) {
            $data->groupid = $group;
        }
        $data->userid = $userid;
        $data->timestart = $timestart;
        $data->timesort = $timestart;
        $data->timeduration = $duration;
        $data->name = $eventtitle;
        $event->update($data, false);
    }

    return true;
}

function labdefence_change_eventnames($labdefenceid, $oldname, $newname) {
    global $DB;

    $record = new stdClass();
    $params = array('labdefenceid' => $labdefenceid, 'modulename' => 'labdefence',
        'eventtype' => LABDEFENCE_CALENDAR_EVENTTYPE_INSTANCE);
    $query = 'SELECT e.id, e.name, e.description
			  FROM {event} e
			  WHERE e.instance = :labdefenceid AND e.modulename = :modulename
			  AND e.eventtype <> :eventtype';

    $rs = $DB->get_recordset_sql($query, $params);
    foreach ($rs as $recordset) {
        $record->id = $recordset->id;
        $name = $recordset->name;
        $name = str_replace('/ ' . $oldname . ':', '/ ' . $newname . ':', $name);
        $record->name = $name;
        $description = $recordset->description;
        $description = str_replace('/ ' . $oldname . ':', '/ ' . $newname . ':', $description);
        $record->description = $description;
        $DB->update_record('event', $record);
    }
    $rs->close();
}

/**
 * Get icon mapping for font-awesome.
 */
function mod_labdefence_get_fontawesome_icon_map() {
    return [
        'mod_labdefence:message_error' => 'fa-times-circle',
        'mod_labdefence:message_info' => 'fa-info-circle',
        'mod_labdefence:message_warning' => 'fa-exclamation-circle',
    ];
}
