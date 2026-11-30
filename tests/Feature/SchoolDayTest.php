<?php

namespace Tests\Feature;

use App\Models\GradeLevel;
use App\Models\SessionTemplate;
use App\Services\SchoolDay;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SchoolDayTest extends TestCase
{
    use RefreshDatabase;

    public function test_default_template_keeps_the_old_day(): void
    {
        $this->assertSame([['07:30', '08:30'], ['08:30', '09:30'], ['09:45', '10:45'], ['10:45', '11:45'], ['13:00', '14:00'], ['14:00', '15:00'], ['15:00', '16:00'], ['16:00', '17:00']], SchoolDay::periods());
    }

    public function test_morning_shift_with_custom_break_and_per_grade_override(): void
    {
        $am = SessionTemplate::create(['name' => 'Morning', 'day_start' => '07:00', 'day_end' => '12:00', 'period_minutes' => 60, 'breaks_text' => 'Recess 10:00-11:00']);
        $g = GradeLevel::create(['name' => 'Grade 1', 'department' => 'elementary', 'sort_order' => 1, 'terms' => 4, 'session_template_id' => $am->id]);
        $this->assertSame([['07:00', '08:00'], ['08:00', '09:00'], ['09:00', '10:00'], ['11:00', '12:00']], SchoolDay::periods($g));
        $g->update(['break_overrides_text' => 'Snack 09:00-09:30']);
        $this->assertSame([['07:00', '08:00'], ['08:00', '09:00'], ['09:30', '10:30'], ['10:30', '11:30']], SchoolDay::periods($g->fresh()));
        $this->assertSame('Snack', SchoolDay::breakAt($g->fresh(), '09:15', '10:00')['name']);
    }

    public function test_college_schedule_without_breaks(): void
    {
        $t = SessionTemplate::create(['name' => 'College', 'day_start' => '08:00', 'day_end' => '11:00', 'period_minutes' => 90, 'breaks_text' => '']);
        $g = GradeLevel::create(['name' => 'BSIT 1', 'department' => 'college', 'sort_order' => 20, 'terms' => 2, 'session_template_id' => $t->id]);
        $this->assertSame([['08:00', '09:30'], ['09:30', '11:00']], SchoolDay::periods($g));
        $this->assertSame([], SchoolDay::breaks($g));
    }
}
