<?php

namespace Tests\Feature;

use App\Models\Payment;
use App\Models\StudentAccount;
use App\Models\User;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class FinanceDocumentAccessTest extends TestCase
{
    use RefreshDatabase;

    private User $parent;

    private StudentAccount $account;

    private Payment $payment;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $this->parent = User::where('email', 'parent@school.test')->first();
        $kid = $this->parent->children()->first();
        $this->account = $kid->currentEnrollment()->account;
        $this->payment = Payment::create(['student_account_id' => $this->account->id, 'or_number' => 'OR-T1', 'amount' => 100, 'method' => 'cash', 'paid_on' => today(), 'received_by' => User::where('role', 'cashier')->value('id')]);
    }

    private function setParentAccess(array $list): void
    {
        $kid = $this->account->enrollment->student;
        $gid = $kid->guardians()->where('user_id', $this->parent->id)->first()->id;
        $kid->guardians()->updateExistingPivot($gid, ['access' => json_encode($list)]);
    }

    public function test_parent_with_pay_access_can_open_receipt_and_statement(): void
    {
        $this->setParentAccess(['grades', 'pay']);
        $this->actingAs($this->parent)->get("/finance/receipt/{$this->payment->id}")->assertOk();
        $this->get("/finance/soa/{$this->account->enrollment_id}")->assertOk();
    }

    public function test_parent_without_pay_access_cannot_open_receipt_or_statement(): void
    {
        $this->setParentAccess(['grades']);
        $this->actingAs($this->parent)->get("/finance/receipt/{$this->payment->id}")->assertForbidden();
        $this->get("/finance/soa/{$this->account->enrollment_id}")->assertForbidden();
    }

    public function test_teachers_and_other_staff_cannot_open_finance_documents(): void
    {
        $teacher = User::where('email', 'teacher@school.test')->first();
        foreach ([$teacher, User::where('role', 'librarian')->first(), User::where('role', 'guidance')->first()] as $u) {
            $this->actingAs($u)->get("/finance/receipt/{$this->payment->id}")->assertForbidden();
            $this->get("/finance/soa/{$this->account->enrollment_id}")->assertForbidden();
        }
    }

    public function test_student_and_cashier_can_open_them(): void
    {
        $student = $this->account->enrollment->student->user;
        if ($student) {
            $this->actingAs($student)->get("/finance/soa/{$this->account->enrollment_id}")->assertOk();
        }
        $this->actingAs(User::where('role', 'cashier')->first())->get("/finance/receipt/{$this->payment->id}")->assertOk();
    }
}
