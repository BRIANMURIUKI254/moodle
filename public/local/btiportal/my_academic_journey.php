<?php
require_once(__DIR__ . '/../../config.php');
require_login();
if (isguestuser()) {
    throw new moodle_exception('noguest');
}
$context = context_system::instance();
$PAGE->set_context($context);
$PAGE->set_url('/local/btiportal/my_academic_journey.php');
$PAGE->set_title('My academic journey');
$PAGE->set_heading('My academic journey');
$profile = \local_btiportal\student_profile_helper::get_by_userid((int)$USER->id);
echo $OUTPUT->header();
echo $OUTPUT->heading('My academic journey');
if (!$profile) {
    echo $OUTPUT->notification('No academic profile is linked to your account.', 'info');
} else {
    $programme = \local_btiportal\programme_helper::get((int)$profile['programmeid']);
    $intake = \local_btiportal\programme_cohort_helper::get((int)$profile['programmecohortid']);
    echo html_writer::alist([
        'Programme: ' . s($programme['name'] ?? 'Not specified'),
        'Cohort: ' . s($intake['cohortcode'] ?? 'Not specified'),
        'Intake: ' . s($intake['name'] ?? 'Not specified'),
        'Academic status: ' . s($profile['academicstatus']),
    ]);
    if (!\local_btiportal\short_course_run_helper::is_short_programme((int)$profile['programmeid'])) {
        $year = $DB->get_record('local_btiportal_curriculum_year', ['id' => (int)$profile['curriculumyearid']], 'name', IGNORE_MISSING);
        $semester = $DB->get_record('local_btiportal_curriculum_semester', ['id' => (int)$profile['curriculumsemesterid']], 'name', IGNORE_MISSING);
        echo html_writer::tag('p', 'Year of study: ' . s($year->name ?? 'Not assigned')
            . ' · Semester: ' . s($semester->name ?? 'Not assigned'));
    }
    $history = \local_btiportal\student_academic_history_helper::list_for_user((int)$USER->id);
    if ($history) {
        echo $OUTPUT->heading('Academic history', 3);
        $items = [];
        foreach ($history as $entry) {
            $items[] = s(str_replace('_', ' ', $entry['actiontype'])) . ' · '
                . userdate((int)$entry['effectivedate'], get_string('strftimedateshort', 'langconfig'));
        }
        echo html_writer::alist($items);
    }
    if ($profile['academicstatus'] === 'completed'
            && \local_btiportal\student_academic_history_helper::list_for_user((int)$USER->id, 'graduation')) {
        echo html_writer::link(new moodle_url('/local/btiportal/graduation_statement.php'), 'Download graduation statement');
        if ($DB->get_record('local_btiportal_grad_delivery', ['userid' => $USER->id], 'id', IGNORE_MULTIPLE)) {
            echo html_writer::empty_tag('br');
            echo html_writer::link(new moodle_url('/local/btiportal/graduation_statement.php', ['award' => 1]),
                'Download programme certificate');
        }
    }
}
echo $OUTPUT->footer();
