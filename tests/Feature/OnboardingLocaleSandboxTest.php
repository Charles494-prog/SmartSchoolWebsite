<?php

namespace Tests\Feature;

use App\Models\GradeLevel;
use App\Models\SessionTemplate;
use App\Models\Setting;
use App\Models\User;
use App\Services\SchoolDay;
use App\Support\Role;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class OnboardingLocaleSandboxTest extends TestCase
{
    use RefreshDatabase;

    private function user(string $role = Role::ADMIN): User
    {
        Setting::put('setup_completed_at', now()->toDateTimeString());

        return User::create(['name' => 'Ana Cruz', 'email' => $role.'@example.test', 'password' => bcrypt('secret-pass-123'), 'role' => $role, 'is_active' => true, 'onboarded_at' => now()]);
    }

    public function test_wizard_schedule_step_bulk_applies_and_keeps_college_without_breaks(): void
    {
        $admin = $this->user();
        $g1 = GradeLevel::create(['name' => 'Grade 1', 'department' => 'elementary', 'sort_order' => 1, 'terms' => 4]);
        $g2 = GradeLevel::create(['name' => 'Grade 2', 'department' => 'elementary', 'sort_order' => 2, 'terms' => 4]);
        $col = GradeLevel::create(['name' => 'BSIT 1', 'department' => 'college', 'sort_order' => 20, 'terms' => 2]);

        $this->actingAs($admin)->get(route('setup.wizard', 'schedule'))->assertOk()->assertSee('Morning shift')->assertSee('Apply a schedule');
        $am = SessionTemplate::where('name', 'Morning shift')->firstOrFail();

        $this->actingAs($admin)->post(route('setup.save', 'schedule'), [
            'template' => [$g1->id => $am->id, $g2->id => $am->id, $col->id => $am->id],
            'breaks' => [$g1->id => '', $g2->id => 'Snack 10:00-10:15', $col->id => ''],
        ])->assertRedirect();

        $this->assertSame($am->id, $g1->fresh()->session_template_id);
        $this->assertSame('Recess', SchoolDay::breaks($g1->fresh())[0]['name']);
        $this->assertSame('Snack', SchoolDay::breaks($g2->fresh())[0]['name']);
        $this->assertSame([], SchoolDay::breaks($col->fresh()));
    }

    public function test_settings_schedules_page_uses_the_same_partial_and_is_admin_only(): void
    {
        $admin = $this->user();
        $g = GradeLevel::create(['name' => 'Grade 3', 'department' => 'elementary', 'sort_order' => 3, 'terms' => 4]);
        $this->actingAs($admin)->get(route('schedules.edit'))->assertOk()->assertSee('Apply a schedule');
        $this->actingAs($admin)->post(route('schedules.update'), ['template' => [$g->id => 999999]])->assertSessionHasErrors('template.'.$g->id);
        $this->actingAs($this->user(Role::TEACHER))->get(route('schedules.edit'))->assertForbidden();
    }

    public function test_language_switch_translates_nav_and_home(): void
    {
        $u = $this->user(Role::TEACHER);
        $this->actingAs($u)->get(route('dashboard'))->assertOk()->assertSee('Log out');
        $this->actingAs($u)->post(route('locale.update'), ['locale' => 'fil'])->assertRedirect();
        $this->assertSame('fil', $u->fresh()->pref('locale'));
        $this->actingAs($u->fresh())->get(route('dashboard'))->assertOk()->assertSee('Log out')->assertDontSee('Mag-log out')->assertSee('Lahat ng tool')->assertSee('lang="fil"', false);
        $this->actingAs($u)->post(route('locale.update'), ['locale' => 'xx'])->assertSessionHasErrors('locale');
    }

    public function test_filipino_menu_uses_everyday_english_school_terms(): void
    {
        $u = $this->user(Role::ADMIN);
        $u->forceFill(['preferences' => ['locale' => 'fil']])->save();
        $html = $this->actingAs($u->fresh())->get(route('dashboard'))->assertOk()->assertSee('lang="fil"', false)->getContent();
        foreach (['Students', 'Applications', 'Classes &amp; sections', 'Search students or pages'] as $label) {
            $this->assertStringContainsString($label, $html);
        }
        foreach (['Pamamahala ng mag-aaral', 'Mga mag-aaral', 'Mga aplikasyon', 'Talaorasan', 'Talaan ng karangalan', 'Maghanap ng mag-aaral'] as $deep) {
            $this->assertStringNotContainsString($deep, $html);
        }
        app()->setLocale('fil');
        $this->assertSame('Promotion', __('nav.labels.Move up a grade'));
        $this->assertSame('Honors', __('nav.labels.Honor roll'));
        $this->assertSame('Transferees', __('nav.labels.Transfers'));
    }

    public function test_onboarding_checklist_remembers_progress_and_can_be_hidden(): void
    {
        $u = $this->user(Role::TEACHER);
        $this->actingAs($u)->get(route('dashboard'))->assertSee('Getting started');
        $this->actingAs($u)->get(route('onboarding.go', 'guide'))->assertRedirect(route('guide'));
        $this->actingAs($u)->post(route('onboarding.done', 'profile'))->assertRedirect();
        $this->assertEqualsCanonicalizing(['guide', 'profile'], $u->fresh()->pref('onboarding.done'));
        $this->actingAs($u)->post(route('onboarding.done', 'nope'))->assertNotFound();
        $this->actingAs($u)->post(route('onboarding.dismiss'))->assertRedirect();
        $this->actingAs($u->fresh())->get(route('dashboard'))->assertDontSee('data-onboarding', false);
    }

    public function test_sandbox_banner_and_reset_refuses_on_live_data(): void
    {
        $u = $this->user(Role::TEACHER);
        $this->actingAs($u)->get(route('dashboard'))->assertDontSee('data-sandbox-banner', false);
        $this->artisan('school:sandbox-reset', ['--force' => true])->assertFailed();
        $this->assertNotNull(User::find($u->id), 'live data must be untouched');

        config(['smartschool.sandbox' => true]);
        $this->actingAs($u)->get(route('dashboard'))->assertSee('data-sandbox-banner', false);
        $this->artisan('school:sandbox-reset')->expectsConfirmation('Erase all data in this sandbox and load fresh demo data?', 'no')->assertSuccessful();
        $this->assertNotNull(User::find($u->id));
    }
}
