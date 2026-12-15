<?php

namespace Tests\Feature;

use App\Models\Assignment;
use App\Models\ClassSubject;
use App\Models\QuizAttempt;
use App\Models\User;
use App\Services\Quiz;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class QuizPartsTest extends TestCase
{
    use RefreshDatabase;

    private User $teacher;

    private User $student;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $this->teacher = User::where('email', 'teacher@school.test')->first();
        $this->student = User::where('email', 'student@school.test')->first();
    }

    private function quiz(array $extra = []): Assignment
    {
        $class = ClassSubject::where('teacher_id', $this->teacher->id)->where('section_id', $this->student->student->currentEnrollment()->section_id)->first();
        $this->actingAs($this->teacher)->post('/assignments', ['class_subject_id' => $class->id, 'type' => 'quiz', 'title' => 'Parts quiz', 'due_at' => now()->addDay()->format('Y-m-d H:i'), 'max_score' => 10, 'component' => 'ww', 'term' => 3])->assertRedirect();

        return Assignment::where('title', 'Parts quiz')->latest('id')->first();
    }

    private function q(string $text, int $part, float $points = 1): array
    {
        return ['type' => 'short', 'text' => $text, 'points' => $points, 'data' => ['answers' => [['text' => 'yes', 'weight' => 100]]], 'part' => $part];
    }

    private function save(Assignment $quiz, array $questions, ?array $parts, array $extra = [])
    {
        return $this->actingAs($this->teacher)->put("/assignments/{$quiz->id}/quiz", $extra + [
            'attempts_allowed' => 1, 'show_results' => 'after_submit', 'shuffle_questions' => 0, 'shuffle_answers' => 0,
            'questions' => json_encode($questions), 'parts' => $parts === null ? null : json_encode($parts),
        ]);
    }

    public function test_parts_are_saved_with_their_questions_and_shown_in_the_editor(): void
    {
        $quiz = $this->quiz();
        $this->save($quiz, [$this->q('A', 0), $this->q('B', 1, 2), $this->q('C', 1, 3)], [['name' => 'Identification', 'instructions' => 'Write it.'], ['name' => 'Multiple Choice', 'instructions' => '']], ['quiz_allow_back' => 0])->assertRedirect();
        $quiz->refresh();
        $this->assertSame([['name' => 'Identification', 'instructions' => 'Write it.'], ['name' => 'Multiple Choice', 'instructions' => '']], $quiz->quiz_parts);
        $this->assertFalse($quiz->quiz_allow_back);
        $this->assertSame([0, 1, 1], $quiz->questions()->pluck('part')->all());
        $this->actingAs($this->teacher)->get("/assignments/{$quiz->id}/quiz")->assertOk()->assertSee('Multiple Choice')->assertSee(__('quizparts.add_part'));
    }

    public function test_old_quizzes_without_parts_are_unchanged(): void
    {
        $quiz = $this->quiz();
        $this->save($quiz, [$this->q('A', 0), $this->q('B', 0)], [['name' => '', 'instructions' => '']])->assertRedirect();
        $quiz->refresh();
        $this->assertNull($quiz->quiz_parts);
        $this->assertTrue($quiz->quiz_allow_back);
        $this->assertFalse(Quiz::hasParts($quiz));
        $this->assertCount(1, Quiz::groups($quiz, $quiz->questions));

        $this->actingAs($this->student)->post("/portal/quiz/{$quiz->id}/start")->assertRedirect();
        $this->get("/portal/quiz/{$quiz->id}")->assertOk()->assertSee('Turn in')->assertDontSee(__('quizparts.steps_label'))->assertDontSee(__('quizparts.next'));
        $attempt = QuizAttempt::where('assignment_id', $quiz->id)->first();
        $this->assertSame($quiz->questions()->pluck('id')->all(), $attempt->order);
        [$a, $b] = $quiz->questions()->get()->all();
        $this->post("/portal/quiz-attempts/{$attempt->id}", ['answers' => [$a->id => 'yes', $b->id => 'no']])->assertRedirect();
        $this->assertEquals(5, $attempt->refresh()->score);
    }

    public function test_shuffle_keeps_parts_in_order_and_shuffles_inside_each_part(): void
    {
        $quiz = $this->quiz();
        $questions = [];
        foreach (range(1, 8) as $i) {
            $questions[] = $this->q("P1 $i", 0);
        }
        foreach (range(1, 8) as $i) {
            $questions[] = $this->q("P2 $i", 1);
        }
        $this->save($quiz, $questions, [['name' => 'One', 'instructions' => ''], ['name' => 'Two', 'instructions' => '']], ['shuffle_questions' => 1])->assertRedirect();
        $quiz->refresh()->load('questions');
        $first = $quiz->questions->where('part', 0)->pluck('id')->all();
        $second = $quiz->questions->where('part', 1)->pluck('id')->all();
        $shuffled = false;
        foreach (range(1, 10) as $ignored) {
            $order = Quiz::newOrder($quiz, $quiz->questions);
            $this->assertEqualsCanonicalizing($first, array_slice($order, 0, 8));
            $this->assertEqualsCanonicalizing($second, array_slice($order, 8));
            $shuffled = $shuffled || $order !== array_merge($first, $second);
        }
        $this->assertTrue($shuffled);
    }

    public function test_no_going_back_is_enforced_by_the_server(): void
    {
        $quiz = $this->quiz();
        $this->save($quiz, [$this->q('A', 0), $this->q('B', 1), $this->q('C', 2)], [['name' => 'One', 'instructions' => ''], ['name' => 'Two', 'instructions' => ''], ['name' => 'Three', 'instructions' => '']], ['quiz_allow_back' => 0])->assertRedirect();
        [$a, $b, $c] = $quiz->questions()->get()->all();

        $this->actingAs($this->student)->post("/portal/quiz/{$quiz->id}/start")->assertRedirect();
        $attempt = QuizAttempt::where('assignment_id', $quiz->id)->first();
        $this->get("/portal/quiz/{$quiz->id}")->assertOk()->assertSee(__('quizparts.next'))->assertDontSee('← '.__('quizparts.back'), false);

        $this->post("/portal/quiz-attempts/{$attempt->id}", ['answers' => [$a->id => 'no'], 'part' => 2, 'save_only' => 1])->assertNoContent();
        $this->assertSame(1, $attempt->refresh()->part_reached, 'can only move one part forward at a time');

        $this->post("/portal/quiz-attempts/{$attempt->id}", ['answers' => [$a->id => 'yes', $b->id => 'yes'], 'part' => 0, 'save_only' => 1])->assertNoContent();
        $attempt->refresh();
        $this->assertSame(1, $attempt->part_reached, 'cannot go back');
        $this->assertSame('no', $attempt->answers[$a->id], 'locked part answers cannot change');
        $this->assertSame('yes', $attempt->answers[$b->id]);

        $this->post("/portal/quiz-attempts/{$attempt->id}", ['answers' => [$a->id => 'yes', $b->id => 'yes', $c->id => 'yes']])->assertRedirect();
        $attempt->refresh();
        $this->assertSame('no', $attempt->answers[$a->id]);
        $this->assertEqualsWithDelta(6.67, $attempt->score, 0.01);
    }

    public function test_going_back_is_allowed_by_default_and_answers_survive_a_reload(): void
    {
        $quiz = $this->quiz();
        $this->save($quiz, [$this->q('A', 0), $this->q('B', 1)], [['name' => 'One', 'instructions' => ''], ['name' => 'Two', 'instructions' => '']])->assertRedirect();
        [$a, $b] = $quiz->questions()->get()->all();
        $this->actingAs($this->student)->post("/portal/quiz/{$quiz->id}/start")->assertRedirect();
        $attempt = QuizAttempt::where('assignment_id', $quiz->id)->first();
        $this->post("/portal/quiz-attempts/{$attempt->id}", ['answers' => [$a->id => 'first'], 'part' => 1, 'save_only' => 1])->assertNoContent();
        $this->post("/portal/quiz-attempts/{$attempt->id}", ['answers' => [$a->id => 'changed', $b->id => 'yes'], 'part' => 0, 'save_only' => 1])->assertNoContent();
        $attempt->refresh();
        $this->assertSame(0, $attempt->part_reached);
        $this->assertSame('changed', $attempt->answers[$a->id]);
        $this->get("/portal/quiz/{$quiz->id}")->assertOk()->assertSee('value="changed"', false)->assertSee('Part 1: One')->assertSee('Part 2: Two');
    }

    public function test_score_per_part_is_shown_to_student_and_teacher(): void
    {
        $quiz = $this->quiz();
        $this->save($quiz, [$this->q('A', 0, 2), $this->q('B', 0, 2), $this->q('C', 1, 1)], [['name' => 'Identification', 'instructions' => ''], ['name' => 'Bonus', 'instructions' => '']])->assertRedirect();
        [$a, $b, $c] = $quiz->questions()->get()->all();
        $this->actingAs($this->student)->post("/portal/quiz/{$quiz->id}/start")->assertRedirect();
        $attempt = QuizAttempt::where('assignment_id', $quiz->id)->first();
        $this->post("/portal/quiz-attempts/{$attempt->id}", ['answers' => [$a->id => 'yes', $b->id => 'no', $c->id => 'yes']])->assertRedirect();
        $scores = Quiz::partScores($quiz->refresh(), $quiz->questions()->get(), $attempt->refresh()->marks);
        $this->assertSame([['Part 1: Identification', 2.0, 4.0], ['Part 2: Bonus', 1.0, 1.0]], array_map(fn ($p) => [$p['label'], $p['earned'], $p['total']], $scores));
        $this->get("/portal/quiz/{$quiz->id}")->assertOk()->assertSee(__('quizparts.score_by_part'))->assertSee('2/4');
        $this->actingAs($this->teacher)->get("/assignments/{$quiz->id}/quiz/results")->assertOk()->assertSee('Part 2: Bonus')->assertSee('1/1');
    }

    public function test_gift_export_and_import_keep_parts(): void
    {
        $quiz = $this->quiz();
        $this->save($quiz, [$this->q('A', 0), $this->q('B', 1), $this->q('C', 1)], [['name' => 'Identification', 'instructions' => ''], ['name' => 'Multiple Choice', 'instructions' => '']])->assertRedirect();
        $gift = $this->actingAs($this->teacher)->get("/assignments/{$quiz->id}/quiz/export")->assertOk()->getContent();
        $this->assertStringContainsString('$CATEGORY: Identification', $gift);
        $this->assertStringContainsString('$CATEGORY: Multiple Choice', $gift);

        $copy = $this->quiz();
        $this->post("/assignments/{$copy->id}/quiz/import", ['gift' => $gift])->assertRedirect();
        $copy->refresh();
        $this->assertSame(['Identification', 'Multiple Choice'], array_column($copy->quiz_parts, 'name'));
        $this->assertSame([0, 1, 1], $copy->questions()->pluck('part')->all());

        $this->post("/assignments/{$copy->id}/quiz/import", ['gift' => "\$CATEGORY: \$course\$/top/multiple choice\n\nD {=yes}\n\n\$CATEGORY: Essay\n\nE {}"])->assertRedirect();
        $copy->refresh();
        $this->assertSame(['Identification', 'Multiple Choice', 'Essay'], array_column($copy->quiz_parts, 'name'));
        $this->assertSame([0, 1, 1, 1, 2], $copy->questions()->pluck('part')->all());

        $plain = $this->quiz();
        $this->post("/assignments/{$plain->id}/quiz/import", ['gift' => "X {=yes}\n\nY {T}"])->assertRedirect();
        $this->assertNull($plain->refresh()->quiz_parts);
    }
}
