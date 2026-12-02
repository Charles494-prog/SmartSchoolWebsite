<?php

namespace Tests\Feature;

use App\Models\AccountInvite;
use App\Models\Application;
use App\Models\AuditLog;
use App\Models\GradeLevel;
use App\Models\Student;
use App\Models\User;
use App\Notifications\AccountSetupLink;
use App\Notifications\ParentInvite;
use App\Services\AccountSetup;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class AccountSetupTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        Storage::fake('local');
        Notification::fake();
    }

    private function apply(array $extra = []): Application
    {
        $this->post('/apply', $extra + [
            'grade_level_id' => GradeLevel::where('name', 'Grade 8')->value('id'), 'applicant_type' => 'new',
            'first_name' => 'Lea', 'last_name' => 'Salonga', 'sex' => 'Female', 'birthdate' => '2012-02-22', 'address' => 'Manila',
            'guardian_name' => 'Mama Salonga', 'guardian_relationship' => 'Mother', 'guardian_phone' => '09171234567', 'guardian_email' => 'mama.salonga@example.com',
            'documents' => ['birth_certificate' => UploadedFile::fake()->create('psa.pdf', 100, 'application/pdf')], 'consent' => '1',
        ])->assertRedirect();

        return Application::where('last_name', 'Salonga')->latest('id')->firstOrFail();
    }

    private function approve(Application $app): Student
    {
        $this->actingAs(User::where('email', 'registrar@school.test')->first());
        $this->post("/applications/{$app->id}/decide", ['decision' => 'approve'])->assertRedirect();

        return Student::where('last_name', 'Salonga')->latest('id')->firstOrFail();
    }

    private function sentTo(string $email, string $class): ?object
    {
        $found = null;
        Notification::assertSentTo(new AnonymousNotifiable, $class, function ($n, $ch, $notifiable) use ($email, &$found) {
            if (($notifiable->routes['mail'] ?? null) === $email) {
                $found = $n;

                return true;
            }

            return false;
        });

        return $found;
    }

    public function test_approval_creates_the_student_login_and_emails_a_setup_link_not_a_parent_account(): void
    {
        $student = $this->approve($this->apply(['student_email' => 'lea@example.com']));

        $user = $student->user;
        $this->assertSame('student', $user->role);
        $this->assertSame('lea@example.com', $user->email);
        $this->assertSame($student->student_no, $user->username);
        $this->assertNull(User::where('email', 'mama.salonga@example.com')->first(), 'no parent login on approval');
        $this->assertSame('Mama Salonga', $student->guardians()->first()->name, 'guardian kept for the profile');
        $mail = $this->sentTo('lea@example.com', AccountSetupLink::class);
        $this->assertFalse($mail->forGuardian);
        $this->assertTrue(AuditLog::where('action', 'account_setup_issued')->exists());
        $this->assertFalse(AccountInvite::first()->getAttributes()['token'] === AccountInvite::first()->token, 'token stored encrypted');
    }

    public function test_without_a_student_email_the_link_goes_to_the_guardian_and_login_works_by_student_number(): void
    {
        $student = $this->approve($this->apply());
        $mail = $this->sentTo('mama.salonga@example.com', AccountSetupLink::class);
        $this->assertTrue($mail->forGuardian);
        $this->assertFalse(AccountSetup::hasRealEmail($student->user->email));

        auth()->logout();
        $this->get($mail->url)->assertOk()->assertSee($student->student_no);
        $this->post($mail->url, ['password' => 'Lea-secret-9', 'password_confirmation' => 'Lea-secret-9'])->assertRedirect(route('portal'));
        $this->assertAuthenticatedAs($student->user);
        $this->assertFalse($student->user->fresh()->must_change_password);

        auth()->logout();
        $this->post('/login', ['email' => $student->student_no, 'password' => 'Lea-secret-9'])->assertRedirect();
        $this->assertAuthenticatedAs($student->user);
    }

    public function test_link_works_once_and_expires(): void
    {
        $student = $this->approve($this->apply());
        $url = $this->sentTo('mama.salonga@example.com', AccountSetupLink::class)->url;
        auth()->logout();

        $this->post($url, ['password' => 'Lea-secret-9', 'password_confirmation' => 'Lea-secret-9'])->assertRedirect();
        auth()->logout();
        $this->get($url)->assertStatus(410);
        $this->post($url, ['password' => 'Other-pass-9', 'password_confirmation' => 'Other-pass-9'])->assertStatus(410);

        // A fresh link expires after 7 days.
        $this->actingAs(User::where('email', 'registrar@school.test')->first())->post(route('students.account.resend', $student))->assertRedirect(route('students.account.slip', $student));
        $invite = AccountSetup::current($student);
        $fresh = AccountSetup::url($invite);
        auth()->logout();
        $this->travel(8)->days();
        $this->get($fresh)->assertForbidden(); // signature expired
        $this->assertNull(AccountSetup::find($invite->token));
    }

    public function test_short_code_from_the_slip_leads_to_the_setup_page(): void
    {
        $student = $this->approve($this->apply());
        $invite = AccountSetup::current($student);
        auth()->logout();
        $this->post('/account/setup', ['login' => $student->student_no, 'code' => 'XXXX-XXXX'])->assertSessionHasErrors('code');
        $this->post('/account/setup', ['login' => $student->student_no, 'code' => strtolower($invite->code)])->assertRedirect();
    }

    public function test_slip_renders_with_qr_for_registrar_and_admin_only(): void
    {
        $student = $this->approve($this->apply());
        $this->get(route('students.account.slip', $student))->assertOk()->assertSee('data:image/svg+xml;base64,', false)->assertSee(AccountSetup::current($student)->code);
        $this->actingAs(User::where('role', 'admin')->first())->get(route('students.account.slip', $student))->assertOk();
        foreach (['teacher@school.test', 'cashier@school.test', 'student@school.test'] as $email) {
            if ($u = User::where('email', $email)->first()) {
                $this->actingAs($u)->get(route('students.account.slip', $student))->assertForbidden();
                $this->post(route('students.account.resend', $student))->assertForbidden();
            }
        }
    }

    public function test_staff_reset_uses_a_setup_link_instead_of_a_password(): void
    {
        $student = User::where('email', 'student@school.test')->first()->student;
        $oldHash = $student->user->password;
        $this->actingAs(User::where('email', 'registrar@school.test')->first())
            ->post(route('students.account', $student), ['email' => 'student@school.test'])
            ->assertRedirect(route('students.account.slip', $student))
            ->assertSessionHas('ok', fn ($m) => ! str_contains($m, 'password:'));
        $this->assertSame($oldHash, $student->user->fresh()->password, 'password untouched until the link is used');
        $url = $this->sentTo('student@school.test', AccountSetupLink::class)->url;
        auth()->logout();
        $this->post($url, ['password' => 'New-secret-77', 'password_confirmation' => 'New-secret-77'])->assertRedirect();
        $this->post('/logout');
        $this->post('/login', ['email' => 'student@school.test', 'password' => 'New-secret-77'])->assertRedirect();
        $this->assertAuthenticatedAs($student->user);
    }

    public function test_parent_invite_creates_the_parent_and_links_the_guardian(): void
    {
        $su = User::where('email', 'student@school.test')->first();
        $before = $su->student->guardians()->whereNotNull('user_id')->count();
        $this->actingAs($su)->post('/welcome', ['parent_name' => 'Tita Ana', 'parent_email' => 'ana@example.com', 'parent_relationship' => 'Guardian', 'new_access' => ['grades']])
            ->assertSessionHas('ok', fn ($m) => str_contains($m, 'ana@example.com'));
        $this->assertNull(User::where('email', 'ana@example.com')->first());
        $url = $this->sentTo('ana@example.com', ParentInvite::class)->url;

        auth()->logout();
        $this->get($url)->assertOk()->assertSee('ana@example.com');
        $this->post($url, ['name' => 'Ana Reyes', 'password' => 'Parent-pass-1', 'password_confirmation' => 'Parent-pass-1'])->assertRedirect(route('portal'));
        $parent = User::where('email', 'ana@example.com')->firstOrFail();
        $this->assertSame('parent', $parent->role);
        $this->assertAuthenticatedAs($parent);
        $this->assertSame($before + 1, $su->student->guardians()->whereNotNull('user_id')->count());
        $pivot = $su->student->guardians()->withPivot('access', 'relationship')->where('guardians.user_id', $parent->id)->first()->pivot;
        $this->assertSame('Guardian', $pivot->relationship);
        $this->assertSame(['grades'], json_decode($pivot->access, true));
        $this->get($url)->assertStatus(410);
    }
}
