<?php

namespace Tests\Feature;

use App\Models\ClassSubject;
use App\Models\Section;
use App\Models\User;
use App\Services\Honors;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class HonorsJourneyTest extends TestCase
{
    use RefreshDatabase;

    private Section $section;

    private User $teacher;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $this->teacher = User::where('email', 'teacher@school.test')->first();
        $this->section = Section::whereIn('id', $this->teacher->teacherSectionIds())->first();
    }

    private function journey(int|string $term = 1)
    {
        $st = $this->section->students()->first();

        return $this->actingAs($this->teacher)->get("/honors/student/{$st->id}?term={$term}")->assertOk();
    }

    /** Regression: one subject not yet submitted used to blank out "Year so far" (it required every class locked). */
    public function test_year_so_far_shows_a_provisional_average_when_one_subject_is_not_submitted(): void
    {
        $cs = $this->section->classSubjects()->first();
        $cs->submissions()->where('term', 1)->delete();

        $r = $this->journey(1);
        $year = $r->viewData('progress')['year'];
        $this->assertNotNull($year['average'], 'Year so far must not be blank');
        $this->assertSame([1], $year['basis'], 'in-progress Q2 (nothing submitted) is not counted');
        $this->assertTrue($year['provisional']);
        $r->assertSee('provisional, from Q1')->assertSee('In progress')->assertSee('7 of 8 subjects submitted.');
    }

    public function test_period_statuses_and_reasons(): void
    {
        $classes = $this->section->classSubjects()->with('subject', 'submissions')->get();
        $p = Honors::progress($classes, null, 4)['periods'];
        $this->assertSame('finalized', $p[1]['status']);
        $this->assertSame('not_started', $p[3]['status']);

        $classes->each(fn (ClassSubject $cs) => $cs->submissions()->where('term', 1)->update(['status' => 'submitted']));
        $classes = $this->section->classSubjects()->with('subject', 'submissions')->get();
        $p = Honors::progress($classes, null, 4)['periods'];
        $this->assertSame('complete', $p[1]['status']);
        $this->assertStringContainsString('waiting for approval', $p[1]['reason']);
    }

    public function test_provisional_honors_are_not_published(): void
    {
        // Q1 approved for all: titles may show on the Q1 list.
        $this->assertTrue(Honors::rows(collect([$this->section]), 1)->whereNotNull('honor')->isNotEmpty());
        // Whole year is provisional (Q2–Q4 not finalized): no honor titles anywhere.
        $year = Honors::rows(collect([$this->section]), null);
        $this->assertTrue($year->whereNotNull('honor')->isEmpty());
        $this->assertTrue($year->every(fn ($r) => $r['provisional']));
        $r = $this->journey('final');
        $this->assertNotNull($r->viewData('progress')['year']['average']);
        $r->assertSee('Year so far')->assertSee('provisional, from Q1')->assertSee('Honors are shown once the period is finalized');
        // Unapproved Q1: provisional, no title on the journey page either.
        $this->section->classSubjects()->each(fn ($cs) => $cs->submissions()->where('term', 1)->update(['status' => 'submitted']));
        $this->assertTrue(Honors::rows(collect([$this->section]), 1)->whereNotNull('honor')->isEmpty());
        $this->journey(1)->assertDontSee('With Honors')->assertDontSee('With High Honors');
    }

    public function test_subject_cards_are_accessible_disclosures_that_do_not_stretch(): void
    {
        $html = $this->journey(1)->getContent();
        $this->assertStringContainsString('grid items-start gap-4', $html);
        $this->assertStringContainsString('aria-controls="subject-items-', $html);
        $this->assertStringContainsString(':aria-expanded="open.toString()"', $html);
    }

    public function test_journey_is_localized(): void
    {
        $this->teacher->forceFill(['locale' => 'fil'])->save();
        app()->setLocale('fil');
        $this->assertSame('Final na', __('honors.status_finalized'));
        $this->assertSame(array_keys(require lang_path('en/honors.php')), array_keys(require lang_path('fil/honors.php')));
    }
}
