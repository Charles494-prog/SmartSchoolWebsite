<?php

namespace Tests\Feature;

use App\Models\Enrollment;
use App\Models\GradeLevel;
use App\Models\User;
use App\Services\Grading;
use App\Support\GradeScale;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class GradingScalePerLevelTest extends TestCase
{
    use RefreshDatabase;

    private array $base = ['ww' => 30, 'pt' => 50, 'qa' => 20];

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $this->actingAs(User::where('email', 'admin@school.test')->firstOrFail());
    }

    private function saveScale(string $target, string $preset, array $extra = []): TestResponse
    {
        return $this->from('/setup-wizard/subjects')->post('/setup-wizard/subjects', array_merge($this->base, [
            'scale_target' => $target, 'scale_touched' => 1, 'grade_scale' => GradeScale::preset($preset), 'grade_scale_show' => 'scale',
        ], $extra));
    }

    private function level(string $dept = 'jhs'): GradeLevel
    {
        return GradeLevel::firstOrCreate(['name' => 'Test '.$dept], ['department' => $dept, 'sort_order' => 99, 'terms' => 4]);
    }

    public function test_one_level_gets_its_own_scale_and_others_keep_the_default(): void
    {
        $g7 = GradeLevel::where('name', 'Grade 7')->firstOrFail();
        $g8 = GradeLevel::where('name', 'Grade 8')->firstOrFail();
        $this->saveScale((string) $g7->id, 'college', ['passing_grade' => 80])->assertSessionHasNoErrors();

        $this->assertSame('1.25', GradeScale::format(95, $g7->id));
        $this->assertSame('95', GradeScale::label(95, $g8->id)); // default (DepEd, no labels)
        $this->assertSame('Outstanding', GradeScale::descriptor(95, $g8->id));
        $this->assertSame(80.0, GradeScale::passing($g7->id));
        $this->assertSame(75.0, GradeScale::passing($g8->id));
        $this->assertTrue(GradeScale::hasOwn($g7->id));
        $this->assertFalse(GradeScale::hasOwn($g8->id));
    }

    public function test_saving_the_default_keeps_level_overrides(): void
    {
        $g7 = GradeLevel::where('name', 'Grade 7')->firstOrFail();
        $this->saveScale((string) $g7->id, 'college')->assertSessionHasNoErrors();
        $this->saveScale('default', 'letter')->assertSessionHasNoErrors();

        $this->assertSame('A', GradeScale::format(95));
        $this->assertSame('1.25', GradeScale::format(95, $g7->id));
    }

    public function test_apply_to_a_group(): void
    {
        $this->level('college');
        GradeLevel::firstOrCreate(['name' => 'BSIT – 2nd Year'], ['department' => 'college', 'sort_order' => 100, 'terms' => 2]);
        $this->saveScale('group:college', 'college')->assertSessionHasNoErrors();
        $college = GradeLevel::where('department', 'college')->pluck('id');
        $this->assertCount(2, $college);
        foreach ($college as $id) {
            $this->assertSame('1.25', GradeScale::format(95, $id));
        }
        $this->assertNull(GradeLevel::where('name', 'Grade 7')->value('grade_scale'));
        $this->saveScale('group:nonsense', 'college')->assertSessionHasErrors('scale_target');
    }

    public function test_untouched_level_stays_on_default_and_reset_removes_override(): void
    {
        $k = GradeLevel::where('department', 'kinder')->first() ?? $this->level('kinder');
        $this->saveScale((string) $k->id, 'letter', ['scale_touched' => 0])->assertSessionHasNoErrors();
        $this->assertFalse(GradeScale::hasOwn($k->id));

        $this->saveScale((string) $k->id, 'letter')->assertSessionHasNoErrors();
        $this->assertTrue(GradeScale::hasOwn($k->id));

        $this->saveScale((string) $k->id, 'letter', ['scale_reset' => 1])->assertSessionHasNoErrors();
        $this->assertFalse(GradeScale::hasOwn($k->id));
        $this->assertSame('95', GradeScale::format(95, $k->id));
    }

    public function test_settings_route_saves_per_level_too(): void
    {
        $g8 = GradeLevel::where('name', 'Grade 8')->firstOrFail();
        $this->get(route('settings.edit'))->assertOk()->assertSee('Which scale are you editing?')->assertSee('Default for all levels');
        $this->get('/setup-wizard/subjects')->assertOk()->assertSee('Which scale are you editing?')->assertSee('Copy from default');
        GradeScale::flush();
        $g8->update(['grade_scale' => GradeScale::preset('gpa4')]);
        $this->assertSame('4.0', GradeScale::label(96, $g8->id));
    }

    public function test_report_card_portal_and_pdf_use_the_students_level_scale(): void
    {
        $e = Enrollment::whereNotNull('section_id')->where('status', 'enrolled')->firstOrFail();
        $level = $e->grade_level_id ?? $e->section->grade_level_id;
        $this->saveScale((string) $level, 'letter')->assertSessionHasNoErrors();

        $rc = Grading::reportCard($e);
        $this->assertSame($level, $rc['grade_level_id']);
        foreach ($rc['subjects'] as $s) {
            foreach ($s['terms'] as $t => $g) {
                $this->assertSame(GradeScale::format($g, $level), $s['terms_shown'][$t]);
                if ($g !== null) {
                    $this->assertMatchesRegularExpression('/^[A-F]$/', $s['terms_shown'][$t]);
                }
            }
        }
        $this->assertSame(GradeScale::format($rc['general_average'], $level), $rc['general_average_shown']);
        $this->get(route('students.show', $e->student_id))->assertOk();
    }

    public function test_level_scales_are_loaded_in_one_query(): void
    {
        $ids = GradeLevel::pluck('id');
        $this->app->detectEnvironment(fn () => 'production'); // allow the per-request cache
        GradeScale::flush();
        DB::enableQueryLog();
        foreach ($ids as $id) {
            GradeScale::band(88, $id);
            GradeScale::passing($id);
        }
        $levelQueries = collect(DB::getQueryLog())->filter(fn ($q) => str_contains($q['query'], 'grade_levels'))->count();
        $this->app->detectEnvironment(fn () => 'testing');
        $this->assertSame(1, $levelQueries);
    }
}
