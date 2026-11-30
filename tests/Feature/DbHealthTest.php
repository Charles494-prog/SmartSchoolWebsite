<?php

namespace Tests\Feature;

use App\Models\ArchiveRun;
use App\Models\AuditLog;
use App\Models\DbHealth;
use App\Models\SchoolYear;
use App\Models\User;
use App\Services\DbHealthService;
use App\Support\School;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class DbHealthTest extends TestCase
{
    use RefreshDatabase;

    private function admin(string $role = 'admin'): User
    {
        return User::create(['name' => 'Admin', 'email' => $role.'@x.test', 'password' => 'Secret12345', 'role' => $role, 'is_active' => true]);
    }

    private function oldYear(): SchoolYear
    {
        SchoolYear::create(['name' => '2026-2027', 'starts_on' => '2026-06-01', 'ends_on' => '2027-03-31', 'is_current' => true]);

        return SchoolYear::create(['name' => '2024-2025', 'starts_on' => '2024-06-01', 'ends_on' => '2025-03-31', 'is_current' => false]);
    }

    private function seedRows(): void
    {
        $sid = DB::table('students')->insertGetId(['first_name' => 'Ana', 'last_name' => 'Cruz', 'sex' => 'F', 'birthdate' => '2015-01-01', 'qr_token' => 'tok-1', 'created_at' => now(), 'updated_at' => now()]
            + (Schema::hasColumn('students', 'student_no') ? ['student_no' => 'S-1'] : []));
        DB::table('attendance_records')->insert([
            ['student_id' => $sid, 'date' => '2024-06-01', 'status' => 'present'],
            ['student_id' => $sid, 'date' => '2025-03-31', 'status' => 'absent'],
            ['student_id' => $sid, 'date' => '2026-07-01', 'status' => 'present'],
        ]);
        DB::table('audit_logs')->insert(['action' => 'login', 'created_at' => '2024-09-01 10:00:00']);
    }

    public function test_command_records_snapshot_and_is_scheduled(): void
    {
        $this->artisan('eschool:db-health')->assertSuccessful();

        $row = DbHealth::where('table_name', 'users')->first();
        $this->assertNotNull($row);
        $this->assertSame(0, $row->row_count);
        $this->assertStringContainsString('eschool:db-health', implode("\n", array_map(fn ($e) => $e->command, app(Schedule::class)->events())));
    }

    public function test_flags_unindexed_foreign_keys(): void
    {
        Schema::create('zz_probe', function ($t) {
            $t->id();
            $t->foreignId('user_id');
            $t->foreign('user_id')->references('id')->on('users');
        });
        $this->assertContains('user_id', app(DbHealthService::class)->missingIndexes('zz_probe'));
        $this->assertNotContains('date', app(DbHealthService::class)->missingIndexes('attendance_records'));
    }

    public function test_new_composite_indexes_exist(): void
    {
        $this->assertTrue(Schema::hasIndex('audit_logs', ['action', 'created_at']));
        $this->assertTrue(Schema::hasIndex('attendance_records', ['student_id', 'date']));
    }

    public function test_tier_and_page_size(): void
    {
        $this->assertSame('small', School::tier());
        $this->assertSame(25, School::perPage());
    }

    public function test_archive_and_restore_round_trip(): void
    {
        $this->seedRows();
        $year = $this->oldYear();
        $svc = app(DbHealthService::class);

        $this->assertSame(3, $svc->countFor($year));
        $run = $svc->archive($year);

        $this->assertSame(['attendance_records' => 2, 'audit_logs' => 1], $run->counts);
        $this->assertSame(1, DB::table('attendance_records')->count());
        $this->assertSame(2, DB::table('attendance_records_archive')->count());
        $this->assertTrue($svc->archivableYears()->isEmpty());

        $svc->restore($run->fresh());
        $this->assertSame(3, DB::table('attendance_records')->count());
        $this->assertSame(0, DB::table('attendance_records_archive')->count());
        $this->assertSame(1, DB::table('audit_logs')->where('action', 'login')->count());
        $this->assertNotNull($run->fresh()->restored_at);
    }

    public function test_current_year_cannot_be_archived(): void
    {
        $this->oldYear();
        $this->artisan('eschool:archive', ['year' => '2026-2027', '--force' => true])->assertFailed();
    }

    public function test_admin_page_requires_typed_confirmation_and_is_admin_only(): void
    {
        $this->seedRows();
        $year = $this->oldYear();
        $admin = $this->admin();

        $this->actingAs($this->admin('teacher'))->get(route('db-health.index'))->assertForbidden();

        $this->actingAs($admin)->post(route('db-health.check'))->assertRedirect();
        $this->get(route('db-health.index'))->assertOk()->assertSee('2024-2025')->assertSee('attendance_records');

        $this->post(route('db-health.archive', $year), ['confirm' => 'wrong'])->assertSessionHasErrors('confirm');
        $this->assertSame(0, ArchiveRun::count());

        $this->post(route('db-health.archive', $year), ['confirm' => '2024-2025'])->assertSessionHas('ok');
        $run = ArchiveRun::firstOrFail();
        $this->assertSame(1, AuditLog::where('action', 'archive')->count());

        $this->post(route('db-health.restore', $run))->assertSessionHas('ok');
        $this->assertSame(3, DB::table('attendance_records')->count());
    }
}
