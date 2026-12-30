<?php
namespace local_btiportal;

defined('MOODLE_INTERNAL') || die();

/** Verify intake-specific scheduling without semester course units. */
final class timetable_short_course_test extends \advanced_testcase {
    public function test_weekly_rule_expands_only_selected_days(): void {
        $start = strtotime('2027-01-04 09:00:00');
        $entry = [
            'startdate' => $start, 'enddate' => strtotime('2027-01-10 09:00:00'),
            'starttime' => $start, 'endtime' => strtotime('2027-01-04 10:00:00'),
            'recurrence' => 'Mon,Wed',
        ];
        $occurrences = array_values(timetable_occurrence_helper::occurrences($entry));
        $this->assertCount(2, $occurrences);
        $this->assertSame('Mon', date('D', $occurrences[0]['start']));
        $this->assertSame('Wed', date('D', $occurrences[1]['start']));
        $this->assertSame(HOURSECS, $occurrences[1]['end'] - $occurrences[1]['start']);
    }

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
        $start = strtotime('2020-01-01 12:00:00');
        $end = strtotime('2020-02-01 12:00:00');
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
            'sessiondate' => $start, 'starttime' => strtotime('2020-01-01 09:00:00'),
            'endtime' => strtotime('2020-01-01 10:00:00'),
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
        $input['sessiondate'] = strtotime('2020-03-01 12:00:00');
        $result = $parse->invoke(null, $input);
        $this->assertSame([], $result['errors'], 'Teaching sessions may continue beyond the intake end date.');
        $input['sessiondate'] = strtotime('2019-12-31 12:00:00');
        $result = $parse->invoke(null, $input);
        $this->assertContains('startdate', array_column($result['errors'], 'field'));

        $input['sessiondate'] = $start;
        $input['status'] = 'published';
        // A restored intake course may not include its manual enrolment instance.
        $DB->delete_records('enrol', ['courseid' => $course->id, 'enrol' => 'manual']);
        $this->setAdminUser();
        $saved = timetable_helper::create($input, (int)get_admin()->id);
        $this->assertTrue($saved['ok'], json_encode($saved['errors'] ?? []));
        $this->assertTrue($DB->record_exists('enrol', ['courseid' => $course->id, 'enrol' => 'manual']));
        $this->assertTrue(lecturer_teaching_helper::user_teaches_short_course($lecturer->id, $course->id));
        // An administrator can assign a run without a timetable, and take it away again.
        $second = $this->getDataGenerator()->create_user();
        $this->assertFalse(lecturer_teaching_helper::user_teaches_short_course($second->id, $course->id));
        $this->assertTrue(lecturer_teaching_helper::assign_moodle_course($second->id, $course->id)['ok']);
        $this->assertTrue(lecturer_teaching_helper::user_teaches_short_course($second->id, $course->id));
        $this->assertCount(1, lecturer_teaching_helper::list_moodle_teaching_courses($second->id));
        // The lecturer may mark work in any topic of this run, but not in another course.
        $topic = (int)$DB->get_field('course_sections', 'id', ['course' => $course->id, 'section' => 1], MUST_EXIST);
        $othertopic = (int)$DB->get_field('course_sections', 'id', ['course' => $othercourse->id, 'section' => 1], MUST_EXIST);
        $this->assertTrue(gradebook_helper::user_is_unit_teacher($second->id, $course->id, $topic));
        $this->assertFalse(gradebook_helper::user_is_unit_teacher($second->id, $course->id, $othertopic));
        $this->assertFalse(gradebook_helper::user_is_unit_teacher($second->id, $othercourse->id, $othertopic));
        $this->assertTrue(lecturer_teaching_helper::remove_moodle_course($second->id, $course->id)['ok']);
        $this->assertFalse(lecturer_teaching_helper::user_teaches_short_course($second->id, $course->id));
        $this->assertFalse(gradebook_helper::user_is_unit_teacher($second->id, $course->id, $topic));
        $this->assertFalse(lecturer_teaching_helper::assign_moodle_course($second->id, $othercourse->id)['ok']);
        $sessions = timetable_helper::list_for_lecturer($lecturer->id, ['status' => 'published']);
        $this->assertSame((int)$saved['record']['id'], (int)$sessions[0]['id']);
        $this->assertSame(1, $DB->count_records('local_btiportal_lecture_event', [
            'timetableid' => $saved['record']['id'],
        ]));
        timetable_occurrence_helper::sync_calendar($saved['record']);
        $this->assertSame(1, $DB->count_records('local_btiportal_lecture_event', [
            'timetableid' => $saved['record']['id'],
        ]));
        $student = $this->getDataGenerator()->create_user();
        $roleid = $DB->get_field('role', 'id', ['shortname' => 'student'], MUST_EXIST);
        $this->getDataGenerator()->enrol_user($student->id, $course->id, $roleid);
        $DB->insert_record('local_btiportal_student_profile', (object)[
            'userid' => $student->id, 'schoolid' => 0, 'departmentid' => 0,
            'programmeid' => $programme, 'programmecohortid' => $intake,
            'curriculumid' => 0, 'curriculumyearid' => 0, 'curriculumsemesterid' => 0,
            'academicyearid' => 0, 'semesterid' => 0, 'expectedcompletion' => 0,
            'status' => 'active', 'admissionstatus' => 'active', 'academicstatus' => 'active',
            'admissiondate' => $now, 'timecreated' => $now, 'timemodified' => $now,
        ]);
        $date = strtotime('today', $start);
        $marked = lecture_attendance_helper::save($saved['record'], $date, [$student->id => 'present'], get_admin()->id);
        $this->assertTrue($marked['ok']);
        $this->assertSame(1, $DB->count_records('local_btiportal_lecture_attendance', [
            'timetableid' => $saved['record']['id'], 'userid' => $student->id,
        ]));
        $changed = $saved['record'];
        $changed['startdate'] = strtotime('2020-01-02 12:00:00');
        $this->assertNotNull(lecture_attendance_helper::validate_schedule_change($saved['record'], $changed));
        $cancelled = timetable_helper::cancel((int)$saved['record']['id'], (int)get_admin()->id);
        $this->assertTrue($cancelled['ok']);
        $this->assertSame(0, $DB->count_records('local_btiportal_lecture_event', [
            'timetableid' => $saved['record']['id'],
        ]));
    }
}
