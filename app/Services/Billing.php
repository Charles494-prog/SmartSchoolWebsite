<?php

namespace App\Services;

use App\Models\Discount;
use App\Models\Enrollment;
use App\Models\FeeItem;
use App\Models\Payment;
use App\Models\PaymentAllocation;
use App\Models\PaymentPlan;
use App\Models\Setting;
use App\Models\StudentAccount;
use App\Support\RowLock;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

class Billing
{
    public static function plan(string $plan): ?PaymentPlan
    {
        $legacy = ['full' => 'Full payment', 'semestral' => 'Semestral (2 payments)', 'quarterly' => 'Quarterly (4 payments)', 'monthly' => 'Monthly (10 payments)'];

        return is_numeric($plan) ? PaymentPlan::find((int) $plan) : PaymentPlan::where('name', $legacy[$plan] ?? $plan)->first();
    }

    /**
     * Create or recompute the statement of account for an enrollment.
     *
     * @param  array<int>  $discountIds
     */
    /**
     * The student's fee account for this enrollment, made empty (₱0 tuition, fees not set yet) if missing,
     * so bookstore orders and document fees can go on the balance before tuition is set – or at a public school.
     */
    public static function accountFor(Enrollment $e): StudentAccount
    {
        return $e->account ?? StudentAccount::firstOrCreate(['enrollment_id' => $e->id], [
            'payment_plan' => (string) PaymentPlan::orderBy('installments')->value('id'),
            'gross_amount' => 0, 'discount_amount' => 0, 'net_amount' => 0,
        ]);
    }

    public static function assess(Enrollment $e, string|int|null $plan = null, array $discountIds = []): StudentAccount
    {
        $planModel = self::plan((string) ($plan ?? '')) ?? PaymentPlan::orderBy('installments')->first();
        $plan = (string) $planModel?->id;
        $fees = FeeItem::where('school_year_id', $e->school_year_id)
            ->where(fn ($q) => $q->whereNull('grade_level_id')->orWhere('grade_level_id', $e->grade_level_id))
            ->where('amount', '>', 0)   // a ₱0 fee (e.g. tuition at a public school) is not billed
            ->get();
        // College billed per unit: the flat tuition fee is replaced by lecture/lab units × rate from the enlisted courses.
        if (($unitTuition = Tertiary::unitTuitionFees($e)) !== null) {
            $fees = $fees->reject(fn ($f) => $f->category === 'tuition')->values()->concat($unitTuition);
        }
        $gross = round($fees->sum('amount'), 2);
        $tuition = round($fees->where('category', 'tuition')->sum('amount'), 2);

        $account = StudentAccount::firstOrNew(['enrollment_id' => $e->id]);
        $account->payment_plan = $plan;
        $account->gross_amount = $gross;
        $account->assessed_at ??= now();
        $account->save();
        $account->fees()->delete();
        $account->fees()->createMany($fees->map(fn ($f) => ['name' => $f->name, 'category' => $f->category, 'amount' => $f->amount])->all());

        $account->discounts()->delete();
        $discountTotal = 0.0;
        foreach (DiscountPolicy::apply(Discount::whereIn('id', $discountIds)->get(), $gross, $tuition) as $r) {
            $account->discounts()->create(['discount_id' => $r['discount']->id, 'amount' => $r['amount']]);
            $discountTotal += $r['amount'];
        }
        $discountTotal = min($discountTotal, $gross);
        $surcharge = $planModel ? round(($gross - $discountTotal) * $planModel->surcharge_percent / 100, 2) : 0;
        $account->update(['discount_amount' => $discountTotal, 'net_amount' => round($gross - $discountTotal + $surcharge, 2)]);

        $start = Carbon::parse($e->loadMissing('schoolYear')->schoolYear->starts_on);
        if ($e->enrolled_on && $e->enrolled_on->gt($start)) {
            $start = Carbon::parse($e->enrolled_on->toDateString());
        }
        self::buildInstallments($account, $start);

        return $account->fresh();
    }

    /** Split the net amount by the plan: optional down payment, the rest in equal parts. */
    public static function buildInstallments(StudentAccount $account, Carbon $start): void
    {
        $account->installments()->delete();
        $plan = self::plan((string) $account->payment_plan);
        $n = max(1, $plan?->installments ?? 1);
        $gap = max(1, $plan?->months_between ?? 1);
        $total = $account->net_amount;
        $down = $n > 1 && $plan?->downpayment_percent > 0 ? round($total * $plan->downpayment_percent / 100, 2) : null;
        $restN = $down !== null ? $n - 1 : $n;
        $rest = $down !== null ? $total - $down : $total;
        $each = floor($rest / $restN * 100) / 100;
        for ($i = 0; $i < $n; $i++) {
            if ($down !== null && $i === 0) {
                $amount = $down;
            } else {
                $k = $down !== null ? $i - 1 : $i;
                $amount = $k === $restN - 1 ? round($rest - $each * ($restN - 1), 2) : $each;
            }
            $account->installments()->create([
                'label' => $n === 1 ? 'Full payment' : ($down !== null && $i === 0 ? 'Down payment' : 'Payment '.($i + 1).' of '.$n),
                'due_on' => $start->copy()->addMonthsNoOverflow($i * $gap),
                'amount' => $amount,
            ]);
        }
    }

    /** Whether the family still has to pick a payment plan on the portal. */
    public static function needsPlanChoice(?StudentAccount $a): bool
    {
        return $a !== null && $a->assessed_at !== null && $a->plan_chosen_at === null
            && Setting::get('plan_choice_by_family') === '1' && PaymentPlan::count() > 1
            && ! $a->payments()->where('is_void', false)->exists();
    }

    /** The family picks the plan once; fees are re-split by it, keeping the discounts already granted. Idempotent. */
    public static function choosePlan(StudentAccount $a, PaymentPlan $plan, int $userId): StudentAccount
    {
        return DB::transaction(function () use ($a, $plan, $userId) {
            $a = StudentAccount::whereKey($a->id)->lockForUpdate()->firstOrFail();
            if ($a->plan_chosen_at !== null) {
                return $a;
            }
            $account = self::assess($a->enrollment, $plan->id, $a->discounts()->pluck('discount_id')->all());
            $account->forceFill(['plan_chosen_at' => now(), 'plan_chosen_by' => $userId])->save();

            return $account->fresh();
        });
    }

    /** Void a receipt: the payment is kept, flagged void, and a reversal is posted to the ledger. */
    public static function voidPayment(Payment $p, string $reason): void
    {
        $account = $p->account;
        RowLock::transaction(function () use ($p, $account, $reason) {
            RowLock::take($account, $p);
            if (! $p->is_void) {
                $p->update(['is_void' => true, 'void_reason' => $reason]);
            }
        });
    }

    public static function nextOrNumber(): string
    {
        $prefix = 'OR-'.now()->format('Y').'-';
        // Locked (callers run inside a transaction) so a cashier and an online approval at the same moment never get the same OR number.
        $last = Payment::where('or_number', 'like', $prefix.'%')->lockForUpdate()->max('or_number');
        $n = $last ? ((int) substr($last, strlen($prefix))) + 1 : 1;

        return $prefix.str_pad((string) $n, 6, '0', STR_PAD_LEFT);
    }

    public static function peso(float $amount): string
    {
        return '₱'.number_format($amount, 2);
    }

    /**
     * Split a payment between bookstore orders/other charges and tuition.
     * "order:<charge id>" pays that order first; tuition choices (down payment, installment, overdue, a fee) pay tuition first;
     * anything else (full balance, another amount) clears orders first, oldest first, and the rest goes to tuition.
     */
    public static function allocate(Payment $payment, ?string $key = null): void
    {
        $account = $payment->account;
        $amount = (float) $payment->amount;
        $charges = $account->charges()->orderBy('created_at')->get()->filter(fn ($c) => $c->remaining() > 0)->values();
        $keys = array_values(array_filter(explode(',', (string) $key)));
        if (count($keys) > 1) {   // several items picked: each picked order gets its share, the rest is tuition
            $left = $amount;
            foreach ($charges->filter(fn ($c) => in_array('order:'.$c->id, $keys, true)) as $c) {
                $take = min($left, $c->remaining());
                if ($take > 0) {
                    PaymentAllocation::create(['payment_id' => $payment->id, 'account_charge_id' => $c->id, 'amount' => $take]);
                    $left = round($left - $take, 2);
                }
            }

            return;
        }
        if ($key && str_starts_with($key, 'order:')) {
            $first = (int) substr($key, 6);
            $charges = $charges->sortBy(fn ($c) => $c->id === $first ? 0 : 1)->values();
        }
        $left = $amount;
        if ($key && (in_array($key, ['down', 'overdue', 'next'], true) || str_starts_with($key, 'fee:'))) {
            // Tuition first: only money beyond what tuition still needed goes to orders.
            $tuitionOwedBefore = max(0, round($account->net_amount - ($account->tuitionPaid() - $amount), 2));
            $left = max(0, round($amount - $tuitionOwedBefore, 2));
        }
        foreach ($charges as $c) {
            if ($left <= 0) {
                break;
            }
            $take = min($left, $c->remaining());
            PaymentAllocation::create(['payment_id' => $payment->id, 'account_charge_id' => $c->id, 'amount' => $take]);
            $left = round($left - $take, 2);
        }
    }
}
