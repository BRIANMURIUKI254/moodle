<?php
namespace local_btiportal;

defined('MOODLE_INTERNAL') || die();

/** Exercise credit allocation against Moodle's intake and payment records. */
final class semester_credit_integration_test extends \advanced_testcase {
    public function test_only_initial_intake_period_receives_credit(): void {
        global $DB;
        $this->resetAfterTest(true);
        $now = time();
        $user = $this->getDataGenerator()->create_user();
        $programme = $DB->insert_record('local_btiportal_programme', (object)[
            'code' => 'CREDIT-TEST', 'name' => 'Credit test', 'departmentid' => 0,
            'duration' => 2, 'durationunit' => 'years', 'status' => 'active',
            'timecreated' => $now, 'timemodified' => $now,
        ]);
        $year = $DB->insert_record('local_btiportal_academic_year', (object)[
            'name' => 'Test year', 'code' => 'CREDIT-Y', 'startdate' => $now, 'enddate' => $now + 10000,
            'status' => 'active', 'iscurrent' => 0, 'timecreated' => $now, 'timemodified' => $now,
        ]);
        $semesters = [];
        foreach ([1, 2] as $number) {
            $semesters[$number] = $DB->insert_record('local_btiportal_semester', (object)[
                'academicyearid' => $year, 'name' => 'Semester ' . $number, 'code' => 'CREDIT-S' . $number,
                'sequence' => $number, 'startdate' => $now, 'enddate' => $now + 10000,
                'status' => 'active', 'iscurrent' => 0, 'timecreated' => $now, 'timemodified' => $now,
            ]);
        }
        $intake = $DB->insert_record('local_btiportal_programme_cohort', (object)[
            'programmeid' => $programme, 'name' => 'Test intake', 'moodlecohortid' => 0,
            'startdate' => $now, 'enddate' => $now + 10000, 'status' => 'open',
            'registrationfeeamount' => 0, 'initialcoursefeeamount' => 0, 'paymentarrangement' => '',
            'deliverymode' => '', 'academicyearid' => 0, 'semesterid' => 0,
            'timecreated' => $now, 'timemodified' => $now,
        ]);
        foreach ([1, 2] as $number) {
            $DB->insert_record('local_btiportal_intake_period', (object)[
                'programmecohortid' => $intake, 'yearofstudy' => 1, 'semestersequence' => $number,
                'academicyearid' => $year, 'semesterid' => $semesters[$number],
                'startdate' => $now, 'enddate' => $now + 10000, 'timecreated' => $now, 'timemodified' => $now,
            ]);
        }
        foreach (['course', 'registration'] as $type) {
            $DB->insert_record('local_btiportal_fees_payment_attempt', (object)[
                'reference' => 'credit-test-' . $type, 'userid' => $user->id, 'programmeid' => $programme,
                'amount' => 1350000, 'currency' => 'KES', 'status' => 'success', 'paystackref' => '',
                'feetype' => $type, 'cohortid' => $intake, 'applicationreference' => '',
                'timecreated' => $now, 'timemodified' => $now,
            ]);
        }
        $this->assertSame(1350000, semester_credit_helper::initial_credit($user->id, $programme, $year, $semesters[1], 'KES'));
        $this->assertSame(0, semester_credit_helper::initial_credit($user->id, $programme, $year, $semesters[2], 'KES'));
        $summary = semester_credit_helper::summary($user->id, $programme, $year, $semesters[1], 6750000, 'KES',
            (object)['status' => 'paid', 'reference' => 'intake:' . $intake]);
        $this->assertSame('Partial', $summary['status']);
        $this->assertSame(5400000, $summary['balance']);
    }
}
