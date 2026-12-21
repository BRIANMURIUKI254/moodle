<?php
namespace local_btiportal\task;

defined('MOODLE_INTERNAL') || die();

/** Deliver a timetable notice through Moodle's configured messaging channels. */
class send_timetable_notification extends \core\task\adhoc_task {
    public function execute(): void {
        global $DB;
        $data = $this->get_custom_data();
        $user = $DB->get_record('user', ['id' => $data->userid, 'deleted' => 0, 'suspended' => 0], '*', IGNORE_MISSING);
        if (!$user) {
            return;
        }
        $message = new \core\message\message();
        $message->component = 'local_btiportal';
        $message->name = 'timetablechange';
        $message->userfrom = \core_user::get_noreply_user();
        $message->userto = $user;
        $message->subject = get_string('timetable_notification_subject', 'local_btiportal');
        $detail = (object)['course' => $data->course, 'intake' => $data->intake,
            'date' => userdate((int)$data->start, '', $user->timezone)];
        $message->fullmessage = get_string('timetable_notification_' . $data->action, 'local_btiportal', $detail);
        $message->fullmessageformat = FORMAT_PLAIN;
        $message->fullmessagehtml = '';
        $message->smallmessage = $message->fullmessage;
        $message->notification = 1;
        $message->contexturl = (new \moodle_url('/local/btiportal/my_intake_timetable.php'))->out(false);
        $message->contexturlname = get_string('timetable_notification_subject', 'local_btiportal');
        if (!message_send($message)) {
            throw new \RuntimeException('Moodle could not deliver the timetable notification.');
        }
    }
}
