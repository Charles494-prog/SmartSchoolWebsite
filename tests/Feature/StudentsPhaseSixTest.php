<?php

namespace Tests\Feature;

use App\Models\ClassSubject;
use App\Models\Enrollment;
use App\Models\Room;
use App\Models\RoomBooking;
use App\Models\ScheduleSlot;
use App\Models\Scholarship;
use App\Models\ScholarshipApplication;
use App\Models\SchoolYear;
use App\Models\Student;
use App\Models\User;
use App\Services\Enrollment as EnrollmentService;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class StudentsPhaseSixTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
    }

    private function as(string $email): User
    {
        $u = User::where('email', $email)->firstOrFail();
        $this->actingAs($u);

        return $u;
    }

    public function test_students_hub_shows_counts_and_is_role_restricted(): void
    {
        $this->as('registrar@school.test');
        $this->get(route('students.hub'))->assertOk()->assertSee('Students hub')->assertSee('Enrolled without a section');
        $this->as('teacher@school.test');
        $this->get(route('students.hub'))->assertForbidden();
    }

    public function test_promotion_stepper_previews_without_saving(): void
    {
        $this->as('registrar@school.test');
        $from = SchoolYear::current();
        $to = SchoolYear::create(['name' => 'Next year', 'starts_on' => $from->ends_on->copy()->addMonth(), 'ends_on' => $from->ends_on->copy()->addYear(), 'is_current' => false]);
        $before = Enrollment::where('school_year_id', $from->id)->where('status', 'enrolled')->count();

        $this->get(route('promotion.index'))->assertOk()->assertSee('Which school years?');
        $this->get(route('promotion.index', ['from' => $from->id, 'to' => $to->id]))->assertOk()->assertSee('What will happen')->assertSee('Run promotion');
        $this->get(route('promotion.index', ['from' => $from->id, 'to' => $from->id]))->assertOk()->assertSee('Pick two different school years');

        $p = EnrollmentService::preview($from->id, 75);
        $this->assertSame($before, $p['total']);
        $this->assertSame($before, collect($p['grades'])->sum(fn ($g) => $g['promoted'] + $g['retained'] + $g['graduated']));
        $this->assertSame($before, Enrollment::where('school_year_id', $from->id)->where('status', 'enrolled')->count(), 'preview must not save');
        $this->assertSame(0, Enrollment::where('school_year_id', $to->id)->count());
    }

    public function test_id_cards_render_as_pdf_grid(): void
    {
        $this->as('registrar@school.test');
        $section = Enrollment::whereNotNull('section_id')->first()->section;
        $res = $this->get(route('sections.ids', $section));
        $res->assertOk();
        $this->assertSame('application/pdf', $res->headers->get('content-type'));
        $html = view('pdf.id-card', ['students' => $section->students()->get(), 'enrollments' => []])->render();
        $this->assertStringContainsString('class="sheet"', $html);
        $this->assertStringContainsString('class="slot"', $html);
    }

    public function test_scholarship_apply_review_and_slot_limit(): void
    {
        $s = Scholarship::create(['name' => 'Academic grant', 'slots' => 1, 'is_active' => true]);
        $studentUser = $this->as('student@school.test');
        $student = Student::where('user_id', $studentUser->id)->first();
        $this->get(route('portal.scholarships'))->assertOk()->assertSee('Academic grant');
        $this->post(route('portal.scholarships.apply'), ['scholarship_id' => $s->id, 'student_id' => $student->id, 'reason' => 'Our family needs help with tuition.'])->assertSessionHasNoErrors();
        $this->post(route('portal.scholarships.apply'), ['scholarship_id' => $s->id, 'student_id' => $student->id, 'reason' => 'Again, a second time please.'])->assertSessionHasErrors('scholarship_id');

        // Cannot apply for someone else's child.
        $other = Student::where('id', '!=', $student->id)->first();
        $this->post(route('portal.scholarships.apply'), ['scholarship_id' => $s->id, 'student_id' => $other->id, 'reason' => 'Not my child at all here.'])->assertSessionHasErrors('student_id');

        // Students cannot review.
        $app = ScholarshipApplication::firstOrFail();
        $this->get(route('scholarships.show', $app))->assertForbidden();

        $this->as('registrar@school.test');
        $this->get(route('scholarships.index'))->assertOk()->assertSee($student->full_name);
        $this->get(route('scholarships.show', $app))->assertOk()->assertSee('Our family needs help');
        $this->assertDatabaseHas('audit_logs', ['action' => 'scholarship_view']);
        $this->post(route('scholarships.decide', $app), ['status' => 'approved'])->assertSessionHasNoErrors();
        $this->assertSame('approved', $app->fresh()->status);
        $this->assertSame(1, $studentUser->notifications()->count());

        // Second application cannot be approved past the slot limit.
        $second = ScholarshipApplication::create(['scholarship_id' => $s->id, 'student_id' => $other->id, 'school_year_id' => $app->school_year_id, 'reason' => 'x', 'status' => 'pending']);
        $this->post(route('scholarships.decide', $second), ['status' => 'approved'])->assertSessionHasErrors('status');
        $this->assertSame('pending', $second->fresh()->status);
    }

    public function test_closed_scholarship_refuses_applications_and_withdraw_works(): void
    {
        $closed = Scholarship::create(['name' => 'Old grant', 'is_active' => true, 'closes_on' => now()->subDay()]);
        $open = Scholarship::create(['name' => 'Open grant', 'is_active' => true]);
        $u = $this->as('student@school.test');
        $student = Student::where('user_id', $u->id)->first();
        $this->post(route('portal.scholarships.apply'), ['scholarship_id' => $closed->id, 'student_id' => $student->id, 'reason' => 'Please consider me.'])->assertSessionHasErrors('scholarship_id');
        $this->post(route('portal.scholarships.apply'), ['scholarship_id' => $open->id, 'student_id' => $student->id, 'reason' => 'Please consider me.'])->assertSessionHasNoErrors();
        $app = ScholarshipApplication::firstOrFail();
        $this->post(route('portal.scholarships.withdraw', $app))->assertRedirect();
        $this->assertSame('withdrawn', $app->fresh()->status);
        // Re-applying after withdrawing is allowed.
        $this->post(route('portal.scholarships.apply'), ['scholarship_id' => $open->id, 'student_id' => $student->id, 'reason' => 'Trying again now.'])->assertSessionHasNoErrors();
        $this->assertSame('pending', $app->fresh()->status);
    }

    public function test_room_booking_request_clash_approve_and_cancel(): void
    {
        $room = Room::create(['name' => 'AVR', 'capacity' => 100, 'is_active' => true]);
        $date = now()->next('Monday')->toDateString();
        $teacher = $this->as('teacher@school.test');
        $this->get(route('rooms.bookings'))->assertOk()->assertSee('Request a room');
        $this->post(route('rooms.bookings.store'), ['room_id' => $room->id, 'date' => $date, 'starts_at' => '13:00', 'ends_at' => '15:00', 'purpose' => 'Parents meeting'])->assertSessionHasNoErrors();
        $this->post(route('rooms.bookings.store'), ['room_id' => $room->id, 'date' => $date, 'starts_at' => '14:00', 'ends_at' => '16:00', 'purpose' => 'Club'])->assertSessionHasNoErrors();
        $this->post(route('rooms.bookings.store'), ['room_id' => $room->id, 'date' => $date, 'starts_at' => '15:00', 'ends_at' => '14:00', 'purpose' => 'Bad'])->assertSessionHasErrors('ends_at');
        $this->post(route('rooms.bookings.store'), ['room_id' => $room->id, 'date' => $date, 'starts_at' => '08:00', 'ends_at' => '09:00', 'purpose' => 'Too big', 'attendees' => 500])->assertSessionHasErrors('attendees');
        [$first, $second] = RoomBooking::orderBy('id')->get()->all();

        // Teachers cannot approve.
        $this->post(route('rooms.bookings.decide', $first), ['status' => 'approved'])->assertForbidden();

        $this->as('admin@school.test');
        $this->post(route('rooms.bookings.decide', $first), ['status' => 'approved'])->assertSessionHasNoErrors();
        $this->post(route('rooms.bookings.decide', $second), ['status' => 'approved'])->assertSessionHasErrors('status'); // overlaps the approved one
        $this->assertSame('pending', $second->fresh()->status);
        $this->assertSame(1, $teacher->notifications()->count());

        // A new request over the approved time is refused at once.
        $this->as('teacher@school.test');
        $this->post(route('rooms.bookings.store'), ['room_id' => $room->id, 'date' => $date, 'starts_at' => '14:30', 'ends_at' => '15:30', 'purpose' => 'Clash'])->assertSessionHasErrors('starts_at');
        $this->post(route('rooms.bookings.cancel', $first))->assertRedirect();
        $this->assertSame('cancelled', $first->fresh()->status);

        // Someone else cannot cancel my reservation.
        $this->as('teacher2@school.test');
        $this->post(route('rooms.bookings.cancel', $second))->assertForbidden();
        $this->as('guard@school.test');
        $this->get(route('rooms.bookings'))->assertForbidden();
    }

    public function test_room_booking_refuses_class_time(): void
    {
        $slot = ScheduleSlot::whereNotNull('room')->whereHas('classSubject.section', fn ($q) => $q->where('school_year_id', SchoolYear::current()->id))->first();
        if (! $slot) {
            $cs = ClassSubject::first();
            $room = Room::firstOrCreate(['name' => 'Room X'], ['capacity' => 40, 'is_active' => true]);
            $slot = ScheduleSlot::create(['class_subject_id' => $cs->id, 'day_of_week' => 1, 'starts_at' => '07:30', 'ends_at' => '08:30', 'room' => $room->name]);
        }
        $room = Room::where('name', $slot->room)->first() ?? Room::create(['name' => $slot->room, 'capacity' => 40, 'is_active' => true]);
        $date = now()->addWeek()->startOfWeek()->addDays($slot->day_of_week - 1)->toDateString();
        $this->as('teacher@school.test');
        $this->post(route('rooms.bookings.store'), ['room_id' => $room->id, 'date' => $date, 'starts_at' => substr($slot->starts_at, 0, 5), 'ends_at' => substr($slot->ends_at, 0, 5), 'purpose' => 'Over a class'])
            ->assertSessionHasErrors('starts_at');
    }

    public function test_students_hub_hides_office_only_tools_from_principal_and_dean(): void
    {
        foreach (['principal', 'dean'] as $role) {
            $this->actingAs(User::factory()->create(['role' => $role, 'is_active' => true]));
            $this->get(route('students.hub'))->assertOk()->assertDontSee('Move up a grade')->assertDontSee(route('applications.index'))
                ->assertDontSee(route('allocation.index'))->assertDontSee(route('students.lrn'))->assertSee('Room reservations');
        }
        $this->as('registrar@school.test');
        $this->get(route('students.hub'))->assertSee('Move up a grade')->assertSee(route('applications.index'));
    }
}
