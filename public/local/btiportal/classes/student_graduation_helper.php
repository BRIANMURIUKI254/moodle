<?php
namespace local_btiportal;

defined('MOODLE_INTERNAL') || die();

/** Review academic completion and record an authorised graduation decision. */
class student_graduation_helper {
    public static function review(int $userid): array {
        global $DB, $CFG;
        require_once($CFG->libdir . '/completionlib.php');
        require_once($CFG->libdir . '/gradelib.php');
        $profile = student_profile_helper::get_by_userid($userid);
        if (!$profile || empty($profile['programmecohortid'])) {
            return ['profile' => $profile, 'issues' => ['Student profile or assigned intake missing.'], 'units' => []];
        }
        $issues = [];
        $units = [];
        $intake = programme_cohort_helper::get((int)$profile['programmecohortid']);
        if (!$intake || (int)$intake['programmeid'] !== (int)$profile['programmeid']) {
            return ['profile' => $profile, 'issues' => ['Intake does not match the programme.'], 'units' => []];
        }
        if ($profile['academicstatus'] !== 'active') {
            $issues[] = 'Only active students can be recorded as graduated.';
        }
        $courses = [];
        if (short_course_run_helper::is_short_programme((int)$profile['programmeid'])) {
            $run = short_course_run_helper::get_for_intake((int)$intake['id']);
            // The profile's intake is the admission record: students added by hand have no website application.
            if (!$run) {
                $issues[] = 'The short-course intake has no saved fee and Moodle course.';
            } else {
                try {
                    $fees = short_course_payment_helper::summary($userid, (int)$intake['id']);
                    if ((int)$fees['amount'] <= 0 || (int)$fees['balance'] > 0) {
                        $issues[] = 'The short-course balance is not fully paid. Finance must resolve it first.';
                    }
                } catch (\DomainException $e) {
                    $issues[] = 'The short-course payments need a finance review first.';
                }
                $courses[] = ['name' => $intake['name'], 'courseid' => (int)$run['courseid']];
            }
        } else {
            $bills = student_semester_fees_helper::list_bills_for_user($userid);
            $billmap = [];
            foreach ($bills['items'] as $bill) {
                $billmap[$bill['academicyearid'] . ':' . $bill['semesterid']] = $bill;
            }
            $periods = $DB->get_records('local_btiportal_intake_period', ['programmecohortid' => $intake['id']]);
            if (!$periods) {
                $issues[] = 'Intake semester schedule is missing. Finance must confirm clearance.';
            }
            foreach ($periods as $period) {
                $bill = $billmap[$period->academicyearid . ':' . $period->semesterid] ?? null;
                if (!$bill || $bill['status'] !== 'Paid') {
                    $issues[] = 'Finance clearance is missing for study year ' . $period->yearofstudy
                        . ', semester ' . $period->semestersequence . '.';
                }
            }
            $tree = curriculum_delivery_helper::get_curriculum_delivery((int)$profile['curriculumid']);
            if (empty($tree['ok']) || empty($tree['record']['years'])) {
                $issues[] = 'Curriculum structure is missing.';
            } else {
                $lastyear = null;
                $lastsemester = null;
                foreach ($tree['record']['years'] as $year) {
                    if ($year['status'] !== 'active') {
                        continue;
                    }
                    foreach ($year['semesters'] as $semester) {
                        if ($semester['status'] !== 'active') {
                            continue;
                        }
                        if (!$lastyear || (int)$year['yearnumber'] > (int)$lastyear['yearnumber']
                                || ((int)$year['yearnumber'] === (int)$lastyear['yearnumber']
                                    && (int)$semester['semesternumber'] > (int)$lastsemester['semesternumber'])) {
                            $lastyear = $year;
                            $lastsemester = $semester;
                        }
                        $period = $DB->get_record('local_btiportal_intake_period', [
                            'programmecohortid' => (int)$intake['id'],
                            'yearofstudy' => (int)$year['yearnumber'],
                            'semestersequence' => (int)$semester['semesternumber'],
                        ], '*', IGNORE_MISSING);
                        $confirmed = [];
                        if ($period) {
                            foreach (elective_helper::list_student_selections($userid,
                                    (int)$period->academicyearid, (int)$period->semesterid, 'confirmed') as $selection) {
                                $confirmed[(int)$selection['courseunitid']] = true;
                            }
                        }
                        foreach (elective_helper::list_groups((int)$profile['curriculumid'],
                                (int)$year['yearnumber'], (int)$semester['semesternumber'], 'active') as $group) {
                            $selected = [];
                            foreach ($group['units'] ?? [] as $groupunit) {
                                $unitid = (int)$groupunit['courseunitid'];
                                if (isset($confirmed[$unitid])) {
                                    $selected[] = $unitid;
                                }
                            }
                            $validation = elective_helper::validate_group_selection($group, $selected);
                            if (!$validation['ok']) {
                                $issues[] = 'Confirmed elective selections do not meet the configured requirements for '
                                    . $group['name'] . '.';
                            }
                        }
                        foreach ($semester['courseunits'] as $unit) {
                            $required = ($unit['requirementtype'] ?? 'required') === 'required';
                            if (!$required && !isset($confirmed[(int)$unit['id']])) {
                                continue;
                            }
                            $unit['yearofstudy'] = (int)$year['yearnumber'];
                            $unit['semestersequence'] = (int)$semester['semesternumber'];
                            $courses[] = ['name' => $unit['name'],
                                'courseid' => intake_offering_helper::course_for_student_unit($userid, $unit)];
                        }
                    }
                }
                if (!$lastyear || (int)$profile['curriculumyearid'] !== (int)$lastyear['id']
                        || (int)$profile['curriculumsemesterid'] !== (int)$lastsemester['id']) {
                    $issues[] = 'Student is not in the final active curriculum semester.';
                }
            }
        }
        if (!$courses) {
            $issues[] = 'No required courses were found for this programme.';
        }
        foreach ($courses as $course) {
            $record = $course['courseid'] > 1 ? $DB->get_record('course', ['id' => $course['courseid']]) : false;
            $complete = false;
            if ($record) {
                $completion = new \completion_info($record);
                $complete = $completion->is_enabled() && $completion->is_course_complete($userid);
                $gradeitem = \grade_item::fetch(['courseid' => $course['courseid'], 'itemtype' => 'course']);
                if ($complete && $gradeitem && (float)$gradeitem->gradepass > 0) {
                    $grade = grade_get_course_grade($userid, $course['courseid']);
                    $complete = $grade && isset($grade->grade) && (float)$grade->grade >= (float)$gradeitem->gradepass;
                }
            }
            $units[] = ['name' => $course['name'], 'complete' => $complete];
            if (!$complete) {
                $issues[] = 'Course completion is missing for ' . $course['name'] . '.';
            }
        }
        return ['profile' => $profile, 'issues' => $issues, 'units' => $units];
    }

    public static function record(int $userid, int $actorid, string $reference): array {
        global $DB;
        if (trim($reference) === '') {
            return ['ok' => false, 'message' => 'An academic approval reference is required.'];
        }
        $lock = \core\lock\lock_config::get_lock_factory('local_btiportal_intake_cohort')
            ->get_lock('graduation_' . $userid, 30);
        if (!$lock) {
            return ['ok' => false, 'message' => 'Another graduation review is in progress.'];
        }
        try {
            $review = self::review($userid);
            if ($review['issues']) {
                return ['ok' => false, 'message' => implode(' ', $review['issues'])];
            }
            $profile = $review['profile'];
            $transaction = $DB->start_delegated_transaction();
            try {
                $updated = student_profile_helper::update((int)$profile['id'], [
                    'academicstatus' => 'completed', 'admissionstatus' => 'completed',
                ], $actorid);
                if (!$updated['ok']) {
                    throw new \moodle_exception('invalidparameter');
                }
                $history = student_academic_history_helper::create(array_merge(
                    ['userid' => $userid, 'actiontype' => 'graduation', 'approvalstatus' => 'recorded',
                        'approvedby' => $actorid, 'enrolmentpolicy' => 'preserve',
                        'reason' => 'Academic graduation approval', 'notes' => trim($reference)],
                    student_academic_history_helper::snapshot_from_profile($profile),
                    student_academic_history_helper::snapshot_new_from_profile($updated['record'])
                ), $actorid);
                if (!$history['ok']) {
                    throw new \moodle_exception('invalidparameter');
                }
                graduation_delivery_helper::enqueue((int)$history['record']['id'], $userid,
                    (int)$profile['programmecohortid']);
                $transaction->allow_commit();
            } catch (\Throwable $e) {
                $transaction->rollback($e);
                throw $e;
            }
            return ['ok' => true, 'message' => 'Graduation recorded.'];
        } finally {
            $lock->release();
        }
    }
}
