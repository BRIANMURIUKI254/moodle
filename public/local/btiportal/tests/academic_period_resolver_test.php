<?php
defined('MOODLE_INTERNAL') || die();

use local_btiportal\academic_period_resolver;
use local_btiportal\curriculum_helper;
use local_btiportal\curriculum_structure_helper;
use local_btiportal\curriculum_unit_helper;
use local_btiportal\fees_payment_helper;
use local_btiportal\intake_display_helper;
use local_btiportal\intake_period_helper;
use local_btiportal\programme_cohort_helper;
use local_btiportal\student_profile_helper;
use local_btiportal\student_context_helper;
use local_btiportal\student_semester_sync_helper;
use local_btiportal\student_unit_pathway_helper;

final class local_btiportal_academic_period_resolver_test extends advanced_testcase {
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest(true);
    }

    public function test_january_and_july_intakes_resolve_independently_across_overlapping_years(): void {
        global $DB;
        $now = (new DateTimeImmutable('2026-12-17 12:00:00', new DateTimeZone('Africa/Nairobi')))->getTimestamp();
        $ids = $this->create_period_fixtures($now);

        $january = academic_period_resolver::for_student($ids['januaryuser'], $now);
        $july = academic_period_resolver::for_student($ids['julyuser'], $now);

        $this->assertTrue($january['ready']);
        $this->assertSame('upcoming', $january['status']);
        $this->assertSame(1, $january['yearofstudy']);
        $this->assertSame(1, $january['semestersequence']);
        $this->assertSame('2027/2028', $january['academicyearname']);
        $this->assertSame($ids['januarystart'], $january['startdate']);
        $dashboard = student_context_helper::get_for_user($ids['januaryuser']);
        $this->assertSame('2027/2028', $dashboard['profile']['academic_year']);
        $this->assertSame('1', $dashboard['profile']['year_of_study']);
        $this->assertSame('Semester 1', $dashboard['profile']['semester']);
        $this->assertSame('upcoming', $dashboard['intake']['status']);
        $this->assertSame($ids['januarystart'], $dashboard['intake']['semester_startdate']);
        $intakecard = intake_display_helper::for_user($ids['januaryuser']);
        $this->assertSame('1', $intakecard['year_of_study']);
        $this->assertSame('Semester 1', $intakecard['curriculum_semester']);
        $this->assertSame($ids['januarystart'], $intakecard['semester_startdate']);
        $fees = fees_payment_helper::checkout_context_for_user($ids['januaryuser']);
        $this->assertSame(1, $fees['current_period']['yearofstudy']);
        $this->assertSame(1, $fees['current_period']['semestersequence']);
        $pathway = student_unit_pathway_helper::get_pathway($ids['januaryuser']);
        $this->assertSame(1, $pathway['currentyear']);
        $this->assertSame(1, $pathway['currentsemester']);
        $this->assertSame(['JAN101'], array_column($pathway['current'], 'code'));
        $julyPathway = student_unit_pathway_helper::get_pathway($ids['julyuser']);
        $this->assertSame(1, $julyPathway['currentyear']);
        $this->assertSame(2, $julyPathway['currentsemester']);
        $this->assertSame(['JUL201'], array_column($julyPathway['current'], 'code'));

        $this->assertTrue($july['ready']);
        $this->assertSame('in_progress', $july['status']);
        $this->assertSame(1, $july['yearofstudy']);
        $this->assertSame(2, $july['semestersequence']);
        $this->assertSame('2026/2027', $july['academicyearname']);

        $before = student_profile_helper::get_by_userid($ids['januaryuser']);
        $result = student_semester_sync_helper::sync_if_due($ids['januaryuser']);
        $after = student_profile_helper::get_by_userid($ids['januaryuser']);
        $this->assertFalse($result['advanced']);
        $this->assertSame($before['academicyearid'], $after['academicyearid']);
        $this->assertSame($before['semesterid'], $after['semesterid']);
    }

    public function test_missing_schedule_never_falls_back_to_global_current_semester(): void {
        global $DB;
        $now = time();
        $ids = $this->create_period_fixtures($now);
        $DB->delete_records('local_btiportal_intake_period', ['programmecohortid' => $ids['januaryintake']]);
        $period = academic_period_resolver::for_student($ids['januaryuser'], $now);
        $this->assertFalse($period['ready']);
        $this->assertSame('schedule_not_set', $period['status']);
    }

    public function test_intake_create_and_update_generate_semester_dates_in_nairobi_timezone(): void {
        global $DB;
        $now = time();
        $ids = $this->create_period_fixtures($now);
        $start = (new DateTimeImmutable('2027-01-01 00:00:00', new DateTimeZone('Africa/Nairobi')))->getTimestamp();
        $end = (new DateTimeImmutable('2027-04-30 00:00:00', new DateTimeZone('Africa/Nairobi')))->getTimestamp();
        $DB->set_field('local_btiportal_semester', 'startdate', $start, ['id' => $ids['sem1']]);
        $DB->set_field('local_btiportal_semester', 'enddate', $end, ['id' => $ids['sem1']]);

        $saved = programme_cohort_helper::save_intake([
            'programmeid' => $ids['programmeid'],
            'name' => 'Generated schedule test',
            'status' => 'open',
            'startdate' => '2027-01-01',
            'enddate' => '2027-12-31',
            'academicyearid' => $ids['year27'],
            'semesterid' => $ids['sem1'],
            'curriculumid' => $ids['curriculumid'],
            'registrationfeeamount' => 100,
            'initialcoursefeeamount' => 200,
        ]);
        $this->assertTrue($saved['ok']);
        $intakeid = (int)$saved['id'];
        $period = $DB->get_record('local_btiportal_intake_period', [
            'programmecohortid' => $intakeid, 'yearofstudy' => 1, 'semestersequence' => 1,
        ], '*', MUST_EXIST);
        $this->assertSame($start, (int)$period->startdate);
        $this->assertSame($end, (int)$period->enddate);
        $this->assertSame('generated', $period->source);
        $this->assertSame('2027-01-01', (new DateTimeImmutable('@' . $period->startdate))
            ->setTimezone(new DateTimeZone('Africa/Nairobi'))->format('Y-m-d'));

        $saved = programme_cohort_helper::save_intake([
            'id' => $intakeid,
            'programmeid' => $ids['programmeid'],
            'name' => 'Generated schedule test updated',
            'status' => 'open',
            'startdate' => '2027-01-01',
            'enddate' => '2027-12-31',
            'academicyearid' => $ids['year27'],
            'semesterid' => $ids['sem1'],
            'curriculumid' => $ids['curriculumid'],
            'registrationfeeamount' => 100,
            'initialcoursefeeamount' => 200,
        ]);
        $this->assertTrue($saved['ok']);
        $this->assertSame(1, $DB->count_records('local_btiportal_intake_period', [
            'programmecohortid' => $intakeid, 'yearofstudy' => 1, 'semestersequence' => 1,
        ]));
        $period = $DB->get_record('local_btiportal_intake_period', [
            'programmecohortid' => $intakeid, 'yearofstudy' => 1, 'semestersequence' => 1,
        ], '*', MUST_EXIST);
        $this->assertSame($start, (int)$period->startdate);
    }

    public function test_shared_intake_updates_calendar_details_without_changing_programme_fees(): void {
        global $DB;
        $ids = $this->create_period_fixtures(time());
        $saved = programme_cohort_helper::save_intake([
            'programmeid' => $ids['programmeid'],
            'name' => 'December',
            'status' => 'open',
            'startdate' => '2027-01-01',
            'enddate' => '2027-04-30',
            'academicyearid' => $ids['year27'],
            'semesterid' => $ids['sem1'],
            'curriculumid' => $ids['curriculumid'],
            'registrationfeeamount' => 100,
            'initialcoursefeeamount' => 200,
        ]);
        $this->assertTrue($saved['ok']);
        $firstid = (int)$saved['id'];
        $first = programme_cohort_helper::get($firstid);
        $sharedid = (int)$first['sharedintakeid'];
        $this->assertGreaterThan(0, $sharedid);

        $secondprogramme = clone $DB->get_record('local_btiportal_programme', ['id' => $ids['programmeid']], '*', MUST_EXIST);
        unset($secondprogramme->id);
        $secondprogramme->code = 'SHARED-' . time();
        $secondprogramme->name = 'Second shared-intake programme';
        $secondprogrammeid = (int)$DB->insert_record('local_btiportal_programme', $secondprogramme);
        $second = programme_cohort_helper::save_intake([
            'programmeid' => $secondprogrammeid,
            'sharedintakeid' => $sharedid,
            'name' => 'December',
            'status' => 'open',
            'startdate' => '2027-01-01',
            'enddate' => '2027-04-30',
            'academicyearid' => $ids['year27'],
            'semesterid' => $ids['sem1'],
            'curriculumid' => 0,
            'registrationfeeamount' => 350,
            'initialcoursefeeamount' => 450,
        ]);
        $this->assertTrue($second['ok']);
        $secondid = (int)$second['id'];
        $repeated = programme_cohort_helper::save_intake([
            'programmeid' => $secondprogrammeid,
            'sharedintakeid' => $sharedid,
            'name' => 'December',
            'status' => 'open',
            'startdate' => '2027-01-01',
            'enddate' => '2027-04-30',
            'academicyearid' => $ids['year27'],
            'semesterid' => $ids['sem1'],
            'curriculumid' => 0,
            'registrationfeeamount' => 999,
            'initialcoursefeeamount' => 999,
        ]);
        $this->assertTrue($repeated['ok']);
        $this->assertSame($secondid, (int)$repeated['id']);
        $this->assertTrue($repeated['alreadylinked']);
        $this->assertSame(1, $DB->count_records('local_btiportal_programme_cohort', [
            'programmeid' => $secondprogrammeid,
            'sharedintakeid' => $sharedid,
        ]));

        $updated = programme_cohort_helper::save_intake([
            'id' => $firstid,
            'programmeid' => $ids['programmeid'],
            'sharedintakeid' => $sharedid,
            'name' => 'December intake',
            'status' => 'open',
            'startdate' => '2027-01-05',
            'enddate' => '2027-05-01',
            'academicyearid' => $ids['year27'],
            'semesterid' => $ids['sem1'],
            'curriculumid' => $ids['curriculumid'],
            'registrationfeeamount' => 100,
            'initialcoursefeeamount' => 200,
        ]);
        $this->assertTrue($updated['ok']);
        $otherprogramme = programme_cohort_helper::get($secondid);
        $this->assertSame('December intake', $otherprogramme['name']);
        $this->assertSame('2027-01-05', programme_cohort_helper::format_for_website($otherprogramme, 'KES')['startDate']);
        $this->assertSame(350, $otherprogramme['registrationfeeamount']);
        $this->assertSame(450, $otherprogramme['initialcoursefeeamount']);
    }

    public function test_between_semesters_uses_the_next_scheduled_period_and_holds_at_a_missing_date(): void {
        global $DB;
        $now = strtotime('2027-05-15 12:00:00 Africa/Nairobi');
        $ids = $this->create_period_fixtures($now);
        $period = academic_period_resolver::for_student($ids['januaryuser'], $now);
        $this->assertSame('between_semesters', $period['status']);
        $this->assertSame(2, $period['semestersequence']);
        $this->assertSame($ids['januarysemester2start'], $period['startdate']);

        $afterfinal = academic_period_resolver::for_student(
            $ids['januaryuser'],
            strtotime('2027-09-01 12:00:00 Africa/Nairobi')
        );
        $this->assertSame('schedule_complete', $afterfinal['status']);
        $this->assertSame(2, $afterfinal['semestersequence']);

        $DB->delete_records('local_btiportal_intake_period', [
            'programmecohortid' => $ids['januaryintake'],
            'yearofstudy' => 1,
            'semestersequence' => 2,
        ]);
        $this->create_schedule(
            $ids['januaryintake'], 1, 3, $ids['year27'], $ids['sem3'],
            strtotime('2027-06-01 Africa/Nairobi'), strtotime('2027-08-31 Africa/Nairobi'), $now
        );
        $missing = academic_period_resolver::for_student($ids['januaryuser'], $now);
        $this->assertSame('schedule_not_set', $missing['status']);
        $this->assertSame(1, $missing['semestersequence']);
    }

    public function test_student_override_precedes_programme_and_intake_and_can_clear(): void {
        global $DB;
        $now = (new DateTimeImmutable('2026-12-17 12:00:00', new DateTimeZone('Africa/Nairobi')))->getTimestamp();
        $ids = $this->create_period_fixtures($now);
        foreach ([
            ['intake', $ids['januaryintake'], 1],
            ['programme', $ids['programmeid'], 2],
            ['student', $ids['januaryuser'], 3],
        ] as [$scope, $scopeid, $semester]) {
            $DB->insert_record('local_btiportal_period_override', (object)[
                'scope' => $scope,
                'scopeid' => $scopeid,
                'yearofstudy' => $scope === 'student' ? 2 : 1,
                'semestersequence' => $semester,
                'academicyearid' => $ids['year27'],
                'semesterid' => $ids['sem' . $semester],
                'startdate' => 0,
                'enddate' => 0,
                'active' => 1,
                'reason' => 'test',
                'modifiedby' => 0,
                'timecreated' => $now,
                'timemodified' => $now,
            ]);
        }
        $this->assertSame(3, academic_period_resolver::for_student($ids['januaryuser'], $now)['semestersequence']);
        $dashboard = student_context_helper::get_for_user($ids['januaryuser']);
        $this->assertSame('2', $dashboard['profile']['year_of_study']);
        $this->assertSame('Semester 3', $dashboard['profile']['semester']);
        $DB->set_field('local_btiportal_period_override', 'active', 0, ['scope' => 'student', 'scopeid' => $ids['januaryuser']]);
        $this->assertSame(2, academic_period_resolver::for_student($ids['januaryuser'], $now)['semestersequence']);
    }

    private function create_period_fixtures(int $now): array {
        global $DB;
        $year26 = $DB->insert_record('local_btiportal_academic_year', (object)[
            'name' => '2026/2027', 'code' => 'AY26-' . $now,
            'startdate' => strtotime('2026-09-01 UTC'), 'enddate' => strtotime('2027-08-31 UTC'),
            'status' => 'active', 'iscurrent' => 1, 'timecreated' => $now, 'timemodified' => $now,
        ]);
        $year27 = $DB->insert_record('local_btiportal_academic_year', (object)[
            'name' => '2027/2028', 'code' => 'AY27-' . $now,
            'startdate' => strtotime('2027-01-01 UTC'), 'enddate' => strtotime('2027-12-31 UTC'),
            'status' => 'upcoming', 'iscurrent' => 0, 'timecreated' => $now, 'timemodified' => $now,
        ]);
        $sem1 = $DB->insert_record('local_btiportal_semester', (object)[
            'academicyearid' => $year27, 'name' => 'Semester 1', 'code' => 'AY27-S1-' . $now,
            'sequence' => 1, 'startdate' => strtotime('2027-01-05 Africa/Nairobi'), 'enddate' => strtotime('2027-04-30 Africa/Nairobi'),
            'status' => 'upcoming', 'iscurrent' => 0, 'timecreated' => $now, 'timemodified' => $now,
        ]);
        $sem2 = $DB->insert_record('local_btiportal_semester', (object)[
            'academicyearid' => $year26, 'name' => 'Semester 2', 'code' => 'AY26-S2-' . $now,
            'sequence' => 2, 'startdate' => strtotime('2026-11-01 UTC'), 'enddate' => strtotime('2027-04-30 UTC'),
            'status' => 'active', 'iscurrent' => 0, 'timecreated' => $now, 'timemodified' => $now,
        ]);
        $sem3 = $DB->insert_record('local_btiportal_semester', (object)[
            'academicyearid' => $year26, 'name' => 'Semester 3', 'code' => 'AY26-S3-' . $now,
            'sequence' => 3, 'startdate' => strtotime('2026-12-01 UTC'), 'enddate' => strtotime('2027-02-28 UTC'),
            'status' => 'active', 'iscurrent' => 1, 'timecreated' => $now, 'timemodified' => $now,
        ]);
        $januarysemester2start = strtotime('2027-06-01 Africa/Nairobi');
        $januarysemester2 = $DB->insert_record('local_btiportal_semester', (object)[
            'academicyearid' => $year27, 'name' => 'Semester 2', 'code' => 'AY27-S2-' . $now,
            'sequence' => 2, 'startdate' => $januarysemester2start, 'enddate' => strtotime('2027-08-31 Africa/Nairobi'),
            'status' => 'upcoming', 'iscurrent' => 0, 'timecreated' => $now, 'timemodified' => $now,
        ]);
        $programmeid = $DB->insert_record('local_btiportal_programme', (object)[
            'code' => 'APR-' . $now, 'name' => 'Academic period test', 'departmentid' => 0,
            'duration' => 2, 'durationunit' => 'years', 'status' => 'active', 'timecreated' => $now, 'timemodified' => $now,
        ]);
        $curriculum = curriculum_helper::create([
            'programmeid' => $programmeid,
            'code' => 'APR-CURR-' . $now,
            'name' => 'Academic period test curriculum',
            'version' => 'test-' . $now,
            'status' => 'active',
        ]);
        $this->assertTrue($curriculum['ok']);
        $curriculumid = (int)$curriculum['record']['id'];
        $curriculumyear = curriculum_structure_helper::create_year([
            'curriculumid' => $curriculumid,
            'yearnumber' => 1,
            'name' => 'Year 1',
            'status' => 'active',
        ]);
        $this->assertTrue($curriculumyear['ok']);
        $curriculumyearid = (int)$curriculumyear['record']['id'];
        $curriculumsemester1 = curriculum_structure_helper::create_semester([
            'curriculumyearid' => $curriculumyearid,
            'semesternumber' => 1,
            'name' => 'Semester 1',
            'status' => 'active',
        ]);
        $this->assertTrue($curriculumsemester1['ok']);
        $curriculumsemester2 = curriculum_structure_helper::create_semester([
            'curriculumyearid' => $curriculumyearid,
            'semesternumber' => 2,
            'name' => 'Semester 2',
            'status' => 'active',
        ]);
        foreach ([1 => 'JAN101', 2 => 'JUL201'] as $sequence => $code) {
            $course = $this->getDataGenerator()->create_course([
                'fullname' => 'Academic period ' . $code,
                'shortname' => $code . '-' . $now,
            ]);
            $sectionid = (int)$DB->get_field('course_sections', 'id', ['course' => (int)$course->id, 'section' => 0]);
            $unitid = $DB->insert_record('local_btiportal_course_unit', (object)[
                'code' => $code,
                'name' => 'Test unit ' . $code,
                'description' => '',
                'programmeid' => $programmeid,
                'curriculumid' => $curriculumid,
                'yearofstudy' => 1,
                'semestersequence' => $sequence,
                'courseid' => (int)$course->id,
                'sectionid' => $sectionid,
                'credithours' => 3,
                'unittype' => 'core',
                'status' => 'active',
                'isrequired' => 1,
                'imageurl' => '',
                'timecreated' => $now,
                'timemodified' => $now,
                'createdby' => 0,
                'modifiedby' => 0,
            ]);
            $assignment = curriculum_unit_helper::add_unit_to_curriculum(
                (int)$unitid,
                $curriculumid,
                1,
                $sequence,
                0,
                'core',
                1
            );
            $this->assertTrue($assignment['ok']);
        }
        $januaryintake = $this->create_intake($programmeid, 'January 2027', $now);
        $julyintake = $this->create_intake($programmeid, 'July 2026', $now);
        $januarystart = strtotime('2027-01-05 Africa/Nairobi');
        $this->create_schedule($januaryintake, 1, 1, $year27, $sem1, $januarystart, strtotime('2027-04-30 Africa/Nairobi'), $now);
        $this->create_schedule($januaryintake, 1, 2, $year27, $januarysemester2, $januarysemester2start, strtotime('2027-08-31 Africa/Nairobi'), $now);
        $this->create_schedule($julyintake, 1, 1, $year26, $sem2, strtotime('2026-07-01 UTC'), strtotime('2026-10-31 UTC'), $now);
        $this->create_schedule($julyintake, 1, 2, $year26, $sem2, strtotime('2026-11-01 UTC'), strtotime('2027-04-30 UTC'), $now);
        $januaryuser = $this->create_student($programmeid, $curriculumid, $curriculumyearid, (int)$curriculumsemester1['record']['id'], $januaryintake, $year26, $sem3, $now);
        $julyuser = $this->create_student($programmeid, $curriculumid, $curriculumyearid, (int)$curriculumsemester1['record']['id'], $julyintake, $year26, $sem3, $now);
        return compact('year26', 'year27', 'sem1', 'sem2', 'sem3', 'januarysemester2start', 'programmeid', 'curriculumid', 'januaryintake', 'julyintake', 'januaryuser', 'julyuser', 'januarystart');
    }

    private function create_intake(int $programmeid, string $name, int $now): int {
        global $DB;
        return (int)$DB->insert_record('local_btiportal_programme_cohort', (object)[
            'programmeid' => $programmeid, 'moodlecohortid' => 0, 'name' => $name,
            'startdate' => strtotime('2027-01-05 Africa/Nairobi'), 'enddate' => strtotime('2027-12-31 UTC'),
            'status' => 'open', 'registrationfeeamount' => 0, 'initialcoursefeeamount' => 0,
            'paymentarrangement' => '', 'deliverymode' => '', 'academicyearid' => 0, 'semesterid' => 0,
            'timecreated' => $now, 'timemodified' => $now,
        ]);
    }

    private function create_schedule(int $intakeid, int $year, int $sequence, int $ayid, int $semid, int $start, int $end, int $now): void {
        global $DB;
        $DB->insert_record('local_btiportal_intake_period', (object)[
            'programmecohortid' => $intakeid, 'yearofstudy' => $year, 'semestersequence' => $sequence,
            'academicyearid' => $ayid, 'semesterid' => $semid, 'startdate' => $start, 'enddate' => $end,
            'timecreated' => $now, 'timemodified' => $now,
        ]);
    }

    private function create_student(int $programmeid, int $curriculumid, int $curriculumyearid, int $curriculumsemesterid, int $intakeid, int $ayid, int $semid, int $now): int {
        global $DB;
        $user = $this->getDataGenerator()->create_user();
        $DB->insert_record('local_btiportal_student_profile', (object)[
            'userid' => (int)$user->id, 'schoolid' => 0, 'departmentid' => 0, 'programmeid' => $programmeid,
            'curriculumid' => $curriculumid, 'curriculumyearid' => $curriculumyearid, 'curriculumsemesterid' => $curriculumsemesterid,
            'academicyearid' => $ayid, 'semesterid' => $semid,
            'admissiondate' => $now, 'admissionstatus' => 'active', 'academicstatus' => 'active',
            'expectedcompletion' => 0, 'status' => 'active', 'programmecohortid' => $intakeid,
            'timecreated' => $now, 'timemodified' => $now,
        ]);
        return (int)$user->id;
    }
}
