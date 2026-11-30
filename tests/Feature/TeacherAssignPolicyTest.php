<?php

namespace Tests\Feature;

use App\Models\ClassSubject;
use App\Models\Department;
use App\Models\SchoolYear;
use App\Models\Setting;
use App\Models\User;
use App\Support\Hierarchy;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** 1.7: the teacher_assign_by policy decides, on the server, who may put a teacher on a subject. */
class TeacherAssignPolicyTest extends TestCase
{
    use RefreshDatabase;

    private ClassSubject $class;

    private User $teacher;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $this->class = ClassSubject::with('subject')->whereHas('section', fn ($s) => $s->where('school_year_id', SchoolYear::current()->id))->firstOrFail();
        $this->teacher = User::where('role', 'teacher')->where('is_active', true)->firstOrFail();
    }

    private function staff(string $role): User
    {
        return User::factory()->create(['role' => $role, 'is_active' => true, 'onboarded_at' => now()]);
    }

    private function assign(User $u)
    {
        return $this->actingAs($u)->put(route('classes.update', $this->class), ['teacher_id' => $this->teacher->id]);
    }

    private function headOfClassDepartment(): User
    {
        $head = $this->staff('teacher');
        $dept = Department::create(['name' => 'Test Department', 'kind' => 'department', 'head_id' => $head->id]);
        $this->class->subject->update(['department_id' => $dept->id]);

        return $head;
    }

    public function test_default_policy_is_heads(): void
    {
        $this->assertSame('heads', Setting::DEFAULTS['teacher_assign_by']);
        $this->assertSame('heads', Hierarchy::teacherAssignBy());
    }

    public function test_heads_policy_lets_the_subjects_department_head_assign_but_not_other_heads(): void
    {
        Setting::put('teacher_assign_by', 'heads');
        $head = $this->headOfClassDepartment();
        $otherHead = $this->staff('head');
        Department::create(['name' => 'Elsewhere', 'kind' => 'department', 'head_id' => $otherHead->id]);

        $this->assign($otherHead)->assertForbidden();
        $this->assign($head)->assertSessionHas('ok');
        $this->assertSame($this->teacher->id, $this->class->fresh()->teacher_id);
        $this->assign($this->staff('principal'))->assertSessionHas('ok');
    }

    public function test_principal_policy_blocks_heads(): void
    {
        Setting::put('teacher_assign_by', 'principal');
        $this->assign($this->headOfClassDepartment())->assertForbidden();
        $this->assign($this->staff('dean'))->assertSessionHas('ok');
    }

    public function test_admin_policy_allows_only_the_superadmin(): void
    {
        Setting::put('teacher_assign_by', 'admin');
        $this->assign($this->staff('principal'))->assertForbidden();
        $this->assign($this->headOfClassDepartment())->assertForbidden();
        $this->assign($this->staff('registrar'))->assertForbidden();
        $this->assign(User::where('email', 'admin@school.test')->firstOrFail())->assertSessionHas('ok');
    }

    public function test_adding_subjects_with_a_teacher_follows_the_policy(): void
    {
        Setting::put('teacher_assign_by', 'admin');
        $section = $this->class->section;
        $subjectId = $this->class->subject_id;
        $this->class->delete();
        $registrar = $this->staff('registrar');

        $this->actingAs($registrar)->post(route('classes.store', $section), ['mode' => 'pick', 'subject_ids' => [$subjectId], 'teacher_id' => $this->teacher->id])->assertForbidden();
        $this->assertFalse(ClassSubject::where('section_id', $section->id)->where('subject_id', $subjectId)->exists());
        // Without a teacher the registrar may still add the subject.
        $this->actingAs($registrar)->post(route('classes.store', $section), ['mode' => 'pick', 'subject_ids' => [$subjectId]])->assertSessionHas('ok');
    }
}
