<?php

namespace Tests\Feature;

use App\Models\Setting;
use App\Models\User;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class I18nLeftoversTest extends TestCase
{
    use RefreshDatabase;

    private function fil(string $role): User
    {
        $u = User::where('role', $role)->first();
        $u->update(['preferences' => array_merge($u->preferences ?? [], ['locale' => 'fil'])]);

        return $u;
    }

    public function test_leftover_screens_render_in_filipino(): void
    {
        $this->seed(DemoSeeder::class);
        Setting::put('module_conferences', '1');

        $admin = $this->fil('admin');
        $this->actingAs($admin)->get(route('school-setup.edit', 'roles'))->assertOk()
            ->assertSee(__('setup.school_setup_subtitle', [], 'fil'))
            ->assertSee(__('departments.tree_title', [], 'fil'))
            ->assertSee(__('departments.rules_title', [], 'fil'))
            ->assertDontSee('Who reports to whom</h3>', false);

        $teacher = $this->fil('teacher');
        $this->actingAs($teacher)->get(route('conferences.index'))->assertOk()
            ->assertSee(__('conferences.each_lasts', [], 'fil'))->assertDontSee('First time starts at');
    }

    public function test_new_keys_exist_in_both_languages(): void
    {
        foreach (['setup.ago_seconds', 'conferences.each_lasts', 'honors.comp_quiz', 'schedule.tpl_choose', 'departments.tree_title', 'setup.school_setup_title'] as $k) {
            $this->assertNotSame($k, __($k, [], 'en'));
            $this->assertNotSame($k, __($k, [], 'fil'));
        }
        $this->assertSame('5 segundo na ang nakaraan', __('setup.ago_seconds', ['n' => 5], 'fil'));
    }
}
