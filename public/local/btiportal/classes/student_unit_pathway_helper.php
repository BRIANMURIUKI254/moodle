<?php
namespace local_btiportal;

defined('MOODLE_INTERNAL') || die();

/**
 * Current-semester units + units already studied for a student curriculum pathway.
 */
class student_unit_pathway_helper {
    /**
     * @return array{
     *   current:list<array>,
     *   studied:list<array>,
     *   upcoming:list<array>,
     *   currentyear:int,
     *   currentsemester:int
     * }
     */
    public static function get_pathway(int $userid): array {
        $empty = [
            'current' => [],
            'studied' => [],
            'upcoming' => [],
            'currentyear' => 0,
            'currentsemester' => 0,
        ];

        $profile = student_profile_helper::get_by_userid($userid);
        if (!$profile) {
            return $empty;
        }

        $profile = student_delivery_plan_helper::resolve_placement_gaps($profile, false);
        // Intake curriculum overrides are valid placement for semester-based
        // students even when the legacy profile curriculum field is empty.
        $curriculumid = student_intake_helper::effective_curriculum_id($profile);
        // Older student profiles may not have had curriculumid persisted. Use
        // the same programme default as admissions so their curriculum remains
        // visible instead of returning an empty pathway.
        if ($curriculumid <= 0) {
            $programmeid = (int)($profile['programmeid'] ?? 0);
            if ($programmeid > 0 && !short_course_run_helper::is_short_programme($programmeid)) {
                $curriculumid = self::default_curriculum_id($programmeid);
            }
        }
        if ($curriculumid <= 0) {
            return $empty;
        }
        $profile['curriculumid'] = $curriculumid;
        global $DB;

        $tree = curriculum_delivery_helper::get_curriculum_delivery($curriculumid);
        if (empty($tree['ok']) || empty($tree['record']['years'])) {
            return $empty;
        }

        $period = academic_period_resolver::for_student($userid);
        $yearnumber = (int)($period['yearofstudy'] ?? 0);
        $semesternumber = (int)($period['semestersequence'] ?? 0);
        if (empty($period['ready'])) {
            // An institutional period may be missing while the student's
            // curriculum placement already specifies Year and Semester.
            // Use that placement for assessment entitlement and progress.
            $placementyear = $DB->get_record('local_btiportal_curriculum_year', [
                'id' => (int)($profile['curriculumyearid'] ?? 0),
                'curriculumid' => $curriculumid,
            ], 'id,yearnumber', IGNORE_MISSING);
            $placementsemester = $placementyear
                ? $DB->get_record('local_btiportal_curriculum_semester', [
                    'id' => (int)($profile['curriculumsemesterid'] ?? 0),
                    'curriculumyearid' => (int)$placementyear->id,
                ], 'id,semesternumber', IGNORE_MISSING)
                : false;
            if ($placementyear && $placementsemester) {
                $yearnumber = (int)$placementyear->yearnumber;
                $semesternumber = (int)$placementsemester->semesternumber;
            } else {
                // Keep curriculum visibility even when neither calendar nor
                // curriculum placement identifies the student's current term.
                $upcoming = [];
                foreach ($tree['record']['years'] as $year) {
                    $yn = (int)($year['yearnumber'] ?? 0);
                    foreach ($year['semesters'] ?? [] as $sem) {
                        $sn = (int)($sem['semesternumber'] ?? 0);
                        foreach ($sem['courseunits'] ?? [] as $unit) {
                            $upcoming[] = self::format_unit($unit, $yn, $sn, $year, $sem);
                        }
                    }
                }
                return array_merge($empty, ['upcoming' => $upcoming]);
            }
        }

        $current = [];
        $studied = [];
        $upcoming = [];

        foreach ($tree['record']['years'] as $year) {
            $yn = (int)($year['yearnumber'] ?? 0);
            foreach ($year['semesters'] ?? [] as $sem) {
                $sn = (int)($sem['semesternumber'] ?? 0);
                $units = array_map(
                    static fn(array $u): array => self::format_unit($u, $yn, $sn, $year, $sem),
                    $sem['courseunits'] ?? []
                );
                if ($yn === $yearnumber && $sn === $semesternumber) {
                    $current = array_merge($current, $units);
                } else if ($yn < $yearnumber || ($yn === $yearnumber && $sn < $semesternumber)) {
                    $studied = array_merge($studied, $units);
                } else if ($yn > $yearnumber || ($yn === $yearnumber && $sn > $semesternumber)) {
                    $upcoming = array_merge($upcoming, $units);
                }
            }
        }

        return [
            'current' => $current,
            'studied' => $studied,
            'upcoming' => $upcoming,
            'currentyear' => $yearnumber,
            'currentsemester' => $semesternumber,
        ];
    }

    private static function default_curriculum_id(int $programmeid): int {
        global $DB;
        if ($programmeid <= 0) {
            return 0;
        }
        $curricula = $DB->get_records(
            'local_btiportal_curriculum',
            ['programmeid' => $programmeid, 'status' => 'active'],
            'id DESC',
            'id',
            0,
            1
        );
        if ($curricula) {
            return (int)reset($curricula)->id;
        }
        $any = $DB->get_records('local_btiportal_curriculum', ['programmeid' => $programmeid], 'id DESC', 'id', 0, 1);
        return $any ? (int)reset($any)->id : 0;
    }

    /**
     * @param array $unit
     * @param array $year
     * @param array $sem
     */
    private static function format_unit(array $unit, int $yearnumber, int $semesternumber, array $year, array $sem): array {
        return [
            'courseunitid' => (int)($unit['id'] ?? 0),
            'code' => (string)($unit['code'] ?? ''),
            'name' => (string)($unit['name'] ?? ''),
            'credithours' => (int)($unit['credithours'] ?? 0),
            'requirementtype' => (string)($unit['requirementtype'] ?? ((int)($unit['isrequired'] ?? 1) === 1 ? 'required' : 'elective')),
            'unittype' => (string)($unit['unittype'] ?? 'core'),
            'isrequired' => (int)($unit['isrequired'] ?? 1),
            'moodlecourseid' => (int)($unit['moodlecourseid'] ?? $unit['courseid'] ?? 0),
            'mappingstatus' => (string)($unit['mappingstatus'] ?? 'unmapped'),
            'moodlecoursename' => (string)($unit['moodlecoursename'] ?? ''),
            'moodlecourseshortname' => (string)($unit['moodlecourseshortname'] ?? ''),
            'imageurl' => (string)($unit['imageurl'] ?? ''),
            'yearofstudy' => $yearnumber,
            'semestersequence' => $semesternumber,
            'curriculumyearlabel' => (string)($year['name'] ?? ('Year ' . $yearnumber)),
            'curriculumsemesterlabel' => (string)($sem['name'] ?? ('Semester ' . $semesternumber)),
            'moodleenrolled' => 0,
            'moodleaccessible' => 0,
            'accesscode' => '',
            'accessmessage' => '',
        ];
    }

    public static function structure_keys(): array {
        return [
            'courseunitid' => new \core_external\external_value(PARAM_INT, 'courseunitid'),
            'code' => new \core_external\external_value(PARAM_TEXT, 'code'),
            'name' => new \core_external\external_value(PARAM_TEXT, 'name'),
            'credithours' => new \core_external\external_value(PARAM_INT, 'credithours'),
            'requirementtype' => new \core_external\external_value(PARAM_ALPHANUMEXT, 'requirementtype'),
            'unittype' => new \core_external\external_value(PARAM_ALPHANUMEXT, 'unittype'),
            'isrequired' => new \core_external\external_value(PARAM_INT, 'isrequired'),
            'moodlecourseid' => new \core_external\external_value(PARAM_INT, 'moodlecourseid'),
            'mappingstatus' => new \core_external\external_value(PARAM_ALPHANUMEXT, 'mappingstatus'),
            'moodlecoursename' => new \core_external\external_value(PARAM_TEXT, 'moodlecoursename'),
            'moodlecourseshortname' => new \core_external\external_value(PARAM_TEXT, 'moodlecourseshortname'),
            'imageurl' => new \core_external\external_value(PARAM_RAW, 'imageurl'),
            'yearofstudy' => new \core_external\external_value(PARAM_INT, 'yearofstudy'),
            'semestersequence' => new \core_external\external_value(PARAM_INT, 'semestersequence'),
            'curriculumyearlabel' => new \core_external\external_value(PARAM_TEXT, 'curriculumyearlabel'),
            'curriculumsemesterlabel' => new \core_external\external_value(PARAM_TEXT, 'curriculumsemesterlabel'),
            'moodleenrolled' => new \core_external\external_value(PARAM_INT, '1 when Moodle enrolment is active', VALUE_OPTIONAL),
            'moodleaccessible' => new \core_external\external_value(PARAM_INT, '1 when the student can access the Moodle course', VALUE_OPTIONAL),
            'accesscode' => new \core_external\external_value(PARAM_ALPHANUMEXT, 'ok|not_enrolled|unmapped|inaccessible|not_in_pathway', VALUE_OPTIONAL),
            'accessmessage' => new \core_external\external_value(PARAM_TEXT, 'Student-facing access message', VALUE_OPTIONAL),
        ] + student_intake_helper::class_start_structure_keys();
    }

    public static function pathway_structure_keys(): array {
        $unit = new \core_external\external_single_structure(self::structure_keys());
        return [
            'current' => new \core_external\external_multiple_structure($unit),
            'studied' => new \core_external\external_multiple_structure($unit),
            'upcoming' => new \core_external\external_multiple_structure($unit),
            'currentyear' => new \core_external\external_value(PARAM_INT, 'currentyear'),
            'currentsemester' => new \core_external\external_value(PARAM_INT, 'currentsemester'),
            'advanced' => new \core_external\external_value(PARAM_INT, 'advanced'),
            'advancenotice' => new \core_external\external_value(PARAM_TEXT, 'advancenotice'),
        ];
    }
}
