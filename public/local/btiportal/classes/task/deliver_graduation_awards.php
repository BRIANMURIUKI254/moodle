<?php
namespace local_btiportal\task;

defined('MOODLE_INTERNAL') || die();

/** Retry graduation awards through the configured Moodle mail transport. */
class deliver_graduation_awards extends \core\task\scheduled_task {
    public function get_name(): string {
        return get_string('task_deliver_graduation_awards', 'local_btiportal');
    }

    public function execute(): void {
        global $DB;
        $rows = $DB->get_records_select(\local_btiportal\graduation_delivery_helper::TABLE,
            "status IN ('pending', 'failed') AND (lastattempt = 0 OR lastattempt < :retrybefore)",
            ['retrybefore' => time() - 600], 'lastattempt ASC, id ASC', 'id', 0, 100);
        foreach ($rows as $row) {
            \local_btiportal\graduation_delivery_helper::deliver((int)$row->id);
        }
    }
}
