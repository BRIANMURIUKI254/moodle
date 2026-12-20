<?php
namespace local_btiportal\external;

defined('MOODLE_INTERNAL') || die();

use core_external\external_api;
use core_external\external_function_parameters;
use core_external\external_single_structure;
use core_external\external_value;
use local_btiportal\admissions_application_helper;
use local_btiportal\admissions_payment_helper;
use local_btiportal\academic_auth_helper;
use local_btiportal\fees_student_auth_helper;
use local_btiportal\short_course_run_helper;

/** Student scoped checkout: the caller cannot select another user's application or intake. */
class initialize_my_short_course_payment extends external_api {
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'amount_minor' => new external_value(PARAM_INT, 'Optional instalment in minor units; zero uses the next required amount', VALUE_DEFAULT, 0),
        ]);
    }

    public static function execute(int $amount_minor = 0): array {
        global $USER;
        $context = \context_system::instance();
        self::validate_context($context);
        academic_auth_helper::require_student_self_read();
        $params = self::validate_parameters(self::execute_parameters(), ['amount_minor' => $amount_minor]);
        $userid = (int)$USER->id;
        fees_student_auth_helper::require_eligible_student_payer($userid);
        $application = admissions_application_helper::get_for_user($userid);
        if (!$application || (int)$application->registrationpaid !== 1) {
            throw new \invalid_parameter_exception('A registered application with a confirmed registration fee is required.');
        }
        $intakeid = (int)($application->assignedcohortid ?? 0);
        if ($intakeid <= 0) {
            $intakeid = (int)($application->requestedcohortid ?? 0);
        }
        if (!short_course_run_helper::is_short_programme((int)$application->programmeid)
                || !short_course_run_helper::get_for_intake($intakeid)) {
            throw new \invalid_parameter_exception('This application is not linked to a short-course intake.');
        }
        $result = admissions_payment_helper::initialize_checkout(
            $userid,
            (string)$application->applicationreference,
            (int)$application->programmeid,
            admissions_payment_helper::FEE_COURSE,
            $intakeid,
            (int)$params['amount_minor']
        );
        if (empty($result['ok'])) {
            throw new \invalid_parameter_exception($result['errors'][0]['message'] ?? 'Could not start short-course payment.');
        }
        return [
            'ok' => true,
            'reference' => (string)$result['reference'],
            'authorization_url' => (string)($result['authorization_url'] ?? ''),
            'access_code' => (string)($result['access_code'] ?? ''),
            'amount' => (int)$result['amount'],
            'currency' => (string)$result['currency'],
            'paystack_public_key' => (string)($result['paystack_public_key'] ?? ''),
        ];
    }

    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'ok' => new external_value(PARAM_BOOL, 'Success'),
            'reference' => new external_value(PARAM_TEXT, 'Moodle payment reference'),
            'authorization_url' => new external_value(PARAM_TEXT, 'Paystack checkout URL'),
            'access_code' => new external_value(PARAM_TEXT, 'Paystack access code', VALUE_DEFAULT, ''),
            'amount' => new external_value(PARAM_INT, 'Minor currency units'),
            'currency' => new external_value(PARAM_ALPHA, 'Currency code'),
            'paystack_public_key' => new external_value(PARAM_TEXT, 'Paystack public key', VALUE_DEFAULT, ''),
        ]);
    }
}
