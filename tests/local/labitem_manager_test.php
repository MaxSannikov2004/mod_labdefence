<?php
// This file is part of Moodle - http://moodle.org/.

namespace mod_labdefence\local;

/**
 * Tests for Lab Defence laboratory definitions and Gradebook identity.
 *
 * @package   mod_labdefence
 * @category  test
 * @copyright 2026
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class labitem_manager_test extends \advanced_testcase {
    /** @var \stdClass */
    private $course;
    /** @var \stdClass */
    private $labdefence;

    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        $this->setAdminUser();
        $this->course = $this->getDataGenerator()->create_course();
        $this->labdefence = $this->getDataGenerator()->create_module('labdefence', [
            'course' => $this->course->id,
            'name' => 'Lab defence',
            'labdefencemode' => 1,
            'nocalendareventslotcreation' => 1,
        ]);
    }

    public function test_itemnumbers_are_stable_across_rename_and_reorder(): void {
        global $DB;

        $lab1id = labitem_manager::create((int)$this->labdefence->id, 'LR1', 'Laboratory 1', 3.0, 10);
        $lab2id = labitem_manager::create((int)$this->labdefence->id, 'LR2', 'Laboratory 2', 5.0, 20);
        $lab1 = labitem_manager::get((int)$this->labdefence->id, $lab1id);
        $lab2 = labitem_manager::get((int)$this->labdefence->id, $lab2id);

        $this->assertSame(1, (int)$lab1->itemnumber);
        $this->assertSame(2, (int)$lab2->itemnumber);

        labitem_manager::update((int)$this->labdefence->id, $lab2id, 'LR2-new', 'Renamed laboratory', 6.0, 0, true);
        $updated = labitem_manager::get((int)$this->labdefence->id, $lab2id);
        $this->assertSame(2, (int)$updated->itemnumber);
        $this->assertSame(0, (int)$updated->sortorder);

        $gradeitem = \grade_item::fetch([
            'courseid' => (int)$this->course->id,
            'itemtype' => 'mod',
            'itemmodule' => 'labdefence',
            'iteminstance' => (int)$this->labdefence->id,
            'itemnumber' => 2,
        ]);
        $this->assertNotFalse($gradeitem);
        $this->assertSame('Lab defence: Renamed laboratory', $gradeitem->itemname);
        $this->assertEquals(6.0, (float)$gradeitem->grademax);
        $this->assertSame(2, (int)$DB->count_records('labdefence_labitems', ['labdefenceid' => $this->labdefence->id]));
    }

    public function test_shortname_is_case_insensitively_unique(): void {
        labitem_manager::create((int)$this->labdefence->id, 'LR1', 'Laboratory 1', 3.0);

        $this->expectException(\moodle_exception::class);
        $this->expectExceptionMessage(get_string('labitemshortnameduplicate', 'labdefence'));
        labitem_manager::create((int)$this->labdefence->id, 'lr1', 'Duplicate', 4.0);
    }

    public function test_unused_lab_can_be_deleted_with_its_grade_item(): void {
        $labid = labitem_manager::create((int)$this->labdefence->id, 'LR1', 'Laboratory 1', 3.0);
        $lab = labitem_manager::get((int)$this->labdefence->id, $labid);
        $this->assertTrue(labitem_manager::delete_if_unused((int)$this->labdefence->id, $labid));

        $this->assertFalse(\grade_item::fetch([
            'courseid' => (int)$this->course->id,
            'itemtype' => 'mod',
            'itemmodule' => 'labdefence',
            'iteminstance' => (int)$this->labdefence->id,
            'itemnumber' => (int)$lab->itemnumber,
        ]));
    }
}
