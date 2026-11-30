<?php
namespace local_btiportal\external;

defined('MOODLE_INTERNAL') || die();

use core_external\external_api;
use core_external\external_function_parameters;
use core_external\external_single_structure;
use core_external\external_value;
use local_btiportal\academic_api_response;
use local_btiportal\academic_auth_helper;
use local_btiportal\curriculum_unit_helper;

class assign_course_unit_to_curriculum extends external_api {
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'courseunitid' => new external_value(PARAM_INT, 'Course unit id'),
            'curriculumid' => new external_value(PARAM_INT, 'Target curriculum id'),
            'yearofstudy' => new external_value(PARAM_INT, 'Year of study in curriculum'),
            'semestersequence' => new external_value(PARAM_INT, 'Semester sequence in curriculum'),
            'unittype' => new external_value(PARAM_ALPHANUMEXT, 'core|elective|optional', VALUE_DEFAULT, ''),
            'isrequired' => new external_value(PARAM_INT, '1 = required', VALUE_DEFAULT, -1),
        ]);
    }

    public static function execute(
        int $courseunitid,
        int $curriculumid,
        int $yearofstudy,
        int $semestersequence,
        string $unittype = '',
        int $isrequired = -1
    ): array {
        global $USER;
        $params = self::validate_parameters(self::execute_parameters(), compact(
            'courseunitid',
            'curriculumid',
            'yearofstudy',
            'semestersequence',
            'unittype',
            'isrequired'
        ));
        academic_auth_helper::require_manage_academic();
        $result = curriculum_unit_helper::add_unit_to_curriculum(
            (int)$params['courseunitid'],
            (int)$params['curriculumid'],
            (int)$params['yearofstudy'],
            (int)$params['semestersequence'],
            (int)$USER->id,
            (string)$params['unittype'],
            (int)$params['isrequired']
        );
        if (empty($result['ok'])) {
            return academic_api_response::for_external(academic_api_response::fail($result['errors'] ?? []));
        }
        return academic_api_response::for_external(academic_api_response::ok($result['record']));
    }

    public static function execute_returns() {
        return academic_api_response::returns_structure(curriculum_unit_helper::placement_structure_keys());
    }
}