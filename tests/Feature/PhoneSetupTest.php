<?php

namespace Tests\Feature;

use App\Models\MobileDevice;
use App\Models\MobileLinkCode;
use App\Models\Setting;
use App\Models\User;
use App\Services\MobileConnect;
use App\Services\MobileHealth;
use App\Support\Nav;
use App\Support\PhoneAddress;
use App\Support\School;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

class PhoneSetupTest extends TestCase
{
    use RefreshDatabase;

    private const ANDROID = 'Mozilla/5.0 (Linux; Android 14; Pixel 8) AppleWebKit/537.36 Chrome/130.0 Mobile Safari/537.36';

    private const IPHONE = 'Mozilla/5.0 (iPhone; CPU iPhone OS 18_0 like Mac OS X) AppleWebKit/605.1.15 Version/18.0 Mobile/15E148 Safari/604.1';

    protected function setUp(): void
    {
        parent::setUp();
        Setting::put('deployment_mode', School::HOSTED);
        Setting::put('setup_completed_at', now()->toDateTimeString());
        Setting::put('school_name', 'Sample School');
        Setting::put('public_url', 'https://school.example.ph');
        PhoneAddress::$addresses = fn () => ['192.168.1.20'];
        PhoneAddress::$listener = fn () => true;
    }

    protected function tearDown(): void
    {
        PhoneAddress::$addresses = null;
        PhoneAddress::$listener = null;
        parent::tearDown();
    }

    private function user(string $role = 'admin', string $email = 'a@x.test'): User
    {
        return User::factory()->create(['role' => $role, 'email' => $email, 'is_active' => true, 'onboarded_at' => now()])->fresh();
    }

    public function test_android_page_offers_the_download_and_opens_the_app_with_the_school_address(): void
    {
        $this->withHeader('User-Agent', self::ANDROID)->get('/app')->assertOk()
            ->assertSee('https://github.com/Charles494-prog/SmartSchoolWebsite/releases/latest/download/E-Skwela.apk', false)
            ->assertSee('eskwela://connect?server=https%3A%2F%2Fschool.example.ph"', false)
            ->assertSee('Sample School')->assertSee('href="/login?lang=en"', false)
            ->assertDontSee('data-testid="phone-qr"', false)->assertDontSee('data-testid="wifi-only"', false);
    }

    public function test_iphone_and_computer_pages(): void
    {
        $this->withHeader('User-Agent', self::IPHONE)->get('/app')->assertOk()->assertSee(__('mobile.iphone_3'))->assertDontSee('E-Skwela.apk');
        $this->withHeader('User-Agent', 'Mozilla/5.0 (X11; Linux x86_64) Firefox/140.0')->get('/app')->assertOk()
            ->assertSee('data-testid="phone-qr"', false)->assertSee('https://school.example.ph/app')->assertDontSee('E-Skwela.apk');
        $this->get('/app?device=iphone')->assertSee(__('mobile.iphone_1'));
        $this->get('/app?device=nonsense')->assertOk();
        $this->get('/app?device[]=x&lang[]=y')->assertOk();
    }

    public function test_the_iphone_icon_has_the_name_the_steps_use(): void
    {
        $this->user();
        $this->withHeader('User-Agent', self::IPHONE)->get('/app')->assertSee('<meta name="apple-mobile-web-app-title" content="E-Skwela">', false)
            ->assertSee('manifest.webmanifest?name=app', false)->assertSee(__('mobile.iphone_4'));
        $this->get('/manifest.webmanifest?name=app')->assertOk()->assertJsonPath('name', 'E-Skwela')->assertJsonPath('short_name', 'E-Skwela');
        $this->get('/manifest.webmanifest')->assertJsonPath('name', 'Sample School');
        $this->get('/login')->assertSee('<meta name="apple-mobile-web-app-title" content="Sample School">', false);
        foreach (['en', 'fil'] as $locale) {
            $this->assertStringContainsString('E-Skwela', trans('mobile.iphone_4', [], $locale));
        }
    }

    public function test_the_language_picked_on_the_phone_page_stays_on_the_login_page(): void
    {
        $this->user();
        $this->get('/app?lang=fil&device=android')->assertSee('/login?lang=fil"', false);
        $this->get('/login?lang=fil')->assertOk()->assertSee('<html lang="fil"', false)->assertSee(trans('accounts.log_in', [], 'fil'))->assertSee(trans('accounts.forgot', [], 'fil'))->assertDontSee('Forgot your password');
        $this->from('/login')->followingRedirects()->post('/login', ['email' => 'no@x.test', 'password' => 'wrong'])->assertSee(trans('accounts.wrong_login', [], 'fil'));
        $this->get('/app')->assertSee(trans('mobile.computer_title', [], 'fil'));
        $this->get('/login?lang=xx')->assertSee('lang="fil"', false);
        $this->get('/login?lang[]=en')->assertOk();
        $this->get('/login?lang=en')->assertSee('Forgot your password? Ask the school office.');
    }

    public function test_a_saved_language_wins_over_the_one_picked_before_login(): void
    {
        $user = $this->user();
        $this->withSession(['locale' => 'fil'])->actingAs($user)->get('/dashboard')->assertSee('<html lang="fil"', false);
        $user->update(['preferences' => ['locale' => 'en']]);
        $this->get('/dashboard?lang=fil')->assertSee('<html lang="en"', false);
    }

    public function test_the_picked_language_is_kept_after_logout_and_after_the_session_ends(): void
    {
        $user = $this->user();
        $this->get('/login?lang=fil')->assertCookie('locale', 'fil');
        $this->flushSession();
        $this->withCookie('locale', 'fil')->get('/login')->assertSee('<html lang="fil"', false)->assertSee('/login?lang=en', false);
        $this->actingAs($user)->post('/logout');
        $this->withCookie('locale', 'fil')->get('/login')->assertSee('<html lang="fil"', false)->assertSee('/login?lang=en', false);
        $this->get('/login?lang=en')->assertCookie('locale', 'en')->assertSee('<html lang="en"', false);
        $this->flushSession();
        $this->withCookie('locale', 'xx')->get('/login')->assertSee('<html lang="en"', false);
    }

    public function test_a_saved_address_that_is_not_an_address_is_called_wrong(): void
    {
        $this->assertSame(PhoneAddress::WRONG, PhoneAddress::kind('not an address'));
        $this->assertSame(PhoneAddress::THIS_COMPUTER, PhoneAddress::kind('http://localhost:8000'));
        Setting::put('public_url', 'not an address');
        $this->actingAs($this->user())->get(route('mobile.invites.index'))->assertOk()->assertSee(__('mobile.fix_wrong_title'))
            ->assertDontSee(__('mobile.fix_this_computer_title'))->assertDontSee('data-testid="phone-qr"', false);
        $row = collect(MobileHealth::run())->keyBy('key')['url'];
        $this->assertFalse($row['ok']);
        $this->assertSame(__('mobile.fix_wrong', ['address' => 'not an address']), $row['detail']);
    }

    public function test_login_without_a_picked_language_is_english_without_a_language_choice(): void
    {
        $this->user();
        $this->get('/login')->assertSee('<html lang="en"', false)->assertSee('Keep me logged in')->assertDontSee('/login?lang=', false)->assertDontSee('data-testid="change-school"', false);
    }

    public function test_a_filipino_admin_finds_the_page_with_words_in_both_languages(): void
    {
        $admin = $this->user();
        foreach (['en' => 'E-Skwela on phones', 'fil' => 'E-Skwela sa phone'] as $locale => $title) {
            $admin->update(['preferences' => ['locale' => $locale]]);
            $this->actingAs($admin)->get(route('mobile.invites.index'))->assertSee($title)->assertDontSee('data-chat-float', false);
            $item = collect(Nav::localize(Nav::full($admin)))->flatten(1)->firstWhere('key', 'E-Skwela on phones');
            $this->assertSame($title, $item['label']);
            $this->assertSame(__('mobile.nav_hint'), $item['desc']);
            foreach (['cellphone', 'android', 'iphone', 'selpon', 'on phones'] as $word) {
                $this->assertStringContainsString($word, $item['words']);
            }
        }
        $this->get('/dashboard')->assertSee('data-chat-float', false);
    }

    public function test_the_phone_app_offers_change_school_on_the_login_page_and_in_the_account_menu(): void
    {
        $this->user();
        $this->withHeader('User-Agent', self::ANDROID.' ESkwelaApp/0.2.0');
        $this->get('/login')->assertOk()->assertSee('href="eskwela://change-school"', false);
        $this->actingAs($this->user('teacher', 't@x.test'))->get('/dashboard')->assertOk()->assertSee('href="eskwela://change-school"', false);
        $this->withHeader('User-Agent', self::ANDROID)->get('/dashboard')->assertOk()->assertDontSee('eskwela://', false);
    }

    public function test_the_phone_app_stops_with_a_clear_message_when_the_school_leaves_online_mode(): void
    {
        $this->user();
        $user = $this->user('teacher', 't@x.test');
        foreach ([School::LAN, School::LAN_OUTBOUND] as $mode) {
            Setting::put('deployment_mode', $mode);
            $this->withHeader('User-Agent', self::ANDROID.' ESkwelaApp/0.2.0');
            $this->get('/login')->assertForbidden()->assertSee(__('modes.app_title'))->assertSee('eskwela://change-school', false)->assertDontSee('name="password"', false);
            $this->get('/login?lang=fil')->assertForbidden()->assertSee(trans('modes.app_title', [], 'fil'))->assertSee('/login?lang=en', false);
            $this->get('/login?lang=en');
            $this->post('/login', ['email' => 't@x.test', 'password' => 'password'])->assertForbidden();
            $this->assertGuest();
            $this->getJson('/login')->assertForbidden()->assertJson(['message' => __('modes.app_title')]);
            $this->get('/manifest.webmanifest')->assertOk();
            $this->withHeader('User-Agent', self::ANDROID)->get('/login')->assertOk()->assertSee('name="password"', false);
        }
        $this->withHeader('User-Agent', self::ANDROID.' ESkwelaApp/0.2.0')->actingAs($user)->get('/dashboard')->assertForbidden()->assertSee(__('modes.app_title'))->assertDontSee('/login?lang=', false);
        $this->withHeader('User-Agent', self::ANDROID)->get('/app?lang=fil')->assertOk()->assertSee(trans('modes.school_only_title', [], 'fil'))->assertSee('/app?lang=en', false);
        Setting::put('deployment_mode', School::HOSTED);
        $this->get('/dashboard')->assertOk();
    }

    public function test_page_follows_the_language(): void
    {
        $this->get('/app?lang=fil')->assertSee(trans('mobile.computer_title', [], 'fil'))->assertSee('lang="fil"', false);
        $this->flushSession();
        $this->withHeader('Accept-Language', 'fil,en;q=0.5')->get('/app')->assertSee(trans('mobile.computer_title', [], 'fil'));
        $this->withHeader('Accept-Language', 'de')->get('/app')->assertSee(trans('mobile.computer_title', [], 'en'));
    }

    public function test_school_network_modes_show_a_friendly_page_without_download_or_qr(): void
    {
        foreach ([School::LAN, School::LAN_OUTBOUND] as $mode) {
            Setting::put('deployment_mode', $mode);
            foreach ([self::ANDROID, self::IPHONE, 'Mozilla/5.0 (Windows NT 10.0)'] as $agent) {
                $this->withHeader('User-Agent', $agent)->get('/app')->assertOk()
                    ->assertSee('Sample School uses E-Skwela on the school network only.')
                    ->assertDontSee('E-Skwela.apk')->assertDontSee('eskwela://', false)->assertDontSee('data:image/png', false)->assertDontSee('data-testid="phone-qr"', false);
            }
            $this->get('/app?lang=fil')->assertSee(trans('modes.school_only_title', [], 'fil'));
            $this->flushSession();
        }
    }

    public function test_admin_page_shows_qr_three_steps_and_three_actions_only(): void
    {
        $html = $this->actingAs($this->user())->get(route('mobile.invites.index'))->assertOk()
            ->assertSee('E-Skwela on phones')->assertSee('data-testid="phone-qr"', false)
            ->assertSeeInOrder([__('mobile.step_scan'), __('mobile.step_install'), __('mobile.step_login')])
            ->assertSee(route('mobile.print'), false)->assertSee(route('mobile.picture'), false)->assertSee(__('mobile.full_screen'))
            ->assertSee(__('mobile.trouble_title'))->assertSee(__('mobile.public_url_help'))
            ->assertDontSee('data-testid="wifi-first"', false)
            ->assertDontSee('data-testid="phone-old-codes"', false)->assertDontSee('data-testid="phone-devices"', false)
            ->getContent();
        $this->assertStringNotContainsStringIgnoringCase('push notification', $html);
        $this->assertStringNotContainsString('push_provider', $html);
    }

    public function test_wifi_line_shows_only_when_the_address_works_only_on_the_school_wifi(): void
    {
        Setting::put('public_url', 'http://192.168.1.20:8000');
        $this->actingAs($this->user())->get(route('mobile.invites.index'))->assertSee('data-testid="wifi-first"', false)->assertSee(__('mobile.step_wifi'));
        $this->get('/app')->assertSee('data-testid="wifi-only"', false);
    }

    public function test_localhost_warns_and_one_tap_fixes_it(): void
    {
        $admin = $this->user();
        $port = parse_url((string) config('app.url'), PHP_URL_PORT);
        $found = 'http://192.168.1.20'.($port ? ':'.$port : '');
        Setting::put('public_url', 'http://localhost:8000');
        $this->actingAs($admin)->get(route('mobile.invites.index'))->assertSee('data-testid="phone-problem"', false)
            ->assertSee(__('mobile.fix_this_computer_title'))->assertSee(__('mobile.fix_button', ['address' => $found]))
            ->assertDontSee('data-testid="phone-qr"', false);
        $this->get(route('mobile.print'))->assertRedirect(route('mobile.invites.index'))->assertSessionHas('error');
        $this->get(route('mobile.picture'))->assertRedirect(route('mobile.invites.index'));
        $this->post(route('mobile.address'))->assertSessionHas('ok');
        $this->assertSame($found, School::publicUrl());
        $this->get(route('mobile.invites.index'))->assertDontSee('data-testid="phone-problem"', false)->assertSee('data-testid="phone-qr"', false);
    }

    public function test_fix_without_any_network_says_so(): void
    {
        PhoneAddress::$addresses = fn () => [];
        Setting::put('public_url', 'http://127.0.0.1:8000');
        $this->actingAs($this->user())->get(route('mobile.invites.index'))->assertSee(__('mobile.fix_no_network'));
        $this->post(route('mobile.address'))->assertSessionHas('error', __('mobile.fix_none'));
    }

    public function test_old_network_address_and_silent_address_are_reported(): void
    {
        $admin = $this->user();
        Setting::put('public_url', 'http://10.9.9.9:8000');
        $this->actingAs($admin)->get(route('mobile.invites.index'))->assertSee(__('mobile.fix_old_network_title'));
        Setting::put('public_url', 'http://192.168.1.20:8000');
        PhoneAddress::$listener = fn () => false;
        $this->get(route('mobile.invites.index'))->assertSee(__('mobile.fix_closed_title'))->assertDontSee('data-testid="phone-qr"', false)->assertDontSee(__('mobile.fix_no_network'));
        $this->get(route('mobile.print'))->assertRedirect(route('mobile.invites.index'));
        $this->get(route('mobile.picture'))->assertRedirect(route('mobile.invites.index'));
        $this->assertFalse(collect(MobileHealth::run())->keyBy('key')['reach']['ok']);
    }

    public function test_health_check_online_with_private_address_and_wrong_answer(): void
    {
        Http::fake(['*' => Http::response('hello', 200)]);
        $this->assertFalse(collect(MobileHealth::run())->keyBy('key')['reach']['ok']);
        Setting::put('public_url', 'http://192.168.1.20:8000');
        $this->assertFalse(collect(MobileHealth::run())->keyBy('key')['url']['ok']);
        $this->actingAs($this->user())->from(route('mobile.invites.index'))->followingRedirects()->post(route('mobile.check'))->assertSee('data-testid="phone-health"', false);
    }

    public function test_web_address_saves_and_rejects_bad_input(): void
    {
        $this->actingAs($this->user());
        $this->post(route('mobile.settings'), ['public_url' => 'https://portal.example.ph/'])->assertSessionHas('ok', __('mobile.saved'));
        $this->assertSame('https://portal.example.ph', Setting::get('public_url'));
        foreach (['school', 'ftp://x.example.ph', 'javascript:alert(1)', 'https://u:p@x.example.ph', 'https://x.example.ph?a=1', 'https://x example.ph', 'http://localhost', 'http://127.0.0.1:8000', 'https://'.str_repeat('a', 260).'.ph'] as $bad) {
            $this->post(route('mobile.settings'), ['public_url' => $bad])->assertSessionHasErrors('public_url');
        }
        $this->assertSame('https://portal.example.ph', Setting::get('public_url'));
    }

    public function test_the_address_rule_is_the_same_as_in_the_phone_app(): void
    {
        $good = [
            'https://school.example.ph' => 'https://school.example.ph', 'HTTPS://School.Example.PH:443/login' => 'https://school.example.ph',
            'https://school.example.ph:8443/' => 'https://school.example.ph:8443', 'https://school.example.ph/app' => 'https://school.example.ph',
            'http://192.168.1.10:8000/app/' => 'http://192.168.1.10:8000', 'http://192.168.1.10:80/' => 'http://192.168.1.10', 'http://10.0.2.2' => 'http://10.0.2.2',
            'http://172.31.255.255' => 'http://172.31.255.255', 'http://100.64.0.1' => 'http://100.64.0.1', 'http://eskwela.local' => 'http://eskwela.local',
            'https://parañaque.example.ph' => 'https://xn--paraaque-g3a.example.ph', 'https://school-pc:8000' => 'https://school-pc:8000',
        ];
        foreach ($good as $input => $address) {
            $this->assertSame(['problem' => null, 'address' => $address], PhoneAddress::read($input), $input);
        }
        $bad = [
            PhoneAddress::NOT_SECURE => ['http://school.example.ph', 'http://8.8.8.8:8000/app', 'http://172.32.0.1', 'http://100.63.0.1', 'http://11.0.0.1', 'http://192.168.1.10.example.com', 'http://localhost.example.com', 'http://school-pc:8000', 'http://169.254.1.1'],
            PhoneAddress::THIS_COMPUTER => ['http://localhost', 'https://localhost:8000/app', 'http://127.0.0.1:8000', 'http://0.0.0.0', 'http://x.localhost'],
            PhoneAddress::SUBFOLDER => ['https://school.example.ph/some/path', 'https://school.example.ph/apple', 'https://school.example.ph/app/x', 'http://192.168.1.10:8000/eskwela/'],
            PhoneAddress::WRONG => ['', 'school', '192.168.1.10:8000', 'ftp://192.168.1.10', 'javascript:alert(1)', 'https://u:p@x.example.ph', 'https://x.example.ph?a=1', 'https://x.example.ph#a', 'http://192.168.1.256', 'http://192.168.1', 'http://192.168.01.46', 'http://3232235786', 'http://[::1]:8000', 'http://192.168.1.10:0', 'http://192.168.1.10:65536', 'http://exa_mple.com', 'https://a..b', 'https://-bad.com', 'https:\\\\x.ph', 'https://'.str_repeat('a', 64).'.com'],
        ];
        foreach ($bad as $problem => $inputs) {
            foreach ($inputs as $input) {
                $this->assertSame(['problem' => $problem, 'address' => null], PhoneAddress::read($input), $input);
            }
        }
    }

    public function test_each_refused_address_says_why_and_changes_nothing(): void
    {
        $this->actingAs($this->user());
        foreach (['http://school.example.ph' => 'not_secure', 'http://localhost:8000' => 'this_computer', 'https://school.example.ph/some/path' => 'subfolder', 'school' => 'wrong'] as $input => $problem) {
            foreach (['en', 'fil'] as $locale) {
                auth()->user()->update(['preferences' => ['locale' => $locale]]);
                $this->from(route('mobile.invites.index'))->post(route('mobile.settings'), ['public_url' => $input])->assertSessionHasErrors(['public_url' => trans('mobile.public_url_'.$problem, [], $locale)]);
            }
        }
        $this->assertSame('https://school.example.ph', Setting::get('public_url'));
        $this->post(route('mobile.settings'), ['public_url' => ''])->assertSessionHasNoErrors();
        $this->assertSame('', (string) Setting::get('public_url'));
    }

    public function test_an_older_saved_address_the_app_refuses_shows_no_qr_anywhere(): void
    {
        $this->actingAs($this->user());
        foreach (['http://school.example.ph' => 'not_secure', 'https://school.example.ph/some/path' => 'subfolder'] as $address => $problem) {
            Setting::put('public_url', $address);
            $this->get(route('mobile.invites.index'))->assertOk()->assertSee(__('mobile.fix_'.$problem.'_title'))->assertSee(__('mobile.fix_'.$problem, ['address' => $address]))
                ->assertDontSee('data-testid="phone-qr"', false)->assertDontSee(__('mobile.fix_no_network'))->assertDontSee(__('mobile.fix_help'));
            $this->get(route('mobile.print'))->assertRedirect(route('mobile.invites.index'))->assertSessionHas('error');
            $this->get(route('mobile.picture'))->assertRedirect(route('mobile.invites.index'));
            $this->get('/app?device=computer')->assertDontSee('data-testid="phone-qr"', false)->assertSee(__('mobile.not_ready'));
            $this->get('/app?device=android')->assertDontSee('eskwela://', false)->assertDontSee('data-testid="wifi-only"', false);
            $this->assertFalse(collect(MobileHealth::run())->keyBy('key')['url']['ok']);
        }
    }

    public function test_a_school_opened_at_a_plain_http_web_address_is_not_sent_to_another_address(): void
    {
        Setting::put('public_url', '');
        config(['app.url' => 'http://school.example.ph']);
        $this->assertSame('http://school.example.ph', School::publicUrl());
        $this->assertSame(PhoneAddress::NOT_SECURE, PhoneAddress::kind());
        config(['app.url' => 'http://localhost']);
        $this->get('http://school.example.ph/app?device=computer')->assertOk()->assertDontSee('data-testid="phone-qr"', false);
    }

    public function test_saving_an_address_of_another_network_warns(): void
    {
        $this->actingAs($this->user())->post(route('mobile.settings'), ['public_url' => 'http://10.9.9.9:8000'])->assertSessionHas('ok', __('mobile.saved_not_ready'));
        $this->get(route('mobile.invites.index'))->assertSee(__('mobile.fix_old_network_title'))->assertDontSee('data-testid="phone-qr"', false);
    }

    public function test_saving_the_address_keeps_stored_push_settings(): void
    {
        Setting::put('push_provider', 'relay');
        Setting::put('push_relay_url', 'https://relay.example.com');
        $this->actingAs($this->user())->post(route('mobile.settings'), ['public_url' => 'https://portal.example.ph', 'push_provider' => 'disabled']);
        $this->assertSame('relay', Setting::get('push_provider'));
        $this->assertSame('https://relay.example.com', Setting::get('push_relay_url'));
    }

    public function test_pdf_and_picture(): void
    {
        $this->actingAs($this->user());
        $pdf = $this->get(route('mobile.print'))->assertOk()->assertHeader('content-type', 'application/pdf')->getContent();
        $this->assertStringStartsWith('%PDF', $pdf);
        $this->assertSame(2, preg_match_all('~/Type\s*/Page\b(?!s)~', $pdf));
        $png = $this->get(route('mobile.picture'))->assertOk()->assertHeader('content-type', 'image/png')->getContent();
        $this->assertGreaterThan(400, getimagesizefromstring($png)[0]);
    }

    public function test_only_admins_manage_phones(): void
    {
        foreach (['registrar', 'teacher', 'student', 'parent'] as $role) {
            $this->actingAs($this->user($role, $role.'@x.test'));
            foreach (['mobile.invites.index', 'mobile.print', 'mobile.picture'] as $name) {
                $this->get(route($name))->assertForbidden();
            }
            foreach (['mobile.address', 'mobile.settings', 'mobile.check', 'mobile.invites.cancel', 'mobile.devices.disconnect', 'mobile.card.hide'] as $name) {
                $this->post(route($name))->assertForbidden();
            }
        }
        $this->app['auth']->forgetGuards();
        $this->post('/logout');
        $this->get(route('mobile.invites.index'))->assertRedirect(route('login'));
    }

    public function test_old_codes_and_connected_phones_are_cleared_in_one_step(): void
    {
        $parent = $this->user('parent', 'p@x.test');
        MobileConnect::createLinkCode($parent);
        [, $plain] = MobileConnect::createLinkCode($this->user('parent', 'p2@x.test'));
        $device = MobileConnect::issue($parent, 'Phone');
        $this->actingAs($this->user())->get(route('mobile.invites.index'))
            ->assertSee(__('mobile.waiting', ['count' => 2]))->assertSee(__('mobile.devices', ['count' => 1]))->assertDontSee($plain);
        $this->post(route('mobile.invites.cancel'))->assertSessionHas('ok');
        $this->assertSame(0, MobileLinkCode::whereNull('revoked_at')->count());
        $this->post(route('mobile.devices.disconnect'))->assertSessionHas('ok');
        $this->assertNotNull(MobileDevice::find($device['device_id'])->revoked_at);
        $this->assertTrue($parent->fresh()->is_active);
    }

    public function test_home_card_and_menu_item_and_hiding_the_card(): void
    {
        $admin = $this->user();
        $this->actingAs($admin)->get('/dashboard')->assertOk()->assertSee('data-testid="phone-card"', false)->assertSee('cellphone');
        $this->post(route('mobile.card.hide'))->assertSessionHas('ok');
        $this->get('/dashboard')->assertDontSee('data-testid="phone-card"', false)->assertSee(route('mobile.invites.index'), false);
        $this->actingAs($this->user('teacher', 't@x.test'))->get('/dashboard')->assertDontSee('data-testid="phone-card"', false)->assertDontSee(route('mobile.invites.index'), false);
    }

    public function test_old_invite_links_lead_to_the_phone_page_without_showing_the_code(): void
    {
        $url = URL::signedRoute('mobile.link', ['code' => '1-ABCDE-FGHIJ'], null, false);
        $this->get($url)->assertOk()->assertSee('/app', false)->assertDontSee('ABCDE-FGHIJ</', false);
        $this->get(route('mobile.link', ['code' => '1-ABCDE-FGHIJ']))->assertForbidden();
    }
}
