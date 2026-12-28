<?php
namespace local_btiportal;

defined('MOODLE_INTERNAL') || die();

/**
 * Programme CRUD (plugin table only).
 *
 * departmentid stays optional (0 = unassigned) for Phase 2 rows, but any
 * non-zero value must reference an existing department.
 */
class programme_helper {
    /**
     * @return array{ok:bool,record?:array,errors?:list<array{field:string,message:string}>}
     */
    public static function create(array $input, int $userid = 0): array {
        global $DB;

        $code = trim((string)($input['code'] ?? ''));
        $name = trim((string)($input['name'] ?? ''));
        $description = (string)($input['description'] ?? '');
        $accreditation = trim((string)($input['accreditation'] ?? ''));
        $departmentid = (int)($input['departmentid'] ?? 0);
        $moodlecategoryid = (int)($input['moodlecategoryid'] ?? 0);
        $status = strtolower(trim((string)($input['status'] ?? 'active')));
        $awardtype = strtolower(trim((string)($input['awardtype'] ?? 'bachelor')));
        $duration = (float)($input['duration'] ?? 0);
        $durationunit = strtolower(trim((string)($input['durationunit'] ?? 'years')));

        $errors = [];
        if ($code === '') {
            $errors[] = ['field' => 'code', 'message' => 'Programme code is required'];
        }
        if ($name === '') {
            $errors[] = ['field' => 'name', 'message' => 'Programme name is required'];
        }
        if (!in_array($status, academic_constants::PROGRAMME_STATUSES, true)) {
            $errors[] = ['field' => 'status', 'message' => 'Invalid programme status'];
        }
        if (!in_array($awardtype, academic_constants::AWARD_TYPES, true)) {
            $errors[] = ['field' => 'awardtype', 'message' => 'Invalid award type'];
        }
        if (!in_array($durationunit, academic_constants::DURATION_UNITS, true)) {
            $errors[] = ['field' => 'durationunit', 'message' => 'Invalid duration unit'];
        }
        if ($duration < 0) {
            $errors[] = ['field' => 'duration', 'message' => 'Duration cannot be negative'];
        }
        if ($departmentid > 0 && !department_helper::exists($departmentid)) {
            $errors[] = ['field' => 'departmentid', 'message' => 'Department not found'];
        }
        if ($moodlecategoryid > 0 && !$DB->record_exists('course_categories', ['id' => $moodlecategoryid])) {
            $errors[] = ['field' => 'moodlecategoryid', 'message' => 'Moodle category does not exist'];
        }
        if ($code !== '' && $DB->record_exists('local_btiportal_programme', ['code' => $code])) {
            $errors[] = ['field' => 'code', 'message' => 'Programme code already exists'];
        }
        $hasaccreditationfield = $DB->get_manager()->field_exists('local_btiportal_programme', 'accreditation');
        if ($accreditation !== '' && !$hasaccreditationfield) {
            $errors[] = ['field' => 'accreditation', 'message' => 'Run the Moodle plugin upgrade before saving accreditation details.'];
        }
        if ($errors) {
            return ['ok' => false, 'errors' => $errors];
        }

        $containercourseid = 0;
        if ($moodlecategoryid <= 0) {
            try {
                $moodlecategoryid = moodle_catalogue_sync_helper::ensure_programme_category($code, $name);
                $createdid = moodle_catalogue_sync_helper::ensure_programme_course_container(
                    $moodlecategoryid,
                    $code,
                    $name,
                    $description
                );
                if ($createdid > 1 && !programme_container_helper::is_unit_moodle_course($createdid)) {
                    $containercourseid = $createdid;
                }
            } catch (\Throwable $e) {
                return [
                    'ok' => false,
                    'errors' => [[
                        'field' => 'moodlecategoryid',
                        'message' => 'Could not sync Moodle category/course: ' . $e->getMessage(),
                    ]],
                ];
            }
        }

        $now = time();
        $record = (object)[
            'code' => $code,
            'name' => $name,
            'description' => $description,
            'departmentid' => $departmentid,
            'moodlecategoryid' => $moodlecategoryid,
            'containercourseid' => $containercourseid,
            'status' => $status,
            'awardtype' => $awardtype,
            'duration' => $duration,
            'durationunit' => $durationunit,
            'timecreated' => $now,
            'timemodified' => $now,
            'usermodified' => $userid,
        ];
        if ($hasaccreditationfield) {
            $record->accreditation = $accreditation;
        }
        $id = $DB->insert_record('local_btiportal_programme', $record);

        return ['ok' => true, 'record' => self::get($id)];
    }

    /**
     * @return array{ok:bool,record?:array,errors?:list}
     */
    public static function update(int $id, array $input, int $userid = 0): array {
        global $DB;

        $row = $DB->get_record('local_btiportal_programme', ['id' => $id]);
        if (!$row) {
            return ['ok' => false, 'errors' => [['field' => 'id', 'message' => 'Programme not found']]];
        }

        $errors = [];
        if (array_key_exists('code', $input)) {
            $code = trim((string)$input['code']);
            if ($code === '') {
                $errors[] = ['field' => 'code', 'message' => 'Programme code is required'];
            } else {
                $other = $DB->get_record('local_btiportal_programme', ['code' => $code]);
                if ($other && (int)$other->id !== $id) {
                    $errors[] = ['field' => 'code', 'message' => 'Programme code already exists'];
                } else {
                    $row->code = $code;
                }
            }
        }
        if (array_key_exists('name', $input)) {
            $name = trim((string)$input['name']);
            if ($name === '') {
                $errors[] = ['field' => 'name', 'message' => 'Programme name is required'];
            } else {
                $row->name = $name;
            }
        }
        if (array_key_exists('description', $input)) {
            $row->description = (string)$input['description'];
        }
        if (array_key_exists('accreditation', $input)) {
            if (!$DB->get_manager()->field_exists('local_btiportal_programme', 'accreditation')) {
                if (trim((string)$input['accreditation']) !== '') {
                    $errors[] = ['field' => 'accreditation', 'message' => 'Run the Moodle plugin upgrade before saving accreditation details.'];
                }
            } else {
                $row->accreditation = trim((string)$input['accreditation']);
            }
        }
        if (array_key_exists('departmentid', $input)) {
            $departmentid = (int)$input['departmentid'];
            if ($departmentid > 0 && !department_helper::exists($departmentid)) {
                $errors[] = ['field' => 'departmentid', 'message' => 'Department not found'];
            } else {
                $row->departmentid = $departmentid;
            }
        }
        if (array_key_exists('awardtype', $input)) {
            $awardtype = strtolower(trim((string)$input['awardtype']));
            if (!in_array($awardtype, academic_constants::AWARD_TYPES, true)) {
                $errors[] = ['field' => 'awardtype', 'message' => 'Invalid award type'];
            } else {
                $row->awardtype = $awardtype;
            }
        }
        if (array_key_exists('duration', $input)) {
            $duration = (float)$input['duration'];
            if ($duration < 0) {
                $errors[] = ['field' => 'duration', 'message' => 'Duration cannot be negative'];
            } else {
                $row->duration = $duration;
            }
        }
        if (array_key_exists('durationunit', $input)) {
            $durationunit = strtolower(trim((string)$input['durationunit']));
            if (!in_array($durationunit, academic_constants::DURATION_UNITS, true)) {
                $errors[] = ['field' => 'durationunit', 'message' => 'Invalid duration unit'];
            } else {
                $row->durationunit = $durationunit;
            }
        }
        $oldmodel = self::delivery_model($id);
        $newmodel = self::delivery_model_for_duration(
            (float)($row->duration ?? 0),
            (string)($row->durationunit ?? 'years')
        );
        if ($oldmodel !== 'unclassified' && $newmodel !== $oldmodel
                && $DB->record_exists('local_btiportal_programme_cohort', ['programmeid' => $id])) {
            $errors[] = [
                'field' => 'duration',
                'message' => 'Delivery type cannot change between short course and semester-based after intakes exist. Create a new programme for the other delivery type.',
            ];
        }
        if (array_key_exists('moodlecategoryid', $input)) {
            $cat = (int)$input['moodlecategoryid'];
            if ($cat > 0 && !$DB->record_exists('course_categories', ['id' => $cat])) {
                $errors[] = ['field' => 'moodlecategoryid', 'message' => 'Moodle category does not exist'];
            } else {
                $row->moodlecategoryid = $cat;
            }
        }
        if (array_key_exists('status', $input)) {
            $status = strtolower(trim((string)$input['status']));
            if (!in_array($status, academic_constants::PROGRAMME_STATUSES, true)) {
                $errors[] = ['field' => 'status', 'message' => 'Invalid programme status'];
            } else {
                $row->status = $status;
            }
        }
        if ($errors) {
            return ['ok' => false, 'errors' => $errors];
        }

        $row->timemodified = time();
        $row->usermodified = $userid;
        $DB->update_record('local_btiportal_programme', $row);
        return ['ok' => true, 'record' => self::format($row)];
    }

    /**
     * Hard-delete a programme (Course). Blocked while curricula remain.
     *
     * @return array{ok:bool,record?:array,errors?:list}
     */
    public static function delete(int $id): array {
        global $DB;

        $row = $DB->get_record('local_btiportal_programme', ['id' => $id]);
        if (!$row) {
            return ['ok' => false, 'errors' => [['field' => 'id', 'message' => 'Course not found']]];
        }
        if ($DB->record_exists('local_btiportal_curriculum', ['programmeid' => $id])) {
            return [
                'ok' => false,
                'errors' => [[
                    'field' => 'id',
                    'message' => 'Cannot delete a course that still has curriculum versions. Delete those curricula first.',
                ]],
            ];
        }
        if ($DB->record_exists('local_btiportal_course_unit', ['programmeid' => $id])) {
            return [
                'ok' => false,
                'errors' => [[
                    'field' => 'id',
                    'message' => 'Cannot delete a course that still has course units. Remove those units first.',
                ]],
            ];
        }
        if ($DB->get_manager()->table_exists('local_btiportal_student_profile')
            && $DB->record_exists_sql(
                // Profiles outlive deleted Moodle accounts, so only live accounts may block the delete.
                "SELECT 1
                   FROM {local_btiportal_student_profile} sp
                   JOIN {user} u ON u.id = sp.userid AND u.deleted = 0
                  WHERE sp.programmeid = ?",
                [$id]
            )) {
            return [
                'ok' => false,
                'errors' => [[
                    'field' => 'id',
                    'message' => 'Cannot delete a course that still has students linked to it. Move or withdraw those students first.',
                ]],
            ];
        }

        $formatted = self::format($row);
        $DB->delete_records('local_btiportal_programme', ['id' => $id]);
        return ['ok' => true, 'record' => $formatted];
    }

    public static function get(int $id): ?array {
        global $DB;
        $row = $DB->get_record('local_btiportal_programme', ['id' => $id]);
        return $row ? self::format($row) : null;
    }

    /**
     * @return list<array>
     */
    public static function list(?string $status = null, ?int $departmentid = null): array {
        global $DB;
        $params = [];
        $where = '1=1';
        if ($status !== null && $status !== '') {
            $where .= ' AND status = :status';
            $params['status'] = strtolower($status);
        }
        if ($departmentid !== null && $departmentid > 0) {
            $where .= ' AND departmentid = :departmentid';
            $params['departmentid'] = $departmentid;
        }
        $rows = $DB->get_records_select(
            'local_btiportal_programme',
            $where,
            $params,
            'name ASC',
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

    /**
     * Nominal programme length in years (approximate for months/semesters/weeks).
     */
    public static function duration_in_years(float $duration, string $durationunit): float {
        if ($duration <= 0) {
            return 0.0;
        }
        $unit = strtolower(trim($durationunit !== '' ? $durationunit : 'years'));
        switch ($unit) {
            case 'years':
                return (float)$duration;
            case 'semesters':
                return (float)$duration / 2.0;
            case 'months':
                return (float)$duration / 12.0;
            case 'weeks':
                return (float)$duration / 52.0;
            default:
                return (float)$duration;
        }
    }

    /** Classify a duration consistently: under one year is a short course. */
    public static function delivery_model_for_duration(float $duration, string $durationunit): string {
        $years = self::duration_in_years($duration, $durationunit);
        if ($years <= 0) {
            return 'unclassified';
        }
        return $years < 1.0 ? 'short_course' : 'semester_based';
    }

    /** Delivery type is derived from duration; missing duration requires admin review. */
    public static function delivery_model(int $programmeid): string {
        global $DB;
        if ($programmeid <= 0) {
            return 'unclassified';
        }
        $row = $DB->get_record('local_btiportal_programme', ['id' => $programmeid], 'duration, durationunit', IGNORE_MISSING);
        if (!$row) {
            return 'unclassified';
        }
        return self::delivery_model_for_duration(
            (float)($row->duration ?? 0),
            (string)($row->durationunit ?? 'years')
        );
    }

    /**
     * Programmes shorter than one year: semester tuition checkout uses full catalogue tuition once.
     */
    public static function requires_full_programme_tuition_upfront(int $programmeid): bool {
        global $DB;
        if ($programmeid <= 0) {
            return false;
        }
        $row = $DB->get_record('local_btiportal_programme', ['id' => $programmeid], 'duration, durationunit', IGNORE_MISSING);
        if (!$row) {
            return false;
        }
        $years = self::duration_in_years((float)($row->duration ?? 0), (string)($row->durationunit ?? 'years'));
        return $years > 0 && $years < 1.0;
    }

    /** Human label for website catalogue, e.g. "4 years". */
    public static function format_duration_text(float $duration, string $durationunit): string {
        if ($duration <= 0) {
            return '';
        }
        $unit = strtolower(trim($durationunit !== '' ? $durationunit : 'years'));
        $singular = [
            'years' => 'year',
            'semesters' => 'semester',
            'months' => 'month',
            'weeks' => 'week',
        ];
        $iswhole = abs($duration - round($duration)) < 0.001;
        $displaynum = $iswhole ? (string)(int)round($duration) : rtrim(rtrim(number_format($duration, 1, '.', ''), '0'), '.');
        $n = (float)$displaynum;
        if ($n === 1.0 && isset($singular[$unit])) {
            return '1 ' . $singular[$unit];
        }
        return $displaynum . ' ' . $unit;
    }

    public static function format(\stdClass $row): array {
        return [
            'id' => (int)$row->id,
            'code' => (string)$row->code,
            'name' => (string)$row->name,
            'description' => (string)($row->description ?? ''),
            'accreditation' => (string)($row->accreditation ?? ''),
            'departmentid' => (int)$row->departmentid,
            'moodlecategoryid' => (int)$row->moodlecategoryid,
            'containercourseid' => (int)($row->containercourseid ?? 0),
            'status' => (string)$row->status,
            'awardtype' => (string)($row->awardtype ?? 'bachelor'),
            'duration' => (float)($row->duration ?? 0),
            'durationunit' => (string)($row->durationunit ?? 'years'),
            'imageurl' => (string)($row->imageurl ?? ''),
            'timecreated' => (int)$row->timecreated,
            'timemodified' => (int)$row->timemodified,
            'usermodified' => (int)($row->usermodified ?? 0),
        ];
    }

    public static function programme_structure_keys(): array {
        return [
            'id' => new \core_external\external_value(PARAM_INT, 'id'),
            'code' => new \core_external\external_value(PARAM_TEXT, 'code'),
            'name' => new \core_external\external_value(PARAM_TEXT, 'name'),
            'description' => new \core_external\external_value(PARAM_RAW, 'description'),
            'accreditation' => new \core_external\external_value(PARAM_RAW, 'Accreditation body/details', VALUE_DEFAULT, ''),
            'departmentid' => new \core_external\external_value(PARAM_INT, 'owning department (0 = unassigned)'),
            'moodlecategoryid' => new \core_external\external_value(PARAM_INT, 'optional moodle category'),
            'containercourseid' => new \core_external\external_value(PARAM_INT, 'Moodle container course id', VALUE_OPTIONAL),
            'status' => new \core_external\external_value(PARAM_ALPHANUMEXT, 'status'),
            'awardtype' => new \core_external\external_value(PARAM_ALPHANUMEXT, 'awardtype'),
            'duration' => new \core_external\external_value(PARAM_FLOAT, 'duration'),
            'durationunit' => new \core_external\external_value(PARAM_ALPHANUMEXT, 'durationunit'),
            'imageurl' => new \core_external\external_value(PARAM_TEXT, 'imageurl', VALUE_OPTIONAL),
            'timecreated' => new \core_external\external_value(PARAM_INT, 'timecreated'),
            'timemodified' => new \core_external\external_value(PARAM_INT, 'timemodified'),
            'usermodified' => new \core_external\external_value(PARAM_INT, 'usermodified'),
        ];
    }
}
