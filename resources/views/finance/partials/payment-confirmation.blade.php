{{-- How online payments are confirmed. Superadmin only; others see the choice read-only. Used on Payment methods and in the setup wizard. --}}
@php
    $current = old('payment_confirmation', \App\Support\PaymentConfirmation::mode());
    $canChange = auth()->user()?->isSuperadmin();
@endphp
<fieldset class="space-y-3" @disabled(! $canChange)>
    <legend class="font-semibold text-slate-900 dark:text-white">{{ __('gateways.confirmation_question') }}</legend>
    <p class="text-sm text-slate-600 dark:text-slate-300">{{ __('gateways.confirmation_help') }}</p>
    @if(\App\Support\School::isLan())
        <p class="rounded-lg bg-amber-50 p-3 text-sm text-amber-900 dark:bg-amber-500/10 dark:text-amber-200" role="status">{{ __('gateways.confirmation_lan') }}</p>
    @endif
    <div class="grid gap-2 sm:grid-cols-3">
        @foreach(\App\Support\PaymentConfirmation::OPTIONS as $opt)
            <label class="flex cursor-pointer flex-col gap-1 rounded-xl border border-slate-200 p-4 has-[:checked]:border-brand-600 has-[:checked]:ring-1 has-[:checked]:ring-brand-600 dark:border-white/10">
                <span class="flex min-h-11 items-center gap-2"><input type="radio" name="payment_confirmation" value="{{ $opt }}" class="h-5 w-5" x-data x-on:change="$dispatch('payment-mode', $el.value)" @checked($current === $opt)>
                    <span class="font-semibold">{{ __('gateways.confirmation_'.$opt) }}</span></span>
                <span class="text-sm text-slate-600 dark:text-slate-300">{{ __('gateways.confirmation_'.$opt.'_help') }}</span>
            </label>
        @endforeach
    </div>
    @unless($canChange)<p class="text-xs text-slate-500">{{ __('gateways.confirmation_locked') }}</p>@endunless
    @error('payment_confirmation')<p class="field-error">{{ $message }}</p>@enderror
</fieldset>
