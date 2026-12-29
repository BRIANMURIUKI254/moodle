<?php
namespace local_btiportal;

defined('MOODLE_INTERNAL') || die();

/** Offline payments for a single short-course intake. */
class short_course_payment_helper {
    public const TABLE = 'local_btiportal_short_payment';

    public static function table_exists(): bool {
        global $DB;
        return $DB->get_manager()->table_exists(self::TABLE);
    }

    public static function intake_for_student(int $userid): int {
        $profile = student_profile_helper::get_by_userid($userid);
        $id = student_intake_helper::resolve_programme_cohort_id($userid, $profile);
        $intake = $id > 0 ? programme_cohort_helper::get($id) : null;
        return $profile && $intake && (int)$intake['programmeid'] === (int)$profile['programmeid']
            && short_course_run_helper::is_short_programme((int)$profile['programmeid']) ? $id : 0;
    }

    public static function events(int $userid, int $intakeid): array {
        global $DB;
        return self::table_exists() ? array_values($DB->get_records(self::TABLE,
            ['userid' => $userid, 'intakeid' => $intakeid], 'timecreated ASC, id ASC')) : [];
    }

    public static function credit(int $userid, int $intakeid, string $currency): int {
        $events = self::events($userid, $intakeid);
        $reversed = [];
        foreach ($events as $event) {
            if ($event->eventtype === 'reversal') {
                $reversed[(int)$event->relatedpaymentid] = true;
            }
        }
        $amount = 0;
        foreach ($events as $event) {
            if ($event->eventtype === 'payment' && empty($reversed[(int)$event->id])) {
                if (strtoupper($event->currency) !== strtoupper($currency)) {
                    throw new \DomainException('Short-course payments require currency reconciliation.');
                }
                $amount += (int)$event->amount;
            }
        }
        return $amount;
    }

    public static function summary(int $userid, int $intakeid): array {
        $run = short_course_run_helper::get_for_intake($intakeid);
        if (!$run || self::intake_for_student($userid) !== $intakeid) {
            throw new \DomainException('The student is not placed in this short-course intake.');
        }
        $profile = student_profile_helper::get_by_userid($userid);
        $app = admissions_application_helper::get_for_user($userid, (int)$profile['programmeid']);
        $ref = $app && (int)$app->programmeid === (int)programme_cohort_helper::get($intakeid)['programmeid']
            && in_array($intakeid, [(int)$app->assignedcohortid, (int)$app->requestedcohortid], true)
            ? (string)$app->applicationreference : '';
        $paid = 0;
        if ($ref !== '') {
            $paid += short_course_run_helper::paid_for_application($userid, $ref, $intakeid, $run['currency'])['paid'];
        }
        $paid += self::online_credit($userid, $intakeid, $run['currency']);
        $paid += self::credit($userid, $intakeid, $run['currency']);
        return ['amount' => $run['totalfeeamount'], 'amount_paid' => $paid,
            'balance' => max(0, $run['totalfeeamount'] - $paid), 'currency' => $run['currency'],
            'deposit_amount' => $run['depositamount']];
    }

    /** Everything confirmed for one intake: admissions, portal and offline payments. */
    public static function total_paid(int $userid, string $applicationreference, int $intakeid, string $currency): int {
        return (int)short_course_run_helper::paid_for_application($userid, $applicationreference, $intakeid, $currency)['paid']
            + self::online_credit($userid, $intakeid, $currency)
            + self::credit($userid, $intakeid, $currency);
    }

    /** Confirmed student-initiated short-course payments in the intake currency. */
    public static function online_credit(int $userid, int $intakeid, string $currency): int {
        global $DB;
        if (!fees_payment_helper::attempts_table_exists() || !admissions_payment_helper::attempt_has_admissions_fields()) {
            return 0;
        }
        $rows = $DB->get_records('local_btiportal_fees_payment_attempt', [
            'userid' => $userid, 'cohortid' => $intakeid, 'feetype' => 'short_tuition',
            'status' => fees_payment_helper::STATUS_SUCCESS,
        ]);
        $total = 0;
        foreach ($rows as $row) {
            $amount = (int)($row->creditamount ?? 0);
            $from = strtoupper((string)($row->creditcurrency ?? ''));
            if ($amount <= 0 || $from !== strtoupper($currency)) {
                throw new \DomainException('Online payments require currency reconciliation.');
            }
            $total += $amount;
        }
        return $total;
    }

    public static function initialize_online(int $userid, int $requested = 0): array {
        global $DB;
        if ($requested < 0) {
            return self::error('Payment amount cannot be negative.');
        }
        $intakeid = self::intake_for_student($userid);
        $run = $intakeid ? short_course_run_helper::get_for_intake($intakeid) : null;
        if (!$run || (int)$run['courseid'] <= 1 || !fees_payment_helper::online_payments_available()
                || !fees_payment_helper::attempts_table_exists() || !admissions_payment_helper::attempt_has_admissions_fields()) {
            return self::error('Short-course online payment is not configured.');
        }
        if (!$DB->get_manager()->field_exists('local_btiportal_fees_payment_attempt', 'creditamount')
                || !$DB->get_manager()->field_exists('local_btiportal_fees_payment_attempt', 'creditcurrency')) {
            return self::error('Upgrade the Moodle payment fields before taking payments.');
        }
        $summary = self::summary($userid, $intakeid);
        $depositdue = max(0, $summary['deposit_amount'] - $summary['amount_paid']);
        $amount = $requested > 0 ? $requested : ($depositdue > 0 ? $depositdue : $summary['balance']);
        if ($amount <= 0 || $amount > $summary['balance'] || $amount < $depositdue) {
            return self::error('Enter an amount within the outstanding balance and required deposit.');
        }
        $prepared = fees_fx_helper::prepare_paystack_minor($amount, $summary['currency']);
        if (empty($prepared['ok'])) {
            return self::error('Could not prepare the payment currency.');
        }
        $user = $DB->get_record('user', ['id' => $userid, 'deleted' => 0], '*', MUST_EXIST);
        $intake = programme_cohort_helper::get($intakeid);
        $reference = fees_payment_helper::make_reference($userid);
        $now = time();
        $record = (object)[
            'reference' => $reference, 'userid' => $userid, 'programmeid' => (int)$intake['programmeid'],
            'amount' => (int)$prepared['amount'], 'currency' => (string)$prepared['currency'],
            'creditamount' => $amount, 'creditcurrency' => $summary['currency'],
            'status' => fees_payment_helper::STATUS_PENDING, 'paystackref' => '',
            'feetype' => 'short_tuition', 'applicationreference' => '', 'cohortid' => $intakeid,
            'timecreated' => $now, 'timemodified' => $now,
        ];
        if (fees_payment_helper::attempt_has_semester_fields()) {
            $record->academicyearid = 0;
            $record->semesterid = 0;
        }
        $DB->insert_record('local_btiportal_fees_payment_attempt', $record);
        $init = paystack_client::initialize_transaction((string)$user->email, (int)$prepared['amount'],
            (string)$prepared['currency'], $reference, fees_payment_helper::portal_return_url($reference),
            ['userid' => $userid, 'intakeid' => $intakeid]);
        if (empty($init['ok']) || empty($init['data']['authorization_url'])) {
            fees_payment_helper::mark_attempt_public($reference, fees_payment_helper::STATUS_FAILED);
            return self::error('Could not start the payment.');
        }
        return ['ok' => true, 'reference' => $reference, 'authorization_url' => $init['data']['authorization_url'],
            'access_code' => (string)($init['data']['access_code'] ?? ''), 'amount' => (int)$prepared['amount'],
            'currency' => (string)$prepared['currency'], 'paystack_public_key' => paystack_client::public_key()];
    }

    public static function record(int $userid, int $intakeid, int $amount, string $method,
            string $reference, string $note, int $paidat, string $key, int $actorid): array {
        global $DB;
        if ($actorid <= 0 || !has_capability('local/btiportal:managestudentfees', \context_system::instance(), $actorid)) {
            return self::error('You are not authorised to record payments.');
        }
        if (!self::table_exists() || $amount <= 0 || $paidat <= 0 || $paidat > time() + 300
                || !in_array($method, ['cash', 'mpesa', 'bank_transfer', 'cheque', 'other'], true)
                || $key === '' || strlen($key) > 128 || strlen($reference) > 255) {
            return self::error('Enter a valid amount, method and date.');
        }
        $factory = \core\lock\lock_config::get_lock_factory('local_btiportal_short_payment');
        $lock = $factory->get_lock($userid . ':' . $intakeid, 10);
        if (!$lock) {
            return self::error('Another payment is being processed. Please retry.');
        }
        try {
            $existing = $DB->get_record(self::TABLE, ['idempotencykey' => $key]);
            if ($existing) {
                $same = $existing->eventtype === 'payment' && (int)$existing->userid === $userid
                    && (int)$existing->intakeid === $intakeid && (int)$existing->amount === $amount
                    && $existing->method === $method && $existing->reference === $reference
                    && (string)$existing->note === $note && (int)$existing->paidat === $paidat;
                return $same ? ['ok' => true, 'eventid' => (int)$existing->id] : self::error('Submission key already used.');
            }
            $summary = self::summary($userid, $intakeid);
            if ($summary['amount'] <= 0 || $amount > $summary['balance']) {
                return self::error('Set the intake fee first and enter an amount no greater than the balance.');
            }
            $intake = programme_cohort_helper::get($intakeid);
            $id = $DB->insert_record(self::TABLE, (object)[
                'userid' => $userid, 'programmeid' => (int)$intake['programmeid'], 'intakeid' => $intakeid,
                'eventtype' => 'payment', 'amount' => $amount, 'currency' => $summary['currency'],
                'method' => $method, 'reference' => $reference, 'note' => $note, 'relatedpaymentid' => 0,
                'idempotencykey' => $key, 'recordedby' => $actorid, 'paidat' => $paidat, 'timecreated' => time(),
            ]);
            return ['ok' => true, 'eventid' => (int)$id];
        } catch (\Throwable $e) {
            return self::error('Payment could not be recorded. Review the fee configuration and payment history.');
        } finally {
            $lock->release();
        }
    }

    /** Correct an offline payment with linked reversal and replacement entries. */
    public static function edit(int $paymentid, int $amount, string $method, string $reference, string $note,
            int $paidat, string $reason, string $key, int $actorid): array {
        global $DB;
        if ($actorid <= 0 || !has_capability('local/btiportal:managestudentfees', \context_system::instance(), $actorid)
                || !self::table_exists() || trim($reason) === '' || $key === '' || strlen($key) > 100
                || $amount <= 0 || $paidat <= 0 || $paidat > time() + 300 || strlen($reference) > 255
                || !in_array($method, ['cash', 'mpesa', 'bank_transfer', 'cheque', 'other'], true)) {
            return self::error('Provide valid payment details and a reason for the correction.');
        }
        $payment = $DB->get_record(self::TABLE, ['id' => $paymentid, 'eventtype' => 'payment']);
        if (!$payment) {
            return self::error('Payment not found.');
        }
        $lock = \core\lock\lock_config::get_lock_factory('local_btiportal_short_payment')
            ->get_lock($payment->userid . ':' . $payment->intakeid, 10);
        if (!$lock) {
            return self::error('Another payment is being processed. Please retry.');
        }
        try {
            if ($DB->record_exists(self::TABLE, ['eventtype' => 'reversal', 'relatedpaymentid' => $paymentid])
                    || $DB->record_exists(self::TABLE, ['idempotencykey' => $key])
                    || $DB->record_exists(self::TABLE, ['idempotencykey' => $key . '-replacement'])) {
                return self::error('This payment was already corrected or the submission key was used.');
            }
            $summary = self::summary((int)$payment->userid, (int)$payment->intakeid);
            if (strtoupper((string)$payment->currency) !== strtoupper($summary['currency'])
                    || $amount > $summary['balance'] + (int)$payment->amount) {
                return self::error('The corrected amount exceeds the available balance or the currency changed.');
            }
            $transaction = $DB->start_delegated_transaction();
            try {
                $reversal = clone $payment;
                unset($reversal->id);
                $reversal->eventtype = 'reversal';
                $reversal->relatedpaymentid = $paymentid;
                $reversal->idempotencykey = $key;
                $reversal->note = trim($reason);
                $reversal->recordedby = $actorid;
                $reversal->paidat = $reversal->timecreated = time();
                $DB->insert_record(self::TABLE, $reversal);
                $replacement = clone $payment;
                unset($replacement->id);
                $replacement->amount = $amount;
                $replacement->method = $method;
                $replacement->reference = $reference;
                $replacement->note = $note;
                $replacement->paidat = $paidat;
                $replacement->recordedby = $actorid;
                $replacement->timecreated = time();
                $replacement->relatedpaymentid = $paymentid;
                $replacement->idempotencykey = $key . '-replacement';
                $id = $DB->insert_record(self::TABLE, $replacement);
                $transaction->allow_commit();
                return ['ok' => true, 'eventid' => (int)$id];
            } catch (\Throwable $e) {
                try {
                    $transaction->rollback($e);
                } catch (\Throwable $ignored) {
                    // Rollback rethrows the supplied exception.
                }
                return self::error('The correction could not be saved.');
            }
        } catch (\Throwable $e) {
            return self::error('The correction could not be saved.');
        } finally {
            $lock->release();
        }
    }

    public static function reverse(int $paymentid, string $reason, string $key, int $actorid): array {
        global $DB;
        if ($actorid <= 0 || !has_capability('local/btiportal:managestudentfees', \context_system::instance(), $actorid)
                || !self::table_exists() || trim($reason) === '' || $key === '' || strlen($key) > 128) {
            return self::error('A permitted user, payment and reversal reason are required.');
        }
        $payment = $DB->get_record(self::TABLE, ['id' => $paymentid, 'eventtype' => 'payment']);
        if (!$payment) {
            return self::error('Payment not found.');
        }
        $factory = \core\lock\lock_config::get_lock_factory('local_btiportal_short_payment');
        $lock = $factory->get_lock($payment->userid . ':' . $payment->intakeid, 10);
        if (!$lock) {
            return self::error('Another payment is being processed. Please retry.');
        }
        try {
            if ($DB->record_exists(self::TABLE, ['eventtype' => 'reversal', 'relatedpaymentid' => $paymentid])
                    || $DB->record_exists(self::TABLE, ['idempotencykey' => $key])) {
                return self::error('This payment has already been reversed or the submission key was used.');
            }
            unset($payment->id);
            $payment->eventtype = 'reversal';
            $payment->relatedpaymentid = $paymentid;
            $payment->idempotencykey = $key;
            $payment->note = trim($reason);
            $payment->recordedby = $actorid;
            $payment->paidat = $payment->timecreated = time();
            $id = $DB->insert_record(self::TABLE, $payment);
            return ['ok' => true, 'eventid' => (int)$id];
        } catch (\Throwable $e) {
            return self::error('Reversal could not be recorded.');
        } finally {
            $lock->release();
        }
    }

    private static function error(string $message): array {
        return ['ok' => false, 'errors' => [['field' => '', 'message' => $message]]];
    }
}