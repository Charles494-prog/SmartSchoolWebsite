{{--
    One gateway's on/off + environment + keys (PayMongo or PayPal). Shared by the setup wizard and the PayPal settings page.
    $provider: 'paymongo' | 'paypal'; $prefix: input name prefix ('' on settings pages, e.g. 'paypal' in the wizard).
    Saved keys are never echoed back: only a mask is shown, and blank fields keep the saved key.
--}}
@php
    $g = \App\Models\PaymentGateway::for($provider);
    $n = fn ($k) => $prefix ? $prefix.'['.$k.']' : $k;
    $o = fn ($k) => $prefix ? $prefix.'.'.$k : $k;
    $pp = $provider === 'paypal';
    $keys = $pp ? ['public_key' => __('gateways.paypal_client_id'), 'secret_key' => __('gateways.paypal_secret')]
                : ['secret_key' => 'Secret key', 'public_key' => 'Public key'];
@endphp
<div class="space-y-3" x-data="{ on: @js((bool) old($o('enabled'), $g->enabled)), mode: @js(old($o('mode'), $g->mode)) }">
    <label class="flex min-h-11 items-center gap-2 text-sm font-medium">
        <input type="hidden" name="{{ $n('enabled') }}" value="0">
        <input type="checkbox" name="{{ $n('enabled') }}" value="1" x-model="on" class="h-5 w-5 accent-brand-600">
        {{ $pp ? __('gateways.paypal_enabled') : __('payments.enabled') }}
    </label>
    <div x-show="on" x-cloak class="space-y-3">
        <fieldset class="space-y-1"><legend class="text-sm font-medium">{{ $pp ? __('gateways.paypal_mode') : __('payments.mode') }}</legend>
            @foreach(['test', 'live'] as $m)
                <label class="flex min-h-11 items-center gap-2 text-sm"><input type="radio" name="{{ $n('mode') }}" value="{{ $m }}" x-model="mode" class="h-4 w-4 accent-brand-600">
                    {{ $pp ? __('gateways.paypal_'.($m === 'test' ? 'sandbox' : 'live')) : __('payments.mode_'.$m) }}</label>
            @endforeach
        </fieldset>
        @if($pp)<p class="text-xs text-slate-500">{{ __('gateways.paypal_keys_help') }}</p>@endif
        @foreach(['test', 'live'] as $m)
            <div class="grid gap-3 sm:grid-cols-2" x-show="mode === '{{ $m }}'" x-cloak>
                @foreach($keys as $k => $label)
                    <label class="block text-sm"><span class="font-medium">{{ $label }} ({{ $pp ? ($m === 'test' ? 'Sandbox' : 'Live') : ucfirst($m) }})</span>
                        <input type="password" name="{{ $n($m.'_'.$k) }}" autocomplete="off" class="input mt-1 min-h-11 w-full font-mono">
                        <span class="mt-1 block text-xs text-slate-500">{{ $g->{$m.'_'.$k} ? __('payments.saved_key', ['mask' => \App\Models\PaymentGateway::mask($g->{$m.'_'.$k})]) : __('payments.no_key') }} · {{ __('payments.key_blank_keeps') }}</span>
                    </label>
                @endforeach
            </div>
        @endforeach
        @unless($pp)
            @foreach(array_values($g->methods ?? []) as $method)<input type="hidden" name="{{ $n('methods') }}[]" value="{{ $method }}">@endforeach
        @endunless
        <div class="flex flex-wrap gap-2">
            <button type="submit" form="gw-{{ $provider }}-test" class="btn btn-sm min-h-11">{{ __('payments.test_connection') }}</button>
            <button type="submit" form="gw-{{ $provider }}-webhook" class="btn btn-sm min-h-11">{{ __('payments.connect_webhook') }}</button>
        </div>
        <p class="text-xs text-slate-500">{{ $g->{$g->mode.'_webhook_id'} ? __('payments.webhook_connected') : __('payments.webhook_not_connected') }}@if($pp) · {{ __('gateways.paypal_webhook_help') }}@endif</p>
        @if($g->last_tested_at)<p class="text-xs text-slate-500">{{ __('payments.last_test', ['when' => $g->last_tested_at->format('M j, Y').' '.ampm($g->last_tested_at->format('H:i')), 'result' => $g->last_test_result]) }}</p>@endif
    </div>
</div>
