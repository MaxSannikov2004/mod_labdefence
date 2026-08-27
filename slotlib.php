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
 * slotlib.php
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
 * Returns the total number of simultaneous appointments a slot may contain.
 *
 * maxparticipants is the explicitly configured maximum and must never be
 * reduced merely because several trainers are assigned. At the same time, a
 * multi-mentor slot configured with the legacy default of one place must still
 * expose one simultaneous place per trainer. The effective total is therefore
 * the larger of the configured maximum and the number of assigned trainers.
 *
 * Pass a preloaded trainer count from table/grid renderers to avoid an N+1
 * query. Write-side callers normally omit it and read the authoritative
 * labdefence_slot_trainer rows.
 *
 * @param stdClass $slot
 * @param int|null $trainercount
 * @return int
 */
function labdefence_get_effective_slot_capacity(stdClass $slot, ?int $trainercount = null): int {
    global $DB;

    $capacity = max(0, (int)$slot->maxparticipants);
    if ($trainercount === null) {
        $trainercount = !empty($slot->id)
            ? (int)$DB->count_records('labdefence_slot_trainer', array('slotid' => (int)$slot->id)) : 0;
    }
    return max($capacity, max(0, (int)$trainercount));
}

/**
 * Returns the maximum number of participants that may choose one mentor in a
 * multi-mentor slot. The total capacity is distributed as evenly as possible,
 * while the total booking check remains the final cap. This preserves a minimum
 * of one place per mentor for legacy maxparticipants = 1 without reducing a
 * configured total of 3, 5, 10, etc.
 *
 * @param stdClass $slot
 * @param int|null $trainercount
 * @return int
 */
function labdefence_get_effective_mentor_capacity(stdClass $slot, ?int $trainercount = null): int {
    global $DB;

    if ($trainercount === null) {
        $trainercount = !empty($slot->id)
            ? (int)$DB->count_records('labdefence_slot_trainer', array('slotid' => (int)$slot->id)) : 0;
    }
    $trainercount = max(0, (int)$trainercount);
    $capacity = labdefence_get_effective_slot_capacity($slot, $trainercount);
    if ($trainercount <= 1) {
        return $capacity;
    }
    return max(1, (int)ceil($capacity / $trainercount));
}

class labdefence_slot {

    private $slot;
    private $labdefence;
    private $apps;
    private $queue;
    private $queuegroup;

    public function __construct($slot, $lazy = true, $labdefence = null) {
        global $DB;

        if (is_number($slot) && $slot == intval($slot)) {
            $this->slot = $DB->get_record('labdefence_slots', array('id' => $slot));
        } else {
            $this->slot = $slot;

            if (!isset($this->slot->labdefenceid)) {
                $this->slot->labdefenceid = $DB->get_field('labdefence_slots', 'labdefenceid', array('id' => $slot->slotid));
            }

            if (!isset($this->slot->maxparticipants)) {
                $this->slot->maxparticipants = $DB->get_field('labdefence_slots', 'maxparticipants', array('id' => $slot->slotid));
            }

            if (!isset($this->slot->id)) {
                $this->slot->id = $slot->slotid;
            }
        }

        foreach (get_object_vars($this->slot) as $key => $value) {
            $this->$key = $value;
        }

        if (!$lazy) {
            $this->load_labdefence();
            $this->load_appointments();
            if ($this->labdefence->queue) {
                $this->load_queue();
                $this->load_queue_group();
            }
        }
        if ($labdefence) {
            $this->labdefence = $labdefence;
        }
    }

    public function get_labdefence() {
        $this->load_labdefence();
        return $this->labdefence;
    }

    public function get_slot() {
        return $this->slot;
    }

    public function has_participants() {
        $this->load_appointments();
        return count($this->apps) != 0;
    }

    public function get_rel_deadline() {
        $this->load_labdefence();
        $cfg = get_config('labdefence');
        // Optional global override: force a fixed deadline (e.g. 24h) before each slot.
        if (!empty($cfg->forcedeadline) && (int)$cfg->forcedeadline > 0) {
            return (int)$cfg->forcedeadline;
        }
        return $this->labdefence->relativedeadline;
    }

    public function get_abs_deadline() {
        $this->load_labdefence();
        return $this->labdefence->duedate;
    }

    public function is_upcoming() {
        return $this->slot->starttime > time();
    }

    public function is_past_deadline() {
        $deadline = $this->get_rel_deadline($this->slot);
        return $this->slot->starttime <= $deadline + time();
    }

    public function is_past_due() {
        return $this->slot->starttime <= time();
    }

    public function is_full() {
        $this->load_labdefence();
        $this->load_appointments();
        if ($this->labdefence->isgrouplabdefence == LABDEFENCE_GROUPMODE_EXISTINGGROUPS) {
            return count($this->apps) > 0;
        } else {
            // Keep the grid and the write boundary on exactly the same capacity
            // rule. In particular, a slot with two mentors and the legacy default
            // maxparticipants = 1 exposes one seat for each mentor.
            $effectivemax = labdefence_get_effective_slot_capacity($this->slot);
            return $effectivemax > 0 && count($this->apps) >= $effectivemax;
        }
    }

    public function is_available() {
        return ($this->slot->availablefrom == 0) || ($this->slot->starttime - $this->slot->availablefrom <= time());
    }

    public function labdefence_expired() {
        $this->load_labdefence();
        return isset($this->labdefence->duedate) && $this->labdefence->duedate - time() < 0;
    }

    public function labdefence_unavailable() {
        $this->load_labdefence();
        return isset($this->labdefence->allowregistrationsfromdate) && $this->labdefence->allowregistrationsfromdate - time() > 0;
    }

    public function is_evaluated() {
        $this->load_appointments();

        foreach ($this->apps as $app) {
            if (($app->attended ?? -1) < 0) {
                return false;
            }
        }
        return count($this->apps) > 0;
    }

    public function labdefence_groupmode_user_has_access() {
        global $USER;

        $this->load_labdefence();
        if ((int)$this->labdefence->isgrouplabdefence !== LABDEFENCE_GROUPMODE_EXISTINGGROUPS) {
            return true;
        }

        // Keep the read-side availability check on the exact same group resolver
        // as registration, queueing and re-registration. The former
        // groups_get_user_groups() map check could report a valid member of the
        // selected Moodle grouping as unavailable, leaving a physically free
        // (0/1) slot marked "busy" in Grid.
        return labdefence_get_unique_activity_group(
            (int)$this->labdefence->id,
            (int)$USER->id
        ) !== null;
    }

    public function gradingisactive() {
        $this->load_labdefence();
        return $this->labdefence->grade;
    }


    /**
     * Waiting list
     * Returns the position of a given user in this slot's queue starting at 1.
     * Returns 0 if the user is not in the queue.
     *
     * @param int $userid The ID of the user.
     */
    public function is_user_in_queue($userid) {
        $result = 0;
        $this->queue = null;
        $this->load_labdefence();
        // The labdefence should exists. Otherwise we are in a pathological state.
        if ($this->labdefence->queue) {
            $this->load_queue();
            // The queue might be empty though.
            if ($this->queue) {
                $position = 0;
                foreach ($this->queue as $entry) {
                    $position++;
                    if ($entry->userid == $userid) {
                        $result = $position;
                        break;
                    }
                }
            }
        }
        return $result;
    }

    /**
     * Waiting list
     *  Returns the position of a given group in this slot's queue starting at 1.
     *  Returns 0 if the group is not in the queue.
     *
     * @param  Int $groupid The ID of the group.
     * @return Int the group's position in queue
     */
    public function is_group_in_queue($groupid = 0) {
        $result = 0;
        $position = 0;

        if ($groupid == 0) {
            $group = labdefence_fetch_my_group();
            $groupid = $group ? $group->id : 0;
        }

        $this->load_labdefence();
        // The labdefence should exists. Otherwise we are in a pathological state.
        if ($this->labdefence->queue) {
            $this->load_queue_group();
            // The queue might be empty though.
            if ($this->queuegroup) {
                foreach ($this->queuegroup as $entry) {
                    $position++;
                    if ($entry->groupid == $groupid) {
                        $result = $position;
                        break;
                    }
                }
            }
        }
        return $result;
    }

    /**
     * Waiting list
     *  Returns the next entry of the waiting queue for this slot if the queue is not empty,
     *  null otherwise.
     *
     * @return Ambigous <NULL, mixed>
     */
    public function get_next_in_queue() {
        $result = null;
        $this->load_labdefence();

        if ($this->labdefence->queue) {
            $this->load_queue();
            if ($this->queue) {
                $result = array_shift($this->queue);
            }
        }
        return $result;
    }

    public function get_next_in_queue_group() {
        $result = null;
        $this->load_labdefence();

        if ($this->labdefence->queue) {
            $this->load_queue_group();
            if ($this->queuegroup) {
                $result = array_shift($this->queuegroup);
            }
        }
        return $result;
    }

    private function load_labdefence() {
        global $DB;
        if (!$this->labdefence) {
            $this->labdefence = $DB->get_record('labdefence', array('id' => $this->slot->labdefenceid));
        }
    }

    private function load_appointments() {
        global $DB;
        if (!$this->apps) {
            $this->apps = $DB->get_records('labdefence_slot_appointments', array('slotid' => $this->slot->id));
        }
    }

    private function load_queue() {
        global $DB;
        if (!$this->queue) {
            $this->queue = $DB->get_records('labdefence_slot_queues', array('slotid' => $this->slot->id), 'id ASC');
        }
    }

    private function load_queue_group() {
        global $DB;
        if (!$this->queuegroup) {
            // Use the first queue row for each group. q.* retains
            // teacherapplicantid for the later promotion into the slot.
            $sql = "SELECT q.*
                      FROM {labdefence_slot_queues} q
                      JOIN (
                          SELECT groupid, MIN(id) AS firstid
                            FROM {labdefence_slot_queues}
                           WHERE slotid = :slotid
                        GROUP BY groupid
                      ) firstq ON firstq.firstid = q.id
                  ORDER BY q.id ASC";
            $paramssql = array('slotid' => $this->slot->id);
            $this->queuegroup = $DB->get_records_sql($sql, $paramssql);
        }
    }

    public function __set(string $name, mixed $value): void {

    }

    public function get_id() {
        return $this->slot->id;
    }
}

function labdefence_get_slot_user_appointment($slotx, $userid = null, $mergegroupapps = true, $getevaluated = false) {
    global $DB, $USER;

    if ($userid == null) {
        $userid = $USER->id;
    }

    $labdefence = $slotx->get_labdefence();

    $paramssql = array('slotid' => $slotx->get_id(), 'userid' => $userid);
    $query = "SELECT a.* FROM {labdefence_slot_appointments} a
            INNER JOIN {labdefence_slots} s ON a.slotid = s.id
            WHERE s.id = :slotid AND a.userid = :userid" .
        ($getevaluated ? " AND a.attended IS NOT NULL " : " ") .
        "ORDER BY a.id DESC";
    $apps = $DB->get_records_sql($query, $paramssql);
    $app = reset($apps);

    if ($labdefence->isgrouplabdefence == LABDEFENCE_GROUPMODE_EXISTINGGROUPS && $mergegroupapps && $app !== false) {
        $paramssql = array('slotid' => $slotx->get_id(), 'groupid' => $app->groupid);
        $query = "SELECT a.* FROM {labdefence_slot_appointments} a
                INNER JOIN {labdefence_slots} s ON a.slotid = s.id
                WHERE s.id = :slotid AND a.groupid = :groupid
                ORDER BY a.id DESC";
        $groupapps = $DB->get_records_sql($query, $paramssql);

        $appcount = 0;
        $someoneattended = false;
        foreach ($groupapps as $groupapp) {
            if ($groupapp->userid == $userid) {
                $app = $groupapp;
            }
            if (isset($groupapp->attended)) {
                $appcount++;
                if ($groupapp->attended == 1) {
                    $someoneattended = true;
                }
            }
        }

        if ($app) {
            $app->attended = ($appcount == count($groupapps)) ? $someoneattended : null;
        }
    }

    return $app;
}

function labdefence_get_last_user_appointment($labdefence, $userid = null, $mergegroupapps = true, $getevaluated = false) {
    global $DB, $USER;

    if ($userid == null) {
        $userid = $USER->id;
    }

    if (is_number($labdefence) && $labdefence == intval($labdefence)) {
        $labdefence = $DB->get_record('labdefence', array('id' => $labdefence));
    }

    $paramssql = array('userid' => $userid, 'labdefenceid' => $labdefence->id);
    $query = "SELECT a.* FROM {labdefence_slot_appointments} a
            INNER JOIN {labdefence_slots} s ON a.slotid = s.id
            WHERE s.labdefenceid = :labdefenceid AND a.userid = :userid" .
            ($getevaluated ? " AND a.attended IS NOT NULL " : " ") .
            "ORDER BY a.id DESC";
    $apps = $DB->get_records_sql($query, $paramssql);
    $app = reset($apps);

    if ($labdefence->isgrouplabdefence == LABDEFENCE_GROUPMODE_EXISTINGGROUPS && $mergegroupapps && $app !== false) {
        $paramssql = array('slotid' => $app->slotid, 'labdefenceid' => $labdefence->id);
        $query = "SELECT a.* FROM {labdefence_slot_appointments} a
                INNER JOIN {labdefence_slots} s ON a.slotid = s.id
                WHERE s.labdefenceid = :labdefenceid AND s.id = :slotid
                ORDER BY a.id DESC";
        $groupapps = $DB->get_records_sql($query, $paramssql);

        $appcount = 0;
        $someoneattended = false;
        foreach ($groupapps as $groupapp) {
            if ($groupapp->userid == $userid) {
                $app = $groupapp;
            }
            if (isset($groupapp->attended)) {
                $appcount++;
                if ($groupapp->attended == 1) {
                    $someoneattended = true;
                }
            }
        }

        if ($app) {
            $app->attended = ($appcount == count($groupapps)) ? $someoneattended : null;
        }
    }

    return $app;
}

function labdefence_get_all_user_appointments($labdefence, $userid = null, $mergegroupapps = true) {
    global $DB, $USER;

    if ($userid == null) {
        $userid = $USER->id;
    }

    if (is_number($labdefence) && $labdefence == intval($labdefence)) {
        $labdefence = $DB->get_record('labdefence', array('id' => $labdefence));
    }

    $paramssql = array('userid' => $userid, 'labdefenceid' => $labdefence->id);
    $query = "SELECT a.* FROM {labdefence_slot_appointments} a
    INNER JOIN {labdefence_slots} s ON a.slotid = s.id
    WHERE s.labdefenceid = :labdefenceid AND a.userid = :userid
    ORDER BY a.id DESC";
    $apps = $DB->get_records_sql($query, $paramssql);

    if ($labdefence->isgrouplabdefence == LABDEFENCE_GROUPMODE_EXISTINGGROUPS && $mergegroupapps && count($apps) > 0) {
        foreach ($apps as &$app) {
            $paramssql = array('slotid' => $app->slotid, 'labdefenceid' => $labdefence->id);
            $query = "SELECT a.* FROM {labdefence_slot_appointments} a
                        INNER JOIN {labdefence_slots} s ON a.slotid = s.id
                        WHERE s.labdefenceid = :labdefenceid AND s.id = :slotid
                        ORDER BY a.id DESC";
            $groupapps = $DB->get_records_sql($query, $paramssql);
            $appcount = 0;
            $someoneattended = false;
            foreach ($groupapps as $groupapp) {
                if (isset($groupapp->attended)) {
                    $appcount++;
                    if ($groupapp->attended == 1) {
                        $someoneattended = true;
                    }
                }
            }
            $app->attended = ($appcount == count($groupapps)) ? $someoneattended : null;
        }
    }

    return $apps;
}

function labdefence_get_all_group_appointments($labdefence, $groupid) {
    global $DB;
    $params = array('groupid' => $groupid, 'labdefenceid' => $labdefence->id);
    $groupapps = $DB->get_records_sql(
        'SELECT a.* FROM {labdefence_slot_appointments} a
            INNER JOIN {labdefence_slots} s ON a.slotid = s.id
            WHERE a.groupid = :groupid AND s.labdefenceid = :labdefenceid
            ORDER BY a.id DESC', $params
    );

    return $groupapps;
}



function labdefence_get_slot_trainers($slotid, $withname = false) {
    global $DB;

    if ($withname) {
        $paramssql = array('slotid' => $slotid);
        $slotquery = 'SELECT u.id, u.firstname, u.lastname, u.email
				FROM {labdefence_slot_trainer} t
				INNER JOIN {user} u ON t.trainerid = u.id
				WHERE t.slotid = :slotid';
        $trainers = $DB->get_records_sql($slotquery, $paramssql);
    } else {
        if ($trainers = $DB->get_fieldset_select(
                'labdefence_slot_trainer', 'trainerid', 'slotid = :slotid', array('slotid' => $slotid))) {
            sort($trainers);
        }

    }

    return $trainers;
}
