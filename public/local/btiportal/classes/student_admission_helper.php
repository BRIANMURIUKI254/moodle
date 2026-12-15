<?php
namespace local_btiportal;

defined('MOODLE_INTERNAL') || die();

/**
 * Admission = attaching an academic placement to a Moodle user that already exists.
 *
 * This helper never creates, updates or deletes Moodle user accounts. The portal
 * owns account creation; here we only write the academic profile.
 */
class student_admission_helper {
    /**
     * Called after the portal has created the Moodle user.
     *
     * @param int $userid Existing Moodle user id.
     * @param array $placement programmeid, curriculumid and optional org/calendar ids.
     * @return array{ok:bool,record?:array,errors?:list<array{field:string,message:string}>}
     */
    public static function create_profile_for_user(int $userid, array $placement, int $actorid = 0): array {
        global $DB;

        if ($userid <= 0 || !$DB->record_exists('user', ['id' => $userid, 'deleted' => 0])) {
            return ['ok' => false, 'errors' => [['field' => 'userid', 'message' => 'Moodle user not found']]];
        }
        if ($DB->record_exists('local_btiportal_student_profile', ['userid' => $userid])) {
            return ['ok' => false, 'errors' => [[
                'field' => 'userid',
                'message' => 'This user already has a student academic profile',
            ]]];
        }

        $placement['userid'] = $userid;
        if (empty($placement['admissiondate'])) {
            $placement['admissiondate'] = time();
        }
        if (!empty($placement['programmecohortid'])) {
            $placement = student_intake_helper::merge_intake_into_placement($placement, (int)$placement['programmecohortid']);
        }
        $placement = self::infer_org_placement($placement);

        $transaction = $DB->start_delegated_transaction();
        try {
            $result = student_profile_helper::create($placement, $actorid);
            $transaction->allow_commit();
        } catch (\Throwable $e) {
            $transaction->rollback($e);
            return ['ok' => false, 'errors' => [['field' => '', 'message' => $e->getMessage()]]];
        }

        return self::after_admission($userid, $result);
    }

    /**
     * Idempotent entry point: creates the profile, or updates the placement when one exists.
     *
     * @return array{ok:bool,record?:array,errors?:list}
     */
    public static function admit_student(int $userid, array $placement, int $actorid = 0): array {
        global $DB;

        if ($userid <= 0 || !$DB->record_exists('user', ['id' => $userid, 'deleted' => 0])) {
            return ['ok' => false, 'errors' => [['field' => 'userid', 'message' => 'Moodle user not found']]];
        }

        $existing = $DB->get_record('local_btiportal_student_profile', ['userid' => $userid]);
        if (!$existing) {
            return self::create_profile_for_user($userid, $placement, $actorid);
        }

        $placement['userid'] = $userid;
        if (!empty($placement['programmecohortid'])) {
            $placement = student_intake_helper::merge_intake_into_placement($placement, (int)$placement['programmecohortid']);
        }
        $placement = self::infer_org_placement($placement);
        $result = student_profile_helper::update((int)$existing->id, $placement, $actorid);
        return self::after_admission($userid, $result);
    }

    /**
     * @param array{ok:bool,record?:array,errors?:list} $result
     * @return array{ok:bool,record?:array,errors?:list}
     */
    private static function after_admission(int $userid, array $result): array {
        if (empty($result['ok']) || empty($result['record'])) {
            return $result;
        }
        student_delivery_plan_helper::persist_profile_placement_gaps($userid);
        $record = $result['record'];
        $warnings = programme_container_helper::readiness_warnings(
            (int)($record['programmeid'] ?? 0),
            (int)($record['curriculumid'] ?? 0)
        );
        $record['setupwarning'] = $warnings ? implode(' | ', array_column($warnings, 'message')) : '';
        $record['enrolmentenrolled'] = 0;
        student_fees_helper::ensure_unpaid_row($userid, 0);
        if ((int)($record['programmecohortid'] ?? 0) > 0) {
            intake_course_access_helper::sync_for_student($userid);
        }
        $result['record'] = $record;
        $result['warnings'] = $warnings;
        return $result;
    }

    /**
     * Fill school/department from the programme's department when the caller left them empty.
     */
    /** Public entry for CMS upsert (same rules as admit). */
    public static function infer_org_placement_public(array $placement): array {
        return self::infer_org_placement($placement);
    }

    private static function infer_org_placement(array $placement): array {
        global $DB;

        $programmeid = (int)($placement['programmeid'] ?? 0);
        if ($programmeid <= 0) {
            return $placement;
        }
        $programme = $DB->get_record('local_btiportal_programme', ['id' => $programmeid]);
        if (!$programme) {
            return $placement;
        }

        $departmentid = (int)($placement['departmentid'] ?? 0);
        if ($departmentid <= 0 && (int)$programme->departmentid > 0) {
            $departmentid = (int)$programme->departmentid;
            $placement['departmentid'] = $departmentid;
        }
        if ((int)($placement['schoolid'] ?? 0) <= 0 && $departmentid > 0) {
            $department = $DB->get_record('local_btiportal_department', ['id' => $departmentid]);
            if ($department) {
                $placement['schoolid'] = (int)$department->schoolid;
            }
        }

        return $placement;
    }
}
