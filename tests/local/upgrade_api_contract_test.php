<?php
// This file is part of mod_labdefence for Moodle - http://moodle.org/.

namespace mod_labdefence\local;

/**
 * Contract tests for Lab Defence upgrade code against the supported Moodle DDL API.
 *
 * @package   mod_labdefence
 * @category  test
 * @copyright 2026
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class upgrade_api_contract_test extends \advanced_testcase {
    public function test_upgrade_does_not_call_nonexistent_key_exists_api(): void {
        global $CFG, $DB;

        $dbman = $DB->get_manager();
        $this->assertFalse(method_exists($dbman, 'key_exists'),
            'Supported Moodle database_manager API intentionally has no key_exists() method.');

        $source = file_get_contents($CFG->dirroot . '/mod/labdefence/db/upgrade.php');
        $this->assertIsString($source);
        $this->assertStringNotContainsString('->key_exists(', $source,
            'Lab Defence upgrade code must use supported XMLDB DDL operations only.');
    }



    public function test_current_plugin_version_has_upgrade_savepoint(): void {
        global $CFG;

        $versionsource = file_get_contents($CFG->dirroot . '/mod/labdefence/version.php');
        $upgradesource = file_get_contents($CFG->dirroot . '/mod/labdefence/db/upgrade.php');
        $this->assertIsString($versionsource);
        $this->assertIsString($upgradesource);
        $this->assertSame(1, preg_match('/\$plugin->version\s*=\s*(\d+)\s*;/', $versionsource, $matches));
        $version = (int)$matches[1];
        $this->assertStringContainsString(
            "upgrade_mod_savepoint(true, {$version}, 'labdefence')",
            $upgradesource,
            'Every shipped plugin version must terminate in a matching upgrade savepoint.'
        );
    }

    public function test_r23_foreign_key_recovery_paths_preflight_matching_indexes(): void {
        global $CFG;

        $source = file_get_contents($CFG->dirroot . '/mod/labdefence/db/upgrade.php');
        $this->assertIsString($source);
        foreach (['labitem_fk_probe', 'batch_fk_probe', 'meetingresource_fk_probe'] as $probe) {
            $this->assertStringContainsString($probe, $source,
                'R23 upgrade recovery must guard add_key() with an index_exists() probe.');
        }
        $this->assertGreaterThanOrEqual(4, substr_count($source, 'if (!$dbman->index_exists($table, $indexprobe))'));
    }
}
