<?php

namespace Tests\Feature;

use App\Models\AttendanceRecord;
use App\Models\AttendanceSession;
use App\Models\ClassSubject;
use App\Models\Enrollment;
use App\Models\Event as CalendarEvent;
use App\Models\SchoolYear;
use App\Models\User;
use App\Services\Attendance;
use App\Services\Dashboard;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Exceptions\Handler;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Event;
use Tests\TestCase;

/** Group 1 / Phase 15: attendance 500, Present today, checklist and scanner fixes. */
class AttendanceFixesTest extends TestCase
{
    use RefreshDatabase;

    private ClassSubject $class;

    private User $teacher;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        CalendarEvent::where('type', 'holiday')->delete();
        Carbon::setTestNow(today()->addWeek()->startOfWeek()->addDays(2)->setTime(8, 0));
        $this->class = ClassSubject::whereNotNull('teacher_id')->whereHas('section.enrollments')->firstOrFail();
        $this->teacher = User::findOrFail($this->class->teacher_id);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function students()
    {
        return $this->class->section->enrollments()->with('student')->get()->pluck('student');
    }

    /** Ref c5ed7823: a real browser form posts grace_minutes as the string "10" → TypeError in addMinutes(). */
    public function test_starting_with_string_grace_minutes_does_not_500(): void
    {
        $this->actingAs($this->teacher)->post(route('class-attendance.start', $this->class), ['grace_minutes' => '10', 'mode' => 'manual'])
            ->assertRedirect(route('class-attendance.show', $this->class))->assertSessionHas('ok');
        $s = AttendanceSession::openFor($this->class);
        $this->assertSame(10, $s->grace_minutes);
        $this->assertSame('08:10', $s->lateAfter()->format('H:i'));
        $this->assertSame('08:10', (new AttendanceSession(['started_at' => now(), 'grace_minutes' => '10']))->lateAfter()->format('H:i'));
    }

    public function test_starting_twice_continues_instead_of_erroring(): void
    {
        $this->actingAs($this->teacher)->post(route('class-attendance.start', $this->class), ['grace_minutes' => '5', 'mode' => 'qr']);
        $this->actingAs($this->teacher)->post(route('class-attendance.start', $this->class), ['grace_minutes' => '5', 'mode' => 'qr'])
            ->assertRedirect(route('attendance.scan', ['class' => $this->class->id]))->assertSessionHas('ok', __('attendance.already_started'));
        $this->assertSame(1, AttendanceSession::where('class_subject_id', $this->class->id)->count());
    }

    public function test_save_without_session_is_friendly_not_409(): void
    {
        $this->actingAs($this->teacher)->post(route('class-attendance.save', $this->class), ['status' => []])
            ->assertRedirect(route('class-attendance.show', $this->class))->assertSessionHasErrors('status');
    }

    public function test_not_your_class_gets_localized_403(): void
    {
        $other = User::factory()->create(['role' => 'teacher', 'is_active' => true, 'onboarded_at' => now()]);
        $this->actingAs($other)->postJson(route('class-attendance.start', $this->class), ['grace_minutes' => '5', 'mode' => 'manual'])
            ->assertForbidden()->assertJsonPath('message', __('attendance.not_your_class'));
    }

    public function test_blank_absent_does_not_overwrite_a_qr_scan_made_meanwhile(): void
    {
        $this->actingAs($this->teacher)->post(route('class-attendance.start', $this->class), ['grace_minutes' => '5', 'mode' => 'manual']);
        $st = $this->students();
        Attendance::checkIn($st[1]->qr_token, now(), $this->class);
        $this->actingAs($this->teacher)->post(route('class-attendance.save', $this->class), ['status' => [$st[0]->id => 'late'], 'blank_absent' => 1])->assertSessionHas('ok');
        $this->assertSame('present', AttendanceRecord::where('student_id', $st[1]->id)->where('class_subject_id', $this->class->id)->value('status'));
        $this->assertSame('late', AttendanceRecord::where('student_id', $st[0]->id)->where('class_subject_id', $this->class->id)->value('status'));
    }

    public function test_corrections_are_audited(): void
    {
        $this->actingAs($this->teacher)->post(route('class-attendance.start', $this->class), ['grace_minutes' => '5', 'mode' => 'manual']);
        $sid = $this->students()[0]->id;
        $this->actingAs($this->teacher)->post(route('class-attendance.save', $this->class), ['status' => [$sid => 'absent']]);
        $this->actingAs($this->teacher)->post(route('class-attendance.save', $this->class), ['status' => [$sid => 'excused']]);
        $this->assertDatabaseHas('audit_logs', ['auditable_type' => 'AttendanceRecord', 'action' => 'updated', 'user_id' => $this->teacher->id]);
        $this->assertSame(1, AttendanceRecord::where('student_id', $sid)->where('class_subject_id', $this->class->id)->count());
        $this->assertSame('excused', AttendanceRecord::where('student_id', $sid)->where('class_subject_id', $this->class->id)->value('status'));
    }

    public function test_checklist_renders_cycle_buttons_and_search(): void
    {
        $this->actingAs($this->teacher)->post(route('class-attendance.start', $this->class), ['grace_minutes' => '5', 'mode' => 'manual']);
        $this->actingAs($this->teacher)->get(route('class-attendance.show', $this->class))->assertOk()
            ->assertSee(__('attendance.mark_all_present'))->assertSee(__('attendance.search'))->assertSee('checklist(', false);
    }

    public function test_present_today_counts_class_attendance_once_per_enrolled_student(): void
    {
        $st = $this->students();
        $this->actingAs($this->teacher);
        Attendance::checkIn($st[0]->qr_token, now(), $this->class);
        // Same student in another class today must not be counted twice.
        $other = ClassSubject::where('section_id', $this->class->section_id)->where('id', '!=', $this->class->id)->first();
        if ($other) {
            AttendanceRecord::create(['student_id' => $st[0]->id, 'date' => today(), 'class_subject_id' => $other->id, 'section_id' => $other->section_id, 'status' => 'absent']);
        }
        AttendanceRecord::create(['student_id' => $st[1]->id, 'date' => today(), 'class_subject_id' => null, 'section_id' => $this->class->section_id, 'status' => 'late']);
        // A daily record of a student not enrolled this year is ignored.
        $gone = $st[2];
        Enrollment::where('student_id', $gone->id)->where('school_year_id', SchoolYear::current()->id)->update(['status' => 'dropped']);
        AttendanceRecord::create(['student_id' => $gone->id, 'date' => today(), 'class_subject_id' => null, 'section_id' => $this->class->section_id, 'status' => 'present']);

        $t = Dashboard::todayAttendance();
        $this->assertSame(1, $t['present'] ?? 0);
        $this->assertSame(1, $t['late'] ?? 0);
        $this->assertSame(0, $t['absent'] ?? 0);
    }

    public function test_scan_logs_and_rejects_queued_scans_from_another_day(): void
    {
        $logged = [];
        Event::listen(MessageLogged::class, function ($e) use (&$logged) {
            $logged[] = $e->message;
        });
        $st = $this->students();
        $this->actingAs($this->teacher)->postJson(route('attendance.checkin'), ['code' => $st[0]->qr_token, 'class_id' => $this->class->id, 'scanned_at' => now()->subDay()->toIso8601String()])
            ->assertOk()->assertJsonPath('status', 'stale');
        $this->actingAs($this->teacher)->postJson(route('attendance.checkin'), ['code' => $st[0]->qr_token, 'class_id' => $this->class->id, 'scanned_at' => now()->subMinutes(5)->toIso8601String()])
            ->assertOk()->assertJsonPath('status', 'present');
        // Replaying the same queued scan is not a duplicate record.
        $this->actingAs($this->teacher)->postJson(route('attendance.checkin'), ['code' => $st[0]->qr_token, 'class_id' => $this->class->id, 'scanned_at' => now()->subMinutes(5)->toIso8601String()])
            ->assertJsonPath('status', 'already');
        $this->assertSame(1, AttendanceRecord::where('student_id', $st[0]->id)->where('class_subject_id', $this->class->id)->count());
        $this->assertContains('attendance.scan', $logged);
    }

    public function test_qr_token_carries_no_personal_data(): void
    {
        $s = $this->students()[0];
        $this->assertMatchesRegularExpression('/^[A-Za-z0-9]{32}$/', $s->qr_token);
        $this->assertStringNotContainsString((string) $s->student_no, $s->qr_token);
    }

    public function test_scanner_page_is_localized_and_has_secure_context_help(): void
    {
        $this->actingAs($this->teacher)->get(route('attendance.scan', ['class' => $this->class->id]))->assertOk()
            ->assertSee(__('attendance.cam_insecure_title'))->assertSee(__('attendance.cam_busy'))->assertSee('BarcodeDetector', false);
        $this->withSession(['locale' => 'fil']);
        app()->setLocale('fil');
        $this->assertNotSame(__('attendance.cam_busy', [], 'en'), __('attendance.cam_busy', [], 'fil'));
    }

    public function test_every_500_is_logged_with_url_method_and_users(): void
    {
        $ctx = app(Handler::class);
        $this->actingAs($this->teacher)->get('/dashboard');
        $r = new \ReflectionMethod($ctx, 'exceptionContext');
        $c = $r->invoke($ctx, new \RuntimeException('x'));
        $this->assertArrayHasKey('effective_user_id', $c);
        $this->assertArrayHasKey('real_user_id', $c);
        $this->assertArrayHasKey('method', $c);
        $this->assertArrayHasKey('url', $c);
    }

    public function test_en_and_fil_attendance_keys_match(): void
    {
        $flat = fn ($a) => array_keys(Arr::dot($a));
        $this->assertSame($flat(require lang_path('en/attendance.php')), $flat(require lang_path('fil/attendance.php')));
    }
}
