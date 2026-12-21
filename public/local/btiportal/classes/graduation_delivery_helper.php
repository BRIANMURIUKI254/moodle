<?php
namespace local_btiportal;

defined('MOODLE_INTERNAL') || die();

/** Programme awards and email delivery following an approved graduation. */
class graduation_delivery_helper {
    public const TABLE = 'local_btiportal_grad_delivery';

    /** Called inside the graduation transaction. */
    public static function enqueue(int $historyid, int $userid, int $intakeid): void {
        global $DB;
        if (!$DB->record_exists(self::TABLE, ['historyid' => $historyid])) {
            $DB->insert_record(self::TABLE, (object)[
                'historyid' => $historyid, 'userid' => $userid, 'intakeid' => $intakeid,
                'status' => 'pending', 'attempts' => 0, 'lastattempt' => 0, 'sentat' => 0,
                'lasterror' => '', 'timecreated' => time(),
            ]);
        }
    }

    public static function award_file(int $deliveryid): ?\stored_file {
        $context = \context_system::instance();
        $files = get_file_storage()->get_area_files($context->id, 'local_btiportal', 'graduationaward',
            $deliveryid, 'id ASC', false);
        return $files ? reset($files) : null;
    }

    /** Create a programme award PDF once, retaining it for subsequent delivery attempts. */
    public static function ensure_award(\stdClass $delivery): \stored_file {
        global $DB, $CFG;
        if ($file = self::award_file((int)$delivery->id)) {
            return $file;
        }
        $history = student_academic_history_helper::get((int)$delivery->historyid);
        if (!$history || $history['actiontype'] !== 'graduation' || $history['approvalstatus'] !== 'recorded') {
            throw new \RuntimeException('Approved graduation record missing.');
        }
        $user = $DB->get_record('user', ['id' => $delivery->userid], '*', MUST_EXIST);
        $programme = programme_helper::get((int)$history['newprogrammeid']);
        if (!$programme) {
            throw new \RuntimeException('Graduation programme missing.');
        }
        require_once($CFG->libdir . '/pdflib.php');
        $pdf = new \pdf('L', 'mm', 'A4', true, 'UTF-8', false);
        $pdf->setPrintHeader(false);
        $pdf->setPrintFooter(false);
        $pdf->AddPage();
        $pdf->SetFont('times', 'B', 24);
        $pdf->Cell(0, 25, 'BTI College', 0, 1, 'C');
        $pdf->SetFont('times', 'B', 20);
        $pdf->Cell(0, 22, 'Programme completion certificate', 0, 1, 'C');
        $pdf->SetFont('times', '', 14);
        $pdf->Cell(0, 14, 'Awarded to', 0, 1, 'C');
        $pdf->SetFont('times', 'B', 20);
        $pdf->MultiCell(0, 12, fullname($user), 0, 'C');
        $pdf->SetFont('times', '', 14);
        $pdf->Cell(0, 14, 'for completing', 0, 1, 'C');
        $pdf->SetFont('times', 'B', 17);
        $pdf->MultiCell(0, 12, $programme['name'], 0, 'C');
        $pdf->SetFont('times', '', 12);
        $pdf->Cell(0, 14, userdate((int)$history['effectivedate'], '%d %B %Y'), 0, 1, 'C');
        $pdf->Cell(0, 10, 'Graduation reference: ' . $history['id'], 0, 1, 'C');
        $context = \context_system::instance();
        return get_file_storage()->create_file_from_string([
            'contextid' => $context->id, 'component' => 'local_btiportal', 'filearea' => 'graduationaward',
            'itemid' => $delivery->id, 'filepath' => '/', 'filename' => 'programme-certificate.pdf',
            'userid' => $delivery->userid,
        ], $pdf->Output('', 'S'));
    }

    /** Send the saved award and record the outcome. Failed deliveries remain retryable. */
    public static function deliver(int $id): void {
        global $DB;
        $lock = \core\lock\lock_config::get_lock_factory('local_btiportal_graduation')->get_lock('delivery_' . $id, 0);
        if (!$lock) {
            return;
        }
        $temp = null;
        try {
            $row = $DB->get_record(self::TABLE, ['id' => $id], '*', MUST_EXIST);
            if ($row->status === 'sent') {
                return;
            }
            $row->attempts++;
            $row->lastattempt = time();
            $DB->update_record(self::TABLE, $row);
            try {
                $user = $DB->get_record('user', ['id' => $row->userid, 'deleted' => 0], '*', MUST_EXIST);
                if (empty($user->email)) {
                    throw new \RuntimeException('Student email address missing.');
                }
                $file = self::ensure_award($row);
                $dir = make_temp_directory('local_btiportal/graduation');
                $temp = tempnam($dir, 'award');
                if (!$temp || !$file->copy_content_to($temp)) {
                    throw new \RuntimeException('Could not prepare certificate attachment.');
                }
                $body = "Dear " . fullname($user) . ",\n\nCongratulations on your graduation from BTI College. "
                    . "Your programme completion certificate is attached. You can also download it from your LMS graduation page.\n";
                if (!email_to_user($user, \core_user::get_noreply_user(), 'BTI College graduation',
                        $body, '', $temp, 'programme-certificate.pdf')) {
                    throw new \RuntimeException('Moodle could not send the graduation email.');
                }
                $row->status = 'sent';
                $row->sentat = time();
                $row->lasterror = '';
            } catch (\Throwable $e) {
                $row->status = 'failed';
                $row->lasterror = substr($e->getMessage(), 0, 1000);
            }
            $DB->update_record(self::TABLE, $row);
        } finally {
            if ($temp && is_file($temp)) {
                unlink($temp);
            }
            $lock->release();
        }
    }
}
