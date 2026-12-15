<?php
defined('MOODLE_INTERNAL') || die();

use local_btiportal\programme_cohort_helper;
use local_btiportal\student_delivery_plan_helper;
use local_btiportal\student_profile_helper;

/**
 * @covers \local_btiportal\student_delivery_plan_helper::resolve_placement_gaps
 * @covers \local_btiportal\student_intake_helper::merge_intake_into_placement
 */
final class local_btiportal_student_placement_intake_test extends advanced_testcase {
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest(true);
    }

    public function test_resolve_placement_uses_intake_semester_not_current(): void {
        global $DB;

        if (!programme_cohort_helper::table_exists()) {
            $this->markTestSkipped('Intake table not installed.');
        }

        $now = time();
        $programmeid = (int)$DB->insert_record('local_btiportal_programme', (object)[
            'code' => 'PLC-' . $now,
            'name' => 'Placement Test Programme',
            'departmentid' => 0,
            'duration' => 3,
            'durationunit' => 'years',
            'status' => 'active',
            'timecreated' => $now,
            'timemodified' => $now,
        ]);
        $ayfuture = (int)$DB->insert_record('local_btiportal_academic_year', (object)[
            'name' => '2027',
            'code' => 'AY2027',
            'startdate' => strtotime('2027-01-01 UTC'),
            'enddate' => strtotime('2027-12-31 UTC'),
            'iscurrent' => 0,
            'status' => 'active',
            'timecreated' => $now,
            'timemodified' => $now,
        ]);
        $intakesem = (int)$DB->insert_record('local_btiportal_semester', (object)[
            'academicyearid' => $ayfuture,
            'name' => 'Semester 1 2027',
            'code' => 'S1-2027',
            'sequence' => 1,
            'startdate' => strtotime('2027-01-01 UTC'),
            'enddate' => strtotime('2027-06-30 UTC'),
            'iscurrent' => 0,
            'status' => 'active',
            'timecreated' => $now,
            'timemodified' => $now,
        ]);
        $aycurrent = (int)$DB->insert_record('local_btiportal_academic_year', (object)[
            'name' => '2026',
            'code' => 'AY2026',
            'startdate' => strtotime('2026-01-01 UTC'),
            'enddate' => strtotime('2026-12-31 UTC'),
            'iscurrent' => 1,
            'status' => 'active',
            'timecreated' => $now,
            'timemodified' => $now,
        ]);
        $currentsem = (int)$DB->insert_record('local_btiportal_semester', (object)[
            'academicyearid' => $aycurrent,
            'name' => 'Current',
            'code' => 'CUR',
            'sequence' => 2,
            'startdate' => strtotime('2026-07-01 UTC'),
            'enddate' => strtotime('2026-12-21 UTC'),
            'iscurrent' => 1,
            'status' => 'active',
            'timecreated' => $now,
            'timemodified' => $now,
        ]);

        $intakeid = (int)$DB->insert_record('local_btiportal_programme_cohort', (object)[
            'programmeid' => $programmeid,
            'moodlecohortid' => 0,
            'name' => 'January Intake',
            'startdate' => strtotime('2027-01-15 UTC'),
            'enddate' => strtotime('2027-12-15 UTC'),
            'status' => 'open',
            'registrationfeeamount' => 100,
            'initialcoursefeeamount' => 200,
            'paymentarrangement' => '',
            'deliverymode' => '',
            'academicyearid' => $ayfuture,
            'semesterid' => $intakesem,
            'timecreated' => $now,
            'timemodified' => $now,
        ]);

        $user = $this->getDataGenerator()->create_user();
        $curriculumid = (int)$DB->insert_record('local_btiportal_curriculum', (object)[
            'programmeid' => $programmeid,
            'name' => 'Curriculum',
            'version' => '1',
            'status' => 'active',
            'timecreated' => $now,
            'timemodified' => $now,
        ]);
        $cyid = (int)$DB->insert_record('local_btiportal_curriculum_year', (object)[
            'curriculumid' => $curriculumid,
            'name' => 'Year 1',
            'yearnumber' => 1,
            'timecreated' => $now,
            'timemodified' => $now,
        ]);
        $cs1 = (int)$DB->insert_record('local_btiportal_curriculum_semester', (object)[
            'curriculumyearid' => $cyid,
            'name' => 'Semester 1',
            'semesternumber' => 1,
            'status' => 'active',
            'timecreated' => $now,
            'timemodified' => $now,
        ]);
        $DB->insert_record('local_btiportal_curriculum_semester', (object)[
            'curriculumyearid' => $cyid,
            'name' => 'Semester 2',
            'semesternumber' => 2,
            'status' => 'active',
            'timecreated' => $now,
            'timemodified' => $now,
        ]);

        $profileid = (int)$DB->insert_record('local_btiportal_student_profile', (object)[
            'userid' => (int)$user->id,
            'schoolid' => 0,
            'departmentid' => 0,
            'programmeid' => $programmeid,
            'curriculumid' => $curriculumid,
            'curriculumyearid' => $cyid,
            'curriculumsemesterid' => 0,
            'academicyearid' => $aycurrent,
            'semesterid' => 0,
            'admissiondate' => $now,
            'admissionstatus' => 'admitted',
            'academicstatus' => 'active',
            'expectedcompletion' => 0,
            'status' => 'active',
            'intake' => 'January Intake',
            'programmecohortid' => $intakeid,
            'timecreated' => $now,
            'timemodified' => $now,
        ]);

        $profile = student_profile_helper::get_by_userid((int)$user->id);
        $resolved = student_delivery_plan_helper::resolve_placement_gaps($profile, false);

        $this->assertSame($intakesem, (int)$resolved['semesterid']);
        $this->assertSame($cs1, (int)$resolved['curriculumsemesterid']);
        $this->assertNotSame($currentsem, (int)$resolved['semesterid']);
    }

    public function test_initial_curriculum_semester_prefers_semester_one(): void {
        global $DB;

        $now = time();
        $curriculumid = (int)$DB->insert_record('local_btiportal_curriculum', (object)[
            'programmeid' => 1,
            'name' => 'C',
            'version' => '1',
            'status' => 'active',
            'timecreated' => $now,
            'timemodified' => $now,
        ]);
        $cyid = (int)$DB->insert_record('local_btiportal_curriculum_year', (object)[
            'curriculumid' => $curriculumid,
            'name' => 'Year 1',
            'yearnumber' => 1,
            'timecreated' => $now,
            'timemodified' => $now,
        ]);
        $cs1 = (int)$DB->insert_record('local_btiportal_curriculum_semester', (object)[
            'curriculumyearid' => $cyid,
            'name' => 'Semester 1',
            'semesternumber' => 1,
            'timecreated' => $now,
            'timemodified' => $now,
        ]);
        $DB->insert_record('local_btiportal_curriculum_semester', (object)[
            'curriculumyearid' => $cyid,
            'name' => 'Semester 2',
            'semesternumber' => 2,
            'timecreated' => $now,
            'timemodified' => $now,
        ]);

        $this->assertSame($cs1, student_delivery_plan_helper::initial_curriculum_semester_id($cyid));
    }

    public function test_resolve_does_not_overwrite_existing_semester_ids(): void {
        global $DB;

        if (!programme_cohort_helper::table_exists()) {
            $this->markTestSkipped('Intake table not installed.');
        }

        $now = time();
        $programmeid = (int)$DB->insert_record('local_btiportal_programme', (object)[
            'code' => 'PRG-' . $now,
            'name' => 'Progressed',
            'departmentid' => 0,
            'duration' => 1,
            'durationunit' => 'years',
            'status' => 'active',
            'timecreated' => $now,
            'timemodified' => $now,
        ]);
        $ay = (int)$DB->insert_record('local_btiportal_academic_year', (object)[
            'name' => '2028',
            'code' => 'AY2028',
            'startdate' => strtotime('2028-01-01 UTC'),
            'enddate' => strtotime('2028-12-31 UTC'),
            'iscurrent' => 0,
            'status' => 'active',
            'timecreated' => $now,
            'timemodified' => $now,
        ]);
        $sem2 = (int)$DB->insert_record('local_btiportal_semester', (object)[
            'academicyearid' => $ay,
            'name' => 'Semester 2',
            'code' => 'S2',
            'sequence' => 2,
            'startdate' => strtotime('2028-07-01 UTC'),
            'enddate' => strtotime('2028-12-31 UTC'),
            'iscurrent' => 0,
            'status' => 'active',
            'timecreated' => $now,
            'timemodified' => $now,
        ]);
        $sem1 = (int)$DB->insert_record('local_btiportal_semester', (object)[
            'academicyearid' => $ay,
            'name' => 'Semester 1',
            'code' => 'S1',
            'sequence' => 1,
            'startdate' => strtotime('2028-01-01 UTC'),
            'enddate' => strtotime('2028-06-30 UTC'),
            'iscurrent' => 0,
            'status' => 'active',
            'timecreated' => $now,
            'timemodified' => $now,
        ]);
        $intakeid = (int)$DB->insert_record('local_btiportal_programme_cohort', (object)[
            'programmeid' => $programmeid,
            'moodlecohortid' => 0,
            'name' => 'Intake S1',
            'startdate' => strtotime('2028-01-15 UTC'),
            'enddate' => strtotime('2028-12-15 UTC'),
            'status' => 'open',
            'registrationfeeamount' => 0,
            'initialcoursefeeamount' => 0,
            'paymentarrangement' => '',
            'deliverymode' => '',
            'academicyearid' => $ay,
            'semesterid' => $sem1,
            'timecreated' => $now,
            'timemodified' => $now,
        ]);
        $curriculumid = (int)$DB->insert_record('local_btiportal_curriculum', (object)[
            'programmeid' => $programmeid,
            'name' => 'C',
            'version' => '1',
            'status' => 'active',
            'timecreated' => $now,
            'timemodified' => $now,
        ]);
        $cyid = (int)$DB->insert_record('local_btiportal_curriculum_year', (object)[
            'curriculumid' => $curriculumid,
            'name' => 'Y1',
            'yearnumber' => 1,
            'timecreated' => $now,
            'timemodified' => $now,
        ]);
        $cs1 = (int)$DB->insert_record('local_btiportal_curriculum_semester', (object)[
            'curriculumyearid' => $cyid,
            'name' => 'Curriculum Sem 1',
            'semesternumber' => 1,
            'status' => 'active',
            'timecreated' => $now,
            'timemodified' => $now,
        ]);
        $cs2 = (int)$DB->insert_record('local_btiportal_curriculum_semester', (object)[
            'curriculumyearid' => $cyid,
            'name' => 'Curriculum Sem 2',
            'semesternumber' => 2,
            'status' => 'active',
            'timecreated' => $now,
            'timemodified' => $now,
        ]);

        $user = $this->getDataGenerator()->create_user();
        $profileid = (int)$DB->insert_record('local_btiportal_student_profile', (object)[
            'userid' => (int)$user->id,
            'schoolid' => 0,
            'departmentid' => 0,
            'programmeid' => $programmeid,
            'curriculumid' => $curriculumid,
            'curriculumyearid' => $cyid,
            'curriculumsemesterid' => $cs2,
            'academicyearid' => $ay,
            'semesterid' => $sem2,
            'admissiondate' => $now,
            'admissionstatus' => 'active',
            'academicstatus' => 'active',
            'expectedcompletion' => 0,
            'status' => 'active',
            'programmecohortid' => $intakeid,
            'timecreated' => $now,
            'timemodified' => $now,
        ]);

        $profile = student_profile_helper::get_by_userid((int)$user->id);
        $resolved = student_delivery_plan_helper::resolve_placement_gaps($profile, false);

        $this->assertSame($sem2, (int)$resolved['semesterid']);
        $this->assertSame($cs2, (int)$resolved['curriculumsemesterid']);
        $this->assertNotSame($sem1, (int)$resolved['semesterid']);
        $this->assertNotSame($cs1, (int)$resolved['curriculumsemesterid']);

        $row = $DB->get_record('local_btiportal_student_profile', ['id' => $profileid]);
        $this->assertSame($sem2, (int)$row->semesterid);
        $this->assertSame($cs2, (int)$row->curriculumsemesterid);
    }

    public function test_get_plan_does_not_persist_gap_fill(): void {
        global $DB;

        if (!programme_cohort_helper::table_exists()) {
            $this->markTestSkipped('Intake table not installed.');
        }

        $now = time();
        $user = $this->getDataGenerator()->create_user();
        $profileid = (int)$DB->insert_record('local_btiportal_student_profile', (object)[
            'userid' => (int)$user->id,
            'schoolid' => 0,
            'departmentid' => 0,
            'programmeid' => 0,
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

        set_config('feesgate_enabled', 0, 'local_btiportal');

        try {
            student_delivery_plan_helper::get_plan((int)$user->id);
        } catch (\Throwable $e) {
            // Plan may fail for incomplete profile; persistence is still what we assert.
        }

        $row = $DB->get_record('local_btiportal_student_profile', ['id' => $profileid]);
        $this->assertSame(0, (int)$row->semesterid);
        $this->assertSame(0, (int)$row->curriculumsemesterid);
        $this->assertSame(0, (int)$row->academicyearid);
    }
}