<?php
/**
 * Print student profile, admissions application, and intake side by side.
 *
 * Usage: php local/btiportal/cli/verify_student_placement.php [userid|username]
 */
define('CLI_SCRIPT', true);

require(__DIR__ . '/../../../config.php');
require_once($CFG->libdir . '/clilib.php');

use local_btiportal\admissions_application_helper;
use local_btiportal\programme_cohort_helper;
use local_btiportal\student_context_helper;
use local_btiportal\student_course_access_helper;
use local_btiportal\student_intake_helper;
use local_btiportal\student_portal_helper;
use local_btiportal\student_profile_helper;
use local_btiportal\student_unit_pathway_helper;

[$options, $unrecognized] = cli_get_params(['help' => false], ['h' => 'help']);
if (!empty($options['help']) || empty($unrecognized)) {
    echo "Usage: php local/btiportal/cli/verify_student_placement.php <userid|username>\n";
    echo "Example: php local/btiportal/cli/verify_student_placement.php 74\n";
    echo "         php local/btiportal/cli/verify_student_placement.php shariff2\n";
    exit(0);
}

$key = trim((string)($unrecognized[0] ?? ''));
if ($key === '') {
    cli_error('userid or username required');
}

global $DB;
$userid = ctype_digit($key) ? (int)$key : (int)$DB->get_field('user', 'id', ['username' => $key, 'deleted' => 0]);
if ($userid <= 0) {
    cli_error('User not found: ' . $key);
}

$user = $DB->get_record('user', ['id' => $userid], '*', MUST_EXIST);
$profile = student_profile_helper::get_by_userid($userid);
$enriched = $profile ? student_portal_helper::enrich_profile($profile) : null;

cli_writeln('=== Moodle user ===');
cli_writeln('id=' . $userid . ' username=' . $user->username . ' idnumber=' . ($user->idnumber ?? ''));

cli_writeln('');
cli_writeln('=== Student profile (mdl_local_btiportal_student_profile) ===');
if (!$profile) {
    cli_writeln('(none)');
} else {
    foreach ([
        'id', 'programmeid', 'schoolid', 'departmentid', 'curriculumid', 'curriculumyearid',
        'curriculumsemesterid', 'academicyearid', 'semesterid', 'programmecohortid', 'intake',
        'admissionstatus', 'academicstatus',
    ] as $field) {
        cli_writeln($field . '=' . ($profile[$field] ?? ''));
    }
    if ($enriched) {
        cli_writeln('--- enriched labels ---');
        foreach ([
            'programmename', 'schoolname', 'departmentname', 'curriculumname', 'curriculumyearlabel',
            'curriculumsemesterlabel', 'academicyearname', 'semestername', 'yearofstudy',
        ] as $label) {
            cli_writeln($label . '=' . ($enriched[$label] ?? ''));
        }
    }
}

cli_writeln('');
cli_writeln('=== Admissions application ===');
$app = $DB->get_record('local_btiportal_admissions_application', ['userid' => $userid], '*', IGNORE_MISSING);
if (!$app) {
    cli_writeln('(none for userid)');
} else {
    foreach ([
        'applicationreference', 'programmeid', 'userid', 'requestedcohortid', 'assignedcohortid',
        'registrationpaid', 'coursepaid', 'intakefinalized',
    ] as $field) {
        cli_writeln($field . '=' . ($app->$field ?? ''));
    }
}

$intakeid = 0;
if ($profile) {
    $intakeid = (int)($profile['programmecohortid'] ?? 0);
}
if ($intakeid <= 0 && $app) {
    $intakeid = (int)($app->assignedcohortid ?: $app->requestedcohortid);
}

cli_writeln('');
cli_writeln('=== Programme intake (cohort row) ===');
if ($intakeid <= 0) {
    cli_writeln('(not linked)');
} else {
    $intake = programme_cohort_helper::get($intakeid);
    if (!$intake) {
        cli_writeln('intake id ' . $intakeid . ' not found');
    } else {
        foreach ($intake as $k => $v) {
            cli_writeln($k . '=' . (is_scalar($v) ? $v : json_encode($v)));
        }
        if ((int)$intake['moodlecohortid'] > 0) {
            $cohort = $DB->get_record('cohort', ['id' => (int)$intake['moodlecohortid']], 'id,name,idnumber', IGNORE_MISSING);
            cli_writeln('moodle_cohort=' . ($cohort ? $cohort->id . ' ' . $cohort->name : 'missing'));
        } else {
            cli_writeln('moodle_cohort=(none — finalize would auto-create)');
        }
    }
}

cli_writeln('');
cli_writeln('=== Portal student context (dashboard hero API) ===');
$ctx = student_context_helper::get_for_user($userid);
cli_writeln('has_academic_profile=' . ($ctx['has_academic_profile'] ? '1' : '0'));
cli_writeln(json_encode($ctx['profile'], JSON_PRETTY_PRINT));

cli_writeln('');
cli_writeln('=== Class start (intake + pathway current units) ===');
$storedcohort = $profile ? (int)($profile['programmecohortid'] ?? 0) : 0;
if ($storedcohort <= 0) {
    cli_writeln('intake_start=(skipped — programmecohortid is 0 on profile)');
} else {
    $intakestart = student_intake_helper::get_class_start_for_student($userid);
    cli_writeln('intake_start=' . $intakestart . ($intakestart > 0 ? ' (' . gmdate('Y-m-d', $intakestart) . ' UTC)' : ''));
    $pathway = student_unit_pathway_helper::get_pathway($userid);
    $pathway = student_course_access_helper::annotate_pathway($userid, $pathway);
    $units = $pathway['current'] ?? [];
    if (!$units) {
        cli_writeln('current_classes=(none in pathway current bucket)');
    } else {
        foreach ($units as $unit) {
            $line = sprintf(
                '%s %s courseunitid=%d moodlecourseid=%d effective_start=%d not_started=%d',
                (string)($unit['code'] ?? ''),
                (string)($unit['name'] ?? ''),
                (int)($unit['courseunitid'] ?? 0),
                (int)($unit['moodlecourseid'] ?? 0),
                (int)($unit['effective_start'] ?? 0),
                (int)($unit['not_started'] ?? 0)
            );
            if (!empty($unit['effective_start'])) {
                $line .= ' (' . gmdate('Y-m-d', (int)$unit['effective_start']) . ' UTC)';
            }
            cli_writeln($line);
        }
    }
}

cli_writeln('');
cli_writeln('Done.');