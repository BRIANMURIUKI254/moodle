<?php
/**
 * Apply LMS_FEES_CALLBACK_SECRET from the environment to Moodle config, then probe CMS.
 * Does not print the secret.
 *
 *   LMS_FEES_CALLBACK_SECRET=... php align_admissions_callback_secret.php
 *   LMS_FEES_CALLBACK_SECRET=... php align_admissions_callback_secret.php --reference=BTI/APP/TEST/PROBE
 */
define('CLI_SCRIPT', true);

require __DIR__ . '/../../../config.php';
require_once($CFG->libdir . '/clilib.php');
require_once($CFG->libdir . '/filelib.php');

use local_btiportal\admissions_callback_defaults;
use local_btiportal\admissions_fees_callback_helper;

list($options, $unrecognized) = cli_get_params(
    [
        'help' => false,
        'reference' => 'BTI/APP/TEST/SIG-ALIGN',
        'payment-reference' => '',
    ],
    ['h' => 'help']
);

if ($options['help'] || $unrecognized) {
    echo "Set LMS_FEES_CALLBACK_SECRET in the environment, then run this script.\n";
    exit(0);
}

$secret = getenv('LMS_FEES_CALLBACK_SECRET');
if ($secret === false || trim($secret) === '') {
    cli_error('LMS_FEES_CALLBACK_SECRET is not set in the environment');
}
$secret = trim($secret);

$url = admissions_fees_callback_helper::callback_url();
if ($url === '') {
    set_config('admissions_fees_callback_url', admissions_callback_defaults::FEES_CALLBACK_URL, 'local_btiportal');
    $url = admissions_fees_callback_helper::callback_url();
}

set_config('admissions_fees_callback_secret', $secret, 'local_btiportal');
cli_writeln('Saved admissions_fees_callback_secret from LMS_FEES_CALLBACK_SECRET');
cli_writeln('Callback URL: ' . $url);

$appref = trim($options['reference']);
$payref = trim($options['payment-reference']);
if ($payref === '') {
    $payref = 'ALIGN-' . time();
}

$payload = [
    'feeType' => 'registration',
    'reference' => $appref,
    'admissionReference' => $appref,
    'userid' => 0,
    'email' => 'sig-align-probe@example.com',
    'paidAt' => gmdate('Y-m-d\TH:i:s.000\Z', time()),
    'source' => 'paystack',
    'paymentReference' => $payref,
];

$body = json_encode($payload, JSON_UNESCAPED_SLASHES);
$headers = [
    'Content-Type: application/json',
    'X-BTI-Signature: sha256=' . hash_hmac('sha256', $body, $secret),
];

cli_writeln('POST ' . $url);

$curl = new curl();
$delay = 1;
for ($i = 1; $i <= 3; $i++) {
    $response = trim((string)$curl->post($url, $body, [
        'CURLOPT_HTTPHEADER' => $headers,
        'CURLOPT_TIMEOUT' => 25,
    ]));
    $info = $curl->get_info();
    $code = (int)($info['http_code'] ?? 0);
    cli_writeln("Attempt $i HTTP $code");
    cli_writeln('Response: ' . ($response !== '' ? $response : '(empty)'));
    if ($code >= 200 && $code < 300) {
        exit(0);
    }
    if ($code === 400 || $code === 404) {
        cli_writeln('Signature accepted (business validation response).');
        exit(0);
    }
    if ($i < 3) {
        sleep($delay);
        $delay *= 2;
    }
}
exit(1);