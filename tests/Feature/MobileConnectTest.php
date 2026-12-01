<?php

namespace Tests\Feature;

use App\Models\MobileDevice;
use App\Models\MobileLinkCode;
use App\Models\Setting;
use App\Models\User;
use App\Services\MobileConnect;
use App\Services\MobileHealth;
use App\Support\School;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class MobileConnectTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Setting::put('deployment_mode', School::HOSTED);
    }

    private function user(string $role = 'parent', string $email = 'p@x.test'): User
    {
        return User::factory()->create(['role' => $role, 'email' => $email, 'password' => 'Secret12345', 'is_active' => true, 'onboarded_at' => now()])->fresh();
    }

    public function test_school_info_is_public_and_has_no_sensitive_fields(): void
    {
        Setting::put('school_name', 'Rizal High');
        Setting::put('school_email', 'secret@school.test');
        Setting::put('push_relay_key', 'topsecret');
        $r = $this->getJson('/api/v1/public/school-info')->assertOk()
            ->assertJsonPath('name', 'Rizal High')->assertJsonPath('api_version', '1.1')->assertJsonPath('features.push', false);
        $this->assertEqualsCanonicalizing(['name', 'logo_url', 'api_version', 'base_url', 'features'], array_keys($r->json()));
        $body = $r->getContent();
        foreach (['secret@school.test', 'topsecret', 'app_key', 'password', 'email'] as $bad) {
            $this->assertStringNotContainsString($bad, $body);
        }
    }

    public function test_school_info_hidden_on_lan(): void
    {
        Setting::put('deployment_mode', School::LAN);
        $this->getJson('/api/v1/public/school-info')->assertNotFound();
    }

    public function test_linking_code_is_single_use(): void
    {
        [, $plain] = MobileConnect::createLinkCode($this->user());
        $this->postJson('/api/v1/link', ['code' => $plain, 'device_name' => 'Phone'])->assertCreated()->assertJsonStructure(['token', 'refresh_token', 'expires_in', 'device_id']);
        $this->postJson('/api/v1/link', ['code' => $plain, 'device_name' => 'Phone 2'])->assertStatus(422);
        $this->assertDatabaseHas('mobile_link_codes', ['code_hash' => MobileConnect::hash(str_replace('-', '', substr($plain, strpos($plain, '-') + 1)))]);
    }

    public function test_linking_code_expires(): void
    {
        [, $plain] = MobileConnect::createLinkCode($this->user());
        $this->travel(MobileConnect::LINK_DAYS + 1)->days();
        $this->postJson('/api/v1/link', ['code' => $plain, 'device_name' => 'Phone'])->assertStatus(422);
    }

    public function test_linking_code_locks_after_wrong_attempts(): void
    {
        [$code, $plain] = MobileConnect::createLinkCode($this->user());
        foreach (range(1, MobileConnect::MAX_ATTEMPTS) as $i) {
            $this->postJson('/api/v1/link', ['code' => $code->id.'-ZZZZZ-ZZZZZ', 'device_name' => 'X'])->assertStatus(422);
        }
        $this->assertSame(MobileConnect::MAX_ATTEMPTS, $code->fresh()->attempts);
        $this->postJson('/api/v1/link', ['code' => $plain, 'device_name' => 'Phone'])->assertStatus(422);
    }

    public function test_revoked_linking_code_fails(): void
    {
        [$code, $plain] = MobileConnect::createLinkCode($this->user());
        $code->update(['revoked_at' => now()]);
        $this->postJson('/api/v1/link', ['code' => $plain, 'device_name' => 'Phone'])->assertStatus(422);
    }

    public function test_refresh_rotates_and_reuse_revokes_family(): void
    {
        $this->user('student', 's@x.test');
        $first = $this->postJson('/api/v1/login', ['email' => 's@x.test', 'password' => 'Secret12345', 'device_name' => 'P'])->assertCreated()->json();
        $second = $this->postJson('/api/v1/token/refresh', ['refresh_token' => $first['refresh_token']])->assertOk()->json();
        $this->assertNotSame($first['refresh_token'], $second['refresh_token']);
        $this->app['auth']->forgetGuards();
        $this->withToken($first['token'])->getJson('/api/v1/me')->assertUnauthorized(); // old access token is gone
        $this->app['auth']->forgetGuards();
        $this->withToken($second['token'])->getJson('/api/v1/me')->assertOk();

        // The old refresh token again: theft suspected, the whole device is revoked.
        $this->postJson('/api/v1/token/refresh', ['refresh_token' => $first['refresh_token']])->assertStatus(422);
        $this->assertSame('refresh_reuse', MobileDevice::find($first['device_id'])->revoked_reason);
        $this->postJson('/api/v1/token/refresh', ['refresh_token' => $second['refresh_token']])->assertStatus(422);
        $this->app['auth']->forgetGuards();
        $this->withToken($second['token'])->getJson('/api/v1/me')->assertUnauthorized();
    }

    public function test_access_token_is_short_lived(): void
    {
        $this->user('student', 's@x.test');
        $t = $this->postJson('/api/v1/login', ['email' => 's@x.test', 'password' => 'Secret12345', 'device_name' => 'P'])->json('token');
        $this->travel(MobileConnect::ACCESS_MINUTES + 1)->minutes();
        $this->withToken($t)->getJson('/api/v1/me')->assertUnauthorized();
    }

    public function test_device_list_and_revoke_with_authorization(): void
    {
        $u = $this->user();
        $a = MobileConnect::issue($u, 'Phone A');
        $b = MobileConnect::issue($u, 'Phone B');
        $other = MobileConnect::issue($this->user('parent', 'o@x.test'), 'Other');
        $this->withToken($a['token'])->getJson('/api/v1/devices')->assertOk()->assertJsonCount(2, 'data');
        $this->withToken($a['token'])->deleteJson('/api/v1/devices/'.$other['device_id'])->assertNotFound();
        $this->withToken($a['token'])->deleteJson('/api/v1/devices/'.$b['device_id'])->assertNoContent();
        $this->assertNotNull(MobileDevice::find($b['device_id'])->revoked_at);
        $this->app['auth']->forgetGuards();
        $this->withToken($b['token'])->getJson('/api/v1/me')->assertUnauthorized();
        $this->postJson('/api/v1/token/refresh', ['refresh_token' => $b['refresh_token']])->assertStatus(422);
    }

    public function test_push_token_is_stored_encrypted(): void
    {
        $a = MobileConnect::issue($this->user(), 'Phone');
        $this->withToken($a['token'])->putJson('/api/v1/devices/current/push-token', ['push_token' => 'ExpoToken[abc]'])->assertNoContent();
        $this->assertSame('ExpoToken[abc]', MobileDevice::find($a['device_id'])->push_token);
        $this->assertDatabaseMissing('mobile_devices', ['push_token' => 'ExpoToken[abc]']);
    }

    public function test_invites_handout_and_revoke_are_admin_only(): void
    {
        $admin = $this->user('admin', 'a@x.test');
        $parent = $this->user('parent', 'p2@x.test');
        $this->actingAs($parent)->post(route('mobile.invites.store'), ['user_ids' => [$parent->id]])->assertForbidden();
        $this->actingAs($admin)->post(route('mobile.invites.store'), ['user_ids' => [$parent->id]])->assertOk()->assertHeader('content-type', 'application/pdf');
        $code = $parent->hasMany(MobileLinkCode::class)->first();
        $this->assertNotNull($code);
        $this->actingAs($admin)->post(route('mobile.invites.revoke', $code))->assertRedirect();
        $this->assertNotNull($code->fresh()->revoked_at);
        $this->actingAs($admin)->get(route('mobile.invites.index'))->assertOk()->assertSee(__('mobile.print_title'))->assertSee(__('mobile.devices'));
        $this->actingAs($parent)->get(route('mobile.invites.index'))->assertForbidden();
    }

    public function test_signed_link_page_requires_valid_signature(): void
    {
        [, $plain] = MobileConnect::createLinkCode($this->user());
        $url = MobileConnect::linkUrl($plain);
        $this->get(parse_url($url, PHP_URL_PATH).'?'.parse_url($url, PHP_URL_QUERY))->assertOk()->assertSee($plain);
        $this->get(route('mobile.link', ['code' => $plain]))->assertForbidden();
    }

    public function test_health_check_reports_reachability(): void
    {
        Setting::put('public_url', 'https://school.example.ph');
        Http::fake(['school.example.ph/*' => Http::response(['api_version' => '1.1'], 200)]);
        $checks = collect(MobileHealth::run())->keyBy('key');
        $this->assertTrue($checks['reachable']['ok']);
        $this->assertNull($checks['push']['ok']);
        $this->assertTrue($checks['url']['ok']);
        $this->assertSame(__('mobile.h_reach_ok'), $checks['reachable']['detail']);
    }

    public function test_health_check_is_translated(): void
    {
        app()->setLocale('fil');
        $checks = collect(MobileHealth::run())->keyBy('key');
        $this->assertSame('Naaabot ng phones', $checks['reachable']['label']);
        $this->assertSame(trans('mobile.h_usage_detail', ['devices' => 0, 'codes' => 0], 'fil'), $checks['usage']['detail']);
    }

    public function test_mobile_settings_form_saves_and_encrypts_relay_key(): void
    {
        $admin = $this->user('admin', 'a@x.test');
        $this->actingAs($admin)->get(route('mobile.invites.index'))->assertOk()->assertSee('data-testid="mobile-settings"', false);
        $this->actingAs($admin)->get(route('setup.wizard', 'mobile'))->assertOk()->assertSee('data-testid="mobile-settings"', false);

        $this->actingAs($admin)->post(route('mobile.settings'), ['public_url' => 'https://school.example.ph/', 'push_provider' => 'relay', 'push_relay_url' => 'https://relay.example.com'])
            ->assertSessionHasErrors(['push_relay_key' => __('mobile.need_relay_key')]);

        $this->actingAs($admin)->post(route('mobile.settings'), ['public_url' => 'https://school.example.ph/', 'push_provider' => 'relay', 'push_relay_url' => 'https://relay.example.com', 'push_relay_key' => 'k-123'])
            ->assertSessionHas('ok', __('mobile.saved'));
        $this->assertSame('https://school.example.ph', Setting::get('public_url'));
        $this->assertNotSame('k-123', Setting::get('push_relay_key'));
        $this->assertSame('k-123', Crypt::decryptString(Setting::get('push_relay_key')));

        $this->actingAs($admin)->post(route('mobile.settings'), ['push_provider' => 'relay', 'push_relay_url' => 'http://insecure.test'])->assertSessionHasErrors('push_relay_url');
        $this->actingAs($this->user('parent', 'p3@x.test'))->post(route('mobile.settings'), ['push_provider' => 'disabled'])->assertForbidden();
    }

    public function test_flash_messages_follow_locale(): void
    {
        $admin = $this->user('admin', 'a@x.test');
        app()->setLocale('fil');
        $this->actingAs($admin)->post(route('mobile.invites.store'), ['user_ids' => [$admin->id]])
            ->assertSessionHas('error', trans('mobile.none_to_invite', [], 'fil'));
    }
}
