<?php

namespace Tests\Feature;

use App\Models\AccountCharge;
use App\Models\Payment;
use App\Models\PaymentChannel;
use App\Models\PaymentProof;
use App\Models\StudentAccount;
use App\Models\User;
use App\Services\Ledger;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Regression tests for finance / cashier bugs found while reproducing (Dec 2026). */
class FinanceFixesTest extends TestCase
{
    use RefreshDatabase;

    private StudentAccount $account;

    private User $cashier;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $this->cashier = User::where('role', 'cashier')->first();
        $this->account = StudentAccount::with('enrollment.student')->get()->first(fn ($a) => $a->balance() > 2000);
    }

    public function test_receipt_balance_after_payment_includes_orders_and_adjustments(): void
    {
        AccountCharge::create(['student_account_id' => $this->account->id, 'description' => 'Bookstore order', 'amount' => 1000]);
        $before = $this->account->balance();
        $this->actingAs($this->cashier)->post('/finance/accounts/'.$this->account->enrollment_id.'/pay', ['amount' => 300, 'method' => 'cash', 'pay_key' => 'other'])->assertSessionHasNoErrors();
        $p = Payment::latest('id')->first();
        // Ledger is the one source: the old receipt used net_amount - payments and left out the 1,000 order.
        $this->assertEqualsWithDelta($before - 300, Ledger::balanceAfterPayment($p), 0.01);
        $html = view('pdf.receipt', ['p' => $p, 'a' => $this->account->fresh()])->render();
        $this->assertStringContainsString(number_format($before - 300, 2), $html);
    }

    public function test_statement_lists_other_charges_so_it_adds_up(): void
    {
        AccountCharge::create(['student_account_id' => $this->account->id, 'description' => 'Bookstore order #99', 'amount' => 450]);
        $html = view('pdf.soa', ['e' => $this->account->enrollment->load('student', 'gradeLevel', 'schoolYear'), 'a' => $this->account->fresh(), 'fees' => $this->account->fees])->render();
        $this->assertStringContainsString('Bookstore order #99', $html);
        $this->assertStringContainsString('450.00', $html);
    }

    public function test_approving_an_online_payment_above_the_balance_gives_a_message_not_an_error_page(): void
    {
        $ch = PaymentChannel::create(['name' => 'GCash', 'kind' => 'gcash']);
        $proof = PaymentProof::create(['student_account_id' => $this->account->id, 'payment_channel_id' => $ch->id, 'amount' => $this->account->balance() + 500,
            'reference' => 'R1', 'paid_on' => today(), 'screenshot_path' => 'x.jpg', 'submitted_by' => $this->cashier->id]);
        $this->actingAs($this->cashier)->from('/finance/online')->post("/finance/online/{$proof->id}", ['action' => 'approve'])
            ->assertRedirect('/finance/online')->assertSessionHas('error');
        $this->assertSame('pending', $proof->fresh()->status);
        // Reviewing twice (double click, two cashiers) is harmless too.
        $this->post("/finance/online/{$proof->id}", ['action' => 'reject', 'note' => 'Wrong amount'])->assertSessionHas('ok');
        $this->post("/finance/online/{$proof->id}", ['action' => 'approve'])->assertRedirect()->assertSessionHas('ok');
        $this->assertSame('rejected', $proof->fresh()->status);
    }

    public function test_payments_report_ignores_bad_dates(): void
    {
        $this->actingAs($this->cashier);
        $this->get('/finance/payments?from=abc&to=2026-13-45')->assertOk();
        $this->get('/finance/payments?from[]=x')->assertOk();
    }
}
