<?php
// This file is part of mod_labdefence for Moodle - http://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.
//
// Moodle is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with Moodle.  If not, see <http://www.gnu.org/licenses/>.

/**
 * Privacy class for requesting user data.
 *
 * @package    mod_labdefence
 * @author     Thomas Niedermaier
 * @copyright  2018 Academic Moodle Cooperation {@link http://www.academic-moodle-cooperation.org}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace mod_labdefence\privacy;

defined('MOODLE_INTERNAL') || die();

use core_privacy\local\metadata\collection;
use core_privacy\local\metadata\provider as metadataprovider;
use core_privacy\local\request\contextlist;
use core_privacy\local\request\plugin\provider as pluginprovider;
use core_privacy\local\request\user_preference_provider as preference_provider;
use core_privacy\local\request\writer;
use core_privacy\local\request\approved_contextlist;
use core_privacy\local\request\transform;
use core_privacy\local\request\helper;
use core_privacy\local\request\core_userlist_provider;
use core_privacy\local\request\userlist;
use core_privacy\local\request\approved_userlist;

/**
 * Privacy class for requesting user data.
 *
 * @package    mod_labdefence
 * @author     Thomas Niedermaier
 * @copyright  2018 Academic Moodle Cooperation {@link http://www.academic-moodle-cooperation.org}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class provider implements metadataprovider, pluginprovider, core_userlist_provider {
    /**
     * Provides meta data that is stored about a user with mod_labdefence
     *
     * @param  collection $collection A collection of meta data items to be added to.
     * @return  collection Returns the collection of metadata.
     */
    public static function get_metadata(collection $collection): collection {
        $labdefenceslotappointments = [
            'userid' => 'privacy:metadata:useridappointment',
            'groupid' => 'privacy:metadata:groupidappointment',
            'applicantid' => 'privacy:metadata:applicantidappointment',
            'attended' => 'privacy:metadata:attended',
            'grade' => 'privacy:metadata:grade',
            'feedback' => 'privacy:metadata:feedback',
            'comments' => 'privacy:metadata:comments',
            'teacherapplicantid' => 'privacy:metadata:teacherapplicantid',
            'teacherapplicanttimemodified' => 'privacy:metadata:teacherapplicanttimemodified',
            'labitemid' => 'privacy:metadata:labdefence_slot_appointments:labitemid',
            'labvariantid' => 'privacy:metadata:labdefence_slot_appointments:labvariantid',
        ];
        $labdefenceslotqueues = [
            'userid' => 'privacy:metadata:useridqueue',
            'groupid' => 'privacy:metadata:groupidqueue',
            'applicantid' => 'privacy:metadata:applicantidqueue',
            'teacherapplicantid' => 'privacy:metadata:teacherapplicantid',
            'labitemid' => 'privacy:metadata:labdefence_slot_queues:labitemid',
            'labvariantid' => 'privacy:metadata:labdefence_slot_queues:labvariantid',
        ];
        $labdefenceslottrainer = [
            'trainerid' => 'privacy:metadata:trainerid',
        ];

        $collection->add_database_table('labdefence_slot_appointments', $labdefenceslotappointments,
            'privacy:metadata:labdefenceslotappointments');
        $collection->add_database_table('labdefence_slot_queues', $labdefenceslotqueues,
            'privacy:metadata:labdefenceslotqueues');
        $collection->add_database_table('labdefence_slot_trainer', $labdefenceslottrainer,
            'privacy:metadata:labdefenceslottrainer');
        $collection->add_database_table('labdefence_meeting_resources', [
            'owneruserid' => 'privacy:metadata:labdefence_meeting_resources:owneruserid',
            'name' => 'privacy:metadata:labdefence_meeting_resources:name',
            'locationtext' => 'privacy:metadata:labdefence_meeting_resources:locationtext',
            'url' => 'privacy:metadata:labdefence_meeting_resources:url',
        ], 'privacy:metadata:labdefence_meeting_resources');
        $collection->add_database_table('labdefence_slot_batches', [
            'createdby' => 'privacy:metadata:labdefence_slot_batches:createdby',
            'name' => 'privacy:metadata:labdefence_slot_batches:name',
        ], 'privacy:metadata:labdefence_slot_batches');
        $collection->add_database_table('labdefence_lab_reopens', [
            'subjectid' => 'privacy:metadata:labdefence_lab_reopens:subjectid',
            'allowedby' => 'privacy:metadata:labdefence_lab_reopens:allowedby',
        ], 'privacy:metadata:labdefence_lab_reopens');

        return $collection;
    }

    /**
     * Returns all of the contexts that has information relating to the userid.
     *
     * @param  int $userid The user ID.
     * @return contextlist an object with the contexts related to a userid.
     */
    public static function get_contexts_for_userid(int $userid): contextlist {
        global $DB;

        $contextlist = new contextlist();

        // Keep each relation independent. An activity may contain queue or trainer data without any appointment rows.
        $sql = "SELECT DISTINCT ctx.id
                  FROM {course_modules} cm
                  JOIN {modules} m ON cm.module = m.id AND m.name = :modulename
                  JOIN {labdefence} o ON cm.instance = o.id
                  JOIN {context} ctx ON cm.id = ctx.instanceid AND ctx.contextlevel = :contextlevel
                  JOIN {labdefence_slots} s ON o.id = s.labdefenceid
                  JOIN {labdefence_slot_appointments} a ON s.id = a.slotid
                 WHERE a.userid = :userid OR a.applicantid = :userid OR a.teacherapplicantid = :userid";
        // Moodle named placeholders may not be reused, so use generated positional SQL for the user relation clauses below.
        $sql = str_replace(
            ['a.userid = :userid', 'a.applicantid = :userid', 'a.teacherapplicantid = :userid'],
            ['a.userid = :appointmentuserid', 'a.applicantid = :appointmentapplicantid',
                'a.teacherapplicantid = :appointmentteacherid'],
            $sql
        );
        $contextlist->add_from_sql($sql, [
            'modulename' => 'labdefence',
            'contextlevel' => CONTEXT_MODULE,
            'appointmentuserid' => $userid,
            'appointmentapplicantid' => $userid,
            'appointmentteacherid' => $userid,
        ]);

        $contextlist->add_from_sql(
            "SELECT DISTINCT ctx.id
               FROM {course_modules} cm
               JOIN {modules} m ON cm.module = m.id AND m.name = :modulename
               JOIN {labdefence} o ON cm.instance = o.id
               JOIN {context} ctx ON cm.id = ctx.instanceid AND ctx.contextlevel = :contextlevel
               JOIN {labdefence_slots} s ON o.id = s.labdefenceid
               JOIN {labdefence_slot_queues} q ON s.id = q.slotid
              WHERE q.userid = :queueuserid OR q.applicantid = :queueapplicantid OR q.teacherapplicantid = :queueteacherid",
            [
                'modulename' => 'labdefence',
                'contextlevel' => CONTEXT_MODULE,
                'queueuserid' => $userid,
                'queueapplicantid' => $userid,
                'queueteacherid' => $userid,
            ]
        );

        $contextlist->add_from_sql(
            "SELECT DISTINCT ctx.id
               FROM {course_modules} cm
               JOIN {modules} m ON cm.module = m.id AND m.name = :modulename
               JOIN {labdefence} o ON cm.instance = o.id
               JOIN {context} ctx ON cm.id = ctx.instanceid AND ctx.contextlevel = :contextlevel
               JOIN {labdefence_slots} s ON o.id = s.labdefenceid
               JOIN {labdefence_slot_trainer} t ON s.id = t.slotid
              WHERE t.trainerid = :trainerid",
            [
                'modulename' => 'labdefence',
                'contextlevel' => CONTEXT_MODULE,
                'trainerid' => $userid,
            ]
        );

        // Keep R23 user relations independent. Joining resources × batches × reopens
        // together can multiply rows dramatically in a semester-scale Lab Defence.
        $contextlist->add_from_sql(
            "SELECT DISTINCT ctx.id
               FROM {course_modules} cm
               JOIN {modules} m ON cm.module = m.id AND m.name = :modulename
               JOIN {labdefence} o ON cm.instance = o.id
               JOIN {context} ctx ON cm.id = ctx.instanceid AND ctx.contextlevel = :contextlevel
               JOIN {labdefence_meeting_resources} mr ON mr.labdefenceid = o.id
              WHERE mr.owneruserid = :owneruserid",
            [
                'modulename' => 'labdefence',
                'contextlevel' => CONTEXT_MODULE,
                'owneruserid' => $userid,
            ]
        );
        $contextlist->add_from_sql(
            "SELECT DISTINCT ctx.id
               FROM {course_modules} cm
               JOIN {modules} m ON cm.module = m.id AND m.name = :modulename
               JOIN {labdefence} o ON cm.instance = o.id
               JOIN {context} ctx ON cm.id = ctx.instanceid AND ctx.contextlevel = :contextlevel
               JOIN {labdefence_slot_batches} b ON b.labdefenceid = o.id
              WHERE b.createdby = :createdby",
            [
                'modulename' => 'labdefence',
                'contextlevel' => CONTEXT_MODULE,
                'createdby' => $userid,
            ]
        );
        $contextlist->add_from_sql(
            "SELECT DISTINCT ctx.id
               FROM {course_modules} cm
               JOIN {modules} m ON cm.module = m.id AND m.name = :modulename
               JOIN {labdefence} o ON cm.instance = o.id
               JOIN {context} ctx ON cm.id = ctx.instanceid AND ctx.contextlevel = :contextlevel
               JOIN {labdefence_lab_reopens} r ON r.labdefenceid = o.id
              WHERE r.allowedby = :allowedby
                    OR (r.subjecttype = :subjecttype AND r.subjectid = :reopensubjectid)",
            [
                'modulename' => 'labdefence',
                'contextlevel' => CONTEXT_MODULE,
                'allowedby' => $userid,
                'subjecttype' => 'user',
                'reopensubjectid' => $userid,
            ]
        );


        // User-scoped reusable resources are global to the user and may have no course/activity relation.
        if ($DB->record_exists('labdefence_meeting_resources', ['scope' => 'user', 'owneruserid' => $userid])) {
            $contextlist->add_system_context();
        }

        return $contextlist;
    }

    /**
     * Get the list of users who have data within a context.
     *
     * @param   userlist $userlist The userlist containing the list of users who have data in this context/plugin combination.
     */
    public static function get_users_in_context(userlist $userlist) {
        $context = $userlist->get_context();
        if ($context->contextlevel == CONTEXT_SYSTEM) {
            $userlist->add_from_sql(
                'owneruserid',
                "SELECT DISTINCT owneruserid
                   FROM {labdefence_meeting_resources}
                  WHERE scope = :scope AND owneruserid IS NOT NULL",
                ['scope' => 'user']
            );
            return;
        }
        if ($context->contextlevel != CONTEXT_MODULE) {
            return;
        }

        $params = [
            'modulename' => 'labdefence',
            'contextid' => $context->id,
            'contextlevel' => CONTEXT_MODULE,
        ];
        $base = " FROM {context} ctx
                  JOIN {course_modules} cm ON cm.id = ctx.instanceid
                  JOIN {modules} m ON m.id = cm.module AND m.name = :modulename
                  JOIN {labdefence} o ON o.id = cm.instance
                  JOIN {labdefence_slots} os ON o.id = os.labdefenceid";
        $where = " WHERE ctx.id = :contextid AND ctx.contextlevel = :contextlevel";

        // Appointment users (also fixes the historical {labdefence_appointments} table-name typo).
        $appointmentsql = "SELECT oa.userid, oa.applicantid, oa.teacherapplicantid" . $base .
            " JOIN {labdefence_slot_appointments} oa ON oa.slotid = os.id" . $where;
        $userlist->add_from_sql('userid', $appointmentsql, $params);
        $userlist->add_from_sql('applicantid', $appointmentsql, $params);
        $userlist->add_from_sql('teacherapplicantid', $appointmentsql, $params);

        $queuesql = "SELECT oq.userid, oq.applicantid, oq.teacherapplicantid" . $base .
            " JOIN {labdefence_slot_queues} oq ON oq.slotid = os.id" . $where;
        $userlist->add_from_sql('userid', $queuesql, $params);
        $userlist->add_from_sql('applicantid', $queuesql, $params);
        $userlist->add_from_sql('teacherapplicantid', $queuesql, $params);

        $trainersql = "SELECT ot.trainerid" . $base .
            " JOIN {labdefence_slot_trainer} ot ON ot.slotid = os.id" . $where;
        $userlist->add_from_sql('trainerid', $trainersql, $params);

        // Creator/owner references introduced by R23.
        $resourcesql = "SELECT mr.owneruserid
                          FROM {context} ctx
                          JOIN {course_modules} cm ON cm.id = ctx.instanceid
                          JOIN {modules} m ON m.id = cm.module AND m.name = :modulename
                          JOIN {labdefence} o ON o.id = cm.instance
                          JOIN {labdefence_meeting_resources} mr ON mr.labdefenceid = o.id
                         WHERE ctx.id = :contextid AND ctx.contextlevel = :contextlevel";
        $userlist->add_from_sql('owneruserid', $resourcesql, $params);

        $batchsql = "SELECT b.createdby
                       FROM {context} ctx
                       JOIN {course_modules} cm ON cm.id = ctx.instanceid
                       JOIN {modules} m ON m.id = cm.module AND m.name = :modulename
                       JOIN {labdefence} o ON o.id = cm.instance
                       JOIN {labdefence_slot_batches} b ON b.labdefenceid = o.id
                      WHERE ctx.id = :contextid AND ctx.contextlevel = :contextlevel";
        $userlist->add_from_sql('createdby', $batchsql, $params);

        $reopenbase = " FROM {context} ctx
                        JOIN {course_modules} cm ON cm.id = ctx.instanceid
                        JOIN {modules} m ON m.id = cm.module AND m.name = :modulename
                        JOIN {labdefence} o ON o.id = cm.instance
                        JOIN {labdefence_lab_reopens} r ON r.labdefenceid = o.id
                       WHERE ctx.id = :contextid AND ctx.contextlevel = :contextlevel";
        $userlist->add_from_sql('allowedby', 'SELECT r.allowedby' . $reopenbase, $params);
        $userlist->add_from_sql('subjectid', 'SELECT r.subjectid' . $reopenbase . " AND r.subjecttype = 'user'", $params);
    }

    /**
     * Write out the user data filtered by contexts.
     *
     *
     * @param approved_contextlist $contextlist contexts that we are writing data out from.
     * @throws \dml_exception
     * @throws \coding_exception
     */
    public static function export_user_data(approved_contextlist $contextlist) {
        global $DB;

        $contexts = $contextlist->get_contexts();

        if (empty($contexts)) {
            return;
        }

        $user = $contextlist->get_user();
        $modulecontextids = [];
        $hassystemcontext = false;
        foreach ($contexts as $approvedcontext) {
            if ($approvedcontext->contextlevel == CONTEXT_MODULE) {
                $modulecontextids[] = (int)$approvedcontext->id;
            } else if ($approvedcontext->contextlevel == CONTEXT_SYSTEM) {
                $hassystemcontext = true;
            }
        }

        $labdefences = [];
        if ($modulecontextids) {
            list($contextsql, $contextparams) = $DB->get_in_or_equal($modulecontextids, SQL_PARAMS_NAMED, 'privacyctx');
            $sql = "SELECT c.id AS contextid, o.id AS labdefenceid, cm.id AS cmid
                      FROM {context} c
                      JOIN {course_modules} cm ON cm.id = c.instanceid
                      JOIN {labdefence} o ON o.id = cm.instance
                     WHERE c.id {$contextsql}";
            $labdefences = $DB->get_records_sql($sql, $contextparams);
        }

        foreach ($labdefences as $labdefence) {
            $context = \context_module::instance($labdefence->cmid);

            // Check that the context is a module context.
            if ($context->contextlevel != CONTEXT_MODULE) {
                continue;
            }

            $labdefencedata = helper::get_context_data($context, $user);

            writer::with_context($context)->export_data([], $labdefencedata);

            static::export_appointments($context, $labdefence, $user);
            static::export_r23_audit_data($context, (int)$labdefence->labdefenceid, $user);

        }

        if ($hassystemcontext) {
            $resources = $DB->get_records('labdefence_meeting_resources', [
                'scope' => 'user',
                'owneruserid' => $user->id,
            ], 'id ASC', 'id,name,locationtext,url,type,provider,isdefault,enabled,timecreated,timemodified');
            $systemcontext = \context_system::instance();
            foreach ($resources as $resource) {
                writer::with_context($systemcontext)->export_data(
                    ['Lab Defence meeting resources', 'resource ' . $resource->id],
                    (object)[
                        'name' => $resource->name,
                        'location' => $resource->locationtext,
                        'url' => $resource->url,
                        'type' => $resource->type,
                        'provider' => $resource->provider,
                        'default' => transform::yesno($resource->isdefault),
                        'enabled' => transform::yesno($resource->enabled),
                        'created' => transform::datetime($resource->timecreated),
                        'modified' => transform::datetime($resource->timemodified),
                    ]
                );
            }
        }

        static::export_user_preferences($user->id);
    }

    /**
     * Export R23 audit/configuration rows which contain this user's identity.
     *
     * @param \context_module $context
     * @param int $labdefenceid
     * @param \stdClass $user
     */
    private static function export_r23_audit_data(\context_module $context, int $labdefenceid, \stdClass $user): void {
        global $DB;

        $batches = $DB->get_records('labdefence_slot_batches', [
            'labdefenceid' => $labdefenceid,
            'createdby' => (int)$user->id,
        ], 'id ASC', 'id,name,timezone,timecreated,timemodified');
        foreach ($batches as $batch) {
            writer::with_context($context)->export_data(
                ['Schedule creation batches', 'batch ' . $batch->id],
                (object)[
                    'name' => $batch->name,
                    'timezone' => $batch->timezone,
                    'created' => transform::datetime($batch->timecreated),
                    'modified' => transform::datetime($batch->timemodified),
                ]
            );
        }

        $reopens = $DB->get_records_sql(
            "SELECT r.*, li.name AS labname, li.shortname AS labshortname
               FROM {labdefence_lab_reopens} r
               JOIN {labdefence_labitems} li ON li.id = r.labitemid
              WHERE r.labdefenceid = :labdefenceid
                AND (r.allowedby = :allowedby OR (r.subjecttype = :subjecttype AND r.subjectid = :subjectid))
           ORDER BY r.id ASC",
            [
                'labdefenceid' => $labdefenceid,
                'allowedby' => (int)$user->id,
                'subjecttype' => 'user',
                'subjectid' => (int)$user->id,
            ]
        );
        foreach ($reopens as $reopen) {
            $roles = [];
            if ((int)$reopen->allowedby === (int)$user->id) {
                $roles[] = 'authorized by user';
            }
            if ($reopen->subjecttype === 'user' && (int)$reopen->subjectid === (int)$user->id) {
                $roles[] = 'reopen subject';
            }
            writer::with_context($context)->export_data(
                ['Lab defence reopen permissions', 'reopen ' . $reopen->id],
                (object)[
                    'laboratory' => $reopen->labname,
                    'shortname' => $reopen->labshortname,
                    'relation' => implode(', ', $roles),
                    'created' => transform::datetime($reopen->timecreated),
                    'modified' => transform::datetime($reopen->timemodified),
                ]
            );
        }
    }

    /**
     * Stores the user preferences related to mod_labdefence.
     *
     * @param  int $userid The user ID that we want the preferences for.
     * @throws \dml_exception
     * @throws \coding_exception
     */
    public static function export_user_preferences(int $userid) {
        $context = \context_system::instance();
    }

    /**
     * Fetches all of the user's appointments and adds them to the export
     *
     * @param  \context $context
     * @param  $labdefence
     * @param  \stdClass $user
     * @param  array $path Current directory path that we are exporting to.
     * @throws \dml_exception
     */
    protected static function export_appointments(\context $context, $labdefence, \stdClass $user) {
        global $DB;

        // Fetch all appointments of participants or trainers.
        $params = [
            'guserid' => $user->id,
            'labdefence' => $labdefence->labdefenceid,
            'useridappointment' => $user->id,
            'guserid2' => $user->id,
            'labdefence2' => $labdefence->labdefenceid,
            'useridqueue' => $user->id,
            'labdefence3' => $labdefence->labdefenceid,
            'teacherapplicantid' => $user->id,
            'labdefence4' => $labdefence->labdefenceid,
            'trainerid' => $user->id,
        ];

        $sql = "
                  SELECT 1 as participant, 0 as inqueue, 0 as teacherapplicant, 0 as teacher, a.id, a.attended, a.grade,
                  a.comments, a.teacherapplicanttimemodified, a.teacherapplicantid, s.starttime,
                  s.duration, s.location, gm.groupid, g.name as groupname, a.applicantid, a.allownewappointments, a.userid, a.labitemid, li.name AS labname, li.shortname AS labshortname,
                  a.labvariantid, lv.shortname AS labvariantshortname
                  FROM {labdefence_slot_appointments} a
                  JOIN {labdefence_slots} s ON s.id = a.slotid
                  JOIN {labdefence} o ON s.labdefenceid = o.id
                  LEFT JOIN {labdefence_labitems} li ON li.id = a.labitemid
                  LEFT JOIN {labdefence_labvariants} lv ON lv.id = a.labvariantid
                  LEFT JOIN {groups_members} gm ON gm.userid = :guserid AND gm.groupid = a.groupid
                  LEFT JOIN {groups} g ON gm.groupid = g.id
                  WHERE
                      o.id = :labdefence
                      AND (
                      a.userid = :useridappointment
                      )

                  UNION

                  SELECT 0 as participant, 1 as inqueue, 0 as teacherapplicant, 0 as teacher, q.id, 0 as attended, 0 as grade,
                  '' as comments, null as teacherapplicanttimemodified, 0 as teacherapplicantid, s.starttime,
                  s.duration, s.location, gm.groupid, g.name as groupname, q.applicantid, 0 as allownewappointments, q.userid, q.labitemid, li.name AS labname, li.shortname AS labshortname,
                  q.labvariantid, lv.shortname AS labvariantshortname
                  FROM {labdefence_slot_queues} q
                  JOIN {labdefence_slots} s ON s.id = q.slotid
                  JOIN {labdefence} o ON s.labdefenceid = o.id
                  LEFT JOIN {labdefence_labitems} li ON li.id = q.labitemid
                  LEFT JOIN {labdefence_labvariants} lv ON lv.id = q.labvariantid
                  LEFT JOIN {groups_members} gm ON gm.userid = :guserid2 AND gm.groupid = q.groupid
                  LEFT JOIN {groups} g ON gm.groupid = g.id
                  WHERE
                      o.id = :labdefence2
                      AND (
                      q.userid = :useridqueue
                      )

                  UNION

                  SELECT 0 as participant, 0 as inqueue, 1 as teacherapplicant, 0 as teacher, a.id, a.attended, a.grade,
                  a.comments, a.teacherapplicanttimemodified, a.teacherapplicantid, s.starttime,
                  s.duration, s.location, 0 as groupid, '' as groupname, a.applicantid, a.allownewappointments, a.userid, a.labitemid, li.name AS labname, li.shortname AS labshortname,
                  a.labvariantid, lv.shortname AS labvariantshortname
                  FROM {labdefence_slot_appointments} a
                  JOIN {labdefence_slots} s ON s.id = a.slotid
                  JOIN {labdefence} o ON s.labdefenceid = o.id
                  LEFT JOIN {labdefence_labitems} li ON li.id = a.labitemid
                  LEFT JOIN {labdefence_labvariants} lv ON lv.id = a.labvariantid
                  WHERE
                      o.id = :labdefence3
                      AND (
                      a.teacherapplicantid = :teacherapplicantid
                      )

                  UNION

                  SELECT 0 as participant, 0 as inqueue, 0 as teacherapplicant, 1 as teacher, a.id, a.attended, a.grade,
                  a.comments, a.teacherapplicanttimemodified, a.teacherapplicantid, s.starttime,
                  s.duration, s.location, 0 as groupid, '' as groupname, a.applicantid, a.allownewappointments, a.userid, a.labitemid, li.name AS labname, li.shortname AS labshortname,
                  a.labvariantid, lv.shortname AS labvariantshortname
                  FROM {labdefence_slot_appointments} a
                  JOIN {labdefence_slots} s ON s.id = a.slotid
                  JOIN {labdefence} o ON s.labdefenceid = o.id
                  LEFT JOIN {labdefence_labitems} li ON li.id = a.labitemid
                  LEFT JOIN {labdefence_labvariants} lv ON lv.id = a.labvariantid
                  JOIN {labdefence_slot_trainer} t ON s.id = t.slotid
                  WHERE
                      o.id = :labdefence4
                      AND (
                      t.trainerid = :trainerid
                      )
              ";

        $rs = $DB->get_recordset_sql($sql, $params);

        foreach ($rs as $id => $cur) {
            if ($cur->participant == "1") {
                static::export_appointment_participant($context, $cur);
            } else if ($cur->inqueue == "1") {
                static::export_appointment_inqueue($context, $cur);
            } else if ($cur->teacherapplicant == "1") {
                static::export_appointment_teacherapplicant($context, $cur);
            } else if ($cur->teacher == "1") {
                static::export_appointment_teacher($context, $cur);
            }
        }

        $rs->close();
    }

    /**
     * Formats and then exports the appointment data for participants.
     *
     * @param  \context $context
     * @param  \stdClass $appointment
     */
    protected static function export_appointment_participant(\context $context, \stdClass $appointment) {
        $appointment->groupid = is_null($appointment->groupid) ? 0 : $appointment->groupid;
        $appointment->teacherapplicantid = is_null($appointment->teacherapplicantid) ? 0 : $appointment->teacherapplicantid;
        $appointmentdata = (object)[
            'Appointment slot from' => transform::datetime($appointment->starttime),
            'Appointment slot to' => transform::datetime($appointment->starttime + $appointment->duration),
            'Appointment slot location' => $appointment->location,
            'Assigned by a trainer' => transform::yesno($appointment->teacherapplicantid),
            'Groupmember' => transform::yesno($appointment->groupid),
            'Groupname' => $appointment->groupid ? $appointment->groupname : "",
            'You booked the group' => $appointment->groupid ? transform::yesno(
                $appointment->applicantid == $appointment->userid) : "No",
            'attended' => transform::yesno($appointment->attended),
            'grade' => $appointment->grade,
            'comments' => $appointment->comments,
            'allownewappointments' => transform::yesno($appointment->allownewappointments),
            'Laboratory' => $appointment->labname ?? '',
            'Laboratory short name' => $appointment->labshortname ?? '',
            'Laboratory level' => $appointment->labvariantshortname ?? '',
        ];

        writer::with_context($context)->export_data(['participant slot ' . $appointment->id], $appointmentdata);
    }

    /**
     * Formats and then exports the appointment data for participants in waiting queue.
     *
     * @param  \context $context
     * @param  \stdClass $inqueue
     */
    protected static function export_appointment_inqueue(\context $context, \stdClass $inqueue) {
        $inqueue->groupid = is_null($inqueue->groupid) ? 0 : $inqueue->groupid;
        $inqueue->teacherapplicantid = is_null($inqueue->teacherapplicantid) ? 0 : $inqueue->teacherapplicantid;
        $inqueuedata = (object)[
            'Waiting queue slot from' => transform::datetime($inqueue->starttime),
            'Waiting queue slot to' => transform::datetime($inqueue->starttime + $inqueue->duration),
            'Appointment slot location' => $inqueue->location,
            'Groupmember' => transform::yesno($inqueue->groupid),
            'Groupname' => $inqueue->groupid ? $inqueue->groupname : "",
            'Laboratory' => $inqueue->labname ?? '',
            'Laboratory short name' => $inqueue->labshortname ?? '',
            'Laboratory level' => $inqueue->labvariantshortname ?? '',
        ];

        writer::with_context($context)->export_data(['participant queue ' . $inqueue->id], $inqueuedata);
    }

    /**
     * Formats and then exports the appointment data for teachers which assigned a participant to a slot.
     *
     * @param  \context $context
     * @param  \stdClass $appointment
     */
    protected static function export_appointment_teacherapplicant(\context $context, \stdClass $appointment) {
        $appointmentdata = (object)[
            'Appointment slot from' => transform::datetime($appointment->starttime),
            'Appointment slot to' => transform::datetime($appointment->starttime + $appointment->duration),
            'Appointment slot location' => $appointment->location,
            'Participant' => $appointment->userid,
            'Participant assigned by you' => "Yes",
            'Assignment date' => transform::datetime($appointment->teacherapplicanttimemodified),
            'Laboratory' => $appointment->labname ?? '',
            'Laboratory level' => $appointment->labvariantshortname ?? '',
        ];

        writer::with_context($context)->export_data(['teacherapplicant slot ' . $appointment->id], $appointmentdata);
    }

    /**
     * Formats and then exports the appointment data for teachers assigned to a slot.
     *
     * @param  \context $context
     * @param  \stdClass $appointment
     */
    protected static function export_appointment_teacher(\context $context, \stdClass $appointment) {
        $appointmentdata = (object)[
            'Appointment slot from' => transform::datetime($appointment->starttime),
            'Appointment slot to' => transform::datetime($appointment->starttime + $appointment->duration),
            'Appointment slot location' => $appointment->location,
            'You are trainer of this slot' => "Yes",
            'Laboratory' => $appointment->labname ?? '',
            'Laboratory level' => $appointment->labvariantshortname ?? '',
        ];

        writer::with_context($context)->export_data(['teacher slot ' . $appointment->id], $appointmentdata);
    }

    /**
     * Delete all use data which matches the specified context.
     *
     * @param \context $context The module context.
     * @throws \dml_exception
     */
    public static function delete_data_for_all_users_in_context(\context $context) {
        global $DB;

        if ($context->contextlevel == CONTEXT_SYSTEM) {
            $resourceids = $DB->get_fieldset_select('labdefence_meeting_resources', 'id',
                "scope = :scope AND owneruserid IS NOT NULL", ['scope' => 'user']);
            if ($resourceids) {
                list($ressql, $resparams) = $DB->get_in_or_equal($resourceids, SQL_PARAMS_NAMED, 'privacyres');
                $DB->set_field_select('labdefence_slots', 'meetingresourceid', null, "meetingresourceid {$ressql}", $resparams);
                $DB->delete_records_select('labdefence_meeting_resources', "id {$ressql}", $resparams);
            }
            return;
        }

        if ($context->contextlevel == CONTEXT_MODULE) {
            // Apparently we can't trust anything that comes via the context.
            // Go go mega query to find out it we have an assign context that matches an existing assignment.
            $sql = "SELECT o.id
                    FROM {labdefence} o
                    JOIN {course_modules} cm ON o.id = cm.instance AND o.course = cm.course
                    JOIN {modules} m ON m.id = cm.module AND m.name = :modulename
                    JOIN {context} ctx ON ctx.instanceid = cm.id AND ctx.contextlevel = :contextmodule
                    WHERE ctx.id = :contextid";
            $params = ['modulename' => 'labdefence', 'contextmodule' => CONTEXT_MODULE, 'contextid' => $context->id];
            $id = $DB->get_field_sql($sql, $params);
            // If we have a count over zero then we can proceed.
            if ($id > 0) {
                // Get all the slots of this labdefence instance.
                $slotids = $DB->get_fieldset_select('labdefence_slots', 'id', 'labdefenceid = :labdefenceid', ['labdefenceid' => $id]);

                // Delete all user-owned booking data for these slots.
                if (!empty($slotids)) {
                    $DB->delete_records_list('labdefence_slot_appointments', 'slotid', $slotids);
                    $DB->delete_records_list('labdefence_slot_queues', 'slotid', $slotids);
                    $DB->delete_records_list('labdefence_slot_trainer', 'slotid', $slotids);
                }
                $DB->delete_records('labdefence_lab_reopens', ['labdefenceid' => $id]);
                $DB->set_field('labdefence_meeting_resources', 'owneruserid', null, ['labdefenceid' => $id]);
                $DB->set_field('labdefence_slot_batches', 'createdby', null, ['labdefenceid' => $id]);
                $DB->set_field('labdefence_slot_batches', 'name', '', ['labdefenceid' => $id]);
            }
        }
    }

    /**
     * Delete all user data for the specified user, in the specified contexts.
     *
     * @param approved_contextlist $contextlist The approved contexts and user information to delete information for.
     * @throws \dml_exception
     * @throws \coding_exception
     */
    public static function delete_data_for_user(approved_contextlist $contextlist) {
        global $DB;

        $user = $contextlist->get_user();

        $contextids = $contextlist->get_contextids();

        if (empty($contextids) || $contextids === []) {
            return;
        }

        $systemcontextid = \context_system::instance()->id;
        if (in_array($systemcontextid, $contextids, true)) {
            $resourceids = $DB->get_fieldset_select('labdefence_meeting_resources', 'id',
                "scope = :scope AND owneruserid = :owneruserid",
                ['scope' => 'user', 'owneruserid' => $user->id]);
            if ($resourceids) {
                list($ressql, $resparams) = $DB->get_in_or_equal($resourceids, SQL_PARAMS_NAMED, 'privacyuserres');
                // Slots retain their location/locationlink snapshot; only provenance is removed.
                $DB->set_field_select('labdefence_slots', 'meetingresourceid', null, "meetingresourceid {$ressql}", $resparams);
                $DB->delete_records_select('labdefence_meeting_resources', "id {$ressql}", $resparams);
            }
        }

        $modulecontextids = [];
        foreach ($contextlist as $approvedcontext) {
            if ($approvedcontext->contextlevel == CONTEXT_MODULE) {
                $modulecontextids[] = (int)$approvedcontext->id;
            }
        }
        if (!$modulecontextids) {
            return;
        }

        list($ctxsql, $ctxparams) = $DB->get_in_or_equal($modulecontextids, SQL_PARAMS_NAMED, 'ctx');

        // Apparently we can't trust anything that comes via the context.
        // Go go mega query to find out it we have an grouptool context that matches an existing grouptool.
        $sql = "SELECT ctx.id AS ctxid, o.*
                    FROM {labdefence} o
                    JOIN {course_modules} cm ON o.id = cm.instance AND o.course = cm.course
                    JOIN {modules} m ON m.id = cm.module AND m.name = :modulename
                    JOIN {context} ctx ON ctx.instanceid = cm.id AND ctx.contextlevel = :contextmodule
                    WHERE ctx.id " . $ctxsql;
        $params = ['modulename' => 'labdefence', 'contextmodule' => CONTEXT_MODULE];
        if (!$records = $DB->get_records_sql($sql, $params + $ctxparams)) {
            return;
        }

        // Get all labdefence instances of context.
        $labdefenceids = [];
        foreach ($modulecontextids as $modulecontextid) {
            if (isset($records[$modulecontextid])) {
                $labdefenceids[] = $records[$modulecontextid]->id;
            }
        }
        if (empty($labdefenceids)) {
            return;
        }

        list($select, $params) = $DB->get_in_or_equal($labdefenceids);
        $slotids = $DB->get_fieldset_select('labdefence_slots', 'id', 'labdefenceid ' . $select, $params);
        if ($slotids) {
            // Delete all appointments/queues/trainer assignments owned by this user.
            list($slotidssql, $slotidsparams) = $DB->get_in_or_equal($slotids, SQL_PARAMS_NAMED, 'privslot');
            $DB->delete_records_select('labdefence_slot_appointments',
                "(userid = :userid) AND slotid " . $slotidssql,
                $slotidsparams + ['userid' => $user->id]);
            $DB->delete_records_select('labdefence_slot_queues',
                "(userid = :queueuserid) AND slotid " . $slotidssql,
                $slotidsparams + ['queueuserid' => $user->id]);
            $DB->delete_records_select('labdefence_slot_trainer',
                "(trainerid = :trainerid) AND slotid " . $slotidssql,
                $slotidsparams + ['trainerid' => $user->id]);
            // Privacy policy for group applicantid: after erasure, the historical
            // initiator identity is removed and surviving group rows are
            // recanonicalized to a surviving participant. applicantid therefore
            // becomes the functional representative after erasure, not a claim
            // about who originally initiated the booking.
            self::recanonicalize_group_applicants($slotids, [(int)$user->id]);
            $DB->set_field_select('labdefence_slot_appointments', 'teacherapplicantid', null,
                "teacherapplicantid = :appointmentteacher AND slotid " . $slotidssql,
                $slotidsparams + ['appointmentteacher' => $user->id]);
            $DB->set_field_select('labdefence_slot_queues', 'teacherapplicantid', null,
                "teacherapplicantid = :queueteacher AND slotid " . $slotidssql,
                $slotidsparams + ['queueteacher' => $user->id]);
        }

        list($orgsql, $orgparams) = $DB->get_in_or_equal($labdefenceids, SQL_PARAMS_NAMED, 'org');
        $DB->delete_records_select('labdefence_lab_reopens',
            "labdefenceid {$orgsql} AND subjecttype = :subjecttype AND subjectid = :subjectid",
            $orgparams + ['subjecttype' => 'user', 'subjectid' => $user->id]);
        // allowedby is audit provenance, not the functional reopen subject. Erasure removes
        // the teacher identity while retaining the explicit reopen state for another user/group.
        $DB->set_field_select('labdefence_lab_reopens', 'allowedby', null,
            "labdefenceid {$orgsql} AND allowedby = :allowedby",
            $orgparams + ['allowedby' => $user->id]);
        $DB->set_field_select('labdefence_meeting_resources', 'owneruserid', null,
            "labdefenceid {$orgsql} AND owneruserid = :resourceowner",
            $orgparams + ['resourceowner' => $user->id]);
        self::anonymize_created_batches($labdefenceids, [(int)$user->id]);

    }


    /**
     * Delete multiple users within a single context.
     *
     * @param   approved_userlist $userlist The approved context and user information to delete information for.
     */
    public static function delete_data_for_users(approved_userlist $userlist) {
        global $DB;

        $context = $userlist->get_context();
        $userids = $userlist->get_userids();
        if (!$userids) {
            return;
        }

        if ($context->contextlevel == CONTEXT_SYSTEM) {
            list($usersql, $userparams) = $DB->get_in_or_equal($userids, SQL_PARAMS_NAMED, 'privacyowners');
            $resourceids = $DB->get_fieldset_select('labdefence_meeting_resources', 'id',
                "scope = :scope AND owneruserid {$usersql}", ['scope' => 'user'] + $userparams);
            if ($resourceids) {
                list($ressql, $resparams) = $DB->get_in_or_equal($resourceids, SQL_PARAMS_NAMED, 'privacyresusers');
                $DB->set_field_select('labdefence_slots', 'meetingresourceid', null, "meetingresourceid {$ressql}", $resparams);
                $DB->delete_records_select('labdefence_meeting_resources', "id {$ressql}", $resparams);
            }
            return;
        }

        if ($context->contextlevel == CONTEXT_MODULE) {
            // Apparently we can't trust anything that comes via the context.
            // Go go mega query to find out it we have an checkmark context that matches an existing checkmark.
            $sql = "SELECT o.*
                    FROM {labdefence} o
                    JOIN {course_modules} cm ON o.id = cm.instance AND o.course = cm.course
                    JOIN {modules} m ON m.id = cm.module AND m.name = :modulename
                    JOIN {context} ctx ON ctx.instanceid = cm.id AND ctx.contextlevel = :contextmodule
                    WHERE ctx.id = :contextid";
            $params = ['modulename' => 'labdefence', 'contextmodule' => CONTEXT_MODULE, 'contextid' => $context->id];
            $labdefence = $DB->get_record_sql($sql, $params);
            // If we have an id over zero then we can proceed.
            if (!empty($labdefence) && $labdefence->id > 0) {
                // Get slots of this labdefence instance.
                $slotids = $DB->get_fieldset_select('labdefence_slots', 'id', 'labdefenceid = ?', [$labdefence->id]);
                if (empty($slotids)) {
                    $slotids = array(0);
                }
                list($slotidssql, $slotidsparams) = $DB->get_in_or_equal($slotids, SQL_PARAMS_NAMED);

                list($usersql, $userparams) = $DB->get_in_or_equal($userids, SQL_PARAMS_NAMED);
                // Delete all appointments of these users in these slots.
                $allparams = $slotidsparams + $userparams;
                $DB->delete_records_select('labdefence_slot_appointments',
                    "slotid " . $slotidssql . " AND userid " . $usersql, $allparams);
                $DB->delete_records_select('labdefence_slot_queues',
                    "slotid " . $slotidssql . " AND userid " . $usersql, $allparams);
                $DB->delete_records_select('labdefence_slot_trainer',
                    "slotid " . $slotidssql . " AND trainerid " . $usersql, $allparams);
                self::recanonicalize_group_applicants($slotids, array_map('intval', $userids));

                // Selected mentor references are personal data too. Clear them
                // on surviving appointment/queue rows for every erased user.
                list($teacherusersql, $teacheruserparams) = $DB->get_in_or_equal(
                    $userids, SQL_PARAMS_NAMED, 'privteacheruser'
                );
                $DB->set_field_select('labdefence_slot_appointments', 'teacherapplicantid', null,
                    "slotid " . $slotidssql . " AND teacherapplicantid " . $teacherusersql,
                    $slotidsparams + $teacheruserparams);
                $DB->set_field_select('labdefence_slot_queues', 'teacherapplicantid', null,
                    "slotid " . $slotidssql . " AND teacherapplicantid " . $teacherusersql,
                    $slotidsparams + $teacheruserparams);

                list($subjectsql, $subjectparams) = $DB->get_in_or_equal($userids, SQL_PARAMS_NAMED, 'privsubject');
                $DB->delete_records_select('labdefence_lab_reopens',
                    "labdefenceid = :labdefenceid AND subjecttype = :subjecttype AND subjectid " . $subjectsql,
                    ['labdefenceid' => $labdefence->id, 'subjecttype' => 'user'] + $subjectparams);
                list($allowedbysql, $allowedbyparams) = $DB->get_in_or_equal($userids, SQL_PARAMS_NAMED, 'privallowed');
                $DB->set_field_select('labdefence_lab_reopens', 'allowedby', null,
                    "labdefenceid = :labdefenceid2 AND allowedby " . $allowedbysql,
                    ['labdefenceid2' => $labdefence->id] + $allowedbyparams);
                list($ownersql, $ownerparams) = $DB->get_in_or_equal($userids, SQL_PARAMS_NAMED, 'privowner');
                $DB->set_field_select('labdefence_meeting_resources', 'owneruserid', null,
                    "labdefenceid = :labdefenceid3 AND owneruserid " . $ownersql,
                    ['labdefenceid3' => $labdefence->id] + $ownerparams);
                self::anonymize_created_batches([(int)$labdefence->id], array_map('intval', $userids));
            }
        }
    }

    /**
     * Remove creator identity and creator-authored free-text from preserved schedule batches.
     *
     * @param int[] $labdefenceids
     * @param int[] $userids
     */
    private static function anonymize_created_batches(array $labdefenceids, array $userids): void {
        global $DB;

        $labdefenceids = array_values(array_unique(array_filter(array_map('intval', $labdefenceids))));
        $userids = array_values(array_unique(array_filter(array_map('intval', $userids))));
        if (!$labdefenceids || !$userids) {
            return;
        }
        [$orgsql, $orgparams] = $DB->get_in_or_equal($labdefenceids, SQL_PARAMS_NAMED, 'batchprivacyorg');
        [$usersql, $userparams] = $DB->get_in_or_equal($userids, SQL_PARAMS_NAMED, 'batchprivacyuser');
        $select = "labdefenceid {$orgsql} AND createdby {$usersql}";
        $params = $orgparams + $userparams;
        $DB->set_field_select('labdefence_slot_batches', 'name', '', $select, $params);
        $DB->set_field_select('labdefence_slot_batches', 'createdby', null, $select, $params);
    }

    /**
     * Remove erased applicant identities from surviving group-owned bookings.
     *
     * r22 stores one non-null applicantid on every physical row of a logical
     * existing-Moodle-group booking. Making the column nullable would require a
     * wider state-machine migration. The production-safe privacy policy used by
     * R23.3 is therefore to recanonicalize the logical booking to a surviving
     * participant after erasure. This intentionally changes applicantid from a
     * historical initiator to a functional representative after privacy erasure.
     *
     * @param int[] $slotids Slots within the approved Lab Defence context(s).
     * @param int[] $eraseduserids User ids being erased in this operation.
     */
    private static function recanonicalize_group_applicants(array $slotids, array $eraseduserids): void {
        global $DB;

        $slotids = array_values(array_unique(array_filter(array_map('intval', $slotids))));
        $eraseduserids = array_values(array_unique(array_filter(array_map('intval', $eraseduserids))));
        if (!$slotids || !$eraseduserids) {
            return;
        }

        // A logical existing-Moodle-group booking is scoped by slot + group.
        // Recanonicalize only bookings whose current applicantid is actually
        // being erased; do not rewrite unrelated historical bookings of the
        // same Moodle group in other slots.
        $bookings = [];
        [$slotsql, $slotparams] = $DB->get_in_or_equal($slotids, SQL_PARAMS_NAMED, 'privrepslot');
        [$erasedsql, $erasedparams] = $DB->get_in_or_equal($eraseduserids, SQL_PARAMS_NAMED, 'privreperased');
        $recordset = $DB->get_recordset_sql(
            "SELECT DISTINCT a.slotid, a.groupid
               FROM {labdefence_slot_appointments} a
              WHERE a.slotid {$slotsql} AND a.groupid > 0 AND a.applicantid {$erasedsql}",
            $slotparams + $erasedparams
        );
        foreach ($recordset as $booking) {
            $bookings[(int)$booking->slotid . ':' . (int)$booking->groupid] = [
                'slotid' => (int)$booking->slotid,
                'groupid' => (int)$booking->groupid,
            ];
        }
        $recordset->close();

        [$qslotsql, $qslotparams] = $DB->get_in_or_equal($slotids, SQL_PARAMS_NAMED, 'privrepqslot');
        [$qerasedsql, $qerasedparams] = $DB->get_in_or_equal($eraseduserids, SQL_PARAMS_NAMED, 'privrepqerased');
        $recordset = $DB->get_recordset_sql(
            "SELECT DISTINCT q.slotid, q.groupid
               FROM {labdefence_slot_queues} q
              WHERE q.slotid {$qslotsql} AND q.groupid > 0 AND q.applicantid {$qerasedsql}",
            $qslotparams + $qerasedparams
        );
        foreach ($recordset as $booking) {
            $bookings[(int)$booking->slotid . ':' . (int)$booking->groupid] = [
                'slotid' => (int)$booking->slotid,
                'groupid' => (int)$booking->groupid,
            ];
        }
        $recordset->close();

        foreach ($bookings as $booking) {
            $slotid = (int)$booking['slotid'];
            $groupid = (int)$booking['groupid'];
            [$noterasedsql, $noterasedparams] = $DB->get_in_or_equal(
                $eraseduserids, SQL_PARAMS_NAMED, 'privrepnotuser', false
            );
            $rows = $DB->get_records_sql(
                "SELECT id, userid
                   FROM {labdefence_slot_appointments}
                  WHERE slotid = :slotid AND groupid = :groupid AND userid {$noterasedsql}
               ORDER BY id ASC",
                ['slotid' => $slotid, 'groupid' => $groupid] + $noterasedparams,
                0,
                1
            );
            if (!$rows) {
                [$qnoterasedsql, $qnoterasedparams] = $DB->get_in_or_equal(
                    $eraseduserids, SQL_PARAMS_NAMED, 'privrepqnotuser', false
                );
                $rows = $DB->get_records_sql(
                    "SELECT id, userid
                       FROM {labdefence_slot_queues}
                      WHERE slotid = :qslotid AND groupid = :qgroupid AND userid {$qnoterasedsql}
                   ORDER BY id ASC",
                    ['qslotid' => $slotid, 'qgroupid' => $groupid] + $qnoterasedparams,
                    0,
                    1
                );
            }
            if (!$rows) {
                // No surviving physical row remains for this logical booking.
                continue;
            }
            $replacementid = (int)reset($rows)->userid;

            // Limit the mutation to rows which still reference an erased
            // applicant. This preserves applicant identities on unrelated
            // historical bookings even when the same Moodle group is reused.
            [$updateerasedsql, $updateerasedparams] = $DB->get_in_or_equal(
                $eraseduserids, SQL_PARAMS_NAMED, 'privrepupdateuser'
            );
            $DB->set_field_select('labdefence_slot_appointments', 'applicantid', $replacementid,
                "slotid = :updateslotid AND groupid = :updategroupid AND applicantid {$updateerasedsql}",
                ['updateslotid' => $slotid, 'updategroupid' => $groupid] + $updateerasedparams);

            [$qupdateerasedsql, $qupdateerasedparams] = $DB->get_in_or_equal(
                $eraseduserids, SQL_PARAMS_NAMED, 'privrepqupdateuser'
            );
            $DB->set_field_select('labdefence_slot_queues', 'applicantid', $replacementid,
                "slotid = :updateqslotid AND groupid = :updateqgroupid AND applicantid {$qupdateerasedsql}",
                ['updateqslotid' => $slotid, 'updateqgroupid' => $groupid] + $qupdateerasedparams);
        }
    }


}
