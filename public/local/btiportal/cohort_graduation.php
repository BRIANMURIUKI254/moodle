<?php
require_once(__DIR__ . '/../../config.php');
require_once($CFG->libdir . '/adminlib.php');

use local_btiportal\student_graduation_helper;
use local_btiportal\graduation_delivery_helper;

admin_externalpage_setup('local_btiportal_cohort_graduation');
require_capability('local/btiportal:manageacademic', context_system::instance());
$intakeid = optional_param('intakeid', 0, PARAM_INT);
$page = max(0, optional_param('page', 0, PARAM_INT));
$url = new moodle_url('/local/btiportal/cohort_graduation.php', ['intakeid' => $intakeid, 'page' => $page]);
$intake = $intakeid ? \local_btiportal\programme_cohort_helper::get($intakeid) : null;

if (data_submitted()) {
    require_sesskey();
    if (!$intake) {
        throw new moodle_exception('invalidparameter');
    }
    if (optional_param('retrydelivery', 0, PARAM_INT)) {
        $id = required_param('deliveryid', PARAM_INT);
        $row = $DB->get_record(graduation_delivery_helper::TABLE, ['id' => $id, 'intakeid' => $intakeid], '*', MUST_EXIST);
        if ($row->status === 'failed') {
            $DB->update_record(graduation_delivery_helper::TABLE, (object)[
                'id' => $id, 'status' => 'pending', 'lastattempt' => 0, 'lasterror' => '',
            ]);
        }
        redirect($url, 'Delivery queued for retry.');
    }
    if (optional_param('queueexisting', 0, PARAM_INT)) {
        $historyid = required_param('historyid', PARAM_INT);
        $history = \local_btiportal\student_academic_history_helper::get($historyid);
        $profile = $history ? \local_btiportal\student_profile_helper::get_by_userid((int)$history['userid']) : null;
        if (!$history || $history['actiontype'] !== 'graduation' || $history['approvalstatus'] !== 'recorded'
                || !$profile || $profile['academicstatus'] !== 'completed'
                || (int)$profile['programmecohortid'] !== $intakeid
                || (int)$profile['programmeid'] !== (int)$history['newprogrammeid']) {
            throw new moodle_exception('invalidparameter');
        }
        graduation_delivery_helper::enqueue($historyid, (int)$history['userid'], $intakeid);
        redirect($url, 'Existing graduation queued for certificate delivery.');
    }
    if (optional_param('approve', 0, PARAM_BOOL)) {
        $reference = trim(required_param('approvalreference', PARAM_TEXT));
        $ids = array_unique(optional_param_array('students', [], PARAM_INT));
        if (!$reference || !optional_param('confirmed', 0, PARAM_BOOL) || !$ids || count($ids) > 25) {
            throw new moodle_exception('invalidparameter');
        }
        $results = [];
        foreach ($ids as $userid) {
            $profile = \local_btiportal\student_profile_helper::get_by_userid($userid);
            if (!$profile || (int)$profile['programmecohortid'] !== $intakeid) {
                $results[] = 'Student ' . $userid . ': intake mismatch.';
                continue;
            }
            $result = student_graduation_helper::record($userid, (int)$USER->id, $reference);
            $results[] = 'Student ' . $userid . ': ' . $result['message'];
        }
        redirect($url, implode(' ', $results), null, \core\output\notification::NOTIFY_INFO);
    }
}

echo $OUTPUT->header();
echo $OUTPUT->heading('Cohort graduation and delivery');
$intakes = $DB->get_records('local_btiportal_programme_cohort', null, 'programmeid ASC, startdate DESC');
$options = [0 => 'Select an intake'];
foreach ($intakes as $item) {
    $programme = \local_btiportal\programme_helper::get((int)$item->programmeid);
    $options[$item->id] = ($programme['name'] ?? 'Programme') . ' — '
        . ($item->cohortcode ?: $item->name) . ' (' . $item->name . ')';
}
echo html_writer::start_tag('form', ['method' => 'get', 'action' => $url->out_omit_querystring()]);
echo html_writer::select($options, 'intakeid', $intakeid, false);
echo html_writer::tag('button', 'View cohort', ['type' => 'submit', 'class' => 'btn btn-secondary']);
echo html_writer::end_tag('form');
if ($intake) {
    $profiles = $DB->get_records('local_btiportal_student_profile', ['programmecohortid' => $intakeid],
        'userid ASC', '*', $page * 25, 25);
    $total = $DB->count_records('local_btiportal_student_profile', ['programmecohortid' => $intakeid]);
    echo $OUTPUT->heading('Graduation review', 3);
    echo html_writer::start_tag('form', ['method' => 'post', 'action' => $url->out(false)]);
    echo html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'sesskey', 'value' => sesskey()]);
    $table = new html_table();
    $table->head = ['Select', 'Student', 'Academic review', 'Email delivery'];
    $existing = [];
    foreach ($profiles as $profile) {
        $user = $DB->get_record('user', ['id' => $profile->userid, 'deleted' => 0]);
        if (!$user) {
            continue;
        }
        $review = student_graduation_helper::review((int)$user->id);
        $delivery = $DB->get_records(graduation_delivery_helper::TABLE,
            ['userid' => $user->id, 'intakeid' => $intakeid], 'id DESC', '*', 0, 1);
        $delivery = $delivery ? reset($delivery) : null;
        if (!$delivery && $profile->academicstatus === 'completed') {
            $history = \local_btiportal\student_academic_history_helper::list_for_user((int)$user->id, 'graduation');
            if ($history) {
                $entry = reset($history);
                if ($entry['approvalstatus'] === 'recorded' && (int)$entry['newprogrammeid'] === (int)$intake['programmeid']) {
                    $existing[] = $entry;
                }
            }
        }
        $select = !$review['issues'] ? html_writer::empty_tag('input', [
            'type' => 'checkbox', 'name' => 'students[]', 'value' => $user->id, 'aria-label' => fullname($user),
        ]) : '';
        $state = $delivery ? $delivery->status . ' (' . $delivery->attempts . ' attempts)' : 'Not queued';
        if ($delivery && $delivery->lasterror) {
            $state .= ' — ' . $delivery->lasterror;
        }
        $table->data[] = [$select, s(fullname($user)),
            s($review['issues'] ? implode(' ', $review['issues']) : 'Ready for approval'), s($state)];
    }
    echo html_writer::table($table);
    echo html_writer::tag('label', 'Academic approval reference', ['for' => 'approvalreference']);
    echo html_writer::empty_tag('input', ['name' => 'approvalreference', 'id' => 'approvalreference']);
    echo html_writer::tag('label', html_writer::empty_tag('input', [
        'type' => 'checkbox', 'name' => 'confirmed', 'value' => 1,
    ]) . ' I confirm the institution approved the selected graduates.');
    echo html_writer::tag('button', 'Record selected graduations', [
        'type' => 'submit', 'name' => 'approve', 'value' => 1, 'class' => 'btn btn-primary',
    ]);
    echo html_writer::end_tag('form');
    echo $OUTPUT->paging_bar($total, $page, 25, $url);
    foreach ($existing as $entry) {
        echo html_writer::start_tag('form', ['method' => 'post', 'action' => $url->out(false)]);
        foreach (['sesskey' => sesskey(), 'historyid' => $entry['id']] as $name => $value) {
            echo html_writer::empty_tag('input', ['type' => 'hidden', 'name' => $name, 'value' => $value]);
        }
        echo html_writer::tag('button', 'Queue existing graduation #' . $entry['id'], [
            'type' => 'submit', 'name' => 'queueexisting', 'value' => 1, 'class' => 'btn btn-secondary',
        ]);
        echo html_writer::end_tag('form');
    }
    $failed = $DB->get_records(graduation_delivery_helper::TABLE, ['intakeid' => $intakeid, 'status' => 'failed']);
    foreach ($failed as $row) {
        echo html_writer::start_tag('form', ['method' => 'post', 'action' => $url->out(false)]);
        foreach (['sesskey' => sesskey(), 'deliveryid' => $row->id] as $name => $value) {
            echo html_writer::empty_tag('input', ['type' => 'hidden', 'name' => $name, 'value' => $value]);
        }
        echo html_writer::tag('button', 'Retry failed delivery #' . $row->id, [
            'type' => 'submit', 'name' => 'retrydelivery', 'value' => 1, 'class' => 'btn btn-secondary',
        ]);
        echo html_writer::end_tag('form');
    }
}
echo $OUTPUT->footer();
