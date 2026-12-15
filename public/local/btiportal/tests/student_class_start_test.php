<?php
defined('MOODLE_INTERNAL') || die();

use local_btiportal\programme_cohort_helper;
use local_btiportal\student_intake_helper;

/**
 * @covers \local_btiportal\student_intake_helper::class_start_fields_for_unit
 * @covers \local_btiportal\student_intake_helper::annotate_timetable_entry_class_start
 */
final class local_btiportal_student_class_start_test extends advanced_testcase {
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest(true);
    }

    public function test_effective_start_is_max_of_intake_and_course_start(): void {
        global $DB;

        if (!programme_cohort_helper::table_exists()) {
            $this->markTestSkipped('Intake table not installed.');
        }

        $now = time();
        $course = $this->getDataGenerator()->create_course(['startdate' => strtotime('2027-02-01 UTC')]);
        $programmeid = (int)$DB->insert_record('local_btiportal_programme', (object)[
            'code' => 'CLS-' . $now,
            'name' => 'Class Start Programme',
            'departmentid' => 0,
            'duration' => 3,
            'durationunit' => 'years',
            'status' => 'active',
            'timecreated' => $now,
            'timemodified' => $now,
        ]);
        $intakeid = (int)$DB->insert_record('local_btiportal_programme_cohort', (object)[
            'programmeid' => $programmeid,
            'moodlecohortid' => 0,
            'name' => 'Later Intake',
            'startdate' => strtotime('2027-03-01 UTC'),
            'enddate' => strtotime('2028-03-01 UTC'),
            'status' => 'open',
            'registrationfeeamount' => 0,
            'initialcoursefeeamount' => 0,
            'paymentarrangement' => '',
            'deliverymode' => '',
            'academicyearid' => 0,
            'semesterid' => 0,
            'timecreated' => $now,
            'timemodified' => $now,
        ]);

        $user = $this->getDataGenerator()->create_user();
        $DB->insert_record('local_btiportal_student_profile', (object)[
            'userid' => (int)$user->id,
            'schoolid' => 0,
            'departmentid' => 0,
            'programmeid' => $programmeid,
            'curriculumid' => 0,
            'curriculumyearid' => 0,
            'curriculumsemesterid' => 0,
            'academicyearid' => 0,
            'semesterid' => 0,
            'admissiondate' => $now,
            'admissionstatus' => 'active',
            'academicstatus' => 'active',
            'expectedcompletion' => 0,
            'status' => 'active',
            'programmecohortid' => $intakeid,
            'timecreated' => $now,
            'timemodified' => $now,
        ]);

        $fields = student_intake_helper::class_start_fields_for_unit((int)$user->id, [
            'moodlecourseid' => (int)$course->id,
        ]);
        $this->assertSame(strtotime('2027-03-01 UTC'), (int)$fields['effective_start']);
        $this->assertSame(1, (int)$fields['not_started']);
    }

    public function test_no_fields_when_programmecohortid_zero(): void {
        global $DB;

        $now = time();
        $user = $this->getDataGenerator()->create_user();
        $DB->insert_record('local_btiportal_student_profile', (object)[
            'userid' => (int)$user->id,
            'schoolid' => 0,
            'departmentid' => 0,
            'programmeid' => 1,
            'curriculumid' => 0,
            'curriculumyearid' => 0,
            'curriculumsemesterid' => 0,
            'academicyearid' => 0,
            'semesterid' => 0,
            'admissiondate' => $now,
            'admissionstatus' => 'active',
            'academicstatus' => 'active',
            'expectedcompletion' => 0,
            'status' => 'active',
            'programmecohortid' => 0,
            'timecreated' => $now,
            'timemodified' => $now,
        ]);

        $fields = student_intake_helper::class_start_fields_for_unit((int)$user->id, ['moodlecourseid' => 2]);
        $this->assertSame([], $fields);
        $this->assertSame(0, student_intake_helper::get_class_start_for_student((int)$user->id));
    }

    public function test_past_intake_sets_not_started_zero(): void {
        global $DB;

        if (!programme_cohort_helper::table_exists()) {
            $this->markTestSkipped('Intake table not installed.');
        }

        $now = time();
        $programmeid = (int)$DB->insert_record('local_btiportal_programme', (object)[
            'code' => 'PST-' . $now,
            'name' => 'Past Intake Programme',
            'departmentid' => 0,
            'duration' => 1,
            'durationunit' => 'years',
            'status' => 'active',
            'timecreated' => $now,
            'timemodified' => $now,
        ]);
        $intakeid = (int)$DB->insert_record('local_btiportal_programme_cohort', (object)[
            'programmeid' => $programmeid,
            'moodlecohortid' => 0,
            'name' => 'Past',
            'startdate' => $now - WEEKSECS,
            'enddate' => $now + YEARSECS,
            'status' => 'open',
            'registrationfeeamount' => 0,
            'initialcoursefeeamount' => 0,
            'paymentarrangement' => '',
            'deliverymode' => '',
            'academicyearid' => 0,
            'semesterid' => 0,
            'timecreated' => $now,
            'timemodified' => $now,
        ]);
        $user = $this->getDataGenerator()->create_user();
        $DB->insert_record('local_btiportal_student_profile', (object)[
            'userid' => (int)$user->id,
            'schoolid' => 0,
            'departmentid' => 0,
            'programmeid' => $programmeid,
            'curriculumid' => 0,
            'curriculumyearid' => 0,
            'curriculumsemesterid' => 0,
            'academicyearid' => 0,
            'semesterid' => 0,
            'admissiondate' => $now,
            'admissionstatus' => 'active',
            'academicstatus' => 'active',
            'expectedcompletion' => 0,
            'status' => 'active',
            'programmecohortid' => $intakeid,
            'timecreated' => $now,
            'timemodified' => $now,
        ]);

        $fields = student_intake_helper::class_start_fields_for_unit((int)$user->id, ['moodlecourseid' => 0]);
        $this->assertSame(0, (int)$fields['not_started']);
    }

    public function test_timetable_session_before_intake_is_annotated_not_dropped(): void {
        global $DB;

        if (!programme_cohort_helper::table_exists()) {
            $this->markTestSkipped('Intake table not installed.');
        }

        $now = time();
        $intakestart = $now + 2 * WEEKSECS;
        $programmeid = (int)$DB->insert_record('local_btiportal_programme', (object)[
            'code' => 'TT-' . $now,
            'name' => 'Timetable Intake',
            'departmentid' => 0,
            'duration' => 1,
            'durationunit' => 'years',
            'status' => 'active',
            'timecreated' => $now,
            'timemodified' => $now,
        ]);
        $intakeid = (int)$DB->insert_record('local_btiportal_programme_cohort', (object)[
            'programmeid' => $programmeid,
            'moodlecohortid' => 0,
            'name' => 'Future',
            'startdate' => $intakestart,
            'enddate' => $intakestart + YEARSECS,
            'status' => 'open',
            'registrationfeeamount' => 0,
            'initialcoursefeeamount' => 0,
            'paymentarrangement' => '',
            'deliverymode' => '',
            'academicyearid' => 0,
            'semesterid' => 0,
            'timecreated' => $now,
            'timemodified' => $now,
        ]);
        $user = $this->getDataGenerator()->create_user();
        $DB->insert_record('local_btiportal_student_profile', (object)[
            'userid' => (int)$user->id,
            'schoolid' => 0,
            'departmentid' => 0,
            'programmeid' => $programmeid,
            'curriculumid' => 0,
            'curriculumyearid' => 0,
            'curriculumsemesterid' => 0,
            'academicyearid' => 0,
            'semesterid' => 0,
            'admissiondate' => $now,
            'admissionstatus' => 'active',
            'academicstatus' => 'active',
            'expectedcompletion' => 0,
            'status' => 'active',
            'programmecohortid' => $intakeid,
            'timecreated' => $now,
            'timemodified' => $now,
        ]);

        $row = [
            'id' => 99,
            'courseunitid' => 1,
            'moodlecourseid' => 2,
            'sessiondate' => $now,
            'starttime' => $now + HOURSECS,
        ];
        $out = student_intake_helper::annotate_timetable_entry_class_start((int)$user->id, $row);
        $this->assertSame(99, (int)$out['id']);
        $this->assertSame(1, (int)$out['not_started']);
        $this->assertSame($intakestart, (int)$out['sessiondate']);
        $this->assertSame($intakestart, (int)$out['effective_start']);
    }
}