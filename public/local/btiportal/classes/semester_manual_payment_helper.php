<?php
namespace local_btiportal;

defined('MOODLE_INTERNAL') || die();

/** Append-only ledger for offline semester-fee payments entered by finance staff. */
class semester_manual_payment_helper {
    public const TABLE = 'local_btiportal_semester_payment';

    /** Establish a per-student obligation when the programme has no published schedule. */
    public static function set_manual_bill(
        int $userid,
        int $academicyearid,
        int $semesterid,
        int $amount,
        string $currency,
        int $dueat,
        int $actorid,
        bool $allowcorrection = false
    ): array {
        global $DB;
        if ($actorid <= 0 || !has_capability('local/btiportal:managestudentfees', \context_system::instance(), $actorid)) {
            return self::error('You are not authorised to set student fee bills.');
        }
        $profile = student_profile_helper::get_by_userid($userid);
        $currency = strtoupper(trim($currency));
        if (!$profile || $userid <= 0 || $academicyearid <= 0 || $semesterid <= 0 || $amount <= 0
                || !in_array($currency, ['KES', 'USD'], true) || $dueat < 0) {
            return self::error('Select a student and semester, then enter a valid bill amount, currency, and due date.');
        }
        $semester = $DB->get_record('local_btiportal_semester', [
            'id' => $semesterid, 'academicyearid' => $academicyearid,
        ], 'id', IGNORE_MISSING);
        if (!$semester) {
            return self::error('The selected semester does not belong to the selected academic year.');
        }
        $programmeid = (int)$profile['programmeid'];
        if (semester_fees_helper::has_published_schedule($programmeid, $academicyearid, $semesterid)) {
            return self::error('A published programme fee schedule already exists for this semester. Use that bill instead.');
        }
        $row = student_semester_fees_helper::get_row($userid, $academicyearid, $semesterid);
        if ($row && (string)$row->source === 'manual_bill' && (int)$row->amount > 0 && !$allowcorrection) {
            return self::error('Use the bill correction form and provide a reason.');
        }
        if ($row && (string)$row->status === student_semester_fees_helper::STATUS_PAID) {
            return self::error('This semester is already marked paid and cannot be replaced with a manual bill.');
        }
        if ($row && (int)$row->amount > 0 && (string)$row->source !== 'manual_bill') {
            return self::error('A semester bill already exists for this student.');
        }
        $credits = self::credit($userid, $programmeid, $academicyearid, $semesterid);
        if ($row && $credits > 0 && strtoupper((string)$row->currency) !== $currency) {
            return self::error('The currency cannot change after payments have been recorded.');
        }
        if ($amount < $credits) {
            return self::error('The manual bill cannot be lower than payments already recorded.');
        }

        $now = time();
        if ($row) {
            $row->programmeid = $programmeid;
            $row->status = student_semester_fees_helper::STATUS_UNPAID;
            $row->amount = $amount;
            $row->currency = $currency;
            $row->due_at = $dueat;
            $row->source = 'manual_bill';
            $row->reference = 'manual-bill';
            $row->recordedby = $actorid;
            $row->timemodified = $now;
            $DB->update_record('local_btiportal_student_semester_fees', $row);
        } else {
            $DB->insert_record('local_btiportal_student_semester_fees', (object)[
                'userid' => $userid,
                'programmeid' => $programmeid,
                'academicyearid' => $academicyearid,
                'semesterid' => $semesterid,
                'status' => student_semester_fees_helper::STATUS_UNPAID,
                'amount' => $amount,
                'currency' => $currency,
                'due_at' => $dueat,
                'paid_at' => 0,
                'source' => 'manual_bill',
                'reference' => 'manual-bill',
                'recordedby' => $actorid,
                'timecreated' => $now,
                'timemodified' => $now,
            ]);
        }
        return ['ok' => true];
    }

    public static function table_exists(): bool {
        global $DB;
        return $DB->get_manager()->table_exists(self::TABLE);
    }

    /**
     * Record a received payment against a published semester bill.
     * Amount is in the bill's minor currency units; overpayments are rejected.
     *
     * @return array{ok:bool,eventid?:int,reused?:bool,errors?:list<array{field:string,message:string}>}
     */
    public static function record(array $input, int $actorid): array {
        global $DB;
        $userid = (int)($input['userid'] ?? 0);
        $yearid = (int)($input['academicyearid'] ?? 0);
        $semesterid = (int)($input['semesterid'] ?? 0);
        $amount = (int)($input['amount'] ?? 0);
        $method = trim((string)($input['method'] ?? ''));
        $reference = trim((string)($input['reference'] ?? ''));
        $note = trim((string)($input['note'] ?? ''));
        $idempotencykey = trim((string)($input['idempotencykey'] ?? ''));
        $paidat = (int)($input['paidat'] ?? 0);

        if (!self::table_exists()) {
            return self::error('Manual semester payment storage is not installed. Run the Moodle upgrade first.');
        }
        $profile = student_profile_helper::get_by_userid($userid);
        if ($actorid <= 0 || !has_capability('local/btiportal:managestudentfees', \context_system::instance(), $actorid)) {
            return self::error('You are not authorised to record student fee payments.');
        }
        if (!$profile || $userid <= 0) {
            return self::error('Select an existing student profile.');
        }
        if ($yearid <= 0 || $semesterid <= 0 || $amount <= 0 || $method === ''
                || $idempotencykey === '' || strlen($idempotencykey) > 128
                || $paidat <= 0 || $paidat > time() + 300) {
            return self::error('Provide a valid semester, positive amount, payment method, date, and submission key.');
        }
        if (!in_array($method, ['cash', 'mpesa', 'bank_transfer', 'cheque', 'other'], true)) {
            return self::error('Select a supported payment method.');
        }
        if (!$DB->record_exists('local_btiportal_academic_year', ['id' => $yearid])
                || !$DB->record_exists('local_btiportal_semester', ['id' => $semesterid])) {
            return self::error('The selected academic year or semester was not found.');
        }

        $programmeid = (int)$profile['programmeid'];
        $fee = semester_fees_helper::compute_student_total($programmeid, $yearid, $semesterid);
        $currency = strtoupper((string)($fee['currency'] ?: semester_fees_helper::DEFAULT_CURRENCY));
        $billrow = student_semester_fees_helper::get_row($userid, $yearid, $semesterid);
        $manualbill = $billrow && (string)$billrow->source === 'manual_bill'
            && (int)$billrow->programmeid === $programmeid && (int)$billrow->amount > 0;
        if (empty($fee['published']) && !$manualbill) {
            return self::error('Set a student-specific semester bill before recording payments.');
        }
        if (empty($fee['published']) && $manualbill) {
            $fee['published'] = true;
            $fee['amount'] = (int)$billrow->amount;
            $fee['currency'] = (string)$billrow->currency;
        }
        if ((int)$fee['amount'] <= 0) {
            return self::error('The semester bill must have a positive total.');
        }
        if ($billrow && (int)$billrow->amount > 0) {
            $fee['amount'] = (int)$billrow->amount;
            $currency = strtoupper((string)($billrow->currency ?: $currency));
        }

        $existing = $DB->get_record(self::TABLE, ['idempotencykey' => $idempotencykey]);
        if ($existing) {
            $same = (string)$existing->eventtype === 'payment'
                && (int)$existing->userid === $userid
                && (int)$existing->programmeid === $programmeid
                && (int)$existing->academicyearid === $yearid
                && (int)$existing->semesterid === $semesterid
                && (int)$existing->amount === $amount
                && (string)$existing->method === $method
                && (string)$existing->reference === $reference
                && (int)$existing->paidat === $paidat
                && (string)$existing->note === $note;
            return $same
                ? ['ok' => true, 'eventid' => (int)$existing->id, 'reused' => true]
                : self::error('This payment submission key was already used with different details.');
        }

        $summary = semester_credit_helper::summary(
            $userid,
            $programmeid,
            $yearid,
            $semesterid,
            (int)$fee['amount'],
            $currency,
            $billrow
        );
        if ($summary['status'] === 'Review') {
            return self::error('Existing payment history needs finance review before another payment can be recorded.');
        }
        if ($amount > (int)$summary['balance']) {
            return self::error('The recorded amount exceeds the current outstanding balance. Refresh the bill and enter an amount up to the balance.');
        }

        $transaction = $DB->start_delegated_transaction();
        try {
            $eventid = (int)$DB->insert_record(self::TABLE, (object)[
                'userid' => $userid,
                'programmeid' => $programmeid,
                'academicyearid' => $yearid,
                'semesterid' => $semesterid,
                'eventtype' => 'payment',
                'amount' => $amount,
                'currency' => $currency,
                'method' => $method,
                'reference' => $reference,
                'note' => $note,
                'relatedpaymentid' => 0,
                'idempotencykey' => $idempotencykey,
                'recordedby' => $actorid,
                'paidat' => $paidat,
                'timecreated' => time(),
            ]);
            $transaction->allow_commit();
            return ['ok' => true, 'eventid' => $eventid, 'reused' => false];
        } catch (\Throwable $error) {
            try {
                $transaction->rollback($error);
            } catch (\Throwable $rollbackerror) {
                // The rollback API rethrows the supplied cause after reverting changes.
            }
            return self::error('Could not record this payment. No ledger change was saved.');
        }
    }

    /** Reverse a whole manual entry by adding a linked reversal event. */
    public static function reverse(int $paymentid, string $reason, string $idempotencykey, int $actorid): array {
        global $DB;
        if ($actorid <= 0 || !has_capability('local/btiportal:managestudentfees', \context_system::instance(), $actorid)) {
            return self::error('You are not authorised to reverse student fee payments.');
        }
        if (!self::table_exists() || $paymentid <= 0 || trim($reason) === '' || trim($idempotencykey) === '') {
            return self::error('Payment, reversal reason, and submission key are required.');
        }
        $existing = $DB->get_record(self::TABLE, ['idempotencykey' => $idempotencykey]);
        if ($existing) {
            return (string)$existing->eventtype === 'reversal'
                    && (int)$existing->relatedpaymentid === $paymentid
                ? ['ok' => true, 'eventid' => (int)$existing->id, 'reused' => true]
                : self::error('This reversal key was already used.');
        }
        $payment = $DB->get_record(self::TABLE, ['id' => $paymentid, 'eventtype' => 'payment']);
        if (!$payment) {
            return self::error('The original manual payment was not found.');
        }
        $billrow = student_semester_fees_helper::get_row(
            (int)$payment->userid,
            (int)$payment->academicyearid,
            (int)$payment->semesterid
        );
        if ($billrow && (string)$billrow->source === 'manual_bill'
                && (string)$billrow->status === student_semester_fees_helper::STATUS_PAID) {
            return self::error('This student bill is settled. Finance must review the payment history before reversing a payment.');
        }
        if ($DB->record_exists(self::TABLE, ['eventtype' => 'reversal', 'relatedpaymentid' => $paymentid])) {
            return self::error('This payment has already been reversed.');
        }

        $transaction = $DB->start_delegated_transaction();
        try {
            $eventid = (int)$DB->insert_record(self::TABLE, (object)[
                'userid' => (int)$payment->userid,
                'programmeid' => (int)$payment->programmeid,
                'academicyearid' => (int)$payment->academicyearid,
                'semesterid' => (int)$payment->semesterid,
                'eventtype' => 'reversal',
                'amount' => (int)$payment->amount,
                'currency' => (string)$payment->currency,
                'method' => (string)$payment->method,
                'reference' => (string)$payment->reference,
                'note' => trim($reason),
                'relatedpaymentid' => (int)$payment->id,
                'idempotencykey' => trim($idempotencykey),
                'recordedby' => $actorid,
                'paidat' => time(),
                'timecreated' => time(),
            ]);
            $transaction->allow_commit();
            return ['ok' => true, 'eventid' => $eventid, 'reused' => false];
        } catch (\Throwable $error) {
            try {
                $transaction->rollback($error);
            } catch (\Throwable $rollbackerror) {
                // The rollback API rethrows the supplied cause after reverting changes.
            }
            return self::error('Could not reverse this payment. No ledger change was saved.');
        }
    }

    public static function credit(int $userid, int $programmeid, int $academicyearid, int $semesterid,
            ?string $currency = null): int {
        global $DB;
        if (!self::table_exists()) {
            return 0;
        }
        $payments = $DB->get_records(self::TABLE, [
            'userid' => $userid,
            'programmeid' => $programmeid,
            'academicyearid' => $academicyearid,
            'semesterid' => $semesterid,
        ]);
        $total = 0;
        foreach ($payments as $payment) {
            if ((string)$payment->eventtype === 'payment') {
                $reversed = $DB->record_exists(self::TABLE, [
                    'eventtype' => 'reversal',
                    'relatedpaymentid' => (int)$payment->id,
                ]);
                if (!$reversed) {
                    if ($currency !== null && strtoupper((string)$payment->currency) !== strtoupper($currency)) {
                        throw new \DomainException('A manual payment requires currency reconciliation before billing.');
                    }
                    $total += max(0, (int)$payment->amount);
                }
            }
        }
        return $total;
    }

    /** @return list<\stdClass> */
    public static function list_for_period(int $userid, int $programmeid, int $academicyearid, int $semesterid): array {
        global $DB;
        if (!self::table_exists()) {
            return [];
        }
        return array_values($DB->get_records(self::TABLE, [
            'userid' => $userid,
            'programmeid' => $programmeid,
            'academicyearid' => $academicyearid,
            'semesterid' => $semesterid,
        ], 'timecreated ASC, id ASC'));
    }

    /** @return array{ok:false,errors:list<array{field:string,message:string}>} */
    private static function error(string $message): array {
        return ['ok' => false, 'errors' => [['field' => '', 'message' => $message]]];
    }
}
