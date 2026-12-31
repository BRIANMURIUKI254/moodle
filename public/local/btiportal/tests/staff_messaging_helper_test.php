<?php
namespace local_btiportal;

defined('MOODLE_INTERNAL') || die();

/**
 * @covers \local_btiportal\staff_messaging_helper
 */
final class staff_messaging_helper_test extends \advanced_testcase {
    public function test_lecturers_and_department_leaders_can_message_each_other(): void {
        global $DB;
        $this->resetAfterTest(true);
        $now = time();
        $department = $DB->insert_record('local_btiportal_department', (object)[
            'schoolid' => 0, 'code' => 'MSG', 'name' => 'Messaging', 'description' => '',
            'status' => 'active', 'timecreated' => $now, 'timemodified' => $now, 'usermodified' => 0,
        ]);
        $member = function (string $role, int $departmentid) use ($DB, $now): int {
            $user = $this->getDataGenerator()->create_user();
            $DB->insert_record('local_btiportal_lecturer_dept', (object)[
                'userid' => $user->id, 'departmentid' => $departmentid, 'membershiprole' => $role,
                'isprimary' => 1, 'isdepartmentleader' => 0, 'timestart' => 0, 'timeend' => 0,
                'status' => 'active', 'timecreated' => $now, 'timemodified' => $now, 'usermodified' => 0,
            ]);
            return (int)$user->id;
        };
        $head = $member('head', $department);
        $lecturer = $member('member', $department);
        $outsider = $member('member', $department + 1000);
        $student = (int)$this->getDataGenerator()->create_user()->id;

        $this->assertTrue(staff_messaging_helper::can_message($lecturer, $head));
        $this->assertTrue(staff_messaging_helper::can_message($head, $lecturer));
        $this->assertFalse(staff_messaging_helper::can_message($head, $outsider));
        $this->assertFalse(staff_messaging_helper::can_message($lecturer, $student));

        // A lecturer can write to a student on a course they teach.
        $course = $this->getDataGenerator()->create_course();
        $this->getDataGenerator()->enrol_user($lecturer, $course->id, 'editingteacher');
        $this->getDataGenerator()->enrol_user($student, $course->id, 'student');
        $this->assertTrue(staff_messaging_helper::can_message($lecturer, $student));

        $this->preventResetByRollback();
        $sink = $this->redirectMessages();
        $this->assertTrue(staff_messaging_helper::send($lecturer, $head, 'Hello'));
        $this->assertFalse(staff_messaging_helper::send($lecturer, $head, '  '));
        $this->assertCount(1, $sink->get_messages());
        $sink->close();

        $this->setUser($lecturer);
        $contacts = array_column(staff_messaging_helper::list_contacts($lecturer), 'staffrole', 'id');
        $this->assertSame('department_leader', $contacts[$head]);
        $this->assertArrayNotHasKey($outsider, $contacts);
    }
}
