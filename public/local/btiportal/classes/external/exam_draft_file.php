<?php
namespace local_btiportal\external;

defined('MOODLE_INTERNAL') || die();

use core_external\external_api;
use core_external\external_function_parameters;
use core_external\external_single_structure;
use core_external\external_value;
use local_btiportal\academic_auth_helper;

/** Preview or remove a file from the current student's Moodle draft area. */
class exam_draft_file extends external_api {
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'itemid' => new external_value(PARAM_INT, 'Draft item id'),
            'filename' => new external_value(PARAM_FILE, 'File name'),
            'action' => new external_value(PARAM_ALPHA, 'preview or remove'),
        ]);
    }

    public static function execute(int $itemid, string $filename, string $action): array {
        global $USER;
        academic_auth_helper::resolve_student_userid_for_read(0);
        $params = self::validate_parameters(self::execute_parameters(), compact('itemid', 'filename', 'action'));
        $context = \context_user::instance($USER->id);
        self::validate_context($context);
        if ($params['itemid'] <= 0 || !in_array($params['action'], ['preview', 'remove'], true)) {
            throw new \invalid_parameter_exception('Invalid draft file request');
        }
        $file = get_file_storage()->get_file($context->id, 'user', 'draft', $params['itemid'], '/', $params['filename']);
        if (!$file || $file->is_directory()) {
            throw new \moodle_exception('filenotfound', 'error');
        }
        if ($params['action'] === 'remove') {
            $file->delete();
            return ['filename' => $params['filename'], 'mimetype' => '', 'content' => ''];
        }
        if ($file->get_filesize() > 10 * 1024 * 1024) {
            throw new \moodle_exception('maxbytes', 'error');
        }
        return [
            'filename' => $file->get_filename(),
            'mimetype' => $file->get_mimetype(),
            'content' => base64_encode($file->get_content()),
        ];
    }

    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'filename' => new external_value(PARAM_FILE, 'File name'),
            'mimetype' => new external_value(PARAM_RAW, 'MIME type'),
            'content' => new external_value(PARAM_RAW, 'Base64 encoded file content'),
        ]);
    }
}
