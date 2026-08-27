<?php
namespace mod_labdefence\event;

defined('MOODLE_INTERNAL') || die();

class meeting_resource_disabled extends \core\event\base {
    protected function init() {
        $this->data['crud'] = 'u';
        $this->data['edulevel'] = self::LEVEL_TEACHING;
        $this->data['objecttable'] = 'labdefence_meeting_resources';
    }

    public static function get_name() {
        return get_string('eventmeetingresourcedisabled', 'mod_labdefence');
    }

    public function get_description() {
        return "The user with id {$this->userid} disabled meeting resource {$this->objectid} " .
            "for labdefence course module {$this->contextinstanceid}.";
    }

    public function get_url() {
        return new \moodle_url('/mod/labdefence/meetingresources.php', ['id' => $this->contextinstanceid]);
    }
}
