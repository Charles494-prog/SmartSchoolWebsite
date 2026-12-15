<?php

namespace Tests\Feature;

use App\Models\Assignment;
use App\Models\ClassSubject;
use App\Models\User;
use App\Services\Quiz;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class QuizImportPreviewTest extends TestCase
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

    private function quiz(): Assignment
    {
        $class = ClassSubject::where('teacher_id', $this->teacher->id)->where('section_id', $this->student->student->currentEnrollment()->section_id)->first();
        $this->actingAs($this->teacher)->post('/assignments', ['class_subject_id' => $class->id, 'type' => 'quiz', 'title' => 'Preview quiz', 'due_at' => now()->addDay()->format('Y-m-d H:i'), 'max_score' => 10, 'component' => 'ww', 'term' => 3])->assertRedirect();

        return Assignment::where('title', 'Preview quiz')->latest('id')->first();
    }

    private function preview(Assignment $quiz, string $gift, array $extra = [])
    {
        return $this->actingAs($this->teacher)->postJson("/assignments/{$quiz->id}/quiz/import/preview", ['gift' => $gift] + $extra);
    }

    public function test_good_file_is_previewed_with_types_correct_answers_and_parts_without_saving(): void
    {
        $quiz = $this->quiz();
        $gift = "\$CATEGORY: Identification\n\n::Cap:: Capital? {=Manila ~Cebu ~Davao}\n\nSun rises east. {T}\n\n\$CATEGORY: Math\n\n2+2? {#4}\n\nMatch. {=Earth -> 3rd =Mars -> 4th}\n\nWrite. {}";
        $items = $this->preview($quiz, $gift)->assertOk()->json('items');

        $this->assertCount(5, $items);
        $this->assertSame(['mc', 'tf', 'numeric', 'matching', 'essay'], array_column(array_column($items, 'question'), 'type'));
        $this->assertSame(['Identification', 'Identification', 'Math', 'Math', 'Math'], array_column($items, 'part'));
        $this->assertSame([3, 5, 9, 11, 13], array_column($items, 'line'));
        $this->assertSame([null, null, null, null, null], array_column($items, 'problem'));
        $this->assertSame(100, (int) $items[0]['question']['data']['options'][0]['weight']);
        $this->assertSame(0, (int) $items[0]['question']['data']['options'][1]['weight']);
        $this->assertSame('Cap', $items[0]['question']['title']);
        $this->assertSame(0, $quiz->questions()->count());
        $this->assertNull($quiz->fresh()->quiz_parts);
    }

    public function test_broken_file_lists_line_and_plain_reason(): void
    {
        $quiz = $this->quiz();
        $gift = "Open? {=a ~b\n\nNo right. {~a ~b}\n\nNumber? {#abc}\n\nLoose? =a ~b\n\nStray }\n\nOne pair. {=a -> 1}\n\nEmpty. {=a ~ ~c}";
        $items = $this->preview($quiz, $gift)->assertOk()->json('items');

        $this->assertSame(['no_close', 'no_correct', 'bad_number', 'no_open', 'stray_close', 'few_pairs', 'empty_choice'], array_column($items, 'problem'));
        $this->assertSame([1, 3, 5, 7, 9, 11, 13], array_column($items, 'line'));
        $this->assertSame(__('quizimport.problem.no_close'), $items[0]['reason']);
        $this->assertSame(0, $quiz->questions()->count());
    }

    public function test_mixed_file_and_fixing_one_question_in_place(): void
    {
        $quiz = $this->quiz();
        $items = $this->preview($quiz, "\$CATEGORY: Part A\n\n// note\nGood? {=yes ~no}\n\nBad? {=yes ~no\n\nAlso good {F}")->assertOk()->json('items');
        $this->assertSame([null, 'no_close', null], array_column($items, 'problem'));
        $this->assertSame([4, 6, 8], array_column($items, 'line'));

        $fixed = $this->preview($quiz, 'Bad? {=yes ~no}', ['part' => 'Part A'])->assertOk()->json('items');
        $this->assertCount(1, $fixed);
        $this->assertNull($fixed[0]['problem']);
        $this->assertSame('Part A', $fixed[0]['part']);
        $this->assertSame(0, $quiz->questions()->count());
    }

    public function test_good_questions_match_the_direct_importer(): void
    {
        $gift = "\$CATEGORY: One\n\nA? {=x ~y}\n\n// [keep-order]\nB? {=x ~y ~All of the above}\n\nC {#3..5}";
        $preview = Quiz::previewGift($gift);
        $direct = Quiz::parseGiftWithParts($gift);
        $this->assertSame(array_column($direct, 'question'), array_column($preview, 'question'));
        $this->assertTrue($preview[1]['question']['data']['keep_order']);
    }

    public function test_only_the_owner_can_preview_and_text_is_required(): void
    {
        $quiz = $this->quiz();
        $this->actingAs($this->student)->postJson("/assignments/{$quiz->id}/quiz/import/preview", ['gift' => 'A {T}'])->assertForbidden();
        $this->preview($quiz, '')->assertUnprocessable();
    }

    public function test_editor_shows_the_preview_strings_in_both_languages(): void
    {
        $quiz = $this->quiz();
        $this->actingAs($this->teacher)->get("/assignments/{$quiz->id}/quiz")->assertOk()->assertSee(__('quizimport.check'))->assertSee('gift-import', false);
        $this->assertSame(array_keys(require lang_path('en/quizimport.php')), array_keys(require lang_path('fil/quizimport.php')));
        $this->assertSame(array_keys(__('quizimport.problem', [], 'en')), array_keys(__('quizimport.problem', [], 'fil')));
    }
}
