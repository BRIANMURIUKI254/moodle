<?php
namespace local_btiportal\external;

defined('MOODLE_INTERNAL') || die();

use core_external\external_api;
use core_external\external_function_parameters;
use core_external\external_single_structure;
use core_external\external_value;
use local_btiportal\registration_fee_admin_helper;

class admin_reverse_registration_fee extends external_api {
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'applicationreference' => new external_value(PARAM_TEXT, 'Application reference'),
            'idempotencykey' => new external_value(PARAM_ALPHANUMEXT, 'Unique reversal key'),
            'reason' => new external_value(PARAM_TEXT, 'Reason for reversal'),
        ]);
    }
    public static function execute(string $applicationreference, string $idempotencykey, string $reason): array {
        global $USER;
        $context = \context_system::instance();
        self::validate_context($context);
        require_capability('local/btiportal:reverseregistrationpayment', $context);
        $p = self::validate_parameters(self::execute_parameters(), compact('applicationreference', 'idempotencykey', 'reason'));
        $result = registration_fee_admin_helper::reverse($p['applicationreference'], $p['idempotencykey'], $p['reason'], (int)$USER->id);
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
