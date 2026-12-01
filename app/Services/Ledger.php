<?php

namespace App\Services;

use App\Models\AccountCharge;
use App\Models\LedgerEntry;
use App\Models\Payment;
use App\Models\StudentAccount;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * The student account ledger: every peso owed or paid is one append-only entry, in centavos.
 * Positive amounts add to what the family owes; negative amounts reduce it.
 * Every write carries an idempotency key, so retries and double submits never post twice.
 */
class Ledger
{
    public static function cents(float|int|string|null $amount): int
    {
        return (int) round(((float) $amount) * 100);
    }

    /** Post one entry, or return the one already posted under the same key. */
    public static function post(StudentAccount|int $account, string $type, int $cents, string $description, string $key, array $extra = []): LedgerEntry
    {
        if (! array_key_exists($type, LedgerEntry::TYPES)) {
            throw new InvalidArgumentException("Unknown ledger entry type [$type].");
        }
        $accountId = $account instanceof StudentAccount ? $account->id : $account;
        if ($found = LedgerEntry::where('idempotency_key', $key)->first()) {
            return $found;
        }
        try {
            return LedgerEntry::create([
                'student_account_id' => $accountId, 'type' => $type, 'amount_cents' => $cents,
                'description' => mb_substr($description, 0, 160), 'idempotency_key' => $key,
                'created_by' => $extra['created_by'] ?? auth()->id(), 'posted_on' => $extra['posted_on'] ?? today()->toDateString(),
            ] + array_intersect_key($extra, array_flip(['payment_id', 'account_charge_id', 'reverses_id'])));
        } catch (QueryException $e) {
            // Lost a race on the unique key: the other request already posted it.
            return LedgerEntry::where('idempotency_key', $key)->firstOr(fn () => throw $e);
        }
    }

    public static function balanceCents(StudentAccount|int $account): int
    {
        return (int) LedgerEntry::where('student_account_id', $account instanceof StudentAccount ? $account->id : $account)->sum('amount_cents');
    }

    public static function balance(StudentAccount|int $account): float
    {
        return self::balanceCents($account) / 100;
    }

    /** The balance right after a payment was posted (for its receipt): every entry up to and including the payment's own. */
    public static function balanceAfterPayment(Payment $p): float
    {
        $entry = LedgerEntry::where('idempotency_key', 'payment:'.$p->id)->first();
        if (! $entry) {
            return self::balance($p->student_account_id);
        }

        return (int) LedgerEntry::where('student_account_id', $p->student_account_id)->where('id', '<=', $entry->id)->sum('amount_cents') / 100;
    }

    /**
     * Everything on the account besides tuition assessment and payments: bookstore orders, extra charges,
     * administrator adjustments and their reversals. Statements list these so the figures add up.
     */
    public static function otherEntries(StudentAccount $account)
    {
        $paymentEntryIds = LedgerEntry::where('student_account_id', $account->id)->where('type', 'payment')->pluck('id');

        return LedgerEntry::where('student_account_id', $account->id)->whereNotIn('type', ['assessment', 'payment'])
            ->where(fn ($q) => $q->whereNull('reverses_id')->orWhereNotIn('reverses_id', $paymentEntryIds))
            ->orderBy('id')->get();
    }

    /** Undo an entry by posting its exact opposite. An entry can be reversed once; reversals cannot be reversed. */
    public static function reverse(LedgerEntry $entry, string $reason, ?int $userId = null): LedgerEntry
    {
        if ($entry->type === 'reversal') {
            throw new InvalidArgumentException('A reversal cannot itself be reversed. Post a new adjustment instead.');
        }

        return self::post($entry->student_account_id, 'reversal', -$entry->amount_cents,
            ($entry->payment_id ? 'Voided ' : 'Reversed: ').$entry->description.($reason !== '' ? ' ('.$reason.')' : ''),
            'reverse:'.$entry->id, ['reverses_id' => $entry->id, 'payment_id' => $entry->payment_id, 'account_charge_id' => $entry->account_charge_id, 'created_by' => $userId ?? auth()->id()]);
    }

    /** A manual correction by an administrator, with the reason shown on the statement. */
    public static function adjust(StudentAccount $account, int $cents, string $reason, string $key, ?int $userId = null): LedgerEntry
    {
        if ($cents === 0) {
            throw new InvalidArgumentException('An adjustment must not be zero.');
        }

        return self::post($account, 'adjustment', $cents, $reason, 'adjust:'.$account->id.':'.$key, ['created_by' => $userId ?? auth()->id()]);
    }

    /** Make the assessment lines add up to the account's current net amount by posting only the difference. */
    public static function syncAssessment(StudentAccount $account): ?LedgerEntry
    {
        return DB::transaction(function () use ($account) {
            StudentAccount::whereKey($account->id)->lockForUpdate()->first();
            $posted = LedgerEntry::where('student_account_id', $account->id)->where('type', 'assessment')->get(['id', 'amount_cents']);
            $diff = self::cents($account->net_amount) - (int) $posted->sum('amount_cents');
            if ($diff === 0) {
                return null;
            }

            return self::post($account, 'assessment', $diff, $posted->isEmpty() ? 'Tuition and school fees' : 'Reassessment of tuition and fees',
                'assess:'.$account->id.':'.$posted->count().':'.$diff);
        });
    }

    public static function recordPayment(Payment $p): void
    {
        $entry = self::post($p->student_account_id, 'payment', -self::cents($p->amount), 'Payment, OR '.$p->or_number, 'payment:'.$p->id,
            ['payment_id' => $p->id, 'created_by' => $p->received_by, 'posted_on' => $p->paid_on?->toDateString()]);
        if ($p->is_void) {
            self::reverse($entry, (string) $p->void_reason);
        }
    }

    public static function voidPayment(Payment $p): void
    {
        $entry = LedgerEntry::where('idempotency_key', 'payment:'.$p->id)->first();
        if ($entry) {
            self::reverse($entry, (string) $p->void_reason);
        }
    }

    public static function recordCharge(AccountCharge $c): void
    {
        $entry = self::post($c->student_account_id, 'charge', self::cents($c->amount), (string) $c->description, 'charge:'.$c->id, ['account_charge_id' => $c->id]);
        if ($c->is_void) {
            self::reverse($entry, '');
        }
    }

    public static function chargeChanged(AccountCharge $c): void
    {
        $entry = LedgerEntry::where('idempotency_key', 'charge:'.$c->id)->first();
        if (! $entry) {
            self::recordCharge($c);

            return;
        }
        if ($c->wasChanged('is_void') && $c->is_void) {
            self::reverse($entry, 'cancelled');
        } elseif ($c->wasChanged('amount') && ! $c->is_void) {
            $diff = self::cents($c->amount) - self::cents($c->getOriginal('amount'));
            if ($diff !== 0) {
                self::post($c->student_account_id, 'charge', $diff, 'Changed: '.$c->description, 'charge:'.$c->id.':'.$c->updated_at?->timestamp.':'.$diff, ['account_charge_id' => $c->id]);
            }
        }
    }
}
