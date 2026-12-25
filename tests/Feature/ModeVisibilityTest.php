<?php

namespace Tests\Feature;

use App\Http\Controllers\SetupWizardController;
use App\Models\SchoolYear;
use App\Models\Setting;
use App\Models\User;
use App\Support\Guides;
use App\Support\Nav;
use App\Support\PhoneAddress;
use App\Support\School;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

class ModeVisibilityTest extends TestCase
{
    use RefreshDatabase;

    private const ONLINE_ONLY = ['E-Skwela on phones', 'Payment methods', 'PayMongo', 'Online payments', 'Class card imports'];

    protected function setUp(): void
    {
        parent::setUp();
        PhoneAddress::$listener = fn () => true;
        $this->seed(DemoSeeder::class);
        Setting::put('setup_completed_at', now()->toDateTimeString());
        Setting::put('modules', json_encode(array_keys(School::MODULES)));
        Setting::put('plan_choice_by_family', '0');
        User::factory()->create(['role' => 'principal', 'email' => 'principal@school.test', 'is_active' => true]);
        User::query()->update(['onboarded_at' => now(), 'must_change_password' => false]);
    }

    protected function tearDown(): void
    {
        PhoneAddress::$listener = null;
        parent::tearDown();
    }

    private function as(string $role): User
    {
        $user = User::where('role', $role)->orderBy('id')->firstOrFail();
        $this->actingAs($user);

        return $user;
    }

    private function mode(string $mode): void
    {
        Setting::put('deployment_mode', $mode);
    }

    private function menu(string $role): array
    {
        return collect(Nav::full(User::where('role', $role)->firstOrFail()))->flatten(1)->pluck('label')->all();
    }

    public function test_menu_per_role_and_mode(): void
    {
        $online = [];
        $this->mode(School::HOSTED);
        foreach (['admin', 'registrar', 'cashier', 'teacher', 'principal', 'student', 'parent'] as $role) {
            $online[$role] = $this->menu($role);
        }
        $this->assertSame([], array_diff(['E-Skwela on phones', 'Payment methods', 'PayMongo', 'Online payments'], $online['admin']));
        foreach ([School::LAN, School::LAN_OUTBOUND] as $mode) {
            $this->mode($mode);
            foreach ($online as $role => $before) {
                $gone = array_values(array_diff($before, $this->menu($role)));
                $allowed = in_array($role, ['student', 'parent'], true) ? ['My classes'] : [...self::ONLINE_ONLY, 'Class cards', ...($role === 'teacher' ? ['My classes'] : [])];
                $this->assertSame([], array_diff($gone, $allowed), "$role in $mode");
            }
            $this->assertSame([], array_intersect(self::ONLINE_ONLY, $this->menu('admin')));
            foreach (['Transactions', 'Applications', 'Students', 'School settings', 'Backups', 'Fees'] as $kept) {
                $this->assertContains($kept, $this->menu('admin'));
            }
            $this->assertContains('Transactions', $this->menu('cashier'));
            $this->assertNotContains('My classes', $this->menu('student'));
            $this->assertContains('Payments', $this->menu('parent'));
        }
        $this->mode(School::HOSTED);
        foreach ($online as $role => $before) {
            $this->assertSame($before, $this->menu($role));
        }
    }

    public function test_home_and_search_list_follow_the_mode(): void
    {
        $this->as('admin');
        foreach ([School::HOSTED => true, School::LAN => false, School::LAN_OUTBOUND => false] as $mode => $online) {
            $this->mode($mode);
            $html = $this->get('/dashboard')->assertOk()->getContent();
            foreach ([route('mobile.invites.index'), route('channels.index'), route('paymongo.edit'), route('finance.proofs'), 'data-testid="phone-card"', 'cellphone'] as $text) {
                $this->assertSame($online, str_contains(str_replace('\/', '/', $html), $text), "$text in $mode");
            }
        }
    }

    public function test_direct_urls_follow_the_mode(): void
    {
        $admin = [
            ['get', 'mobile.invites.index'], ['get', 'mobile.print'], ['get', 'mobile.picture'], ['post', 'mobile.address'], ['post', 'mobile.settings'], ['post', 'mobile.check'],
            ['post', 'mobile.invites.cancel'], ['post', 'mobile.devices.disconnect'], ['post', 'mobile.card.hide'],
            ['get', 'channels.index'], ['post', 'channels.cash'], ['post', 'channels.store'], ['get', 'paymongo.edit'], ['post', 'paymongo.update'], ['post', 'paymongo.test'],
            ['post', 'paymongo.webhook.register'], ['post', 'paymongo.test-payment'], ['get', 'paypal.edit'], ['post', 'paypal.update'], ['post', 'paypal.test'], ['post', 'paypal.webhook.register'],
            ['post', 'payments.confirmation'], ['get', 'finance.proofs'],
        ];
        $this->as('admin');
        foreach ([School::LAN, School::LAN_OUTBOUND] as $mode) {
            $this->mode($mode);
            foreach ($admin as [$method, $name]) {
                Cache::flush();
                $this->$method(route($name))->assertNotFound();
            }
            $this->get(route('setup.wizard', 'mobile'))->assertNotFound();
            $this->get(route('setup.wizard', 'payments'))->assertNotFound();
        }
        $this->mode(School::HOSTED);
        foreach (['mobile.invites.index', 'channels.index', 'paymongo.edit', 'paypal.edit', 'finance.proofs'] as $name) {
            $this->get(route($name))->assertOk();
        }
        $this->get(route('setup.wizard', 'mobile'))->assertOk()->assertSee('data-testid="phone-setup"', false);
    }

    public function test_email_and_two_step_need_internet_only(): void
    {
        $this->as('admin');
        foreach ([School::LAN => false, School::LAN_OUTBOUND => true, School::HOSTED => true] as $mode => $shown) {
            $this->mode($mode);
            $html = $this->get('/settings')->assertOk()->getContent();
            $this->assertSame($shown, str_contains($html, 'name="mail_host"'), $mode);
            $this->assertSame($shown, str_contains($html, 'name="two_step"'), $mode);
            $this->get(route('settings.email-preview'))->assertStatus($shown ? 200 : 404);
            $this->assertSame($shown, isset(SetupWizardController::steps()['email']));
            $access = $this->get(route('setup.wizard', 'access'))->assertOk()->getContent();
            $this->assertSame($shown, str_contains($access, 'name="google_signin"'), $mode);
        }
        $this->mode(School::LAN);
        $this->post(route('settings.test-email'))->assertNotFound();
    }

    public function test_every_wizard_step_opens_in_every_mode(): void
    {
        $this->as('admin');
        foreach (array_keys(School::MODES) as $mode) {
            $this->mode($mode);
            $this->assertSame(SetupWizardController::parts(), array_merge(...array_values(SetupWizardController::chapters())));
            $this->assertSame($mode === School::HOSTED, array_key_exists('E-Skwela on phones', SetupWizardController::chapters()));
            foreach (array_keys(SetupWizardController::steps()) as $step) {
                $this->get(route('setup.wizard', $step))->assertOk();
            }
        }
    }

    public function test_application_links_follow_the_mode_and_the_kiosk_form_still_opens(): void
    {
        foreach ([School::HOSTED => true, School::LAN => false, School::LAN_OUTBOUND => false] as $mode => $shown) {
            $this->mode($mode);
            $this->assertSame($shown, str_contains($this->get('/login')->assertOk()->getContent(), route('apply.create')), $mode);
            $this->get('/apply')->assertOk();
            $this->get('/apply/status')->assertOk();
        }
    }

    public function test_students_choosing_sections_is_offered_only_online(): void
    {
        $this->as('admin');
        $from = SchoolYear::current();
        $to = SchoolYear::create(['name' => '2090-2091', 'starts_on' => '2090-06-01', 'ends_on' => '2091-03-31']);
        foreach ([School::HOSTED => true, School::LAN => false] as $mode => $shown) {
            $this->mode($mode);
            $this->assertSame($shown, str_contains($this->get(route('promotion.index', ['from' => $from->id, 'to' => $to->id]))->assertOk()->getContent(), 'value="choice"'), $mode);
        }
    }

    public function test_family_pages_offer_cashier_only_on_the_school_network(): void
    {
        $this->mode(School::LAN);
        $this->as('student');
        $this->get(route('portal.account'))->assertOk()->assertDontSee('Make a payment')->assertDontSee('data-testid="gateway', false);
        $this->get(route('portal.services'))->assertOk()->assertSee('Pay at the cashier');
        $this->get(route('portal.classes'))->assertNotFound();
        foreach (['portal', 'portal.grades', 'portal.attendance', 'portal.schedule'] as $name) {
            $this->get(route($name))->assertOk();
        }
    }

    public function test_pages_do_not_point_to_online_features_on_the_school_network(): void
    {
        foreach ([School::HOSTED => true, School::LAN => false, School::LAN_OUTBOUND => false] as $mode => $online) {
            $this->mode($mode);
            $this->as('teacher');
            $home = $this->get('/dashboard')->assertOk()->getContent();
            $this->assertSame($online, str_contains($home, __('home.classwork_check')), $mode);
            preg_match_all('~href="([^"]*/(?:classes|assignments|classwork)[^"]*)"~', $home, $links);
            foreach (array_unique($links[1]) as $link) {
                $this->assertNotSame(404, $this->get(html_entity_decode($link))->getStatusCode(), $link.' in '.$mode);
            }
            $this->assertSame($online, str_contains(implode(' ', collect(Guides::preview('parent'))->firstWhere('key', 'parent.payments')['steps']), 'online'), $mode);
            $this->as('admin');
            $applications = $this->get(route('applications.index'))->assertOk()->getContent();
            $this->assertSame($online, str_contains($applications, 'Online applications'), $mode);
            $this->assertSame($online, str_contains($applications, 'Open public application form'), $mode);
            $this->assertSame(! $online, str_contains($applications, 'Fill in an application here'), $mode);
            $this->get(route('finance.requests'))->assertOk()->assertSee(__($online ? 'requests.finance.subtitle' : 'requests.finance.subtitle_at_school'));
            foreach (['requests.created_fee', 'requests.next.pay', 'requests.finance.subtitle', 'bookstore.next.paid', 'bookstore.notify.approved_body', 'bookstore.notify.pay_body'] as $key) {
                foreach (['en', 'fil'] as $locale) {
                    $this->assertTrue(trans()->hasForLocale(School::payText($key), $locale), $key);
                    $this->assertSame($online, str_contains(trans(School::payText($key), [], $locale), 'online'), $key);
                }
            }
        }
    }

    public function test_every_role_can_still_log_in_on_the_school_network(): void
    {
        foreach ([School::LAN, School::LAN_OUTBOUND, School::HOSTED] as $mode) {
            $this->mode($mode);
            foreach (['student@school.test', 'parent@school.test', 'teacher@school.test'] as $email) {
                User::where('email', $email)->firstOrFail()->update(['password' => 'Sample12345']);
                $this->post('/login', ['email' => $email, 'password' => 'Sample12345'])->assertSessionHasNoErrors()->assertRedirect();
                $this->assertAuthenticatedAs(User::where('email', $email)->first());
                $this->post('/logout');
                $this->app['auth']->forgetGuards();
            }
        }
    }

    public function test_saving_settings_on_the_school_network_keeps_what_is_hidden(): void
    {
        $admin = $this->as('admin');
        $this->mode(School::HOSTED);
        Setting::put('mail_host', 'smtp.example.com');
        Setting::put('two_step', 'staff');
        Setting::put('student_lan_only', '1');
        Setting::put('parent_lan_only', '1');
        Setting::put('school_subnets', '10.1.0.0/16');
        Setting::put('google_signin', '1');
        Setting::put('google_client_id', 'client-1');
        Setting::put('locked_features', json_encode(['student' => ['My classes', 'Grades']]));
        $this->mode(School::LAN);

        $this->put('/settings', ['school_name' => 'Sample School', 'passing_grade' => 75, 'late_after' => '07:30', 'honors_with_highest' => 98, 'honors_with_high' => 95, 'honors_with' => 90,
            'library_loan_days' => 7, 'library_fine_per_day' => 5, 'privacy_notice' => 'Sample notice', 'locked_present' => 1, 'locked' => ['student' => ['Attendance']]])->assertSessionHasNoErrors()->assertSessionHas('ok');
        $this->post(route('school-setup.update', 'access'), [])->assertSessionHasNoErrors();
        $this->post(route('school-setup.update', 'modules'), ['modules' => ['finance', 'library']])->assertSessionHasNoErrors();

        $this->assertSame('smtp.example.com', Setting::get('mail_host'));
        $this->assertSame('staff', Setting::get('two_step'));
        $this->assertSame(['1', '1', '10.1.0.0/16', '1', 'client-1'], array_map(fn ($key) => Setting::get($key), ['student_lan_only', 'parent_lan_only', 'school_subnets', 'google_signin', 'google_client_id']));
        $this->assertEqualsCanonicalizing(['Attendance', 'My classes'], json_decode(Setting::get('locked_features'), true)['student']);
        $this->assertFalse(School::module('online_payments'));
        $this->mode(School::HOSTED);
        $this->assertTrue(School::module('online_payments'));
        $this->assertFalse(School::module('clinic'));
        $this->assertTrue($admin->fresh()->isAdmin());
    }

    public function test_personal_setup_on_the_school_network_keeps_hidden_choices(): void
    {
        $student = $this->as('student');
        $student->update(['preferences' => ['hidden' => ['My classes'], 'live_reports' => true, 'hide_turned_in' => true, 'todo_home' => false]]);
        $this->mode(School::LAN);
        $this->get(route('welcome'))->assertOk()->assertDontSee('name="live_reports"', false)->assertDontSee('name="todo_home"', false);
        $this->post(route('welcome'), ['theme' => 'dark', 'hidden' => ['Calendar']])->assertSessionHasNoErrors();
        $saved = $student->fresh()->preferences;
        $this->assertEqualsCanonicalizing(['My classes', 'Calendar'], $saved['hidden']);
        $this->assertSame([true, true, false], [$saved['live_reports'], $saved['hide_turned_in'], $saved['todo_home']]);
    }

    public function test_switching_in_settings_says_what_changed(): void
    {
        $this->as('admin');
        $this->mode(School::HOSTED);
        $this->get('/settings')->assertSee('data-testid="mode-change-lan"', false)->assertDontSee('logins stop working');
        $this->post(route('school-setup.update', 'connect'), ['deployment_mode' => School::LAN_OUTBOUND]);
        $this->assertStringContainsString('Hidden now: E-Skwela on phones', session('ok'));
        $this->assertStringNotContainsString('Google sign-in', session('ok'));
        $this->post(route('school-setup.update', 'connect'), ['deployment_mode' => School::LAN]);
        $this->assertStringContainsString('Google sign-in', session('ok'));
        $this->assertStringNotContainsString('E-Skwela on phones', session('ok'));
    }
}
