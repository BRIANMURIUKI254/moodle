<?php
namespace local_btiportal;

defined('MOODLE_INTERNAL') || die();

/** Attendance belongs to a dated lecture and the student's intake. */
class lecture_attendance_helper {
    public const STATUSES = ['present', 'late', 'absent', 'excused'];

    /** Do not move recorded attendance to another intake or erase its dated lecture. */
    public static function validate_schedule_change(array $before, array $after): ?string {
        global $DB;
        $marks = $DB->get_records('local_btiportal_lecture_attendance', ['timetableid' => (int)$before['id']],
            '', 'id,occurrencedate');
        if (!$marks) {
            return null;
        }
        if ((int)$before['programmecohortid'] !== (int)$after['programmecohortid']
                || (int)$before['moodlecourseid'] !== (int)$after['moodlecourseid']) {
            return 'A lecture with recorded attendance cannot be moved to another intake or course.';
        }
        $dates = timetable_occurrence_helper::occurrences($after);
        foreach ($marks as $mark) {
            if (!isset($dates[(int)$mark->occurrencedate])) {
                return 'The new schedule would remove a date with recorded attendance.';
            }
        }
        return null;
    }

    public static function can_mark(array $entry, int $actorid): bool {
        if ($actorid <= 0) {
            return false;
        }
        if ((int)$entry['lecturerid'] === $actorid) {
            return true;
        }
        $scope = department_auth_helper::resolve_scope($actorid, (int)$entry['departmentid']);
        return !empty($scope['ok']) && (!empty($scope['university'])
            || in_array((int)$entry['departmentid'], $scope['departmentids'], true));
    }

    public static function roster(array $entry): array {
        $courseid = (int)$entry['moodlecourseid'];
        if ($courseid <= 1) {
            return [];
        }
        $users = get_enrolled_users(\context_course::instance($courseid), '', 0,
            'u.id,u.firstname,u.lastname', 'u.lastname ASC, u.firstname ASC', 0, 0, true);
        $roster = [];
        foreach ($users as $user) {
            $profile = student_profile_helper::get_by_userid((int)$user->id);
            if ($profile && (int)$profile['programmecohortid'] === (int)$entry['programmecohortid']) {
                $roster[(int)$user->id] = $user;
            }
        }
        return $roster;
    }

    public static function save(array $entry, int $date, array $marks, int $actorid): array {
        global $DB;
        $occurrences = timetable_occurrence_helper::occurrences($entry);
        if ($entry['status'] !== 'published' || !self::can_mark($entry, $actorid)
                || !isset($occurrences[$date]) || $occurrences[$date]['start'] > time()) {
            return ['ok' => false, 'message' => 'Select a published lecture that has started.'];
        }
        $roster = self::roster($entry);
        foreach ($marks as $userid => $status) {
            if (!isset($roster[(int)$userid]) || ($status !== '' && !in_array($status, self::STATUSES, true))) {
                return ['ok' => false, 'message' => 'Invalid student or attendance status.'];
            }
        }
        $transaction = $DB->start_delegated_transaction();
        try {
            foreach ($marks as $userid => $status) {
                if ($status === '') {
                    continue;
                }
                $key = ['timetableid' => (int)$entry['id'], 'occurrencedate' => $date, 'userid' => (int)$userid];
                $row = $DB->get_record('local_btiportal_lecture_attendance', $key);
                $values = (object)($key + ['status' => $status, 'markedby' => $actorid, 'timemodified' => time()]);
                if ($row) {
                    $values->id = $row->id;
                    $DB->update_record('local_btiportal_lecture_attendance', $values);
                } else {
                    $DB->insert_record('local_btiportal_lecture_attendance', $values);
                }
            }
            $transaction->allow_commit();
        } catch (\Throwable $e) {
            $transaction->rollback($e);
        }
        return ['ok' => true];
    }
}
