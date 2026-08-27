<?php
// This file is part of Moodle - http://moodle.org/.

defined('MOODLE_INTERNAL') || die();

/** Complete Lab Defence backup structure, including R22 hardening and R23 Lab Defence configuration. */
class backup_labdefence_activity_structure_step extends backup_activity_structure_step {
    protected function define_structure() {
        $labdefence = new backup_nested_element('labdefence', ['id'], [
            'course', 'name', 'intro', 'introformat', 'timemodified', 'isgrouplabdefence',
            'allowregistrationsfromdate', 'duedate', 'alwaysshowdescription', 'relativedeadline', 'grade',
            'gradeaggregationmethod', 'scale', 'queue', 'visibility', 'hidecalendar', 'nocalendareventslotcreation',
            'locationfieldmandatory', 'includetraineringroups',
            'singleslotprintfield0', 'singleslotprintfield1', 'singleslotprintfield2', 'singleslotprintfield3',
            'singleslotprintfield4', 'singleslotprintfield5', 'singleslotprintfield6', 'singleslotprintfield7',
            'singleslotprintfield8', 'singleslotprintfield9', 'allowedprofilefieldsprint', 'enableprintslotuserfields',
            'userslotsmin', 'userslotsmax', 'synchronizegroupmembers', 'userslotsdailymax',
            'labdefencemode', 'labdefencemaxactive', 'labdefenceteacherpolicy',
        ]);

        // Activity configuration is backed up even when userinfo=false.
        $labs = new backup_nested_element('labs');
        $lab = new backup_nested_element('lab', ['id'], [
            'labdefenceid', 'itemnumber', 'shortname', 'name', 'grademax', 'assignmentcmid', 'reportreadiness',
            'sortorder', 'enabled', 'timecreated', 'timemodified',
        ]);
        $variants = new backup_nested_element('variants');
        $variant = new backup_nested_element('variant', ['id'], [
            'labitemid', 'assignmentcmid', 'shortname', 'name', 'sortorder', 'enabled', 'timecreated', 'timemodified',
        ]);
        $resources = new backup_nested_element('meetingresources');
        $resource = new backup_nested_element('meetingresource', ['id'], [
            'scope', 'name', 'type', 'provider', 'locationtext', 'url', 'owneruserid', 'courseid', 'labdefenceid',
            'isdefault', 'enabled', 'sortorder', 'timecreated', 'timemodified',
        ]);
        $batches = new backup_nested_element('slotbatches');
        $batch = new backup_nested_element('slotbatch', ['id'], [
            'labdefenceid', 'createdby', 'name', 'generationjson', 'timezone', 'requesttoken', 'sourcebatchid',
            'timecreated', 'timemodified',
        ]);
        $reopens = new backup_nested_element('labreopens');
        $reopen = new backup_nested_element('labreopen', ['id'], [
            'labdefenceid', 'labitemid', 'subjecttype', 'subjectid', 'subjectuserid', 'subjectgroupid', 'allowedby',
            'timecreated', 'timemodified',
        ]);

        $slots = new backup_nested_element('slots');
        $slot = new backup_nested_element('slot', ['id'], [
            'labdefenceid', 'starttime', 'duration', 'gap', 'location', 'locationlink', 'maxparticipants',
            'visibility', 'availablefrom', 'timemodified', 'bookinglock', 'comments',
            'teachervisible', 'eventid', 'visible', 'coursegroup', 'batchid', 'meetingresourceid',
        ]);
        $appointments = new backup_nested_element('appointments');
        $appointment = new backup_nested_element('appointment', ['id'], [
            'slotid', 'userid', 'groupid', 'applicantid', 'attended', 'grade', 'feedback', 'comments', 'eventid',
            'allownewappointments', 'teacherapplicantid', 'teacherapplicanttimemodified',
            'teacherapplicanteventid', 'registrationtime', 'labitemid', 'labvariantid',
        ]);
        $queues = new backup_nested_element('queues');
        $queue = new backup_nested_element('queue', ['id'], [
            'slotid', 'userid', 'groupid', 'applicantid', 'eventid', 'teacherapplicantid', 'labitemid',
            'labvariantid',
        ]);
        $trainers = new backup_nested_element('trainers');
        $trainer = new backup_nested_element('trainer', ['id'], ['slotid', 'trainerid', 'eventid']);

        $labdefence->add_child($labs);
        $labs->add_child($lab);
        $lab->add_child($variants);
        $variants->add_child($variant);
        $labdefence->add_child($resources);
        $resources->add_child($resource);
        $labdefence->add_child($batches);
        $batches->add_child($batch);
        $labdefence->add_child($reopens);
        $reopens->add_child($reopen);
        $labdefence->add_child($slots);
        $slots->add_child($slot);
        $slot->add_child($appointments);
        $appointments->add_child($appointment);
        $slot->add_child($queues);
        $queues->add_child($queue);
        $slot->add_child($trainers);
        $trainers->add_child($trainer);

        $labdefence->set_source_table('labdefence', ['id' => backup::VAR_ACTIVITYID]);
        $lab->set_source_table('labdefence_labitems', ['labdefenceid' => backup::VAR_PARENTID]);
        $variant->set_source_table('labdefence_labvariants', ['labitemid' => backup::VAR_PARENTID]);
        // Only Lab Defence-scoped resources are activity configuration. Personal/course libraries are not cloned;
        // slots retain their location/link snapshots even when meetingresourceid cannot be restored.
        $resource->set_source_sql(
            "SELECT * FROM {labdefence_meeting_resources}
              WHERE labdefenceid = :labdefenceid AND scope = 'labdefence'",
            ['labdefenceid' => backup::VAR_PARENTID]
        );
        $slot->set_source_table('labdefence_slots', ['labdefenceid' => backup::VAR_PARENTID]);

        $userinfo = $this->get_setting_value('userinfo');
        if ($userinfo) {
            $batch->set_source_table('labdefence_slot_batches', ['labdefenceid' => backup::VAR_PARENTID]);
            $reopen->set_source_sql(
                "SELECT r.*,
                        CASE WHEN r.subjecttype = 'user' THEN r.subjectid ELSE NULL END AS subjectuserid,
                        CASE WHEN r.subjecttype = 'group' THEN r.subjectid ELSE NULL END AS subjectgroupid
                   FROM {labdefence_lab_reopens} r
                  WHERE r.labdefenceid = :labdefenceid",
                ['labdefenceid' => backup::VAR_PARENTID]
            );
            $appointment->set_source_table('labdefence_slot_appointments', ['slotid' => backup::VAR_PARENTID]);
            $queue->set_source_table('labdefence_slot_queues', ['slotid' => backup::VAR_PARENTID]);
            $trainer->set_source_table('labdefence_slot_trainer', ['slotid' => backup::VAR_PARENTID]);
        } else {
            // Creation batches are configuration/provenance and are restored without user data,
            // but creator ids and trainer ids embedded in generationjson must not leak into
            // a no-userinfo backup. Materialized slots remain fully functional on their own.
            $batch->set_source_sql(
                "SELECT id, labdefenceid, NULL AS createdby, NULL AS name, '{}' AS generationjson, timezone,
                        requesttoken, sourcebatchid, timecreated, timemodified
                   FROM {labdefence_slot_batches}
                  WHERE labdefenceid = :labdefenceid",
                ['labdefenceid' => backup::VAR_PARENTID]
            );
        }

        $lab->annotate_ids('course_module', 'assignmentcmid');
        $variant->annotate_ids('course_module', 'assignmentcmid');
        $resource->annotate_ids('user', 'owneruserid');
        if ($userinfo) {
            $batch->annotate_ids('user', 'createdby');
            $reopen->annotate_ids('user', 'allowedby');
            $reopen->annotate_ids('user', 'subjectuserid');
            $reopen->annotate_ids('group', 'subjectgroupid');
        }
        $slot->annotate_ids('event', 'eventid');
        $appointment->annotate_ids('user', 'userid');
        $appointment->annotate_ids('user', 'applicantid');
        $appointment->annotate_ids('user', 'teacherapplicantid');
        $appointment->annotate_ids('group', 'groupid');
        $appointment->annotate_ids('event', 'eventid');
        $appointment->annotate_ids('event', 'teacherapplicanteventid');
        $queue->annotate_ids('user', 'userid');
        $queue->annotate_ids('user', 'applicantid');
        $queue->annotate_ids('user', 'teacherapplicantid');
        $queue->annotate_ids('group', 'groupid');
        $queue->annotate_ids('event', 'eventid');
        $trainer->annotate_ids('user', 'trainerid');
        $trainer->annotate_ids('event', 'eventid');

        return $this->prepare_activity_structure($labdefence);
    }
}
