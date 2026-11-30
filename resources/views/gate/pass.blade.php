@php $when = fn ($t) => \App\Http\Controllers\GateController::when($t); @endphp
<x-layouts.app title="Visitor pass">
    <div class="print:hidden">
        <x-page-header title="Visitor pass" :back="route('gate.visitors')" back-label="Visitor logbook">
            @if($qr)<button type="button" x-data x-on:click="window.print()" class="btn btn-primary min-h-11"><x-icon name="file" class="h-4 w-4" /> Print pass</button>@endif
        </x-page-header>
    </div>

    <div class="visitor-pass mx-auto max-w-sm rounded-lg border-2 border-dashed border-slate-300 bg-white p-6 text-center text-slate-900 dark:border-white/20 dark:bg-slate-900 dark:text-white print:border-slate-900 print:bg-white print:text-black">
        <p class="text-xs font-semibold uppercase tracking-widest text-slate-500">{{ \App\Support\School::name() }}</p>
        <p class="mt-1 text-2xl font-bold">VISITOR</p>
        @if($qr)
            <div class="mx-auto mt-4 w-56 rounded bg-white p-2 [&_svg]:h-auto [&_svg]:w-full" role="img" aria-label="Visitor pass QR code">{!! $qr !!}</div>
        @else
            <div class="mx-auto mt-4 flex h-40 w-56 items-center justify-center rounded border border-slate-200 px-4 text-sm text-slate-500 dark:border-white/10">
                {{ $pass->state() === 'expected' ? 'QR hidden for safety. Make a new QR to print again.' : 'This pass can no longer be used.' }}
            </div>
        @endif
        <p class="mt-4 text-xl font-semibold">{{ $pass->visitor_name }}</p>
        <p class="text-sm">{{ $pass->purpose }}</p>
        @if($pass->visiting)<p class="text-sm text-slate-500">To see: {{ $pass->visiting }}</p>@endif
        <p class="mt-3 inline-block rounded border border-slate-300 px-2 py-0.5 text-xs font-semibold uppercase tracking-wide dark:border-white/20 print:border-black">{{ $pass->isTimed() ? 'Re-entry allowed' : 'One-time pass' }}</p>
        <dl class="mt-4 grid grid-cols-2 gap-2 text-left text-xs">
            <div><dt class="text-slate-500">Issued</dt><dd class="font-medium">{{ $when($pass->created_at) }}</dd></div>
            <div><dt class="text-slate-500">Valid until</dt><dd class="font-medium">{{ $when($pass->expires_at) }}</dd></div>
        </dl>
        <p class="mt-4 text-xs text-slate-500">
            @if($pass->isTimed())
                Scan at the gate every time you enter and leave. You may come back until {{ ampm($pass->expires_at->format('H:i')) }}. Return this pass to the guard.
            @else
                Good for one entry and one exit. Scan when entering and when leaving. Return this pass to the guard.
            @endif
        </p>
    </div>

    @if(! $qr && $pass->state() === 'expected')
        <form method="post" action="{{ route('gate.passes.reissue', $pass) }}" class="mt-4 text-center print:hidden" x-data x-on:submit="if (!confirm('Make a new QR? The old printed pass will stop working.')) $event.preventDefault()">@csrf
            <button class="btn min-h-11"><x-icon name="repeat" class="h-4 w-4" /> Make a new QR</button>
        </form>
    @endif
    <section class="card mx-auto mt-6 max-w-2xl print:hidden">
        <h2 class="text-lg font-semibold text-slate-900 dark:text-white">Gate history</h2>
        <p class="text-sm text-slate-500">{{ $pass->modeLabel() }} · Status: {{ \App\Models\VisitorPass::STATUSES[$pass->state()] }}</p>
        @if($pass->scans->isEmpty())
            <p class="mt-3 text-sm text-slate-500">No scans yet.</p>
        @else
            <ol class="mt-3 divide-y divide-slate-200 dark:divide-white/10">
                @foreach($pass->scans as $s)
                    <li class="flex flex-wrap items-center justify-between gap-2 py-2 text-sm">
                        <span class="font-medium">{{ $s->direction === 'in' ? 'IN' : 'OUT' }}</span>
                        <span>{{ $when($s->scanned_at) }}</span>
                        <span class="text-xs text-slate-500">{{ $s->guardUser?->name ?? '—' }}</span>
                    </li>
                @endforeach
            </ol>
        @endif
    </section>
<style nonce="{{ \Illuminate\Support\Facades\Vite::cspNonce() }}">
    @media print {
        body * { visibility: hidden; }
        .visitor-pass, .visitor-pass * { visibility: visible; }
        .visitor-pass { position: absolute; top: 0; left: 0; right: 0; margin: 1cm auto; }
    }
</style>
</x-layouts.app>
