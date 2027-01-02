<?php
namespace local_btiportal\external;

defined('MOODLE_INTERNAL') || die();

use core_external\external_api;
use core_external\external_function_parameters;
use core_external\external_single_structure;
use core_external\external_value;
use local_btiportal\academic_delivery_helper;
use local_btiportal\academic_auth_helper;
use local_btiportal\lecture_attendance_helper;
use local_btiportal\timetable_helper;

/** Portal operations for graduation, certificates and lecture attendance. */
class academic_delivery extends external_api {
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'action' => new external_value(PARAM_ALPHANUMEXT, 'Academic operation'),
            'intakeid' => new external_value(PARAM_INT, 'Intake', VALUE_DEFAULT, 0),
            'id' => new external_value(PARAM_INT, 'Student, delivery, history or timetable ID', VALUE_DEFAULT, 0),
            'offset' => new external_value(PARAM_INT, 'Page offset', VALUE_DEFAULT, 0),
            'date' => new external_value(PARAM_INT, 'Lecture date', VALUE_DEFAULT, 0),
            'reference' => new external_value(PARAM_TEXT, 'Academic approval reference', VALUE_DEFAULT, ''),
            'confirmed' => new external_value(PARAM_BOOL, 'Approval confirmed', VALUE_DEFAULT, false),
            'marks' => new external_value(PARAM_RAW, 'Attendance marks as JSON', VALUE_DEFAULT, '{}'),
        ]);
    }

    public static function execute(string $action, int $intakeid = 0, int $id = 0, int $offset = 0,
            int $date = 0, string $reference = '', bool $confirmed = false, string $marks = '{}'): array {
        global $USER;
        $p = self::validate_parameters(self::execute_parameters(), compact('action', 'intakeid', 'id', 'offset',
            'date', 'reference', 'confirmed', 'marks'));
        switch ($p['action']) {
            case 'graduation_page':
                $data = academic_delivery_helper::graduation_page((int)$p['intakeid'], max(0, (int)$p['offset']));
                break;
            case 'approve':
            case 'retry':
            case 'queue':
                $data = academic_delivery_helper::graduation_action($p['action'], (int)$p['intakeid'],
                    (int)$p['id'], $p['reference'], (bool)$p['confirmed']);
                break;
            case 'attendance_entries':
                $data = academic_delivery_helper::attendance_entries(max(0, (int)$p['offset']));
                break;
            case 'attendance_view':
                $data = academic_delivery_helper::attendance_view((int)$p['id'], (int)$p['date']);
                break;
            case 'attendance_save':
                $entry = timetable_helper::get((int)$p['id']);
                $decoded = json_decode($p['marks'], true);
                if (!$entry || !is_array($decoded) || count($decoded) > 1000) {
                    $data = ['ok' => false, 'message' => 'Invalid attendance request.'];
                    break;
                }
                foreach ($decoded as $userid => $status) {
                    if (!ctype_digit((string)$userid) || !is_string($status)) {
                        throw new \invalid_parameter_exception('Invalid attendance mark.');
                    }
                }
                $data = lecture_attendance_helper::save($entry, (int)$p['date'], $decoded, (int)$USER->id);
                break;
            case 'my_records':
                academic_auth_helper::require_student_self_read();
                $data = academic_delivery_helper::my_records();
                break;
            case 'my_award':
                academic_auth_helper::require_student_self_read();
                $file = academic_delivery_helper::my_award((int)$p['id']);
                $data = $file === null ? ['ok' => false, 'message' => 'Certificate is not available.'] : ['base64' => $file];
                break;
            case 'my_transcript':
                academic_auth_helper::require_student_self_read();
                $data = academic_delivery_helper::transcript((int)$USER->id);
                break;
            case 'transcript':
                academic_auth_helper::require_view_academic();
                $data = academic_delivery_helper::transcript((int)$p['id']);
                break;
            default:
                throw new \invalid_parameter_exception('Unknown academic operation.');
        }
        return ['payload' => json_encode($data, JSON_THROW_ON_ERROR)];
    }

    public static function execute_returns(): external_single_structure {
        return new external_single_structure(['payload' => new external_value(PARAM_RAW, 'Academic operation result as JSON')]);
    }
}
