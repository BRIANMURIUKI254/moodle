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

    /**
     * @param array{
     *   studentname:string,
     *   coursename:string,
     *   coursecode:string,
     *   certid:string,
     *   completedat:int,
     *   verifyurl?:string
     * } $data
     */
    public static function render(array $data): string {
        global $CFG;

        require_once($CFG->libdir . '/pdflib.php');

        $student = self::display_name((string)$data['studentname']);
        $course = self::award_title((string)$data['coursename'], (string)$data['coursecode']);
        $certid = (string)$data['certid'];
        $completedat = (int)$data['completedat'];
        $nita = self::nita_reference($certid);

        $pdf = new \pdf('L', 'mm', 'A4', true, 'UTF-8', false);
        $pdf->setPrintHeader(false);
        $pdf->setPrintFooter(false);
        $pdf->SetAutoPageBreak(false, 0);
        $pdf->SetMargins(0, 0, 0);
        $pdf->AddPage('L', 'A4');

        $w = 297.0;
        $h = 210.0;

        $template = self::template_path();
        if ($template) {
            $pdf->Image($template, 0, 0, $w, $h, '', '', '', false, 300);
        } else {
            $pdf->SetFillColor(255, 255, 255);
            $pdf->Rect(0, 0, $w, $h, 'F');
        }

        // Mask sample/static text bands from the artwork so dynamic values replace them cleanly.
        self::mask_band($pdf, 62, 86, 173, 15);
        self::mask_band($pdf, 52, 118, 193, 16);
        self::mask_band($pdf, 38, 146, 221, 11);
        self::mask_band($pdf, 228, 183, 58, 7);

        $pdf->SetTextColor(...self::BLACK);

        // Recipient name — bold caps, underlined.
        $pdf->SetFont('times', 'B', 15);
        $pdf->SetXY(62, 88);
        $pdf->Cell(173, 8, $student, 0, 1, 'C');
        $pdf->SetDrawColor(...self::BLACK);
        $pdf->SetLineWidth(0.25);
        $pdf->Line(78, 97.5, 219, 97.5);

        // Award title.
        $pdf->SetFont('times', 'B', 13);
        $pdf->SetXY(52, 120);
        $pdf->MultiCell(193, 6, $course, 0, 'C');
        $y2 = $pdf->GetY() + 1;
        $pdf->Line(70, $y2, 227, $y2);

        // Award date (prose).
        $pdf->SetFont('times', '', 11);
        $pdf->SetXY(38, 147);
        $prose = self::award_date_prose($completedat);
        $pdf->MultiCell(221, 5, $prose, 0, 'C');

        // NITA registration line (bottom right).
        $pdf->SetFont('times', '', 9);
        $pdf->SetXY(228, 184);
        $pdf->Cell(55, 5, $nita, 0, 0, 'C');

        return $pdf->Output('', 'S');
    }

    private static function template_path(): ?string {
        $candidates = [
            __DIR__ . '/../pix/bti-certificate-template.jpg',
            __DIR__ . '/../pix/bti-certificate-template.png',
        ];
        foreach ($candidates as $path) {
            if (is_readable($path)) {
                return $path;
            }
        }
        return null;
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
        $day = (int)userdate($timestamp, '%d', 99, false);
        $month = userdate($timestamp, '%B', 99, false);
        $year = (int)userdate($timestamp, '%Y', 99, false);
        $dayword = self::ordinal_word($day);
        $yearwords = self::year_in_words($year);
        return "Was awarded the Certificate on {$dayword} of {$month} in year {$yearwords}";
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