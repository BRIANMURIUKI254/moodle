<?php
namespace local_btiportal;

defined('MOODLE_INTERNAL') || die();

/**
 * Self-scoped student Moodle course access for curriculum Course Units.
 *
 * Pathway membership is local_btiportal. Actual LMS access remains Moodle enrolment.
 */
class student_course_access_helper {
    /**
     * Enrol the student onto every mapped Moodle course in their current curriculum.
     * Reuses existing Moodle users and enrolments. Does not create courses or users.
     *
     * @return array{ok:bool,userid:int,items:list,enrolled:int,reused:int,failed:int}
     */
    public static function ensure_pathway_enrolments(int $userid): array {
        if (fees_gate_helper::is_enabled()
            && fees_gate_helper::is_subject_to_gate($userid)
            && !student_fees_helper::is_paid($userid)) {
            return [
                'ok' => 1,
                'userid' => $userid,
                'moodleuserid' => $userid,
                'items' => [],
                'enrolled' => 0,
                'reused' => 0,
                'failed' => 0,
                'count' => 0,
                'skipped' => 'fees_unpaid',
            ];
        }
        $items = [];
        $enrolled = 0;
        $reused = 0;
        $failed = 0;

        $seen = [];
        $entitlement = student_assessment_entitlement_helper::for_user($userid);
        foreach ($entitlement['courses'] as $courseid => $meta) {
            $courseid = (int)$courseid;
            $seen[$courseid] = true;
            $result = enrolment_transition_helper::ensure_student_enrolment($userid, $courseid);
            $unit = [
                'courseunitid' => 0,
                'code' => (string)($meta['unitcode'] ?? ''),
                'name' => (string)($meta['unitname'] ?? ''),
                'moodlecourseid' => $courseid,
            ];
            if (!empty($result['ok'])) {
                $enrolled += (int)$result['enrolled'];
                $reused += (int)$result['reused'];
                $access = self::course_access($userid, $courseid, $unit);
                $items[] = $access;
            } else {
                $failed++;
                $items[] = self::format_access_row(
                    $unit,
                    'not_enrolled',
                    0,
                    0,
                    'Your Moodle enrolment for this Course Unit is not active. Please contact Academic Administration.'
                );
            }
        }

        foreach (self::pathway_units($userid) as $unit) {
            $courseid = (int)($unit['moodlecourseid'] ?? 0);
            if ($courseid > 1 && !empty($seen[$courseid])) {
                continue;
            }
            if ($courseid <= 1) {
                $items[] = self::format_access_row($unit, 'unmapped', 0, 0, 'Course Unit is not connected to Moodle.');
            }
        }

        $intakesync = intake_course_access_helper::sync_for_student($userid);

        return [
            'ok' => $failed === 0 ? 1 : 0,
            'userid' => $userid,
            'moodleuserid' => $userid,
            'items' => $items,
            'enrolled' => $enrolled,
            'reused' => $reused,
            'failed' => $failed,
            'count' => count($items),
            'intakecohortsynced' => (int)($intakesync['cohortsynced'] ?? 0),
            'intakegroupsjoined' => (int)($intakesync['groupsjoined'] ?? 0),
        ];
    }

    /**
     * @return array{courseunitid:int,code:string,name:string,moodlecourseid:int,enrolled:int,accessible:int,accesscode:string,accessmessage:string}
     */
    public static function course_access(int $userid, int $courseid, ?array $unit = null): array {
        global $DB;

        if ($unit === null) {
            $unit = self::unit_for_course($userid, $courseid);
        }
        if (!$unit) {
            $enrolled = 0;
            if ($courseid > 1) {
                try {
                    $context = \context_course::instance($courseid);
                    $enrolled = is_enrolled($context, $userid, '', true) ? 1 : 0;
                } catch (\Throwable $e) {
                    $enrolled = 0;
                }
            }
            return [
                'courseunitid' => 0,
                'code' => '',
                'name' => '',
                'moodlecourseid' => $courseid,
                'enrolled' => $enrolled,
                'accessible' => 0,
                'accesscode' => 'not_in_pathway',
                'accessmessage' => 'This Moodle course is not part of your current curriculum.',
            ];
        }
        if ($courseid <= 1) {
            return self::format_access_row($unit, 'unmapped', 0, 0, 'This Course Unit is not connected to Moodle.');
        }
        $course = $DB->get_record('course', ['id' => $courseid], '*', IGNORE_MISSING);
        if (!$course) {
            return self::format_access_row($unit, 'missing_moodle_course', 0, 0, 'This Course Unit is currently unavailable. Please contact Academic Administration.');
        }

        $user = \core_user::get_user($userid);
        $context = \context_course::instance($courseid);
        $enrolled = is_enrolled($context, $userid, '', true) ? 1 : 0;
        $accessible = 0;
        if ($user && $enrolled) {
            $accessible = can_access_course($course, $user) ? 1 : 0;
        }

        if (!$enrolled) {
            return self::format_access_row(
                $unit,
                'not_enrolled',
                0,
                0,
                'Your Moodle enrolment for this Course Unit is not active. Please contact Academic Administration.'
            );
        }
        if (!$accessible) {
            return self::format_access_row(
                $unit,
                'inaccessible',
                1,
                0,
                'This Course Unit is currently unavailable. Please contact Academic Administration.'
            );
        }
        return self::format_access_row($unit, 'ok', 1, 1, '');
    }

    /**
     * @param array $pathway
     * @return array
     */
    public static function annotate_pathway(int $userid, array $pathway): array {
        foreach (['current', 'studied', 'upcoming'] as $bucket) {
            if (empty($pathway[$bucket]) || !is_array($pathway[$bucket])) {
                continue;
            }
            foreach ($pathway[$bucket] as $i => $unit) {
                $courseid = (int)($unit['moodlecourseid'] ?? 0);
                $offeringcourseid = intake_offering_helper::course_for_student_unit($userid, $unit);
                if ($offeringcourseid > 1) {
                    $courseid = $offeringcourseid;
                    $pathway[$bucket][$i]['moodlecourseid'] = $offeringcourseid;
                }
                $access = self::course_access($userid, $courseid, $unit);
                $pathway[$bucket][$i]['moodleenrolled'] = $access['enrolled'];
                $pathway[$bucket][$i]['moodleaccessible'] = $access['accessible'];
                $pathway[$bucket][$i]['accesscode'] = $access['accesscode'];
                $pathway[$bucket][$i]['accessmessage'] = $access['accessmessage'];
                $startfields = student_intake_helper::class_start_fields_for_unit($userid, $pathway[$bucket][$i]);
                if ($startfields) {
                    $pathway[$bucket][$i] = array_merge($pathway[$bucket][$i], $startfields);
                    if (!empty($startfields['not_started'])) {
                        $pathway[$bucket][$i]['moodleaccessible'] = 0;
                        $pathway[$bucket][$i]['accesscode'] = 'not_started';
                        $pathway[$bucket][$i]['accessmessage'] = self::class_starts_message((int)$startfields['effective_start']);
                    }
                }
            }
            if ($bucket === 'current') {
                $pathway[$bucket] = student_intake_helper::sort_units_by_effective_start($pathway[$bucket]);
            }
        }
        return $pathway;
    }

    private static function class_starts_message(int $effectivestart): string {
        if ($effectivestart <= 0) {
            return 'This class has not started yet.';
        }
        return 'This class starts on ' . userdate($effectivestart, get_string('strftimedate', 'langconfig')) . '.';
    }

    /**
     * Enrol an active programme student onto the programme Moodle container course.
     * That course hosts programme Final Exams (unitid = 0) and is not a curriculum unit.
     *
     * @return array{ok:int,failed:int,enrolled:int,reused:int,courseid:int,code:string,name:string,message:string}|null
     */
    public static function ensure_programme_container_enrolment(int $userid): ?array {
        global $DB;

        $profile = student_profile_helper::get_by_userid($userid);
        if (!$profile
            || ($profile['status'] ?? '') !== 'active'
            || ($profile['admissionstatus'] ?? '') !== 'active'
            || ($profile['academicstatus'] ?? '') !== 'active'
            || (int)($profile['programmeid'] ?? 0) <= 0
        ) {
            return null;
        }

        $programme = $DB->get_record(
            'local_btiportal_programme',
            ['id' => (int)$profile['programmeid']],
            'id,code,name',
            IGNORE_MISSING
        );
        if (!$programme) {
            return null;
        }

        $course = programme_container_helper::get_container_course((int)$programme->id);
        if (!$course || (int)$course->id <= 1) {
            return [
                'ok' => 0,
                'failed' => 0,
                'enrolled' => 0,
                'reused' => 0,
                'courseid' => 0,
                'code' => (string)$programme->code,
                'name' => (string)$programme->name,
                'message' => 'Programme Moodle course container was not found.',
            ];
        }

        $result = enrolment_transition_helper::ensure_student_enrolment($userid, (int)$course->id);
        $ok = !empty($result['ok']);
        return [
            'ok' => $ok ? 1 : 0,
            'failed' => $ok ? 0 : 1,
            'enrolled' => (int)($result['enrolled'] ?? 0),
            'reused' => (int)($result['reused'] ?? 0),
            'courseid' => (int)$course->id,
            'code' => (string)$programme->code,
            'name' => format_string((string)$course->fullname),
            'message' => (string)($result['message'] ?? ''),
        ];
    }

    /**
     * @return list<array>
     */
    public static function pathway_units(int $userid): array {
        $pathway = student_unit_pathway_helper::get_pathway($userid);
        $out = [];
        $seen = [];
        foreach (array_merge($pathway['current'] ?? [], $pathway['studied'] ?? [], $pathway['upcoming'] ?? []) as $unit) {
            $id = (int)($unit['courseunitid'] ?? 0);
            if ($id <= 0 || isset($seen[$id])) {
                continue;
            }
            $seen[$id] = true;
            $out[] = $unit;
        }
        return $out;
    }

    private static function unit_for_course(int $userid, int $courseid): ?array {
        foreach (self::pathway_units($userid) as $unit) {
            if ((int)($unit['moodlecourseid'] ?? 0) === $courseid) {
                return $unit;
            }
        }

        if ($courseid > 1 && student_assessment_entitlement_helper::is_entitled($userid, $courseid)) {
            return self::unit_from_entitlement($userid, $courseid);
        }

        return self::unit_for_enrolled_programme_course($userid, $courseid);
    }

    /**
     * Build a pathway-shaped unit row from assessment entitlement (programme container, resit, etc.).
     *
     * @return array<string,mixed>|null
     */
    private static function unit_from_entitlement(int $userid, int $courseid): ?array {
        $entitlement = student_assessment_entitlement_helper::for_user($userid);
        $row = $entitlement['courses'][$courseid] ?? null;
        if (!$row) {
            return null;
        }
        return [
            'courseunitid' => 0,
            'code' => (string)($row['unitcode'] ?? ''),
            'name' => (string)($row['unitname'] ?? ''),
            'moodlecourseid' => $courseid,
        ];
    }

    /**
     * When curriculum delivery mapping is stale but the student is enrolled on a catalogue unit course.
     *
     * @return array<string,mixed>|null
     */
    private static function unit_for_enrolled_programme_course(int $userid, int $courseid): ?array {
        global $DB;

        if ($courseid <= 1) {
            return null;
        }
        $profile = student_profile_helper::get_by_userid($userid);
        $programmeid = (int)($profile['programmeid'] ?? 0);
        if ($programmeid <= 0) {
            return null;
        }

        try {
            $context = \context_course::instance($courseid);
        } catch (\Throwable $e) {
            return null;
        }
        if (!is_enrolled($context, $userid, '', true)) {
            return null;
        }

        $container = programme_container_helper::get_container_course($programmeid);
        if ($container && (int)$container->id === $courseid) {
            $programme = $DB->get_record('local_btiportal_programme', ['id' => $programmeid], 'code,name', IGNORE_MISSING);
            return [
                'courseunitid' => 0,
                'code' => $programme ? (string)$programme->code : '',
                'name' => $programme ? (string)$programme->name : format_string((string)$container->fullname),
                'moodlecourseid' => $courseid,
            ];
        }

        $unit = $DB->get_record_sql(
            "SELECT cu.id, cu.code, cu.name
               FROM {local_btiportal_course_unit} cu
              WHERE cu.courseid = ?
                AND cu.programmeid = ?
                AND cu.status <> 'archived'",
            [$courseid, $programmeid],
            IGNORE_MISSING
        );
        if (!$unit) {
            return null;
        }
        return [
            'courseunitid' => (int)$unit->id,
            'code' => (string)$unit->code,
            'name' => (string)$unit->name,
            'moodlecourseid' => $courseid,
        ];
    }

    private static function format_access_row(array $unit, string $code, int $enrolled, int $accessible, string $message): array {
        return [
            'courseunitid' => (int)($unit['courseunitid'] ?? $unit['id'] ?? 0),
            'code' => (string)($unit['code'] ?? ''),
            'name' => (string)($unit['name'] ?? ''),
            'moodlecourseid' => (int)($unit['moodlecourseid'] ?? 0),
            'enrolled' => $enrolled,
            'accessible' => $accessible,
            'accesscode' => $code,
            'accessmessage' => $message,
        ];
    }

    public static function item_structure_keys(): array {
        return [
            'courseunitid' => new \core_external\external_value(PARAM_INT, 'courseunitid'),
            'code' => new \core_external\external_value(PARAM_TEXT, 'code'),
            'name' => new \core_external\external_value(PARAM_TEXT, 'name'),
            'moodlecourseid' => new \core_external\external_value(PARAM_INT, 'moodlecourseid'),
            'enrolled' => new \core_external\external_value(PARAM_INT, 'enrolled'),
            'accessible' => new \core_external\external_value(PARAM_INT, 'accessible'),
            'accesscode' => new \core_external\external_value(PARAM_ALPHANUMEXT, 'accesscode'),
            'accessmessage' => new \core_external\external_value(PARAM_TEXT, 'accessmessage'),
        ];
    }

    public static function ensure_structure_keys(): array {
        return [
            'ok' => new \core_external\external_value(PARAM_INT, '1 when every mapped unit could be enrolled or reused'),
            'userid' => new \core_external\external_value(PARAM_INT, 'userid'),
            'moodleuserid' => new \core_external\external_value(PARAM_INT, 'moodleuserid'),
            'items' => new \core_external\external_multiple_structure(
                new \core_external\external_single_structure(self::item_structure_keys())
            ),
            'enrolled' => new \core_external\external_value(PARAM_INT, 'enrolled'),
            'reused' => new \core_external\external_value(PARAM_INT, 'reused'),
            'failed' => new \core_external\external_value(PARAM_INT, 'failed'),
            'count' => new \core_external\external_value(PARAM_INT, 'count'),
        ];
    }
}
