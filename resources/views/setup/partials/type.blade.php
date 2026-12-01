{{-- Section 1.1: which division this install runs (one, normally), and public or private. --}}
@php
    $divs = \App\Support\School::divisions();
    $multi = (bool) old('multi', count($divs) > 1);
    $sectors = collect(\App\Support\School::DIVISIONS)->mapWithKeys(fn ($x, $k) => [$k => \App\Support\School::sector($k)]);
    $mods = \App\Support\School::modules();
@endphp
<div class="space-y-5" x-data="{ multi: @js($multi), division: @js(old('division', $divs[0])), sector: @js(old('sector', $sectors[$divs[0]])),
        ticked: @js(old('divisions', $divs)), sectors: @js(old('sectors', $sectors)),
        get anyPublic() { return this.multi ? this.ticked.some(d => this.sectors[d] === 'public') : this.sector === 'public'; } }">
    <input type="hidden" name="multi" :value="multi ? 1 : 0">
    <div x-show="!multi" class="space-y-5">
        <fieldset class="grid gap-3">
            <legend class="label">Which part of the school runs on this E-Skwela?</legend>
            @foreach(\App\Support\School::DIVISIONS as $v => [$t, $d])
                <label class="flex min-h-11 cursor-pointer gap-3 rounded-xl border border-slate-200 p-4 has-[:checked]:border-brand-600 has-[:checked]:ring-1 has-[:checked]:ring-brand-600 dark:border-white/10">
                    <input type="radio" name="division" value="{{ $v }}" x-model="division" :disabled="multi" class="mt-1">
                    <span><span class="block text-sm font-semibold text-slate-900">{{ $t }}</span><span class="block text-sm text-slate-600">{{ $d }}</span></span>
                </label>
            @endforeach
        </fieldset>
        <fieldset class="flex flex-wrap gap-3">
            <legend class="label">Public or private?</legend>
            @foreach(\App\Support\School::SECTORS as $v => $l)
                <label class="flex min-h-11 cursor-pointer items-center gap-2 rounded-xl border border-slate-200 px-4 has-[:checked]:border-brand-600 dark:border-white/10"><input type="radio" name="sector" value="{{ $v }}" x-model="sector" :disabled="multi"> <span class="text-sm">{{ $l }}</span></label>
            @endforeach
        </fieldset>
        <p class="text-xs text-slate-500">{{ __('settings.div_recommend') }}</p>
    </div>

    <details class="rounded-xl border border-slate-200 p-4 dark:border-white/10" @if($multi) open @endif>
        <summary class="min-h-11 cursor-pointer text-sm font-semibold text-slate-900">{{ __('settings.div_advanced') }}</summary>
        <div class="mt-3 space-y-3">
            <label class="flex min-h-11 cursor-pointer items-center gap-3"><input type="checkbox" x-model="multi" class="h-5 w-5 rounded border-slate-300"> <span class="text-sm">{{ __('settings.div_multi') }}</span></label>
            <div x-show="multi" x-cloak class="rounded-md bg-slate-50 p-3 text-sm text-slate-700 dark:bg-white/5 dark:text-slate-300" data-testid="division-scope">
                <p class="font-semibold">{{ __('settings.div_scope_title') }}</p>
                <ul class="mt-1 list-disc space-y-1 pl-5">
                    <li>{{ __('settings.div_scope_own') }}</li>
                    <li>{{ __('settings.div_scope_shared') }}</li>
                </ul>
            </div>
            <div x-show="multi" x-cloak class="space-y-2">
                @foreach(\App\Support\School::DIVISIONS as $v => [$t])
                    <div class="grid gap-2 rounded-lg border border-slate-200 p-3 sm:grid-cols-[1fr_12rem] sm:items-center dark:border-white/10">
                        <label class="flex min-h-11 items-center gap-3"><input type="checkbox" name="divisions[]" value="{{ $v }}" x-model="ticked" :disabled="!multi" class="h-5 w-5 rounded border-slate-300"> <span class="text-sm">{{ $t }}</span></label>
                        <select name="sectors[{{ $v }}]" x-model="sectors['{{ $v }}']" :disabled="!multi" class="input min-h-11" aria-label="Public or private: {{ $t }}">
                            @foreach(\App\Support\School::SECTORS as $sv => $sl)<option value="{{ $sv }}">{{ $sl }}</option>@endforeach
                        </select>
                    </div>
                @endforeach
            </div>
        </div>
    </details>
    @error('division')<p class="field-error">{{ $message }}</p>@enderror
    @error('divisions')<p class="field-error">{{ $message }}</p>@enderror

    <div x-show="anyPublic" x-cloak class="space-y-2">
        <x-toggle name="has_bookstore" label="Does your school have a bookstore?" :checked="in_array('bookstore', $mods, true)" />
        <x-toggle name="keep_finance" label="Keep the payments and finance features?" help="For PTA dues, projects or canteen payments." :checked="in_array('finance', $mods, true)" />
        <x-toggle name="auto_payroll" label="Use automatic payroll?" :checked="in_array('payroll', $mods, true)" />
    </div>
    <p class="text-xs text-slate-500">This decides which grade levels, grading groups, forms and modules I show next. Changing it later never deletes levels that have students.</p>
</div>
