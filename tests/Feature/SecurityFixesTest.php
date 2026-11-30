<?php

namespace Tests\Feature;

use App\Http\Middleware\SecurityHeaders;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** Fixes from docs/SECURITY-ASSESSMENT.md (F-01, F-04, F-05, F-06) and the logo upload bug. */
class SecurityFixesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Setting::put('setup_completed_at', now()->toDateTimeString());
        Storage::fake('local');
    }

    private function user(string $role, array $extra = []): User
    {
        return User::factory()->create(['role' => $role, 'onboarded_at' => now()] + $extra)->fresh();
    }

    public function test_f01_students_cannot_download_other_students_photos(): void
    {
        Storage::disk('local')->put('avatars/b.png', 'x');
        $other = $this->user('student', ['avatar_path' => 'avatars/b.png']);

        $this->actingAs($this->user('student'))->get(route('profile.photo', $other))->assertNotFound();
        $this->actingAs($other)->get(route('profile.photo', $other))->assertOk();
        $this->actingAs($this->user('registrar'))->get(route('profile.photo', $other))->assertOk();
    }

    public function test_f01_staff_photos_stay_visible_to_students(): void
    {
        Storage::disk('local')->put('avatars/t.png', 'x');
        $teacher = $this->user('teacher', ['avatar_path' => 'avatars/t.png']);

        $this->actingAs($this->user('student'))->get(route('profile.photo', $teacher))->assertOk();
    }

    public function test_f04_guard_cannot_search_the_student_directory(): void
    {
        $this->actingAs($this->user('guard'))->getJson('/quick/students?q=ab')->assertOk()->assertExactJson([]);
    }

    public function test_f06_sandboxed_content_cannot_submit_forms(): void
    {
        $csp = (string) (new SecurityHeaders)->handle(request(), fn () => response('x')->header('X-SmartSchool-Sandbox', '1'))->headers->get('Content-Security-Policy');
        $this->assertStringNotContainsString('allow-forms', $csp);
        $this->assertStringContainsString('sandbox', $csp);
    }

    public function test_logo_is_reencoded_as_small_png(): void
    {
        $this->actingAs($this->user('admin'));
        $this->post('/setup-wizard/school', ['school_name' => 'Mabini High', 'logo' => UploadedFile::fake()->image('big.jpg', 2000, 1000)])->assertRedirect();

        $path = Setting::get('logo_path');
        $this->assertStringEndsWith('.png', $path);
        [$w, $h] = getimagesizefromstring(Storage::disk('local')->get($path));
        $this->assertSame([512, 256], [$w, $h]);
    }

    public function test_oversized_logo_gets_a_plain_message(): void
    {
        $this->actingAs($this->user('admin'));
        $kb = Setting::logoMaxKb() + 10;
        $this->post('/setup-wizard/school', ['school_name' => 'X', 'logo' => UploadedFile::fake()->create('huge.png', $kb, 'image/png')])
            ->assertSessionHasErrors(['logo' => 'The logo must be '.round(Setting::logoMaxKb() / 1024, 1).' MB or smaller.']);
    }
}
