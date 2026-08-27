<?php
// This file is part of Moodle - http://moodle.org/.

namespace mod_labdefence\local;

defined('MOODLE_INTERNAL') || die();

/**
 * Configuration service for report variants/levels inside one logical laboratory.
 *
 * A logical lab keeps one Gradebook item. Variants only identify which linked
 * Assignment report the student is defending (for example 4.1 / 4.2 / 4.3).
 *
 * @package mod_labdefence
 * @copyright 2026
 * @license http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class labvariant_manager {
    /** @return \stdClass[] */
    public static function get_all(int $labitemid, bool $enabledonly = true): array {
        global $DB;
        $conditions = ['labitemid' => $labitemid];
        if ($enabledonly) {
            $conditions['enabled'] = 1;
        }
        return array_values($DB->get_records('labdefence_labvariants', $conditions,
            'sortorder ASC, shortname ASC, id ASC'));
    }

    public static function get(int $labitemid, int $variantid, bool $requireenabled = false): \stdClass {
        global $DB;
        $variant = $DB->get_record('labdefence_labvariants', ['id' => $variantid, 'labitemid' => $labitemid],
            '*', MUST_EXIST);
        if ($requireenabled && empty($variant->enabled)) {
            throw new \moodle_exception('labvariantdisabled', 'labdefence');
        }
        return $variant;
    }

    /** @return int[] */
    public static function get_assignment_ids(int $labitemid, bool $enabledonly = true): array {
        return array_map(static fn(\stdClass $variant): int => (int)$variant->assignmentcmid,
            self::get_all($labitemid, $enabledonly));
    }

    /**
     * Synchronize a lab's variants from the Assignment multi-select.
     *
     * Removed variants which already occur in appointments/queues are disabled
     * instead of deleted so historical defences keep their captured level.
     *
     * @param \stdClass $labdefence
     * @param int $labitemid
     * @param int[] $assignmentcmids
     */
    public static function sync_assignments(\stdClass $labdefence, int $labitemid, array $assignmentcmids): void {
        global $DB;

        $assignmentcmids = array_values(array_unique(array_filter(array_map('intval', $assignmentcmids))));
        $assignments = [];
        foreach ($assignmentcmids as $cmid) {
            $validated = lab_report_readiness_service::validate_assignmentcm($labdefence, $cmid);
            if (!$validated) {
                continue;
            }
            $cm = get_coursemodule_from_id('assign', $validated, (int)$labdefence->course, false, MUST_EXIST);
            $assignments[] = [
                'cmid' => (int)$cm->id,
                'name' => (string)$cm->name,
            ];
        }

        usort($assignments, static function(array $a, array $b): int {
            return strnatcasecmp((string)$a['name'], (string)$b['name']) ?: ($a['cmid'] <=> $b['cmid']);
        });

        $existing = self::get_all($labitemid, false);
        $byassignment = [];
        foreach ($existing as $variant) {
            $byassignment[(int)$variant->assignmentcmid] = $variant;
        }
        $selected = array_map('intval', array_column($assignments, 'cmid'));
        // Disabled historical variants keep their label for audit/history. Reserve
        // those labels so a replacement Assignment cannot violate the unique
        // (labitemid, shortname) constraint or silently impersonate old history.
        $usedshortnames = [];
        foreach ($existing as $variant) {
            if (!in_array((int)$variant->assignmentcmid, $selected, true)) {
                $usedshortnames[\core_text::strtolower((string)$variant->shortname)] = true;
            }
        }
        $now = time();

        foreach ($assignments as $sortorder => $assignment) {
            $shortname = self::derive_shortname((string)$assignment['name']);
            $base = $shortname;
            $suffix = 2;
            while (isset($usedshortnames[\core_text::strtolower($shortname)])) {
                $tail = '-' . $suffix++;
                $shortname = \core_text::substr($base, 0, max(1, 100 - \core_text::strlen($tail))) . $tail;
            }
            $usedshortnames[\core_text::strtolower($shortname)] = true;

            if (isset($byassignment[$assignment['cmid']])) {
                $variant = $byassignment[$assignment['cmid']];
                $variant->shortname = $shortname;
                $variant->name = \core_text::substr((string)$assignment['name'], 0, 255);
                $variant->sortorder = (int)$sortorder;
                $variant->enabled = 1;
                $variant->timemodified = $now;
                $DB->update_record('labdefence_labvariants', $variant);
            } else {
                $DB->insert_record('labdefence_labvariants', (object)[
                    'labitemid' => $labitemid,
                    'assignmentcmid' => (int)$assignment['cmid'],
                    'shortname' => $shortname,
                    'name' => \core_text::substr((string)$assignment['name'], 0, 255),
                    'sortorder' => (int)$sortorder,
                    'enabled' => 1,
                    'timecreated' => $now,
                    'timemodified' => $now,
                ]);
            }
        }

        foreach ($existing as $variant) {
            if (in_array((int)$variant->assignmentcmid, $selected, true)) {
                continue;
            }
            $used = $DB->record_exists('labdefence_slot_appointments', ['labvariantid' => (int)$variant->id])
                || $DB->record_exists('labdefence_slot_queues', ['labvariantid' => (int)$variant->id]);
            if ($used) {
                if (!empty($variant->enabled)) {
                    $DB->set_field('labdefence_labvariants', 'enabled', 0, ['id' => (int)$variant->id]);
                    $DB->set_field('labdefence_labvariants', 'timemodified', $now, ['id' => (int)$variant->id]);
                }
            } else {
                $DB->delete_records('labdefence_labvariants', ['id' => (int)$variant->id]);
            }
        }
    }

    /**
     * Derive a compact level label from an Assignment name.
     * Examples: "ЛР 4.2 — отчёт" -> "4.2", "Level 3" -> "3".
     */
    public static function derive_shortname(string $assignmentname): string {
        $name = trim(strip_tags($assignmentname));
        if (preg_match('/(?<!\d)(\d+(?:[\.,]\d+)+)(?!\d)/u', $name, $matches)) {
            return str_replace(',', '.', $matches[1]);
        }
        if (preg_match('/(?<!\d)(\d+)(?!\d)/u', $name, $matches)) {
            return $matches[1];
        }
        return \core_text::substr($name !== '' ? $name : get_string('labvariantfallback', 'labdefence'), 0, 100);
    }
}
