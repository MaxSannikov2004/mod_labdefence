<?php
// This file is part of Moodle - http://moodle.org/.

defined('MOODLE_INTERNAL') || die();

/** Restore one Lab Defence activity including R23 lab/schedule configuration. */
class restore_labdefence_activity_structure_step extends restore_activity_structure_step {
    /** @var array<int,int> New batch id => old source batch id, resolved after all batch mappings exist. */
    private $pendingbatchsources = [];

    protected function define_structure() {
        $paths = [];
        $paths[] = new restore_path_element('labdefence', '/activity/labdefence');
        $paths[] = new restore_path_element('lab', '/activity/labdefence/labs/lab');
        $paths[] = new restore_path_element('labvariant', '/activity/labdefence/labs/lab/variants/variant');
        $paths[] = new restore_path_element('meetingresource', '/activity/labdefence/meetingresources/meetingresource');
        $paths[] = new restore_path_element('slotbatch', '/activity/labdefence/slotbatches/slotbatch');
        $paths[] = new restore_path_element('slot', '/activity/labdefence/slots/slot');

        if ($this->get_setting_value('userinfo')) {
            $paths[] = new restore_path_element('labreopen', '/activity/labdefence/labreopens/labreopen');
            $paths[] = new restore_path_element('appointment',
                '/activity/labdefence/slots/slot/appointments/appointment');
            $paths[] = new restore_path_element('trainer', '/activity/labdefence/slots/slot/trainers/trainer');
            $paths[] = new restore_path_element('queue', '/activity/labdefence/slots/slot/queues/queue');
        }
        return $this->prepare_activity_structure($paths);
    }

    protected function process_labdefence($data) {
        global $DB;
        $data = (object)$data;
        $data->course = $this->get_courseid();
        unset($data->emailteachers);
        $data->labdefencemode = 1;
        $data->labdefencemaxactive = 1;
        $data->queue = 0;
        $data->userslotsmin = 0;
        $data->userslotsmax = 0;
        $data->gradeaggregationmethod = 0;
        if (!isset($data->labdefenceteacherpolicy)) {
            $data->labdefenceteacherpolicy = 0;
        }
        if (isset($data->allowregistrationsfromdate)) {
            $data->allowregistrationsfromdate = $this->apply_date_offset($data->allowregistrationsfromdate);
        }
        if (isset($data->duedate)) {
            $data->duedate = $this->apply_date_offset($data->duedate);
        }
        $data->timemodified = time();
        if (!empty($data->grade) && $data->grade < 0) {
            $data->grade = -($this->get_mappingid('scale', abs($data->grade)));
        }
        $newitemid = $DB->insert_record('labdefence', $data);
        $this->apply_activity_instance($newitemid);
    }

    protected function process_lab($data) {
        global $DB;
        $data = (object)$data;
        $oldid = (int)$data->id;
        $data->labdefenceid = $this->get_new_parentid('labdefence');
        if (!empty($data->assignmentcmid)) {
            $oldassignmentcmid = (int)$data->assignmentcmid;
            $data->assignmentcmid = (int)$this->get_mappingid('course_module', $oldassignmentcmid) ?: null;
            if (!$data->assignmentcmid) {
                $data->reportreadiness = 0;
                $this->log('Lab Defence Lab Defence: linked Assignment CM ' . $oldassignmentcmid
                    . ' was not restored; link cleared and report readiness disabled.', backup::LOG_WARNING);
            }
        } else {
            $data->assignmentcmid = null;
            $data->reportreadiness = (int)($data->reportreadiness ?? 0);
        }
        $newid = $DB->insert_record('labdefence_labitems', $data);
        $this->set_mapping('labdefence_labitem', $oldid, $newid);
    }

    protected function process_labvariant($data) {
        global $DB;
        $data = (object)$data;
        $oldid = (int)$data->id;
        $oldlabitemid = (int)$data->labitemid;
        $data->labitemid = (int)$this->get_mappingid('labdefence_labitem', $oldlabitemid);
        if (!$data->labitemid) {
            throw new \moodle_exception('restorelabmappingmissing', 'labdefence', '', $oldlabitemid);
        }
        $oldassignmentcmid = (int)$data->assignmentcmid;
        $data->assignmentcmid = (int)$this->get_mappingid('course_module', $oldassignmentcmid);
        if (!$data->assignmentcmid) {
            // Preserve historical variant identity but keep it unavailable when
            // its Assignment was intentionally excluded from restore.
            $data->enabled = 0;
            $this->log('Lab Defence Lab Defence: variant Assignment CM ' . $oldassignmentcmid
                . ' was not restored; report level kept disabled for history.', backup::LOG_WARNING);
            // assignmentcmid is NOT NULL. A missing Assignment cannot be represented
            // safely as a live variant, so skip the config row; appointment mapping
            // will then be cleared below rather than pointing to another report.
            return;
        }
        $newid = $DB->insert_record('labdefence_labvariants', $data);
        $this->set_mapping('labdefence_labvariant', $oldid, $newid);
    }

    protected function process_meetingresource($data) {
        global $DB;
        $data = (object)$data;
        $oldid = (int)$data->id;
        // Activity backup contains Lab Defence-scoped resources only. Personal/course libraries are external
        // to the activity; materialized slots keep their immutable location/link snapshots without them.
        $data->scope = 'labdefence';
        $data->labdefenceid = $this->get_new_parentid('labdefence');
        $data->courseid = null;
        $data->owneruserid = null;
        if (($data->type ?? '') === 'online' && ($data->provider ?? '') === 'konturtalk') {
            $data->provider = 'generic';
        }
        $supported = (($data->type ?? '') === 'physical' && ($data->provider ?? '') === 'room')
            || (($data->type ?? '') === 'online' && in_array(($data->provider ?? ''), ['generic', 'konturtalk'], true));
        if (!$supported) {
            // Keep legacy resource ids available for restored slot provenance, but never expose
            // unsupported providers as reusable choices in the restored activity.
            $data->enabled = 0;
            $data->isdefault = 0;
        }
        $newid = $DB->insert_record('labdefence_meeting_resources', $data);
        $this->set_mapping('labdefence_meeting_resource', $oldid, $newid);
    }

    protected function process_slotbatch($data) {
        global $DB;
        $data = (object)$data;
        $oldid = (int)$data->id;
        $oldsourcebatchid = !empty($data->sourcebatchid) ? (int)$data->sourcebatchid : 0;
        $data->labdefenceid = $this->get_new_parentid('labdefence');
        $data->createdby = !empty($data->createdby) ? ($this->get_mappingid('user', $data->createdby) ?: null) : null;
        $data->generationjson = $this->remap_batch_generationjson((string)($data->generationjson ?? ''));
        // Resolve sourcebatchid after all batch mappings exist; source batches can occur later in the XML stream.
        $data->sourcebatchid = null;
        $newid = $DB->insert_record('labdefence_slot_batches', $data);
        $this->set_mapping('labdefence_slot_batch', $oldid, $newid);
        if ($oldsourcebatchid > 0) {
            $this->pendingbatchsources[(int)$newid] = $oldsourcebatchid;
        }
    }

    /**
     * Remap user/resource ids embedded in historical batch JSON and drop unavailable ids.
     *
     * @param string $json
     * @return string
     */
    private function remap_batch_generationjson(string $json): string {
        if ($json === '') {
            return '';
        }
        $decoded = json_decode($json, true);
        if (!is_array($decoded)) {
            return '{}';
        }
        if (isset($decoded['trainerids']) && is_array($decoded['trainerids'])) {
            $mapped = [];
            foreach ($decoded['trainerids'] as $olduserid) {
                $newuserid = (int)$this->get_mappingid('user', (int)$olduserid);
                if ($newuserid > 0) {
                    $mapped[] = $newuserid;
                }
            }
            $decoded['trainerids'] = array_values(array_unique($mapped));
        }
        if (!empty($decoded['meetingresourceid'])) {
            $decoded['meetingresourceid'] = (int)$this->get_mappingid(
                'labdefence_meeting_resource', (int)$decoded['meetingresourceid']
            ) ?: 0;
        }
        return json_encode($decoded, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    protected function process_slot($data) {
        global $DB;
        $data = (object)$data;
        $oldid = (int)$data->id;
        $data->labdefenceid = $this->get_new_parentid('labdefence');
        unset($data->notificationtime, $data->notified);
        // Slot starttime is an absolute course date and must follow the restore date offset.
        if (isset($data->starttime)) {
            $data->starttime = $this->apply_date_offset($data->starttime);
        }
        // availablefrom and notificationtime are relative durations in Lab Defence,
        // not absolute timestamps; applying a course date offset corrupts them.
        // timemodified is an audit timestamp, not a scheduled course date, so preserve it.
        if (!empty($data->batchid)) {
            $data->batchid = $this->get_mappingid('labdefence_slot_batch', $data->batchid) ?: null;
        }
        if (!empty($data->meetingresourceid)) {
            $data->meetingresourceid = $this->get_mappingid('labdefence_meeting_resource', $data->meetingresourceid) ?: null;
        }
        if (!empty($data->eventid)) {
            $data->eventid = $this->get_mappingid('event', $data->eventid) ?: 0;
        }
        $newid = $DB->insert_record('labdefence_slots', $data);
        $this->set_mapping('slot', $oldid, $newid);
    }

    protected function process_appointment($data) {
        global $DB;
        $data = (object)$data;
        $oldid = (int)$data->id;
        unset($data->notified);
        $data->slotid = $this->get_new_parentid('slot');
        $data->userid = !empty($data->userid) ? (int)$this->get_mappingid('user', $data->userid) : 0;
        $data->applicantid = !empty($data->applicantid) ? (int)$this->get_mappingid('user', $data->applicantid) : 0;
        $data->groupid = !empty($data->groupid) ? (int)$this->get_mappingid('group', $data->groupid) : 0;
        $data->teacherapplicantid = !empty($data->teacherapplicantid)
            ? (int)$this->get_mappingid('user', $data->teacherapplicantid) : null;
        if (!empty($data->labitemid)) {
            $oldlabitemid = (int)$data->labitemid;
            $data->labitemid = (int)$this->get_mappingid('labdefence_labitem', $oldlabitemid) ?: null;
            if (!$data->labitemid) {
                throw new \moodle_exception('restorelabmappingmissing', 'labdefence', '', $oldlabitemid);
            }
        }
        if (!empty($data->labvariantid)) {
            $oldlabvariantid = (int)$data->labvariantid;
            $data->labvariantid = (int)$this->get_mappingid('labdefence_labvariant', $oldlabvariantid) ?: null;
            if (!$data->labvariantid) {
                // The variant's Assignment may have been excluded from restore.
                // Keep the logical lab booking but do not remap it to a different level.
                $this->log('Lab Defence Lab Defence: captured variant ' . $oldlabvariantid
                    . ' was not restored; booking keeps its laboratory without a level.', backup::LOG_WARNING);
            }
        }
        if (!empty($data->eventid)) {
            $data->eventid = $this->get_mappingid('event', $data->eventid) ?: 0;
        }
        if (!empty($data->teacherapplicanteventid)) {
            $data->teacherapplicanteventid = $this->get_mappingid('event', $data->teacherapplicanteventid) ?: null;
        }

        $context = context_course::instance($this->get_courseid());
        // Every physical appointment row represents a real participant, including group bookings.
        // Do not create userid=0 placeholder rows when a user is not restored.
        $process = $data->userid && is_enrolled($context, $data->userid, 'mod/labdefence:register');
        if ($process) {
            $newid = $DB->insert_record('labdefence_slot_appointments', $data);
            $this->set_mapping('appointment', $oldid, $newid);
        }
    }

    protected function process_trainer($data) {
        global $DB;
        $data = (object)$data;
        $oldid = (int)$data->id;
        $data->slotid = $this->get_new_parentid('slot');
        $data->trainerid = !empty($data->trainerid) ? (int)$this->get_mappingid('user', $data->trainerid) : 0;
        if (!empty($data->eventid)) {
            $data->eventid = $this->get_mappingid('event', $data->eventid) ?: 0;
        }
        $context = context_course::instance($this->get_courseid());
        if ($data->trainerid && is_enrolled($context, $data->trainerid, 'mod/labdefence:leadslots')) {
            $newid = $DB->insert_record('labdefence_slot_trainer', $data);
            $this->set_mapping('trainer', $oldid, $newid);
        }
    }

    protected function process_queue($data) {
        global $DB;
        $data = (object)$data;
        $oldid = (int)$data->id;
        unset($data->notified);
        $data->slotid = $this->get_new_parentid('slot');
        $data->userid = !empty($data->userid) ? (int)$this->get_mappingid('user', $data->userid) : 0;
        $data->groupid = !empty($data->groupid) ? (int)$this->get_mappingid('group', $data->groupid) : 0;
        $data->applicantid = !empty($data->applicantid) ? (int)$this->get_mappingid('user', $data->applicantid) : 0;
        $data->teacherapplicantid = !empty($data->teacherapplicantid)
            ? (int)$this->get_mappingid('user', $data->teacherapplicantid) : null;
        if (!empty($data->labitemid)) {
            $oldlabitemid = (int)$data->labitemid;
            $data->labitemid = (int)$this->get_mappingid('labdefence_labitem', $oldlabitemid) ?: null;
            if (!$data->labitemid) {
                throw new \moodle_exception('restorelabmappingmissing', 'labdefence', '', $oldlabitemid);
            }
        }
        if (!empty($data->labvariantid)) {
            $oldlabvariantid = (int)$data->labvariantid;
            $data->labvariantid = (int)$this->get_mappingid('labdefence_labvariant', $oldlabvariantid) ?: null;
            if (!$data->labvariantid) {
                // The variant's Assignment may have been excluded from restore.
                // Keep the logical lab booking but do not remap it to a different level.
                $this->log('Lab Defence Lab Defence: captured variant ' . $oldlabvariantid
                    . ' was not restored; booking keeps its laboratory without a level.', backup::LOG_WARNING);
            }
        }
        if (!empty($data->eventid)) {
            $data->eventid = $this->get_mappingid('event', $data->eventid) ?: 0;
        }
        $context = context_course::instance($this->get_courseid());
        $process = $data->userid && is_enrolled($context, $data->userid, 'mod/labdefence:register');
        if ($process) {
            $newid = $DB->insert_record('labdefence_slot_queues', $data);
            $this->set_mapping('queue', $oldid, $newid);
        }
    }

    protected function process_labreopen($data) {
        global $DB;
        $data = (object)$data;
        $data->labdefenceid = $this->get_new_parentid('labdefence');
        $oldlabitemid = !empty($data->labitemid) ? (int)$data->labitemid : 0;
        $data->labitemid = $oldlabitemid
            ? (int)$this->get_mappingid('labdefence_labitem', $oldlabitemid) : 0;
        if ($oldlabitemid && !$data->labitemid) {
            throw new \moodle_exception('restorelabmappingmissing', 'labdefence', '', $oldlabitemid);
        }
        // allowedby is audit metadata and nullable by schema. Losing the teacher mapping
        // must not silently revoke a still-valid explicit reopen.
        $data->allowedby = !empty($data->allowedby)
            ? ((int)$this->get_mappingid('user', $data->allowedby) ?: null) : null;
        if ($data->subjecttype === 'group') {
            $oldsubjectid = !empty($data->subjectgroupid) ? (int)$data->subjectgroupid : (int)$data->subjectid;
            $data->subjectid = (int)$this->get_mappingid('group', $oldsubjectid);
        } else {
            $data->subjecttype = 'user';
            $oldsubjectid = !empty($data->subjectuserid) ? (int)$data->subjectuserid : (int)$data->subjectid;
            $data->subjectid = (int)$this->get_mappingid('user', $oldsubjectid);
        }
        unset($data->subjectuserid, $data->subjectgroupid);
        if ($data->labitemid && $data->subjectid) {
            $DB->insert_record('labdefence_lab_reopens', $data);
        }
    }

    /** Repair applicantid only when its original user was not restored and mapping became zero. */
    private function repair_unmapped_group_applicants(int $labdefenceid): void {
        global $DB;
        foreach (['labdefence_slot_appointments', 'labdefence_slot_queues'] as $table) {
            $rows = $DB->get_records_sql(
                "SELECT r.id, r.slotid, r.groupid
                   FROM {{$table}} r
                   JOIN {labdefence_slots} s ON s.id = r.slotid
                  WHERE s.labdefenceid = :labdefenceid AND r.groupid > 0 AND r.applicantid = 0
               ORDER BY r.id ASC",
                ['labdefenceid' => $labdefenceid]
            );
            foreach ($rows as $row) {
                $replacement = $DB->get_field_sql(
                    "SELECT MIN(r2.userid)
                       FROM {{$table}} r2
                      WHERE r2.slotid = :slotid AND r2.groupid = :groupid AND r2.userid > 0",
                    ['slotid' => (int)$row->slotid, 'groupid' => (int)$row->groupid]
                );
                if ($replacement) {
                    $DB->set_field_select($table, 'applicantid', (int)$replacement,
                        'slotid = :slotid AND groupid = :groupid AND applicantid = 0',
                        ['slotid' => (int)$row->slotid, 'groupid' => (int)$row->groupid]);
                }
            }
        }
    }

    protected function after_execute() {
        global $DB;
        $labdefenceid = $this->get_new_parentid('labdefence');

        foreach ($this->pendingbatchsources as $newbatchid => $oldsourcebatchid) {
            $newsourcebatchid = (int)$this->get_mappingid('labdefence_slot_batch', $oldsourcebatchid);
            if ($newsourcebatchid > 0) {
                $DB->set_field('labdefence_slot_batches', 'sourcebatchid', $newsourcebatchid, ['id' => $newbatchid]);
            }
        }
        $this->repair_unmapped_group_applicants((int)$labdefenceid);

        if ($labdefence = $DB->get_record('labdefence', ['id' => $labdefenceid])) {
            if (!empty($labdefence->labdefencemode)) {
                \mod_labdefence\local\labitem_manager::sync_grade_items($labdefence);
            }
        }
    }
}
