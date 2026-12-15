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

    /**
     * Registration fee payment summary for the student portal hero (admissions Paystack path).
     *
     * @return array{paid:bool,paid_at:?int,amount_paid:int,currency:string}
     */
    public static function get_registration_fee_summary_for_user(int $userid): array {
        global $DB;

        $summary = [
            'paid' => false,
            'paid_at' => null,
            'amount_paid' => 0,
            'currency' => 'KES',
        ];
        if ($userid <= 0) {
            return $summary;
        }

        $programmeid = fees_payment_helper::resolve_student_programme_id($userid);
        $app = self::get_for_user($userid, $programmeid);
        if (!$app) {
            $app = self::get_for_user($userid);
        }
        if (!$app || (int)$app->registrationpaid !== 1) {
            return $summary;
        }

        $summary['paid'] = true;
        $paidat = (int)$app->registrationpaidat;
        $summary['paid_at'] = $paidat > 0 ? $paidat : null;

        $amount = 0;
        $currency = 'KES';
        if (fees_payment_helper::attempts_table_exists()
            && admissions_payment_helper::attempt_has_admissions_fields()) {
            $params = [
                'userid' => $userid,
                'ft' => admissions_payment_helper::FEE_REGISTRATION,
                'status' => fees_payment_helper::STATUS_SUCCESS,
            ];
            $where = 'userid = :userid AND feetype = :ft AND status = :status';
            $ref = trim((string)($app->applicationreference ?? ''));
            if ($ref !== '') {
                $where .= ' AND applicationreference = :ref';
                $params['ref'] = $ref;
            }
            $rows = $DB->get_records_select(
                'local_btiportal_fees_payment_attempt',
                $where,
                $params,
                'timemodified DESC',
                'id, amount, currency',
                0,
                1
            );
            if ($rows) {
                $attempt = reset($rows);
                $amount = max(0, (int)$attempt->amount);
                $currency = strtoupper(trim((string)($attempt->currency ?: 'KES')));
            }
        }

        if ((int)$app->registrationpaid === 1 && $amount <= 0 && $programmeid > 0) {
            $cohortrowid = (int)($app->assignedcohortid ?? 0);
            if ($cohortrowid <= 0) {
                $cohortrowid = (int)($app->requestedcohortid ?? 0);
            }
            $resolved = programme_fees_helper::resolve_fee_amount(
                $programmeid,
                admissions_payment_helper::FEE_REGISTRATION,
                $cohortrowid
            );
            $amount = max(0, (int)$resolved['amount']);
            $currency = strtoupper(trim((string)($resolved['currency'] ?: 'KES')));
        }

        $summary['amount_paid'] = (int)$app->registrationpaid === 1 ? $amount : 0;
        $summary['currency'] = $currency !== '' ? $currency : 'KES';

        return $summary;
    }
}