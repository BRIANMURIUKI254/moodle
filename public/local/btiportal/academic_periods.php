<?php
/** Admin-owned intake schedules and current-period overrides. */
require_once(__DIR__ . '/../../config.php');

require_login();
$context = context_system::instance();
require_capability('local/btiportal:manageacademic', $context);

$intakeid = optional_param('intakeid', 0, PARAM_INT);
$action = optional_param('action', '', PARAM_ALPHAEXT);
$returnurl = new moodle_url('/local/btiportal/academic_periods.php', $intakeid > 0 ? ['intakeid' => $intakeid] : []);

$PAGE->set_context($context);
$PAGE->set_url($returnurl);
$PAGE->set_pagelayout('admin');
$PAGE->set_title('Intake academic periods');
$PAGE->set_heading('Intake academic periods');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_sesskey();
    if ($action === 'saveperiod') {
        $result = \local_btiportal\intake_period_helper::save($intakeid, [
            'yearofstudy' => required_param('yearofstudy', PARAM_INT),
            'semestersequence' => required_param('semestersequence', PARAM_INT),
            'academicyearid' => required_param('academicyearid', PARAM_INT),
            'semesterid' => required_param('semesterid', PARAM_INT),
            'startdate' => required_param('periodstart', PARAM_RAW_TRIMMED),
            'enddate' => required_param('periodend', PARAM_RAW_TRIMMED),
        ]);
        if (empty($result['ok'])) {
            throw new moodle_exception('error', 'local_btiportal', '', $result['message'] ?? 'Could not save schedule.');
        }
        redirect($returnurl, 'Intake semester schedule saved.', null, \core\output\notification::NOTIFY_SUCCESS);
    }
    if ($action === 'saveoverride') {
        $result = \local_btiportal\intake_period_helper::save_override(
            required_param('scope', PARAM_ALPHANUMEXT),
            required_param('scopeid', PARAM_INT),
            [
                'yearofstudy' => required_param('overrideyear', PARAM_INT),
                'semestersequence' => required_param('overridesemester', PARAM_INT),
                'academicyearid' => required_param('overrideay', PARAM_INT),
                'semesterid' => required_param('overridesemid', PARAM_INT),
                'startdate' => optional_param('overridestart', '', PARAM_RAW_TRIMMED),
                'enddate' => optional_param('overrideend', '', PARAM_RAW_TRIMMED),
                'reason' => optional_param('reason', '', PARAM_TEXT),
            ],
            (int)$USER->id
        );
        if (empty($result['ok'])) {
            throw new moodle_exception('error', 'local_btiportal', '', $result['message'] ?? 'Could not save override.');
        }
        redirect($returnurl, 'Academic period override saved.', null, \core\output\notification::NOTIFY_SUCCESS);
    }
}
if ($action === 'clearoverride') {
    require_sesskey();
    \local_btiportal\intake_period_helper::clear_override(
        required_param('scope', PARAM_ALPHANUMEXT),
        required_param('scopeid', PARAM_INT)
    );
    redirect($returnurl, 'Override cleared; automatic intake scheduling is active again.', null, \core\output\notification::NOTIFY_SUCCESS);
}

echo $OUTPUT->header();
echo html_writer::tag('p', 'Academic periods are calculated separately for each intake. Marking a global academic year or semester current does not move students. Between dated semesters, students see the next scheduled semester. After the final dated semester, they remain in that semester with a schedule-complete status. A missing next semester date holds progression and shows a schedule warning.');

global $DB;
$intakes = $DB->get_records_sql(
    "SELECT pc.id, pc.name, p.name AS programmename
       FROM {local_btiportal_programme_cohort} pc
       JOIN {local_btiportal_programme} p ON p.id = pc.programmeid
   ORDER BY pc.name ASC, p.name ASC"
);
$intakeoptions = [0 => 'Select intake'];
foreach ($intakes as $row) {
    $intakeoptions[(int)$row->id] = format_string($row->name . ' — ' . $row->programmename) . ' (ID ' . (int)$row->id . ')';
}
echo html_writer::start_tag('form', ['method' => 'get', 'action' => $returnurl->out(false)]);
echo html_writer::tag('label', 'Intake ' . html_writer::select($intakeoptions, 'intakeid', $intakeid, false));
echo html_writer::empty_tag('input', ['type' => 'submit', 'class' => 'btn btn-secondary', 'value' => 'Open intake']);
echo html_writer::end_tag('form');

$years = $DB->get_records_select('local_btiportal_academic_year', "status <> 'archived'", null, 'startdate DESC, id DESC');
$yearoptions = [0 => 'Select academic year'];
foreach ($years as $year) {
    $yearoptions[(int)$year->id] = format_string($year->name) . ' [' . s($year->status) . ']';
}
$semesters = $DB->get_records('local_btiportal_semester', null, 'academicyearid DESC, sequence ASC');
$semesteroptions = [0 => 'Select institutional semester'];
foreach ($semesters as $semester) {
    $semesteroptions[(int)$semester->id] = format_string($semester->name) . ' (year ID ' . (int)$semester->academicyearid . ')';
}

if ($intakeid > 0) {
    $intake = \local_btiportal\programme_cohort_helper::get($intakeid);
    if (!$intake) {
        throw new moodle_exception('invalidrecord');
    }
    echo $OUTPUT->heading(format_string($intake['name']) . ' — semester schedule', 3);
    $schedule = $DB->get_records('local_btiportal_intake_period', ['programmecohortid' => $intakeid], 'yearofstudy ASC, semestersequence ASC');
    if (!$schedule) {
        echo $OUTPUT->notification('Schedule not set. Configure Year 1, Semester 1 before admitting students.', \core\output\notification::NOTIFY_WARNING);
    }
    $grid = new html_table();
    $grid->head = ['Year', 'Semester', 'Academic year', 'Semester dates'];
    foreach ($schedule as $row) {
        $ay = $DB->get_record('local_btiportal_academic_year', ['id' => (int)$row->academicyearid], 'name', IGNORE_MISSING);
        $sem = $DB->get_record('local_btiportal_semester', ['id' => (int)$row->semesterid], 'name', IGNORE_MISSING);
        $grid->data[] = [
            (int)$row->yearofstudy,
            (int)$row->semestersequence,
            $ay ? format_string($ay->name) . ' / ' . ($sem ? format_string($sem->name) : 'semester missing') : 'Academic period not linked',
            $row->startdate && $row->enddate ? userdate((int)$row->startdate, '%e %b %Y') . ' – ' . userdate((int)$row->enddate, '%e %b %Y') : 'Schedule not set',
        ];
    }
    if ($schedule) {
        echo html_writer::table($grid);
    }
    echo $OUTPUT->heading('Add or update semester dates', 4);
    echo html_writer::start_tag('form', ['method' => 'post', 'action' => $returnurl->out(false)]);
    echo html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'sesskey', 'value' => sesskey()]);
    echo html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'action', 'value' => 'saveperiod']);
    $form = new html_table();
    $form->data = [
        ['Year of study', html_writer::empty_tag('input', ['type' => 'number', 'min' => 1, 'name' => 'yearofstudy', 'required' => 'required'])],
        ['Semester sequence', html_writer::empty_tag('input', ['type' => 'number', 'min' => 1, 'name' => 'semestersequence', 'required' => 'required'])],
        ['Academic year', html_writer::select($yearoptions, 'academicyearid', 0, false)],
        ['Institutional semester', html_writer::select($semesteroptions, 'semesterid', 0, false)],
        ['Semester starts', html_writer::empty_tag('input', ['type' => 'date', 'name' => 'periodstart', 'required' => 'required'])],
        ['Semester ends', html_writer::empty_tag('input', ['type' => 'date', 'name' => 'periodend', 'required' => 'required'])],
    ];
    echo html_writer::table($form);
    echo html_writer::empty_tag('input', ['type' => 'submit', 'class' => 'btn btn-primary', 'value' => 'Save semester dates']);
    echo html_writer::end_tag('form');
}

echo $OUTPUT->heading('Override a current period', 3);
echo html_writer::tag('p', 'The precedence is student, then programme, then intake. Clearing an override restores automatic schedule calculation. Overrides change the period shown and used going forward; previous enrolments, bills, and payments remain.');
$scopeoptions = ['student' => 'Student (Moodle user ID)', 'programme' => 'Programme ID', 'intake' => 'Intake ID'];
echo html_writer::start_tag('form', ['method' => 'post', 'action' => $returnurl->out(false)]);
echo html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'sesskey', 'value' => sesskey()]);
echo html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'action', 'value' => 'saveoverride']);
$overrideform = new html_table();
$overrideform->data = [
    ['Scope', html_writer::select($scopeoptions, 'scope', 'student', false)],
    ['Scope ID', html_writer::empty_tag('input', ['type' => 'number', 'min' => 1, 'name' => 'scopeid', 'required' => 'required', 'value' => $intakeid ?: ''])],
    ['Year of study', html_writer::empty_tag('input', ['type' => 'number', 'min' => 1, 'name' => 'overrideyear', 'required' => 'required'])],
    ['Semester sequence', html_writer::empty_tag('input', ['type' => 'number', 'min' => 1, 'name' => 'overridesemester', 'required' => 'required'])],
    ['Academic year', html_writer::select($yearoptions, 'overrideay', 0, false)],
    ['Institutional semester', html_writer::select($semesteroptions, 'overridesemid', 0, false)],
    ['Override start date (optional)', html_writer::empty_tag('input', ['type' => 'date', 'name' => 'overridestart'])],
    ['Override end date (optional)', html_writer::empty_tag('input', ['type' => 'date', 'name' => 'overrideend'])],
    ['Reason', html_writer::tag('textarea', '', ['name' => 'reason', 'rows' => 2, 'cols' => 50])],
];
echo html_writer::table($overrideform);
echo html_writer::empty_tag('input', ['type' => 'submit', 'class' => 'btn btn-primary', 'value' => 'Set override']);
echo html_writer::end_tag('form');

$overrides = $DB->get_records('local_btiportal_period_override', null, 'scope ASC, scopeid ASC');
if ($overrides) {
    $otable = new html_table();
    $otable->head = ['Scope', 'ID', 'Period', 'Status', ''];
    foreach ($overrides as $row) {
        $clear = '';
        if ((int)$row->active === 1) {
            $clearurl = new moodle_url($returnurl, ['action' => 'clearoverride', 'scope' => $row->scope, 'scopeid' => $row->scopeid, 'sesskey' => sesskey()]);
            $clear = html_writer::link($clearurl, 'Clear override', ['onclick' => "return confirm('Clear this override?');"]);
        }
        $otable->data[] = [$row->scope, (int)$row->scopeid, 'Year ' . (int)$row->yearofstudy . ', Semester ' . (int)$row->semestersequence, (int)$row->active ? 'Active' : 'Cleared', $clear];
    }
    echo html_writer::table($otable);
}
echo $OUTPUT->footer();
