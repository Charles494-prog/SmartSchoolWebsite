<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\Onboarding;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class OnboardingChecklistTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
    }

    public function test_language_item_is_picked_inline_and_marks_done(): void
    {
        $u = User::where('role', 'teacher')->first();
        $this->assertSame('language', Onboarding::items($u)['language']['inline']);
        $this->actingAs($u)->get('/dashboard')->assertOk()->assertSee('data-onboarding-language', false)->assertSee('Filipino');

        $this->from('/dashboard')->post('/language', ['locale' => 'fil'])->assertRedirect('/dashboard');
        $u->refresh();
        $this->assertSame('fil', $u->pref('locale'));
        $this->assertTrue(Onboarding::items($u)['language']['done']);
        $this->assertStringNotContainsString('/profile', Onboarding::items($u)['language']['url']);
    }

    public function test_language_choice_is_validated(): void
    {
        $u = User::where('role', 'teacher')->first();
        $this->actingAs($u)->post('/language', ['locale' => 'xx'])->assertSessionHasErrors('locale');
        $this->assertFalse(Onboarding::items($u->fresh())['language']['done']);
    }

    public function test_every_checklist_link_opens_a_working_page_for_every_role(): void
    {
        foreach (User::where('is_active', true)->get()->unique('role') as $u) {
            $u->update(['must_change_password' => false]);
            foreach (Onboarding::items($u) as $key => $it) {
                if ($it['inline']) {
                    continue;
                }
                $this->actingAs($u)->get($it['url'])->assertOk();
            }
        }
    }
}
