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
 * db/update.php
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

/**
 * xmldb_labdefence_upgrade
 *
 * @param  int $oldversion
 * @return bool
 */
function xmldb_labdefence_upgrade($oldversion) {

    global $DB;

    $dbman = $DB->get_manager();

    // This data-only repair may run both for the original 2026062705 upgrade
    // and once more in 2026062706 for installations that already ran r6. Keep
    // the complete normalization atomic: mixed applicantid values are a policy
    // boundary for existing-course-group actions, not cosmetic metadata.
    $normalizegrouprepresentatives = static function() use ($DB): int {
        $transaction = $DB->start_delegated_transaction();
        try {
            $representatives = array();
            $sql = 'SELECT MIN(a.id) AS firstid, s.labdefenceid, a.groupid
                      FROM {labdefence_slot_appointments} a
                      JOIN {labdefence_slots} s ON s.id = a.slotid
                     WHERE a.groupid > 0
                  GROUP BY s.labdefenceid, a.groupid';
            $recordset = $DB->get_recordset_sql($sql);
            foreach ($recordset as $record) {
                $app = $DB->get_record('labdefence_slot_appointments', array('id' => (int)$record->firstid),
                    'applicantid', MUST_EXIST);
                $representatives[(int)$record->labdefenceid . ':' . (int)$record->groupid] = (int)$app->applicantid;
            }
            $recordset->close();

            $sql = 'SELECT MIN(q.id) AS firstid, s.labdefenceid, q.groupid
                      FROM {labdefence_slot_queues} q
                      JOIN {labdefence_slots} s ON s.id = q.slotid
                     WHERE q.groupid > 0
                  GROUP BY s.labdefenceid, q.groupid';
            $recordset = $DB->get_recordset_sql($sql);
            foreach ($recordset as $record) {
                $key = (int)$record->labdefenceid . ':' . (int)$record->groupid;
                if (!isset($representatives[$key])) {
                    $queue = $DB->get_record('labdefence_slot_queues', array('id' => (int)$record->firstid),
                        'applicantid', MUST_EXIST);
                    $representatives[$key] = (int)$queue->applicantid;
                }
            }
            $recordset->close();

            $updatedrows = 0;
            foreach ($representatives as $key => $applicantid) {
                [$labdefenceid, $groupid] = array_map('intval', explode(':', $key, 2));
                $slotids = $DB->get_fieldset_select('labdefence_slots', 'id', 'labdefenceid = :labdefenceid',
                    array('labdefenceid' => $labdefenceid));
                if (!$slotids) {
                    continue;
                }
                list($insql, $inparams) = $DB->get_in_or_equal($slotids, SQL_PARAMS_NAMED);
                $params = array_merge(array('groupid' => $groupid, 'applicantid' => $applicantid), $inparams);
                $where = 'groupid = :groupid AND applicantid <> :applicantid AND slotid ' . $insql;
                $appchanges = $DB->count_records_select('labdefence_slot_appointments', $where, $params);
                $queuechanges = $DB->count_records_select('labdefence_slot_queues', $where, $params);
                if ($appchanges) {
                    $DB->set_field_select('labdefence_slot_appointments', 'applicantid', $applicantid, $where, $params);
                }
                if ($queuechanges) {
                    $DB->set_field_select('labdefence_slot_queues', 'applicantid', $applicantid, $where, $params);
                }
                $updatedrows += (int)$appchanges + (int)$queuechanges;
            }
            $transaction->allow_commit();
            return $updatedrows;
        } catch (Throwable $e) {
            $transaction->rollback($e);
            throw $e;
        }
    };

    if ($oldversion < 2012081401) {

        // Changing precision of field grade on table labdefence to (10, 5).
        $table = new xmldb_table('labdefence');
        $field = new xmldb_field(
            'grade', XMLDB_TYPE_NUMBER, '10, 5', null, XMLDB_NOTNULL, null, '0',
            'relativedeadline'
        );

        // Launch change of precision, sign and the default value for field grade.
        $dbman->change_field_precision($table, $field);
        $dbman->change_field_unsigned($table, $field);
        $dbman->change_field_default($table, $field);

        // Lab Defence savepoint reached.
        upgrade_mod_savepoint(true, 2012081401, 'labdefence');
    }

    if ($oldversion < 2012081404) {

        // Changing precision of field grade on table labdefence to (10, 5).
        $table = new xmldb_table('labdefence_slot_appointments');
        $field = new xmldb_field(
            'grade', XMLDB_TYPE_NUMBER, '10, 5', null, null, null, null,
            'attended'
        );

        // Launch change of precision, sign and the default value for field grade.
        $dbman->change_field_precision($table, $field);
        $dbman->change_field_unsigned($table, $field);
        $dbman->change_field_default($table, $field);

        // Lab Defence savepoint reached.
        upgrade_mod_savepoint(true, 2012081404, 'labdefence');
    }

    if ($oldversion < 2012122601) {

        // Define index slots_eventid (not unique) to be dropped form labdefence_slots.
        $table = new xmldb_table('labdefence_slots');
        $index = new xmldb_index('slots_labdefenceid', XMLDB_INDEX_NOTUNIQUE, array('labdefenceid'));

        // Conditionally launch drop index slots_eventid.
        if ($dbman->index_exists($table, $index)) {
            $dbman->drop_index($table, $index);
        }

        // Define index slots_eventid (not unique) to be added to labdefence_slots.
        $index = new xmldb_index('slots_eventid', XMLDB_INDEX_NOTUNIQUE, array('eventid'));

        // Conditionally launch add index slots_eventid.
        if (!$dbman->index_exists($table, $index)) {
            $dbman->add_index($table, $index);
        }

        // Define key labdefence (foreign) to be added to labdefence_slots.
        $key = new xmldb_key('labdefence', XMLDB_KEY_FOREIGN, array('labdefenceid'), 'labdefence', array('id'));

        // Launch add key labdefence.
        $dbman->add_key($table, $key);

        // Define index slot_appointments_slotid (not unique) to be dropped form labdefence_slot_appointments.
        $table = new xmldb_table('labdefence_slot_appointments');
        $index = new xmldb_index('slot_appointments_slotid', XMLDB_INDEX_NOTUNIQUE, array('slotid'));

        // Conditionally launch drop index slot_appointments_slotid.
        if ($dbman->index_exists($table, $index)) {
            $dbman->drop_index($table, $index);
        }

        // Define index slot_appointments_eventid (not unique) to be added to labdefence_slot_appointments.
        $index = new xmldb_index('slot_appointments_eventid', XMLDB_INDEX_NOTUNIQUE, array('eventid'));

        // Conditionally launch add index slot_appointments_eventid.
        if (!$dbman->index_exists($table, $index)) {
            $dbman->add_index($table, $index);
        }

        // Define key slot (foreign) to be added to labdefence_slot_appointments.
        $key = new xmldb_key('slot', XMLDB_KEY_FOREIGN, array('slotid'), 'labdefence_slots', array('id'));

        // Launch add key slot.
        $dbman->add_key($table, $key);

        // Lab Defence savepoint reached.
        upgrade_mod_savepoint(true, 2012122601, 'labdefence');
    }

    if ($oldversion < 2013112900) {
        $table = new xmldb_table('labdefence');

        // Rename enableuntil field to duedate.
        $field = new xmldb_field('enableuntil', XMLDB_TYPE_INTEGER, '10', false, false, false, '0', 'enablefrom');
        if ($dbman->field_exists($table, $field)) {
            $dbman->rename_field($table, $field, 'duedate');
        }

        // Fename enablefrom to allowsubmissionsfromdate.
        $field = new xmldb_field('enablefrom', XMLDB_TYPE_INTEGER, '10', false, false, false, '0', 'emailteachers');
        if ($dbman->field_exists($table, $field)) {
            $dbman->rename_field($table, $field, 'allowregistrationsfromdate');
        }

        // Add field alwaysshowdescription.
        $field = new xmldb_field('alwaysshowdescription', XMLDB_TYPE_INTEGER, '2', false, false, false, '0', 'duedate');

        // Conditionally launch add field alwaysshowdescription.
        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
        }

        // Lab Defence savepoint reached.
        upgrade_mod_savepoint(true, 2013112900, 'labdefence');
    }

    if ($oldversion < 2013112901) {
        $table = new xmldb_table('labdefence');

        $field = new xmldb_field(
            'duedate', XMLDB_TYPE_INTEGER, '10',
            XMLDB_UNSIGNED, false, null, '0', 'allowregistrationsfromdate'
        );
        $dbman->change_field_notnull($table, $field);

        $field = new xmldb_field(
            'allowregistrationsfromdate', XMLDB_TYPE_INTEGER,
            '10', XMLDB_UNSIGNED, false, null, '0', 'emailteachers'
        );
        $dbman->change_field_notnull($table, $field);

        // Lab Defence savepoint reached.
        upgrade_mod_savepoint(true, 2013112901, 'labdefence');
    }

    if ($oldversion < 2013122300) {
        $DB->execute(
            'UPDATE mdl_log SET url = RIGHT(url, LOCATE("/", REVERSE(url))-1) ' .
            'WHERE module="labdefence" and url LIKE "http://%"'
        );

        // Lab Defence savepoint reached.
        upgrade_mod_savepoint(true, 2013122300, 'labdefence');
    }

    if ($oldversion < 2014032400) {

        $table = new xmldb_table('labdefence');

        $field = new xmldb_field(
            'duedate', XMLDB_TYPE_INTEGER,
            '10', XMLDB_UNSIGNED, false, null, '0', 'allowregistrationsfromdate'
        );
        $dbman->change_field_notnull($table, $field);

        $field = new xmldb_field(
            'allowregistrationsfromdate', XMLDB_TYPE_INTEGER,
            '10', XMLDB_UNSIGNED, false, null, '0', 'emailteachers'
        );
        $dbman->change_field_notnull($table, $field);

        // Lab Defence savepoint reached.
        upgrade_mod_savepoint(true, 2014032400, 'labdefence');
    }

    if ($oldversion < 2015012004) {

        // Changing precision of field grade on table labdefence to INT(10), like in all the other modules.
        $table = new xmldb_table('labdefence');
        $field = new xmldb_field('grade', XMLDB_TYPE_INTEGER, '10');

        // Launch change of precision, sign and the default value for field grade.
        $dbman->change_field_precision($table, $field);

        // Lab Defence savepoint reached.
        upgrade_mod_savepoint(true, 2015012004, 'labdefence');
    }

    if ($oldversion < 2015111900) {

        // Define field gap to be added to labdefence_slots.
        $table = new xmldb_table('labdefence_slots');
        $field = new xmldb_field('gap', XMLDB_TYPE_INTEGER, '4', null, null, null, null, 'duration');

        // Conditionally launch add field gap.
        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
        }
        // Lab Defence savepoint reached.
        upgrade_mod_savepoint(true, 2015111900, 'labdefence');
    }

    if ($oldversion < 2016041800) {

        // Define field queue to be added to labdefence.
        $table = new xmldb_table('labdefence');
        $field = new xmldb_field('queue', XMLDB_TYPE_INTEGER, '2', null, XMLDB_NOTNULL, null, '0', 'grade');

        // Conditionally launch add field queue.
        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
        }

        // Define table labdefence_slot_queues to be created.
        $table = new xmldb_table('labdefence_slot_queues');

        // Adding fields to table labdefence_slot_queues.
        $table->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE, null);
        $table->add_field('slotid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
        $table->add_field('userid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
        $table->add_field('groupid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
        $table->add_field('applicantid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
        $table->add_field('eventid', XMLDB_TYPE_INTEGER, '10', null, null, null, null);
        $table->add_field('notified', XMLDB_TYPE_INTEGER, '4', null, XMLDB_NOTNULL, null, '0');

        // Adding keys to table labdefence_slot_queues.
        $table->add_key('primary', XMLDB_KEY_PRIMARY, array('id'));
        $table->add_key('slot', XMLDB_KEY_FOREIGN, array('slotid'), 'labdefence_slots', array('id'));

        // Adding indexes to table labdefence_slot_queues.
        $table->add_index('slot_queue_userid', XMLDB_INDEX_NOTUNIQUE, array('userid'));
        $table->add_index('slot_queue_groupid', XMLDB_INDEX_NOTUNIQUE, array('groupid'));
        $table->add_index('slot_queue_eventid', XMLDB_INDEX_NOTUNIQUE, array('eventid'));

        // Conditionally launch create table for labdefence_slot_queues.
        if (!$dbman->table_exists($table)) {
            $dbman->create_table($table);
        }

        // Define field visibility to be added to labdefence.
        $table = new xmldb_table('labdefence');
        $field = new xmldb_field('visibility', XMLDB_TYPE_INTEGER, '4', null, XMLDB_NOTNULL, null, '0', 'queue');

        // Conditionally launch add field visibility.
        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
        }

        // Define field visibility to be added to labdefence_slots.
        $table = new xmldb_table('labdefence_slots');
        $field = new xmldb_field('visibility', XMLDB_TYPE_INTEGER, '4', null, XMLDB_NOTNULL, null, '0', 'gap');

        // Conditionally launch add field visibility.
        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
        }

        // Define field hidecalendar to be added to labdefence.
        $table = new xmldb_table('labdefence');
        $field = new xmldb_field('hidecalendar', XMLDB_TYPE_INTEGER, '4', null, null, null, '0', 'visibility');

        // Conditionally launch add field hidecalendar.
        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
        }

        // Drop field calendar of labdefence.
        $table = new xmldb_table('labdefence');
        $field = new xmldb_field('calendar');

        // Conditionally drop field calender.
        if ($dbman->field_exists($table, $field)) {
            $dbman->drop_field($table, $field);
        }

        // Lab Defence savepoint reached.
        upgrade_mod_savepoint(true, 2016041800, 'labdefence');
    }

    if ($oldversion < 2016060801) {

        // Define field teacherapplicantid and teacherapplicanttimemodified to be added to labdefence_slot_appointments.
        $table = new xmldb_table('labdefence_slot_appointments');
        $field = new xmldb_field('teacherapplicantid', XMLDB_TYPE_INTEGER, '10', null, null, null, null, 'allownewappointments');

        // Conditionally launch add field teacherapplicantid.
        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
        }

        $field = new xmldb_field('teacherapplicanttimemodified',
                XMLDB_TYPE_INTEGER, '10', null, null, null, null, 'teacherapplicantid');

        // Conditionally launch add field teacherapplicanttimemodified.
        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
        }

        // Lab Defence savepoint reached.
        upgrade_mod_savepoint(true, 2016060801, 'labdefence');
    }

    if ($oldversion < 2016062800) {

         // Changing precision of field duration on table labdefence_slots to INT(10).
        $table = new xmldb_table('labdefence_slots');
        $field = new xmldb_field('duration', XMLDB_TYPE_INTEGER, '10');

        // Launch change of precision, sign and the default value for field duration.
        $dbman->change_field_precision($table, $field);

        // Lab Defence savepoint reached.
        upgrade_mod_savepoint(true, 2016062800, 'labdefence');
    }

    if ($oldversion < 2017062300) {

        // Changing events created with labdefence version 3.2 and before to work with calender action events.

        include_once(dirname(__FILE__) . '/../locallib.php');

        $query = 'SELECT {labdefence_slot_appointments}.id appid, {labdefence_slots}.eventid, {labdefence_slots}.id slotid,
                  {labdefence_slots}.teacherid slotuser,
                  {labdefence_slot_appointments}.userid appuser,
                  {event}.userid eventuser,
                  {labdefence_slots}.labdefenceid
                  FROM {labdefence_slots} INNER JOIN {labdefence_slot_appointments} ON
                  {labdefence_slots}.id = {labdefence_slot_appointments}.slotid INNER JOIN {event} ON
                  {labdefence_slots}.eventid = {event}.id
                  WHERE {event}.modulename <> :modulename';
        $records = $DB->get_records_sql($query, array('modulename' => 'labdefence'));

        $query = "SELECT e.* FROM {event} e WHERE e.id = :eventid";

        foreach ($records as $record) {

            $event = $DB->get_record_sql($query, array("eventid" => $record->eventid));
            $courseid = $DB->get_field('labdefence', 'course', array ('id' => $record->labdefenceid));

            $event->type = CALENDAR_EVENT_TYPE_ACTION;
            $event->courseid = $courseid;
            $event->modulename = 'labdefence';

            if ($record->eventuser == $record->appuser) {
                $event->uuid = $record->appid;
                $event->eventtype = LABDEFENCE_CALENDAR_EVENTTYPE_APPOINTMENT;
            } else {
                if ($record->eventuser == $record->slotuser) {
                    $event->uuid = $record->slotid;
                    $event->eventtype = LABDEFENCE_CALENDAR_EVENTTYPE_SLOT;
                }
            }
            $update = $DB->update_record('event', $event);
            // Insert event-ds for the labdefence instance, if there is none yet.
            if (!$DB->get_field(
                'event', 'id', array ('modulename' => 'labdefence', 'instance' => $record->labdefenceid,
                'eventtype' => LABDEFENCE_CALENDAR_EVENTTYPE_INSTANCE)
            )) {
                labdefence_change_event_instance($record->labdefenceid);
            };
        }

        upgrade_mod_savepoint(true, 2017062300, 'labdefence');
    }

    if ($oldversion < 2017112201) {

        // Define field visible to be added to labdefence_slots.
        $table = new xmldb_table('labdefence_slots');
        $field = new xmldb_field('visible', XMLDB_TYPE_INTEGER, '4', null, XMLDB_NOTNULL, null, '1', 'notified');

        // Conditionally launch add field visibility.
        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
        }

        upgrade_mod_savepoint(true, 2017112201, 'labdefence');
    }

    if ($oldversion < 2018062602) {

        // Define table labdefence_slot_trainer to be created.
        $table = new xmldb_table('labdefence_slot_trainer');

        // Adding fields to table labdefence_slot_trainer.
        $table->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE, null);
        $table->add_field('slotid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
        $table->add_field('trainerid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
        $table->add_field('eventid', XMLDB_TYPE_INTEGER, '10', null, null, null, null);

        // Adding keys to table labdefence_slot_trainer.
        $table->add_key('primary', XMLDB_KEY_PRIMARY, array('id'));
        $table->add_key('slot', XMLDB_KEY_FOREIGN, array('slotid'), 'labdefence_slots', array('id'));
        $table->add_key('trainer', XMLDB_KEY_FOREIGN, array('trainerid'), 'user', array('id'));

        // Conditionally launch create table for labdefence_slot_trainer.
        if (!$dbman->table_exists($table)) {
            $dbman->create_table($table);
            // Shift field trainerid of table labdefence_slots to the new table labdefence_slot_trainer.
            $query = 'SELECT {labdefence_slots}.id slotid, {labdefence_slots}.teacherid, {labdefence_slots}.eventid
                      FROM {labdefence_slots}';
            $records = $DB->get_records_sql($query);

            $newrecord = new stdClass();

            foreach ($records as $record) {

                $newrecord->slotid = $record->slotid;
                $newrecord->trainerid = $record->teacherid;
                $newrecord->eventid = $record->eventid;
                $newid = $DB->insert_record('labdefence_slot_trainer', $newrecord);
            }

        }

        // Define index slots_userid (not unique) to be dropped form labdefence_slots.
        $table = new xmldb_table('labdefence_slots');
        $index = new xmldb_index('slots_userid', XMLDB_INDEX_NOTUNIQUE, array('teacherid'));
        $field = new xmldb_field('teacherid');

        // Conditionally launch drop index slots_userid.
        if ($dbman->index_exists($table, $index)) {
            $dbman->drop_index($table, $index);
        }

        // Conditionally drop field teacherid.
        if ($dbman->field_exists($table, $field)) {
            $dbman->drop_field($table, $field);
        }

        // Define field nocalendareventslotcreation to be added to labdefence.
        $table = new xmldb_table('labdefence');
        $field = new xmldb_field('nocalendareventslotcreation', XMLDB_TYPE_INTEGER, '4', null, null, null, '0', 'hidecalendar');

        // Conditionally launch add field nocalendareventslotcreation.
        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
        }

        // Define field coursegroup to be added to labdefence_slots.
        $table = new xmldb_table('labdefence_slots');
        $field = new xmldb_field('coursegroup', XMLDB_TYPE_INTEGER, '4', null, null, null, null, 'visible');
        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
        }

        // Define field includetraineringroups to be added to labdefence.
        $table = new xmldb_table('labdefence');
        $field = new xmldb_field('includetraineringroups', XMLDB_TYPE_INTEGER, '4', null, null, null, '0',
            'nocalendareventslotcreation');

        // Conditionally launch add field includetraineringroups.
        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
        }

        // Define fields singleslotprintfields to be added to labdefence.
        $field = new xmldb_field('singleslotprintfield0', XMLDB_TYPE_TEXT, null, null, null, null, null, 'includetraineringroups');
        // Conditionally launch add field singleslotprintfield0.
        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
        }
        $field = new xmldb_field('singleslotprintfield1', XMLDB_TYPE_TEXT, null, null, null, null, null, 'singleslotprintfield0');
        // Conditionally launch add field singleslotprintfield1.
        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
        }
        $field = new xmldb_field('singleslotprintfield2', XMLDB_TYPE_TEXT, null, null, null, null, null, 'singleslotprintfield1');
        // Conditionally launch add field singleslotprintfield2.
        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
        }
        $field = new xmldb_field('singleslotprintfield3', XMLDB_TYPE_TEXT, null, null, null, null, null, 'singleslotprintfield2');
        // Conditionally launch add field singleslotprintfield3.
        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
        }
        $field = new xmldb_field('singleslotprintfield4', XMLDB_TYPE_TEXT, null, null, null, null, null, 'singleslotprintfield3');
        // Conditionally launch add field singleslotprintfield4.
        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
        }
        $field = new xmldb_field('singleslotprintfield5', XMLDB_TYPE_TEXT, null, null, null, null, null, 'singleslotprintfield4');
        // Conditionally launch add field singleslotprintfield5.
        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
        }
        $field = new xmldb_field('singleslotprintfield6', XMLDB_TYPE_TEXT, null, null, null, null, null, 'singleslotprintfield5');
        // Conditionally launch add field singleslotprintfield6.
        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
        }
        $field = new xmldb_field('singleslotprintfield7', XMLDB_TYPE_TEXT, null, null, null, null, null, 'singleslotprintfield6');
        // Conditionally launch add field singleslotprintfield7.
        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
        }
        $field = new xmldb_field('singleslotprintfield8', XMLDB_TYPE_TEXT, null, null, null, null, null, 'singleslotprintfield7');
        // Conditionally launch add field singleslotprintfield8.
        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
        }
        $field = new xmldb_field('singleslotprintfield9', XMLDB_TYPE_TEXT, null, null, null, null, null, 'singleslotprintfield8');
        // Conditionally launch add field singleslotprintfield9.
        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
        }

        $sqlparams = array('modulename' => 'labdefence', 'eventtype' => 'Instance');
        $query = 'SELECT {event}.*
                  FROM {event}
                  WHERE {event}.modulename = :modulename AND {event}.eventtype = :eventtype AND {event}.timeduration > 0';
        $records = $DB->get_records_sql($query, $sqlparams);

        // Change old calendar instance events to new scheme: One event fromdate, one event todate, duration 0.
        foreach ($records as $record) {
            // Change the old events only if there is a duedate.
            if ($newtimestart = $DB->get_field('labdefence', 'duedate', array('id' => $record->instance))) {
                $newname = get_string('allowsubmissionstodate', 'labdefence') . ": " . $record->name;
                $record->timeduration = 0;
                $record->name = get_string('allowsubmissionsfromdate', 'labdefence') . ": " . $record->name;
                $DB->update_record('event', $record);
                $record->timestart = $newtimestart;
                $record->timesort = $newtimestart;
                $record->name = $newname;
                unset($record->id);
                $DB->insert_record('event', $record);
            }
        }

        upgrade_mod_savepoint(true, 2018062602, 'labdefence');

    }

    if ($oldversion < 2018081002) {

        // Changing precision of field coursegroup on table labdefence_slots to (10).
        $table = new xmldb_table('labdefence_slots');
        $field = new xmldb_field('coursegroup',  XMLDB_TYPE_INTEGER, '10');
        // Launch change of precision.
        $dbman->change_field_precision($table, $field);

        upgrade_mod_savepoint(true, 2018081002, 'labdefence');
    }

    if ($oldversion < 2018081003) {

        // Delete instance events where the underlaying module instances had been deleted.
        $select = "select distinct(e.id) as id from {event} e left join {labdefence} o ON e.instance = o.id
                    where e.modulename = :modulename and e.eventtype = :eventtype and o.id is null;";
        $parms = array('modulename' => 'labdefence', 'eventtype' => LABDEFENCE_CALENDAR_EVENTTYPE_INSTANCE);
        if ($ids = $DB->get_fieldset_sql($select, $parms)) {
            list($insql, $inparams) = $DB->get_in_or_equal($ids, SQL_PARAMS_NAMED);
            $select = "id $insql";
            $DB->delete_records_select('event', $select);
        }

        // Delete instance events where the timestart is 0.
        $select = 'modulename = :modulename AND eventtype = :eventtype AND timestart = 0';
        $parms = array('modulename' => 'labdefence', 'eventtype' => LABDEFENCE_CALENDAR_EVENTTYPE_INSTANCE);
        $DB->delete_records_select('event', $select, $parms);

        // Replace existing slot events and appointment events of future slots by new programmed events.

        // Delete old slot and appointment events.
        $select = 'modulename = :modulename AND (eventtype = :eventtype1 OR eventtype = :eventtype2)';
        $parms = array('modulename' => 'labdefence', 'eventtype1' => LABDEFENCE_CALENDAR_EVENTTYPE_SLOT,
            'eventtype2' => LABDEFENCE_CALENDAR_EVENTTYPE_APPOINTMENT);
        $DB->delete_records_select('event', $select, $parms);
        $DB->set_field('labdefence_slot_appointments', 'eventid', null);
        $DB->set_field('labdefence_slot_trainer', 'eventid', null);

        include_once(dirname(__FILE__) . '/../locallib.php');

        $now = time();

        $params = array('now' => $now);
        $query = "SELECT s.id, cm.id as cmid, o.nocalendareventslotcreation
                  FROM {labdefence_slots} s
                  INNER JOIN {labdefence} o ON s.labdefenceid = o.id
                  INNER JOIN {course_modules} cm ON o.id = cm.instance
                  INNER JOIN {modules} m ON cm.module = m.id
                  WHERE m.name = 'labdefence'
                  AND s.starttime > :now";

        $slots = $DB->get_records_sql($query, $params);

        foreach ($slots as $slot) {
            if ($apps = $DB->get_records('labdefence_slot_appointments', array('slotid' => $slot->id))) {
                $appointment = new stdClass();
                foreach ($apps as $app) {
                    $eventid = labdefence_add_event_appointment($slot->cmid, $app->id);
                    $app->eventid = $eventid;
                    $appointment->eventid = $eventid;
                    $appointment->id = $app->id;
                    $DB->update_record('labdefence_slot_appointments', $appointment);
                }
                labdefence_add_event_appointment_trainer($slot->cmid, $app);
            } else {
                if (!$slot->nocalendareventslotcreation) {
                    $trainerslot = new stdClass();
                    $slottrainers = $DB->get_records_select(
                        'labdefence_slot_trainer', 'slotid = :slotid', array('slotid' => $slot->id));
                    foreach ($slottrainers as $trainer) {
                        $trainerslot->id = $trainer->id;
                        $trainerslot->eventid = labdefence_add_event_slot($slot->cmid, $slot->id, $trainer->trainerid);
                        $DB->update_record('labdefence_slot_trainer', $trainerslot);
                    }
                }
            }
        }

        upgrade_mod_savepoint(true, 2018081003, 'labdefence');

    }

    if ($oldversion < 2019052700) {

        // Define field locationfieldmandatory to be added to labdefence.
        $table = new xmldb_table('labdefence');
        $field = new xmldb_field('locationfieldmandatory', XMLDB_TYPE_INTEGER, '4', null, null, null, '0',
            'nocalendareventslotcreation');

        // Conditionally launch add field locationfieldmandatory.
        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
        }

        upgrade_mod_savepoint(true, 2019052700, 'labdefence');
    }

    if ($oldversion < 2020020501) {

        $table = new xmldb_table('labdefence');
        $field = new xmldb_field('allowedprofilefieldsprint', XMLDB_TYPE_TEXT, null,
            null, null, null, null, 'singleslotprintfield9');
        // Conditionally launch add field allowedprofilefieldsprint. Github-issue #43.
        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
        }

        $field = new xmldb_field('enableprintslotuserfields', XMLDB_TYPE_INTEGER, '4', null,
            null, null, null, 'allowedprofilefieldsprint');
        // Conditionally launch add field enableprintslotuserfields. Github-issue #43.
        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
        }

        upgrade_mod_savepoint(true, 2020020501, 'labdefence');
    }

    if ($oldversion < 2020020502) {
        $sql = 'UPDATE {event} SET type=:type WHERE modulename=:modulename AND eventtype=:eventtype AND type=:oldtype';
        $params = [
            'type' => CALENDAR_EVENT_TYPE_ACTION,
            'modulename' => 'labdefence',
            'eventtype' => LABDEFENCE_CALENDAR_EVENTTYPE_APPOINTMENT,
            'oldtype' => CALENDAR_EVENT_TYPE_STANDARD,
        ];
        $DB->execute($sql, $params);
        $params['eventtype'] = LABDEFENCE_CALENDAR_EVENTTYPE_SLOT;
        $DB->execute($sql, $params);
        upgrade_mod_savepoint(true, 2020020502, 'labdefence');
    }

    if ($oldversion < 2021062301) {
        $table = new xmldb_table('labdefence');
        $field = new xmldb_field('visibility', XMLDB_TYPE_INTEGER, '4', null, false, null, '1', 'queue');
        $dbman->change_field_default($table, $field);
        $dbman->change_field_notnull($table, $field);

        $table = new xmldb_table('labdefence_slots');
        $field = new xmldb_field('visibility', XMLDB_TYPE_INTEGER, '4', null, false, null, '0', 'gap');
        $dbman->change_field_notnull($table, $field);
        $field = new xmldb_field('duration', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null, 'starttime');
        $dbman->change_field_notnull($table, $field);

        upgrade_mod_savepoint(true, 2021062301, 'labdefence');
    }

    if ($oldversion < 2023053100) {
        $table = new xmldb_table('labdefence');

        $field = new xmldb_field('userslotsmin', XMLDB_TYPE_INTEGER, '4', null, false, null, '1', 'enableprintslotuserfields');
        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
        }

        $field = new xmldb_field('userslotsmax', XMLDB_TYPE_INTEGER, '4', null, false, null, '1', 'userslotsmin');
        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
        }

        $field = new xmldb_field('gradeaggregationmethod', XMLDB_TYPE_INTEGER, '4', null, true, null, '1', 'grade');
        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
            $sql = 'UPDATE {labdefence} SET userslotsmin=1,userslotsmax=1,gradeaggregationmethod=2';
            $DB->execute($sql, []);
        }

        $field = new xmldb_field('scale', XMLDB_TYPE_INTEGER, '4', null, true, null, '0', 'gradeaggregationmethod');
        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
        }

        upgrade_mod_savepoint(true, 2023053100, 'labdefence');
    }

    if ($oldversion < 2024041502) {
        $table = new xmldb_table('labdefence');

        $field = new xmldb_field('synchronizegroupmembers', XMLDB_TYPE_INTEGER, '4', null, null, null, '0',
            'userslotsmax');
        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
        }

        $field = new xmldb_field('userslotsdailymax', XMLDB_TYPE_INTEGER, '4', null, false, null, '0', 'synchronizegroupmembers');
        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
        }

        $table = new xmldb_table('labdefence_slot_appointments');

        $field = new xmldb_field('registrationtime',
            XMLDB_TYPE_INTEGER, '10', null, true, null, '0', 'teacherapplicanttimemodified');

        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
        }

        upgrade_mod_savepoint(true, 2024041502, 'labdefence');
    }
    if ($oldversion < 2026062700) {
        // Preserve the mentor chosen by a participant while the booking is queued.
        $table = new xmldb_table('labdefence_slot_queues');
        $field = new xmldb_field('teacherapplicantid', XMLDB_TYPE_INTEGER, '10', null, null, null, null, 'notified');
        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
        }

        $table = new xmldb_table('labdefence_slot_appointments');
        $field = new xmldb_field('teacherapplicanteventid', XMLDB_TYPE_INTEGER, '10', null, null, null, null,
            'teacherapplicanttimemodified');
        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
        }

        upgrade_mod_savepoint(true, 2026062700, 'labdefence');
    }

    if ($oldversion < 2026062704) {
        // bookinglock serializes capacity and booking changes against the
        // labdefence_slots row on every Moodle-supported database.
        $slotstable = new xmldb_table('labdefence_slots');
        $field = new xmldb_field('bookinglock', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0', 'timemodified');
        if (!$dbman->field_exists($slotstable, $field)) {
            $dbman->add_field($slotstable, $field);
        }

        // Deduplicate inside a transaction before the unique indexes are added.
        // get_records_sql() keys results by the first selected column; use a
        // recordset instead so two duplicate pairs in the same slot cannot be
        // silently overwritten in PHP.
        $transaction = $DB->start_delegated_transaction();
        try {
            $tables = array(
                array('labdefence_slot_appointments', 'eventid'),
                array('labdefence_slot_queues', 'eventid'),
            );
            foreach ($tables as $tableinfo) {
                [$tablename, $eventfield] = $tableinfo;
                $sql = 'SELECT MIN(id) AS keepid, slotid, userid, COUNT(1) AS rowcount
                          FROM {' . $tablename . '}
                      GROUP BY slotid, userid
                        HAVING COUNT(1) > 1';
                $dupes = $DB->get_recordset_sql($sql);
                foreach ($dupes as $dupe) {
                    $rows = $DB->get_records($tablename,
                        array('slotid' => (int)$dupe->slotid, 'userid' => (int)$dupe->userid), 'id ASC');
                    foreach ($rows as $row) {
                        if ((int)$row->id === (int)$dupe->keepid) {
                            continue;
                        }
                        if (!empty($row->{$eventfield})) {
                            $DB->delete_records('event', array('id' => $row->{$eventfield}));
                        }
                        if ($tablename === 'labdefence_slot_appointments' && !empty($row->teacherapplicanteventid)) {
                            $DB->delete_records('event', array('id' => $row->teacherapplicanteventid));
                        }
                        $DB->delete_records($tablename, array('id' => $row->id));
                    }
                }
                $dupes->close();
            }

            $sql = 'SELECT MIN(id) AS keepid, slotid, trainerid, COUNT(1) AS rowcount
                      FROM {labdefence_slot_trainer}
                  GROUP BY slotid, trainerid
                    HAVING COUNT(1) > 1';
            $dupes = $DB->get_recordset_sql($sql);
            foreach ($dupes as $dupe) {
                $rows = $DB->get_records('labdefence_slot_trainer',
                    array('slotid' => (int)$dupe->slotid, 'trainerid' => (int)$dupe->trainerid), 'id ASC');
                foreach ($rows as $row) {
                    if ((int)$row->id === (int)$dupe->keepid) {
                        continue;
                    }
                    if (!empty($row->eventid)) {
                        $DB->delete_records('event', array('id' => $row->eventid));
                    }
                    $DB->delete_records('labdefence_slot_trainer', array('id' => $row->id));
                }
            }
            $dupes->close();

            // Do not attempt a UNIQUE index if a backend-specific anomaly left
            // a duplicate behind. The exception is explicit and happens before
            // any index DDL is attempted.
            $checks = array(
                array('labdefence_slot_appointments', 'userid'),
                array('labdefence_slot_queues', 'userid'),
                array('labdefence_slot_trainer', 'trainerid'),
            );
            foreach ($checks as $check) {
                [$tablename, $subjectfield] = $check;
                $remaining = $DB->get_record_sql('SELECT MIN(id) AS keepid
                                                     FROM {' . $tablename . '}
                                                 GROUP BY slotid, ' . $subjectfield . '
                                                   HAVING COUNT(1) > 1');
                if ($remaining) {
                    throw new moodle_exception('upgrade_deduplication_failed', 'labdefence');
                }
            }
            $transaction->allow_commit();
        } catch (Throwable $e) {
            $transaction->rollback($e);
            throw $e;
        }

        $table = new xmldb_table('labdefence_slot_appointments');
        $index = new xmldb_index('slot_appointments_slotuserid', XMLDB_INDEX_UNIQUE, array('slotid', 'userid'));
        if (!$dbman->index_exists($table, $index)) {
            $dbman->add_index($table, $index);
        }
        $table = new xmldb_table('labdefence_slot_queues');
        $index = new xmldb_index('slot_queue_slotuserid', XMLDB_INDEX_UNIQUE, array('slotid', 'userid'));
        if (!$dbman->index_exists($table, $index)) {
            $dbman->add_index($table, $index);
        }
        $table = new xmldb_table('labdefence_slot_trainer');
        $index = new xmldb_index('slot_trainer_slottrainer', XMLDB_INDEX_UNIQUE, array('slotid', 'trainerid'));
        if (!$dbman->index_exists($table, $index)) {
            $dbman->add_index($table, $index);
        }
        upgrade_mod_savepoint(true, 2026062704, 'labdefence');
    }

    if ($oldversion < 2026062705) {
        $updatedrows = $normalizegrouprepresentatives();
        mtrace('mod_labdefence: normalized ' . $updatedrows . ' historical group representative row(s).');
        upgrade_mod_savepoint(true, 2026062705, 'labdefence');
    }

    if ($oldversion < 2026062706) {
        // Re-run the idempotent normalization for sites already upgraded to r6;
        // this repairs any historical mixed applicantid rows before r7 starts
        // enforcing the representative through queue promotion.
        $updatedrows = $normalizegrouprepresentatives();
        mtrace('mod_labdefence: verified group representatives; updated ' . $updatedrows . ' row(s).');
        upgrade_mod_savepoint(true, 2026062706, 'labdefence');
    }

    if ($oldversion < 2026062708) {
        // r8 could leave duplicate appointment-owned selected-mentor calendar
        // events or leave no appointment-owned event after a selected persistent
        // trainer was removed. Reconcile each logical (slot, group, mentor)
        // scope through the same canonical lifecycle code used at runtime.
        require_once(__DIR__ . '/../locallib.php');
        $repaircount = 0;
        $sql = 'SELECT MIN(a.id) AS id, s.labdefenceid, a.slotid, a.groupid, a.teacherapplicantid
                  FROM {labdefence_slot_appointments} a
                  JOIN {labdefence_slots} s ON s.id = a.slotid
                 WHERE a.teacherapplicantid IS NOT NULL
              GROUP BY s.labdefenceid, a.slotid, a.groupid, a.teacherapplicantid
              ORDER BY s.labdefenceid ASC, a.slotid ASC, a.groupid ASC, a.teacherapplicantid ASC';
        // MIN(a.id) is the first selected field and is unique per grouped
        // scope, so get_records_sql() cannot overwrite distinct scopes in its
        // associative result. Materialise before Calendar writes: some DB
        // drivers do not permit DML while a recordset cursor remains open.
        $scopes = $DB->get_records_sql($sql);
        foreach ($scopes as $scope) {
            // Keep every scope atomic: a failed Calendar/DML update must not
            // clear some anchors while leaving its canonical event uncreated.
            // Moodle will abort the upgrade and retry this idempotent repair.
            $transaction = $DB->start_delegated_transaction();
            try {
                labdefence_refresh_selected_mentor_calendar_event((int)$scope->labdefenceid,
                    (int)$scope->slotid, (int)$scope->teacherapplicantid, (int)$scope->groupid);
                $transaction->allow_commit();
                $repaircount++;
            } catch (Throwable $e) {
                $transaction->rollback($e);
                throw $e;
            }
        }
        mtrace('mod_labdefence: reconciled ' . $repaircount . ' selected-mentor calendar scope(s).');
        upgrade_mod_savepoint(true, 2026062708, 'labdefence');
    }

    if ($oldversion < 2026062709) {
        // r9 established canonical selected-mentor events but did not serialize
        // two concurrent scope refreshes, and it could create group participant
        // events before groupid had been persisted. Reconcile anchors once more
        // through the now lock-protected lifecycle code and rewrite every group
        // participant event from its appointment row.
        require_once(__DIR__ . '/../locallib.php');

        $scopes = array();
        $sql = 'SELECT MIN(a.id) AS id, s.labdefenceid, a.slotid, a.groupid, a.teacherapplicantid
                  FROM {labdefence_slot_appointments} a
                  JOIN {labdefence_slots} s ON s.id = a.slotid
                 WHERE a.teacherapplicantid IS NOT NULL
              GROUP BY s.labdefenceid, a.slotid, a.groupid, a.teacherapplicantid
              ORDER BY s.labdefenceid ASC, a.slotid ASC, a.groupid ASC, a.teacherapplicantid ASC';
        $recordset = $DB->get_recordset_sql($sql);
        foreach ($recordset as $scope) {
            $scopes[] = $scope;
        }
        $recordset->close();

        $scopecount = 0;
        foreach ($scopes as $scope) {
            // labdefence_refresh_selected_mentor_calendar_event() holds the
            // mentor/scope locks before reading anchors and owns its delegated
            // transaction. On failure the upgrade aborts and this idempotent
            // repair is retried without leaving a partial scope mutation.
            labdefence_refresh_selected_mentor_calendar_event((int)$scope->labdefenceid,
                (int)$scope->slotid, (int)$scope->teacherapplicantid, (int)$scope->groupid);
            $scopecount++;
        }

        $participantrows = array();
        $sql = 'SELECT a.id, s.labdefenceid
                  FROM {labdefence_slot_appointments} a
                  JOIN {labdefence_slots} s ON s.id = a.slotid
                 WHERE a.groupid > 0
              ORDER BY s.labdefenceid ASC, a.id ASC';
        $recordset = $DB->get_recordset_sql($sql);
        foreach ($recordset as $row) {
            $participantrows[] = $row;
        }
        $recordset->close();

        $cmids = array();
        $participantcount = 0;
        foreach ($participantrows as $row) {
            $labdefenceid = (int)$row->labdefenceid;
            if (!isset($cmids[$labdefenceid])) {
                $labdefence = $DB->get_record('labdefence', array('id' => $labdefenceid), 'id, course', MUST_EXIST);
                $cm = get_coursemodule_from_instance('labdefence', $labdefence->id, $labdefence->course, false, MUST_EXIST);
                $cmids[$labdefenceid] = (int)$cm->id;
            }
            // labdefence_add_event_appointment() loads the persisted row, so
            // its groupid/group name and participant list now come from the
            // authoritative appointment data rather than r9's temporary 0.
            labdefence_add_event_appointment($cmids[$labdefenceid], (int)$row->id);
            $participantcount++;
        }

        mtrace('mod_labdefence: reconciled ' . $scopecount . ' selected-mentor calendar scope(s) and repaired '
            . $participantcount . ' group participant calendar event(s).');
        upgrade_mod_savepoint(true, 2026062709, 'labdefence');
    }

    if ($oldversion < 2026062710) {
        // r10 could leave participant-owned group events with an insertion-time
        // attendee list. Rebuild every persisted (labdefence, slot, group)
        // scope from labdefence_slot_appointments so production upgrades receive
        // the same complete-scope refresh as new group bookings and group sync.
        require_once(__DIR__ . '/../locallib.php');

        $scopes = array();
        $sql = 'SELECT s.labdefenceid, a.slotid, a.groupid
                  FROM {labdefence_slot_appointments} a
                  JOIN {labdefence_slots} s ON s.id = a.slotid
                 WHERE a.groupid > 0
              GROUP BY s.labdefenceid, a.slotid, a.groupid
              ORDER BY s.labdefenceid ASC, a.slotid ASC, a.groupid ASC';
        $recordset = $DB->get_recordset_sql($sql);
        foreach ($recordset as $scope) {
            $scopes[] = $scope;
        }
        $recordset->close();

        $repaircount = 0;
        foreach ($scopes as $scope) {
            $transaction = $DB->start_delegated_transaction();
            try {
                labdefence_refresh_group_participant_calendar_events((int)$scope->labdefenceid,
                    (int)$scope->slotid, (int)$scope->groupid);
                $transaction->allow_commit();
                $repaircount++;
            } catch (Throwable $e) {
                $transaction->rollback($e);
                throw $e;
            }
        }
        mtrace('mod_labdefence: rebuilt ' . $repaircount . ' existing-course-group participant calendar scope(s).');
        upgrade_mod_savepoint(true, 2026062710, 'labdefence');
    }


    if ($oldversion < 2026081801) {
        // R23: Lab Defence Mode schema. Existing activities stay in legacy mode
        // and historical appointment/queue rows deliberately keep labitemid NULL.
        $table = new xmldb_table('labdefence');
        $field = new xmldb_field('labdefencemode', XMLDB_TYPE_INTEGER, '1', null, XMLDB_NOTNULL, null, '0');
        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
        }
        $field = new xmldb_field('labdefencemaxactive', XMLDB_TYPE_INTEGER, '4', null, XMLDB_NOTNULL, null, '1');
        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
        }

        $table = new xmldb_table('labdefence_labitems');
        if (!$dbman->table_exists($table)) {
            $table->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE);
            $table->add_field('labdefenceid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL);
            $table->add_field('itemnumber', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL);
            $table->add_field('shortname', XMLDB_TYPE_CHAR, '100', null, XMLDB_NOTNULL);
            $table->add_field('name', XMLDB_TYPE_CHAR, '255', null, XMLDB_NOTNULL);
            $table->add_field('grademax', XMLDB_TYPE_NUMBER, '10,5', null, XMLDB_NOTNULL);
            $table->add_field('sortorder', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
            $table->add_field('enabled', XMLDB_TYPE_INTEGER, '1', null, XMLDB_NOTNULL, null, '1');
            $table->add_field('timecreated', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL);
            $table->add_field('timemodified', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL);
            $table->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
            $table->add_key('labdefence', XMLDB_KEY_FOREIGN, ['labdefenceid'], 'labdefence', ['id']);
            $table->add_index('labitems_org_itemnumber', XMLDB_INDEX_UNIQUE, ['labdefenceid', 'itemnumber']);
            $table->add_index('labitems_org_shortname', XMLDB_INDEX_UNIQUE, ['labdefenceid', 'shortname']);
            $table->add_index('labitems_org_enabled_sort', XMLDB_INDEX_NOTUNIQUE,
                ['labdefenceid', 'enabled', 'sortorder']);
            $dbman->create_table($table);
        }

        $table = new xmldb_table('labdefence_slot_appointments');
        $field = new xmldb_field('labitemid', XMLDB_TYPE_INTEGER, '10', null, null, null, null);
        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
        }
        // XMLDB foreign keys create their underlying index automatically. Do not add a
        // duplicate explicit index on labitemid: xmldb_table treats that as a key/index collision.
        $key = new xmldb_key('labitem', XMLDB_KEY_FOREIGN, ['labitemid'], 'labdefence_labitems', ['id']);
        $indexprobe = new xmldb_index('labitem_fk_probe', XMLDB_INDEX_NOTUNIQUE, ['labitemid']);
        if (!$dbman->index_exists($table, $indexprobe)) {
            $dbman->add_key($table, $key);
        }

        $table = new xmldb_table('labdefence_slot_queues');
        $field = new xmldb_field('labitemid', XMLDB_TYPE_INTEGER, '10', null, null, null, null);
        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
        }
        // As above, the foreign key owns the underlying labitemid index.
        $key = new xmldb_key('labitem', XMLDB_KEY_FOREIGN, ['labitemid'], 'labdefence_labitems', ['id']);
        $indexprobe = new xmldb_index('labitem_fk_probe', XMLDB_INDEX_NOTUNIQUE, ['labitemid']);
        if (!$dbman->index_exists($table, $indexprobe)) {
            $dbman->add_key($table, $key);
        }

        upgrade_mod_savepoint(true, 2026081801, 'labdefence');
    }

    if ($oldversion < 2026081802) {
        // R23: reusable meeting resources and materialized slot creation batches.
        $table = new xmldb_table('labdefence_meeting_resources');
        if (!$dbman->table_exists($table)) {
            $table->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE);
            $table->add_field('scope', XMLDB_TYPE_CHAR, '16', null, XMLDB_NOTNULL);
            $table->add_field('name', XMLDB_TYPE_CHAR, '255', null, XMLDB_NOTNULL);
            $table->add_field('type', XMLDB_TYPE_CHAR, '16', null, XMLDB_NOTNULL);
            $table->add_field('provider', XMLDB_TYPE_CHAR, '32', null, XMLDB_NOTNULL);
            $table->add_field('locationtext', XMLDB_TYPE_TEXT, null, null, null);
            $table->add_field('url', XMLDB_TYPE_TEXT, null, null, null);
            $table->add_field('owneruserid', XMLDB_TYPE_INTEGER, '10', null, null);
            $table->add_field('courseid', XMLDB_TYPE_INTEGER, '10', null, null);
            $table->add_field('labdefenceid', XMLDB_TYPE_INTEGER, '10', null, null);
            $table->add_field('isdefault', XMLDB_TYPE_INTEGER, '1', null, XMLDB_NOTNULL, null, '0');
            $table->add_field('enabled', XMLDB_TYPE_INTEGER, '1', null, XMLDB_NOTNULL, null, '1');
            $table->add_field('sortorder', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
            $table->add_field('timecreated', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL);
            $table->add_field('timemodified', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL);
            $table->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
            $table->add_key('owneruser', XMLDB_KEY_FOREIGN, ['owneruserid'], 'user', ['id']);
            $table->add_key('course', XMLDB_KEY_FOREIGN, ['courseid'], 'course', ['id']);
            $table->add_key('labdefence', XMLDB_KEY_FOREIGN, ['labdefenceid'], 'labdefence', ['id']);
            $table->add_index('meetingres_scope_user', XMLDB_INDEX_NOTUNIQUE, ['scope', 'owneruserid', 'enabled']);
            $table->add_index('meetingres_scope_course', XMLDB_INDEX_NOTUNIQUE, ['scope', 'courseid', 'enabled']);
            $table->add_index('meetingres_scope_org', XMLDB_INDEX_NOTUNIQUE, ['scope', 'labdefenceid', 'enabled']);
            $dbman->create_table($table);
        }

        $table = new xmldb_table('labdefence_slot_batches');
        if (!$dbman->table_exists($table)) {
            $table->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE);
            $table->add_field('labdefenceid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL);
            $table->add_field('createdby', XMLDB_TYPE_INTEGER, '10', null, null);
            $table->add_field('name', XMLDB_TYPE_CHAR, '255', null, null);
            $table->add_field('generationjson', XMLDB_TYPE_TEXT, null, null, null);
            $table->add_field('timezone', XMLDB_TYPE_CHAR, '64', null, XMLDB_NOTNULL);
            $table->add_field('requesttoken', XMLDB_TYPE_CHAR, '64', null, XMLDB_NOTNULL);
            $table->add_field('sourcebatchid', XMLDB_TYPE_INTEGER, '10', null, null);
            $table->add_field('timecreated', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL);
            $table->add_field('timemodified', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL);
            $table->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
            $table->add_key('labdefence', XMLDB_KEY_FOREIGN, ['labdefenceid'], 'labdefence', ['id']);
            $table->add_key('createdbyuser', XMLDB_KEY_FOREIGN, ['createdby'], 'user', ['id']);
            $table->add_key('sourcebatch', XMLDB_KEY_FOREIGN, ['sourcebatchid'], 'labdefence_slot_batches', ['id']);
            $table->add_index('slotbatches_org_time', XMLDB_INDEX_NOTUNIQUE, ['labdefenceid', 'timecreated']);
            $table->add_index('slotbatches_org_token', XMLDB_INDEX_UNIQUE, ['labdefenceid', 'requesttoken']);
            $dbman->create_table($table);
        }

        $table = new xmldb_table('labdefence_slots');
        $field = new xmldb_field('batchid', XMLDB_TYPE_INTEGER, '10', null, null, null, null);
        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
        }
        $field = new xmldb_field('meetingresourceid', XMLDB_TYPE_INTEGER, '10', null, null, null, null);
        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
        }
        // XMLDB foreign keys own their underlying indexes; explicit duplicate indexes are invalid.
        $key = new xmldb_key('batch', XMLDB_KEY_FOREIGN, ['batchid'], 'labdefence_slot_batches', ['id']);
        $indexprobe = new xmldb_index('batch_fk_probe', XMLDB_INDEX_NOTUNIQUE, ['batchid']);
        if (!$dbman->index_exists($table, $indexprobe)) {
            $dbman->add_key($table, $key);
        }
        $key = new xmldb_key('meetingresource', XMLDB_KEY_FOREIGN, ['meetingresourceid'],
            'labdefence_meeting_resources', ['id']);
        $indexprobe = new xmldb_index('meetingresource_fk_probe', XMLDB_INDEX_NOTUNIQUE, ['meetingresourceid']);
        if (!$dbman->index_exists($table, $indexprobe)) {
            $dbman->add_key($table, $key);
        }

        upgrade_mod_savepoint(true, 2026081802, 'labdefence');
    }

    if ($oldversion < 2026081803) {
        // R23: range/mentor indexes required by week/day schedule queries.
        $table = new xmldb_table('labdefence_slots');
        $index = new xmldb_index('slots_labdefence_starttime', XMLDB_INDEX_NOTUNIQUE, ['labdefenceid', 'starttime']);
        if (!$dbman->index_exists($table, $index)) {
            $dbman->add_index($table, $index);
        }

        $table = new xmldb_table('labdefence_slot_trainer');
        $index = new xmldb_index('slot_trainer_trainerslot', XMLDB_INDEX_NOTUNIQUE, ['trainerid', 'slotid']);
        if (!$dbman->index_exists($table, $index)) {
            $dbman->add_index($table, $index);
        }

        $table = new xmldb_table('labdefence_slot_appointments');
        $index = new xmldb_index('slot_appointments_slotteacher', XMLDB_INDEX_NOTUNIQUE,
            ['slotid', 'teacherapplicantid']);
        if (!$dbman->index_exists($table, $index)) {
            $dbman->add_index($table, $index);
        }

        $table = new xmldb_table('labdefence_slot_queues');
        $index = new xmldb_index('slot_queue_slotteacher', XMLDB_INDEX_NOTUNIQUE,
            ['slotid', 'teacherapplicantid']);
        if (!$dbman->index_exists($table, $index)) {
            $dbman->add_index($table, $index);
        }

        upgrade_mod_savepoint(true, 2026081803, 'labdefence');
    }


    if ($oldversion < 2026081804) {
        // R23: explicit re-defence permissions without overloading legacy allownewappointments.
        $table = new xmldb_table('labdefence_lab_reopens');
        if (!$dbman->table_exists($table)) {
            $table->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE);
            $table->add_field('labdefenceid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL);
            $table->add_field('labitemid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL);
            $table->add_field('subjecttype', XMLDB_TYPE_CHAR, '8', null, XMLDB_NOTNULL);
            $table->add_field('subjectid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL);
            $table->add_field('allowedby', XMLDB_TYPE_INTEGER, '10', null, null);
            $table->add_field('timecreated', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL);
            $table->add_field('timemodified', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL);
            $table->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
            $table->add_key('labdefence', XMLDB_KEY_FOREIGN, ['labdefenceid'], 'labdefence', ['id']);
            $table->add_key('labitem', XMLDB_KEY_FOREIGN, ['labitemid'], 'labdefence_labitems', ['id']);
            $table->add_key('allowedbyuser', XMLDB_KEY_FOREIGN, ['allowedby'], 'user', ['id']);
            $table->add_index('labreopen_subject', XMLDB_INDEX_UNIQUE,
                ['labdefenceid', 'labitemid', 'subjecttype', 'subjectid']);
            $dbman->create_table($table);
        }
        upgrade_mod_savepoint(true, 2026081804, 'labdefence');
    }


    if ($oldversion < 2026081901) {
        // R23.3 review hardening. No schema change: this savepoint ensures the
        // tightened capability archetypes/version contract are processed by a
        // normal Moodle plugin upgrade.
        upgrade_mod_savepoint(true, 2026081901, 'labdefence');
    }

    if ($oldversion < 2026081902) {
        // R23.4 hardening: generationjson is audit/provenance only. Older R23 builds
        // duplicated trainer ids, reusable-resource ids, meeting links, location and
        // comments into this opaque JSON. Materialized slot/trainer rows are the
        // authoritative data model, so remove those privacy-sensitive duplicates.
        $table = new xmldb_table('labdefence_slot_batches');
        if ($dbman->table_exists($table)) {
            $recordset = $DB->get_recordset('labdefence_slot_batches', null, '', 'id,generationjson');
            foreach ($recordset as $batch) {
                $decoded = json_decode((string)$batch->generationjson, true);
                if (!is_array($decoded)) {
                    $sanitized = '{}';
                } else {
                    $decoded['trainercount'] = count((array)($decoded['trainerids'] ?? []));
                    foreach (['trainerids', 'meetingresourceid', 'location', 'locationlink', 'comments', 'now'] as $key) {
                        unset($decoded[$key]);
                    }
                    $encoded = json_encode($decoded, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
                    $sanitized = is_string($encoded) ? $encoded : '{}';
                }
                if ($sanitized !== (string)$batch->generationjson) {
                    $DB->set_field('labdefence_slot_batches', 'generationjson', $sanitized, ['id' => $batch->id]);
                }
            }
            $recordset->close();
        }
        upgrade_mod_savepoint(true, 2026081902, 'labdefence');
    }

    if ($oldversion < 2026081903) {
        // R23.5 hardening: no schema change. This savepoint marks the security,
        // privacy, restore and schedule-builder contract fixes in this release.
        upgrade_mod_savepoint(true, 2026081903, 'labdefence');
    }

    if ($oldversion < 2026081904) {
        // R23.5.1 hotfix: upgrade.php used a non-existent database_manager::key_exists()
        // method in the R23 schema steps. No additional schema change is required here;
        // failed pre-savepoint upgrades safely rerun the guarded field/index/key steps above.
        upgrade_mod_savepoint(true, 2026081904, 'labdefence');
    }

    if ($oldversion < 2026081905) {
        // R23.5.2 XMLDB hotfix: remove duplicate explicit indexes which collided with
        // foreign-key definitions. XMLDB creates the underlying FK indexes automatically.
        // No destructive DB change is needed: installations which already materialized one
        // of those indexes keep it, and the earlier upgrade steps now preflight matching indexes.
        upgrade_mod_savepoint(true, 2026081905, 'labdefence');
    }

    if ($oldversion < 2026081906) {
        // R23.5.3 runtime/QA hotfix: lazy-load messaging helpers for internal queue
        // promotion paths and make item-level Gradebook lock reporting deterministic.
        // No schema change.
        upgrade_mod_savepoint(true, 2026081906, 'labdefence');
    }

    if ($oldversion < 2026081907) {
        // R23.5.4 deployment-integrity hotfix: no schema change. The release adds
        // source-integrity verification and corrects the overlap regression fixture.
        upgrade_mod_savepoint(true, 2026081907, 'labdefence');
    }

    if ($oldversion < 2026081908) {
        // R23.6 UX pass: no schema change. Consolidates Lab Defence scheduling controls,
        // fixes explicit All mentors filtering and improves student reschedule/lab UX.
        upgrade_mod_savepoint(true, 2026081908, 'labdefence');
    }

    if ($oldversion < 2026081909) {
        // R23.6 review1 hardening. Multi-active Lab Defence was exposed as configurable,
        // while reregister has a single source booking and is ambiguous above one active intent.
        // Normalize the v1 policy to the specification-safe value until a booking-selection UX exists.
        $DB->set_field_select('labdefence', 'labdefencemaxactive', 1,
            'labdefencemode = :labmode AND labdefencemaxactive <> :one',
            ['labmode' => 1, 'one' => 1]);
        upgrade_mod_savepoint(true, 2026081909, 'labdefence');
    }

    if ($oldversion < 2026082002) {
        // Product policy: reusable meeting resources are limited to Classroom and KonturTalk.
        // Preserve unsupported legacy rows for historical provenance/slot foreign keys, but make
        // them unavailable for future schedule creation and clear personal default flags.
        $table = new xmldb_table('labdefence_meeting_resources');
        if ($dbman->table_exists($table)) {
            $unsupported = "NOT ((type = :physical AND provider = :room)
"
                . " OR (type = :online AND provider = :konturtalk))";
            $params = [
                'physical' => 'physical',
                'room' => 'room',
                'online' => 'online',
                'konturtalk' => 'konturtalk',
            ];
            $DB->set_field_select('labdefence_meeting_resources', 'enabled', 0, $unsupported, $params);
            $DB->set_field_select('labdefence_meeting_resources', 'isdefault', 0, $unsupported, $params);
        }
        upgrade_mod_savepoint(true, 2026082002, 'labdefence');
    }

    if ($oldversion < 2026082003) {
        // R23.7 merged UX release: preserve the consolidated booking/runtime invariants while
        // applying the Classroom/KonturTalk resource policy and role-specific my.itmo-inspired
        // presentation layer. Record how many unsupported legacy resource rows remain preserved
        // (disabled) so administrators can audit the migration without deleting history.
        $table = new xmldb_table('labdefence_meeting_resources');
        if ($dbman->table_exists($table)) {
            $unsupported = "NOT ((type = :physical AND provider = :room)"
                . " OR (type = :online AND provider = :konturtalk))";
            $params = [
                'physical' => 'physical',
                'room' => 'room',
                'online' => 'online',
                'konturtalk' => 'konturtalk',
            ];
            $legacycount = (int)$DB->count_records_select('labdefence_meeting_resources', $unsupported, $params);
            set_config('legacymeetingresourcescount', $legacycount, 'labdefence');
        }
        upgrade_mod_savepoint(true, 2026082003, 'labdefence');
    }

    if ($oldversion < 2026082101) {
        // R23.8 production hardening: Assignment readiness is a cross-CM reference.
        // It is intentionally nullable and not a foreign key so deleting the linked
        // Assignment cannot make course-module deletion fail; runtime validation and
        // backup/restore remapping keep the reference safe.
        $table = new xmldb_table('labdefence_labitems');
        $field = new xmldb_field('assignmentcmid', XMLDB_TYPE_INTEGER, '10', null, null, null, null, 'grademax');
        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
        }
        $field = new xmldb_field('reportreadiness', XMLDB_TYPE_INTEGER, '1', null, XMLDB_NOTNULL, null, '0',
            'assignmentcmid');
        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
        }
        $index = new xmldb_index('labitems_assignmentcmid', XMLDB_INDEX_NOTUNIQUE, ['assignmentcmid']);
        if (!$dbman->index_exists($table, $index)) {
            $dbman->add_index($table, $index);
        }

        // The historical setting remains in schema for restore/backward compatibility,
        // but it is no longer a product control: Lab Defence policy is one active intent per lab.
        $DB->set_field_select('labdefence', 'labdefencemaxactive', 1,
            'labdefencemode = :labmode', ['labmode' => 1]);
        upgrade_mod_savepoint(true, 2026082101, 'labdefence');
    }


    if ($oldversion < 2026082202) {
        // R23.8.2 product simplification: Lab Defence no longer creates waiting queues.
        // Historical queue rows are intentionally preserved for audit/restore and may
        // still be promoted by compatibility paths, but the activity-level legacy queue
        // switch is normalized off for every Lab Defence instance.
        $DB->set_field_select('labdefence', 'queue', 0,
            'labdefencemode = :labmode', ['labmode' => 1]);
        upgrade_mod_savepoint(true, 2026082202, 'labdefence');
    }

    if ($oldversion < 2026082205) {
        // R23.8.5: activity-level Lab Defence teacher eligibility policy. Existing
        // activities stay open to every scheduled teacher; strict group routing is opt-in.
        $table = new xmldb_table('labdefence');
        $field = new xmldb_field('labdefenceteacherpolicy', XMLDB_TYPE_INTEGER, '1', null, XMLDB_NOTNULL, null, '0',
            'labdefencemaxactive');
        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
        }
        upgrade_mod_savepoint(true, 2026082205, 'labdefence');
    }

    if ($oldversion < 2026082301) {
        // R23.8.8 Planner refactor: no schema change. Adds the dynamic grade-item
        // mapping required by Moodle when editing activities with per-lab grade items,
        // the single-day/weekly planner UI and role-specific UX consolidation.
        upgrade_mod_savepoint(true, 2026082301, 'labdefence');
    }

    if ($oldversion < 2026082302) {
        // R23.8.9 Planner/notifications pass: no schema change. Replaces the
        // full-screen range modal with an anchored slider editor, hardens the
        // Builder properties panel, hides the redundant Lab Defence location
        // step when no real resource choice exists, and enables the compact
        // student lifecycle/reminder + teacher daily-digest notification model.
        upgrade_mod_savepoint(true, 2026082302, 'labdefence');
    }

    if ($oldversion < 2026082402) {
        // R23.8.12: one logical laboratory may be backed by several Assignment
        // reports/levels. The selected report variant is detected automatically
        // and captured on the booking so later report changes do not rewrite
        // defence history.
        $table = new xmldb_table('labdefence_labvariants');
        if (!$dbman->table_exists($table)) {
            $table->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE);
            $table->add_field('labitemid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL);
            $table->add_field('assignmentcmid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL);
            $table->add_field('shortname', XMLDB_TYPE_CHAR, '100', null, XMLDB_NOTNULL);
            $table->add_field('name', XMLDB_TYPE_CHAR, '255', null, XMLDB_NOTNULL);
            $table->add_field('sortorder', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
            $table->add_field('enabled', XMLDB_TYPE_INTEGER, '1', null, XMLDB_NOTNULL, null, '1');
            $table->add_field('timecreated', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL);
            $table->add_field('timemodified', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL);
            $table->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
            $table->add_key('labitem', XMLDB_KEY_FOREIGN, ['labitemid'], 'labdefence_labitems', ['id']);
            $table->add_index('labvariants_lab_assignment', XMLDB_INDEX_UNIQUE, ['labitemid', 'assignmentcmid']);
            $table->add_index('labvariants_lab_shortname', XMLDB_INDEX_UNIQUE, ['labitemid', 'shortname']);
            $table->add_index('labvariants_assignmentcmid', XMLDB_INDEX_NOTUNIQUE, ['assignmentcmid']);
            $table->add_index('labvariants_lab_enabled_sort', XMLDB_INDEX_NOTUNIQUE,
                ['labitemid', 'enabled', 'sortorder']);
            $dbman->create_table($table);
        }

        foreach (['labdefence_slot_appointments', 'labdefence_slot_queues'] as $tablename) {
            $table = new xmldb_table($tablename);
            $field = new xmldb_field('labvariantid', XMLDB_TYPE_INTEGER, '10', null, null, null, null, 'labitemid');
            if (!$dbman->field_exists($table, $field)) {
                $dbman->add_field($table, $field);
            }
            $key = new xmldb_key('labvariant', XMLDB_KEY_FOREIGN, ['labvariantid'],
                'labdefence_labvariants', ['id']);
            $indexprobe = new xmldb_index('labvariant_fk_probe', XMLDB_INDEX_NOTUNIQUE, ['labvariantid']);
            if (!$dbman->index_exists($table, $indexprobe)) {
                $dbman->add_key($table, $key);
            }
        }

        upgrade_mod_savepoint(true, 2026082402, 'labdefence');
    }

    if ($oldversion < 2026082404) {
        // R23.8.13 hotfix.2: no schema change. Fixes Lab Defence settings-form validation,
        // logical group grading propagation and small mod-form JavaScript regressions.
        upgrade_mod_savepoint(true, 2026082404, 'labdefence');
    }

    if ($oldversion < 2026082405) {
        // R23.8.13 hotfix.3: no schema change. Removes unconditional QuickForm validation from
        // Lab Defence-inapplicable userslotsmin/userslotsmax and eliminates their edit-form flicker.
        upgrade_mod_savepoint(true, 2026082405, 'labdefence');
    }

    if ($oldversion < 2026082601) {
        // R23.8.14 modernization: no schema change. Refreshes public branding, Moodle 5.x
        // activity metadata and removes deployment-specific sender defaults/deprecated error calls.
        upgrade_mod_savepoint(true, 2026082601, 'labdefence');
    }

    if ($oldversion < 2026082602) {
        // R23.8.15 standalone split: the fork now has its own Moodle component identity.
        // Fresh installs use the labdefence table family directly; no organizer data is touched.
        upgrade_mod_savepoint(true, 2026082602, 'labdefence');
    }

    if ($oldversion < 2026082603) {
        // R23.8.16: no schema change. Removes duplicate top-level schedule headings and
        // namespaces inherited global constants so mod_organizer can coexist safely.
        upgrade_mod_savepoint(true, 2026082603, 'labdefence');
    }

    if ($oldversion < 2026082604) {
        // R23.8.17: outbound notifications were removed from Lab Defence. Keep the
        // historical database columns for backup/restore compatibility, but neutralise
        // their values and remove obsolete plugin settings. Moodle's normal component
        // upgrade then reconciles db/messages.php (now empty) and deletes old providers.
        $DB->set_field('labdefence', 'emailteachers', 0);
        $DB->set_field('labdefence_slots', 'notificationtime', 0);

        foreach ([
            'notificationmode',
            'labdefencestudentreminders',
            'labdefenceteacherdigest',
            'labdefencedigesthour',
            'emailteachers',
            'digest',
            'template_student_subject',
            'template_student_body',
            'template_teacher_subject',
            'template_teacher_body',
            'template_teacher_unreg_subject',
            'template_teacher_unreg_body',
            'template_mailfromname',
            'template_mailfromaddress',
        ] as $configname) {
            unset_config($configname, 'labdefence');
        }

        upgrade_mod_savepoint(true, 2026082604, 'labdefence');
    }

    if ($oldversion < 2026082701) {
        // R23.9 standalone cleanup. The component is now permanently Lab Defence:
        // classic Organizer mode, waiting queues and outbound-notification state are retired.
        $DB->set_field('labdefence', 'labdefencemode', 1);
        $DB->set_field('labdefence', 'labdefencemaxactive', 1);
        $DB->set_field('labdefence', 'queue', 0);
        $DB->set_field('labdefence', 'userslotsmin', 0);
        $DB->set_field('labdefence', 'userslotsmax', 0);
        $DB->set_field('labdefence', 'gradeaggregationmethod', 0);

        // No new queue entries are created. Remove historical queue intents while retaining
        // the empty compatibility table because older backup/restore and helper code may read it.
        if ($dbman->table_exists(new xmldb_table('labdefence_slot_queues'))) {
            $queueeventids = $DB->get_fieldset_select('labdefence_slot_queues', 'eventid', 'eventid > 0');
            if ($queueeventids) {
                [$eventinsql, $eventparams] = $DB->get_in_or_equal(array_map('intval', $queueeventids));
                $DB->delete_records_select('event', "id {$eventinsql}", $eventparams);
            }
            $DB->delete_records('labdefence_slot_queues');
        }

        // Generic online meetings replace the deployment-specific KonturTalk provider.
        $DB->set_field_select('labdefence_meeting_resources', 'provider', 'generic',
            "type = :type AND provider = :provider", ['type' => 'online', 'provider' => 'konturtalk']);
        unset_config('konturtalkhosts', 'labdefence');

        // Remove notification-only storage. Restore code accepts old backups and discards these fields.
        $obsoletefields = [
            ['labdefence', 'emailteachers'],
            ['labdefence_slots', 'notificationtime'],
            ['labdefence_slots', 'notified'],
            ['labdefence_slot_appointments', 'notified'],
            ['labdefence_slot_queues', 'notified'],
        ];
        foreach ($obsoletefields as [$tablename, $fieldname]) {
            $table = new xmldb_table($tablename);
            if (!$dbman->table_exists($table)) {
                continue;
            }
            $field = new xmldb_field($fieldname);
            if ($dbman->field_exists($table, $field)) {
                $dbman->drop_field($table, $field);
            }
        }

        upgrade_mod_savepoint(true, 2026082701, 'labdefence');
    }

    if ($oldversion < 2026082702) {
        // R23.9 final: remove the compatibility queue schema and Organizer-only fields.
        // The preceding preview migration already stopped new queue writes; repeat event
        // cleanup here because an old backup may have been restored after that migration.
        $queuetable = new xmldb_table('labdefence_slot_queues');
        if ($dbman->table_exists($queuetable)) {
            $queueeventids = $DB->get_fieldset_select('labdefence_slot_queues', 'eventid', 'eventid > 0');
            if ($queueeventids) {
                [$eventinsql, $eventparams] = $DB->get_in_or_equal(array_map('intval', $queueeventids));
                $DB->delete_records_select('event', "id {$eventinsql}", $eventparams);
            }
            $dbman->drop_table($queuetable);
        }

        $labdefencetable = new xmldb_table('labdefence');
        foreach ([
            'queue',
            'userslotsmin',
            'userslotsmax',
            'gradeaggregationmethod',
            'labdefencemode',
            'labdefencemaxactive',
        ] as $fieldname) {
            $field = new xmldb_field($fieldname);
            if ($dbman->field_exists($labdefencetable, $field)) {
                $dbman->drop_field($labdefencetable, $field);
            }
        }

        upgrade_mod_savepoint(true, 2026082702, 'labdefence');
    }

    if ($oldversion < 2026082703) {
        // R23.9.1 is a code/UI-only release: clearer planner occupancy, week-aware
        // trainer schedule navigation, coordinator page polish and HTTP load tooling.
        upgrade_mod_savepoint(true, 2026082703, 'labdefence');
    }

    return true;
}
