<?php
/**
 * Public check of a digital ID card code, used by the portal's /verify/card page.
 * Answers with details, or the photo, only when the code is genuine.
 */
define('NO_MOODLE_COOKIES', true);
define('NO_DEBUG_DISPLAY', true);

require(__DIR__ . '/../../config.php');

use local_btiportal\card_verify_helper;

header('Access-Control-Allow-Origin: *');
header('Cache-Control: no-store');
header('X-Robots-Tag: noindex');

$user = card_verify_helper::find(optional_param('code', '', PARAM_TEXT));

if (optional_param('photo', 0, PARAM_BOOL)) {
    $file = $user ? card_verify_helper::photo($user) : null;
    if (!$file) {
        http_response_code(404);
        exit;
    }
    header('Content-Type: ' . (str_ends_with($file->get_filename(), '.png') ? 'image/png' : 'image/jpeg'));
    header('X-Content-Type-Options: nosniff');
    echo $file->get_content();
    exit;
}

header('Content-Type: application/json; charset=utf-8');
echo json_encode(
    $user ? ['valid' => true] + card_verify_helper::details($user) : ['valid' => false],
    JSON_UNESCAPED_UNICODE
);
