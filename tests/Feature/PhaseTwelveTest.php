<?php

namespace Tests\Feature;

use App\Models\Assignment;
use App\Models\AttendanceRecord;
use App\Models\ClassSubject;
use App\Models\Enrollment;
use App\Models\GradeLevel;
use App\Models\SchoolAsset;
use App\Models\SchoolYear;
use App\Models\Section;
use App\Models\Setting;
use App\Models\Student;
use App\Models\Subject;
use App\Models\User;
use App\Notifications\GeneralNotice;
use App\Services\EarlyWarning;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class PhaseTwelveTest extends TestCase
{
    use RefreshDatabase;

    private function user(string $role = 'admin'): User
    {
        return User::create(['name' => ucfirst($role), 'email' => $role.uniqid().'@x.test', 'password' => 'Secret12345', 'role' => $role, 'is_active' => true]);
    }

    private function asset(string $tag = 'ICT-001'): SchoolAsset
    {
        return SchoolAsset::create(['tag' => $tag, 'name' => 'Projector '.$tag, 'category' => 'ICT', 'condition' => 'good']);
    }

    private function section(?User $adviser = null): Section
    {
        $sy = SchoolYear::create(['name' => '2026-2027', 'starts_on' => now()->subMonths(3), 'ends_on' => now()->addMonths(6), 'is_current' => true]);
        $gl = GradeLevel::create(['name' => 'Grade 7', 'department' => 'jhs']);

        return Section::create(['name' => 'Rizal', 'grade_level_id' => $gl->id, 'school_year_id' => $sy->id, 'adviser_id' => $adviser?->id]);
    }

    private function enroll(Section $s, string $no = '1'): Student
    {
        $st = Student::create(['student_no' => 'S'.$no, 'first_name' => 'Ana', 'last_name' => 'Cruz'.$no, 'sex' => 'F', 'birthdate' => '2013-01-01']);
        Enrollment::create(['student_id' => $st->id, 'school_year_id' => $s->school_year_id, 'grade_level_id' => $s->grade_level_id, 'section_id' => $s->id, 'status' => 'enrolled', 'enrolled_on' => now()->subMonths(3)]);

        return $st;
    }

    public function test_crud_delete_goes_to_trash_with_undo(): void
    {
        Setting::put('modules', json_encode(['assets']));
        $admin = $this->user();
        $a = $this->asset();
        $this->actingAs($admin)->delete(route('crud.destroy', ['school-assets', $a->id]))
            ->assertRedirect()->assertSessionHas('undo', ['type' => 'school-assets', 'ids' => [$a->id]]);
        $this->assertSame(0, SchoolAsset::count());
        $this->assertSoftDeleted($a);
        $this->actingAs($admin)->get(route('crud.index', 'school-assets'))->assertSee('Undo');

        $this->actingAs($admin)->post(route('trash.undo'), ['type' => 'school-assets', 'ids' => [$a->id]])->assertRedirect();
        $this->assertNotSoftDeleted($a);
    }

    public function test_trash_page_restore_and_permanent_delete(): void
    {
        Setting::put('modules', json_encode(['assets']));
        $admin = $this->user();
        $a = $this->asset();
        $b = $this->asset('ICT-002');
        $this->actingAs($admin)->post(route('crud.bulk-destroy', 'school-assets'), ['ids' => [$a->id, $b->id]])->assertRedirect();
        $this->actingAs($admin)->get(route('trash.index'))->assertOk()->assertSee('Projector ICT-001')->assertSee('Delete for good');

        $this->actingAs($admin)->post(route('trash.restore', ['school-assets', $a->id]))->assertRedirect();
        $this->assertNotSoftDeleted($a);
        $this->actingAs($admin)->delete(route('trash.destroy', ['school-assets', $b->id]))->assertRedirect();
        $this->assertDatabaseMissing('school_assets', ['id' => $b->id]);
    }

    public function test_trash_is_restricted_by_role(): void
    {
        Setting::put('modules', json_encode(['assets']));
        $a = $this->asset();
        $a->delete();
        $this->actingAs($this->user('teacher'))->get(route('trash.index'))->assertForbidden();
        $this->actingAs($this->user('registrar'))->post(route('trash.restore', ['school-assets', $a->id]))->assertForbidden();
        // Someone else's delete cannot be undone by a user without trash access.
        $this->actingAs($this->user('teacher'))->post(route('trash.undo'), ['type' => 'school-assets', 'ids' => [$a->id]])->assertNotFound();
        $this->assertSoftDeleted($a);
    }

    public function test_in_use_subject_is_not_trashed(): void
    {
        $admin = $this->user();
        $s = $this->section();
        $sub = Subject::create(['code' => 'MATH7', 'name' => 'Math', 'grade_level_id' => $s->grade_level_id]);
        ClassSubject::create(['section_id' => $s->id, 'subject_id' => $sub->id]);
        $this->actingAs($admin)->delete(route('crud.destroy', ['subjects', $sub->id]))->assertSessionHas('error');
        $this->assertNotSoftDeleted($sub);
    }

    public function test_purge_removes_old_trash_only(): void
    {
        $old = $this->asset();
        $new = $this->asset('ICT-002');
        $old->delete();
        $new->delete();
        SchoolAsset::withTrashed()->whereKey($old->id)->update(['deleted_at' => now()->subDays(31)]);
        $this->artisan('eschool:trash-purge')->assertSuccessful();
        $this->assertDatabaseMissing('school_assets', ['id' => $old->id]);
        $this->assertSoftDeleted($new);
    }

    public function test_early_warning_flags_and_digest(): void
    {
        Notification::fake();
        $adviser = $this->user('teacher');
        $guidance = $this->user('guidance');
        $s = $this->section($adviser);
        $flagged = $this->enroll($s, '1');
        $this->enroll($s, '2');
        foreach ([1, 2, 3] as $d) {
            AttendanceRecord::create(['student_id' => $flagged->id, 'section_id' => $s->id, 'date' => now()->subDays($d)->toDateString(), 'status' => 'absent']);
        }
        $cs = ClassSubject::create(['section_id' => $s->id, 'subject_id' => Subject::create(['code' => 'SCI7', 'name' => 'Science'])->id, 'teacher_id' => $adviser->id]);
        foreach ([1, 2] as $i) {
            Assignment::create(['class_subject_id' => $cs->id, 'title' => 'Work '.$i, 'due_at' => now()->subDays($i)]);
        }

        $flags = app(EarlyWarning::class)->flags($adviser);
        $this->assertCount(2, $flags); // both have missing work
        $this->assertCount(2, $flags->firstWhere('enrollment.student_id', $flagged->id)['reasons']);

        $this->artisan('eschool:early-warning', ['--force' => true])->assertSuccessful();
        Notification::assertSentTo($adviser, GeneralNotice::class);
        Notification::assertSentTo($guidance, GeneralNotice::class);

        $this->actingAs($adviser)->get(route('early-warning.index'))->assertOk()->assertSee('3 absences')->assertDontSee('Warning rules');
        $this->actingAs($this->user('cashier'))->get(route('early-warning.index'))->assertForbidden();
    }

    public function test_admin_edits_thresholds(): void
    {
        $admin = $this->user();
        $this->actingAs($admin)->get(route('early-warning.index'))->assertOk()->assertSee('Warning rules');
        $this->actingAs($admin)->post(route('early-warning.settings'), ['ew_frequency' => 'daily', 'ew_window_days' => 7, 'ew_absences' => 5, 'ew_grade_drop' => 15, 'ew_missing_work' => 3])->assertRedirect();
        $this->assertSame('5', Setting::get('ew_absences'));
        $this->assertSame('0', Setting::get('ew_email'));
        $this->actingAs($admin)->post(route('early-warning.settings'), ['ew_frequency' => 'hourly'])->assertSessionHasErrors(['ew_frequency', 'ew_absences']);
        $this->actingAs($this->user('teacher'))->post(route('early-warning.settings'), [])->assertForbidden();
    }

    public function test_system_health_page_is_admin_only(): void
    {
        $this->actingAs($this->user())->get(route('system-health.index'))->assertOk()->assertSee('Scheduler')->assertSee('Backups')->assertSee('Disk space');
        $this->actingAs($this->user('registrar'))->get(route('system-health.index'))->assertForbidden();
    }

    public function test_commands_are_scheduled(): void
    {
        $cmds = collect(app(Schedule::class)->events())->map(fn ($e) => $e->command)->implode(' ');
        $this->assertStringContainsString('eschool:trash-purge', $cmds);
        $this->assertStringContainsString('eschool:early-warning', $cmds);
    }
}
