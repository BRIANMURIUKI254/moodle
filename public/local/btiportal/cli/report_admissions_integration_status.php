<?php
/**
 * Production readiness report for admissions CMS callbacks (no secrets echoed).
 *
 *   php report_admissions_integration_status.php
 *   php report_admissions_integration_status.php --probe --reference=BTI/APP/TEST/PROBE
 */
define('CLI_SCRIPT', true);

require __DIR__ . '/../../../config.php';
require_once($CFG->libdir . '/clilib.php');
require_once($CFG->libdir . '/filelib.php');

use local_btiportal\admissions_fees_callback_helper;
use local_btiportal\plugin_build_helper;

list($options, $unrecognized) = cli_get_params(
    [
        'help' => false,
        'probe' => false,
        'reference' => 'BTI/APP/TEST/PROBE',
        'payment-reference' => '',
    ],
    ['h' => 'help']
);

if ($options['help'] || $unrecognized) {
    echo "Options: --probe --reference=... --payment-reference=...\n";
    exit(0);
}

$build = plugin_build_helper::marker();
$secret = admissions_fees_callback_helper::callback_secret();
$url = admissions_fees_callback_helper::callback_url();

$service = $DB->get_record('external_services', ['shortname' => 'bti_portal_api'], '*', IGNORE_MISSING);
$fnson = [];
if ($service) {
    foreach ([
        'local_btiportal_initialize_admissions_fee_payment',
        'local_btiportal_verify_admissions_fee_payment',
        'local_btiportal_finalize_admissions_intake',
    ] as $fn) {
        $fnson[$fn] = $DB->record_exists('external_services_functions', [
            'externalserviceid' => $service->id,
            'functionname' => $fn,
        ]);
    }
}

$report = [
    'pluginversion' => $build['pluginversion'],
    'pluginrelease' => $build['pluginrelease'],
    'gitsha' => $build['gitsha'],
    'admissions_fees_callback_url' => $url,
    'admissions_fees_callback_secret_configured' => $secret !== '',
    'feesgate_enabled' => (bool) get_config('local_btiportal', 'feesgate_enabled'),
    'bti_portal_api_functions' => $fnson,
];

cli_writeln(json_encode($report, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));

if (!$options['probe']) {
    exit(0);
}

if ($url === '' || $secret === '') {
    cli_error('Callback URL or secret not configured; cannot probe CMS');
}

$appref = trim($options['reference']);
$payref = trim($options['payment-reference']);
if ($payref === '') {
    $payref = 'PROBE-' . time();
}

$payload = [
    'feeType' => 'registration',
    'reference' => $appref,
    'admissionReference' => $appref,
    'userid' => 0,
    'email' => 'integration-probe@example.com',
    'paidAt' => gmdate('Y-m-d\TH:i:s.000\Z', time()),
    'source' => 'paystack',
    'paymentReference' => $payref,
];

$body = json_encode($payload, JSON_UNESCAPED_SLASHES);
$headers = [
    'Content-Type: application/json',
    'X-BTI-Signature: sha256=' . hash_hmac('sha256', $body, $secret),
];

$curl = new curl();
$delay = 1;
$probe = ['url' => $url, 'attempts' => []];
for ($i = 1; $i <= 3; $i++) {
    $response = trim((string)$curl->post($url, $body, [
        'CURLOPT_HTTPHEADER' => $headers,
        'CURLOPT_TIMEOUT' => 25,
    ]));
    $info = $curl->get_info();
    $code = (int)($info['http_code'] ?? 0);
    $probe['attempts'][] = [
        'attempt' => $i,
        'http_code' => $code,
        'response_preview' => substr($response, 0, 500),
    ];
    if ($code >= 200 && $code < 300 || $code === 400 || $code === 404) {
        $probe['signature_accepted'] = $code !== 401;
        cli_writeln(json_encode($probe, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
        exit($probe['signature_accepted'] ? 0 : 1);
    }
    if ($i < 3) {
        sleep($delay);
        $delay *= 2;
    }
}
$probe['signature_accepted'] = false;
cli_writeln(json_encode($probe, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
exit(1);