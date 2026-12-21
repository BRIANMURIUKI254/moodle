<?php
namespace local_btiportal;

defined('MOODLE_INTERNAL') || die();

/** Verify intake-specific scheduling without semester course units. */
final class timetable_short_course_test extends \advanced_testcase {
    public function test_short_course_session_uses_intake_run_and_dates(): void {
        global $DB;
        $this->resetAfterTest(true);
        $now = time();
        $programme = $DB->insert_record('local_btiportal_programme', (object)[
            'code' => 'SCHED-SC', 'name' => 'Short course', 'departmentid' => 0,
            'duration' => 6, 'durationunit' => 'months', 'status' => 'active',
            'timecreated' => $now, 'timemodified' => $now,
        ]);
        $department = $DB->insert_record('local_btiportal_department', (object)[
            'schoolid' => 0, 'code' => 'SCHED', 'name' => 'Scheduling', 'description' => '',
            'status' => 'active', 'timecreated' => $now, 'timemodified' => $now, 'usermodified' => 0,
        ]);
        $start = strtotime('2027-01-01 12:00:00');
        $end = strtotime('2027-02-01 12:00:00');
        $intake = $DB->insert_record('local_btiportal_programme_cohort', (object)[
            'programmeid' => $programme, 'name' => 'January', 'moodlecohortid' => 0,
            'startdate' => $start, 'enddate' => $end, 'status' => 'open',
            'registrationfeeamount' => 0, 'initialcoursefeeamount' => 0, 'paymentarrangement' => '',
            'deliverymode' => '', 'academicyearid' => 0, 'semesterid' => 0,
            'timecreated' => $now, 'timemodified' => $now,
        ]);
        $course = $this->getDataGenerator()->create_course();
        $lecturer = $this->getDataGenerator()->create_user();
        $DB->insert_record('local_btiportal_short_course_run', (object)[
            'programmecohortid' => $intake, 'courseid' => $course->id, 'mastercourseid' => 0,
            'totalfeeamount' => 400, 'depositamount' => 200, 'currency' => 'KES',
            'timecreated' => $now, 'timemodified' => $now,
        ]);
        $parse = new \ReflectionMethod(timetable_helper::class, 'parse_input');
        $input = [
            'departmentid' => $department, 'programmecohortid' => $intake, 'lecturerid' => $lecturer->id,
            'sessiondate' => $start, 'starttime' => strtotime('2027-01-01 09:00:00'),
            'endtime' => strtotime('2027-01-01 10:00:00'),
        ];
        $result = $parse->invoke(null, $input);
        $this->assertSame([], $result['errors']);
        $this->assertSame((int)$course->id, $result['data']['moodlecourseid']);
        $this->assertSame(0, $result['data']['semesterid']);
        $othercourse = $this->getDataGenerator()->create_course();
        $result = $parse->invoke(null, $input + ['moodlecourseid' => $othercourse->id]);
        $this->assertContains('moodlecourseid', array_column($result['errors'], 'field'));
        $result = $parse->invoke(null, array_merge($input, ['lecturerid' => 0]));
        $this->assertContains('lecturerid', array_column($result['errors'], 'field'));
        $input['sessiondate'] = strtotime('2027-03-01 12:00:00');
        $result = $parse->invoke(null, $input);
        $this->assertContains('startdate', array_column($result['errors'], 'field'));

        $input['sessiondate'] = $start;
        $input['status'] = 'published';
        $this->setAdminUser();
        $saved = timetable_helper::create($input, (int)get_admin()->id);
        $this->assertTrue($saved['ok'], json_encode($saved['errors'] ?? []));
        $this->assertTrue(lecturer_teaching_helper::user_teaches_short_course($lecturer->id, $course->id));
        $sessions = timetable_helper::list_for_lecturer($lecturer->id, ['status' => 'published']);
        $this->assertSame((int)$saved['record']['id'], (int)$sessions[0]['id']);
    }
}
