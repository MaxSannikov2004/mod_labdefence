<?php
// This file is part of Moodle - http://moodle.org/.

defined('MOODLE_INTERNAL') || die();

$functions = [
    'mod_labdefence_book_any_trainer' => [
        'classname' => 'mod_labdefence\external\book_any_trainer',
        'methodname' => 'execute',
        'description' => 'Book a Lab Defence interval and choose a free trainer lane server-side.',
        'type' => 'write',
        'ajax' => true,
        'capabilities' => 'mod/labdefence:register',
    ],
    'mod_labdefence_get_schedule_range' => [
        'classname' => 'mod_labdefence\\external\\get_schedule_range',
        'methodname' => 'execute',
        'description' => 'Return a bounded Lab Defence schedule range.',
        'type' => 'read',
        'ajax' => true,
        'capabilities' => 'mod/labdefence:manageschedule',
    ],
    'mod_labdefence_get_trainer_busy_range' => [
        'classname' => 'mod_labdefence\\external\\get_trainer_busy_range',
        'methodname' => 'execute',
        'description' => 'Return privacy-safe Moodle calendar busy ranges for selected Lab Defence trainers.',
        'type' => 'read',
        'ajax' => true,
        'capabilities' => 'mod/labdefence:manageschedule',
    ],
    'mod_labdefence_preview_slot_batch' => [
        'classname' => 'mod_labdefence\\external\\preview_slot_batch',
        'methodname' => 'execute',
        'description' => 'Preview a DST-safe materialized slot batch.',
        'type' => 'read',
        'ajax' => true,
        'capabilities' => 'mod/labdefence:manageschedule',
    ],
    'mod_labdefence_create_slot_batch' => [
        'classname' => 'mod_labdefence\\external\\create_slot_batch',
        'methodname' => 'execute',
        'description' => 'Create an idempotent materialized slot batch.',
        'type' => 'write',
        'ajax' => true,
        'capabilities' => 'mod/labdefence:manageschedule',
    ],
    'mod_labdefence_bulk_update_slots' => [
        'classname' => 'mod_labdefence\\external\\bulk_update_slots',
        'methodname' => 'execute',
        'description' => 'Bulk-update free future Lab Defence slots only.',
        'type' => 'write',
        'ajax' => true,
        'capabilities' => 'mod/labdefence:bulkeditslots',
    ],
    'mod_labdefence_delete_free_slots' => [
        'classname' => 'mod_labdefence\\external\\delete_free_slots',
        'methodname' => 'execute',
        'description' => 'Delete free future Lab Defence slots only.',
        'type' => 'write',
        'ajax' => true,
        'capabilities' => 'mod/labdefence:bulkeditslots',
    ],
    'mod_labdefence_get_meeting_resources' => [
        'classname' => 'mod_labdefence\\external\\get_meeting_resources',
        'methodname' => 'execute',
        'description' => 'Return reusable meeting resources visible in this Lab Defence.',
        'type' => 'read',
        'ajax' => true,
        'capabilities' => 'mod/labdefence:managemeetingresources',
    ],
    'mod_labdefence_grade_appointment' => [
        'classname' => 'mod_labdefence\\external\\grade_appointment',
        'methodname' => 'execute',
        'description' => 'Grade one Lab Defence appointment and return the next item in the same lane/day.',
        'type' => 'write',
        'ajax' => true,
        'capabilities' => 'mod/labdefence:evalslots',
    ],
    'mod_labdefence_save_meeting_resource' => [
        'classname' => 'mod_labdefence\\external\\save_meeting_resource',
        'methodname' => 'execute',
        'description' => 'Create or update a reusable meeting resource.',
        'type' => 'write',
        'ajax' => true,
        'capabilities' => 'mod/labdefence:managemeetingresources',
    ],
];
