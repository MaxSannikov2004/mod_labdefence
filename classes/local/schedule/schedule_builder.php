<?php
// This file is part of Moodle - http://moodle.org/.

namespace mod_labdefence\local\schedule;

defined('MOODLE_INTERNAL') || die();

/**
 * Materializes a validated R23 schedule batch using the existing slot/event model.
 *
 * @package mod_labdefence
 * @copyright 2026
 * @license http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class schedule_builder {
    /**
     * Create one idempotent materialized batch.
     *
     * @return array
     */
    public static function create(\stdClass $cm, \stdClass $labdefence, \context_module $context,
            int $userid, string $requesttoken, array $input, string $previewid = '', string $previewhash = ''): array {
        global $CFG, $DB;
        require_once($CFG->dirroot . '/mod/labdefence/locallib.php');
        require_capability('mod/labdefence:manageschedule', $context);

        $requesttoken = trim($requesttoken);
        if (!preg_match('/^[A-Za-z0-9_-]{16,64}$/', $requesttoken)) {
            throw new \moodle_exception('schedulerequesttokeninvalid', 'labdefence');
        }

        $lock = labdefence_acquire_schedule_mutation_lock((int)$labdefence->id);
        try {
            $existingbatch = $DB->get_record('labdefence_slot_batches', [
                'labdefenceid' => (int)$labdefence->id,
                'requesttoken' => $requesttoken,
            ], '*', IGNORE_MISSING);
            if ($existingbatch) {
                return [
                    'batchid' => (int)$existingbatch->id,
                    'created' => (int)$DB->count_records('labdefence_slots', ['batchid' => (int)$existingbatch->id]),
                    'skipped' => 0,
                    'warnings' => 0,
                    'replayed' => true,
                ];
            }

            // Create is permitted only for the exact payload that this user previewed.
            // Re-run the authoritative preview while holding the Lab Defence-wide schedule lock,
            // then bind it to the short-lived server-side preview proof.
            $preview = schedule_preview_service::preview($labdefence, $context, $userid, $input);
            schedule_preview_service::verify_preview_token(
                $labdefence, $userid, $previewid, $previewhash, $input, $preview
            );
            if (!empty($preview['summary']['conflicts'])) {
                throw new \moodle_exception('schedulehasconflicts', 'labdefence', '', $preview['summary']['conflicts']);
            }

            $sourcebatchid = !empty($input['sourcebatchid']) ? (int)$input['sourcebatchid'] : 0;
            if ($sourcebatchid > 0 && !$DB->record_exists('labdefence_slot_batches', [
                    'id' => $sourcebatchid,
                    'labdefenceid' => (int)$labdefence->id,
                ])) {
                throw new \moodle_exception('schedulesourcebatchinvalid', 'labdefence');
            }

            $batchname = trim(clean_param((string)($input['batchname'] ?? ''), PARAM_TEXT));
            if (\core_text::strlen($batchname) > 255) {
                throw new \moodle_exception('schedulebatchnametoolong', 'labdefence');
            }

            $transaction = $DB->start_delegated_transaction();
            try {
                $now = time();
                $batch = (object)[
                    'labdefenceid' => (int)$labdefence->id,
                    'createdby' => $userid,
                    'name' => $batchname,
                    // Keep batch history useful without duplicating trainer ids, personal meeting links,
                    // comments, or reusable-resource ids into an opaque JSON privacy blind spot.
                    'generationjson' => self::encode_audit_generation($preview['normalized']),
                    'timezone' => $preview['normalized']['timezone'],
                    'requesttoken' => $requesttoken,
                    'sourcebatchid' => $sourcebatchid ?: null,
                    'timecreated' => $now,
                    'timemodified' => $now,
                ];
                $batchid = (int)$DB->insert_record('labdefence_slot_batches', $batch);
                $created = 0;
                $skipped = 0;
                $warnings = 0;

                foreach ($preview['items'] as $candidate) {
                    if ($candidate['status'] !== 'create') {
                        $skipped++;
                        continue;
                    }
                    // Recheck only this trainer/time immediately before insert. This catches another
                    // schedule request which may have completed after an earlier non-authoritative browser preview.
                    $live = self::find_live_trainer_overlap($labdefence, $candidate);
                    if ($live) {
                        throw new \moodle_exception('scheduleconcurrentconflict', 'labdefence', '', $live);
                    }
                    self::insert_slot($cm, $labdefence, $batchid, $candidate);
                    $created++;
                    if (!empty($candidate['calendarwarning'])) {
                        $warnings++;
                    }
                }
                $transaction->allow_commit();
            } catch (\Throwable $e) {
                $transaction->rollback($e);
                throw $e;
            }

            $event = \mod_labdefence\event\slot_batch_created::create([
                'context' => $context,
                'objectid' => $batchid,
                'other' => [
                    'created' => $created,
                    'skipped' => $skipped,
                    'warnings' => $warnings,
                ],
            ]);
            $event->trigger();
            schedule_preview_service::consume_preview_token($previewid);

            return [
                'batchid' => $batchid,
                'created' => $created,
                'skipped' => $skipped,
                'warnings' => $warnings,
                'replayed' => false,
            ];
        } finally {
            $lock->release();
        }
    }

    /**
     * Encode non-personal generation history for batch provenance.
     *
     * Participant/trainer identity remains in the normal slot/trainer model where Moodle's
     * Privacy API can discover it. Free-text meeting data remains only in slot snapshots.
     */
    private static function encode_audit_generation(array $normalized): string {
        $audit = $normalized;
        $audit['trainercount'] = count((array)($audit['trainerids'] ?? []));
        foreach (['trainerids', 'meetingresourceid', 'location', 'locationlink', 'comments', 'now'] as $key) {
            unset($audit[$key]);
        }
        $json = json_encode($audit, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        return is_string($json) ? $json : '{}';
    }

    /**
     * Insert exactly one materialized slot plus trainer rows/calendar events.
     */
    private static function insert_slot(\stdClass $cm, \stdClass $labdefence, int $batchid, array $candidate): int {
        global $DB;
        $slot = (object)[
            'labdefenceid' => (int)$labdefence->id,
            'starttime' => (int)$candidate['starttime'],
            'duration' => (int)$candidate['duration'],
            'maxparticipants' => (int)$candidate['maxparticipants'],
            'visibility' => (int)$candidate['visibility'],
            'timemodified' => time(),
            'teachervisible' => (int)$candidate['teachervisible'],
            'availablefrom' => (int)$candidate['availablefrom'],
            'location' => (string)$candidate['location'],
            'locationlink' => (string)$candidate['locationlink'],
            'isgroupappointment' => (int)$labdefence->isgrouplabdefence,
            'comments' => (string)$candidate['comments'],
            'visible' => (int)$candidate['visible'],
            'batchid' => $batchid,
            'meetingresourceid' => $candidate['meetingresourceid'] ?: null,
        ];
        $slot->id = (int)$DB->insert_record('labdefence_slots', $slot);

        foreach ($candidate['trainerids'] as $trainerid) {
            $trainer = (object)[
                'slotid' => (int)$slot->id,
                'trainerid' => (int)$trainerid,
            ];
            $trainer->id = (int)$DB->insert_record('labdefence_slot_trainer', $trainer);
            if (empty($labdefence->nocalendareventslotcreation)) {
                $trainer->eventid = labdefence_add_event_slot((int)$cm->id, $slot, (int)$trainerid);
                $DB->update_record('labdefence_slot_trainer', $trainer);
            }
        }
        if ((int)$labdefence->isgrouplabdefence === LABDEFENCE_GROUPMODE_NEWGROUPSLOT) {
            labdefence_create_coursegroup($slot);
        }
        return (int)$slot->id;
    }

    /**
     * Return conflicting slot id, or 0.
     */
    private static function find_live_trainer_overlap(\stdClass $labdefence, array $candidate): int {
        $from = (int)$candidate['starttime'];
        $to = $from + (int)$candidate['duration'];
        $slots = slot_repository::get_range((int)$labdefence->id, max(1, $from - 86400), $to + 86400);
        $trainers = slot_repository::get_busy_trainers_by_slot(array_map(static function($slot): int {
            return (int)$slot->id;
        }, $slots));
        foreach ($slots as $slot) {
            if (!array_intersect($candidate['trainerids'], $trainers[(int)$slot->id] ?? [])) {
                continue;
            }
            $slotend = (int)$slot->starttime + (int)$slot->duration;
            if ($from < $slotend && (int)$slot->starttime < $to) {
                return (int)$slot->id;
            }
        }
        return 0;
    }
}
