<?php
/**
 * Public check of a transcript code, used by the portal's /verify/transcript page.
 * Answers with what was printed only when the code is genuine.
 */
define('NO_MOODLE_COOKIES', true);
define('NO_DEBUG_DISPLAY', true);

require(__DIR__ . '/../../config.php');

header('Content-Type: application/json; charset=utf-8');
header('Access-Control-Allow-Origin: *');
header('Cache-Control: no-store');
header('X-Robots-Tag: noindex');

$copy = \local_btiportal\transcript_verify_helper::find(optional_param('code', '', PARAM_TEXT));
echo json_encode($copy ? ['valid' => true] + $copy : ['valid' => false], JSON_UNESCAPED_UNICODE);
