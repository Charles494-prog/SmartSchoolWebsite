<?php

namespace Tests\Feature;

use App\Models\Alumnus;
use App\Models\AuditLog;
use App\Models\SchoolAsset;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Phase 12: School property and Alumni optional modules. */
class OptionalModulesTest extends TestCase
{
    use RefreshDatabase;

    private function user(string $role = 'admin'): User
    {
        Setting::put('setup_completed_at', now()->toDateTimeString());

        return User::factory()->create(['role' => $role, 'is_active' => true, 'onboarded_at' => now()]);
    }

    private function modules(array $on): void
    {
        Setting::put('modules', json_encode($on));
    }

    public function test_modules_are_off_unless_chosen_and_404_when_off(): void
    {
        $admin = $this->user();
        $this->actingAs($admin)->get(route('crud.index', 'school-assets'))->assertNotFound();
        $this->actingAs($admin)->get(route('crud.index', 'alumni'))->assertNotFound();
        $this->actingAs($admin)->get('/dashboard')->assertOk()->assertDontSee('School property');
    }

    public function test_admin_manages_school_property(): void
    {
        $this->modules(['assets']);
        $admin = $this->user();
        $this->actingAs($admin)->get('/dashboard')->assertOk()->assertSee('School property');
        $this->actingAs($admin)->get(route('crud.create', 'school-assets'))->assertOk();
        $this->actingAs($admin)->post(route('crud.store', 'school-assets'), [
            'tag' => 'ICT-001', 'name' => 'Projector', 'category' => 'ICT equipment', 'condition' => 'good', 'cost' => '15000.50',
        ])->assertRedirect();
        $asset = SchoolAsset::firstOrFail();
        $this->assertSame('15000.50', (string) $asset->cost);
        $this->assertTrue(AuditLog::where('auditable_type', 'SchoolAsset')->exists());

        $this->actingAs($admin)->post(route('crud.store', 'school-assets'), [
            'tag' => 'ICT-001', 'name' => 'Dup', 'category' => 'x', 'condition' => 'good',
        ])->assertSessionHasErrors('tag');
        $this->actingAs($admin)->post(route('crud.store', 'school-assets'), [
            'tag' => 'ICT-002', 'name' => 'Bad', 'category' => 'x', 'condition' => 'stolen',
        ])->assertSessionHasErrors('condition');

        $this->actingAs($admin)->get(route('crud.index', ['school-assets', 'condition' => 'good']))->assertOk()->assertSee('Projector');
        $this->actingAs($admin)->delete(route('crud.destroy', ['school-assets', $asset->id]))->assertRedirect();
        $this->assertSame(0, SchoolAsset::count());
    }

    public function test_other_roles_cannot_see_school_property(): void
    {
        $this->modules(['assets', 'alumni']);
        $this->actingAs($this->user('teacher'))->get(route('crud.index', 'school-assets'))->assertForbidden();
        $this->actingAs($this->user('cashier'))->get(route('crud.index', 'alumni'))->assertForbidden();
    }

    public function test_alumni_contact_details_require_consent(): void
    {
        $this->modules(['alumni']);
        $registrar = $this->user('registrar');
        $this->actingAs($registrar)->get(route('crud.index', 'alumni'))->assertOk();

        $this->actingAs($registrar)->post(route('crud.store', 'alumni'), [
            'first_name' => 'Ana', 'last_name' => 'Cruz', 'batch_year' => 2020, 'consent_given' => '1',
        ])->assertSessionHasErrors('email');

        $this->actingAs($registrar)->post(route('crud.store', 'alumni'), [
            'first_name' => 'Ben', 'last_name' => 'Reyes', 'batch_year' => 2019, 'phone' => '0917', 'email' => 'ben@example.com',
        ])->assertRedirect();
        $ben = Alumnus::where('first_name', 'Ben')->firstOrFail();
        $this->assertNull($ben->email);
        $this->assertNull($ben->phone);

        $this->actingAs($registrar)->post(route('crud.store', 'alumni'), [
            'first_name' => 'Cara', 'last_name' => 'Lim', 'batch_year' => 2021, 'consent_given' => '1', 'email' => 'cara@example.com',
        ])->assertRedirect();
        $this->assertSame('cara@example.com', Alumnus::where('first_name', 'Cara')->value('email'));
        $this->actingAs($registrar)->get(route('crud.index', ['alumni', 'batch_year' => 2021]))->assertOk()->assertSee('Lim, Cara')->assertDontSee('Reyes, Ben');
    }
}
