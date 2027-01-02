<?php
namespace local_btiportal;

defined('MOODLE_INTERNAL') || die();

/** Student transcripts: the marks recorded so far. Unlike a certificate, a transcript does not wait for fees. */
class transcript_helper {
    private const NAVY = [46, 53, 66];
    private const GOLD = [212, 166, 40];
    private const GREY = [110, 110, 110];
    private const TOP = 32.0;
    private const BOTTOM = 262.0;
    private const LEFT = 16.0;
    private const WIDTH = 178.0;

    /**
     * Every visible assignment and quiz of one class, in class order, with the student's released mark.
     * Read straight from the gradebook, so staff can call it for any student.
     *
     * @return list<array{name:string,type:string,isfinal:bool,score:?float,maximum:float,percentage:?float}>
     */
    public static function class_marks(int $userid, int $courseid): array {
        global $DB, $CFG;
        require_once($CFG->libdir . '/gradelib.php');
        if ($courseid <= 1 || !$DB->record_exists('course', ['id' => $courseid])) {
            return [];
        }
        grade_regrade_final_grades($courseid);
        $items = [];
        foreach ($DB->get_records_sql(
            "SELECT i.id, i.itemmodule, i.iteminstance, i.grademax, g.finalgrade
               FROM {grade_items} i
          LEFT JOIN {grade_grades} g ON g.itemid = i.id AND g.userid = :userid
              WHERE i.courseid = :courseid AND i.itemtype = 'mod' AND i.itemnumber = 0
                    AND i.itemmodule IN ('assign', 'quiz') AND i.gradetype = :gradetype AND i.grademax > 0",
            ['userid' => $userid, 'courseid' => $courseid, 'gradetype' => GRADE_TYPE_VALUE]
        ) as $item) {
            $items[$item->itemmodule][(int)$item->iteminstance] = $item;
        }
        $categories = $DB->get_records_menu('local_btiportal_assignment_meta', ['courseid' => $courseid], '', 'assignmentid, category');
        $types = $DB->get_records_menu('local_btiportal_assessment_meta', ['courseid' => $courseid], '', 'cmid, assessmenttype');
        $labels = ['cat' => 'CAT', 'exam' => 'Exam', 'assignment' => 'Assignment', 'quiz' => 'Quiz', 'midterm' => 'Midterm exam',
            'final' => 'Final exam', 'test' => 'Test', 'practical' => 'Practical'];
        $unmarked = quiz_grading_helper::pending_quiz_ids_for_user($userid);
        $marks = [];
        foreach (get_fast_modinfo($courseid)->get_cms() as $cm) {
            $item = $items[$cm->modname][(int)$cm->instance] ?? null;
            if (!$item || !$cm->visible || $cm->deletioninprogress) {
                continue;
            }
            $quiz = $cm->modname === 'quiz';
            $type = strtolower(trim((string)($quiz ? ($types[$cm->id] ?? '') : ($categories[$cm->instance] ?? ''))));
            // Older finals were saved as "exam".
            $final = $quiz && in_array($type, ['final', 'exam'], true);
            $score = $item->finalgrade !== null && !($quiz && isset($unmarked[(int)$cm->instance]))
                ? (float)$item->finalgrade : null;
            $marks[] = [
                'name' => html_entity_decode(strip_tags((string)$cm->name), ENT_QUOTES | ENT_HTML5, 'UTF-8'),
                'type' => $final ? 'Final exam' : ($labels[$type] ?? ($quiz ? 'Quiz' : 'Assignment')),
                'isfinal' => $final,
                'score' => $score,
                'maximum' => (float)$item->grademax,
                'percentage' => $score === null ? null : $score / (float)$item->grademax * 100,
            ];
        }
        return $marks;
    }

    /** Everything printed on the transcript, or an error when the student has no programme yet. */
    public static function data(int $userid): array {
        global $DB;
        $user = $DB->get_record('user', ['id' => $userid, 'deleted' => 0], 'id, firstname, lastname, idnumber', IGNORE_MISSING);
        $profile = $user ? student_profile_helper::get_by_userid($userid) : null;
        $programme = $profile && !empty($profile['programmeid'])
            ? $DB->get_record('local_btiportal_programme', ['id' => (int)$profile['programmeid']], '*', IGNORE_MISSING) : null;
        if (!$programme) {
            return ['ok' => false, 'message' => 'A transcript needs a programme. This student is not placed in one yet.'];
        }
        $intake = !empty($profile['programmecohortid']) ? programme_cohort_helper::get((int)$profile['programmecohortid']) : null;
        $short = short_course_run_helper::is_short_programme((int)$programme->id);
        $sections = $short ? self::short_sections($userid, $intake) : self::semester_sections($userid, $profile);
        $percentages = [];
        $total = 0;
        foreach ($sections as $section) {
            foreach ($section['rows'] as $row) {
                $total++;
                if ($row['percentage'] !== null) {
                    $percentages[] = $row['percentage'];
                }
            }
        }
        return [
            'ok' => true,
            'studentname' => trim($user->firstname . ' ' . $user->lastname),
            'admissionnumber' => trim((string)$user->idnumber),
            'programme' => certificate_pdf_helper::programme_award_name((string)$programme->name, (string)($programme->awardtype ?? '')),
            'programmecode' => (string)$programme->code,
            'intake' => (string)($intake['name'] ?? ''),
            'status' => $profile['academicstatus'] === 'completed' ? 'Completed' : ucfirst((string)$profile['academicstatus']),
            'columns' => $short ? ['Assessment', 'Type'] : ['Course unit', 'Code'],
            'sections' => $sections,
            'graded' => count($percentages),
            'total' => $total,
            'average' => $percentages ? array_sum($percentages) / count($percentages) : null,
            'issued' => time(),
        ];
    }

    private static function short_sections(int $userid, ?array $intake): array {
        $run = $intake ? short_course_run_helper::get_for_intake((int)$intake['id']) : null;
        $rows = [];
        foreach ($run ? self::class_marks($userid, (int)$run['courseid']) : [] as $mark) {
            $rows[] = ['name' => $mark['name'], 'detail' => $mark['type'], 'score' => $mark['score'],
                'maximum' => $mark['maximum'], 'percentage' => $mark['percentage']];
        }
        return [['title' => 'Course assessments', 'rows' => $rows]];
    }

    /** One row per course unit, using its final exam mark, the same mark the programme certificate uses. */
    private static function semester_sections(int $userid, array $profile): array {
        $curriculumid = student_intake_helper::effective_curriculum_id($profile) ?: (int)($profile['curriculumid'] ?? 0);
        $tree = $curriculumid > 0 ? curriculum_delivery_helper::get_curriculum_delivery($curriculumid) : [];
        $sections = [];
        foreach ($tree['record']['years'] ?? [] as $year) {
            foreach ($year['semesters'] ?? [] as $semester) {
                $rows = [];
                foreach ($semester['courseunits'] ?? [] as $unit) {
                    if (($unit['status'] ?? 'active') !== 'active') {
                        continue;
                    }
                    $unit['yearofstudy'] = (int)$year['yearnumber'];
                    $unit['semestersequence'] = (int)$semester['semesternumber'];
                    $courseid = intake_offering_helper::course_for_student_unit($userid, $unit);
                    $final = null;
                    foreach ($courseid > 1 ? self::class_marks($userid, $courseid) : [] as $mark) {
                        if ($mark['isfinal'] && ($final === null || $final['percentage'] === null)) {
                            $final = $mark;
                        }
                    }
                    // Electives are listed only once the student has a mark for them.
                    if (($unit['requirementtype'] ?? 'required') !== 'required' && ($final['percentage'] ?? null) === null) {
                        continue;
                    }
                    $rows[] = ['name' => (string)$unit['name'], 'detail' => (string)($unit['code'] ?? ''),
                        'score' => $final['score'] ?? null, 'maximum' => $final['maximum'] ?? null,
                        'percentage' => $final['percentage'] ?? null];
                }
                if ($rows) {
                    $sections[] = ['title' => 'Year ' . (int)$year['yearnumber'] . ', semester ' . (int)$semester['semesternumber'],
                        'rows' => $rows];
                }
            }
        }
        return $sections;
    }

    /** The transcript as text, exactly as printed. This copy is kept and shown when its code is checked. */
    public static function printed(array $data): array {
        $sections = [];
        foreach ($data['sections'] as $section) {
            $rows = [];
            foreach ($section['rows'] as $row) {
                $graded = $row['percentage'] !== null;
                $rows[] = ['name' => $row['name'], 'detail' => $row['detail'],
                    'mark' => $graded ? self::number($row['score']) . ' / ' . self::number($row['maximum']) : '-',
                    'percentage' => $graded ? self::number($row['percentage']) . '%' : 'Not graded'];
            }
            $sections[] = ['title' => $section['title'], 'rows' => $rows];
        }
        return [
            'studentname' => $data['studentname'],
            'admissionnumber' => $data['admissionnumber'] !== '' ? $data['admissionnumber'] : 'Not recorded',
            'programme' => $data['programme'] . ($data['programmecode'] !== '' ? ' (' . $data['programmecode'] . ')' : ''),
            'intake' => $data['intake'] !== '' ? $data['intake'] : 'Not recorded',
            'status' => $data['status'],
            'issuedon' => userdate($data['issued'], '%d %B %Y', 'Africa/Nairobi', false),
            'sections' => $sections,
            'graded' => $data['graded'],
            'total' => $data['total'],
            'average' => $data['average'] === null ? 'No marks yet' : self::number($data['average']) . '%',
        ];
    }

    /** The transcript as PDF bytes on the college letterhead. */
    public static function render(array $data): string {
        global $CFG;
        require_once($CFG->libdir . '/pdflib.php');
        $text = self::printed($data);
        $pdf = new \pdf('P', 'mm', 'A4', true, 'UTF-8', false);
        $pdf->setPrintHeader(false);
        $pdf->setPrintFooter(false);
        $pdf->SetAutoPageBreak(false, 0);
        $pdf->SetMargins(0, 0, 0);
        $pdf->SetTitle('Transcript');
        $pdf->setCellPaddings(1.5, 1.2, 1.5, 1.2);
        self::page($pdf);

        $pdf->SetTextColor(...self::NAVY);
        $pdf->SetFont('freesans', 'B', 16);
        $pdf->SetXY(self::LEFT, self::TOP);
        $pdf->Cell(self::WIDTH, 9, 'STUDENT TRANSCRIPT', 0, 0, 'C');
        $pdf->SetFillColor(...self::GOLD);
        $pdf->Rect(90, self::TOP + 10, 30, 0.8, 'F');

        $y = self::TOP + 15;
        foreach ([
            'Student' => $text['studentname'],
            'Admission number' => $text['admissionnumber'],
            'Programme' => $text['programme'],
            'Intake' => $text['intake'],
            'Status' => $text['status'],
            'Date issued' => $text['issuedon'],
        ] as $label => $value) {
            $y += self::row($pdf, $y, [[42, $label, 'L', 'B'], [self::WIDTH - 76, $value, 'L', '']]);
        }
        if (($data['verifycode'] ?? '') !== '' && ($data['verifyurl'] ?? '') !== '') {
            $pdf->write2DBarcode($data['verifyurl'], 'QRCODE,M', 167, self::TOP + 15, 24, 24,
                ['border' => false, 'padding' => 0, 'fgcolor' => self::NAVY]);
            $pdf->SetFont('freesans', 'B', 7.5);
            $pdf->SetXY(160, self::TOP + 40);
            $pdf->Cell(38, 4, $data['verifycode'], 0, 0, 'C');
            $pdf->SetFont('freesans', '', 6);
            $pdf->SetXY(160, self::TOP + 44);
            $pdf->MultiCell(38, 3, "Scan to check, or visit\n" . preg_replace('~^https?://|\?.*$~', '', $data['verifyurl']), 0, 'C');
        }
        $y += 6;

        $widths = [84.0, 38.0, 28.0, 28.0];
        $header = function (float $y) use ($pdf, $data, $widths): float {
            $pdf->SetFillColor(...self::NAVY);
            $pdf->SetTextColor(255, 255, 255);
            $height = self::row($pdf, $y, [[$widths[0], $data['columns'][0], 'L', 'B'], [$widths[1], $data['columns'][1], 'L', 'B'],
                [$widths[2], 'Mark', 'R', 'B'], [$widths[3], 'Percentage', 'R', 'B']], false, true);
            $pdf->SetTextColor(...self::NAVY);
            return $y + $height;
        };
        foreach ($text['sections'] as $section) {
            if ($y > self::BOTTOM - 30) {
                $y = self::page($pdf);
            }
            $pdf->SetFont('freesans', 'B', 11);
            $pdf->SetXY(self::LEFT, $y);
            $pdf->Cell(self::WIDTH, 7, $section['title'], 0, 0, 'L');
            $y = $header($y + 8);
            if (!$section['rows']) {
                $y += self::row($pdf, $y, [[self::WIDTH, 'No assessments have been set for this class yet.', 'L', '']], true);
            }
            foreach ($section['rows'] as $row) {
                $cells = [[$widths[0], $row['name'], 'L', ''], [$widths[1], $row['detail'], 'L', ''],
                    [$widths[2], $row['mark'], 'R', ''],
                    [$widths[3], $row['percentage'], 'R', $row['mark'] === '-' ? '' : 'B']];
                if ($y + self::height($pdf, $cells) > self::BOTTOM) {
                    $y = $header(self::page($pdf));
                }
                $y += self::row($pdf, $y, $cells, true);
            }
            $y += 4;
        }
        if (!$data['sections']) {
            $y += self::row($pdf, $y, [[self::WIDTH, 'No course units have been set for this programme yet.', 'L', '']]) + 4;
        }

        if ($y > self::BOTTOM - 28) {
            $y = self::page($pdf);
        }
        $complete = $data['total'] > 0 && $data['graded'] === $data['total'];
        $pdf->SetFillColor(248, 241, 219);
        $y += self::row($pdf, $y, [
            [$widths[0] + $widths[1], ($complete ? 'Average' : 'Average so far') . ' (' . $data['graded'] . ' of ' . $data['total'] . ' graded)', 'L', 'B'],
            [$widths[2] + $widths[3], $text['average'], 'R', 'B'],
        ], false, true);
        $pdf->SetTextColor(...self::GREY);
        $pdf->SetFont('freesans', '', 8);
        $pdf->SetXY(self::LEFT, $y + 3);
        $pdf->MultiCell(self::WIDTH, 4, ($complete ? '' : 'Some marks are still missing, so this transcript can change. ')
            . 'This transcript lists the marks recorded in the BTI College LMS on the date issued. It is not a certificate.', 0, 'L');

        $pages = $pdf->getNumPages();
        for ($page = 1; $pages > 1 && $page <= $pages; $page++) {
            $pdf->setPage($page);
            $pdf->SetTextColor(...self::GREY);
            $pdf->SetFont('freesans', '', 8);
            $pdf->SetXY(self::LEFT, 264);
            $pdf->Cell(self::WIDTH, 4, $data['studentname'] . '  -  page ' . $page . ' of ' . $pages, 0, 0, 'R');
        }
        return $pdf->Output('', 'S');
    }

    /** Start a page on the letterhead and return where its content begins. */
    private static function page(\pdf $pdf): float {
        $pdf->AddPage('P', 'A4');
        $letterhead = __DIR__ . '/../pix/bti-letterhead.jpg';
        if (is_readable($letterhead)) {
            $pdf->Image($letterhead, 0, 0, 210, 297, 'JPG', '', '', false, 300);
        }
        return self::TOP;
    }

    /** @param list<array{0:float,1:string,2:string,3:string}> $cells width, text, alignment, font style */
    private static function height(\pdf $pdf, array $cells): float {
        $height = 7.0;
        foreach ($cells as [$width, $text, , $style]) {
            $pdf->SetFont(self::font($text), $style, 9.5);
            $height = max($height, $pdf->getStringHeight($width, $text));
        }
        return $height;
    }

    /** Draw one table row, as tall as its longest cell, and return its height. */
    private static function row(\pdf $pdf, float $y, array $cells, bool $line = false, bool $fill = false): float {
        $height = self::height($pdf, $cells);
        $width = array_sum(array_column($cells, 0));
        if ($fill) {
            $pdf->Rect(self::LEFT, $y, $width, $height, 'F');
        }
        if ($line) {
            $pdf->SetDrawColor(205, 205, 205);
            $pdf->Line(self::LEFT, $y + $height, self::LEFT + $width, $y + $height);
        }
        $x = self::LEFT;
        foreach ($cells as [$width, $text, $align, $style]) {
            $pdf->SetFont(self::font($text), $style, 9.5);
            $pdf->MultiCell($width, $height, $text, 0, $align, false, 0, $x, $y, true, 0, false, true, $height, 'M');
            $x += $width;
        }
        return $height;
    }

    /** FreeSans has no Arabic letters, so names that need them are set in FreeSerif. */
    private static function font(string $text): string {
        return preg_match('/[^\x{0000}-\x{024F}\x{1E00}-\x{206F}]/u', $text) ? 'freeserif' : 'freesans';
    }

    /** Up to two decimals, rounded down so 59.999 is never printed as 60. */
    private static function number(float $value): string {
        return (string)(floor(round($value * 100, 4)) / 100);
    }
}
