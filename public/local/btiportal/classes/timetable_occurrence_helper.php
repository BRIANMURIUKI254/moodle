<?php
namespace local_btiportal;

defined('MOODLE_INTERNAL') || die();

/** Expand a timetable rule into dated lectures using the site's timetable timezone. */
class timetable_occurrence_helper {
    /** Expand rules into individual sessions for dashboard date ranges. */
    public static function expand(array $entries, int $from, int $until): array {
        $expanded = [];
        foreach ($entries as $entry) {
            foreach (self::occurrences($entry) as $occurrence) {
                if ($occurrence['start'] < $from || $occurrence['start'] > $until) {
                    continue;
                }
                $session = $entry;
                $session['sessiondate'] = $occurrence['date'];
                $session['starttime'] = $occurrence['start'];
                $session['endtime'] = $occurrence['end'];
                $expanded[] = $session;
            }
        }
        usort($expanded, static fn($a, $b) => $a['starttime'] <=> $b['starttime']);
        return $expanded;
    }

    public static function occurrences(array $entry): array {
        $start = (int)($entry['startdate'] ?: ($entry['sessiondate'] ?? 0));
        $end = (int)($entry['enddate'] ?: $start);
        $from = (int)($entry['starttime'] ?? 0);
        $until = (int)($entry['endtime'] ?? 0);
        if ($start <= 0 || $end < $start || $from <= 0 || $until <= $from) {
            return [];
        }
        $days = timetable_helper::parse_weekdays((string)($entry['recurrence'] ?? ''));
        $first = strtotime('today', $start);
        $last = strtotime('today', $end);
        $result = [];
        for ($day = $first; $day <= $last; $day = strtotime('+1 day', $day)) {
            if (($days && !in_array(timetable_helper::weekday_from_unix($day), $days, true))
                    || (!$days && $day !== $first)) {
                continue;
            }
            $begin = strtotime(date('H:i:s', $from), $day);
            $finish = strtotime(date('H:i:s', $until), $day);
            $result[$day] = ['date' => $day, 'start' => $begin, 'end' => $finish];
        }
        return $result;
    }

    /** Keep course calendar events aligned with published occurrences. */
    public static function sync_calendar(array $entry): void {
        global $DB, $CFG;
        require_once($CFG->dirroot . '/calendar/lib.php');
        $id = (int)$entry['id'];
        $existing = $DB->get_records('local_btiportal_lecture_event', ['timetableid' => $id]);
        $bydate = [];
        foreach ($existing as $row) {
            $bydate[(int)$row->occurrencedate] = $row;
        }
        $occurrences = ($entry['status'] === 'published') ? self::occurrences($entry) : [];
        $course = $DB->get_record('course', ['id' => (int)$entry['moodlecourseid']], 'id,fullname', IGNORE_MISSING);
        $intake = programme_cohort_helper::get((int)($entry['programmecohortid'] ?? 0));
        if ($occurrences && !$course) {
            throw new \RuntimeException('The lecture course was not found.');
        }
        foreach ($bydate as $date => $row) {
            if (!isset($occurrences[$date])) {
                if ($DB->record_exists('event', ['id' => $row->eventid])) {
                    \calendar_event::load((int)$row->eventid)->delete();
                }
                $DB->delete_records('local_btiportal_lecture_event', ['id' => $row->id]);
            }
        }
        foreach ($occurrences as $date => $occurrence) {
            $properties = (object)[
                'name' => $course->fullname . ($intake ? ' — ' . $intake['name'] : ''),
                'description' => trim(implode("\n", array_filter([
                    (string)($entry['room'] ?? ''), (string)($entry['meetinglink'] ?? ''),
                    (string)($entry['notes'] ?? ''),
                ]))),
                'format' => FORMAT_PLAIN,
                'courseid' => (int)$course->id,
                'groupid' => 0,
                'userid' => 0,
                'eventtype' => 'course',
                'timestart' => $occurrence['start'],
                'timeduration' => $occurrence['end'] - $occurrence['start'],
                'visible' => 1,
            ];
            $mapping = $bydate[$date] ?? null;
            if ($mapping && $DB->record_exists('event', ['id' => $mapping->eventid])) {
                \calendar_event::load((int)$mapping->eventid)->update($properties, false);
            } else {
                $event = \calendar_event::create($properties, false);
                if ($mapping) {
                    $DB->set_field('local_btiportal_lecture_event', 'eventid', $event->id, ['id' => $mapping->id]);
                } else {
                    $DB->insert_record('local_btiportal_lecture_event', (object)[
                        'timetableid' => $id, 'occurrencedate' => $date, 'eventid' => $event->id,
                    ]);
                }
            }
        }
    }
}
