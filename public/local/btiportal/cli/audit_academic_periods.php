<?php
define('CLI_SCRIPT', true);
require(__DIR__ . '/../../../../config.php');
require_once($CFG->libdir . '/clilib.php');

use local_btiportal\academic_period_resolver;
use local_btiportal\student_profile_helper;

global $DB;
fputcsv(STDOUT, ['userid', 'username', 'name', 'programmeid', 'intakeid', 'issue', 'stored_year_id', 'stored_semester_id', 'resolved_year_id', 'resolved_semester_id', 'bill_status', 'bill_amount', 'bill_currency']);
$profiles = $DB->get_records_sql(
    "SELECT sp.*, u.username, u.firstname, u.lastname
       FROM {local_btiportal_student_profile} sp
       JOIN {user} u ON u.id = sp.userid AND u.deleted = 0
   ORDER BY sp.userid ASC"
);
foreach ($profiles as $profile) {
    $period = academic_period_resolver::for_student((int)$profile->userid);
    $storedyear = (int)($profile->academicyearid ?? 0);
    $storedsem = (int)($profile->semesterid ?? 0);
    $resolvedyear = (int)($period['academicyearid'] ?? 0);
    $resolvedsem = (int)($period['semesterid'] ?? 0);
    $name = trim($profile->firstname . ' ' . $profile->lastname);
    if (empty($period['ready'])) {
        fputcsv(STDOUT, [(int)$profile->userid, $profile->username, $name, (int)$profile->programmeid,
            (int)($profile->programmecohortid ?? 0), 'schedule_not_set', $storedyear, $storedsem, 0, 0, '', '', '']);
    } else if ($storedyear !== $resolvedyear || $storedsem !== $resolvedsem) {
        fputcsv(STDOUT, [(int)$profile->userid, $profile->username, $name, (int)$profile->programmeid,
            (int)$period['intakeid'], 'profile_period_mismatch', $storedyear, $storedsem, $resolvedyear, $resolvedsem, '', '', '']);
    }
    if (!$DB->get_manager()->table_exists('local_btiportal_student_semester_fees')) {
        continue;
    }
    $bills = $DB->get_records('local_btiportal_student_semester_fees', ['userid' => (int)$profile->userid]);
    foreach ($bills as $bill) {
        if ((string)$bill->status !== 'paid'
            && (empty($period['ready']) || (int)$bill->academicyearid !== $resolvedyear || (int)$bill->semesterid !== $resolvedsem)) {
            fputcsv(STDOUT, [(int)$profile->userid, $profile->username, $name, (int)$profile->programmeid,
                (int)($period['intakeid'] ?? 0), empty($period['ready']) ? 'unpaid_bill_schedule_unresolved' : 'unpaid_bill_outside_resolved_period', $storedyear, $storedsem,
                $resolvedyear, $resolvedsem, (string)$bill->status, (int)$bill->amount, (string)$bill->currency]);
        }
    }
}
