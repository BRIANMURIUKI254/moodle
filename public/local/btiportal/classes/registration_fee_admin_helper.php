<?php
namespace local_btiportal;

defined('MOODLE_INTERNAL') || die();

/** Staff-only manual registration payments with immutable mark/reversal history. */
class registration_fee_admin_helper {
    public static function mark(array $input, int $actorid): array {
        global $DB;
        $key = trim((string)($input['idempotencykey'] ?? ''));
        $ref = trim((string)($input['applicationreference'] ?? ''));
        $userid = (int)($input['userid'] ?? 0);
        $amount = (int)($input['amount'] ?? 0);
        $currency = strtoupper(trim((string)($input['currency'] ?? '')));
        $method = trim((string)($input['method'] ?? ''));
        $reference = trim((string)($input['reference'] ?? ''));
        $note = trim((string)($input['note'] ?? ''));
        $override = !empty($input['override']);
        $reason = trim((string)($input['override_reason'] ?? ''));
        if ($key === '' || strlen($key) > 128 || $amount <= 0 || !preg_match('/^[A-Z]{3}$/', $currency)
            || $method === '' || $actorid <= 0 || ($override && $reason === '')) {
            return self::error('Provide a valid key, amount, currency, method, and override reason if overriding.');
        }
        $app = $ref !== '' ? admissions_application_helper::get_by_reference($ref) : null;
        if (!$app && $userid > 0) {
            $app = admissions_application_helper::get_for_user($userid);
        }
        if (!$app || (int)$app->userid <= 0) {
            return self::error('Admissions application not found.');
        }
        $userid = (int)$app->userid;
        $ref = (string)$app->applicationreference;
        $idempotent = $DB->get_record('local_btiportal_registration_fee_audit', ['idempotencykey' => $key]);
        if ($idempotent) {
            if ($idempotent->eventtype === 'paid' && $idempotent->applicationreference === $ref
                && (int)$idempotent->amount === $amount && $idempotent->currency === $currency) {
                return ['ok' => true, 'reused' => true, 'eventid' => (int)$idempotent->id];
            }
            return self::error('Idempotency key was already used with different payment details.');
        }
        $programmeid = (int)$app->programmeid;
        $intakeid = (int)($app->assignedcohortid ?: $app->requestedcohortid);
        $due = programme_fees_helper::resolve_fee_amount($programmeid, admissions_payment_helper::FEE_REGISTRATION, $intakeid);
        $expected = (int)$due['amount'];
        $expectedcurrency = strtoupper((string)$due['currency']);
        if (($amount !== $expected || $currency !== $expectedcurrency) && !$override) {
            return self::error('Payment amount/currency does not match the application fee; set an override with a reason.');
        }
        $now = time();
        $event = (object)[
            'userid' => $userid, 'applicationreference' => $ref, 'eventtype' => 'paid',
            'amount' => $amount, 'currency' => $currency, 'method' => $method,
            'reference' => $reference, 'note' => $note . ($override ? "\nOverride: " . $reason : ''),
            'source' => 'admin', 'idempotencykey' => $key, 'relatedeventid' => 0,
            'recordedby' => $actorid, 'timecreated' => $now,
        ];
        $tx = $DB->start_delegated_transaction();
        try {
            $eventid = (int)$DB->insert_record('local_btiportal_registration_fee_audit', $event);
            $app->registrationpaid = 1;
            $app->registrationpaidat = (int)($input['paidat'] ?? 0) ?: $now;
            $app->timemodified = $now;
            $DB->update_record('local_btiportal_admissions_application', $app);
            $tx->allow_commit();
        } catch (\Throwable $e) {
            $tx->rollback($e);
            return self::error('Could not record registration payment.');
        }
        return ['ok' => true, 'reused' => false, 'eventid' => $eventid];
    }

    /**
     * Record the registration fee of a student admitted by hand. They have no website
     * application, so one is opened to hold the payment.
     */
    public static function mark_for_student(int $userid, int $programmeid, int $intakeid, string $method,
            string $reference, string $note, int $paidat, string $key, int $actorid): array {
        global $DB;
        if ($userid <= 0 || $programmeid <= 0 || $paidat <= 0 || $paidat > time() + 300 || strlen($reference) > 255
                || !in_array($method, ['cash', 'mpesa', 'bank_transfer', 'cheque', 'other'], true)) {
            return self::error('Enter a valid method and date.');
        }
        $lock = \core\lock\lock_config::get_lock_factory('local_btiportal_registration_fee')->get_lock((string)$userid, 10);
        if (!$lock) {
            return self::error('Another payment is being processed. Please retry.');
        }
        try {
            $app = admissions_application_helper::get_for_user($userid, $programmeid);
            $retry = $DB->record_exists('local_btiportal_registration_fee_audit', ['idempotencykey' => $key, 'userid' => $userid]);
            if ($app && (int)$app->registrationpaid === 1 && !$retry) {
                return self::error('The registration fee is already paid.');
            }
            $due = programme_fees_helper::resolve_fee_amount($programmeid, admissions_payment_helper::FEE_REGISTRATION,
                $app ? (int)($app->assignedcohortid ?: $app->requestedcohortid) : $intakeid);
            if ((int)$due['amount'] <= 0) {
                return self::error('No registration fee is set for this course.');
            }
            if (!$app) {
                $opened = admissions_application_helper::upsert_for_user($userid, 'OFFICE-' . $userid . '-' . $programmeid,
                    $programmeid, $intakeid);
                if (empty($opened['ok'])) {
                    return $opened;
                }
                $app = $opened['record'];
            }
            return self::mark(['applicationreference' => $app->applicationreference, 'amount' => (int)$due['amount'],
                'currency' => $due['currency'], 'method' => $method, 'reference' => $reference, 'note' => $note,
                'paidat' => $paidat, 'idempotencykey' => $key], $actorid);
        } finally {
            $lock->release();
        }
    }

    /** The office payment behind a paid registration fee, or null when it was paid online or cancelled. */
    public static function active_payment(string $applicationreference): ?\stdClass {
        global $DB;
        $events = $DB->get_records('local_btiportal_registration_fee_audit',
            ['applicationreference' => $applicationreference], 'timecreated DESC, id DESC', '*', 0, 1);
        $last = $events ? reset($events) : null;
        return $last && $last->eventtype === 'paid' ? $last : null;
    }

    public static function reverse(string $applicationreference, string $key, string $reason, int $actorid): array {
        global $DB;
        $applicationreference = trim($applicationreference);
        $key = trim($key);
        $reason = trim($reason);
        if ($applicationreference === '' || $key === '' || $reason === '' || $actorid <= 0) {
            return self::error('Application reference, idempotency key, and reversal reason are required.');
        }
        $prior = $DB->get_record('local_btiportal_registration_fee_audit', ['idempotencykey' => $key]);
        if ($prior) {
            return $prior->eventtype === 'reversed' && $prior->applicationreference === $applicationreference
                ? ['ok' => true, 'reused' => true, 'eventid' => (int)$prior->id]
                : self::error('Idempotency key was already used.');
        }
        $paid = $DB->get_record_sql(
            "SELECT * FROM {local_btiportal_registration_fee_audit}
              WHERE applicationreference = :ref AND eventtype = 'paid' ORDER BY timecreated DESC, id DESC",
            ['ref' => $applicationreference], IGNORE_MULTIPLE
        );
        if (!$paid) {
            return self::error('No admin-recorded registration payment exists to reverse.');
        }
        $now = time();
        $tx = $DB->start_delegated_transaction();
        try {
            $eventid = (int)$DB->insert_record('local_btiportal_registration_fee_audit', (object)[
                'userid' => (int)$paid->userid, 'applicationreference' => $applicationreference,
                'eventtype' => 'reversed', 'amount' => (int)$paid->amount, 'currency' => $paid->currency,
                'method' => $paid->method, 'reference' => $paid->reference,
                'note' => $reason, 'source' => 'admin', 'idempotencykey' => $key,
                'relatedeventid' => (int)$paid->id, 'recordedby' => $actorid, 'timecreated' => $now,
            ]);
            $app = admissions_application_helper::get_by_reference($applicationreference);
            if ($app) {
                $app->registrationpaid = 0;
                $app->registrationpaidat = 0;
                $app->timemodified = $now;
                $DB->update_record('local_btiportal_admissions_application', $app);
            }
            $tx->allow_commit();
        } catch (\Throwable $e) {
            $tx->rollback($e);
            return self::error('Could not reverse registration payment.');
        }
        return ['ok' => true, 'reused' => false, 'eventid' => $eventid];
    }

    private static function error(string $message): array {
        return ['ok' => false, 'errors' => [['field' => '', 'message' => $message]]];
    }
}
