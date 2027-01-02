<?php
namespace local_btiportal;

defined('MOODLE_INTERNAL') || die();

/** The one rule for graduating and for getting a certificate: every fee of the student's intake is paid in full. */
class fee_clearance_helper {
    /** Fees still owed by a student, or an empty list. Without an intake there is nothing to measure against. */
    public static function owed(int $userid): array {
        $profile = student_profile_helper::get_by_userid($userid);
        return $profile && !empty($profile['programmeid']) && !empty($profile['programmecohortid'])
            ? self::issues($userid, $profile) : [];
    }

    /** Stop a student from getting or opening a certificate while any fee is owed. */
    public static function require_paid(int $userid): void {
        if ($owed = self::owed($userid)) {
            throw new \moodle_exception('certificatefeesdue', 'local_btiportal', '', implode(' ', $owed));
        }
    }

    /**
     * Fees still owed, as plain sentences. An empty list means everything is paid.
     *
     * @param array $profile student_profile_helper record with a programme and an assigned intake
     * @return list<string>
     */
    public static function issues(int $userid, array $profile): array {
        global $DB;
        $programmeid = (int)$profile['programmeid'];
        $intakeid = (int)$profile['programmecohortid'];
        $issues = [];

        $app = admissions_application_helper::get_for_user($userid, $programmeid);
        $due = programme_fees_helper::resolve_fee_amount($programmeid, admissions_payment_helper::FEE_REGISTRATION,
            $app ? (int)($app->assignedcohortid ?: $app->requestedcohortid) : $intakeid);
        if ((int)$due['amount'] > 0 && (!$app || (int)$app->registrationpaid !== 1)) {
            $issues[] = 'The registration fee is not paid.';
        }

        if (short_course_run_helper::is_short_programme($programmeid)) {
            if (!short_course_run_helper::get_for_intake($intakeid)) {
                $issues[] = 'The short-course intake has no saved fee.';
                return $issues;
            }
            try {
                $fees = short_course_payment_helper::summary($userid, $intakeid);
                if ((int)$fees['amount'] <= 0 || (int)$fees['balance'] > 0) {
                    $issues[] = 'The short-course balance is not fully paid.';
                }
            } catch (\DomainException $e) {
                $issues[] = 'The short-course payments need a finance review first.';
            }
            return $issues;
        }

        $billmap = [];
        foreach (student_semester_fees_helper::list_bills_for_user($userid)['items'] as $bill) {
            $billmap[$bill['academicyearid'] . ':' . $bill['semesterid']] = $bill;
        }
        $periods = $DB->get_records('local_btiportal_intake_period', ['programmecohortid' => $intakeid]);
        if (!$periods) {
            $issues[] = 'Intake semester schedule is missing. Finance must confirm clearance.';
        }
        foreach ($periods as $period) {
            $bill = $billmap[$period->academicyearid . ':' . $period->semesterid] ?? null;
            if (!$bill || $bill['status'] !== 'Paid') {
                $issues[] = 'Finance clearance is missing for study year ' . $period->yearofstudy
                    . ', semester ' . $period->semestersequence . '.';
            }
        }
        return $issues;
    }
}
