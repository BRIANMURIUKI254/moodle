<?php
namespace local_btiportal;

defined('MOODLE_INTERNAL') || die();

/**
 * Intake assignment and learning-access enablement (separate from admissions fee webhooks).
 */
class admissions_enrolment_helper {
    /**
     * @return array{ok:bool, cohortid?:int, moodlecohortid?:int, errors?:list}
     */
    public static function assign_user_to_cohort(int $userid, int $cohortrowid, string $applicationreference): array {
        global $DB, $CFG;

        $cohort = programme_cohort_helper::get($cohortrowid);
        if (!$cohort) {
            return ['ok' => false, 'errors' => [['field' => 'cohortid', 'message' => 'Cohort not found']]];
        }
        if ((int)$cohort['programmeid'] <= 0) {
            return ['ok' => false, 'errors' => [['field' => 'cohortid', 'message' => 'Invalid cohort programme']]];
        }

        $link = programme_cohort_helper::ensure_moodle_cohort_linked($cohortrowid);
        if (empty($link['ok'])) {
            return ['ok' => false, 'errors' => $link['errors'] ?? []];
        }
        $moodlecohortid = (int)($link['moodlecohortid'] ?? 0);
        if ($moodlecohortid <= 0) {
            return ['ok' => false, 'errors' => [['field' => 'moodlecohortid', 'message' => 'Moodle cohort is required for intake assignment']]];
        }
        require_once($CFG->dirroot . '/cohort/lib.php');
        if (!cohort_is_member($moodlecohortid, $userid)) {
            cohort_add_member($moodlecohortid, $userid);
        }
        $cohort['moodlecohortid'] = $moodlecohortid;

        $profile = student_profile_helper::get_by_userid($userid);
        if ($profile) {
            $update = student_intake_helper::merge_intake_into_placement([
                'userid' => $userid,
                'programmeid' => (int)$cohort['programmeid'],
                'academicyearid' => (int)$cohort['academicyearid'],
                'semesterid' => (int)$cohort['semesterid'],
            ], $cohortrowid);
            student_profile_helper::update((int)$profile['id'], $update, 0);
        }

        if (trim($applicationreference) !== '') {
            admissions_application_helper::set_assigned_cohort($applicationreference, $cohortrowid);
        }

        return [
            'ok' => true,
            'cohortid' => $cohortrowid,
            'moodlecohortid' => $moodlecohortid,
            'cohort' => $cohort,
        ];
    }

    /**
     * After admission approval + verified initial course fee: assign intake, enable learning access, notify CMS.
     * Does not run on Paystack course-fee confirmation alone.
     *
     * @return array{ok:bool,intakeId?:int,newly_finalized?:bool,errors?:list}
     */
    public static function finalize_intake_for_application(
        string $applicationreference,
        int $intakeid = 0,
        string $accesssource = 'cms'
    ): array {
        $ref = trim($applicationreference);
        if ($ref === '') {
            return ['ok' => false, 'errors' => [['field' => 'application_reference', 'message' => 'Application reference is required']]];
        }

        $app = admissions_application_helper::get_by_reference($ref);
        if (!$app) {
            return ['ok' => false, 'errors' => [['field' => 'application_reference', 'message' => 'Application not found']]];
        }
        if ((int)$app->registrationpaid !== 1) {
            return ['ok' => false, 'errors' => [['field' => '', 'message' => 'Registration fee not paid']]];
        }
        $userid = (int)$app->userid;
        $programmeid = (int)$app->programmeid;
        if ($intakeid <= 0) {
            $intakeid = (int)$app->assignedcohortid;
        }
        if ($intakeid <= 0) {
            $intakeid = (int)$app->requestedcohortid;
        }
        $intakeid = programme_cohort_helper::resolve_row_id($programmeid, $intakeid);
        if ($intakeid <= 0) {
            return ['ok' => false, 'errors' => [['field' => 'intake_id', 'message' => 'Intake is required']]];
        }

        $shortcourse = short_course_run_helper::is_short_programme($programmeid);
        $shortrun = $shortcourse ? short_course_run_helper::get_for_intake($intakeid) : null;
        if ($shortcourse) {
            if (!$shortrun) {
                return ['ok' => false, 'errors' => [['field' => 'intake_id', 'message' => 'Short-course intake fee settings are missing']]];
            }
            $payments = short_course_run_helper::paid_for_application(
                $userid,
                $ref,
                $intakeid,
                (string)$shortrun['currency']
            );
            if ((int)$payments['paid'] < (int)$shortrun['depositamount']) {
                return ['ok' => false, 'errors' => [['field' => '', 'message' => 'The required short-course deposit has not been confirmed']]];
            }
            if ((int)$shortrun['courseid'] <= 1) {
                return ['ok' => false, 'errors' => [['field' => 'intake_id', 'message' => 'This short-course intake does not have a Moodle course run yet']]];
            }
        } else if ((int)$app->coursepaid !== 1) {
            return ['ok' => false, 'errors' => [['field' => '', 'message' => 'Initial course fee not paid']]];
        }

        $cohort = programme_cohort_helper::get($intakeid);
        if (!$cohort || (int)$cohort['programmeid'] !== $programmeid) {
            return ['ok' => false, 'errors' => [['field' => 'intake_id', 'message' => 'Invalid intake for programme']]];
        }

        $assign = self::assign_user_to_cohort($userid, $intakeid, $ref);
        if (!$assign['ok']) {
            return $assign;
        }

        if ($shortcourse) {
            $enrolment = enrolment_transition_helper::ensure_student_enrolment($userid, (int)$shortrun['courseid']);
            if (empty($enrolment['ok'])) {
                return ['ok' => false, 'errors' => [['field' => 'courseid', 'message' => (string)($enrolment['message'] ?? 'Could not enrol student in the short-course run')]]];
            }
        } else {
            self::complete_learning_access(
                $userid,
                $programmeid,
                (int)$cohort['academicyearid'],
                (int)$cohort['semesterid'],
                $accesssource,
                'intake:' . $intakeid
            );
            student_course_access_helper::ensure_pathway_enrolments($userid);
            intake_course_access_helper::sync_for_student($userid);
        }

        $finalmark = admissions_application_helper::mark_intake_finalized($ref, $intakeid);
        $newly = !empty($finalmark['newly_finalized']);
        if ($newly) {
            admissions_fees_callback_helper::notify_cohort_assigned(
                $ref,
                $userid,
                $assign['cohort'] ?? $cohort
            );
        }

        return [
            'ok' => true,
            'intakeId' => $intakeid,
            'newly_finalized' => $newly ? 1 : 0,
            'access_ready' => 1,
        ];
    }

    /**
     * Semester tuition gate + programme container enrol (portal learning access). Admissions-only.
     */
    public static function complete_learning_access(
        int $userid,
        int $programmeid,
        int $academicyearid,
        int $semesterid,
        string $source,
        string $paymentreference
    ): array {
        // Retain the intake marker used by the existing learning-access workflow.
        // Semester billing treats this marker as an admission event, not settlement.
        if ($programmeid > 0 && $academicyearid > 0 && $semesterid > 0) {
            student_semester_fees_helper::mark_semester_paid(
                $userid, $programmeid, $academicyearid, $semesterid, $source, $paymentreference, 0
            );
        }
        $enrol = student_fees_helper::enrol_programme_container_public($userid);

        return [
            'enrolled' => (int)($enrol['enrolled'] ?? 0),
            'reused' => (int)($enrol['reused'] ?? 0),
        ];
    }

    /** @deprecated Use complete_learning_access() */
    public static function complete_course_fee_access(
        int $userid,
        int $programmeid,
        int $academicyearid,
        int $semesterid,
        string $source,
        string $paymentreference
    ): array {
        return self::complete_learning_access($userid, $programmeid, $academicyearid, $semesterid, $source, $paymentreference);
    }
}
