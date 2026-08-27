<?php
// This file is part of mod_labdefence for Moodle.

/**
 * Helpers for importing Lab Defence slots from CSV.
 *
 * @package   mod_labdefence
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

/**
 * Normalize a CSV header key for tolerant matching.
 *
 * @param string $value Raw header.
 * @return string
 */
function labdefence_slot_import_normalize_key(string $value): string {
    $value = trim(core_text::strtolower($value));
    $value = str_replace(array("\xEF\xBB\xBF", 'ё'), array('', 'е'), $value);
    $value = preg_replace('/[\s\-]+/u', '_', $value);
    $value = preg_replace('/[^a-z0-9_а-я]+/u', '', $value);
    return $value ?? '';
}

/**
 * Guess CSV delimiter from the header line.
 *
 * @param string $line Header line.
 * @return string
 */
function labdefence_slot_import_guess_delimiter(string $line): string {
    $candidates = array("\t", ';', ',');
    $best = ',';
    $bestcount = 0;
    foreach ($candidates as $delimiter) {
        $count = count(str_getcsv($line, $delimiter));
        if ($count > $bestcount) {
            $bestcount = $count;
            $best = $delimiter;
        }
    }
    return $best;
}

/**
 * Return a mapped value from a normalized row using aliases.
 *
 * @param array $row Normalized row.
 * @param array $aliases Aliases.
 * @return string
 */
function labdefence_slot_import_get_value(array $row, array $aliases): string {
    foreach ($aliases as $alias) {
        $key = labdefence_slot_import_normalize_key($alias);
        if (array_key_exists($key, $row) && trim((string)$row[$key]) !== '') {
            return trim((string)$row[$key]);
        }
    }
    return '';
}

/**
 * Parse a date value.
 *
 * @param string $value Date value.
 * @return int|null Midnight timestamp or null.
 */
function labdefence_slot_import_parse_date(string $value): ?int {
    $value = trim($value);
    if ($value === '') {
        return null;
    }
    $formats = array('d.m.Y', 'd.m.y', 'Y-m-d', 'd/m/Y', 'd-m-Y');
    foreach ($formats as $format) {
        $dt = DateTime::createFromFormat('!' . $format, $value);
        if ($dt && $dt->format($format) === $value) {
            return $dt->getTimestamp();
        }
    }
    $timestamp = strtotime($value);
    if ($timestamp) {
        return mktime(0, 0, 0, (int)date('n', $timestamp), (int)date('j', $timestamp), (int)date('Y', $timestamp));
    }
    return null;
}

/**
 * Parse a time value to seconds from midnight.
 *
 * @param string $value Time value.
 * @return int|null
 */
function labdefence_slot_import_parse_time(string $value): ?int {
    $value = trim($value);
    $value = str_replace(array('.', ' '), array(':', ''), $value);
    if (!preg_match('/^(\d{1,2}):(\d{2})$/', $value, $matches)) {
        return null;
    }
    $hour = (int)$matches[1];
    $minute = (int)$matches[2];
    if ($hour < 0 || $hour > 23 || $minute < 0 || $minute > 59) {
        return null;
    }
    return ($hour * 3600) + ($minute * 60);
}

/**
 * Parse a slot range such as 10:00-11:00.
 *
 * @param string $value Range.
 * @return array{0:int|null,1:int|null}
 */
function labdefence_slot_import_parse_timerange(string $value): array {
    $parts = preg_split('/\s*[\-–—]\s*/u', trim($value));
    if (!$parts || count($parts) < 2) {
        return array(null, null);
    }
    return array(labdefence_slot_import_parse_time($parts[0]), labdefence_slot_import_parse_time($parts[1]));
}

/**
 * Parse CSV rows and validate user-level metadata.
 *
 * @param string $content CSV file contents.
 * @param stdClass $options Import options.
 * @param context_module $context Module context.
 * @return array{rows:array,errors:array,warnings:array}
 */
function labdefence_slot_import_parse_csv(string $content, stdClass $options, context_module $context): array {
    global $DB;

    $content = str_replace("\r\n", "\n", $content);
    $content = str_replace("\r", "\n", $content);
    $lines = array_values(array_filter(explode("\n", $content), function($line) {
        return trim($line) !== '';
    }));

    if (!$lines) {
        return array('rows' => array(), 'errors' => array(get_string('slotimport_error_empty', 'labdefence')), 'warnings' => array());
    }

    $delimiter = labdefence_slot_import_guess_delimiter($lines[0]);
    $headers = str_getcsv(array_shift($lines), $delimiter);
    $normalizedheaders = array_map('labdefence_slot_import_normalize_key', $headers);

    $rows = array();
    $errors = array();
    $warnings = array();
    $seen = array();
    $lineno = 1;

    foreach ($lines as $line) {
        $lineno++;
        $values = str_getcsv($line, $delimiter);
        $row = array();
        foreach ($normalizedheaders as $index => $key) {
            if ($key === '') {
                continue;
            }
            $row[$key] = $values[$index] ?? '';
        }

        $mentorname = labdefence_slot_import_get_value($row, array('mentor_name', 'fio', 'фио', 'name', 'куратор'));
        $email = labdefence_slot_import_get_value($row, array('mentor_email', 'email', 'почта_мудл', 'почта moodle', 'moodle_email', 'почта'));
        $datevalue = labdefence_slot_import_get_value($row, array('date', 'дата', 'число'));
        $startvalue = labdefence_slot_import_get_value($row, array('start', 'начало', 'from'));
        $endvalue = labdefence_slot_import_get_value($row, array('end', 'конец', 'to'));
        $rangevalue = labdefence_slot_import_get_value($row, array('slot', 'интервал', 'time', 'время'));
        $title = labdefence_slot_import_get_value($row, array('title', 'название', 'name'));
        $url = labdefence_slot_import_get_value($row, array('meeting_url', 'link', 'линк', 'ссылка', 'locationlink'));
        $location = labdefence_slot_import_get_value($row, array('location', 'место'));
        $maxparticipants = labdefence_slot_import_get_value($row, array('maxparticipants', 'мест', 'capacity'));
        $visible = labdefence_slot_import_get_value($row, array('visible', 'видимый'));
        $comments = labdefence_slot_import_get_value($row, array('comments', 'комментарии', 'примечание'));

        if ($startvalue === '' && $endvalue === '' && $rangevalue !== '') {
            list($start, $end) = labdefence_slot_import_parse_timerange($rangevalue);
        } else {
            $start = labdefence_slot_import_parse_time($startvalue);
            $end = labdefence_slot_import_parse_time($endvalue);
        }
        $date = labdefence_slot_import_parse_date($datevalue);

        $rowerrors = array();
        if ($email === '') {
            $rowerrors[] = get_string('slotimport_error_noemail', 'labdefence');
        }
        if ($date === null) {
            $rowerrors[] = get_string('slotimport_error_baddate', 'labdefence', $datevalue);
        }
        if ($start === null || $end === null || $start >= $end) {
            $rowerrors[] = get_string('slotimport_error_badtime', 'labdefence');
        }

        $user = null;
        if ($email !== '') {
            $user = $DB->get_record_sql(
                'SELECT * FROM {user} WHERE deleted = 0 AND LOWER(email) = LOWER(:email)',
                array('email' => trim($email))
            );
            if (!$user) {
                $rowerrors[] = get_string('slotimport_error_usernotfound', 'labdefence', $email);
            } else if (!has_capability('mod/labdefence:leadslots', $context, $user, false)) {
                $rowerrors[] = get_string('slotimport_error_noleadslots', 'labdefence', fullname($user));
            }
        }

        $maxparticipants = ($maxparticipants !== '') ? (int)$maxparticipants : (int)$options->defaultmaxparticipants;
        if ($maxparticipants < 1) {
            $rowerrors[] = get_string('err_posint', 'labdefence');
        }

        if ($rowerrors) {
            $errors[] = get_string('slotimport_line', 'labdefence', $lineno) . ': ' . implode('; ', $rowerrors);
            continue;
        }

        $starttime = $date + $start;
        $duration = $end - $start;
        $key = ((int)$user->id) . ':' . $starttime . ':' . $duration;
        if (isset($seen[$key])) {
            $warnings[] = get_string('slotimport_warning_duplicate_file', 'labdefence', $lineno);
            continue;
        }
        $seen[$key] = true;

        if ($duration % 60 !== 0) {
            $warnings[] = get_string('slotimport_warning_duration', 'labdefence', $lineno);
        }

        $rows[] = (object)array(
            'line' => $lineno,
            'mentorname' => $mentorname,
            'mentorid' => (int)$user->id,
            'mentoremail' => trim($email),
            'starttime' => $starttime,
            'duration' => $duration,
            'title' => $title !== '' ? $title : $options->defaulttitle,
            'location' => $location !== '' ? $location : ($url !== '' ? $url : '-'),
            'locationlink' => $url,
            'maxparticipants' => $maxparticipants,
            'visible' => ($visible === '' || (int)$visible !== 0) ? 1 : 0,
            'comments' => $comments,
        );
    }

    return array('rows' => $rows, 'errors' => $errors, 'warnings' => $warnings);
}

/**
 * Check whether a slot for the same trainer/time already exists in this Lab Defence.
 *
 * @param int $labdefenceid Lab Defence id.
 * @param int $trainerid Trainer user id.
 * @param int $starttime Start time.
 * @param int $duration Duration.
 * @return bool
 */
function labdefence_slot_import_existing_slot(int $labdefenceid, int $trainerid, int $starttime, int $duration): bool {
    global $DB;
    return $DB->record_exists_sql(
        'SELECT 1
           FROM {labdefence_slots} s
           JOIN {labdefence_slot_trainer} st ON st.slotid = s.id
          WHERE s.labdefenceid = :labdefenceid
            AND st.trainerid = :trainerid
            AND s.starttime = :starttime
            AND s.duration = :duration',
        array('labdefenceid' => $labdefenceid, 'trainerid' => $trainerid, 'starttime' => $starttime, 'duration' => $duration)
    );
}

/**
 * Create slots from parsed rows.
 *
 * @param cm_info|stdClass $cm Course module.
 * @param stdClass $labdefence Lab Defence record.
 * @param array $rows Parsed rows.
 * @param bool $skipexisting Skip existing duplicates.
 * @return array{created:array,skipped:array,errors:array}
 */
function labdefence_slot_import_create_slots($cm, stdClass $labdefence, array $rows, bool $skipexisting): array {
    global $DB;

    $created = array();
    $skipped = array();
    $errors = array();
    $config = get_config('labdefence');
    $now = time();

    foreach ($rows as $row) {
        if ($skipexisting && labdefence_slot_import_existing_slot((int)$labdefence->id, (int)$row->mentorid,
                (int)$row->starttime, (int)$row->duration)) {
            $skipped[] = get_string('slotimport_skipped_existing', 'labdefence', $row->line);
            continue;
        }

        if ($row->starttime < $now && empty($config->allowcreationofpasttimeslots)) {
            $errors[] = get_string('slotimport_line', 'labdefence', $row->line) . ': ' .
                get_string('pasttimeslotstring', 'labdefence', (object)array('slots' => 1));
            continue;
        }

        $transaction = $DB->start_delegated_transaction();
        try {
            $slot = (object)array(
                'labdefenceid' => (int)$labdefence->id,
                'starttime' => (int)$row->starttime,
                'duration' => (int)$row->duration,
                'gap' => 0,
                'location' => $row->location,
                'locationlink' => $row->locationlink,
                'maxparticipants' => (int)$row->maxparticipants,
                'visibility' => isset($labdefence->visibility) ? (int)$labdefence->visibility : LABDEFENCE_VISIBILITY_SLOT,
                'availablefrom' => 0,
                'timemodified' => time(),
                'bookinglock' => 0,
                'comments' => $row->comments !== '' ? $row->comments : $row->title,
                'teachervisible' => 1,

                'visible' => (int)$row->visible,
            );
            $slot->id = $DB->insert_record('labdefence_slots', $slot);

            $trainer = (object)array(
                'slotid' => (int)$slot->id,
                'trainerid' => (int)$row->mentorid,
            );
            $trainer->id = $DB->insert_record('labdefence_slot_trainer', $trainer);
            if (empty($labdefence->nocalendareventslotcreation)) {
                $trainer->eventid = labdefence_add_event_slot($cm->id, $slot, (int)$row->mentorid);
                $DB->update_record('labdefence_slot_trainer', $trainer);
            }

            if ((int)$labdefence->isgrouplabdefence === LABDEFENCE_GROUPMODE_NEWGROUPSLOT) {
                labdefence_create_coursegroup($slot);
            }

            $created[] = (int)$slot->id;
            $transaction->allow_commit();
        } catch (Throwable $e) {
            $transaction->rollback($e);
            $errors[] = get_string('slotimport_line', 'labdefence', $row->line) . ': ' . $e->getMessage();
        }
    }

    return array('created' => $created, 'skipped' => $skipped, 'errors' => $errors);
}
