<?php
namespace local_btiportal;

defined('MOODLE_INTERNAL') || die();

/**
 * One read-only source of truth for a student's intake academic period.
 * Global academic-year/semester is deliberately never consulted here.
 */
class academic_period_resolver {
    public const STATUS_SCHEDULE_NOT_SET = 'schedule_not_set';

    /**
     * @return array<string,mixed>
     */
    public static function for_student(int $userid, ?int $now = null): array {
        global $DB;
        $now = $now ?? time();
        $profile = student_profile_helper::get_by_userid($userid);
        if (!$profile) {
            return self::empty_period(self::STATUS_SCHEDULE_NOT_SET);
        }
        $intakeid = (int)($profile['programmecohortid'] ?? 0);
        if ($intakeid <= 0) {
            $intakeid = student_intake_helper::resolve_programme_cohort_id($userid, $profile);
        }
        $programmeid = (int)($profile['programmeid'] ?? 0);

        if ($DB->get_manager()->table_exists('local_btiportal_period_override')) {
            foreach ([['student', $userid], ['programme', $programmeid], ['intake', $intakeid]] as [$scope, $scopeid]) {
                if ($scopeid <= 0) {
                    continue;
                }
                $override = $DB->get_record('local_btiportal_period_override', [
                    'scope' => $scope,
                    'scopeid' => $scopeid,
                    'active' => 1,
                ]);
                if ($override) {
                    return self::format_record($override, 'override_' . $scope, 'override', $intakeid);
                }
            }
        }

        if ($intakeid <= 0 || !$DB->get_manager()->table_exists('local_btiportal_intake_period')) {
            return self::empty_period(self::STATUS_SCHEDULE_NOT_SET);
        }
        $rows = $DB->get_records('local_btiportal_intake_period', ['programmecohortid' => $intakeid], 'yearofstudy ASC, semestersequence ASC, startdate ASC');
        if (!$rows) {
            return self::empty_period(self::STATUS_SCHEDULE_NOT_SET, $intakeid);
        }

        $valid = [];
        foreach ($rows as $row) {
            if ((int)$row->startdate > 0 && (int)$row->enddate > (int)$row->startdate) {
                $valid[] = $row;
            }
        }
        if (!$valid) {
            return self::empty_period(self::STATUS_SCHEDULE_NOT_SET, $intakeid);
        }

        $active = array_values(array_filter($valid, static function($row) use ($now): bool {
            return (int)$row->startdate <= $now && $now <= (int)$row->enddate;
        }));
        if ($active) {
            usort($active, static fn($a, $b) => (int)$b->startdate <=> (int)$a->startdate);
            return self::format_record($active[0], 'automatic', 'in_progress', $intakeid);
        }

        $future = array_values(array_filter($valid, static fn($row) => (int)$row->startdate > $now));
        if (!$future) {
            $last = end($valid);
            $status = self::has_unscheduled_next_period($userid, $last) ? self::STATUS_SCHEDULE_NOT_SET : 'schedule_complete';
            return self::format_record($last, 'automatic', $status, $intakeid);
        }
        usort($future, static fn($a, $b) => (int)$a->startdate <=> (int)$b->startdate);
        $next = $future[0];
        $first = $valid[0];
        if ($next->id == $first->id) {
            if ((int)$next->yearofstudy !== 1 || (int)$next->semestersequence !== 1) {
                return self::empty_period(self::STATUS_SCHEDULE_NOT_SET, $intakeid);
            }
            return self::format_record($next, 'automatic', 'upcoming', $intakeid);
        }

        $previous = null;
        foreach ($valid as $row) {
            if ((int)$row->enddate < $now && (!$previous || (int)$row->enddate > (int)$previous->enddate)) {
                $previous = $row;
            }
        }
        if (!$previous || !self::is_next_curriculum_period($previous, $next)) {
            // Keep the last known period visible. A missing semester schedule
            // must not cause a student to skip ahead to a later dated row.
            return self::format_record($previous ?: $next, 'automatic', self::STATUS_SCHEDULE_NOT_SET, $intakeid);
        }
        return self::format_record($next, 'automatic', 'between_semesters', $intakeid);
    }

    private static function is_next_curriculum_period(\stdClass $previous, \stdClass $next): bool {
        $prevyear = (int)$previous->yearofstudy;
        $prevsem = (int)$previous->semestersequence;
        $nextyear = (int)$next->yearofstudy;
        $nextsem = (int)$next->semestersequence;
        if ($nextyear === $prevyear && $nextsem === $prevsem + 1) {
            return true;
        }
        return $nextyear === $prevyear + 1 && $nextsem === 1;
    }

    private static function has_unscheduled_next_period(int $userid, \stdClass $last): bool {
        global $DB;
        $profile = student_profile_helper::get_by_userid($userid);
        $curriculumid = (int)($profile['curriculumid'] ?? 0);
        if ($curriculumid <= 0) {
            return false;
        }
        $next = $DB->get_record_sql(
            "SELECT cy.yearnumber, cs.semesternumber
               FROM {local_btiportal_curriculum_year} cy
               JOIN {local_btiportal_curriculum_semester} cs ON cs.curriculumyearid = cy.id
              WHERE cy.curriculumid = ?
                AND cy.status = 'active'
                AND cs.status = 'active'
                AND (cy.yearnumber > ? OR (cy.yearnumber = ? AND cs.semesternumber > ?))
           ORDER BY cy.yearnumber ASC, cs.semesternumber ASC",
            [$curriculumid, (int)$last->yearofstudy, (int)$last->yearofstudy, (int)$last->semestersequence],
            IGNORE_MULTIPLE
        );
        return (bool)$next;
    }

    private static function format_record(\stdClass $row, string $source, string $status, int $intakeid = 0): array {
        global $DB;
        $year = (int)($row->academicyearid ?? 0) > 0
            ? academic_calendar_helper::get_year((int)$row->academicyearid)
            : null;
        $semester = (int)($row->semesterid ?? 0) > 0
            ? academic_calendar_helper::get_semester((int)$row->semesterid)
            : null;
        return [
            'ready' => true,
            'intakeid' => $intakeid ?: (int)($row->programmecohortid ?? 0),
            'yearofstudy' => (int)$row->yearofstudy,
            'semestersequence' => (int)$row->semestersequence,
            'academicyearid' => (int)($row->academicyearid ?? 0),
            'academicyearname' => (string)($year['name'] ?? ''),
            'semesterid' => (int)($row->semesterid ?? 0),
            'semestername' => (string)($semester['name'] ?? ('Semester ' . (int)$row->semestersequence)),
            'startdate' => (int)$row->startdate,
            'enddate' => (int)$row->enddate,
            'source' => $source,
            'status' => $status,
        ];
    }

    private static function empty_period(string $status, int $intakeid = 0): array {
        return [
            'ready' => false,
            'intakeid' => $intakeid,
            'yearofstudy' => 0,
            'semestersequence' => 0,
            'academicyearid' => 0,
            'academicyearname' => '',
            'semesterid' => 0,
            'semestername' => '',
            'startdate' => 0,
            'enddate' => 0,
            'source' => 'automatic',
            'status' => $status,
        ];
    }
}
