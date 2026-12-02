<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Student;
use App\Models\User;
use App\Services\AccountSetup;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class AccountAccessTest extends TestCase
{
    use RefreshDatabase;

    private User $studentUser;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $this->studentUser = User::where('email', 'student@school.test')->firstOrFail();
    }

    private function user(string $email): User
    {
        return User::where('email', $email)->firstOrFail();
    }

    public function test_teacher_and_cashier_are_forbidden(): void
    {
        foreach (['teacher@school.test', 'cashier@school.test'] as $email) {
            $this->actingAs($this->user($email));
            $this->post(route('accounts.reset', $this->studentUser))->assertForbidden();
            $this->post(route('accounts.deactivate', $this->studentUser), ['reason' => 'test'])->assertForbidden();
            $this->post(route('accounts.signout', $this->studentUser))->assertForbidden();
            $this->post(route('students.bulk-reset'), ['student_ids' => [Student::first()->id]])->assertForbidden();
        }
        $this->assertTrue($this->studentUser->fresh()->is_active);
    }

    public function test_registrar_cannot_manage_staff_or_self_but_admin_can_manage_staff(): void
    {
        $registrar = $this->user('registrar@school.test');
        $teacher = $this->user('teacher@school.test');
        $this->actingAs($registrar)->post(route('accounts.reset', $teacher))->assertForbidden();
        $this->actingAs($registrar)->post(route('accounts.reset', $registrar))->assertForbidden();
        $this->actingAs($registrar)->get(route('accounts.show', $this->studentUser))->assertOk();

        $this->actingAs($this->user('admin@school.test'))->get(route('accounts.show', $teacher))->assertOk()->assertSee('Account access');
        $this->post(route('accounts.reset', $teacher))->assertRedirect();
        $this->assertTrue($teacher->fresh()->must_change_password);
    }

    public function test_reset_forces_password_change_and_revokes_tokens_and_sessions(): void
    {
        $this->studentUser->createToken('phone');
        $oldHash = $this->studentUser->password;

        // The student is signed in on another device.
        $this->actingAs($this->studentUser)->withSession(['auth_at' => now()->subMinute()->getTimestamp()])->get(route('portal'))->assertOk();

        $this->travel(1)->seconds();
        $res = $this->actingAs($this->user('registrar@school.test'))->post(route('accounts.reset', $this->studentUser));
        $res->assertRedirect()->assertSessionHas('ok', fn ($m) => str_contains($m, 'Temporary password'));
        preg_match('/password for \S+: (\S+) /', session('ok'), $m);

        $u = $this->studentUser->fresh();
        $this->assertTrue($u->must_change_password);
        $this->assertNotSame($oldHash, $u->password);
        $this->assertTrue(Hash::check($m[1], $u->password));
        $this->assertSame(0, $u->tokens()->count());
        $this->assertNotNull($u->sessions_revoked_at);
        $this->assertDatabaseHas('audit_logs', ['action' => 'password_reset', 'auditable_type' => 'User', 'auditable_id' => $u->id]);

        // The old session is signed out.
        $this->actingAs($u)->withSession(['auth_at' => now()->subMinute()->getTimestamp()])->get(route('portal'))->assertRedirect(route('login'));
        $this->assertGuest();

        // Signing in again with the temporary password forces a change.
        $this->post(route('login'), ['email' => $u->email, 'password' => $m[1]]);
        $this->assertAuthenticatedAs($u);
        $this->get(route('portal'))->assertRedirect(route('password.edit'));
    }

    public function test_sign_out_all_devices(): void
    {
        $this->studentUser->createToken('phone');
        $this->studentUser->createToken('tablet');
        $this->actingAs($this->user('admin@school.test'))->post(route('accounts.signout', $this->studentUser))->assertRedirect();
        $this->assertSame(0, $this->studentUser->tokens()->count());
        $this->assertTrue(AuditLog::where('action', 'signed_out_everywhere')->where('auditable_id', $this->studentUser->id)->exists());
    }

    public function test_deactivated_user_cannot_sign_in_and_restore_works(): void
    {
        $this->studentUser->update(['password' => 'Secret123']);
        $this->studentUser->createToken('phone');
        $this->actingAs($this->user('registrar@school.test'));
        $this->post(route('accounts.deactivate', $this->studentUser), ['reason' => ''])->assertSessionHasErrors('reason');
        $this->post(route('accounts.deactivate', $this->studentUser), ['reason' => 'Left the school'])->assertRedirect();

        $u = $this->studentUser->fresh();
        $this->assertFalse($u->is_active);
        $this->assertSame('Left the school', $u->deactivation_reason);
        $this->assertSame(0, $u->tokens()->count());
        $this->assertDatabaseHas('audit_logs', ['action' => 'access_revoked', 'auditable_id' => $u->id]);

        auth()->logout();
        $this->post(route('login'), ['email' => $u->email, 'password' => 'Secret123'])->assertSessionHasErrors('email');
        $this->assertGuest();

        $this->actingAs($this->user('registrar@school.test'))->post(route('accounts.restore', $u), ['reason' => 'Re-enrolled'])->assertRedirect();
        $this->assertTrue($u->fresh()->is_active);
        auth()->logout();
        $this->post(route('login'), ['email' => $u->email, 'password' => 'Secret123']);
        $this->assertAuthenticatedAs($u);
    }

    public function test_change_email_validates_and_audits(): void
    {
        $this->actingAs($this->user('registrar@school.test'));
        $this->put(route('accounts.email', $this->studentUser), ['email' => 'admin@school.test'])->assertSessionHasErrors('email');
        $this->put(route('accounts.email', $this->studentUser), ['email' => 'not-an-email'])->assertSessionHasErrors('email');
        $this->put(route('accounts.email', $this->studentUser), ['email' => 'New.Login@school.test'])->assertRedirect();
        $this->assertSame('new.login@school.test', $this->studentUser->fresh()->email);
        $this->assertDatabaseHas('audit_logs', ['action' => 'updated', 'auditable_type' => 'User', 'auditable_id' => $this->studentUser->id]);
    }

    public function test_bulk_reset_returns_pdf_slips(): void
    {
        $student = Student::where('user_id', $this->studentUser->id)->firstOrFail();
        $res = $this->actingAs($this->user('registrar@school.test'))->post(route('students.bulk-reset'), ['student_ids' => [$student->id], 'include_guardians' => 1]);
        $res->assertOk()->assertHeader('Content-Type', 'application/pdf');
        // Students get a one-time setup code; the old password stops working and devices are signed out.
        $this->assertFalse(Hash::check('Demo12345', $this->studentUser->fresh()->password));
        $this->assertNotNull($this->studentUser->fresh()->sessions_revoked_at);
        $this->assertNotNull(AccountSetup::current($student));
        $this->assertDatabaseHas('audit_logs', ['action' => 'bulk_password_reset']);
    }

    public function test_student_page_shows_panel_to_registrar_only(): void
    {
        $student = Student::where('user_id', $this->studentUser->id)->firstOrFail();
        $this->actingAs($this->user('registrar@school.test'))->get(route('students.show', $student))->assertOk()->assertSee('Student account access');
        $this->actingAs($this->user('guidance@school.test'))->get(route('students.show', $student))->assertOk()->assertDontSee('Student account access');
        $this->actingAs($this->user('registrar@school.test'))->get(route('students.index'))->assertOk()->assertSee('Reset passwords');
    }
}
