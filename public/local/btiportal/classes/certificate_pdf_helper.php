<?php
namespace local_btiportal;

defined('MOODLE_INTERNAL') || die();

/**
 * BTI College official certificate — matches the college print template (landscape A4).
 *
 * Uses a full-page background artwork; dynamic fields are white-masked then typeset.
 */
class certificate_pdf_helper {
    private const BLACK = [0, 0, 0];
    private const GOLD = [180, 145, 55];

    /** Include the recorded qualification level without repeating it in the name. */
    public static function programme_award_name(string $name, string $awardtype): string {
        $name = trim($name);
        $levels = [
            'certificate' => 'Certificate',
            'professional' => 'Professional Certification',
            'diploma' => 'Diploma',
            'bachelor' => 'Bachelor',
            'master' => 'Master',
            'doctorate' => 'Doctorate',
        ];
        $level = $levels[strtolower(trim($awardtype))] ?? '';
        if ($level === '' || preg_match('/\b' . preg_quote(strtok($level, ' '), '/') . '\b/iu', $name)) {
            return $name;
        }
        return $name === '' ? $level : $name . ' (' . $level . ')';
    }

    /**
     * What the certificate may say about accreditation, from the text saved on the programme.
     * The NITA logo is only used when that text names NITA. Keep in step with
     * certificateAccreditation() in the portal's certificateText.ts.
     *
     * @return array{nita:bool,text:string}
     */
    public static function accreditation(string $saved): array {
        $saved = html_entity_decode(strip_tags($saved), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $saved = trim((string)preg_replace('/\s+/u', ' ', $saved));
        if ($saved === '' || preg_match('~^(?:[-–—.]+|n/?a|nil|none|no|not\b.*|no\b.*|pending\b.*|unaccredited|tbd|tba)$~iu', $saved)) {
            return ['nita' => false, 'text' => ''];
        }
        $names = '/\bNITA\b|\bNational Industrial Training Authority\b/iu';
        $nita = (bool)preg_match($names, $saved);
        if ($nita) {
            $rest = preg_replace([$names, '/\b(?:accredited|accreditation|by|the|kenya)\b/iu', '/[^\p{L}\p{N}]+/u'], '', $saved);
            if ($rest === '') {
                return ['nita' => true, 'text' => ''];
            }
        }
        $text = preg_match('/\baccredit/iu', $saved) ? $saved : 'Accredited by ' . $saved;
        return ['nita' => $nita, 'text' => $text];
    }

    /**
     * @param array{
     *   studentname:string,
     *   coursename:string,
     *   coursecode:string,
     *   certid:string,
     *   completedat:int,
     *   verifycode?:string,
     *   verifyurl?:string,
     *   accreditation?:string
     * } $data
     */
    public static function render(array $data): string {
        global $CFG;

        require_once($CFG->libdir . '/pdflib.php');

        $student = self::display_name((string)$data['studentname']);
        $course = self::award_title((string)$data['coursename'], (string)$data['coursecode']);
        $certid = (string)$data['certid'];
        $completedat = (int)$data['completedat'];
        $accreditation = self::accreditation((string)($data['accreditation'] ?? ''));

        $pdf = new \pdf('L', 'mm', 'A4', true, 'UTF-8', false);
        $pdf->setPrintHeader(false);
        $pdf->setPrintFooter(false);
        $pdf->SetAutoPageBreak(false, 0);
        $pdf->SetMargins(0, 0, 0);
        $pdf->AddPage('L', 'A4');

        $w = 297.0;
        $h = 210.0;

        $template = self::template_path($accreditation['nita']);
        if ($template) {
            $pdf->Image($template, 0, 0, $w, $h, '', '', '', false, 300);
        } else {
            $pdf->SetFillColor(255, 255, 255);
            $pdf->Rect(0, 0, $w, $h, 'F');
        }

        $pdf->SetTextColor(...self::BLACK);

        // Recipient name — bold caps, underlined.
        $pdf->SetFont('times', 'B', self::fit_size($pdf, $student, 17, 174));
        $pdf->SetXY(61, 62);
        $pdf->Cell(174, 9, $student, 0, 1, 'C');
        $pdf->SetDrawColor(...self::BLACK);
        $pdf->SetLineWidth(0.25);
        $pdf->Line(78, 72, 219, 72);

        $pdf->SetFont('times', '', 12);
        $pdf->SetXY(61, 77);
        $pdf->Cell(174, 6, 'has successfully completed', 0, 1, 'C');

        // Award title.
        $pdf->SetFont('times', 'B', self::fit_size($pdf, $course, 15, 182));
        $pdf->SetXY(56, 86);
        $pdf->MultiCell(182, 7, $course, 0, 'C');
        $y2 = $pdf->GetY() + 1;
        $pdf->Line(70, $y2, 227, $y2);

        // Award date (prose).
        $pdf->SetFont('times', '', 11);
        $pdf->SetXY(48, 112);
        $prose = self::award_date_prose($completedat);
        $pdf->MultiCell(201, 5, $prose, 0, 'C');

        if ($accreditation['text'] !== '') {
            // Stay between the award date and the seal, however long the text is.
            $size = 11.0;
            $pdf->SetFont('times', 'I', $size);
            while ($size > 6 && $pdf->getNumLines($accreditation['text'], 174) * $size * 0.45 > 20) {
                $size -= 0.5;
                $pdf->SetFont('times', 'I', $size);
            }
            $pdf->SetXY(61, 121);
            $pdf->MultiCell(174, $size * 0.45, $accreditation['text'], 0, 'C');
        }

        $verifycode = (string)($data['verifycode'] ?? '');
        $verifyurl = (string)($data['verifyurl'] ?? '');
        if ($verifycode !== '' && $verifyurl !== '') {
            // White space between the signature and the seal.
            $pdf->write2DBarcode($verifyurl, 'QRCODE,M', 100, 145, 20, 20, ['border' => false, 'padding' => 0, 'fgcolor' => self::BLACK]);
            $pdf->SetFont('helvetica', 'B', 6.5);
            $pdf->SetXY(95, 166);
            $pdf->Cell(30, 3, $verifycode, 0, 1, 'C');
            $pdf->SetFont('helvetica', '', 5);
            $pdf->SetXY(95, 169);
            $address = preg_replace('~^https?://|\?.*$~', '', $verifyurl);
            $pdf->MultiCell(30, 2.2, "Check this code at\n" . preg_replace('~/~', "\n/", $address, 1), 0, 'C');
        }

        return $pdf->Output('', 'S');
    }

    private static function template_path(bool $nita): ?string {
        $candidates = [
            __DIR__ . '/../pix/' . ($nita ? 'bti-certificate-nita.png' : 'bti-certificate.png'),
        ];
        foreach ($candidates as $path) {
            if (is_readable($path)) {
                return $path;
            }
        }
        return null;
    }

    private static function fit_size(\pdf $pdf, string $text, float $size, float $width): float {
        $pdf->SetFont('times', 'B', $size);
        while ($size > 9 && $pdf->GetStringWidth($text) > $width) {
            $size -= 0.5;
            $pdf->SetFont('times', 'B', $size);
        }
        return $size;
    }

    private static function display_name(string $name): string {
        $name = trim(preg_replace('/\s+/u', ' ', $name));
        if ($name === '') {
            return 'STUDENT';
        }
        if (function_exists('mb_strtoupper')) {
            return mb_strtoupper($name, 'UTF-8');
        }
        return strtoupper($name);
    }

    private static function award_title(string $coursename, string $coursecode): string {
        $title = trim($coursename);
        if ($title === '' && $coursecode !== '') {
            $title = $coursecode;
        }
        if (function_exists('mb_strtoupper')) {
            return mb_strtoupper($title, 'UTF-8');
        }
        return strtoupper($title);
    }

    private static function nita_reference(string $certid): string {
        $configured = trim((string)get_config('local_btiportal', 'certificate_nita_prefix'));
        if ($configured === '') {
            $configured = 'NITA/CE/';
        }
        if (preg_match('/-(\d+)\s*$/', $certid, $m)) {
            $suffix = $m[1];
        } else {
            $suffix = preg_replace('/\D/', '', $certid);
        }
        if ($suffix === '') {
            $suffix = '1193';
        }
        if (str_ends_with($configured, '/')) {
            return $configured . $suffix;
        }
        return $configured . '/' . $suffix;
    }

    private static function award_date_prose(int $timestamp): string {
        return 'Awarded on ' . self::award_date($timestamp);
    }

    /** Date as printed. Site time zone, so the certificate and its online check always agree. */
    public static function award_date(int $timestamp): string {
        return userdate($timestamp, '%d %B %Y', \core_date::get_server_timezone(), false);
    }

    private static function ordinal_word(int $day): string {
        static $ords = [
            1 => 'first', 2 => 'second', 3 => 'third', 4 => 'fourth', 5 => 'fifth',
            6 => 'sixth', 7 => 'seventh', 8 => 'eighth', 9 => 'ninth', 10 => 'tenth',
            11 => 'eleventh', 12 => 'twelfth', 13 => 'thirteenth', 14 => 'fourteenth', 15 => 'fifteenth',
            16 => 'sixteenth', 17 => 'seventeenth', 18 => 'eighteenth', 19 => 'nineteenth', 20 => 'twentieth',
            21 => 'twenty-first', 22 => 'twenty-second', 23 => 'twenty-third', 24 => 'twenty-fourth',
            25 => 'twenty-fifth', 26 => 'twenty-sixth', 27 => 'twenty-seventh', 28 => 'twenty-eighth',
            29 => 'twenty-ninth', 30 => 'thirtieth', 31 => 'thirty-first',
        ];
        return $ords[$day] ?? (string)$day;
    }

    private static function year_in_words(int $year): string {
        if ($year < 1900 || $year > 2099) {
            return (string)$year;
        }
        $century = (int)floor($year / 100);
        $rest = $year % 100;
        $centurywords = [
            19 => 'nineteen',
            20 => 'two thousand',
            21 => 'twenty one hundred',
        ];
        $c = $centurywords[$century] ?? (string)$century;
        if ($century === 20 && $rest > 0) {
            return $c . ' and ' . self::two_digit_words($rest);
        }
        if ($rest === 0) {
            return $c;
        }
        return trim($c . ' ' . self::two_digit_words($rest));
    }

    private static function two_digit_words(int $n): string {
        static $ones = [
            0 => 'zero', 1 => 'one', 2 => 'two', 3 => 'three', 4 => 'four', 5 => 'five',
            6 => 'six', 7 => 'seven', 8 => 'eight', 9 => 'nine', 10 => 'ten',
            11 => 'eleven', 12 => 'twelve', 13 => 'thirteen', 14 => 'fourteen', 15 => 'fifteen',
            16 => 'sixteen', 17 => 'seventeen', 18 => 'eighteen', 19 => 'nineteen',
        ];
        static $tens = [
            2 => 'twenty', 3 => 'thirty', 4 => 'forty', 5 => 'fifty',
            6 => 'sixty', 7 => 'seventy', 8 => 'eighty', 9 => 'ninety',
        ];
        if ($n < 20) {
            return $ones[$n];
        }
        $t = (int)floor($n / 10);
        $o = $n % 10;
        if ($o === 0) {
            return $tens[$t];
        }
        return $tens[$t] . ' ' . $ones[$o];
    }

    private static function mask_band(\pdf $pdf, float $x, float $y, float $width, float $height): void {
        $pdf->SetFillColor(255, 255, 255);
        $pdf->Rect($x, $y, $width, $height, 'F');
    }
}
