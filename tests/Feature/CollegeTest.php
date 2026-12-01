<?php

namespace Tests\Feature;

use App\Models\Course;
use App\Models\Curriculum;
use App\Models\Enrollment;
use App\Models\GradeLevel;
use App\Models\Program;
use App\Models\Setting;
use App\Models\User;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CollegeTest extends TestCase
{
    use RefreshDatabase;

    protected Program $program;

    protected Enrollment $enrollment;

    protected Curriculum $curriculum;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->seed(DemoSeeder::class);
        Setting::put('divisions', json_encode(['basic', 'tertiary']));
        $this->program = Program::create(['code' => 'BSIT', 'name' => 'BS Information Technology', 'years' => 4]);
        $level = GradeLevel::create(['name' => 'BSIT – 1st Year', 'department' => 'college', 'sort_order' => 99]);
        $this->curriculum = Curriculum::create(['program_id' => $this->program->id, 'name' => 'CMO 25', 'effective_year' => 2026]);
        $this->enrollment = Enrollment::firstOrFail();
        $this->enrollment->update(['grade_level_id' => $level->id, 'section_id' => null, 'program_id' => $this->program->id, 'curriculum_id' => $this->curriculum->id]);
        Course::create(['code' => 'IT101', 'title' => 'Intro to Computing', 'lecture_units' => 2, 'lab_units' => 1]);
        $this->actingAs(User::where('email', 'admin@school.test')->firstOrFail());
    }

    public function test_every_college_page_renders(): void
    {
        $this->get(route('college.settings'))->assertOk()->assertSee('Term system');
        $this->get(route('college.students'))->assertOk()->assertSee('BSIT');
        $this->get(route('college.enrollment', $this->enrollment))->assertOk()->assertSee('Enlisted courses');
        $this->get(route('college.builder', $this->curriculum))->assertOk()->assertSee('IT101');
    }

    public function test_builder_saves_and_clears(): void
    {
        $c = Course::firstWhere('code', 'IT101');
        $this->post(route('college.builder.save', $this->curriculum), ['items' => [['course_id' => $c->id, 'year' => 1, 'term' => 1]]])->assertSessionHasNoErrors();
        $this->assertSame(1, $this->curriculum->items()->count());
        $this->post(route('college.builder.save', $this->curriculum), [])->assertSessionHasNoErrors();
        $this->assertSame(0, $this->curriculum->items()->count());
    }

    public function test_pages_404_without_college_division(): void
    {
        Setting::put('divisions', json_encode(['basic']));
        $this->get(route('college.students'))->assertNotFound();
    }
}
