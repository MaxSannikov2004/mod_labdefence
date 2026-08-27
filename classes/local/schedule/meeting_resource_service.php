<?php
// This file is part of Moodle - http://moodle.org/.

namespace mod_labdefence\local\schedule;

defined('MOODLE_INTERNAL') || die();

/**
 * Reusable meeting place/link library with immutable slot snapshot semantics.
 *
 * @package mod_labdefence
 * @copyright 2026
 * @license http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class meeting_resource_service {
    private const SCOPES = ['user', 'course', 'labdefence'];
    // Product policy: Lab Defence meeting resources are deliberately limited to two kinds.
    // Keep the legacy type/provider columns for backup/restore compatibility, but never accept
    // other values through the current service.
    private const KIND_ROOM = 'room';
    private const KIND_ONLINE = 'online';
    private const SUPPORTED_PAIRS = [
        self::KIND_ROOM => ['type' => 'physical', 'provider' => 'room'],
        self::KIND_ONLINE => ['type' => 'online', 'provider' => 'generic'],
    ];

    /**
     * Get resources visible for this activity/user.
     *
     * @param \stdClass $labdefence
     * @param int $userid
     * @param bool $enabledonly
     * @return array
     */
    public static function get_available(\stdClass $labdefence, int $userid, bool $enabledonly = true): array {
        global $DB;
        $params = [
            'userid' => $userid,
            'courseid' => (int)$labdefence->course,
            'labdefenceid' => (int)$labdefence->id,
        ];
        $enabledsql = $enabledonly ? ' AND enabled = 1' : '';
        // Unsupported legacy resources are preserved in DB for provenance but are not offered
        // to current UI/API callers.
        $supportedsql = ' AND ' . self::supported_pair_sql();
        $sql = "SELECT *
                  FROM {labdefence_meeting_resources}
                 WHERE ((scope = 'user' AND owneruserid = :userid)
                    OR (scope = 'course' AND courseid = :courseid)
                    OR (scope = 'labdefence' AND labdefenceid = :labdefenceid))
                       {$enabledsql}{$supportedsql}
              ORDER BY isdefault DESC, sortorder ASC, name ASC, id ASC";
        return array_values($DB->get_records_sql($sql, $params));
    }

    /**
     * Return unsupported legacy resources visible in this activity context.
     *
     * They remain stored for provenance/snapshot history, but are never selectable for
     * new Lab Defence schedules. This read path exists only so coordinators can see what
     * was disabled by the room/online product migration.
     *
     * @return array
     */
    public static function get_legacy_unsupported(\stdClass $labdefence, int $userid): array {
        global $DB;
        $params = [
            'userid' => $userid,
            'courseid' => (int)$labdefence->course,
            'labdefenceid' => (int)$labdefence->id,
        ];
        $sql = "SELECT *
                  FROM {labdefence_meeting_resources}
                 WHERE ((scope = 'user' AND owneruserid = :userid)
                    OR (scope = 'course' AND courseid = :courseid)
                    OR (scope = 'labdefence' AND labdefenceid = :labdefenceid))
                   AND NOT " . self::supported_pair_sql() . "
              ORDER BY name ASC, id ASC";
        return array_values($DB->get_records_sql($sql, $params));
    }

    /**
     * Return a trainer's personal default resource, if configured.
     */
    public static function get_default_for_user(int $userid): ?\stdClass {
        global $DB;
        $rows = $DB->get_records_sql(
            "SELECT *
               FROM {labdefence_meeting_resources}
              WHERE scope = :scope AND owneruserid = :owneruserid
                    AND enabled = 1 AND isdefault = 1
                    AND " . self::supported_pair_sql() . "
           ORDER BY sortorder ASC, id ASC",
            ['scope' => 'user', 'owneruserid' => $userid], 0, 1
        );
        return $rows ? reset($rows) : null;
    }

    /**
     * Return personal default resources for multiple trainers in one query.
     *
     * @param int[] $userids
     * @return array<int, \stdClass> keyed by user id
     */
    public static function get_defaults_for_users(array $userids): array {
        global $DB;

        $userids = array_values(array_unique(array_filter(array_map('intval', $userids))));
        if (!$userids) {
            return [];
        }
        [$insql, $params] = $DB->get_in_or_equal($userids, SQL_PARAMS_NAMED, 'defaultresourceuser');
        $params['scope'] = 'user';
        $rows = $DB->get_records_sql(
            "SELECT *
               FROM {labdefence_meeting_resources}
              WHERE scope = :scope AND enabled = 1 AND isdefault = 1
                    AND owneruserid {$insql}
                    AND " . self::supported_pair_sql() . "
           ORDER BY owneruserid ASC, sortorder ASC, id ASC",
            $params
        );
        $result = [];
        foreach ($rows as $row) {
            $owneruserid = (int)$row->owneruserid;
            if (!isset($result[$owneruserid])) {
                $result[$owneruserid] = $row;
            }
        }
        return $result;
    }

    /**
     * Validate that a resource is visible to the activity and may be snapshotted.
     */
    public static function get_for_labdefence(int $resourceid, \stdClass $labdefence, int $userid, bool $requireenabled = true): \stdClass {
        global $DB;
        $resource = $DB->get_record('labdefence_meeting_resources', ['id' => $resourceid], '*', MUST_EXIST);
        if ($requireenabled && empty($resource->enabled)) {
            throw new \moodle_exception('meetingresourcedisabled', 'labdefence');
        }
        if (!self::is_supported($resource)) {
            throw new \moodle_exception('meetingresourceunsupported', 'labdefence');
        }
        $allowed = ($resource->scope === 'user' && (int)$resource->owneruserid === $userid)
            || ($resource->scope === 'course' && (int)$resource->courseid === (int)$labdefence->course)
            || ($resource->scope === 'labdefence' && (int)$resource->labdefenceid === (int)$labdefence->id);
        if (!$allowed) {
            throw new \moodle_exception('meetingresourceinvalidscope', 'labdefence');
        }
        return $resource;
    }

    /**
     * Create/update one resource. Scope ownership is derived server-side.
     *
     * @return int resource id
     */
    public static function save(\stdClass $labdefence, \context_module $context, int $userid, array $data): int {
        global $DB;
        require_capability('mod/labdefence:managemeetingresources', $context);

        $id = !empty($data['id']) ? (int)$data['id'] : 0;
        $scope = strtolower(trim((string)($data['scope'] ?? 'user')));
        $kind = strtolower(trim((string)($data['resourcekind'] ?? '')));
        if ($kind === '') {
            // Internal callers/backups may still provide the persisted pair. Accept only the two
            // canonical pairs; this keeps the service authoritative even for crafted requests.
            $kind = self::kind_from_pair(
                strtolower(trim((string)($data['type'] ?? ''))),
                strtolower(trim((string)($data['provider'] ?? '')))
            ) ?? '';
        }
        if (!in_array($scope, self::SCOPES, true) || !isset(self::SUPPORTED_PAIRS[$kind])) {
            throw new \moodle_exception('meetingresourceinvalid', 'labdefence');
        }
        $type = self::SUPPORTED_PAIRS[$kind]['type'];
        $provider = self::SUPPORTED_PAIRS[$kind]['provider'];
        if ($scope !== 'user' && !has_capability('mod/labdefence:viewalltrainerlanes', $context, $userid, false)) {
            throw new \moodle_exception('meetingresourcesharedforbidden', 'labdefence');
        }
        $name = trim(clean_param((string)($data['name'] ?? ''), PARAM_TEXT));
        if ($name === '') {
            throw new \moodle_exception('meetingresourcenamerequired', 'labdefence');
        }
        if (\core_text::strlen($name) > 255) {
            throw new \moodle_exception('meetingresourcenametoolong', 'labdefence');
        }
        $locationtext = trim(clean_param((string)($data['locationtext'] ?? ''), PARAM_TEXT));
        $url = trim((string)($data['url'] ?? ''));
        if ($url !== '') {
            $url = clean_param($url, PARAM_URL);
            if ($url === '' || !preg_match('~^https://~i', $url)) {
                throw new \moodle_exception('meetingresourcehttpsrequired', 'labdefence');
            }
        }
        if ($kind === self::KIND_ONLINE) {
            if ($url === '') {
                throw new \moodle_exception('meetingresourceonlineurlrequired', 'labdefence');
            }
            // Keep persisted snapshot text language-neutral: use the resource's explicit name.
            $locationtext = $name;
        } else {
            if ($locationtext === '') {
                throw new \moodle_exception('meetingresourceroomrequired', 'labdefence');
            }
            // A classroom resource must never carry a stale conference URL from an old/converted row.
            $url = '';
        }

        $isnew = !$id;
        $factory = \core\lock\lock_config::get_lock_factory('mod_labdefence_meeting_resources');
        $resourcelock = null;
        if ($id) {
            // Serialize every mutation of one persisted resource independently of a requested
            // scope change. A scope-only lock is insufficient when two concurrent requests
            // move the same resource to different scopes.
            $resourcelock = $factory->get_lock('resource:' . $id, 30);
            if (!$resourcelock) {
                throw new \moodle_exception('meetingresourcelockfailed', 'labdefence');
            }
        }
        try {
            if ($id) {
                // Reload only after the per-resource lock so ownership/scope validation is
                // performed against the current authoritative row.
                $record = $DB->get_record('labdefence_meeting_resources', ['id' => $id], '*', MUST_EXIST);
                self::assert_manageable($record, $labdefence, $userid);
                // Capability is checked against the persisted scope as well as the requested new scope.
                // Otherwise an ordinary teacher could submit scope=user while editing a shared resource id.
                if ($record->scope !== 'user'
                        && !has_capability('mod/labdefence:viewalltrainerlanes', $context, $userid, false)) {
                    throw new \moodle_exception('meetingresourcesharedforbidden', 'labdefence');
                }
            } else {
                $record = (object)['timecreated' => time()];
            }
            $record->scope = $scope;
            $record->name = $name;
            $record->type = $type;
            $record->provider = $provider;
            $record->locationtext = $locationtext;
            $record->url = $url;
            $record->owneruserid = $scope === 'user' ? $userid : null;
            $record->courseid = $scope === 'course' ? (int)$labdefence->course : null;
            $record->labdefenceid = $scope === 'labdefence' ? (int)$labdefence->id : null;
            $record->enabled = array_key_exists('enabled', $data) ? (!empty($data['enabled']) ? 1 : 0) : 1;
            $record->isdefault = $scope === 'user' && !empty($data['isdefault']) ? 1 : 0;
            $record->sortorder = isset($data['sortorder']) ? (int)$data['sortorder'] : 0;
            $record->timemodified = time();

            if ($scope === 'user') {
                $scopekey = 'user:' . $userid;
            } else if ($scope === 'course') {
                $scopekey = 'course:' . (int)$labdefence->course;
            } else {
                $scopekey = 'labdefence:' . (int)$labdefence->id;
            }
            $scopelock = $factory->get_lock($scopekey, 30);
            if (!$scopelock) {
                throw new \moodle_exception('meetingresourcelockfailed', 'labdefence');
            }
            try {
                $transaction = $DB->start_delegated_transaction();
                try {
                    if ($scope === 'user' && $record->isdefault) {
                        $DB->set_field('labdefence_meeting_resources', 'isdefault', 0,
                            ['scope' => 'user', 'owneruserid' => $userid]);
                    }
                    if ($id) {
                        $record->id = $id;
                        $DB->update_record('labdefence_meeting_resources', $record);
                    } else {
                        $id = (int)$DB->insert_record('labdefence_meeting_resources', $record);
                    }
                    $transaction->allow_commit();
                } catch (\Throwable $e) {
                    $transaction->rollback($e);
                    throw $e;
                }
            } finally {
                $scopelock->release();
            }
        } finally {
            if ($resourcelock) {
                $resourcelock->release();
            }
        }

        $eventclass = $isnew
            ? \mod_labdefence\event\meeting_resource_created::class
            : \mod_labdefence\event\meeting_resource_updated::class;
        $eventdata = [
            'context' => $context,
            'objectid' => $id,
        ];
        if ($scope === 'user') {
            $eventdata['relateduserid'] = $userid;
        }
        $eventclass::create($eventdata)->trigger();
        return $id;
    }

    /**
     * Disable rather than hard-delete a resource which may be referenced as provenance.
     */
    public static function disable(\stdClass $labdefence, \context_module $context, int $userid, int $resourceid): void {
        global $DB;
        require_capability('mod/labdefence:managemeetingresources', $context);
        $factory = \core\lock\lock_config::get_lock_factory('mod_labdefence_meeting_resources');
        $lock = $factory->get_lock('resource:' . $resourceid, 30);
        if (!$lock) {
            throw new \moodle_exception('meetingresourcelockfailed', 'labdefence');
        }
        try {
            $resource = $DB->get_record('labdefence_meeting_resources', ['id' => $resourceid], '*', MUST_EXIST);
            self::assert_manageable($resource, $labdefence, $userid);
            if ($resource->scope !== 'user'
                    && !has_capability('mod/labdefence:viewalltrainerlanes', $context, $userid, false)) {
                throw new \moodle_exception('meetingresourcesharedforbidden', 'labdefence');
            }
            $DB->set_field('labdefence_meeting_resources', 'enabled', 0, ['id' => $resourceid]);
            $DB->set_field('labdefence_meeting_resources', 'isdefault', 0, ['id' => $resourceid]);
        } finally {
            $lock->release();
        }
        $eventdata = [
            'context' => $context,
            'objectid' => $resourceid,
        ];
        if ($resource->scope === 'user') {
            $eventdata['relateduserid'] = (int)$resource->owneruserid;
        }
        \mod_labdefence\event\meeting_resource_disabled::create($eventdata)->trigger();
    }

    /**
     * Return the current product kind for a persisted resource, or null for unsupported legacy data.
     */
    public static function kind_for_resource(\stdClass $resource): ?string {
        return self::kind_from_pair((string)$resource->type, (string)$resource->provider);
    }

    /**
     * Whether a persisted resource is one of the supported meeting-place kinds.
     */
    public static function is_supported(\stdClass $resource): bool {
        return self::kind_for_resource($resource) !== null;
    }


    /** Canonical SQL predicate for the supported resource kinds. */
    public static function supported_pair_sql(string $alias = ''): string {
        $prefix = $alias !== '' ? $alias . '.' : '';
        return "(({$prefix}type = 'physical' AND {$prefix}provider = 'room')"
            . " OR ({$prefix}type = 'online' AND {$prefix}provider IN ('generic', 'konturtalk')))";
    }


    private static function kind_from_pair(string $type, string $provider): ?string {
        $type = strtolower(trim($type));
        $provider = strtolower(trim($provider));
        if ($type === 'online' && $provider === 'konturtalk') {
            return self::KIND_ONLINE;
        }
        foreach (self::SUPPORTED_PAIRS as $kind => $pair) {
            if ($type === $pair['type'] && $provider === $pair['provider']) {
                return $kind;
            }
        }
        return null;
    }

    /**
     * Copy a resource into the immutable slot fields.
     */
    public static function snapshot(?\stdClass $resource, string $fallbacklocation = '', string $fallbackurl = ''): array {
        if (!$resource) {
            return [
                'meetingresourceid' => null,
                'location' => trim(clean_param($fallbacklocation, PARAM_TEXT)),
                'locationlink' => self::validate_direct_url($fallbackurl),
            ];
        }
        $location = trim((string)$resource->locationtext);
        if ($location === '') {
            $location = (string)$resource->name;
        }
        return [
            'meetingresourceid' => (int)$resource->id,
            'location' => $location,
            'locationlink' => (string)$resource->url,
        ];
    }

    private static function validate_direct_url(string $url): string {
        $url = trim($url);
        if ($url === '') {
            return '';
        }
        $url = clean_param($url, PARAM_URL);
        if ($url === '' || !preg_match('~^https://~i', $url)) {
            throw new \moodle_exception('meetingresourcehttpsrequired', 'labdefence');
        }
        return $url;
    }

    private static function assert_manageable(\stdClass $resource, \stdClass $labdefence, int $userid): void {
        $allowed = ($resource->scope === 'user' && (int)$resource->owneruserid === $userid)
            || ($resource->scope === 'course' && (int)$resource->courseid === (int)$labdefence->course)
            || ($resource->scope === 'labdefence' && (int)$resource->labdefenceid === (int)$labdefence->id);
        if (!$allowed) {
            throw new \moodle_exception('meetingresourceinvalidscope', 'labdefence');
        }
    }
}
