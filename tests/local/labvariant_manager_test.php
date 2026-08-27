<?php
// This file is part of Moodle - http://moodle.org/.

namespace mod_labdefence\local;

/**
 * Tests for report levels/variants inside one logical Lab Defence laboratory.
 *
 * @package   mod_labdefence
 * @category  test
 * @copyright 2026
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class labvariant_manager_test extends \advanced_testcase {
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

    public function test_level_label_is_derived_from_assignment_name(): void {
        $this->assertSame('4.2', labvariant_manager::derive_shortname('ЛР 4.2 — повышенный уровень'));
        $this->assertSame('4.10', labvariant_manager::derive_shortname('Report 4.10'));
        $this->assertSame('3', labvariant_manager::derive_shortname('Level 3'));
    }

    public function test_multiple_assignments_create_ordered_variants_but_one_grade_item(): void {
        $assign41 = $this->getDataGenerator()->create_module('assign', [
            'course' => $this->course->id,
            'name' => 'ЛР 4.1 — базовый',
        ]);
        $assign43 = $this->getDataGenerator()->create_module('assign', [
            'course' => $this->course->id,
            'name' => 'ЛР 4.3 — сложный',
        ]);
        $assign42 = $this->getDataGenerator()->create_module('assign', [
            'course' => $this->course->id,
            'name' => 'ЛР 4.2 — средний',
        ]);

        $labid = labitem_manager::create(
            (int)$this->labdefence->id,
            'LR4',
            'Laboratory 4',
            4.0,
            null,
            null,
            lab_report_readiness_service::SUBMITTED,
            [(int)$assign43->cmid, (int)$assign41->cmid, (int)$assign42->cmid]
        );

        $lab = labitem_manager::get((int)$this->labdefence->id, $labid);
        $this->assertEmpty($lab->assignmentcmid,
            'Multi-level labs must not also keep the legacy single Assignment link.');

        $variants = labvariant_manager::get_all($labid, true);
        $this->assertCount(3, $variants);
        $this->assertSame(['4.1', '4.2', '4.3'], array_map(
            static fn(\stdClass $variant): string => (string)$variant->shortname,
            $variants
        ));
        $this->assertSame([(int)$assign41->cmid, (int)$assign42->cmid, (int)$assign43->cmid], array_map(
            static fn(\stdClass $variant): int => (int)$variant->assignmentcmid,
            $variants
        ));

        $gradeitem = \grade_item::fetch([
            'courseid' => (int)$this->course->id,
            'itemtype' => 'mod',
            'itemmodule' => 'labdefence',
            'iteminstance' => (int)$this->labdefence->id,
            'itemnumber' => (int)$lab->itemnumber,
        ]);
        $this->assertNotFalse($gradeitem);
    }

    public function test_switching_back_to_one_assignment_restores_legacy_link(): void {
        $assign41 = $this->getDataGenerator()->create_module('assign', [
            'course' => $this->course->id,
            'name' => 'ЛР 4.1',
        ]);
        $assign42 = $this->getDataGenerator()->create_module('assign', [
            'course' => $this->course->id,
            'name' => 'ЛР 4.2',
        ]);
        $labid = labitem_manager::create((int)$this->labdefence->id, 'LR4', 'Laboratory 4', 4.0,
            null, null, lab_report_readiness_service::SUBMITTED, [(int)$assign41->cmid, (int)$assign42->cmid]);

        labitem_manager::update((int)$this->labdefence->id, $labid, 'LR4', 'Laboratory 4', 4.0, 0, true,
            null, lab_report_readiness_service::SUBMITTED, [(int)$assign42->cmid]);

        $lab = labitem_manager::get((int)$this->labdefence->id, $labid);
        $this->assertSame((int)$assign42->cmid, (int)$lab->assignmentcmid);
        $this->assertSame([], labvariant_manager::get_all($labid, false));
    }

    public function test_multiple_assignments_require_readiness_policy(): void {
        $assign41 = $this->getDataGenerator()->create_module('assign', [
            'course' => $this->course->id,
            'name' => 'ЛР 4.1',
        ]);
        $assign42 = $this->getDataGenerator()->create_module('assign', [
            'course' => $this->course->id,
            'name' => 'ЛР 4.2',
        ]);

        $this->expectException(\moodle_exception::class);
        $this->expectExceptionMessage(get_string('labvariantsreadinessrequired', 'labdefence'));
        labitem_manager::create((int)$this->labdefence->id, 'LR4', 'Laboratory 4', 4.0,
            null, null, lab_report_readiness_service::NONE, [(int)$assign41->cmid, (int)$assign42->cmid]);
    }
}
