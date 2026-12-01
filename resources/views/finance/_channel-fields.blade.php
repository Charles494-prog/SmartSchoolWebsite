@php $kind = old('kind', $c?->kind ?? 'gcash'); @endphp
<div class="grid gap-2 sm:grid-cols-2" x-data="{ kind: @js($kind === 'bank' ? 'bank' : 'gcash'), provider: @js($c?->provider ?? '') }">
    <label class="block text-sm"><span class="label">{{ __('payments.channel_type') }}</span>
        <select name="kind" class="input min-h-11 w-full" x-model="kind" x-on:change="provider = ''">
            <option value="gcash">{{ __('payments.kind_wallet') }}</option>
            <option value="bank">{{ __('payments.kind_bank') }}</option>
        </select></label>
    <label class="block text-sm"><span class="label">{{ __('payments.provider') }}</span>
        <select name="provider" class="input min-h-11 w-full" x-model="provider" required>
            <option value="">{{ __('payments.choose') }}</option>
            <template x-if="kind === 'gcash'"><optgroup label="{{ __('payments.kind_wallet') }}">@foreach(\App\Support\PaymentMethods::WALLETS as $k => $v)<option value="{{ $k }}">{{ $v }}</option>@endforeach</optgroup></template>
            <template x-if="kind === 'bank'"><optgroup label="{{ __('payments.kind_bank') }}">@foreach(\App\Support\PaymentMethods::BANKS as $k => $v)<option value="{{ $k }}">{{ $v }}</option>@endforeach</optgroup></template>
        </select></label>
    <label class="block text-sm sm:col-span-2"><span class="label">{{ __('payments.display_name') }}</span>
        <input name="name" value="{{ $c?->name }}" class="input min-h-11 w-full" maxlength="80" x-bind:required="provider === 'other'" placeholder="{{ __('payments.display_name_hint') }}"></label>
    <input name="account_name" value="{{ $c?->account_name }}" class="input min-h-11" maxlength="120" placeholder="{{ __('payments.account_name') }}" aria-label="{{ __('payments.account_name') }}">
    <input name="account_number" value="{{ $c?->account_number }}" class="input min-h-11" maxlength="60" placeholder="{{ __('payments.account_number') }}" aria-label="{{ __('payments.account_number') }}">
</div>
<textarea name="instructions" rows="2" class="input" maxlength="500" placeholder="{{ __('payments.instructions_hint') }}" aria-label="{{ __('payments.instructions') }}">{{ $c?->instructions }}</textarea>
<label class="block text-sm"><span class="label">{{ __('payments.qr_image') }}</span><input type="file" name="qr" accept="image/jpeg,image/png,image/webp" class="text-sm">
    <span class="block text-xs text-slate-500">{{ __('payments.qr_help') }}</span></label>
<label class="flex min-h-11 items-center gap-2 text-sm"><input type="hidden" name="is_active" value="0"><input type="checkbox" name="is_active" value="1" @checked($c?->is_active ?? true)> {{ __('payments.show_to_families') }}</label>
