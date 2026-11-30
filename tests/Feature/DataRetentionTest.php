<?php

namespace Tests\Feature;

use App\Console\Commands\BackupDatabase;
use App\Models\AuditLog;
use App\Models\Payment;
use App\Models\Setting;
use App\Models\Subject;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class DataRetentionTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        Setting::put('setup_completed_at', now()->toDateTimeString());

        return User::factory()->create(['role' => 'admin', 'is_active' => true, 'onboarded_at' => now()]);
    }

    public function test_settings_page_saves_retention_rules(): void
    {
        $a = $this->admin();
        $this->actingAs($a)->get(route('data-settings.edit'))->assertOk()->assertSee('Restore points');
        $this->actingAs($a)->post(route('data-settings.update'), ['audit_level' => 'critical', 'audit_retention_days' => 365, 'backup_keep_days' => 30, 'message_retention_days' => 180])->assertSessionHasNoErrors();
        $this->assertSame('30', Setting::get('backup_keep_days'));
    }

    public function test_backups_are_kept_one_year_by_default(): void
    {
        $this->assertSame('365', Setting::DEFAULTS['backup_keep_days']);
        Setting::where('key', 'backup_keep_days')->delete();
        Setting::flush();
        $this->assertSame('365', Setting::get('backup_keep_days'));
    }

    public function test_critical_level_skips_routine_changes_but_keeps_security_events(): void
    {
        Setting::put('audit_level', 'critical');
        $before = AuditLog::count();
        Subject::query()->first()?->touch();
        AuditLog::record('login', null, [], [], 'Signed in');
        $this->assertSame($before + 1, AuditLog::count());
        $this->assertTrue(AuditLog::shouldRecord('updated', new Payment));
        $this->assertFalse(AuditLog::shouldRecord('updated', new Subject));
    }

    public function test_prune_removes_old_routine_rows_only(): void
    {
        AuditLog::create(['action' => 'updated', 'created_at' => now()->subYears(3)]);
        AuditLog::create(['action' => 'login', 'created_at' => now()->subYears(3)]);
        $this->artisan('school:prune')->assertSuccessful();
        $this->assertSame(0, AuditLog::where('action', 'updated')->where('created_at', '<', now()->subYear())->count());
        $this->assertSame(1, AuditLog::where('action', 'login')->count());
    }

    public function test_backup_writes_a_fingerprint_that_detects_damage(): void
    {
        Storage::fake('local');
        $file = 'backups/backup-20261130-010000.sql.gz';
        Storage::disk('local')->put($file, gzencode('-- dump'));
        Storage::disk('local')->put($file.'.sha256', hash_file('sha256', Storage::disk('local')->path($file)));
        $this->assertTrue(BackupDatabase::verify($file));
        Storage::disk('local')->append($file, 'x');
        $this->assertFalse(BackupDatabase::verify($file));
    }
}
