<?php

namespace Tests\Feature;

use App\Console\Commands\PruneOldData;
use App\Exceptions\IllegalStep;
use App\Http\Middleware\Idempotency;
use App\Models\AccountCharge;
use App\Models\OnlineCheckout;
use App\Models\Payment;
use App\Models\PaymentGateway;
use App\Models\PaymentProof;
use App\Models\Payroll;
use App\Models\ServiceRequest;
use App\Models\ShopItem;
use App\Models\ShopOrder;
use App\Models\StudentAccount;
use App\Models\User;
use App\Services\Payments\CheckoutSettlement;
use App\Support\RowLock;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use RuntimeException;
use Tests\TestCase;

class PaymentSafetyTest extends TestCase
{
    use RefreshDatabase;

    private User $cashier;

    private StudentAccount $account;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $this->withoutVite();
        $this->sendsOneTimeKey = false;
        $this->cashier = User::where('role', 'cashier')->first();
        $this->account = StudentAccount::with('enrollment.student.guardians.user')->get()->first(fn ($a) => $a->balance() > 2000
            && $a->enrollment->student->user_id && $a->enrollment->student->guardians->first()?->user
            && $a->enrollment->student->currentEnrollment()?->account?->id === $a->id);
    }

    private function pay(array $form, ?User $as = null)
    {
        return $this->actingAs($as ?? $this->cashier)->from("/finance/accounts/{$this->account->enrollment_id}")
            ->post("/finance/accounts/{$this->account->enrollment_id}/pay", $form + ['method' => 'cash']);
    }

    private function receipts(): int
    {
        return $this->account->payments()->count();
    }

    public function test_a_payment_without_a_key_is_refused_and_saves_nothing(): void
    {
        $before = $this->receipts();
        $this->pay(['amount' => 100])->assertRedirect()->assertSessionHas('error', __('ui.idem_missing'));
        $this->pay(['amount' => 100, '_idem' => 'short'])->assertSessionHas('error', __('ui.idem_missing'));
        $this->pay(['amount' => 100, '_idem' => ['array']])->assertSessionHas('error', __('ui.idem_missing'));
        $this->postJson("/finance/accounts/{$this->account->enrollment_id}/pay", ['amount' => 100, 'method' => 'cash'])
            ->assertStatus(422)->assertJson(['code' => 'idem_missing']);
        $this->assertSame($before, $this->receipts());
    }

    public function test_a_repeat_gets_the_first_answer_and_changed_details_are_refused(): void
    {
        $before = $this->receipts();
        $key = (string) Str::uuid();
        $first = $this->pay(['amount' => 100, '_idem' => $key])->assertSessionHas('ok');
        $said = session('ok');
        $again = $this->pay(['amount' => 100, '_idem' => $key])->assertSessionHas('ok', $said);
        $this->assertSame($first->headers->get('Location'), $again->headers->get('Location'));
        $this->assertSame($before + 1, $this->receipts());

        $this->pay(['amount' => 200, '_idem' => $key])->assertSessionHas('error', __('ui.idem_changed'));
        $this->assertSame($before + 1, $this->receipts());

        $this->pay(['amount' => 100, '_idem' => $key], User::where('role', 'admin')->first())->assertSessionHas('ok');
        $this->pay(['amount' => 100, '_idem' => (string) Str::uuid()])->assertSessionHas('ok');
        $this->assertSame($before + 3, $this->receipts());
    }

    public function test_a_refused_form_gives_its_key_back(): void
    {
        $before = $this->receipts();
        $key = (string) Str::uuid();
        $this->pay(['amount' => $this->account->balance() + 1, '_idem' => $key])->assertSessionHasErrors('amount');
        $this->assertSame(0, DB::table('idempotency_keys')->where('key', $key)->count());
        $this->pay(['amount' => 100, '_idem' => $key])->assertSessionHasNoErrors()->assertSessionHas('ok');
        $this->assertSame($before + 1, $this->receipts());
    }

    public function test_after_an_error_page_the_key_is_kept_only_when_money_was_saved(): void
    {
        $before = $this->receipts();
        $crash = true;
        Payment::created(function () use (&$crash) {
            if ($crash) {
                throw new RuntimeException('before saving');
            }
        });
        $key = (string) Str::uuid();
        $this->pay(['amount' => 100, '_idem' => $key])->assertStatus(500);
        $this->assertSame($before, $this->receipts());
        $this->assertSame(0, DB::table('idempotency_keys')->where('key', $key)->count());
        $crash = false;
        $this->pay(['amount' => 100, '_idem' => $key])->assertSessionHas('ok');
        $this->assertSame($before + 1, $this->receipts());

        Route::post('/test-crash-after-saving', function () {
            RowLock::transaction(fn () => AccountCharge::create(['student_account_id' => $this->account->id, 'description' => 'Crash test', 'amount' => 5]));
            throw new RuntimeException('after saving');
        })->middleware(['web', Idempotency::class])->name('finance.pay');
        Route::getRoutes()->refreshNameLookups();
        $key = (string) Str::uuid();
        $this->post('/test-crash-after-saving', ['_idem' => $key])->assertStatus(500);
        $this->post('/test-crash-after-saving', ['_idem' => $key])->assertSessionHas('ok', __('ui.already_saved'));
        $this->assertSame(1, AccountCharge::where('description', 'Crash test')->count());
    }

    public function test_work_undone_by_an_outer_transaction_does_not_keep_the_key(): void
    {
        Route::post('/test-undone', fn () => DB::transaction(function () {
            RowLock::transaction(fn () => AccountCharge::create(['student_account_id' => $this->account->id, 'description' => 'Undone', 'amount' => 5]));
            throw new RuntimeException('notice failed');
        }))->middleware(['web', Idempotency::class])->name('finance.pay');
        Route::getRoutes()->refreshNameLookups();
        $key = (string) Str::uuid();
        $this->post('/test-undone', ['_idem' => $key])->assertStatus(500);
        $this->assertSame(0, AccountCharge::where('description', 'Undone')->count());
        $this->assertSame(0, DB::table('idempotency_keys')->where('key', $key)->count());
    }

    public function test_a_receipt_photo_over_the_upload_limit_gets_a_message_not_an_error_page(): void
    {
        $student = $this->account->enrollment->student;
        $photo = new UploadedFile(__FILE__, 'receipt.png', 'image/png', UPLOAD_ERR_INI_SIZE, true);
        $this->actingAs($student->guardians->first()->user)->from('/portal/account')
            ->post(route('portal.pay', $student), ['_idem' => (string) Str::uuid(), 'amount' => 100, 'reference' => 'BIG', 'screenshot' => $photo])
            ->assertRedirect('/portal/account')->assertSessionHasErrors('screenshot');
    }

    public function test_an_old_payroll_tab_gets_a_message_not_an_error_page(): void
    {
        $payroll = Payroll::create(['period_start' => '2026-01-01', 'period_end' => '2026-01-15', 'status' => 'paid']);
        $admin = User::where('role', 'admin')->first();
        foreach (['payroll.finalize', 'payroll.paid'] as $name) {
            $this->actingAs($admin)->from('/payroll')->post(route($name, $payroll), ['_idem' => (string) Str::uuid()])
                ->assertRedirect('/payroll')->assertSessionHas('error', __('ui.step_changed'));
        }
        $this->assertSame('paid', $payroll->fresh()->status);
    }

    public function test_every_money_route_exists_and_the_pages_print_a_new_key_each_time(): void
    {
        foreach (Idempotency::MONEY_ROUTES as $name) {
            $this->assertTrue(Route::has($name), $name);
        }
        $root = resource_path('views');
        $checked = 0;
        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS)) as $file) {
            preg_match_all('~<form\b(?:(?!</form>).)*~s', file_get_contents($file->getPathname()), $forms);
            foreach ($forms[0] as $form) {
                foreach (Idempotency::MONEY_ROUTES as $name) {
                    if (str_contains($form, "route('{$name}'")) {
                        $checked++;
                        $this->assertMatchesRegularExpression('/@idem\b|name="_idem"/', $form, $file->getFilename().' '.$name);
                    }
                }
            }
        }
        $this->assertGreaterThan(9, $checked);

        $key = function () {
            preg_match('/name="_idem" value="([^"]+)"/', $this->actingAs($this->cashier)->get("/finance/accounts/{$this->account->enrollment_id}")->assertOk()->getContent(), $m);

            return $m[1] ?? null;
        };
        $one = $key();
        $this->assertTrue(Str::isUuid($one));
        $this->assertNotSame($one, $key());
    }

    public static function steps(): array
    {
        return [
            'orders' => [ShopOrder::class, ['placed>approved', 'placed>cancelled', 'approved>preparing', 'approved>cancelled', 'preparing>ready', 'ready>released']],
            'proofs' => [PaymentProof::class, ['pending>approved', 'pending>rejected']],
            'checkouts' => [OnlineCheckout::class, ['pending>paid', 'pending>expired', 'expired>paid']],
            'payroll' => [Payroll::class, ['draft>finalized', 'finalized>paid']],
            'documents' => [ServiceRequest::class, ['requested>paid', 'requested>declined', 'paid>processing', 'paid>declined', 'processing>ready', 'processing>paid', 'processing>declined', 'ready>released', 'ready>processing', 'ready>declined']],
        ];
    }

    public function test_only_the_listed_steps_are_allowed(): void
    {
        foreach (self::steps() as $what => [$class, $allowed]) {
            $all = array_keys($class::TRANSITIONS);
            foreach ($all as $from) {
                foreach ($all as $to) {
                    $row = new $class;
                    $row->status = $from;
                    $this->assertSame(in_array("$from>$to", $allowed, true), $row->canMoveTo($to), "$what $from to $to");
                }
            }
        }
        $walkIn = new ShopOrder(['walk_in' => true]);
        $walkIn->status = 'approved';
        $this->assertTrue($walkIn->canMoveTo('released'));

        $payroll = Payroll::create(['period_start' => '2026-01-01', 'period_end' => '2026-01-15', 'prepared_by' => $this->cashier->id]);
        try {
            $payroll->update(['status' => 'paid']);
            $this->fail('A draft payroll was marked as paid.');
        } catch (IllegalStep) {
            $this->assertSame('draft', $payroll->fresh()->status);
        }
    }

    public function test_a_late_payment_after_the_checkout_expired_is_recorded_once(): void
    {
        $checkout = OnlineCheckout::create(['provider' => 'paymongo', 'checkout_id' => 'cs_late', 'student_account_id' => $this->account->id, 'user_id' => $this->cashier->id, 'amount' => 300, 'purpose' => 'Late', 'livemode' => false]);
        $before = $this->account->balance();
        $checkout->refresh()->moveTo('expired');
        $this->assertTrue(CheckoutSettlement::settle($checkout, 'pay_late'));
        $this->assertFalse(CheckoutSettlement::settle($checkout->fresh(), 'pay_late'));
        $this->assertSame('paid', $checkout->fresh()->status);
        $this->assertSame(1, Payment::where('reference', 'pay_late')->count());
        $this->assertEqualsWithDelta($before - 300, $this->account->fresh()->balance(), 0.01);
    }

    public function test_the_last_item_is_sold_once_and_a_failed_basket_takes_nothing(): void
    {
        $kid = $this->account->enrollment->student;
        $last = ShopItem::create(['name' => 'Last one', 'category' => 'book', 'price' => 50, 'stock' => 1]);
        $other = ShopItem::create(['name' => 'Plenty', 'category' => 'book', 'price' => 50, 'stock' => 9]);
        $free = ShopItem::create(['name' => 'No limit', 'category' => 'book', 'price' => 50, 'stock' => null]);
        $buy = fn (array $ids) => $this->actingAs($kid->user)->post("/portal/shop/{$kid->id}", ['_idem' => (string) Str::uuid(), 'cart' => array_map(fn ($id) => ['id' => $id, 'qty' => 1], $ids)]);
        $buy([$last->id])->assertSessionHasNoErrors();
        $buy([$other->id, $last->id])->assertSessionHasErrors(['cart' => __('bookstore.err.sold_out', ['item' => 'Last one'])]);
        $this->assertSame([0, 9], [$last->fresh()->stock, $other->fresh()->stock]);
        $buy([$free->id])->assertSessionHasNoErrors();
        $this->assertNull($free->fresh()->stock);
        $other->update(['is_active' => false]);
        $buy([$other->id])->assertSessionHasErrors('cart');
        $this->assertSame(9, $other->fresh()->stock);
    }

    public function test_an_open_online_checkout_is_used_again_for_thirty_minutes(): void
    {
        PaymentGateway::paymongo()->update(['enabled' => true, 'mode' => 'test', 'test_secret_key' => 'sk_test_abc123XYZ', 'test_webhook_secret' => 'whsk_x']);
        $n = 0;
        Http::fake(['api.paymongo.com/*' => function () use (&$n) {
            $n++;

            return Http::response(['data' => ['id' => 'cs_'.$n, 'attributes' => ['checkout_url' => 'https://checkout.paymongo.com/cs_'.$n]]]);
        }]);
        $kid = $this->account->enrollment->student;
        $open = fn (float $amount) => $this->actingAs($kid->guardians->first()->user)->post("/portal/pay-online/{$kid->id}", ['_idem' => (string) Str::uuid(), 'amount' => $amount]);
        $open(500)->assertRedirect('https://checkout.paymongo.com/cs_1');
        $open(500)->assertRedirect('https://checkout.paymongo.com/cs_1');
        $open(600)->assertRedirect('https://checkout.paymongo.com/cs_2');
        OnlineCheckout::where('checkout_id', 'cs_2')->first()->moveTo('expired');
        $open(600)->assertRedirect('https://checkout.paymongo.com/cs_3');
        $this->travel(31)->minutes();
        $open(500)->assertRedirect('https://checkout.paymongo.com/cs_4');
    }

    public function test_old_keys_are_cleaned_up_and_recent_ones_stay(): void
    {
        foreach (['old' => 31, 'new' => 29] as $name => $days) {
            DB::table('idempotency_keys')->insert(['owner' => 'user:1', 'key' => $name, 'route' => 'finance.pay', 'fingerprint' => str_repeat('a', 64), 'state' => 'done', 'created_at' => now()->subDays($days)]);
        }
        $command = collect(\Artisan::all())->first(fn ($c) => $c instanceof PruneOldData)->getName();
        $this->artisan($command)->assertSuccessful();
        $this->assertSame(['new'], DB::table('idempotency_keys')->pluck('key')->all());
    }
}
