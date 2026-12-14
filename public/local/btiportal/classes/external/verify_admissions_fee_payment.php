<?php
namespace local_btiportal\external;

defined('MOODLE_INTERNAL') || die();

use core_external\external_api;
use core_external\external_function_parameters;
use core_external\external_single_structure;
use core_external\external_value;
use local_btiportal\fees_payment_helper;

/**
 * CMS: verify Paystack and complete registration/course fee (idempotent).
 */
class verify_admissions_fee_payment extends external_api {
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'reference' => new external_value(PARAM_TEXT, 'Moodle/Paystack payment reference'),
        ]);
    }

    public static function execute(string $reference): array {
        $context = \context_system::instance();
        self::validate_context($context);
        require_capability('local/btiportal:managestudentfees', $context);

        $params = self::validate_parameters(self::execute_parameters(), ['reference' => $reference]);
        $reference = trim($params['reference']);
        if ($reference === '') {
            throw new \invalid_parameter_exception('Reference is required');
        }

        $result = fees_payment_helper::verify_and_complete($reference, true);
        if (!$result['ok']) {
            throw new \invalid_parameter_exception($result['errors'][0]['message'] ?? 'Verification failed');
        }

        return [
            'ok' => true,
            'verified' => !empty($result['verified']),
            'paid' => !empty($result['paid']),
        ];
    }

    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'ok' => new external_value(PARAM_BOOL, 'Success'),
            'verified' => new external_value(PARAM_BOOL, 'Paystack reported success'),
            'paid' => new external_value(PARAM_BOOL, 'Fee recorded in Moodle'),
        ]);
    }
}