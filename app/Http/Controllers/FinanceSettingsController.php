<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Setting;
use App\Services\DiscountPolicy;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Phase 7: the discount policy and whether families pick their own payment plan. */
class FinanceSettingsController extends Controller
{
    public function edit()
    {
        return view('admin.finance-settings', [
            'mode' => DiscountPolicy::mode(),
            'cap' => DiscountPolicy::capPercent(),
            'scholarshipsStack' => DiscountPolicy::scholarshipsStack(),
            'planChoice' => Setting::get('plan_choice_by_family') === '1',
        ]);
    }

    public function update(Request $request)
    {
        $d = $request->validate([
            'discount_stacking' => ['required', Rule::in(array_keys(DiscountPolicy::MODES))],
            'discount_cap_percent' => 'required|integer|min:0|max:100',
            'discount_scholarship_stacks' => 'required|boolean',
            'plan_choice_by_family' => 'required|boolean',
        ]);
        foreach ($d as $k => $v) {
            Setting::put($k, (string) (is_bool($v) ? (int) $v : $v));
        }
        AuditLog::record('finance_settings', null, [], $d, 'Finance settings changed');

        return back()->with('ok', 'Saved. New assessments follow these rules; existing statements keep their amounts until reassessed.');
    }
}
