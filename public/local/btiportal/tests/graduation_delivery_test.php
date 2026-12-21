<?php
namespace local_btiportal;

defined('MOODLE_INTERNAL') || die();

/** The graduation queue must retain one delivery per approved academic record. */
final class graduation_delivery_test extends \advanced_testcase {
    public function test_enqueue_is_idempotent(): void {
        global $DB;
        $this->resetAfterTest(true);
        $user = $this->getDataGenerator()->create_user();
        graduation_delivery_helper::enqueue(123, (int)$user->id, 7);
        graduation_delivery_helper::enqueue(123, (int)$user->id, 7);
        $this->assertEquals(1, $DB->count_records(graduation_delivery_helper::TABLE, ['historyid' => 123]));
        $row = $DB->get_record(graduation_delivery_helper::TABLE, ['historyid' => 123], '*', MUST_EXIST);
        $this->assertSame('pending', $row->status);
        $this->assertEquals(0, $row->attempts);
    }
}
