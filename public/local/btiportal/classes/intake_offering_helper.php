<?php
namespace local_btiportal;

defined('MOODLE_INTERNAL') || die();

/** Intake-specific copy of a course unit's master Moodle course. */
class intake_offering_helper {
    /** Create one offering and a clean, enrolment-free Moodle course copy. */
    public static function create(int $intakeid, int $courseunitid, int $yearid, int $semesterid, int $actorid): array {
        global $DB, $CFG;
        $intake = programme_cohort_helper::get($intakeid);
        $unit = $DB->get_record('local_btiportal_course_unit', ['id' => $courseunitid], '*', IGNORE_MISSING);
        $semester = $DB->get_record('local_btiportal_semester', ['id' => $semesterid], '*', IGNORE_MISSING);
        if (!$intake) {
            return self::error('programmecohortid', 'Intake not found');
        }
        if (!$unit || (int)$unit->courseid <= 1) {
            return self::error('courseunitid', 'Course unit needs a mapped master Moodle course');
        }
        if ((int)($unit->programmeid ?? 0) !== (int)$intake['programmeid']) {
            return self::error('courseunitid', 'Course unit and intake must belong to the same programme');
        }
        if (!$semester || (int)$semester->academicyearid !== $yearid) {
            return self::error('semesterid', 'Select a semester belonging to the selected academic year');
        }
        $period = $DB->get_record('local_btiportal_intake_period', [
            'programmecohortid' => $intakeid,
            'academicyearid' => $yearid,
            'semesterid' => $semesterid,
        ], '*', IGNORE_MISSING);
        if (!$period || (int)$period->startdate <= 0 || (int)$period->enddate <= (int)$period->startdate) {
            return self::error('semesterid', 'The selected year and semester are not scheduled for this intake');
        }
        $existing = $DB->get_record('local_btiportal_intake_offering', [
            'programmecohortid' => $intakeid,
            'courseunitid' => $courseunitid,
            'semesterid' => $semesterid,
        ], '*', IGNORE_MISSING);
        if ($existing) {
            return ['ok' => true, 'offering' => self::format($existing), 'already' => 1];
        }

        $masterid = (int)$unit->courseid;
        $master = $DB->get_record('course', ['id' => $masterid], '*', IGNORE_MISSING);
        if (!$master || $masterid <= 1) {
            return self::error('courseunitid', 'Master Moodle course not found');
        }
        require_once($CFG->dirroot . '/backup/util/includes/backup_includes.php');
        require_once($CFG->dirroot . '/backup/util/includes/restore_includes.php');
        require_once($CFG->dirroot . '/course/lib.php');

        $shortname = 'BTI-OFF-' . $intakeid . '-' . $courseunitid . '-' . $semesterid;
        if ($DB->record_exists('course', ['shortname' => $shortname])) {
            return self::error('courseunitid', 'A Moodle course already uses this offering code; review it before retrying');
        }
        $programme = $DB->get_record('local_btiportal_programme', ['id' => (int)$intake['programmeid']], '*', IGNORE_MISSING);
        $categoryid = $programme ? (int)$programme->moodlecategoryid : (int)$master->category;
        if ($categoryid <= 0 || !$DB->record_exists('course_categories', ['id' => $categoryid])) {
            $categoryid = (int)$master->category;
        }
        $backupbasepath = '';
        $backupid = '';
        $newcourseid = 0;
        try {
            $backup = new \backup_controller(\backup::TYPE_1COURSE, $masterid, \backup::FORMAT_MOODLE,
                \backup::INTERACTIVE_NO, \backup::MODE_SAMESITE, $actorid);
            $plan = $backup->get_plan();
            if (!$plan) {
                throw new \RuntimeException('Course backup plan could not be loaded.');
            }
            foreach (['users', 'anonymize', 'role_assignments', 'groups'] as $settingname) {
                if (!$plan->setting_exists($settingname)) {
                    if ($settingname === 'users') {
                        throw new \RuntimeException('Cannot verify that user data is excluded.');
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
            $backupresults = $backup->get_results();
            $backup->destroy();
            // Same-site backups may be packaged as an .mbz file. Restore
            // expects moodle_backup.xml in the temporary directory.
            if (!file_exists($backupbasepath . '/moodle_backup.xml')) {
                if (empty($backupresults['backup_destination'])) {
                    throw new \RuntimeException('Course backup archive was not created.');
                }
                $backupresults['backup_destination']->extract_to_pathname(
                    get_file_packer('application/vnd.moodle.backup'), $backupbasepath
                );
            }

            $fullname = self::course_fullname($unit, $intake);
            $newcourseid = (int)\restore_dbops::create_new_course($fullname, $shortname, $categoryid);
            $restore = new \restore_controller($backupid, $newcourseid,
                \backup::INTERACTIVE_NO, \backup::MODE_SAMESITE, $actorid, \backup::TARGET_NEW_COURSE);
            $restoreplan = $restore->get_plan();
            if (!$restoreplan) {
                throw new \RuntimeException('Course restore plan could not be loaded.');
            }
            foreach (['users', 'anonymize', 'role_assignments', 'groups'] as $settingname) {
                if (!$restoreplan->setting_exists($settingname)) {
                    if ($settingname === 'users') {
                        throw new \RuntimeException('Cannot verify that user data is excluded.');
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

            // Restore can bring the master course's title and shortname back over
            // the intake-specific values passed to create_new_course().
            require_once($CFG->dirroot . '/course/lib.php');
            $restoredcourse = $DB->get_record('course', ['id' => $newcourseid], '*', MUST_EXIST);
            $restoredcourse->fullname = $fullname;
            $restoredcourse->shortname = $shortname;
            update_course($restoredcourse);

            $sectionnumber = 0;
            if ((int)$unit->sectionid > 0) {
                $sectionnumber = (int)$DB->get_field('course_sections', 'section', [
                    'id' => (int)$unit->sectionid,
                    'course' => $masterid,
                ], IGNORE_MISSING);
            }
            $sectionid = $sectionnumber > 0 ? (int)$DB->get_field('course_sections', 'id', [
                'course' => $newcourseid,
                'section' => $sectionnumber,
            ], IGNORE_MISSING) : 0;
            $now = time();
            $id = $DB->insert_record('local_btiportal_intake_offering', (object)[
                'programmeid' => (int)$intake['programmeid'],
                'programmecohortid' => $intakeid,
                'courseunitid' => $courseunitid,
                'academicyearid' => $yearid,
                'semesterid' => $semesterid,
                'mastercourseid' => $masterid,
                'moodlecourseid' => $newcourseid,
                'sectionid' => $sectionid,
                'status' => 'active',
                'timecreated' => $now,
                'timemodified' => $now,
            ]);
            $DB->set_field('course', 'startdate', (int)$period->startdate, ['id' => $newcourseid]);
            $DB->set_field('course', 'enddate', (int)$period->enddate, ['id' => $newcourseid]);
            if (empty($CFG->keeptempdirectoriesonbackup) && $backupbasepath !== '' && file_exists($backupbasepath)) {
                fulldelete($backupbasepath);
            }
            return ['ok' => true, 'offering' => self::format($DB->get_record('local_btiportal_intake_offering', ['id' => $id], '*', MUST_EXIST)), 'already' => 0];
        } catch (\Throwable $e) {
            if ($newcourseid > 1 && $DB->record_exists('course', ['id' => $newcourseid])) {
                delete_course($newcourseid, false);
            }
            if (empty($CFG->keeptempdirectoriesonbackup) && $backupbasepath !== '' && file_exists($backupbasepath)) {
                fulldelete($backupbasepath);
            }
            return self::error('courseunitid', 'Could not create the intake Moodle course: ' . $e->getMessage());
        }
    }

    /** @return list<array<string,int|string>> */
    public static function list_for_unit(int $courseunitid): array {
        global $DB;
        return array_map([self::class, 'format'], array_values($DB->get_records(
            'local_btiportal_intake_offering', ['courseunitid' => $courseunitid], 'programmecohortid, semesterid, id'
        )));
    }

    public static function require_teacher(int $userid, int $offeringid): \stdClass {
        global $DB;
        $offering = $DB->get_record('local_btiportal_intake_offering', ['id' => $offeringid, 'status' => 'active'], '*', MUST_EXIST);
        if (!is_siteadmin($userid) && !$DB->record_exists('local_btiportal_course_unit_teacher', [
            'offeringid' => $offeringid, 'userid' => $userid, 'status' => 'active',
        ])) {
            throw new \moodle_exception('nopermissions', 'error', '', 'intake offering');
        }
        return $offering;
    }

    public static function get_for_course(int $courseid): ?\stdClass {
        global $DB;
        if ($courseid <= 1 || !$DB->get_manager()->table_exists('local_btiportal_intake_offering')) {
            return null;
        }
        $rows = $DB->get_records('local_btiportal_intake_offering', [
            'moodlecourseid' => $courseid,
        ], 'id ASC', '*', 0, 2);
        return count($rows) === 1 ? reset($rows) : null;
    }

    /** Align an existing offering course's title and shortname with its intake. */
    public static function align_course_name(\stdClass $offering): array {
        global $DB, $CFG;
        $courseid = (int)$offering->moodlecourseid;
        $intakeid = (int)$offering->programmecohortid;
        $unitid = (int)$offering->courseunitid;
        $semesterid = (int)$offering->semesterid;
        $intake = programme_cohort_helper::get($intakeid);
        $unit = $DB->get_record('local_btiportal_course_unit', ['id' => $unitid], 'id,code,name', IGNORE_MISSING);
        $course = $DB->get_record('course', ['id' => $courseid], '*', IGNORE_MISSING);
        if (!$intake || !$unit || !$course || $courseid <= 1) {
            return ['ok' => false, 'errors' => [['field' => 'courseid', 'message' => 'Could not read the intake offering course details']]];
        }

        $fullname = self::course_fullname($unit, $intake);
        $shortname = 'BTI-OFF-' . $intakeid . '-' . $unitid . '-' . $semesterid;
        if ($DB->record_exists_select('course', 'shortname = :shortname AND id <> :courseid', [
            'shortname' => $shortname,
            'courseid' => $courseid,
        ])) {
            return ['ok' => false, 'errors' => [['field' => 'courseid', 'message' => 'The canonical shortname is already used by another Moodle course']]];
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

    /** Build one readable title that distinguishes the unit and exact intake. */
    public static function intake_label(array $intake): string {
        $name = trim((string)($intake['name'] ?? ''));
        $intakeyear = self::intake_year($name, (int)($intake['startdate'] ?? 0));
        $intakelabel = trim($name . ($intakeyear > 0 ? ' ' . $intakeyear : ''));
        $cohortcode = trim((string)($intake['cohortcode'] ?? ''));
        if ($cohortcode !== '') {
            $intakelabel .= ' (' . $cohortcode . ')';
        }
        return $intakelabel;
    }

    /** Year to add to an intake name. A January intake opening in December belongs to the next year. */
    private static function intake_year(string $name, int $startdate): int {
        if ($startdate <= 0 || preg_match('/\b20\d{2}\b/', $name)) {
            return 0;
        }
        $year = (int)date('Y', $startdate);
        $months = ['january', 'february', 'march', 'april', 'may', 'june', 'july',
            'august', 'september', 'october', 'november', 'december'];
        if (!preg_match('/\b(' . implode('|', $months) . ')\b/i', $name, $match)) {
            return $year;
        }
        $gap = array_search(strtolower($match[1]), $months, true) + 1 - (int)date('n', $startdate);
        return $gap < -6 ? $year + 1 : ($gap > 6 ? $year - 1 : $year);
    }

    private static function course_fullname(\stdClass $unit, array $intake): string {
        return trim((string)$unit->code . ' — ' . (string)$unit->name . ' — ' . self::intake_label($intake));
    }

    public static function is_master_course(int $courseid): bool {
        global $DB;
        return $courseid > 1 && $DB->get_manager()->table_exists('local_btiportal_intake_offering')
            && $DB->record_exists('local_btiportal_intake_offering', ['mastercourseid' => $courseid]);
    }

    /** Whether a Moodle account belongs to the intake that owns this offering. */
    public static function student_belongs_to_offering(int $userid, \stdClass $offering): bool {
        $profile = student_profile_helper::get_by_userid($userid);
        return (int)($profile['programmecohortid'] ?? 0) === (int)$offering->programmecohortid;
    }

    /** Find the student's copied course for a curriculum unit period, when provisioned. */
    public static function course_for_student_unit(int $userid, array $unit): int {
        global $DB;
        $profile = student_profile_helper::get_by_userid($userid);
        $intakeid = (int)($profile['programmecohortid'] ?? 0);
        $unitid = (int)($unit['courseunitid'] ?? $unit['id'] ?? 0);
        $yearofstudy = (int)($unit['yearofstudy'] ?? 0);
        $semestersequence = (int)($unit['semestersequence'] ?? 0);
        if ($intakeid <= 0 || $unitid <= 0 || $yearofstudy <= 0 || $semestersequence <= 0
                || !$DB->get_manager()->table_exists('local_btiportal_intake_period')) {
            return 0;
        }
        $period = $DB->get_record('local_btiportal_intake_period', [
            'programmecohortid' => $intakeid,
            'yearofstudy' => $yearofstudy,
            'semestersequence' => $semestersequence,
        ], 'semesterid', IGNORE_MISSING);
        if (!$period || (int)$period->semesterid <= 0) {
            return 0;
        }
        return (int)$DB->get_field('local_btiportal_intake_offering', 'moodlecourseid', [
            'programmecohortid' => $intakeid,
            'courseunitid' => $unitid,
            'semesterid' => (int)$period->semesterid,
            'status' => 'active',
        ], IGNORE_MISSING);
    }

    public static function format(\stdClass $row): array {
        global $DB;
        $intake = programme_cohort_helper::get((int)$row->programmecohortid);
        $unit = $DB->get_record('local_btiportal_course_unit', ['id' => (int)$row->courseunitid], 'id,code,name', IGNORE_MISSING);
        return [
            'id' => (int)$row->id, 'programmeid' => (int)$row->programmeid,
            'programmecohortid' => (int)$row->programmecohortid,
            'intakename' => (string)($intake['name'] ?? ''), 'courseunitid' => (int)$row->courseunitid,
            'unitcode' => (string)($unit->code ?? ''), 'unitname' => (string)($unit->name ?? ''),
            'academicyearid' => (int)$row->academicyearid, 'semesterid' => (int)$row->semesterid,
            'mastercourseid' => (int)$row->mastercourseid, 'moodlecourseid' => (int)$row->moodlecourseid,
            'sectionid' => (int)$row->sectionid, 'status' => (string)$row->status,
        ];
    }

    private static function error(string $field, string $message): array {
        return ['ok' => false, 'errors' => [['field' => $field, 'message' => $message]]];
    }
}
