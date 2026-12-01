<?php

namespace Tests\Feature;

use App\Models\GradeLevel;
use App\Models\Setting;
use App\Models\User;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SubjectsWizardTabsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $this->actingAs(User::where('role', 'admin')->first());
    }

    public function test_part_shows_three_tabs_and_stage_groups(): void
    {
        $this->get('/setup-wizard/subjects')->assertOk()
            ->assertSee('role="tablist"', false)
            ->assertSee('subj-panel-weights', false)->assertSee('subj-panel-periods', false)->assertSee('subj-panel-scale', false)
            ->assertSee('Periods &amp; honors', false)
            ->assertSee('Grade levels that get honor titles')
            ->assertSee(':indeterminate', false);
    }

    public function test_one_save_keeps_fields_from_every_tab(): void
    {
        $gl = GradeLevel::orderBy('sort_order')->first();
        $this->post('/setup-wizard/subjects', ['ww' => 30, 'pt' => 50, 'qa' => 20, 'honors_titles_when' => 'year_end', 'honors_titles_levels' => [$gl->id], 'grading_periods' => 4])
            ->assertSessionHasNoErrors();
        $this->assertSame('year_end', Setting::get('honors_titles_when'));
        $this->assertSame((string) $gl->id, Setting::get('honors_titles_levels'));
    }

    public function test_tab_with_error_is_marked(): void
    {
        $html = $this->followingRedirects()->from('/setup-wizard/subjects')
            ->post('/setup-wizard/subjects', ['ww' => 30, 'pt' => 50, 'qa' => 20, 'grading_periods' => 9])->getContent();
        $tab = substr($html, strpos($html, 'id="subj-tab-periods"'), 1500);
        $this->assertStringContainsString('(has an error)', $tab);
        $this->assertStringContainsString("tab: 'periods'", $html);
    }
}
