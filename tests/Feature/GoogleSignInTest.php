<?php

namespace Tests\Feature;

use App\Models\Setting;
use App\Models\User;
use App\Notifications\SignInCode;
use App\Services\GoogleSignIn;
use App\Support\SchoolMail;
use App\Support\TwoStep;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class GoogleSignInTest extends TestCase
{
    use RefreshDatabase;

    private const CLIENT = 'abc.apps.googleusercontent.com';

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        User::factory()->create(['role' => 'admin']); // the first-run screen stays away
        Setting::put('deployment_mode', 'hosted');
        Setting::put('google_signin', '1');
        Setting::put('google_client_id', self::CLIENT);
        Setting::put('google_client_secret', Crypt::encryptString('shh'));
        Setting::put('google_domains', '');
        Http::fake([GoogleSignIn::TOKEN_URL => fn () => Http::response(['access_token' => 'x', 'id_token' => $this->token($this->claims)])]);
    }

    private function token(array $claims = []): string
    {
        $c = array_merge(['iss' => 'https://accounts.google.com', 'aud' => self::CLIENT, 'exp' => time() + 300, 'email_verified' => true, 'sub' => 'g-123', 'email' => 'ana@school.edu.ph'], $claims);
        $b = fn ($a) => rtrim(strtr(base64_encode(json_encode($a)), '+/', '-_'), '=');

        return $b(['alg' => 'RS256']).'.'.$b($c).'.sig';
    }

    /** Claims for the next token response. One closure stub reads this, since later Http::fake() stubs never win over earlier ones. */
    private array $claims = [];

    private function fakeGoogle(array $claims = []): void
    {
        $this->claims = $claims;
    }

    /** Starts the flow and returns the state Google would send back. */
    private function start(string $route = 'google.redirect', string $method = 'get'): string
    {
        $r = $this->{$method}(route($route));
        $r->assertRedirect();
        $this->assertStringStartsWith(GoogleSignIn::AUTH_URL, $r->headers->get('Location'));
        parse_str(parse_url($r->headers->get('Location'), PHP_URL_QUERY), $q);
        $this->assertSame('S256', $q['code_challenge_method']);
        $this->assertSame(route('google.callback'), $q['redirect_uri']);

        return $q['state'];
    }

    private function googleReturns(string $state)
    {
        return $this->get(route('google.callback', ['state' => $state, 'code' => 'c0de']));
    }

    public function test_login_page_shows_the_button_only_when_enabled(): void
    {
        $this->get('/login')->assertSee(__('google.button'));
        Setting::put('google_signin', '0');
        $this->get('/login')->assertDontSee(__('google.button'));
        $this->get(route('google.redirect'))->assertNotFound();
    }

    public function test_student_signs_in_by_verified_email_and_gets_linked(): void
    {
        $s = User::factory()->create(['role' => 'student', 'email' => 'Ana@school.edu.ph']);
        $this->fakeGoogle();
        $this->googleReturns($this->start())->assertRedirect(route('portal'));
        $this->assertAuthenticatedAs($s);
        $this->assertSame('g-123', $s->fresh()->google_sub);
        $this->assertNotNull($s->fresh()->last_login_at);
        $this->assertDatabaseHas('audit_logs', ['action' => 'login', 'user_id' => $s->id]);
        Http::assertSent(fn ($req) => $req['code_verifier'] !== '' && $req['client_secret'] === 'shh');
    }

    public function test_linked_student_signs_in_by_google_id_even_with_another_email(): void
    {
        $s = User::factory()->create(['role' => 'student', 'email' => 'old@elsewhere.test', 'google_sub' => 'g-123']);
        $this->fakeGoogle();
        $this->googleReturns($this->start())->assertRedirect(route('portal'));
        $this->assertAuthenticatedAs($s);
    }

    public function test_teacher_and_parent_are_refused(): void
    {
        foreach (['teacher', 'parent'] as $role) {
            User::where('email', 'ana@school.edu.ph')->delete();
            User::factory()->create(['role' => $role, 'email' => 'ana@school.edu.ph']);
            $this->fakeGoogle();
            $this->googleReturns($this->start())->assertRedirect(route('login'))->assertSessionHasErrors(['google' => __('google.students_only')]);
            $this->assertGuest();
        }
    }

    public function test_inactive_student_is_refused(): void
    {
        User::factory()->create(['role' => 'student', 'email' => 'ana@school.edu.ph', 'is_active' => false]);
        $this->fakeGoogle();
        $this->googleReturns($this->start())->assertSessionHasErrors(['google' => __('google.inactive')]);
        $this->assertGuest();
    }

    public function test_wrong_domain_is_refused(): void
    {
        Setting::put('google_domains', 'school.edu.ph');
        User::factory()->create(['role' => 'student', 'email' => 'ana@gmail.com']);
        $this->fakeGoogle(['email' => 'ana@gmail.com']);
        $this->googleReturns($this->start())->assertSessionHasErrors(['google' => __('google.domain')]);
        $this->assertGuest();
    }

    public function test_bad_state_is_refused_without_calling_google(): void
    {
        User::factory()->create(['role' => 'student', 'email' => 'ana@school.edu.ph']);
        $this->fakeGoogle();
        $this->start();
        $this->googleReturns('forged')->assertSessionHasErrors(['google' => __('google.state')]);
        $this->assertGuest();
        Http::assertNothingSent();
    }

    public function test_bad_token_claims_are_refused(): void
    {
        User::factory()->create(['role' => 'student', 'email' => 'ana@school.edu.ph']);
        foreach ([['aud' => 'other'], ['iss' => 'https://evil.test'], ['exp' => time() - 10], ['email_verified' => false]] as $bad) {
            $this->fakeGoogle($bad);
            $this->googleReturns($this->start())->assertSessionHasErrors(['google' => __('google.failed')]);
            $this->assertGuest();
        }
        Http::assertSentCount(4);
    }

    public function test_unknown_email_is_refused_and_never_created(): void
    {
        $this->fakeGoogle(['email' => 'new@school.edu.ph']);
        $this->googleReturns($this->start())->assertSessionHasErrors(['google' => __('google.unknown')]);
        $this->assertGuest();
        $this->assertDatabaseMissing('users', ['email' => 'new@school.edu.ph']);
    }

    public function test_placeholder_email_never_matches_an_existing_student(): void
    {
        $s = User::factory()->create(['role' => 'student', 'email' => 'x@no-email.invalid']);
        $this->fakeGoogle(['email' => 'x@no-email.invalid']);
        $this->googleReturns($this->start())->assertSessionHasErrors(['google' => __('google.unknown')]);
        $this->assertGuest();
        $this->assertNull($s->fresh()->google_sub);
    }

    public function test_email_match_is_refused_when_student_linked_another_google_account(): void
    {
        $s = User::factory()->create(['role' => 'student', 'email' => 'ana@school.edu.ph', 'google_sub' => 'g-owner']);
        $this->fakeGoogle(['sub' => 'g-attacker']);
        $this->googleReturns($this->start())->assertSessionHasErrors(['google' => __('google.other_linked')]);
        $this->assertGuest();
        $this->assertSame('g-owner', $s->fresh()->google_sub);
    }

    public function test_domains_require_a_matching_hd_claim(): void
    {
        Setting::put('google_domains', 'school.edu.ph');
        $s = User::factory()->create(['role' => 'student', 'email' => 'ana@school.edu.ph']);
        foreach ([[], ['hd' => 'other.edu.ph']] as $claims) { // consumer account (no hd) or another Workspace
            $this->fakeGoogle($claims);
            $this->googleReturns($this->start())->assertSessionHasErrors(['google' => __('google.domain')]);
            $this->assertGuest();
        }
        $this->fakeGoogle(['hd' => 'school.edu.ph']);
        $this->googleReturns($this->start())->assertRedirect(route('portal'));
        $this->assertAuthenticatedAs($s);
    }

    public function test_two_step_is_required_after_google(): void
    {
        Notification::fake();
        SchoolMail::save(['mail_host' => 'smtp.example.com', 'mail_port' => 587, 'mail_encryption' => 'tls', 'mail_username' => 'u', 'mail_password' => 'p@ss', 'mail_from_address' => 'noreply@example.com', 'mail_from_name' => 'School']);
        Setting::put('two_step', 'all');
        $s = User::factory()->create(['role' => 'student', 'email' => 'ana@school.edu.ph']);
        $this->assertTrue(TwoStep::requiredFor($s->fresh()));
        $this->fakeGoogle();
        $this->googleReturns($this->start())->assertRedirect(route('login.verify'))->assertSessionHas('two_step.id', $s->id);
        $this->assertGuest();
        $this->assertNull($s->fresh()->last_login_at);
        $this->assertDatabaseMissing('audit_logs', ['action' => 'login', 'user_id' => $s->id]);
        Notification::assertSentTo($s, SignInCode::class);
    }

    public function test_unreadable_secret_says_so(): void
    {
        Setting::put('google_client_secret', 'not-encrypted');
        User::factory()->create(['role' => 'student', 'email' => 'ana@school.edu.ph']);
        $this->googleReturns($this->start())->assertSessionHasErrors(['google' => __('google.secret')]);
        $this->assertGuest();
        Http::assertNothingSent();
    }

    public function test_student_links_and_unlinks_from_profile(): void
    {
        $s = User::factory()->create(['role' => 'student', 'email' => 'ana@other.test']);
        $this->actingAs($s->fresh());
        $this->get(route('profile.edit'))->assertSee(__('google.link'));
        $this->fakeGoogle();
        $this->googleReturns($this->start('google.link', 'post'))->assertRedirect(route('profile.edit'));
        $this->assertSame('g-123', $s->fresh()->google_sub);
        $this->get(route('profile.edit'))->assertSee(__('google.unlink'));
        $this->delete(route('google.unlink'))->assertRedirect(route('profile.edit'));
        $this->assertNull($s->fresh()->google_sub);
    }

    public function test_staff_cannot_link(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'teacher'])->fresh());
        $this->post(route('google.link'))->assertNotFound();
        $this->delete(route('google.unlink'))->assertForbidden();
    }
}
