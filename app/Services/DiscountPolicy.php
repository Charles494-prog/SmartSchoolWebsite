<?php

namespace App\Services;

use App\Models\Discount;
use App\Models\Setting;
use Illuminate\Support\Collection;

/**
 * The school's discount policy, set in Settings > Finance:
 *  - stacking: "stack" applies every chosen discount; "best" applies only the largest one.
 *  - cap: discounts together never exceed this percent of the gross fees.
 *  - scholarships_stack: when "best" is on, a scholarship may still combine with the best other discount.
 */
class DiscountPolicy
{
    public const MODES = ['stack' => 'Combine all chosen discounts', 'best' => 'Only the biggest discount applies'];

    public static function mode(): string
    {
        $m = (string) Setting::get('discount_stacking');

        return array_key_exists($m, self::MODES) ? $m : 'stack';
    }

    public static function capPercent(): float
    {
        return max(0.0, min(100.0, (float) Setting::get('discount_cap_percent')));
    }

    public static function scholarshipsStack(): bool
    {
        return Setting::get('discount_scholarship_stacks') === '1';
    }

    /** What one discount is worth on these fees. */
    public static function worth(Discount $d, float $gross, float $tuition): float
    {
        $base = $d->tuition_only ? $tuition : $gross;

        return round($d->type === 'percent' ? $base * min(100, max(0, $d->value)) / 100 : min(max(0, $d->value), $base), 2);
    }

    /**
     * Apply the policy to the chosen discounts.
     *
     * @param  Collection<int, Discount>  $discounts
     * @return array<int, array{discount: Discount, amount: float}> discounts kept, with the amount each takes off
     */
    public static function apply(Collection $discounts, float $gross, float $tuition): array
    {
        $rows = $discounts->map(fn (Discount $d) => ['discount' => $d, 'amount' => self::worth($d, $gross, $tuition)])
            ->filter(fn ($r) => $r['amount'] > 0)->sortByDesc('amount')->values();

        if (self::mode() === 'best' && $rows->count() > 1) {
            $best = $rows->first();
            $keep = collect([$best]);
            if (self::scholarshipsStack()) {
                // The best of the other kind may join: one scholarship plus one ordinary discount.
                $other = $rows->first(fn ($r) => $r['discount']->is_scholarship !== $best['discount']->is_scholarship);
                if ($other) {
                    $keep->push($other);
                }
            }
            $rows = $keep;
        }

        // Cap the total, trimming from the smallest discount up so the biggest stays whole.
        $room = round($gross * self::capPercent() / 100, 2);
        $out = [];
        foreach ($rows as $r) {
            $amt = min($r['amount'], max(0, $room));
            $room = round($room - $amt, 2);
            if ($amt > 0) {
                $out[] = ['discount' => $r['discount'], 'amount' => $amt];
            }
        }

        return $out;
    }
}
