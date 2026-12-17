<?php
namespace local_btiportal;

defined('MOODLE_INTERNAL') || die();

/**
 * Calendar-driven student semester unlock.
 *
 * When the student's institutional semester end date has passed (or a newer
 * institutional semester is marked current), advances curriculum placement to
 * the next semester the admin registered on the curriculum, and enrols the
 * new delivery-plan Moodle courses.
 */
class student_semester_sync_helper {
    /**
     * Auto-advance one step when the institutional timeframe is due.
     *
     * @return array{advanced:bool,notice:string,result?:array}
     */
    public static function sync_if_due(int $userid, int $actorid = 0): array {
        // A global current semester is an admin reporting marker only.
        return ['advanced' => false, 'notice' => 'Automatic progression is disabled.'];
    }

    /**
     * Cron entry — advance all active students whose institutional semester is due.
     *
     * @return array{checked:int,advanced:int,failed:int,skipped:int}
     */
    public static function sync_all_due(int $limit = 200): array {
        return [
            'checked' => 0,
            'advanced' => 0,
            'failed' => 0,
            'skipped' => 0,
        ];
    }

    /**
     * @param \stdClass $currentstudent
     * @param \stdClass|false|null $globalcurrent
     * @return \stdClass|null
     */
    private static function resolve_next_institutional_semester($currentstudent, $globalcurrent) {
        global $DB;

        if ($globalcurrent && (int)$globalcurrent->id !== (int)$currentstudent->id) {
            return $globalcurrent;
        }

        $nextsameyear = $DB->get_record_sql(
            "SELECT *
               FROM {local_btiportal_semester}
              WHERE academicyearid = ?
                AND status <> 'archived'
                AND sequence > ?
           ORDER BY sequence ASC",
            [(int)$currentstudent->academicyearid, (int)$currentstudent->sequence],
            IGNORE_MULTIPLE
        );
        if ($nextsameyear) {
            return $nextsameyear;
        }

        $year = $DB->get_record('local_btiportal_academic_year', ['id' => (int)$currentstudent->academicyearid]);
        if (!$year) {
            return null;
        }
        $nextyear = $DB->get_record_sql(
            "SELECT *
               FROM {local_btiportal_academic_year}
              WHERE status <> 'archived'
                AND startdate > ?
           ORDER BY startdate ASC",
            [(int)$year->startdate],
            IGNORE_MULTIPLE
        );
        if (!$nextyear) {
            return null;
        }
        return $DB->get_record_sql(
            "SELECT *
               FROM {local_btiportal_semester}
              WHERE academicyearid = ?
                AND status <> 'archived'
           ORDER BY sequence ASC",
            [(int)$nextyear->id],
            IGNORE_MULTIPLE
        ) ?: null;
    }
}
