<x-layouts.app title="System health">
    <h1 class="h1 mb-2">System health</h1>
    <p class="mb-4 text-sm text-slate-600 dark:text-slate-400">Whether the background jobs, backups and storage are working. Monitors can use <code>/health</code> for the same checks.</p>

    <ul class="mb-6 grid gap-3 sm:grid-cols-2">
        @foreach($checks as $c)
            <li class="card flex items-start gap-3" data-check="{{ $c['ok'] ? 'ok' : 'problem' }}">
                <span class="mt-0.5 flex h-8 w-8 shrink-0 items-center justify-center rounded-full {{ $c['ok'] ? 'bg-emerald-50 text-emerald-700 dark:bg-emerald-900/30 dark:text-emerald-300' : 'bg-rose-50 text-rose-700 dark:bg-rose-900/30 dark:text-rose-300' }}">
                    <x-icon :name="$c['ok'] ? 'check' : 'alert'" class="h-4 w-4" />
                </span>
                <div>
                    <div class="font-semibold">{{ $c['label'] }}: {{ $c['ok'] ? 'OK' : 'Needs attention' }}</div>
                    <p class="text-sm text-slate-600 dark:text-slate-400">{{ $c['detail'] }}</p>
                </div>
            </li>
        @endforeach
    </ul>

    <h2 class="h2 mb-2">Database</h2>
    <div class="card">
        @if($dbCheckedAt)
            <p class="text-sm">{{ number_format($dbRows) }} rows{{ $dbSize ? ', '.$dbSize : '' }}. Checked {{ $dbCheckedAt->format('M j, Y') }} {{ ampm($dbCheckedAt->format('H:i')) }}.</p>
            <ul class="mt-2 text-sm text-slate-600 dark:text-slate-400">
                @foreach($biggest as $t)<li>{{ $t->table_name }}: {{ number_format($t->row_count) }} rows</li>@endforeach
            </ul>
        @else
            <p class="text-sm">No database check yet.</p>
        @endif
        <a href="{{ route('db-health.index') }}" class="btn mt-3 inline-flex min-h-11 items-center">Open database health</a>
    </div>
</x-layouts.app>
