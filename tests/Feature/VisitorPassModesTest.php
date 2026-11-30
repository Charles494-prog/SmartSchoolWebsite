<?php

namespace Tests\Feature;

use App\Models\Setting;
use App\Models\User;
use App\Models\VisitorPass;
use App\Models\VisitorPassScan;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class VisitorPassModesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
    }

    private function as(string $email): User
    {
        $u = User::where('email', $email)->firstOrFail();
        $this->actingAs($u);

        return $u;
    }

    private function issue(array $extra = []): array
    {
        $this->post('/gate/passes', $extra + ['visitor_name' => 'Maria Cruz', 'purpose' => 'Meet adviser', 'hours' => 2])->assertRedirect();
        $pass = VisitorPass::latest('id')->firstOrFail();

        return [$pass, session('visitor_pass_codes.'.$pass->id)];
    }

    public function test_one_time_pass_is_invalid_after_check_out_and_records_scans(): void
    {
        $this->as('guard@school.test');
        [$pass, $code] = $this->issue(['mode' => 'once']);
        $this->assertSame('once', $pass->mode);

        $this->postJson('/gate/scan', ['code' => $code])->assertJson(['ok' => true, 'status' => 'present']);
        $this->travel(5)->minutes();
        $this->postJson('/gate/scan', ['code' => $code])->assertJson(['ok' => true, 'status' => 'out']);
        $this->travel(5)->minutes();
        $this->postJson('/gate/scan', ['code' => $code])->assertJson(['ok' => false, 'status' => 'used']);

        $this->assertSame(['in', 'out'], $pass->scans()->pluck('direction')->all());
        $this->assertSame('left', $pass->fresh()->state());
        $this->get('/gate/passes/'.$pass->id)->assertOk()->assertSee('Gate history')->assertSee('One-time pass');
    }

    public function test_timed_pass_allows_re_entry_then_refuses_after_expiry(): void
    {
        $this->as('guard@school.test');
        [$pass, $code] = $this->issue(['mode' => 'timed', 'hours' => 2]);
        $this->get('/gate/passes/'.$pass->id)->assertOk()->assertSee('Re-entry allowed')->assertSee(ampm($pass->expires_at->format('H:i')));

        foreach (['present', 'out', 'present', 'out', 'present', 'out'] as $status) {
            $this->travel(5)->minutes();
            $this->postJson('/gate/scan', ['code' => $code])->assertJson(['ok' => true, 'status' => $status]);
        }
        $pass->refresh();
        $this->assertSame(6, $pass->scans()->count());
        $this->assertNotNull($pass->used_at);
        $this->assertNotNull($pass->checked_out_at);
        $this->get('/gate/visitors')->assertOk()->assertSee('Timed')->assertSee('3 entries');

        $this->travel(3)->hours();
        $this->postJson('/gate/scan', ['code' => $code])->assertJson(['ok' => false, 'status' => 'expired']);
        $this->assertSame(6, $pass->scans()->count());
    }

    public function test_timed_pass_still_inside_at_expiry_is_overstayed(): void
    {
        $this->as('guard@school.test');
        [$pass, $code] = $this->issue(['mode' => 'timed', 'hours' => 1, 'visitor_name' => 'Late Larry']);
        $this->postJson('/gate/scan', ['code' => $code])->assertJson(['status' => 'present']);

        $this->travel(2)->hours();
        $this->assertSame('overstayed', $pass->fresh()->state());
        $this->get('/gate/visitors?status=overstayed')->assertOk()->assertSee('Late Larry')->assertSee('Overstayed');
        $this->get('/gate/visitors?status=inside')->assertOk()->assertDontSee('Late Larry');

        // Leaving is still recorded so the overstay closes
        $this->postJson('/gate/scan', ['code' => $code])->assertJson(['ok' => true, 'status' => 'overstayed_out'])->assertOk();
        $this->assertSame('left_overstayed', $pass->fresh()->state());
        $this->get('/gate/visitors')->assertOk()->assertSee('Left – overstayed', false);
        $this->get('/gate/visitors?status=overstayed')->assertOk()->assertSee('Late Larry');
        $this->postJson('/gate/scan', ['code' => $code])->assertJson(['ok' => false, 'status' => 'expired']);
    }

    public function test_scans_are_immutable_and_hours_capped_by_setting(): void
    {
        $this->as('guard@school.test');
        [, $code] = $this->issue(['mode' => 'timed']);
        $this->postJson('/gate/scan', ['code' => $code]);
        $scan = VisitorPassScan::firstOrFail();
        $this->expectsLogicException(fn () => $scan->update(['direction' => 'out']));
        $this->expectsLogicException(fn () => $scan->delete());

        Setting::put('visitor_pass_max_hours', '4');
        $this->post('/gate/passes', ['visitor_name' => 'X', 'purpose' => 'Y', 'mode' => 'timed', 'hours' => 5])->assertSessionHasErrors('hours');
        $this->post('/gate/passes', ['visitor_name' => 'X', 'purpose' => 'Y', 'mode' => 'forever', 'hours' => 1])->assertSessionHasErrors('mode');

        // Only admins change gate settings
        $this->post('/gate/settings', ['visitor_pass_hours' => 2, 'visitor_pass_max_hours' => 6])->assertForbidden();
        $this->as('admin@school.test');
        $this->post('/gate/settings', ['visitor_pass_hours' => 9, 'visitor_pass_max_hours' => 6])->assertSessionHasErrors('visitor_pass_hours');
        $this->post('/gate/settings', ['visitor_pass_hours' => 2, 'visitor_pass_max_hours' => 6])->assertSessionHas('ok');
        $this->assertSame('6', Setting::get('visitor_pass_max_hours'));
        $this->get('/gate/visitors')->assertOk()->assertSee('Gate settings');
    }

    private function expectsLogicException(callable $fn): void
    {
        try {
            $fn();
            $this->fail('Expected LogicException');
        } catch (\LogicException) {
            $this->assertTrue(true);
        }
    }
}
