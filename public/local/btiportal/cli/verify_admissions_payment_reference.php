<?php
/**
 * Server-side: Paystack verify + complete registration/course fee (fires CMS callback when newly paid).
 *
 *   php verify_admissions_payment_reference.php --reference=BTI-FEES-...
 */
define('CLI_SCRIPT', true);

require __DIR__ . '/../../../config.php';
require_once($CFG->libdir . '/clilib.php');

use local_btiportal\fees_payment_helper;

list($options, $unrecognized) = cli_get_params(['help' => false, 'reference' => ''], ['h' => 'help', 'r' => 'reference']);

if ($options['help'] || $unrecognized) {
    echo "Usage: php verify_admissions_payment_reference.php --reference=PAYMENT_REF\n";
    exit(0);
}

$ref = trim($options['reference']);
if ($ref === '') {
    cli_error('--reference is required');
}

$result = fees_payment_helper::verify_and_complete($ref, true);
cli_writeln(json_encode($result, JSON_PRETTY_PRINT));
exit(!empty($result['ok']) ? 0 : 1);