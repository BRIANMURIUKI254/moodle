<?php
require_once(__DIR__ . '/../../config.php');

use local_btiportal\lecture_attendance_helper;
use local_btiportal\timetable_helper;
use local_btiportal\timetable_occurrence_helper;

require_login();
if (isguestuser()) {
    throw new moodle_exception('noguest');
}
$id = required_param('id', PARAM_INT);
$date = optional_param('date', 0, PARAM_INT);
$entry = timetable_helper::get($id);
if (!$entry || $entry['status'] !== 'published'
        || !lecture_attendance_helper::can_mark($entry, (int)$USER->id)) {
    throw new moodle_exception('nopermissions', 'error', new moodle_url('/my/'));
}
$occurrences = timetable_occurrence_helper::occurrences($entry);
$url = new moodle_url('/local/btiportal/lecture_attendance.php', ['id' => $id]);
$PAGE->set_context(context_system::instance());
$PAGE->set_url($url);
$PAGE->set_title('Lecture attendance');
$PAGE->set_heading('Lecture attendance');
$error = '';
if (data_submitted()) {
    require_sesskey();
    $marks = optional_param_array('marks', [], PARAM_ALPHA);
    $result = lecture_attendance_helper::save($entry, $date, $marks, (int)$USER->id);
    if ($result['ok']) {
        redirect(new moodle_url($url, ['date' => $date]), 'Attendance saved.', null,
            \core\output\notification::NOTIFY_SUCCESS);
    }
    $error = $result['message'];
}
echo $OUTPUT->header();
echo $OUTPUT->heading('Lecture attendance');
if ($error !== '') {
    echo $OUTPUT->notification(s($error), \core\output\notification::NOTIFY_ERROR);
}
$options = [0 => 'Select a lecture date'];
foreach ($occurrences as $occurrence) {
    if ($occurrence['start'] <= time()) {
        $options[$occurrence['date']] = userdate($occurrence['start']);
    }
}
echo html_writer::start_tag('form', ['method' => 'get', 'action' => $url->out(false)]);
echo html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'id', 'value' => $id]);
echo html_writer::select($options, 'date', $date, false, ['class' => 'form-select mb-2']);
echo html_writer::tag('button', 'View attendance', ['type' => 'submit', 'class' => 'btn btn-secondary']);
echo html_writer::end_tag('form');
if (isset($occurrences[$date]) && $occurrences[$date]['start'] <= time()) {
    $saved = $DB->get_records('local_btiportal_lecture_attendance', ['timetableid' => $id, 'occurrencedate' => $date]);
    $bystudent = [];
    foreach ($saved as $mark) {
        $bystudent[(int)$mark->userid] = $mark->status;
    }
    echo html_writer::start_tag('form', ['method' => 'post', 'action' => $url->out(false)]);
    foreach (['sesskey' => sesskey(), 'date' => $date] as $name => $value) {
        echo html_writer::empty_tag('input', ['type' => 'hidden', 'name' => $name, 'value' => $value]);
    }
    $table = new html_table();
    $table->head = ['Student', 'Attendance'];
    $statuses = ['' => 'Unmarked'] + array_combine(lecture_attendance_helper::STATUSES, lecture_attendance_helper::STATUSES);
    foreach (lecture_attendance_helper::roster($entry) as $userid => $student) {
        $table->data[] = [s(fullname($student)), html_writer::select($statuses, 'marks[' . $userid . ']',
            $bystudent[$userid] ?? '', false)];
    }
    echo html_writer::table($table);
    echo html_writer::tag('button', 'Save attendance', ['type' => 'submit', 'class' => 'btn btn-primary']);
    echo html_writer::end_tag('form');
}
echo $OUTPUT->footer();
