<?php

namespace Tests\Feature;

use App\Contracts\ProcessStarter;
use App\Models\AuditLog;
use App\Models\Setting;
use App\Models\User;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

class FakeStarter implements ProcessStarter
{
    public array $started = [];

    public array $alive = [];

    public function startArtisan(array $args, string $logFile): ?int
    {
        $this->started[] = $args[0];
        $pid = 4000 + count($this->started);
        $this->alive[] = $pid;

        return $pid;
    }

    public function isRunning(int $pid): bool
    {
        return in_array($pid, $this->alive, true);
    }
}

class SystemHealthActionsTest extends TestCase
{
    use RefreshDatabase;

    private FakeStarter $starter;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $this->starter = new FakeStarter;
        $this->app->instance(ProcessStarter::class, $this->starter);
        foreach (['scheduler', 'queue', 'reverb'] as $w) {
            @unlink(storage_path('app/pids/'.$w.'.pid'));
        }
        Cache::forget('heartbeat:scheduler');
        Cache::forget('heartbeat:queue');
    }

    private function admin(): User
    {
        return User::where('role', 'admin')->first();
    }

    public function test_page_has_buttons_and_no_terminal_commands(): void
    {
        $this->actingAs($this->admin())->get('/system-health')->assertOk()
            ->assertSee('Start it')->assertSee('Back up now')
            ->assertDontSee('php artisan')->assertDontSee('schedule:work');
    }

    public function test_only_admins_can_start_or_back_up(): void
    {
        $teacher = User::where('role', 'teacher')->first();
        $this->actingAs($teacher)->postJson('/system-health/start/scheduler')->assertForbidden();
        $this->actingAs($teacher)->postJson('/system-health/backup')->assertForbidden();
        $this->assertSame([], $this->starter->started);
    }

    public function test_admin_starts_worker_once_and_it_is_logged(): void
    {
        $this->actingAs($this->admin())->postJson('/system-health/start/queue')->assertOk()->assertJson(['status' => 'started']);
        $this->postJson('/system-health/start/queue')->assertOk()->assertJson(['status' => 'running']);
        $this->assertSame(['queue:work'], $this->starter->started);
        $this->assertTrue(AuditLog::where('action', 'worker_start')->exists());
    }

    public function test_fresh_heartbeat_counts_as_running(): void
    {
        Cache::forever('heartbeat:scheduler', now()->timestamp);
        $this->actingAs($this->admin())->postJson('/system-health/start/scheduler')->assertJson(['status' => 'running']);
        $this->assertSame([], $this->starter->started);
    }

    public function test_reverb_only_when_chat_uses_it(): void
    {
        $this->actingAs($this->admin())->postJson('/system-health/start/reverb')->assertNotFound();
        Setting::put('chat.delivery', 'reverb');
        $this->postJson('/system-health/start/reverb')->assertOk();
    }

    public function test_start_is_throttled(): void
    {
        $this->actingAs($this->admin());
        for ($i = 0; $i < 6; $i++) {
            $this->postJson('/system-health/start/scheduler')->assertOk();
        }
        $this->postJson('/system-health/start/scheduler')->assertStatus(429);
    }

    public function test_back_up_now_runs_backup(): void
    {
        Artisan::shouldReceive('call')->once()->with('eschool:backup')->andReturn(0);
        $this->actingAs($this->admin())->postJson('/system-health/backup')->assertOk()->assertJson(['status' => 'ok']);
    }

    public function test_start_background_command_starts_queue_on_lan(): void
    {
        Setting::put('deployment_mode', 'lan');
        $this->artisan('eschool:start-background')->assertSuccessful();
        $this->assertSame(['schedule:work', 'queue:work'], $this->starter->started);
    }
}
