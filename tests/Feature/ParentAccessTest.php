<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Student;
use App\Models\User;
use App\Support\ParentAccess;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ParentAccessTest extends TestCase
{
    use RefreshDatabase;

    private User $parent;

    private Student $kid;

    private int $gid;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $this->parent = User::where('email', 'parent@school.test')->first();
        $this->kid = $this->parent->children()->first();
        $this->gid = $this->kid->guardians()->where('user_id', $this->parent->id)->first()->id;
    }

    private function setAccess(array $list): void
    {
        $this->kid->guardians()->updateExistingPivot($this->gid, ['access' => json_encode($list)]);
    }

    public function test_parent_without_attendance_access_gets_403(): void
    {
        $this->setAccess(['grades', 'pay']);
        $this->actingAs($this->parent)->get('/portal/attendance')->assertForbidden();
        $this->get('/portal/grades')->assertOk();
    }

    public function test_parent_without_grades_access_gets_403(): void
    {
        $this->setAccess(['attendance']);
        $this->actingAs($this->parent)->get('/portal/grades')->assertForbidden();
        $this->get('/portal/attendance')->assertOk();
    }

    public function test_parent_without_pay_access_cannot_pay(): void
    {
        $this->setAccess(['grades']);
        $this->actingAs($this->parent)->get('/portal/account')->assertForbidden();
        $this->post("/portal/pay/{$this->kid->id}", ['amount' => 1])->assertForbidden();
    }

    public function test_student_cannot_pay_when_parent_pays(): void
    {
        $this->kid->update(['student_can_pay' => false]);
        $student = $this->kid->user;
        $this->actingAs($student)->get('/portal/account')->assertOk()->assertSee(__('parents.not_allowed_pay'));
        $this->post("/portal/pay/{$this->kid->id}", ['amount' => 1])->assertForbidden();
    }

    public function test_welcome_step_saves_access_and_payer(): void
    {
        $student = $this->kid->user;
        $this->actingAs($student)->get('/welcome')->assertOk()->assertSee(__('parents.title'))->assertDontSee('Who pays your school fees?');
        $this->post('/welcome', ['payer' => 'student', 'access' => [$this->gid => ['_', 'grades', 'pay']]])->assertRedirect();
        $this->assertSame(['grades'], ParentAccess::for($this->parent, $this->kid->fresh()));
        $this->assertTrue($this->kid->fresh()->student_can_pay);
        $this->assertSame('student', ParentAccess::payer($this->kid->fresh()));

        $this->post('/welcome', ['payer' => 'parent', 'access' => [$this->gid => ['_', 'attendance', 'pay']]])->assertRedirect();
        $this->assertFalse($this->kid->fresh()->student_can_pay);
        $this->assertEqualsCanonicalizing(['attendance', 'pay'], ParentAccess::for($this->parent, $this->kid->fresh()));
    }

    public function test_student_changes_settings_from_profile(): void
    {
        $student = $this->kid->user;
        $this->actingAs($student)->get('/profile')->assertOk()->assertSee(__('parents.who_pays'));
        $this->post("/students/{$this->kid->id}/parent-access", ['payer' => 'both', 'access' => [$this->gid => ['_', 'grades']]])->assertSessionHas('ok');
        $this->assertSame(['grades', 'pay'], ParentAccess::for($this->parent, $this->kid->fresh()));
    }

    public function test_student_cannot_change_another_students_settings(): void
    {
        $other = Student::whereNotNull('user_id')->where('id', '!=', $this->kid->id)->first();
        $this->actingAs($this->kid->user)->post("/students/{$other->id}/parent-access", ['payer' => 'both'])->assertForbidden();
        $this->actingAs($this->parent)->post("/students/{$this->kid->id}/parent-access", ['payer' => 'both'])->assertForbidden();
    }

    public function test_registrar_overrides_and_change_is_audited(): void
    {
        $reg = User::where('role', 'registrar')->first();
        $this->actingAs($reg)->get("/students/{$this->kid->id}")->assertOk()->assertSee(__('parents.title_staff'));
        $this->post("/students/{$this->kid->id}/parent-access", ['payer' => 'parent', 'access' => [$this->gid => ['_', 'attendance']]])->assertSessionHas('ok');
        $this->assertFalse($this->kid->fresh()->student_can_pay);
        // Parent must still be able to pay when the parent is the payer.
        $this->assertEqualsCanonicalizing(['attendance', 'pay'], ParentAccess::for($this->parent, $this->kid->fresh()));
        $this->assertTrue(AuditLog::where('auditable_type', 'Student')->where('auditable_id', $this->kid->id)->where('description', 'Parent access changed')->exists());
        $this->actingAs($this->parent)->get('/portal/grades')->assertForbidden();
    }
}
