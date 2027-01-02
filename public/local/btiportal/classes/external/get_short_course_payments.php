<?php
namespace local_btiportal\external;

defined('MOODLE_INTERNAL') || die();

use core_external\external_api;
use core_external\external_function_parameters;
use core_external\external_multiple_structure;
use core_external\external_single_structure;
use core_external\external_value;
use local_btiportal\admissions_application_helper;
use local_btiportal\admissions_payment_helper;
use local_btiportal\programme_cohort_helper;
use local_btiportal\programme_fees_helper;
use local_btiportal\registration_fee_admin_helper;
use local_btiportal\short_course_payment_helper as ledger;
use local_btiportal\semester_manual_payment_helper;
use local_btiportal\short_course_run_helper;
use local_btiportal\student_fees_helper;
use local_btiportal\fees_gate_helper;
use local_btiportal\student_intake_helper;
use local_btiportal\student_profile_helper;
use local_btiportal\student_semester_fees_helper;

/** One student's course or semester fees, balance and offline payment history, for fee staff. */
class get_short_course_payments extends external_api {
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'userid' => new external_value(PARAM_INT, 'Student Moodle user id'),
        ]);
    }

    public static function execute(int $userid): array {
        $context = \context_system::instance();
        self::validate_context($context);
        require_capability('local/btiportal:managestudentfees', $context);
        $params = self::validate_parameters(self::execute_parameters(), ['userid' => $userid]);
        return self::view((int)$params['userid']);
    }

    /** Shared by the record and reverse functions, so the portal always shows the saved state. */
    public static function view(int $userid, string $error = ''): array {
        global $DB;
        $out = ['ok' => $error === '', 'message' => $error, 'shortcourse' => false,
            'semesterbased' => false, 'locked' => false, 'semesters' => [], 'intakeid' => 0, 'intakename' => '',
            'programmename' => '', 'currency' => '', 'total' => 0, 'deposit' => 0, 'paid' => 0, 'balance' => 0, 'payments' => [],
            'registration' => ['fee' => 0, 'currency' => '', 'paid' => false, 'paiddate' => '', 'method' => '', 'reference' => '',
                'recordedby' => '', 'canreverse' => false]];
        $intakeid = ledger::intake_for_student($userid);
        $intake = $intakeid > 0 ? programme_cohort_helper::get($intakeid) : null;
        if (!$intake) {
            return self::semester_view($userid, $out);
        }
        $out['shortcourse'] = true;
        $out['intakeid'] = $intakeid;
        $out['intakename'] = (string)$intake['name'];
        $out['programmename'] = (string)$DB->get_field('local_btiportal_programme', 'name', ['id' => (int)$intake['programmeid']]);
        $out['registration'] = self::registration($userid, (int)$intake['programmeid'], $intakeid);
        if (!short_course_run_helper::get_for_intake($intakeid)) {
            return $out;
        }
        try {
            $summary = ledger::summary($userid, $intakeid);
        } catch (\DomainException $e) {
            return array_merge($out, ['ok' => false, 'message' => $error !== '' ? $error : $e->getMessage()]);
        }
        $out['currency'] = strtoupper((string)$summary['currency']);
        $out['total'] = (int)$summary['amount'];
        $out['deposit'] = (int)$summary['deposit_amount'];
        $out['paid'] = (int)$summary['amount_paid'];
        $out['balance'] = (int)$summary['balance'];

        $events = ledger::events($userid, $intakeid);
        $reversals = [];
        foreach ($events as $event) {
            if ($event->eventtype === 'reversal') {
                $reversals[(int)$event->relatedpaymentid] = $event;
            }
        }
        foreach ($events as $event) {
            if ($event->eventtype !== 'payment') {
                continue;
            }
            $staff = \core_user::get_user((int)$event->recordedby);
            $reversal = $reversals[(int)$event->id] ?? null;
            $out['payments'][] = [
                'id' => (int)$event->id,
                'amount' => (int)$event->amount,
                'method' => (string)$event->method,
                'reference' => (string)$event->reference,
                'note' => (string)$event->note,
                'paiddate' => gmdate('Y-m-d', (int)$event->paidat),
                'recordedby' => $staff ? fullname($staff) : '',
                'reversed' => $reversal !== null,
                'reversereason' => $reversal ? (string)$reversal->note : '',
            ];
        }
        return $out;
    }

    /** The semester-based programme this student is on, or zero. */
    public static function semester_programme(int $userid): int {
        $programmeid = (int)(student_profile_helper::get_by_userid($userid)['programmeid'] ?? 0);
        return $programmeid > 0 && !short_course_run_helper::is_short_programme($programmeid) ? $programmeid : 0;
    }

    /** Semester-based students owe one bill per semester, the same bills they see on their own Fees page. */
    private static function semester_view(int $userid, array $out): array {
        global $DB;
        $programmeid = self::semester_programme($userid);
        if ($programmeid <= 0) {
            return $out;
        }
        $intakeid = student_intake_helper::resolve_programme_cohort_id($userid);
        $intake = $intakeid > 0 ? programme_cohort_helper::get($intakeid) : null;
        $out['semesterbased'] = true;
        $out['locked'] = !fees_gate_helper::access_allowed($userid);
        $out['intakeid'] = $intakeid;
        $out['intakename'] = (string)($intake['name'] ?? '');
        $out['programmename'] = (string)$DB->get_field('local_btiportal_programme', 'name', ['id' => $programmeid]);
        $out['registration'] = self::registration($userid, $programmeid, $intakeid);
        foreach (student_semester_fees_helper::list_bills_for_user($userid)['items'] as $bill) {
            if ((int)$bill['amount'] <= 0) {
                continue;
            }
            $out['semesters'][] = [
                'academicyearid' => (int)$bill['academicyearid'],
                'semesterid' => (int)$bill['semesterid'],
                'name' => trim($bill['academic_year'] . ' ' . $bill['semester']),
                'current' => (bool)$bill['is_current'],
                'currency' => (string)$bill['currency'],
                'total' => (int)$bill['amount'],
                'paid' => (int)$bill['amount_paid'],
                'balance' => (int)$bill['balance'],
                'status' => (string)$bill['status'],
            ];
        }
        if (!semester_manual_payment_helper::table_exists()) {
            return $out;
        }
        $events = $DB->get_records(semester_manual_payment_helper::TABLE,
            ['userid' => $userid, 'programmeid' => $programmeid], 'timecreated ASC, id ASC');
        $reversals = [];
        foreach ($events as $event) {
            if ($event->eventtype === 'reversal') {
                $reversals[(int)$event->relatedpaymentid] = (string)$event->note;
            }
        }
        foreach ($events as $event) {
            if ($event->eventtype !== 'payment') {
                continue;
            }
            $staff = \core_user::get_user((int)$event->recordedby);
            $year = (string)$DB->get_field('local_btiportal_academic_year', 'name', ['id' => (int)$event->academicyearid]);
            $semester = (string)$DB->get_field('local_btiportal_semester', 'name', ['id' => (int)$event->semesterid]);
            $out['payments'][] = [
                'id' => (int)$event->id,
                'amount' => (int)$event->amount,
                'method' => (string)$event->method,
                'reference' => (string)$event->reference,
                'note' => (string)$event->note,
                'paiddate' => gmdate('Y-m-d', (int)$event->paidat),
                'recordedby' => $staff ? fullname($staff) : '',
                'reversed' => isset($reversals[(int)$event->id]),
                'reversereason' => $reversals[(int)$event->id] ?? '',
                'currency' => (string)$event->currency,
                'semester' => trim($year . ' ' . $semester),
            ];
        }
        return $out;
    }

    /**
     * Record money for one semester. Paying the current semester in full opens the student's classes,
     * so they are also placed in the programme's Moodle course, as Mark fees paid does.
     */
    public static function record_semester(array $p, int $paidat, int $actorid): string {
        global $DB;
        $programmeid = self::semester_programme($p['userid']);
        if ($programmeid <= 0) {
            return 'This student is not on a semester-based programme.';
        }
        $lock = \core\lock\lock_config::get_lock_factory('local_btiportal_semester_payment')->get_lock((string)$p['userid'], 10);
        if (!$lock) {
            return 'Another payment is being processed. Please retry.';
        }
        try {
            $reference = trim($p['reference']);
            $period = ['userid' => $p['userid'], 'academicyearid' => $p['academicyearid'], 'semesterid' => $p['semesterid']];
            foreach ($DB->get_records(semester_manual_payment_helper::TABLE, $period + ['eventtype' => 'payment']) as $paid) {
                if ($reference !== '' && $paid->method === $p['method'] && $paid->idempotencykey !== $p['key']
                        && strcasecmp((string)$paid->reference, $reference) === 0
                        && !$DB->record_exists(semester_manual_payment_helper::TABLE,
                            ['eventtype' => 'reversal', 'relatedpaymentid' => $paid->id])) {
                    return 'This receipt number is already recorded for this semester.';
                }
            }
            $result = semester_manual_payment_helper::record($period + ['amount' => $p['amount'], 'method' => $p['method'],
                'reference' => $reference, 'note' => trim($p['note']), 'paidat' => $paidat,
                'idempotencykey' => $p['key']], $actorid);
            if (empty($result['ok'])) {
                return $result['errors'][0]['message'] ?? 'Payment was not recorded.';
            }
            if (student_semester_fees_helper::is_current_semester_paid($p['userid'])) {
                student_fees_helper::enrol_programme_container_public($p['userid']);
            }
            return '';
        } finally {
            $lock->release();
        }
    }

    /** The registration fee is separate from the course fee and never lowers its balance. */
    private static function registration(int $userid, int $programmeid, int $intakeid): array {
        $app = admissions_application_helper::get_for_user($userid, $programmeid);
        $due = programme_fees_helper::resolve_fee_amount($programmeid, admissions_payment_helper::FEE_REGISTRATION,
            $app ? (int)($app->assignedcohortid ?: $app->requestedcohortid) : $intakeid);
        $paid = $app && (int)$app->registrationpaid === 1;
        $office = $paid ? registration_fee_admin_helper::active_payment((string)$app->applicationreference) : null;
        $staff = $office ? \core_user::get_user((int)$office->recordedby) : null;
        return [
            'fee' => $office ? (int)$office->amount : (int)$due['amount'],
            'currency' => strtoupper((string)($office ? $office->currency : $due['currency'])),
            'paid' => $paid,
            'paiddate' => $paid && (int)$app->registrationpaidat > 0 ? gmdate('Y-m-d', (int)$app->registrationpaidat) : '',
            'method' => $office ? (string)$office->method : ($paid ? 'online' : ''),
            'reference' => $office ? (string)$office->reference : '',
            'recordedby' => $staff ? fullname($staff) : '',
            'canreverse' => $office !== null
                && has_capability('local/btiportal:reverseregistrationpayment', \context_system::instance()),
        ];
    }

    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'ok' => new external_value(PARAM_BOOL, 'Success'),
            'message' => new external_value(PARAM_TEXT, 'Why it failed, when it did'),
            'shortcourse' => new external_value(PARAM_BOOL, 'The student is placed in a short-course intake'),
            'semesterbased' => new external_value(PARAM_BOOL, 'The student is on a semester-based programme'),
            'locked' => new external_value(PARAM_BOOL, 'Classes stay closed until the current semester is fully paid'),
            'semesters' => new external_multiple_structure(new external_single_structure([
                'academicyearid' => new external_value(PARAM_INT, 'Academic year id'),
                'semesterid' => new external_value(PARAM_INT, 'Semester id'),
                'name' => new external_value(PARAM_TEXT, 'Year and semester'),
                'current' => new external_value(PARAM_BOOL, 'The student is in this semester now'),
                'currency' => new external_value(PARAM_TEXT, 'Currency code'),
                'total' => new external_value(PARAM_INT, 'Semester fee, minor units'),
                'paid' => new external_value(PARAM_INT, 'Everything confirmed, minor units'),
                'balance' => new external_value(PARAM_INT, 'Outstanding, minor units'),
                'status' => new external_value(PARAM_TEXT, 'Paid, Partial, Unpaid, Overdue or Review'),
            ]), 'Semester bills; empty for short courses'),
            'intakeid' => new external_value(PARAM_INT, 'Intake id'),
            'intakename' => new external_value(PARAM_TEXT, 'Intake name'),
            'programmename' => new external_value(PARAM_TEXT, 'Course name'),
            'currency' => new external_value(PARAM_TEXT, 'Currency code'),
            'total' => new external_value(PARAM_INT, 'Total fee, minor units; zero when no fee is saved'),
            'deposit' => new external_value(PARAM_INT, 'Required first payment, minor units'),
            'paid' => new external_value(PARAM_INT, 'Everything confirmed, online and offline, minor units'),
            'balance' => new external_value(PARAM_INT, 'Outstanding balance, minor units'),
            'registration' => new external_single_structure([
                'fee' => new external_value(PARAM_INT, 'Registration fee, minor units; zero when none is set'),
                'currency' => new external_value(PARAM_TEXT, 'Currency code'),
                'paid' => new external_value(PARAM_BOOL, 'Paid, online or at the office'),
                'paiddate' => new external_value(PARAM_TEXT, 'Day paid, YYYY-MM-DD'),
                'method' => new external_value(PARAM_TEXT, 'online, cash, mpesa, bank_transfer, cheque or other'),
                'reference' => new external_value(PARAM_TEXT, 'Receipt or transaction code'),
                'recordedby' => new external_value(PARAM_TEXT, 'Staff member'),
                'canreverse' => new external_value(PARAM_BOOL, 'This user may cancel it'),
            ]),
            'payments' => new external_multiple_structure(new external_single_structure([
                'id' => new external_value(PARAM_INT, 'Payment id'),
                'amount' => new external_value(PARAM_INT, 'Minor units'),
                'method' => new external_value(PARAM_TEXT, 'cash, mpesa, bank_transfer, cheque or other'),
                'reference' => new external_value(PARAM_TEXT, 'Receipt or transaction code'),
                'note' => new external_value(PARAM_TEXT, 'Note'),
                'paiddate' => new external_value(PARAM_TEXT, 'Day paid, YYYY-MM-DD'),
                'recordedby' => new external_value(PARAM_TEXT, 'Staff member'),
                'reversed' => new external_value(PARAM_BOOL, 'Cancelled, so not counted'),
                'reversereason' => new external_value(PARAM_TEXT, 'Why it was cancelled'),
                'currency' => new external_value(PARAM_TEXT, 'Currency, for semester payments', VALUE_DEFAULT, ''),
                'semester' => new external_value(PARAM_TEXT, 'Year and semester, for semester payments', VALUE_DEFAULT, ''),
            ]), 'Offline payments, oldest first'),
        ]);
    }
}
