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
        $now = time();

        $row = (object)[
            'programmeid' => $programmeid,
            'moodlecohortid' => max(0, (int)($input['moodlecohortid'] ?? 0)),
            'name' => $name,
            'startdate' => $start,
            'enddate' => $end,
            'status' => $status,
            'registrationfeeamount' => max(0, (int)($input['registrationfeeamount'] ?? 0)),
            'initialcoursefeeamount' => max(0, (int)($input['initialcoursefeeamount'] ?? 0)),
            'paymentarrangement' => trim((string)($input['paymentarrangement'] ?? '')),
            'deliverymode' => trim((string)($input['deliverymode'] ?? '')),
            'academicyearid' => max(0, (int)($input['academicyearid'] ?? 0)),
            'semesterid' => max(0, (int)($input['semesterid'] ?? 0)),
            'timemodified' => $now,
        ];
        if ($DB->get_manager()->field_exists('local_btiportal_programme_cohort', 'curriculumid')) {
            $row->curriculumid = max(0, (int)($input['curriculumid'] ?? 0));
        }

        if ($id > 0) {
            $existing = $DB->get_record('local_btiportal_programme_cohort', ['id' => $id, 'programmeid' => $programmeid]);
            if (!$existing) {
                return ['ok' => false, 'errors' => [['field' => 'id', 'message' => 'Intake not found']]];
            }
            $row->id = $id;
            $DB->update_record('local_btiportal_programme_cohort', $row);
            return ['ok' => true, 'id' => $id];
        }

        $row->timecreated = $now;
        $newid = (int)$DB->insert_record('local_btiportal_programme_cohort', $row);
        return ['ok' => true, 'id' => $newid];
    }

    public static function delete_intake(int $id, int $programmeid): bool {
        global $DB;
        if (!self::table_exists() || $id <= 0) {
            return false;
        }
        return $DB->delete_records('local_btiportal_programme_cohort', ['id' => $id, 'programmeid' => $programmeid]);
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