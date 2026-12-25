<?php
namespace local_btiportal;

defined('MOODLE_INTERNAL') || die();

/** Audited corrections to unpaid, student-specific semester bills. */
class semester_bill_correction_helper {
    public const TABLE = 'local_btiportal_bill_audit';

    public static function correct(int $userid, int $yearid, int $semesterid, string $action,
            int $amount, string $currency, int $dueat, string $reason, int $actorid): array {
        global $DB;
        if ($actorid <= 0 || !has_capability('local/btiportal:managestudentfees', \context_system::instance(), $actorid)) {
            return self::error('You are not authorised to correct student bills.');
        }
        if (!in_array($action, ['edit', 'void'], true) || trim($reason) === '') {
            return self::error('Select an action and enter a reason.');
        }
        $row = student_semester_fees_helper::get_row($userid, $yearid, $semesterid);
        if (!$row || (string)$row->source !== 'manual_bill' || (string)$row->status !== 'unpaid'
                || (int)$row->paid_at > 0 || (int)$row->amount <= 0) {
            return self::error('Only unpaid student-specific bills can be corrected.');
        }
        $profile = student_profile_helper::get_by_userid($userid);
        if (!$profile || (int)$profile['programmeid'] !== (int)$row->programmeid
                || semester_fees_helper::has_published_schedule((int)$row->programmeid, $yearid, $semesterid)) {
            return self::error('This bill requires programme fee reconciliation.');
        }
        // Preserve all payment history and require finance reconciliation for any credited bill.
        $payments = $DB->record_exists(semester_manual_payment_helper::TABLE, [
            'userid' => $userid, 'programmeid' => $row->programmeid,
            'academicyearid' => $yearid, 'semesterid' => $semesterid,
        ]);
        try {
            $credit = semester_credit_helper::initial_credit($userid, (int)$row->programmeid, $yearid,
                $semesterid, (string)$row->currency);
        } catch (\DomainException $e) {
            return self::error('Reconcile existing payments before correcting this bill.');
        }
        if ($payments || $credit > 0) {
            return self::error('This bill has payment history. Reconcile payments before correcting it.');
        }
        $transaction = $DB->start_delegated_transaction();
        $before = json_encode($row, JSON_THROW_ON_ERROR);
        if ($action === 'edit') {
            $result = semester_manual_payment_helper::set_manual_bill(
                $userid, $yearid, $semesterid, $amount, $currency, $dueat, $actorid, true
            );
            if (empty($result['ok'])) {
                $transaction->allow_commit();
                return $result;
            }
            $after = json_encode(student_semester_fees_helper::get_row($userid, $yearid, $semesterid), JSON_THROW_ON_ERROR);
        } else {
            $DB->delete_records('local_btiportal_student_semester_fees', ['id' => $row->id]);
            $after = null;
        }
        $DB->insert_record(self::TABLE, (object)[
            'userid' => $userid, 'programmeid' => $row->programmeid, 'academicyearid' => $yearid,
            'semesterid' => $semesterid, 'billid' => $row->id, 'action' => $action,
            'beforedata' => $before, 'afterdata' => $after, 'reason' => trim($reason),
            'recordedby' => $actorid, 'timecreated' => time(),
        ]);
        $transaction->allow_commit();
        return ['ok' => true];
    }

    public static function history(int $userid, int $yearid, int $semesterid): array {
        global $DB;
        return $DB->get_records(self::TABLE, [
            'userid' => $userid, 'academicyearid' => $yearid, 'semesterid' => $semesterid,
        ], 'timecreated DESC, id DESC');
    }

    private static function error(string $message): array {
        return ['ok' => false, 'errors' => [['field' => '', 'message' => $message]]];
    }
}
