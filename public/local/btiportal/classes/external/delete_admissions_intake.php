<?php
namespace local_btiportal\external;

defined('MOODLE_INTERNAL') || die();

use core_external\external_api;
use core_external\external_function_parameters;
use core_external\external_single_structure;
use core_external\external_value;
use local_btiportal\programme_cohort_helper;

class delete_admissions_intake extends external_api {
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'programmeid' => new external_value(PARAM_INT, 'Programme id'),
            'intake_id' => new external_value(PARAM_INT, 'Intake row id'),
        ]);
    }

    public static function execute(int $programmeid, int $intake_id): array {
        $context = \context_system::instance();
        self::validate_context($context);
        require_capability('local/btiportal:manageacademic', $context);
        $params = self::validate_parameters(self::execute_parameters(), [
            'programmeid' => $programmeid,
            'intake_id' => $intake_id,
        ]);
        if (!programme_cohort_helper::delete_intake((int)$params['intake_id'], (int)$params['programmeid'])) {
            if (\local_btiportal\short_course_run_helper::is_short_programme((int)$params['programmeid'])
                    && (\local_btiportal\short_course_run_helper::get_for_intake((int)$params['intake_id']) !== null
                        || \local_btiportal\short_course_run_helper::has_checkout_history((int)$params['intake_id']))) {
                throw new \invalid_parameter_exception('This short-course intake has a Moodle run or payment history. Close the intake instead of deleting it.');
            }
            throw new \invalid_parameter_exception('Could not delete intake');
        }
        return ['ok' => true];
    }

    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'ok' => new external_value(PARAM_BOOL, 'ok'),
        ]);
    }
}
