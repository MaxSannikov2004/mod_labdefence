<?php
// This file is part of Moodle - http://moodle.org/.

namespace mod_labdefence\local;

/**
 * Integration tests for Lab Defence grading and Gradebook projection.
 *
 * @package   mod_labdefence
 * @category  test
 * @copyright 2026
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class labgrade_manager_test extends \advanced_testcase {
    /** @var \stdClass */
    private $course;
    /** @var \stdClass */
    private $labdefence;
    /** @var \stdClass */
    private $teacher;
    /** @var \stdClass */
    private $student;
    /** @var \stdClass */
    private $slot;
    /** @var \stdClass */
    private $labitem;
    /** @var \stdClass */
    private $appointment;

    protected function setUp(): void {
        global $CFG;
        parent::setUp();
        $this->resetAfterTest();
        require_once($CFG->dirroot . '/mod/labdefence/locallib.php');

        $this->setAdminUser();
        $generator = $this->getDataGenerator();
        $this->course = $generator->create_course();
        $this->teacher = $generator->create_user();
        $this->student = $generator->create_user();
        $generator->enrol_user($this->teacher->id, $this->course->id, 'teacher');
        $generator->enrol_user($this->student->id, $this->course->id, 'student');
        $this->labdefence = $generator->create_module('labdefence', [
            'course' => $this->course->id,
            'name' => 'Lab defence',
            'labdefencemode' => 1,
            'nocalendareventslotcreation' => 1,
        ]);
        $labid = labitem_manager::create((int)$this->labdefence->id, 'LR1', 'Laboratory 1', 5.0);
        $this->labitem = labitem_manager::get((int)$this->labdefence->id, $labid);

        /** @var \mod_labdefence_generator $orggenerator */
        $orggenerator = $generator->get_plugin_generator('mod_labdefence');
        $this->slot = $orggenerator->create_slot($this->labdefence, [
            'starttime' => time() + HOURSECS,
        ]);
        $orggenerator->create_slot_trainer((int)$this->slot->id, (int)$this->teacher->id);
        $this->appointment = $orggenerator->create_appointment((int)$this->slot->id, (int)$this->student->id, [
            'labitemid' => (int)$this->labitem->id,
        ]);
        $this->setUser($this->teacher);
    }

    public function test_decimal_grade_is_projected_to_the_correct_grade_item(): void {
        global $DB;

        $data = (object)[
            'apps' => [
                (int)$this->appointment->id => [
                    'attended' => 1,
                    'grade' => '3.75',
                    'feedback' => 'Good defence',
                ],
            ],
            'slotenable' => [(int)$this->slot->id => 1],
        ];
        $slotids = \labdefence_evaluate_slots($data, $this->labdefence);
        $this->assertSame([(int)$this->slot->id], $slotids);

        $saved = $DB->get_record('labdefence_slot_appointments', ['id' => $this->appointment->id], '*', MUST_EXIST);
        $this->assertSame(1, (int)$saved->attended);
        $this->assertEquals(3.75, (float)$saved->grade);

        $gradeitem = $this->get_lab_grade_item();
        $grade = \grade_grade::fetch(['itemid' => (int)$gradeitem->id, 'userid' => (int)$this->student->id]);
        $this->assertNotFalse($grade);
        $this->assertEquals(3.75, (float)$grade->rawgrade);
        $this->assertSame('Good defence', (string)$grade->feedback);
    }

    public function test_locked_grade_item_rolls_back_local_appointment_change(): void {
        global $DB;

        $first = (object)[
            'apps' => [
                (int)$this->appointment->id => [
                    'attended' => 1,
                    'grade' => '2.50',
                    'feedback' => 'Initial',
                ],
            ],
            'slotenable' => [(int)$this->slot->id => 1],
        ];
        \labdefence_evaluate_slots($first, $this->labdefence);

        // Moodle may defer an item lock while the grade item still needs regrading.
        // Bring final grades up to date first so set_locked(true) creates a real
        // item-level lock rather than only setting a past locktime.
        $regraderesult = \grade_regrade_final_grades((int)$this->course->id);
        $this->assertTrue($regraderesult === true, 'Course Gradebook regrade must complete before testing a hard item lock.');

        $gradeitem = $this->get_lab_grade_item();
        $this->assertFalse($gradeitem->is_locked());
        $this->assertTrue($gradeitem->set_locked(true));
        $gradeitem = $this->get_lab_grade_item();
        $this->assertTrue($gradeitem->is_locked(), 'The fixture must prove the Gradebook item is actually locked.');

        $second = (object)[
            'apps' => [
                (int)$this->appointment->id => [
                    'attended' => 1,
                    'grade' => '4.50',
                    'feedback' => 'Must roll back',
                ],
            ],
            'slotenable' => [(int)$this->slot->id => 1],
        ];

        try {
            \labdefence_evaluate_slots($second, $this->labdefence);
            $this->fail('Expected locked Gradebook item to reject the grading operation.');
        } catch (\moodle_exception $e) {
            $this->assertSame('labgradebooklocked', $e->errorcode);
        }

        $saved = $DB->get_record('labdefence_slot_appointments', ['id' => $this->appointment->id], '*', MUST_EXIST);
        $this->assertEquals(2.50, (float)$saved->grade);
        $this->assertSame('Initial', (string)$saved->feedback);

        $grade = \grade_grade::fetch(['itemid' => (int)$gradeitem->id, 'userid' => (int)$this->student->id]);
        $this->assertEquals(2.50, (float)$grade->rawgrade);
    }

    public function test_no_show_clears_grade_when_no_older_attempt_exists(): void {
        global $DB;

        $graded = (object)[
            'apps' => [
                (int)$this->appointment->id => [
                    'attended' => 1,
                    'grade' => '4.00',
                    'feedback' => 'Initial',
                ],
            ],
            'slotenable' => [(int)$this->slot->id => 1],
        ];
        \labdefence_evaluate_slots($graded, $this->labdefence);

        $noshow = (object)[
            'apps' => [
                (int)$this->appointment->id => [
                    'attended' => 0,
                    'grade' => '',
                    'feedback' => 'Absent',
                ],
            ],
            'slotenable' => [(int)$this->slot->id => 1],
        ];
        \labdefence_evaluate_slots($noshow, $this->labdefence);

        $saved = $DB->get_record('labdefence_slot_appointments', ['id' => $this->appointment->id], '*', MUST_EXIST);
        $this->assertSame(0, (int)$saved->attended);
        $this->assertNull($saved->grade);

        $gradeitem = $this->get_lab_grade_item();
        $grade = \grade_grade::fetch(['itemid' => (int)$gradeitem->id, 'userid' => (int)$this->student->id]);
        $this->assertNotFalse($grade);
        $this->assertNull($grade->rawgrade);
    }

    /** @return \grade_item */
    private function get_lab_grade_item(): \grade_item {
        $item = \grade_item::fetch([
            'courseid' => (int)$this->course->id,
            'itemtype' => 'mod',
            'itemmodule' => 'labdefence',
            'iteminstance' => (int)$this->labdefence->id,
            'itemnumber' => (int)$this->labitem->itemnumber,
        ]);
        $this->assertNotFalse($item);
        return $item;
    }
}
