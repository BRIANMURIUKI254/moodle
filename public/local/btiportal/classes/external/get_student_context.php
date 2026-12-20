<?php
namespace local_btiportal\external;

defined('MOODLE_INTERNAL') || die();

use core_external\external_api;
use core_external\external_function_parameters;
use core_external\external_single_structure;
use core_external\external_value;
use local_btiportal\academic_auth_helper;
use local_btiportal\student_context_helper;

class get_student_context extends external_api {
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([]);
    }

    public static function execute(): array {
        $userid = academic_auth_helper::resolve_student_userid_for_read(0);
        return student_context_helper::get_for_user($userid);
    }

    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'has_academic_profile' => new external_value(PARAM_BOOL, 'Student academic profile row exists'),
            'profile' => new external_single_structure([
                'admission_no' => new external_value(PARAM_TEXT, 'Admission number', VALUE_OPTIONAL),
                'programme' => new external_value(PARAM_TEXT, 'Programme', VALUE_OPTIONAL),
                'school' => new external_value(PARAM_TEXT, 'School', VALUE_OPTIONAL),
                'department' => new external_value(PARAM_TEXT, 'Department', VALUE_OPTIONAL),
                'year_of_study' => new external_value(PARAM_TEXT, 'Year of study', VALUE_OPTIONAL),
                'academic_year' => new external_value(PARAM_TEXT, 'Academic year', VALUE_OPTIONAL),
                'semester' => new external_value(PARAM_TEXT, 'Semester', VALUE_OPTIONAL),
                'advisor' => new external_value(PARAM_TEXT, 'Academic advisor', VALUE_OPTIONAL),
                'admission_status' => new external_value(PARAM_ALPHANUMEXT, 'admissionstatus', VALUE_OPTIONAL),
                'academic_status' => new external_value(PARAM_ALPHANUMEXT, 'academicstatus', VALUE_OPTIONAL),
            ]),
            'fees' => new external_single_structure([
                'status' => new external_value(PARAM_ALPHA, 'unpaid|paid'),
                'paid_at' => new external_value(PARAM_INT, 'Paid unix time', VALUE_OPTIONAL),
                'amount' => new external_value(PARAM_INT, 'Tuition amount minor units', VALUE_OPTIONAL),
                'currency' => new external_value(PARAM_ALPHA, 'Currency code', VALUE_OPTIONAL),
                'amount_paid' => new external_value(PARAM_INT, 'Amount paid in minor units', VALUE_DEFAULT, 0),
                'amount_paid_currency' => new external_value(PARAM_ALPHA, 'Paid amount currency', VALUE_DEFAULT, 'KES'),
                'due_at' => new external_value(PARAM_INT, 'Due date unix time', VALUE_OPTIONAL),
                'semester_name' => new external_value(PARAM_TEXT, 'Current semester label', VALUE_OPTIONAL),
                'published' => new external_value(PARAM_BOOL, 'Published semester fee exists', VALUE_DEFAULT, false),
            ]),
            'registration_fee' => new external_single_structure([
                'paid' => new external_value(PARAM_BOOL, 'Registration fee paid via admissions'),
                'paid_at' => new external_value(PARAM_INT, 'Paid unix time', VALUE_OPTIONAL),
                'amount_paid' => new external_value(PARAM_INT, 'Amount paid minor units', VALUE_DEFAULT, 0),
                'currency' => new external_value(PARAM_ALPHA, 'Currency code', VALUE_DEFAULT, 'KES'),
            ]),
            'initial_course_fee' => new external_single_structure([
                'amount' => new external_value(PARAM_INT, 'Initial course fee amount in minor units'),
                'paid_amount' => new external_value(PARAM_INT, 'Verified payments in minor units'),
                'balance' => new external_value(PARAM_INT, 'Remaining balance in minor units'),
                'paid' => new external_value(PARAM_BOOL, 'Server-confirmed initial course fee paid'),
                'currency' => new external_value(PARAM_ALPHA, 'Currency code'),
                'paid_at' => new external_value(PARAM_INT, 'Latest verified payment time', VALUE_OPTIONAL),
                'delivery_model' => new external_value(PARAM_ALPHANUMEXT, 'short_course|semester_based', VALUE_DEFAULT, 'semester_based'),
                'deposit_amount' => new external_value(PARAM_INT, 'Required first deposit for a short course', VALUE_DEFAULT, 0),
                'configured' => new external_value(PARAM_BOOL, 'Saved short-course intake fee configuration exists', VALUE_DEFAULT, true),
            ]),
            'access' => new external_single_structure([
                'allowed' => new external_value(PARAM_BOOL, 'Portal learning access'),
                'reason' => new external_value(PARAM_ALPHANUMEXT, 'FEES_UNPAID|null', VALUE_OPTIONAL),
            ]),
            'intake' => new external_single_structure([
                'id' => new external_value(PARAM_INT, 'Intake row id', VALUE_OPTIONAL),
                'name' => new external_value(PARAM_TEXT, 'Intake name', VALUE_OPTIONAL),
                'startdate' => new external_value(PARAM_INT, 'Class start unix', VALUE_OPTIONAL),
                'enddate' => new external_value(PARAM_INT, 'Intake end unix', VALUE_OPTIONAL),
                'academicyearid' => new external_value(PARAM_INT, 'Academic year id', VALUE_OPTIONAL),
                'academicyearname' => new external_value(PARAM_TEXT, 'Academic year label', VALUE_OPTIONAL),
                'year_of_study' => new external_value(PARAM_TEXT, 'Year of study', VALUE_OPTIONAL),
                'curriculum_semester' => new external_value(PARAM_TEXT, 'Curriculum semester label', VALUE_OPTIONAL),
                'status' => new external_value(PARAM_ALPHANUMEXT, 'upcoming|in_progress|ended', VALUE_OPTIONAL),
                'days_until_start' => new external_value(PARAM_INT, 'Days until class start', VALUE_OPTIONAL),
                'semester_startdate' => new external_value(PARAM_INT, 'Resolved semester start unix', VALUE_OPTIONAL),
                'period_source' => new external_value(PARAM_ALPHANUMEXT, 'automatic or override scope', VALUE_OPTIONAL),
            ], 'Assigned intake summary', VALUE_OPTIONAL),
            'short_course' => new external_single_structure([
                'intake_id' => new external_value(PARAM_INT, 'Programme intake id'),
                'intake_name' => new external_value(PARAM_TEXT, 'Intake label'),
                'course_id' => new external_value(PARAM_INT, 'Moodle course run id'),
                'startdate' => new external_value(PARAM_INT, 'Run start date'),
                'enddate' => new external_value(PARAM_INT, 'Run end date'),
                'total_fee' => new external_value(PARAM_INT, 'Saved full course fee'),
                'deposit_amount' => new external_value(PARAM_INT, 'Required deposit'),
                'paid_amount' => new external_value(PARAM_INT, 'Verified short-course payments'),
                'balance' => new external_value(PARAM_INT, 'Remaining short-course fee'),
                'currency' => new external_value(PARAM_ALPHA, 'Fee currency'),
                'setup_required' => new external_value(PARAM_BOOL, 'Admin must configure this intake before its bill or course is ready', VALUE_DEFAULT, false),
            ], 'Short-course run and fee summary', VALUE_OPTIONAL),
        ]);
    }
}
