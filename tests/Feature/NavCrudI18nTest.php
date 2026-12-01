<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\Nav;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class NavCrudI18nTest extends TestCase
{
    use RefreshDatabase;

    private function filAdmin(): User
    {
        $u = User::where('role', 'admin')->first();
        $u->update(['preferences' => array_merge($u->preferences ?? [], ['locale' => 'fil'])]);

        return $u;
    }

    public function test_sidebar_renders_in_filipino(): void
    {
        $this->seed(DemoSeeder::class);

        $this->actingAs($this->filAdmin())->get(route('dashboard'))->assertOk()
            ->assertSee('Paano gamitin')
            ->assertSee('Mag-add ng students, staff, sections o subjects galing sa spreadsheet', false)
            ->assertDontSee('>How it works<', false);
    }

    public function test_every_menu_word_has_a_filipino_entry(): void
    {
        $this->seed(DemoSeeder::class);
        $map = __('nav.labels', [], 'fil');
        $missing = [];

        foreach (User::all()->unique('role') as $u) {
            $this->actingAs($u);
            foreach (Nav::full($u) as $group => $items) {
                foreach (array_merge($group !== '' ? [$group] : [], array_column($items, 'label'), array_column($items, 'desc')) as $word) {
                    if (! isset($map[$word])) {
                        $missing[$word] = true;
                    }
                }
            }
        }

        $this->assertSame([], array_keys($missing), 'Missing Filipino menu words in lang/fil/nav.php');
    }

    public function test_crud_list_add_button_is_translated(): void
    {
        $this->seed(DemoSeeder::class);

        $this->actingAs($this->filAdmin())->get(route('crud.index', 'rooms'))->assertOk()
            ->assertSee('Mag-add ng')
            ->assertSee('I-delete ang napili')
            ->assertDontSee('Delete selected');
    }

    public function test_crud_keys_exist_in_both_languages(): void
    {
        $this->assertSame(array_keys(require lang_path('en/crud.php')), array_keys(require lang_path('fil/crud.php')));
    }
}
