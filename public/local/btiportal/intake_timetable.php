<?php
require_once(__DIR__ . '/../../config.php');
require_once($CFG->libdir . '/adminlib.php');

use local_btiportal\department_auth_helper;
use local_btiportal\programme_cohort_helper;
use local_btiportal\short_course_run_helper;
use local_btiportal\timetable_helper;

admin_externalpage_setup('local_btiportal_intake_timetable');
require_capability('local/btiportal:managetimetable', context_system::instance());

$url = new moodle_url('/local/btiportal/intake_timetable.php');
$id = optional_param('id', 0, PARAM_INT);
$scope = department_auth_helper::resolve_scope((int)$USER->id, null);
if (empty($scope['ok'])) {
    throw new moodle_exception('nopermissions', 'error', $url);
}
$entry = $id ? timetable_helper::get($id) : null;
if ($id && (!$entry || (!$scope['university']
        && !in_array((int)$entry['departmentid'], $scope['departmentids'], true)))) {
    throw new moodle_exception('invalidrecord', 'error', $url);
}
$errors = [];
$values = $entry ?: ['status' => 'draft', 'deliverymode' => 'on_campus'];
if ($submitted = data_submitted()) {
    require_sesskey();
    if (optional_param('cancelentry', 0, PARAM_BOOL) && $id) {
        $result = timetable_helper::cancel($id, (int)$USER->id);
    } else {
        $values = [
            'departmentid' => optional_param('departmentid', 0, PARAM_INT),
            'programmecohortid' => optional_param('programmecohortid', 0, PARAM_INT),
            'offeringid' => optional_param('offeringid', 0, PARAM_INT),
            'lecturerid' => optional_param('lecturerid', 0, PARAM_INT),
            'startday' => optional_param('startday', '', PARAM_TEXT),
            'endday' => optional_param('endday', '', PARAM_TEXT),
            'startclock' => optional_param('startclock', '', PARAM_TEXT),
            'endclock' => optional_param('endclock', '', PARAM_TEXT),
            'recurrence' => optional_param('recurrence', '', PARAM_TEXT),
            'room' => optional_param('room', '', PARAM_TEXT),
            'meetinglink' => optional_param('meetinglink', '', PARAM_URL),
            'deliverymode' => optional_param('deliverymode', 'on_campus', PARAM_ALPHANUMEXT),
            'status' => optional_param('status', 'draft', PARAM_ALPHANUMEXT),
            'notes' => optional_param('notes', '', PARAM_TEXT),
        ];
        $timestamp = static function(string $day, string $clock = '00:00'): int {
            if (!preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $day, $d)
                    || !preg_match('/^(\d{2}):(\d{2})$/', $clock, $t)
                    || !checkdate((int)$d[2], (int)$d[3], (int)$d[1])
                    || (int)$t[1] > 23 || (int)$t[2] > 59) {
                return 0;
            }
            return make_timestamp((int)$d[1], (int)$d[2], (int)$d[3], (int)$t[1], (int)$t[2]);
        };
        $input = $values;
        $input['startdate'] = $timestamp($values['startday']);
        $input['enddate'] = $timestamp($values['endday'] ?: $values['startday']);
        $input['sessiondate'] = $input['startdate'];
        $input['starttime'] = $timestamp($values['startday'], $values['startclock']);
        $input['endtime'] = $timestamp($values['startday'], $values['endclock']);
        $intake = programme_cohort_helper::get($values['programmecohortid']);
        $input['programmeid'] = (int)($intake['programmeid'] ?? 0);
        $offering = $values['offeringid'] ? $DB->get_record('local_btiportal_intake_offering',
            ['id' => $values['offeringid'], 'status' => 'active'], '*', IGNORE_MISSING) : null;
        if ($offering && (int)$offering->programmecohortid !== $values['programmecohortid']) {
            $errors[] = 'The selected offering belongs to a different intake.';
        } else if ($values['offeringid'] && !$offering) {
            $errors[] = 'The selected offering was not found.';
        }
        $input['courseunitid'] = (int)($offering->courseunitid ?? 0);
        $input['moodlecourseid'] = (int)($offering->moodlecourseid ?? 0);
        $input['academicyearid'] = (int)($offering->academicyearid ?? 0);
        $input['semesterid'] = (int)($offering->semesterid ?? 0);
        if (!$input['startdate'] || !$input['enddate'] || !$input['starttime'] || !$input['endtime']) {
            $errors[] = 'Enter valid dates and times.';
        }
        if (!$errors) {
            $result = $id ? timetable_helper::update($id, $input, (int)$USER->id)
                : timetable_helper::create($input, (int)$USER->id);
        }
    }
    if (isset($result)) {
        if (!empty($result['ok'])) {
            redirect($url, 'Timetable updated.', null, \core\output\notification::NOTIFY_SUCCESS);
        }
        foreach ($result['errors'] ?? [] as $error) {
            $errors[] = $error['message'];
        }
        foreach ($result['conflicts'] ?? [] as $conflict) {
            $errors[] = $conflict['message'];
        }
    }
}

$title = 'Intake timetable';
$PAGE->set_title($title);
$PAGE->set_heading($title);
echo $OUTPUT->header();
echo $OUTPUT->heading($title);
foreach ($errors as $error) {
    echo $OUTPUT->notification(s($error), \core\output\notification::NOTIFY_ERROR);
}

if ($entry && !isset($values['startday'])) {
    $values['startday'] = userdate($entry['startdate'], '%Y-%m-%d', 99, false);
    $values['endday'] = userdate($entry['enddate'], '%Y-%m-%d', 99, false);
    $values['startclock'] = userdate($entry['starttime'], '%H:%M', 99, false);
    $values['endclock'] = userdate($entry['endtime'], '%H:%M', 99, false);
    $values['offeringid'] = (int)($entry['offeringid'] ?? 0);
}
$departments = [0 => 'Select department'];
foreach ($DB->get_records('local_btiportal_department', ['status' => 'active'], 'name ASC') as $department) {
    if ($scope['university'] || in_array((int)$department->id, $scope['departmentids'], true)) {
        $departments[$department->id] = $department->name;
    }
}
$intakes = [0 => 'Select intake'];
foreach ($DB->get_records('local_btiportal_programme_cohort', [], 'programmeid ASC, startdate ASC') as $intake) {
    $programme = $DB->get_record('local_btiportal_programme', ['id' => $intake->programmeid], 'name', IGNORE_MISSING);
    $intakes[$intake->id] = ($programme->name ?? 'Programme') . ' — ' . $intake->name . ' (#' . $intake->id . ')';
}
$offerings = [0 => 'Short course / no semester offering'];
foreach ($DB->get_records('local_btiportal_intake_offering', ['status' => 'active'], 'programmecohortid ASC') as $offering) {
    $unit = $DB->get_record('local_btiportal_course_unit', ['id' => $offering->courseunitid], 'code,name', IGNORE_MISSING);
    $offerings[$offering->id] = ($intakes[$offering->programmecohortid] ?? 'Intake') . ' — '
        . ($unit->code ?? '') . ' ' . ($unit->name ?? '');
}
$lecturers = [0 => 'Select lecturer'];
$sql = "SELECT DISTINCT u.id, u.firstname, u.lastname
          FROM {user} u JOIN {local_btiportal_lecturer_dept} d ON d.userid = u.id
         WHERE d.status = 'active' AND u.deleted = 0 AND u.suspended = 0
      ORDER BY u.lastname, u.firstname";
foreach ($DB->get_records_sql($sql) as $lecturer) {
    $lecturers[$lecturer->id] = fullname($lecturer);
}
$action = new moodle_url($url, $id ? ['id' => $id] : []);
echo html_writer::start_tag('form', ['method' => 'post', 'action' => $action->out(false)]);
echo html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'sesskey', 'value' => sesskey()]);
$select = static function(string $name, string $label, array $options, $selected): void {
    echo html_writer::tag('label', s($label), ['for' => $name]);
    echo html_writer::select($options, $name, $selected, false, ['id' => $name, 'class' => 'form-select mb-3']);
};
$select('departmentid', 'Department', $departments, $values['departmentid'] ?? 0);
$select('programmecohortid', 'Programme intake', $intakes, $values['programmecohortid'] ?? 0);
$select('offeringid', 'Semester course offering', $offerings, $values['offeringid'] ?? 0);
$select('lecturerid', 'Lecturer', $lecturers, $values['lecturerid'] ?? 0);
foreach ([
    'startday' => ['First date', 'date'], 'endday' => ['Last date', 'date'],
    'startclock' => ['Start time', 'time'], 'endclock' => ['End time', 'time'],
    'recurrence' => ['Weekdays, e.g. Mon,Wed (leave blank for one session)', 'text'],
    'room' => ['Room', 'text'], 'meetinglink' => ['Meeting link', 'url'], 'notes' => ['Notes', 'text'],
] as $name => [$label, $type]) {
    echo html_writer::tag('label', s($label), ['for' => $name]);
    echo html_writer::empty_tag('input', ['id' => $name, 'name' => $name, 'type' => $type,
        'value' => $values[$name] ?? '', 'class' => 'form-control mb-3']);
}
$select('deliverymode', 'Delivery', array_combine(timetable_helper::DELIVERY_MODES,
    timetable_helper::DELIVERY_MODES), $values['deliverymode'] ?? 'on_campus');
$select('status', 'Status', ['draft' => 'Draft', 'published' => 'Published'], $values['status'] ?? 'draft');
echo html_writer::tag('button', 'Save session', ['type' => 'submit', 'class' => 'btn btn-primary']);
if ($id) {
    echo html_writer::tag('button', 'Cancel session', ['type' => 'submit', 'name' => 'cancelentry',
        'value' => 1, 'class' => 'btn btn-secondary ms-2']);
}
echo html_writer::end_tag('form');
echo $OUTPUT->heading('Scheduled sessions', 3);
$table = new html_table();
$table->head = ['Intake', 'Date', 'Lecturer', 'Status', 'Edit'];
foreach (timetable_helper::list((int)$USER->id) as $row) {
    $actions = html_writer::link(new moodle_url($url, ['id' => $row['id']]), 'Edit');
    if ($row['status'] === 'published') {
        $actions .= ' · ' . html_writer::link(
            new moodle_url('/local/btiportal/lecture_attendance.php', ['id' => $row['id']]), 'Attendance'
        );
    }
    $table->data[] = [s($intakes[$row['programmecohortid']] ?? ''), userdate($row['sessiondate']),
        s($row['lecturername']), s($row['status']), $actions];
}
echo html_writer::table($table);
echo $OUTPUT->footer();
