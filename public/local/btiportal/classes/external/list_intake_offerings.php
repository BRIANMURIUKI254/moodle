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
use local_btiportal\academic_course_unit_helper;
use local_btiportal\intake_offering_helper;

class list_intake_offerings extends external_api {
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters(['courseunitid' => new external_value(PARAM_INT, 'Course unit id')]);
    }
    public static function execute(int $courseunitid): array {
        self::validate_parameters(self::execute_parameters(), compact('courseunitid'));
        $unit = academic_course_unit_helper::get($courseunitid);
        if (!$unit) {
            return academic_api_response::for_external(academic_api_response::fail_field('courseunitid', 'Course unit not found'));
        }
        academic_auth_helper::require_course_unit_read((int)$unit['courseid']);
        $items = intake_offering_helper::list_for_unit($courseunitid);
        return academic_api_response::for_external(academic_api_response::ok(['items' => $items, 'count' => count($items)]));
    }
    public static function execute_returns() {
        $fields = [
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
        ];
        return academic_api_response::returns_structure([
            'items' => new external_multiple_structure(new external_single_structure($fields)),
            'count' => new external_value(PARAM_INT, 'Count'),
        ]);
    }
}
