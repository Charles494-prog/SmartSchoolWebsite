<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Discount;
use App\Models\Enrollment;
use App\Models\FeeItem;
use App\Models\LedgerEntry;
use App\Models\Payment;
use App\Models\PaymentPlan;
use App\Models\PaymentProof;
use App\Models\SchoolYear;
use App\Models\StudentAccount;
use App\Notifications\GeneralNotice;
use App\Services\Billing;
use App\Services\Ledger;
use App\Support\RowLock;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class FinanceController extends Controller
{
    /** Transactions: find a student, see their balance, take a payment. Overdue/settled are filters; receipts are a tab. */
    public function index(Request $request)
    {
        $sy = SchoolYear::current();
        $view = in_array($request->query('view'), ['balances', 'receipts'], true) ? $request->query('view') : 'balances';
        $filter = in_array($request->query('filter'), ['all', 'overdue', 'settled', 'unassessed'], true) ? $request->query('filter') : 'balance';
        $q = Enrollment::with(['student', 'gradeLevel', 'section', 'account.payments', 'account.installments'])->where('school_year_id', $sy?->id)->whereIn('status', ['enrolled', 'promoted', 'retained']);
        if ($t = trim((string) $request->query('q'))) {
            $q->whereHas('student', fn ($s) => $s->where('last_name', 'like', "%$t%")->orWhere('first_name', 'like', "%$t%")->orWhere('student_no', 'like', "%$t%")->orWhere('lrn', 'like', "%$t%"));
        }
        $all = $q->get()->sortBy('student.last_name')->values();
        $rows = $all->filter(fn ($e) => match ($filter) {
            'overdue' => $e->account && $e->account->overdueAmount() > 0,
            'settled' => $e->account && $e->account->net_amount > 0 && $e->account->balance() <= 0,
            'unassessed' => ! $e->account?->assessed_at || $e->account->net_amount <= 0,
            'all' => true,
            default => $e->account && $e->account->balance() > 0,
        })->values();
        $accounts = StudentAccount::whereHas('enrollment', fn ($e) => $e->where('school_year_id', $sy?->id))->with('payments', 'installments')->get();
        $billed = $accounts->sum('net_amount');
        $collected = (float) Payment::where('is_void', false)->whereIn('student_account_id', $accounts->pluck('id'))->sum('amount');

        return view('finance.index', [
            'rows' => $rows, 'view' => $view, 'filter' => $filter,
            'billed' => $billed, 'collected' => $collected, 'rate' => $billed > 0 ? round($collected / $billed * 100, 1) : 0,
            'counts' => [
                'balance' => $accounts->filter(fn ($a) => $a->balance() > 0)->count(),
                'overdue' => $accounts->filter(fn ($a) => $a->overdueAmount() > 0)->count(),
                'settled' => $accounts->filter(fn ($a) => $a->net_amount > 0 && $a->balance() <= 0)->count(),
                'unassessed' => Enrollment::where('school_year_id', $sy?->id)->whereIn('status', ['enrolled', 'promoted', 'retained'])->where(fn ($q) => $q->doesntHave('account')->orWhereHas('account', fn ($a) => $a->whereNull('assessed_at')->orWhere('net_amount', '<=', 0)))->count(),
            ],
            'overdueTotal' => $accounts->sum(fn ($a) => $a->overdueAmount()),
            'pendingOnline' => PaymentProof::where('status', 'pending')->count(),
            'receipts' => $view === 'receipts' ? Payment::with('account.enrollment.student', 'receiver')->latest('paid_on')->latest('id')
                ->when($t ?? null, fn ($r, $t) => $r->whereHas('account.enrollment.student', fn ($s) => $s->where('last_name', 'like', "%$t%")->orWhere('first_name', 'like', "%$t%"))->orWhere('or_number', 'like', "%$t%"))
                ->paginate(30)->withQueryString() : null,
        ]);
    }

    public function show(Enrollment $enrollment)
    {
        $enrollment->load(['student', 'gradeLevel', 'schoolYear', 'section', 'account.installments', 'account.payments.receiver', 'account.discounts.discount']);

        $paid = $enrollment->account?->paidAmount() ?? 0;

        return view('finance.show', [
            'plans' => PaymentPlan::options(),
            'paid' => $paid,
            'gradeHasFees' => FeeItem::where('school_year_id', $enrollment->school_year_id)->where('amount', '>', 0)
                ->where(fn ($q) => $q->whereNull('grade_level_id')->orWhere('grade_level_id', $enrollment->grade_level_id))->exists(),
            'e' => $enrollment,
            'a' => $enrollment->account,
            'discounts' => Discount::orderBy('name')->get(),
            // Assessed accounts show the lines the student was charged; before assessment, the grade's current fees.
            'fees' => $enrollment->account ? $enrollment->account->fees()->orderBy('name')->get()
                : FeeItem::where('school_year_id', $enrollment->school_year_id)->where(fn ($q) => $q->whereNull('grade_level_id')->orWhere('grade_level_id', $enrollment->grade_level_id))->get(),
        ]);
    }

    public function assess(Request $request, Enrollment $enrollment)
    {
        $data = $request->validate(['payment_plan' => 'required|exists:payment_plans,id', 'discount_ids' => 'array', 'discount_ids.*' => 'exists:discounts,id']);
        $a = $enrollment->account;
        if ($a?->payments()->where('is_void', false)->exists() && ! $request->user()->isAdmin()) {
            // Once money has come in, only an administrator may change the plan or the discounts.
            $had = $a->discounts()->pluck('discount_id')->map(fn ($i) => (int) $i)->sort()->values()->all();
            $want = collect($data['discount_ids'] ?? [])->map(fn ($i) => (int) $i)->sort()->values()->all();
            if ($had !== $want || (string) $a->payment_plan !== (string) $data['payment_plan']) {
                return back()->with('error', 'Payments were already received on this account. Ask an administrator to change the plan or discounts.');
            }
        }
        Billing::assess($enrollment, $data['payment_plan'], $data['discount_ids'] ?? []);

        return back()->with('ok', 'Statement of account updated.');
    }

    /** Adjust the installment schedule by hand (dates and amounts). The total must stay the same. */
    public function schedule(Request $request, Enrollment $enrollment)
    {
        $a = $enrollment->account;
        abort_unless($a, 404);
        $data = $request->validate([
            'rows' => 'required|array|min:1|max:24',
            'rows.*.label' => 'required|max:40',
            'rows.*.due_on' => 'required|date',
            'rows.*.amount' => 'required|numeric|min:0',
        ]);
        $sum = round(collect($data['rows'])->sum(fn ($r) => (float) $r['amount']), 2);
        if (abs($sum - $a->net_amount) > 0.009) {
            return back()->withInput()->with('error', 'The payments add up to '.Billing::peso($sum).' but the total due is '.Billing::peso($a->net_amount).'. Please make them equal.');
        }
        DB::transaction(function () use ($a, $data) {
            $a->installments()->delete();
            foreach (collect($data['rows'])->sortBy('due_on') as $r) {
                $a->installments()->create(['label' => $r['label'], 'due_on' => $r['due_on'], 'amount' => round((float) $r['amount'], 2)]);
            }
        });
        AuditLog::record('schedule', $a, [], ['rows' => $data['rows']], 'Installments edited by hand');

        return back()->with('ok', 'Payment schedule saved.');
    }

    public function pay(Request $request, Enrollment $enrollment)
    {
        $a = $enrollment->account;
        abort_unless($a, 404);
        $data = $request->validate([
            'amount' => 'required|numeric|min:0.01|max:'.max(0, $a->balance()),
            'method' => 'required|in:'.implode(',', array_keys(array_diff_key(Payment::METHODS, ['online' => 1]))),
            'reference' => 'nullable|required_unless:method,cash|max:60',
            'purpose' => 'nullable|max:255', 'pay_key' => 'nullable|max:255',
        ], ['amount.max' => 'Amount is more than the remaining balance ('.Billing::peso($a->balance()).').', 'reference.required_unless' => 'Enter the reference/check number.']);
        $payment = RowLock::transaction(function () use ($a, $data) {
            RowLock::take($a);
            if ($data['amount'] > $a->balance() + 0.001) {
                throw ValidationException::withMessages(['amount' => 'Amount is more than the remaining balance ('.Billing::peso($a->balance()).').']);
            }
            // The payment date is always the day it is recorded – never typed in.
            $p = $a->payments()->create(collect($data)->except('pay_key')->all() + ['paid_on' => today()->toDateString(), 'or_number' => Billing::nextOrNumber(), 'received_by' => auth()->id()]);
            Billing::allocate($p, $data['pay_key'] ?? null);

            return $p;
        });
        foreach ($enrollment->student->guardians()->whereNotNull('user_id')->with('user')->get() as $g) {
            $g->user?->notify(new GeneralNotice('Payment received', 'We received '.Billing::peso($payment->amount)." for {$enrollment->student->first_name} (OR {$payment->or_number}). Remaining balance: ".Billing::peso($a->balance()).'.', '/portal/account'));
        }

        return back()->with('ok', "Payment recorded. OR {$payment->or_number}.")->with('receipt', $payment->id);
    }

    public function void(Request $request, Payment $payment)
    {
        abort_unless(auth()->user()->isAdmin(), 403, 'Only an administrator can void a receipt.');
        $request->validate(['void_reason' => 'required|max:255']);
        Billing::voidPayment($payment, (string) $request->void_reason);

        return back()->with('ok', "OR {$payment->or_number} voided.");
    }

    /** The account's full history: every entry with a running balance. */
    public function ledger(Enrollment $enrollment)
    {
        $enrollment->load('student', 'gradeLevel', 'schoolYear', 'section');
        $a = $enrollment->account;
        abort_unless($a, 404);
        $entries = $a->ledger()->with('author', 'reversal')->get();
        $running = 0;
        $rows = $entries->map(function ($e) use (&$running) {
            $running += $e->amount_cents;

            return ['e' => $e, 'balance' => $running / 100];
        });

        return view('finance.ledger', ['e' => $enrollment, 'a' => $a, 'rows' => $rows->reverse()->values(), 'balance' => $running / 100]);
    }

    /** An administrator's correction to the balance, with a reason. The request key makes a resubmit harmless. */
    public function adjust(Request $request, Enrollment $enrollment)
    {
        abort_unless($request->user()->isAdmin(), 403, 'Only an administrator can adjust a balance.');
        $a = $enrollment->account;
        abort_unless($a, 404);
        $data = $request->validate([
            'direction' => 'required|in:add,reduce',
            'amount' => 'required|numeric|min:0.01|max:1000000',
            'reason' => 'required|string|min:3|max:150',
            'request_key' => 'required|string|max:40|alpha_dash',
        ]);
        $cents = Ledger::cents($data['amount']) * ($data['direction'] === 'add' ? 1 : -1);
        Ledger::adjust($a, $cents, 'Adjustment: '.$data['reason'], $data['request_key'], $request->user()->id);

        return back()->with('ok', 'Adjustment posted.');
    }

    /** Undo a manual adjustment by posting its opposite. Payments are undone by voiding the receipt. */
    public function reverse(Request $request, LedgerEntry $entry)
    {
        abort_unless($request->user()->isAdmin(), 403, 'Only an administrator can reverse an entry.');
        $data = $request->validate(['reason' => 'required|string|min:3|max:100']);
        if (! $entry->isReversible()) {
            return back()->with('error', 'Only manual adjustments can be reversed here. Void the receipt to undo a payment.');
        }
        if ($entry->reversal()->exists()) {
            return back()->with('ok', 'This entry was already reversed.');
        }
        Ledger::reverse($entry, $data['reason'], $request->user()->id);

        return back()->with('ok', 'Entry reversed.');
    }

    public function receipt(Payment $payment)
    {
        $payment->load('account.enrollment.student', 'account.enrollment.gradeLevel', 'account.enrollment.schoolYear', 'receiver');
        abort_unless(auth()->user()->canViewFinanceOf($payment->account->enrollment->student), 403);

        return Pdf::loadView('pdf.receipt', ['p' => $payment, 'a' => $payment->account])->setPaper([0, 0, 420, 400])->stream($payment->or_number.'.pdf');
    }

    public function soa(Enrollment $enrollment)
    {
        abort_unless(auth()->user()->canViewFinanceOf($enrollment->student), 403);
        $enrollment->load('student', 'gradeLevel', 'schoolYear', 'section', 'account.installments', 'account.payments', 'account.discounts.discount');
        abort_unless($enrollment->account, 404);
        $fees = $enrollment->account ? $enrollment->account->fees()->orderBy('name')->get()
            : FeeItem::where('school_year_id', $enrollment->school_year_id)->where(fn ($q) => $q->whereNull('grade_level_id')->orWhere('grade_level_id', $enrollment->grade_level_id))->get();

        return Pdf::loadView('pdf.soa', ['e' => $enrollment, 'a' => $enrollment->account, 'fees' => $fees])->setPaper('a4')->stream('SOA-'.$enrollment->student->student_no.'.pdf');
    }

    public function payments(Request $request)
    {
        // A typo'd or tampered date falls back to the default range instead of an empty list (or an error for arrays).
        $day = fn ($v, $default) => is_string($v) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $v) && checkdate((int) substr($v, 5, 2), (int) substr($v, 8, 2), (int) substr($v, 0, 4)) ? $v : $default;
        $from = $day($request->query('from'), now()->startOfMonth()->toDateString());
        $to = $day($request->query('to'), now()->toDateString());
        if ($from > $to) {
            [$from, $to] = [$to, $from];
        }
        $payments = Payment::with('account.enrollment.student', 'receiver')->whereBetween('paid_on', [$from, $to])->latest('paid_on')->latest('id')->get();

        return view('finance.payments', ['payments' => $payments, 'from' => $from, 'to' => $to, 'total' => $payments->where('is_void', false)->sum('amount')]);
    }

    public function overdue()
    {
        $sy = SchoolYear::current();
        $rows = StudentAccount::with('enrollment.student.guardians', 'enrollment.gradeLevel', 'enrollment.section', 'installments', 'payments')
            ->whereHas('enrollment', fn ($e) => $e->where('school_year_id', $sy?->id))->get()
            ->map(fn ($a) => ['a' => $a, 'overdue' => $a->overdueAmount(), 'balance' => $a->balance()])
            ->filter(fn ($r) => $r['overdue'] > 0)->sortByDesc('overdue');

        return view('finance.overdue', ['rows' => $rows]);
    }

    public function remind(Request $request)
    {
        $ids = $request->validate(['account_ids' => 'required|array', 'account_ids.*' => 'exists:student_accounts,id'])['account_ids'];
        $n = 0;
        foreach (StudentAccount::with('enrollment.student.guardians.user')->whereIn('id', $ids)->get() as $a) {
            $overdue = $a->overdueAmount();
            if ($overdue <= 0) {
                continue;
            }
            foreach ($a->enrollment->student->guardians as $g) {
                if ($g->user) {
                    $g->user->notify(new GeneralNotice('Payment reminder', "Overdue balance for {$a->enrollment->student->first_name}: ".Billing::peso($overdue).' (total balance '.Billing::peso($a->balance()).'). Please settle at the cashier. Thank you!', '/portal/account', true));
                    $n++;
                }
            }
        }
        AuditLog::record('reminders', null, [], ['accounts' => count($ids), 'notices' => $n], 'Sent overdue reminders');

        return back()->with('ok', "Sent $n reminder(s) (portal + email).");
    }
}
