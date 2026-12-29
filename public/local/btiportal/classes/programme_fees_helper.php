<?php
namespace local_btiportal;

defined('MOODLE_INTERNAL') || die();

/**
 * Programme-level fee fields for admissions website + checkout resolution.
 */
class programme_fees_helper {
    public static function currency_for_programme(int $programmeid): string {
        global $DB;
        if ($programmeid <= 0) {
            return 'KES';
        }
        $row = $DB->get_record('local_btiportal_programme', ['id' => $programmeid], 'tuitionfeecurrency', IGNORE_MISSING);
        $c = strtoupper(trim((string)($row->tuitionfeecurrency ?? 'KES')));
        return $c !== '' ? $c : 'KES';
    }

    /** @return array{tuition:int,registration:int,initialcourse:int,paymentarrangement:string,currency:string} */
    public static function get_programme_fees(int $programmeid): array {
        global $DB;
        $defaults = [
            'tuition' => 0,
            'registration' => 0,
            'initialcourse' => 0,
            'paymentarrangement' => '',
            'currency' => 'KES',
        ];
        if ($programmeid <= 0) {
            return $defaults;
        }
        $fields = 'tuitionfeeamount, tuitionfeecurrency, registrationfeeamount, initialcoursefeeamount, paymentarrangement';
        $row = $DB->get_record('local_btiportal_programme', ['id' => $programmeid], $fields, IGNORE_MISSING);
        if (!$row) {
            return $defaults;
        }
        $currency = strtoupper(trim((string)($row->tuitionfeecurrency ?: 'KES')));
        $initial = (int)($row->initialcoursefeeamount ?? 0);
        if ($initial <= 0) {
            $initial = self::fallback_initial_course_amount($programmeid);
        }
        return [
            'tuition' => max(0, (int)$row->tuitionfeeamount),
            'registration' => max(0, (int)($row->registrationfeeamount ?? 0)),
            'initialcourse' => max(0, $initial),
            'paymentarrangement' => trim((string)($row->paymentarrangement ?? '')),
            'currency' => $currency !== '' ? $currency : 'KES',
        ];
    }

    private static function fallback_initial_course_amount(int $programmeid): int {
        $periods = semester_fees_helper::list_published_periods_for_programme($programmeid);
        if (!$periods) {
            return 0;
        }
        return (int)($periods[0]['amount'] ?? 0);
    }

    public static function resolve_fee_amount(
        int $programmeid,
        string $feetype,
        int $cohortrowid = 0
    ): array {
        $base = self::get_programme_fees($programmeid);
        $amount = 0;
        $paymentarrangement = $base['paymentarrangement'];

        if ($feetype === admissions_payment_helper::FEE_REGISTRATION) {
            $amount = $base['registration'];
        } else if ($feetype === admissions_payment_helper::FEE_COURSE) {
            $amount = $base['initialcourse'];
        } else {
            return ['amount' => 0, 'currency' => $base['currency'], 'paymentarrangement' => $paymentarrangement];
        }

        if ($cohortrowid > 0) {
            $cohort = programme_cohort_helper::get($cohortrowid);
            if ($cohort && (int)$cohort['programmeid'] === $programmeid) {
                if ($feetype === admissions_payment_helper::FEE_REGISTRATION && (int)$cohort['registrationfeeamount'] > 0) {
                    $amount = (int)$cohort['registrationfeeamount'];
                }
                if ($feetype === admissions_payment_helper::FEE_COURSE && (int)$cohort['initialcoursefeeamount'] > 0) {
                    $amount = (int)$cohort['initialcoursefeeamount'];
                }
                if (trim((string)$cohort['paymentarrangement']) !== '') {
                    $paymentarrangement = trim((string)$cohort['paymentarrangement']);
                }
            }
        }

        return [
            'amount' => max(0, $amount),
            'currency' => $base['currency'],
            'paymentarrangement' => $paymentarrangement,
        ];
    }

    public static function normalize_currency_code(string $currency): string {
        $c = strtoupper(trim($currency));
        return preg_match('/^[A-Z]{3}$/', $c) ? $c : '';
    }

    public static function save_programme_admissions_fees(
        int $programmeid,
        int $registrationminor,
        int $initialcourseminor,
        string $paymentarrangement,
        string $currency = '',
        int $tuitionminor = -1
    ): bool {
        global $DB;
        if ($programmeid <= 0 || !$DB->record_exists('local_btiportal_programme', ['id' => $programmeid])) {
            return false;
        }
        $row = $DB->get_record('local_btiportal_programme', ['id' => $programmeid], '*', MUST_EXIST);
        $row->registrationfeeamount = max(0, $registrationminor);
        $row->initialcoursefeeamount = max(0, $initialcourseminor);
        $row->paymentarrangement = trim($paymentarrangement);
        $normalized = self::normalize_currency_code($currency);
        if ($normalized !== '') {
            $row->tuitionfeecurrency = $normalized;
        }
        if ($tuitionminor >= 0) {
            $row->tuitionfeeamount = max(0, $tuitionminor);
        }
        $row->timemodified = time();
        return $DB->update_record('local_btiportal_programme', $row);
    }

    /** Parse major currency amount (e.g. 2000 or 2000.50) to Paystack minor units. */
    public static function major_to_minor(string $major): int {
        $major = trim(str_replace(',', '', $major));
        if ($major === '') {
            return 0;
        }
        if (!is_numeric($major)) {
            return 0;
        }
        return (int) round((float)$major * 100);
    }

    public static function minor_to_major_field(int $minorunits): string {
        if ($minorunits <= 0) {
            return '';
        }
        $major = $minorunits / 100;
        return ($minorunits % 100 === 0) ? (string)(int)$major : number_format($major, 2, '.', '');
    }

    public static function format_display_amount(int $minorunits, string $currency): string {
        if ($minorunits <= 0) {
            return '';
        }
        $major = $minorunits / 100;
        $symbol = strtoupper($currency) === 'KES' ? 'KES ' : ($currency . ' ');
        return $symbol . number_format($major, ($minorunits % 100 === 0 ? 0 : 2));
    }

    /** Plain text for the public website; line breaks are kept. */
    private static function plain_text(string $html): string {
        $text = preg_replace('#<br\s*/?>|</p>|</li>#i', "\n", $html);
        return trim(html_entity_decode(strip_tags($text), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
    }

    /**
     * Names of the active units in the programme's active curriculum, in teaching order.
     *
     * @return list<string>
     */
    private static function website_unit_names(int $programmeid): array {
        global $DB;
        $curricula = $DB->get_records('local_btiportal_curriculum',
            ['programmeid' => $programmeid, 'status' => 'active'], 'id DESC', 'id', 0, 1);
        if (!$curricula) {
            return [];
        }
        $units = $DB->get_records_sql(
            "SELECT a.id, cu.name
               FROM {local_btiportal_curriculum_unit} a
               JOIN {local_btiportal_course_unit} cu ON cu.id = a.courseunitid
              WHERE a.curriculumid = :curriculumid AND cu.status = :status
           ORDER BY a.yearofstudy ASC, a.semestersequence ASC, a.sortorder ASC, a.id ASC",
            ['curriculumid' => (int)reset($curricula)->id, 'status' => 'active']
        );
        return array_values(array_map(static fn($unit): string => self::plain_text((string)$unit->name), $units));
    }

    /** @return array Website programme fee block */
    public static function format_for_website(int $programmeid, string $code, string $name, string $status): array {
        global $DB;
        $fees = self::get_programme_fees($programmeid);
        $currency = $fees['currency'];
        $duration = 0.0;
        $durationunit = 'years';
        $accreditation = '';
        $awardtype = '';
        $description = '';
        if ($programmeid > 0) {
            $prow = $DB->get_record(
                'local_btiportal_programme',
                ['id' => $programmeid],
                'duration, durationunit, accreditation, awardtype, description',
                IGNORE_MISSING
            );
            if ($prow) {
                $accreditation = trim((string)($prow->accreditation ?? ''));
                $awardtype = trim((string)($prow->awardtype ?? ''));
                $description = self::plain_text((string)($prow->description ?? ''));
                $duration = (float)($prow->duration ?? 0);
                $durationunit = strtolower(trim((string)($prow->durationunit ?? 'years')));
                if ($durationunit === '') {
                    $durationunit = 'years';
                }
            }
        }
        $durationtext = programme_helper::format_duration_text($duration, $durationunit);
        $cohorts = programme_cohort_helper::list_for_programme($programmeid, false);
        $cohortpayload = [];
        foreach ($cohorts as $c) {
            $cohortpayload[] = programme_cohort_helper::format_for_website(
                $c,
                $currency,
                (int)$fees['registration'],
                (int)$fees['initialcourse'],
                $fees['paymentarrangement']
            );
        }
        return [
            'id' => $programmeid,
            'code' => $code,
            'name' => $name,
            'status' => $status,
            'accreditation' => $accreditation,
            'awardtype' => $awardtype,
            'description' => $description,
            'units' => self::website_unit_names($programmeid),
            'coverurl' => image_helper::public_programme_cover_url($programmeid),
            'currency' => $currency,
            'feeAmount' => self::format_display_amount($fees['tuition'], $currency),
            'registrationFee' => self::format_display_amount($fees['registration'], $currency),
            'initialCourseFee' => self::format_display_amount($fees['initialcourse'], $currency),
            'tuitionFeeMinor' => (int)$fees['tuition'],
            'registrationFeeMinor' => (int)$fees['registration'],
            'initialCourseFeeMinor' => (int)$fees['initialcourse'],
            'paymentArrangement' => $fees['paymentarrangement'],
            'duration' => $duration,
            'durationunit' => $durationunit,
            'durationText' => $durationtext,
            'deliveryModel' => programme_helper::delivery_model($programmeid),
            'shortCourseTotalFeeMinor' => (int)$fees['tuition'],
            'shortCourseDepositMinor' => (int)$fees['initialcourse'],
            'cohorts' => $cohortpayload,
        ];
    }
}
