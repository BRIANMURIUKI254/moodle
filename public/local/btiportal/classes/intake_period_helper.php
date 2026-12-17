<?php
namespace local_btiportal;

defined('MOODLE_INTERNAL') || die();

/** Admin writes for intake schedules and period overrides. */
class intake_period_helper {
    public static function save(int $intakeid, array $input): array {
        global $DB;
        $intake = programme_cohort_helper::get($intakeid);
        $yearnumber = (int)($input['yearofstudy'] ?? 0);
        $sequence = (int)($input['semestersequence'] ?? 0);
        $ayid = (int)($input['academicyearid'] ?? 0);
        $semid = (int)($input['semesterid'] ?? 0);
        $start = self::date_value((string)($input['startdate'] ?? ''));
        $end = self::date_value((string)($input['enddate'] ?? ''));
        $source = (string)($input['source'] ?? 'manual');
        if (!in_array($source, ['manual', 'generated'], true)) {
            return ['ok' => false, 'message' => 'Invalid schedule source.'];
        }
        if (!$intake || $yearnumber <= 0 || $sequence <= 0 || $start <= 0 || $end <= $start) {
            return ['ok' => false, 'message' => 'Choose an intake, year, semester, and valid start/end dates.'];
        }
        $year = academic_calendar_helper::get_year($ayid);
        $semester = academic_calendar_helper::get_semester($semid);
        if (!$year || !$semester || (int)$semester['academicyearid'] !== $ayid) {
            return ['ok' => false, 'message' => 'Choose a semester that belongs to the selected academic year.'];
        }
        $existing = $DB->get_record('local_btiportal_intake_period', [
            'programmecohortid' => $intakeid,
            'yearofstudy' => $yearnumber,
            'semestersequence' => $sequence,
        ], '*', IGNORE_MISSING);
        $record = (object)[
            'programmecohortid' => $intakeid,
            'yearofstudy' => $yearnumber,
            'semestersequence' => $sequence,
            'academicyearid' => $ayid,
            'semesterid' => $semid,
            'startdate' => $start,
            'enddate' => $end,
            'source' => $source,
            'timemodified' => time(),
        ];
        if ($existing) {
            $record->id = (int)$existing->id;
            $DB->update_record('local_btiportal_intake_period', $record);
        } else {
            $record->timecreated = time();
            $DB->insert_record('local_btiportal_intake_period', $record);
        }
        return ['ok' => true];
    }

    /** Create or refresh the default Year 1, Semester 1 schedule without touching manual rows. */
    public static function sync_intake_default(int $intakeid): bool {
        global $DB;
        $intake = programme_cohort_helper::get($intakeid);
        if (!$intake || empty($intake['academicyearid']) || empty($intake['semesterid'])) {
            return false;
        }
        $year = academic_calendar_helper::get_year((int)$intake['academicyearid']);
        $semester = academic_calendar_helper::get_semester((int)$intake['semesterid']);
        if (!$year || !$semester || (int)$semester['academicyearid'] !== (int)$year['id']) {
            return false;
        }
        $existing = $DB->get_record('local_btiportal_intake_period', [
            'programmecohortid' => $intakeid, 'yearofstudy' => 1, 'semestersequence' => 1,
        ], '*', IGNORE_MISSING);
        if ($existing && ($existing->source ?? 'manual') !== 'generated') {
            return true;
        }
        return self::save($intakeid, [
            'yearofstudy' => 1,
            'semestersequence' => 1,
            'academicyearid' => (int)$year['id'],
            'semesterid' => (int)$semester['id'],
            'startdate' => self::date_label((int)$semester['startdate']),
            'enddate' => self::date_label((int)$semester['enddate']),
            'source' => 'generated',
        ])['ok'];
    }

    public static function sync_generated_semester(int $semesterid): void {
        global $DB;
        $semester = academic_calendar_helper::get_semester($semesterid);
        if (!$semester) {
            return;
        }
        $sql = "SELECT ip.id, ip.programmecohortid
                  FROM {local_btiportal_intake_period} ip
                 WHERE ip.semesterid = :semesterid AND ip.source = :source";
        foreach ($DB->get_records_sql($sql, ['semesterid' => $semesterid, 'source' => 'generated']) as $row) {
            $DB->update_record('local_btiportal_intake_period', (object)[
                'id' => $row->id,
                'startdate' => (int)$semester['startdate'],
                'enddate' => (int)$semester['enddate'],
                'timemodified' => time(),
            ]);
        }
    }

    public static function save_override(string $scope, int $scopeid, array $input, int $actorid): array {
        global $DB;
        if (!in_array($scope, ['student', 'programme', 'intake'], true) || $scopeid <= 0) {
            return ['ok' => false, 'message' => 'Choose a valid override scope.'];
        }
        $exists = match ($scope) {
            'student' => $DB->record_exists('user', ['id' => $scopeid, 'deleted' => 0]),
            'programme' => $DB->record_exists('local_btiportal_programme', ['id' => $scopeid]),
            'intake' => $DB->record_exists('local_btiportal_programme_cohort', ['id' => $scopeid]),
        };
        $yearnumber = (int)($input['yearofstudy'] ?? 0);
        $sequence = (int)($input['semestersequence'] ?? 0);
        $ayid = (int)($input['academicyearid'] ?? 0);
        $semid = (int)($input['semesterid'] ?? 0);
        $year = academic_calendar_helper::get_year($ayid);
        $semester = academic_calendar_helper::get_semester($semid);
        if (!$exists || $yearnumber <= 0 || $sequence <= 0 || !$year || !$semester
            || (int)$semester['academicyearid'] !== $ayid) {
            return ['ok' => false, 'message' => 'Choose an existing record and a valid academic year, semester and curriculum position.'];
        }
        $start = self::date_value((string)($input['startdate'] ?? ''));
        $end = self::date_value((string)($input['enddate'] ?? ''));
        if (($start > 0 || $end > 0) && ($start <= 0 || $end <= $start)) {
            return ['ok' => false, 'message' => 'Override dates must include a valid start and end.'];
        }
        $old = $DB->get_record('local_btiportal_period_override', ['scope' => $scope, 'scopeid' => $scopeid], '*', IGNORE_MISSING);
        $data = (object)[
            'scope' => $scope,
            'scopeid' => $scopeid,
            'yearofstudy' => $yearnumber,
            'semestersequence' => $sequence,
            'academicyearid' => $ayid,
            'semesterid' => $semid,
            'startdate' => $start,
            'enddate' => $end,
            'active' => 1,
            'reason' => trim((string)($input['reason'] ?? '')),
            'modifiedby' => $actorid,
            'timemodified' => time(),
        ];
        if ($old) {
            $data->id = (int)$old->id;
            $data->timecreated = (int)$old->timecreated;
            $DB->update_record('local_btiportal_period_override', $data);
        } else {
            $data->timecreated = time();
            $DB->insert_record('local_btiportal_period_override', $data);
        }
        return ['ok' => true];
    }

    public static function clear_override(string $scope, int $scopeid): bool {
        global $DB;
        return $DB->set_field('local_btiportal_period_override', 'active', 0, [
            'scope' => $scope,
            'scopeid' => $scopeid,
        ]);
    }

    private static function date_value(string $value): int {
        $value = trim($value);
        if ($value === '') {
            return 0;
        }
        $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $value, new \DateTimeZone('Africa/Nairobi'));
        return $date && $date->format('Y-m-d') === $value ? $date->getTimestamp() : 0;
    }

    private static function date_label(int $timestamp): string {
        return (new \DateTimeImmutable('@' . $timestamp))
            ->setTimezone(new \DateTimeZone('Africa/Nairobi'))
            ->format('Y-m-d');
    }
}
