<?php
// This file is part of mod_labdefence for Moodle - http://moodle.org/.
//
// Lab Defence intentionally has no outbound Moodle message providers.
// Keeping an explicit empty definition lets Moodle remove providers from
// previous releases during the normal plugin upgrade.

defined('MOODLE_INTERNAL') || die();

$messageproviders = [];
