<?php
namespace local_btiportal\external;

defined('MOODLE_INTERNAL') || die();

use core_external\external_api;
use core_external\external_function_parameters;
use core_external\external_single_structure;
use core_external\external_value;
use local_btiportal\admissions_payment_helper;

/**
 * CMS: start registration or initial course fee checkout (server-defined amount).
 */
class initialize_admissions_fee_payment extends external_api {
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'userid' => new external_value(PARAM_INT, 'Applicant Moodle user id'),
            'application_reference' => new external_value(PARAM_TEXT, 'BTI application reference'),
            'programmeid' => new external_value(PARAM_INT, 'local_btiportal_programme.id'),
            'fee_type' => new external_value(PARAM_ALPHANUMEXT, 'registration|course'),
            'requested_intake_id' => new external_value(
                PARAM_INT,
                'local_btiportal_programme_cohort.id (admissions intake)',
                VALUE_DEFAULT,
                0
            ),
            'requested_cohort_id' => new external_value(
                PARAM_INT,
                'Deprecated alias for requested_intake_id',
                VALUE_DEFAULT,
                0
            ),
            'amount_minor' => new external_value(
                PARAM_INT,
                'Optional short-course instalment amount in minor units; zero uses the next required amount',
                VALUE_DEFAULT,
                0
            ),
        ]);
    }

    public static function execute(
        int $userid,
        string $application_reference,
        int $programmeid,
        string $fee_type,
        int $requested_intake_id = 0,
        int $requested_cohort_id = 0,
        int $amount_minor = 0
    ): array {
        $context = \context_system::instance();
        self::validate_context($context);
        require_capability('local/btiportal:managestudentfees', $context);

        $params = self::validate_parameters(self::execute_parameters(), [
            'userid' => $userid,
            'application_reference' => $application_reference,
            'programmeid' => $programmeid,
            'fee_type' => $fee_type,
            'requested_intake_id' => $requested_intake_id,
            'requested_cohort_id' => $requested_cohort_id,
            'amount_minor' => $amount_minor,
        ]);

        $intakeid = (int)$params['requested_intake_id'] > 0
            ? (int)$params['requested_intake_id']
            : (int)$params['requested_cohort_id'];

        $result = admissions_payment_helper::initialize_checkout(
            (int)$params['userid'],
            (string)$params['application_reference'],
            (int)$params['programmeid'],
            (string)$params['fee_type'],
            $intakeid,
            (int)$params['amount_minor']
        );

        if (!$result['ok']) {
            throw new \invalid_parameter_exception($result['errors'][0]['message'] ?? 'Could not start checkout');
        }

        return [
            'ok' => true,
            'reference' => (string)$result['reference'],
            'payment_reference' => (string)($result['payment_reference'] ?? $result['reference']),
            'authorization_url' => (string)($result['authorization_url'] ?? ''),
            'access_code' => (string)($result['access_code'] ?? ''),
            'amount' => (int)$result['amount'],
            'currency' => (string)$result['currency'],
            'expires_at' => (string)($result['expires_at'] ?? ''),
            'paystack_public_key' => (string)($result['paystack_public_key'] ?? ''),
            'reused' => !empty($result['reused']) ? 1 : 0,
        ];
    }

    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'ok' => new external_value(PARAM_BOOL, 'Success'),
            'reference' => new external_value(PARAM_TEXT, 'Moodle payment reference'),
            'payment_reference' => new external_value(PARAM_TEXT, 'Payment reference for CMS'),
            'authorization_url' => new external_value(PARAM_TEXT, 'Paystack checkout URL'),
            'access_code' => new external_value(PARAM_TEXT, 'Paystack access code', VALUE_DEFAULT, ''),
            'amount' => new external_value(PARAM_INT, 'Minor currency units'),
            'currency' => new external_value(PARAM_ALPHA, 'Currency'),
            'expires_at' => new external_value(PARAM_TEXT, 'ISO-8601 expiry', VALUE_DEFAULT, ''),
            'paystack_public_key' => new external_value(PARAM_TEXT, 'Paystack public key', VALUE_DEFAULT, ''),
            'reused' => new external_value(PARAM_INT, '1 if pending attempt resumed', VALUE_DEFAULT, 0),
        ]);
    }
}
