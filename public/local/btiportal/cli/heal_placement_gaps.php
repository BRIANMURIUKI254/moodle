<?php
/**
 * One-off heal: fill empty placement fields on active student profiles (gap resolver rules only).
 *
 * Default is dry-run. Pass --apply to persist.
 *
 * Usage:
 *   php local/btiportal/cli/heal_placement_gaps.php
 *   php local/btiportal/cli/heal_placement_gaps.php --apply
 *   php local/btiportal/cli/heal_placement_gaps.php --userid=74
 */
define('CLI_SCRIPT', true);

require(__DIR__ . '/../../../config.php');
require_once($CFG->libdir . '/clilib.php');

use local_btiportal\student_delivery_plan_helper;
use local_btiportal\student_profile_helper;

[$options, $unrecognized] = cli_get_params(
    ['help' => false, 'apply' => false, 'userid' => 0],
    ['h' => 'help', 'a' => 'apply', 'u' => 'userid']
);

if (!empty($options['help'])) {
    $help = <<<EOF
Fill only empty academicyearid / semesterid / curriculumsemesterid on active profiles.

  --apply          Write changes (default: dry-run only)
  --userid=N       Limit to one Moodle user id

EOF;
    echo $help;
    exit(0);
}

global $DB;

$apply = !empty($options['apply']);
$onlyuserid = (int)$options['userid'];

$params = [];
$where = "sp.academicstatus = 'active'
      AND (sp.curriculumsemesterid = 0 OR sp.academicyearid = 0 OR sp.semesterid = 0)";
if ($onlyuserid > 0) {
    $where .= ' AND sp.userid = :userid';
    $params['userid'] = $onlyuserid;
}

$sql = "SELECT sp.*
          FROM {local_btiportal_student_profile} sp
          JOIN {user} u ON u.id = sp.userid AND u.deleted = 0
         WHERE {$where}
      ORDER BY sp.userid ASC";

$rows = $DB->get_records_sql($sql, $params);
cli_writeln('heal_placement_gaps mode=' . ($apply ? 'APPLY' : 'dry-run') . ' candidates=' . count($rows));

$wouldupdate = 0;
$applied = 0;
$skipped = 0;

foreach ($rows as $row) {
    $profile = student_profile_helper::get_by_userid((int)$row->userid);
    if (!$profile) {
        $skipped++;
        continue;
    }
    $before = [
        'academicyearid' => (int)($profile['academicyearid'] ?? 0),
        'semesterid' => (int)($profile['semesterid'] ?? 0),
        'curriculumsemesterid' => (int)($profile['curriculumsemesterid'] ?? 0),
    ];
    $resolved = student_delivery_plan_helper::resolve_placement_gaps($profile, false);
    $after = [
        'academicyearid' => (int)($resolved['academicyearid'] ?? 0),
        'semesterid' => (int)($resolved['semesterid'] ?? 0),
        'curriculumsemesterid' => (int)($resolved['curriculumsemesterid'] ?? 0),
    ];

    $fills = [];
    foreach (['academicyearid', 'semesterid', 'curriculumsemesterid'] as $field) {
        if ($before[$field] <= 0 && $after[$field] > 0 && $after[$field] !== $before[$field]) {
            $fills[] = $field . '=' . $after[$field];
        }
    }

    if ($fills === []) {
        $skipped++;
        cli_writeln('profile id=' . (int)$profile['id'] . ' userid=' . (int)$profile['userid'] . ' no resolvable gaps');
        continue;
    }

    $wouldupdate++;
    cli_writeln('profile id=' . (int)$profile['id'] . ' userid=' . (int)$profile['userid'] . ' would set ' . implode(', ', $fills));

    if ($apply) {
        student_delivery_plan_helper::persist_profile_placement_gaps((int)$profile['userid']);
        $applied++;
    }
}

cli_writeln('summary: candidates=' . count($rows) . ' would_update=' . $wouldupdate . ' applied=' . $applied . ' skipped=' . $skipped);
if (!$apply && $wouldupdate > 0) {
    cli_writeln('Re-run with --apply to persist.');
}