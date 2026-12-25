<?php
namespace local_btiportal;

defined('MOODLE_INTERNAL') || die();

/**
 * Short-course billing belongs to a single admissions intake. Semester programmes
 * continue to use the academic year/semester fee tables.
 */
class short_course_run_helper {
    /** Resolve the unique intake owning a short-course Moodle run. */
    public static function intake_for_course(int $courseid): ?array {
        global $DB;
        if ($courseid <= 1 || !self::table_exists()) {
            return null;
        }
        $rows = $DB->get_records('local_btiportal_short_course_run', ['courseid' => $courseid], 'id ASC', '*', 0, 2);
        if (count($rows) !== 1) {
            return null;
        }
        $row = reset($rows);
        $intake = programme_cohort_helper::get((int)$row->programmecohortid);
        return $intake && self::is_short_programme((int)$intake['programmeid']) ? $intake : null;
    }

    /** Whether a student belongs to the exact intake behind a short-course run. */
    public static function student_belongs_to_course(int $userid, int $courseid): bool {
        global $DB;
        $intake = self::intake_for_course($courseid);
        if ($userid <= 0 || !$intake) {
            return false;
        }

        $moodlecohortid = (int)($intake['moodlecohortid'] ?? 0);
        if ($moodlecohortid > 0 && $DB->record_exists('cohort_members', [
            'cohortid' => $moodlecohortid,
            'userid' => $userid,
        ])) {
            return true;
        }

        $profile = student_profile_helper::get_by_userid($userid);
        return (int)($profile['programmecohortid'] ?? 0) === (int)$intake['id'];
    }

    public static function is_short_programme(int $programmeid): bool {
        return programme_helper::delivery_model($programmeid) === 'short_course';
    }

    public static function table_exists(): bool {
        global $DB;
        return $DB->get_manager()->table_exists('local_btiportal_short_course_run');
    }

    /** Return only an explicitly saved intake fee snapshot. Existing intakes are not migrated implicitly. */
    public static function get_for_intake(int $intakeid): ?array {
        global $DB;
        $intake = programme_cohort_helper::get($intakeid);
        if (!$intake || !self::is_short_programme((int)$intake['programmeid']) || !self::table_exists()) {
            return null;
        }
        $row = $DB->get_record('local_btiportal_short_course_run', ['programmecohortid' => $intakeid]);
        if (!$row) {
            return null;
        }
        $currency = $row ? strtoupper(trim((string)$row->currency)) : '';
        if ($currency === '') {
            $currency = programme_fees_helper::currency_for_programme((int)$intake['programmeid']);
        }
        return [
            'intakeid' => $intakeid,
            'totalfeeamount' => max(0, (int)$row->totalfeeamount),
            'depositamount' => max(0, (int)$row->depositamount),
            'currency' => $currency,
            'mastercourseid' => (int)($row->mastercourseid ?? 0),
            'courseid' => (int)($row->courseid ?? 0),
        ];
    }

    /**
     * Save intake-specific short-course fees. Once a verified/pending checkout exists,
     * fee amounts are locked so editing a programme cannot alter a student's bill.
     *
     * @return array{ok:bool,errors?:list<array{field:string,message:string}>}
     */
    public static function save_for_intake(
        int $intakeid,
        int $totalfeeamount,
        int $depositamount,
        string $currency,
        int $mastercourseid = 0
    ): array {
        global $DB;
        if (!self::table_exists()) {
            return ['ok' => false, 'errors' => [['field' => '', 'message' => 'Short-course storage is not installed; run the Moodle upgrade.']]];
        }
        $intake = programme_cohort_helper::get($intakeid);
        if (!$intake || !self::is_short_programme((int)$intake['programmeid'])) {
            return ['ok' => false, 'errors' => [['field' => 'intake_id', 'message' => 'This intake is not for a programme under one year.']]];
        }
        $totalfeeamount = max(0, $totalfeeamount);
        $depositamount = max(0, $depositamount);
        $currency = programme_fees_helper::normalize_currency_code($currency);
        if ($totalfeeamount <= 0) {
            return ['ok' => false, 'errors' => [['field' => 'total_fee_minor', 'message' => 'Total short-course fee must be greater than zero.']]];
        }
        if ($depositamount <= 0) {
            return ['ok' => false, 'errors' => [['field' => 'deposit_minor', 'message' => 'The required first deposit must be greater than zero.']]];
        }
        if ($depositamount > $totalfeeamount) {
            return ['ok' => false, 'errors' => [['field' => 'deposit_minor', 'message' => 'The required deposit cannot exceed the total course fee.']]];
        }
        if ($currency === '') {
            return ['ok' => false, 'errors' => [['field' => 'currency', 'message' => 'A valid three-letter currency is required.']]];
        }

        $existing = $DB->get_record('local_btiportal_short_course_run', ['programmecohortid' => $intakeid]);
        if (!$existing && self::has_checkout_history($intakeid)) {
            return ['ok' => false, 'errors' => [[
                'field' => 'total_fee_minor',
                'message' => 'This intake has existing payment attempts but no saved short-course fee snapshot. Finance must review it before short-course billing can be enabled.',
            ]]];
        }
        if ($existing && ((int)$existing->totalfeeamount !== $totalfeeamount
                || (int)$existing->depositamount !== $depositamount
                || strtoupper((string)$existing->currency) !== $currency)
                && self::has_checkout_history($intakeid)) {
            return ['ok' => false, 'errors' => [[
                'field' => 'total_fee_minor',
                'message' => 'This intake already has a payment attempt. Its billed total, deposit and currency are locked; create a new intake for changed fees.',
            ]]];
        }

        $now = time();
        if ($existing) {
            $existing->totalfeeamount = $totalfeeamount;
            $existing->depositamount = $depositamount;
            $existing->currency = $currency;
            if ((int)$existing->courseid <= 1 && $mastercourseid > 1) {
                $existing->mastercourseid = $mastercourseid;
            }
            $existing->timemodified = $now;
            $DB->update_record('local_btiportal_short_course_run', $existing);
        } else {
            $DB->insert_record('local_btiportal_short_course_run', (object)[
                'programmecohortid' => $intakeid,
                'totalfeeamount' => $totalfeeamount,
                'depositamount' => $depositamount,
                'currency' => $currency,
                'mastercourseid' => max(0, $mastercourseid),
                'courseid' => 0,
                'timecreated' => $now,
                'timemodified' => $now,
            ]);
        }
        return ['ok' => true];
    }

    public static function has_checkout_history(int $intakeid): bool {
        global $DB;
        if (!fees_payment_helper::attempts_table_exists()
                || !admissions_payment_helper::attempt_has_admissions_fields()
                || !$DB->get_manager()->field_exists('local_btiportal_fees_payment_attempt', 'cohortid')) {
            return false;
        }
        if (short_course_payment_helper::table_exists() && $DB->record_exists(
            short_course_payment_helper::TABLE, ['intakeid' => $intakeid])) {
            return true;
        }
        return $DB->record_exists_select(
            'local_btiportal_fees_payment_attempt',
            'cohortid = :intakeid AND feetype = :feetype',
            ['intakeid' => $intakeid, 'feetype' => admissions_payment_helper::FEE_COURSE]
        );
    }

    /** Copy a clean master course into this intake's programme category, without user data. */
    public static function provision_from_master(int $intakeid, int $mastercourseid, int $actorid): array {
        global $DB, $CFG;
        $intake = programme_cohort_helper::get($intakeid);
        if (!$intake || !self::is_short_programme((int)$intake['programmeid'])) {
            return ['ok' => false, 'errors' => [['field' => 'intake_id', 'message' => 'Short-course intake not found.']]];
        }
        $run = self::get_for_intake($intakeid);
        if (!$run || !self::table_exists()) {
            return ['ok' => false, 'errors' => [['field' => 'intake_id', 'message' => 'Save the short-course intake fees before creating its Moodle course.']]];
        }
        if ($mastercourseid <= 0) {
            $mastercourseid = (int)$run['mastercourseid'];
        }
        if ((int)$run['courseid'] > 1 && $DB->record_exists('course', ['id' => (int)$run['courseid']])) {
            $aligned = self::align_course_name($intakeid);
            if (empty($aligned['ok'])) {
                return $aligned;
            }
            return ['ok' => true, 'courseid' => (int)$run['courseid'], 'already' => true];
        }
        $master = $DB->get_record('course', ['id' => $mastercourseid], '*', IGNORE_MISSING);
        if (!$master || $mastercourseid <= 1) {
            return ['ok' => false, 'errors' => [['field' => 'master_course_id', 'message' => 'Choose a valid master Moodle course.']]];
        }
        $programme = $DB->get_record('local_btiportal_programme', ['id' => (int)$intake['programmeid']], '*', MUST_EXIST);
        $categoryid = (int)$programme->moodlecategoryid;
        if ($categoryid <= 0 || !$DB->record_exists('course_categories', ['id' => $categoryid])) {
            $categoryid = moodle_catalogue_sync_helper::ensure_programme_category(
                (string)$programme->code,
                (string)$programme->name
            );
            $programme->moodlecategoryid = $categoryid;
            $DB->update_record('local_btiportal_programme', $programme);
        }

        require_once($CFG->dirroot . '/backup/util/includes/backup_includes.php');
        require_once($CFG->dirroot . '/backup/util/includes/restore_includes.php');
        require_once($CFG->dirroot . '/course/lib.php');
        $full = trim('Short course — ' . (string)$programme->name . ' — '
            . intake_offering_helper::intake_label($intake));
        $shortname = 'BTI-SC-' . $intakeid;
        if ($DB->record_exists('course', ['shortname' => $shortname])) {
            return ['ok' => false, 'errors' => [['field' => 'intake_id', 'message' => 'A Moodle course already uses this intake shortname. Review the existing course before retrying.']]];
        }

        $newcourseid = 0;
        $backupbasepath = '';
        $backupid = '';
        try {
            $backup = new \backup_controller(\backup::TYPE_1COURSE, $mastercourseid, \backup::FORMAT_MOODLE,
                \backup::INTERACTIVE_NO, \backup::MODE_IMPORT, $actorid);
            $plan = $backup->get_plan();
            foreach (['users', 'anonymize', 'role_assignments', 'groups'] as $settingname) {
                if (!$plan->setting_exists($settingname)) {
                    if ($settingname === 'users') {
                        throw new \RuntimeException('Cannot verify that student data is excluded.');
                    }
                    continue;
                }
                $setting = $plan->get_setting($settingname);
                if ($setting->get_status() === \base_setting::NOT_LOCKED) {
                    $setting->set_value(false);
                } else if ($setting->get_value()) {
                    throw new \RuntimeException('Cannot exclude locked backup setting: ' . $settingname);
                }
            }
            $backupid = $backup->get_backupid();
            $backupbasepath = $plan->get_basepath();
            $backup->execute_plan();
            $backup->destroy();

            $newcourseid = (int)\restore_dbops::create_new_course($full, $shortname, $categoryid);
            $restore = new \restore_controller($backupid, $newcourseid,
                \backup::INTERACTIVE_NO, \backup::MODE_SAMESITE, $actorid, \backup::TARGET_NEW_COURSE);
            $restoreplan = $restore->get_plan();
            if (!$restoreplan) {
                throw new \RuntimeException('Restore plan could not be loaded.');
            }
            foreach (['users', 'anonymize', 'role_assignments', 'groups'] as $settingname) {
                if (!$restoreplan->setting_exists($settingname)) {
                    if ($settingname === 'users') {
                        throw new \RuntimeException('Cannot verify that student data is excluded.');
                    }
                    continue;
                }
                $setting = $restoreplan->get_setting($settingname);
                if ($setting->get_status() === \base_setting::NOT_LOCKED) {
                    $setting->set_value(false);
                } else if ($setting->get_value()) {
                    throw new \RuntimeException('Cannot exclude locked restore setting: ' . $settingname);
                }
            }
            if (!$restore->execute_precheck()) {
                throw new \moodle_exception('backupprecheckerrors', 'webservice');
            }
            $restore->execute_plan();
            $restore->destroy();
            $restoredcourse = $DB->get_record('course', ['id' => $newcourseid], '*', MUST_EXIST);
            $restoredcourse->fullname = $full;
            $restoredcourse->shortname = $shortname;
            update_course($restoredcourse);
            $DB->set_field('course', 'startdate', (int)$intake['startdate'], ['id' => $newcourseid]);
            $DB->set_field('course', 'enddate', (int)$intake['enddate'], ['id' => $newcourseid]);
            if (empty($CFG->keeptempdirectoriesonbackup) && $backupbasepath !== '' && file_exists($backupbasepath)) {
                fulldelete($backupbasepath);
            }

            $DB->set_field('local_btiportal_short_course_run', 'mastercourseid', $mastercourseid, ['programmecohortid' => $intakeid]);
            $DB->set_field('local_btiportal_short_course_run', 'courseid', $newcourseid, ['programmecohortid' => $intakeid]);
            $DB->set_field('local_btiportal_short_course_run', 'timemodified', time(), ['programmecohortid' => $intakeid]);
            return ['ok' => true, 'courseid' => $newcourseid, 'already' => false];
        } catch (\Throwable $e) {
            if ($newcourseid > 1 && $DB->record_exists('course', ['id' => $newcourseid])) {
                delete_course($newcourseid, false);
            }
            if (empty($CFG->keeptempdirectoriesonbackup) && $backupbasepath !== '' && file_exists($backupbasepath)) {
                fulldelete($backupbasepath);
            }
            return ['ok' => false, 'errors' => [['field' => 'master_course_id', 'message' => 'Could not copy the master course: ' . $e->getMessage()]]];
        }
    }

    /** Align an existing short-course run with its programme and intake. */
    public static function align_course_name(int $intakeid): array {
        global $DB, $CFG;
        $intake = programme_cohort_helper::get($intakeid);
        $run = self::get_for_intake($intakeid);
        if (!$intake || !$run || (int)$run['courseid'] <= 1) {
            return ['ok' => false, 'errors' => [['field' => 'intake_id', 'message' => 'The short-course intake has no Moodle course']]];
        }
        $courseid = (int)$run['courseid'];
        $course = $DB->get_record('course', ['id' => $courseid], '*', IGNORE_MISSING);
        $programme = $DB->get_record('local_btiportal_programme', ['id' => (int)$intake['programmeid']], 'id,name', IGNORE_MISSING);
        if (!$course || !$programme) {
            return ['ok' => false, 'errors' => [['field' => 'intake_id', 'message' => 'Could not read the short-course Moodle course details']]];
        }
        $fullname = trim('Short course — ' . (string)$programme->name . ' — '
            . intake_offering_helper::intake_label($intake));
        $shortname = 'BTI-SC-' . $intakeid;
        if ($DB->record_exists_select('course', 'shortname = :shortname AND id <> :courseid', [
            'shortname' => $shortname,
            'courseid' => $courseid,
        ])) {
            return ['ok' => false, 'errors' => [['field' => 'intake_id', 'message' => 'The canonical shortname is already used by another Moodle course']]];
        }
        if ($course->fullname === $fullname && $course->shortname === $shortname) {
            return ['ok' => true, 'courseid' => $courseid, 'fullname' => $fullname, 'shortname' => $shortname, 'already' => 1];
        }
        require_once($CFG->dirroot . '/course/lib.php');
        $course->fullname = $fullname;
        $course->shortname = $shortname;
        update_course($course);
        return ['ok' => true, 'courseid' => $courseid, 'fullname' => $fullname, 'shortname' => $shortname, 'already' => 0];
    }

    /** @return array{paid:int, latest:int} Verified course payments for one application/intake. */
    public static function paid_for_application(int $userid, string $applicationreference, int $intakeid, string $currency): array {
        global $DB;
        $summary = ['paid' => 0, 'latest' => 0];
        if (!fees_payment_helper::attempts_table_exists() || !admissions_payment_helper::attempt_has_admissions_fields()) {
            return $summary;
        }
        $rows = $DB->get_records_select(
            'local_btiportal_fees_payment_attempt',
            'userid = :userid AND applicationreference = :appref AND cohortid = :intakeid
                AND feetype = :feetype AND status = :status',
            [
                'userid' => $userid,
                'appref' => $applicationreference,
                'intakeid' => $intakeid,
                'feetype' => admissions_payment_helper::FEE_COURSE,
                'status' => fees_payment_helper::STATUS_SUCCESS,
            ],
            'timemodified ASC', '*'
        );
        foreach ($rows as $row) {
            $amount = max(0, (int)(($row->creditamount ?? 0) > 0 ? $row->creditamount : $row->amount));
            $rowcurrency = strtoupper(trim((string)(($row->creditamount ?? 0) > 0 ? $row->creditcurrency : ($row->currency ?: $currency))));
            if ($amount > 0 && $rowcurrency !== strtoupper($currency)) {
                $presented = fees_fx_helper::present_minor($amount, $rowcurrency);
                if (empty($presented['ok']) || strtoupper((string)$presented['currency']) !== strtoupper($currency)) {
                    continue;
                }
                $amount = (int)$presented['amount'];
            }
            $summary['paid'] += $amount;
            $summary['latest'] = max($summary['latest'], (int)$row->timemodified);
        }
        return $summary;
    }
}
