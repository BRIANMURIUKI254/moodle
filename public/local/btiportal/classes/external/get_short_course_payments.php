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
use local_btiportal\short_course_run_helper;

/** One student's short-course fee, balance and offline payment history, for fee staff. */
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
        $out = ['ok' => $error === '', 'message' => $error, 'shortcourse' => false, 'intakeid' => 0, 'intakename' => '',
            'programmename' => '', 'currency' => '', 'total' => 0, 'deposit' => 0, 'paid' => 0, 'balance' => 0, 'payments' => [],
            'registration' => ['fee' => 0, 'currency' => '', 'paid' => false, 'paiddate' => '', 'method' => '', 'reference' => '',
                'recordedby' => '', 'canreverse' => false]];
        $intakeid = ledger::intake_for_student($userid);
        $intake = $intakeid > 0 ? programme_cohort_helper::get($intakeid) : null;
        if (!$intake) {
            return $out;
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
            ]), 'Offline payments, oldest first'),
        ]);
    }
}
