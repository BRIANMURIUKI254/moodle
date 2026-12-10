<?php
namespace local_btiportal;

defined('MOODLE_INTERNAL') || die();

/**
 * Website application records tied to Moodle users (pre/full admission payments).
 */
class admissions_application_helper {
    public static function table_exists(): bool {
        global $DB;
        return $DB->get_manager()->table_exists('local_btiportal_admissions_application');
    }

    public static function upsert_for_user(
        int $userid,
        string $applicationreference,
        int $programmeid,
        int $requestedcohortid = 0
    ): array {
        global $DB;
        if (!self::table_exists() || $userid <= 0) {
            return ['ok' => false, 'errors' => [['field' => '', 'message' => 'Admissions application storage not available']]];
        }
        $ref = trim($applicationreference);
        if ($ref === '') {
            return ['ok' => false, 'errors' => [['field' => 'application_reference', 'message' => 'Application reference is required']]];
        }
        if ($programmeid <= 0) {
            return ['ok' => false, 'errors' => [['field' => 'programmeid', 'message' => 'Invalid programme']]];
        }

        $now = time();
        $existing = $DB->get_record('local_btiportal_admissions_application', ['applicationreference' => $ref]);
        if ($existing && (int)$existing->userid !== $userid) {
            return ['ok' => false, 'errors' => [['field' => 'application_reference', 'message' => 'Reference already used by another user']]];
        }

        if ($existing) {
            $existing->programmeid = $programmeid;
            if ($requestedcohortid > 0) {
                $existing->requestedcohortid = $requestedcohortid;
            }
            $existing->timemodified = $now;
            $DB->update_record('local_btiportal_admissions_application', $existing);
            return ['ok' => true, 'id' => (int)$existing->id, 'record' => $existing];
        }

        $row = (object)[
            'userid' => $userid,
            'applicationreference' => $ref,
            'programmeid' => $programmeid,
            'requestedcohortid' => max(0, $requestedcohortid),
            'assignedcohortid' => 0,
            'registrationpaid' => 0,
            'coursepaid' => 0,
            'registrationpaidat' => 0,
            'coursepaidat' => 0,
            'timecreated' => $now,
            'timemodified' => $now,
        ];
        $id = $DB->insert_record('local_btiportal_admissions_application', $row);
        $row->id = $id;
        return ['ok' => true, 'id' => (int)$id, 'record' => $row];
    }

    public static function get_by_reference(string $reference): ?\stdClass {
        global $DB;
        if (!self::table_exists()) {
            return null;
        }
        $ref = trim($reference);
        if ($ref === '') {
            return null;
        }
        return $DB->get_record('local_btiportal_admissions_application', ['applicationreference' => $ref]) ?: null;
    }

    public static function get_for_user(int $userid, int $programmeid = 0): ?\stdClass {
        global $DB;
        if (!self::table_exists() || $userid <= 0) {
            return null;
        }
        $params = ['userid' => $userid];
        $where = 'userid = :userid';
        if ($programmeid > 0) {
            $where .= ' AND programmeid = :programmeid';
            $params['programmeid'] = $programmeid;
        }
        $rows = $DB->get_records_select(
            'local_btiportal_admissions_application',
            $where,
            $params,
            'timemodified DESC',
            '*',
            0,
            1
        );
        return $rows ? reset($rows) : null;
    }

    public static function mark_registration_paid(string $reference): array {
        global $DB;
        $app = self::get_by_reference($reference);
        if (!$app) {
            return ['ok' => false, 'newly_paid' => false];
        }
        $already = (int)$app->registrationpaid === 1;
        if (!$already) {
            $app->registrationpaid = 1;
            $app->registrationpaidat = time();
            $app->timemodified = time();
            $DB->update_record('local_btiportal_admissions_application', $app);
        }
        return ['ok' => true, 'newly_paid' => !$already, 'application' => $app];
    }

    public static function mark_course_paid(string $reference): array {
        global $DB;
        $app = self::get_by_reference($reference);
        if (!$app) {
            return ['ok' => false, 'newly_paid' => false];
        }
        $already = (int)$app->coursepaid === 1;
        if (!$already) {
            $app->coursepaid = 1;
            $app->coursepaidat = time();
            $app->timemodified = time();
            $DB->update_record('local_btiportal_admissions_application', $app);
        }
        return ['ok' => true, 'newly_paid' => !$already, 'application' => $app];
    }

    public static function set_assigned_cohort(string $reference, int $cohortrowid): void {
        global $DB;
        $app = self::get_by_reference($reference);
        if (!$app) {
            return;
        }
        $app->assignedcohortid = $cohortrowid;
        $app->timemodified = time();
        $DB->update_record('local_btiportal_admissions_application', $app);
    }

    public static function intake_access_finalized(string $reference): bool {
        $app = self::get_by_reference($reference);
        if (!$app) {
            return false;
        }
        return (int)($app->intakefinalizedat ?? 0) > 0;
    }

    /** @return array{ok:bool,newly_finalized?:bool,application?:\stdClass} */
    public static function mark_intake_finalized(string $reference, int $intakeid): array {
        global $DB;
        $app = self::get_by_reference($reference);
        if (!$app) {
            return ['ok' => false];
        }
        $already = (int)($app->intakefinalizedat ?? 0) > 0;
        $now = time();
        if (!$already) {
            $app->assignedcohortid = $intakeid;
            $app->intakefinalizedat = $now;
            $app->timemodified = $now;
            $DB->update_record('local_btiportal_admissions_application', $app);
        }
        return ['ok' => true, 'newly_finalized' => !$already, 'application' => $app];
    }
}