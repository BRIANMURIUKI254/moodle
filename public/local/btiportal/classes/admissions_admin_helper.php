<?php
namespace local_btiportal;

defined('MOODLE_INTERNAL') || die();

/**
 * Portal admin API for admissions programme fees + intakes (website catalogue).
 */
class admissions_admin_helper {
    /** @return array{ok:bool,programme?:array,intakes?:list,moodlecohorts?:list,errors?:list} */
    public static function get_programme_setup(int $programmeid): array {
        global $DB;

        if ($programmeid <= 0 || !$DB->record_exists('local_btiportal_programme', ['id' => $programmeid])) {
            return ['ok' => false, 'errors' => [['field' => 'programmeid', 'message' => 'Programme not found']]];
        }

        $row = $DB->get_record(
            'local_btiportal_programme',
            ['id' => $programmeid],
            'id,code,name,status,duration,durationunit',
            MUST_EXIST
        );
        $fees = programme_fees_helper::get_programme_fees($programmeid);
        $duration = (float)($row->duration ?? 0);
        $durationunit = strtolower(trim((string)($row->durationunit ?? 'years')));
        if ($durationunit === '') {
            $durationunit = 'years';
        }
        $intakes = programme_cohort_helper::list_for_programme($programmeid, false);
        $payload = [];
        foreach ($intakes as $in) {
            $payload[] = self::format_intake_row($in, $fees['currency']);
        }

        $cohorts = [];
        if ($DB->get_manager()->table_exists('cohort')) {
            $records = $DB->get_records('cohort', null, 'name ASC', 'id,name', 0, 500);
            foreach ($records as $c) {
                $cohorts[] = ['id' => (int)$c->id, 'name' => (string)$c->name];
            }
        }

        return [
            'ok' => true,
            'programme' => [
                'id' => (int)$row->id,
                'code' => (string)$row->code,
                'name' => (string)$row->name,
                'status' => (string)$row->status,
                'currency' => $fees['currency'],
                'tuitionFeeMinor' => (int)$fees['tuition'],
                'registrationFeeMinor' => (int)$fees['registration'],
                'initialCourseFeeMinor' => (int)$fees['initialcourse'],
                'paymentArrangement' => $fees['paymentarrangement'],
                'duration' => $duration,
                'durationunit' => $durationunit,
                'durationText' => programme_helper::format_duration_text($duration, $durationunit),
                'deliveryModel' => programme_helper::delivery_model($programmeid),
            ],
            'intakes' => $payload,
            'moodlecohorts' => $cohorts,
        ];
    }

    /** @param array $row programme_cohort_helper formatted */
    private static function format_intake_row(array $row, string $currency): array {
        $run = short_course_run_helper::get_for_intake((int)$row['id']);
        return [
            'intakeId' => (int)$row['id'],
            'sharedIntakeId' => (int)($row['sharedintakeid'] ?? 0),
            'name' => (string)$row['name'],
            'status' => (string)$row['status'],
            'startDate' => programme_cohort_helper::format_for_website($row, $currency)['startDate'],
            'endDate' => programme_cohort_helper::format_for_website($row, $currency)['endDate'],
            'moodleCohortId' => (int)$row['moodlecohortid'],
            'academicYearId' => (int)$row['academicyearid'],
            'semesterId' => (int)$row['semesterid'],
            'deliveryMode' => (string)$row['deliverymode'],
            'deliveryModel' => programme_helper::delivery_model((int)$row['programmeid']),
            'registrationFeeMinor' => (int)$row['registrationfeeamount'],
            'initialCourseFeeMinor' => (int)$row['initialcoursefeeamount'],
            'paymentArrangement' => (string)$row['paymentarrangement'],
            'curriculumId' => (int)($row['curriculumid'] ?? 0),
            'shortCourseTotalFeeMinor' => (int)($run['totalfeeamount'] ?? 0),
            'shortCourseDepositMinor' => (int)($run['depositamount'] ?? 0),
            'shortCourseCurrency' => (string)($run['currency'] ?? $currency),
            'shortCourseMasterCourseId' => (int)($run['mastercourseid'] ?? 0),
            'shortCourseCourseId' => (int)($run['courseid'] ?? 0),
        ];
    }
}
