<?php
// This file is part of Moodle - http://moodle.org/.

namespace mod_labdefence\local\schedule;

/**
 * Integration tests for materialized schedule creation.
 *
 * @package   mod_labdefence
 * @category  test
 * @copyright 2026
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class schedule_builder_test extends \advanced_testcase {
    /** @var \stdClass */
    private $course;
    /** @var \stdClass */
    private $labdefence;
    /** @var \stdClass */
    private $cm;
    /** @var \context_module */
    private $context;
    /** @var int */
    private $userid;
    /** @var \stdClass */
    private $coordinator;

    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        $this->setAdminUser();
        $this->course = $this->getDataGenerator()->create_course();
        $this->labdefence = $this->getDataGenerator()->create_module('labdefence', [
            'course' => $this->course->id,
            'name' => 'Schedule test',
            'nocalendareventslotcreation' => 1,
        ]);
        $this->cm = get_coursemodule_from_instance('labdefence', $this->labdefence->id, $this->course->id,
            false, MUST_EXIST);
        $this->context = \context_module::instance($this->cm->id);
        $this->coordinator = $this->getDataGenerator()->create_user();
        $this->getDataGenerator()->enrol_user($this->coordinator->id, $this->course->id, 'editingteacher');
        $this->userid = (int)$this->coordinator->id;
        $this->setUser($this->coordinator);
        $this->assertTrue(has_capability('mod/labdefence:viewalltrainerlanes', $this->context, $this->userid, false));
        $this->assertTrue(has_capability('mod/labdefence:leadslots', $this->context, $this->userid, false));
    }

    public function test_create_is_idempotent_for_same_request_token(): void {
        global $DB;

        $input = $this->one_future_slot_input();
        $token = 'r235idempotencytoken000000000001';
        $proof = $this->preview_proof($input);
        $first = schedule_builder::create($this->cm, $this->labdefence, $this->context, $this->userid, $token, $input,
            $proof['previewid'], $proof['previewhash']);
        // An idempotent replay is authorized by the already-committed request token and does not need a live preview.
        $second = schedule_builder::create($this->cm, $this->labdefence, $this->context, $this->userid, $token, $input);

        $this->assertFalse($first['replayed']);
        $this->assertTrue($second['replayed']);
        $this->assertSame(1, (int)$first['created']);
        $this->assertSame((int)$first['batchid'], (int)$second['batchid']);
        $this->assertSame(1, (int)$DB->count_records('labdefence_slot_batches', [
            'labdefenceid' => $this->labdefence->id,
            'requesttoken' => $token,
        ]));
        $this->assertSame(1, (int)$DB->count_records('labdefence_slots', ['batchid' => $first['batchid']]));
    }

    public function test_per_trainer_mode_materializes_parallel_rows_for_multiple_trainers(): void {
        global $DB;

        $teacher1 = $this->getDataGenerator()->create_user();
        $teacher2 = $this->getDataGenerator()->create_user();
        $this->getDataGenerator()->enrol_user($teacher1->id, $this->course->id, 'teacher');
        $this->getDataGenerator()->enrol_user($teacher2->id, $this->course->id, 'teacher');

        $input = $this->one_future_slot_input([
            'trainerids' => [(int)$teacher1->id, (int)$teacher2->id],
            'parallelmode' => schedule_preview_service::PARALLEL_PER_TRAINER,
        ]);
        $proof = $this->preview_proof($input);
        $result = schedule_builder::create($this->cm, $this->labdefence, $this->context, $this->userid,
            'r235paralleltrainers000000000001', $input, $proof['previewid'], $proof['previewhash']);

        $this->assertSame(2, (int)$result['created']);
        $slots = $DB->get_records('labdefence_slots', ['batchid' => (int)$result['batchid']], 'id ASC');
        $this->assertCount(2, $slots);
        $trainerids = [];
        foreach ($slots as $slot) {
            $mapped = $DB->get_fieldset_select('labdefence_slot_trainer', 'trainerid', 'slotid = :slotid',
                ['slotid' => (int)$slot->id]);
            $this->assertCount(1, $mapped);
            $trainerids[] = (int)reset($mapped);
        }
        sort($trainerids, SORT_NUMERIC);
        $expected = [(int)$teacher1->id, (int)$teacher2->id];
        sort($expected, SORT_NUMERIC);
        $this->assertSame($expected, $trainerids);
    }

    public function test_meeting_resource_is_snapshotted_into_slot(): void {
        global $DB;

        $resourceid = meeting_resource_service::save($this->labdefence, $this->context, $this->userid, [
            'scope' => 'user',
            'name' => 'My KonturTalk room',
            'type' => 'online',
            'provider' => 'konturtalk',
            'url' => 'https://team1.ktalk.ru/room-v1',
            'isdefault' => 1,
        ]);
        $input = $this->one_future_slot_input(['meetingresourceid' => $resourceid]);
        $proof = $this->preview_proof($input);
        $result = schedule_builder::create($this->cm, $this->labdefence, $this->context, $this->userid,
            'r235snapshotresource0000000000001', $input, $proof['previewid'], $proof['previewhash']);
        $slot = $DB->get_record('labdefence_slots', ['batchid' => $result['batchid']], '*', MUST_EXIST);
        $this->assertSame('https://team1.ktalk.ru/room-v1', $slot->locationlink);
        $this->assertSame($resourceid, (int)$slot->meetingresourceid);

        meeting_resource_service::save($this->labdefence, $this->context, $this->userid, [
            'id' => $resourceid,
            'scope' => 'user',
            'name' => 'My KonturTalk room',
            'type' => 'online',
            'provider' => 'konturtalk',
            'url' => 'https://team1.ktalk.ru/room-v2',
            'isdefault' => 1,
        ]);

        $slot = $DB->get_record('labdefence_slots', ['id' => $slot->id], '*', MUST_EXIST);
        $this->assertSame('https://team1.ktalk.ru/room-v1', $slot->locationlink,
            'Existing materialized slot must keep its original meeting URL snapshot.');
    }

    public function test_konturtalk_kind_rejects_unapproved_https_host(): void {
        set_config('konturtalkhosts', '*.ktalk.ru,ktalk.ru,talk.skbkontur.ru', 'labdefence');
        $this->expectException(\moodle_exception::class);
        meeting_resource_service::save($this->labdefence, $this->context, $this->userid, [
            'scope' => 'user',
            'name' => 'Not KonturTalk',
            'resourcekind' => 'konturtalk',
            'url' => 'https://example.test/not-kontur-talk',
        ]);
    }

    public function test_unsupported_meeting_provider_is_rejected(): void {
        $this->expectException(\moodle_exception::class);
        meeting_resource_service::save($this->labdefence, $this->context, $this->userid, [
            'scope' => 'user',
            'name' => 'Legacy Zoom room',
            'type' => 'online',
            'provider' => 'zoom',
            'url' => 'https://example.test/zoom',
        ]);
    }

    public function test_classroom_resource_clears_stale_url(): void {
        global $DB;

        $resourceid = meeting_resource_service::save($this->labdefence, $this->context, $this->userid, [
            'scope' => 'user',
            'name' => 'Room 305',
            'resourcekind' => 'room',
            'locationtext' => 'Аудитория 305',
            'url' => 'https://example.test/stale-link',
        ]);
        $resource = $DB->get_record('labdefence_meeting_resources', ['id' => $resourceid], '*', MUST_EXIST);
        $this->assertSame('physical', $resource->type);
        $this->assertSame('room', $resource->provider);
        $this->assertSame('', (string)$resource->url);
        $this->assertSame('Аудитория 305', $resource->locationtext);
    }

    public function test_disabled_supported_resource_can_be_reopened_for_management(): void {
        global $DB;

        $resourceid = meeting_resource_service::save($this->labdefence, $this->context, $this->userid, [
            'scope' => 'user',
            'name' => 'Room 101',
            'resourcekind' => 'room',
            'locationtext' => 'Аудитория 101',
        ]);
        meeting_resource_service::disable($this->labdefence, $this->context, $this->userid, $resourceid);

        $managed = meeting_resource_service::get_for_labdefence(
            $resourceid, $this->labdefence, $this->userid, false
        );
        $this->assertSame(0, (int)$managed->enabled);

        meeting_resource_service::save($this->labdefence, $this->context, $this->userid, [
            'id' => $resourceid,
            'scope' => 'user',
            'name' => 'Room 101',
            'resourcekind' => 'room',
            'locationtext' => 'Аудитория 101',
            'enabled' => 1,
        ]);
        $this->assertSame(1, (int)$DB->get_field('labdefence_meeting_resources', 'enabled', ['id' => $resourceid]));
    }

    public function test_direct_non_https_meeting_url_is_rejected(): void {
        $input = $this->one_future_slot_input([
            'location' => 'Online',
            'locationlink' => 'http://example.test/not-https',
        ]);

        $this->expectException(\moodle_exception::class);
        schedule_preview_service::preview($this->labdefence, $this->context, $this->userid, $input);
    }

    public function test_create_without_preview_is_rejected(): void {
        $input = $this->one_future_slot_input();
        $this->expectException(\moodle_exception::class);
        $this->expectExceptionMessage(get_string('schedulepreviewrequired', 'labdefence'));
        schedule_builder::create($this->cm, $this->labdefence, $this->context, $this->userid,
            'r238previewrequired000000000001', $input);
    }

    public function test_changed_payload_invalidates_preview(): void {
        $input = $this->one_future_slot_input();
        $proof = $this->preview_proof($input);
        $changed = $input;
        $changed['batchname'] = 'Changed after preview';

        $this->expectException(\moodle_exception::class);
        $this->expectExceptionMessage(get_string('schedulepreviewchanged', 'labdefence'));
        schedule_builder::create($this->cm, $this->labdefence, $this->context, $this->userid,
            'r238previewchanged0000000000001', $changed, $proof['previewid'], $proof['previewhash']);
    }

    /** Issue the same short-lived proof used by the browser preview endpoint. */
    private function preview_proof(array $input): array {
        $preview = schedule_preview_service::preview(
            $this->labdefence, $this->context, $this->userid, $input
        );
        return schedule_preview_service::issue_preview_token($this->labdefence, $this->userid, $input, $preview);
    }

    /**
     * @param array $overrides
     * @return array
     */
    private function one_future_slot_input(array $overrides = []): array {
        $date = new \DateTimeImmutable('+21 days', new \DateTimeZone('UTC'));
        $base = [
            'periodfrom' => $date->format('Y-m-d'),
            'periodto' => $date->format('Y-m-d'),
            'timezone' => 'UTC',
            'rules' => [[
                'weekday' => (int)$date->format('N'),
                'from' => '14:00',
                'to' => '14:15',
            ]],
            'duration' => 900,
            'gap' => 0,
            'trainerids' => [$this->userid],
            'parallelmode' => schedule_preview_service::PARALLEL_PER_TRAINER,
            'maxparticipants' => 1,
            'visibility' => 2,
            'visible' => 1,
            'teachervisible' => 1,
            'notificationtime' => 0,
            'availablefrom' => 0,
            'comments' => '',
            'meetingresourceid' => 0,
            'location' => '',
            'locationlink' => '',
            'excludedates' => [],
            'batchname' => 'PHPUnit batch',
        ];
        return array_replace($base, $overrides);
    }
}
