<?php
namespace local_btiportal;

defined('MOODLE_INTERNAL') || die();

/** Stable programme intake identifiers. Numbers run consecutively within a programme. */
class cohort_code_helper {
    public static function make(string $programme, int $programmeid, int $startdate, int $sequence): string {
        $prefix = trim(preg_replace('/[^A-Z0-9]+/', '-', strtoupper($programme)), '-');
        $prefix = $prefix !== '' ? substr($prefix, 0, 40) : 'P' . $programmeid;
        $year = $startdate > 0 ? gmdate('Y', $startdate) : 'UNDATED';
        return $prefix . '-' . $year . '-' . str_pad((string)$sequence, 2, '0', STR_PAD_LEFT);
    }

    /** Call while holding the programme intake lock. */
    public static function next(int $programmeid, int $startdate): array {
        global $DB;
        $programme = $DB->get_record('local_btiportal_programme', ['id' => $programmeid], 'id,code', MUST_EXIST);
        $max = (int)$DB->get_field_sql(
            'SELECT MAX(cohortsequence) FROM {local_btiportal_programme_cohort} WHERE programmeid = ?',
            [$programmeid]
        );
        $last = (int)get_config('local_btiportal', 'cohort_sequence_' . $programmeid);
        $sequence = max($max, $last) + 1;
        return ['cohortsequence' => $sequence,
            'cohortcode' => self::make((string)$programme->code, $programmeid, $startdate, $sequence)];
    }
}
