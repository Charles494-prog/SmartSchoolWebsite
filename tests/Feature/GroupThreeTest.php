<?php

namespace Tests\Feature;

use App\Models\Setting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class GroupThreeTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        Setting::put('setup_completed_at', now()->toDateTimeString());

        return User::factory()->create(['role' => 'admin', 'is_active' => true, 'onboarded_at' => now()]);
    }

    public function test_newer_write_endpoints_are_rate_limited(): void
    {
        foreach (['attendance.save', 'class-attendance.save', 'class-attendance.start', 'setup.draft', 'setup.save', 'setup.finish', 'setup.reset', 'setup.preset.cancel', 'data-settings.update', 'schedules.update'] as $name) {
            $mw = Route::getRoutes()->getByName($name)->gatherMiddleware();
            $this->assertNotEmpty(array_filter($mw, fn ($m) => str_starts_with((string) $m, 'throttle:')), "$name has no throttle");
        }
    }

    public function test_log_retention_shows_estimate_and_heavy_warning(): void
    {
        $a = $this->admin();
        $this->actingAs($a)->get(route('data-settings.edit'))->assertOk()
            ->assertSee('data-testid="log-retention"', false)
            ->assertSee('data-testid="log-heavy"', false)
            ->assertSee(":disabled=\"level === 'off'\"", false);
    }

    public function test_log_retention_saves_when_logging_is_off(): void
    {
        $a = $this->admin();
        $this->actingAs($a)->post(route('data-settings.update'), ['audit_level' => 'off', 'audit_retention_days' => 365, 'backup_keep_days' => 30, 'message_retention_days' => 180])->assertSessionHasNoErrors();
        $this->assertSame('off', Setting::get('audit_level'));
    }

    public function test_settings_strings_are_translated(): void
    {
        $this->assertNotSame(trans('settings.log_heavy', [], 'en'), trans('settings.log_heavy', [], 'fil'));
        $this->assertSame(array_keys(require lang_path('en/settings.php')), array_keys(require lang_path('fil/settings.php')));
    }
}
