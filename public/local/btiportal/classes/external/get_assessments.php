<?php
namespace local_btiportal\external;

defined('MOODLE_INTERNAL') || die();

use core_external\external_api;
use core_external\external_function_parameters;
use core_external\external_multiple_structure;
use core_external\external_single_structure;
use core_external\external_value;
use local_btiportal\assessment_helper;
use local_btiportal\lecturer_teaching_helper;
use local_btiportal\fees_gate_helper;
use local_btiportal\student_assessment_entitlement_helper;

class get_assessments extends external_api {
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
        fees_gate_helper::require_cleared((int)$USER->id);
        $params = self::validate_parameters(self::execute_parameters(), ['courseids' => $courseids]);
        $ids = array_values(array_unique(array_map('intval', $params['courseids'])));
        $allowedids = [];
        foreach ($ids as $courseid) {
            if ($courseid <= 1) {
                continue;
            }
            $context = \context_course::instance($courseid, IGNORE_MISSING);
            if (!$context) {
                continue;
            }

            $hasProgrammeAssignment =
                lecturer_teaching_helper::user_has_active_programme_course_assignment(
                    (int)$USER->id,
                    (int)$courseid
                );
            $entitled = student_assessment_entitlement_helper::is_entitled((int)$USER->id, (int)$courseid);

            // The student portal can submit pathway course IDs that are not
            // currently enrolled or entitled (for example, future curriculum
            // units). This is a list endpoint: ignore those IDs and return only
            // courses the current user may access instead of failing the whole
            // response with require_loginerror.
            $canviewcourse = $hasProgrammeAssignment
                || $entitled
                || is_siteadmin((int)$USER->id)
                || is_enrolled($context, (int)$USER->id, '', true)
                || has_capability('moodle/course:view', $context, (int)$USER->id);
            if ($canviewcourse) {
                $allowedids[] = $courseid;
            }
        }
        return ['assessments' => assessment_helper::list_for_courses($allowedids, (int)$USER->id)];
    }

    public static function assessment_structure(): external_single_structure {
        return new external_single_structure([
            'cmid' => new external_value(PARAM_INT, 'CM id'),
            'courseid' => new external_value(PARAM_INT, 'Course id'),
            'offeringid' => new external_value(PARAM_INT, 'Intake offering id'),
            'unitid' => new external_value(PARAM_INT, 'Section id'),
            'module' => new external_value(PARAM_ALPHA, 'quiz or assign'),
            'instanceid' => new external_value(PARAM_INT, 'Module instance id'),
            'name' => new external_value(PARAM_TEXT, 'Title'),
            'intro' => new external_value(PARAM_RAW, 'Intro HTML'),
            'assessmenttype' => new external_value(PARAM_ALPHANUMEXT, 'Type'),
            'programmeFinalAuthorized' => new external_value(PARAM_INT, 'Authorized programme-level Final Exam'),
            'visible' => new external_value(PARAM_INT, 'Visible'),
            'uservisible' => new external_value(PARAM_INT, 'Visible to this user'),
            'grademax' => new external_value(PARAM_FLOAT, 'Total marks'),
            'passmark' => new external_value(PARAM_FLOAT, 'Pass mark'),
            'questioncount' => new external_value(PARAM_INT, 'Question count'),
            'timeopen' => new external_value(PARAM_INT, 'Available from'),
            'timeclose' => new external_value(PARAM_INT, 'Closes'),
            'timelimit' => new external_value(PARAM_INT, 'Duration seconds'),
            'maxattempts' => new external_value(PARAM_INT, 'Max attempts'),
            'requirefullscreen' => new external_value(PARAM_INT, 'Require fullscreen'),
            'maxwarnings' => new external_value(PARAM_INT, 'Max warnings'),
            'warningaction' => new external_value(PARAM_ALPHANUMEXT, 'Warning action'),
            'section' => new external_value(PARAM_INT, 'Section number'),
            'programmeFinalAuthorized' => new external_value(
                PARAM_INT,
                'Authorized programme-level Final Exam',
                VALUE_DEFAULT,
                0
            ),
        ]);
    }

    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'assessments' => new external_multiple_structure(self::assessment_structure()),
        ]);
    }
}
