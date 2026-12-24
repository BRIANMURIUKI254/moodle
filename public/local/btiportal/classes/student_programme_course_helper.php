<?php
namespace local_btiportal;

defined('MOODLE_INTERNAL') || die();

/**
 * Minimal enrolled Moodle course → academic programme mapping for student My Courses.
 * Runs under student self-read auth (no viewacademic).
 */
class student_programme_course_helper {

    /**
     * @return list<array{courseid:int,programmeid:int,programmecode:string,programmename:string}>
     */
    public static function mappings_for_userid(int $userid): array {
        global $DB, $CFG;
        require_once($CFG->libdir . '/enrollib.php');

        $userid = (int)$userid;
        if ($userid <= 0) {
            return [];
        }

        $courses = enrol_get_users_courses($userid, true, 'id,shortname,fullname');
        if (!$courses) {
            return [];
        }

        $courseids = [];
        $byid = [];
        foreach ($courses as $course) {
            $cid = (int)$course->id;
            if ($cid <= 1) {
                continue;
            }
            $courseids[$cid] = $cid;
            $byid[$cid] = $course;
        }
        if (!$courseids) {
            return [];
        }

        $items = [];
        $mapped = [];

        list($insql, $params) = $DB->get_in_or_equal(array_values($courseids), SQL_PARAMS_NAMED, 'cid');
        $sql = "SELECT cu.courseid, cu.programmeid, p.code AS programmecode, p.name AS programmename
                  FROM {local_btiportal_course_unit} cu
                  JOIN {local_btiportal_programme} p ON p.id = cu.programmeid
                 WHERE cu.courseid {$insql}
                   AND cu.courseid > 1
                   AND cu.programmeid > 0";
        $rows = $DB->get_records_sql($sql, $params);
        foreach ($rows as $row) {
            $cid = (int)$row->courseid;
            if ($cid <= 1 || isset($mapped[$cid])) {
                continue;
            }
            $items[] = [
                'courseid' => $cid,
                'programmeid' => (int)$row->programmeid,
                'programmecode' => (string)$row->programmecode,
                'programmename' => (string)$row->programmename,
                'certificatecourseid' => programme_container_helper::get_container_courseid((int)$row->programmeid),
            ];
            $mapped[$cid] = true;
        }

        // Intake offerings are copies of curriculum unit master courses, so
        // resolve an enrolled offering back to its parent programme as well.
        $profile = student_profile_helper::get_by_userid($userid);
        $intakeid = (int)($profile['programmecohortid'] ?? 0);
        if ($intakeid > 0 && $DB->get_manager()->table_exists('local_btiportal_intake_offering')) {
            list($offersql, $offerparams) = $DB->get_in_or_equal(
                array_values($courseids),
                SQL_PARAMS_NAMED,
                'offerid'
            );
            $offerparams['intakeid'] = $intakeid;
            $offerings = $DB->get_records_select(
                'local_btiportal_intake_offering',
                "moodlecourseid {$offersql} AND programmecohortid = :intakeid AND status = 'active'",
                $offerparams,
                'id ASC',
                'id,programmeid,moodlecourseid'
            );
            foreach ($offerings as $offering) {
                $cid = (int)$offering->moodlecourseid;
                $programmeid = (int)$offering->programmeid;
                if ($cid <= 1 || isset($mapped[$cid])
                        || $programmeid !== (int)($profile['programmeid'] ?? 0)) {
                    continue;
                }
                $programme = $DB->get_record(
                    'local_btiportal_programme',
                    ['id' => $programmeid],
                    'id,code,name',
                    IGNORE_MISSING
                );
                if (!$programme) {
                    continue;
                }
                $items[] = [
                    'courseid' => $cid,
                    'programmeid' => $programmeid,
                    'programmecode' => (string)$programme->code,
                    'programmename' => (string)$programme->name,
                    'certificatecourseid' => programme_container_helper::get_container_courseid($programmeid),
                ];
                $mapped[$cid] = true;
            }
        }

        $containers = $DB->get_records_select(
            'local_btiportal_programme',
            'containercourseid > 1',
            null,
            '',
            'id,code,name,containercourseid'
        );
        foreach ($containers as $programme) {
            $cid = (int)$programme->containercourseid;
            if ($cid <= 1 || isset($mapped[$cid]) || !isset($byid[$cid])) {
                continue;
            }
            $items[] = [
                'courseid' => $cid,
                'programmeid' => (int)$programme->id,
                'programmecode' => (string)$programme->code,
                'programmename' => (string)$programme->name,
                'certificatecourseid' => (int)$programme->containercourseid,
            ];
            $mapped[$cid] = true;
        }

        // A short-course Moodle course belongs to the student's admissions
        // intake, not to a semester curriculum or programme container course.
        // Resolve only the run attached to this student's own intake and only
        // expose it when Moodle confirms that the student is enrolled in it.
        if ($intakeid > 0) {
            $intake = programme_cohort_helper::get($intakeid);
            if ($intake && short_course_run_helper::is_short_programme((int)$intake['programmeid'])) {
                $run = short_course_run_helper::get_for_intake($intakeid);
                $cid = (int)($run['courseid'] ?? 0);
                $programmeid = (int)$intake['programmeid'];
                $programme = $DB->get_record(
                    'local_btiportal_programme',
                    ['id' => $programmeid],
                    'id,code,name',
                    IGNORE_MISSING
                );
                if ($cid > 1 && isset($byid[$cid]) && !isset($mapped[$cid]) && $programme) {
                    $items[] = [
                        'courseid' => $cid,
                        'programmeid' => $programmeid,
                        'programmecode' => (string)$programme->code,
                        'programmename' => (string)$programme->name,
                        'certificatecourseid' => $cid,
                    ];
                }
            }
        }

        return $items;
    }

    public static function item_structure_keys(): array {
        return [
            'courseid' => new \core_external\external_value(PARAM_INT, 'Enrolled Moodle course id'),
            'programmeid' => new \core_external\external_value(PARAM_INT, 'Academic programme id'),
            'programmecode' => new \core_external\external_value(PARAM_TEXT, 'Programme code (e.g. BAC001)'),
            'programmename' => new \core_external\external_value(PARAM_TEXT, 'Programme name'),
            'certificatecourseid' => new \core_external\external_value(PARAM_INT, 'Course id used for the course certificate'),
        ];
    }
}
