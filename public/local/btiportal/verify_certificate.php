<?php
/**
 * Public check of a certificate code, used by the portal's /verify/certificate page.
 * Answers with details only when the code is genuine.
 */
define('NO_MOODLE_COOKIES', true);
define('NO_DEBUG_DISPLAY', true);

require(__DIR__ . '/../../config.php');

header('Content-Type: application/json; charset=utf-8');
header('Access-Control-Allow-Origin: *');
header('Cache-Control: no-store');
header('X-Robots-Tag: noindex');

$record = \local_btiportal\certificate_verify_helper::find(optional_param('code', '', PARAM_TEXT));
echo json_encode($record ? [
    'valid' => true,
    'studentname' => (string)$record->studentname,
    'coursename' => (string)$record->coursename,
    'awardedon' => \local_btiportal\certificate_pdf_helper::award_date((int)$record->completedat),
    'number' => (int)$record->id,
] : ['valid' => false], JSON_UNESCAPED_UNICODE);
