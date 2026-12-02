<x-layouts.app :title="__('gateways.paypal_title')">
    <div class="mb-6"><h1 class="h1">{{ __('gateways.paypal_title') }}</h1><p class="muted">{{ __('gateways.paypal_intro') }}</p></div>
    @if($errors->any())
        <div class="mb-4 rounded-lg bg-rose-50 p-3 text-sm text-rose-800 dark:bg-rose-500/10 dark:text-rose-200" role="alert">@foreach($errors->all() as $e)<p>{{ $e }}</p>@endforeach</div>
    @endif
    @unless(\App\Support\PaymentConfirmation::instant())
        <p class="mb-4 rounded-lg bg-amber-50 p-3 text-sm text-amber-900 dark:bg-amber-500/10 dark:text-amber-200" role="status">{{ __('gateways.auto_hidden') }}</p>
    @endunless
    <div class="grid gap-5 lg:grid-cols-[minmax(0,1fr)_380px]">
        <form method="post" action="{{ route('paypal.update') }}" class="card space-y-4">@csrf
            @include('finance.partials.gateway-keys', ['provider' => 'paypal', 'prefix' => ''])
            <p class="text-sm"><span class="font-medium">{{ __('payments.webhook_url') }}:</span> <code class="break-all">{{ route('paypal.webhook') }}</code></p>
            <button class="btn btn-primary min-h-11">{{ __('payments.save') }}</button>
        </form>
        <section class="card h-fit">
            <h2 class="font-semibold">{{ __('payments.activity') }}</h2>
            <ul class="mt-3 divide-y divide-slate-100 text-sm dark:divide-slate-800">
                @forelse($events as $ev)
                    <li class="py-2"><p class="font-mono text-xs">{{ $ev->type }}</p><p class="text-xs text-slate-500">{{ $ev->created_at->format('M j, Y') }} {{ ampm($ev->created_at->format('H:i')) }} · {{ __('payments.status_'.$ev->status) }}</p></li>
                @empty
                    <li class="py-6 text-center text-slate-500">{{ __('payments.no_activity') }}</li>
                @endforelse
            </ul>
        </section>
    </div>
    @include('finance.partials.gateway-action-forms')
</x-layouts.app>
