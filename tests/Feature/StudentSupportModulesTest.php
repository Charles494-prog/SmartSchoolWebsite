<?php

namespace Tests\Feature;

use App\Http\Controllers\ConferenceController;
use App\Models\AuditLog;
use App\Models\ClassSubject;
use App\Models\ConferenceSlot;
use App\Models\DisciplineIncident;
use App\Models\Enrollment;
use App\Models\GradeLevel;
use App\Models\Guardian;
use App\Models\ScheduleSlot;
use App\Models\SchoolYear;
use App\Models\Section;
use App\Models\Setting;
use App\Models\Student;
use App\Models\Subject;
use App\Models\Substitution;
use App\Models\TeacherAbsence;
use App\Models\User;
use App\Support\School;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/** Phase 12: teacher substitution, parent-teacher conferences and discipline records. */
class StudentSupportModulesTest extends TestCase
{
    use RefreshDatabase;

    private Section $section;

    private Student $student;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow(Carbon::parse('2026-12-07 07:00:00')); // a Monday
        Setting::put('setup_completed_at', now()->toDateTimeString());
        Setting::put('modules', json_encode(['substitution', 'conferences', 'discipline']));
        $sy = SchoolYear::create(['name' => '2026-2027', 'starts_on' => '2026-06-01', 'ends_on' => '2027-04-30', 'is_current' => true]);
        $g = GradeLevel::create(['name' => 'Grade 7', 'department' => 'jhs', 'sort_order' => 7]);
        $this->section = Section::create(['name' => 'Rizal', 'grade_level_id' => $g->id, 'school_year_id' => $sy->id]);
        $this->student = Student::create(['student_no' => 'S-1', 'first_name' => 'Ana', 'last_name' => 'Cruz', 'sex' => 'female', 'birthdate' => '2013-01-01', 'qr_token' => Str::random(32)]);
        Enrollment::create(['student_id' => $this->student->id, 'school_year_id' => $sy->id, 'grade_level_id' => $g->id, 'section_id' => $this->section->id, 'status' => 'enrolled', 'enrolled_on' => '2026-06-01']);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function user(string $role, array $extra = []): User
    {
        return User::factory()->create(['role' => $role, 'is_active' => true, 'onboarded_at' => now()] + $extra);
    }

    private function klass(User $teacher, string $subject, string $start = '08:00', string $end = '09:00', ?Section $section = null): ClassSubject
    {
        $section ??= $this->section;
        $sub = Subject::create(['code' => Str::upper(Str::random(5)), 'name' => $subject, 'grade_level_id' => $section->grade_level_id]);
        $c = ClassSubject::create(['section_id' => $section->id, 'subject_id' => $sub->id, 'teacher_id' => $teacher->id]);
        ScheduleSlot::create(['class_subject_id' => $c->id, 'day_of_week' => 1, 'starts_at' => $start, 'ends_at' => $end]);

        return $c;
    }

    private function parentOf(Student $s): User
    {
        $p = $this->user('parent');
        $g = Guardian::create(['user_id' => $p->id, 'name' => $p->name]);
        $g->students()->attach($s->id, ['relationship' => 'mother']);

        return $p;
    }

    public function test_modules_go_through_school_allows_and_404_when_off(): void
    {
        $this->assertTrue(School::allows('substitution'));
        Setting::put('modules', json_encode([]));
        $this->assertFalse(School::allows('discipline'));
        $admin = $this->user('admin');
        $this->actingAs($admin)->get(route('substitutions.index'))->assertNotFound();
        $this->actingAs($admin)->get(route('discipline.index'))->assertNotFound();
    }

    public function test_substitution_suggests_free_qualified_teachers_and_substitute_takes_attendance(): void
    {
        $admin = $this->user('admin');
        $absent = $this->user('teacher', ['name' => 'Absent Teacher']);
        $busy = $this->user('teacher', ['name' => 'Busy Teacher']);
        $qualified = $this->user('teacher', ['name' => 'Zed Qualified']);
        $other = $this->user('teacher', ['name' => 'Amy Other']);
        $math = $this->klass($absent, 'Mathematics');
        $other2 = Section::create(['name' => 'Bonifacio', 'grade_level_id' => $this->section->grade_level_id, 'school_year_id' => $this->section->school_year_id]);
        $this->klass($busy, 'Science', '08:00', '09:00', $other2);                // busy at the same time
        $this->klass($qualified, 'Mathematics', '10:00', '11:00', Section::create(['name' => 'Luna', 'grade_level_id' => $this->section->grade_level_id, 'school_year_id' => $this->section->school_year_id]));

        $this->actingAs($admin)->post(route('substitutions.store'), ['teacher_id' => $absent->id, 'date' => '2026-12-07', 'reason' => 'Sick'])->assertRedirect();
        $absence = TeacherAbsence::firstOrFail();
        $page = $this->actingAs($admin)->get(route('substitutions.show', $absence))->assertOk()
            ->assertSee('Zed Qualified')->assertSee('Amy Other')->assertDontSee('Busy Teacher');
        // The qualified teacher is listed before the merely free one.
        $html = $page->getContent();
        $this->assertLessThan(strpos($html, 'Amy Other'), strpos($html, 'Zed Qualified'));

        $slot = $math->slots()->first();
        // A busy teacher is refused on the server.
        $this->actingAs($admin)->post(route('substitutions.assign', [$absence, $slot]), ['substitute_id' => $busy->id])->assertSessionHasErrors('substitute_id');
        $this->actingAs($admin)->post(route('substitutions.assign', [$absence, $slot]), ['substitute_id' => $qualified->id])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('substitutions', ['substitute_id' => $qualified->id, 'class_subject_id' => $math->id]);
        $this->assertSame(1, $qualified->notifications()->count());

        // The substitute can take this class's attendance today; another teacher cannot.
        $this->actingAs($qualified)->get(route('substitutions.mine'))->assertOk()->assertSee('Mathematics');
        $this->actingAs($qualified)->get(route('class-attendance.show', $math))->assertOk();
        $this->actingAs($other)->get(route('class-attendance.show', $math))->assertForbidden();
        $this->actingAs($qualified)->post(route('class-attendance.start', $math), ['grace_minutes' => 10, 'mode' => 'manual'])->assertRedirect();
        $this->actingAs($qualified)->post(route('class-attendance.save', $math), ['status' => [$this->student->id => 'present']])->assertRedirect();
        $this->assertDatabaseHas('attendance_records', ['student_id' => $this->student->id, 'class_subject_id' => $math->id, 'status' => 'present', 'recorded_by' => $qualified->id]);

        // The substitute may also QR-scan for the covered class; another teacher may not.
        $this->actingAs($qualified)->get(route('attendance.scan'))->assertOk()->assertSee('Mathematics');
        $this->actingAs($qualified)->postJson(route('attendance.checkin'), ['code' => $this->student->qr_token, 'class_id' => $math->id])->assertSuccessful();
        $this->actingAs($other)->postJson(route('attendance.checkin'), ['code' => $this->student->qr_token, 'class_id' => $math->id])->assertForbidden();

        // Teachers cannot manage substitutions.
        $this->actingAs($other)->get(route('substitutions.index'))->assertForbidden();
        $this->assertTrue(Substitution::covers($qualified, $math));
    }

    public function test_parent_books_and_cancels_conference_and_gets_reminder(): void
    {
        $teacher = $this->user('teacher', ['name' => 'Ms Reyes']);
        $this->klass($teacher, 'English');
        $parent = $this->parentOf($this->student);

        $this->actingAs($teacher)->post(route('conferences.store'), ['date' => '2026-12-07', 'start' => '15:00', 'minutes' => 20, 'count' => 3, 'location' => 'Room 701'])->assertRedirect();
        $this->assertSame(3, ConferenceSlot::count());
        $this->actingAs($teacher)->get(route('conferences.index'))->assertOk()->assertSee('3:00 PM');
        // Overlapping times are refused.
        $this->actingAs($teacher)->post(route('conferences.store'), ['date' => '2026-12-07', 'start' => '15:10', 'minutes' => 20, 'count' => 1])->assertSessionHasErrors('start');

        $slot = ConferenceSlot::orderBy('starts_at')->first();
        $this->actingAs($parent)->get(route('portal.conferences'))->assertOk()->assertSee('Ms Reyes')->assertSee('3:00 PM');
        $this->actingAs($parent)->post(route('portal.conferences.book', $slot), ['student_id' => $this->student->id, 'topic' => 'Reading'])->assertSessionHasNoErrors();
        $this->assertSame($parent->id, $slot->fresh()->booked_by);
        $this->assertSame(1, $teacher->notifications()->count());

        // A second parent cannot take a booked time; a parent of an unrelated child cannot book this teacher.
        $other = Student::create(['student_no' => 'S-2', 'first_name' => 'Ben', 'last_name' => 'Uy', 'sex' => 'male', 'birthdate' => '2013-01-01', 'qr_token' => Str::random(32)]);
        $stranger = $this->parentOf($other);
        $this->actingAs($stranger)->post(route('portal.conferences.book', ConferenceSlot::orderByDesc('starts_at')->first()), ['student_id' => $other->id])->assertForbidden();
        $this->actingAs($stranger)->post(route('portal.conferences.book', $slot), ['student_id' => $this->student->id])->assertNotFound();
        $this->actingAs($stranger)->post(route('portal.conferences.cancel', $slot))->assertForbidden();

        // Reminder goes out once, to both.
        $this->assertSame(1, ConferenceController::sendReminders());
        $this->assertSame(0, ConferenceController::sendReminders());
        $this->assertSame(1, $parent->notifications()->count());

        $this->actingAs($parent)->post(route('portal.conferences.cancel', $slot))->assertRedirect();
        $this->assertNull($slot->fresh()->booked_by);
        $this->actingAs($teacher)->delete(route('conferences.destroy', $slot))->assertRedirect();
        $this->assertSame(2, ConferenceSlot::count());
    }

    public function test_discipline_is_restricted_logged_and_parents_see_only_resolved_summaries(): void
    {
        $guidance = $this->user('guidance');
        $adviser = $this->user('teacher');
        $this->section->update(['adviser_id' => $adviser->id]);
        $teacher = $this->user('teacher');
        $parent = $this->parentOf($this->student);

        $this->actingAs($guidance)->post(route('discipline.store'), [
            'student_id' => $this->student->id, 'occurred_at' => '2026-12-04 10:00', 'category' => 'fighting',
            'description' => 'Secret narrative about the fight', 'sanction' => 'suspension', 'sanction_from' => '2026-12-08', 'sanction_until' => '2026-12-09',
        ])->assertRedirect();
        $i = DisciplineIncident::firstOrFail();
        // Encrypted at rest and kept out of the audit log.
        $this->assertStringNotContainsString('Secret narrative', (string) DB::table('discipline_incidents')->value('description'));
        $this->assertFalse(AuditLog::where('new_values', 'like', '%Secret narrative%')->exists());

        $this->actingAs($adviser)->get(route('discipline.show', $i))->assertOk()->assertSee('Secret narrative');
        $this->assertTrue(AuditLog::where('action', 'discipline_view')->where('user_id', $adviser->id)->exists());
        $this->actingAs($teacher)->get(route('discipline.show', $i))->assertForbidden();
        $this->actingAs($teacher)->get(route('discipline.index'))->assertForbidden();
        $this->actingAs($this->user('nurse'))->get(route('discipline.index'))->assertForbidden();
        $this->actingAs($this->user('registrar'))->get(route('discipline.index'))->assertForbidden();

        // Parent sees nothing while open.
        $this->actingAs($parent)->get(route('portal.discipline'))->assertOk()->assertDontSee('Fighting');
        $this->actingAs($guidance)->post(route('discipline.resolve', $i), ['parent_summary' => 'Talked with both students; two-day suspension served.'])->assertRedirect();
        $this->actingAs($parent)->get(route('portal.discipline'))->assertOk()->assertSee('Fighting')->assertSee('two-day suspension')->assertDontSee('Secret narrative');
        // A parent of another child sees nothing.
        $other = Student::create(['student_no' => 'S-3', 'first_name' => 'Cy', 'last_name' => 'Lim', 'sex' => 'male', 'birthdate' => '2013-01-01', 'qr_token' => Str::random(32)]);
        $this->actingAs($this->parentOf($other))->get(route('portal.discipline'))->assertOk()->assertDontSee('Fighting');
        $this->actingAs($parent)->get(route('discipline.show', $i))->assertForbidden();

        // Only guidance/admin delete.
        $this->actingAs($adviser)->delete(route('discipline.destroy', $i))->assertForbidden();
        $this->actingAs($guidance)->delete(route('discipline.destroy', $i))->assertRedirect();
        $this->assertSame(0, DisciplineIncident::count());
    }

    public function test_pages_render_for_each_role(): void
    {
        $admin = $this->user('admin');
        $this->actingAs($admin)->get(route('substitutions.index'))->assertOk();
        $this->actingAs($admin)->get(route('discipline.index'))->assertOk();
        $this->actingAs($admin)->get(route('discipline.create'))->assertOk();
        $this->actingAs($admin)->get('/dashboard')->assertOk()->assertSee('Substitutes');
        $this->actingAs($this->user('guidance'))->get('/dashboard')->assertOk()->assertSee('Discipline');
        $this->actingAs($this->user('teacher'))->get(route('conferences.index'))->assertOk();
        $this->actingAs($this->parentOf($this->student))->get(route('portal.conferences'))->assertOk();
    }

    public function test_conference_times_reject_past_dates_and_times(): void
    {
        $teacher = $this->user('teacher');
        $this->actingAs($teacher)->post(route('conferences.store'), ['date' => '2026-12-06', 'start' => '15:00', 'minutes' => 20, 'count' => 1])->assertSessionHasErrors('date');
        $this->actingAs($teacher)->post(route('conferences.store'), ['date' => '2026-12-07', 'start' => '06:00', 'minutes' => 20, 'count' => 1])->assertSessionHasErrors('start');
        $this->assertSame(0, ConferenceSlot::count());
    }

    public function test_conference_times_cannot_overlap_the_teachers_classes(): void
    {
        $teacher = $this->user('teacher');
        $this->klass($teacher, 'English', '14:00', '15:00'); // Mondays
        // 2026-12-07 is a Monday: 13:20 + 3×20 min runs into the 2:00 PM class.
        $this->actingAs($teacher)->post(route('conferences.store'), ['date' => '2026-12-07', 'start' => '13:20', 'minutes' => 20, 'count' => 3])
            ->assertSessionHasErrors(['start' => 'That overlaps your English class (2:00 PM–3:00 PM). Pick a time outside your classes.']);
        // Ends exactly when the class starts: fine. Tuesday at the same time: fine.
        $this->actingAs($teacher)->post(route('conferences.store'), ['date' => '2026-12-07', 'start' => '13:00', 'minutes' => 20, 'count' => 3])->assertSessionHasNoErrors()->assertSessionHas('ok', '3 conference times opened from 1:00 PM.');
        $this->actingAs($teacher)->post(route('conferences.store'), ['date' => '2026-12-08', 'start' => '14:00', 'minutes' => 30, 'count' => 2])->assertSessionHasNoErrors();
        $this->assertSame(5, ConferenceSlot::count());
    }

    public function test_conference_page_has_live_preview_and_helpful_empty_state(): void
    {
        $teacher = $this->user('teacher');
        $this->klass($teacher, 'Science', '10:00', '11:00');
        $this->actingAs($teacher)->get(route('conferences.index'))->assertOk()
            ->assertSee('No conference times yet')->assertSee('Parents of students you teach can then book one')
            ->assertSee('Preview')->assertSee('x-model="start"', false)->assertSee('Science');
    }
}
