<?php
namespace local_btiportal\external;

defined('MOODLE_INTERNAL') || die();

use core_external\external_api;
use core_external\external_function_parameters;
use core_external\external_single_structure;
use core_external\external_value;
use local_btiportal\academic_api_response;
use local_btiportal\academic_auth_helper;
use local_btiportal\intake_offering_helper;

class create_intake_offering extends external_api {
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'programmecohortid' => new external_value(PARAM_INT, 'Admissions intake id'),
            'courseunitid' => new external_value(PARAM_INT, 'Course unit id'),
            'academicyearid' => new external_value(PARAM_INT, 'Academic year id'),
            'semesterid' => new external_value(PARAM_INT, 'Semester id'),
        ]);
    }
    public static function execute(int $programmecohortid, int $courseunitid, int $academicyearid, int $semesterid): array {
        global $USER;
        $params = self::validate_parameters(self::execute_parameters(), compact('programmecohortid', 'courseunitid', 'academicyearid', 'semesterid'));
        academic_auth_helper::require_manage_academic();
        $result = intake_offering_helper::create(
            $params['programmecohortid'], $params['courseunitid'], $params['academicyearid'], $params['semesterid'], (int)$USER->id
        );
        if (empty($result['ok'])) {
            return academic_api_response::for_external(academic_api_response::fail($result['errors'] ?? []));
        }
        return academic_api_response::for_external(academic_api_response::ok([
            'offering' => $result['offering'],
            'already' => (int)$result['already'],
        ]));
    }
    public static function execute_returns() {
        return academic_api_response::returns_structure([
            'offering' => new external_single_structure([
                'id' => new external_value(PARAM_INT, 'Offering id'),
                'programmeid' => new external_value(PARAM_INT, 'Programme id'),
                'programmecohortid' => new external_value(PARAM_INT, 'Intake id'),
                'intakename' => new external_value(PARAM_TEXT, 'Intake name'),
                'courseunitid' => new external_value(PARAM_INT, 'Course unit id'),
                'unitcode' => new external_value(PARAM_TEXT, 'Course unit code'),
                'unitname' => new external_value(PARAM_TEXT, 'Course unit name'),
                'academicyearid' => new external_value(PARAM_INT, 'Academic year id'),
                'semesterid' => new external_value(PARAM_INT, 'Semester id'),
                'mastercourseid' => new external_value(PARAM_INT, 'Master Moodle course id'),
                'moodlecourseid' => new external_value(PARAM_INT, 'Offering Moodle course id'),
                'sectionid' => new external_value(PARAM_INT, 'Offering section id'),
                'status' => new external_value(PARAM_ALPHANUMEXT, 'Status'),
            ]),
            'already' => new external_value(PARAM_INT, 'Whether it already existed'),
        ]);
    }
}
