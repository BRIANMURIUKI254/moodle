<?php
namespace local_btiportal;

defined('MOODLE_INTERNAL') || die();

/** Queue a separate Moodle notification for each affected participant. */
class timetable_notification_helper {
    public static function queue(?array $before, ?array $after): void {
        $waspublished = $before && $before['status'] === 'published';
        $ispublished = $after && $after['status'] === 'published';
        if (!$waspublished && !$ispublished) {
            return;
        }
        $fields = ['status', 'programmecohortid', 'moodlecourseid', 'lecturerid', 'startdate', 'enddate',
            'starttime', 'endtime', 'recurrence', 'room', 'deliverymode', 'meetinglink'];
        if ($waspublished && $ispublished) {
            $changed = false;
            foreach ($fields as $field) {
                if (($before[$field] ?? '') != ($after[$field] ?? '')) {
                    $changed = true;
                    break;
                }
            }
            if (!$changed) {
                return;
            }
        }
        $recipients = [];
        foreach ([$waspublished ? $before : null, $ispublished ? $after : null] as $entry) {
            if (!$entry) {
                continue;
            }
            foreach (lecture_attendance_helper::roster($entry) as $userid => $user) {
                $recipients[$userid] = $userid;
            }
            if ((int)$entry['lecturerid'] > 0) {
                $recipients[(int)$entry['lecturerid']] = (int)$entry['lecturerid'];
            }
        }
        $entry = $ispublished ? $after : $before;
        $action = !$ispublished ? 'cancelled' : ($waspublished ? 'updated' : 'published');
        global $DB;
        $course = $DB->get_record('course', ['id' => (int)$entry['moodlecourseid']], 'fullname', IGNORE_MISSING);
        $intake = programme_cohort_helper::get((int)$entry['programmecohortid']);
        $revision = hash('sha256', json_encode([$before, $after, microtime(true)]));
        foreach ($recipients as $userid) {
            $task = new \local_btiportal\task\send_timetable_notification();
            $task->set_custom_data([
                'userid' => $userid, 'timetableid' => (int)$entry['id'], 'action' => $action,
                'revision' => $revision, 'course' => (string)($course->fullname ?? 'Course'),
                'intake' => (string)($intake['name'] ?? 'Intake'), 'start' => (int)$entry['startdate'],
            ]);
            \core\task\manager::queue_adhoc_task($task, true);
        }
    }
}
