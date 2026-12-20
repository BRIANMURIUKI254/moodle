<?php
require_once(__DIR__ . '/../../config.php');
require_once($CFG->libdir . '/adminlib.php');

use local_btiportal\student_academic_progression_helper as progression;

admin_externalpage_setup('local_btiportal_progression');
require_capability('local/btiportal:manageacademic', context_system::instance());
$url = new moodle_url('/local/btiportal/student_progression.php');
$userid = optional_param('userid', 0, PARAM_INT);
$action = optional_param('action', 'semester_progression', PARAM_ALPHAEXT);
$yearid = optional_param('academicyearid', 0, PARAM_INT);
$semesterid = optional_param('semesterid', 0, PARAM_INT);
$target = ['academicyearid' => $yearid, 'semesterid' => $semesterid];
if (!in_array($action, ['semester_progression', 'promotion'], true)) {
    throw new moodle_exception('invalidparameter');
}
if (data_submitted() && optional_param('confirmprogression', 0, PARAM_BOOL)) {
    require_sesskey();
    if (!optional_param('approved', 0, PARAM_BOOL) || $userid <= 0 || $yearid <= 0 || $semesterid <= 0) {
        throw new moodle_exception('invalidparameter');
    }
    $target['notes'] = required_param('notes', PARAM_TEXT);
    if (trim($target['notes']) === '') {
        throw new moodle_exception('invalidparameter');
    }
    $result = $action === 'promotion'
        ? progression::promote($userid, $target, (int)$USER->id, true)
        : progression::progress_semester($userid, $target, (int)$USER->id, true);
    if (!$result['ok']) {
        \core\notification::error($result['errors'][0]['message'] ?? 'Progression could not be recorded.');
    } else {
        $enrolment = $result['result']['academicenrolment'] ?? null;
        if (($enrolment['status'] ?? '') === 'failed' || isset($enrolment['errors'])) {
            \core\notification::warning('Placement recorded. Academic enrolment needs administrator follow-up.');
        } else {
            redirect($url, 'Academic progression recorded.', null, \core\output\notification::NOTIFY_SUCCESS);
        }
    }
}
echo $OUTPUT->header();
echo $OUTPUT->heading('Student progression');
echo html_writer::start_tag('form', ['method' => 'get', 'action' => $url->out(false)]);
foreach (['userid' => ['Student Moodle user ID', $userid], 'academicyearid' => ['Target academic year ID', $yearid],
        'semesterid' => ['Target institutional semester ID', $semesterid]] as $key => [$label, $value]) {
    echo html_writer::tag('label', $label, ['for' => $key]);
    echo html_writer::empty_tag('input', ['type' => 'number', 'min' => 1, 'required' => 'required',
        'id' => $key, 'name' => $key, 'value' => $value ?: '']);
}
echo html_writer::select(['semester_progression' => 'Semester progression', 'promotion' => 'Year promotion'],
    'action', $action, false);
echo html_writer::tag('button', 'Preview', ['type' => 'submit', 'class' => 'btn btn-secondary']);
echo html_writer::end_tag('form');
if ($userid > 0 && $yearid > 0 && $semesterid > 0) {
    $preview = $action === 'promotion' ? progression::preview_promotion($userid, $target)
        : progression::preview_semester_progression($userid, $target);
    if (!$preview['ok']) {
        foreach ($preview['errors'] as $error) {
            echo $OUTPUT->notification(s($error['message']), 'warning');
        }
    } else {
        $p = $preview['preview'];
        echo html_writer::tag('p', 'Target: ' . s($p['target']['curriculumyearname']) . ' · '
            . s($p['target']['curriculumsemestername']));
        echo html_writer::tag('p', 'Eligibility: ' . s($p['eligibility']['state'] ?? 'Not configured'));
        echo html_writer::tag('p', s($p['notice']));
        echo html_writer::start_tag('form', ['method' => 'post', 'action' => $url->out(false)]);
        foreach (['sesskey' => sesskey(), 'userid' => $userid, 'action' => $action,
                'academicyearid' => $yearid, 'semesterid' => $semesterid] as $key => $value) {
            echo html_writer::empty_tag('input', ['type' => 'hidden', 'name' => $key, 'value' => $value]);
        }
        echo html_writer::tag('label', 'Academic approval reference');
        echo html_writer::empty_tag('input', ['name' => 'notes', 'required' => 'required']);
        echo html_writer::tag('label', html_writer::empty_tag('input', ['type' => 'checkbox', 'name' => 'approved',
            'value' => 1, 'required' => 'required']) . ' I confirm academic approval for this progression.');
        echo html_writer::tag('button', 'Record progression and enrol', ['type' => 'submit',
            'name' => 'confirmprogression', 'value' => 1, 'class' => 'btn btn-primary']);
        echo html_writer::end_tag('form');
    }
}
echo $OUTPUT->footer();
