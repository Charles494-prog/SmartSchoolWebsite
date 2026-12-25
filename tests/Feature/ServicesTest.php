<?php

namespace Tests\Feature;

use App\Models\AccountInvite;
use App\Models\AuditLog;
use App\Models\SchoolService;
use App\Models\ServiceRequest;
use App\Models\Setting;
use App\Models\StudentAccount;
use App\Models\User;
use App\Services\AccountSetup;
use App\Services\DocumentRequests;
use App\Support\Nav;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class ServicesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
    }

    private function torRequest(): array
    {
        $tor = SchoolService::where('name', 'like', 'Transcript%')->first();
        $account = StudentAccount::with('enrollment.student')->get()->first(fn ($a) => $a->enrollment->student->user_id);
        $student = $account->enrollment->student;
        $this->actingAs($student->user)->post("/portal/services/{$student->id}", ['school_service_id' => $tor->id, 'copies' => 1, 'purpose' => 'College'])
            ->assertRedirect(route('portal.requests'));

        return [$tor, $account, $student, ServiceRequest::latest('id')->first()];
    }

    public function test_request_goes_through_every_step_in_order(): void
    {
        $tor = SchoolService::where('name', 'like', 'Transcript%')->first();
        $account = StudentAccount::with('enrollment.student')->get()->first(fn ($a) => $a->enrollment->student->user_id);
        $before = $account->balance();
        [, , $student, $req] = $this->torRequest();
        $this->assertSame('requested', $req->status);
        $this->assertEqualsWithDelta($before + $tor->fee, $account->fresh()->balance(), 0.01);
        $this->get('/portal/my-requests')->assertOk()->assertSee('Transcript')->assertSee('aria-current="step"', false)->assertSee('Pay on Payments');

        $reg = User::where('role', 'registrar')->first();
        $cashier = User::where('role', 'cashier')->first();
        // Registrar can't skip the payment step; finance can't confirm before it is paid.
        $this->actingAs($reg)->post("/requests/{$req->id}", ['action' => 'start'])->assertSessionHas('error', __('requests.err.order'));
        $this->actingAs($cashier)->post("/finance/document-requests/{$req->id}", ['action' => 'confirm_payment'])->assertSessionHas('error', __('requests.err.unpaid'));

        $this->post("/finance/accounts/{$account->enrollment_id}/pay", ['amount' => $tor->fee, 'method' => 'cash', 'paid_on' => today()->toDateString(), 'pay_key' => 'order:'.$req->account_charge_id]);
        $this->assertTrue($cashier->notifications()->get()->contains(fn ($n) => str_contains(json_encode($n->data), 'please confirm')), 'finance told to confirm');
        $this->get('/finance/document-requests')->assertOk()->assertSee('Transcript')->assertSee('Confirm payment');
        $this->post("/finance/document-requests/{$req->id}", ['action' => 'confirm_payment'])->assertSessionHas('ok');
        $this->assertSame('paid', $req->fresh()->status);
        $this->assertNotNull($req->fresh()->paid_at);
        $this->assertTrue($reg->notifications()->get()->contains(fn ($n) => str_contains(json_encode($n->data), 'Finance confirmed')));

        // Finance can't do registrar steps.
        $this->post("/requests/{$req->id}", ['action' => 'start'])->assertForbidden();

        $this->actingAs($reg);
        $this->post("/requests/{$req->id}", ['action' => 'ready'])->assertSessionHas('error', __('requests.err.order'));   // out of order
        $this->post("/requests/{$req->id}", ['action' => 'start'])->assertSessionHas('ok');
        $this->post("/requests/{$req->id}", ['action' => 'ready'])->assertSessionHas('ok');
        $this->post("/requests/{$req->id}", ['action' => 'send_back'])->assertSessionHasErrors('note');
        $this->post("/requests/{$req->id}", ['action' => 'send_back', 'note' => 'Wrong school year printed'])->assertSessionHas('ok');
        $this->assertSame('processing', $req->fresh()->status);
        $this->post("/requests/{$req->id}", ['action' => 'ready'])->assertSessionHas('ok');
        $this->post("/requests/{$req->id}", ['action' => 'complete'])->assertSessionHas('ok');

        $req->refresh();
        $this->assertSame('released', $req->status);
        $this->assertSame($reg->id, $req->released_by);
        $notes = $student->user->notifications()->get()->map(fn ($n) => json_encode($n->data))->implode(' ');
        foreach (['Finance confirmed your payment', 'started preparing', 'sent back a step: Wrong school year', 'is ready', 'was picked up'] as $bit) {
            $this->assertStringContainsString($bit, $notes);
        }
        $this->assertGreaterThanOrEqual(5, AuditLog::where('auditable_type', 'ServiceRequest')->where('auditable_id', $req->id)->count());
        $steps = DocumentRequests::steps($req);
        $this->assertSame(['done', 'done', 'done', 'done', 'done'], array_column($steps, 'state'));
        $this->actingAs($student->user)->get('/portal/my-requests')->assertOk()->assertSee('Picked up. All done.');
    }

    public function test_free_document_skips_payment(): void
    {
        $free = SchoolService::create(['name' => 'Enrollment certificate', 'fee' => 0, 'days' => 1]);
        $student = StudentAccount::with('enrollment.student')->get()->first(fn ($a) => $a->enrollment->student->user_id)->enrollment->student;
        $this->actingAs($student->user)->post("/portal/services/{$student->id}", ['school_service_id' => $free->id, 'copies' => 1])->assertSessionHas('ok');
        $req = ServiceRequest::latest('id')->first();
        $this->assertSame('paid', $req->status);
        $this->assertNull($req->account_charge_id);
        $steps = DocumentRequests::steps($req);
        $this->assertSame('skipped', $steps[1]['state']);
        $this->assertSame('No payment needed', $steps[1]['note']);
        $this->assertSame('current', $steps[2]['state']);
        $this->get('/portal/my-requests')->assertOk()->assertSee('No payment needed');
        $this->actingAs(User::where('role', 'registrar')->first())->post("/requests/{$req->id}", ['action' => 'start'])->assertSessionHas('ok');
    }

    public function test_decline_needs_a_reason_and_the_right_role(): void
    {
        [, $account, $student, $req] = $this->torRequest();
        $reg = User::where('role', 'registrar')->first();
        // At the payment step only finance can decline.
        $this->actingAs($reg)->post("/requests/{$req->id}", ['action' => 'decline', 'note' => 'x'])->assertForbidden();
        $this->actingAs(User::where('role', 'cashier')->first());
        $this->post("/finance/document-requests/{$req->id}", ['action' => 'decline'])->assertSessionHasErrors('note');
        $this->post("/finance/document-requests/{$req->id}", ['action' => 'decline', 'note' => 'Duplicate request'])->assertSessionHas('ok');
        $req->refresh();
        $this->assertSame('declined', $req->status);
        $this->assertSame('requested', $req->declined_step);
        $this->assertTrue($req->charge->is_void);
        $this->assertSame('stopped', DocumentRequests::steps($req)[1]['state']);
        $this->actingAs($student->user)->get('/portal/my-requests')->assertOk()->assertSee('Duplicate request');
        // Students and parents can't move steps.
        $this->post("/requests/{$req->id}", ['action' => 'start'])->assertForbidden();
        $this->post("/finance/document-requests/{$req->id}", ['action' => 'confirm_payment'])->assertForbidden();
    }

    public function test_parent_sees_their_childs_requests_only(): void
    {
        [, , $student, $req] = $this->torRequest();
        $parent = $student->guardians()->whereNotNull('user_id')->first()?->user;
        if ($parent) {
            $this->actingAs($parent)->get('/portal/my-requests?child='.$student->id)->assertOk()->assertSee('Transcript');
        }
        $other = User::where('role', 'parent')->get()->first(fn ($p) => ! $p->children()->whereKey($student->id)->exists() && $p->children()->exists());
        $this->actingAs($other)->get('/portal/my-requests?child='.$student->id)->assertOk()->assertDontSee('data-request="'.$req->id.'"', false);
    }

    public function test_registrar_has_no_attendance_or_teaching_and_librarian_no_student_list(): void
    {
        $labels = fn ($email) => collect(Nav::for(User::where('email', $email)->first()))->flatten(1)->pluck('label')->all();
        $this->assertNotContains('QR scanner', $labels('registrar@school.test'));
        $this->assertNotContains('Honor roll', $labels('registrar@school.test'));
        $this->assertContains('Grade approvals', $labels('registrar@school.test'));
        $this->assertNotContains('Students', $labels('librarian@school.test'));
    }

    public function test_student_can_add_at_most_two_parent_accounts(): void
    {
        Notification::fake();
        Setting::put('mail_host', 'smtp.example.test'); // invites are only sent when the school can email
        Setting::put('mail_from_address', 'office@example.test');
        $student = User::where('email', 'student@school.test')->first();
        $this->actingAs($student)->post('/welcome', ['parent_email' => 'p2@example.com', 'parent_name' => 'P2', 'parent_phone' => '0917'])->assertSessionHasNoErrors()->assertSessionHas('ok', fn ($m) => str_contains($m, 'p2@'));
        AccountSetup::complete(AccountInvite::where('email', 'p2@example.com')->firstOrFail(), 'Secret-pass-1');
        $this->assertSame(2, $student->student->guardians()->whereNotNull('user_id')->count());
        $this->post('/welcome', ['parent_email' => 'p3@example.com', 'parent_name' => 'P3'])->assertStatus(422);
    }
}
