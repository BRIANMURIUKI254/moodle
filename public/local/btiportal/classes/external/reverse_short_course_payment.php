<?php
namespace local_btiportal\external;

defined('MOODLE_INTERNAL') || die();

use core_external\external_api;
use core_external\external_function_parameters;
use core_external\external_single_structure;
use core_external\external_value;
use local_btiportal\admissions_application_helper;
use local_btiportal\programme_cohort_helper;
use local_btiportal\registration_fee_admin_helper;
use local_btiportal\semester_manual_payment_helper;
use local_btiportal\short_course_payment_helper as ledger;

/** Cancel an offline payment recorded by mistake. The entry and the reason stay in the history. */
class reverse_short_course_payment extends external_api {
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'paymentid' => new external_value(PARAM_INT, 'Payment id; zero to cancel the registration fee'),
            'reason' => new external_value(PARAM_TEXT, 'Why it is cancelled'),
            'key' => new external_value(PARAM_ALPHANUMEXT, 'Unique submission key'),
            'userid' => new external_value(PARAM_INT, 'Student, when cancelling the registration fee', VALUE_DEFAULT, 0),
            'feetype' => new external_value(PARAM_ALPHA, 'course or semester: which list the payment id is from', VALUE_DEFAULT, 'course'),
        ]);
    }

    public static function execute(int $paymentid, string $reason, string $key, int $userid = 0,
            string $feetype = 'course'): array {
        global $DB, $USER;
        $context = \context_system::instance();
        self::validate_context($context);
        require_capability('local/btiportal:managestudentfees', $context);
        $p = self::validate_parameters(self::execute_parameters(),
            ['paymentid' => $paymentid, 'reason' => $reason, 'key' => $key, 'userid' => $userid,
                'feetype' => $feetype]);
        if ($p['paymentid'] === 0) {
            require_capability('local/btiportal:reverseregistrationpayment', $context);
            $intake = programme_cohort_helper::get(ledger::intake_for_student($p['userid']));
            $programmeid = (int)($intake['programmeid'] ?? get_short_course_payments::semester_programme($p['userid']));
            $app = $programmeid > 0 ? admissions_application_helper::get_for_user($p['userid'], $programmeid) : null;
            $reference = $app ? (string)$app->applicationreference : '';
            $result = $reference !== '' && registration_fee_admin_helper::active_payment($reference)
                ? registration_fee_admin_helper::reverse($reference, $p['key'], $p['reason'], (int)$USER->id)
                : ['ok' => false, 'errors' => [['message' => 'There is no office payment to cancel.']]];
            return get_short_course_payments::view($p['userid'],
                empty($result['ok']) ? ($result['errors'][0]['message'] ?? 'Payment was not cancelled.') : '');
        }
        if ($p['feetype'] === 'semester') {
            $userid = (int)$DB->get_field(semester_manual_payment_helper::TABLE, 'userid',
                ['id' => $p['paymentid'], 'eventtype' => 'payment']);
            $result = semester_manual_payment_helper::reverse($p['paymentid'], $p['reason'], $p['key'], (int)$USER->id);
            return get_short_course_payments::view($userid,
                empty($result['ok']) ? ($result['errors'][0]['message'] ?? 'Payment was not cancelled.') : '');
        }
        $userid = (int)$DB->get_field(ledger::TABLE, 'userid', ['id' => $p['paymentid'], 'eventtype' => 'payment']);
        $result = ledger::reverse($p['paymentid'], $p['reason'], $p['key'], (int)$USER->id);
        return get_short_course_payments::view($userid,
            empty($result['ok']) ? ($result['errors'][0]['message'] ?? 'Payment was not cancelled.') : '');
    }

    public static function execute_returns(): external_single_structure {
        return get_short_course_payments::execute_returns();
    }
}
