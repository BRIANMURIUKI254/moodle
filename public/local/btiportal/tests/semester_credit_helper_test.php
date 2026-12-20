<?php
namespace local_btiportal;

defined('MOODLE_INTERNAL') || die();

/** Tests for semester credit arithmetic in minor currency units. */
final class semester_credit_helper_test extends \basic_testcase {
    public function test_initial_payment_leaves_a_balance(): void {
        $this->assertSame([
            'amount' => 6750000,
            'amount_paid' => 1350000,
            'balance' => 5400000,
            'status' => 'Partial',
        ], semester_credit_helper::totals(6750000, 1350000));
    }

    public function test_full_and_excess_credit_do_not_create_negative_balances(): void {
        $this->assertSame('Paid', semester_credit_helper::totals(100, 100)['status']);
        $this->assertSame(0, semester_credit_helper::totals(100, 150)['balance']);
        $this->assertSame('Unpaid', semester_credit_helper::totals(0, 0)['status']);
    }

    public function test_settled_bill_and_legacy_intake_marker(): void {
        $this->assertSame('Paid', semester_credit_helper::totals(100, 20, true)['status']);
        $this->assertFalse(semester_credit_helper::is_settled((object)['status' => 'paid', 'reference' => 'intake:3']));
        $this->assertTrue(semester_credit_helper::is_settled((object)['status' => 'paid', 'reference' => 'receipt-1']));
    }
}
