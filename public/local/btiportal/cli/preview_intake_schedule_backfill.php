<?php
// Preview eligible intake schedules; this command never writes to the database.
define('CLI_SCRIPT', true);
require(__DIR__ . '/../../../../config.php');
require_once($CFG->libdir . '/clilib.php');

global $DB;
if (!$DB->get_manager()->table_exists('local_btiportal_intake_period')) {
    cli_error('Intake period table is not installed. Run the Moodle upgrade first.');
}
$sql = "SELECT pc.id, pc.name, pc.programmeid, pc.academicyearid, pc.semesterid,
               ay.name AS yearname, s.name AS semestername, s.startdate, s.enddate
          FROM {local_btiportal_programme_cohort} pc
          JOIN {local_btiportal_academic_year} ay ON ay.id = pc.academicyearid
          JOIN {local_btiportal_semester} s ON s.id = pc.semesterid AND s.academicyearid = ay.id
     LEFT JOIN {local_btiportal_intake_period} ip
            ON ip.programmecohortid = pc.id AND ip.yearofstudy = 1 AND ip.semestersequence = 1
         WHERE ip.id IS NULL
      ORDER BY pc.programmeid, pc.id";
$rows = $DB->get_records_sql($sql);
cli_writeln('Preview only; no records changed. Eligible missing Year 1, Semester 1 schedules: ' . count($rows));
foreach ($rows as $row) {
    cli_writeln(sprintf(
        'intake=%d programme=%d name=%s year=%s semester=%s start=%s end=%s',
        $row->id, $row->programmeid, $row->name, $row->yearname, $row->semestername,
        gmdate('Y-m-d', (int)$row->startdate), gmdate('Y-m-d', (int)$row->enddate)
    ));
}
