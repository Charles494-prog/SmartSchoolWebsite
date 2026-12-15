<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LoginIpThrottleTest extends TestCase
{
    use RefreshDatabase;

    public function test_many_wrong_passwords_across_different_emails_from_one_ip_are_slowed(): void
    {
        User::factory()->create(['email' => 'real@school.test', 'password' => bcrypt('Right12345')]);
        for ($i = 0; $i < 30; $i++) {
            $this->post('/login', ['email' => "user{$i}@school.test", 'password' => 'Spray12345'])->assertSessionHasErrors('email');
        }
        $this->post('/login', ['email' => 'real@school.test', 'password' => 'Right12345'])->assertSessionHasErrors('email');
        $this->assertStringContainsString('Too many attempts', session('errors')->first('email'));
        $this->assertGuest();
    }

    public function test_a_few_failures_from_one_ip_do_not_block_others(): void
    {
        User::factory()->create(['email' => 'real@school.test', 'password' => bcrypt('Right12345'), 'must_change_password' => false, 'is_active' => true]);
        for ($i = 0; $i < 10; $i++) {
            $this->post('/login', ['email' => "user{$i}@school.test", 'password' => 'Spray12345']);
        }
        $this->post('/login', ['email' => 'real@school.test', 'password' => 'Right12345']);
        $this->assertAuthenticated();
    }
}
