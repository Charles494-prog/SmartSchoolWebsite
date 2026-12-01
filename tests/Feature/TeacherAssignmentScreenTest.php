<?php

namespace Tests\Feature;

use App\Models\ClassSubject;
use App\Models\Setting;
use App\Models\User;
use App\Support\Role;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TeacherAssignmentScreenTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
    }

    public function test_principal_lists_and_assigns_teachers(): void
    {
        Setting::put('teacher_assign_by', 'principal');
        $principal = User::factory()->create(['role' => Role::PRINCIPAL, 'is_active' => true]);
        $class = ClassSubject::with('subject')->whereHas('section')->firstOrFail();
        $teacher = User::where('role', Role::TEACHER)->where('is_active', true)->where('id', '!=', $class->teacher_id)->firstOrFail();

        $this->actingAs($principal)->get(route('teacher-assignments.index'))->assertOk()->assertSee('Assign teachers');
        $this->get('/dashboard')->assertOk()->assertSee('Assign teachers');
        $class->slots()->delete(); // no schedule clash to worry about
        $this->put(route('classes.update', $class), ['teacher_id' => $teacher->id])->assertSessionHas('ok');
        $this->assertSame($teacher->id, $class->fresh()->teacher_id);
    }

    public function test_plain_teacher_and_registrar_cannot_open_it(): void
    {
        $this->actingAs(User::factory()->create(['role' => Role::TEACHER, 'is_active' => true]))->get(route('teacher-assignments.index'))->assertForbidden();
        $this->actingAs(User::factory()->create(['role' => Role::REGISTRAR, 'is_active' => true]))->get(route('teacher-assignments.index'))->assertForbidden();
    }

    public function test_admin_only_policy_shows_principal_an_empty_list(): void
    {
        Setting::put('teacher_assign_by', 'admin');
        $this->actingAs(User::factory()->create(['role' => Role::PRINCIPAL, 'is_active' => true]))->get(route('teacher-assignments.index'))->assertOk()->assertSee('No subjects to assign');
    }
}
