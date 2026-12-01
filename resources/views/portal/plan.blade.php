<x-layouts.app title="Choose a payment plan">
    @include('portal._switch')
    <x-page-header :title="'How would you like to pay for '.$child->first_name.'?'" subtitle="Pick a plan once. To change it later, talk to the cashier." />

    <form method="post" action="{{ route('portal.plan.choose') }}" class="max-w-2xl space-y-3" x-data="{ busy: false, pick: null }"
          x-on:submit="confirmEvent($event, { body: 'Use this payment plan? Only the cashier can change it afterwards.', verb: 'Use this plan', tone: 'neutral' }) && (busy = true)">
        @csrf
        <fieldset class="space-y-3">
            <legend class="sr-only">Payment plans</legend>
            @foreach($plans as $p)
                @php
                    $total = round($base * (1 + $p->surcharge_percent / 100), 2);
                    $n = max(1, (int) $p->installments);
                @endphp
                <label class="card flex min-h-11 cursor-pointer items-start gap-3">
                    <input type="radio" name="payment_plan" value="{{ $p->id }}" required class="mt-1" x-model="pick">
                    <span class="flex-1">
                        <span class="block font-semibold">{{ $p->name }}</span>
                        <span class="block text-sm text-slate-600 dark:text-slate-300">
                            Total {{ \App\Services\Billing::peso($total) }}@if($n > 1) · {{ $n }} payments of about {{ \App\Services\Billing::peso($total / $n) }}@endif
                            @if($p->surcharge_percent > 0) · includes {{ rtrim(rtrim(number_format($p->surcharge_percent, 2), '0'), '.') }}% installment charge @endif
                        </span>
                    </span>
                </label>
            @endforeach
        </fieldset>
        @error('payment_plan')<p class="text-sm text-rose-700">{{ $message }}</p>@enderror
        <button class="btn btn-primary min-h-11" x-bind:disabled="busy || !pick"><span x-show="!busy">Use this plan</span><span x-show="busy" x-cloak>Saving…</span></button>
    </form>
</x-layouts.app>
