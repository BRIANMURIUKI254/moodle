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
        'closed', 'completed', 'archived', 'inactive', 'hidden', 'full', 'cancelled', 'draft',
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
            $cohortname = trim($proglabel . ' - ' . trim((string)$intake['name']));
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
            $where .= " AND status = :open";
            $params['open'] = self::STATUS_OPEN;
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
        return strtolower((string)$row['status']) === self::STATUS_OPEN;
    }

    public static function format(\stdClass $row): array {
        return [
            'id' => (int)$row->id,
            'programmeid' => (int)$row->programmeid,
            'moodlecohortid' => (int)$row->moodlecohortid,
            'name' => (string)$row->name,
            'startdate' => (int)$row->startdate,
            'enddate' => (int)$row->enddate,
            'status' => (string)$row->status,
            'registrationfeeamount' => (int)$row->registrationfeeamount,
            'initialcoursefeeamount' => (int)$row->initialcoursefeeamount,
            'paymentarrangement' => (string)($row->paymentarrangement ?? ''),
            'deliverymode' => (string)($row->deliverymode ?? ''),
            'academicyearid' => (int)$row->academicyearid,
            'semesterid' => (int)$row->semesterid,
            'curriculumid' => (int)($row->curriculumid ?? 0),
        ];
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
            'name' => (string)$row['name'],
            'startDate' => self::date_iso((int)$row['startdate']),
            'endDate' => self::date_iso((int)$row['enddate']),
            'status' => (string)$row['status'],
            'registrationFee' => programme_fees_helper::format_display_amount($regminor, $currency),
            'initialCourseFee' => programme_fees_helper::format_display_amount($courseminor, $currency),
            'registrationFeeMinor' => $regminor,
            'initialCourseFeeMinor' => $courseminor,
            'paymentArrangement' => $paymentarrangement,
            'deliveryMode' => trim((string)($row['deliverymode'] ?? '')),
        ];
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
        $moodlecohortid = max(0, (int)($input['moodlecohortid'] ?? 0));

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

        $row = (object)[
            'programmeid' => $programmeid,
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
            if ($academicyearid > 0 && $semesterid > 0) {
                intake_period_helper::sync_intake_default($id);
            }
            return ['ok' => true, 'id' => $id, 'warnings' => $warnings];
        }

        $row->timecreated = $now;
        $newid = (int)$DB->insert_record('local_btiportal_programme_cohort', $row);
        if ($academicyearid > 0 && $semesterid > 0) {
            intake_period_helper::sync_intake_default($newid);
        }
        return ['ok' => true, 'id' => $newid, 'warnings' => $warnings];
    }

    public static function delete_intake(int $id, int $programmeid): bool {
        global $DB;
        if (!self::table_exists() || $id <= 0) {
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

        if ($curriculumid <= 0) {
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
