<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\GatewayEvent;
use App\Models\OnlineCheckout;
use App\Models\PaymentGateway;
use App\Models\StudentAccount;
use App\Models\User;
use App\Services\PayMongo;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class PayMongoTest extends TestCase
{
    use RefreshDatabase;

    private const SECRET = 'whsk_test_secret123';

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $this->withoutVite();
    }

    private function ready(): PaymentGateway
    {
        $g = PaymentGateway::paymongo();
        $g->update(['enabled' => true, 'mode' => 'test', 'test_secret_key' => 'sk_test_abc123XYZ', 'test_webhook_secret' => self::SECRET]);

        return $g;
    }

    private function signed(array $payload, ?int $t = null, string $secret = self::SECRET): array
    {
        $body = json_encode($payload);
        $t ??= time();

        return [$body, 't='.$t.',te='.hash_hmac('sha256', $t.'.'.$body, $secret).',li='];
    }

    private function paidEvent(string $checkoutId, string $eventId = 'evt_1'): array
    {
        return ['data' => ['id' => $eventId, 'type' => 'event', 'attributes' => ['type' => 'checkout_session.payment.paid', 'livemode' => false,
            'data' => ['id' => $checkoutId, 'attributes' => ['payments' => [['id' => 'pay_abc']]]]]]];
    }

    private function postWebhook(string $body, string $sig)
    {
        return $this->call('POST', '/api/webhooks/paymongo', [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_PAYMONGO_SIGNATURE' => $sig], $body);
    }

    public function test_keys_are_encrypted_masked_and_not_audited(): void
    {
        $admin = User::where('role', 'admin')->first();
        $this->actingAs($admin)->get('/settings/paymongo')->assertOk();
        $this->post('/settings/paymongo', ['mode' => 'test', 'enabled' => 1, 'methods' => ['gcash', 'card'], 'test_secret_key' => 'sk_test_abc123XYZ'])->assertSessionHas('ok');

        $raw = DB::table('payment_gateways')->value('test_secret_key');
        $this->assertStringNotContainsString('sk_test_abc123XYZ', $raw);
        $this->assertSame('sk_test_abc123XYZ', PaymentGateway::paymongo()->test_secret_key);
        $this->assertStringNotContainsString('sk_test_abc123XYZ', AuditLog::latest('id')->get()->toJson());
        $this->get('/settings/paymongo')->assertSee('sk_test_••••3XYZ')->assertDontSee('sk_test_abc123XYZ');

        // Blank keeps the key; malformed is rejected; live is blocked before a test payment.
        $this->post('/settings/paymongo', ['mode' => 'test', 'methods' => ['gcash']])->assertSessionHas('ok');
        $this->assertSame('sk_test_abc123XYZ', PaymentGateway::paymongo()->test_secret_key);
        $this->post('/settings/paymongo', ['mode' => 'test', 'methods' => ['gcash'], 'test_secret_key' => 'pk_live_nope'])->assertSessionHasErrors('test_secret_key');
        $this->post('/settings/paymongo', ['mode' => 'live', 'methods' => ['gcash']])->assertSessionHasErrors('mode');
    }

    public function test_non_admin_cannot_open_settings(): void
    {
        $this->actingAs(User::where('role', 'cashier')->first())->get('/settings/paymongo')->assertForbidden();
    }

    public function test_connection_and_webhook_registration_is_idempotent(): void
    {
        $this->ready()->update(['test_webhook_secret' => null]);
        $url = route('paymongo.webhook');
        Http::fake([
            'api.paymongo.com/v1/webhooks' => Http::sequence()
                ->push(['data' => []])                                             // test connection
                ->push(['data' => []])                                             // list (none yet)
                ->push(['data' => ['id' => 'hook_1', 'attributes' => ['secret_key' => 'whsk_new']]]) // create
                ->push(['data' => [['id' => 'hook_1', 'attributes' => ['url' => $url, 'status' => 'enabled', 'secret_key' => 'whsk_new']]]]), // list again
        ]);
        $admin = User::where('role', 'admin')->first();
        $this->actingAs($admin)->post('/settings/paymongo/test')->assertSessionHas('ok');
        $this->post('/settings/paymongo/webhook')->assertSessionHas('ok', __('payments.webhook_created'));
        $this->post('/settings/paymongo/webhook')->assertSessionHas('ok', __('payments.webhook_reused'));

        $g = PaymentGateway::paymongo();
        $this->assertSame('hook_1', $g->test_webhook_id);
        $this->assertSame('whsk_new', $g->test_webhook_secret);
        Http::assertSentCount(4);
        Http::assertSent(fn ($r) => $r->hasHeader('Authorization', 'Basic '.base64_encode('sk_test_abc123XYZ:')));
    }

    public function test_bad_key_reports_failure(): void
    {
        $this->ready();
        Http::fake(['api.paymongo.com/*' => Http::response(['errors' => []], 401)]);
        $this->actingAs(User::where('role', 'admin')->first())->post('/settings/paymongo/test')->assertSessionHasErrors('test');
    }

    public function test_parent_checkout_then_signed_webhook_records_payment_once(): void
    {
        $this->ready();
        Http::fake(['api.paymongo.com/v1/checkout_sessions' => Http::response(['data' => ['id' => 'cs_123', 'attributes' => ['checkout_url' => 'https://checkout.paymongo.com/cs_123']]])]);
        $account = StudentAccount::get()->first(fn ($a) => $a->balance() > 600);
        $kid = $account->enrollment->student;
        $parent = $kid->guardians()->first()->user;
        $before = $account->balance();

        $this->actingAs($parent)->get('/portal/account')->assertOk()->assertSee(__('payments.pay_online'));
        $this->post("/portal/pay-online/{$kid->id}", ['amount' => 500])->assertRedirect('https://checkout.paymongo.com/cs_123');
        $this->assertSame('pending', OnlineCheckout::first()->status);
        Http::assertSent(fn ($r) => $r['data']['attributes']['line_items'][0]['amount'] === 50000);

        [$body, $sig] = $this->signed($this->paidEvent('cs_123'));
        $this->postWebhook($body, $sig)->assertOk();
        $this->postWebhook($body, $sig)->assertOk()->assertJson(['duplicate' => true]);
        [$body2, $sig2] = $this->signed($this->paidEvent('cs_123', 'evt_2'));
        $this->postWebhook($body2, $sig2)->assertOk();

        $c = OnlineCheckout::first();
        $this->assertSame('paid', $c->status);
        $this->assertNotNull($c->payment_id);
        $this->assertSame('online', $c->payment->method ?? DB::table('payments')->where('id', $c->payment_id)->value('method'));
        $this->assertEqualsWithDelta($before - 500, $account->fresh()->balance(), 0.01);
        $this->assertSame(2, GatewayEvent::where('status', 'processed')->count());
    }

    public function test_webhook_rejects_bad_or_stale_signatures(): void
    {
        $this->ready();
        $payload = $this->paidEvent('cs_x');
        [$body, $sig] = $this->signed($payload, null, 'wrong');
        $this->postWebhook($body, $sig)->assertStatus(401);
        [$body, $sig] = $this->signed($payload, time() - 3600);
        $this->postWebhook($body, $sig)->assertStatus(401);
        $this->postWebhook(json_encode($payload), '')->assertStatus(401);
        $this->assertSame(0, GatewayEvent::count());
    }

    public function test_verify_is_unit_correct(): void
    {
        $g = $this->ready();
        $t = 1_700_000_000;
        $sig = hash_hmac('sha256', $t.'.{}', self::SECRET);
        $this->assertSame('test', (new PayMongo($g))->verify("t=$t,te=$sig,li=", '{}', $t + 10));
        $this->assertNull((new PayMongo($g))->verify("t=$t,te=$sig,li=", '{"x":1}', $t + 10));
    }

    public function test_test_payment_marks_gateway_tested(): void
    {
        $this->ready();
        Http::fake(['api.paymongo.com/v1/checkout_sessions' => Http::response(['data' => ['id' => 'cs_test', 'attributes' => ['checkout_url' => 'https://checkout.paymongo.com/cs_test']]])]);
        $this->actingAs(User::where('role', 'admin')->first())->post('/settings/paymongo/test-payment')->assertRedirect('https://checkout.paymongo.com/cs_test');
        [$body, $sig] = $this->signed($this->paidEvent('cs_test'));
        $this->postWebhook($body, $sig)->assertOk();
        $this->assertNotNull(PaymentGateway::paymongo()->test_paid_at);
        $this->assertNull(OnlineCheckout::first()->payment_id);
    }
}
