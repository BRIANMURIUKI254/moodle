<?php
namespace local_btiportal;

defined('MOODLE_INTERNAL') || die();

/** Academic delivery views shared by the portal and the Moodle workflows. */
class academic_delivery_helper {
    public static function graduation_page(int $intakeid, int $offset): array {
        global $DB;
        academic_auth_helper::require_manage_academic();
        $intake = programme_cohort_helper::get($intakeid);
        if (!$intake) {
            throw new \invalid_parameter_exception('Intake not found.');
        }
        // Profiles outlive deleted accounts, so both the page and the total use live accounts only.
        $from = "FROM {local_btiportal_student_profile} sp
                 JOIN {user} u ON u.id = sp.userid AND u.deleted = 0
                WHERE sp.programmecohortid = :intakeid";
        $params = ['intakeid' => $intakeid];
        $profiles = $DB->get_records_sql("SELECT sp.* $from ORDER BY sp.userid ASC", $params, $offset, 25);
        $items = [];
        foreach ($profiles as $profile) {
            $user = $DB->get_record('user', ['id' => $profile->userid, 'deleted' => 0]);
            if (!$user) {
                continue;
            }
            $review = student_graduation_helper::review((int)$user->id);
            $deliveries = $DB->get_records(graduation_delivery_helper::TABLE,
                ['userid' => $user->id, 'intakeid' => $intakeid], 'id DESC', '*', 0, 1);
            $delivery = $deliveries ? reset($deliveries) : null;
            $historyid = 0;
            if (!$delivery && $profile->academicstatus === 'completed') {
                foreach (student_academic_history_helper::list_for_user((int)$user->id, 'graduation') as $history) {
                    if ($history['approvalstatus'] === 'recorded' && (int)$history['newprogrammeid'] === (int)$intake['programmeid']) {
                        $historyid = (int)$history['id'];
                        break;
                    }
                }
            }
            $items[] = ['userid' => (int)$user->id, 'name' => fullname($user),
                'issues' => array_values($review['issues']), 'deliveryid' => $delivery ? (int)$delivery->id : 0,
                'status' => $delivery ? $delivery->status : 'not_queued',
                'attempts' => $delivery ? (int)$delivery->attempts : 0,
                'error' => $delivery ? (string)$delivery->lasterror : '', 'historyid' => $historyid];
        }
        return ['items' => $items, 'total' => $DB->count_records_sql("SELECT COUNT(sp.id) $from", $params)];
    }

    public static function graduation_action(string $action, int $intakeid, int $id, string $reference, bool $confirmed): array {
        global $DB, $USER;
        academic_auth_helper::require_manage_academic();
        $intake = programme_cohort_helper::get($intakeid);
        if (!$intake) {
            return ['ok' => false, 'message' => 'Intake not found.'];
        }
        if ($action === 'approve') {
            $profile = student_profile_helper::get_by_userid($id);
            if (!$confirmed || !$profile || (int)$profile['programmecohortid'] !== $intakeid) {
                return ['ok' => false, 'message' => 'Confirm approval and select a student in this intake.'];
            }
            return student_graduation_helper::record($id, (int)$USER->id, $reference);
        }
        if ($action === 'retry') {
            $row = $DB->get_record(graduation_delivery_helper::TABLE, ['id' => $id, 'intakeid' => $intakeid]);
            if (!$row || $row->status !== 'failed') {
                return ['ok' => false, 'message' => 'Failed delivery not found.'];
            }
            $DB->update_record(graduation_delivery_helper::TABLE, (object)[
                'id' => $id, 'status' => 'pending', 'lastattempt' => 0, 'lasterror' => '',
            ]);
            return ['ok' => true, 'message' => 'Delivery queued for retry.'];
        }
        if ($action === 'queue') {
            $history = student_academic_history_helper::get($id);
            $profile = $history ? student_profile_helper::get_by_userid((int)$history['userid']) : null;
            if (!$history || $history['actiontype'] !== 'graduation' || $history['approvalstatus'] !== 'recorded'
                    || !$profile || $profile['academicstatus'] !== 'completed'
                    || (int)$profile['programmecohortid'] !== $intakeid
                    || (int)$history['newprogrammeid'] !== (int)$intake['programmeid']) {
                return ['ok' => false, 'message' => 'Recorded graduation does not match this intake.'];
            }
            graduation_delivery_helper::enqueue($id, (int)$history['userid'], $intakeid);
            return ['ok' => true, 'message' => 'Certificate delivery queued.'];
        }
        return ['ok' => false, 'message' => 'Unknown action.'];
    }

    public static function attendance_entries(int $offset): array {
        global $DB, $USER;
        $entries = $DB->get_records('local_btiportal_timetable', ['status' => 'published'],
            'startdate DESC, id DESC', '*', $offset, 100);
        $items = [];
        foreach ($entries as $entry) {
            $formatted = timetable_helper::get((int)$entry->id);
            if (!$formatted || !lecture_attendance_helper::can_mark($formatted, (int)$USER->id)) {
                continue;
            }
            $course = $DB->get_record('course', ['id' => $entry->moodlecourseid], 'id,fullname');
            $items[] = ['id' => (int)$entry->id, 'course' => $course ? $course->fullname : 'Lecture',
                'startdate' => (int)$entry->startdate, 'enddate' => (int)$entry->enddate];
        }
        return ['items' => $items, 'next' => count($entries) === 100 ? $offset + 100 : 0];
    }

    public static function attendance_view(int $timetableid, int $date): array {
        global $DB, $USER;
        $entry = timetable_helper::get($timetableid);
        if (!$entry || $entry['status'] !== 'published' || !lecture_attendance_helper::can_mark($entry, (int)$USER->id)) {
            throw new \moodle_exception('nopermissions', 'error', '', 'lecture attendance');
        }
        $dates = [];
        $started = [];
        foreach (timetable_occurrence_helper::occurrences($entry) as $occurrence) {
            if ($occurrence['start'] <= time()) {
                $dates[] = ['date' => $occurrence['date'], 'start' => $occurrence['start']];
                $started[$occurrence['date']] = true;
            }
        }
        $items = [];
        if (isset($started[$date])) {
            $saved = $DB->get_records('local_btiportal_lecture_attendance', ['timetableid' => $timetableid, 'occurrencedate' => $date]);
            $marks = [];
            foreach ($saved as $mark) {
                $marks[(int)$mark->userid] = $mark->status;
            }
            foreach (lecture_attendance_helper::roster($entry) as $user) {
                $items[] = ['userid' => (int)$user->id, 'name' => fullname($user), 'status' => $marks[$user->id] ?? ''];
            }
        }
        return ['dates' => $dates, 'items' => $items];
    }

    public static function my_records(): array {
        global $DB, $USER;
        $attendance = $DB->get_records_sql("SELECT a.id, a.occurrencedate, a.status, c.fullname AS course
            FROM {local_btiportal_lecture_attendance} a
            JOIN {local_btiportal_timetable} t ON t.id = a.timetableid
            LEFT JOIN {course} c ON c.id = t.moodlecourseid
            WHERE a.userid = :userid ORDER BY a.occurrencedate DESC", ['userid' => $USER->id]);
        $items = [];
        foreach ($attendance as $row) {
            $items[] = ['date' => (int)$row->occurrencedate, 'status' => $row->status, 'course' => $row->course ?? 'Course'];
        }
        $deliveries = $DB->get_records(graduation_delivery_helper::TABLE, ['userid' => $USER->id], 'id DESC');
        $awards = [];
        foreach ($deliveries as $delivery) {
            $awards[] = ['id' => (int)$delivery->id, 'status' => $delivery->status,
                'available' => graduation_delivery_helper::award_file((int)$delivery->id) !== null];
        }
        return ['attendance' => $items, 'awards' => $awards];
    }

    /** A student's transcript as a PDF. Fees are deliberately not checked. */
    public static function transcript(int $userid): array {
        $data = transcript_helper::data($userid);
        if (!$data['ok']) {
            return $data;
        }
        $data['verifycode'] = transcript_verify_helper::issue($userid, $data);
        $data['verifyurl'] = certificate_verify_helper::url($data['verifycode'], '', 'transcript');
        $number = preg_replace('/[^A-Za-z0-9]+/', '-', $data['admissionnumber'] ?: (string)$userid);
        return ['ok' => true, 'message' => '', 'filename' => 'transcript-' . trim($number, '-') . '.pdf',
            'base64' => base64_encode(transcript_helper::render($data))];
    }

    public static function my_award(int $id): ?string {
        global $DB, $USER;
        fee_clearance_helper::require_paid((int)$USER->id);
        $row = $DB->get_record(graduation_delivery_helper::TABLE, ['id' => $id, 'userid' => $USER->id]);
        $file = $row ? graduation_delivery_helper::award_file($id) : null;
        return $file ? base64_encode($file->get_content()) : null;
    }
}
