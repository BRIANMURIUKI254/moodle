<?php
namespace local_btiportal;

defined('MOODLE_INTERNAL') || die();

/**
 * Admissions intakes (first-class rows in local_btiportal_programme_cohort).
 *
 * Canonical public ID: integer {@see intake_id()} — NOT Moodle {cohort}.id.
 * Each intake may optionally map to moodlecohortid for membership sync.
 */
class programme_cohort_helper {
    public const STATUS_OPEN = 'open';

    /** @var list<string> */
    public const CLOSED_STATUSES = [
        'closed', 'completed', 'ended', 'archived', 'inactive', 'hidden', 'full', 'cancelled', 'draft',
    ];

    public static function table_exists(): bool {
        global $DB;
        return $DB->get_manager()->table_exists('local_btiportal_programme_cohort');
    }

    public static function get(int $id): ?array {
        global $DB;
        if (!self::table_exists() || $id <= 0) {
            return null;
        }
        $row = $DB->get_record('local_btiportal_programme_cohort', ['id' => $id]);
        return $row ? self::format($row) : null;
    }

    public static function get_moodle_cohort_id(int $cohortrowid): int {
        global $DB;
        if (!self::table_exists() || $cohortrowid <= 0) {
            return 0;
        }
        $row = $DB->get_record('local_btiportal_programme_cohort', ['id' => $cohortrowid], 'moodlecohortid');
        return $row ? (int)$row->moodlecohortid : 0;
    }

    /**
     * Ensure the intake row has a valid Moodle cohort id (reuse or create).
     *
     * @return array{ok:bool,moodlecohortid?:int,errors?:list}
     */
    public static function ensure_moodle_cohort_linked(int $cohortrowid): array {
        global $DB, $CFG;

        $intake = self::get($cohortrowid);
        if (!$intake) {
            return ['ok' => false, 'errors' => [['field' => 'cohortid', 'message' => 'Intake not found']]];
        }
        $linked = (int)($intake['moodlecohortid'] ?? 0);
        if ($linked > 0 && $DB->record_exists('cohort', ['id' => $linked])) {
            return ['ok' => true, 'moodlecohortid' => $linked];
        }

        $lockfactory = \core\lock\lock_config::get_lock_factory('local_btiportal_intake_cohort');
        $lock = $lockfactory->get_lock('intake_' . $cohortrowid, 30);
        if (!$lock) {
            return [
                'ok' => false,
                'errors' => [[
                    'field' => 'moodlecohortid',
                    'message' => 'Another process is linking this intake to a Moodle cohort; try again shortly.',
                ]],
            ];
        }

        try {
            $intake = self::get($cohortrowid);
            if (!$intake) {
                return ['ok' => false, 'errors' => [['field' => 'cohortid', 'message' => 'Intake not found']]];
            }
            $linked = (int)($intake['moodlecohortid'] ?? 0);
            if ($linked > 0 && $DB->record_exists('cohort', ['id' => $linked])) {
                return ['ok' => true, 'moodlecohortid' => $linked];
            }

            require_once($CFG->dirroot . '/cohort/lib.php');
            $existing = self::lookup_intake_moodle_cohort($cohortrowid);
            if ($existing) {
                $reuseid = (int)$existing->id;
                $DB->set_field('local_btiportal_programme_cohort', 'moodlecohortid', $reuseid, ['id' => $cohortrowid]);
                return ['ok' => true, 'moodlecohortid' => $reuseid];
            }

            $programme = $DB->get_record('local_btiportal_programme', ['id' => (int)$intake['programmeid']], 'id,name,code', IGNORE_MISSING);
            $proglabel = $programme ? trim((string)($programme->name ?: $programme->code)) : ('Programme #' . (int)$intake['programmeid']);
            $cohortname = trim($proglabel . ' - ' . trim((string)$intake['name'])
                . (!empty($intake['cohortcode']) ? ' (' . $intake['cohortcode'] . ')' : ''));
            if ($cohortname === '' || $cohortname === '-') {
                $cohortname = 'BTI Intake #' . $cohortrowid;
            }
            $systemcontext = \context_system::instance();
            $idnumber = 'btiportal:intake:' . $cohortrowid;
            $cohort = (object)[
                'contextid' => $systemcontext->id,
                'name' => $cohortname,
                'idnumber' => $idnumber,
                'description' => 'Admissions intake cohort (auto-created by local_btiportal)',
                'descriptionformat' => FORMAT_HTML,
                'visible' => 1,
                'component' => 'local_btiportal',
                'timecreated' => time(),
                'timemodified' => time(),
            ];
            $newid = cohort_add_cohort($cohort);
            if (!$newid) {
                $existing = self::lookup_intake_moodle_cohort($cohortrowid);
                if ($existing) {
                    $reuseid = (int)$existing->id;
                    $DB->set_field('local_btiportal_programme_cohort', 'moodlecohortid', $reuseid, ['id' => $cohortrowid]);
                    return ['ok' => true, 'moodlecohortid' => $reuseid];
                }
                return ['ok' => false, 'errors' => [['field' => 'moodlecohortid', 'message' => 'Could not create Moodle cohort for intake']]];
            }
            $DB->set_field('local_btiportal_programme_cohort', 'moodlecohortid', (int)$newid, ['id' => $cohortrowid]);
            return ['ok' => true, 'moodlecohortid' => (int)$newid];
        } finally {
            $lock->release();
        }
    }

    /** @return list<array> */
    public static function list_for_programme(int $programmeid, bool $openonly = false): array {
        global $DB;
        if (!self::table_exists() || $programmeid <= 0) {
            return [];
        }
        $params = ['programmeid' => $programmeid];
        $where = 'programmeid = :programmeid';
        if ($openonly) {
            // Intake dates are inclusive. Dates are stored as UTC midnight, so
            // allow the full end date before excluding an otherwise open intake.
            $where .= " AND status = :open AND (enddate <= 0 OR enddate > :endcutoff)";
            $params['open'] = self::STATUS_OPEN;
            $params['endcutoff'] = time() - DAYSECS;
        }
        $rows = $DB->get_records_select(
            'local_btiportal_programme_cohort',
            $where,
            $params,
            'startdate ASC, name ASC',
            '*',
            0,
            academic_constants::LIST_LIMIT
        );
        $out = [];
        foreach ($rows as $row) {
            $out[] = self::format($row);
        }
        return $out;
    }

    /** Stable admissions intake ID (local_btiportal_programme_cohort.id). */
    public static function intake_id(array $row): int {
        return (int)($row['id'] ?? 0);
    }

    /**
     * Resolve CMS intake selection to intake row id. Prefer passing {@see intake_id()}.
     * Moodle {cohort}.id accepted only as legacy alias when mapped on the programme.
     */
    public static function resolve_row_id(int $programmeid, int $requestedid): int {
        global $DB;
        if ($requestedid <= 0 || $programmeid <= 0 || !self::table_exists()) {
            return 0;
        }
        $direct = self::get($requestedid);
        if ($direct && (int)$direct['programmeid'] === $programmeid) {
            return (int)$direct['id'];
        }
        $row = $DB->get_record('local_btiportal_programme_cohort', [
            'programmeid' => $programmeid,
            'moodlecohortid' => $requestedid,
        ]);
        return $row ? (int)$row->id : 0;
    }

    public static function is_selectable(int $cohortrowid): bool {
        $row = self::get($cohortrowid);
        if (!$row) {
            return false;
        }
        if (strtolower((string)$row['status']) !== self::STATUS_OPEN) {
            return false;
        }
        if (self::has_ended((int)$row['enddate'])) {
            return false;
        }
        if (programme_helper::delivery_model((int)$row['programmeid']) === 'unclassified') {
            return false;
        }
        if (!short_course_run_helper::is_short_programme((int)$row['programmeid'])) {
            return true;
        }
        $run = short_course_run_helper::get_for_intake($cohortrowid);
        return $run !== null && (int)$run['courseid'] > 1;
    }

    public static function format(\stdClass $row): array {
        $enddate = (int)$row->enddate;
        $status = self::effective_status((string)$row->status, $enddate);
        return [
            'id' => (int)$row->id,
            'cohortcode' => (string)($row->cohortcode ?? ''),
            'cohortsequence' => (int)($row->cohortsequence ?? 0),
            'sharedintakeid' => (int)($row->sharedintakeid ?? 0),
            'programmeid' => (int)$row->programmeid,
            'moodlecohortid' => (int)$row->moodlecohortid,
            'name' => (string)$row->name,
            'startdate' => (int)$row->startdate,
            'enddate' => $enddate,
            'status' => $status,
            'registrationfeeamount' => (int)$row->registrationfeeamount,
            'initialcoursefeeamount' => (int)$row->initialcoursefeeamount,
            'paymentarrangement' => (string)($row->paymentarrangement ?? ''),
            'deliverymode' => (string)($row->deliverymode ?? ''),
            'academicyearid' => (int)$row->academicyearid,
            'semesterid' => (int)$row->semesterid,
            'curriculumid' => (int)($row->curriculumid ?? 0),
        ];
    }

    /** End-date timestamps represent UTC midnight and the whole date is inclusive. */
    private static function has_ended(int $enddate): bool {
        return $enddate > 0 && $enddate + DAYSECS <= time();
    }

    private static function effective_status(string $status, int $enddate): string {
        $status = strtolower(trim($status));
        return $status === self::STATUS_OPEN && self::has_ended($enddate) ? 'ended' : $status;
    }

    /**
     * Website JSON intake shape (cohorts[] on programme feed).
     *
     * Emits effective fee amounts (programme defaults when per-intake override is 0), matching checkout.
     */
    public static function format_for_website(
        array $row,
        string $currency,
        int $programmeregistrationminor = 0,
        int $programmeinitialcourseminor = 0,
        string $programmepaymentarrangement = ''
    ): array {
        $intakeid = self::intake_id($row);
        $moodleid = (int)($row['moodlecohortid'] ?? 0);
        $regoverride = (int)$row['registrationfeeamount'];
        $courseoverride = (int)$row['initialcoursefeeamount'];
        $regminor = $regoverride > 0 ? $regoverride : max(0, $programmeregistrationminor);
        $courseminor = $courseoverride > 0 ? $courseoverride : max(0, $programmeinitialcourseminor);
        $paymentarrangement = trim((string)($row['paymentarrangement'] ?? ''));
        if ($paymentarrangement === '') {
            $paymentarrangement = trim($programmepaymentarrangement);
        }
        $out = [
            'intakeId' => $intakeid,
            'cohortCode' => (string)($row['cohortcode'] ?? ''),
            'cohortSequence' => (int)($row['cohortsequence'] ?? 0),
            'sharedIntakeId' => (int)($row['sharedintakeid'] ?? 0),
            'name' => (string)$row['name'],
            'startDate' => self::date_iso((int)$row['startdate']),
            'endDate' => self::date_iso((int)$row['enddate']),
            'status' => self::effective_status((string)$row['status'], (int)$row['enddate']),
            'registrationFee' => programme_fees_helper::format_display_amount($regminor, $currency),
            'initialCourseFee' => programme_fees_helper::format_display_amount($courseminor, $currency),
            'registrationFeeMinor' => $regminor,
            'initialCourseFeeMinor' => $courseminor,
            'paymentArrangement' => $paymentarrangement,
            'deliveryMode' => trim((string)($row['deliverymode'] ?? '')),
        ];
        $isshortcourse = short_course_run_helper::is_short_programme((int)$row['programmeid']);
        $run = short_course_run_helper::get_for_intake($intakeid);
        if ($run) {
            $out['shortCourseTotalFeeMinor'] = (int)$run['totalfeeamount'];
            $out['shortCourseDepositMinor'] = (int)$run['depositamount'];
            $out['shortCourseCurrency'] = (string)$run['currency'];
            $out['deliveryModel'] = 'short_course';
        } else {
            $out['deliveryModel'] = programme_helper::delivery_model((int)$row['programmeid']);
            if ($isshortcourse) {
                $defaults = programme_fees_helper::get_programme_fees((int)$row['programmeid']);
                $out['shortCourseTotalFeeMinor'] = (int)$defaults['tuition'];
                $out['shortCourseDepositMinor'] = (int)$defaults['initialcourse'];
                $out['shortCourseCurrency'] = (string)$defaults['currency'];
                if (self::effective_status((string)$row['status'], (int)$row['enddate']) === self::STATUS_OPEN) {
                    $out['status'] = 'setup_required';
                }
            }
        }
        if ($isshortcourse && $run && (int)$run['courseid'] <= 1
                && self::effective_status((string)$row['status'], (int)$row['enddate']) === self::STATUS_OPEN) {
            $out['status'] = 'setup_required';
        }
        if ($moodleid > 0) {
            $out['moodleCohortId'] = $moodleid;
        }
        return $out;
    }

    private static function date_iso(int $unix): string {
        if ($unix <= 0) {
            return '';
        }
        return gmdate('Y-m-d', $unix);
    }

    /** @param array<string,mixed> $input */
    public static function save_intake(array $input): array {
        global $DB;

        if (!self::table_exists()) {
            return ['ok' => false, 'errors' => [['field' => '', 'message' => 'Intake storage not installed; run Moodle upgrade.']]];
        }

        $programmeid = (int)($input['programmeid'] ?? 0);
        $id = (int)($input['id'] ?? 0);
        $sharedintakeid = max(0, (int)($input['sharedintakeid'] ?? 0));
        $name = trim((string)($input['name'] ?? ''));
        if ($programmeid <= 0 || !$DB->record_exists('local_btiportal_programme', ['id' => $programmeid])) {
            return ['ok' => false, 'errors' => [['field' => 'programmeid', 'message' => 'Invalid programme']]];
        }
        if ($name === '') {
            return ['ok' => false, 'errors' => [['field' => 'name', 'message' => 'Intake name is required']]];
        }

        $status = strtolower(trim((string)($input['status'] ?? self::STATUS_OPEN)));
        if ($status === '') {
            $status = self::STATUS_OPEN;
        }

        $start = self::parse_date((string)($input['startdate'] ?? ''));
        $end = self::parse_date((string)($input['enddate'] ?? ''));
        $academicyearid = max(0, (int)($input['academicyearid'] ?? 0));
        $semesterid = max(0, (int)($input['semesterid'] ?? 0));
        $curriculumid = max(0, (int)($input['curriculumid'] ?? 0));
        $registrationminor = max(0, (int)($input['registrationfeeamount'] ?? 0));
        $initialcourseminor = max(0, (int)($input['initialcoursefeeamount'] ?? 0));
        $shorttotalminor = max(0, (int)($input['shortcoursetotalfeeamount'] ?? 0));
        $shortdepositminor = max(0, (int)($input['shortcoursedepositamount'] ?? $initialcourseminor));
        $shortmastercourseid = max(0, (int)($input['shortcoursemastercourseid'] ?? 0));
        $moodlecohortid = max(0, (int)($input['moodlecohortid'] ?? 0));

        $shortcourse = short_course_run_helper::is_short_programme($programmeid);
        if (programme_helper::delivery_model($programmeid) === 'unclassified') {
            return ['ok' => false, 'errors' => [['field' => 'duration', 'message' => 'Set a programme duration before creating an intake.']]];
        }
        if ($shortcourse) {
            if (!short_course_run_helper::table_exists()) {
                return ['ok' => false, 'errors' => [['field' => '', 'message' => 'Moodle short-course upgrade is required before saving this intake.']]];
            }
            if ($academicyearid > 0 || $semesterid > 0) {
                return ['ok' => false, 'errors' => [['field' => 'academic_year_id', 'message' => 'Short-course intakes do not use academic years or semester schedules.']]];
            }
            $programmefees = programme_fees_helper::get_programme_fees($programmeid);
            if ($shorttotalminor <= 0) {
                $shorttotalminor = (int)$programmefees['tuition'];
            }
            if ($shortdepositminor <= 0) {
                $shortdepositminor = $initialcourseminor > 0
                    ? $initialcourseminor
                    : (int)$programmefees['initialcourse'];
            }
            if ($shorttotalminor <= 0) {
                return ['ok' => false, 'errors' => [['field' => 'shortcoursetotalfeeamount', 'message' => 'Set a total short-course fee greater than zero.']]];
            }
            if ($shortdepositminor <= 0) {
                return ['ok' => false, 'errors' => [['field' => 'shortcoursedepositamount', 'message' => 'Set a required first deposit greater than zero for this short course.']]];
            }
            if ($shortdepositminor > $shorttotalminor) {
                return ['ok' => false, 'errors' => [['field' => 'shortcoursedepositamount', 'message' => 'Required deposit cannot exceed the total short-course fee.']]];
            }
            if ($id > 0) {
                $run = $DB->get_record('local_btiportal_short_course_run', ['programmecohortid' => $id], '*', IGNORE_MISSING);
                if (!$run && short_course_run_helper::has_checkout_history($id)) {
                    return ['ok' => false, 'errors' => [['field' => 'shortcoursetotalfeeamount', 'message' => 'This intake has historic payment attempts but no saved short-course bill. Finance must review it before changing the intake.']]];
                }
                if ($run && short_course_run_helper::has_checkout_history($id)
                        && ((int)$run->totalfeeamount !== $shorttotalminor
                            || (int)$run->depositamount !== $shortdepositminor
                            || strtoupper((string)$run->currency) !== programme_fees_helper::currency_for_programme($programmeid))) {
                    return ['ok' => false, 'errors' => [['field' => 'shortcoursetotalfeeamount', 'message' => 'This intake already has a payment attempt. Its billed amounts and currency are locked; create a new intake for changed fees.']]];
                }
            }
        }

        $existingforvalidation = null;
        if ($id > 0) {
            $existingforvalidation = $DB->get_record('local_btiportal_programme_cohort', [
                'id' => $id,
                'programmeid' => $programmeid,
            ]);
            if (!$existingforvalidation) {
                return ['ok' => false, 'errors' => [['field' => 'id', 'message' => 'Intake not found']]];
            }
            if (!array_key_exists('curriculumid', $input)) {
                if ($DB->get_manager()->field_exists('local_btiportal_programme_cohort', 'curriculumid')) {
                    $curriculumid = max(0, (int)($existingforvalidation->curriculumid ?? 0));
                }
            }
            if ($moodlecohortid <= 0 && (int)($existingforvalidation->moodlecohortid ?? 0) > 0) {
                $moodlecohortid = (int)$existingforvalidation->moodlecohortid;
            }
            if (!array_key_exists('sharedintakeid', $input)) {
                $sharedintakeid = (int)($existingforvalidation->sharedintakeid ?? 0);
            }
        }

        if ($sharedintakeid > 0 && !$DB->record_exists('local_btiportal_shared_intake', ['id' => $sharedintakeid])) {
            return ['ok' => false, 'errors' => [['field' => 'shared_intake_id', 'message' => 'Selected shared intake was not found.']]];
        }
        if ($id <= 0 && $sharedintakeid > 0) {
            $existingassociation = $DB->get_record('local_btiportal_programme_cohort', [
                'programmeid' => $programmeid,
                'sharedintakeid' => $sharedintakeid,
            ]);
            if ($existingassociation) {
                $cohortlink = self::ensure_moodle_cohort_linked((int)$existingassociation->id);
                $linkwarnings = $cohortlink['ok'] ? [] : [[
                    'field' => 'moodlecohortid',
                    'message' => 'Intake already existed, but its Moodle cohort could not be linked. Retry saving the intake.',
                ]];
                return [
                    'ok' => true,
                    'id' => (int)$existingassociation->id,
                    'moodlecohortid' => (int)($cohortlink['moodlecohortid'] ?? 0),
                    'alreadylinked' => true,
                    'warnings' => array_merge($linkwarnings, [[
                        'field' => 'shared_intake_id',
                        'message' => 'This shared intake is already linked to the selected programme; the existing intake was kept.',
                    ]]),
                ];
            }
        }

        $warnings = [];
        $skipplacementvalidation = $existingforvalidation
            && self::intake_placement_validation_unchanged(
                $existingforvalidation,
                $start,
                $end,
                $academicyearid,
                $semesterid,
                $curriculumid,
                $registrationminor,
                $initialcourseminor
            );
        if (!$skipplacementvalidation) {
            $placementresult = self::validate_intake_placement(
                $programmeid,
                $academicyearid,
                $semesterid,
                $curriculumid,
                $start,
                $end,
                $registrationminor,
                $initialcourseminor
            );
            if (!empty($placementresult['errors'])) {
                return ['ok' => false, 'errors' => $placementresult['errors']];
            }
            $warnings = $placementresult['warnings'] ?? [];
        }

        $now = time();

        if ($sharedintakeid <= 0) {
            $sharedintakeid = (int)$DB->insert_record('local_btiportal_shared_intake', (object)[
                'name' => $name,
                'startdate' => $start,
                'enddate' => $end,
                'status' => $status,
                'timecreated' => $now,
                'timemodified' => $now,
            ]);
        } else {
            // The calendar data belongs to the shared intake. Programme-specific fee,
            // curriculum, cohort and academic access settings remain on each association.
            $DB->update_record('local_btiportal_shared_intake', (object)[
                'id' => $sharedintakeid,
                'name' => $name,
                'startdate' => $start,
                'enddate' => $end,
                'status' => $status,
                'timemodified' => $now,
            ]);
            $DB->execute(
                'UPDATE {local_btiportal_programme_cohort}
                    SET name = :name, startdate = :startdate, enddate = :enddate,
                        status = :status, timemodified = :timemodified
                  WHERE sharedintakeid = :sharedid',
                ['name' => $name, 'startdate' => $start, 'enddate' => $end, 'status' => $status,
                    'timemodified' => $now, 'sharedid' => $sharedintakeid]
            );
        }

        $row = (object)[
            'programmeid' => $programmeid,
            'sharedintakeid' => $sharedintakeid,
            'moodlecohortid' => $moodlecohortid,
            'name' => $name,
            'startdate' => $start,
            'enddate' => $end,
            'status' => $status,
            'registrationfeeamount' => $registrationminor,
            'initialcoursefeeamount' => $initialcourseminor,
            'paymentarrangement' => trim((string)($input['paymentarrangement'] ?? '')),
            'deliverymode' => trim((string)($input['deliverymode'] ?? '')),
            'academicyearid' => $academicyearid,
            'semesterid' => $semesterid,
            'timemodified' => $now,
        ];
        if ($DB->get_manager()->field_exists('local_btiportal_programme_cohort', 'curriculumid')) {
            $row->curriculumid = $curriculumid;
        }

        if ($id > 0) {
            $row->id = $id;
            $DB->update_record('local_btiportal_programme_cohort', $row);
            if ($shortcourse) {
                $savedfees = short_course_run_helper::save_for_intake(
                    $id,
                    $shorttotalminor,
                    $shortdepositminor,
                    programme_fees_helper::currency_for_programme($programmeid),
                    $shortmastercourseid
                );
                if (empty($savedfees['ok'])) {
                    return ['ok' => false, 'errors' => $savedfees['errors'] ?? []];
                }
                // A new name or date applies to every programme sharing this intake, so refresh their course titles.
                foreach (array_keys($DB->get_records('local_btiportal_programme_cohort', ['sharedintakeid' => $sharedintakeid], '', 'id')) as $sharedid) {
                    short_course_run_helper::align_course_name((int)$sharedid);
                }
            }
            if ($academicyearid > 0 && $semesterid > 0) {
                intake_period_helper::sync_intake_default($id);
            }
            $cohortlink = self::ensure_moodle_cohort_linked($id);
            if (empty($cohortlink['ok'])) {
                $warnings[] = ['field' => 'moodlecohortid', 'message' => 'Intake saved, but its Moodle cohort could not be created. Retry saving the intake.'];
            }
            return [
                'ok' => true,
                'id' => $id,
                'moodlecohortid' => (int)($cohortlink['moodlecohortid'] ?? 0),
                'warnings' => $warnings,
            ];
        }

        $row->timecreated = $now;
        $lock = \core\lock\lock_config::get_lock_factory('local_btiportal_intake_cohort')->get_lock('programme_' . $programmeid, 30);
        if (!$lock) {
            return ['ok' => false, 'errors' => [['field' => 'name', 'message' => 'Another intake is being saved. Please retry.']]];
        }
        try {
            foreach (cohort_code_helper::next($programmeid, $start) as $field => $value) {
                $row->{$field} = $value;
            }
            $newid = (int)$DB->insert_record('local_btiportal_programme_cohort', $row);
            set_config('cohort_sequence_' . $programmeid, (int)$row->cohortsequence, 'local_btiportal');
        } finally {
            $lock->release();
        }
        if ($shortcourse) {
            $savedfees = short_course_run_helper::save_for_intake(
                $newid,
                $shorttotalminor,
                $shortdepositminor,
                programme_fees_helper::currency_for_programme($programmeid),
                $shortmastercourseid
            );
            if (empty($savedfees['ok'])) {
                return ['ok' => false, 'errors' => $savedfees['errors'] ?? []];
            }
        }
        if ($academicyearid > 0 && $semesterid > 0) {
            intake_period_helper::sync_intake_default($newid);
        }
        $cohortlink = self::ensure_moodle_cohort_linked($newid);
        if (empty($cohortlink['ok'])) {
            $warnings[] = ['field' => 'moodlecohortid', 'message' => 'Intake saved, but its Moodle cohort could not be created. Retry saving the intake.'];
        }
        return [
            'ok' => true,
            'id' => $newid,
            'moodlecohortid' => (int)($cohortlink['moodlecohortid'] ?? 0),
            'warnings' => $warnings,
        ];
    }

    public static function delete_intake(int $id, int $programmeid): bool {
        global $DB;
        if (!self::table_exists() || $id <= 0) {
            return false;
        }
        if (short_course_run_helper::is_short_programme($programmeid)
                && (short_course_run_helper::get_for_intake($id) !== null
                    || short_course_run_helper::has_checkout_history($id))) {
            // Keep the cloned Moodle course and billing history attached to its intake.
            return false;
        }
        return $DB->delete_records('local_btiportal_programme_cohort', ['id' => $id, 'programmeid' => $programmeid]);
    }

    private static function lookup_intake_moodle_cohort(int $cohortrowid): ?\stdClass {
        global $DB;
        $systemcontext = \context_system::instance();
        $idnumber = 'btiportal:intake:' . $cohortrowid;
        $row = $DB->get_record('cohort', [
            'contextid' => $systemcontext->id,
            'idnumber' => $idnumber,
        ]);
        return $row ?: null;
    }
    /**
     * @return array{errors:list<array{field:string,message:string}>,warnings:list<array{field:string,message:string}>}
     */
    private static function validate_intake_placement(
        int $programmeid,
        int $academicyearid,
        int $semesterid,
        int $curriculumid,
        int $startdate,
        int $enddate,
        int $registrationminor,
        int $initialcourseminor
    ): array {
        global $DB;

        $errors = [];
        $warnings = [];
        if ($startdate > 0 && $enddate > 0 && $startdate >= $enddate) {
            $errors[] = ['field' => 'enddate', 'message' => 'Intake end date must be after start date'];
        }

        if ($academicyearid > 0) {
            $year = academic_calendar_helper::get_year($academicyearid);
            if (!$year) {
                $errors[] = ['field' => 'academicyearid', 'message' => 'Academic year not found'];
            } else {
                $ye = (int)$year['enddate'];
                // An intake may open before the academic year begins.
                if ($startdate > 0 && $ye > 0 && $startdate > $ye) {
                    $errors[] = [
                        'field' => 'startdate',
                        'message' => 'Intake start date cannot be after the selected academic year ends',
                    ];
                }
                if ($enddate > 0 && $ye > 0 && $enddate > $ye) {
                    $warnings[] = [
                        'field' => 'enddate',
                        'message' => 'Intake end date extends past the selected academic year',
                    ];
                }
            }
        }

        if ($semesterid > 0) {
            $semester = academic_calendar_helper::get_semester($semesterid);
            if (!$semester) {
                $errors[] = ['field' => 'semesterid', 'message' => 'Institutional semester not found'];
            } else {
                if ($academicyearid > 0 && (int)$semester['academicyearid'] !== $academicyearid) {
                    $errors[] = [
                        'field' => 'semesterid',
                        'message' => 'Semester does not belong to the selected academic year',
                    ];
                } else {
                    $se = (int)$semester['enddate'];
                    // Intake registration may open before its semester starts.
                    if ($startdate > 0 && $se > 0 && $startdate > $se) {
                        $errors[] = [
                            'field' => 'startdate',
                            'message' => 'Intake start date cannot be after the selected institutional semester ends',
                        ];
                    }
                    if ($enddate > 0 && $se > 0 && $enddate > $se) {
                        $warnings[] = [
                            'field' => 'enddate',
                            'message' => 'Intake end date extends past the selected institutional semester',
                        ];
                    }
                }
            }
        }

        if ($curriculumid <= 0 && !short_course_run_helper::is_short_programme($programmeid)) {
            $hascurriculum = $DB->record_exists_select(
                'local_btiportal_curriculum',
                'programmeid = ? AND status = ?',
                [$programmeid, 'active']
            );
            if ($hascurriculum) {
                $errors[] = [
                    'field' => 'curriculumid',
                    'message' => 'Select a curriculum for this intake — the programme has an active curriculum',
                ];
            }
        }

        if ($registrationminor <= 0 && $initialcourseminor <= 0) {
            $progfees = programme_fees_helper::get_programme_fees($programmeid);
            if ((int)$progfees['registration'] <= 0 && (int)$progfees['initialcourse'] <= 0) {
                $errors[] = [
                    'field' => 'registrationfeeamount',
                    'message' => 'Registration and initial course fees are zero — set programme or intake fees (free intakes are allowed when programme defaults exist)',
                ];
            }
        }

        return ['errors' => $errors, 'warnings' => $warnings];
    }

    private static function intake_placement_validation_unchanged(
        \stdClass $existing,
        int $startdate,
        int $enddate,
        int $academicyearid,
        int $semesterid,
        int $curriculumid,
        int $registrationminor,
        int $initialcourseminor
    ): bool {
        global $DB;

        $existingcurriculum = 0;
        if ($DB->get_manager()->field_exists('local_btiportal_programme_cohort', 'curriculumid')) {
            $existingcurriculum = (int)($existing->curriculumid ?? 0);
        }
        return (int)$existing->startdate === $startdate
            && (int)$existing->enddate === $enddate
            && (int)$existing->academicyearid === $academicyearid
            && (int)$existing->semesterid === $semesterid
            && $existingcurriculum === $curriculumid
            && (int)$existing->registrationfeeamount === $registrationminor
            && (int)$existing->initialcoursefeeamount === $initialcourseminor;
    }

    private static function parse_date(string $ymd): int {
        $ymd = trim($ymd);
        if ($ymd === '') {
            return 0;
        }
        $dt = \DateTime::createFromFormat('Y-m-d', $ymd, new \DateTimeZone('UTC'));
        return ($dt && $dt->format('Y-m-d') === $ymd) ? (int)$dt->getTimestamp() : 0;
    }
}
