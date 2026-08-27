<?php
// This file is part of mod_labdefence for Moodle - http://moodle.org/.

/**
 * Read-only preflight for Lab Defence R23 schema/upgrade readiness.
 *
 * Run from the Moodle server before upgrade:
 *   php mod/labdefence/cli/r23_preflight.php
 *
 * @package   mod_labdefence
 * @copyright 2026
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

define('CLI_SCRIPT', true);
require(dirname(__DIR__, 3) . '/config.php');
require_once($CFG->libdir . '/xmldb/xmldb_file.php');

$failed = false;

$ok = static function(string $message): void {
    echo "[OK]   {$message}\n";
};
$warn = static function(string $message): void {
    echo "[WARN] {$message}\n";
};
$fail = static function(string $message) use (&$failed): void {
    $failed = true;
    echo "[FAIL] {$message}\n";
};

$pluginroot = dirname(__DIR__);
$installxml = $pluginroot . '/db/install.xml';
$upgradephp = $pluginroot . '/db/upgrade.php';
$manifestfile = $pluginroot . '/cli/r23_build_manifest.php';

// Read code version without mutating plugin state.
$plugin = new stdClass();
require($pluginroot . '/version.php');
$codeversion = (int)($plugin->version ?? 0);
$dbversion = (int)(get_config('mod_labdefence', 'version') ?: 0);

echo "Lab Defence R23 preflight\n";
echo "Code version: {$codeversion}\n";
echo "DB version:   {$dbversion}\n\n";

// 0. Verify that the deployed plugin directory is one coherent build.
try {
    if (!is_file($manifestfile)) {
        $fail('R23 build manifest is missing; deployment may be incomplete.');
    } else {
        $manifest = require($manifestfile);
        if (!is_array($manifest) || empty($manifest['files']) || !is_array($manifest['files'])) {
            $fail('R23 build manifest is invalid.');
        } else {
            $sourceerrors = [];
            foreach ($manifest['files'] as $relative => $expectedhash) {
                $path = $pluginroot . '/' . $relative;
                if (!is_file($path)) {
                    $sourceerrors[] = $relative . ' is missing';
                    continue;
                }
                $actualhash = hash_file('sha256', $path);
                if (!hash_equals((string)$expectedhash, (string)$actualhash)) {
                    $sourceerrors[] = $relative . ' hash mismatch';
                }
            }
            if ($sourceerrors) {
                $fail('Source-integrity mismatch: ' . implode('; ', $sourceerrors));
            } else {
                $ok('Critical runtime/QA files match one coherent R23 build.');
            }
        }
    }
} catch (Throwable $e) {
    $fail('Source-integrity verification failed: ' . $e->getMessage());
}

// 0b. Shared tab constants must load independently of view.php so direct secondary
// controllers such as schedule.php/labbook.php cannot fatal on an undefined constant.
try {
    require_once($pluginroot . '/constants.php');
    if (!defined('LABDEFENCE_TAB_APPOINTMENTS_VIEW') || !defined('LABDEFENCE_TAB_STUDENT_VIEW')) {
        $fail('Shared Lab Defence tab constants are not available outside view.php.');
    } else {
        $ok('Shared Lab Defence tab constants load independently of view.php.');
    }
} catch (Throwable $e) {
    $fail('Shared tab constant preflight failed: ' . $e->getMessage());
}

// 1. Moodle's own XMLDB parser/semantic validation.
try {
    $file = new xmldb_file($installxml);
    $loaded = $file->loadXMLStructure();
    $structure = $file->getStructure();
    $errors = $structure ? $structure->getAllErrors() : ['XMLDB structure was not returned'];
    if (!$loaded || !$file->isLoaded() || !empty($errors)) {
        $fail('Moodle XMLDB rejected db/install.xml: ' . implode('; ', $errors));
    } else {
        $ok('Moodle XMLDB accepts db/install.xml with no semantic errors.');
    }
} catch (Throwable $e) {
    $fail('Moodle XMLDB threw while loading db/install.xml: ' . $e->getMessage());
}

// 2. Explicit duplicate FK/index-field scan for a clear diagnostic.
try {
    $xml = simplexml_load_file($installxml);
    if ($xml === false) {
        $fail('db/install.xml cannot be parsed by SimpleXML.');
    } else {
        $collisions = [];
        foreach ($xml->TABLES->TABLE as $table) {
            $tablename = (string)$table['NAME'];
            $indexes = [];
            if (isset($table->INDEXES)) {
                foreach ($table->INDEXES->INDEX as $index) {
                    $fields = array_values(array_filter(array_map('trim', explode(',', (string)$index['FIELDS'])), 'strlen'));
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
                $fields = array_values(array_filter(array_map('trim', explode(',', (string)$key['FIELDS'])), 'strlen'));
                $signature = implode(',', $fields);
                if (isset($indexes[$signature])) {
                    $collisions[] = $tablename . ': ' . (string)$key['NAME'] . ' <> ' . implode(',', $indexes[$signature]);
                }
            }
        }
        if ($collisions) {
            $fail('Foreign-key / explicit-index collisions: ' . implode('; ', $collisions));
        } else {
            $ok('No FOREIGN KEY / explicit INDEX field collisions in install.xml.');
        }
    }
} catch (Throwable $e) {
    $fail('Static install.xml collision scan failed: ' . $e->getMessage());
}

// 3. DDL API contract scan.
$dbman = $DB->get_manager();
if (method_exists($dbman, 'key_exists')) {
    $warn('This Moodle unexpectedly exposes database_manager::key_exists(); Lab Defence does not rely on it.');
} else {
    $ok('DDL API matches expected Moodle 4.4–5.2 compatibility contract: no key_exists() method.');
}
$upgradesource = file_get_contents($upgradephp);
if ($upgradesource === false) {
    $fail('Cannot read db/upgrade.php.');
} elseif (strpos($upgradesource, '->key_exists(') !== false) {
    $fail('db/upgrade.php still calls unsupported ->key_exists().');
} else {
    $ok('db/upgrade.php contains no unsupported ->key_exists() call.');
}

// Helpers for saved-schema consistency checks. Foreign keys are represented by their
// automatically-created underlying indexes in the declared Moodle range.
$requiretable = static function(string $name) use ($dbman, $fail, $ok): bool {
    $table = new xmldb_table($name);
    if (!$dbman->table_exists($table)) {
        $fail("Required table {$name} is missing.");
        return false;
    }
    $ok("Table {$name} exists.");
    return true;
};
$requirefield = static function(string $table, string $field) use ($dbman, $fail): void {
    $t = new xmldb_table($table);
    $f = new xmldb_field($field);
    if (!$dbman->field_exists($t, $f)) {
        $fail("Required field {$table}.{$field} is missing.");
    }
};
$requireindex = static function(string $table, array $fields, bool $unique = false) use ($dbman, $fail): void {
    $t = new xmldb_table($table);
    $i = new xmldb_index('preflight', $unique ? XMLDB_INDEX_UNIQUE : XMLDB_INDEX_NOTUNIQUE, $fields);
    if (!$dbman->index_exists($t, $i)) {
        $fail('Required ' . ($unique ? 'unique ' : '') . 'index on ' . $table . '(' . implode(',', $fields) . ') is missing.');
    }
};

// Only enforce artifacts for savepoints already committed in config_plugins.
if ($dbversion >= 2026081801) {
    if ($requiretable('labdefence_labitems')) {
        $requireindex('labdefence_labitems', ['labdefenceid', 'itemnumber'], true);
        $requireindex('labdefence_labitems', ['labdefenceid', 'shortname'], true);
    }
    $requirefield('labdefence_slot_appointments', 'labitemid');
    $requireindex('labdefence_slot_appointments', ['labitemid']);
    if ($dbversion < 2026082702) {
        $requirefield('labdefence', 'labdefencemode');
        $requirefield('labdefence', 'labdefencemaxactive');
        $requirefield('labdefence_slot_queues', 'labitemid');
        $requireindex('labdefence_slot_queues', ['labitemid']);
    }
}
if ($dbversion >= 2026081802) {
    $requiretable('labdefence_meeting_resources');
    $requiretable('labdefence_slot_batches');
    $requirefield('labdefence_slots', 'batchid');
    $requireindex('labdefence_slots', ['batchid']);
    $requirefield('labdefence_slots', 'meetingresourceid');
    $requireindex('labdefence_slots', ['meetingresourceid']);
}
if ($dbversion >= 2026081803) {
    $requireindex('labdefence_slots', ['labdefenceid', 'starttime']);
    $requireindex('labdefence_slot_trainer', ['trainerid', 'slotid']);
    $requireindex('labdefence_slot_appointments', ['slotid', 'teacherapplicantid']);
    if ($dbversion < 2026082702) {
        $requireindex('labdefence_slot_queues', ['slotid', 'teacherapplicantid']);
    }
}
if ($dbversion >= 2026081804) {
    if ($requiretable('labdefence_lab_reopens')) {
        $requireindex('labdefence_lab_reopens', ['labdefenceid', 'labitemid', 'subjecttype', 'subjectid'], true);
        $requireindex('labdefence_lab_reopens', ['labdefenceid']);
        $requireindex('labdefence_lab_reopens', ['labitemid']);
        $requireindex('labdefence_lab_reopens', ['allowedby']);
    }
}
if ($dbversion >= 2026082101) {
    $requirefield('labdefence_labitems', 'assignmentcmid');
    $requirefield('labdefence_labitems', 'reportreadiness');
    $requireindex('labdefence_labitems', ['assignmentcmid']);
}

if ($dbversion >= 2026082402) {
    if ($requiretable('labdefence_labvariants')) {
        $requirefield('labdefence_labvariants', 'labitemid');
        $requirefield('labdefence_labvariants', 'assignmentcmid');
        $requirefield('labdefence_labvariants', 'shortname');
        $requirefield('labdefence_labvariants', 'sortorder');
        $requirefield('labdefence_labvariants', 'enabled');
        $requireindex('labdefence_labvariants', ['labitemid', 'assignmentcmid'], true);
        $requireindex('labdefence_labvariants', ['labitemid', 'shortname'], true);
        $requireindex('labdefence_labvariants', ['assignmentcmid']);
        $requireindex('labdefence_labvariants', ['labitemid', 'enabled', 'sortorder']);
    }
    $requirefield('labdefence_slot_appointments', 'labvariantid');
    $requireindex('labdefence_slot_appointments', ['labvariantid']);
    if ($dbversion < 2026082702) {
        $requirefield('labdefence_slot_queues', 'labvariantid');
        $requireindex('labdefence_slot_queues', ['labvariantid']);
    }
}

if ($dbversion >= 2026082702) {
    $legacytable = new xmldb_table('labdefence_slot_queues');
    if ($dbman->table_exists($legacytable)) {
        $fail('Legacy queue table labdefence_slot_queues still exists after R23.9 final migration.');
    } else {
        $ok('Legacy queue table has been removed.');
    }
    foreach (['queue', 'userslotsmin', 'userslotsmax', 'gradeaggregationmethod', 'labdefencemode', 'labdefencemaxactive'] as $fieldname) {
        if ($dbman->field_exists(new xmldb_table('labdefence'), new xmldb_field($fieldname))) {
            $fail("Legacy field labdefence.{$fieldname} still exists after R23.9 final migration.");
        }
    }
}

if ($codeversion < $dbversion) {
    $fail('Code version is older than the installed DB version. Do not continue.');
} elseif ($codeversion === $dbversion) {
    $ok('Code and DB versions are equal; no Lab Defence DB upgrade is pending.');
} else {
    $ok('Lab Defence DB upgrade is pending and preflight found no blocker in committed schema state.');
}

echo "\n";
if ($failed) {
    echo "PRE-FLIGHT RESULT: FAIL — do not run Moodle upgrade yet.\n";
    exit(1);
}

echo "PRE-FLIGHT RESULT: PASS\n";
exit(0);
