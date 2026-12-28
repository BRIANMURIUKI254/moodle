<?php
namespace local_btiportal;

defined('MOODLE_INTERNAL') || die();

/** Portal role selection for lecturers created before their first teaching assignment. */
final class portal_role_helper_test extends \advanced_testcase {
    public function test_active_department_lecturer_gets_instructor_portal_before_course_assignment(): void {
        global $DB;
        $this->resetAfterTest(true);
        $now = time();
        $user = $this->getDataGenerator()->create_user();
        $departmentid = $DB->insert_record('local_btiportal_department', (object)[
            'schoolid' => 0,
            'code' => 'PORTAL-ROLE-' . $user->id,
            'name' => 'Portal role test department',
            'description' => '',
            'status' => 'active',
            'timecreated' => $now,
            'timemodified' => $now,
            'usermodified' => 0,
        ]);
        $assignment = lecturer_department_helper::assign([
            'userid' => (int)$user->id,
            'departmentid' => $departmentid,
            'membershiprole' => 'member',
            'status' => 'active',
            'timestart' => $now,
        ]);
        $this->assertTrue($assignment['ok']);

        $role = portal_role_helper::resolve_for_user((int)$user->id);
        $this->assertTrue($role['isinstructor']);
        $this->assertSame('instructor', $role['portalrole']);
        $this->assertFalse($role['hasteachingsections']);
    }
}
