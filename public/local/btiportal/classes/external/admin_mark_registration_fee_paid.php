<?php
namespace local_btiportal\external;

defined('MOODLE_INTERNAL') || die();

use core_external\external_api;
use core_external\external_function_parameters;
use core_external\external_single_structure;
use core_external\external_value;
use local_btiportal\registration_fee_admin_helper;

class admin_mark_registration_fee_paid extends external_api {
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'applicationreference' => new external_value(PARAM_TEXT, 'Application reference', VALUE_DEFAULT, ''),
            'userid' => new external_value(PARAM_INT, 'Moodle student id if no application reference', VALUE_DEFAULT, 0),
            'amount' => new external_value(PARAM_INT, 'Amount in minor currency units'),
            'currency' => new external_value(PARAM_ALPHA, 'ISO currency'),
            'method' => new external_value(PARAM_TEXT, 'Payment method'),
            'reference' => new external_value(PARAM_TEXT, 'Receipt/reference', VALUE_DEFAULT, ''),
            'note' => new external_value(PARAM_TEXT, 'Optional note', VALUE_DEFAULT, ''),
            'idempotencykey' => new external_value(PARAM_ALPHANUMEXT, 'Unique call key'),
            'override' => new external_value(PARAM_BOOL, 'Allow mismatch', VALUE_DEFAULT, false),
            'override_reason' => new external_value(PARAM_TEXT, 'Reason when overriding', VALUE_DEFAULT, ''),
        ]);
    }
    public static function execute(string $applicationreference = '', int $userid = 0, int $amount = 0,
        string $currency = '', string $method = '', string $reference = '', string $note = '',
        string $idempotencykey = '', bool $override = false, string $override_reason = ''): array {
        global $USER;
        $context = \context_system::instance();
        self::validate_context($context);
        require_capability('local/btiportal:managestudentfees', $context);
        $p = self::validate_parameters(self::execute_parameters(), compact(
            'applicationreference', 'userid', 'amount', 'currency', 'method', 'reference', 'note',
            'idempotencykey', 'override', 'override_reason'
        ));
        $result = registration_fee_admin_helper::mark($p, (int)$USER->id);
        if (!$result['ok']) throw new \invalid_parameter_exception($result['errors'][0]['message']);
        return ['ok' => true, 'reused' => !empty($result['reused']), 'eventid' => (int)$result['eventid']];
    }
    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'ok' => new external_value(PARAM_BOOL, 'success'),
            'reused' => new external_value(PARAM_BOOL, 'idempotent replay'),
            'eventid' => new external_value(PARAM_INT, 'audit event id'),
        ]);
    }
}
