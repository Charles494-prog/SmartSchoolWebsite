<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Guardian;
use App\Models\Setting;
use App\Models\Student;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RetentionSettingsTest extends TestCase
{
    use RefreshDatabase;

    private function superadmin(): User
    {
        Setting::put('setup_completed_at', now()->toDateTimeString());

        return User::factory()->create(['role' => 'admin', 'is_active' => true, 'onboarded_at' => now()]);
    }

    private function graduate(array $attrs = []): Student
    {
        $s = Student::create($attrs + ['first_name' => 'Ana', 'last_name' => 'Cruz', 'sex' => 'F', 'birthdate' => '2008-01-01',
            'lrn' => '123456789012', 'address' => 'Manila', 'phone' => '0917', 'medical_notes' => 'asthma', 'status' => 'graduated']);
        $g = Guardian::create(['name' => 'Parent Cruz', 'phone' => '0918']);
        $s->guardians()->attach($g->id, ['relationship' => 'mother']);

        return $s;
    }

    public function test_only_superadmin_can_edit_retention(): void
    {
        $super = $this->superadmin();
        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true, 'onboarded_at' => now()]);
        $payload = ['access_log_retention' => '3', 'graduate_retention' => 'minimal', 'graduate_retention_years' => 5];

        $this->actingAs($admin)->get(route('retention.edit'))->assertForbidden();
        $this->actingAs($admin)->post(route('retention.update'), $payload)->assertForbidden();
        $this->assertSame('forever', Setting::get('access_log_retention') ?: 'forever');

        $this->actingAs($super)->get(route('retention.edit'))->assertOk()->assertSee(__('retention.title'));
        $this->actingAs($super)->post(route('retention.update'), $payload)->assertSessionHasNoErrors();
        $this->assertSame('3', Setting::get('access_log_retention'));
        $this->assertSame('minimal', Setting::get('graduate_retention'));
        $this->actingAs($super)->post(route('retention.update'), ['access_log_retention' => '2'] + $payload)->assertSessionHasErrors('access_log_retention');
    }

    public function test_access_logs_kept_forever_by_default_and_pruned_per_setting(): void
    {
        AuditLog::create(['action' => 'student_view', 'created_at' => now()->subYears(4)]);
        AuditLog::create(['action' => 'sensitive_view', 'created_at' => now()->subMonths(6)]);
        $this->artisan('eschool:prune')->assertSuccessful();
        $this->assertSame(2, AuditLog::whereIn('action', ['student_view', 'sensitive_view'])->count());

        Setting::put('access_log_retention', '3');
        $this->artisan('eschool:prune')->assertSuccessful();
        $this->assertSame(0, AuditLog::where('action', 'student_view')->count());
        $this->assertSame(1, AuditLog::where('action', 'sensitive_view')->count());
        $this->assertSame(1, AuditLog::where('action', 'retention_access_logs')->count());
    }

    public function test_minimal_mode_strips_details_but_keeps_name_and_graduation_date(): void
    {
        $s = $this->graduate();
        $date = $s->fresh()->graduated_at->toDateString();
        Setting::put('graduate_retention', 'minimal');
        $this->artisan('eschool:prune')->assertSuccessful();
        $this->artisan('eschool:prune')->assertSuccessful(); // idempotent

        $s->refresh();
        $this->assertSame('Ana', $s->first_name);
        $this->assertSame('Cruz', $s->last_name);
        $this->assertSame('123456789012', $s->lrn);
        $this->assertSame($date, $s->graduated_at->toDateString());
        $this->assertNull($s->address);
        $this->assertNull($s->medical_notes);
        $this->assertSame(0, $s->guardians()->count());
        $this->assertSame(0, Guardian::where('name', 'Parent Cruz')->count());
        $this->assertSame(1, AuditLog::where('action', 'retention_graduates_minimized')->count());
    }

    public function test_delete_mode_removes_graduates_after_n_years(): void
    {
        $old = $this->graduate(['graduated_at' => now()->subYears(4)->toDateString()]);
        $recent = $this->graduate(['first_name' => 'Ben', 'lrn' => '123456789013', 'graduated_at' => now()->subYears(2)->toDateString()]);
        Setting::put('graduate_retention', 'delete');
        Setting::put('graduate_retention_years', '3');
        $this->artisan('eschool:prune')->assertSuccessful();

        $this->assertNull(Student::find($old->id));
        $this->assertNotNull(Student::find($recent->id));
        $this->assertSame(1, AuditLog::where('action', 'retention_graduates_deleted')->count());
    }
}
