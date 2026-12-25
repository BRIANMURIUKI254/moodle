<?php
namespace local_btiportal;

defined('MOODLE_INTERNAL') || die();

/**
 * Registration + initial course fee checkout for admissions (CMS server token).
 */
class admissions_payment_helper {
    public const FEE_REGISTRATION = 'registration';
    public const FEE_COURSE = 'course';
    public const FEE_TUITION = 'tuition';

    public const ATTEMPT_TTL_SECONDS = 86400;

    /**
     * @return array{ok:bool,reference?:string,authorization_url?:string,access_code?:string,amount?:int,currency?:string,expires_at?:int,errors?:list}
     */
    public static function initialize_checkout(
        int $userid,
        string $applicationreference,
        int $programmeid,
        string $feetype,
        int $requestedcohortid = 0,
        int $requestedamount = 0
    ): array {
        global $DB;

        if (!fees_payment_helper::attempts_table_exists()) {
            return ['ok' => false, 'errors' => [['field' => '', 'message' => 'Payment module not installed']]];
        }
        if (!fees_payment_helper::online_payments_available()) {
            return ['ok' => false, 'errors' => [['field' => '', 'message' => 'Online payment is not configured']]];
        }

        $feetype = strtolower(trim($feetype));
        if (!in_array($feetype, [self::FEE_REGISTRATION, self::FEE_COURSE], true)) {
            return ['ok' => false, 'errors' => [['field' => 'fee_type', 'message' => 'fee_type must be registration or course']]];
        }

        $ref = trim($applicationreference);
        if ($ref === '') {
            return ['ok' => false, 'errors' => [['field' => 'application_reference', 'message' => 'Application reference is required']]];
        }
        if ($programmeid <= 0 || !$DB->record_exists('local_btiportal_programme', ['id' => $programmeid])) {
            return ['ok' => false, 'errors' => [['field' => 'programmeid', 'message' => 'Invalid programme']]];
        }
        if (!$DB->record_exists('user', ['id' => $userid, 'deleted' => 0])) {
            return ['ok' => false, 'errors' => [['field' => 'userid', 'message' => 'User not found']]];
        }

        $cohortrowid = programme_cohort_helper::resolve_row_id($programmeid, $requestedcohortid);
        if ($cohortrowid > 0 && !programme_cohort_helper::is_selectable($cohortrowid)) {
            return ['ok' => false, 'errors' => [['field' => 'requested_intake_id', 'message' => 'Intake is not open for selection']]];
        }
        $shortcourse = short_course_run_helper::is_short_programme($programmeid);
        if (programme_helper::delivery_model($programmeid) === 'unclassified') {
            return ['ok' => false, 'errors' => [['field' => 'duration', 'message' => 'This programme needs a duration before admissions payments can start']]];
        }
        if ($shortcourse && $cohortrowid <= 0) {
            return ['ok' => false, 'errors' => [['field' => 'requested_intake_id', 'message' => 'Select an open short-course intake before paying']]];
        }
        if ($shortcourse && !short_course_run_helper::get_for_intake($cohortrowid)) {
            return ['ok' => false, 'errors' => [['field' => 'requested_intake_id', 'message' => 'This short-course intake is not ready for admission payments yet']]];
        }

        admissions_application_helper::upsert_for_user($userid, $ref, $programmeid, $cohortrowid);

        $app = admissions_application_helper::get_by_reference($ref);
        if ($feetype === self::FEE_REGISTRATION && $app && (int)$app->registrationpaid === 1) {
            return ['ok' => false, 'errors' => [['field' => '', 'message' => 'Registration fee already paid for this application']]];
        }
        $shortcourse = $feetype === self::FEE_COURSE
            && short_course_run_helper::is_short_programme($programmeid);
        if ($feetype === self::FEE_COURSE && $app && (int)$app->coursepaid === 1 && !$shortcourse) {
            return ['ok' => false, 'errors' => [['field' => '', 'message' => 'Initial course fee already paid for this application']]];
        }
        if ($feetype === self::FEE_COURSE && $app && (int)$app->registrationpaid !== 1) {
            return ['ok' => false, 'errors' => [['field' => '', 'message' => 'Registration fee must be paid before initial course fee']]];
        }

        $reuse = self::find_reusable_pending_attempt($userid, $ref, $feetype);
        if ($reuse) {
            return self::resume_pending_attempt($reuse);
        }

        $resolved = programme_fees_helper::resolve_fee_amount($programmeid, $feetype, $cohortrowid);
        if ($shortcourse) {
            $run = $cohortrowid > 0 ? short_course_run_helper::get_for_intake($cohortrowid) : null;
            if (!$run) {
                return ['ok' => false, 'errors' => [['field' => 'requested_intake_id', 'message' => 'Short-course intake fee settings are not configured']]];
            }
            if ($feetype === self::FEE_COURSE && (int)$run['courseid'] <= 1) {
                return ['ok' => false, 'errors' => [['field' => 'requested_intake_id', 'message' => 'The short-course Moodle run must be created before taking the deposit']]];
            }
            $paid = short_course_run_helper::paid_for_application(
                $userid,
                $ref,
                $cohortrowid,
                (string)$run['currency']
            );
            $paid['paid'] += short_course_payment_helper::credit($userid, $cohortrowid, (string)$run['currency'])
                + short_course_payment_helper::online_credit($userid, $cohortrowid, (string)$run['currency']);
            $balance = max(0, (int)$run['totalfeeamount'] - (int)$paid['paid']);
            $depositdue = max(0, (int)$run['depositamount'] - (int)$paid['paid']);
            if ($balance <= 0) {
                return ['ok' => false, 'errors' => [['field' => 'amount', 'message' => 'Short-course fee is already paid in full']]];
            }
            $resolved['amount'] = $requestedamount > 0
                ? $requestedamount
                : ($depositdue > 0 ? $depositdue : $balance);
            $resolved['currency'] = (string)$run['currency'];
            if ($resolved['amount'] > $balance) {
                return ['ok' => false, 'errors' => [['field' => 'amount_minor', 'message' => 'Payment cannot exceed the remaining short-course balance']]];
            }
            if ($resolved['amount'] < $depositdue) {
                return ['ok' => false, 'errors' => [['field' => 'amount_minor', 'message' => 'The first short-course payment must cover the required deposit']]];
            }
        }
        if ((int)$resolved['amount'] <= 0) {
            return ['ok' => false, 'errors' => [['field' => 'amount', 'message' => 'No fee configured for this programme/cohort']]];
        }

        $user = $DB->get_record('user', ['id' => $userid], '*', MUST_EXIST);
        $reference = fees_payment_helper::make_reference($userid);
        $now = time();
        $expires = $now + self::ATTEMPT_TTL_SECONDS;

        $prepared = fees_fx_helper::prepare_paystack_minor((int)$resolved['amount'], (string)$resolved['currency']);
        if (empty($prepared['ok'])) {
            return ['ok' => false, 'errors' => [[
                'field' => 'currency',
                'message' => (string)($prepared['message'] ?? 'Could not prepare payment amount'),
            ]]];
        }

        $record = (object)[
            'reference' => $reference,
            'userid' => $userid,
            'programmeid' => $programmeid,
            'amount' => (int)$prepared['amount'],
            'currency' => (string)$prepared['currency'],
            'status' => fees_payment_helper::STATUS_PENDING,
            'paystackref' => '',
            'timecreated' => $now,
            'timemodified' => $now,
        ];
        if ($feetype === self::FEE_COURSE && $DB->get_manager()->field_exists(
            'local_btiportal_fees_payment_attempt', 'creditamount'
        )) {
            $record->creditamount = (int)$resolved['amount'];
            $record->creditcurrency = (string)$resolved['currency'];
        }
        if (fees_payment_helper::attempt_has_semester_fields()) {
            $record->academicyearid = 0;
            $record->semesterid = 0;
        }
        if (self::attempt_has_admissions_fields()) {
            $record->feetype = $feetype;
            $record->applicationreference = $ref;
            $record->cohortid = $cohortrowid;
            $record->expiretime = $expires;
        }
        $DB->insert_record('local_btiportal_fees_payment_attempt', $record);

        $init = paystack_client::initialize_transaction(
            (string)$user->email,
            (int)$prepared['amount'],
            (string)$prepared['currency'],
            $reference,
            self::checkout_return_url($reference),
            [
                'userid' => $userid,
                'programmeid' => $programmeid,
                'fee_type' => $feetype,
                'application_reference' => $ref,
                'cohort_row_id' => $cohortrowid,
            ]
        );

        if (!$init['ok']) {
            fees_payment_helper::mark_attempt_public($reference, fees_payment_helper::STATUS_FAILED);
            return ['ok' => false, 'errors' => [['field' => '', 'message' => $init['message'] ?? 'Paystack initialize failed']]];
        }

        $data = $init['data'] ?? [];
        $authorizationurl = (string)($data['authorization_url'] ?? '');
        if ($authorizationurl === '') {
            fees_payment_helper::mark_attempt_public($reference, fees_payment_helper::STATUS_FAILED);
            return ['ok' => false, 'errors' => [['field' => '', 'message' => 'Paystack did not return a checkout URL']]];
        }
        if (self::attempt_has_authorization_url()) {
            $DB->set_field('local_btiportal_fees_payment_attempt', 'authorizationurl', $authorizationurl, ['reference' => $reference]);
        }
        $out = [
            'ok' => true,
            'reference' => $reference,
            'payment_reference' => $reference,
            'authorization_url' => $authorizationurl,
            'access_code' => (string)($data['access_code'] ?? ''),
            'amount' => (int)$prepared['amount'],
            'currency' => (string)$prepared['currency'],
            'expires_at' => gmdate('c', $expires),
        ];
        $public = paystack_client::public_key();
        if ($public !== '') {
            $out['paystack_public_key'] = $public;
        }
        return $out;
    }

    /** Paystack return URL after checkout — default website application status page. */
    public static function checkout_return_url(string $reference): string {
        $base = trim((string)get_config('local_btiportal', 'admissions_checkout_return_url'));
        if ($base === '') {
            $base = 'https://bti.ac.ke/apply/status';
        }
        $base = rtrim($base, '/');
        $separator = (strpos($base, '?') !== false) ? '&' : '?';
        return $base . $separator . 'reference=' . rawurlencode($reference);
    }

    public static function attempt_has_admissions_fields(): bool {
        global $DB;
        if (!fees_payment_helper::attempts_table_exists()) {
            return false;
        }
        return $DB->get_manager()->field_exists('local_btiportal_fees_payment_attempt', 'feetype');
    }

    private static function attempt_has_authorization_url(): bool {
        global $DB;
        if (!fees_payment_helper::attempts_table_exists()) {
            return false;
        }
        return $DB->get_manager()->field_exists(
            'local_btiportal_fees_payment_attempt',
            'authorizationurl'
        );
    }

    private static function find_reusable_pending_attempt(int $userid, string $applicationreference, string $feetype): ?\stdClass {
        global $DB;
        if (!self::attempt_has_admissions_fields()) {
            return null;
        }
        $now = time();
        $rows = $DB->get_records_select(
            'local_btiportal_fees_payment_attempt',
            "userid = :userid AND applicationreference = :ref AND feetype = :ft AND status = :pending
                AND (expiretime = 0 OR expiretime > :now)",
            [
                'userid' => $userid,
                'ref' => $applicationreference,
                'ft' => $feetype,
                'pending' => fees_payment_helper::STATUS_PENDING,
                'now' => $now,
            ],
            'timemodified DESC',
            '*',
            0,
            1
        );
        return $rows ? reset($rows) : null;
    }

    private static function resume_pending_attempt(\stdClass $attempt): array {
        $authorizationurl = trim((string)($attempt->authorizationurl ?? ''));
        if ($authorizationurl === '') {
            return ['ok' => false, 'errors' => [[
                'field' => '',
                'message' => 'This checkout session cannot be resumed. Wait for it to expire, then start a new checkout.',
            ]]];
        }

        $expires = (int)($attempt->expiretime ?? 0);
        return [
            'ok' => true,
            'reference' => (string)$attempt->reference,
            'payment_reference' => (string)$attempt->reference,
            'authorization_url' => $authorizationurl,
            'access_code' => '',
            'amount' => (int)$attempt->amount,
            'currency' => (string)$attempt->currency,
            'expires_at' => $expires > 0 ? gmdate('c', $expires) : '',
            'reused' => true,
        ];
    }

    /**
     * Complete admissions payment attempt (registration or course) — idempotent.
     *
     * @return array{ok:bool,accepted?:bool,already?:bool,errors?:list}
     */
    public static function complete_success(\stdClass $attempt, string $gatewayreference): array {
        $feetype = strtolower(trim((string)($attempt->feetype ?? '')));
        $appref = trim((string)($attempt->applicationreference ?? ''));
        $userid = (int)$attempt->userid;
        $source = student_fees_helper::SOURCE_PAYSTACK;

        if ($feetype === self::FEE_REGISTRATION) {
            $mark = admissions_application_helper::mark_registration_paid($appref);
            if (empty($mark['ok'])) {
                return ['ok' => false, 'errors' => [['field' => '', 'message' => 'Admissions application not found']]];
            }

            admissions_fees_callback_helper::notify_admissions_event(
                self::FEE_REGISTRATION,
                $appref,
                $userid,
                $source,
                $gatewayreference
            );
            return ['ok' => true, 'accepted' => true, 'already' => empty($mark['newly_paid'])];
        }

        if ($feetype === self::FEE_COURSE) {
            $reg = admissions_application_helper::get_by_reference($appref);
            if (!$reg || (int)$reg->registrationpaid !== 1) {
                return ['ok' => false, 'errors' => [['field' => '', 'message' => 'Registration fee not recorded']]];
            }

            $cohortid = (int)($attempt->cohortid ?? $reg->assignedcohortid ?? $reg->requestedcohortid ?? 0);
            $shortcourse = short_course_run_helper::is_short_programme((int)$attempt->programmeid);
            if ($shortcourse) {
                $run = short_course_run_helper::get_for_intake($cohortid);
                if (!$run) {
                    return ['ok' => false, 'errors' => [['field' => 'intake_id', 'message' => 'Short-course intake fee settings are missing']]];
                }
                $paid = short_course_run_helper::paid_for_application(
                    $userid,
                    $appref,
                    $cohortid,
                    (string)$run['currency']
                );
                $paid['paid'] += short_course_payment_helper::credit($userid, $cohortid, (string)$run['currency'])
                    + short_course_payment_helper::online_credit($userid, $cohortid, (string)$run['currency']);
                $paymentamount = max(0, (int)$attempt->amount);
                $attemptcurrency = strtoupper(trim((string)($attempt->currency ?: $run['currency'])));
                if ($paymentamount > 0 && $attemptcurrency !== strtoupper((string)$run['currency'])) {
                    $presented = fees_fx_helper::present_minor($paymentamount, $attemptcurrency);
                    if (empty($presented['ok'])) {
                        return ['ok' => false, 'errors' => [['field' => 'currency', 'message' => 'Could not convert verified payment to the intake currency']]];
                    }
                    $paymentamount = (int)$presented['amount'];
                }
                if ((int)$paid['paid'] + $paymentamount >= (int)$run['depositamount']) {
                    $mark = admissions_application_helper::mark_course_paid($appref);
                } else {
                    $mark = ['ok' => true, 'newly_paid' => false];
                }
            } else {
                $mark = admissions_application_helper::mark_course_paid($appref);
            }

            if (empty($mark['ok'])) {
                return ['ok' => false, 'errors' => [['field' => '', 'message' => 'Admissions application not found']]];
            }
            if (!empty($mark['newly_paid'])) {
                admissions_fees_callback_helper::notify_admissions_event(
                    self::FEE_COURSE,
                    $appref,
                    $userid,
                    $source,
                    $gatewayreference
                );
            }
            return ['ok' => true, 'accepted' => true, 'already' => empty($mark['newly_paid'])];
        }

        return ['ok' => false, 'errors' => [['field' => 'feetype', 'message' => 'Unknown admissions fee type']]];
    }
}
