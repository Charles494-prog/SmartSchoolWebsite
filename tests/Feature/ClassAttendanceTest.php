<?php

namespace Tests\Feature;

use App\Models\AttendanceRecord;
use App\Models\AttendanceSession;
use App\Models\ClassSubject;
use App\Models\ScheduleSlot;
use App\Models\Section;
use App\Models\Setting;
use App\Models\User;
use App\Services\AdvisoryMonitor;
use App\Services\Attendance;
use App\Services\SchoolDay;
use App\Support\Role;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class ClassAttendanceTest extends TestCase
{
    use RefreshDatabase;

    private ClassSubject $class;

    private User $teacher;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $this->class = ClassSubject::whereNotNull('teacher_id')->whereHas('section.enrollments')->firstOrFail();
        $this->teacher = User::findOrFail($this->class->teacher_id);
    }

    public function test_grace_period_counts_from_session_start(): void
    {
        Carbon::setTestNow('2026-12-01 08:00:00');
        $this->actingAs($this->teacher)->post(route('class-attendance.start', $this->class), ['grace_minutes' => 10, 'mode' => 'qr'])->assertRedirect();
        $students = $this->class->section->enrollments()->with('student')->get()->pluck('student');
        $onTime = Attendance::checkIn($students[0]->qr_token, now()->addMinutes(9), $this->class);
        $late = Attendance::checkIn($students[1]->qr_token, now()->addMinutes(11), $this->class);
        $this->assertSame(['present', 'late'], [$onTime['status'], $late['status']]);
        $this->assertNotNull(AttendanceRecord::where('student_id', $students[0]->id)->where('class_subject_id', $this->class->id)->value('attendance_session_id'));
        Carbon::setTestNow();
    }

    public function test_checklist_save_marks_blanks_absent_and_closes(): void
    {
        $this->actingAs($this->teacher)->post(route('class-attendance.start', $this->class), ['grace_minutes' => 5, 'mode' => 'manual']);
        $this->actingAs($this->teacher)->get(route('class-attendance.show', $this->class))->assertOk()->assertSee('late after');
        $first = $this->class->section->enrollments()->value('student_id');
        $this->actingAs($this->teacher)->post(route('class-attendance.save', $this->class), ['status' => [$first => 'present'], 'blank_absent' => 1, 'close' => 1])->assertSessionHas('ok');
        $total = $this->class->section->enrollments()->count();
        $this->assertSame($total - 1, AttendanceRecord::where('class_subject_id', $this->class->id)->where('status', 'absent')->count());
        $this->assertNull(AttendanceSession::openFor($this->class));
    }

    public function test_each_tap_autosaves_as_json_and_keeps_session_open(): void
    {
        $this->actingAs($this->teacher)->post(route('class-attendance.start', $this->class), ['grace_minutes' => 5, 'mode' => 'manual']);
        $this->actingAs($this->teacher)->get(route('class-attendance.show', $this->class))->assertOk()->assertSee('role="radiogroup"', false)->assertSee(__('attendance.end'));
        $first = $this->class->section->enrollments()->value('student_id');
        $this->actingAs($this->teacher)->postJson(route('class-attendance.save', $this->class), ['status' => [$first => 'late'], 'taken_on' => today()->toDateString()])
            ->assertOk()->assertJson(['ok' => true]);
        $this->assertSame('late', AttendanceRecord::where('student_id', $first)->where('class_subject_id', $this->class->id)->value('status'));
        $this->assertSame(1, AttendanceRecord::where('class_subject_id', $this->class->id)->count());
        $this->assertNotNull(AttendanceSession::openFor($this->class));
    }

    public function test_autosave_without_open_session_returns_json_error(): void
    {
        $first = $this->class->section->enrollments()->value('student_id');
        $this->actingAs($this->teacher)->postJson(route('class-attendance.save', $this->class), ['status' => [$first => 'present']])->assertStatus(409);
    }

    public function test_other_teachers_cannot_take_this_class(): void
    {
        $other = User::factory()->create(['role' => 'teacher', 'is_active' => true, 'onboarded_at' => now()]);
        $this->actingAs($other)->get(route('class-attendance.show', $this->class))->assertForbidden();
        $this->actingAs($other)->post(route('class-attendance.start', $this->class), ['grace_minutes' => 5, 'mode' => 'manual'])->assertForbidden();
    }

    public function test_advisory_monitor_is_read_only_and_loads(): void
    {
        $adviser = User::find($this->class->section->adviser_id) ?? $this->teacher;
        $this->actingAs($adviser)->get(route('attendance.advisory'))->assertOk()->assertSee('Advisory monitor');
    }

    public function test_needs_attention_rule_uses_early_warning_absences_and_five_lates(): void
    {
        Setting::put('ew_absences', '3');
        $this->assertFalse(AdvisoryMonitor::needsAttention(2, 4));
        $this->assertTrue(AdvisoryMonitor::needsAttention(3, 0));
        $this->assertTrue(AdvisoryMonitor::needsAttention(0, 5));
        Setting::put('ew_absences', '5');
        $this->assertFalse(AdvisoryMonitor::needsAttention(4, 0));
    }

    public function test_sort_puts_attention_first_then_absences_then_lates(): void
    {
        $row = fn ($name, $att, $a, $l) => ['name' => $name, 'attention' => $att, 'absent_days' => $a, 'late_days' => $l];
        $sorted = AdvisoryMonitor::sort(collect([$row('A', false, 2, 0), $row('B', true, 3, 1), $row('C', true, 0, 6), $row('D', true, 3, 4), $row('E', false, 0, 0)]));
        $this->assertSame(['D', 'B', 'C', 'A', 'E'], $sorted->pluck('name')->all());
    }

    public function test_advisory_lists_flagged_student_first_with_reason_and_empty_state(): void
    {
        $section = $this->class->section;
        $adviser = User::findOrFail($section->adviser_id);
        $this->actingAs($adviser)->get(route('attendance.advisory', ['section' => $section->id]))->assertOk()->assertSee(__('advisory.not_taken_text'));
        $students = $section->enrollments()->with('student')->get()->pluck('student')->sortBy('last_name')->values();
        $worst = $students->last();
        foreach (range(1, 3) as $i) {
            AttendanceRecord::create(['student_id' => $worst->id, 'section_id' => $section->id, 'class_subject_id' => $this->class->id, 'date' => today()->subDays($i), 'status' => 'absent']);
        }
        AttendanceRecord::create(['student_id' => $students->first()->id, 'section_id' => $section->id, 'class_subject_id' => $this->class->id, 'date' => today()->subDay(), 'status' => 'late']);
        $this->actingAs($adviser)->get(route('attendance.advisory', ['section' => $section->id]))->assertOk()
            ->assertSeeInOrder([__('advisory.needs_attention'), $worst->full_name, __('advisory.everyone_else')])
            ->assertSee('Absent on 3 days, mostly in '.$this->class->subject->name)
            ->assertSee('1 of '.$students->count().' students needs attention');
        $noSection = User::factory()->create(['role' => 'teacher', 'is_active' => true, 'onboarded_at' => now()]);
        $this->actingAs($noSection)->get(route('attendance.advisory'))->assertOk()->assertSee(__('advisory.no_section'));
    }

    public function test_advisory_opens_on_a_section_with_attendance_and_renders_calm_group_rows(): void
    {
        $section = $this->class->section;
        $student = $section->enrollments()->with('student')->first()->student;
        foreach (range(1, 3) as $i) {
            AttendanceRecord::create(['student_id' => $student->id, 'section_id' => $section->id, 'class_subject_id' => $this->class->id, 'date' => today()->subDays($i), 'status' => 'absent']);
        }
        $admin = User::where('role', 'admin')->firstOrFail();
        $html = $this->actingAs($admin)->get(route('attendance.advisory'))->assertOk()->assertSee(__('advisory.needs_attention'))->getContent();
        $this->assertMatchesRegularExpression('/<option value="'.$section->id.'"\s+selected/', $html);
        $this->assertStringNotContainsString('bg-rose-50/60', $html);
        $this->assertStringNotContainsString('uppercase tracking-wide text-rose-700', $html);
        $adviser = User::findOrFail($section->adviser_id);
        $this->assertSame($section->id, AdvisoryMonitor::defaultSection(Section::all(), $adviser->id, 30)->id);
    }

    public function test_without_a_session_lateness_uses_the_school_grace_setting(): void
    {
        Setting::put('attendance_grace_minutes', '3');
        $slot = $this->class->slots()->orderBy('day_of_week')->first();
        $this->assertNotNull($slot);
        $day = Carbon::parse('2026-11-30')->startOfWeek()->addDays($slot->day_of_week - 1);
        $start = Carbon::parse($day->toDateString().' '.$slot->starts_at);
        $students = $this->class->section->enrollments()->with('student')->get()->pluck('student');
        $this->actingAs($this->teacher);
        $this->assertSame('present', Attendance::checkIn($students[0]->qr_token, $start->copy()->addMinutes(2), $this->class)['status']);
        $this->assertSame('late', Attendance::checkIn($students[1]->qr_token, $start->copy()->addMinutes(5), $this->class)['status']);
    }

    public function test_attendance_forms_join_the_offline_queue(): void
    {
        $this->actingAs($this->teacher)->post(route('class-attendance.start', $this->class), ['grace_minutes' => 5, 'mode' => 'manual']);
        $this->actingAs($this->teacher)->get(route('class-attendance.show', $this->class))->assertOk()->assertSee('data-offline-queue', false)->assertSee('name="taken_on"', false);
    }

    public function test_a_draft_queued_on_another_day_is_refused(): void
    {
        $this->actingAs($this->teacher)->post(route('class-attendance.start', $this->class), ['grace_minutes' => 5, 'mode' => 'manual']);
        $first = $this->class->section->enrollments()->value('student_id');
        $this->actingAs($this->teacher)->post(route('class-attendance.save', $this->class), ['status' => [$first => 'present'], 'taken_on' => today()->subDay()->toDateString()])->assertStatus(422);
        $this->assertSame(0, AttendanceRecord::where('class_subject_id', $this->class->id)->count());
    }

    public function test_timetable_slots_follow_the_schedule_template(): void
    {
        $section = $this->class->section->load('gradeLevel');
        $periods = collect(SchoolDay::periods($section->gradeLevel))->map(fn ($p) => substr($p[0], 0, 5))->all();
        $starts = ScheduleSlot::whereIn('class_subject_id', $section->classSubjects()->pluck('id'))->pluck('starts_at')->map(fn ($t) => substr($t, 0, 5))->unique();
        $this->assertNotEmpty($starts);
        foreach ($starts as $t) {
            $this->assertContains($t, $periods);
        }
    }

    public function test_offline_drafts_are_tied_to_the_teacher_and_reminded_on_every_page(): void
    {
        $page = $this->actingAs($this->teacher)->get(route('class-attendance.show', $this->class))->assertOk();
        $page->assertSee('<meta name="user-id" content="'.$this->teacher->id.'">', false)
            ->assertSee('data-logout', false)
            ->assertSee('only you can send it', false);
        $this->assertSame(1, substr_count($page->getContent(), 'only you can send it'));
        // Another teacher cannot send this teacher's draft.
        $other = User::where('role', Role::TEACHER)->whereKeyNot($this->teacher->id)->first();
        $first = $this->class->section->enrollments()->value('student_id');
        $this->actingAs($this->teacher)->post(route('class-attendance.start', $this->class), ['grace_minutes' => 5, 'mode' => 'manual']);
        $this->actingAs($other)->post(route('class-attendance.save', $this->class), ['status' => [$first => 'present'], 'taken_on' => today()->toDateString()])->assertForbidden();
    }
}
