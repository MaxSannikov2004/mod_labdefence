<?php
// This file is part of mod_labdefence for Moodle - http://moodle.org/.

/**
 * Filesystem-only integrity verification for the R23 staging build.
 *
 * This script deliberately does not bootstrap Moodle or connect to the DB.
 * It is safe to run before r23_preflight.php and is intended to catch partial
 * deployments where tests/version.php were updated but runtime files were not.
 *
 * Usage:
 *   php mod/labdefence/cli/r23_source_verify.php
 *
 * @package mod_labdefence
 * @copyright 2026
 * @license http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

define('CLI_SCRIPT', true);

$root = dirname(__DIR__);
$manifestfile = __DIR__ . '/r23_build_manifest.php';
if (!is_file($manifestfile)) {
    fwrite(STDERR, "[FAIL] Build manifest is missing: {$manifestfile}\n");
    exit(1);
}

$manifest = require($manifestfile);
if (!is_array($manifest) || empty($manifest['build']) || empty($manifest['files']) || !is_array($manifest['files'])) {
    fwrite(STDERR, "[FAIL] Build manifest is invalid.\n");
    exit(1);
}

echo "Lab Defence R23 source integrity\n";
echo "Manifest build: {$manifest['build']}\n\n";
$failed = false;

// The manifest is an exact package inventory, not only a hand-picked subset. This catches
// partial deployments where an omitted runtime file is stale or a release file is missing.
$actualfiles = [];
$iterator = new RecursiveIteratorIterator(
    new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS)
);
foreach ($iterator as $fileinfo) {
    if (!$fileinfo->isFile()) {
        continue;
    }
    $relative = str_replace('\\', '/', substr($fileinfo->getPathname(), strlen($root) + 1));
    if ($relative === 'cli/r23_build_manifest.php') {
        continue;
    }
    $actualfiles[] = $relative;
}
$actualfiles = array_values(array_unique($actualfiles));
sort($actualfiles, SORT_STRING);
$manifestfiles = array_keys($manifest['files']);
sort($manifestfiles, SORT_STRING);
foreach (array_diff($manifestfiles, $actualfiles) as $relative) {
    echo "[FAIL] Missing {$relative}\n";
    $failed = true;
}
foreach (array_diff($actualfiles, $manifestfiles) as $relative) {
    echo "[FAIL] Unexpected/unmanifested {$relative}\n";
    $failed = true;
}

foreach ($manifest['files'] as $relative => $expected) {
    $path = $root . '/' . $relative;
    if (!is_file($path)) {
        $failed = true;
        continue;
    }
    $actual = hash_file('sha256', $path);
    if (!hash_equals((string)$expected, (string)$actual)) {
        echo "[FAIL] Hash mismatch {$relative}\n";
        echo "       expected {$expected}\n";
        echo "       actual   {$actual}\n";
        $failed = true;
    } else {
        echo "[OK]   {$relative}\n";
    }
}

if ($failed) {
    echo "\nSOURCE INTEGRITY RESULT: FAIL — plugin directory is mixed/partial.\n";
    exit(1);
}

echo "\nSOURCE INTEGRITY RESULT: PASS\n";
exit(0);
