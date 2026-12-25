<?php

namespace App\Http\Controllers;

use App\Models\PaymentChannel;
use App\Models\PaymentProof;
use App\Models\Setting;
use App\Models\Student;
use App\Models\User;
use App\Notifications\GeneralNotice;
use App\Services\Billing;
use App\Support\AdminAlerts;
use App\Support\ParentAccess;
use App\Support\PaymentConfirmation;
use App\Support\PaymentMethods;
use App\Support\PayOptions;
use App\Support\Role;
use App\Support\RowLock;
use App\Support\SafeImage;
use App\Support\School;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;

/**
 * Pay online (Online mode): parents/students pay through the school's GCash/bank channels and upload proof;
 * the cashier approves it, which records the payment and issues the official receipt.
 */
class OnlinePaymentController extends Controller
{
    // ------------------------------------------------------------ admin: payment channels

    public function channels()
    {
        return view('finance.channels', ['channels' => PaymentChannel::orderBy('name')->get(), 'cashOn' => PaymentMethods::cashOn(), 'confirmation' => PaymentConfirmation::mode()]);
    }

    /** Superadmin only: how online payments are confirmed (instant gateways, manual QR + proof, or both). */
    public function saveConfirmation(Request $request)
    {
        self::applyConfirmation($request);

        return back()->with('ok', __('gateways.confirmation_saved'));
    }

    /** Shared with the setup wizard. Anyone but the Superadmin gets 403, whatever the UI showed. */
    public static function applyConfirmation(Request $request): void
    {
        abort_unless($request->user()?->isSuperadmin(), 403, __('gateways.confirmation_superadmin_only'));
        $d = $request->validate(['payment_confirmation' => 'required|in:'.implode(',', PaymentConfirmation::OPTIONS)]);
        Setting::put('payment_confirmation', $d['payment_confirmation']);
    }

    /** Turn "pay at the cashier" (cash / over the counter) on or off for families. */
    public function saveCash(Request $request)
    {
        $request->validate(['pay_cash' => 'required|boolean']);
        Setting::put('pay_cash', $request->boolean('pay_cash') ? '1' : '0');

        return back()->with('ok', __('payments.cash_saved'));
    }

    public function saveChannel(Request $request, ?PaymentChannel $channel = null)
    {
        $d = $request->validate([
            'kind' => 'required|in:bank,gcash',
            'provider' => ['required', Rule::in(array_keys($request->input('kind') === 'bank' ? PaymentMethods::BANKS : PaymentMethods::WALLETS))],
            'name' => [Rule::requiredIf($request->input('provider') === 'other'), 'nullable', 'max:80'],
            'account_name' => 'nullable|max:120', 'account_number' => 'nullable|max:60', 'instructions' => 'nullable|max:500',
            'qr' => SafeImage::rules(), 'is_active' => 'boolean',
        ], ['name.required' => __('payments.bank_name_needed')]);
        $d['name'] = ($d['name'] ?? null) ?: PaymentMethods::label($d['provider']);
        if ($request->hasFile('qr')) {
            $d['qr_path'] = SafeImage::store($request->file('qr'), 'payment-qr', 'qr');
            if ($channel?->qr_path) {
                Storage::disk('local')->delete($channel->qr_path);
            }
        }
        unset($d['qr']);
        $d['is_active'] = $request->boolean('is_active', true);
        $channel ? $channel->update($d) : PaymentChannel::create($d);

        return back()->with('ok', __('payments.channel_saved'));
    }

    public function deleteChannel(PaymentChannel $channel)
    {
        $channel->delete();

        if ($channel->qr_path) {
            Storage::disk('local')->delete($channel->qr_path);
        }

        return back()->with('ok', __('payments.channel_removed'));
    }

    public function qr(PaymentChannel $channel)
    {
        abort_unless($channel->qr_path, 404);

        return Storage::disk('local')->response($channel->qr_path);
    }

    // ------------------------------------------------------------ family: submit proof

    private function canPay(User $u, Student $s): bool
    {
        return match ($u->role) {
            Role::STUDENT => $s->user_id === $u->id && ParentAccess::studentMayPay($s),
            Role::PARENT => ParentAccess::allows($u, $s, 'pay'),
            default => false,
        };
    }

    public function submit(Request $request, Student $student)
    {
        abort_unless(School::allows('parent_accounts') && PaymentConfirmation::manual(), 404);
        $u = $request->user();
        abort_unless($this->canPay($u, $student), 403, 'You are not allowed to pay for this student.');
        $account = $student->currentEnrollment()?->account;
        abort_unless($account, 404, 'No balance to pay yet.');
        $d = $request->validate([
            'payment_channel_id' => ['required', Rule::exists('payment_channels', 'id')->where('is_active', true)],
            'amount' => 'required|numeric|min:1|max:'.max(1, $account->balance()),
            'reference' => 'required|max:60',
            'screenshot' => SafeImage::rules(true), 'purpose' => 'nullable|max:255', 'pay_key' => 'nullable|max:255',
        ], ['amount.max' => 'That is more than the remaining balance ('.Billing::peso($account->balance()).').', 'screenshot.required' => 'Attach a screenshot or photo of your receipt.']);
        // One online payment per item at a time: wait until Finance accepts or rejects the earlier one.
        if (PayOptions::clashesWithPending($account, $d['pay_key'] ?? null)) {
            return back()->withInput()->withErrors(['pay_key' => 'You already sent a payment for this. Please wait until Finance accepts or rejects it.']);
        }
        $shot = SafeImage::store($request->file('screenshot'), 'payment-proofs', 'screenshot');
        $proof = RowLock::transaction(function () use ($account, $d, $shot, $u) {
            RowLock::take($account);
            if (PayOptions::clashesWithPending($account, $d['pay_key'] ?? null)) {
                return 'pending';
            }
            if ($d['amount'] > $account->balance() + 0.001) {
                return 'over';
            }

            return PaymentProof::create(['student_account_id' => $account->id,
                'payment_channel_id' => $d['payment_channel_id'], 'amount' => $d['amount'], 'reference' => $d['reference'], 'paid_on' => today()->toDateString(), 'purpose' => $d['purpose'] ?? null, 'pay_key' => $d['pay_key'] ?? null,
                'screenshot_path' => $shot, 'submitted_by' => $u->id,
            ]);
        });
        if (is_string($proof)) {
            Storage::disk('local')->delete($shot);
            if ($proof === 'over') {
                return back()->withInput()->withErrors(['amount' => 'That is more than the remaining balance ('.Billing::peso($account->balance()).').']);
            }

            return back()->withInput()->withErrors(['pay_key' => 'You already sent a payment for this. Please wait until Finance accepts or rejects it.']);
        }
        AdminAlerts::send('payment_proof', User::whereIn('role', [Role::CASHIER, Role::ADMIN])->where('is_active', true)->get(),
            new GeneralNotice('Online payment to check', $u->name.' sent '.Billing::peso($proof->amount).' for '.$student->full_name.'.', route('finance.proofs', [], false)));

        return back()->with('ok', 'Thank you! The cashier will check your payment and send the official receipt.');
    }

    public function screenshot(PaymentProof $proof)
    {
        $u = auth()->user();
        $student = $proof->account->enrollment->student;
        abort_unless($u->hasRole(Role::ADMIN, Role::CASHIER) || $proof->submitted_by === $u->id || $this->canPay($u, $student), 403);

        return Storage::disk('local')->response($proof->screenshot_path);
    }

    // ------------------------------------------------------------ cashier: review

    public function proofs(Request $request)
    {
        $status = in_array($request->query('status'), ['pending', 'approved', 'rejected'], true) ? $request->query('status') : 'pending';

        return view('finance.proofs', [
            'status' => $status,
            'proofs' => PaymentProof::with('account.enrollment.student', 'account.enrollment.section', 'channel', 'submitter')->where('status', $status)->latest()->paginate(20)->withQueryString(),
            'counts' => PaymentProof::selectRaw('status, count(*) n')->groupBy('status')->pluck('n', 'status'),
        ]);
    }

    public function review(Request $request, PaymentProof $proof)
    {
        if ($proof->status !== 'pending') {
            return back()->with('ok', 'This payment was already reviewed.');
        }
        $d = $request->validate(['action' => 'required|in:approve,reject', 'note' => 'nullable|required_if:action,reject|max:255'],
            ['note.required_if' => 'Say why it was not accepted, so the family knows what to fix.']);
        $account = $proof->account;
        $student = $account->enrollment->student;
        $payment = null;
        $problem = RowLock::transaction(function () use ($proof, $account, $d, &$payment) {
            if (RowLock::take($account, $proof)->status !== 'pending') {
                return 'reviewed';
            }
            if ($d['action'] === 'reject') {
                $proof->moveTo('rejected', ['note' => $d['note'], 'reviewed_by' => auth()->id()]);

                return null;
            }
            if ($proof->amount > $account->balance() + 0.001) {
                return 'over';
            }
            $payment = $account->payments()->create(['amount' => $proof->amount, 'method' => $proof->channel?->kind ?? 'bank', 'reference' => $proof->reference, 'paid_on' => $proof->paid_on, 'purpose' => $proof->purpose,
                'or_number' => Billing::nextOrNumber(), 'received_by' => auth()->id()]);
            Billing::allocate($payment, $proof->pay_key);
            $proof->moveTo('approved', ['payment_id' => $payment->id, 'reviewed_by' => auth()->id()]);

            return null;
        });
        if ($problem === 'reviewed') {
            return back()->with('ok', 'This payment was already reviewed.');
        }
        if ($problem === 'over') {
            return back()->with('error', 'This payment ('.Billing::peso($proof->amount).') is more than the remaining balance ('.Billing::peso($account->balance()).'). Mark it as not accepted and ask the family to send the right amount.');
        }
        if ($d['action'] === 'approve') {
            $proof->submitter?->notify(new GeneralNotice('Payment confirmed', Billing::peso($payment->amount).' for '.$student->first_name.' – OR '.$payment->or_number.'. Remaining balance: '.Billing::peso($account->balance()).'.', '/portal/account'));

            return back()->with('ok', 'Approved – OR '.$payment->or_number.' issued.');
        }
        $proof->submitter?->notify(new GeneralNotice('Payment not accepted', Billing::peso($proof->amount).' for '.$student->first_name.': '.$d['note'], '/portal/account'));

        return back()->with('ok', 'Marked as not accepted. The family was told why.');
    }
}
