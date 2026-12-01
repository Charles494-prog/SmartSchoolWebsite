<?php

namespace Tests\Feature;

use App\Models\GatewayEvent;
use App\Models\OnlineCheckout;
use App\Models\PaymentChannel;
use App\Models\PaymentProof;
use App\Models\StudentAccount;
use App\Models\User;
use App\Services\PayMongo;
use App\Support\PaymentMethods;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class PaymentChannelsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $this->withoutVite();
        Storage::fake('local');
    }

    private function admin(): User
    {
        return User::where('role', 'admin')->first();
    }

    private function png(string $name = 'qr.png'): UploadedFile
    {
        $img = imagecreatetruecolor(20, 20);
        ob_start();
        imagepng($img);

        return UploadedFile::fake()->createWithContent($name, (string) ob_get_clean());
    }

    public function test_cash_toggle_is_saved_and_shown_to_families(): void
    {
        $this->actingAs($this->admin())->get('/payment-methods')->assertOk()->assertSee(__('payments.cash_title'));
        $this->post('/payment-methods/cash', ['pay_cash' => 0])->assertSessionHas('ok');
        $this->assertFalse(PaymentMethods::cashOn());
        $this->post('/payment-methods/cash', ['pay_cash' => 1]);
        $this->assertTrue(PaymentMethods::cashOn());
        $this->actingAs(User::where('role', 'cashier')->first())->post('/payment-methods/cash', ['pay_cash' => 0])->assertForbidden();
        $this->assertTrue(PaymentMethods::cashOn());
    }

    public function test_channel_uses_provider_catalogue_and_safe_qr(): void
    {
        $this->actingAs($this->admin())->post('/payment-methods', ['kind' => 'gcash', 'provider' => 'maya', 'account_number' => '0917', 'qr' => $this->png()])->assertSessionHas('ok');
        $c = PaymentChannel::latest('id')->first();
        $this->assertSame('maya', $c->provider);
        $this->assertSame('Maya', $c->name);
        $this->assertStringEndsWith('.png', $c->qr_path);
        Storage::disk('local')->assertExists($c->qr_path);

        // A bank key is not a valid e-wallet; "other" bank needs a name; non-images are refused.
        $this->post('/payment-methods', ['kind' => 'gcash', 'provider' => 'bdo'])->assertSessionHasErrors('provider');
        $this->post('/payment-methods', ['kind' => 'bank', 'provider' => 'other'])->assertSessionHasErrors('name');
        $this->post('/payment-methods', ['kind' => 'bank', 'provider' => 'bdo', 'qr' => UploadedFile::fake()->createWithContent('qr.png', '<?php echo 1;')])->assertSessionHasErrors('qr');
        $this->post('/payment-methods', ['kind' => 'bank', 'provider' => 'bdo'])->assertSessionHas('ok');
        $this->assertSame('BDO Unibank', PaymentChannel::latest('id')->first()->name);
    }

    public function test_proof_upload_is_reencoded_and_inactive_channel_refused(): void
    {
        $ch = PaymentChannel::create(['name' => 'GCash', 'kind' => 'gcash', 'provider' => 'gcash', 'is_active' => true]);
        $off = PaymentChannel::create(['name' => 'Old', 'kind' => 'bank', 'provider' => 'bpi', 'is_active' => false]);
        $account = StudentAccount::get()->first(fn ($a) => $a->balance() > 600);
        $kid = $account->enrollment->student;
        $parent = $kid->guardians()->first()->user;

        $this->actingAs($parent)->post("/portal/pay/{$kid->id}", ['payment_channel_id' => $off->id, 'amount' => 100, 'reference' => 'R1', 'screenshot' => $this->png('r.png')])
            ->assertSessionHasErrors('payment_channel_id');
        $this->post("/portal/pay/{$kid->id}", ['payment_channel_id' => $ch->id, 'amount' => 100, 'reference' => 'R1', 'screenshot' => UploadedFile::fake()->create('r.pdf', 10, 'application/pdf')])
            ->assertSessionHasErrors('screenshot');
        $this->post("/portal/pay/{$kid->id}", ['payment_channel_id' => $ch->id, 'amount' => 100, 'reference' => 'R1', 'screenshot' => $this->png('r.png')])->assertSessionHas('ok');
        $proof = PaymentProof::latest('id')->first();
        $this->assertStringStartsWith('payment-proofs/', $proof->screenshot_path);
        Storage::disk('local')->assertExists($proof->screenshot_path);
    }

    public function test_expired_and_failed_events_never_undo_a_payment(): void
    {
        $u = $this->admin();
        $open = OnlineCheckout::create(['user_id' => $u->id, 'checkout_id' => 'cs_open', 'amount' => 100, 'purpose' => 'x', 'is_test' => true]);
        $paid = OnlineCheckout::create(['user_id' => $u->id, 'checkout_id' => 'cs_paid', 'amount' => 100, 'purpose' => 'x', 'is_test' => true, 'status' => 'paid']);
        $ev = fn ($id, $type, $cs) => GatewayEvent::create(['provider' => 'paymongo', 'event_id' => $id, 'type' => $type, 'livemode' => false,
            'payload' => ['data' => ['attributes' => ['data' => ['id' => $cs]]]]]);

        PayMongo::process($e1 = $ev('e1', 'checkout_session.expired', 'cs_open'));
        PayMongo::process($e2 = $ev('e2', 'checkout_session.expired', 'cs_paid'));
        PayMongo::process($e3 = $ev('e3', 'payment.failed', 'pay_x'));

        $this->assertSame('expired', $open->fresh()->status);
        $this->assertSame('paid', $paid->fresh()->status);
        $this->assertSame('processed', $e1->fresh()->status);
        $this->assertSame('Already paid', $e2->fresh()->message);
        $this->assertSame('processed', $e3->fresh()->status);
        $this->assertContains('payment.failed', PayMongo::EVENTS);
    }

    public function test_channels_page_is_translated_to_filipino(): void
    {
        $u = $this->admin();
        $u->update(['preferences' => array_merge($u->preferences ?? [], ['locale' => 'fil'])]);
        PaymentChannel::create(['name' => 'GCash', 'kind' => 'gcash', 'provider' => 'gcash', 'is_active' => true]);
        $this->actingAs($u)->get('/payment-methods')->assertOk()
            ->assertSee('Mga paraan ng pagbayad')->assertSee('Magdagdag ng paraan ng pagbayad')->assertSee('Nakikita ng pamilya')
            ->assertDontSee('Add a payment method')->assertDontSee('Shown to families');
    }

    public function test_only_admins_manage_channels_and_removal_deletes_qr(): void
    {
        $cashier = User::where('role', 'cashier')->first();
        $this->actingAs($cashier)->post('/payment-methods', ['kind' => 'bank', 'provider' => 'bdo'])->assertForbidden();
        $this->actingAs($this->admin())->post('/payment-methods', ['kind' => 'gcash', 'provider' => 'gcash', 'qr' => $this->png()]);
        $c = PaymentChannel::latest('id')->first();
        $this->actingAs($cashier)->delete("/payment-methods/{$c->id}")->assertForbidden();
        $this->actingAs($this->admin())->delete("/payment-methods/{$c->id}")->assertSessionHas('ok');
        $this->assertNull(PaymentChannel::find($c->id));
        Storage::disk('local')->assertMissing($c->qr_path);
    }
}
