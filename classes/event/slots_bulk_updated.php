<?php
namespace mod_labdefence\event;

defined('MOODLE_INTERNAL') || die();

class slots_bulk_updated extends \core\event\base {
    protected function init() {
        $this->data['crud'] = 'u';
        $this->data['edulevel'] = self::LEVEL_TEACHING;
        $this->data['objecttable'] = 'labdefence';
    }

    public static function get_name() {
        return get_string('eventslotsbulkupdated', 'mod_labdefence');
    }

    public function get_description() {
        $operation = (string)($this->other['operation'] ?? 'update');
        $affected = (int)($this->other['affected'] ?? 0);
        return "The user with id {$this->userid} performed bulk {$operation} on {$affected} slots " .
            "in labdefence {$this->objectid}.";
    }

    public function get_url() {
        return new \moodle_url('/mod/labdefence/schedule.php', ['id' => $this->contextinstanceid, 'view' => 'agenda']);
    }
}
