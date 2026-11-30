<?php

namespace Tests\Feature;

use App\Models\GradeLevel;
use App\Models\Setting;
use App\Models\User;
use App\Services\Grading;
use App\Support\GradeScale;
use App\Support\Transmutation;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Brief 1.4: transmutation toggle, chart and editable table in the wizard and Settings. */
class TransmutationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $this->actingAs(User::where('email', 'admin@school.test')->firstOrFail());
    }

    private function table(array $pairs): array
    {
        return array_map(fn ($p) => ['min' => $p[0], 'grade' => $p[1]], $pairs);
    }

    public function test_deped_table_matches_the_formula(): void
    {
        $rows = Transmutation::deped();
        $this->assertCount(41, $rows);
        foreach ($rows as $r) {
            $this->assertSame($r['grade'], Grading::transmute($r['min']), 'band starting at '.$r['min']);
        }
        $this->assertSame(['min' => 98.4, 'grade' => 99], $rows[1]);
        $this->assertSame(['min' => 0.0, 'grade' => 60], end($rows));
    }

    public function test_toggle_and_custom_table_drive_quarterly_grades(): void
    {
        Setting::put('use_transmutation', '0');
        $this->assertSame(60, Grading::quarterly(60.4));

        Setting::put('use_transmutation', '1');
        $this->assertSame(75, Grading::quarterly(60.4)); // DepEd default

        $this->post('/setup-wizard/subjects', ['ww' => 30, 'pt' => 50, 'qa' => 20, 'transmutation_present' => 1, 'use_transmutation' => 1,
            'transmutation' => $this->table([[0, 65], [50, 80], [90, 98]])])->assertSessionHasNoErrors();
        $this->assertTrue(Transmutation::isCustom());
        $this->assertSame(80, Grading::quarterly(60.4));
        $this->assertSame(65, Grading::quarterly(10));
        $this->assertSame(98, Grading::quarterly(95));
    }

    public function test_table_must_be_gap_free_and_monotonic(): void
    {
        $post = fn ($rows) => $this->post('/setup-wizard/subjects', ['ww' => 30, 'pt' => 50, 'qa' => 20, 'transmutation_present' => 1, 'use_transmutation' => 1, 'transmutation' => $this->table($rows)]);
        $post([[10, 60], [50, 80]])->assertSessionHasErrors('transmutation');         // gap below 10
        $post([[0, 60], [50, 80], [50, 85]])->assertSessionHasErrors('transmutation'); // same start twice
        $post([[0, 70], [50, 65]])->assertSessionHasErrors('transmutation');           // higher score, lower grade
        $post([[0, 70], [50, 120]])->assertSessionHasErrors('transmutation.1.grade');
        $this->assertFalse(Transmutation::isCustom());
    }

    public function test_reset_returns_to_deped_and_saving_deped_values_keeps_the_formula(): void
    {
        Setting::put('transmutation_table', json_encode($this->table([[0, 65], [50, 80]])));
        $this->assertTrue(Transmutation::isCustom());
        $this->post('/setup-wizard/subjects', ['ww' => 30, 'pt' => 50, 'qa' => 20, 'transmutation_present' => 1, 'use_transmutation' => 1, 'transmutation_reset' => 1, 'transmutation' => Transmutation::deped()])->assertSessionHasNoErrors();
        $this->assertFalse(Transmutation::isCustom());
        $this->post('/setup-wizard/subjects', ['ww' => 30, 'pt' => 50, 'qa' => 20, 'transmutation_present' => 1, 'use_transmutation' => 1, 'transmutation' => Transmutation::deped()])->assertSessionHasNoErrors();
        $this->assertSame('', Setting::get('transmutation_table'));
    }

    public function test_settings_and_wizard_show_the_editor_and_chart(): void
    {
        $this->get(route('settings.edit'))->assertOk()->assertSee('id="transmutation"', false)->assertSee('Reset to DepEd default');
        $this->get('/setup-wizard/subjects')->assertOk()->assertSee('Use a transmutation table')->assertSee('Initial grade → quarterly grade', false);
    }

    public function test_transmuted_grade_is_shown_through_each_levels_own_scale(): void
    {
        Setting::put('use_transmutation', '1');
        $college = GradeLevel::firstOrFail();
        $college->update(['grade_scale' => GradeScale::preset('college')]);
        GradeScale::flush();
        $grade = Grading::quarterly(60.0); // 75 after DepEd transmutation
        $this->assertSame(75, $grade);
        $this->assertSame('3.00', GradeScale::label($grade, $college->id));
        $other = GradeLevel::whereKeyNot($college->id)->firstOrFail();
        $this->assertSame('75', GradeScale::label($grade, $other->id));
        // The editor offers the level with its own scale for the preview.
        $this->get(route('settings.edit'))->assertOk()->assertSee($college->name.' (own scale)');
    }
}
