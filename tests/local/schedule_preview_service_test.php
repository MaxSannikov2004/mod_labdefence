<?php
// This file is part of Moodle - http://moodle.org/.

namespace mod_labdefence\local\schedule;

/**
 * Tests for DST-safe schedule expansion and request validation.
 *
 * @package   mod_labdefence
 * @category  test
 * @copyright 2026
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class schedule_preview_service_test extends \advanced_testcase {
    /** @var \stdClass */
    private $labdefence;
    /** @var \context_module */
    private $context;
    /** @var int */
    private $userid;

    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        $this->setAdminUser();
        $course = $this->getDataGenerator()->create_course();
        $this->labdefence = $this->getDataGenerator()->create_module('labdefence', [
            'course' => $course->id,
            'nocalendareventslotcreation' => 1,
        ]);
        $cm = get_coursemodule_from_instance('labdefence', $this->labdefence->id, $course->id, false, MUST_EXIST);
        $this->context = \context_module::instance($cm->id);
        $coordinator = $this->getDataGenerator()->create_user();
        $this->getDataGenerator()->enrol_user($coordinator->id, $course->id, 'editingteacher');
        $this->userid = (int)$coordinator->id;
        $this->setUser($coordinator);
        $this->assertTrue(has_capability('mod/labdefence:viewalltrainerlanes', $this->context, $this->userid, false));
        $this->assertTrue(has_capability('mod/labdefence:leadslots', $this->context, $this->userid, false));
    }

    public function test_spring_forward_nonexistent_wall_clock_time_is_rejected(): void {
        $input = $this->base_input([
            'periodfrom' => '2027-03-28',
            'periodto' => '2027-03-28',
            'timezone' => 'Europe/Amsterdam',
            'rules' => [[
                'weekday' => 7,
                'from' => '02:30',
                'to' => '03:30',
            ]],
            'duration' => 1800,
        ]);
        $normalized = schedule_preview_service::normalize($this->labdefence, $this->context, $this->userid, $input);

        $this->expectException(\moodle_exception::class);
        $this->expectExceptionMessage(get_string('scheduledstinvalidtime', 'labdefence', '2027-03-28 02:30:00'));
        schedule_preview_service::expand($this->labdefence, $this->userid, $normalized);
    }

    public function test_local_16_00_remains_16_00_across_autumn_dst_transition(): void {
        $input = $this->base_input([
            'periodfrom' => '2026-10-19',
            'periodto' => '2026-10-26',
            'timezone' => 'Europe/Amsterdam',
            'rules' => [[
                'weekday' => 1,
                'from' => '16:00',
                'to' => '16:30',
            ]],
            'duration' => 1800,
        ]);
        $normalized = schedule_preview_service::normalize($this->labdefence, $this->context, $this->userid, $input);
        $items = schedule_preview_service::expand($this->labdefence, $this->userid, $normalized);

        $this->assertCount(2, $items);
        $tz = new \DateTimeZone('Europe/Amsterdam');
        $localtimes = array_map(static function(array $item) use ($tz): string {
            return (new \DateTimeImmutable('@' . $item['starttime']))->setTimezone($tz)->format('Y-m-d H:i');
        }, $items);
        $this->assertSame(['2026-10-19 16:00', '2026-10-26 16:00'], $localtimes);
    }

    public function test_overlapping_rules_for_same_trainer_are_reported_as_conflict(): void {
        $future = new \DateTimeImmutable('+30 days', new \DateTimeZone('UTC'));
        $weekday = (int)$future->format('N');
        $date = $future->format('Y-m-d');
        $input = $this->base_input([
            'periodfrom' => $date,
            'periodto' => $date,
            'timezone' => 'UTC',
            'rules' => [
                ['weekday' => $weekday, 'from' => '14:00', 'to' => '15:00'],
                ['weekday' => $weekday, 'from' => '14:15', 'to' => '15:15'],
            ],
            'duration' => 1800,
        ]);
        $preview = schedule_preview_service::preview($this->labdefence, $this->context, $this->userid, $input);

        $this->assertGreaterThan(0, (int)$preview['summary']['conflicts']);
    }

    public function test_selected_mentor_appointment_blocks_parallel_builder_for_that_mentor(): void {
        $generator = $this->getDataGenerator();
        $teacherA = $generator->create_user();
        $teacherB = $generator->create_user();
        $student = $generator->create_user();
        $generator->enrol_user($teacherA->id, $this->labdefence->course, 'teacher');
        $generator->enrol_user($teacherB->id, $this->labdefence->course, 'teacher');
        $generator->enrol_user($student->id, $this->labdefence->course, 'student');
        /** @var \mod_labdefence_generator $orggenerator */
        $orggenerator = $generator->get_plugin_generator('mod_labdefence');

        $future = new \DateTimeImmutable('+35 days', new \DateTimeZone('UTC'));
        $future = $future->setTime(14, 0, 0);
        $slot = $orggenerator->create_slot($this->labdefence, [
            'starttime' => $future->getTimestamp(),
            'duration' => 1800,
        ]);
        $orggenerator->create_slot_trainer((int)$slot->id, (int)$teacherA->id);
        $orggenerator->create_appointment((int)$slot->id, (int)$student->id, [
            'teacherapplicantid' => (int)$teacherB->id,
        ]);

        $input = $this->base_input([
            'periodfrom' => $future->format('Y-m-d'),
            'periodto' => $future->format('Y-m-d'),
            'timezone' => 'UTC',
            'rules' => [[
                'weekday' => (int)$future->format('N'),
                'from' => '14:00',
                'to' => '14:30',
            ]],
            'duration' => 1800,
            'trainerids' => [(int)$teacherB->id],
        ]);
        $preview = schedule_preview_service::preview($this->labdefence, $this->context, $this->userid, $input);
        $this->assertSame(1, (int)$preview['summary']['conflicts']);
    }

    public function test_selected_mentor_queue_blocks_parallel_builder_for_that_mentor(): void {
        $generator = $this->getDataGenerator();
        $teacherA = $generator->create_user();
        $teacherB = $generator->create_user();
        $student = $generator->create_user();
        $generator->enrol_user($teacherA->id, $this->labdefence->course, 'teacher');
        $generator->enrol_user($teacherB->id, $this->labdefence->course, 'teacher');
        $generator->enrol_user($student->id, $this->labdefence->course, 'student');
        /** @var \mod_labdefence_generator $orggenerator */
        $orggenerator = $generator->get_plugin_generator('mod_labdefence');

        $future = new \DateTimeImmutable('+42 days', new \DateTimeZone('UTC'));
        $future = $future->setTime(14, 0, 0);
        $slot = $orggenerator->create_slot($this->labdefence, [
            'starttime' => $future->getTimestamp(),
            'duration' => 1800,
        ]);
        $orggenerator->create_slot_trainer((int)$slot->id, (int)$teacherA->id);
        $orggenerator->create_queue((int)$slot->id, (int)$student->id, [
            'teacherapplicantid' => (int)$teacherB->id,
        ]);

        $input = $this->base_input([
            'periodfrom' => $future->format('Y-m-d'),
            'periodto' => $future->format('Y-m-d'),
            'timezone' => 'UTC',
            'rules' => [[
                'weekday' => (int)$future->format('N'),
                'from' => '14:00',
                'to' => '14:30',
            ]],
            'duration' => 1800,
            'trainerids' => [(int)$teacherB->id],
        ]);
        $preview = schedule_preview_service::preview($this->labdefence, $this->context, $this->userid, $input);
        $this->assertSame(1, (int)$preview['summary']['conflicts']);
    }

    public function test_lab_defence_rejects_legacy_pooled_builder_mode(): void {
        $labdefence = clone $this->labdefence;
        $labdefence->labdefencemode = 1;
        $input = $this->base_input([
            'parallelmode' => schedule_preview_service::PARALLEL_POOLED,
        ]);

        $this->expectException(\moodle_exception::class);
        schedule_preview_service::normalize($labdefence, $this->context, $this->userid, $input);
    }

    public function test_recurrence_span_over_730_days_is_rejected(): void {
        $input = $this->base_input([
            'periodfrom' => '2026-01-01',
            'periodto' => '2028-01-02',
            'timezone' => 'UTC',
        ]);

        $this->expectException(\moodle_exception::class);
        schedule_preview_service::normalize($this->labdefence, $this->context, $this->userid, $input);
    }

    /**
     * @param array $overrides
     * @return array
     */
    private function base_input(array $overrides = []): array {
        $base = [
            'periodfrom' => '2026-09-01',
            'periodto' => '2026-09-01',
            'timezone' => 'UTC',
            'rules' => [['weekday' => 2, 'from' => '14:00', 'to' => '15:00']],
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
        ];
        return array_replace($base, $overrides);
    }
}
