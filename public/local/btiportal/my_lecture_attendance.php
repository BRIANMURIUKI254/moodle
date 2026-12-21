<?php
require_once(__DIR__ . '/../../config.php');

require_login();
if (isguestuser()) {
    throw new moodle_exception('noguest');
}
$PAGE->set_context(context_system::instance());
$PAGE->set_url('/local/btiportal/my_lecture_attendance.php');
$PAGE->set_title('My lecture attendance');
$PAGE->set_heading('My lecture attendance');
$sql = "SELECT a.id, a.occurrencedate, a.status, t.moodlecourseid
          FROM {local_btiportal_lecture_attendance} a
          JOIN {local_btiportal_timetable} t ON t.id = a.timetableid
         WHERE a.userid = :userid
      ORDER BY a.occurrencedate DESC, a.id DESC";
$rows = $DB->get_records_sql($sql, ['userid' => $USER->id]);
echo $OUTPUT->header();
echo $OUTPUT->heading('My lecture attendance');
if (!$rows) {
    echo $OUTPUT->notification('No attendance has been recorded.', 'info');
} else {
    $table = new html_table();
    $table->head = ['Date', 'Course', 'Attendance'];
    foreach ($rows as $row) {
        $course = $DB->get_record('course', ['id' => $row->moodlecourseid], 'fullname', IGNORE_MISSING);
        $table->data[] = [userdate($row->occurrencedate, get_string('strftimedateshort', 'langconfig')),
            s($course->fullname ?? 'Course'), s($row->status)];
    }
    echo html_writer::table($table);
}
echo $OUTPUT->footer();
