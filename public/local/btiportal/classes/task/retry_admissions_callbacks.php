<?php
namespace local_btiportal\task;

defined('MOODLE_INTERNAL') || die();

use core\task\scheduled_task;
use local_btiportal\admissions_fees_callback_helper;

class retry_admissions_callbacks extends scheduled_task {
    public function get_name(): string {
        return 'Retry BTI admissions callbacks';
    }

    public function execute(): void {
        admissions_fees_callback_helper::retry_pending_admissions_events();
    }
}
