<?php
namespace local_btiportal;

defined('MOODLE_INTERNAL') || die();

/**
 * Lightweight student portal context for dashboard hero + fees gate (no pathway enrol side effects).
 */
class student_context_helper {
    /**
     * @return array{profile:array,fees:array,access:array}
     */
    public static function get_for_user(int $userid): array {
        global $DB;

        $user = $DB->get_record('user', ['id' => $userid, 'deleted' => 0], '*', IGNORE_MISSING);
        $raw = student_profile_helper::get_by_userid($userid);
        $profile = self::build_profile_payload($user, $raw);
        $semesterfees = student_semester_fees_helper::current_semester_status($userid);
        $sempresent = fees_fx_helper::present_minor(
            (int) $semesterfees['amount'],
            (string) $semesterfees['currency']
        );
        if (!empty($sempresent['ok'])) {
            $semesterfees['amount'] = (int) $sempresent['amount'];
            $semesterfees['currency'] = (string) $sempresent['currency'];
        }
        $fees = [
            'status' => $semesterfees['status'],
            'paid_at' => (int)$semesterfees['paid_at'],
            'source' => '',
            'reference' => '',
        ];
        $paidmeta = student_fees_helper::get_amount_paid_minor($userid);
        $allowed = fees_gate_helper::access_allowed($userid);
        $reason = null;
        if (fees_gate_helper::is_enabled()
            && fees_gate_helper::is_subject_to_gate($userid)
            && !student_fees_helper::is_paid($userid)) {
            $reason = 'FEES_UNPAID';
        }

        $registrationfee = admissions_application_helper::get_registration_fee_summary_for_user($userid);
        $initialcoursefee = ['amount' => 0, 'currency' => 'KES'];
        $feeprogrammeid = fees_payment_helper::resolve_student_programme_id($userid);
        $application = admissions_application_helper::get_for_user($userid, $feeprogrammeid);
        if (!$application) {
            $application = admissions_application_helper::get_for_user($userid);
        }
        if ($feeprogrammeid <= 0 && $application) {
            $feeprogrammeid = (int)$application->programmeid;
        }
        $feeintakeid = (int)($application->assignedcohortid ?? 0);
        if ($feeintakeid <= 0) {
            $feeintakeid = (int)($application->requestedcohortid ?? 0);
        }
        if ($feeprogrammeid > 0) {
            $initialcoursefee = programme_fees_helper::resolve_fee_amount(
                $feeprogrammeid,
                admissions_payment_helper::FEE_COURSE,
                $feeintakeid
            );
        }
        $coursepaid = 0;
        $coursecurrency = (string)($initialcoursefee['currency'] ?: 'KES');
        $courseattempt = null;
        if ($application && fees_payment_helper::attempts_table_exists()
            && admissions_payment_helper::attempt_has_admissions_fields()) {
            $params = [
                'userid' => $userid,
                'ref' => (string)$application->applicationreference,
                'ft' => admissions_payment_helper::FEE_COURSE,
                'success' => fees_payment_helper::STATUS_SUCCESS,
            ];
            $courseattempts = $DB->get_records_select(
                'local_btiportal_fees_payment_attempt',
                'userid = :userid AND applicationreference = :ref AND feetype = :ft AND status = :success',
                $params,
                'timemodified ASC',
                'id, amount, currency'
            );
            foreach ($courseattempts as $attempt) {
                $coursepaid += max(0, (int)$attempt->amount);
                $coursecurrency = strtoupper(trim((string)($attempt->currency ?: $coursecurrency)));
                $courseattempt = $attempt;
            }
        }
        $courseamount = max(0, (int)$initialcoursefee['amount']);
        if ($coursepaid > 0 && $coursecurrency !== (string)$initialcoursefee['currency']) {
            $presented = fees_fx_helper::present_minor($courseamount, (string)$initialcoursefee['currency']);
            if (!empty($presented['ok'])) {
                $courseamount = (int)$presented['amount'];
            }
        }
        $coursepaidflag = $application && (int)($application->coursepaid ?? 0) === 1;
        $courseispaid = $coursepaidflag || ($courseamount > 0 && $coursepaid >= $courseamount);

        $hasprofile = $raw && (int)($raw['id'] ?? 0) > 0;

        $context = [
            'has_academic_profile' => $hasprofile,
            'profile' => $profile,
            'fees' => [
                'status' => $fees['status'],
                'paid_at' => $fees['paid_at'] > 0 ? $fees['paid_at'] : null,
                'amount' => $semesterfees['amount'] > 0 ? $semesterfees['amount'] : null,
                'currency' => $semesterfees['amount'] > 0 ? $semesterfees['currency'] : null,
                'due_at' => $semesterfees['due_at'] > 0 ? $semesterfees['due_at'] : null,
                'amount_paid' => (int)$paidmeta['amount_paid'],
                'amount_paid_currency' => (string)$paidmeta['currency'],
                'semester_name' => $profile['semester'] ?? null,
                'published' => !empty($semesterfees['published']),
            ],
            'registration_fee' => [
                'paid' => !empty($registrationfee['paid']),
                'paid_at' => !empty($registrationfee['paid_at']) ? (int)$registrationfee['paid_at'] : null,
                'amount_paid' => max(0, (int)$registrationfee['amount_paid']),
                'currency' => (string)($registrationfee['currency'] ?: 'KES'),
            ],
            'initial_course_fee' => [
                'amount' => $courseamount,
                'paid_amount' => $coursepaid,
                'balance' => $courseispaid ? 0 : max(0, $courseamount - $coursepaid),
                'paid' => $courseispaid,
                'currency' => $coursecurrency,
                'paid_at' => $courseattempt ? (int)$courseattempt->timemodified : null,
            ],
            'access' => [
                'allowed' => $allowed ? true : false,
                'reason' => $reason,
            ],
        ];

        try {
            $intake = intake_display_helper::for_user($userid);
            if (is_array($intake)) {
                $context['intake'] = $intake;
            }
        } catch (\Throwable $e) {
            debugging($e->getMessage());
        }

        return $context;
    }

    /**
     * @param \stdClass|null $user
     * @param array|null $raw profile row
     */
    private static function build_profile_payload(?\stdClass $user, ?array $raw): array {
        $admissionno = $user && trim((string)($user->idnumber ?? '')) !== ''
            ? trim((string)$user->idnumber)
            : null;

        if (!$raw || (int)($raw['id'] ?? 0) <= 0) {
            return [
                'admission_no' => $admissionno,
                'programme' => null,
                'school' => null,
                'department' => null,
                'year_of_study' => null,
                'academic_year' => null,
                'semester' => null,
                'advisor' => null,
                'admission_status' => null,
                'academic_status' => null,
            ];
        }

        $forlabels = $raw;
        $cohortid = student_intake_helper::resolve_programme_cohort_id((int)($raw['userid'] ?? 0), $raw);
        if ($cohortid > 0) {
            $forlabels = student_intake_helper::merge_intake_into_placement($forlabels, $cohortid);
        }
        $enriched = student_portal_helper::enrich_profile($forlabels);
        $period = academic_period_resolver::for_student((int)($raw['userid'] ?? 0));
        $year = !empty($period['ready'])
            ? (string)(int)$period['yearofstudy']
            : 'Schedule not set';

        $advisor = null;
        $advisorid = (int)($enriched['advisoruserid'] ?? 0);
        if ($advisorid > 0) {
            $advisoruser = \core_user::get_user($advisorid, '*', MUST_EXIST);
            $advisor = fullname($advisoruser);
        }

        $admissionstatus = trim((string)($raw['admissionstatus'] ?? ''));
        $academicstatus = trim((string)($raw['academicstatus'] ?? ''));

        return [
            'admission_no' => $admissionno,
            'programme' => self::null_if_empty($enriched['programmename'] ?? $enriched['programmecode'] ?? ''),
            'school' => self::null_if_empty($enriched['schoolname'] ?? $enriched['schoolcode'] ?? ''),
            'department' => self::null_if_empty($enriched['departmentname'] ?? $enriched['departmentcode'] ?? ''),
            'year_of_study' => $year,
            'academic_year' => !empty($period['ready'])
                ? self::null_if_empty((string)$period['academicyearname'])
                : 'Schedule not set',
            'semester' => !empty($period['ready'])
                ? self::null_if_empty((string)$period['semestername'])
                : 'Schedule not set',
            'advisor' => $advisor,
            'admission_status' => $admissionstatus !== '' ? $admissionstatus : null,
            'academic_status' => $academicstatus !== '' ? $academicstatus : null,
        ];
    }

    private static function null_if_empty(string $value): ?string {
        $v = trim($value);
        return $v === '' ? null : $v;
    }
}
