<?php

namespace Tests\Feature;

use App\Models\Department;
use App\Models\User;
use App\Support\Nav;
use App\Support\Role;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class NavHeadDepartmentTest extends TestCase
{
    use RefreshDatabase;

    private function labels(User $u): array
    {
        return collect(Nav::full($u))->flatten(1)->pluck('label')->all();
    }

    public function test_head_without_department_does_not_see_sign_links_and_pages_403(): void
    {
        $head = User::factory()->create(['role' => Role::HEAD, 'is_active' => true]);
        $labels = $this->labels($head);
        $this->assertNotContains('Sign Mode', $labels);
        $this->assertNotContains('Grade approvals', $labels);
        $this->actingAs($head)->get(route('sign.index'))->assertForbidden();
        $this->actingAs($head)->get(route('approvals.index'))->assertForbidden();
    }

    public function test_head_with_department_sees_sign_links_and_pages_open(): void
    {
        $head = User::factory()->create(['role' => Role::HEAD, 'is_active' => true]);
        Department::create(['name' => 'Science', 'head_id' => $head->id]);
        $labels = $this->labels($head);
        $this->assertContains('Sign Mode', $labels);
        $this->assertContains('Grade approvals', $labels);
        $this->actingAs($head)->get(route('sign.index'))->assertOk();
        $this->actingAs($head)->get(route('approvals.index'))->assertOk();
    }
}
