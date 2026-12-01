<?php

namespace Tests\Feature;

use App\Models\LedgerEntry;
use App\Models\ShopItem;
use App\Models\ShopOrder;
use App\Models\StudentAccount;
use App\Models\User;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Blade;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/** Bookstore checkout, quantities and the order steps (Ordered → Approved → Payment → Preparing → Ready → Completed). */
class BookstoreStepsTest extends TestCase
{
    use RefreshDatabase;

    private User $store;

    private $student;

    private StudentAccount $account;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $this->store = User::where('role', 'bookstore')->first();
        $this->account = StudentAccount::with('enrollment.student.guardians.user')->get()->first(fn ($a) => $a->enrollment->student->user_id && $a->enrollment->student->guardians->first()?->user && $a->enrollment->student->currentEnrollment()?->account?->id === $a->id);
        $this->student = $this->account->enrollment->student;
    }

    private function order(array $cart): TestResponse
    {
        return $this->actingAs($this->student->user)->post("/portal/shop/{$this->student->id}", ['cart' => $cart]);
    }

    public function test_checkout_with_a_quantity_reserves_that_many_and_tells_the_page_to_empty_the_bag(): void
    {
        $item = ShopItem::create(['name' => 'Notebook', 'category' => 'book', 'price' => 50, 'stock' => 10]);
        $this->order([['id' => $item->id, 'qty' => 3]])->assertRedirect()->assertSessionHas('placed');
        $o = ShopOrder::latest('id')->first();
        $this->assertSame(3, $o->lines->first()->qty);
        $this->assertEqualsWithDelta(150, $o->total, 0.01);
        $this->assertSame(7, $item->fresh()->stock);
        // The bag only empties after a confirmed order (it used to empty on submit and send an empty cart).
        $this->get('/portal/shop')->assertOk()->assertSee('placed: true', false);
    }

    public function test_quantity_is_validated_on_the_server(): void
    {
        $item = ShopItem::create(['name' => 'Ruler', 'category' => 'other', 'price' => 20, 'stock' => 4]);
        $this->order([['id' => $item->id, 'qty' => 5]])->assertSessionHasErrors('cart');
        $this->order([['id' => $item->id, 'qty' => 0]])->assertSessionHasErrors('cart.0.qty');
        $this->order([['id' => $item->id, 'qty' => 21]])->assertSessionHasErrors('cart.0.qty');
        // two lines of the same item (sizes) are checked against stock together
        $shirt = ShopItem::create(['name' => 'Shirt', 'category' => 'uniform', 'price' => 300, 'stock' => 3, 'sizes' => ['S', 'M']]);
        $this->order([['id' => $shirt->id, 'qty' => 2, 'size' => 'S'], ['id' => $shirt->id, 'qty' => 2, 'size' => 'M']])->assertSessionHasErrors('cart');
        $this->order([])->assertSessionHasErrors('cart');
        $this->assertSame(0, ShopOrder::count());
        $this->assertSame(4, $item->fresh()->stock);
        $this->assertSame(3, $shirt->fresh()->stock);
    }

    public function test_full_order_steps_with_timestamps_notifications_and_guards(): void
    {
        $item = ShopItem::create(['name' => 'PE shirt', 'category' => 'uniform', 'price' => 250, 'stock' => 5]);
        $this->order([['id' => $item->id, 'qty' => 2]]);
        $o = ShopOrder::latest('id')->first();
        $this->assertSame(['done', 'current', 'upcoming', 'upcoming', 'upcoming', 'upcoming'], array_column($o->steps(), 'state'));

        $this->actingAs($this->store);
        $this->post("/bookstore/orders/{$o->id}", ['status' => 'preparing'])->assertSessionHas('error');
        $this->post("/bookstore/orders/{$o->id}", ['status' => 'approved'])->assertSessionHas('ok');
        $o->refresh();
        $this->assertNotNull($o->approved_at);
        $this->assertSame('current', $o->steps()[2]['state'], 'payment is next');
        $parent = $this->student->guardians->first()->user;
        $this->assertTrue($parent->notifications()->get()->contains(fn ($n) => str_contains(json_encode($n->data), 'please pay')));
        // cannot prepare or release before payment
        $this->post("/bookstore/orders/{$o->id}", ['status' => 'preparing'])->assertSessionHas('error');
        $this->post("/bookstore/orders/{$o->id}", ['status' => 'released'])->assertSessionHas('error');

        // paid at the cashier → the payment step completes by itself
        $this->actingAs(User::where('role', 'cashier')->first())->post('/finance/accounts/'.$this->account->enrollment_id.'/pay', ['amount' => 500, 'method' => 'cash', 'pay_key' => 'order:'.$o->charge->id])->assertSessionHasNoErrors();
        $o->refresh();
        $this->assertNotNull($o->paid_at);
        $this->assertSame('paid', $o->shownStatus());
        $this->assertSame('current', $o->steps()[3]['state']);

        $this->actingAs($this->store);
        $this->post("/bookstore/orders/{$o->id}", ['status' => 'ready'])->assertSessionHas('error');   // prepare first
        $this->post("/bookstore/orders/{$o->id}", ['status' => 'preparing'])->assertSessionHas('ok');
        $this->post("/bookstore/orders/{$o->id}", ['status' => 'cancelled', 'reason' => 'x'])->assertSessionHas('error');
        $this->post("/bookstore/orders/{$o->id}", ['status' => 'ready'])->assertSessionHas('ok');
        $this->assertTrue($this->student->user->notifications()->get()->contains(fn ($n) => str_contains(json_encode($n->data), 'claim it')));
        $this->post("/bookstore/orders/{$o->id}", ['status' => 'released'])->assertSessionHas('ok');
        $o->refresh();
        $this->assertSame('released', $o->status);
        $this->assertSame(array_fill(0, 6, 'done'), array_column($o->steps(), 'state'));
        foreach (['approved_at', 'paid_at', 'preparing_at', 'ready_at', 'completed_at'] as $c) {
            $this->assertNotNull($o->$c, $c);
        }
        $this->actingAs($this->student->user)->get('/portal/shop')->assertOk()->assertSee('aria-current', false)->assertSee(__('bookstore.next.done'));
        $this->actingAs($this->store)->getJson('/bookstore/orders.json')->assertOk()->assertJsonPath('orders.0.steps.5.state', 'done');
    }

    public function test_decline_needs_a_reason_restocks_and_shows_the_reason_in_the_steps(): void
    {
        $item = ShopItem::create(['name' => 'Cap', 'category' => 'merch', 'price' => 100, 'stock' => 2]);
        $this->order([['id' => $item->id, 'qty' => 2]]);
        $o = ShopOrder::latest('id')->first();
        $this->actingAs($this->store)->post("/bookstore/orders/{$o->id}", ['status' => 'approved']);
        $entries = LedgerEntry::count();
        $this->post("/bookstore/orders/{$o->id}", ['status' => 'cancelled'])->assertSessionHasErrors('reason');
        $this->post("/bookstore/orders/{$o->id}", ['status' => 'cancelled', 'reason' => 'Sold out'])->assertSessionHas('ok');
        $o->refresh();
        $this->assertSame(2, $item->fresh()->stock);
        $this->assertNotNull($o->cancelled_at);
        $this->assertSame(LedgerEntry::count(), $entries + 1, 'the charge is reversed by a new ledger entry, not deleted');
        $failed = collect($o->steps())->firstWhere('state', 'failed');
        $this->assertStringContainsString('Sold out', $failed['note']);
    }

    public function test_approval_checks_availability(): void
    {
        $item = ShopItem::create(['name' => 'Mug', 'category' => 'souvenir', 'price' => 150]);
        $this->order([['id' => $item->id, 'qty' => 1]]);
        $o = ShopOrder::latest('id')->first();
        $item->update(['is_active' => false]);
        $this->actingAs($this->store)->post("/bookstore/orders/{$o->id}", ['status' => 'approved'])->assertSessionHas('error');
        $this->assertSame('placed', $o->fresh()->status);
    }

    public function test_steps_component_is_accessible_and_accepts_positional_arrays(): void
    {
        $html = Blade::render('<x-steps :steps="$s" label="Progress" />', ['s' => [['Requested', 'done', 'Nov 25, 2026 9:00 AM', null], ['Payment', 'current', null, 'Pay at the cashier'], ['Pickup', 'upcoming', null, null]]]);
        $this->assertStringContainsString('<ol', $html);
        $this->assertSame(1, substr_count($html, 'aria-current="step"'));
        $this->assertStringContainsString('Pay at the cashier', $html);
        $this->assertStringContainsString('Nov 25, 2026 9:00 AM', $html);
        $this->assertStringNotContainsString('<script', $html);
    }

    public function test_filipino_strings_exist_for_every_english_key(): void
    {
        $flat = fn ($a) => collect(Arr::dot($a))->keys()->sort()->values()->all();
        $this->assertSame($flat(require lang_path('en/bookstore.php')), $flat(require lang_path('fil/bookstore.php')));
        $this->assertSame(array_keys(require lang_path('en/steps.php')), array_keys(require lang_path('fil/steps.php')));
    }
}
