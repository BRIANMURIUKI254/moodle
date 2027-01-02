<?php
namespace local_btishortbridge\external;

use core_external\external_api;
use core_external\external_function_parameters;
use core_external\external_single_structure;
use core_external\external_value;
use local_btiportal\programme_cohort_helper;
use local_btiportal\admissions_application_helper;
use local_btiportal\programme_helper;
use local_btiportal\short_course_payment_helper;
use local_btiportal\short_course_run_helper;

defined('MOODLE_INTERNAL') || die();

/** Read-only bridge. Prices come from the LMS intake, in minor units. */
class get_intake extends external_api {
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'programmeid' => new external_value(PARAM_INT, 'Programme ID'),
            'intakeid' => new external_value(PARAM_INT, 'Programme intake ID'),
            'userid' => new external_value(PARAM_INT, 'Applicant Moodle user ID', VALUE_DEFAULT, 0),
            'applicationreference' => new external_value(PARAM_TEXT, 'Application reference', VALUE_DEFAULT, ''),
        ]);
    }

    public static function execute(int $programmeid, int $intakeid, int $userid = 0, string $applicationreference = ''): array {
        $params = self::validate_parameters(self::execute_parameters(),
            compact('programmeid', 'intakeid', 'userid', 'applicationreference'));
        $context = \context_system::instance();
        self::validate_context($context);
        require_capability('local/btishortbridge:read', $context);
        $intake = programme_cohort_helper::get($params['intakeid']);
        if (!$intake || (int)$intake['programmeid'] !== $params['programmeid']) {
            throw new \invalid_parameter_exception('Intake does not belong to programme');
        }
        $model = programme_helper::delivery_model($params['programmeid']);
        $run = $model === 'short_course' ? short_course_run_helper::get_for_intake($params['intakeid']) : null;
        $result = [
            'deliverymodel' => (string)$model,
            'selectable' => (int)programme_cohort_helper::is_selectable($params['intakeid']),
            'courseid' => (int)($run['courseid'] ?? 0),
            'totalminor' => (int)($run['totalfeeamount'] ?? 0),
            'depositminor' => (int)($run['depositamount'] ?? 0),
            'currency' => strtoupper((string)($run['currency'] ?? '')),
        ];
        if ($run && $params['userid'] > 0 && $params['applicationreference'] !== '') {
            $app = admissions_application_helper::get_by_reference($params['applicationreference']);
            if (!$app || (int)$app->userid !== $params['userid'] || (int)$app->programmeid !== $params['programmeid']
                    || (int)$app->requestedcohortid !== $params['intakeid']) {
                throw new \invalid_parameter_exception('Application does not match intake');
            }
            $paid = short_course_payment_helper::total_paid($params['userid'],
                $params['applicationreference'], $params['intakeid'], (string)$run['currency']);
            $result['paidminor'] = $paid;
            $result['balanceminor'] = max(0, (int)$run['totalfeeamount'] - $paid);
        }
        return $result;
    }

    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'deliverymodel' => new external_value(PARAM_TEXT, 'Delivery model'),
            'selectable' => new external_value(PARAM_INT, 'Intake can be selected'),
            'courseid' => new external_value(PARAM_INT, 'Intake course run'),
            'totalminor' => new external_value(PARAM_INT, 'Total course fee in minor units'),
            'depositminor' => new external_value(PARAM_INT, 'Required deposit in minor units'),
            'currency' => new external_value(PARAM_ALPHA, 'Currency'),
            'paidminor' => new external_value(PARAM_INT, 'Verified course payments', VALUE_OPTIONAL),
            'balanceminor' => new external_value(PARAM_INT, 'Current course balance', VALUE_OPTIONAL),
        ]);
    }
}
