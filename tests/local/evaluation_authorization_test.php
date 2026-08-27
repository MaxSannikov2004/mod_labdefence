<?php
// This file is part of Moodle - http://moodle.org/.

namespace mod_labdefence\local;

/**
 * Authorization regression tests for Lab Defence trainer lanes.
 *
 * @package   mod_labdefence
 * @category  test
 * @copyright 2026
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class evaluation_authorization_test extends \advanced_testcase {
    /** @var \stdClass */
    private $course;
    /** @var \stdClass */
    private $labdefence;
    /** @var \stdClass */
    private $teacherA;
    /** @var \stdClass */
    private $teacherB;
    /** @var \stdClass */
    private $student;
    /** @var \stdClass */
    private $labitem;
    /** @var \mod_labdefence_generator */
    private $orggenerator;

    protected function setUp(): void {
        global $CFG;
        parent::setUp();
        $this->resetAfterTest();
        require_once($CFG->dirroot . '/mod/labdefence/locallib.php');

        $this->setAdminUser();
        $generator = $this->getDataGenerator();
        $this->course = $generator->create_course();
        $this->teacherA = $generator->create_user();
        $this->teacherB = $generator->create_user();
        $this->student = $generator->create_user();
        $generator->enrol_user($this->teacherA->id, $this->course->id, 'teacher');
        $generator->enrol_user($this->teacherB->id, $this->course->id, 'teacher');
        $generator->enrol_user($this->student->id, $this->course->id, 'student');
        $this->labdefence = $generator->create_module('labdefence', [
            'course' => $this->course->id,
            'labdefencemode' => 1,
            'nocalendareventslotcreation' => 1,
        ]);
        $labid = labitem_manager::create((int)$this->labdefence->id, 'LR1', 'Laboratory 1', 5.0);
        $this->labitem = labitem_manager::get((int)$this->labdefence->id, $labid);
        $this->orggenerator = $generator->get_plugin_generator('mod_labdefence');
    }

    public function test_persistent_trainer_cannot_grade_another_persistent_trainer_lane(): void {
        global $DB;

        $slot = $this->orggenerator->create_slot($this->labdefence);
        $this->orggenerator->create_slot_trainer((int)$slot->id, (int)$this->teacherB->id);
        $appointment = $this->orggenerator->create_appointment((int)$slot->id, (int)$this->student->id, [
            'labitemid' => (int)$this->labitem->id,
        ]);
        $cm = get_coursemodule_from_instance('labdefence', $this->labdefence->id, $this->course->id, false, MUST_EXIST);

        $this->setUser($this->teacherA);
        try {
            \mod_labdefence\external\grade_appointment::execute((int)$cm->id, (int)$appointment->id, true, '4', 'x');
            $this->fail('Teacher A must not grade Teacher B lane.');
        } catch (\moodle_exception $e) {
            $this->assertSame('evaluationlaneaccessdenied', $e->errorcode);
        }
        $unchanged = $DB->get_record('labdefence_slot_appointments', ['id' => $appointment->id], '*', MUST_EXIST);
        $this->assertNull($unchanged->grade);

        $this->setUser($this->teacherB);
        $result = \mod_labdefence\external\grade_appointment::execute(
            (int)$cm->id, (int)$appointment->id, true, '4', 'ok'
        );
        $this->assertTrue($result['saved']);
        $saved = $DB->get_record('labdefence_slot_appointments', ['id' => $appointment->id], '*', MUST_EXIST);
        $this->assertEquals(4.0, (float)$saved->grade);
    }

    public function test_selected_mentor_owns_only_selected_appointment(): void {
        global $DB;

        $slot = $this->orggenerator->create_slot($this->labdefence, ['maxparticipants' => 2]);
        $this->orggenerator->create_slot_trainer((int)$slot->id, (int)$this->teacherA->id);
        $selected = $this->orggenerator->create_appointment((int)$slot->id, (int)$this->student->id, [
            'teacherapplicantid' => (int)$this->teacherB->id,
            'labitemid' => (int)$this->labitem->id,
        ]);
        $cm = get_coursemodule_from_instance('labdefence', $this->labdefence->id, $this->course->id, false, MUST_EXIST);

        $this->setUser($this->teacherA);
        try {
            \mod_labdefence\external\grade_appointment::execute((int)$cm->id, (int)$selected->id, true, '3', 'x');
            $this->fail('Persistent trainer must not grade an appointment explicitly assigned to another mentor.');
        } catch (\moodle_exception $e) {
            $this->assertSame('evaluationlaneaccessdenied', $e->errorcode);
        }

        $this->setUser($this->teacherB);
        $result = \mod_labdefence\external\grade_appointment::execute(
            (int)$cm->id, (int)$selected->id, true, '3', 'mentor'
        );
        $this->assertTrue($result['saved']);
        $saved = $DB->get_record('labdefence_slot_appointments', ['id' => $selected->id], '*', MUST_EXIST);
        $this->assertEquals(3.0, (float)$saved->grade);
    }
}
