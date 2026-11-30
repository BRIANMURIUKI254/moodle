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
use local_btiportal\curriculum_unit_helper;

class list_course_unit_curriculum_placements extends external_api {
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'courseunitid' => new external_value(PARAM_INT, 'Course unit id'),
        ]);
    }

    public static function execute(int $courseunitid): array {
        $params = self::validate_parameters(self::execute_parameters(), compact('courseunitid'));
        academic_auth_helper::require_view_academic();
        $items = curriculum_unit_helper::list_placements_for_unit((int)$params['courseunitid']);
        return academic_api_response::for_external(academic_api_response::ok([
            'courseunitid' => (int)$params['courseunitid'],
            'items' => $items,
            'count' => count($items),
        ]));
    }

    public static function execute_returns() {
        return academic_api_response::returns_structure([
            'courseunitid' => new external_value(PARAM_INT, 'Course unit id'),
            'items' => new external_multiple_structure(
                new external_single_structure(curriculum_unit_helper::placement_structure_keys())
            ),
            'count' => new external_value(PARAM_INT, 'Count'),
        ]);
    }
}