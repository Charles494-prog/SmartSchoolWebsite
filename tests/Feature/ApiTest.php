<?php

namespace Tests\Feature;

use App\Models\Announcement;
use App\Models\AttendanceRecord;
use App\Models\Guardian;
use App\Models\MobileDevice;
use App\Models\Setting;
use App\Models\Student;
use App\Models\User;
use App\Support\School;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class ApiTest extends TestCase
{
    use RefreshDatabase;

    private function user(string $role, string $email): User
    {
        return User::factory()->create(['role' => $role, 'email' => $email, 'password' => 'Secret12345', 'is_active' => true, 'onboarded_at' => now()])->fresh();
    }

    private function student(?User $u, string $no): Student
    {
        return Student::create(['user_id' => $u?->id, 'student_no' => $no, 'first_name' => 'Ana', 'last_name' => 'Cruz'.$no, 'sex' => 'F', 'birthdate' => '2012-01-01']);
    }

    private function token(string $email): string
    {
        return $this->postJson('/api/v1/login', ['email' => $email, 'password' => 'Secret12345', 'device_name' => 'Test phone'])
            ->assertCreated()->json('token');
    }

    protected function setUp(): void
    {
        parent::setUp();
        Setting::put('deployment_mode', School::HOSTED);
    }

    public function test_login_me_logout(): void
    {
        $u = $this->user('student', 's@x.test');
        $s = $this->student($u, 'S1');
        $t = $this->token('s@x.test');
        $this->withToken($t)->getJson('/api/v1/me')->assertOk()
            ->assertJsonPath('user.role', 'student')->assertJsonPath('students.0.id', $s->id)
            ->assertJsonMissingPath('students.0.birthdate');
        $this->assertSame('Test phone', MobileDevice::where('user_id', $u->id)->value('name'));
        $this->withToken($t)->postJson('/api/v1/logout')->assertNoContent();
        $this->assertSame(0, $u->tokens()->count());
    }

    public function test_bad_password_is_rejected_and_rate_limited(): void
    {
        $this->user('student', 's@x.test');
        foreach (range(1, 5) as $i) {
            $this->postJson('/api/v1/login', ['email' => 's@x.test', 'password' => 'nope', 'device_name' => 'P'])->assertStatus(422);
        }
        $this->postJson('/api/v1/login', ['email' => 's@x.test', 'password' => 'Secret12345', 'device_name' => 'P'])
            ->assertStatus(422)->assertJsonValidationErrors('email');
        $this->postJson('/api/v1/login', ['email' => 's@x.test', 'password' => 'Secret12345'])->assertStatus(422)->assertJsonValidationErrors('device_name');
    }

    public function test_inactive_accounts_cannot_sign_in(): void
    {
        $u = $this->user('student', 's@x.test');
        $u->update(['is_active' => false]);
        $this->postJson('/api/v1/login', ['email' => 's@x.test', 'password' => 'Secret12345', 'device_name' => 'P'])->assertForbidden();
    }

    public function test_unauthenticated_requests_get_401(): void
    {
        $this->getJson('/api/v1/me')->assertUnauthorized();
    }

    public function test_student_sees_own_data_only(): void
    {
        $u = $this->user('student', 's@x.test');
        $mine = $this->student($u, 'S1');
        $other = $this->student($this->user('student', 'o@x.test'), 'S2');
        AttendanceRecord::create(['student_id' => $mine->id, 'date' => now()->toDateString(), 'status' => 'late', 'time_in' => '07:45']);
        $t = $this->token('s@x.test');

        $this->withToken($t)->getJson("/api/v1/students/{$mine->id}/attendance")->assertOk()
            ->assertJsonPath('data.0.status', 'late')->assertJsonPath('data.0.time_in', '7:45 AM');
        $this->withToken($t)->getJson("/api/v1/students/{$mine->id}/schedule")->assertOk()->assertJsonPath('data', []);
        $this->withToken($t)->getJson("/api/v1/students/{$mine->id}/grades")->assertOk()->assertJsonPath('data.subjects', []);
        $this->withToken($t)->getJson("/api/v1/students/{$mine->id}/balance")->assertOk()->assertJsonPath('data.balance', 0);
        foreach (['schedule', 'grades', 'attendance', 'balance'] as $what) {
            $this->withToken($t)->getJson("/api/v1/students/{$other->id}/$what")->assertForbidden();
        }
    }

    public function test_parent_needs_the_permission_the_student_gave(): void
    {
        $p = $this->user('parent', 'p@x.test');
        $kid = $this->student(null, 'S1');
        $g = Guardian::create(['user_id' => $p->id, 'name' => 'Parent']);
        DB::table('guardian_student')->insert(['guardian_id' => $g->id, 'student_id' => $kid->id, 'relationship' => 'Mother', 'access' => json_encode(['attendance'])]);
        $t = $this->token('p@x.test');

        $this->withToken($t)->getJson('/api/v1/me')->assertJsonPath('students.0.id', $kid->id);
        $this->withToken($t)->getJson("/api/v1/students/{$kid->id}/attendance")->assertOk();
        $this->withToken($t)->getJson("/api/v1/students/{$kid->id}/grades")->assertForbidden();
    }

    public function test_teacher_cannot_read_students_they_do_not_teach(): void
    {
        $this->user('teacher', 't@x.test');
        $s = $this->student(null, 'S1');
        $this->withToken($this->token('t@x.test'))->getJson("/api/v1/students/{$s->id}/grades")->assertForbidden();
    }

    public function test_announcements_respect_audience(): void
    {
        $this->user('student', 's@x.test');
        Announcement::create(['title' => 'For students', 'body' => 'Hi', 'audience' => 'students', 'published_at' => now()->subHour()]);
        Announcement::create(['title' => 'Staff only', 'body' => 'Secret', 'audience' => 'staff', 'published_at' => now()->subHour()]);
        $r = $this->withToken($this->token('s@x.test'))->getJson('/api/v1/announcements')->assertOk();
        $this->assertSame(['For students'], array_column($r->json('data'), 'title'));
    }

    public function test_api_is_off_in_lan_mode(): void
    {
        $this->user('student', 's@x.test');
        Setting::put('deployment_mode', School::LAN);
        $this->postJson('/api/v1/login', ['email' => 's@x.test', 'password' => 'Secret12345', 'device_name' => 'P'])->assertNotFound();
    }
}
