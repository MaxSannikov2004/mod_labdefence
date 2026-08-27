<?php
// This file is part of Moodle - http://moodle.org/.

/**
 * Test data generator for mod_labdefence.
 *
 * @package   mod_labdefence
 * @category  test
 * @copyright 2026
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

/**
 * Lab Defence module data generator.
 */
class mod_labdefence_generator extends testing_module_generator {
    /**
     * Create an Lab Defence instance with deterministic defaults suitable for tests.
     *
     * @param array|stdClass|null $record
     * @param array|null $options
     * @return stdClass
     */
    public function create_instance($record = null, ?array $options = null) {
        $record = (object)(array)$record;
        $defaults = [
            'name' => 'Lab Defence ' . ($this->instancecount + 1),
            'intro' => '',
            'introformat' => FORMAT_HTML,
            'isgrouplabdefence' => 0,
            'emailteachers' => 0,
            // labdefence_add_instance() always creates/updates the instance calendar event,
            // and labdefence_change_event_instance() reads these properties directly.
            // Keep them explicitly present even though the DB columns are nullable.
            'allowregistrationsfromdate' => 0,
            'duedate' => 0,
            'alwaysshowdescription' => 0,
            'relativedeadline' => 0,
            'grade' => 0,
            'gradeaggregationmethod' => 0,
            'scale' => 0,
            'queue' => 0,
            'visibility' => 2,
            'hidecalendar' => 0,
            'nocalendareventslotcreation' => 1,
            'locationfieldmandatory' => 0,
            'includetraineringroups' => 0,
            'userslotsmin' => 0,
            'userslotsmax' => 0,
            'userslotsdailymax' => 0,
            'synchronizegroupmembers' => 0,
            'labdefencemode' => 0,
            'labdefencemaxactive' => 1,
            'labdefenceteacherpolicy' => 0,
        ];
        foreach ($defaults as $key => $value) {
            if (!property_exists($record, $key)) {
                $record->{$key} = $value;
            }
        }
        return parent::create_instance($record, $options);
    }

    /**
     * Create a materialized Lab Defence slot without calendar side effects.
     *
     * @param int|stdClass $labdefence
     * @param array $record
     * @return stdClass
     */
    public function create_slot($labdefence, array $record = []): stdClass {
        global $DB;
        $labdefenceid = is_object($labdefence) ? (int)$labdefence->id : (int)$labdefence;
        $defaults = [
            'labdefenceid' => $labdefenceid,
            'starttime' => time() + DAYSECS,
            'duration' => 15 * MINSECS,
            'gap' => 0,
            'location' => '',
            'locationlink' => '',
            'maxparticipants' => 1,
            'visibility' => 2,
            'availablefrom' => 0,
            'timemodified' => time(),
            'bookinglock' => 0,
            'notificationtime' => 0,
            'comments' => '',
            'teachervisible' => 1,
            'notified' => 0,
            'visible' => 1,
            'isgroupappointment' => 0,
        ];
        $slot = (object)array_merge($defaults, $record);
        $slot->id = (int)$DB->insert_record('labdefence_slots', $slot);
        return $slot;
    }

    /**
     * Attach a persistent trainer to a slot.
     *
     * @param int $slotid
     * @param int $trainerid
     * @return int
     */
    public function create_slot_trainer(int $slotid, int $trainerid): int {
        global $DB;
        return (int)$DB->insert_record('labdefence_slot_trainer', (object)[
            'slotid' => $slotid,
            'trainerid' => $trainerid,
        ]);
    }

    /**
     * Create a raw appointment fixture.
     *
     * @param int $slotid
     * @param int $userid
     * @param array $record
     * @return stdClass
     */
    public function create_appointment(int $slotid, int $userid, array $record = []): stdClass {
        global $DB;
        $defaults = [
            'slotid' => $slotid,
            'userid' => $userid,
            'groupid' => 0,
            'applicantid' => $userid,
            'attended' => null,
            'grade' => null,
            'feedback' => '',
            'comments' => '',
            'notified' => 0,
            'registrationtime' => time(),
        ];
        $appointment = (object)array_merge($defaults, $record);
        $appointment->id = (int)$DB->insert_record('labdefence_slot_appointments', $appointment);
        return $appointment;
    }

    /**
     * Create a raw queue fixture.
     *
     * @param int $slotid
     * @param int $userid
     * @param array $record
     * @return stdClass
     */
    public function create_queue(int $slotid, int $userid, array $record = []): stdClass {
        global $DB;
        $defaults = [
            'slotid' => $slotid,
            'userid' => $userid,
            'groupid' => 0,
            'applicantid' => $userid,
            'notified' => 0,
        ];
        $queue = (object)array_merge($defaults, $record);
        $queue->id = (int)$DB->insert_record('labdefence_slot_queues', $queue);
        return $queue;
    }
}
