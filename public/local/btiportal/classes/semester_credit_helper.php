<?php
namespace local_btiportal;

defined('MOODLE_INTERNAL') || die();

/** Calculate a semester obligation using the verified admissions deposit. */
class semester_credit_helper {
    /** @return array{amount:int,amount_paid:int,balance:int,status:string} */
    public static function totals(int $amount, int $credit, bool $settled = false): array {
        $amount = max(0, $amount);
        $paid = $settled ? $amount : min($amount, max(0, $credit));
        $balance = $amount - $paid;
        return [
            'amount' => $amount,
            'amount_paid' => $paid,
            'balance' => $balance,
            'status' => $amount > 0 && $balance === 0 ? 'Paid' : ($paid > 0 ? 'Partial' : 'Unpaid'),
        ];
    }

    /**
     * Read successful initial-course payments for this intake's first semester.
     * Registration payments and payments for other intakes are excluded.
     */
    public static function initial_credit(int $userid, int $programmeid, int $yearid, int $semesterid, string $currency): int {
        global $DB;
        if ($userid <= 0 || $programmeid <= 0 || $yearid <= 0 || $semesterid <= 0
                || !fees_payment_helper::attempts_table_exists()
                || !admissions_payment_helper::attempt_has_admissions_fields()) {
            return 0;
        }
        $sql = "SELECT a.id, a.amount, a.currency, a.creditamount, a.creditcurrency
                  FROM {local_btiportal_fees_payment_attempt} a
             LEFT JOIN {local_btiportal_admissions_application} app ON app.applicationreference = a.applicationreference
                  JOIN {local_btiportal_programme_cohort} c
                    ON c.id = COALESCE(NULLIF(a.cohortid, 0), NULLIF(app.assignedcohortid, 0), app.requestedcohortid)
                 WHERE a.userid = :userid AND a.programmeid = :programme
                   AND a.feetype = :feetype AND a.status = :status
                   AND c.programmeid = :cohortprogramme
                   AND (EXISTS (SELECT 1 FROM {local_btiportal_intake_period} p
                                 WHERE p.programmecohortid = c.id AND p.yearofstudy = 1
                                   AND p.semestersequence = 1 AND p.academicyearid = :periodyear
                                   AND p.semesterid = :periodsemester)
                        OR (c.academicyearid = :yearid AND c.semesterid = :semesterid
                            AND NOT EXISTS (SELECT 1 FROM {local_btiportal_intake_period} p
                                             WHERE p.programmecohortid = c.id)))";
        $rows = $DB->get_records_sql($sql, [
            'userid' => $userid, 'programme' => $programmeid,
            'feetype' => admissions_payment_helper::FEE_COURSE, 'status' => fees_payment_helper::STATUS_SUCCESS,
            'cohortprogramme' => $programmeid, 'yearid' => $yearid, 'semesterid' => $semesterid,
            'periodyear' => $yearid, 'periodsemester' => $semesterid,
        ]);
        $total = 0;
        foreach ($rows as $row) {
            // Use the amount saved in the fee currency at checkout when available.
            $amount = (int)$row->creditamount > 0 ? (int)$row->creditamount : (int)$row->amount;
            $from = strtoupper((string)((int)$row->creditamount > 0 ? $row->creditcurrency : $row->currency));
            if ($from !== strtoupper($currency)) {
                throw new \DomainException('An initial payment requires currency reconciliation before billing.');
            }
            $total += max(0, $amount);
        }
        return $total;
    }

    /** Old intake-finalization rows marked the entire semester paid without a semester payment. */
    public static function is_settled(?\stdClass $row): bool {
        return $row && (string)$row->status === student_semester_fees_helper::STATUS_PAID
            && !str_starts_with((string)($row->reference ?? ''), 'intake:');
    }

    public static function summary(int $userid, int $programmeid, int $yearid, int $semesterid,
            int $amount, string $currency, ?\stdClass $row): array {
        if (self::is_settled($row)) {
            return self::totals($amount, 0, true);
        }
        try {
            $credit = self::initial_credit($userid, $programmeid, $yearid, $semesterid, $currency);
            // Offline finance entries are stored separately from Paystack attempts and
            // the legacy paid flag. They reduce the same published bill balance.
            $credit += semester_manual_payment_helper::credit($userid, $programmeid, $yearid, $semesterid, $currency);
            if ($credit === 0 && $row && str_starts_with((string)($row->reference ?? ''), 'intake:')) {
                throw new \DomainException('The admission payment needs finance reconciliation.');
            }
            return self::totals($amount, $credit);
        } catch (\DomainException $e) {
            // An unknown balance must not be offered for online collection.
            return ['amount' => max(0, $amount), 'amount_paid' => 0, 'balance' => 0, 'status' => 'Review'];
        }
    }
}
