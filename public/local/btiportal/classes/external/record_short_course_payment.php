<?php
namespace local_btiportal\external;

defined('MOODLE_INTERNAL') || die();

use core_external\external_api;
use core_external\external_function_parameters;
use core_external\external_single_structure;
use core_external\external_value;
use local_btiportal\programme_cohort_helper;
use local_btiportal\registration_fee_admin_helper;
use local_btiportal\short_course_payment_helper as ledger;

/** Record cash, M-Pesa, bank or cheque money received outside the website. */
class record_short_course_payment extends external_api {
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'userid' => new external_value(PARAM_INT, 'Student Moodle user id'),
            'intakeid' => new external_value(PARAM_INT, 'Intake the fee belongs to'),
            'amount' => new external_value(PARAM_INT, 'Minor units; ignored for the registration fee, which is fixed'),
            'method' => new external_value(PARAM_ALPHANUMEXT, 'cash, mpesa, bank_transfer, cheque or other'),
            'paiddate' => new external_value(PARAM_TEXT, 'Day paid, YYYY-MM-DD'),
            'key' => new external_value(PARAM_ALPHANUMEXT, 'Unique submission key, so a retry cannot pay twice'),
            'reference' => new external_value(PARAM_TEXT, 'Receipt or transaction code', VALUE_DEFAULT, ''),
            'note' => new external_value(PARAM_TEXT, 'Note', VALUE_DEFAULT, ''),
            'feetype' => new external_value(PARAM_ALPHA, 'course or registration', VALUE_DEFAULT, 'course'),
        ]);
    }

    public static function execute(int $userid, int $intakeid, int $amount, string $method, string $paiddate,
            string $key, string $reference = '', string $note = '', string $feetype = 'course'): array {
        global $USER;
        $context = \context_system::instance();
        self::validate_context($context);
        require_capability('local/btiportal:managestudentfees', $context);
        $p = self::validate_parameters(self::execute_parameters(), ['userid' => $userid, 'intakeid' => $intakeid,
            'amount' => $amount, 'method' => $method, 'paiddate' => $paiddate, 'key' => $key,
            'reference' => $reference, 'note' => $note, 'feetype' => $feetype]);
        $reference = trim($p['reference']);
        $paidat = \DateTimeImmutable::createFromFormat('!Y-m-d', $p['paiddate'], new \DateTimeZone('UTC'));
        if (!$paidat || $paidat->format('Y-m-d') !== $p['paiddate']) {
            return get_short_course_payments::view($p['userid'], 'Enter a valid payment date.');
        }
        if ($p['feetype'] === 'registration') {
            $intakeid = ledger::intake_for_student($p['userid']);
            if ($intakeid <= 0 || $intakeid !== $p['intakeid']) {
                return get_short_course_payments::view($p['userid'], 'The student is not placed in this short-course intake.');
            }
            $result = registration_fee_admin_helper::mark_for_student($p['userid'],
                (int)programme_cohort_helper::get($intakeid)['programmeid'], $intakeid, $p['method'], $reference,
                trim($p['note']), $paidat->getTimestamp(), $p['key'], (int)$USER->id);
            return get_short_course_payments::view($p['userid'],
                empty($result['ok']) ? ($result['errors'][0]['message'] ?? 'Payment was not recorded.') : '');
        }
        foreach (get_short_course_payments::view($p['userid'])['payments'] as $payment) {
            if ($reference !== '' && !$payment['reversed'] && $payment['method'] === $p['method']
                    && strcasecmp($payment['reference'], $reference) === 0 && !self::is_retry($p['key'], $payment['id'])) {
                return get_short_course_payments::view($p['userid'], 'This receipt number is already recorded for this student.');
            }
        }
        $result = ledger::record($p['userid'], $p['intakeid'], $p['amount'], $p['method'], $reference,
            trim($p['note']), $paidat->getTimestamp(), $p['key'], (int)$USER->id);
        return get_short_course_payments::view($p['userid'],
            empty($result['ok']) ? ($result['errors'][0]['message'] ?? 'Payment was not recorded.') : '');
    }

    /** The same submission arriving again is confirmed by the ledger, not refused as a duplicate receipt. */
    private static function is_retry(string $key, int $paymentid): bool {
        global $DB;
        return $DB->record_exists(ledger::TABLE, ['id' => $paymentid, 'idempotencykey' => $key]);
    }

    public static function execute_returns(): external_single_structure {
        return get_short_course_payments::execute_returns();
    }
}
