<?php
// This file is part of mod_labdefence for Moodle - http://moodle.org/.

namespace mod_labdefence\local;

/**
 * XMLDB schema contract tests for Lab Defence.
 *
 * @package   mod_labdefence
 * @category  test
 * @copyright 2026
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class schema_contract_test extends \advanced_testcase {
    /**
     * Moodle's own XMLDB loader must accept install.xml without structural errors.
     */
    public function test_install_xml_loads_without_xmldb_errors(): void {
        global $CFG;

        require_once($CFG->libdir . '/xmldb/xmldb_file.php');

        $path = $CFG->dirroot . '/mod/labdefence/db/install.xml';
        $file = new \xmldb_file($path);
        $loaded = $file->loadXMLStructure();
        $structure = $file->getStructure();

        // xmldb_structure::getAllErrors() returns false when there are no errors.
        // Normalise that successful result to an empty array before formatting assertions.
        if (!$structure) {
            $errors = ['No XMLDB structure returned'];
        } else {
            $rawerrors = $structure->getAllErrors();
            $errors = $rawerrors === false ? [] : (array)$rawerrors;
        }
        $errortext = implode('; ', $errors);

        $this->assertTrue($loaded,
            'Moodle XMLDB loader rejected mod/labdefence/db/install.xml: ' . $errortext);
        $this->assertTrue($file->isLoaded(),
            'Lab Defence install.xml was not marked as loaded by Moodle XMLDB.');
        $this->assertEmpty($errors,
            'Lab Defence install.xml contains XMLDB semantic errors: ' . $errortext);
    }

    /** Shared tab constants must be available to secondary controllers without view.php. */
    public function test_shared_tab_constants_are_available_outside_view_controller(): void {
        global $CFG;
        require_once($CFG->dirroot . '/mod/labdefence/constants.php');

        $this->assertTrue(defined('LABDEFENCE_TAB_APPOINTMENTS_VIEW'));
        $this->assertTrue(defined('LABDEFENCE_TAB_STUDENT_VIEW'));
        $this->assertSame(1, LABDEFENCE_TAB_APPOINTMENTS_VIEW);
        $this->assertSame(2, LABDEFENCE_TAB_STUDENT_VIEW);
    }

    /** Any-trainer AJAX must have its shared comment helper available from locallib alone. */
    public function test_any_trainer_comment_helper_is_available_from_locallib(): void {
        global $CFG;
        require_once($CFG->dirroot . '/mod/labdefence/locallib.php');

        $this->assertTrue(function_exists('labdefence_update_appointment_comment'));
    }

    /**
     * A FOREIGN KEY must not have a second explicit index over exactly the same fields.
     * XMLDB creates the underlying FK index automatically and treats the duplicate as a collision.
     */
    public function test_foreign_keys_do_not_duplicate_explicit_indexes(): void {
        global $CFG;

        $xml = simplexml_load_file($CFG->dirroot . '/mod/labdefence/db/install.xml');
        $this->assertNotFalse($xml, 'Lab Defence install.xml must be parseable XML.');

        $collisions = [];
        foreach ($xml->TABLES->TABLE as $table) {
            $tablename = (string)$table['NAME'];
            $indexes = [];
            if (isset($table->INDEXES)) {
                foreach ($table->INDEXES->INDEX as $index) {
                    $fields = $this->normalise_fields((string)$index['FIELDS']);
                    $indexes[implode(',', $fields)][] = (string)$index['NAME'];
                }
            }

            if (!isset($table->KEYS)) {
                continue;
            }
            foreach ($table->KEYS->KEY as $key) {
                if ((string)$key['TYPE'] !== 'foreign') {
                    continue;
                }
                $fields = $this->normalise_fields((string)$key['FIELDS']);
                $signature = implode(',', $fields);
                if (isset($indexes[$signature])) {
                    $collisions[] = $tablename . ': key ' . (string)$key['NAME'] .
                        ' collides with index(es) ' . implode(', ', $indexes[$signature]) .
                        ' on [' . $signature . ']';
                }
            }
        }

        $this->assertEmpty($collisions,
            "Foreign-key/index XMLDB collisions found:\n" . implode("\n", $collisions));
    }

    /**
     * @param string $fields Comma separated XMLDB field list.
     * @return string[]
     */
    private function normalise_fields(string $fields): array {
        return array_values(array_filter(array_map('trim', explode(',', $fields)), 'strlen'));
    }
}
