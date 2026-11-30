<?php

namespace Tests\Feature;

use App\Models\Assignment;
use App\Models\CardImport;
use App\Models\CardPackage;
use App\Models\Certificate;
use App\Models\ClassSubject;
use App\Models\CourseSection;
use App\Models\Department;
use App\Models\ItemPrerequisite;
use App\Models\QuizAttempt;
use App\Models\Submission;
use App\Models\User;
use App\Services\ClassCards;
use App\Services\Quiz;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

class ClassCardsTest extends TestCase
{
    use RefreshDatabase;

    private User $teacher;

    private User $studentUser;

    private ClassSubject $class;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $this->teacher = User::where('email', 'teacher@school.test')->first();
        $this->studentUser = User::where('email', 'student@school.test')->first();
        $this->class = ClassSubject::where('teacher_id', $this->teacher->id)->where('section_id', $this->studentUser->student->currentEnrollment()->section_id)->first();
    }

    private function post_(string $type, string $title, array $extra = []): Assignment
    {
        return Assignment::create(['class_subject_id' => $this->class->id, 'type' => $type, 'title' => $title, 'max_score' => 10, 'due_at' => now()->addWeek()] + $extra);
    }

    public function test_teacher_adds_sections_and_saves_drag_drop_order(): void
    {
        $this->actingAs($this->teacher);
        $this->post(route('class-cards.sections.store', $this->class), ['title' => 'Week 1'])->assertRedirect();
        $this->post(route('class-cards.sections.store', $this->class), ['title' => 'Week 2'])->assertRedirect();
        [$w1, $w2] = CourseSection::where('class_subject_id', $this->class->id)->orderBy('position')->get()->all();
        $a = $this->post_('assignment', 'A');
        $b = $this->post_('assignment', 'B');

        $layout = [['section' => $w2->id, 'items' => [$b->id, $a->id]], ['section' => $w1->id, 'items' => []], ['section' => null, 'items' => []]];
        $this->postJson(route('class-cards.order', $this->class), ['layout' => json_encode($layout)])->assertOk()->assertJson(['ok' => true]);
        $this->assertSame([$w2->id, 0], [$a->fresh()->course_section_id, $b->fresh()->position]);
        $this->assertSame(1, $a->fresh()->position);
        $this->assertLessThan($w1->fresh()->position, $w2->fresh()->position);

        $this->get(route('assignments.class', [$this->class, 'tab' => 'outline']))->assertOk()->assertSee('Week 1')->assertSee('Save order');

        // Posts from another class are refused
        $foreign = Assignment::create(['class_subject_id' => ClassSubject::whereKeyNot($this->class->id)->first()->id, 'type' => 'material', 'title' => 'X']);
        $this->postJson(route('class-cards.order', $this->class), ['layout' => json_encode([['section' => null, 'items' => [$foreign->id]]])])->assertUnprocessable();

        // Removing a section keeps its posts
        $this->delete(route('class-cards.sections.destroy', $w2))->assertRedirect();
        $this->assertNull($a->fresh()->course_section_id);
    }

    public function test_other_teachers_cannot_touch_the_card(): void
    {
        $other = User::factory()->create(['role' => 'teacher', 'is_active' => true, 'onboarded_at' => now()]);
        $a = $this->post_('assignment', 'A');
        $this->actingAs($other);
        $this->post(route('class-cards.sections.store', $this->class), ['title' => 'Mine'])->assertForbidden();
        $this->get(route('class-cards.rules', $a))->assertForbidden();
        $this->get(route('class-cards.export', $this->class))->assertForbidden();
        $this->actingAs($this->studentUser)->post(route('class-cards.sections.store', $this->class), ['title' => 'x'])->assertForbidden();
    }

    public function test_availability_window_and_hidden_sections_are_enforced_on_the_server(): void
    {
        $later = $this->post_('assignment', 'Later work', ['available_from' => now()->addDay()]);
        $closed = $this->post_('assignment', 'Closed work', ['available_until' => now()->subHour()]);
        $hiddenSec = CourseSection::create(['class_subject_id' => $this->class->id, 'title' => 'Draft unit', 'hidden' => true]);
        $hidden = $this->post_('assignment', 'Hidden work', ['course_section_id' => $hiddenSec->id]);

        $this->actingAs($this->studentUser);
        $page = $this->get(route('portal.class', $this->class))->assertOk()->assertSee('Opens')->assertDontSee('Hidden work');
        $this->assertArrayHasKey($later->id, $page->viewData('locks')->all());
        $this->post(route('portal.submit', $later), ['body' => 'hi'])->assertForbidden();
        $this->post(route('portal.submit', $closed), ['body' => 'hi'])->assertForbidden();
        $this->post(route('portal.submit', $hidden), ['body' => 'hi'])->assertNotFound();
        $this->assertSame(0, Submission::whereIn('assignment_id', [$later->id, $closed->id, $hidden->id])->count());
    }

    public function test_prerequisites_lock_until_done_with_minimum_score_and_loops_are_refused(): void
    {
        $first = $this->post_('assignment', 'Lesson 1 task');
        $second = $this->post_('assignment', 'Lesson 2 task');
        $this->actingAs($this->teacher)->put(route('class-cards.rules.save', $second), ['prerequisites' => [$first->id], 'min_percent' => [$first->id => 70]])->assertRedirect();
        $this->assertSame(70, ItemPrerequisite::where('assignment_id', $second->id)->value('min_percent'));
        // A loop: first needs second
        $this->put(route('class-cards.rules.save', $first), ['prerequisites' => [$second->id]])->assertSessionHasErrors('prerequisites');

        $student = $this->studentUser->student;
        $this->actingAs($this->studentUser);
        $this->post(route('portal.submit', $second), ['body' => 'early'])->assertForbidden();
        $this->post(route('portal.submit', $first), ['body' => 'done'])->assertRedirect();
        $this->post(route('portal.submit', $second), ['body' => 'early'])->assertForbidden(); // waiting for a score
        Submission::where('assignment_id', $first->id)->where('student_id', $student->id)->update(['score' => 6]);
        $this->post(route('portal.submit', $second), ['body' => 'early'])->assertForbidden(); // 60% < 70%
        Submission::where('assignment_id', $first->id)->where('student_id', $student->id)->update(['score' => 8]);
        $this->post(route('portal.submit', $second), ['body' => 'now'])->assertRedirect();
        $this->assertTrue(Submission::where('assignment_id', $second->id)->where('student_id', $student->id)->exists());
    }

    public function test_access_code_must_be_entered_before_turning_in(): void
    {
        $a = $this->post_('assignment', 'In-class task');
        $this->actingAs($this->teacher)->put(route('class-cards.rules.save', $a), ['access_code' => 'MANGO42'])->assertRedirect();
        $this->assertNotSame('MANGO42', $a->fresh()->getRawOriginal('access_code'), 'stored encrypted');

        $this->actingAs($this->studentUser);
        $this->get(route('portal.class', $this->class))->assertOk()->assertSee('Access code from your teacher');
        $this->post(route('portal.submit', $a), ['body' => 'x'])->assertForbidden();
        $this->post(route('portal.unlock', $a), ['code' => 'WRONG'])->assertSessionHasErrors('code');
        $this->post(route('portal.unlock', $a), ['code' => 'MANGO42'])->assertSessionHasNoErrors();
        $this->post(route('portal.submit', $a), ['body' => 'x'])->assertRedirect();
    }

    public function test_quiz_attempt_grading_rules_and_cooldown(): void
    {
        $quiz = $this->post_('quiz', 'Retake quiz', ['attempts_allowed' => 0]);
        $make = fn ($no, $score, $review = false) => new QuizAttempt(['attempt_no' => $no, 'score' => $score, 'needs_review' => $review, 'finished_at' => now()]);
        $tries = collect([$make(1, 4), $make(2, 9), $make(3, 6)]);
        foreach (['highest' => 9, 'latest' => 6, 'first' => 4, 'average' => 6.33] as $rule => $expected) {
            $quiz->attempt_grading = $rule;
            $this->assertEquals($expected, Quiz::chosenScore($quiz, $tries)[0], $rule);
        }
        $quiz->attempt_grading = 'average';
        $this->assertNull(Quiz::chosenScore($quiz, collect([$make(1, 4), $make(2, null, true)]))[0], 'average waits for the essay to be checked');

        // Cooldown: the teacher sets it in the quiz builder; a student who just finished must wait
        $quiz->update(['attempt_grading' => 'highest']);
        $this->actingAs($this->teacher)->post("/assignments/{$quiz->id}/quiz/import", ['gift' => 'Sky is blue. {T}'])->assertRedirect();
        $this->put(route('quiz.save', $quiz), ['attempts_allowed' => 0, 'show_results' => 'after_submit', 'attempt_grading' => 'latest', 'attempt_cooldown' => 30,
            'questions' => json_encode($quiz->questions()->get()->map(fn ($q) => ['type' => $q->type, 'text' => $q->text, 'points' => 1, 'data' => $q->data])->all())])->assertRedirect();
        $this->assertSame(['latest', 30], [$quiz->fresh()->attempt_grading, $quiz->fresh()->attempt_cooldown]);

        $this->actingAs($this->studentUser);
        $this->post(route('quiz.start', $quiz))->assertRedirect();
        $attempt = QuizAttempt::where('assignment_id', $quiz->id)->first();
        $this->post(route('quiz.submit', $attempt), ['answers' => []])->assertRedirect();
        $this->post(route('quiz.start', $quiz))->assertSessionHas('error');
        $this->assertSame(1, QuizAttempt::where('assignment_id', $quiz->id)->count());
        $this->get(route('quiz.take', $quiz))->assertOk()->assertSee('You can try again on');
        $this->travel(31)->minutes();
        $this->post(route('quiz.start', $quiz))->assertRedirect();
        $this->assertSame(2, QuizAttempt::where('assignment_id', $quiz->id)->count());
    }

    public function test_certificate_is_issued_when_all_graded_work_meets_the_minimum_and_can_be_verified_and_revoked(): void
    {
        $this->class->assignments()->get()->each->delete();
        $a = $this->post_('assignment', 'Only task');
        $this->actingAs($this->teacher)->post(route('class-cards.certificate', $this->class), ['enabled' => 1, 'min_percent' => 80])->assertRedirect();
        $student = $this->studentUser->student;

        $this->actingAs($this->studentUser);
        $this->get(route('portal.certificate', $this->class))->assertRedirect(route('portal.class', $this->class));
        Submission::create(['assignment_id' => $a->id, 'student_id' => $student->id, 'submitted_at' => now(), 'score' => 7]);
        $this->get(route('portal.certificate', $this->class))->assertRedirect(); // 70% < 80%
        Submission::where('assignment_id', $a->id)->update(['score' => 9]);
        $this->get(route('portal.class', $this->class))->assertOk()->assertSee('Get my certificate');
        $this->get(route('portal.certificate', $this->class))->assertOk()->assertHeader('content-type', 'application/pdf');
        $cert = Certificate::where('student_id', $student->id)->first();
        $this->assertNotNull($cert);
        $this->assertEquals(90, $cert->percent);

        auth()->logout();
        $this->get(route('certificates.verify', ['serial' => $cert->serial]))->assertOk()->assertSee('Valid certificate')
            ->assertSee($student->first_name)->assertDontSee((string) $student->last_name.' completed');
        $this->get(route('certificates.verify', ['serial' => 'EC-AAAA-BBBB']))->assertOk()->assertSee('No certificate has this serial');

        $this->actingAs($this->teacher)->get(route('class-cards.certificates', $this->class))->assertOk()->assertSee($cert->serial);
        $this->post(route('class-cards.certificates.revoke', $cert))->assertRedirect();
        auth()->logout();
        $this->get(route('certificates.verify', ['serial' => $cert->serial]))->assertSee('revoked');
    }

    public function test_export_then_import_needs_approval_from_the_department_head(): void
    {
        $sec = CourseSection::create(['class_subject_id' => $this->class->id, 'title' => 'Unit A']);
        $one = $this->post_('quiz', 'Unit quiz', ['course_section_id' => $sec->id]);
        $one->questions()->create(['position' => 0, 'type' => 'tf', 'text' => 'Water is wet', 'data' => ['answer' => true], 'points' => 1]);
        $two = $this->post_('assignment', 'After quiz', ['course_section_id' => $sec->id, 'position' => 1]);
        ItemPrerequisite::create(['assignment_id' => $two->id, 'requires_assignment_id' => $one->id, 'min_percent' => 50]);

        $this->actingAs($this->teacher);
        $json = $this->get(route('class-cards.export', $this->class))->assertOk()->assertHeader('content-disposition')->json();
        $this->assertSame(ClassCards::FORMAT, $json['format']);
        $this->assertStringNotContainsString($this->studentUser->student->last_name, json_encode($json), 'no student data');
        $pkg = CardPackage::where('created_by', $this->teacher->id)->latest('id')->first();
        $this->assertSame(ClassCards::countItems($json), $pkg->item_count);

        // Bad file is refused
        $this->post(route('class-cards.import', $this->class), ['file' => UploadedFile::fake()->createWithContent('x.json', '{"format":"nope"}')])->assertSessionHasErrors('package');

        // Import into another of this teacher's classes
        $target = ClassSubject::where('teacher_id', $this->teacher->id)->whereKeyNot($this->class->id)->first() ?? $this->class;
        $head = User::factory()->create(['role' => 'head', 'is_active' => true, 'onboarded_at' => now()]);
        $dept = Department::create(['name' => 'Science', 'head_id' => $head->id]);
        $target->subject->update(['department_id' => $dept->id]);
        $before = $target->assignments()->count();
        $this->post(route('class-cards.import', $target), ['package_id' => $pkg->id])->assertRedirect();
        $import = CardImport::latest('id')->first();
        $this->assertSame('pending', $import->status);
        $this->assertSame($before, $target->assignments()->count(), 'nothing applied before approval');

        // The requester can't approve their own import; an unrelated teacher can't either
        $this->post(route('card-imports.decide', $import), ['decision' => 'approve'])->assertForbidden();
        $this->actingAs(User::factory()->create(['role' => 'teacher', 'is_active' => true, 'onboarded_at' => now()]))->post(route('card-imports.decide', $import), ['decision' => 'approve'])->assertForbidden();

        $this->actingAs($head);
        $this->get(route('card-imports.index'))->assertOk()->assertSee($import->title);
        $this->get(route('card-imports.show', $import))->assertOk()->assertSee('Unit quiz');
        $this->post(route('card-imports.decide', $import), ['decision' => 'reject'])->assertSessionHasErrors('note');
        $this->post(route('card-imports.decide', $import), ['decision' => 'approve'])->assertRedirect(route('card-imports.index'));
        $this->assertSame('applied', $import->fresh()->status);
        $this->assertSame($before + $pkg->item_count, $target->assignments()->count());
        $copy = $target->assignments()->where('title', 'After quiz')->latest('id')->first();
        $this->assertSame('Unit A', $copy->courseSection->title);
        $this->assertSame(50, $copy->prerequisites()->first()->min_percent);
        $this->assertSame(1, $target->assignments()->where('title', 'Unit quiz')->latest('id')->first()->questions()->count());
        $this->assertNull($copy->assessment_id, 'imported posts do not count toward grades until the teacher says so');
    }

    public function test_pages_render_for_each_role(): void
    {
        $a = $this->post_('assignment', 'Some task');
        $this->actingAs($this->teacher)->get(route('class-cards.rules', $a))->assertOk()->assertSee('Finish these first');
        $this->actingAs(User::factory()->create(['role' => 'principal', 'is_active' => true, 'onboarded_at' => now()]))->get(route('card-imports.index'))->assertOk()->assertSee('Nothing waiting');
        $this->actingAs($this->studentUser)->get(route('card-imports.index'))->assertForbidden();
        $this->get(route('certificates.verify'))->assertOk();
    }
}
