<?php

namespace Tests\Feature;

use App\Models\Assignment;
use App\Models\ClassSubject;
use App\Models\User;
use App\Services\Quiz;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class QuizKeepOrderTest extends TestCase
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
        $this->actingAs($this->teacher)->post('/assignments', ['class_subject_id' => $class->id, 'type' => 'quiz', 'title' => 'Order quiz', 'due_at' => now()->addDay()->format('Y-m-d H:i'), 'max_score' => 10, 'component' => 'ww', 'term' => 3])->assertRedirect();

        return Assignment::where('title', 'Order quiz')->latest('id')->first();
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

    private function mc(string $text, bool $keep): array
    {
        $opts = array_map(fn ($t) => ['text' => $t, 'weight' => $t === 'All of the above' ? 100 : 0, 'feedback' => null], ['Red', 'Blue', 'Green', 'Yellow', 'Pink', 'Gray', 'Black', 'All of the above']);

        return ['type' => 'mc', 'text' => $text, 'points' => 1, 'data' => ['options' => $opts] + ($keep ? ['keep_order' => true] : []), 'part' => 0];
    }

    public function test_keep_order_is_saved_and_shown_in_the_editor(): void
    {
        $quiz = $this->quiz();
        $this->save($quiz, [$this->mc('Kept', true), $this->mc('Mixed', false)], null, ['shuffle_answers' => 1])->assertRedirect();
        [$a, $b] = $quiz->questions()->get()->all();
        $this->assertTrue($a->data['keep_order']);
        $this->assertArrayNotHasKey('keep_order', $b->data);
        $this->actingAs($this->teacher)->get("/assignments/{$quiz->id}/quiz")->assertOk()->assertSee(__('quizchoices.keep_order'));
    }

    public function test_take_keeps_order_only_for_marked_questions(): void
    {
        $quiz = $this->quiz();
        $this->save($quiz, [$this->mc('Kept', true), $this->mc('Mixed', false)], null, ['shuffle_answers' => 1])->assertRedirect();
        $this->actingAs($this->student)->post("/portal/quiz/{$quiz->id}/start")->assertRedirect();
        $res = $this->get("/portal/quiz/{$quiz->id}")->assertOk();
        $qs = $res->viewData('questions')->keyBy('text');
        $this->assertNull($qs['Kept']->optionOrder);
        $this->assertNotNull($qs['Mixed']->optionOrder);
        $this->assertNotSame(range(0, 7), $qs['Mixed']->optionOrder);
        $res->assertSeeInOrder(['Kept', 'Red', 'Blue', 'Green', 'Yellow', 'Pink', 'Gray', 'Black', 'All of the above', 'Mixed']);
    }

    public function test_without_quiz_shuffle_nothing_changes(): void
    {
        $quiz = $this->quiz();
        $this->save($quiz, [$this->mc('Kept', true), $this->mc('Mixed', false)], null)->assertRedirect();
        $this->actingAs($this->student)->post("/portal/quiz/{$quiz->id}/start")->assertRedirect();
        $qs = $this->get("/portal/quiz/{$quiz->id}")->assertOk()->viewData('questions');
        $this->assertTrue($qs->every(fn ($q) => $q->optionOrder === null));
    }

    public function test_gift_round_trip_keeps_the_switch(): void
    {
        $quiz = $this->quiz();
        $this->save($quiz, [$this->mc('Kept', true), $this->mc('Mixed', false)], null)->assertRedirect();
        $gift = Quiz::toGift($quiz->load('questions'));
        $this->assertSame(1, substr_count($gift, '// [keep-order]'));
        $parsed = Quiz::parseGift($gift);
        $this->assertCount(2, $parsed);
        $this->assertTrue($parsed[0]['data']['keep_order']);
        $this->assertArrayNotHasKey('keep_order', $parsed[1]['data']);
        $this->assertSame('Kept', $parsed[0]['text']);
    }

    public function test_plain_comments_do_not_keep_order(): void
    {
        $parsed = Quiz::parseGift("// just a note\nPick one {=A ~B ~C}\n\n// [keep-order]\nPick again {=A ~B ~All of the above}");
        $this->assertArrayNotHasKey('keep_order', $parsed[0]['data']);
        $this->assertTrue($parsed[1]['data']['keep_order']);
    }
}
