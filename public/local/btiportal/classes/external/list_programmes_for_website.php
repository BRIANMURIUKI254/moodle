<?php
namespace local_btiportal\external;

defined('MOODLE_INTERNAL') || die();

use core_external\external_api;
use core_external\external_function_parameters;
use core_external\external_multiple_structure;
use core_external\external_single_structure;
use core_external\external_value;
use local_btiportal\academic_api_response;
use local_btiportal\academic_auth_helper;
use local_btiportal\programme_fees_helper;
use local_btiportal\programme_helper;

/**
 * Admissions website programme catalogue with Moodle-configured fees and cohorts.
 */
class list_programmes_for_website extends external_api {
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'status' => new external_value(PARAM_ALPHANUMEXT, 'Optional status filter', VALUE_DEFAULT, 'active'),
        ]);
    }

    public static function execute(string $status = 'active'): array {
        self::validate_parameters(self::execute_parameters(), ['status' => $status]);
        academic_auth_helper::require_view_academic();

        $statusfilter = trim($status) !== '' ? trim($status) : 'active';
        $rows = programme_helper::list($statusfilter, null);
        $items = [];
        foreach ($rows as $row) {
            $items[] = programme_fees_helper::format_for_website(
                (int)$row['id'],
                (string)$row['code'],
                (string)$row['name'],
                (string)$row['status']
            );
        }

        return academic_api_response::for_external(academic_api_response::ok([
            'items' => $items,
            'count' => count($items),
        ]));
    }

    public static function execute_returns() {
        $cohort = new external_single_structure([
            'intakeId' => new external_value(PARAM_INT, 'Admissions intake id (local_btiportal_programme_cohort.id)'),
            'cohortCode' => new external_value(PARAM_TEXT, 'Stable programme intake code', VALUE_OPTIONAL),
            'cohortSequence' => new external_value(PARAM_INT, 'Programme intake sequence', VALUE_OPTIONAL),
            'sharedIntakeId' => new external_value(PARAM_INT, 'Shared calendar intake id', VALUE_OPTIONAL),
            'moodleCohortId' => new external_value(PARAM_INT, 'Linked Moodle cohort id', VALUE_OPTIONAL),
            'name' => new external_value(PARAM_TEXT, 'Intake label'),
            'startDate' => new external_value(PARAM_TEXT, 'YYYY-MM-DD'),
            'endDate' => new external_value(PARAM_TEXT, 'YYYY-MM-DD'),
            'status' => new external_value(PARAM_TEXT, 'open|closed|...'),
            'registrationFee' => new external_value(PARAM_TEXT, 'Display amount', VALUE_OPTIONAL),
            'initialCourseFee' => new external_value(PARAM_TEXT, 'Display amount', VALUE_OPTIONAL),
            'registrationFeeMinor' => new external_value(PARAM_INT, 'Override minor units (0 = use programme)', VALUE_OPTIONAL),
            'initialCourseFeeMinor' => new external_value(PARAM_INT, 'Override minor units (0 = use programme)', VALUE_OPTIONAL),
            'paymentArrangement' => new external_value(PARAM_TEXT, 'Instructions', VALUE_OPTIONAL),
            'deliveryMode' => new external_value(PARAM_TEXT, 'Delivery mode', VALUE_OPTIONAL),
            'deliveryModel' => new external_value(PARAM_ALPHANUMEXT, 'short_course|semester_based', VALUE_OPTIONAL),
            'shortCourseTotalFeeMinor' => new external_value(PARAM_INT, 'Short-course total fee in minor units', VALUE_OPTIONAL),
            'shortCourseDepositMinor' => new external_value(PARAM_INT, 'Required short-course deposit in minor units', VALUE_OPTIONAL),
            'shortCourseCurrency' => new external_value(PARAM_ALPHA, 'Short-course currency', VALUE_OPTIONAL),
        ]);

        $programme = new external_single_structure([
            'id' => new external_value(PARAM_INT, 'Programme id'),
            'code' => new external_value(PARAM_TEXT, 'Programme code'),
            'name' => new external_value(PARAM_TEXT, 'Programme name'),
            'status' => new external_value(PARAM_TEXT, 'Status'),
            'accreditation' => new external_value(PARAM_TEXT, 'Programme accreditation set in LMS', VALUE_DEFAULT, ''),
            'awardtype' => new external_value(PARAM_ALPHANUMEXT, 'Award type, e.g. certificate|professional|diploma', VALUE_DEFAULT, ''),
            'description' => new external_value(PARAM_RAW, 'Programme description as plain text', VALUE_DEFAULT, ''),
            'coverurl' => new external_value(PARAM_RAW, 'Public cover image link, no token', VALUE_DEFAULT, ''),
            'units' => new external_multiple_structure(
                new external_value(PARAM_RAW, 'Unit name as plain text'),
                'Active units of the active curriculum', VALUE_DEFAULT, []
            ),
            'currency' => new external_value(PARAM_ALPHA, 'ISO currency from programme'),
            'feeAmount' => new external_value(PARAM_TEXT, 'Tuition display (major, formatted)'),
            'registrationFee' => new external_value(PARAM_TEXT, 'Registration fee display (major, formatted)'),
            'initialCourseFee' => new external_value(PARAM_TEXT, 'Initial course fee display (major, formatted)'),
            'tuitionFeeMinor' => new external_value(PARAM_INT, 'Tuition minor units (authoritative storage)'),
            'registrationFeeMinor' => new external_value(PARAM_INT, 'Registration minor units'),
            'initialCourseFeeMinor' => new external_value(PARAM_INT, 'Initial course minor units'),
            'paymentArrangement' => new external_value(PARAM_TEXT, 'Payment instructions'),
            'duration' => new external_value(PARAM_FLOAT, 'Nominal programme duration'),
            'durationunit' => new external_value(PARAM_ALPHANUMEXT, 'Duration unit'),
            'durationText' => new external_value(PARAM_TEXT, 'Display duration e.g. 4 years'),
            'deliveryModel' => new external_value(PARAM_ALPHANUMEXT, 'short_course|semester_based'),
            'shortCourseTotalFeeMinor' => new external_value(PARAM_INT, 'Programme default short-course total fee', VALUE_OPTIONAL),
            'shortCourseDepositMinor' => new external_value(PARAM_INT, 'Programme default short-course deposit', VALUE_OPTIONAL),
            'cohorts' => new external_multiple_structure($cohort, 'Open/closed cohorts'),
        ]);

        return academic_api_response::returns_structure([
            'items' => new external_multiple_structure($programme),
            'count' => new external_value(PARAM_INT, 'count'),
        ]);
    }
}
