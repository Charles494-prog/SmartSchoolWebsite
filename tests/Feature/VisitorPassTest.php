<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Setting;
use App\Models\User;
use App\Models\VisitorPass;
use App\Services\VisitorPasses;
use App\Support\School;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class VisitorPassTest extends TestCase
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
        $this->post('/gate/passes', $extra + ['visitor_name' => 'Maria Cruz', 'purpose' => 'Meet adviser', 'visiting' => 'Grade 7 office', 'hours' => 4])
            ->assertRedirect();
        $pass = VisitorPass::latest('id')->firstOrFail();
        $code = session('visitor_pass_codes.'.$pass->id);

        return [$pass, $code];
    }

    public function test_guard_issues_pass_with_hashed_token_and_prints_it(): void
    {
        $this->as('guard@school.test');
        [$pass, $code] = $this->issue();

        $this->assertStringStartsWith('VP-', $code);
        $this->assertSame(hash('sha256', substr($code, 3)), $pass->token_hash);
        $this->assertDatabaseMissing('visitor_passes', ['token_hash' => substr($code, 3)]);
        $this->assertTrue($pass->expires_at->between(now()->addHours(4)->subMinute(), now()->addHours(4)->addMinute()));
        $this->get('/gate/passes/'.$pass->id)->assertOk()->assertSee('Maria Cruz')->assertSee('<svg', false)->assertSee('Print pass');
        $this->get('/gate/visitors')->assertOk()->assertSee('Maria Cruz');

        // Audited, without the token hash
        $log = AuditLog::where('auditable_type', 'VisitorPass')->latest('id')->first();
        $this->assertNotNull($log);
        $this->assertStringNotContainsString($pass->token_hash, json_encode($log->toArray()));
    }

    public function test_scan_in_then_out_then_refused(): void
    {
        $this->as('guard@school.test');
        [$pass, $code] = $this->issue();

        $this->postJson('/gate/scan', ['code' => $code])->assertOk()->assertJson(['ok' => true, 'status' => 'present', 'name' => 'Maria Cruz']);
        $this->assertNotNull($pass->fresh()->used_at);
        $this->postJson('/gate/scan', ['code' => $code])->assertJson(['ok' => true, 'status' => 'already']);

        $this->travel(2)->hours();
        $this->postJson('/gate/scan', ['code' => $code])->assertJson(['ok' => true, 'status' => 'out']);
        $this->assertSame('left', $pass->fresh()->state());
        $this->postJson('/gate/scan', ['code' => $code])->assertJson(['ok' => false, 'status' => 'used']);
    }

    public function test_expired_unknown_and_revoked_passes_are_refused(): void
    {
        $guard = $this->as('guard@school.test');
        [, $code] = $this->issue(['hours' => 1]);
        $this->travel(2)->hours();
        $this->postJson('/gate/scan', ['code' => $code])->assertJson(['ok' => false, 'status' => 'expired']);

        $this->postJson('/gate/scan', ['code' => 'VP-nope'])->assertJson(['ok' => false, 'status' => 'unknown']);
        $this->postJson('/gate/scan', ['code' => "' OR 1=1--"])->assertJson(['ok' => false, 'status' => 'unknown']);

        [$p2, $code2] = $this->issue();
        $this->post("/gate/passes/{$p2->id}/revoke")->assertRedirect();
        $this->assertSame('revoked', $p2->fresh()->state());
        $this->postJson('/gate/scan', ['code' => $code2])->assertJson(['ok' => false, 'status' => 'revoked']);
    }

    public function test_reissue_invalidates_old_qr_and_manual_check_out(): void
    {
        $guard = $this->as('guard@school.test');
        [$pass, $old] = $this->issue();
        $this->post("/gate/passes/{$pass->id}/reissue")->assertRedirect();
        $new = session('visitor_pass_codes.'.$pass->id);
        $this->assertNotSame($old, $new);
        $this->postJson('/gate/scan', ['code' => $old])->assertJson(['status' => 'unknown']);
        $this->postJson('/gate/scan', ['code' => $new])->assertJson(['status' => 'present']);

        $this->post("/gate/passes/{$pass->id}/reissue")->assertStatus(422); // used passes cannot get a new QR
        $this->post("/gate/passes/{$pass->id}/check-out")->assertSessionHas('ok');
        $this->assertNotNull($pass->fresh()->checked_out_at);
        $this->post("/gate/passes/{$pass->id}/check-out")->assertSessionHas('error');
    }

    public function test_logbook_search_filters_and_pagination(): void
    {
        $guard = $this->as('guard@school.test');
        VisitorPasses::issue(['visitor_name' => 'Juan Santos', 'purpose' => 'Delivery', 'hours' => 2], $guard);
        [$inside, $code] = VisitorPasses::issue(['visitor_name' => 'Ana Reyes', 'purpose' => 'Enrollment', 'hours' => 2], $guard);
        VisitorPasses::scan($code, $guard);

        $this->get('/gate/visitors?q=Juan')->assertOk()->assertSee('Juan Santos')->assertDontSee('Ana Reyes');
        $this->get('/gate/visitors?status=inside')->assertOk()->assertSee('Ana Reyes')->assertDontSee('Juan Santos');
        $this->get('/gate/visitors?day=today')->assertOk()->assertSee('Ana Reyes');
        $this->get('/gate/visitors?status=bogus')->assertSessionHasErrors('status');

        for ($i = 0; $i < 30; $i++) {
            VisitorPasses::issue(['visitor_name' => "Guest $i", 'purpose' => 'Tour', 'hours' => 1], $guard);
        }
        $this->get('/gate/visitors')->assertOk()->assertSee('page=2', false);
    }

    public function test_validation_and_role_and_module_checks(): void
    {
        $this->as('guard@school.test');
        $this->post('/gate/passes', ['visitor_name' => '', 'purpose' => '', 'hours' => 100])->assertSessionHasErrors(['visitor_name', 'purpose', 'hours']);
        $this->post('/gate/passes', ['visitor_name' => '<script>alert(1)</script>', 'purpose' => 'x', 'hours' => 1]);
        $this->get('/gate/visitors')->assertDontSee('<script>alert(1)</script>', false);

        $this->as('admin@school.test');
        $this->get('/gate/visitors')->assertOk();
        $this->get('/dashboard')->assertOk()->assertSee('Visitors');

        foreach (['teacher@school.test', 'cashier@school.test', 'parent@school.test'] as $email) {
            $this->as($email);
            $this->get('/gate/visitors')->assertForbidden();
            $this->postJson('/gate/scan', ['code' => 'VP-x'])->assertForbidden();
        }

        $this->as('admin@school.test');
        Setting::put('modules', json_encode(['finance']));
        $this->assertFalse(School::module('gate'));
        $this->get('/gate/visitors')->assertNotFound();
    }
}
