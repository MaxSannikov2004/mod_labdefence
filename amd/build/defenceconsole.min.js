// This file is part of Moodle - http://moodle.org/.
/**
 * Backward-compatible wrapper. New Lab Defence grading is shared by Teacher Console
 * and coordinator Day via mod_labdefence/labgrading.
 *
 * @module mod_labdefence/defenceconsole
 */
define(['mod_labdefence/labgrading'], function(Labgrading) {
    'use strict';
    return {init: Labgrading.init};
});
