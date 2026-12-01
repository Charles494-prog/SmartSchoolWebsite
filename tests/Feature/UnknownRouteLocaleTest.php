<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\Role;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class UnknownRouteLocaleTest extends TestCase
{
    use RefreshDatabase;

    public function test_unknown_url_shows_404_in_the_users_language(): void
    {
        config(['app.debug' => false]);
        $u = User::factory()->create(['role' => Role::TEACHER, 'is_active' => true, 'preferences' => ['locale' => 'fil']]);
        $this->actingAs($u)->get('/no-such-page-here')->assertNotFound()->assertSee(__('errors.404_title', [], 'fil'));
        $this->get('/no-such-page-here')->assertNotFound();
    }

    public function test_guest_unknown_url_is_404_in_english(): void
    {
        config(['app.debug' => false]);
        $this->get('/no-such-page-here')->assertNotFound()->assertSee('Page not found');
    }
}
