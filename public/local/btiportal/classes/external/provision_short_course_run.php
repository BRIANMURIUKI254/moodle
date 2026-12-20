<?php
namespace local_btiportal\external;

defined('MOODLE_INTERNAL') || die();

use core_external\external_api;
use core_external\external_function_parameters;
use core_external\external_single_structure;
use core_external\external_value;
use local_btiportal\short_course_run_helper;

class provision_short_course_run extends external_api {
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'intake_id' => new external_value(PARAM_INT, 'Programme intake id'),
            'master_course_id' => new external_value(PARAM_INT, 'Moodle course to copy as the clean master'),
        ]);
    }

    public static function execute(int $intake_id, int $master_course_id): array {
        $context = \context_system::instance();
        self::validate_context($context);
        require_capability('local/btiportal:manageacademic', $context);
        $params = self::validate_parameters(self::execute_parameters(), [
            'intake_id' => $intake_id,
            'master_course_id' => $master_course_id,
        ]);
        $result = short_course_run_helper::provision_from_master(
            (int)$params['intake_id'],
            (int)$params['master_course_id'],
            (int)$GLOBALS['USER']->id
        );
        if (empty($result['ok'])) {
            throw new \invalid_parameter_exception($result['errors'][0]['message'] ?? 'Could not provision short-course Moodle course');
        }
        return [
            'ok' => true,
            'courseid' => (int)$result['courseid'],
            'already' => !empty($result['already']),
        ];
    }

    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'ok' => new external_value(PARAM_BOOL, 'Success'),
            'courseid' => new external_value(PARAM_INT, 'Moodle course copied for this intake'),
            'already' => new external_value(PARAM_BOOL, 'True when already provisioned'),
        ]);
    }
}
