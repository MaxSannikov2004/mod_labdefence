<?php
namespace mod_labdefence\event;

defined('MOODLE_INTERNAL') || die();

class slot_batch_created extends \core\event\base {
    protected function init() {
        $this->data['crud'] = 'c';
        $this->data['edulevel'] = self::LEVEL_TEACHING;
        $this->data['objecttable'] = 'labdefence_slot_batches';
    }

    public static function get_name() {
        return get_string('eventslotbatchcreated', 'mod_labdefence');
    }

    public function get_description() {
        $created = (int)($this->other['created'] ?? 0);
        return "The user with id {$this->userid} created schedule batch {$this->objectid} containing {$created} slots " .
            "in labdefence course module {$this->contextinstanceid}.";
    }

    public function get_url() {
        return new \moodle_url('/mod/labdefence/schedule.php', ['id' => $this->contextinstanceid, 'view' => 'week']);
    }
}
