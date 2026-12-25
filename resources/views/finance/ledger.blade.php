@php
    $peso = fn ($v) => \App\Services\Billing::peso((float) $v);
    $isAdmin = auth()->user()->isAdmin();
@endphp
<x-layouts.app :title="'History · '.$e->student->full_name">
    <x-page-header :title="'Account history · '.$e->student->full_name" :back="route('finance.show', $e)" backLabel="Account"
                   subtitle="Every charge, payment and correction, newest first. Entries are never edited; a mistake is undone by a reversal." />

    <div class="mb-4 grid gap-3 sm:grid-cols-3">
        <x-stat label="Balance" :value="$peso($balance)" />
        <x-stat label="Entries" :value="$rows->count()" />
        <x-stat label="Manual adjustments" :value="$peso($a->adjustmentsTotal())" />
    </div>

    @if($isAdmin)
        <details class="card mb-4">
            <summary class="flex min-h-11 cursor-pointer items-center font-semibold">Post an adjustment</summary>
            <form method="post" action="{{ route('finance.adjust', $e) }}" class="mt-3 grid gap-3 sm:grid-cols-4" x-data="{ busy: false }"
                  data-confirm="Post this adjustment? It stays in the history and can only be undone by a reversal." data-confirm-verb="Post adjustment" x-on:submit="busy = true">
                @csrf @idem
                <input type="hidden" name="request_key" value="{{ \Illuminate\Support\Str::random(32) }}">
                <label class="block"><span class="label">Type</span>
                    <select name="direction" class="input min-h-11"><option value="reduce">Reduce balance (credit)</option><option value="add">Add to balance (debit)</option></select></label>
                <label class="block"><span class="label">Amount</span>
                    <input type="number" name="amount" step="0.01" min="0.01" required class="input min-h-11" inputmode="decimal"></label>
                <label class="block sm:col-span-2"><span class="label">Reason (shown on the statement)</span>
                    <input name="reason" required minlength="3" maxlength="150" class="input min-h-11"></label>
                <div class="sm:col-span-4"><button class="btn btn-primary min-h-11" x-bind:disabled="busy"><span x-show="!busy">Post adjustment</span><span x-show="busy" x-cloak>Posting…</span></button></div>
            </form>
        </details>
    @endif

    <div class="card overflow-x-auto p-0">
        @if($rows->isEmpty())
            <x-empty title="No entries yet" text="Charges and payments appear here once fees are assessed." />
        @else
            <table class="table">
                <thead><tr><th>Date</th><th>What</th><th class="text-right">Amount</th><th class="text-right">Balance</th><th><span class="sr-only">Actions</span></th></tr></thead>
                <tbody>
                @foreach($rows as $r)
                    @php $x = $r['e']; @endphp
                    <tr class="{{ $x->reversal ? 'text-slate-500' : '' }}">
                        <td class="whitespace-nowrap">{{ $x->posted_on->format('M j, Y') }}</td>
                        <td>
                            <span class="badge mr-1">{{ \App\Models\LedgerEntry::TYPES[$x->type] ?? $x->type }}</span>{{ $x->description }}
                            @if($x->reversal)<span class="ml-1 text-xs">(reversed)</span>@endif
                            @if($x->author)<span class="block text-xs text-slate-500">by {{ $x->author->name }}</span>@endif
                        </td>
                        <td class="whitespace-nowrap text-right tabular-nums">{{ $x->amount_cents < 0 ? '−' : '' }}{{ $peso(abs($x->amount())) }}</td>
                        <td class="whitespace-nowrap text-right tabular-nums">{{ $peso($r['balance']) }}</td>
                        <td class="text-right">
                            @if($isAdmin && $x->isReversible() && ! $x->reversal)
                                <form method="post" action="{{ route('finance.reverse', $x) }}" x-data
                                      data-confirm="Reverse this adjustment? An opposite entry will be added." data-confirm-verb="Reverse adjustment" data-confirm-input="Why?" data-confirm-input-name="reason">
                                    @csrf @idem<input type="hidden" name="reason"><button class="min-h-11 px-2 text-xs text-slate-500 hover:text-rose-700">Reverse</button>
                                </form>
                            @endif
                        </td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        @endif
    </div>
</x-layouts.app>
