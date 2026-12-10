<?php
namespace local_btiportal\external;

defined('MOODLE_INTERNAL') || die();

use core_external\external_api;
use core_external\external_function_parameters;
use core_external\external_single_structure;
use core_external\external_value;
use local_btiportal\programme_fees_helper;

class upsert_admissions_programme_fees extends external_api {
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'programmeid' => new external_value(PARAM_INT, 'Programme id'),
            'registration_fee_minor' => new external_value(PARAM_INT, 'Registration fee minor units'),
            'initial_course_fee_minor' => new external_value(PARAM_INT, 'Initial course fee minor units'),
            'payment_arrangement' => new external_value(PARAM_TEXT, 'Instructions', VALUE_DEFAULT, ''),
            'currency' => new external_value(PARAM_ALPHA, 'ISO 4217 e.g. KES', VALUE_DEFAULT, ''),
            'tuition_fee_minor' => new external_value(
                PARAM_INT,
                'Full catalogue tuition minor units (-1 = leave unchanged)',
                VALUE_DEFAULT,
                -1
            ),
        ]);
    }

    public static function execute(
        int $programmeid,
        int $registration_fee_minor,
        int $initial_course_fee_minor,
        string $payment_arrangement = '',
        string $currency = '',
        int $tuition_fee_minor = -1
    ): array {
        $context = \context_system::instance();
        self::validate_context($context);
        require_capability('local/btiportal:manageacademic', $context);
        $params = self::validate_parameters(self::execute_parameters(), [
            'programmeid' => $programmeid,
            'registration_fee_minor' => $registration_fee_minor,
            'initial_course_fee_minor' => $initial_course_fee_minor,
            'payment_arrangement' => $payment_arrangement,
            'currency' => $currency,
            'tuition_fee_minor' => $tuition_fee_minor,
        ]);
        $ok = programme_fees_helper::save_programme_admissions_fees(
            (int)$params['programmeid'],
            max(0, (int)$params['registration_fee_minor']),
            max(0, (int)$params['initial_course_fee_minor']),
            (string)$params['payment_arrangement'],
            (string)$params['currency'],
            (int)$params['tuition_fee_minor']
        );
        if (!$ok) {
            throw new \invalid_parameter_exception('Could not save programme fees');
        }
        return ['ok' => true];
    }

    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'ok' => new external_value(PARAM_BOOL, 'Saved'),
        ]);
    }
}