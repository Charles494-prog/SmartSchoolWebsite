<?php

namespace Tests\Feature;

use App\Http\Controllers\SetupWizardController;
use App\Models\Setting;
use App\Models\SetupDraft;
use App\Models\User;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SetupWizardShellTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $this->admin = User::where('role', 'admin')->first();
    }

    public function test_wizard_renders_for_admin_only(): void
    {
        $this->actingAs($this->admin)->get('/setup-wizard')->assertOk()
            ->assertSee('data-testid="wizard-sheet"', false)
            ->assertSee('Hi! This will be quick, promise. You only do this once.')
            ->assertDontSee('data-testid="wizard-rail"', false); // the welcome is a calm page without the step rail
        $this->actingAs($this->admin)->get('/setup-wizard/connect')->assertOk()
            ->assertSee('data-testid="wizard-rail"', false)
            ->assertSee('How E-Skwela runs')->assertSee('E-Skwela on phones');

        foreach (['teacher', 'registrar', 'cashier', 'parent', 'student'] as $role) {
            $u = User::where('role', $role)->first();
            if ($u) {
                $this->actingAs($u)->get('/setup-wizard')->assertForbidden();
                $this->actingAs($u)->postJson('/setup-wizard/year/draft', ['data' => ['name' => 'x']])->assertForbidden();
            }
        }
    }

    public function test_part_counter_and_intro(): void
    {
        $parts = SetupWizardController::parts();
        $n = array_search('rooms', $parts, true) + 1;
        $this->actingAs($this->admin)->get('/setup-wizard/rooms')->assertOk()
            ->assertSee('Part '.$n.' of '.count($parts))
            ->assertSee('data-testid="wizard-typewriter"', false)
            ->assertSee('aria-current="step"', false);
    }

    public function test_drafts_are_kept_restored_and_cleared_on_save(): void
    {
        $this->actingAs($this->admin)->postJson('/setup-wizard/year/draft', ['data' => [
            'name' => '2031-2032', 'smtp_password' => 'secret!', '_token' => 'abc',
        ]])->assertOk();

        $draft = SetupDraft::where('user_id', $this->admin->id)->where('step', 'year')->first();
        $this->assertSame(['name' => '2031-2032'], $draft->data); // secrets and tokens never stored
        $this->assertSame('year', Setting::get('setup_last_step'));

        $this->get('/setup-wizard/year')->assertOk()->assertSee('2031-2032');

        $this->post('/setup-wizard/year', ['name' => '2031-2032', 'starts_on' => '2031-06-01', 'ends_on' => '2032-03-31'])->assertRedirect();
        $this->assertFalse(SetupDraft::where('step', 'year')->exists());
    }

    public function test_draft_can_be_discarded_and_save_and_close_goes_home(): void
    {
        $this->actingAs($this->admin)->postJson('/setup-wizard/year/draft', ['data' => ['name' => 'x']])->assertOk();
        $this->deleteJson('/setup-wizard/year/draft')->assertOk();
        $this->assertFalse(SetupDraft::exists());

        $this->post('/setup-wizard/year', ['name' => '2031-2032', 'starts_on' => '2031-06-01', 'ends_on' => '2032-03-31', 'close' => 1])
            ->assertRedirect(route('dashboard'));
        $this->postJson('/setup-wizard/welcome/draft', ['data' => []])->assertNotFound();
    }

    public function test_resume_banner_shows_only_while_setup_is_unfinished(): void
    {
        Setting::put('setup_completed_at', '');
        Setting::put('setup_last_step', 'rooms');
        $this->actingAs($this->admin)->withSession(['wizard_seen' => true])->get('/dashboard')->assertOk()
            ->assertSee('data-testid="resume-setup"', false)
            ->assertSee('data-testid="menu-resume-setup"', false)
            ->assertSee(route('setup.wizard', 'rooms'));

        $teacher = User::where('role', 'teacher')->first();
        $this->actingAs($teacher)->get('/dashboard')->assertDontSee('data-testid="resume-setup"', false);

        Setting::put('setup_completed_at', now()->toDateTimeString());
        $this->actingAs($this->admin)->withSession(['wizard_seen' => true])->get('/dashboard')->assertOk()
            ->assertDontSee('data-testid="resume-setup"', false)
            ->assertDontSee('data-testid="menu-resume-setup"', false);
    }
}
