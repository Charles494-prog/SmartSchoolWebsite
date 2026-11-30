<x-layouts.app title="Database health">
    <div class="mb-4 flex flex-wrap items-center gap-2">
        <h1 class="h1 flex-1">Database health</h1>
        <form method="post" action="{{ route('db-health.check') }}" x-data="{ busy: false }" x-on:submit="busy = true">@csrf
            <button class="btn btn-primary min-h-11" x-bind:disabled="busy"><span x-show="!busy">Check now</span><span x-show="busy" x-cloak>Checking…</span></button>
        </form>
    </div>

    <p class="mb-4 rounded-lg bg-brand-50 px-4 py-3 text-sm text-brand-900">
        School size: <strong>{{ ucfirst($tier) }}</strong>. A check runs every day at {{ ampm('03:00') }}.
        @if($checkedAt) Last checked {{ $checkedAt->format('M j, Y') }} {{ ampm($checkedAt->format('H:i')) }}. @endif
    </p>

    <h2 class="h2 mb-2">Archive old school years</h2>
    @if($suggest)
        <p class="mb-3 text-sm font-semibold">Your school is large enough that archiving ended school years will keep pages fast.</p>
    @endif
    <p class="mb-3 text-sm text-slate-600 dark:text-slate-400">Archiving moves an ended school year's attendance records and activity log into separate archive tables. Nothing is deleted, and you can restore it at any time.</p>
    <div class="card mb-6 overflow-x-auto p-0">
        <table class="table">
            <thead><tr><th>School year</th><th>Rows</th><th><span class="sr-only">Actions</span></th></tr></thead>
            <tbody>
            @forelse($years as $y)
                <tr>
                    <td>{{ $y['year']->name }}</td>
                    <td>{{ number_format($y['count']) }}</td>
                    <td class="text-right">
                        <form method="post" action="{{ route('db-health.archive', $y['year']) }}" class="inline-flex flex-wrap items-center justify-end gap-2"
                              x-data="{ busy: false }" x-on:submit="if (!confirm('Archive {{ $y['year']->name }}? Its attendance and activity log move to archive tables. You can restore them later.')) { $event.preventDefault() } else { busy = true }">@csrf
                            <label class="sr-only" for="confirm-{{ $y['year']->id }}">Type {{ $y['year']->name }} to confirm</label>
                            <input id="confirm-{{ $y['year']->id }}" name="confirm" class="input min-h-11 w-36" placeholder="Type {{ $y['year']->name }}" required autocomplete="off">
                            <button class="btn btn-sm min-h-11" x-bind:disabled="busy">Archive</button>
                        </form>
                    </td>
                </tr>
            @empty
                <tr><td colspan="3"><x-empty icon="database" title="Nothing to archive" text="Only school years that have ended can be archived." /></td></tr>
            @endforelse
            </tbody>
        </table>
    </div>

    @if($runs->count())
        <h2 class="h2 mb-2">Archives</h2>
        <div class="card mb-6 overflow-x-auto p-0">
            <table class="table">
                <thead><tr><th>School year</th><th>Archived</th><th>Rows</th><th><span class="sr-only">Actions</span></th></tr></thead>
                <tbody>
                @foreach($runs as $run)
                    <tr>
                        <td>{{ $run->schoolYear?->name ?? '–' }}</td>
                        <td>{{ $run->created_at->format('M j, Y') }}<div class="text-xs text-slate-500">{{ $run->user?->name ?? 'Command line' }}</div></td>
                        <td>{{ number_format(array_sum($run->counts ?? [])) }}</td>
                        <td class="text-right">
                            @if($run->restored_at)
                                Restored {{ $run->restored_at->format('M j, Y') }}
                            @else
                                <form method="post" action="{{ route('db-health.restore', $run) }}" class="inline" x-data x-on:submit="if (!confirm('Bring these rows back into the live tables?')) $event.preventDefault()">@csrf
                                    <button class="btn btn-sm min-h-11">Restore</button>
                                </form>
                            @endif
                        </td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>
        <div class="mb-6">{{ $runs->links() }}</div>
    @endif

    <h2 class="h2 mb-2">Tables</h2>
    <div class="card overflow-x-auto p-0">
        <table class="table">
            <thead><tr><th>Table</th><th>Rows</th><th>Size</th><th>Missing indexes</th></tr></thead>
            <tbody>
            @forelse($rows as $r)
                <tr>
                    <td><code>{{ $r->table_name }}</code></td>
                    <td>{{ number_format($r->row_count) }}</td>
                    <td>{{ $r->size_bytes !== null ? number_format($r->size_bytes / 1048576, 2).' MB' : '–' }}</td>
                    <td>@if($r->missing_indexes)<span class="font-semibold text-rose-700 dark:text-rose-400">{{ implode(', ', $r->missing_indexes) }}</span>@else None @endif</td>
                </tr>
            @empty
                <tr><td colspan="4"><x-empty icon="database" title="Not checked yet" text="Click “Check now” to take the first snapshot." /></td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
</x-layouts.app>
