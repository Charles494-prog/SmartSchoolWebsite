<?php

namespace Tests\Feature;

use App\Exceptions\LedgerImmutable;
use App\Models\Discount;
use App\Models\LedgerEntry;
use App\Models\Payment;
use App\Models\PaymentPlan;
use App\Models\Setting;
use App\Models\Student;
use App\Models\StudentAccount;
use App\Models\User;
use App\Services\Billing;
use App\Services\DiscountPolicy;
use App\Services\Ledger;
use Database\Seeders\DemoSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class LedgerTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
    }

    private function account(): StudentAccount
    {
        return StudentAccount::get()->first(fn ($a) => $a->balance() > 1000);
    }

    private function legacyBalance(StudentAccount $a): float
    {
        return round($a->net_amount + $a->chargesTotal() - $a->paidAmount() + $a->adjustmentsTotal(), 2);
    }

    public function test_every_demo_account_ledger_matches_its_records(): void
    {
        foreach (StudentAccount::all() as $a) {
            $this->assertEqualsWithDelta($this->legacyBalance($a), Ledger::balance($a), 0.001, "Account {$a->id}");
        }
    }

    public function test_migration_backfills_existing_payments_without_loss(): void
    {
        $p = Payment::where('is_void', false)->firstOrFail();
        Billing::voidPayment($p, 'Old void');
        $balances = StudentAccount::all()->mapWithKeys(fn ($a) => [$a->id => $this->legacyBalance($a)]);
        $payments = Payment::count();
        $path = 'database/migrations/2026_12_01_000701_create_ledger_entries.php';

        $this->artisan('migrate:rollback', ['--path' => $path])->assertSuccessful();
        $this->artisan('migrate', ['--path' => $path])->assertSuccessful();

        $this->assertSame($payments, Payment::count());
        $this->assertSame($payments, LedgerEntry::where('type', 'payment')->count());
        $this->assertSame(1, LedgerEntry::where('payment_id', $p->id)->where('type', 'reversal')->count());
        foreach ($balances as $id => $bal) {
            $this->assertEqualsWithDelta($bal, Ledger::balance($id), 0.001, "Account $id");
        }
    }

    public function test_entries_cannot_be_updated_or_deleted(): void
    {
        $entry = LedgerEntry::firstOrFail();
        try {
            $entry->update(['amount_cents' => 1]);
            $this->fail('update allowed');
        } catch (LedgerImmutable) {
        }
        try {
            $entry->delete();
            $this->fail('delete allowed');
        } catch (LedgerImmutable) {
        }
        // The database trigger stops raw updates too.
        $this->expectException(QueryException::class);
        DB::table('ledger_entries')->where('id', $entry->id)->update(['amount_cents' => 1]);
    }

    public function test_payments_are_immutable_and_only_voidable_once(): void
    {
        $p = Payment::where('is_void', false)->firstOrFail();
        $this->expectException(LedgerImmutable::class);
        $p->update(['amount' => 1]);
    }

    public function test_payment_cannot_be_deleted(): void
    {
        $this->expectException(LedgerImmutable::class);
        Payment::firstOrFail()->delete();
    }

    public function test_payment_and_void_post_entry_and_reversal(): void
    {
        $a = $this->account();
        $before = $a->balance();
        $this->actingAs(User::where('role', 'admin')->first())
            ->post("/finance/accounts/{$a->enrollment_id}/pay", ['amount' => 500, 'method' => 'cash', 'pay_key' => 'other'])->assertSessionHas('ok');
        $p = $a->payments()->latest('id')->first();
        $this->assertEqualsWithDelta($before - 500, $a->balance(), 0.001);
        $this->assertSame(-50000, LedgerEntry::where('payment_id', $p->id)->where('type', 'payment')->value('amount_cents'));

        $this->post("/finance/payments/{$p->id}/void", ['void_reason' => 'Wrong student'])->assertSessionHas('ok');
        $this->post("/finance/payments/{$p->id}/void", ['void_reason' => 'Again'])->assertSessionHas('ok');
        $this->assertEqualsWithDelta($before, $a->balance(), 0.001);
        $this->assertSame(1, LedgerEntry::where('payment_id', $p->id)->where('type', 'reversal')->count());
        $this->assertTrue($p->fresh()->is_void);
        $this->assertSame('Wrong student', $p->fresh()->void_reason);
    }

    public function test_cashier_cannot_void_adjust_or_reverse(): void
    {
        $a = $this->account();
        $cashier = User::where('role', 'cashier')->first();
        $this->actingAs($cashier)->post('/finance/payments/'.Payment::first()->id.'/void', ['void_reason' => 'x'])->assertForbidden();
        $this->post("/finance/accounts/{$a->enrollment_id}/adjust", ['direction' => 'reduce', 'amount' => 10, 'reason' => 'Nope', 'request_key' => 'k1'])->assertForbidden();
        $this->get("/finance/accounts/{$a->enrollment_id}/ledger")->assertOk()->assertDontSee('Post an adjustment');
    }

    public function test_adjustment_is_idempotent_and_reversible_once(): void
    {
        $a = $this->account();
        $before = $a->balance();
        $admin = User::where('role', 'admin')->first();
        $form = ['direction' => 'reduce', 'amount' => 250.5, 'reason' => 'Sibling goodwill', 'request_key' => 'abc123'];
        $this->actingAs($admin)->post("/finance/accounts/{$a->enrollment_id}/adjust", $form)->assertSessionHas('ok');
        $this->post("/finance/accounts/{$a->enrollment_id}/adjust", $form);   // double submit
        $this->assertSame(1, LedgerEntry::where('student_account_id', $a->id)->where('type', 'adjustment')->count());
        $this->assertEqualsWithDelta($before - 250.5, $a->balance(), 0.001);

        $adj = LedgerEntry::where('type', 'adjustment')->first();
        $this->post("/finance/ledger/{$adj->id}/reverse", ['reason' => 'Entered by mistake'])->assertSessionHas('ok');
        $this->post("/finance/ledger/{$adj->id}/reverse", ['reason' => 'Again']);
        $this->assertSame(1, LedgerEntry::where('reverses_id', $adj->id)->count());
        $this->assertEqualsWithDelta($before, $a->balance(), 0.001);

        // A reversal cannot be reversed, and payments are undone by voiding instead.
        $rev = LedgerEntry::where('reverses_id', $adj->id)->first();
        $this->post("/finance/ledger/{$rev->id}/reverse", ['reason' => 'Nope'])->assertSessionHas('error');
        $pay = LedgerEntry::where('type', 'payment')->first();
        $this->post("/finance/ledger/{$pay->id}/reverse", ['reason' => 'Nope'])->assertSessionHas('error');

        $this->get("/finance/accounts/{$a->enrollment_id}/ledger")->assertOk()->assertSee('Sibling goodwill')->assertSee('(reversed)');
    }

    public function test_reassessment_posts_only_the_difference(): void
    {
        $a = $this->account();
        $count = $a->ledger()->count();
        $a->update(['net_amount' => $a->net_amount + 100]);
        $this->assertSame($count + 1, $a->ledger()->count());
        $this->assertSame(10000, $a->ledger()->get()->last()->amount_cents);
        $a->update(['net_amount' => $a->net_amount]);   // no change, no entry
        $this->assertSame($count + 1, $a->ledger()->count());
    }

    public function test_cancelled_charge_is_reversed(): void
    {
        $a = $this->account();
        $before = $a->balance();
        $c = $a->charges()->create(['description' => 'Field trip', 'amount' => 300]);
        $this->assertEqualsWithDelta($before + 300, $a->balance(), 0.001);
        $c->update(['is_void' => true]);
        $this->assertEqualsWithDelta($before, $a->balance(), 0.001);
    }

    public function test_discount_policy_best_only_and_cap(): void
    {
        $a = $this->account();
        $e = $a->enrollment;
        $big = Discount::create(['name' => 'Big', 'type' => 'percent', 'value' => 50, 'tuition_only' => false]);
        $small = Discount::create(['name' => 'Small', 'type' => 'fixed', 'value' => 100, 'tuition_only' => false]);
        $schol = Discount::create(['name' => 'Scholar', 'type' => 'fixed', 'value' => 200, 'tuition_only' => false, 'is_scholarship' => true]);
        $gross = $a->gross_amount;

        Setting::put('discount_stacking', 'stack');
        Setting::put('discount_cap_percent', '100');
        $this->assertEqualsWithDelta(round($gross * .5, 2) + 300, Billing::assess($e, $a->payment_plan, [$big->id, $small->id, $schol->id])->discount_amount, 0.01);

        Setting::put('discount_stacking', 'best');
        Setting::put('discount_scholarship_stacks', '0');
        $this->assertEqualsWithDelta(round($gross * .5, 2), Billing::assess($e, $a->payment_plan, [$big->id, $small->id, $schol->id])->discount_amount, 0.01);

        Setting::put('discount_scholarship_stacks', '1');
        $this->assertEqualsWithDelta(round($gross * .5, 2) + 200, Billing::assess($e, $a->payment_plan, [$big->id, $small->id, $schol->id])->discount_amount, 0.01);

        Setting::put('discount_stacking', 'stack');
        Setting::put('discount_cap_percent', '20');
        $acc = Billing::assess($e, $a->payment_plan, [$big->id, $small->id]);
        $this->assertEqualsWithDelta(round($gross * .2, 2), $acc->discount_amount, 0.01);
        $this->assertSame(['Big'], $acc->discounts()->with('discount')->get()->pluck('discount.name')->all());
        $this->assertEqualsWithDelta($this->legacyBalance($acc), Ledger::balance($acc), 0.001);
    }

    public function test_discount_worth_never_exceeds_base(): void
    {
        $d = new Discount(['type' => 'fixed', 'value' => 9999, 'tuition_only' => true]);
        $this->assertSame(500.0, DiscountPolicy::worth($d, 1000, 500));
        $d = new Discount(['type' => 'percent', 'value' => 150, 'tuition_only' => false]);
        $this->assertSame(1000.0, DiscountPolicy::worth($d, 1000, 500));
    }

    public function test_cashier_cannot_change_discounts_after_payment(): void
    {
        $a = StudentAccount::get()->first(fn ($x) => $x->payments()->where('is_void', false)->exists());
        $d = Discount::create(['name' => 'Late add', 'type' => 'fixed', 'value' => 100]);
        $this->actingAs(User::where('role', 'cashier')->first())
            ->post("/finance/accounts/{$a->enrollment_id}/assess", ['payment_plan' => $a->payment_plan, 'discount_ids' => [$d->id]])->assertSessionHas('error');
        $this->actingAs(User::where('role', 'admin')->first())
            ->post("/finance/accounts/{$a->enrollment_id}/assess", ['payment_plan' => $a->payment_plan, 'discount_ids' => [$d->id]])->assertSessionHas('ok');
    }

    public function test_family_chooses_plan_once_on_first_login(): void
    {
        $this->assertGreaterThan(1, PaymentPlan::count());
        $student = Student::whereNotNull('user_id')->get()->first(fn ($s) => $s->currentEnrollment()?->account);
        $a = $student->currentEnrollment()->account;
        $a->payments()->where('is_void', false)->get()->each(fn ($p) => Billing::voidPayment($p, 'test'));
        $a->forceFill(['assessed_at' => now(), 'plan_chosen_at' => null])->save();

        $this->actingAs($student->user)->get('/portal')->assertRedirect('/portal/plan');
        $this->get('/portal/plan')->assertOk()->assertSee('How would you like to pay');
        $plan = PaymentPlan::orderByDesc('installments')->first();
        $this->post('/portal/plan', ['payment_plan' => $plan->id])->assertRedirect('/portal/account');
        $a->refresh();
        $this->assertSame((string) $plan->id, (string) $a->payment_plan);
        $this->assertNotNull($a->plan_chosen_at);
        $this->assertSame($plan->installments, $a->installments()->count());

        // Second try is refused; home no longer redirects.
        $other = PaymentPlan::orderBy('installments')->first();
        $this->post('/portal/plan', ['payment_plan' => $other->id])->assertSessionHas('ok', 'The payment plan is already set.');
        $this->assertSame((string) $plan->id, (string) $a->fresh()->payment_plan);
        $this->get('/portal')->assertOk();
        $this->assertEqualsWithDelta($this->legacyBalance($a->fresh()), Ledger::balance($a), 0.001);
    }

    public function test_plan_choice_can_be_turned_off(): void
    {
        $this->actingAs(User::where('role', 'admin')->first())->post('/settings/finance', [
            'discount_stacking' => 'best', 'discount_cap_percent' => 80, 'discount_scholarship_stacks' => 0, 'plan_choice_by_family' => 0,
        ])->assertSessionHas('ok');
        $this->assertSame('0', Setting::get('plan_choice_by_family'));
        $this->assertSame('best', DiscountPolicy::mode());
        $this->assertSame(80.0, DiscountPolicy::capPercent());
        $this->get('/settings/finance')->assertOk()->assertSee('Discount policy');
        $this->actingAs(User::where('role', 'cashier')->first())->get('/settings/finance')->assertForbidden();
    }
}
