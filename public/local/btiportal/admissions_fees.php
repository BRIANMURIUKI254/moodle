<?php
/**
 * Admin: programme admissions fees and intakes (website catalogue + checkout).
 */
require_once(__DIR__ . '/../../config.php');

require_login();
$context = context_system::instance();
require_capability('local/btiportal:manageacademic', $context);

use local_btiportal\programme_cohort_helper;
use local_btiportal\programme_fees_helper;
use local_btiportal\programme_helper;

$programmeid = optional_param('programmeid', 0, PARAM_INT);
$action = optional_param('action', '', PARAM_ALPHAEXT);
$intakeid = optional_param('intakeid', 0, PARAM_INT);

$urlparams = $programmeid > 0 ? ['programmeid' => $programmeid] : [];
$baseurl = new moodle_url('/local/btiportal/admissions_fees.php', $urlparams);

$PAGE->set_context($context);
$PAGE->set_url($baseurl);
$PAGE->set_pagelayout('admin');
$PAGE->set_title(get_string('admissions_fees_admin', 'local_btiportal'));
$PAGE->set_heading(get_string('admissions_fees_admin', 'local_btiportal'));

// --- POST handlers ---
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_sesskey();
    if ($action === 'saveprogramme' && $programmeid > 0) {
        $reg = programme_fees_helper::major_to_minor(required_param('registrationfee', PARAM_RAW_TRIMMED));
        $course = programme_fees_helper::major_to_minor(required_param('initialcoursefee', PARAM_RAW_TRIMMED));
        $notes = optional_param('paymentarrangement', '', PARAM_RAW_TRIMMED);
        programme_fees_helper::save_programme_admissions_fees($programmeid, $reg, $course, $notes);
        redirect($baseurl, get_string('admissions_fees_saved', 'local_btiportal'), null, \core\output\notification::NOTIFY_SUCCESS);
    }

    if ($action === 'saveintake' && $programmeid > 0) {
        $result = programme_cohort_helper::save_intake([
            'id' => $intakeid,
            'programmeid' => $programmeid,
            'name' => required_param('intake_name', PARAM_TEXT),
            'status' => required_param('intake_status', PARAM_ALPHANUMEXT),
            'startdate' => optional_param('intake_start', '', PARAM_RAW_TRIMMED),
            'enddate' => optional_param('intake_end', '', PARAM_RAW_TRIMMED),
            'moodlecohortid' => optional_param('moodlecohortid', 0, PARAM_INT),
            'academicyearid' => optional_param('academicyearid', 0, PARAM_INT),
            'semesterid' => optional_param('semesterid', 0, PARAM_INT),
            'deliverymode' => optional_param('deliverymode', '', PARAM_TEXT),
            'registrationfeeamount' => programme_fees_helper::major_to_minor(
                optional_param('intake_registrationfee', '', PARAM_RAW_TRIMMED)
            ),
            'initialcoursefeeamount' => programme_fees_helper::major_to_minor(
                optional_param('intake_initialcoursefee', '', PARAM_RAW_TRIMMED)
            ),
            'paymentarrangement' => optional_param('intake_paymentarrangement', '', PARAM_RAW_TRIMMED),
        ]);
        if (!$result['ok']) {
            throw new moodle_exception('error', 'local_btiportal', '', $result['errors'][0]['message'] ?? '');
        }
        redirect($baseurl, get_string('admissions_intake_saved', 'local_btiportal'), null, \core\output\notification::NOTIFY_SUCCESS);
    }

}

if ($action === 'deleteintake' && $programmeid > 0 && $intakeid > 0) {
    require_sesskey();
    programme_cohort_helper::delete_intake($intakeid, $programmeid);
    redirect($baseurl, get_string('admissions_intake_deleted', 'local_btiportal'), null, \core\output\notification::NOTIFY_SUCCESS);
}

echo $OUTPUT->header();

echo html_writer::tag('p', get_string('admissions_fees_admin_intro', 'local_btiportal'));

$settingsurl = new moodle_url('/admin/settings.php', ['section' => 'local_btiportal']);
echo html_writer::div(
    html_writer::link($settingsurl, get_string('admissions_fees_plugin_settings', 'local_btiportal')),
    'mb-3'
);

if ($programmeid <= 0) {
    $programmes = programme_helper::list('active', null);
    $table = new html_table();
    $table->head = [
        get_string('admissions_col_programme', 'local_btiportal'),
        get_string('admissions_col_intakes', 'local_btiportal'),
        '',
    ];
    foreach ($programmes as $p) {
        $intakes = programme_cohort_helper::list_for_programme((int)$p['id'], false);
        $editurl = new moodle_url('/local/btiportal/admissions_fees.php', ['programmeid' => $p['id']]);
        $table->data[] = [
            format_string($p['code'] . ' — ' . $p['name']),
            count($intakes),
            html_writer::link($editurl, get_string('edit')),
        ];
    }
  echo html_writer::table($table);
  echo $OUTPUT->footer();
  return;
}

global $DB;
$programme = $DB->get_record('local_btiportal_programme', ['id' => $programmeid], '*', MUST_EXIST);
$fees = programme_fees_helper::get_programme_fees($programmeid);

echo html_writer::div(html_writer::link(
    new moodle_url('/local/btiportal/admissions_fees.php'),
    '← ' . get_string('back')
));

echo $OUTPUT->heading(format_string($programme->code . ' — ' . $programme->name), 3);

// Programme fees form.
echo $OUTPUT->heading(get_string('admissions_programme_fees', 'local_btiportal'), 4);
echo html_writer::tag('p', get_string('admissions_minor_units_help', 'local_btiportal'), ['class' => 'text-muted']);

echo html_writer::start_tag('form', ['method' => 'post', 'action' => $baseurl->out(false)]);
echo html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'sesskey', 'value' => sesskey()]);
echo html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'action', 'value' => 'saveprogramme']);

$feegrid = new html_table();
$feegrid->attributes['class'] = 'admintable generaltable';
$feegrid->data = [
    [get_string('admissions_registration_fee', 'local_btiportal'), html_writer::empty_tag('input', [
        'type' => 'text', 'name' => 'registrationfee', 'size' => 12,
        'value' => programme_fees_helper::minor_to_major_field($fees['registration']),
    ])],
    [get_string('admissions_initial_course_fee', 'local_btiportal'), html_writer::empty_tag('input', [
        'type' => 'text', 'name' => 'initialcoursefee', 'size' => 12,
        'value' => programme_fees_helper::minor_to_major_field($fees['initialcourse']),
    ])],
    [get_string('admissions_payment_arrangement', 'local_btiportal'), html_writer::tag('textarea', s($fees['paymentarrangement']), [
        'name' => 'paymentarrangement', 'rows' => 3, 'cols' => 60,
    ])],
];
echo html_writer::table($feegrid);
echo html_writer::empty_tag('input', ['type' => 'submit', 'class' => 'btn btn-primary', 'value' => get_string('savechanges')]);
echo html_writer::end_tag('form');

// Intakes list.
$intakes = programme_cohort_helper::list_for_programme($programmeid, false);
echo $OUTPUT->heading(get_string('admissions_intakes_heading', 'local_btiportal'), 4);
echo html_writer::tag('p', get_string('admissions_intake_id_help', 'local_btiportal'), ['class' => 'text-muted']);

$itable = new html_table();
$itable->head = [
    'intakeId',
    get_string('name'),
    get_string('admissions_col_status', 'local_btiportal'),
    get_string('admissions_col_dates', 'local_btiportal'),
    get_string('admissions_col_moodle_cohort', 'local_btiportal'),
    '',
];
foreach ($intakes as $in) {
    $delurl = new moodle_url($baseurl, ['action' => 'deleteintake', 'intakeid' => $in['id'], 'sesskey' => sesskey()]);
    $itable->data[] = [
        (int)$in['id'],
        format_string($in['name']),
        s($in['status']),
        programme_cohort_helper::format_for_website($in, $fees['currency'])['startDate']
            . ' – '
            . programme_cohort_helper::format_for_website($in, $fees['currency'])['endDate'],
        $in['moodlecohortid'] > 0 ? (int)$in['moodlecohortid'] : '—',
        html_writer::link($delurl, get_string('delete'), ['onclick' => "return confirm('" . get_string('confirm') . "');"]),
    ];
}
echo html_writer::table($itable);

// Add / edit intake form.
$editing = $intakeid > 0 ? programme_cohort_helper::get($intakeid) : null;
echo $OUTPUT->heading(
    $editing ? get_string('admissions_edit_intake', 'local_btiportal') : get_string('admissions_add_intake', 'local_btiportal'),
    4
);

$cohorts = $DB->get_records('cohort', null, 'name ASC', 'id,name', 0, 500);
$cohortoptions = [0 => get_string('none')];
foreach ($cohorts as $c) {
    $cohortoptions[(int)$c->id] = $c->name . ' (id ' . $c->id . ')';
}

$years = $DB->get_records('local_btiportal_academic_year', null, 'name DESC', 'id,name', 0, 100);
$yearoptions = [0 => get_string('none')];
foreach ($years as $y) {
    $yearoptions[(int)$y->id] = $y->name;
}

$semesters = $DB->get_records('local_btiportal_semester', null, 'id ASC', 'id,name,academicyearid', 0, 200);
$semoptions = [0 => get_string('none')];
foreach ($semesters as $s) {
    $semoptions[(int)$s->id] = $s->name . ' (year ' . $s->academicyearid . ')';
}

echo html_writer::start_tag('form', ['method' => 'post', 'action' => $baseurl->out(false)]);
echo html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'sesskey', 'value' => sesskey()]);
echo html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'action', 'value' => 'saveintake']);
if ($editing) {
    echo html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'intakeid', 'value' => (int)$editing['id']]);
}

$form = new html_table();
$form->data = [
    [get_string('name'), html_writer::empty_tag('input', [
        'type' => 'text', 'name' => 'intake_name', 'size' => 40,
        'value' => $editing ? $editing['name'] : '',
    ])],
    [get_string('admissions_col_status', 'local_btiportal'), html_writer::select([
        'open' => 'open', 'closed' => 'closed', 'full' => 'full',
    ], 'intake_status', $editing ? $editing['status'] : 'open', false)],
    ['startDate (YYYY-MM-DD)', html_writer::empty_tag('input', [
        'type' => 'text', 'name' => 'intake_start', 'placeholder' => '2027-01-01',
        'value' => $editing && $editing['startdate'] ? gmdate('Y-m-d', (int)$editing['startdate']) : '',
    ])],
    ['endDate (YYYY-MM-DD)', html_writer::empty_tag('input', [
        'type' => 'text', 'name' => 'intake_end', 'placeholder' => '2027-06-30',
        'value' => $editing && $editing['enddate'] ? gmdate('Y-m-d', (int)$editing['enddate']) : '',
    ])],
    [get_string('admissions_col_moodle_cohort', 'local_btiportal'), html_writer::select(
        $cohortoptions,
        'moodlecohortid',
        $editing ? (int)$editing['moodlecohortid'] : 0,
        false
    )],
    [get_string('admissions_academic_year', 'local_btiportal'), html_writer::select(
        $yearoptions,
        'academicyearid',
        $editing ? (int)$editing['academicyearid'] : 0,
        false
    )],
    [get_string('admissions_semester', 'local_btiportal'), html_writer::select(
        $semoptions,
        'semesterid',
        $editing ? (int)$editing['semesterid'] : 0,
        false
    )],
    [get_string('admissions_delivery_mode', 'local_btiportal'), html_writer::empty_tag('input', [
        'type' => 'text', 'name' => 'deliverymode', 'size' => 20,
        'value' => $editing ? $editing['deliverymode'] : '',
    ])],
    [get_string('admissions_registration_fee_override', 'local_btiportal'), html_writer::empty_tag('input', [
        'type' => 'text', 'name' => 'intake_registrationfee', 'size' => 12,
        'value' => $editing ? programme_fees_helper::minor_to_major_field((int)$editing['registrationfeeamount']) : '',
    ])],
    [get_string('admissions_initial_course_fee_override', 'local_btiportal'), html_writer::empty_tag('input', [
        'type' => 'text', 'name' => 'intake_initialcoursefee', 'size' => 12,
        'value' => $editing ? programme_fees_helper::minor_to_major_field((int)$editing['initialcoursefeeamount']) : '',
    ])],
    [get_string('admissions_payment_arrangement'), html_writer::tag('textarea', $editing ? s($editing['paymentarrangement']) : '', [
        'name' => 'intake_paymentarrangement', 'rows' => 2, 'cols' => 50,
    ])],
];
echo html_writer::table($form);
echo html_writer::empty_tag('input', ['type' => 'submit', 'class' => 'btn btn-primary', 'value' => get_string('savechanges')]);
echo html_writer::end_tag('form');

if ($editing) {
    echo html_writer::div(html_writer::link($baseurl, get_string('admissions_cancel_edit', 'local_btiportal')));
} else if ($intakes) {
    echo html_writer::tag('p', get_string('admissions_edit_intake_hint', 'local_btiportal'), ['class' => 'text-muted small']);
    foreach ($intakes as $in) {
        $eurl = new moodle_url($baseurl, ['intakeid' => $in['id']]);
        echo html_writer::div(html_writer::link($eurl, get_string('edit') . ': intakeId ' . $in['id']));
    }
}

echo $OUTPUT->footer();