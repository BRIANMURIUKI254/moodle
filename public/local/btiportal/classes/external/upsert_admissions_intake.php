<?php
namespace local_btiportal\external;

defined('MOODLE_INTERNAL') || die();

use core_external\external_api;
use core_external\external_function_parameters;
use core_external\external_multiple_structure;
use core_external\external_single_structure;
use core_external\external_value;
use local_btiportal\programme_cohort_helper;

class upsert_admissions_intake extends external_api {
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'programmeid' => new external_value(PARAM_INT, 'Programme id'),
            'intake_id' => new external_value(PARAM_INT, '0 = create', VALUE_DEFAULT, 0),
            'shared_intake_id' => new external_value(PARAM_INT, 'Existing shared calendar intake id; zero creates a new one', VALUE_DEFAULT, 0),
            'name' => new external_value(PARAM_TEXT, 'Intake label'),
            'status' => new external_value(PARAM_ALPHANUMEXT, 'open|closed|full', VALUE_DEFAULT, 'open'),
            'start_date' => new external_value(PARAM_TEXT, 'YYYY-MM-DD', VALUE_DEFAULT, ''),
            'end_date' => new external_value(PARAM_TEXT, 'YYYY-MM-DD', VALUE_DEFAULT, ''),
            'moodle_cohort_id' => new external_value(PARAM_INT, 'Optional', VALUE_DEFAULT, 0),
            'academic_year_id' => new external_value(PARAM_INT, 'Year id', VALUE_DEFAULT, 0),
            'semester_id' => new external_value(PARAM_INT, 'Semester id', VALUE_DEFAULT, 0),
            'delivery_mode' => new external_value(PARAM_TEXT, '', VALUE_DEFAULT, ''),
            'registration_fee_minor' => new external_value(PARAM_INT, 'Override', VALUE_DEFAULT, 0),
            'initial_course_fee_minor' => new external_value(PARAM_INT, 'Override', VALUE_DEFAULT, 0),
            'payment_arrangement' => new external_value(PARAM_TEXT, '', VALUE_DEFAULT, ''),
            'curriculum_id' => new external_value(PARAM_INT, 'Optional curriculum override for this intake', VALUE_DEFAULT, 0),
            'short_course_total_fee_minor' => new external_value(PARAM_INT, 'Short-course total fee override; zero uses programme tuition', VALUE_DEFAULT, 0),
            'short_course_deposit_minor' => new external_value(PARAM_INT, 'Required short-course deposit override; zero uses programme initial course fee', VALUE_DEFAULT, 0),
            'short_course_master_course_id' => new external_value(PARAM_INT, 'Optional Moodle master course to copy for this intake', VALUE_DEFAULT, 0),
        ]);
    }

    public static function execute(
        int $programmeid,
        int $intake_id = 0,
        int $shared_intake_id = 0,
        string $name = '',
        string $status = 'open',
        string $start_date = '',
        string $end_date = '',
        int $moodle_cohort_id = 0,
        int $academic_year_id = 0,
        int $semester_id = 0,
        string $delivery_mode = '',
        int $registration_fee_minor = 0,
        int $initial_course_fee_minor = 0,
        string $payment_arrangement = '',
        int $curriculum_id = 0,
        int $short_course_total_fee_minor = 0,
        int $short_course_deposit_minor = 0,
        int $short_course_master_course_id = 0
    ): array {
        $context = \context_system::instance();
        self::validate_context($context);
        require_capability('local/btiportal:manageacademic', $context);
        $params = self::validate_parameters(self::execute_parameters(), [
            'programmeid' => $programmeid,
            'intake_id' => $intake_id,
            'shared_intake_id' => $shared_intake_id,
            'name' => $name,
            'status' => $status,
            'start_date' => $start_date,
            'end_date' => $end_date,
            'moodle_cohort_id' => $moodle_cohort_id,
            'academic_year_id' => $academic_year_id,
            'semester_id' => $semester_id,
            'delivery_mode' => $delivery_mode,
            'registration_fee_minor' => $registration_fee_minor,
            'initial_course_fee_minor' => $initial_course_fee_minor,
            'payment_arrangement' => $payment_arrangement,
            'curriculum_id' => $curriculum_id,
            'short_course_total_fee_minor' => $short_course_total_fee_minor,
            'short_course_deposit_minor' => $short_course_deposit_minor,
            'short_course_master_course_id' => $short_course_master_course_id,
        ]);
        $result = programme_cohort_helper::save_intake([
            'id' => (int)$params['intake_id'],
            'sharedintakeid' => (int)$params['shared_intake_id'],
            'programmeid' => (int)$params['programmeid'],
            'name' => (string)$params['name'],
            'status' => (string)$params['status'],
            'startdate' => (string)$params['start_date'],
            'enddate' => (string)$params['end_date'],
            'moodlecohortid' => (int)$params['moodle_cohort_id'],
            'academicyearid' => (int)$params['academic_year_id'],
            'semesterid' => (int)$params['semester_id'],
            'deliverymode' => (string)$params['delivery_mode'],
            'registrationfeeamount' => (int)$params['registration_fee_minor'],
            'initialcoursefeeamount' => (int)$params['initial_course_fee_minor'],
            'paymentarrangement' => (string)$params['payment_arrangement'],
            'curriculumid' => (int)$params['curriculum_id'],
            'shortcoursetotalfeeamount' => (int)$params['short_course_total_fee_minor'],
            'shortcoursedepositamount' => (int)$params['short_course_deposit_minor'],
            'shortcoursemastercourseid' => (int)$params['short_course_master_course_id'],
        ]);
        if (!$result['ok']) {
            throw new \invalid_parameter_exception($result['errors'][0]['message'] ?? 'Could not save intake');
        }
        return [
            'ok' => true,
            'intakeId' => (int)$result['id'],
            'moodleCohortId' => (int)($result['moodlecohortid'] ?? 0),
            'warnings' => $result['warnings'] ?? [],
        ];
    }

    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'ok' => new external_value(PARAM_BOOL, 'ok'),
            'intakeId' => new external_value(PARAM_INT, 'intake row id'),
            'moodleCohortId' => new external_value(PARAM_INT, 'Linked or created Moodle cohort id'),
            'warnings' => new external_multiple_structure(
                new external_single_structure([
                    'field' => new external_value(PARAM_TEXT, 'field name'),
                    'message' => new external_value(PARAM_TEXT, 'warning message'),
                ]),
                'Non-blocking intake validation warnings',
                VALUE_DEFAULT,
                []
            ),
        ]);
    }
}
