<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Setting;
use App\Models\Student;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Tests\TestCase;

/** Audit leftovers (docs/TODO-NEXT.md): rate limits, RA 10173 access logs, log retention UI, localized 404 and strings. */
class AuditLeftoversTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Setting::put('setup_completed_at', now()->toDateTimeString());
        Setting::put('modules', json_encode(['clinic', 'guidance', 'conferences']));
    }

    private function user(string $role, array $extra = []): User
    {
        return User::factory()->create(['role' => $role, 'is_active' => true, 'onboarded_at' => now()] + $extra)->fresh();
    }

    private function student(): Student
    {
        return Student::create(['student_no' => 'S-1', 'first_name' => 'Ana', 'last_name' => 'Cruz', 'sex' => 'female', 'birthdate' => '2013-01-01', 'qr_token' => Str::random(32)]);
    }

    public function test_recent_write_endpoints_are_throttled(): void
    {
        $names = ['attendance.save', 'class-attendance.start', 'class-attendance.save', 'setup.draft', 'setup.draft.discard',
            'setup.preset.preview', 'setup.preset.apply', 'setup.preset.cancel', 'imports.store', 'imports.remap', 'imports.destroy',
            'college.enrollment.enlist', 'college.enrollment.drop', 'finance.proofs.review', 'portal.pay', 'api.v1.login', 'api.v1.me'];
        foreach ($names as $name) {
            $route = Route::getRoutes()->getByName($name);
            $this->assertNotNull($route, $name);
            $this->assertNotEmpty(array_filter($route->gatherMiddleware(), fn ($m) => is_string($m) && str_starts_with($m, 'throttle')), "$name has no rate limit");
        }
    }

    public function test_attendance_save_returns_429_when_flooded(): void
    {
        $u = $this->user('teacher');
        for ($i = 0; $i < 60; $i++) {
            $this->actingAs($u)->postJson(route('attendance.save'), []);
        }
        $this->actingAs($u)->postJson(route('attendance.save'), [])->assertStatus(429);
    }

    public function test_viewing_a_student_profile_is_access_logged(): void
    {
        $s = $this->student();
        $this->actingAs($this->user('nurse'))->get(route('students.show', $s))->assertOk();
        $log = AuditLog::where('action', 'student_view')->where('auditable_id', $s->id)->first();
        $this->assertNotNull($log);
        $this->assertTrue($log->new_values['clinic']);
    }

    public function test_access_logs_are_kept_even_when_routine_logging_is_off(): void
    {
        Setting::put('audit_level', 'off');
        $s = $this->student();
        $this->actingAs($this->user('registrar'))->get(route('students.show', $s))->assertOk();
        $this->assertSame(1, AuditLog::where('action', 'student_view')->count());
    }

    public function test_clinic_and_guidance_lists_are_access_logged(): void
    {
        $this->actingAs($this->user('nurse'))->get(route('crud.index', 'clinic-visits'))->assertOk();
        $this->actingAs($this->user('guidance'))->get(route('crud.index', 'guidance-records'))->assertOk();
        $this->assertSame(2, AuditLog::where('action', 'sensitive_list')->count());
        $this->actingAs($this->user('admin'))->get(route('crud.index', 'rooms'))->assertOk();
        $this->assertSame(2, AuditLog::where('action', 'sensitive_list')->count());
    }

    public function test_personal_data_export_is_logged(): void
    {
        $s = $this->student();
        $this->actingAs($this->user('admin'))->get(route('students.export', $s));
        $this->assertSame(1, AuditLog::where('action', 'export')->where('auditable_id', $s->id)->count());
    }

    public function test_retention_section_has_estimate_warning_and_off_state(): void
    {
        $admin = $this->user('admin');
        $html = $this->actingAs($admin)->get(route('data-settings.edit'))->assertOk()->getContent();
        $this->assertStringContainsString('logdays-estimate', $html);
        $this->assertStringContainsString("level === 'off'", $html);
        $this->assertStringNotContainsString('log-volume-warning', $html);

        Setting::put('audit_level', 'off');
        $html = $this->actingAs($admin)->get(route('data-settings.edit'))->getContent();
        $this->assertMatchesRegularExpression('/<select id="logdays"[^>]*disabled/', $html);

        $rows = array_fill(0, 500, ['action' => 'updated', 'created_at' => now()->subDay()]);
        for ($i = 0; $i < 150; $i++) {
            AuditLog::insert($rows);
        }
        $this->actingAs($admin)->get(route('data-settings.edit'))->assertSee('log-volume-warning', false);
    }

    public function test_saving_with_logging_off_keeps_the_retention_value(): void
    {
        $this->actingAs($this->user('admin'))->post(route('data-settings.update'), ['audit_level' => 'off', 'audit_retention_days' => 365, 'backup_keep_days' => 30, 'message_retention_days' => 180])->assertSessionHasNoErrors();
        $this->assertSame('365', (string) Setting::get('audit_retention_days'));
    }

    public function test_prune_honors_the_retention_setting(): void
    {
        Setting::put('audit_retention_days', '180');
        AuditLog::create(['action' => 'updated', 'created_at' => now()->subDays(200)]);
        AuditLog::create(['action' => 'updated', 'created_at' => now()->subDays(100)]);
        $this->artisan('eschool:prune')->assertSuccessful();
        $this->assertSame(1, AuditLog::where('action', 'updated')->count());
    }

    public function test_unknown_url_404_is_in_filipino_for_filipino_users(): void
    {
        $u = $this->user('admin', ['preferences' => ['locale' => 'fil']]);
        $this->actingAs($u)->get('/no-such-page-here')->assertNotFound()->assertSee('Walang ganitong page')->assertSee('lang="fil"', false);
    }

    public function test_unknown_url_404_is_english_for_guests(): void
    {
        $this->get('/no-such-page-here')->assertNotFound()->assertSee('Page not found');
    }

    public function test_system_health_conferences_and_schedules_are_in_filipino(): void
    {
        $admin = $this->user('admin', ['preferences' => ['locale' => 'fil']]);
        $this->actingAs($admin)->get(route('system-health.index'))->assertOk()->assertSee('Hindi pa tumatakbo')->assertDontSee('Never seen');
        $this->actingAs($admin)->get(route('crud.create', 'session-templates'))->assertOk()->assertSee('Simula ng klase')->assertDontSee('Classes start');
        $teacher = $this->user('teacher', ['preferences' => ['locale' => 'fil']]);
        $this->actingAs($teacher)->get(route('conferences.index'))->assertOk()->assertSee('Haba ng bawat isa')->assertDontSee('Each lasts');
    }

    public function test_seconds_ago_is_translated(): void
    {
        app()->setLocale('fil');
        $this->assertSame('5 segundo na ang nakalipas', trans_choice('health.seconds_ago', 5, ['count' => 5]));
        app()->setLocale('en');
        $this->assertSame('5 seconds ago', trans_choice('health.seconds_ago', 5, ['count' => 5]));
    }
}
