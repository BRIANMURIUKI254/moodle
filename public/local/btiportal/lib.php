<?php
/** Add the learner's academic record to Moodle navigation. */
function local_btiportal_extend_navigation(global_navigation $navigation): void {
    global $USER;
    if (isloggedin() && !isguestuser()
            && \local_btiportal\student_profile_helper::get_by_userid((int)$USER->id)) {
        $navigation->add('My academic journey', new moodle_url('/local/btiportal/my_academic_journey.php'),
            navigation_node::TYPE_CUSTOM, null, 'btiportal_my_journey');
    }
    if (isloggedin() && !isguestuser()
            && (\local_btiportal\student_profile_helper::get_by_userid((int)$USER->id)
                || \local_btiportal\lecturer_department_helper::list((int)$USER->id, null, 'active'))) {
        $navigation->add('My intake timetable', new moodle_url('/local/btiportal/my_intake_timetable.php'),
            navigation_node::TYPE_CUSTOM, null, 'btiportal_my_timetable');
    }
    if (isloggedin() && !isguestuser()
            && \local_btiportal\student_profile_helper::get_by_userid((int)$USER->id)) {
        $navigation->add('My lecture attendance', new moodle_url('/local/btiportal/my_lecture_attendance.php'),
            navigation_node::TYPE_CUSTOM, null, 'btiportal_my_attendance');
    }
}
/**
 * Plugin file callback — serve uploaded recordings, event images, resources, and certificates.
 *
 * @param stdClass $course
 * @param stdClass $cm
 * @param context $context
 * @param string $filearea
 * @param array $args
 * @param bool $forcedownload
 * @param array $options
 * @return bool
 */
function local_btiportal_pluginfile($course, $cm, $context, $filearea, $args, $forcedownload, array $options = []) {
    global $DB, $USER;

    $allowed = [
        'recording', 'eventimage', 'resource', 'certificate',
        'courseimage', 'unitimage', 'programmeimage', 'courseunitimage',
    ];
    if (!in_array($filearea, $allowed, true)) {
        return false;
    }

    // Covers of active programmes are advertised on the public website, so they need no login.
    $publiccover = $filearea === 'programmeimage' && $args
        && $DB->record_exists('local_btiportal_programme', ['id' => (int)$args[0], 'status' => 'active']);
    if (!$publiccover) {
        require_login();
    }

    $itemid = (int)array_shift($args);
    $filename = array_pop($args);
    $filepath = $args ? '/' . implode('/', $args) . '/' : '/';

    if ($filearea === 'programmeimage' || $filearea === 'courseunitimage') {
        // Catalogue covers: any logged-in portal user may view (token/pluginfile).
        $fs = get_file_storage();
        $file = $fs->get_file($context->id, 'local_btiportal', $filearea, $itemid, $filepath, $filename);
        if (!$file || $file->is_directory()) {
            return false;
        }
        send_stored_file($file, 0, 0, $forcedownload, $options);
        return true;
    }

    if ($filearea === 'courseimage' || $filearea === 'unitimage') {
        // Cover images: courseimage itemid=courseid; unitimage itemid=sectionid.
        if ($filearea === 'courseimage') {
            $coursecontext = context_course::instance($itemid, IGNORE_MISSING);
            if (!$coursecontext) {
                return false;
            }
            if (!is_enrolled($coursecontext, null, '', true)
                && !has_capability('moodle/course:view', $coursecontext)
                && !is_siteadmin()) {
                return false;
            }
        } else {
            // Unit images are visible to any logged-in user with course access via caller context.
            // Auth already required above.
        }
        $fs = get_file_storage();
        $file = $fs->get_file($context->id, 'local_btiportal', $filearea, $itemid, $filepath, $filename);
        if (!$file || $file->is_directory()) {
            return false;
        }
        send_stored_file($file, 0, 0, $forcedownload, $options);
        return true;
    }

    if ($filearea === 'certificate') {
        $record = $DB->get_record('local_btiportal_certificate', ['id' => $itemid], '*', IGNORE_MISSING);
        if (!$record) {
            return false;
        }
        if ((int)$record->userid !== (int)$USER->id && !is_siteadmin()) {
            return false;
        }
        if (!is_siteadmin()) {
            \local_btiportal\fee_clearance_helper::require_paid((int)$record->userid);
        }
        $fs = get_file_storage();
        $file = $fs->get_file($context->id, 'local_btiportal', $filearea, $itemid, $filepath, $filename);
        if (!$file || $file->is_directory()) {
            return false;
        }
        send_stored_file($file, 0, 0, $forcedownload, $options);
        return true;
    }

    if ($filearea === 'recording') {
        $record = $DB->get_record('local_btiportal_recording', ['id' => $itemid], '*', IGNORE_MISSING);
        if (!$record) {
            return false;
        }
        $courseid = (int)$record->courseid;
    } else if ($filearea === 'eventimage') {
        $record = $DB->get_record('local_btiportal_event', ['id' => $itemid], '*', IGNORE_MISSING);
        if (!$record) {
            return false;
        }
        $courseid = (int)$record->courseid;
        // Site-wide event images are visible to any logged-in user.
        if ($courseid <= 1) {
            $fs = get_file_storage();
            $file = $fs->get_file($context->id, 'local_btiportal', $filearea, $itemid, $filepath, $filename);
            if (!$file || $file->is_directory()) {
                return false;
            }
            send_stored_file($file, 0, 0, $forcedownload, $options);
            return true;
        }
    } else {
        $record = $DB->get_record('local_btiportal_resource', ['id' => $itemid], '*', IGNORE_MISSING);
        if (!$record) {
            return false;
        }
        $courseid = (int)$record->courseid;
    }

    $coursecontext = context_course::instance($courseid, IGNORE_MISSING);
    if (!$coursecontext) {
        return false;
    }
    if (!is_enrolled($coursecontext, null, '', true)
        && !has_capability('moodle/course:update', $coursecontext)
        && !is_siteadmin()) {
        return false;
    }

    $fs = get_file_storage();
    $file = $fs->get_file($context->id, 'local_btiportal', $filearea, $itemid, $filepath, $filename);
    if (!$file || $file->is_directory()) {
        return false;
    }

    send_stored_file($file, 0, 0, $forcedownload, $options);
    return true;
}

/**
 * Enforce fees-gate messaging limits on core message web services (not only site privacy settings).
 *
 * @param \stdClass $externalfunctioninfo
 * @param array $params
 * @return array|false Return WS payload to short-circuit, or false to run the real function.
 */
function local_btiportal_override_webservice_execution($externalfunctioninfo, $params) {
    global $USER;

    $fname = $externalfunctioninfo->name ?? '';
    if (\local_btiportal\fees_core_ws_gate::should_block((int)$USER->id, $fname)) {
        throw new \moodle_exception(\local_btiportal\fees_gate_helper::ERROR_CODE, 'local_btiportal');
    }

    if ($fname !== 'core_message_send_instant_messages') {
        return false;
    }

    if (!\local_btiportal\fees_messaging_helper::sender_is_fees_restricted((int)$USER->id)) {
        return false;
    }

    $messages = $params[0] ?? [];
    if (!is_array($messages) || !$messages) {
        return false;
    }

    $allowed = [];
    $blocked = [];
    foreach ($messages as $message) {
        $toid = (int)($message['touserid'] ?? 0);
        if (\local_btiportal\fees_messaging_helper::can_send((int)$USER->id, $toid)) {
            $allowed[] = $message;
        } else {
            $blocked[] = $message;
        }
    }

    if (!$blocked) {
        return false;
    }

    require_once($GLOBALS['CFG']->dirroot . '/message/externallib.php');

    $results = [];
    if ($allowed) {
        $results = \core_message_external::send_instant_messages($allowed);
        $results = \core_external\external_api::clean_returnvalue(
            \core_message_external::send_instant_messages_returns(),
            $results
        );
    }

    foreach ($blocked as $message) {
        $results[] = [
            'msgid' => -1,
            'errormessage' => get_string('feesmessagingblocked', 'local_btiportal'),
            'cantsendtouser' => fullname(\core_user::get_user((int)$message['touserid'])),
            'candeletemessagesforallusers' => false,
        ];
    }

    return $results;
}
