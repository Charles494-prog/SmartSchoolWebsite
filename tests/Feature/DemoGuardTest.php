<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\DemoGuard;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use RuntimeException;
use Tests\TestCase;

class DemoGuardTest extends TestCase
{
    use RefreshDatabase;

    private function production(): void
    {
        $this->app['env'] = 'production';
        config(['smartschool.sandbox' => false]);
    }

    public function test_demo_seeder_refuses_to_run_in_production(): void
    {
        $this->production();
        try {
            $this->app->make(DemoSeeder::class)->run();
            $this->fail('The demo seeder ran in production.');
        } catch (RuntimeException $e) {
            $this->assertSame(DemoGuard::MESSAGE, $e->getMessage());
        }
        $this->assertFalse(User::where('email', 'teacher@school.test')->exists());
    }

    public function test_demo_commands_refuse_to_run_in_production(): void
    {
        $this->production();
        foreach (['demo:activity', 'demo:realistic', 'demo:unique-names'] as $cmd) {
            $this->artisan($cmd, ['--force' => true])->expectsOutput(DemoGuard::MESSAGE)->assertFailed();
        }
    }

    public function test_sandbox_copies_may_still_load_demo_data(): void
    {
        $this->production();
        config(['smartschool.sandbox' => true]);
        $this->assertTrue(DemoGuard::allowed());
    }
}
