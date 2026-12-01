<?php

namespace Tests\Feature;

use App\Models\Course;
use App\Models\CourseOffering;
use App\Models\Curriculum;
use App\Models\Enlistment;
use App\Models\Enrollment;
use App\Models\GradeLevel;
use App\Models\Program;
use App\Models\SchoolYear;
use App\Models\Setting;
use App\Models\User;
use App\Services\CollegeEnlistment;
use App\Services\Seats;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CollegeTest extends TestCase
{
    use RefreshDatabase;

    protected Program $program;

    protected Enrollment $enrollment;

    protected Curriculum $curriculum;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->seed(DemoSeeder::class);
        Setting::put('divisions', json_encode(['basic', 'tertiary']));
        $this->program = Program::create(['code' => 'BSIT', 'name' => 'BS Information Technology', 'years' => 4]);
        $level = GradeLevel::create(['name' => 'BSIT – 1st Year', 'department' => 'college', 'sort_order' => 99]);
        $this->curriculum = Curriculum::create(['program_id' => $this->program->id, 'name' => 'CMO 25', 'effective_year' => 2026]);
        $this->enrollment = Enrollment::firstOrFail();
        $this->enrollment->update(['grade_level_id' => $level->id, 'section_id' => null, 'program_id' => $this->program->id, 'curriculum_id' => $this->curriculum->id]);
        Course::create(['code' => 'IT101', 'title' => 'Intro to Computing', 'lecture_units' => 2, 'lab_units' => 1]);
        $this->actingAs(User::where('email', 'admin@school.test')->firstOrFail());
    }

    public function test_every_college_page_renders(): void
    {
        $this->get(route('college.settings'))->assertOk()->assertSee('Term system');
        $this->get(route('college.students'))->assertOk()->assertSee('BSIT');
        $this->get(route('college.enrollment', $this->enrollment))->assertOk()->assertSee('Enlisted courses');
        $this->get(route('college.builder', $this->curriculum))->assertOk()->assertSee('IT101');
    }

    public function test_builder_saves_and_clears(): void
    {
        $c = Course::firstWhere('code', 'IT101');
        $this->post(route('college.builder.save', $this->curriculum), ['items' => [['course_id' => $c->id, 'year' => 1, 'term' => 1]]])->assertSessionHasNoErrors();
        $this->assertSame(1, $this->curriculum->items()->count());
        $this->post(route('college.builder.save', $this->curriculum), [])->assertSessionHasNoErrors();
        $this->assertSame(0, $this->curriculum->items()->count());
    }

    public function test_pages_404_without_college_division(): void
    {
        Setting::put('divisions', json_encode(['basic']));
        $this->get(route('college.students'))->assertNotFound();
    }

    private function offering(array $o = []): CourseOffering
    {
        return CourseOffering::create($o + ['course_id' => Course::firstWhere('code', 'IT101')->id, 'school_year_id' => $this->enrollment->school_year_id, 'term' => 1, 'code' => 'BSIT 1-A', 'capacity' => 1]);
    }

    /** A second college enrollment for another student in the same school year. */
    private function otherEnrollment(): Enrollment
    {
        $other = Enrollment::where('school_year_id', $this->enrollment->school_year_id)->where('id', '!=', $this->enrollment->id)->firstOrFail();
        $other->update(['grade_level_id' => $this->enrollment->grade_level_id, 'section_id' => null, 'program_id' => $this->program->id]);

        return $other;
    }

    public function test_offerings_page_create_and_delete(): void
    {
        $this->get(route('college.offerings'))->assertOk()->assertSee('No classes for this term');
        $c = Course::firstWhere('code', 'IT101');
        $this->post(route('college.offerings.store'), ['course_id' => $c->id, 'term' => 1, 'code' => 'BSIT 1-A', 'capacity' => 30, 'days' => 'mwf', 'starts_at' => '08:00', 'ends_at' => '09:00'])->assertSessionHasNoErrors();
        $o = CourseOffering::firstOrFail();
        $this->assertSame('MWF', $o->days);
        $this->assertSame(SchoolYear::current()->id, $o->school_year_id);
        $this->get(route('college.offerings', ['term' => 1]))->assertOk()->assertSee('BSIT 1-A')->assertSee('30 of 30 seats left');
        $this->post(route('college.offerings.store'), ['course_id' => $c->id, 'term' => 1, 'code' => 'X', 'capacity' => 30, 'days' => 'XYZ', 'starts_at' => '09:00', 'ends_at' => '08:00'])->assertSessionHasErrors(['days', 'ends_at']);
        $this->delete(route('college.offerings.destroy', $o))->assertSessionHasNoErrors();
        $this->assertModelMissing($o);
    }

    public function test_full_class_wait_lists_and_drop_promotes(): void
    {
        $o = $this->offering();
        $this->post(route('college.enrollment.enlist', $this->enrollment), ['course_offering_id' => $o->id])->assertSessionHasNoErrors();
        $first = Enlistment::where('enrollment_id', $this->enrollment->id)->firstOrFail();
        $this->assertSame('enlisted', $first->status);
        $this->assertSame(1, $o->fresh()->taken);

        $other = $this->otherEnrollment();
        $this->post(route('college.enrollment.enlist', $other), ['course_offering_id' => $o->id])->assertSessionHas('ok', __('college.waitlisted_ok'));
        $waiting = Enlistment::where('enrollment_id', $other->id)->firstOrFail();
        $this->assertSame('waitlisted', $waiting->status);
        $this->assertSame(1, $o->fresh()->taken);

        $this->delete(route('college.enrollment.drop', [$this->enrollment, $first]))->assertSessionHasNoErrors();
        $this->assertSame('enlisted', $waiting->fresh()->status);
        $this->assertSame(1, $o->fresh()->taken);
    }

    public function test_seats_are_never_oversold(): void
    {
        $o = $this->offering(['capacity' => 2]);
        $this->assertTrue(Seats::take($o));
        $this->assertTrue(Seats::take($o)); // stale model still says taken = 0
        $this->assertFalse(Seats::take($o));
        $this->assertSame(2, $o->fresh()->taken);
    }

    public function test_dropping_a_wait_listed_student_keeps_seat_count(): void
    {
        $o = $this->offering();
        CollegeEnlistment::enlist($this->enrollment, $o);
        $w = CollegeEnlistment::enlist($this->otherEnrollment(), $o);
        $this->delete(route('college.enrollment.drop', [$w->enrollment, $w]))->assertSessionHasNoErrors();
        $this->assertSame(1, $o->fresh()->taken);
    }

    public function test_schedule_conflict_is_refused(): void
    {
        $a = $this->offering(['capacity' => 5, 'days' => 'MW', 'starts_at' => '08:00', 'ends_at' => '09:30']);
        $c2 = Course::create(['code' => 'IT102', 'title' => 'Programming', 'lecture_units' => 3]);
        $b = $this->offering(['course_id' => $c2->id, 'code' => 'BSIT 1-B', 'capacity' => 5, 'days' => 'W', 'starts_at' => '09:00', 'ends_at' => '10:00']);
        $this->post(route('college.enrollment.enlist', $this->enrollment), ['course_offering_id' => $a->id])->assertSessionHasNoErrors();
        $this->post(route('college.enrollment.enlist', $this->enrollment), ['course_offering_id' => $b->id])->assertSessionHasErrors('course_offering_id');
        $this->assertSame(0, $b->fresh()->taken);
    }

    public function test_approval_flow_adviser_then_dean(): void
    {
        $this->program->update(['approval' => 'both']);
        $o = $this->offering(['capacity' => 5]);
        $x = CollegeEnlistment::enlist($this->enrollment->fresh(), $o);
        $this->assertSame(['pending', 'adviser'], [$x->status, $x->approval_step]);
        $this->post(route('college.enrollment.approve', [$this->enrollment, $x]))->assertSessionHasNoErrors();
        $this->assertSame('dean', $x->fresh()->approval_step);
        $this->post(route('college.enrollment.approve', [$this->enrollment, $x]))->assertSessionHasNoErrors();
        $this->assertSame('enlisted', $x->fresh()->status);
        $this->get(route('college.enrollment', $this->enrollment))->assertOk()->assertSee('BSIT 1-A');
    }

    public function test_filipino_strings_match_english_keys(): void
    {
        $this->assertSame(array_keys(require lang_path('en/college.php')), array_keys(require lang_path('fil/college.php')));
    }
}
