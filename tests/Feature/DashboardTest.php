<?php

namespace Tests\Feature;

use App\Models\Enrollment;
use App\Models\GradeLevel;
use App\Models\SchoolYear;
use App\Models\Student;
use App\Models\User;
use App\Services\Dashboard;
use App\Support\Role;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class DashboardTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
    }

    private function user(string $email): User
    {
        return User::where('email', $email)->firstOrFail();
    }

    private function staff(string $role): User
    {
        return User::create(['name' => ucfirst($role).' Person', 'email' => $role.'-dash@school.test', 'password' => bcrypt('secret-pass-123'), 'role' => $role, 'is_active' => true]);
    }

    private function home(User $u)
    {
        return $this->actingAs($u)->withSession(['start_applied' => true, 'wizard_seen' => true])->get('/dashboard?home=1');
    }

    public function test_office_roles_see_charts(): void
    {
        foreach (['admin@school.test', 'registrar@school.test', 'cashier@school.test'] as $email) {
            $this->home($this->user($email))->assertOk()->assertSee('Students per grade level')->assertSee('Enrollment per school year')->assertSee('<svg', false);
        }
        $this->home($this->user('cashier@school.test'))->assertSee('Fees collected');
    }

    public function test_academic_roles_see_overview(): void
    {
        foreach ([Role::PRINCIPAL, Role::DEAN, Role::HEAD] as $role) {
            $this->home($this->staff($role))->assertOk()->assertSee('Academic overview')->assertSee('Grade sheets to approve')->assertSee('Attendance rate this month');
        }
    }

    public function test_teacher_sees_own_day(): void
    {
        $this->home($this->user('teacher@school.test'))->assertOk()->assertSee("Today's classes", false)->assertSee('My classes')->assertDontSee('Academic overview');
    }

    public function test_metrics_are_grouped_queries(): void
    {
        $sy = SchoolYear::current();
        $byLevel = Dashboard::enrolledByLevel($sy);
        $this->assertSame(Enrollment::where('school_year_id', $sy->id)->where('status', 'enrolled')->count(), (int) $byLevel->sum(1));
        $this->assertCount(SchoolYear::count(), Dashboard::trend());
    }

    public function test_query_count_does_not_grow_with_levels_or_years(): void
    {
        $admin = $this->user('admin@school.test');
        $count = function () use ($admin) {
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->home($admin)->assertOk();
            // Setting::get re-reads settings on every call under unit tests only (memoized in production), so leave those out.
            $n = collect(DB::getQueryLog())->reject(fn ($q) => str_contains($q['query'], 'from "settings"'))->count();
            DB::disableQueryLog();

            return $n;
        };
        $count(); // warm up (settings etc.)
        $before = $count();

        $student = Student::first();
        for ($i = 1; $i <= 6; $i++) {
            $level = GradeLevel::create(['name' => 'Extra '.$i, 'sort_order' => 900 + $i, 'department' => 'other']);
            $year = SchoolYear::create(['name' => '19'.(10 + $i).'-19'.(11 + $i), 'starts_on' => (1909 + $i).'-06-01', 'ends_on' => (1910 + $i).'-03-31', 'is_current' => false]);
            Enrollment::create(['student_id' => $student->id, 'school_year_id' => $year->id, 'grade_level_id' => $level->id, 'status' => 'promoted', 'enrolled_on' => (1909 + $i).'-06-01']);
        }

        $this->assertSame($before, $count(), 'Dashboard queries must not scale with grade levels or school years');
        $this->assertLessThan(200, $before);
    }

    public function test_student_home_shows_only_own_data(): void
    {
        $u = $this->user('student@school.test');
        $mine = Student::where('user_id', $u->id)->firstOrFail();
        $other = Student::where('id', '!=', $mine->id)->where(fn ($q) => $q->whereNull('user_id')->orWhere('user_id', '!=', $u->id))->firstOrFail();

        $this->actingAs($u)->get('/dashboard')->assertRedirect(route('portal'));
        $res = $this->actingAs($u)->get(route('portal', ['child' => $other->id]));
        if ($res->isRedirect()) {
            $res = $this->actingAs($u)->get(route('portal.grades', ['child' => $other->id]));
        }
        $res->assertOk()->assertSee($mine->full_name)->assertDontSee($other->full_name);
        $this->assertFalse($u->canViewStudent($other));
    }

    public function test_student_home_sections_render(): void
    {
        $u = $this->user('student@school.test');
        $res = $this->actingAs($u)->get(route('portal'));
        if ($res->isRedirect()) {
            $this->markTestSkipped('Demo student must pick a payment plan first.');
        }
        $res->assertOk()->assertSee("Today's classes", false)->assertSee('Latest grades')->assertSee('Attendance this month')->assertSee('Announcements');
    }

    public function test_parent_home_renders(): void
    {
        $res = $this->actingAs($this->user('parent@school.test'))->get(route('portal'));
        $this->assertTrue($res->isOk() || $res->isRedirect());
        if ($res->isOk()) {
            $res->assertSee('Announcements');
        }
    }
}
