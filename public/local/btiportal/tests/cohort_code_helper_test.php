<?php
namespace local_btiportal;

defined('MOODLE_INTERNAL') || die();

/** Tests for stable, readable cohort identifiers. */
final class cohort_code_helper_test extends \advanced_testcase {
    public function test_code_uses_programme_year_and_sequence(): void {
        $start = gmmktime(0, 0, 0, 1, 1, 2027);
        $this->assertSame('CER014-2027-01', cohort_code_helper::make('CER014', 42, $start, 1));
        $this->assertSame('CER014-2027-02', cohort_code_helper::make('CER014', 42, $start, 2));
    }

    public function test_missing_date_and_code(): void {
        $this->assertSame('P42-UNDATED-01', cohort_code_helper::make('', 42, 0, 1));
    }
}
