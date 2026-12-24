<?php
namespace local_btiportal;

defined('MOODLE_INTERNAL') || die();

/**
 * Per-student per-institutional-semester tuition obligation and paid status.
 */
class student_semester_fees_helper {
    public const STATUS_UNPAID = 'unpaid';
    public const STATUS_PAID = 'paid';

    public static function table_exists(): bool {
        global $DB;
        return $DB->get_manager()->table_exists('local_btiportal_student_semester_fees');
    }

    /**
     * @return array{programmeid:int,academicyearid:int,semesterid:int}|null
     */
    public static function resolve_current_period(int $userid): ?array {
        global $DB;
        $raw = student_profile_helper::get_by_userid($userid);
        $programmeid = $raw ? (int)($raw['programmeid'] ?? 0) : 0;
        $resolved = academic_period_resolver::for_student($userid);
        if ($programmeid <= 0) {
            return null;
        }
        if (!empty($resolved['ready']) && (int)$resolved['academicyearid'] > 0
                && (int)$resolved['semesterid'] > 0) {
            return [
                'programmeid' => $programmeid,
                'academicyearid' => (int)$resolved['academicyearid'],
                'semesterid' => (int)$resolved['semesterid'],
            ];
        }

        // Manually admitted students can have an individually configured bill
        // even when no intake-period calendar exists for their programme.
        if (self::table_exists()) {
            $manualbills = $DB->get_records('local_btiportal_student_semester_fees', [
                'userid' => $userid,
                'programmeid' => $programmeid,
                'source' => 'manual_bill',
            ], 'timemodified DESC, id DESC', 'id,academicyearid,semesterid,amount', 0, 1);
            $manualbill = reset($manualbills);
            if ($manualbill && (int)$manualbill->amount > 0) {
                return [
                    'programmeid' => $programmeid,
                    'academicyearid' => (int)$manualbill->academicyearid,
                    'semesterid' => (int)$manualbill->semesterid,
                ];
            }
        }
        return null;
    }

    public static function get_row(int $userid, int $academicyearid, int $semesterid): ?\stdClass {
        global $DB;
        if (!self::table_exists() || $userid <= 0) {
            return null;
        }
        return $DB->get_record('local_btiportal_student_semester_fees', [
            'userid' => $userid,
            'academicyearid' => $academicyearid,
            'semesterid' => $semesterid,
        ]) ?: null;
    }

    public static function is_current_semester_paid(int $userid): bool {
        if (!self::table_exists()) {
            return student_fees_helper::get_status($userid)['status'] === student_fees_helper::STATUS_PAID;
        }

        $period = self::resolve_current_period($userid);
        if (!$period) {
            return student_fees_helper::get_status($userid)['status'] === student_fees_helper::STATUS_PAID;
        }

        if (!semester_fees_helper::has_published_schedule(
            (int)$period['programmeid'],
            (int)$period['academicyearid'],
            (int)$period['semesterid']
        )) {
            $row = self::get_row($userid, (int)$period['academicyearid'], (int)$period['semesterid']);
            if ($row && (string)$row->source === 'manual_bill' && (int)$row->amount > 0) {
                return self::is_semester_paid($userid, (int)$period['academicyearid'], (int)$period['semesterid']);
            }
            return student_fees_helper::get_status($userid)['status'] === student_fees_helper::STATUS_PAID;
        }

        $row = self::get_row($userid, (int)$period['academicyearid'], (int)$period['semesterid']);
        // The intake marker records admission eligibility independently of bill settlement.
        return ($row && (string)$row->status === self::STATUS_PAID)
            || self::is_semester_paid($userid, (int)$period['academicyearid'], (int)$period['semesterid']);
    }

    /**
     * Mark the student's current institutional semester paid (idempotent).
     */
    public static function mark_current_semester_paid(
        int $userid,
        string $source,
        string $reference,
        int $recordedby = 0,
        ?int $amountminor = null,
        ?string $currency = null
    ): bool {
        $period = self::resolve_current_period($userid);
        if (!$period) {
            return false;
        }
        return self::mark_semester_paid(
            $userid,
            (int)$period['programmeid'],
            (int)$period['academicyearid'],
            (int)$period['semesterid'],
            $source,
            $reference,
            $recordedby,
            $amountminor,
            $currency
        );
    }

    public static function mark_semester_paid(
        int $userid,
        int $programmeid,
        int $academicyearid,
        int $semesterid,
        string $source,
        string $reference,
        int $recordedby = 0,
        ?int $amountminor = null,
        ?string $currency = null
    ): bool {
        global $DB;

        if (!self::table_exists() || $userid <= 0 || $semesterid <= 0 || $academicyearid <= 0) {
            return false;
        }

        $now = time();
        $row = self::get_row($userid, $academicyearid, $semesterid);
        if ($amountminor === null || $currency === null) {
            $fee = semester_fees_helper::compute_student_total(
                $programmeid,
                $academicyearid,
                $semesterid
            );
            if ($amountminor === null) {
                $amountminor = (int)$fee['amount'];
            }
            if ($currency === null) {
                $currency = (string)$fee['currency'];
            }
        }

        if (semester_credit_helper::is_settled($row)) {
            return true;
        }

        // A final semester payment settles the published obligation, including prior credits.
        $fee = semester_fees_helper::compute_student_total($programmeid, $academicyearid, $semesterid);
        if (!empty($fee['published']) && (int)$fee['amount'] > 0) {
            $amountminor = (int)$fee['amount'];
            $currency = (string)$fee['currency'];
        } else if ($row && (string)$row->source === 'manual_bill' && (int)$row->amount > 0) {
            // Online checkout collects the balance; retain the full student-specific bill.
            $amountminor = (int)$row->amount;
            $currency = (string)$row->currency;
        }

        if ($row) {
            $ismanuallybilled = (string)$row->source === 'manual_bill';
            $row->status = self::STATUS_PAID;
            $row->paid_at = $now;
            if (!$ismanuallybilled) {
                $row->source = $source;
                $row->reference = trim($reference);
            }
            $row->recordedby = $recordedby;
            $row->amount = (int)$amountminor;
            $row->currency = strtoupper((string)$currency);
            $row->timemodified = $now;
            $DB->update_record('local_btiportal_student_semester_fees', $row);
        } else {
            $DB->insert_record('local_btiportal_student_semester_fees', (object) [
                'userid' => $userid,
                'programmeid' => $programmeid,
                'academicyearid' => $academicyearid,
                'semesterid' => $semesterid,
                'status' => self::STATUS_PAID,
                'amount' => (int)$amountminor,
                'currency' => strtoupper((string)$currency),
                'due_at' => 0,
                'paid_at' => $now,
                'source' => $source,
                'reference' => trim($reference),
                'recordedby' => $recordedby,
                'timecreated' => $now,
                'timemodified' => $now,
            ]);
        }

        $period = self::resolve_current_period($userid);
        if ($period
            && (int)$period['academicyearid'] === $academicyearid
            && (int)$period['semesterid'] === $semesterid) {
            student_fees_helper::sync_legacy_paid_flag($userid, $source, $reference, $recordedby);
        }

        return true;
    }

    /**
     * Create unpaid rows for all programme students (publish path).
     */
    public static function ensure_unpaid_for_programme_period(
        int $programmeid,
        int $academicyearid,
        int $semesterid,
        int $dueat,
        int $amountminor,
        string $currency
    ): int {
        global $DB;

        if (!self::table_exists() || $programmeid <= 0 || $semesterid <= 0) {
            return 0;
        }

        $userids = $DB->get_fieldset_select(
            'local_btiportal_student_profile',
            'userid',
            'programmeid = ? AND userid > 0',
            [$programmeid]
        );
        $now = time();
        $created = 0;
        foreach ($userids as $userid) {
            $userid = (int)$userid;
            if ($userid <= 0) {
                continue;
            }
            $existing = self::get_row($userid, $academicyearid, $semesterid);
            if ($existing) {
                if ((string)$existing->status === self::STATUS_PAID) {
                    continue;
                }
                $existing->amount = $amountminor;
                $existing->currency = strtoupper($currency);
                $existing->due_at = $dueat;
                $existing->timemodified = $now;
                $DB->update_record('local_btiportal_student_semester_fees', $existing);
                continue;
            }
            $DB->insert_record('local_btiportal_student_semester_fees', (object) [
                'userid' => $userid,
                'programmeid' => $programmeid,
                'academicyearid' => $academicyearid,
                'semesterid' => $semesterid,
                'status' => self::STATUS_UNPAID,
                'amount' => $amountminor,
                'currency' => strtoupper($currency),
                'due_at' => $dueat,
                'paid_at' => 0,
                'source' => '',
                'reference' => '',
                'recordedby' => 0,
                'timecreated' => $now,
                'timemodified' => $now,
            ]);
            $created++;
        }
        return $created;
    }

    /**
     * Upgrade: legacy global paid → paid for resolved current semester.
     */
    public static function migrate_legacy_paid_rows(): int {
        global $DB;

        if (!self::table_exists() || !student_fees_helper::table_exists()) {
            return 0;
        }

        $paidusers = $DB->get_records_select(
            'local_btiportal_student_fees',
            "status = ? AND userid > 0",
            [student_fees_helper::STATUS_PAID],
            '',
            'userid,source,reference,paid_at'
        );

        $count = 0;
        foreach ($paidusers as $legacy) {
            $userid = (int)$legacy->userid;
            $period = self::resolve_current_period($userid);
            if (!$period) {
                continue;
            }
            $row = self::get_row($userid, (int)$period['academicyearid'], (int)$period['semesterid']);
            if ($row && (string)$row->status === self::STATUS_PAID) {
                continue;
            }
            $fee = semester_fees_helper::compute_student_total(
                (int)$period['programmeid'],
                (int)$period['academicyearid'],
                (int)$period['semesterid']
            );
            $amount = (int)$fee['amount'];
            $currency = (string)$fee['currency'];
            if ($amount <= 0) {
                $prog = fees_payment_helper::get_programme_fee((int)$period['programmeid']);
                $amount = (int)$prog['amount'];
                $currency = (string)$prog['currency'];
            }

            if ($row) {
                $row->status = self::STATUS_PAID;
                $row->paid_at = (int)($legacy->paid_at ?: time());
                $row->source = (string)($legacy->source ?: student_fees_helper::SOURCE_MIGRATION);
                $row->reference = (string)($legacy->reference ?: 'legacy-migration');
                $row->amount = $amount;
                $row->currency = strtoupper($currency);
                $row->timemodified = time();
                $DB->update_record('local_btiportal_student_semester_fees', $row);
            } else {
                $now = time();
                $DB->insert_record('local_btiportal_student_semester_fees', (object) [
                    'userid' => $userid,
                    'programmeid' => (int)$period['programmeid'],
                    'academicyearid' => (int)$period['academicyearid'],
                    'semesterid' => (int)$period['semesterid'],
                    'status' => self::STATUS_PAID,
                    'amount' => $amount,
                    'currency' => strtoupper($currency),
                    'due_at' => 0,
                    'paid_at' => (int)($legacy->paid_at ?: $now),
                    'source' => (string)($legacy->source ?: student_fees_helper::SOURCE_MIGRATION),
                    'reference' => (string)($legacy->reference ?: 'legacy-migration'),
                    'recordedby' => 0,
                    'timecreated' => $now,
                    'timemodified' => $now,
                ]);
            }
            $count++;
        }
        return $count;
    }

    /** @return array{status:string,paid_at:int,amount:int,currency:string,due_at:int} */
    public static function current_semester_status(int $userid): array {
        $period = self::resolve_current_period($userid);
        if (!$period || !self::table_exists()) {
            $legacy = student_fees_helper::get_status($userid);
            return [
                'status' => $legacy['status'],
                'paid_at' => (int)$legacy['paid_at'],
                'amount' => 0,
                'currency' => semester_fees_helper::DEFAULT_CURRENCY,
                'due_at' => 0,
                'published' => false,
            ];
        }

        $row = self::get_row($userid, (int)$period['academicyearid'], (int)$period['semesterid']);
        $fee = semester_fees_helper::compute_student_total(
            (int)$period['programmeid'],
            (int)$period['academicyearid'],
            (int)$period['semesterid']
        );
        $published = !empty($fee['published']);
        $amount = (int)$fee['amount'];
        $currency = (string)$fee['currency'];
        $dueat = (int)$fee['due_at'];

        if (!$published) {
            if ($row && (string)$row->source === 'manual_bill' && (int)$row->amount > 0) {
                $summary = semester_credit_helper::summary($userid, (int)$period['programmeid'],
                    (int)$period['academicyearid'], (int)$period['semesterid'],
                    (int)$row->amount, strtoupper((string)$row->currency), $row);
                return [
                    'status' => strtolower($summary['status']),
                    'amount_paid' => $summary['amount_paid'],
                    'balance' => $summary['balance'],
                    'paid_at' => (int)$row->paid_at,
                    'amount' => (int)$row->amount,
                    'currency' => strtoupper((string)$row->currency),
                    'due_at' => (int)$row->due_at,
                    'published' => true,
                ];
            }
            $legacy = student_fees_helper::get_status($userid);
            return [
                'status' => $legacy['status'],
                'paid_at' => (int)$legacy['paid_at'],
                'amount' => 0,
                'currency' => semester_fees_helper::DEFAULT_CURRENCY,
                'due_at' => 0,
                'published' => false,
            ];
        }

        if (!$row) {
            $summary = semester_credit_helper::summary($userid, (int)$period['programmeid'],
                (int)$period['academicyearid'], (int)$period['semesterid'], $amount, $currency, null);
            return [
                'status' => strtolower($summary['status']),
                'amount_paid' => $summary['amount_paid'],
                'balance' => $summary['balance'],
                'paid_at' => 0,
                'amount' => $amount,
                'currency' => $currency,
                'due_at' => $dueat,
                'published' => true,
            ];
        }

        $summary = semester_credit_helper::summary($userid, (int)$period['programmeid'],
            (int)$period['academicyearid'], (int)$period['semesterid'],
            (int)($row->amount > 0 ? $row->amount : $amount),
            strtoupper((string)($row->currency ?: $currency)), $row);
        return [
            'status' => strtolower($summary['status']),
            'amount_paid' => $summary['amount_paid'],
            'balance' => $summary['balance'],
            'paid_at' => (int)$row->paid_at,
            'amount' => (int)($row->amount > 0 ? $row->amount : $amount),
            'currency' => strtoupper((string)($row->currency ?: $currency)),
            'due_at' => (int)($row->due_at > 0 ? $row->due_at : $dueat),
            'published' => true,
        ];
    }

    public static function is_semester_paid(int $userid, int $academicyearid, int $semesterid): bool {
        if (!self::table_exists()) {
            return false;
        }
        $period = self::resolve_current_period($userid);
        if ($period && programme_helper::requires_full_programme_tuition_upfront((int)$period['programmeid'])) {
            if (self::has_paid_full_programme_tuition($userid, (int)$period['programmeid'])) {
                return true;
            }
        }
        $row = self::get_row($userid, $academicyearid, $semesterid);
        if (!$period) {
            return semester_credit_helper::is_settled($row);
        }
        $fee = semester_fees_helper::compute_student_total((int)$period['programmeid'], $academicyearid, $semesterid);
        if (empty($fee['published']) && $row && (string)$row->source === 'manual_bill') {
            $fee['amount'] = (int)$row->amount;
            $fee['currency'] = (string)$row->currency;
        }
        $summary = semester_credit_helper::summary($userid, (int)$period['programmeid'], $academicyearid,
            $semesterid, (int)$fee['amount'], (string)$fee['currency'], $row);
        return $summary['status'] === 'Paid';
    }

    /**
     * Short (&lt;1 year) programmes: one paid semester bill at full catalogue tuition covers the programme.
     */
    public static function has_paid_full_programme_tuition(int $userid, int $programmeid): bool {
        global $DB;
        if (!self::table_exists() || $userid <= 0 || $programmeid <= 0) {
            return false;
        }
        if (!programme_helper::requires_full_programme_tuition_upfront($programmeid)) {
            return false;
        }
        $fullminor = (int)programme_fees_helper::get_programme_fees($programmeid)['tuition'];
        if ($fullminor <= 0) {
            return false;
        }
        $rows = $DB->get_records('local_btiportal_student_semester_fees', [
            'userid' => $userid,
            'programmeid' => $programmeid,
            'status' => self::STATUS_PAID,
        ]);
        foreach ($rows as $row) {
            $summary = semester_credit_helper::summary($userid, $programmeid,
                (int)$row->academicyearid, (int)$row->semesterid, $fullminor, (string)$row->currency, $row);
            if ($summary['status'] === 'Paid') {
                return true;
            }
        }
        return false;
    }

    /**
     * All published programme semesters with student obligation state.
     *
     * @return array{items:list,total_outstanding:int,currency:string}
     */
    public static function list_bills_for_user(int $userid): array {
        global $DB;

        $period = self::resolve_current_period($userid);
        if (!$period) {
            return ['items' => [], 'total_outstanding' => 0, 'currency' => semester_fees_helper::DEFAULT_CURRENCY];
        }

        $periods = semester_fees_helper::list_published_periods_for_programme((int)$period['programmeid']);
        if (self::table_exists()) {
            $manualrows = $DB->get_records('local_btiportal_student_semester_fees', [
                'userid' => $userid,
                'programmeid' => (int)$period['programmeid'],
                'source' => 'manual_bill',
            ], 'academicyearid DESC, semesterid DESC');
            $periodkeys = [];
            foreach ($periods as $existingperiod) {
                $periodkeys[(int)$existingperiod['academicyearid'] . ':' . (int)$existingperiod['semesterid']] = true;
            }
            foreach ($manualrows as $manualrow) {
                $key = (int)$manualrow->academicyearid . ':' . (int)$manualrow->semesterid;
                if (isset($periodkeys[$key])) {
                    continue;
                }
                $year = $DB->get_record('local_btiportal_academic_year', ['id' => (int)$manualrow->academicyearid], 'id,name', IGNORE_MISSING);
                $semester = $DB->get_record('local_btiportal_semester', ['id' => (int)$manualrow->semesterid], 'id,name', IGNORE_MISSING);
                $periods[] = [
                    'academicyearid' => (int)$manualrow->academicyearid,
                    'semesterid' => (int)$manualrow->semesterid,
                    'academic_year' => (string)($year->name ?? ''),
                    'semester' => (string)($semester->name ?? ''),
                    'amount' => (int)$manualrow->amount,
                    'currency' => (string)$manualrow->currency,
                    'due_at' => (int)$manualrow->due_at,
                ];
            }
        }
        $now = time();
        $items = [];
        $total = 0;
        $currency = semester_fees_helper::DEFAULT_CURRENCY;

        $upfront = programme_helper::requires_full_programme_tuition_upfront((int)$period['programmeid']);
        $upfrontpaid = $upfront
            && self::has_paid_full_programme_tuition($userid, (int)$period['programmeid']);

        foreach ($periods as $p) {
            $fee = semester_fees_helper::compute_student_total(
                (int)$period['programmeid'],
                (int)$p['academicyearid'],
                (int)$p['semesterid']
            );
            $row = self::get_row($userid, (int)$p['academicyearid'], (int)$p['semesterid']);
            // Keep the displayed obligation and its credit calculation on the same currency and amount.
            $amount = (int)($row && $row->amount > 0 ? $row->amount : $fee['amount']);
            $cur = strtoupper((string)($row->currency ?? $fee['currency'] ?? $currency));
            $summary = semester_credit_helper::summary($userid, (int)$period['programmeid'],
                (int)$p['academicyearid'], (int)$p['semesterid'], $amount, $cur, $row);
            $paid = $summary['status'] === 'Paid' || $upfrontpaid;
            $dueat = (int)($row->due_at ?? $p['due_at'] ?? $fee['due_at']);
            $currency = $cur;

            $iscurrent = (int)$period['academicyearid'] === (int)$p['academicyearid']
                && (int)$period['semesterid'] === (int)$p['semesterid'];
            if ($upfront && !$upfrontpaid && !$iscurrent) {
                $amount = 0;
                $summary = semester_credit_helper::totals(0, 0);
                $paid = false;
            } else if ($upfrontpaid && $summary['status'] !== 'Paid') {
                // The full-programme payment covers the remaining published periods.
                $summary = semester_credit_helper::totals($amount, 0, true);
            }

            $displaystatus = $summary['status'];
            if ($paid) {
                $displaystatus = 'Paid';
            } else if ($displaystatus === 'Unpaid' && $dueat > 0 && $dueat < $now) {
                $displaystatus = 'Overdue';
            }

            if (!$paid && $amount > 0) {
                $total += $summary['balance'];
            }

            $items[] = [
                'academicyearid' => (int)$p['academicyearid'],
                'semesterid' => (int)$p['semesterid'],
                'academic_year' => (string)$p['academic_year'],
                'semester' => (string)$p['semester'],
                'amount' => $amount,
                'amount_paid' => $summary['amount_paid'],
                'balance' => $summary['balance'],
                'currency' => $cur,
                'due_at' => $dueat,
                'status' => $displaystatus,
                'is_current' => $iscurrent,
                'full_programme_payment' => $upfront && $iscurrent && !$upfrontpaid,
            ];
        }

        self::ensure_current_period_bill_row($userid, $period, $items, $total, $currency);

        return ['items' => $items, 'total_outstanding' => $total, 'currency' => $currency];
    }

    /**
     * Profile semester may have published fees while list_published_periods only lists other cohorts.
     */
    private static function ensure_current_period_bill_row(
        int $userid,
        array $period,
        array &$items,
        int &$total,
        string &$currency
    ): void {
        global $DB;

        $ay = (int)$period['academicyearid'];
        $sem = (int)$period['semesterid'];
        $prog = (int)$period['programmeid'];

        foreach ($items as &$item) {
            if ((int)$item['academicyearid'] === $ay && (int)$item['semesterid'] === $sem) {
                $item['is_current'] = true;
                return;
            }
        }
        unset($item);

        $fee = semester_fees_helper::compute_student_total($prog, $ay, $sem);
        if (empty($fee['published']) || (int)$fee['amount'] <= 0) {
            return;
        }

        $year = $DB->get_record('local_btiportal_academic_year', ['id' => $ay], 'id,name', IGNORE_MISSING);
        $sement = $DB->get_record('local_btiportal_semester', ['id' => $sem], 'id,name', IGNORE_MISSING);
        $row = self::get_row($userid, $ay, $sem);
        $amount = (int)($row && $row->amount > 0 ? $row->amount : $fee['amount']);
        $cur = strtoupper((string)($row->currency ?? $fee['currency'] ?? $currency));
        $summary = semester_credit_helper::summary($userid, $prog, $ay, $sem, $amount, $cur, $row);
        $paid = $summary['status'] === 'Paid';
        $dueat = (int)($row->due_at ?? $fee['due_at']);

        $displaystatus = $summary['status'];
        if ($paid) {
            $displaystatus = 'Paid';
        } else if ($displaystatus === 'Unpaid' && $dueat > 0 && $dueat < time()) {
            $displaystatus = 'Overdue';
        }

        if (!$paid) {
            $total += $summary['balance'];
        }
        $currency = $cur;

        $items[] = [
            'academicyearid' => $ay,
            'semesterid' => $sem,
            'academic_year' => $year ? (string)$year->name : '',
            'semester' => $sement ? (string)$sement->name : '',
            'amount' => $amount,
            'amount_paid' => $summary['amount_paid'],
            'balance' => $summary['balance'],
            'currency' => $cur,
            'due_at' => $dueat,
            'status' => $displaystatus,
            'is_current' => true,
        ];
    }
}
