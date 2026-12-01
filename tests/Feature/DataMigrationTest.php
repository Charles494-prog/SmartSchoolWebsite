<?php

namespace Tests\Feature;

use App\Models\DataExport;
use App\Models\SchoolYear;
use App\Models\User;
use App\Services\DataMigration;
use App\Services\MigrationError;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

class DataMigrationTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        return User::create(['name' => 'Admin', 'email' => 'admin@x.test', 'password' => 'Secret12345', 'role' => 'admin', 'is_active' => true]);
    }

    private function exportAs(User $u, array $extra = [])
    {
        return $this->actingAs($u)->post(route('data-migrate.export'), $extra + ['password' => 'Secret12345', 'scopes' => ['accounts', 'configuration'], 'dpa' => '1']);
    }

    private function file(): string
    {
        $e = DataExport::latest('id')->first();

        return Storage::disk('local')->get($e->path());
    }

    public function test_export_excludes_hashes_and_secrets_by_default(): void
    {
        Storage::fake('local');
        $this->exportAs($this->admin())->assertSessionHasNoErrors();
        $sql = $this->file();
        $this->assertStringContainsString('admin@x.test', $sql);
        $this->assertStringNotContainsString('`password`', $sql);
        $this->assertStringNotContainsString('remember_token', $sql);
        $this->assertStringNotContainsString('$2y$', $sql);
    }

    public function test_export_requires_password_reauth_and_admin(): void
    {
        Storage::fake('local');
        $admin = $this->admin();
        $this->exportAs($admin, ['password' => 'wrong-pass'])->assertSessionHasErrors('password');
        $this->assertSame(0, DataExport::count());
        $teacher = User::create(['name' => 'T', 'email' => 't@x.test', 'password' => 'Secret12345', 'role' => 'teacher', 'is_active' => true]);
        $this->exportAs($teacher)->assertForbidden();
    }

    public function test_download_link_is_signed_and_expires(): void
    {
        Storage::fake('local');
        $admin = $this->admin();
        $this->exportAs($admin);
        $e = DataExport::latest('id')->first();
        $url = URL::temporarySignedRoute('data-migrate.download', $e->expires_at, $e);
        $this->actingAs($admin)->get($url)->assertOk();
        $this->actingAs($admin)->get(route('data-migrate.download', $e))->assertForbidden();
        $this->travel(25)->hours();
        $this->actingAs($admin)->get($url)->assertForbidden();
    }

    public function test_encrypted_export_roundtrips_with_passphrase(): void
    {
        Storage::fake('local');
        $this->exportAs($this->admin(), ['passphrase' => 'long passphrase', 'passphrase_confirmation' => 'long passphrase']);
        $content = $this->file();
        $this->assertTrue(DataMigration::isEncrypted($content));
        $parsed = app(DataMigration::class)->load($content, 'long passphrase');
        $this->assertCount(1, $parsed['rows']['users']);
        $this->expectException(MigrationError::class);
        app(DataMigration::class)->load($content, 'wrong one!!');
    }

    private function header(): string
    {
        return '-- @meta '.json_encode(['schema_version' => 1, 'migration' => DataMigration::latestMigration()])."\n";
    }

    public function test_non_insert_statements_are_rejected(): void
    {
        $this->expectException(MigrationError::class);
        app(DataMigration::class)->parse($this->header()."DROP TABLE users;\n");
    }

    public function test_unknown_table_and_column_rejected(): void
    {
        $m = app(DataMigration::class);
        foreach (['INSERT INTO `audit_logs` (`id`) VALUES (1);', "INSERT INTO `users` (`id`, `remember_token`) VALUES (1, 'x');", 'INSERT INTO `users` (`id`) VALUES ((SELECT 1));'] as $bad) {
            try {
                $m->parse($this->header().$bad);
                $this->fail('accepted: '.$bad);
            } catch (MigrationError) {
                $this->assertTrue(true);
            }
        }
    }

    public function test_version_check(): void
    {
        $this->expectException(MigrationError::class);
        app(DataMigration::class)->parse('-- @meta {"schema_version":99}'."\nINSERT INTO `users` (`id`) VALUES (1);");
    }

    public function test_dry_run_changes_nothing_then_apply_remaps_ids(): void
    {
        Storage::fake('local');
        $admin = $this->admin();
        SchoolYear::create(['name' => '2020-2021', 'starts_on' => '2020-06-01', 'ends_on' => '2021-03-31']);
        $sql = $this->header()
            ."INSERT INTO `school_years` (`id`, `name`, `starts_on`, `ends_on`) VALUES (500, '2030-2031', '2030-06-01', '2031-03-31'), (501, '2020-2021', '2020-06-01', '2021-03-31');\n"
            ."INSERT INTO `users` (`id`, `name`, `email`, `role`, `is_active`) VALUES (900, 'New O''Brien', 'new@x.test', 'teacher', 1);\n";
        $before = [DB::table('school_years')->count(), DB::table('users')->count()];
        $this->actingAs($admin)->post(route('data-migrate.preview'), ['file' => UploadedFile::fake()->createWithContent('d.sql', $sql), 'conflict' => 'skip'])->assertSessionHasNoErrors();
        $this->assertSame($before, [DB::table('school_years')->count(), DB::table('users')->count()]);
        $preview = session('migrate_preview');
        $this->assertSame(1, $preview['report']['school_years']['new']);
        $this->assertSame(1, $preview['report']['school_years']['conflicts']);

        $this->actingAs($admin)->post(route('data-migrate.apply'), ['token' => $preview['token'], 'conflict' => 'skip'])->assertSessionHasNoErrors();
        $this->assertSame(2, DB::table('school_years')->count());
        $u = User::where('email', 'new@x.test')->first();
        $this->assertNotSame(900, $u->id);
        $this->assertSame("New O'Brien", $u->name);
        $this->assertTrue((bool) $u->must_change_password);
        $this->assertDatabaseHas('audit_logs', ['action' => 'import']);
    }

    public function test_failed_import_rolls_back(): void
    {
        Storage::fake('local');
        $admin = $this->admin();
        // second row has NULL for a NOT NULL column so the insert fails after the first succeeded
        $sql = $this->header()."INSERT INTO `school_years` (`id`, `name`, `starts_on`, `ends_on`) VALUES (1, 'A', '2030-06-01', '2031-03-31'), (2, NULL, NULL, NULL);\n";
        $this->actingAs($admin)->post(route('data-migrate.preview'), ['file' => UploadedFile::fake()->createWithContent('d.sql', $sql), 'conflict' => 'skip']);
        $token = session('migrate_preview')['token'];
        $this->actingAs($admin)->post(route('data-migrate.apply'), ['token' => $token, 'conflict' => 'skip'])->assertSessionHasErrors('file');
        $this->assertSame(0, DB::table('school_years')->count());
        $this->assertDatabaseHas('audit_logs', ['action' => 'import_failed']);
    }

    public function test_page_renders_for_admin(): void
    {
        $this->withoutVite();
        $this->actingAs($this->admin())->get(route('data-migrate.index'))->assertOk()->assertSee('RA 10173');
    }
}
