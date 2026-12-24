<?php
require_once(__DIR__ . '/../../config.php');
require_once($CFG->libdir . '/adminlib.php');

use local_btiportal\semester_credit_helper;
use local_btiportal\semester_fees_helper;
use local_btiportal\semester_manual_payment_helper;
use local_btiportal\student_profile_helper;
use local_btiportal\student_semester_fees_helper;

admin_externalpage_setup('local_btiportal_feeledger');
require_capability('local/btiportal:managestudentfees', context_system::instance());

$url = new moodle_url('/local/btiportal/fee_ledger.php');
$userid = optional_param('userid', 0, PARAM_INT);
$yearid = optional_param('academicyearid', 0, PARAM_INT);
$semesterid = optional_param('semesterid', 0, PARAM_INT);
$periodselection = optional_param('period', '', PARAM_TEXT);
if (preg_match('/^(\d+):(\d+)$/', $periodselection, $periodmatch)) {
    $yearid = (int)$periodmatch[1];
    $semesterid = (int)$periodmatch[2];
}
$message = '';
$messagetype = \core\output\notification::NOTIFY_INFO;

if (data_submitted()) {
    require_sesskey();
    $action = optional_param('action', '', PARAM_ALPHANUMEXT);
    if ($action === 'record_payment') {
        $amount = semester_fees_helper::parse_usd_decimal(optional_param('amount', '', PARAM_RAW_TRIMMED));
        $paiddate = optional_param('paiddate', '', PARAM_RAW_TRIMMED);
        $parseddate = \DateTimeImmutable::createFromFormat('!Y-m-d', $paiddate, new \DateTimeZone('UTC'));
        $dateerrors = \DateTimeImmutable::getLastErrors();
        if (!$parseddate || ($dateerrors && ($dateerrors['warning_count'] || $dateerrors['error_count']))
                || $parseddate->format('Y-m-d') !== $paiddate) {
            $message = 'Enter a valid payment date.';
        } else if (empty($amount['ok'])) {
            $message = $amount['errors'][0]['message'] ?? 'Enter a valid amount.';
        } else {
            $result = semester_manual_payment_helper::record([
                'userid' => $userid,
                'academicyearid' => $yearid,
                'semesterid' => $semesterid,
                'amount' => (int)$amount['amount'],
                'method' => optional_param('method', '', PARAM_ALPHANUMEXT),
                'reference' => optional_param('reference', '', PARAM_TEXT),
                'note' => optional_param('note', '', PARAM_TEXT),
                'paidat' => $parseddate->getTimestamp(),
                'idempotencykey' => optional_param('idempotencykey', '', PARAM_ALPHANUMEXT),
            ], (int)$USER->id);
            if (!empty($result['ok'])) {
                redirect(new moodle_url($url, [
                    'userid' => $userid, 'academicyearid' => $yearid, 'semesterid' => $semesterid,
                ]), 'Payment recorded in the student ledger.', null, \core\output\notification::NOTIFY_SUCCESS);
            }
            $message = $result['errors'][0]['message'] ?? 'The payment was not recorded.';
        }
        $messagetype = \core\output\notification::NOTIFY_ERROR;
    } else if ($action === 'reverse_payment') {
        $result = semester_manual_payment_helper::reverse(
            optional_param('paymentid', 0, PARAM_INT),
            optional_param('reason', '', PARAM_TEXT),
            optional_param('idempotencykey', '', PARAM_ALPHANUMEXT),
            (int)$USER->id
        );
        if (!empty($result['ok'])) {
            redirect(new moodle_url($url, [
                'userid' => $userid, 'academicyearid' => $yearid, 'semesterid' => $semesterid,
            ]), 'Payment reversal recorded in the audit ledger.', null, \core\output\notification::NOTIFY_SUCCESS);
        }
        $message = $result['errors'][0]['message'] ?? 'The reversal was not recorded.';
        $messagetype = \core\output\notification::NOTIFY_ERROR;
    }
}

$students = student_profile_helper::list_directory();
$studentoptions = [0 => 'Choose a student'];
$selectedstudent = null;
foreach ($students as $student) {
    $studentoptions[(int)$student['userid']] = trim(($student['lastname'] ?? '') . ', '
        . ($student['firstname'] ?? '') . ' — ' . ($student['username'] ?? ''));
    if ((int)$student['userid'] === $userid) {
        $selectedstudent = $student;
    }
}
$profile = $userid > 0 ? student_profile_helper::get_by_userid($userid) : null;
if ($userid > 0 && !$profile) {
    throw new moodle_exception('invaliduser');
}
$periods = $profile ? semester_fees_helper::list_published_periods_for_programme((int)$profile['programmeid']) : [];
$selectedperiod = null;
foreach ($periods as $period) {
    if ((int)$period['academicyearid'] === $yearid && (int)$period['semesterid'] === $semesterid) {
        $selectedperiod = $period;
        break;
    }
}
if (!$selectedperiod && $periods) {
    $selectedperiod = $periods[0];
    $yearid = (int)$selectedperiod['academicyearid'];
    $semesterid = (int)$selectedperiod['semesterid'];
}

$title = 'Student fee ledger';
$PAGE->set_url($url, ['userid' => $userid, 'academicyearid' => $yearid, 'semesterid' => $semesterid]);
$PAGE->set_title($title);
$PAGE->set_heading($title);
echo $OUTPUT->header();
echo $OUTPUT->heading($title);
echo $OUTPUT->notification('Record cash, M-Pesa, bank, cheque, or other offline semester payments. Entries are auditable and reduce the student’s online balance.', 'info');
if ($message !== '') {
    echo $OUTPUT->notification($message, $messagetype);
}

echo html_writer::start_tag('form', ['method' => 'get', 'action' => $url->out(false), 'class' => 'mb-4']);
echo html_writer::start_div('row g-3 align-items-end');
echo html_writer::start_div('col-md-6');
echo html_writer::label('Student', 'fee-ledger-user');
echo html_writer::select($studentoptions, 'userid', $userid, false, ['id' => 'fee-ledger-user', 'class' => 'form-select']);
echo html_writer::end_div();
if ($profile) {
    $periodoptions = [];
    foreach ($periods as $period) {
        $periodoptions[(int)$period['academicyearid'] . ':' . (int)$period['semesterid']] =
            trim($period['academic_year'] . ' — ' . $period['semester']);
    }
    $currentkey = $yearid . ':' . $semesterid;
    echo html_writer::start_div('col-md-4');
    echo html_writer::label('Published semester', 'fee-ledger-period');
    echo html_writer::select($periodoptions, 'period', $currentkey, false, [
        'id' => 'fee-ledger-period', 'class' => 'form-select',
    ]);
    echo html_writer::end_div();
}
echo html_writer::start_div('col-md-2');
echo html_writer::tag('button', 'View ledger', ['type' => 'submit', 'class' => 'btn btn-primary']);
echo html_writer::end_div();
echo html_writer::end_div();
echo html_writer::end_tag('form');

if ($profile && !$periods) {
    echo $OUTPUT->notification('No published semester fee schedule exists for this student’s programme. Publish the semester fee schedule first; no payment can be applied until a bill exists.', 'warning');
} else if ($profile && $selectedperiod) {
    $bill = semester_fees_helper::compute_student_total((int)$profile['programmeid'], $yearid, $semesterid);
    $billrow = student_semester_fees_helper::get_row($userid, $yearid, $semesterid);
    if ($billrow && (int)$billrow->amount > 0) {
        $bill['amount'] = (int)$billrow->amount;
        $bill['currency'] = strtoupper((string)($billrow->currency ?: $bill['currency']));
    }
    $summary = semester_credit_helper::summary($userid, (int)$profile['programmeid'], $yearid, $semesterid,
        (int)$bill['amount'], (string)$bill['currency'], $billrow);
    $money = static fn(int $minor, string $currency): string => s($currency) . ' ' . number_format(max(0, $minor) / 100, 2);

    $studentname = $selectedstudent['fullname'] ?? ($studentoptions[$userid] ?? 'Student');
    echo $OUTPUT->heading(s((string)$studentname) . ' — ' . s($selectedperiod['academic_year'] . ' ' . $selectedperiod['semester']), 3);
    echo html_writer::start_div('card mb-4');
    echo html_writer::start_div('card-body');
    $programmename = $DB->get_field('local_btiportal_programme', 'name', ['id' => (int)$profile['programmeid']]);
    echo html_writer::tag('p', 'Programme: ' . s((string)($programmename ?: $profile['programmeid'])));
    echo html_writer::tag('p', 'Semester bill: ' . $money((int)$bill['amount'], (string)$bill['currency']));
    echo html_writer::tag('p', 'Recorded credits: ' . $money((int)$summary['amount_paid'], (string)$bill['currency']));
    echo html_writer::tag('p', 'Outstanding balance: ' . $money((int)$summary['balance'], (string)$bill['currency']));
    echo html_writer::tag('p', 'Status: ' . s((string)$summary['status']));
    echo html_writer::end_div();
    echo html_writer::end_div();

    if ($summary['status'] === 'Review') {
        echo $OUTPUT->notification('Existing payment history needs finance reconciliation. New ledger entries are disabled until reviewed.', 'warning');
    } else if ((int)$summary['balance'] > 0) {
        echo $OUTPUT->heading('Record an offline payment', 3);
        echo html_writer::start_tag('form', ['method' => 'post', 'action' => $url->out(false), 'class' => 'card card-body mb-4']);
        echo html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'sesskey', 'value' => sesskey()]);
        echo html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'action', 'value' => 'record_payment']);
        echo html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'userid', 'value' => $userid]);
        echo html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'academicyearid', 'value' => $yearid]);
        echo html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'semesterid', 'value' => $semesterid]);
        echo html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'idempotencykey', 'value' => bin2hex(random_bytes(32))]);
        echo html_writer::start_div('row g-3');
        echo html_writer::start_div('col-md-3');
        echo html_writer::label('Amount (' . s((string)$bill['currency']) . ')', 'fee-ledger-amount');
        echo html_writer::empty_tag('input', ['type' => 'number', 'step' => '0.01', 'min' => '0.01', 'max' => number_format((int)$summary['balance'] / 100, 2, '.', ''), 'required' => 'required', 'name' => 'amount', 'id' => 'fee-ledger-amount', 'class' => 'form-control']);
        echo html_writer::end_div();
        echo html_writer::start_div('col-md-3');
        echo html_writer::label('Payment method', 'fee-ledger-method');
        echo html_writer::select(['cash' => 'Cash', 'mpesa' => 'M-Pesa', 'bank_transfer' => 'Bank transfer', 'cheque' => 'Cheque', 'other' => 'Other'], 'method', 'mpesa', false, ['id' => 'fee-ledger-method', 'class' => 'form-select']);
        echo html_writer::end_div();
        echo html_writer::start_div('col-md-3');
        echo html_writer::label('Payment date', 'fee-ledger-date');
        echo html_writer::empty_tag('input', ['type' => 'date', 'name' => 'paiddate', 'id' => 'fee-ledger-date', 'value' => gmdate('Y-m-d'), 'max' => gmdate('Y-m-d'), 'required' => 'required', 'class' => 'form-control']);
        echo html_writer::end_div();
        echo html_writer::start_div('col-md-3');
        echo html_writer::label('Receipt / transaction reference', 'fee-ledger-reference');
        echo html_writer::empty_tag('input', ['type' => 'text', 'name' => 'reference', 'id' => 'fee-ledger-reference', 'maxlength' => 255, 'class' => 'form-control']);
        echo html_writer::end_div();
        echo html_writer::start_div('col-12');
        echo html_writer::label('Note', 'fee-ledger-note');
        echo html_writer::tag('textarea', '', ['name' => 'note', 'id' => 'fee-ledger-note', 'rows' => 2, 'class' => 'form-control']);
        echo html_writer::end_div();
        echo html_writer::end_div();
        echo html_writer::tag('button', 'Record payment', ['type' => 'submit', 'class' => 'btn btn-primary mt-3']);
        echo html_writer::end_tag('form');
    } else {
        echo $OUTPUT->notification('This published semester bill is fully paid.', 'success');
    }

    $events = semester_manual_payment_helper::list_for_period($userid, (int)$profile['programmeid'], $yearid, $semesterid);
    echo $OUTPUT->heading('Manual payment history', 3);
    if (!$events) {
        echo html_writer::tag('p', 'No manually recorded payments for this semester.');
    } else {
        $table = new html_table();
        $table->head = ['Date', 'Entry', 'Amount', 'Method', 'Receipt / transaction reference', 'Recorded by', 'Note / reversal reason', 'Action'];
        $table->data = [];
        $reversed = [];
        foreach ($events as $event) {
            if ((string)$event->eventtype === 'reversal') {
                $reversed[(int)$event->relatedpaymentid] = true;
            }
        }
        foreach ($events as $event) {
            $recorder = $DB->get_record('user', ['id' => (int)$event->recordedby], 'id,firstname,lastname', IGNORE_MISSING);
            $actioncell = '';
            if ((string)$event->eventtype === 'payment' && empty($reversed[(int)$event->id])) {
                $actioncell = html_writer::start_tag('form', ['method' => 'post', 'action' => $url->out(false)]);
                $actioncell .= html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'sesskey', 'value' => sesskey()]);
                $actioncell .= html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'action', 'value' => 'reverse_payment']);
                $actioncell .= html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'userid', 'value' => $userid]);
                $actioncell .= html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'academicyearid', 'value' => $yearid]);
                $actioncell .= html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'semesterid', 'value' => $semesterid]);
                $actioncell .= html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'paymentid', 'value' => (int)$event->id]);
                $actioncell .= html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'idempotencykey', 'value' => bin2hex(random_bytes(32))]);
                $actioncell .= html_writer::empty_tag('input', ['type' => 'text', 'name' => 'reason', 'required' => 'required', 'placeholder' => 'Reason for reversal', 'class' => 'form-control form-control-sm mb-1']);
                $actioncell .= html_writer::tag('button', 'Reverse', ['type' => 'submit', 'class' => 'btn btn-sm btn-outline-danger']);
                $actioncell .= html_writer::end_tag('form');
            } else if ((string)$event->eventtype === 'reversal') {
                $actioncell = 'Reversal';
            } else {
                $actioncell = 'Reversed';
            }
            $table->data[] = [
                userdate((int)$event->paidat, '%Y-%m-%d'),
                (string)$event->eventtype === 'payment' ? 'Payment' : 'Reversal',
                $money((int)$event->amount, (string)$event->currency),
                s((string)$event->method),
                s((string)$event->reference),
                $recorder ? s(fullname($recorder)) : 'Unknown user',
                s((string)$event->note),
                $actioncell,
            ];
        }
        echo html_writer::table($table);
    }
}

echo $OUTPUT->footer();
