<?php

namespace Tests\Feature;

use App\Models\Discount;
use App\Models\Enrollment;
use App\Models\FeeItem;
use App\Models\Payment;
use App\Models\SchoolYear;
use App\Models\Setting;
use App\Models\ShopItem;
use App\Models\ShopOrder;
use App\Models\User;
use App\Services\Billing;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class FinanceNoFeesOrderTest extends TestCase
{
    use RefreshDatabase;

    private Enrollment $e;

    private User $cashier;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $this->e = Enrollment::where('school_year_id', SchoolYear::current()->id)->where('status', 'enrolled')->firstOrFail();
        $this->cashier = User::where('role', 'cashier')->firstOrFail();
    }

    private function noFees(): void
    {
        $this->e->account?->delete();
        FeeItem::query()->delete();
        Billing::assess($this->e->fresh());
        $this->e = $this->e->fresh();
        $this->assertEquals(0, $this->e->account->net_amount);
    }

    private function order(float $price = 250): ShopOrder
    {
        $item = ShopItem::whereNull('sizes')->firstOrFail();
        $item->update(['stock' => 5, 'price' => $price]);
        $this->actingAs(User::where('role', 'admin')->firstOrFail())
            ->post('/bookstore/walk-in', ['student_id' => $this->e->student_id, 'cart' => [['id' => $item->id, 'qty' => 1]]])->assertSessionHas('walkin');

        return ShopOrder::latest('id')->firstOrFail();
    }

    private function page()
    {
        return $this->actingAs($this->cashier)->get("/finance/accounts/{$this->e->id}")->assertOk();
    }

    private function pay(array $data)
    {
        return $this->actingAs($this->cashier)->post("/finance/accounts/{$this->e->id}/pay", $data + ['method' => 'cash']);
    }

    public function test_no_fees_and_no_order_says_nothing_to_collect(): void
    {
        $this->noFees();
        $this->page()->assertSee('nothing to collect')->assertDontSee('Record payment');
        $this->pay(['amount' => 1])->assertSessionHasErrors('amount');
        $this->assertSame(0, Payment::where('student_account_id', $this->e->account->id)->count());
    }

    public function test_unpaid_order_is_collected_in_parts_then_nothing_is_left(): void
    {
        $this->noFees();
        $order = $this->order();
        $key = 'order:'.$order->charge->id;
        $this->page()->assertSee('Bookstore order #'.$order->id)->assertSee('Record payment')->assertSee('0% paid')->assertDontSee('100% paid')->assertDontSee('nothing to collect');

        $this->pay(['amount' => 100, 'pay_key' => $key])->assertSessionHasNoErrors()->assertSessionHas('ok')->assertSessionHas('receipt');
        $this->assertSame('awaiting', $order->fresh()->shownStatus());
        $this->assertEquals(150, $order->charge->fresh()->remaining());
        $this->page()->assertSee('40% paid')->assertSee('Record payment');

        $this->pay(['amount' => 150, 'pay_key' => $key])->assertSessionHasNoErrors();
        $this->assertSame('paid', $order->fresh()->shownStatus());
        $this->assertEquals(0, $this->e->account->fresh()->balance());
        $this->page()->assertSee('100% paid')->assertSee('Fully paid.')->assertDontSee('nothing to collect')->assertDontSee('Record payment');
        $this->pay(['amount' => 1, 'pay_key' => $key])->assertSessionHasErrors('amount');
        $url = "/finance/accounts/{$this->e->id}";
        $this->from($url)->followingRedirects()->post($url.'/pay', ['amount' => 150, 'method' => 'cash', 'pay_key' => $key])
            ->assertOk()->assertSee('This payment was not recorded.');
    }

    public function test_bad_amounts_are_refused(): void
    {
        $this->noFees();
        $order = $this->order();
        foreach (['250.01', '0', '-5', 'abc', '', '0.004'] as $bad) {
            $this->pay(['amount' => $bad, 'pay_key' => 'order:'.$order->charge->id])->assertSessionHasErrors('amount');
        }
        $this->pay(['amount' => 100, 'method' => 'gcash'])->assertSessionHasErrors('reference');
        $this->assertSame(0, Payment::where('student_account_id', $this->e->account->id)->count());
        $this->assertEquals(250, $this->e->account->balance());
    }

    public function test_a_last_balance_below_one_peso_can_be_paid_exactly(): void
    {
        $this->noFees();
        $order = $this->order();
        $this->pay(['amount' => '249.50'])->assertSessionHasNoErrors();
        $this->pay(['amount' => '1'])->assertSessionHasErrors('amount');
        $this->pay(['amount' => '0.50'])->assertSessionHasNoErrors();
        $this->assertSame('paid', $order->fresh()->shownStatus());
        $this->assertEquals(0, $this->e->account->balance());
    }

    public function test_fees_and_an_order_are_kept_apart(): void
    {
        Billing::assess($this->e);
        $this->e = $this->e->fresh();
        $before = $this->e->account->tuitionBalance();
        $this->assertGreaterThan(0, $before);
        $order = $this->order();
        $this->page()->assertSee('Bookstore order #'.$order->id)->assertSee('Record payment');
        $this->pay(['amount' => 250, 'pay_key' => 'order:'.$order->charge->id])->assertSessionHasNoErrors();
        $this->assertSame('paid', $order->fresh()->shownStatus());
        $this->assertEquals($before, $this->e->account->fresh()->tuitionBalance());
    }

    public function test_full_scholar_is_fully_paid_not_missing_fees(): void
    {
        $free = Discount::create(['name' => 'Full scholar', 'type' => 'percent', 'value' => 100, 'tuition_only' => false, 'is_scholarship' => true]);
        $a = Billing::assess($this->e, null, [$free->id]);
        $this->e = $this->e->fresh();
        $this->assertGreaterThan(0, $a->gross_amount);
        $this->assertEquals(0, $a->net_amount);
        $this->assertLessThanOrEqual(0, $a->balance());
        $this->page()->assertDontSee('nothing to collect')->assertSee('Fully paid.');
    }

    public function test_grade_with_fees_is_not_reported_as_missing_fees_before_setup(): void
    {
        $this->e->account?->delete();
        $this->e = $this->e->fresh();
        $order = $this->order();
        $this->e = $this->e->fresh();
        $this->assertNull($this->e->account->assessed_at);
        $this->page()->assertSee('Set up this student')->assertDontSee('No fees are set for')->assertSee('Record payment');
        $this->pay(['amount' => 250, 'pay_key' => 'order:'.$order->charge->id])->assertSessionHasNoErrors();
        $this->page()->assertDontSee('No fees are set for')->assertSee('fees are not set up yet, so there is nothing to collect');
    }

    public function test_finance_module_off_hides_the_page_and_refuses_payment(): void
    {
        $this->noFees();
        $order = $this->order();
        Setting::put('modules', json_encode(['bookstore']));
        $this->actingAs($this->cashier)->get("/finance/accounts/{$this->e->id}")->assertNotFound();
        $this->pay(['amount' => 250])->assertNotFound();
        $this->assertEquals(250, $order->charge->fresh()->remaining());
        Setting::put('modules', json_encode(['bookstore', 'finance']));
        $this->page()->assertSee('Bookstore order #'.$order->id)->assertSee('Record payment');
    }

    public function test_people_without_finance_access_are_blocked(): void
    {
        $this->noFees();
        $order = $this->order();
        $url = "/finance/accounts/{$this->e->id}";
        foreach (['teacher', 'bookstore', 'parent', 'student'] as $role) {
            $u = User::where('role', $role)->first() ?? User::factory()->create(['role' => $role]);
            $this->assertNotSame(200, $this->actingAs($u)->get($url)->status(), $role);
            $this->actingAs($u)->post($url.'/pay', ['amount' => 250, 'method' => 'cash']);
        }
        $this->app['auth']->logout();
        $this->post($url.'/pay', ['amount' => 250, 'method' => 'cash'])->assertRedirect();
        $this->assertEquals(250, $order->charge->fresh()->remaining());
    }
}
