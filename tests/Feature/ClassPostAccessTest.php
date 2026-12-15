<?php

namespace Tests\Feature;

use App\Models\Assignment;
use App\Models\User;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ClassPostAccessTest extends TestCase
{
    use RefreshDatabase;

    public function test_only_school_leaders_and_the_class_teachers_open_class_posts(): void
    {
        $this->seed(DemoSeeder::class);
        $post = Assignment::whereNotNull('body_html')->with('classSubject')->first();
        $url = "/assignments/{$post->id}/content";

        foreach (['guard', 'librarian', 'cashier', 'nurse', 'bookstore'] as $role) {
            $this->actingAs(User::where('role', $role)->first())->get($url)->assertForbidden();
            $this->get("/assignments/{$post->id}/attachment")->assertForbidden();
        }
        $this->actingAs(User::find($post->classSubject->teacher_id))->get($url)->assertOk();
        $this->actingAs(User::where('role', 'admin')->first())->get($url)->assertOk();
        $outsider = User::where('role', 'teacher')->get()->first(fn ($t) => ! in_array($post->classSubject->section_id, $t->teacherSectionIds()));
        $this->actingAs($outsider)->get($url)->assertForbidden();
    }
}
