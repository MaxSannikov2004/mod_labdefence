<?php
// This file is part of Moodle - http://moodle.org/.

namespace mod_labdefence\local;

/**
 * Lab identity lifecycle tests for direct booking and re-registration.
 *
 * @package   mod_labdefence
 * @category  test
 * @copyright 2026
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class booking_lifecycle_test extends \advanced_testcase {
    protected function setUp(): void {
        global $CFG;
        parent::setUp();
        $this->resetAfterTest();
        // Lifecycle tests below exercise lab/reregister semantics, not registration deadlines.
        set_config('forcedeadline', 0, 'labdefence');
        require_once($CFG->dirroot . '/mod/labdefence/locallib.php');
    }

    public function test_lab_booking_policy_allows_another_laboratory_after_active_booking(): void {
        global $DB;

        $this->setAdminUser();
        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $student = $generator->create_user();
        $generator->enrol_user($student->id, $course->id, 'student');
        $labdefence = $generator->create_module('labdefence', [
            'course' => $course->id,            'nocalendareventslotcreation' => 1,
        ]);
        $lab1id = labitem_manager::create((int)$labdefence->id, 'LR1', 'Laboratory 1', 3.0);
        $lab2id = labitem_manager::create((int)$labdefence->id, 'LR2', 'Laboratory 2', 4.0);

        /** @var \mod_labdefence_generator $orggenerator */
        $orggenerator = $generator->get_plugin_generator('mod_labdefence');
        $slot = $orggenerator->create_slot($labdefence, ['starttime' => time() + HOURSECS]);
        $orggenerator->create_appointment((int)$slot->id, (int)$student->id, ['labitemid' => $lab1id]);

        $fresh = $DB->get_record('labdefence', ['id' => (int)$labdefence->id], '*', MUST_EXIST);
        $policy = \labdefence_subject_booking_policy($fresh, (int)$student->id, null);
        $this->assertTrue($policy['lefttobook']);
        $this->assertTrue($policy['hasactiveappointment']);
        $this->assertSame(1, $policy['active']);

        $same = \labdefence_labdefence_validate_booking($fresh, $lab1id, (int)$student->id, null);
        $this->assertFalse($same['ok']);
        $this->assertSame('labactiveforthislab', $same['reason']);

        $different = \labdefence_labdefence_validate_booking($fresh, $lab2id, (int)$student->id, null);
        $this->assertTrue($different['ok']);
    }

    public function test_overlapping_different_lab_booking_is_denied(): void {
        $this->setAdminUser();
        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $student = $generator->create_user();
        $generator->enrol_user($student->id, $course->id, 'student');
        $labdefence = $generator->create_module('labdefence', [
            'course' => $course->id,            'nocalendareventslotcreation' => 1,
        ]);
        $lab1id = labitem_manager::create((int)$labdefence->id, 'LR1', 'Laboratory 1', 3.0);
        $lab2id = labitem_manager::create((int)$labdefence->id, 'LR2', 'Laboratory 2', 4.0);
        /** @var \mod_labdefence_generator $orggenerator */
        $orggenerator = $generator->get_plugin_generator('mod_labdefence');
        $start = time() + HOURSECS;
        $slot1 = $orggenerator->create_slot($labdefence, ['starttime' => $start, 'duration' => 1800]);
        $target = $orggenerator->create_slot($labdefence, ['starttime' => $start + 900, 'duration' => 1800]);
        $orggenerator->create_appointment((int)$slot1->id, (int)$student->id, ['labitemid' => $lab1id]);

        $result = \labdefence_labdefence_validate_booking(
            $labdefence, $lab2id, (int)$student->id, null, 0, $target
        );
        $this->assertFalse($result['ok']);
        $this->assertSame('labtimeconflict', $result['reason']);
    }

    public function test_nonoverlapping_different_lab_booking_is_allowed(): void {
        $this->setAdminUser();
        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $student = $generator->create_user();
        $generator->enrol_user($student->id, $course->id, 'student');
        $labdefence = $generator->create_module('labdefence', [
            'course' => $course->id,            'nocalendareventslotcreation' => 1,
        ]);
        $lab1id = labitem_manager::create((int)$labdefence->id, 'LR1', 'Laboratory 1', 3.0);
        $lab2id = labitem_manager::create((int)$labdefence->id, 'LR2', 'Laboratory 2', 4.0);
        /** @var \mod_labdefence_generator $orggenerator */
        $orggenerator = $generator->get_plugin_generator('mod_labdefence');
        $start = time() + HOURSECS;
        $slot1 = $orggenerator->create_slot($labdefence, ['starttime' => $start, 'duration' => 900]);
        $target = $orggenerator->create_slot($labdefence, ['starttime' => $start + 1800, 'duration' => 900]);
        $orggenerator->create_appointment((int)$slot1->id, (int)$student->id, ['labitemid' => $lab1id]);

        $result = \labdefence_labdefence_validate_booking(
            $labdefence, $lab2id, (int)$student->id, null, 0, $target
        );
        $this->assertTrue($result['ok']);
    }


    public function test_reregister_explicit_source_preserves_other_laboratory(): void {
        global $DB;

        $this->setAdminUser();
        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $student = $generator->create_user();
        $generator->enrol_user($student->id, $course->id, 'student');
        $labdefence = $generator->create_module('labdefence', [
            'course' => $course->id,            'nocalendareventslotcreation' => 1,
        ]);
        $lab1id = labitem_manager::create((int)$labdefence->id, 'LR1', 'Laboratory 1', 3.0);
        $lab2id = labitem_manager::create((int)$labdefence->id, 'LR2', 'Laboratory 2', 4.0);
        /** @var \mod_labdefence_generator $orggenerator */
        $orggenerator = $generator->get_plugin_generator('mod_labdefence');
        $start = time() + HOURSECS;
        $slot1 = $orggenerator->create_slot($labdefence, ['starttime' => $start]);
        $slot2 = $orggenerator->create_slot($labdefence, ['starttime' => $start + HOURSECS]);
        $target = $orggenerator->create_slot($labdefence, ['starttime' => $start + 2 * HOURSECS]);
        $app1 = $orggenerator->create_appointment((int)$slot1->id, (int)$student->id, ['labitemid' => $lab1id]);
        $app2 = $orggenerator->create_appointment((int)$slot2->id, (int)$student->id, ['labitemid' => $lab2id]);

        $this->setUser($student);
        $this->assertFalse(\labdefence_reregister_appointment((int)$target->id, 0, null, 0),
            'Lab Defence reregister must never guess the source appointment.');
        $this->assertTrue(\labdefence_reregister_appointment((int)$target->id, 0, null, (int)$app2->id));

        $this->assertTrue($DB->record_exists('labdefence_slot_appointments', ['id' => (int)$app1->id]));
        $this->assertFalse($DB->record_exists('labdefence_slot_appointments', ['id' => (int)$app2->id]));
        $moved = $DB->get_record('labdefence_slot_appointments', [
            'slotid' => (int)$target->id,
            'userid' => (int)$student->id,
        ], '*', MUST_EXIST);
        $this->assertSame($lab2id, (int)$moved->labitemid);
    }

    public function test_group_teacher_policy_allows_only_shared_group_teacher(): void {
        global $DB;

        $this->setAdminUser();
        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $student = $generator->create_user();
        $allowedteacher = $generator->create_user();
        $otherteacher = $generator->create_user();
        $generator->enrol_user($student->id, $course->id, 'student');
        $generator->enrol_user($allowedteacher->id, $course->id, 'teacher');
        $generator->enrol_user($otherteacher->id, $course->id, 'teacher');
        $group = $generator->create_group(['courseid' => $course->id]);
        groups_add_member((int)$group->id, (int)$student->id);
        groups_add_member((int)$group->id, (int)$allowedteacher->id);

        $labdefence = $generator->create_module('labdefence', [
            'course' => $course->id,            'labdefenceteacherpolicy' => LABDEFENCE_LAB_TEACHERS_GROUP,
            'nocalendareventslotcreation' => 1,
        ]);
        $fresh = $DB->get_record('labdefence', ['id' => (int)$labdefence->id], '*', MUST_EXIST);
        $this->assertTrue(\labdefence_labdefence_teacher_allowed($fresh, (int)$allowedteacher->id,
            (int)$student->id, null));
        $this->assertFalse(\labdefence_labdefence_teacher_allowed($fresh, (int)$otherteacher->id,
            (int)$student->id, null));
    }

    public function test_group_teacher_policy_is_enforced_on_direct_booking(): void {
        global $DB;

        $this->setAdminUser();
        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $student = $generator->create_user();
        $allowedteacher = $generator->create_user();
        $otherteacher = $generator->create_user();
        $generator->enrol_user($student->id, $course->id, 'student');
        $generator->enrol_user($allowedteacher->id, $course->id, 'teacher');
        $generator->enrol_user($otherteacher->id, $course->id, 'teacher');
        $group = $generator->create_group(['courseid' => $course->id]);
        groups_add_member((int)$group->id, (int)$student->id);
        groups_add_member((int)$group->id, (int)$allowedteacher->id);
        $labdefence = $generator->create_module('labdefence', [
            'course' => $course->id,            'labdefenceteacherpolicy' => LABDEFENCE_LAB_TEACHERS_GROUP,
            'nocalendareventslotcreation' => 1,
        ]);
        $labid = labitem_manager::create((int)$labdefence->id, 'LR1', 'Laboratory 1', 3.0);
        /** @var \mod_labdefence_generator $orggenerator */
        $orggenerator = $generator->get_plugin_generator('mod_labdefence');
        $slot = $orggenerator->create_slot($labdefence, ['starttime' => time() + 2 * HOURSECS]);
        $orggenerator->create_slot_trainer((int)$slot->id, (int)$allowedteacher->id);
        $orggenerator->create_slot_trainer((int)$slot->id, (int)$otherteacher->id);

        $this->setUser($student);
        $reason = null;
        $this->assertFalse(\labdefence_register_appointment((int)$slot->id, 0, (int)$student->id, false,
            (int)$otherteacher->id, false, false, null, null, $reason, (int)$labid, false));
        $this->assertSame('labteacherpolicydenied', $reason);
        $this->assertSame(0, $DB->count_records('labdefence_slot_appointments', ['slotid' => (int)$slot->id]));

        $reason = null;
        $this->assertNotFalse(\labdefence_register_appointment((int)$slot->id, 0, (int)$student->id, false,
            (int)$allowedteacher->id, false, false, null, null, $reason, (int)$labid, false));
        $this->assertSame(1, $DB->count_records('labdefence_slot_appointments', ['slotid' => (int)$slot->id]));
    }


}
