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
        if ((int)($intake['moodlecohortid'] ?? 0) <= 0) {
            return academic_api_response::for_external(academic_api_response::fail_field(
                'programmecohortid', 'This intake has no linked Moodle cohort. Link a cohort before assigning a lecturer.'
            ));
        }
        if (!$DB->record_exists('user', ['id' => $userid, 'deleted' => 0])) {
            return academic_api_response::for_external(academic_api_response::fail_field('userid', 'Lecturer account not found'));
        }

        $cohortid = (int)$intake['moodlecohortid'];
        $wasmember = $DB->record_exists('cohort_members', ['cohortid' => $cohortid, 'userid' => $userid]);
        if (!$wasmember) {
            require_once($CFG->dirroot . '/cohort/lib.php');
            cohort_add_member($cohortid, $userid);
        }
        $ismember = $DB->record_exists('cohort_members', ['cohortid' => $cohortid, 'userid' => $userid]);
        if (!$ismember) {
            return academic_api_response::for_external(academic_api_response::fail_field('programmecohortid', 'Moodle could not add the lecturer to this cohort'));
        }

        return academic_api_response::for_external(academic_api_response::ok([
            'ok' => true,
            'cohortid' => $cohortid,
            'already' => $wasmember,
        ]));
    }

    public static function execute_returns(): external_single_structure {
        return academic_api_response::returns_structure([
            'ok' => new external_value(PARAM_BOOL, 'Lecturer is a cohort member'),
            'cohortid' => new external_value(PARAM_INT, 'Moodle cohort id'),
            'already' => new external_value(PARAM_BOOL, 'Membership already existed'),
        ]);
    }
}
