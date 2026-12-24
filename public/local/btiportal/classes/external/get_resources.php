<?php
namespace local_btiportal\external;

defined('MOODLE_INTERNAL') || die();

use core_external\external_api;
use core_external\external_function_parameters;
use core_external\external_multiple_structure;
use core_external\external_single_structure;
use core_external\external_value;
use local_btiportal\content_helper;
use local_btiportal\fees_gate_helper;
use local_btiportal\short_course_run_helper;
use local_btiportal\student_assessment_entitlement_helper;
use local_btiportal\student_intake_helper;
use local_btiportal\student_profile_helper;

class get_resources extends external_api {
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'courseids' => new external_multiple_structure(
                new external_value(PARAM_INT, 'Course id'),
                'Course ids',
                VALUE_DEFAULT,
                []
            ),
        ]);
    }

    public static function execute(array $courseids = []): array {
        global $USER;
        self::validate_parameters(self::execute_parameters(), ['courseids' => $courseids]);

        if (!isloggedin() || isguestuser()) {
            throw new \moodle_exception('noguest');
        }
        fees_gate_helper::require_cleared((int)$USER->id);

        // The client may request resources for one course card, while a
        // semester programme card is backed by several unit offerings. Expand
        // to this student's entitled courses and short-course run, then keep
        // the enrolment or same-intake check below as the final access guard.
        $entitlement = student_assessment_entitlement_helper::for_user((int)$USER->id);
        $profile = student_profile_helper::get_by_userid((int)$USER->id);
        $intakeid = $profile
            ? student_intake_helper::resolve_programme_cohort_id((int)$USER->id, $profile)
            : 0;
        $run = $intakeid > 0 ? short_course_run_helper::get_for_intake($intakeid) : null;
        $courseids = array_values(array_unique(array_merge(
            array_map('intval', $courseids),
            array_map('intval', array_keys($entitlement['courses'] ?? [])),
            $run && (int)$run['courseid'] > 1 ? [(int)$run['courseid']] : []
        )));

        $allowed = [];
        foreach ($courseids as $courseid) {
            $courseid = (int)$courseid;
            if ($courseid > 0 && content_helper::user_can_view_course((int)$USER->id, $courseid)) {
                $allowed[] = $courseid;
            }
        }

        return ['resources' => content_helper::list_resources_for_courses($allowed, (int)$USER->id)];
    }

    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'resources' => new external_multiple_structure(
                new external_single_structure([
                    'id' => new external_value(PARAM_INT, 'Id'),
                    'courseid' => new external_value(PARAM_INT, 'Course id'),
                    'sectionid' => new external_value(PARAM_INT, 'Section id'),
                    'coursecode' => new external_value(PARAM_TEXT, 'Course code'),
                    'coursename' => new external_value(PARAM_TEXT, 'Course name'),
                    'authorid' => new external_value(PARAM_INT, 'Author id'),
                    'authorname' => new external_value(PARAM_TEXT, 'Author name'),
                    'title' => new external_value(PARAM_TEXT, 'Title'),
                    'description' => new external_value(PARAM_RAW, 'Description'),
                    'link' => new external_value(PARAM_RAW, 'Link'),
                    'filename' => new external_value(PARAM_FILE, 'File name'),
                    'completed' => new external_value(PARAM_BOOL, 'Completed by current user'),
                    'timecreated' => new external_value(PARAM_INT, 'Created'),
                ])
            ),
        ]);
    }
}
