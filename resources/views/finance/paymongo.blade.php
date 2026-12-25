<x-layouts.app :title="__('payments.title')">
    <div class="mb-6"><h1 class="h1">{{ __('payments.title') }}</h1><p class="muted">{{ __('payments.intro') }}</p></div>

    @if(! $canReceive)<p class="mb-4 rounded-lg bg-amber-50 p-3 text-sm text-amber-900 dark:bg-amber-500/10 dark:text-amber-200" role="status">{{ __('payments.cannot_receive') }}</p>@endif
    @if($errors->any())
        <div class="mb-4 rounded-lg bg-rose-50 p-3 text-sm text-rose-800 dark:bg-rose-500/10 dark:text-rose-200" role="alert">@foreach($errors->all() as $e)<p>{{ $e }}</p>@endforeach</div>
    @endif

    <div class="grid gap-5 lg:grid-cols-[minmax(0,1fr)_380px]">
        <div class="space-y-5">
            <form method="post" action="{{ route('paymongo.update') }}" class="card space-y-4" x-data="{ mode: @js(old('mode', $g->mode)) }">@csrf
                <div><h2 class="font-semibold">{{ __('payments.step_keys') }}</h2><p class="muted text-sm">{{ __('payments.step_keys_help') }}</p></div>
                <fieldset class="space-y-2"><legend class="text-sm font-medium">{{ __('payments.mode') }}</legend>
                    @foreach(['test', 'live'] as $m)
                        <label class="flex min-h-11 items-center gap-2 text-sm"><input type="radio" name="mode" value="{{ $m }}" x-model="mode" class="h-4 w-4 accent-brand-600">{{ __('payments.mode_'.$m) }}</label>
                    @endforeach
                </fieldset>
                @foreach(['test', 'live'] as $m)
                    <div class="grid gap-3 sm:grid-cols-2" x-show="mode === '{{ $m }}'" x-cloak>
                        @foreach(['secret_key' => 'Secret key', 'public_key' => 'Public key'] as $k => $label)
                            <label class="block text-sm"><span class="font-medium">{{ ucfirst($m) }} {{ strtolower($label) }}</span>
                                <input type="password" name="{{ $m }}_{{ $k }}" autocomplete="off" class="input mt-1 w-full font-mono" placeholder="{{ $k === 'secret_key' ? 'sk_' : 'pk_' }}{{ $m }}_…">
                                <span class="mt-1 block text-xs text-slate-500">{{ $masks[$m.'_'.$k] ? __('payments.saved_key', ['mask' => $masks[$m.'_'.$k]]) : __('payments.no_key') }} · {{ __('payments.key_blank_keeps') }}</span>
                            </label>
                        @endforeach
                    </div>
                @endforeach
                <fieldset><legend class="text-sm font-medium">{{ __('payments.methods') }}</legend>
                    <div class="mt-2 grid gap-1 sm:grid-cols-2">
                        @foreach(\App\Support\PaymentMethods::PAYMONGO as $k => $label)
                            <label class="flex min-h-11 items-center gap-2 text-sm"><input type="checkbox" name="methods[]" value="{{ $k }}" class="h-4 w-4 accent-brand-600" @checked(in_array($k, $g->methods ?? [], true))>{{ $label }}</label>
                        @endforeach
                    </div>
                </fieldset>
                <label class="flex min-h-11 items-center gap-2 text-sm"><input type="hidden" name="enabled" value="0"><input type="checkbox" name="enabled" value="1" class="h-4 w-4 accent-brand-600" @checked($g->enabled)>{{ __('payments.enabled') }}</label>
                <button class="btn btn-primary">{{ __('payments.save') }}</button>
            </form>

            <section class="card space-y-3">
                <div><h2 class="font-semibold">{{ __('payments.step_webhook') }}</h2><p class="muted text-sm">{{ __('payments.step_webhook_help') }}</p></div>
                <p class="text-sm"><span class="font-medium">{{ __('payments.webhook_url') }}:</span> <code class="break-all">{{ $webhookUrl }}</code></p>
                @if($webhookWarning)<p class="rounded-lg bg-amber-50 p-3 text-sm text-amber-900 dark:bg-amber-500/10 dark:text-amber-200">{{ __('payments.webhook_warning') }}</p>@endif
                <p class="text-sm">{{ $g->key('webhook_secret') ? __('payments.webhook_connected') : __('payments.webhook_not_connected') }}</p>
                <div class="flex flex-wrap gap-2">
                    <form method="post" action="{{ route('paymongo.test') }}">@csrf<button class="btn">{{ __('payments.test_connection') }}</button></form>
                    <form method="post" action="{{ route('paymongo.webhook.register') }}">@csrf<button class="btn">{{ __('payments.connect_webhook') }}</button></form>
                </div>
                @if($g->last_tested_at)<p class="text-xs text-slate-500">{{ __('payments.last_test', ['when' => $g->last_tested_at->format('M j, Y').' '.ampm($g->last_tested_at->format('H:i')), 'result' => $g->last_test_result]) }}</p>@endif
            </section>

            <section class="card space-y-3">
                <div><h2 class="font-semibold">{{ __('payments.step_test') }}</h2><p class="muted text-sm">{{ __('payments.step_test_help') }}</p></div>
                @if($g->test_paid_at)<p class="text-sm font-medium text-emerald-700 dark:text-emerald-300">{{ __('payments.test_paid', ['when' => $g->test_paid_at->format('M j, Y')]) }}</p>@endif
                <form method="post" action="{{ route('paymongo.test-payment') }}">@csrf @idem<button class="btn" @disabled($g->mode !== 'test' || ! $g->ready('test'))>{{ __('payments.make_test_payment') }}</button></form>
            </section>
        </div>

        <section class="card h-fit">
            <h2 class="font-semibold">{{ __('payments.activity') }}</h2>
            <ul class="mt-3 divide-y divide-slate-100 text-sm dark:divide-slate-800">
                @forelse($events as $ev)
                    <li class="py-2"><p class="font-mono text-xs">{{ $ev->type }}</p><p class="text-xs text-slate-500">{{ $ev->created_at->format('M j, Y') }} {{ ampm($ev->created_at->format('H:i')) }} · {{ __('payments.status_'.$ev->status) }}{{ $ev->livemode ? '' : ' · test' }}</p></li>
                @empty
                    <li class="py-6 text-center text-slate-500">{{ __('payments.no_activity') }}</li>
                @endforelse
            </ul>
        </section>
    </div>
</x-layouts.app>
