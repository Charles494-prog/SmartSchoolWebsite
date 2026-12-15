<?php

namespace Tests\Feature;

use App\Http\Controllers\SetupWizardController;
use App\Models\User;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class WizardRailTest extends TestCase
{
    use RefreshDatabase;

    public function test_every_part_is_a_link_and_review_lists_parts_still_to_set_up(): void
    {
        $this->seed(DemoSeeder::class);
        $admin = User::where('role', 'admin')->first();
        $parts = SetupWizardController::parts();
        $first = $parts[0];

        $html = $this->actingAs($admin)->get('/setup-wizard/'.$first)->assertOk()->getContent();

        $this->assertStringNotContainsString('aria-disabled="true"', $html);
        foreach ($parts as $k) {
            $this->assertGreaterThanOrEqual(2, substr_count($html, 'href="'.route('setup.wizard', $k).'"'), "part $k must be a link in the rail and the phone list");
        }
        $this->assertSame(2, substr_count($html, 'aria-current="step"'));
        $this->assertStringContainsString('data-testid="wizard-phone-steps"', $html);
        $this->assertStringContainsString('(not set up yet)', $html);

        $review = $this->actingAs($admin)->get('/setup-wizard/review')->assertOk();
        $review->assertSee('data-testid="review-todo"', false)->assertSee('Still to set up');
        $this->assertStringContainsString('href="'.route('setup.wizard', 'year').'"', $review->getContent());
    }
}
