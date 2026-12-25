<?php

namespace Tests\Feature;

use App\Models\GradeLevel;
use App\Models\Setting;
use App\Models\Subject;
use App\Models\User;
use App\Services\DatabaseSnapshot;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use PDO;
use RuntimeException;
use Tests\TestCase;

class SchoolUpdateTest extends TestCase
{
    private const FAULT = '2099_01_01_000000_update_test.php';

    private string $dir;

    protected function setUp(): void
    {
        parent::setUp();
        $this->dir = sys_get_temp_dir().'/update-test-'.uniqid();
        File::makeDirectory($this->dir.'/storage/framework/views', 0755, true);
        File::makeDirectory($this->dir.'/storage/logs', 0755, true);
        File::makeDirectory($this->dir.'/migrations', 0755, true);
        touch($this->dir.'/school.sqlite');
        $this->app->useStoragePath($this->dir.'/storage');
        config(['database.connections.sqlite.database' => $this->dir.'/school.sqlite', 'view.compiled' => $this->dir.'/storage/framework/views']);
        DB::purge();
        $this->app->make('migrator')->path($this->dir.'/migrations');
    }

    protected function tearDown(): void
    {
        DB::purge();
        File::deleteDirectory($this->dir);
        parent::tearDown();
    }

    private function pendingMigration(string $up): void
    {
        File::put($this->dir.'/migrations/'.self::FAULT, '<?php use Illuminate\Database\Migrations\Migration; use Illuminate\Support\Facades\DB; use Illuminate\Support\Facades\Schema; return new class extends Migration { public function up(): void { '.$up.' } };');
    }

    private function installedSchool(): void
    {
        $this->artisan('eschool:update')->assertSuccessful();
        User::create(['name' => 'Admin', 'email' => 'admin@x.test', 'password' => 'Secret12345', 'role' => 'admin', 'is_active' => true]);
        Setting::put('school_name', 'Mabuhay Test Academy');
    }

    private function backups(): array
    {
        return File::glob($this->dir.'/storage/app/private/backups/before-update-*.sqlite');
    }

    public function test_clean_install_prepares_the_database_and_starting_lists_without_a_backup(): void
    {
        $this->artisan('eschool:update')->assertSuccessful();
        $this->assertSame(13, GradeLevel::count());
        $this->assertSame([], $this->backups());
        $this->assertFalse($this->app->isDownForMaintenance());
    }

    public function test_index_names_are_short_enough_for_online_schools_on_mysql(): void
    {
        $this->artisan('eschool:update')->assertSuccessful();
        $this->assertSame([], DB::table('sqlite_master')->whereRaw('length(name) > 64')->pluck('name')->all());
    }

    public function test_first_install_that_was_cut_off_starts_over(): void
    {
        Schema::create('migrations', function ($t) {
            $t->id();
            $t->string('migration');
            $t->integer('batch');
        });
        DB::table('migrations')->insert(['migration' => '0001_01_01_000000_create_users_table', 'batch' => 1]);
        Schema::create('users', fn ($t) => $t->id());

        $this->artisan('eschool:update')->assertSuccessful();
        $this->assertTrue(Schema::hasColumn('users', 'email'));
        $this->assertSame(13, GradeLevel::count());
    }

    public function test_update_backs_up_first_and_then_opens_the_school_again(): void
    {
        $this->installedSchool();
        $this->pendingMigration("if (! app()->isDownForMaintenance()) { throw new RuntimeException('open'); } Schema::create('new_things', fn (\$t) => \$t->id());");

        $this->artisan('eschool:update')->expectsOutputToContain('Backup saved')->assertSuccessful();

        $this->assertTrue(Schema::hasTable('new_things'));
        $this->assertFalse($this->app->isDownForMaintenance());
        $this->assertCount(1, $this->backups());
        $old = new PDO('sqlite:'.$this->backups()[0]);
        $this->assertSame('Mabuhay Test Academy', $old->query("select value from settings where key = 'school_name'")->fetchColumn());
        $this->assertSame(0, (int) $old->query("select count(*) from sqlite_master where name = 'new_things'")->fetchColumn());
    }

    public function test_nothing_to_update_makes_no_backup_and_does_not_close_the_school(): void
    {
        $this->installedSchool();
        $this->artisan('eschool:update')->expectsOutputToContain('already up to date')->assertSuccessful();
        $this->assertSame([], $this->backups());
        $this->assertFalse($this->app->isDownForMaintenance());
    }

    public function test_failed_update_puts_every_record_back_and_stays_closed(): void
    {
        $this->installedSchool();
        $this->pendingMigration("Schema::create('half_done', fn (\$t) => \$t->id()); DB::table('settings')->delete(); throw new RuntimeException('deliberate fault');");

        $this->artisan('eschool:update')->expectsOutputToContain('put back exactly as it was')->assertFailed();

        $this->assertFalse(Schema::hasTable('half_done'));
        $this->assertSame('Mabuhay Test Academy', DB::table('settings')->where('key', 'school_name')->value('value'));
        $this->assertTrue($this->app->isDownForMaintenance());
        $this->assertFileDoesNotExist($this->dir.'/storage/app/private/backups/update-state.json');
    }

    public function test_update_that_was_cut_off_is_put_back_before_trying_again(): void
    {
        $this->installedSchool();
        $this->cutOffUpdate();
        $this->artisan('down');
        $this->pendingMigration("if (DB::table('settings')->where('key', 'school_name')->doesntExist()) { throw new RuntimeException('not put back'); }");

        $this->artisan('eschool:update')->expectsOutputToContain('was cut off. The database was put back')->assertSuccessful();

        $this->assertSame('Mabuhay Test Academy', DB::table('settings')->where('key', 'school_name')->value('value'));
        $this->assertFalse($this->app->isDownForMaintenance());
    }

    public function test_restore_option_only_puts_the_database_back(): void
    {
        $this->installedSchool();
        $this->cutOffUpdate(true);
        $this->artisan('down');
        $this->pendingMigration("Schema::create('new_things', fn (\$t) => \$t->id());");

        $this->artisan('eschool:update', ['--restore' => true])->assertSuccessful();

        $this->assertFalse(Schema::hasTable('new_things'));
        $this->assertSame('Mabuhay Test Academy', DB::table('settings')->where('key', 'school_name')->value('value'));
        $this->assertTrue($this->app->isDownForMaintenance());
    }

    public function test_cut_off_update_is_not_put_back_over_newer_work_once_the_school_reopened(): void
    {
        $this->installedSchool();
        $this->cutOffUpdate();
        Setting::put('school_name', 'Entered after reopening');

        $this->artisan('eschool:update')->expectsOutputToContain('left as it is')->assertSuccessful();
        $this->assertSame('Entered after reopening', DB::table('settings')->where('key', 'school_name')->value('value'));
    }

    public function test_held_update_can_still_be_undone(): void
    {
        $this->installedSchool();
        $this->pendingMigration("Schema::create('new_things', fn (\$t) => \$t->id());");
        $this->artisan('eschool:update', ['--hold' => true])->assertSuccessful();
        $this->assertTrue(Schema::hasTable('new_things'));
        $this->assertTrue($this->app->isDownForMaintenance());

        $this->artisan('eschool:update', ['--restore' => true])->assertSuccessful();
        $this->assertFalse(Schema::hasTable('new_things'));
        $this->assertSame('Mabuhay Test Academy', DB::table('settings')->where('key', 'school_name')->value('value'));
    }

    public function test_finished_update_opens_the_school_and_is_never_undone(): void
    {
        $this->installedSchool();
        $this->pendingMigration("Schema::create('new_things', fn (\$t) => \$t->id());");
        $this->artisan('eschool:update', ['--hold' => true])->assertSuccessful();
        $this->artisan('eschool:update', ['--finish' => true])->assertSuccessful();
        $this->assertFalse($this->app->isDownForMaintenance());

        $this->artisan('down');
        $this->artisan('eschool:update', ['--restore' => true])->assertSuccessful();
        $this->assertTrue(Schema::hasTable('new_things'));
    }

    public function test_restore_reports_a_school_that_was_opened_again_and_changes_nothing(): void
    {
        $this->installedSchool();
        $this->cutOffUpdate(true);
        Setting::put('school_name', 'Entered after reopening');

        $this->artisan('eschool:update', ['--restore' => true])->assertExitCode(3);

        $this->assertSame('Entered after reopening', DB::table('settings')->where('key', 'school_name')->value('value'));
        $this->assertFileExists($this->dir.'/storage/app/private/backups/update-state.json');
        $this->artisan('eschool:update', ['--finish' => true])->assertSuccessful();
        $this->assertFileDoesNotExist($this->dir.'/storage/app/private/backups/update-state.json');
    }

    public function test_no_backup_means_no_update(): void
    {
        $this->app->instance(DatabaseSnapshot::class, new class extends DatabaseSnapshot
        {
            public function save(string $target): void
            {
                throw new RuntimeException('disk full');
            }
        });
        $this->installedSchool();
        $this->pendingMigration("Schema::create('new_things', fn (\$t) => \$t->id());");

        $this->artisan('eschool:update')->expectsOutputToContain('nothing was changed')->assertFailed();
        $this->assertFalse(Schema::hasTable('new_things'));
        $this->assertFalse($this->app->isDownForMaintenance());
    }

    public function test_damaged_backup_is_never_restored(): void
    {
        $this->installedSchool();
        File::put($this->dir.'/bad.sqlite', 'not a database');
        try {
            app(DatabaseSnapshot::class)->restore($this->dir.'/bad.sqlite');
            $this->fail('A damaged backup was accepted.');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('damaged', $e->getMessage());
        }
        $this->assertSame('Mabuhay Test Academy', DB::table('settings')->where('key', 'school_name')->value('value'));
    }

    public function test_only_the_newest_five_update_backups_are_kept(): void
    {
        $this->installedSchool();
        foreach (range(1, 7) as $i) {
            File::put($this->dir.'/storage/app/private/backups/before-update-2026010'.$i.'-000000.sqlite', 'x');
        }
        $this->pendingMigration("Schema::create('new_things', fn (\$t) => \$t->id());");
        $this->artisan('eschool:update')->assertSuccessful();
        $this->assertCount(5, $this->backups());
        $this->assertFileDoesNotExist($this->dir.'/storage/app/private/backups/before-update-20260103-000000.sqlite');
    }

    public function test_seeding_again_does_not_bring_back_renamed_or_deleted_lists(): void
    {
        $this->installedSchool();
        GradeLevel::where('name', 'Kindergarten')->update(['name' => 'Kinder']);
        $twelve = GradeLevel::where('name', 'Grade 12')->first();
        Subject::where('grade_level_id', $twelve->id)->forceDelete();
        GradeLevel::where('next_grade_level_id', $twelve->id)->update(['next_grade_level_id' => null]);
        $twelve->delete();
        $before = [GradeLevel::orderBy('id')->get(['id', 'name', 'next_grade_level_id'])->toArray(), Subject::count()];

        $this->artisan('eschool:update')->assertSuccessful();
        $this->seed(DatabaseSeeder::class);

        $this->assertSame($before, [GradeLevel::orderBy('id')->get(['id', 'name', 'next_grade_level_id'])->toArray(), Subject::count()]);
    }

    private function cutOffDuringMigrations(): void
    {
        $this->installedSchool();
        $this->cutOffUpdate();
        $state = $this->dir.'/storage/app/private/backups/update-state.json';
        File::put($state, json_encode(json_decode(File::get($state), true) + ['target' => ['2099_01_01_000000_never_ran']]));
    }

    public function test_school_cut_off_during_the_database_step_cannot_be_opened_by_hand(): void
    {
        $this->cutOffDuringMigrations();
        $this->artisan('down')->assertSuccessful();

        $this->artisan('up')->expectsOutputToContain('Run the SmartSchool installer again')->assertFailed();
        $this->assertTrue($this->app->isDownForMaintenance());

        $this->artisan('eschool:update', ['--restore' => true])->assertSuccessful();
        $this->assertFalse($this->app->isDownForMaintenance());
        $this->assertSame('Mabuhay Test Academy', DB::table('settings')->where('key', 'school_name')->value('value'));
        $this->artisan('up')->assertSuccessful();
    }

    public function test_half_updated_school_that_is_open_is_copied_first_and_then_put_back(): void
    {
        $this->cutOffDuringMigrations();
        Setting::put('school_name', 'Entered while half updated');

        $this->artisan('eschool:update', ['--restore' => true])->assertSuccessful();

        $this->assertSame('Mabuhay Test Academy', DB::table('settings')->where('key', 'school_name')->value('value'));
        $this->assertFalse(Schema::hasTable('half_done'));
        $copies = File::glob($this->dir.'/storage/app/private/backups/after-cut-off-*.sqlite');
        $this->assertCount(1, $copies);
        $copy = new PDO('sqlite:'.$copies[0]);
        $this->assertStringContainsString('Entered while half updated', $copy->query("select value from settings where key = 'school_name'")->fetchColumn());
        $this->assertFalse($this->app->isDownForMaintenance());
    }

    private function openedAgainWithNewRecordThenClosed(): void
    {
        $this->installedSchool();
        $this->cutOffUpdate();
        $this->artisan('down')->assertSuccessful();
        $this->artisan('up')->assertSuccessful();
        Setting::put('school_name', 'Entered after reopening');
        $this->artisan('down')->assertSuccessful();
    }

    private function schoolName(): string
    {
        return DB::table('settings')->where('key', 'school_name')->value('value');
    }

    public function test_records_entered_after_reopening_survive_closing_and_updating_again(): void
    {
        $this->openedAgainWithNewRecordThenClosed();
        $this->pendingMigration('Schema::create("newer", fn ($t) => $t->id());');

        $this->artisan('eschool:update')->assertSuccessful();

        $this->assertSame('Entered after reopening', $this->schoolName());
        $this->assertTrue(Schema::hasTable('newer'));
        $this->assertTrue($this->app->isDownForMaintenance());
        $this->artisan('up')->assertSuccessful();
    }

    public function test_restore_keeps_the_new_database_of_a_school_that_was_opened_and_closed_again(): void
    {
        $this->openedAgainWithNewRecordThenClosed();

        $this->artisan('eschool:update', ['--restore' => true])->assertExitCode(3);

        $this->assertSame('Entered after reopening', $this->schoolName());
    }

    public function test_restore_without_a_state_file_tells_whether_the_database_belongs_to_the_new_version(): void
    {
        $this->installedSchool();
        $names = DB::table('migrations')->orderBy('id')->pluck('migration');
        $list = $this->dir.'/migrations.txt';

        File::put($list, $names->map(fn ($name) => $name.'.php')->implode("\n")."\n");
        $this->artisan('eschool:update', ['--restore' => true, '--known' => $list])->assertSuccessful();

        File::put($list, $names->slice(0, -1)->map(fn ($name) => $name.'.php')->implode("\n")."\n");
        $this->artisan('eschool:update', ['--restore' => true, '--known' => $list])->assertExitCode(3);

        $this->pendingMigration('');
        File::put($list, $names->map(fn ($name) => $name.'.php')->implode("\n")."\n");
        $this->artisan('eschool:update', ['--restore' => true, '--known' => $list])->assertSuccessful();
    }

    public function test_damaged_update_notes_keep_a_half_updated_school_closed(): void
    {
        $this->installedSchool();
        $state = $this->dir.'/storage/app/private/backups/update-state.json';
        File::put($state, '');
        File::put(dirname($state).'/before-update-20261225-080000.sqlite', 'backup');
        $this->pendingMigration('');

        $this->artisan('eschool:update')->expectsOutputToContain('Your backups are safe here')->assertFailed();
        $this->assertTrue($this->app->isDownForMaintenance());
        $this->assertSame('Mabuhay Test Academy', $this->schoolName());
        $this->artisan('up')->assertFailed();

        File::delete($state);
        $this->artisan('eschool:update')->assertSuccessful();
        $this->artisan('up')->assertSuccessful();
    }

    public function test_damaged_update_notes_without_a_backup_do_not_lock_a_healthy_school(): void
    {
        $this->installedSchool();
        $state = $this->dir.'/storage/app/private/backups/update-state.json';
        File::put($state, '');
        $this->pendingMigration('');

        $this->artisan('up')->assertSuccessful();
        File::put($state, '');
        $this->artisan('eschool:update')->assertSuccessful();
        $this->assertFalse($this->app->isDownForMaintenance());
        $this->assertFileDoesNotExist($state);
        $this->assertSame('Mabuhay Test Academy', $this->schoolName());
    }

    public function test_every_put_back_saves_a_copy_first(): void
    {
        $this->installedSchool();
        $this->cutOffUpdate();
        $this->artisan('down')->assertSuccessful();

        $this->artisan('eschool:update', ['--restore' => true])->assertSuccessful();

        $this->assertSame('Mabuhay Test Academy', $this->schoolName());
        $this->assertCount(1, File::glob($this->dir.'/storage/app/private/backups/after-cut-off-*.sqlite'));
    }

    private function cutOffUpdate(bool $wasDown = false): void
    {
        $backup = $this->dir.'/storage/app/private/backups/before-update-20260101-000000.sqlite';
        app(DatabaseSnapshot::class)->save($backup);
        File::put($this->dir.'/storage/app/private/backups/update-state.json', json_encode(['was_down' => $wasDown, 'backup' => basename($backup)]));
        Schema::create('half_done', fn ($t) => $t->id());
        DB::table('settings')->delete();
    }
}
