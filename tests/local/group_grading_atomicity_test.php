<?php
// This file is part of Moodle - http://moodle.org/.

namespace mod_labdefence\local;

/**
 * Transactional regression tests for logical group grading.
 *
 * @package   mod_labdefence
 * @category  test
 * @copyright 2026
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class group_grading_atomicity_test extends \advanced_testcase {
    protected function setUp(): void {
        global $CFG;
        parent::setUp();
        $this->resetAfterTest();
        require_once($CFG->dirroot . '/mod/labdefence/locallib.php');
    }

    public function test_late_validation_failure_rolls_back_all_group_members(): void {
        global $DB;

        $this->setAdminUser();
        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $teacher = $generator->create_user();
        $students = [
            $generator->create_user(),
            $generator->create_user(),
            $generator->create_user(),
        ];
        $generator->enrol_user($teacher->id, $course->id, 'teacher');
        foreach ($students as $student) {
            $generator->enrol_user($student->id, $course->id, 'student');
        }
        $labdefence = $generator->create_module('labdefence', [
            'course' => $course->id,
            'labdefencemode' => 1,
            'nocalendareventslotcreation' => 1,
        ]);
        $labid = labitem_manager::create((int)$labdefence->id, 'LR1', 'Laboratory 1', 5.0);
        $lab = labitem_manager::get((int)$labdefence->id, $labid);

        /** @var \mod_labdefence_generator $orggenerator */
        $orggenerator = $generator->get_plugin_generator('mod_labdefence');
        $slot = $orggenerator->create_slot($labdefence, ['maxparticipants' => 3]);
        $orggenerator->create_slot_trainer((int)$slot->id, (int)$teacher->id);
        $groupid = 777;
        $appointments = [];
        foreach ($students as $student) {
            $appointments[] = $orggenerator->create_appointment((int)$slot->id, (int)$student->id, [
                'groupid' => $groupid,
                'applicantid' => (int)$students[0]->id,
                'labitemid' => (int)$lab->id,
            ]);
        }

        $this->setUser($teacher);
        $data = (object)[
            'apps' => [
                (int)$appointments[0]->id => ['attended' => 1, 'grade' => '3.0', 'feedback' => 'first'],
                (int)$appointments[1]->id => ['attended' => 1, 'grade' => '4.0', 'feedback' => 'second'],
                // Deliberately fail only after two valid rows have already been processed locally.
                (int)$appointments[2]->id => ['attended' => 1, 'grade' => '9.0', 'feedback' => 'invalid'],
            ],
            'slotenable' => [(int)$slot->id => 1],
        ];

        try {
            \labdefence_evaluate_slots($data, $labdefence);
            $this->fail('The invalid final group member must abort the whole grading operation.');
        } catch (\moodle_exception $e) {
            $this->assertSame('labgradeoutofrange', $e->errorcode);
        }

        $gradeitem = \grade_item::fetch([
            'courseid' => (int)$course->id,
            'itemtype' => 'mod',
            'itemmodule' => 'labdefence',
            'iteminstance' => (int)$labdefence->id,
            'itemnumber' => (int)$lab->itemnumber,
        ]);
        $this->assertNotFalse($gradeitem);

        foreach ($appointments as $index => $appointment) {
            $saved = $DB->get_record('labdefence_slot_appointments', ['id' => (int)$appointment->id], '*', MUST_EXIST);
            $this->assertNull($saved->attended, 'Member ' . $index . ' attendance must roll back.');
            $this->assertNull($saved->grade, 'Member ' . $index . ' local grade must roll back.');
            $this->assertSame('', (string)$saved->feedback, 'Member ' . $index . ' feedback must roll back.');
            $grade = \grade_grade::fetch(['itemid' => (int)$gradeitem->id, 'userid' => (int)$students[$index]->id]);
            if ($grade !== false) {
                $this->assertNull($grade->rawgrade, 'Member ' . $index . ' Gradebook raw grade must roll back.');
            }
        }
    }

    public function test_ajax_group_grading_updates_every_physical_group_member(): void {
        global $DB;

        $this->setAdminUser();
        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $teacher = $generator->create_user();
        $students = [
            $generator->create_user(),
            $generator->create_user(),
            $generator->create_user(),
        ];
        $generator->enrol_user($teacher->id, $course->id, 'teacher');
        foreach ($students as $student) {
            $generator->enrol_user($student->id, $course->id, 'student');
        }
        $labdefence = $generator->create_module('labdefence', [
            'course' => $course->id,
            'labdefencemode' => 1,
            'nocalendareventslotcreation' => 1,
        ]);
        $labid = labitem_manager::create((int)$labdefence->id, 'LR1', 'Laboratory 1', 5.0);
        $lab = labitem_manager::get((int)$labdefence->id, $labid);

        /** @var \mod_labdefence_generator $orggenerator */
        $orggenerator = $generator->get_plugin_generator('mod_labdefence');
        $slot = $orggenerator->create_slot($labdefence, ['maxparticipants' => 3]);
        $orggenerator->create_slot_trainer((int)$slot->id, (int)$teacher->id);
        $groupid = 778;
        $appointments = [];
        foreach ($students as $student) {
            $appointments[] = $orggenerator->create_appointment((int)$slot->id, (int)$student->id, [
                'groupid' => $groupid,
                'applicantid' => (int)$students[0]->id,
                'labitemid' => (int)$lab->id,
            ]);
        }
        $cm = get_coursemodule_from_instance('labdefence', $labdefence->id, $course->id, false, MUST_EXIST);

        $this->setUser($teacher);
        $result = \mod_labdefence\external\grade_appointment::execute(
            (int)$cm->id, (int)$appointments[0]->id, true, '4.5', 'group feedback'
        );
        $this->assertTrue($result['saved']);

        $gradeitem = \grade_item::fetch([
            'courseid' => (int)$course->id,
            'itemtype' => 'mod',
            'itemmodule' => 'labdefence',
            'iteminstance' => (int)$labdefence->id,
            'itemnumber' => (int)$lab->itemnumber,
        ]);
        $this->assertNotFalse($gradeitem);

        foreach ($appointments as $index => $appointment) {
            $saved = $DB->get_record('labdefence_slot_appointments', ['id' => (int)$appointment->id], '*', MUST_EXIST);
            $this->assertSame(1, (int)$saved->attended, 'Member ' . $index . ' attendance must be propagated.');
            $this->assertEquals(4.5, (float)$saved->grade, 'Member ' . $index . ' grade must be propagated.');
            $this->assertSame('group feedback', (string)$saved->feedback,
                'Member ' . $index . ' feedback must be propagated.');
            $grade = \grade_grade::fetch(['itemid' => (int)$gradeitem->id, 'userid' => (int)$students[$index]->id]);
            $this->assertNotFalse($grade, 'Member ' . $index . ' must have a Gradebook row.');
            $this->assertEquals(4.5, (float)$grade->rawgrade,
                'Member ' . $index . ' Gradebook grade must be propagated.');
        }
    }
}
