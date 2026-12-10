<?php
namespace local_btiportal\external;

defined('MOODLE_INTERNAL') || die();

use core_external\external_api;
use core_external\external_function_parameters;
use core_external\external_single_structure;
use core_external\external_value;
use local_btiportal\admissions_enrolment_helper;

/**
 * CMS: after admission approval + verified initial course fee — assign intake and enable LMS access.
 */
class finalize_admissions_intake extends external_api {
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'application_reference' => new external_value(PARAM_TEXT, 'BTI application reference'),
            'intake_id' => new external_value(
                PARAM_INT,
                'local_btiportal_programme_cohort.id (optional if saved on application)',
                VALUE_DEFAULT,
                0
            ),
        ]);
    }

    public static function execute(string $application_reference, int $intake_id = 0): array {
        $context = \context_system::instance();
        self::validate_context($context);
        require_capability('local/btiportal:managestudentfees', $context);

        $params = self::validate_parameters(self::execute_parameters(), [
            'application_reference' => $application_reference,
            'intake_id' => $intake_id,
        ]);

        $result = admissions_enrolment_helper::finalize_intake_for_application(
            (string)$params['application_reference'],
            (int)$params['intake_id']
        );

        if (!$result['ok']) {
            throw new \invalid_parameter_exception($result['errors'][0]['message'] ?? 'Could not finalize intake');
        }

        return [
            'ok' => true,
            'intakeId' => (int)$result['intakeId'],
            'access_ready' => (int)($result['access_ready'] ?? 1),
            'newly_finalized' => (int)($result['newly_finalized'] ?? 0),
        ];
    }

    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'ok' => new external_value(PARAM_BOOL, 'Success'),
            'intakeId' => new external_value(PARAM_INT, 'Assigned intake id'),
            'access_ready' => new external_value(PARAM_INT, '1 when learning access enabled'),
            'newly_finalized' => new external_value(PARAM_INT, '1 if cohort_assigned callback fired'),
        ]);
    }
}