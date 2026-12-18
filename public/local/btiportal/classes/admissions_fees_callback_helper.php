<?php
namespace local_btiportal;

defined('MOODLE_INTERNAL') || die();

/**
 * Notify Admissions CMS on fee events (signed POST callback).
 */
class admissions_fees_callback_helper {
    public static function callback_url(): string {
        $url = trim((string) get_config('local_btiportal', 'admissions_fees_callback_url'));
        if ($url !== '') {
            return $url;
        }
        $env = getenv('BTI_ADMISSIONS_FEES_CALLBACK_URL');
        if ($env !== false && trim($env) !== '') {
            return trim($env);
        }
        $env2 = getenv('LMS_FEES_CALLBACK_URL');
        if ($env2 !== false && trim($env2) !== '') {
            return trim($env2);
        }
        return admissions_callback_defaults::FEES_CALLBACK_URL;
    }

    public static function callback_secret(): string {
        $secret = trim((string) get_config('local_btiportal', 'admissions_fees_callback_secret'));
        if ($secret === '') {
            $env = getenv('BTI_ADMISSIONS_FEES_CALLBACK_SECRET');
            if ($env !== false && trim($env) !== '') {
                $secret = trim($env);
            }
        }
        if ($secret === '') {
            $env2 = getenv('LMS_FEES_CALLBACK_SECRET');
            if ($env2 !== false && trim($env2) !== '') {
                $secret = trim($env2);
            }
        }
        if ($secret === '') {
            $secret = admissions_callback_defaults::FEES_CALLBACK_SECRET;
        }
        return $secret;
    }

    /**
     * Legacy tuition-paid callback (portal semester / set_fees_paid).
     *
     * @param string $source Moodle fees source: paystack, manual, migration
     */
    public static function notify_fees_paid(int $userid, string $source, string $reference = ''): void {
        global $DB;

        $url = self::callback_url();
        if ($url === '') {
            return;
        }

        $user = $DB->get_record('user', ['id' => $userid, 'deleted' => 0], 'id, username, email, idnumber', IGNORE_MISSING);
        if (!$user) {
            return;
        }

        $admissionreference = self::resolve_application_reference($userid, $reference);

        $cmssource = strtolower(trim($source)) === student_fees_helper::SOURCE_PAYSTACK ? 'paystack' : 'manual';

        $payload = [
            'feeType' => 'tuition',
            'reference' => $admissionreference,
            'userid' => $userid,
            'email' => trim((string) $user->email),
            'admissionReference' => $admissionreference,
            'source' => $cmssource,
            'paidAt' => gmdate('Y-m-d\TH:i:s.000\Z', time()),
        ];
        if (trim($reference) !== '') {
            $payload['paymentReference'] = trim($reference);
        }

        self::post_json($url, $payload, $userid);
    }

    public static function notify_admissions_event(
        string $feetype,
        string $applicationreference,
        int $userid,
        string $source,
        string $paymentreference
    ): void {
        $url = self::callback_url();
        if ($url === '') {
            return;
        }

        $cmssource = strtolower(trim($source)) === student_fees_helper::SOURCE_PAYSTACK ? 'paystack' : 'manual';
        if (stripos($paymentreference, 'mpesa') !== false) {
            $cmssource = 'mpesa';
        }

        global $DB;
        $email = '';
        $user = $DB->get_record('user', ['id' => $userid, 'deleted' => 0], 'email', IGNORE_MISSING);
        if ($user) {
            $email = trim((string)$user->email);
        }

        $appref = trim($applicationreference);
        $payload = [
            'feeType' => $feetype,
            'reference' => $appref,
            'admissionReference' => $appref,
            'userid' => $userid,
            'email' => $email,
            'paidAt' => gmdate('Y-m-d\TH:i:s.000\Z', time()),
            'source' => $cmssource,
            'paymentReference' => trim($paymentreference),
        ];

        $app = admissions_application_helper::get_by_reference($applicationreference);
        if ($app && (int)$app->requestedcohortid > 0) {
            $payload['intakeId'] = (int)$app->requestedcohortid;
        }

        $table = 'local_btiportal_fees_payment_attempt';
        $hasretryfields = $DB->get_manager()->field_exists($table, 'admissionscallbackstatus');
        $attempt = null;
        if ($hasretryfields && trim($paymentreference) !== '') {
            $attempt = $DB->get_record(
                $table,
                ['reference' => trim($paymentreference)],
                'reference,admissionscallbackstatus,admissionscallbackattempts',
                IGNORE_MISSING
            );
            if ($attempt && $attempt->admissionscallbackstatus === 'sent') {
                return;
            }
            if ($attempt) {
                $DB->set_field($table, 'admissionscallbackstatus', 'pending', ['reference' => $attempt->reference]);
            }
        }

        $delivered = self::post_json($url, $payload, $userid);
        if ($attempt) {
            self::record_admissions_callback_result($attempt, $delivered);
        }
    }

    /** @param array $cohort programme_cohort_helper formatted row */
    public static function notify_cohort_assigned(string $applicationreference, int $userid, array $cohort): void {
        $url = self::callback_url();
        if ($url === '') {
            return;
        }

        $intakeid = programme_cohort_helper::intake_id($cohort);
        $moodleid = (int)($cohort['moodlecohortid'] ?? 0);

        $payload = [
            'feeType' => 'cohort_assigned',
            'reference' => trim($applicationreference),
            'userid' => $userid,
            'intakeId' => $intakeid,
            'intakeName' => (string)($cohort['name'] ?? ''),
            'intakeStartDate' => !empty($cohort['startdate']) ? gmdate('Y-m-d', (int)$cohort['startdate']) : '',
            'intakeEndDate' => !empty($cohort['enddate']) ? gmdate('Y-m-d', (int)$cohort['enddate']) : '',
            'accessReady' => true,
        ];
        if ($moodleid > 0) {
            $payload['moodleCohortId'] = $moodleid;
        }

        self::post_json($url, $payload, $userid);
    }

    public static function retry_pending_admissions_events(): int {
        global $DB;
        $table = 'local_btiportal_fees_payment_attempt';
        $manager = $DB->get_manager();
        foreach (['admissionscallbackstatus', 'admissionscallbacknextattempt'] as $field) {
            if (!$manager->field_exists($table, $field)) {
                return 0;
            }
        }

        $now = time();
        $rows = $DB->get_records_select(
            $table,
            "status = :success AND feetype IN (:registration, :course)
             AND admissionscallbackstatus = :pending
             AND admissionscallbacknextattempt <= :now",
            [
                'success' => fees_payment_helper::STATUS_SUCCESS,
                'registration' => admissions_payment_helper::FEE_REGISTRATION,
                'course' => admissions_payment_helper::FEE_COURSE,
                'pending' => 'pending',
                'now' => $now,
            ],
            'admissionscallbacknextattempt ASC',
            '*',
            0,
            50
        );

        foreach ($rows as $attempt) {
            self::notify_admissions_event(
                (string)$attempt->feetype,
                (string)$attempt->applicationreference,
                (int)$attempt->userid,
                student_fees_helper::SOURCE_PAYSTACK,
                (string)$attempt->reference
            );
        }
        return count($rows);
    }

    private static function record_admissions_callback_result(\stdClass $attempt, bool $delivered): void {
        global $DB;
        $table = 'local_btiportal_fees_payment_attempt';
        $now = time();
        if ($delivered) {
            $DB->set_field($table, 'admissionscallbackstatus', 'sent', ['reference' => $attempt->reference]);
            $DB->set_field($table, 'admissionscallbacknextattempt', 0, ['reference' => $attempt->reference]);
        } else {
            $count = (int)$attempt->admissionscallbackattempts + 1;
            $delay = min(86400, 60 * (2 ** min(10, $count - 1)));
            $DB->set_field($table, 'admissionscallbackstatus', 'pending', ['reference' => $attempt->reference]);
            $DB->set_field($table, 'admissionscallbackattempts', $count, ['reference' => $attempt->reference]);
            $DB->set_field($table, 'admissionscallbacknextattempt', $now + $delay, ['reference' => $attempt->reference]);
        }
        $DB->set_field($table, 'timemodified', $now, ['reference' => $attempt->reference]);
    }

    private static function resolve_application_reference(int $userid, string $paymentreference): string {
        global $DB;
        $user = $DB->get_record('user', ['id' => $userid], 'idnumber', IGNORE_MISSING);
        if ($user && trim((string)$user->idnumber) !== '') {
            return trim((string)$user->idnumber);
        }
        if (admissions_application_helper::table_exists()) {
            $app = admissions_application_helper::get_for_user($userid);
            if ($app) {
                return (string)$app->applicationreference;
            }
        }
        $profile = student_profile_helper::get_by_userid($userid);
        $fromprofile = trim((string)($profile['admissionno'] ?? $profile['admission_no'] ?? ''));
        if ($fromprofile !== '') {
            return $fromprofile;
        }
        return trim($paymentreference);
    }

    private static function post_json(string $url, array $payload, int $userid): bool {
        $body = json_encode($payload, JSON_UNESCAPED_SLASHES);
        if ($body === false) {
            debugging('Admissions fees callback: could not encode JSON for user ' . $userid, DEBUG_DEVELOPER);
            return false;
        }

        $secret = self::callback_secret();
        $headers = ['Content-Type: application/json'];
        if ($secret !== '') {
            $headers[] = 'X-BTI-Signature: sha256=' . hash_hmac('sha256', $body, $secret);
        }

        global $CFG;
        require_once($CFG->libdir . '/filelib.php');

        $curl = new \curl();
        $options = [
            'CURLOPT_HTTPHEADER' => $headers,
            'CURLOPT_TIMEOUT' => 15,
        ];

        $attempts = 3;
        $delayseconds = 1;
        for ($i = 0; $i < $attempts; $i++) {
            $curl->post($url, $body, $options);
            $info = $curl->get_info();
            $code = (int) ($info['http_code'] ?? 0);
            if ($code >= 200 && $code < 300) {
                return true;
            }
            if ($i < $attempts - 1) {
                sleep($delayseconds);
                $delayseconds *= 2;
            }
        }
        debugging('Admissions fees callback failed for user ' . $userid, DEBUG_DEVELOPER);
        return false;
    }
}