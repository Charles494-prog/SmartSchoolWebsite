<?php

namespace Tests\Feature;

use App\Models\Announcement;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Symfony\Component\HttpKernel\Exception\TooManyRequestsHttpException;
use Tests\TestCase;

class FoundationUiTest extends TestCase
{
    use RefreshDatabase;

    public function test_layout_has_connection_banner_and_office_groups(): void
    {
        Setting::put('setup_completed_at', now()->toDateTimeString());
        $this->actingAs(User::factory()->create(['role' => 'admin', 'is_active' => true, 'onboarded_at' => now()]))
            ->get('/dashboard')->assertOk()
            ->assertSee("Can't reach the school server")
            ->assertSee('Student management')->assertSee('Gate')->assertSee('HR');
    }

    public function test_throttled_page_says_when_to_retry(): void
    {
        $html = view('errors.429', ['exception' => new TooManyRequestsHttpException(120)])->render();
        $this->assertStringContainsString('try again in 2 minutes', $html);
    }

    public function test_skeleton_component_is_announced(): void
    {
        $html = $this->blade('<x-skeleton :rows="2" label="Loading students" />');
        $html->assertSee('role="status"', false)->assertSee('Loading students');
    }

    public function test_double_submit_with_same_key_saves_once(): void
    {
        Setting::put('setup_completed_at', now()->toDateTimeString());
        $u = User::factory()->create(['role' => 'admin', 'is_active' => true, 'onboarded_at' => now()]);
        $key = 'test-key-1234567890';
        $data = ['title' => 'Fire drill', 'body' => 'Tomorrow 9 AM', 'audience' => 'all', '_idem' => $key];

        $this->actingAs($u)->post('/announcements', $data)->assertSessionHasNoErrors();
        $this->actingAs($u)->post('/announcements', $data)->assertSessionHas('ok', __('ui.already_saved'));
        $this->assertSame(1, Announcement::where('title', 'Fire drill')->count());
    }

    public function test_failed_attempt_releases_the_key(): void
    {
        Setting::put('setup_completed_at', now()->toDateTimeString());
        $u = User::factory()->create(['role' => 'admin', 'is_active' => true, 'onboarded_at' => now()]);
        $key = 'test-key-abcdefghijk';
        $this->actingAs($u)->post('/announcements', ['_idem' => $key])->assertSessionHasErrors();
        $this->actingAs($u)->post('/announcements', ['title' => 'Retry works', 'body' => 'x', 'audience' => 'all', '_idem' => $key])->assertSessionHasNoErrors();
        $this->assertSame(1, Announcement::where('title', 'Retry works')->count());
    }

    public function test_alert_component_has_icon_and_role(): void
    {
        $this->blade('<x-alert type="error" title="Not saved">Check the date.</x-alert>')->assertSee('role="alert"', false)->assertSee('Not saved')->assertSee('<svg', false);
    }

    public function test_filipino_strings_exist_for_every_english_key(): void
    {
        $this->assertSame(array_keys(require lang_path('en/ui.php')), array_keys(require lang_path('fil/ui.php')));
    }
}
