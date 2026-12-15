<?php

namespace Tests\Feature;

use App\Models\Application;
use App\Models\Enrollment;
use App\Models\FeeItem;
use App\Models\GradeLevel;
use App\Models\SchoolYear;
use App\Models\Student;
use App\Models\User;
use App\Services\Billing;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class RemainingFixesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
    }

    public function test_payment_errors_return_to_the_account_after_a_chat_poll(): void
    {
        $cashier = User::where('email', 'cashier@school.test')->first();
        $e = Enrollment::whereHas('account')->first();
        $this->actingAs($cashier)->get(route('finance.show', $e))->assertOk();
        $this->getJson(route('chat.index'))->assertOk();
        $this->post(route('finance.pay', $e), ['amount' => 99999999, 'method' => 'cash'])
            ->assertRedirect(route('finance.show', $e))->assertSessionHasErrors('amount');
    }

    public function test_school_year_step_accepts_its_own_defaults(): void
    {
        $admin = User::where('email', 'admin@school.test')->first();
        $sy = SchoolYear::current();
        $sy->update(['enrollment_opens_on' => null]);
        $page = $this->actingAs($admin)->get(route('setup.wizard', 'year'))->assertOk()->getContent();
        preg_match('/name="enrollment_opens_on"[^>]*value="([^"]+)"/', $page, $m);
        $this->assertNotEmpty($m);
        $this->assertLessThanOrEqual($sy->starts_on->toDateString(), $m[1]);
        $this->post(route('setup.save', 'year'), ['name' => $sy->name, 'enrollment_opens_on' => $m[1], 'starts_on' => $sy->starts_on->toDateString(), 'ends_on' => $sy->ends_on->toDateString()])
            ->assertSessionHasNoErrors();
        $this->post(route('setup.save', 'year'), ['name' => $sy->name, 'enrollment_opens_on' => $sy->starts_on->copy()->addDay()->toDateString(), 'starts_on' => $sy->starts_on->toDateString(), 'ends_on' => $sy->ends_on->toDateString()])
            ->assertSessionHasErrors(['enrollment_opens_on' => 'Registration has to open on or before the first day of classes.']);
    }

    public function test_student_admitted_today_is_not_overdue(): void
    {
        $sy = SchoolYear::current();
        $this->travelTo($sy->starts_on->copy()->addMonths(6));
        $st = Student::create(['student_no' => 'T-NEW-1', 'first_name' => 'Ana', 'last_name' => 'Cruz', 'sex' => 'Female', 'birthdate' => '2013-01-01', 'qr_token' => Str::random(32)]);
        $e = Enrollment::create(['student_id' => $st->id, 'school_year_id' => $sy->id, 'grade_level_id' => GradeLevel::where('name', 'Grade 7')->value('id'), 'enrolled_on' => now(), 'status' => 'enrolled']);
        $a = Billing::assess($e, 'quarterly');
        $this->assertSame(0.0, $a->overdueAmount());
        $this->assertSame(today()->toDateString(), $a->installments->first()->due_on->toDateString());
        $this->actingAs(User::where('email', 'cashier@school.test')->first())->get(route('finance.show', $e))->assertOk()->assertSee('Nothing overdue')->assertDontSee('days overdue');
    }

    public function test_demo_school_charges_tuition_on_every_level(): void
    {
        $sy = SchoolYear::current();
        foreach (GradeLevel::all() as $gl) {
            $this->assertTrue(FeeItem::where('school_year_id', $sy->id)->where('grade_level_id', $gl->id)->where('category', 'tuition')->exists(), $gl->name);
        }
        $this->assertSame(0, Enrollment::where('school_year_id', $sy->id)->whereHas('account', fn ($q) => $q->where('net_amount', '<=', 0))->count());
    }

    public function test_balance_list_leaves_out_students_without_fees(): void
    {
        $sy = SchoolYear::current();
        $st = Student::create(['student_no' => 'T-NEW-2', 'first_name' => 'Zed', 'last_name' => 'Aaa', 'sex' => 'Male', 'birthdate' => '2013-01-01', 'qr_token' => Str::random(32)]);
        Enrollment::create(['student_id' => $st->id, 'school_year_id' => $sy->id, 'grade_level_id' => GradeLevel::first()->id, 'enrolled_on' => now(), 'status' => 'enrolled']);
        $cashier = User::where('email', 'cashier@school.test')->first();
        $this->actingAs($cashier)->get(route('finance.index'))->assertOk()->assertDontSee('Aaa, Zed');
        $this->get(route('finance.index', ['filter' => 'unassessed']))->assertOk()->assertSee('Aaa, Zed');
    }

    public function test_zero_fee_account_does_not_say_fully_paid(): void
    {
        $sy = SchoolYear::current();
        $gl = GradeLevel::where('name', 'Grade 3')->first();
        FeeItem::where('school_year_id', $sy->id)->where(fn ($q) => $q->where('grade_level_id', $gl->id)->orWhereNull('grade_level_id'))->delete();
        $st = Student::create(['student_no' => 'T-NEW-3', 'first_name' => 'Zero', 'last_name' => 'Fee', 'sex' => 'Male', 'birthdate' => '2016-01-01', 'qr_token' => Str::random(32)]);
        $e = Enrollment::create(['student_id' => $st->id, 'school_year_id' => $sy->id, 'grade_level_id' => $gl->id, 'enrolled_on' => now(), 'status' => 'enrolled']);
        Billing::assess($e, 'full');
        $this->actingAs(User::where('email', 'cashier@school.test')->first())->get(route('finance.show', $e))->assertOk()
            ->assertSee('No fees are set for Grade 3 yet')->assertDontSee('Fully paid.');
    }

    public function test_current_year_is_not_listed_as_previous(): void
    {
        $parent = User::where('email', 'parent@school.test')->first();
        $this->actingAs($parent)->get('/portal/grades')->assertOk()->assertDontSee('Previous school years');
    }

    public function test_rejected_scores_are_not_left_in_the_gradebook(): void
    {
        $teacher = User::where('email', 'teacher@school.test')->first();
        $class = $teacher->classSubjects()->get()->first(fn ($c) => ! $c->isLocked(2) && $c->assessments()->where('term', 2)->exists());
        $a = $class->assessments()->where('term', 2)->first();
        $sid = $class->section->students()->value('students.id');
        $page = $this->actingAs($teacher)->from(route('gradebook.show', [$class, 'term' => 2]))->followingRedirects()
            ->post(route('gradebook.scores', $class), ['term' => 2, 'scores' => [$a->id => [$sid => '999']]])
            ->assertOk()->getContent();
        $this->assertDoesNotMatchRegularExpression('/name="scores\['.$a->id.'\]\['.$sid.'\]" value="999"/', $page);
        $this->assertStringContainsString('"999" not saved', $page);
    }

    public function test_whole_application_row_is_a_link(): void
    {
        $app = Application::first();
        $this->actingAs(User::where('email', 'registrar@school.test')->first())->get(route('applications.index'))->assertOk()
            ->assertSee('after:absolute after:inset-0', false)->assertSee(route('applications.show', $app), false);
    }

    public function test_public_application_errors_use_plain_words(): void
    {
        $this->post(route('apply.store'), ['applicant_type' => 'transferee'])
            ->assertSessionHasErrors(['previous_school' => 'Enter the school the student is transferring from.', 'first_name' => "Enter the student's first name."]);
        app()->setLocale('fil');
        $this->assertSame('Ilagay ang paaralang pinanggalingan ng estudyante.', __('apply.errors')['previous_school.required_if']);
        $this->assertSame(array_keys(trans('apply.errors', [], 'en')), array_keys(trans('apply.errors', [], 'fil')));
    }
}
