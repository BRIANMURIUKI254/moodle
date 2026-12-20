<?php
// Preview or fill empty programme accreditation fields from named qualifications.
define('CLI_SCRIPT', true);
require(__DIR__ . '/../../../config.php');
require_once($CFG->libdir . '/clilib.php');

use local_btiportal\programme_helper;

[$options, $unknown] = cli_get_params([
    'help' => false,
    'apply' => false,
    'ids' => '',
], ['h' => 'help']);
if ($unknown) {
    cli_error('Unknown options. Use --help.');
}
if ($options['help']) {
    echo "Preview: php seed_programme_accreditation.php\n";
    echo "Apply reviewed programme IDs: php seed_programme_accreditation.php --apply --ids=42,43\n";
    exit(0);
}
if (!$DB->get_manager()->field_exists('local_btiportal_programme', 'accreditation')) {
    cli_error('Upgrade local_btiportal before running this script.');
}

// These sources identify the qualification body. They do not establish BTI delivery accreditation.
$source = 'https://elearn.aaoifi.com/en/qualifications';
$normalize = static function(string $name): string {
    $name = preg_replace('/[’‘\x27`]/u', '', $name);
    return trim(preg_replace('/[^\p{L}\p{N}]+/u', ' ', core_text::strtolower($name)));
};
$names = [
    'Certificate of Proficiency in Shari’ah Standards (CPSS)',
    'Certificate of Proficiency in Shariah Standards (CPSS)',
    'Certified Islamic Professional Accountant (CIPA)',
    'Certified Shari’ah Advisor and Auditor (CSAA)',
    'Certified Shariah Advisor and Auditor (CSAA)',
    'Certified Shari’ah Adviser and Auditor (CSAA)',
    'Certified Shariah Adviser and Auditor (CSAA)',
    'Certified Shariah Advisor & Auditor (CSAA)',
];
$matches = array_fill_keys(array_map($normalize, $names), true);
$rows = $DB->get_records('local_btiportal_programme', null, 'id ASC', 'id,code,name,accreditation');
$candidates = [];
foreach ($rows as $row) {
    if (isset($matches[$normalize((string)$row->name)])) {
        $candidates[(int)$row->id] = $row;
    }
}

if (!$options['apply']) {
    foreach ($candidates as $row) {
        echo json_encode([
            'id' => (int)$row->id, 'code' => $row->code, 'name' => $row->name,
            'current' => $row->accreditation, 'proposed' => 'AAOIFI (qualification body)',
            'action' => trim((string)$row->accreditation) === '' ? 'review' : 'skip_existing',
            'source' => $source,
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . PHP_EOL;
    }
    echo 'Candidates: ' . count($candidates) . '. No changes made.' . PHP_EOL;
    exit(0);
}

if (!preg_match('/^[1-9][0-9]*(,[1-9][0-9]*)*$/', (string)$options['ids'])) {
    cli_error('Provide reviewed candidate IDs with --apply --ids=42,43.');
}
$ids = array_unique(array_map('intval', explode(',', $options['ids'])));
foreach ($ids as $id) {
    if (!isset($candidates[$id])) {
        cli_error('ID ' . $id . ' is not a named qualification candidate. No changes made.');
    }
}
$admin = get_admin();
foreach ($ids as $id) {
    if (trim((string)$candidates[$id]->accreditation) !== '') {
        echo "Skipped $id: accreditation already set." . PHP_EOL;
        continue;
    }
    $result = programme_helper::update($id, ['accreditation' => 'AAOIFI (qualification body)'], (int)$admin->id);
    if (empty($result['ok'])) {
        cli_error('Could not update ID ' . $id . '. Review the preceding output.');
    }
    echo "Updated $id: AAOIFI (qualification body)." . PHP_EOL;
}
