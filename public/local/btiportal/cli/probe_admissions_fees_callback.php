<?php
/**
 * Show admissions callback config and optionally POST a signed probe to the CMS.
 *
 * Usage (on Moodle server):
 *   php probe_admissions_fees_callback.php --show
 *   php probe_admissions_fees_callback.php --configure-url=https://api.bti.ac.ke/applications/fees-callback
 *   php probe_admissions_fees_callback.php --configure-secret=...   (or set BTI_ADMISSIONS_FEES_CALLBACK_SECRET)
 *   php probe_admissions_fees_callback.php --dry-run --reference=BTI/APP/TEST/0001 --userid=123 --payment-reference=BTI-PROBE-1
 */
define('CLI_SCRIPT', true);

require __DIR__ . '/../../../config.php';
require_once($CFG->libdir . '/clilib.php');
require_once($CFG->libdir . '/filelib.php');

use local_btiportal\admissions_fees_callback_helper;

list($options, $unrecognized) = cli_get_params(
    [
        'help' => false,
        'show' => false,
        'configure-url' => '',
        'configure-secret' => '',
        'dry-run' => false,
        'reference' => '',
        'userid' => 0,
        'payment-reference' => '',
    ],
    ['h' => 'help']
);

if ($options['help'] || $unrecognized) {
    echo "See file header for usage.\n";
    exit(0);
}

$urlopt = trim($options['configure-url']);
$secopt = trim($options['configure-secret']);
if ($secopt === '') {
    $env = getenv('BTI_ADMISSIONS_FEES_CALLBACK_SECRET');
    if ($env !== false && trim($env) !== '') {
        $secopt = trim($env);
    }
}
if ($urlopt !== '') {
    set_config('admissions_fees_callback_url', $urlopt, 'local_btiportal');
    cli_writeln('Saved admissions_fees_callback_url');
}
if ($secopt !== '') {
    set_config('admissions_fees_callback_secret', $secopt, 'local_btiportal');
    cli_writeln('Saved admissions_fees_callback_secret');
}

if ($options['show'] || (!$options['dry-run'] && $urlopt === '' && $secopt === '')) {
    passthru('php ' . escapeshellarg(__DIR__ . '/configure_admissions_fees_callback.php') . ' --show');
    if (!$options['dry-run']) {
        exit(0);
    }
}

if (!$options['dry-run']) {
    cli_error('Use --dry-run to send a signed POST, or --configure-url / --configure-secret');
}

$url = admissions_fees_callback_helper::callback_url();
$secret = admissions_fees_callback_helper::callback_secret();
if ($url === '') {
    cli_error('Callback URL not configured');
}
if ($secret === '') {
    cli_error('Callback secret not configured');
}

$appref = trim($options['reference']);
if ($appref === '') {
    cli_error('--reference (BTI application reference) is required for --dry-run');
}
$userid = (int)$options['userid'];
$payref = trim($options['payment-reference']);
if ($payref === '') {
    $payref = 'BTI-PROBE-' . $userid . '-' . time();
}

global $DB;
$email = '';
if ($userid > 0) {
    $user = $DB->get_record('user', ['id' => $userid, 'deleted' => 0], 'email', IGNORE_MISSING);
    if ($user) {
        $email = trim((string)$user->email);
    }
}

$payload = [
    'feeType' => 'registration',
    'reference' => $appref,
    'userid' => $userid > 0 ? $userid : 0,
    'email' => $email,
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
cli_writeln('Body: ' . $body);

$curl = new curl();
$attempts = 3;
$delay = 1;
for ($i = 1; $i <= $attempts; $i++) {
    $response = trim((string)$curl->post($url, $body, [
        'CURLOPT_HTTPHEADER' => $headers,
        'CURLOPT_TIMEOUT' => 20,
    ]));
    $info = $curl->get_info();
    $code = (int)($info['http_code'] ?? 0);
    cli_writeln("Attempt $i HTTP $code");
    cli_writeln('Response: ' . ($response !== '' ? $response : '(empty)'));
    if ($code >= 200 && $code < 300) {
        exit(0);
    }
    if ($i < $attempts) {
        sleep($delay);
        $delay *= 2;
    }
}
exit(1);