<?php
// This file is part of Moodle - http://moodle.org/.

namespace mod_labdefence\local;

/**
 * Regression tests for safe legacy/Lab Defence mode transitions.
 *
 * @package   mod_labdefence
 * @category  test
 * @copyright 2026
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class labdefence_mode_transition_test extends \advanced_testcase {
    protected function setUp(): void {
        global $CFG;
        parent::setUp();
        $this->resetAfterTest();
        require_once($CFG->dirroot . '/mod/labdefence/lib.php');
    }

    public function test_enable_is_blocked_when_legacy_booking_rows_exist(): void {
        $this->setAdminUser();
        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $student = $generator->create_user();
        $generator->enrol_user($student->id, $course->id, 'student');
        $labdefence = $generator->create_module('labdefence', [
            'course' => $course->id,
            'labdefencemode' => 0,
            'nocalendareventslotcreation' => 1,
        ]);
        /** @var \mod_labdefence_generator $orggenerator */
        $orggenerator = $generator->get_plugin_generator('mod_labdefence');
        $slot = $orggenerator->create_slot($labdefence);
        $orggenerator->create_appointment((int)$slot->id, (int)$student->id);

        $update = clone $labdefence;
        $update->instance = (int)$labdefence->id;
        $update->labdefencemode = 1;

        $this->expectException(\moodle_exception::class);
        $this->expectExceptionMessageMatches('/.*/');
        try {
            \labdefence_update_instance($update);
        } catch (\moodle_exception $e) {
            $this->assertSame('labdefencemodeexistingbookings', $e->errorcode);
            throw $e;
        }
    }

    public function test_disable_is_blocked_after_lab_definition_exists(): void {
        $this->setAdminUser();
        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $labdefence = $generator->create_module('labdefence', [
            'course' => $course->id,
            'labdefencemode' => 1,
            'nocalendareventslotcreation' => 1,
        ]);
        labitem_manager::create((int)$labdefence->id, 'LR1', 'Laboratory 1', 3.0);

        $update = clone $labdefence;
        $update->instance = (int)$labdefence->id;
        $update->labdefencemode = 0;

        try {
            \labdefence_update_instance($update);
            $this->fail('Disabling Lab Defence after lab definitions exist must be blocked.');
        } catch (\moodle_exception $e) {
            $this->assertSame('labdefencemodedisableblocked', $e->errorcode);
        }
    }
}
