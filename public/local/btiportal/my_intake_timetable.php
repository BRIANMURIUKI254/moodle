<?php
require_once(__DIR__ . '/../../config.php');

use local_btiportal\fees_gate_helper;
use local_btiportal\lecturer_department_helper;
use local_btiportal\programme_cohort_helper;
use local_btiportal\student_profile_helper;
use local_btiportal\timetable_helper;

require_login();
if (isguestuser()) {
    throw new moodle_exception('noguest');
}
$PAGE->set_context(context_system::instance());
$PAGE->set_url('/local/btiportal/my_intake_timetable.php');
$PAGE->set_title('My intake timetable');
$PAGE->set_heading('My intake timetable');
$userid = (int)$USER->id;
$entries = [];
$profile = student_profile_helper::get_by_userid($userid);
$studentblocked = $profile && !fees_gate_helper::access_allowed($userid);
if ($profile && !$studentblocked) {
    foreach (timetable_helper::list_for_student($userid) as $entry) {
        $entries[$entry['id']] = $entry;
    }
}
if (lecturer_department_helper::list($userid, null, 'active')) {
    foreach (timetable_helper::list_for_lecturer($userid, ['status' => 'published']) as $entry) {
        $entries[$entry['id']] = $entry;
    }
}
echo $OUTPUT->header();
echo $OUTPUT->heading('My intake timetable');
if ($studentblocked) {
    echo $OUTPUT->notification('Check your fee status to view student sessions.', 'info');
}
if (!$entries) {
    echo $OUTPUT->notification('No published sessions are available.', 'info');
} else {
    uasort($entries, static fn($a, $b) => [$a['startdate'], $a['starttime']] <=> [$b['startdate'], $b['starttime']]);
    $table = new html_table();
    $table->head = ['Intake', 'Course', 'Dates', 'Time', 'Lecturer', 'Location', 'Attendance'];
    foreach ($entries as $entry) {
        $intake = programme_cohort_helper::get((int)$entry['programmecohortid']);
        $course = $DB->get_record('course', ['id' => $entry['moodlecourseid']], 'fullname', IGNORE_MISSING);
        $dates = userdate($entry['startdate'], get_string('strftimedateshort', 'langconfig'));
        if ($entry['recurrence'] !== '') {
            $dates .= ' – ' . userdate($entry['enddate'], get_string('strftimedateshort', 'langconfig'))
                . ' · ' . $entry['recurrence'];
        }
        $location = s($entry['room'] ?: $entry['deliverymode']);
        if ($entry['meetinglink'] !== '') {
            $location .= ' · ' . html_writer::link(new moodle_url($entry['meetinglink']), 'Meeting');
        }
        $table->data[] = [
            s($intake['name'] ?? 'Intake'), s($course->fullname ?? 'Course'), s($dates),
            s(userdate($entry['starttime'], get_string('strftimetime', 'langconfig')) . ' – '
                . userdate($entry['endtime'], get_string('strftimetime', 'langconfig'))),
            s($entry['lecturername']), $location,
            (int)$entry['lecturerid'] === $userid
                ? html_writer::link(new moodle_url('/local/btiportal/lecture_attendance.php', ['id' => $entry['id']]), 'Mark')
                : '',
        ];
    }
    echo html_writer::table($table);
}
echo $OUTPUT->footer();
