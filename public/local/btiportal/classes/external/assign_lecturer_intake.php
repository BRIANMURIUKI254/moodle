<?php
namespace local_btiportal\external;

defined('MOODLE_INTERNAL') || die();

use core_external\external_api;
use core_external\external_function_parameters;
use core_external\external_single_structure;
use core_external\external_value;
use local_btiportal\academic_api_response;
use local_btiportal\academic_auth_helper;
use local_btiportal\programme_cohort_helper;
use local_btiportal\programme_helper;
use local_btiportal\short_course_run_helper;
use local_btiportal\lecturer_teaching_helper;

class assign_lecturer_intake extends external_api {
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'userid' => new external_value(PARAM_INT, 'Moodle lecturer user id'),
            'programmecohortid' => new external_value(PARAM_INT, 'Programme intake id'),
        ]);
    }

    public static function execute(int $userid, int $programmecohortid): array {
        global $CFG, $DB;
        self::validate_parameters(self::execute_parameters(), compact('userid', 'programmecohortid'));
        $context = \context_system::instance();
        self::validate_context($context);
        academic_auth_helper::require_manage_academic();

        $intake = programme_cohort_helper::get($programmecohortid);
        if (!$intake) {
            return academic_api_response::for_external(academic_api_response::fail_field('programmecohortid', 'Admissions intake not found'));
        }
        $deliverymodel = programme_helper::delivery_model((int)$intake['programmeid']);
        // The intake cohort enrols its members as students, so a short-course lecturer never joins it.
        $shortcourse = $deliverymodel === 'short_course';
        if (!$shortcourse && (int)($intake['moodlecohortid'] ?? 0) <= 0) {
            return academic_api_response::for_external(academic_api_response::fail_field(
                'programmecohortid', 'This intake has no linked Moodle cohort. Link a cohort before assigning a lecturer.'
            ));
        }
        if (!$DB->record_exists('user', ['id' => $userid, 'deleted' => 0])) {
            return academic_api_response::for_external(academic_api_response::fail_field('userid', 'Lecturer account not found'));
        }

        $cohortid = (int)($intake['moodlecohortid'] ?? 0);
        $wasmember = $DB->record_exists('cohort_members', ['cohortid' => $cohortid, 'userid' => $userid]);
        if (!$shortcourse && !$wasmember) {
            require_once($CFG->dirroot . '/cohort/lib.php');
            cohort_add_member($cohortid, $userid);
        }
        $ismember = $shortcourse || $DB->record_exists('cohort_members', ['cohortid' => $cohortid, 'userid' => $userid]);
        if (!$ismember) {
            return academic_api_response::for_external(academic_api_response::fail_field('programmecohortid', 'Moodle could not add the lecturer to this cohort'));
        }

        $courseid = 0;
        if ($shortcourse) {
            $run = short_course_run_helper::get_for_intake($programmecohortid);
            $courseid = (int)($run['courseid'] ?? 0);
            if ($courseid <= 1) {
                return academic_api_response::for_external(academic_api_response::fail_field(
                    'programmecohortid', 'The short-course intake has no provisioned Moodle course yet.'
                ));
            }
            $wasmember = lecturer_teaching_helper::user_teaches_short_course($userid, $courseid);
            $teaching = lecturer_teaching_helper::assign_moodle_course($userid, $courseid, 'editingteacher');
            if (empty($teaching['ok'])) {
                $errors = $teaching['errors'] ?? [['field' => 'courseid', 'message' => 'Could not assign lecturer to the short-course Moodle run']];
                return academic_api_response::for_external(academic_api_response::fail($errors));
            }
        }

        return academic_api_response::for_external(academic_api_response::ok([
            'ok' => true,
            'cohortid' => $cohortid,
            'already' => $wasmember,
            'courseid' => $courseid,
            'deliverymodel' => $deliverymodel,
        ]));
    }

    public static function execute_returns(): external_single_structure {
        return academic_api_response::returns_structure([
            'ok' => new external_value(PARAM_BOOL, 'Lecturer is a cohort member'),
            'cohortid' => new external_value(PARAM_INT, 'Moodle cohort id'),
            'already' => new external_value(PARAM_BOOL, 'Membership already existed'),
            'courseid' => new external_value(PARAM_INT, 'Short-course Moodle course id, if assigned', VALUE_OPTIONAL),
            'deliverymodel' => new external_value(PARAM_ALPHANUMEXT, 'Programme delivery model', VALUE_OPTIONAL),
        ]);
    }
}
