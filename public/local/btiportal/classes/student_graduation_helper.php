<?php
namespace local_btiportal;

defined('MOODLE_INTERNAL') || die();

/** Review academic completion and record an authorised graduation decision. */
class student_graduation_helper {
    /** Short courses: lowest average, in percent, that counts as finishing. Certificates use the same mark. */
    public const SHORT_COURSE_PASS = 60.0;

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
        array_push($issues, ...fee_clearance_helper::issues($userid, $profile));
        $courses = [];
        if (short_course_run_helper::is_short_programme((int)$profile['programmeid'])) {
            $run = short_course_run_helper::get_for_intake((int)$intake['id']);
            // The profile's intake is the admission record: students added by hand have no website application.
            if ($run) {
                $issue = self::short_course_issue($userid, (int)$run['courseid']);
                $units[] = ['name' => $intake['name'], 'complete' => $issue === ''];
                if ($issue !== '') {
                    $issues[] = $issue;
                }
            }
        } else {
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
        if (!$courses && !$units && !short_course_run_helper::is_short_programme((int)$profile['programmeid'])) {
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

    /**
     * Why a short-course student has not finished, or an empty string. Every visible assignment and quiz must be
     * graded, including a zero for work never handed in, and the average must reach the pass mark. Marks are read
     * straight from the gradebook because staff pages call this after their header is printed.
     */
    private static function short_course_issue(int $userid, int $courseid): string {
        global $DB, $CFG;
        require_once($CFG->libdir . '/gradelib.php');
        $context = $courseid > 1 ? \context_course::instance($courseid, IGNORE_MISSING) : false;
        if (!$context || !is_enrolled($context, $userid)) {
            return 'The student is not enrolled in the intake class.';
        }
        grade_regrade_final_grades($courseid);
        $items = $DB->get_records_sql(
            "SELECT i.id, i.itemmodule, i.iteminstance, i.grademax, g.finalgrade
               FROM {grade_items} i
          LEFT JOIN {grade_grades} g ON g.itemid = i.id AND g.userid = :userid
              WHERE i.courseid = :courseid AND i.itemtype = 'mod' AND i.itemnumber = 0
                    AND i.itemmodule IN ('assign', 'quiz') AND i.gradetype = :gradetype AND i.grademax > 0",
            ['userid' => $userid, 'courseid' => $courseid, 'gradetype' => GRADE_TYPE_VALUE]
        );
        $modules = get_fast_modinfo($courseid)->get_instances();
        $unmarked = quiz_grading_helper::pending_quiz_ids_for_user($userid);
        $total = 0;
        $marks = [];
        foreach ($items as $item) {
            $cm = $modules[$item->itemmodule][$item->iteminstance] ?? null;
            if (!$cm || !$cm->visible || $cm->deletioninprogress) {
                continue;
            }
            $total++;
            if ($item->finalgrade !== null
                    && !($item->itemmodule === 'quiz' && isset($unmarked[(int)$item->iteminstance]))) {
                $marks[] = (float)$item->finalgrade / (float)$item->grademax * 100;
            }
        }
        if ($total === 0) {
            return 'The intake class has no graded assessments yet.';
        }
        if (count($marks) < $total) {
            return ($total - count($marks)) . ' of ' . $total . ' assessments still need a grade.';
        }
        $average = round(array_sum($marks) / count($marks), 4);
        return $average < self::SHORT_COURSE_PASS
            ? 'The average is ' . floor($average * 100) / 100 . '%. Graduation needs at least ' . self::SHORT_COURSE_PASS . '%.'
            : '';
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
