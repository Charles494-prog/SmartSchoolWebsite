<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Guardian;
use App\Models\Setting;
use App\Models\Student;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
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

    private function billed(Student $s): int
    {
        $sy = DB::table('school_years')->insertGetId(['name' => '2020-2021', 'starts_on' => '2020-06-01', 'ends_on' => '2021-03-31']);
        $gl = DB::table('grade_levels')->insertGetId(['name' => 'Grade 12', 'department' => 'shs']);
        $en = DB::table('enrollments')->insertGetId(['student_id' => $s->id, 'school_year_id' => $sy, 'grade_level_id' => $gl, 'enrolled_on' => '2020-06-01']);
        $acct = DB::table('student_accounts')->insertGetId(['enrollment_id' => $en, 'gross_amount' => 1000, 'net_amount' => 1000]);

        return DB::table('payments')->insertGetId(['student_account_id' => $acct, 'or_number' => 'OR-1', 'amount' => 500, 'paid_on' => '2020-07-01']);
    }

    public function test_delete_mode_never_deletes_payment_records_and_minimizes_billed_graduates(): void
    {
        $billed = $this->graduate(['graduated_at' => now()->subYears(6)->toDateString()]);
        $payment = $this->billed($billed);
        $plain = $this->graduate(['first_name' => 'Ben', 'lrn' => '123456789013', 'graduated_at' => now()->subYears(6)->toDateString()]);
        Setting::put('graduate_retention', 'delete');
        Setting::put('graduate_retention_years', '5');
        $this->artisan('eschool:prune')->assertSuccessful();

        $this->assertNull(Student::find($plain->id));
        $kept = Student::find($billed->id);
        $this->assertNotNull($kept);
        $this->assertNotNull($kept->minimized_at);
        $this->assertNull($kept->address);
        $this->assertTrue(DB::table('payments')->where('id', $payment)->where('or_number', 'OR-1')->exists());
        $this->assertSame(1, DB::table('student_accounts')->count());
    }

    public function test_minimal_mode_clears_application_documents_measurements_ids_and_parent_login(): void
    {
        Storage::fake('local');
        $s = $this->graduate();
        $parent = User::factory()->create(['role' => 'parent']);
        Guardian::where('name', 'Parent Cruz')->update(['user_id' => $parent->id]);
        $sy = DB::table('school_years')->insertGetId(['name' => '2020-2021', 'starts_on' => '2020-06-01', 'ends_on' => '2021-03-31']);
        $gl = DB::table('grade_levels')->insertGetId(['name' => 'Grade 12', 'department' => 'shs']);
        $app = DB::table('applications')->insertGetId(['reference_no' => 'APP-1', 'school_year_id' => $sy, 'grade_level_id' => $gl, 'first_name' => 'Ana', 'last_name' => 'Cruz',
            'sex' => 'F', 'birthdate' => '2008-01-01', 'address' => 'Manila', 'guardian_name' => 'Parent Cruz', 'guardian_relationship' => 'mother', 'guardian_phone' => '0918',
            'guardian_email' => 'p@example.com', 'consent_at' => now(), 'student_id' => $s->id]);
        Storage::disk('local')->put('applications/birth.pdf', 'x');
        DB::table('application_documents')->insert(['application_id' => $app, 'type' => 'birth_certificate', 'path' => 'applications/birth.pdf', 'original_name' => 'birth.pdf']);
        DB::table('learner_measurements')->insert(['student_id' => $s->id, 'school_year_id' => $sy, 'checkpoint' => 'baseline', 'measured_on' => '2020-07-01', 'weight_kg' => 40, 'height_cm' => 150]);
        $other = DB::table('identifier_types')->insertGetId(['key' => 'philsys', 'label' => 'PhilSys']);
        DB::table('person_identifiers')->insert(['identifier_type_id' => $other, 'person_type' => Student::class, 'person_id' => $s->id, 'value' => '1234']);
        $lrnRows = DB::table('person_identifiers')->where('person_id', $s->id)->where('identifier_type_id', '!=', $other)->count();

        Setting::put('graduate_retention', 'minimal');
        $this->artisan('eschool:prune')->assertSuccessful();

        $this->assertSame(0, DB::table('applications')->where('student_id', $s->id)->count());
        $this->assertSame(0, DB::table('application_documents')->count());
        Storage::disk('local')->assertMissing('applications/birth.pdf');
        $this->assertSame(0, DB::table('learner_measurements')->count());
        $this->assertSame(0, DB::table('person_identifiers')->where('identifier_type_id', $other)->count());
        $this->assertSame($lrnRows, DB::table('person_identifiers')->where('person_id', $s->id)->count());
        $this->assertNull(User::find($parent->id));
    }
}
