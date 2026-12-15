<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SystemHealthMailWarningTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        return User::factory()->create(['role' => 'admin', 'must_change_password' => false, 'is_active' => true]);
    }

    public function test_production_with_log_mail_shows_a_warning(): void
    {
        $admin = $this->admin();
        $this->app['env'] = 'production';
        config(['mail.default' => 'log']);
        $this->actingAs($admin)->get('/system-health')->assertOk()->assertSee(__('setup.health_mail_log'));
    }

    public function test_development_or_real_mail_shows_no_warning(): void
    {
        $admin = $this->admin();
        config(['mail.default' => 'log']);
        $this->actingAs($admin)->get('/system-health')->assertOk()->assertDontSee(__('setup.health_mail_log'));
        $this->app['env'] = 'production';
        config(['mail.default' => 'smtp']);
        $this->get('/system-health')->assertOk()->assertDontSee(__('setup.health_mail_log'));
    }
}
