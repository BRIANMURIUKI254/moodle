<?php
namespace local_btiportal\external;

defined('MOODLE_INTERNAL') || die();

use core_external\external_api;
use core_external\external_function_parameters;
use core_external\external_multiple_structure;
use core_external\external_single_structure;
use core_external\external_value;
use local_btiportal\admissions_admin_helper;

class get_admissions_programme_setup extends external_api {
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'programmeid' => new external_value(PARAM_INT, 'local_btiportal_programme.id'),
        ]);
    }

    public static function execute(int $programmeid): array {
        $context = \context_system::instance();
        self::validate_context($context);
        require_capability('local/btiportal:manageacademic', $context);
        $params = self::validate_parameters(self::execute_parameters(), ['programmeid' => $programmeid]);
        $result = admissions_admin_helper::get_programme_setup((int)$params['programmeid']);
        if (!$result['ok']) {
            throw new \invalid_parameter_exception($result['errors'][0]['message'] ?? 'Not found');
        }
        return [
            'ok' => true,
            'programme' => $result['programme'],
            'intakes' => $result['intakes'],
            'moodlecohorts' => $result['moodlecohorts'],
        ];
    }

    public static function execute_returns(): external_single_structure {
        $intake = new external_single_structure([
            'intakeId' => new external_value(PARAM_INT, 'intake id'),
            'sharedIntakeId' => new external_value(PARAM_INT, 'Shared calendar intake id'),
            'name' => new external_value(PARAM_TEXT, 'name'),
            'status' => new external_value(PARAM_TEXT, 'status'),
            'startDate' => new external_value(PARAM_TEXT, 'YYYY-MM-DD'),
            'endDate' => new external_value(PARAM_TEXT, 'YYYY-MM-DD'),
            'moodleCohortId' => new external_value(PARAM_INT, 'moodle cohort'),
            'academicYearId' => new external_value(PARAM_INT, 'year'),
            'semesterId' => new external_value(PARAM_INT, 'semester'),
            'deliveryMode' => new external_value(PARAM_TEXT, 'delivery'),
            'deliveryModel' => new external_value(PARAM_ALPHANUMEXT, 'short_course|semester_based|unclassified'),
            'registrationFeeMinor' => new external_value(PARAM_INT, 'override minor'),
            'initialCourseFeeMinor' => new external_value(PARAM_INT, 'override minor'),
            'paymentArrangement' => new external_value(PARAM_TEXT, 'notes'),
            'curriculumId' => new external_value(PARAM_INT, 'Curriculum id', VALUE_OPTIONAL),
            'shortCourseTotalFeeMinor' => new external_value(PARAM_INT, 'Short-course total fee in minor units'),
            'shortCourseDepositMinor' => new external_value(PARAM_INT, 'Required short-course deposit in minor units'),
            'shortCourseCurrency' => new external_value(PARAM_ALPHA, 'Short-course intake currency'),
            'shortCourseMasterCourseId' => new external_value(PARAM_INT, 'Master Moodle course id'),
            'shortCourseCourseId' => new external_value(PARAM_INT, 'Provisioned Moodle course id'),
        ]);
        $cohort = new external_single_structure([
            'id' => new external_value(PARAM_INT, 'id'),
            'name' => new external_value(PARAM_TEXT, 'name'),
        ]);
        $programme = new external_single_structure([
            'id' => new external_value(PARAM_INT, 'id'),
            'code' => new external_value(PARAM_TEXT, 'code'),
            'name' => new external_value(PARAM_TEXT, 'name'),
            'status' => new external_value(PARAM_TEXT, 'status'),
            'currency' => new external_value(PARAM_ALPHA, 'currency'),
            'tuitionFeeMinor' => new external_value(PARAM_INT, 'Catalogue tuition minor units'),
            'registrationFeeMinor' => new external_value(PARAM_INT, 'minor'),
            'initialCourseFeeMinor' => new external_value(PARAM_INT, 'minor'),
            'paymentArrangement' => new external_value(PARAM_TEXT, 'text'),
            'duration' => new external_value(PARAM_FLOAT, 'duration'),
            'durationunit' => new external_value(PARAM_ALPHANUMEXT, 'durationunit'),
            'durationText' => new external_value(PARAM_TEXT, 'durationText'),
            'deliveryModel' => new external_value(PARAM_ALPHANUMEXT, 'short_course|semester_based'),
        ]);
        return new external_single_structure([
            'ok' => new external_value(PARAM_BOOL, 'ok'),
            'programme' => $programme,
            'intakes' => new external_multiple_structure($intake),
            'moodlecohorts' => new external_multiple_structure($cohort),
        ]);
    }
}
