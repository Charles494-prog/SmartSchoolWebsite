<?php

namespace Tests\Feature;

use App\Models\Setting;
use App\Models\User;
use App\Support\School;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ModulesAndModesTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        Setting::put('setup_completed_at', now()->toDateTimeString());

        return User::factory()->create(['role' => 'admin', 'is_active' => true, 'onboarded_at' => now()]);
    }

    public function test_capabilities_follow_the_three_modes(): void
    {
        Setting::put('deployment_mode', 'lan');
        $this->assertFalse(School::allows('email_notifications'));
        $this->assertFalse(School::allows('parent_accounts'));
        Setting::put('deployment_mode', 'lan_outbound');
        $this->assertTrue(School::allows('email_notifications'));
        $this->assertFalse(School::allows('parent_accounts'));
        $this->assertTrue(School::isLan());
        Setting::put('deployment_mode', 'hosted');
        $this->assertTrue(School::allows('parent_accounts'));
        $this->assertFalse(School::allows('made_up_feature'));
    }

    public function test_public_schools_default_to_no_finance(): void
    {
        Setting::put('school_type', 'public');
        $this->assertFalse(School::module('finance'));
        $this->assertTrue(School::module('library'));
    }

    public function test_turning_a_module_off_hides_it_and_its_routes_404(): void
    {
        $admin = $this->admin();
        $this->actingAs($admin)->get(route('modules.edit'))->assertOk()->assertSee('Library');
        $this->actingAs($admin)->post(route('modules.update'), ['modules' => ['finance']])->assertRedirect();
        $this->assertFalse(School::module('library'));
        $this->actingAs($admin)->get('/library')->assertNotFound();
        $this->actingAs($admin)->get(route('crud.index', 'clinic-visits'))->assertNotFound();
        $this->actingAs($admin)->get('/dashboard')->assertOk()->assertDontSee('Borrowing and returns');
        $this->actingAs($admin)->get('/finance')->assertOk();
    }

    public function test_only_admin_changes_modules(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'registrar', 'is_active' => true, 'onboarded_at' => now()]))
            ->post(route('modules.update'), ['modules' => []])->assertForbidden();
    }
}
