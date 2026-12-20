<?php
require_once(__DIR__ . '/../../config.php');
require_once($CFG->libdir . '/adminlib.php');

use local_btiportal\student_graduation_helper;

admin_externalpage_setup('local_btiportal_graduation');
require_capability('local/btiportal:manageacademic', context_system::instance());
$userid = optional_param('userid', 0, PARAM_INT);
$url = new moodle_url('/local/btiportal/student_graduation.php');
if (data_submitted() && optional_param('recordgraduation', 0, PARAM_BOOL)) {
    require_sesskey();
    $reference = required_param('approvalreference', PARAM_TEXT);
    if (!optional_param('verified', 0, PARAM_BOOL)) {
        throw new moodle_exception('invalidparameter');
    }
    $result = student_graduation_helper::record($userid, (int)$USER->id, $reference);
    if ($result['ok']) {
        redirect($url, $result['message'], null, \core\output\notification::NOTIFY_SUCCESS);
    }
    \core\notification::error($result['message']);
}
$PAGE->set_title('Student graduation');
$PAGE->set_heading('Student graduation');
echo $OUTPUT->header();
echo $OUTPUT->heading('Student graduation');
echo html_writer::start_tag('form', ['method' => 'get', 'action' => $url->out(false)]);
echo html_writer::tag('label', 'Moodle student user ID', ['for' => 'userid']);
echo html_writer::empty_tag('input', ['type' => 'number', 'min' => 1, 'name' => 'userid', 'id' => 'userid',
    'value' => $userid ?: '', 'required' => 'required']);
echo html_writer::tag('button', 'Review student', ['type' => 'submit', 'class' => 'btn btn-secondary']);
echo html_writer::end_tag('form');
if ($userid > 0) {
    $review = student_graduation_helper::review($userid);
    $user = $DB->get_record('user', ['id' => $userid, 'deleted' => 0], 'id,firstname,lastname', IGNORE_MISSING);
    if (!$user || !$review['profile']) {
        echo $OUTPUT->notification('Student profile not found.', 'warning');
    } else {
        echo $OUTPUT->heading(s(fullname($user)), 3);
        echo html_writer::tag('p', 'Academic status: ' . s($review['profile']['academicstatus']));
        $list = [];
        foreach ($review['units'] as $unit) {
            $list[] = s($unit['name']) . ' — ' . ($unit['complete'] ? 'Complete' : 'Completion missing');
        }
        if ($list) {
            echo html_writer::alist($list);
        }
        foreach ($review['issues'] as $issue) {
            echo $OUTPUT->notification(s($issue), 'warning');
        }
        if (!$review['issues']) {
            echo html_writer::tag('p', 'Confirm final results, electives, institutional requirements and finance clearance against the approved graduation list.');
            echo html_writer::start_tag('form', ['method' => 'post', 'action' => $url->out(false)]);
            foreach (['sesskey' => sesskey(), 'userid' => $userid] as $key => $value) {
                echo html_writer::empty_tag('input', ['type' => 'hidden', 'name' => $key, 'value' => $value]);
            }
            echo html_writer::tag('label', 'Academic approval reference', ['for' => 'approvalreference']);
            echo html_writer::empty_tag('input', ['name' => 'approvalreference', 'id' => 'approvalreference', 'required' => 'required']);
            echo html_writer::tag('label', html_writer::empty_tag('input', [
                'type' => 'checkbox', 'name' => 'verified', 'value' => 1, 'required' => 'required',
            ]) . ' I confirm the institution has approved this student for graduation.');
            echo html_writer::tag('button', 'Record graduation', [
                'type' => 'submit', 'name' => 'recordgraduation', 'value' => 1, 'class' => 'btn btn-primary',
            ]);
            echo html_writer::end_tag('form');
        }
    }
}
echo $OUTPUT->footer();
