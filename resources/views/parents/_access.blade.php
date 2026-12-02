{{-- What each linked parent may see/do, and who pays. Needs $parents (guardians with pivot access) and $payer. Used in the welcome wizard, My profile and the student profile. --}}
@php
    $keys = array_keys(\App\Support\ParentAccess::LABELS);
    $showPayer = ($student ?? null) ? \App\Support\ParentAccess::payerChoice($student) : (count($parents) > 0 && \App\Support\School::module('finance') && \App\Models\Setting::get('school_type') !== 'public');
@endphp
@if($showPayer)
<fieldset class="space-y-2">
    <legend class="mb-2 font-semibold">{{ __('parents.who_pays') }}</legend>
    @foreach(['parent' => 'pay_parent', 'student' => 'pay_student', 'both' => 'pay_both'] as $k => $label)
        <label class="flex min-h-11 items-center gap-3 rounded-xl border border-slate-200 p-3 has-[:checked]:border-brand-500 dark:border-slate-700"><input type="radio" name="payer" value="{{ $k }}" @checked($payer === $k)> {{ __('parents.'.$label) }}</label>
    @endforeach
    <p class="text-sm text-slate-500">{{ __('parents.pay_note') }}</p>
</fieldset>
@endif
@forelse($parents as $g)
    @php $acc = $g->pivot->access === null ? $keys : (array) json_decode($g->pivot->access, true); @endphp
    <div class="rounded-xl border border-slate-200 p-4 dark:border-slate-700">
        <p class="font-semibold">{{ $g->name }} <span class="text-sm font-normal text-slate-500">{{ $g->pivot->relationship }}{{ $g->user ? ' · '.$g->user->email : ' · '.__('parents.no_account') }}</span></p>
        <input type="hidden" name="access[{{ $g->id }}][]" value="_">
        <div class="mt-2 grid gap-1.5 sm:grid-cols-2">
            @foreach($keys as $k)
                <label class="flex min-h-11 items-center gap-2 text-sm"><input type="checkbox" name="access[{{ $g->id }}][]" value="{{ $k }}" @checked(in_array($k, $acc, true))> {{ __('parents.'.$k) }}</label>
            @endforeach
        </div>
    </div>
@empty
    <p class="text-sm text-slate-500">{{ __('parents.none') }}</p>
@endforelse
