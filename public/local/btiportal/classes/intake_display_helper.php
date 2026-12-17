<?php
namespace local_btiportal;

defined('MOODLE_INTERNAL') || die();

/**
 * Read-only intake summary for admitted students (no iscurrent, no writes).
 */
class intake_display_helper {
    private const TZ_NAIROBI = 'Africa/Nairobi';

    /**
     * @return array<string,mixed>|null
     */
    public static function for_user(int $userid): ?array {
        global $DB;

        $profile = student_profile_helper::get_by_userid($userid);
        if (!$profile) {
            return null;
        }
        $cohortid = (int)($profile['programmecohortid'] ?? 0);
        if ($cohortid <= 0) {
            return null;
        }
        $intake = programme_cohort_helper::get($cohortid);
        if (!$intake) {
            return null;
        }

        $enriched = student_portal_helper::enrich_profile($profile);
        $yearofstudy = null;
        if (!empty($enriched['yearofstudy']) && (int)$enriched['yearofstudy'] > 0) {
            $yearofstudy = (string)(int)$enriched['yearofstudy'];
        } else if (!empty($enriched['curriculumyearlabel'])) {
            $yearofstudy = (string)$enriched['curriculumyearlabel'];
        }

        $period = academic_period_resolver::for_student($userid);
        $curriculumsemesterlabel = !empty($period['ready']) ? (string)$period['semestername'] : 'Schedule not set';
        $yearofstudy = !empty($period['ready']) ? (string)$period['yearofstudy'] : 'Schedule not set';
        $startdate = !empty($period['ready']) ? (int)$period['startdate'] : 0;
        $academicyearname = !empty($period['ready']) ? (string)$period['academicyearname'] : 'Schedule not set';

        $now = time();
        $enddate = (int)($intake['enddate'] ?? 0);
        $status = (string)($period['status'] ?? 'schedule_not_set');
        $daysuntilstart = null;
        if ($startdate > 0 && $now < $startdate) {
            $daysuntilstart = self::calendar_days_until_start($now, $startdate);
        }

        return [
            'id' => (int)$intake['id'],
            'name' => (string)$intake['name'],
            'startdate' => $startdate > 0 ? $startdate : null,
            'enddate' => $enddate > 0 ? $enddate : null,
            'academicyearid' => !empty($period['academicyearid']) ? (int)$period['academicyearid'] : null,
            'academicyearname' => $academicyearname,
            'year_of_study' => $yearofstudy,
            'curriculum_semester' => $curriculumsemesterlabel,
            'status' => $status,
            'days_until_start' => $daysuntilstart,
            'semester_startdate' => $startdate > 0 ? $startdate : null,
            'period_source' => (string)($period['source'] ?? 'automatic'),
        ];
    }

    private static function calendar_days_until_start(int $now, int $startdate): int {
        $tz = new \DateTimeZone(self::TZ_NAIROBI);
        $today = (new \DateTimeImmutable('@' . $now))->setTimezone($tz)->format('Y-m-d');
        $startday = (new \DateTimeImmutable('@' . $startdate))->setTimezone($tz)->format('Y-m-d');
        $todaydate = \DateTimeImmutable::createFromFormat('Y-m-d', $today, $tz)->setTime(0, 0, 0);
        $start = \DateTimeImmutable::createFromFormat('Y-m-d', $startday, $tz)->setTime(0, 0, 0);
        if (!$todaydate || !$start) {
            return 0;
        }
        return (int)(($start->getTimestamp() - $todaydate->getTimestamp()) / DAYSECS);
    }

    private static function resolve_class_startdate(array $intake): int {
        $start = (int)($intake['startdate'] ?? 0);
        if ($start > 0) {
            return $start;
        }
        $semesterid = (int)($intake['semesterid'] ?? 0);
        if ($semesterid > 0) {
            $semester = academic_calendar_helper::get_semester($semesterid);
            if ($semester && (int)$semester['startdate'] > 0) {
                return (int)$semester['startdate'];
            }
        }
        return 0;
    }

    /**
     * @return array{id:int,name:string}|null
     */
    private static function resolve_academic_year(array $intake, int $classstart): ?array {
        $ayid = (int)($intake['academicyearid'] ?? 0);
        if ($ayid > 0) {
            $year = academic_calendar_helper::get_year($ayid);
            if ($year) {
                return ['id' => (int)$year['id'], 'name' => (string)($year['name'] ?? '')];
            }
        }
        if ($classstart <= 0) {
            return null;
        }
        global $DB;
        $row = $DB->get_record_sql(
            "SELECT *
               FROM {local_btiportal_academic_year}
              WHERE status <> 'archived'
                AND startdate > 0
                AND enddate > 0
                AND startdate <= ?
                AND enddate >= ?
           ORDER BY startdate ASC",
            [$classstart, $classstart],
            IGNORE_MULTIPLE
        );
        if (!$row) {
            return null;
        }
        $formatted = academic_calendar_helper::format_year($row);
        return ['id' => (int)$formatted['id'], 'name' => (string)($formatted['name'] ?? '')];
    }

    private static function curriculum_semester_label(array $profile): ?string {
        $semid = (int)($profile['curriculumsemesterid'] ?? 0);
        if ($semid > 0) {
            $cs = curriculum_structure_helper::get_semester($semid);
            if ($cs) {
                return (string)($cs['name'] ?? ('Semester ' . (int)($cs['semesternumber'] ?? 0)));
            }
        }
        $yearid = (int)($profile['curriculumyearid'] ?? 0);
        if ($yearid <= 0) {
            return null;
        }
        global $DB;
        $semone = $DB->get_records(
            'local_btiportal_curriculum_semester',
            ['curriculumyearid' => $yearid, 'semesternumber' => 1, 'status' => 'active'],
            'id ASC',
            '*',
            0,
            1
        );
        $row = $semone ? reset($semone) : null;
        if (!$row) {
            $list = $DB->get_records(
                'local_btiportal_curriculum_semester',
                ['curriculumyearid' => $yearid, 'status' => 'active'],
                'semesternumber ASC, id ASC',
                '*',
                0,
                1
            );
            $row = $list ? reset($list) : null;
        }
        if (!$row) {
            return null;
        }
        $cs = curriculum_structure_helper::get_semester((int)$row->id);
        if ($cs) {
            return (string)($cs['name'] ?? ('Semester ' . (int)($cs['semesternumber'] ?? 0)));
        }
        return (string)($row->name ?? ('Semester ' . (int)($row->semesternumber ?? 0)));
    }

    private static function resolve_status(int $now, int $startdate, int $enddate): string {
        if ($enddate > 0 && $now > $enddate) {
            return 'ended';
        }
        if ($startdate > 0 && $now >= $startdate) {
            return 'in_progress';
        }
        return 'upcoming';
    }
}
