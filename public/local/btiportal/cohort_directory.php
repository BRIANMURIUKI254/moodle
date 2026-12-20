<?php
require_once(__DIR__ . '/../../config.php');
require_once($CFG->libdir . '/adminlib.php');

admin_externalpage_setup('local_btiportal_cohorts');
require_capability('local/btiportal:manageacademic', context_system::instance());
$programmeid = optional_param('programmeid', 0, PARAM_INT);
$url = new moodle_url('/local/btiportal/cohort_directory.php');
$sql = "SELECT c.id, c.cohortcode, c.name, c.startdate, c.enddate, c.status, p.code AS programme
          FROM {local_btiportal_programme_cohort} c
          JOIN {local_btiportal_programme} p ON p.id = c.programmeid";
$params = [];
if ($programmeid > 0) {
    $sql .= ' WHERE c.programmeid = :programmeid';
    $params['programmeid'] = $programmeid;
}
$rows = $DB->get_records_sql($sql . ' ORDER BY p.code, c.cohortsequence, c.id', $params);
echo $OUTPUT->header();
echo $OUTPUT->heading('Programme cohorts');
$table = new html_table();
$table->head = ['Programme', 'Cohort code', 'Intake', 'Start', 'End', 'Status'];
foreach ($rows as $row) {
    $table->data[] = [s($row->programme), s($row->cohortcode), s($row->name),
        $row->startdate ? userdate($row->startdate, get_string('strftimedateshort', 'langconfig')) : '—',
        $row->enddate ? userdate($row->enddate, get_string('strftimedateshort', 'langconfig')) : '—',
        s($row->status)];
}
echo html_writer::table($table);
echo html_writer::link(new moodle_url('/local/btiportal/student_graduation.php'), 'Student graduation');
echo $OUTPUT->footer();
