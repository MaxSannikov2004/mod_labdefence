<?php
// This file is part of Moodle - http://moodle.org/.

namespace mod_labdefence\grades;

use core_grades\local\gradeitem\fieldname_mapping;
use core_grades\local\gradeitem\itemnumber_mapping;

/**
 * Grade item mappings for Lab Defence.
 *
 * Lab Defence creates a dynamic set of per-laboratory grade items. Moodle's
 * course-module form asks the component to map every non-outcome itemnumber it
 * encounters. Without this class editing an activity that already has Lab
 * Defence grade items fails with "Unknown itemnumber mapping".
 *
 * @package mod_labdefence
 */
final class gradeitems implements itemnumber_mapping, fieldname_mapping {
    /**
     * Return the itemnumbers currently used by Lab Defence across the component.
     *
     * Mapping only persisted itemnumbers (rather than reserving 1..999) keeps the
     * standard Moodle activity form small while still making every real grade item
     * intelligible to core_grades. Item 0 is the legacy aggregate grade item.
     *
     * @return array<int,string>
     */
    public static function get_itemname_mapping_for_component(): array {
        global $DB;

        $mapping = [0 => 'legacy'];

        // During a fresh install/upgrade the table may not exist yet. In that case
        // there cannot be persisted Lab Defence grade items that need mapping.
        if (!isset($DB)) {
            return $mapping;
        }
        try {
            $dbman = $DB->get_manager();
            $table = new \xmldb_table('labdefence_labitems');
            if (!$dbman->table_exists($table)) {
                return $mapping;
            }
            $itemnumbers = $DB->get_fieldset_sql(
                'SELECT DISTINCT itemnumber FROM {labdefence_labitems} WHERE itemnumber > 0 AND itemnumber < 1000'
            );
            foreach ($itemnumbers as $itemnumber) {
                $itemnumber = (int)$itemnumber;
                if ($itemnumber > 0 && $itemnumber < 1000) {
                    $mapping[$itemnumber] = 'lab' . $itemnumber;
                }
            }
        } catch (\Throwable $e) {
            // Keep editing/install paths resilient if the schema is mid-upgrade.
            // Item 0 remains valid and the mapping will be complete after upgrade.
        }

        ksort($mapping, SORT_NUMERIC);
        return $mapping;
    }

    /**
     * Keep item 0 on Moodle's legacy field names and isolate dynamic lab fields.
     *
     * Lab-specific maxima/categories are managed by the dedicated Lab Defence UI,
     * so the standard activity form must not accidentally apply its single grade
     * control to every laboratory item.
     */
    public static function get_field_name_for_itemnumber(
        string $component,
        int $itemnumber,
        string $fieldname
    ): string {
        if ($itemnumber === 0) {
            return $fieldname;
        }
        return 'lab' . $itemnumber . $fieldname;
    }
}
