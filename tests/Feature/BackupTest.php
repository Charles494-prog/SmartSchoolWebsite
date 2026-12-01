<?php

namespace Tests\Feature;

use App\Console\Commands\BackupDatabase;
use App\Models\AuditLog;
use App\Models\Backup;
use App\Models\Setting;
use App\Models\User;
use App\Models\VisitorPass;
use App\Support\Heartbeat;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;
use ZipArchive;

class BackupTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        return User::create(['name' => 'Admin', 'email' => 'admin@x.test', 'password' => 'Secret12345', 'role' => 'admin', 'is_active' => true]);
    }

    public function test_backup_creates_encrypted_zip_with_record_and_rotates(): void
    {
        Storage::fake('local');
        Storage::fake('public');
        Storage::disk('local')->put('photos/a.jpg', 'img');
        Setting::put('backup_keep_days', '2');

        foreach (range(1, 3) as $i) {
            $this->travel(1)->seconds();
            $this->artisan('eschool:backup', ['--no-uploads' => $i < 3])->assertSuccessful();
        }

        $this->assertSame(2, Backup::where('status', 'ok')->count());
        $b = Backup::latest('id')->first();
        $this->assertTrue($b->intact());
        $this->assertSame(64, strlen($b->checksum));
        $this->assertSame(filesize(Storage::disk('local')->path($b->path())), $b->size);
        $this->assertCount(2, collect(Storage::disk('local')->files('backups'))->filter(fn ($f) => str_ends_with($f, '.zip')));

        $zip = new ZipArchive;
        $zip->open(Storage::disk('local')->path($b->path()));
        $this->assertNotFalse($zip->locateName('database.sql'));
        $this->assertNotFalse($zip->locateName('uploads/local/photos/a.jpg'));
        $this->assertFalse($zip->getFromName('uploads/local/photos/a.jpg'), 'entries are encrypted');
        $zip->setPassword(BackupDatabase::password());
        $this->assertSame('img', $zip->getFromName('uploads/local/photos/a.jpg'));
        $this->assertSame(ZipArchive::EM_AES_256, $zip->statName('database.sql')['encryption_method']);
        $zip->close();
    }

    public function test_old_command_names_still_work(): void
    {
        Storage::fake('local');
        Storage::fake('public');
        $this->artisan('school:backup', ['--no-uploads' => true])->expectsOutputToContain('Backup saved')->assertSuccessful();
        $this->artisan('school:prune')->assertSuccessful();
    }

    public function test_admin_screen_run_download_delete(): void
    {
        Storage::fake('local');
        Storage::fake('public');
        $admin = $this->admin();
        $this->actingAs($admin)->get(route('backups.index'))->assertOk()->assertSee('No backups yet');
        $this->actingAs($admin)->post(route('backups.run'))->assertRedirect()->assertSessionHas('ok');
        $b = Backup::firstOrFail();
        $this->actingAs($admin)->get(route('backups.index'))->assertOk()->assertSee('Intact')->assertSee('data-confirm=', false);
        $this->actingAs($admin)->get(route('backups.download', $b))->assertOk();
        $this->assertTrue(AuditLog::where('action', 'download')->where('auditable_type', 'Backup')->exists());
        $this->actingAs($admin)->delete(route('backups.destroy', $b))->assertRedirect();
        $this->assertSame(0, Backup::count());
        $this->assertFalse(Storage::disk('local')->exists($b->path()));
    }

    public function test_non_admin_cannot_see_or_download_backups(): void
    {
        Storage::fake('local');
        Storage::fake('public');
        $this->artisan('eschool:backup', ['--no-uploads' => true]);
        $b = Backup::firstOrFail();
        $teacher = User::create(['name' => 'T', 'email' => 't@x.test', 'password' => 'Secret12345', 'role' => 'teacher', 'is_active' => true]);
        $this->actingAs($teacher)->get(route('backups.index'))->assertForbidden();
        $this->actingAs($teacher)->get(route('backups.download', $b))->assertForbidden();
        $this->actingAs($teacher)->delete(route('backups.destroy', $b))->assertForbidden();
    }

    public function test_prune_removes_read_notifications_and_expired_passes(): void
    {
        $u = $this->admin();
        foreach ([[now()->subDays(100), true], [now()->subDays(100), false], [now()->subDays(5), true]] as [$at, $read]) {
            DB::table('notifications')->insert(['id' => (string) Str::uuid(), 'type' => 'x', 'notifiable_type' => User::class, 'notifiable_id' => $u->id, 'data' => '{}', 'read_at' => $read ? $at : null, 'created_at' => $at, 'updated_at' => $at]);
        }
        $this->artisan('eschool:prune')->assertSuccessful();
        $this->assertSame(2, DB::table('notifications')->count());
        $this->assertSame(0, VisitorPass::count());
    }

    public function test_health_reports_backup_age_and_heartbeats(): void
    {
        $this->getJson('/health')->assertOk()->assertJsonPath('info.backup_age_hours', null)
            ->assertJsonFragment(['warnings' => ['backup_stale', 'scheduler_stale', 'queue_stale']]);

        Storage::fake('local');
        Storage::fake('public');
        $this->artisan('eschool:backup', ['--no-uploads' => true]);
        Heartbeat::scheduler(); // sync queue in tests runs the queued beat at once
        $this->getJson('/health')->assertOk()->assertJsonPath('status', 'ok')->assertJsonPath('info.backup_age_hours', 0)
            ->assertJsonPath('warnings', []);
    }
}
