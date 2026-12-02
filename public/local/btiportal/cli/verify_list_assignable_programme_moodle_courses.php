<?php
/**
 * Smoke-test programme container list used for lecturer Moodle assignment pickers.
 */
define('CLI_SCRIPT', true);

require __DIR__ . '/../../../config.php';
require_once($CFG->libdir . '/clilib.php');

list($options, $unrecognized) = cli_get_params(
    [
        'help' => false,
        'code' => '',
        'expect-courseid' => 0,
        'strict' => false,
    ],
    ['h' => 'help', 'c' => 'code', 'e' => 'expect-courseid']
);

if ($options['help'] || $unrecognized) {
    echo "Usage: php verify_list_assignable_programme_moodle_courses.php [--code=PROG001] [--expect-courseid=N] [--strict]\n";
    exit(0);
}

require_once($CFG->dirroot . '/local/btiportal/classes/lecturer_teaching_helper.php');
require_once($CFG->dirroot . '/local/btiportal/classes/programme_container_helper.php');

$strict = !empty($options['strict']);
$filter = trim((string)$options['code']);
$expectcourseid = (int)$options['expect-courseid'];

$items = \local_btiportal\lecturer_teaching_helper::list_assignable_programme_moodle_courses();
cli_writeln('Assignable programme containers: ' . count($items));

$bycode = [];
foreach ($items as $row) {
    $bycode[strtoupper((string)$row['programmecode'])] = $row;
}

foreach ($items as $row) {
    $line = sprintf(
        '%s programmeid=%d courseid=%d moodle=%s',
        $row['programmecode'],
        $row['programmeid'],
        $row['courseid'],
        $row['shortname']
    );
    if ($filter === '' || strcasecmp($row['programmecode'], $filter) === 0) {
        cli_writeln($line);
    }
}

if ($filter !== '') {
    $key = strtoupper($filter);
    if (empty($bycode[$key])) {
        cli_error('Programme code not in assignable list: ' . $filter);
    }
    $hit = $bycode[$key];
    if ($expectcourseid > 1 && (int)$hit['courseid'] !== $expectcourseid) {
        cli_error(sprintf(
            'Programme %s resolved to courseid %d (expected %d).',
            $filter,
            (int)$hit['courseid'],
            $expectcourseid
        ));
    }
    if (\local_btiportal\programme_container_helper::is_unit_moodle_course((int)$hit['courseid'])) {
        cli_writeln('PASS: courseid ' . (int)$hit['courseid'] . ' is unit-linked but still listed as programme container.');
    }
}

$explicitmapped = $DB->get_records_select(
    'local_btiportal_programme',
    'status = :status AND containercourseid > 1',
    ['status' => 'active'],
    '',
    'id,code,containercourseid'
);

$staleexplicit = [];
$missingvalidexplicit = [];
foreach ($explicitmapped as $programme) {
    $courseid = (int)$programme->containercourseid;
    $key = strtoupper((string)$programme->code);
    if (isset($bycode[$key])) {
        continue;
    }
    if (!$DB->record_exists('course', ['id' => $courseid])) {
        $staleexplicit[] = (string)$programme->code;
        continue;
    }
    $missingvalidexplicit[] = (string)$programme->code;
}

if ($staleexplicit) {
    cli_writeln('WARN: stale explicit containercourseid (Moodle course missing): ' . implode(', ', $staleexplicit));
}

if ($missingvalidexplicit) {
    cli_writeln(
        'WARN: valid explicit container mappings missing from assignable list: ' . implode(', ', $missingvalidexplicit)
    );
    if ($strict) {
        cli_error('Strict mode: valid explicit programme containers missing from assignable list.');
    }
} else if ($explicitmapped) {
    $validcount = count($explicitmapped) - count($staleexplicit);
    if ($validcount > 0) {
        cli_writeln('PASS: all ' . $validcount . ' valid explicit container mappings appear in assignable list.');
    }
}

$conflicts = $DB->get_records_sql(
    "SELECT containercourseid, COUNT(id) AS cnt
       FROM {local_btiportal_programme}
      WHERE status = 'active' AND containercourseid > 1
   GROUP BY containercourseid
     HAVING COUNT(id) > 1"
);
if ($conflicts) {
    foreach ($conflicts as $row) {
        cli_writeln('WARN: containercourseid ' . (int)$row->containercourseid . ' claimed by ' . (int)$row->cnt . ' active programmes.');
    }
} else {
    cli_writeln('PASS: no duplicate explicit containercourseid among active programmes.');
}

$fn = 'local_btiportal_list_assignable_programme_moodle_courses';
$registered = $DB->record_exists('external_functions', ['name' => $fn]);
cli_writeln('');
cli_writeln('external_functions.' . $fn . ': ' . ($registered ? 'OK' : 'MISSING (run upgrade + purge caches)'));

$service = $DB->get_record('external_services', ['shortname' => 'bti_portal_api'], '*', IGNORE_MISSING);
if (!$service) {
    cli_writeln('ERROR: bti_portal_api external service not found.');
    if ($strict) {
        cli_error('Strict mode: bti_portal_api service is required.');
    }
} else {
    $onservice = $DB->record_exists('external_services_functions', [
        'externalserviceid' => $service->id,
        'functionname' => $fn,
    ]);
    cli_writeln('bti_portal_api includes function: ' . ($onservice ? 'OK' : 'MISSING'));
    if ($strict && !$onservice) {
        cli_error('Strict mode: function not enabled on bti_portal_api.');
    }
}
