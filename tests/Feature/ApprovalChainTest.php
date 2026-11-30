<?php

namespace Tests\Feature;

use App\Models\ClassSubject;
use App\Models\Department;
use App\Models\GradeSubmission;
use App\Models\User;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ApprovalChainTest extends TestCase
{
    use RefreshDatabase;

    private ClassSubject $class;

    private User $teacher;

    private User $head;

    private User $principal;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $this->class = ClassSubject::whereNotNull('teacher_id')->with('subject')->firstOrFail();
        $this->teacher = User::findOrFail($this->class->teacher_id);
        $this->head = User::factory()->create(['role' => 'head', 'is_active' => true, 'onboarded_at' => now()]);
        $this->principal = User::factory()->create(['role' => 'principal', 'is_active' => true, 'onboarded_at' => now()]);
        $dept = Department::create(['name' => 'Science', 'kind' => 'area', 'head_id' => $this->head->id]);
        $this->class->subject->update(['department_id' => $dept->id]);
    }

    private function submit(): GradeSubmission
    {
        $this->actingAs($this->teacher)->post(route('gradebook.submit', $this->class), ['term' => 1])->assertSessionHas('ok');

        return GradeSubmission::where('class_subject_id', $this->class->id)->where('term', 1)->firstOrFail();
    }

    public function test_teacher_then_head_then_principal(): void
    {
        $s = $this->submit();
        $this->assertSame('head', $s->stage);

        // The principal cannot skip the head
        $this->actingAs($this->principal)->post(route('gradebook.review', $s), ['action' => 'approve'])->assertForbidden();

        $this->actingAs($this->head)->get(route('sign.index'))->assertOk()->assertSee($this->class->subject->name);
        $this->actingAs($this->head)->post(route('gradebook.review', $s), ['action' => 'approve'])->assertRedirect();
        $s->refresh();
        $this->assertSame(['submitted', 'final', $this->head->id], [$s->status, $s->stage, $s->head_approved_by]);

        $this->actingAs($this->head)->post(route('gradebook.review', $s), ['action' => 'approve'])->assertForbidden();
        $this->actingAs($this->principal)->post(route('gradebook.review', $s), ['action' => 'approve'])->assertRedirect();
        $this->assertSame('approved', $s->fresh()->status);
    }

    public function test_head_returns_with_a_comment(): void
    {
        $s = $this->submit();
        $this->actingAs($this->head)->post(route('gradebook.review', $s), ['action' => 'return'])->assertSessionHasErrors('remarks');
        $this->actingAs($this->head)->post(route('gradebook.review', $s), ['action' => 'return', 'remarks' => 'Missing exam scores'])->assertRedirect();
        $this->assertSame(['returned', 'Missing exam scores'], [$s->fresh()->status, $s->fresh()->remarks]);
    }

    public function test_without_a_head_it_goes_straight_to_final(): void
    {
        $this->class->subject->update(['department_id' => null]);
        $this->assertSame('final', $this->submit()->stage);
    }

    public function test_other_teachers_cannot_see_or_approve(): void
    {
        $s = $this->submit();
        $other = User::factory()->create(['role' => 'teacher', 'is_active' => true, 'onboarded_at' => now()]);
        $this->actingAs($other)->get(route('approvals.show', $s))->assertForbidden();
        $this->actingAs($other)->post(route('gradebook.review', $s), ['action' => 'approve'])->assertForbidden();
    }

    public function test_sign_mode_empty_state(): void
    {
        $this->actingAs($this->principal)->get(route('sign.index'))->assertOk()->assertSee('Nothing waiting for you');
    }
}
