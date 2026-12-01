<?php

namespace Tests\Feature;

use App\Models\Department;
use App\Models\User;
use App\Support\Guides;
use App\Support\Nav;
use App\Support\Role;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class GuidesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
    }

    private function userFor(string $role): User
    {
        return User::where('role', $role)->where('is_active', true)->first() ?? User::factory()->create(['role' => $role, 'is_active' => true, 'must_change_password' => false]);
    }

    public function test_every_guide_has_text_and_a_known_route(): void
    {
        foreach (Guides::ITEMS as $key => [$role, $icon, $choices]) {
            $this->assertArrayHasKey($role, Guides::GUIDE_ROLES, $key);
            foreach (['en', 'fil'] as $loc) {
                app()->setLocale($loc);
                $this->assertNotSame('guides.items.'.str_replace('.', '_', $key).'.title', __('guides.items.'.str_replace('.', '_', $key).'.title'), "$loc $key");
                $steps = trans('guides.items.'.str_replace('.', '_', $key).'.steps');
                $this->assertIsArray($steps, "$loc $key");
                $this->assertGreaterThanOrEqual(2, count($steps), $key);
            }
            foreach ($choices as [$label, $route]) {
                $this->assertTrue(Route::has($route), "$key → $route");
            }
        }
    }

    public function test_open_it_links_work_for_each_role_and_are_in_the_menu(): void
    {
        foreach (Guides::GUIDE_ROLES as $guideRole => $roles) {
            foreach ($roles as $role) {
                $u = $this->userFor($role);
                $labels = collect(Nav::for($u))->flatten(1)->pluck('label')->all();
                foreach (Guides::for($u) as $g) {
                    $this->assertContains($g['nav'], $labels, "$role {$g['key']}");
                    $this->assertSame(200, $this->actingAs($u)->get($g['url'])->status(), "$role {$g['key']}");
                }
            }
        }
    }

    public function test_core_roles_get_guides(): void
    {
        foreach ([Role::ADMIN, Role::TEACHER, Role::REGISTRAR, Role::CASHIER, Role::GUARD, Role::PARENT, Role::STUDENT] as $role) {
            $this->assertNotEmpty(Guides::for($this->userFor($role)), $role);
        }
    }

    public function test_page_renders_for_every_role_with_guides_or_menu(): void
    {
        foreach (array_keys(Role::LABELS) as $role) {
            $res = $this->actingAs($this->userFor($role))->get(route('guide'))->assertOk();
            Guides::rolesFor($this->userFor($role)) ? $res->assertSee('data-checklist', false) : $res->assertSee('data-your-menu', false);
        }
    }

    public function test_admin_sees_school_map_and_preview_without_impersonation(): void
    {
        $admin = $this->userFor(Role::ADMIN);
        $this->actingAs($admin)->get(route('guide', ['as' => Role::CASHIER]))
            ->assertOk()->assertSee('data-school-map', false)->assertSee('data-preview', false)
            ->assertSee(__('guides.items.cashier_payment.title'));
        $this->assertSame($admin->id, auth()->id());
        $this->actingAs($this->userFor(Role::TEACHER))->get(route('guide', ['as' => Role::CASHIER]))
            ->assertDontSee('data-school-map', false)->assertDontSee('data-preview', false);
    }

    public function test_head_teacher_gets_both_guides(): void
    {
        $t = $this->userFor(Role::TEACHER);
        Department::query()->firstOrCreate(['name' => 'Science Dept'])->update(['head_id' => $t->id]);
        $this->assertEqualsCanonicalizing(['teacher', 'leader'], Guides::rolesFor($t));
    }

    public function test_checklist_saves_only_own_items(): void
    {
        $u = $this->userFor(Role::CASHIER);
        $this->actingAs($u)->postJson(route('guide.checklist'), ['item' => 'cashier.payment', 'done' => true])
            ->assertOk()->assertJson(['done' => ['cashier.payment']]);
        $this->assertSame(['cashier.payment'], $u->fresh()->pref('guide_done'));
        $this->actingAs($u)->postJson(route('guide.checklist'), ['item' => 'admin.backups', 'done' => true])->assertUnprocessable();
        $this->actingAs($u)->postJson(route('guide.checklist'), ['item' => 'cashier.payment', 'done' => false])->assertJson(['done' => []]);
    }
}
