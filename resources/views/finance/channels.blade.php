<x-layouts.app title="{{ __('payments.channels_title') }}">
    <div class="mb-6"><h1 class="h1">{{ __('payments.channels_title') }}</h1><p class="muted">{{ __('payments.channels_intro') }}</p></div>
    <div class="space-y-5">
        <form method="post" action="{{ route('payments.confirmation') }}" class="card space-y-3">@csrf
            @include('finance.partials.payment-confirmation')
            @if(auth()->user()->isAdmin())<button class="btn btn-primary min-h-11">{{ __('gateways.save_confirmation') }}</button>@endif
        </form>
            <section class="card space-y-2" data-testid="instant-gateways" x-data="{ m: @js($confirmation) }" x-on:payment-mode.window="m = $event.detail" x-show="m !== 'manual'" @style(['display: none' => $confirmation === 'manual'])>
                <h2 class="font-semibold">{{ __('gateways.auto_title') }}</h2>
                <p class="muted text-sm">{{ __('gateways.auto_help') }}</p>
                <div class="flex flex-wrap gap-2">
                    <a href="{{ route('paymongo.edit') }}" class="btn btn-sm min-h-11">{{ __('gateways.setup_link', ['name' => 'PayMongo']) }}</a>
                    <a href="{{ route('paypal.edit') }}" class="btn btn-sm min-h-11">{{ __('gateways.setup_link', ['name' => 'PayPal']) }}</a>
                </div>
            </section>
        <form method="post" action="{{ route('channels.cash') }}" class="flex flex-wrap items-center gap-4 rounded-2xl border border-slate-200 bg-white p-5 dark:border-slate-800 dark:bg-slate-900">@csrf
            <div class="min-w-0 flex-1"><p class="font-semibold">{{ __('payments.cash_title') }}</p><p class="text-sm text-slate-500">{{ __('payments.cash_help') }}</p></div>
            <input type="hidden" name="pay_cash" value="{{ $cashOn ? 0 : 1 }}">
            <span class="text-sm {{ $cashOn ? 'text-emerald-700 dark:text-emerald-300' : 'text-slate-500' }}">{{ $cashOn ? __('payments.cash_on') : __('payments.cash_off') }}</span>
            <button class="btn btn-sm min-h-11">{{ $cashOn ? __('payments.cash_turn_off') : __('payments.cash_turn_on') }}</button>
        </form>
        <div class="space-y-5" data-testid="manual-channels" x-data="{ m: @js($confirmation) }" x-on:payment-mode.window="m = $event.detail" x-show="m !== 'instant'" @style(['display: none' => $confirmation === 'instant'])>
            <div><h2 class="font-semibold">{{ __('gateways.manual_title') }}</h2><p class="muted text-sm">{{ __('gateways.manual_help') }}</p></div>
            @include('finance.partials.channel-list')
        </div>
    </div>
</x-layouts.app>
