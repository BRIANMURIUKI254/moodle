<?php
// Preview or synchronize calendar events for existing published timetable entries.
define('CLI_SCRIPT', true);
require(__DIR__ . '/../../../config.php');
require_once($CFG->libdir . '/clilib.php');

use local_btiportal\timetable_helper;
use local_btiportal\timetable_occurrence_helper;

[$options, $unknown] = cli_get_params(['help' => false, 'apply' => false], ['h' => 'help']);
if ($unknown) {
    cli_error('Unknown options.');
}
if ($options['help']) {
    echo "Preview: php sync_lecture_calendar.php\nApply: php sync_lecture_calendar.php --apply\n";
    exit(0);
}
if (!$DB->get_manager()->table_exists('local_btiportal_lecture_event')) {
    cli_error('Upgrade local_btiportal first.');
}
$entries = $DB->get_recordset('local_btiportal_timetable', ['status' => 'published'], 'id ASC');
$count = 0;
$failed = 0;
foreach ($entries as $row) {
    try {
        $entry = timetable_helper::format($row);
        $occurrences = timetable_occurrence_helper::occurrences($entry);
        echo 'Timetable ', $row->id, ': ', count($occurrences), " occurrences\n";
        if ($options['apply']) {
            $transaction = $DB->start_delegated_transaction();
            try {
                timetable_occurrence_helper::sync_calendar($entry);
                $transaction->allow_commit();
            } catch (\Throwable $e) {
                $transaction->rollback($e);
            }
        }
        $count++;
    } catch (\Throwable $e) {
        $failed++;
        echo 'Timetable ', $row->id, ': ', $e->getMessage(), "\n";
    }
}
$entries->close();
echo "Entries: $count; failed: $failed.\n";
exit($failed ? 1 : 0);
