<?php
// Read-only Phase 1 audit for intake/course-unit offering design.
// Run in the Moodle container:
// docker exec moodle-app php /var/www/html/public/local/btiportal/cli/intake_offering_phase1_audit.php
// This script issues SELECT statements only. It does not assign, migrate, or update records.

define('CLI_SCRIPT', true);
require('/var/www/html/config.php');
require_once($CFG->libdir . '/clilib.php');

global $DB, $CFG;

/** Check table presence with a SELECT against the MySQL/MariaDB catalog. */
function phase1_audit_table_exists(string $shortname): bool {
    global $DB, $CFG;
    return (int)$DB->get_field_sql(
        'SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = ?',
        [$CFG->prefix . $shortname]
    ) > 0;
}

/** Check column presence with a SELECT against the MySQL/MariaDB catalog. */
function phase1_audit_column_exists(string $shortname, string $column): bool {
    global $DB, $CFG;
    return (int)$DB->get_field_sql(
        'SELECT COUNT(*) FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = ? AND column_name = ?',
        [$CFG->prefix . $shortname, $column]
    ) > 0;
}

/** Return a SELECT count, or null when the optional table is absent. */
function phase1_audit_count(string $shortname): ?int {
    global $DB;
    if (!phase1_audit_table_exists($shortname)) {
        return null;
    }
    return (int)$DB->get_field_sql('SELECT COUNT(*) FROM {' . $shortname . '}');
}

/** Print one JSON row. Queries below deliberately select no email/phone/credential/link fields. */
function phase1_audit_row(array $row): void {
    cli_writeln(json_encode($row, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
}

/** Convert a Unix timestamp to an unambiguous UTC date string. */
function phase1_audit_date(int $timestamp): string {
    return $timestamp > 0 ? gmdate('Y-m-d\TH:i:s\Z', $timestamp) : '';
}

cli_writeln('BTI intake offering audit — READ ONLY (SELECT statements only)');
cli_writeln('No records will be assigned, migrated, inserted, updated, or deleted.');

$pluginversion = null;
if (phase1_audit_table_exists('config_plugins')) {
    $pluginversion = $DB->get_field_sql(
        "SELECT value FROM {config_plugins} WHERE plugin = ? AND name = ?",
        ['local_btiportal', 'version']
    );
}
cli_writeln('');
cli_writeln('PLUGIN');
cli_writeln('installed_version=' . ($pluginversion === false || $pluginversion === null ? 'not found' : (string)$pluginversion));

cli_writeln('');
cli_writeln('TEACHER ASSIGNMENT COUNTS');
foreach (['local_btiportal_course_unit_teacher', 'local_btiportal_unit'] as $table) {
    $count = phase1_audit_count($table);
    cli_writeln($table . '=' . ($count === null ? 'MISSING' : (string)$count));
}

$teacherTablesReady = phase1_audit_table_exists('local_btiportal_course_unit_teacher')
    && phase1_audit_table_exists('local_btiportal_unit')
    && phase1_audit_table_exists('local_btiportal_course_unit');
$legacyOnly = [];
if ($teacherTablesReady
    && phase1_audit_column_exists('local_btiportal_course_unit_teacher', 'status')) {
    $legacyOnly = $DB->get_records_sql(
        "SELECT old.id AS oldmappingid, old.courseid, old.sectionid, old.teacheruserid,
                CONCAT_WS(' ', usr.firstname, usr.lastname) AS lecturername,
                cu.id AS courseunitid, cu.code AS unitcode, cu.name AS unitname,
                old.timecreated
           FROM {local_btiportal_unit} old
      LEFT JOIN {local_btiportal_course_unit} cu
             ON cu.courseid = old.courseid AND cu.sectionid = old.sectionid
      LEFT JOIN {local_btiportal_course_unit_teacher} newer
             ON newer.courseunitid = cu.id AND newer.userid = old.teacheruserid
            AND newer.status = 'active'
      LEFT JOIN {user} usr ON usr.id = old.teacheruserid AND usr.deleted = 0
          WHERE old.teacheruserid > 0 AND newer.id IS NULL
       ORDER BY old.courseid, old.sectionid, old.id"
    );
    cli_writeln('legacy_mappings_only_in_old_table=' . count($legacyOnly));
} else {
    cli_writeln('legacy_mappings_only_in_old_table=not available (required table/column missing)');
}

cli_writeln('LEGACY-ONLY TEACHER MAPPING PREVIEW (review only; no migration)');
foreach ($legacyOnly as $row) {
    phase1_audit_row([
        'old_mapping_id' => (int)$row->oldmappingid,
        'course_id' => (int)$row->courseid,
        'section_id' => (int)$row->sectionid,
        'course_unit_id' => (int)($row->courseunitid ?? 0),
        'unit_code' => (string)($row->unitcode ?? ''),
        'unit_name' => (string)($row->unitname ?? ''),
        'lecturer_user_id' => (int)$row->teacheruserid,
        'lecturer_name' => trim((string)($row->lecturername ?? '')),
        'review' => 'Legacy-only mapping; intake/period must be confirmed by an administrator',
    ]);
}

cli_writeln('ACTIVE ACADEMIC TEACHER ASSIGNMENTS WITHOUT AN INTAKE KEY');
if (phase1_audit_table_exists('local_btiportal_course_unit_teacher')
    && phase1_audit_table_exists('local_btiportal_course_unit')
    && phase1_audit_column_exists('local_btiportal_course_unit_teacher', 'academicyearid')
    && phase1_audit_column_exists('local_btiportal_course_unit_teacher', 'semesterid')) {
    $academicTeacherRows = $DB->get_records_sql(
        "SELECT t.id, t.courseunitid, t.userid, t.teachingrole, t.isprimary,
                t.academicyearid, t.semesterid, t.timeassigned,
                cu.code AS unitcode, cu.name AS unitname,
                CONCAT_WS(' ', usr.firstname, usr.lastname) AS lecturername
           FROM {local_btiportal_course_unit_teacher} t
           JOIN {local_btiportal_course_unit} cu ON cu.id = t.courseunitid
      LEFT JOIN {user} usr ON usr.id = t.userid AND usr.deleted = 0
          WHERE t.status = 'active'
       ORDER BY cu.code, usr.lastname, usr.firstname, t.id"
    );
    cli_writeln('active_assignment_count=' . count($academicTeacherRows));
    foreach ($academicTeacherRows as $row) {
        phase1_audit_row([
            'assignment_id' => (int)$row->id,
            'course_unit_id' => (int)$row->courseunitid,
            'unit_code' => (string)$row->unitcode,
            'unit_name' => (string)$row->unitname,
            'lecturer_user_id' => (int)$row->userid,
            'lecturer_name' => trim((string)($row->lecturername ?? '')),
            'teaching_role' => (string)$row->teachingrole,
            'primary' => (int)$row->isprimary,
            'academic_year_id' => (int)$row->academicyearid,
            'semester_id' => (int)$row->semesterid,
            'intake_scope' => 'No intake field exists on this assignment; confirm intended intake(s)',
        ]);
    }
} else {
    cli_writeln('active_assignment_count=not available (required table/columns missing)');
}

cli_writeln('');
cli_writeln('TIMETABLE SESSIONS WITH NO INTAKE (programmecohortid=0)');
$zeroIntakeSessions = [];
if (phase1_audit_table_exists('local_btiportal_timetable')
    && phase1_audit_column_exists('local_btiportal_timetable', 'programmecohortid')) {
    $yearSelect = phase1_audit_column_exists('local_btiportal_timetable', 'academicyearid')
        ? 't.academicyearid' : '0 AS academicyearid';
    $semesterSelect = phase1_audit_column_exists('local_btiportal_timetable', 'semesterid')
        ? 't.semesterid' : '0 AS semesterid';
    $zeroIntakeSessions = $DB->get_records_sql(
        "SELECT t.id, t.programmeid, t.courseunitid, t.lecturerid, {$yearSelect}, {$semesterSelect}, t.sessiondate,
                t.starttime, t.endtime, t.recurrence, t.status,
                cu.code AS unitcode, cu.name AS unitname,
                CONCAT_WS(' ', usr.firstname, usr.lastname) AS lecturername
           FROM {local_btiportal_timetable} t
      LEFT JOIN {local_btiportal_course_unit} cu ON cu.id = t.courseunitid
      LEFT JOIN {user} usr ON usr.id = t.lecturerid AND usr.deleted = 0
          WHERE t.programmecohortid = 0
       ORDER BY t.sessiondate, t.starttime, t.id"
    );
    cli_writeln('count=' . count($zeroIntakeSessions));
} else {
    cli_writeln('count=not available (timetable table or intake column missing)');
}

// Candidate periods are used only to produce a review preview. They are never written back.
$intakePeriods = [];
if (phase1_audit_table_exists('local_btiportal_programme_cohort')
    && phase1_audit_table_exists('local_btiportal_intake_period')) {
    $curriculumColumn = phase1_audit_column_exists('local_btiportal_programme_cohort', 'curriculumid');
    $curriculumSelect = $curriculumColumn ? 'pc.curriculumid' : '0 AS curriculumid';
    $periodYearSelect = phase1_audit_column_exists('local_btiportal_intake_period', 'academicyearid')
        ? 'ip.academicyearid' : '0 AS academicyearid';
    $periodSemesterSelect = phase1_audit_column_exists('local_btiportal_intake_period', 'semesterid')
        ? 'ip.semesterid' : '0 AS semesterid';
    $intakePeriods = $DB->get_records_sql(
        "SELECT ip.id, pc.id AS intakeid, pc.programmeid, pc.name AS intakename, {$curriculumSelect},
                ip.yearofstudy, ip.semestersequence, {$periodYearSelect}, {$periodSemesterSelect},
                ip.startdate, ip.enddate
           FROM {local_btiportal_programme_cohort} pc
           JOIN {local_btiportal_intake_period} ip ON ip.programmecohortid = pc.id
       ORDER BY pc.programmeid, pc.id, ip.yearofstudy, ip.semestersequence"
    );
}

$curriculumUnitMap = [];
if (phase1_audit_table_exists('local_btiportal_curriculum_unit')) {
    $placements = $DB->get_records_sql(
        'SELECT id, curriculumid, courseunitid, yearofstudy, semestersequence FROM {local_btiportal_curriculum_unit}'
    );
    foreach ($placements as $placement) {
        $key = (int)$placement->curriculumid . ':' . (int)$placement->courseunitid;
        $curriculumUnitMap[$key][] = [
            'year' => (int)$placement->yearofstudy,
            'semester' => (int)$placement->semestersequence,
        ];
    }
}

cli_writeln('ZERO-INTAKE SESSION CANDIDATE PREVIEW');
foreach ($zeroIntakeSessions as $session) {
    $candidates = [];
    foreach ($intakePeriods as $period) {
        if ((int)$period->programmeid !== (int)$session->programmeid) {
            continue;
        }
        $date = (int)$session->sessiondate;
        if ($date <= 0 || $date < (int)$period->startdate
            || ((int)$period->enddate > 0 && $date > (int)$period->enddate)) {
            continue;
        }
        if ((int)$period->academicyearid > 0 && (int)($session->academicyearid ?? 0) > 0
            && (int)$period->academicyearid !== (int)$session->academicyearid) {
            continue;
        }
        if ((int)$period->semesterid > 0 && (int)($session->semesterid ?? 0) > 0
            && (int)$period->semesterid !== (int)$session->semesterid) {
            continue;
        }
        $unitstatus = 'not applicable';
        if ((int)$session->courseunitid > 0) {
            if ((int)$period->curriculumid <= 0) {
                $unitstatus = 'curriculum not set on intake; verify manually';
            } else {
                $unitkey = (int)$period->curriculumid . ':' . (int)$session->courseunitid;
                $placementsForUnit = $curriculumUnitMap[$unitkey] ?? [];
                $matchesPeriod = false;
                foreach ($placementsForUnit as $placement) {
                    if ($placement['year'] === (int)$period->yearofstudy
                        && $placement['semester'] === (int)$period->semestersequence) {
                        $matchesPeriod = true;
                        break;
                    }
                }
                if (!$matchesPeriod) {
                    continue;
                }
                $unitstatus = 'unit is placed in this curriculum period';
            }
        }
        $candidates[] = [
            'intake_id' => (int)$period->intakeid,
            'intake_name' => (string)$period->intakename,
            'programme_id' => (int)$period->programmeid,
            'year_of_study' => (int)$period->yearofstudy,
            'semester_sequence' => (int)$period->semestersequence,
            'schedule_start' => phase1_audit_date((int)$period->startdate),
            'schedule_end' => phase1_audit_date((int)$period->enddate),
            'unit_check' => $unitstatus,
        ];
    }
    phase1_audit_row([
        'session_id' => (int)$session->id,
        'programme_id' => (int)$session->programmeid,
        'course_unit_id' => (int)$session->courseunitid,
        'unit_code' => (string)($session->unitcode ?? ''),
        'unit_name' => (string)($session->unitname ?? ''),
        'lecturer_id' => (int)$session->lecturerid,
        'lecturer_name' => trim((string)($session->lecturername ?? '')),
        'session_date' => phase1_audit_date((int)$session->sessiondate),
        'start_time' => phase1_audit_date((int)$session->starttime),
        'end_time' => phase1_audit_date((int)$session->endtime),
        'status' => (string)$session->status,
        'candidate_count' => count($candidates),
        'candidates' => $candidates,
        'decision' => count($candidates) === 1 ? 'one possible candidate; requires admin confirmation'
            : (count($candidates) > 1 ? 'ambiguous; requires admin review' : 'no candidate from available schedule data'),
    ]);
}

cli_writeln('');
cli_writeln('MOODLE COURSES LINKED TO MULTIPLE INTAKES OR PROGRAMMES');
$courseLinks = [];
if (phase1_audit_table_exists('local_btiportal_course_unit')
    && phase1_audit_table_exists('local_btiportal_curriculum_unit')
    && phase1_audit_table_exists('local_btiportal_programme_cohort')) {
    $links = $DB->get_records_sql(
        "SELECT DISTINCT pc.id AS id, cu.courseid, pc.id AS intakeid, pc.name AS intakename,
                pc.programmeid, p.name AS programmename
           FROM {local_btiportal_course_unit} cu
           JOIN {local_btiportal_curriculum_unit} ccu ON ccu.courseunitid = cu.id
           JOIN {local_btiportal_programme_cohort} pc ON pc.curriculumid = ccu.curriculumid
      LEFT JOIN {local_btiportal_programme} p ON p.id = pc.programmeid
          WHERE cu.courseid > 1
       ORDER BY cu.courseid, pc.programmeid, pc.id"
    );
    foreach ($links as $link) {
        $courseid = (int)$link->courseid;
        if (!isset($courseLinks[$courseid])) {
            $courseLinks[$courseid] = ['intakes' => [], 'programmes' => []];
        }
        $courseLinks[$courseid]['intakes'][(int)$link->intakeid] = [
            'intake_id' => (int)$link->intakeid,
            'intake_name' => (string)$link->intakename,
            'programme_id' => (int)$link->programmeid,
            'programme_name' => (string)($link->programmename ?? ''),
        ];
        $courseLinks[$courseid]['programmes'][(int)$link->programmeid] = (int)$link->programmeid;
    }
}
if (phase1_audit_table_exists('local_btiportal_course_unit')) {
    $programmeLinks = $DB->get_records_sql(
        'SELECT id, courseid, programmeid FROM {local_btiportal_course_unit} WHERE courseid > 1'
    );
    foreach ($programmeLinks as $link) {
        $courseid = (int)$link->courseid;
        if (!isset($courseLinks[$courseid])) {
            $courseLinks[$courseid] = ['intakes' => [], 'programmes' => []];
        }
        if ((int)$link->programmeid > 0) {
            $courseLinks[$courseid]['programmes'][(int)$link->programmeid] = (int)$link->programmeid;
        }
    }
}

$sharedCourseIds = [];
foreach ($courseLinks as $courseid => $links) {
    if (count($links['intakes']) > 1 || count($links['programmes']) > 1) {
        $sharedCourseIds[] = (int)$courseid;
    }
}
sort($sharedCourseIds);
cli_writeln('shared_course_count=' . count($sharedCourseIds));
foreach ($sharedCourseIds as $courseid) {
    $course = $DB->get_record_sql('SELECT id, fullname, shortname FROM {course} WHERE id = ?', [$courseid]);
    phase1_audit_row([
        'course_id' => $courseid,
        'course_name' => (string)($course->fullname ?? ''),
        'course_shortname' => (string)($course->shortname ?? ''),
        'intake_count' => count($courseLinks[$courseid]['intakes']),
        'programme_count' => count($courseLinks[$courseid]['programmes']),
        'intakes' => array_values($courseLinks[$courseid]['intakes']),
        'programme_ids' => array_values($courseLinks[$courseid]['programmes']),
    ]);
}

cli_writeln('');
cli_writeln('ASSIGNMENTS, QUIZZES AND EXAMS PER MOODLE COURSE (open/close UTC)');
$activityRows = [];
$courseUnitTableExists = phase1_audit_table_exists('local_btiportal_course_unit');
if (phase1_audit_table_exists('course_modules')
    && phase1_audit_table_exists('modules')
    && phase1_audit_table_exists('assign')) {
    $assignmentMetaJoin = phase1_audit_table_exists('local_btiportal_assignment_meta')
        ? 'LEFT JOIN {local_btiportal_assignment_meta} am ON am.assignmentid = a.id' : '';
    $assignmentCategorySelect = phase1_audit_table_exists('local_btiportal_assignment_meta')
        ? "COALESCE(am.category, '')" : "''";
    $assignmentSectionSelect = phase1_audit_table_exists('local_btiportal_assignment_meta')
        ? 'COALESCE(am.unitid, 0)' : '0';
    $assignmentUnitJoin = ($courseUnitTableExists && phase1_audit_table_exists('local_btiportal_assignment_meta'))
        ? 'LEFT JOIN {local_btiportal_course_unit} cu ON cu.courseid = cm.course AND cu.sectionid = am.unitid' : '';
    $assignmentUnitSelect = ($courseUnitTableExists && phase1_audit_table_exists('local_btiportal_assignment_meta'))
        ? 'COALESCE(cu.id, 0) AS courseunitid, COALESCE(cu.code, \'\') AS unitcode, COALESCE(cu.name, \'\') AS unitname'
        : "0 AS courseunitid, '' AS unitcode, '' AS unitname";
    $assignments = $DB->get_records_sql(
        "SELECT cm.id AS id, c.id AS courseid, c.fullname AS coursename, cm.id AS cmid,
                a.id AS activityid, a.name, {$assignmentUnitSelect}, {$assignmentSectionSelect} AS unitsectionid,
                cm.groupmode, CASE WHEN COALESCE(cm.availability, '') = '' THEN 0 ELSE 1 END AS hasavailability,
                'assignment' AS moduletype,
                {$assignmentCategorySelect} AS classification,
                a.allowsubmissionsfromdate AS openat,
                CASE WHEN a.cutoffdate > 0 THEN a.cutoffdate ELSE a.duedate END AS closeat,
                0 AS eventcount, 0 AS flaggedcount
           FROM {course_modules} cm
           JOIN {modules} m ON m.id = cm.module AND m.name = 'assign'
           JOIN {assign} a ON a.id = cm.instance
           JOIN {course} c ON c.id = cm.course
           {$assignmentMetaJoin}
           {$assignmentUnitJoin}
       ORDER BY c.id, a.id",
        [], 0, 20000
    );
    foreach ($assignments as $row) {
        $activityRows[] = $row;
    }
}
if (phase1_audit_table_exists('course_modules')
    && phase1_audit_table_exists('modules')
    && phase1_audit_table_exists('quiz')) {
    $hasAssessmentMeta = phase1_audit_table_exists('local_btiportal_assessment_meta');
    $metaJoin = $hasAssessmentMeta
        ? 'LEFT JOIN {local_btiportal_assessment_meta} meta ON meta.cmid = cm.id'
        : '';
    $classSelect = $hasAssessmentMeta ? "COALESCE(meta.assessmenttype, '')" : "''";
    $unitSectionSelect = $hasAssessmentMeta ? 'COALESCE(meta.unitid, 0)' : '0';
    $quizUnitJoin = ($courseUnitTableExists && $hasAssessmentMeta)
        ? 'LEFT JOIN {local_btiportal_course_unit} cu ON cu.courseid = cm.course AND cu.sectionid = meta.unitid' : '';
    $quizUnitSelect = ($courseUnitTableExists && $hasAssessmentMeta)
        ? 'COALESCE(cu.id, 0) AS courseunitid, COALESCE(cu.code, \'\') AS unitcode, COALESCE(cu.name, \'\') AS unitname'
        : "0 AS courseunitid, '' AS unitcode, '' AS unitname";
    $eventSelect = phase1_audit_table_exists('local_btiportal_exam_event')
        ? '(SELECT COUNT(*) FROM {local_btiportal_exam_event} ee WHERE ee.quizid = q.id)'
        : '0';
    $flagSelect = phase1_audit_table_exists('local_btiportal_exam_flag')
        ? '(SELECT COUNT(*) FROM {local_btiportal_exam_flag} ef WHERE ef.quizid = q.id AND ef.flagged = 1)'
        : '0';
    $quizzes = $DB->get_records_sql(
        "SELECT cm.id AS id, c.id AS courseid, c.fullname AS coursename, cm.id AS cmid,
                q.id AS activityid, q.name, {$quizUnitSelect}, {$unitSectionSelect} AS unitsectionid,
                cm.groupmode, CASE WHEN COALESCE(cm.availability, '') = '' THEN 0 ELSE 1 END AS hasavailability,
                'quiz' AS moduletype,
                {$classSelect} AS classification, q.timeopen AS openat, q.timeclose AS closeat,
                {$eventSelect} AS eventcount, {$flagSelect} AS flaggedcount
           FROM {course_modules} cm
           JOIN {modules} m ON m.id = cm.module AND m.name = 'quiz'
           JOIN {quiz} q ON q.id = cm.instance
           JOIN {course} c ON c.id = cm.course
           {$metaJoin}
           {$quizUnitJoin}
       ORDER BY c.id, q.id",
        [], 0, 20000
    );
    foreach ($quizzes as $row) {
        $activityRows[] = $row;
    }
}
usort($activityRows, static function ($a, $b) {
    return [(int)$a->courseid, (string)$a->moduletype, (int)$a->activityid]
        <=> [(int)$b->courseid, (string)$b->moduletype, (int)$b->activityid];
});
cli_writeln('activity_count=' . count($activityRows));
foreach ($activityRows as $row) {
    $classification = strtoupper(trim((string)$row->classification));
    $isExam = in_array($classification, ['EXAM', 'FINAL', 'FINAL_EXAM'], true);
    phase1_audit_row([
        'course_id' => (int)$row->courseid,
        'course_name' => (string)$row->coursename,
        'course_module_id' => (int)$row->cmid,
        'activity_id' => (int)$row->activityid,
        'module' => (string)$row->moduletype,
        'classification' => $classification,
        'is_exam' => $isExam,
        'course_unit_id' => (int)$row->courseunitid,
        'unit_section_id' => (int)$row->unitsectionid,
        'unit_code' => (string)$row->unitcode,
        'unit_name' => (string)$row->unitname,
        'activity_name' => (string)$row->name,
        'open_utc' => phase1_audit_date((int)$row->openat),
        'close_utc' => phase1_audit_date((int)$row->closeat),
        'group_mode' => (int)$row->groupmode,
        'has_availability_restriction' => (int)$row->hasavailability,
        'exam_event_count' => (int)$row->eventcount,
        'flagged_attempt_count' => (int)$row->flaggedcount,
        'linked_intakes' => array_values($courseLinks[(int)$row->courseid]['intakes'] ?? []),
        'intake_scope' => 'Moodle activity has no intake key in the current metadata',
    ]);
}

cli_writeln('');
cli_writeln('MOODLE EDITING TEACHERS ON SHARED COURSES (direct course-context roles only)');
$editingTeacherRows = [];
if ($sharedCourseIds && phase1_audit_table_exists('role_assignments')
    && phase1_audit_table_exists('context') && phase1_audit_table_exists('role')) {
    $placeholders = implode(',', array_fill(0, count($sharedCourseIds), '?'));
    $editingTeacherRows = $DB->get_records_sql(
        "SELECT ra.id AS id, c.id AS courseid, c.fullname AS coursename,
                usr.id AS userid, CONCAT_WS(' ', usr.firstname, usr.lastname) AS fullname,
                r.shortname AS roleshortname, r.name AS rolename
           FROM {course} c
           JOIN {context} ctx ON ctx.contextlevel = 50 AND ctx.instanceid = c.id
           JOIN {role_assignments} ra ON ra.contextid = ctx.id
           JOIN {role} r ON r.id = ra.roleid
           JOIN {user} usr ON usr.id = ra.userid AND usr.deleted = 0
          WHERE c.id IN ({$placeholders})
            AND r.shortname IN ('editingteacher', 'teacher')
       ORDER BY c.id, usr.lastname, usr.firstname",
        $sharedCourseIds
    );
}
cli_writeln('direct_editing_teacher_assignment_count=' . count($editingTeacherRows));
foreach ($editingTeacherRows as $row) {
    phase1_audit_row([
        'course_id' => (int)$row->courseid,
        'course_name' => (string)$row->coursename,
        'user_id' => (int)$row->userid,
        'name' => trim((string)$row->fullname),
        'role_shortname' => (string)$row->roleshortname,
        'role_name' => (string)$row->rolename,
        'intakes' => array_values($courseLinks[(int)$row->courseid]['intakes'] ?? []),
    ]);
}

cli_writeln('');
cli_writeln('PREVIEW NOTES');
cli_writeln('- A single intake candidate is only a suggestion; no intake was assigned.');
cli_writeln('- Sessions with no candidate, multiple candidates, missing curriculum links, or zero course unit require manual review.');
cli_writeln('- Shared-course activity dates are the Moodle course activity dates; the report does not infer a student intake.');
cli_writeln('- Editing-teacher output includes direct course-context role assignments; category/system-inherited roles are not included.');
cli_writeln('- Names and IDs are included only where needed for review. No email addresses, phone numbers, passwords, tokens, or meeting links are selected or printed.');
