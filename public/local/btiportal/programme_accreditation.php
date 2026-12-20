<?php
require_once(__DIR__ . '/../../config.php');
require_once($CFG->libdir . '/adminlib.php');

use local_btiportal\programme_helper;

admin_externalpage_setup('local_btiportal_programmeaccreditation');
require_capability('local/btiportal:manageacademic', context_system::instance());

$programmeid = optional_param('programmeid', 0, PARAM_INT);
$url = new moodle_url('/local/btiportal/programme_accreditation.php');
$programmes = $DB->get_records('local_btiportal_programme', null, 'name ASC', 'id,code,name,accreditation');
if ($programmeid && !isset($programmes[$programmeid])) {
    throw new invalid_parameter_exception('Programme not found');
}

if (data_submitted() && optional_param('saveaccreditation', 0, PARAM_BOOL)) {
    require_sesskey();
    if (!$programmeid) {
        throw new invalid_parameter_exception('Select a programme');
    }
    $accreditation = optional_param('accreditation', '', PARAM_TEXT);
    $result = programme_helper::update($programmeid, ['accreditation' => $accreditation], (int)$USER->id);
    if (empty($result['ok'])) {
        throw new moodle_exception('error', 'error', $url, null, json_encode($result['errors'] ?? []));
    }
    redirect(new moodle_url($url, ['programmeid' => $programmeid]),
        get_string('programme_accreditation_saved', 'local_btiportal'), null, \core\output\notification::NOTIFY_SUCCESS);
}

$title = get_string('programme_accreditation_admin', 'local_btiportal');
$PAGE->set_title($title);
$PAGE->set_heading($title);
echo $OUTPUT->header();
echo $OUTPUT->heading($title);
if (!$programmeid) {
    $table = new html_table();
    $table->head = [get_string('name'), get_string('programme_accreditation_label', 'local_btiportal')];
    foreach ($programmes as $programme) {
        $link = html_writer::link(new moodle_url($url, ['programmeid' => $programme->id]),
            s($programme->code . ' — ' . $programme->name));
        $table->data[] = [$link, s((string)$programme->accreditation)];
    }
    echo html_writer::table($table);
} else {
    echo html_writer::link($url, get_string('back'));
    echo $OUTPUT->heading(format_string($programmes[$programmeid]->code . ' — ' . $programmes[$programmeid]->name), 3);
    $action = new moodle_url($url, ['programmeid' => $programmeid]);
    echo html_writer::start_tag('form', ['method' => 'post', 'action' => $action->out(false)]);
    echo html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'sesskey', 'value' => sesskey()]);
    echo html_writer::tag('label', get_string('programme_accreditation_label', 'local_btiportal'), ['for' => 'accreditation']);
    echo html_writer::tag('textarea', s((string)$programmes[$programmeid]->accreditation), [
        'id' => 'accreditation', 'name' => 'accreditation', 'rows' => 4, 'class' => 'form-control mb-3',
    ]);
    echo html_writer::tag('button', get_string('savechanges'), [
        'type' => 'submit', 'name' => 'saveaccreditation', 'value' => 1, 'class' => 'btn btn-primary',
    ]);
    echo html_writer::end_tag('form');
}
echo $OUTPUT->footer();
