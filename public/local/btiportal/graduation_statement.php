<?php
require_once(__DIR__ . '/../../config.php');
require_login();
if (isguestuser()) {
    throw new moodle_exception('noguest');
}
$profile = \local_btiportal\student_profile_helper::get_by_userid((int)$USER->id);
$history = \local_btiportal\student_academic_history_helper::list_for_user((int)$USER->id, 'graduation');
if (!$profile || $profile['academicstatus'] !== 'completed' || !$history) {
    throw new moodle_exception('nopermissions', 'error', '', 'download graduation statement');
}
$graduation = reset($history);
$programme = \local_btiportal\programme_helper::get((int)$graduation['newprogrammeid']);
require_once($CFG->libdir . '/pdflib.php');
$pdf = new pdf();
$pdf->SetTitle('Graduation statement');
$pdf->AddPage();
$pdf->SetFont('helvetica', 'B', 18);
$pdf->Cell(0, 12, 'BTI College - Graduation statement', 0, 1);
$pdf->SetFont('helvetica', '', 12);
foreach ([
    'Student: ' . fullname($USER),
    'Programme: ' . ($programme['name'] ?? 'Not specified'),
    'Graduation recorded: ' . userdate((int)$graduation['effectivedate'], get_string('strftimedateshort', 'langconfig')),
    'Academic record reference: ' . (int)$graduation['id'],
    'This statement confirms the recorded academic decision. Award certificates are issued separately.',
] as $line) {
    $pdf->MultiCell(0, 9, $line);
}
send_file($pdf->Output('', 'S'), 'bti-graduation-statement.pdf', 0, 0, true, true, 'application/pdf');
