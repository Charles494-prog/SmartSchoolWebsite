<?php

namespace Tests\Feature;

use App\Models\Assignment;
use App\Models\ClassSubject;
use App\Models\QuizAttempt;
use App\Models\User;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class QuizLockInTest extends TestCase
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

    private function quiz(?int $limit = null): Assignment
    {
        $class = ClassSubject::where('teacher_id', $this->teacher->id)->where('section_id', $this->student->student->currentEnrollment()->section_id)->first();
        $this->actingAs($this->teacher)->post('/assignments', ['class_subject_id' => $class->id, 'type' => 'quiz', 'title' => 'Lock quiz', 'due_at' => now()->addDay()->format('Y-m-d H:i'), 'max_score' => 10, 'component' => 'ww', 'term' => 3])->assertRedirect();
        $quiz = Assignment::where('title', 'Lock quiz')->latest('id')->first();
        $this->put("/assignments/{$quiz->id}/quiz", ['attempts_allowed' => 1, 'show_results' => 'after_submit', 'shuffle_questions' => 0, 'shuffle_answers' => 0, 'time_limit' => $limit,
            'questions' => json_encode([['type' => 'short', 'text' => 'Say yes', 'points' => 1, 'data' => ['answers' => [['text' => 'yes', 'weight' => 100]]], 'part' => 0]])])->assertRedirect();

        return $quiz->refresh();
    }

    private function started(?int $limit = null): array
    {
        $quiz = $this->quiz($limit);
        $this->actingAs($this->student)->post("/portal/quiz/{$quiz->id}/start")->assertRedirect();

        return [$quiz, QuizAttempt::where('assignment_id', $quiz->id)->first()];
    }

    public function test_take_page_is_a_focused_exam_layout_without_chat_or_sidebar(): void
    {
        [$quiz] = $this->started();
        $this->get("/portal/quiz/{$quiz->id}")->assertOk()
            ->assertSee('data-focus-layout', false)->assertSee(__('quizlock.note'))->assertSee('beforeunload', false)
            ->assertDontSee('app-sidebar', false)->assertDontSee('chatBox(', false)->assertSee('data-quiz-logout', false)->assertSee(__('quizlock.logout_confirm'));
    }

    public function test_other_pages_redirect_back_to_the_open_quiz(): void
    {
        [$quiz] = $this->started();
        $this->get('/dashboard')->assertRedirect(route('quiz.take', $quiz))->assertSessionHas('quiz_lock', __('quizlock.redirected'));
        $this->get("/portal/quiz/{$quiz->id}")->assertOk()->assertSee('data-lock-banner', false)->assertSee(__('quizlock.redirected'));
        $this->getJson('/notifications')->assertStatus(409)->assertJsonPath('redirect', route('quiz.take', $quiz));
    }

    public function test_quiz_routes_autosave_and_logout_still_work(): void
    {
        [$quiz, $attempt] = $this->started();
        $q = $quiz->questions()->first();
        $this->postJson("/portal/quiz-attempts/{$attempt->id}", ['answers' => [$q->id => 'yes'], 'save_only' => 1])->assertNoContent();
        $this->post('/logout')->assertRedirect();
        $this->assertGuest();
    }

    public function test_after_turning_in_pages_open_again(): void
    {
        [$quiz, $attempt] = $this->started();
        $this->post("/portal/quiz-attempts/{$attempt->id}", ['answers' => []])->assertRedirect(route('quiz.take', $quiz));
        $this->get('/portal')->assertOk();
    }

    public function test_teachers_are_never_redirected(): void
    {
        $this->started();
        $this->actingAs($this->teacher)->get('/dashboard')->assertOk();
    }

    public function test_leaving_the_page_is_logged_and_shown_to_the_teacher(): void
    {
        [$quiz, $attempt] = $this->started();
        $this->post(route('quiz.away', $attempt), ['seconds' => 42])->assertNoContent();
        $this->post(route('quiz.away', $attempt), ['seconds' => 75])->assertNoContent();
        $this->post(route('quiz.away', $attempt), ['seconds' => 'x'])->assertSessionHasErrors('seconds');
        $log = $attempt->refresh()->away_log;
        $this->assertCount(2, $log);
        $this->assertSame(42, $log[0]['seconds']);
        $this->post("/portal/quiz-attempts/{$attempt->id}", ['answers' => []]);
        $this->post(route('quiz.away', $attempt), ['seconds' => 5])->assertForbidden();
        $this->actingAs($this->teacher)->get("/assignments/{$quiz->id}/quiz/results")->assertOk()
            ->assertSee(trans_choice('quizlock.away_count', 2))->assertSee(__('quizlock.minutes', ['m' => 1, 's' => 15]))->assertSee(__('quizlock.seconds', ['n' => 42]));
    }

    public function test_time_limit_is_visible_in_editor_and_expired_attempts_unlock_and_turn_in(): void
    {
        [$quiz, $attempt] = $this->started(5);
        $this->assertSame(5, $quiz->time_limit);
        $this->actingAs($this->teacher)->get("/assignments/{$quiz->id}/quiz")->assertOk()->assertSee('data-time-limit', false)->assertSee(__('quizlock.time_limit_help'));
        $this->actingAs($this->student)->get("/portal/quiz/{$quiz->id}")->assertOk()->assertSee((string) ($attempt->deadline()->timestamp * 1000), false);
        $this->get('/dashboard')->assertRedirect(route('quiz.take', $quiz));
        $this->travel(6)->minutes();
        $this->get('/portal')->assertOk();
        $this->assertNotNull($attempt->refresh()->finished_at);
    }
}
