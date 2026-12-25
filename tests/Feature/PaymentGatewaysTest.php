<?php

namespace Tests\Feature;

use App\Models\GatewayEvent;
use App\Models\OnlineCheckout;
use App\Models\PaymentChannel;
use App\Models\PaymentGateway;
use App\Models\PaymentProof;
use App\Models\Setting;
use App\Models\Student;
use App\Models\StudentAccount;
use App\Models\User;
use App\Services\Payments\Gateways;
use App\Services\PayPal;
use App\Support\PaymentConfirmation;
use App\Support\School;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class PaymentGatewaysTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $this->withoutVite();
        Storage::fake('local');
        Http::preventStrayRequests(); // never call a real gateway
    }

    private function admin(): User
    {
        return User::where('role', 'admin')->first();
    }

    private function paypalReady(): PaymentGateway
    {
        $g = PaymentGateway::paypal();
        $g->update(['enabled' => true, 'mode' => 'test', 'test_public_key' => 'AbcClientId123456', 'test_secret_key' => 'SecretXyz123456789', 'test_webhook_id' => 'WH-1']);

        return $g;
    }

    /** @return array{0: User, 1: Student, 2: StudentAccount} */
    private function family(): array
    {
        $account = StudentAccount::get()->first(fn ($a) => $a->balance() > 600);
        $kid = $account->enrollment->student;

        return [$kid->guardians()->first()->user, $kid, $account];
    }

    private function fakePayPal(): void
    {
        Http::fake([
            'api-m.sandbox.paypal.com/v1/oauth2/token' => Http::response(['access_token' => 'tok', 'expires_in' => 3000]),
            'api-m.sandbox.paypal.com/v2/checkout/orders' => Http::response(['id' => 'ORDER1', 'status' => 'CREATED', 'links' => [['rel' => 'approve', 'href' => 'https://www.sandbox.paypal.com/checkoutnow?token=ORDER1']]], 201),
            'api-m.sandbox.paypal.com/v2/checkout/orders/ORDER1/capture' => Http::sequence()
                ->push(['id' => 'ORDER1', 'status' => 'COMPLETED', 'purchase_units' => [['payments' => ['captures' => [['id' => 'CAP1', 'status' => 'COMPLETED', 'amount' => ['currency_code' => 'PHP', 'value' => '250.00']]]]]]], 201)
                ->push(['name' => 'UNPROCESSABLE_ENTITY', 'details' => [['issue' => 'ORDER_ALREADY_CAPTURED']]], 422),
            'api-m.sandbox.paypal.com/v2/checkout/orders/ORDER1' => Http::response(['id' => 'ORDER1', 'status' => 'COMPLETED', 'purchase_units' => [['payments' => ['captures' => [['id' => 'CAP1', 'status' => 'COMPLETED', 'amount' => ['currency_code' => 'PHP', 'value' => '250.00']]]]]]]),
            'api-m.sandbox.paypal.com/v1/notifications/verify-webhook-signature' => Http::response(['verification_status' => 'FAILURE']),
        ]);
    }

    public function test_registry_has_paymongo_and_paypal(): void
    {
        $this->assertSame(['paymongo', 'paypal'], array_keys(Gateways::all()));
        $this->assertSame([], Gateways::usable());
        $this->paypalReady();
        $this->assertSame(['paypal'], array_keys(Gateways::usable()));
    }

    public function test_wizard_part_hidden_without_module(): void
    {
        Setting::put('modules', json_encode(['finance']));
        $this->actingAs($this->admin())->get('/setup-wizard/payments')->assertNotFound();
        Setting::put('modules', json_encode(['finance', 'online_payments']));
        $this->get('/setup-wizard/payments')->assertOk()->assertSee(__('gateways.confirmation_question'))->assertSee(__('gateways.manual_title'));
    }

    public function test_wizard_saves_mode_and_gateway_keys_encrypted(): void
    {
        $this->actingAs($this->admin())->post('/setup-wizard/payments', [
            'payment_confirmation' => 'both',
            'paypal' => ['enabled' => 1, 'mode' => 'test', 'test_public_key' => 'AbcClientId123456', 'test_secret_key' => 'SecretXyz123456789'],
            'paymongo' => ['enabled' => 0, 'mode' => 'test', 'test_secret_key' => 'sk_test_abc123XYZ'],
        ])->assertSessionHasNoErrors()->assertRedirect();
        $pp = PaymentGateway::paypal();
        $this->assertTrue($pp->enabled);
        $this->assertSame('SecretXyz123456789', $pp->test_secret_key);
        $this->assertStringNotContainsString('SecretXyz123456789', (string) DB::table('payment_gateways')->where('provider', 'paypal')->value('test_secret_key'));
        $this->assertSame('sk_test_abc123XYZ', PaymentGateway::paymongo()->test_secret_key);
        // never echoed back
        $this->get('/setup-wizard/payments')->assertOk()->assertDontSee('SecretXyz123456789')->assertSee('••••6789');
        // bad PayPal key is rejected under its own prefix
        $this->post('/setup-wizard/payments', ['paypal' => ['mode' => 'test', 'test_secret_key' => 'bad key!']])->assertSessionHasErrors('paypal.test_secret_key');
    }

    public function test_only_superadmin_changes_confirmation_mode(): void
    {
        $cashier = User::where('role', 'cashier')->first();
        $otherAdmin = User::factory()->create(['role' => 'admin', 'is_active' => true, 'onboarded_at' => now()]);
        $this->assertFalse($otherAdmin->isSuperadmin());
        $this->actingAs($otherAdmin)->post('/settings/payment-confirmation', ['payment_confirmation' => 'manual'])->assertForbidden();
        $this->actingAs($otherAdmin)->post('/setup-wizard/payments', ['payment_confirmation' => 'manual'])->assertForbidden();
        $this->actingAs($cashier)->post('/settings/payment-confirmation', ['payment_confirmation' => 'manual'])->assertForbidden();
        $this->assertSame('both', PaymentConfirmation::mode());
        $this->actingAs($this->admin())->post('/settings/payment-confirmation', ['payment_confirmation' => 'manual'])->assertSessionHas('ok');
        $this->assertSame('manual', PaymentConfirmation::mode());
        $this->post('/settings/payment-confirmation', ['payment_confirmation' => 'nope'])->assertSessionHasErrors('payment_confirmation');
    }

    public function test_mode_gates_gateways_and_manual_channels(): void
    {
        $this->paypalReady();
        $ch = PaymentChannel::create(['name' => 'GCash', 'kind' => 'gcash', 'provider' => 'gcash', 'account_name' => 'School', 'is_active' => true, 'qr_path' => 'payment-qr/x.png']);
        [$parent, $kid] = $this->family();

        Setting::put('payment_confirmation', 'manual');
        $this->actingAs($parent)->get('/portal/account')->assertOk()->assertDontSee(__('gateways.pay_with_paypal'))->assertSee(route('channels.qr', $ch));
        $this->post("/portal/pay-gateway/{$kid->id}/paypal", ['amount' => 100])->assertNotFound();

        Setting::put('payment_confirmation', 'instant');
        $this->get('/portal/account')->assertOk()->assertSee(__('gateways.pay_with_paypal'))->assertDontSee(route('channels.qr', $ch));
        $this->post("/portal/pay/{$kid->id}", ['payment_channel_id' => $ch->id, 'amount' => 100, 'reference' => 'R1', 'screenshot' => UploadedFile::fake()->image('r.jpg')])->assertNotFound();

    }

    public function test_payment_mode_choice_switches_sections_without_saving(): void
    {
        $this->actingAs($this->admin());
        $hidden = fn (string $id) => '/data-testid="'.$id.'"[^>]*x-show="[^"]+"[^>]*style="display: none;?"/';
        $live = '/x-on:change="\$dispatch\(\'payment-mode\', \$el.value\)"/';

        foreach (['/setup-wizard/payments', route('channels.index')] as $url) {
            Setting::put('payment_confirmation', 'instant');
            $html = $this->get($url)->assertOk()->assertDontSee('Save this part first')->getContent();
            $this->assertMatchesRegularExpression($live, $html);
            $this->assertMatchesRegularExpression($hidden('manual-channels'), $html);
            $this->assertDoesNotMatchRegularExpression($hidden('instant-gateways'), $html);

            Setting::put('payment_confirmation', 'manual');
            $html = $this->get($url)->assertOk()->getContent();
            $this->assertMatchesRegularExpression($hidden('instant-gateways'), $html);
            $this->assertDoesNotMatchRegularExpression($hidden('manual-channels'), $html);

            Setting::put('payment_confirmation', 'both');
            $html = $this->get($url)->assertOk()->getContent();
            $this->assertDoesNotMatchRegularExpression($hidden('instant-gateways'), $html);
            $this->assertDoesNotMatchRegularExpression($hidden('manual-channels'), $html);
        }

        Setting::put('payment_confirmation', 'both');
        $this->post('/setup-wizard/payments', ['payment_confirmation' => 'manual', 'paypal' => ['mode' => 'test', 'test_secret_key' => 'bad key!']])->assertSessionHasNoErrors();
        $this->assertSame('manual', PaymentConfirmation::mode());
        $this->post('/setup-wizard/payments', ['payment_confirmation' => 'instant', 'paypal' => ['mode' => 'test', 'test_secret_key' => 'bad key!']])->assertSessionHasErrors('paypal.test_secret_key');
    }

    public function test_failed_save_keeps_ticked_gateway_boxes(): void
    {
        Setting::put('modules', json_encode(['finance', 'online_payments']));
        $this->actingAs($this->admin());
        $this->assertFalse((bool) PaymentGateway::paypal()->enabled);
        $this->from('/setup-wizard/payments')->post('/setup-wizard/payments', [
            'payment_confirmation' => 'instant',
            'paypal' => ['enabled' => 1, 'mode' => 'live', 'test_secret_key' => 'bad key!'],
            'paymongo' => ['enabled' => 1, 'mode' => 'test'],
        ])->assertSessionHasErrors('paypal.test_secret_key');
        $html = $this->get('/setup-wizard/payments')->assertOk()->getContent();
        $this->assertStringContainsString('{ on: true, mode: \'live\' }', $html);
        $this->assertStringContainsString('{ on: true, mode: \'test\' }', $html);
        $this->assertStringNotContainsString('{ on: false', $html);
    }

    public function test_unsaved_dialog_follows_app_language(): void
    {
        Setting::put('modules', json_encode(['finance', 'online_payments']));
        $this->actingAs($this->admin());
        $this->get('/setup-wizard/payments')->assertSee(__('wizard.unsaved.title'));
        app()->setLocale('fil');
        $this->assertNotSame(__('wizard.unsaved.title'), trans('wizard.unsaved.title', [], 'en'));
        $this->assertNotSame('wizard.unsaved.keep', __('wizard.unsaved.keep'));
    }

    public function test_paypal_checkout_and_double_capture_records_one_payment(): void
    {
        $this->paypalReady();
        $this->fakePayPal();
        [$parent, $kid, $account] = $this->family();
        $before = $account->payments()->count();

        $this->actingAs($parent)->post("/portal/pay-gateway/{$kid->id}/paypal", ['amount' => 250])
            ->assertRedirect('https://www.sandbox.paypal.com/checkoutnow?token=ORDER1');
        $checkout = OnlineCheckout::where('checkout_id', 'ORDER1')->first();
        $this->assertSame('paypal', $checkout->provider);
        Http::assertSent(fn ($r) => str_contains($r->url(), '/v2/checkout/orders') && $r['purchase_units'][0]['amount']['value'] === '250.00');

        $this->get('/portal/pay-online/paypal/return?token=ORDER1')->assertRedirect(route('portal.account'))->assertSessionHas('ok');
        $this->get('/portal/pay-online/paypal/return?token=ORDER1')->assertRedirect(route('portal.account'));
        // Reset to pending and capture again: PayPal answers 422 ORDER_ALREADY_CAPTURED, we GET the order, and the lock keeps one payment.
        OnlineCheckout::whereKey($checkout->id)->update(['status' => 'pending']);
        $this->assertTrue(PayPal::make()->capture($checkout->fresh()));
        Http::assertSent(fn ($r) => $r->method() === 'GET' && str_ends_with($r->url(), '/v2/checkout/orders/ORDER1'));
        Http::assertSent(fn ($r) => str_ends_with($r->url(), '/capture') && $r->header('PayPal-Request-Id') === ['capture-ORDER1']);

        $this->assertSame($before + 1, $account->payments()->count());
        $p = $account->payments()->latest('id')->first();
        $this->assertSame('CAP1', $p->reference);
        $this->assertEquals(250, $p->amount);
        $this->assertSame('paid', $checkout->fresh()->status);
    }

    public function test_pending_or_mismatched_capture_records_no_payment(): void
    {
        $this->paypalReady();
        [$parent, , $account] = $this->family();
        $before = $account->payments()->count();
        foreach (['PENDING' => ['PHP', '250.00'], 'COMPLETED' => ['USD', '250.00'], 'X' => ['PHP', '1.00']] as $status => [$cur, $val]) {
            $status = $status === 'X' ? 'COMPLETED' : $status;
            $checkout = OnlineCheckout::create(['provider' => 'paypal', 'user_id' => $parent->id, 'checkout_id' => 'ORDP'.$cur.$val, 'amount' => 250, 'purpose' => 'x', 'student_account_id' => $account->id]);
            Http::fake([
                'api-m.sandbox.paypal.com/v1/oauth2/token' => Http::response(['access_token' => 'tok', 'expires_in' => 3000]),
                'api-m.sandbox.paypal.com/v2/checkout/orders/*' => Http::response(['status' => 'COMPLETED', 'purchase_units' => [['payments' => ['captures' => [['id' => 'C', 'status' => $status, 'amount' => ['currency_code' => $cur, 'value' => $val]]]]]]], 201),
            ]);
            $this->assertFalse(PayPal::make()->capture($checkout));
            $this->assertNotSame('paid', $checkout->fresh()->status);
        }
        $this->assertSame($before, $account->payments()->count());
    }

    public function test_school_network_modes_hide_gateways_and_keep_their_settings(): void
    {
        $this->paypalReady();
        PaymentGateway::paymongo()->update(['enabled' => true, 'mode' => 'test', 'test_public_key' => 'pk_test_abc123XYZ', 'test_secret_key' => 'sk_test_abc123XYZ', 'test_webhook_secret' => 'whsk_abc123']);
        Setting::put('payment_confirmation', 'instant');
        Setting::put('deployment_mode', School::HOSTED);
        $this->assertSame(['paymongo', 'paypal'], array_keys(Gateways::usable()));
        foreach ([School::LAN, School::LAN_OUTBOUND] as $mode) {
            Setting::put('deployment_mode', $mode);
            $this->actingAs($this->admin())->get('/setup-wizard/payments')->assertNotFound();
            $this->get('/settings/paypal')->assertNotFound();
            $this->get('/settings/paymongo')->assertNotFound();
        }
        Setting::put('deployment_mode', School::HOSTED);
        $this->get('/settings/paypal')->assertOk();
        $this->assertSame(['paymongo', 'paypal'], array_keys(Gateways::usable()));
    }

    public function test_manual_mode_wizard_shows_channel_form(): void
    {
        Setting::put('payment_confirmation', 'manual');
        $this->actingAs($this->admin())->get('/setup-wizard/payments')->assertOk()->assertSee('action="'.route('channels.store').'"', false);
    }

    public function test_paypal_return_for_another_users_order_is_404(): void
    {
        $this->paypalReady();
        [$parent] = $this->family();
        OnlineCheckout::create(['provider' => 'paypal', 'user_id' => $parent->id, 'checkout_id' => 'ORDERX', 'amount' => 100, 'purpose' => 'x']);
        $other = User::where('role', 'parent')->where('id', '!=', $parent->id)->first();
        $this->actingAs($other)->get('/portal/pay-online/paypal/return?token=ORDERX')->assertNotFound();
    }

    public function test_paypal_webhook_with_bad_signature_is_rejected(): void
    {
        $this->paypalReady();
        $this->fakePayPal();
        $body = json_encode(['id' => 'WH-EVT-1', 'event_type' => 'PAYMENT.CAPTURE.COMPLETED', 'resource' => ['id' => 'CAP1']]);
        $headers = ['CONTENT_TYPE' => 'application/json', 'HTTP_PAYPAL_AUTH_ALGO' => 'SHA256withRSA', 'HTTP_PAYPAL_CERT_URL' => 'https://api.sandbox.paypal.com/cert',
            'HTTP_PAYPAL_TRANSMISSION_ID' => 't1', 'HTTP_PAYPAL_TRANSMISSION_SIG' => 'bad', 'HTTP_PAYPAL_TRANSMISSION_TIME' => now()->toIso8601String()];
        $this->call('POST', '/api/webhooks/paypal', [], [], [], $headers, $body)->assertStatus(401);
        $this->call('POST', '/api/webhooks/paypal', [], [], [], ['CONTENT_TYPE' => 'application/json'], $body)->assertStatus(401);
        $this->assertSame(0, GatewayEvent::count());
    }

    public function test_paypal_webhook_with_good_signature_posts_payment_once(): void
    {
        $this->paypalReady();
        [$parent, , $account] = $this->family();
        $checkout = OnlineCheckout::create(['provider' => 'paypal', 'student_account_id' => $account->id, 'user_id' => $parent->id, 'checkout_id' => 'ORDER9', 'amount' => 120, 'purpose' => 'Fees']);
        Http::fake([
            'api-m.sandbox.paypal.com/v1/oauth2/token' => Http::response(['access_token' => 'tok']),
            'api-m.sandbox.paypal.com/v1/notifications/verify-webhook-signature' => Http::response(['verification_status' => 'SUCCESS']),
        ]);
        $before = $account->payments()->count();
        $body = json_encode(['id' => 'WH-EVT-9', 'event_type' => 'PAYMENT.CAPTURE.COMPLETED', 'resource' => ['id' => 'CAP9', 'status' => 'COMPLETED', 'amount' => ['currency_code' => 'PHP', 'value' => '120.00'], 'supplementary_data' => ['related_ids' => ['order_id' => 'ORDER9']]]]);
        $headers = ['CONTENT_TYPE' => 'application/json', 'HTTP_PAYPAL_AUTH_ALGO' => 'a', 'HTTP_PAYPAL_CERT_URL' => 'c', 'HTTP_PAYPAL_TRANSMISSION_ID' => 'i', 'HTTP_PAYPAL_TRANSMISSION_SIG' => 's', 'HTTP_PAYPAL_TRANSMISSION_TIME' => 't'];
        $this->call('POST', '/api/webhooks/paypal', [], [], [], $headers, $body)->assertOk();
        $this->call('POST', '/api/webhooks/paypal', [], [], [], $headers, $body)->assertOk()->assertJson(['duplicate' => true]);
        $this->assertSame($before + 1, $account->payments()->count());
        $this->assertSame('paid', $checkout->fresh()->status);
    }

    public function test_paypal_test_connection(): void
    {
        $this->paypalReady();
        Http::fake(['api-m.sandbox.paypal.com/v1/oauth2/token' => Http::response(['error' => 'invalid_client'], 401)]);
        $this->actingAs($this->admin())->post('/settings/paypal/test')->assertSessionHasErrors('paypal');
        Http::fake(['api-m.sandbox.paypal.com/v1/oauth2/token' => Http::response(['access_token' => 'tok'])]);
        $this->get('/settings/paypal')->assertOk();
    }

    public function test_portal_shows_only_shown_channels_and_proof_needs_reference_and_screenshot(): void
    {
        $shown = PaymentChannel::create(['name' => 'Maya', 'kind' => 'gcash', 'provider' => 'maya', 'account_name' => 'School', 'is_active' => true, 'qr_path' => 'payment-qr/a.png']);
        $hidden = PaymentChannel::create(['name' => 'Old bank', 'kind' => 'bank', 'provider' => 'bdo', 'is_active' => false, 'qr_path' => 'payment-qr/b.png']);
        [$parent, $kid] = $this->family();
        $this->actingAs($parent)->get('/portal/account')->assertOk()->assertSee(route('channels.qr', $shown))->assertDontSee(route('channels.qr', $hidden));

        $this->post("/portal/pay/{$kid->id}", ['payment_channel_id' => $shown->id, 'amount' => 100])->assertSessionHasErrors(['reference', 'screenshot']);
        $this->post("/portal/pay/{$kid->id}", ['payment_channel_id' => $hidden->id, 'amount' => 100, 'reference' => 'R', 'screenshot' => UploadedFile::fake()->image('r.jpg')])->assertSessionHasErrors('payment_channel_id');
        $this->post("/portal/pay/{$kid->id}", ['payment_channel_id' => $shown->id, 'amount' => 100, 'reference' => 'MAYA1', 'screenshot' => UploadedFile::fake()->image('r.jpg')])->assertSessionHas('ok');
        $this->assertSame('pending', PaymentProof::where('reference', 'MAYA1')->value('status'));

        // Another family's student
        $otherKid = Student::whereDoesntHave('guardians', fn ($q) => $q->where('user_id', $parent->id))->first();
        $this->post("/portal/pay/{$otherKid->id}", ['payment_channel_id' => $shown->id, 'amount' => 100, 'reference' => 'X', 'screenshot' => UploadedFile::fake()->image('r.jpg')])->assertForbidden();
        $this->paypalReady();
        $this->post("/portal/pay-gateway/{$otherKid->id}/paypal", ['amount' => 100])->assertForbidden();
    }
}
