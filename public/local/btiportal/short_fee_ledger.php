<?php
require_once(__DIR__ . '/../../config.php');
require_once($CFG->libdir . '/adminlib.php');

use local_btiportal\short_course_payment_helper as ledger;
use local_btiportal\short_course_run_helper;
use local_btiportal\semester_fees_helper;
use local_btiportal\student_profile_helper;

admin_externalpage_setup('local_btiportal_shortfeeledger');
require_capability('local/btiportal:managestudentfees', context_system::instance());

$url = new moodle_url('/local/btiportal/short_fee_ledger.php');
$userid = optional_param('userid', 0, PARAM_INT);
$message = '';
if (data_submitted()) {
    require_sesskey();
    $action = required_param('action', PARAM_ALPHANUMEXT);
    if ($action === 'record' || $action === 'edit') {
        $parsed = semester_fees_helper::parse_usd_decimal(optional_param('amount', '', PARAM_RAW_TRIMMED));
        $date = optional_param('paiddate', '', PARAM_RAW_TRIMMED);
        $paidat = DateTimeImmutable::createFromFormat('!Y-m-d', $date, new DateTimeZone('UTC'));
        if (empty($parsed['ok']) || !$paidat || $paidat->format('Y-m-d') !== $date) {
            $message = 'Enter a valid amount and payment date.';
        } else {
            if ($action === 'edit') {
                $result = ledger::edit(required_param('paymentid', PARAM_INT), (int)$parsed['amount'],
                    required_param('method', PARAM_ALPHANUMEXT), optional_param('reference', '', PARAM_TEXT),
                    optional_param('note', '', PARAM_TEXT), $paidat->getTimestamp(),
                    required_param('reason', PARAM_TEXT), required_param('key', PARAM_ALPHANUMEXT), (int)$USER->id);
            } else {
                $result = ledger::record($userid, required_param('intakeid', PARAM_INT), (int)$parsed['amount'],
                    required_param('method', PARAM_ALPHANUMEXT), optional_param('reference', '', PARAM_TEXT),
                    optional_param('note', '', PARAM_TEXT), $paidat->getTimestamp(),
                    required_param('key', PARAM_ALPHANUMEXT), (int)$USER->id);
            }
            if (!empty($result['ok'])) {
                redirect(new moodle_url($url, ['userid' => $userid]), $action === 'edit' ? 'Payment corrected.' : 'Payment recorded.', null,
                    \core\output\notification::NOTIFY_SUCCESS);
            }
            $message = $result['errors'][0]['message'] ?? 'Payment was not recorded.';
        }
    } else if ($action === 'reverse') {
        $result = ledger::reverse(required_param('paymentid', PARAM_INT), required_param('reason', PARAM_TEXT),
            required_param('key', PARAM_ALPHANUMEXT), (int)$USER->id);
        if (!empty($result['ok'])) {
            redirect(new moodle_url($url, ['userid' => $userid]), 'Payment reversed.', null,
                \core\output\notification::NOTIFY_SUCCESS);
        }
        $message = $result['errors'][0]['message'] ?? 'Payment was not reversed.';
    }
}

$students = [0 => 'Choose a student'];
foreach (student_profile_helper::list_directory() as $student) {
    if (ledger::intake_for_student((int)$student['userid']) > 0) {
        $students[(int)$student['userid']] = trim($student['lastname'] . ', ' . $student['firstname']
            . ' — ' . $student['username']);
    }
}
$intakeid = $userid > 0 ? ledger::intake_for_student($userid) : 0;
$run = $intakeid ? short_course_run_helper::get_for_intake($intakeid) : null;
$editid = optional_param('editid', 0, PARAM_INT);
$editing = null;
if ($editid > 0 && $intakeid > 0 && ledger::table_exists()) {
    $editing = $DB->get_record(ledger::TABLE, ['id' => $editid, 'userid' => $userid,
        'intakeid' => $intakeid, 'eventtype' => 'payment'], '*', IGNORE_MISSING);
    if ($editing && $DB->record_exists(ledger::TABLE, ['eventtype' => 'reversal', 'relatedpaymentid' => $editid])) {
        $editing = null;
    }
}
$PAGE->set_url($url, ['userid' => $userid]);
$PAGE->set_title('Short-course fee ledger');
$PAGE->set_heading('Short-course fee ledger');
echo $OUTPUT->header();
echo $OUTPUT->heading('Short-course fee ledger');
echo html_writer::link(new moodle_url('/local/btiportal/fee_ledger.php'), 'Semester fee ledger',
    ['class' => 'btn btn-outline-primary mb-3']);
if ($message !== '') {
    echo $OUTPUT->notification(s($message), 'error');
}
echo html_writer::start_tag('form', ['method' => 'get', 'action' => $url->out(false), 'class' => 'mb-4']);
echo html_writer::label('Student', 'short-fee-user');
echo html_writer::select($students, 'userid', $userid, false, ['id' => 'short-fee-user', 'class' => 'form-select']);
echo html_writer::tag('button', 'View ledger', ['class' => 'btn btn-primary mt-2', 'type' => 'submit']);
echo html_writer::end_tag('form');
if ($userid > 0 && (!$intakeid || !$run || $run['totalfeeamount'] <= 0)) {
    echo $OUTPUT->notification('Assign the student to a short-course intake and save its total fee first.', 'warning');
} else if ($run) {
    try {
        $summary = ledger::summary($userid, $intakeid);
        $intake = \local_btiportal\programme_cohort_helper::get($intakeid);
        $programme = $DB->get_field('local_btiportal_programme', 'name', ['id' => (int)$intake['programmeid']]);
        $money = static fn(int $amount): string => s($summary['currency']) . ' ' . number_format($amount / 100, 2);
        echo $OUTPUT->heading(s($programme . ' — ' . $intake['name']), 3);
        foreach (['amount' => 'Total course fee', 'deposit_amount' => 'Required deposit',
                'amount_paid' => 'Confirmed payments', 'balance' => 'Outstanding balance'] as $field => $label) {
            echo html_writer::tag('p', $label . ': ' . $money((int)$summary[$field]));
        }
        if ($summary['balance'] > 0 || $editing) {
            echo $OUTPUT->heading($editing ? 'Edit offline payment' : 'Record an offline payment', 3);
            echo html_writer::start_tag('form', ['method' => 'post', 'action' => $url->out(false), 'class' => 'card card-body mb-4']);
            foreach (['sesskey' => sesskey(), 'action' => $editing ? 'edit' : 'record', 'userid' => $userid,
                    'intakeid' => $intakeid, 'key' => bin2hex(random_bytes(32))] as $name => $value) {
                echo html_writer::empty_tag('input', ['type' => 'hidden', 'name' => $name, 'value' => $value]);
            }
            if ($editing) {
                echo html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'paymentid', 'value' => $editing->id]);
            }
            echo html_writer::label('Amount received (' . s($summary['currency']) . ')', 'short-amount');
            echo html_writer::empty_tag('input', ['type' => 'number', 'name' => 'amount', 'id' => 'short-amount',
                'min' => '0.01', 'step' => '0.01', 'max' => number_format(($summary['balance'] + (int)($editing->amount ?? 0)) / 100, 2, '.', ''),
                'value' => $editing ? number_format($editing->amount / 100, 2, '.', '') : '',
                'required' => 'required', 'class' => 'form-control']);
            echo html_writer::label('Payment method', 'short-method');
            echo html_writer::select(['cash' => 'Cash', 'mpesa' => 'M-Pesa', 'bank_transfer' => 'Bank transfer',
                'cheque' => 'Cheque', 'other' => 'Other'], 'method', $editing->method ?? 'mpesa', false,
                ['id' => 'short-method', 'class' => 'form-select']);
            echo html_writer::label('Payment date', 'short-date');
            echo html_writer::empty_tag('input', ['type' => 'date', 'name' => 'paiddate', 'id' => 'short-date',
                'value' => gmdate('Y-m-d', $editing->paidat ?? time()), 'max' => gmdate('Y-m-d'), 'required' => 'required', 'class' => 'form-control']);
            echo html_writer::label('Receipt / transaction reference', 'short-ref');
            echo html_writer::empty_tag('input', ['type' => 'text', 'name' => 'reference', 'id' => 'short-ref',
                'maxlength' => 255, 'value' => $editing->reference ?? '', 'class' => 'form-control']);
            echo html_writer::label('Note', 'short-note');
            echo html_writer::tag('textarea', s($editing->note ?? ''), ['name' => 'note', 'id' => 'short-note', 'class' => 'form-control']);
            if ($editing) {
                echo html_writer::label('Reason for correction', 'short-reason');
                echo html_writer::empty_tag('input', ['type' => 'text', 'name' => 'reason', 'id' => 'short-reason',
                    'required' => 'required', 'class' => 'form-control']);
            }
            echo html_writer::tag('button', $editing ? 'Save correction' : 'Record payment', ['type' => 'submit', 'class' => 'btn btn-primary mt-3']);
            echo html_writer::end_tag('form');
            if ($editing) {
                echo html_writer::link(new moodle_url($url, ['userid' => $userid]), 'Cancel editing');
            }
        }
        echo $OUTPUT->heading('Manual payment history', 3);
        $events = ledger::events($userid, $intakeid);
        $reversed = [];
        foreach ($events as $event) {
            if ($event->eventtype === 'reversal') {
                $reversed[(int)$event->relatedpaymentid] = true;
            }
        }
        foreach ($events as $event) {
            echo html_writer::tag('p', s($event->eventtype) . ' — ' . $money((int)$event->amount)
                . ' — ' . s($event->method) . ' — ' . s($event->reference)
                . ' — ' . userdate((int)$event->paidat) . ' — ' . s($event->note));
            if ($event->eventtype === 'payment' && empty($reversed[(int)$event->id])) {
                echo html_writer::link(new moodle_url($url, ['userid' => $userid, 'editid' => $event->id]),
                    'Edit payment', ['class' => 'btn btn-sm btn-outline-primary mb-2']);
                echo html_writer::start_tag('form', ['method' => 'post', 'action' => $url->out(false)]);
                foreach (['sesskey' => sesskey(), 'action' => 'reverse', 'userid' => $userid,
                        'paymentid' => $event->id, 'key' => bin2hex(random_bytes(32))] as $name => $value) {
                    echo html_writer::empty_tag('input', ['type' => 'hidden', 'name' => $name, 'value' => $value]);
                }
                echo html_writer::empty_tag('input', ['type' => 'text', 'name' => 'reason', 'required' => 'required',
                    'placeholder' => 'Reason for reversal', 'class' => 'form-control']);
                echo html_writer::tag('button', 'Reverse payment', ['type' => 'submit', 'class' => 'btn btn-outline-danger mt-2']);
                echo html_writer::end_tag('form');
            }
        }
    } catch (DomainException $e) {
        echo $OUTPUT->notification(s($e->getMessage()), 'warning');
    }
}
echo $OUTPUT->footer();