<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class ParentWithoutChildTest extends TestCase
{
    use RefreshDatabase;

    public function test_every_parent_page_opens_when_no_child_is_linked(): void
    {
        $this->seed(DemoSeeder::class);
        $parent = User::factory()->create(['role' => 'parent', 'is_active' => true, 'preferences' => ['welcomed' => true]]);
        $broken = [];
        $opened = 0;

        foreach (Route::getRoutes() as $route) {
            if (! str_starts_with((string) $route->getName(), 'portal.') || ! in_array('GET', $route->methods(), true) || $route->parameterNames()) {
                continue;
            }
            $status = $this->actingAs($parent)->get(route($route->getName()))->status();
            $opened++;
            if ($status >= 500) {
                $broken[$route->getName()] = $status;
            }
        }

        $this->assertGreaterThan(5, $opened);
        $this->assertSame([], $broken);
        $this->actingAs($parent)->get('/portal')->assertOk()->assertSee('No student is linked');
    }
}
