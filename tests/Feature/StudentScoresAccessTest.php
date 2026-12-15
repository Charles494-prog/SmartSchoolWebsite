<?php

namespace Tests\Feature;

use App\Models\Section;
use App\Models\User;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class StudentScoresAccessTest extends TestCase
{
    use RefreshDatabase;

    public function test_teacher_sees_scores_only_of_students_they_teach(): void
    {
        $this->seed(DemoSeeder::class);
        $teacher = User::where('role', 'teacher')->get()->first(fn ($t) => $t->teacherSectionIds() !== [] && Section::whereNotIn('id', $t->teacherSectionIds())->whereHas('enrollments')->exists());
        $mine = Section::whereIn('id', $teacher->teacherSectionIds())->get()->map(fn ($s) => $s->students()->first())->filter()->first();
        $other = Section::whereNotIn('id', $teacher->teacherSectionIds())->get()->map(fn ($s) => $s->students()->first())->filter()->first();
        $this->assertNotNull($other);

        $this->actingAs($teacher)->get("/honors/student/{$mine->id}?term=1")->assertOk();
        $this->get("/honors/student/{$other->id}?term=1")->assertForbidden();
        $this->actingAs(User::where('role', 'admin')->first())->get("/honors/student/{$other->id}?term=1")->assertOk();
    }
}
