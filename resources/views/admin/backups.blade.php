<x-layouts.app title="Backups">
    <div class="mb-4 flex flex-wrap items-center gap-2">
        <h1 class="h1 flex-1">Backups</h1>
        <form method="post" action="{{ route('backups.run') }}" x-data="{ busy: false }" x-on:submit="busy = true">@csrf
            <button class="btn btn-primary min-h-11" x-bind:disabled="busy"><span x-show="!busy">Back up now</span><span x-show="busy" x-cloak>Backing up…</span></button>
        </form>
    </div>
    <p class="mb-4 rounded-lg bg-brand-50 px-4 py-3 text-sm text-brand-900">A backup of the database and uploaded files runs every day at 1:00 AM and the newest {{ $keep }} are kept. Each file is an encrypted zip; your IT staff can get its password on the server with <code>php artisan eschool:backup --password</code> (it depends on the app key, so keep a copy of the <code>.env</code> file somewhere safe). Download copies regularly and keep one outside this computer.</p>
    <div class="card overflow-x-auto p-0">
        <table class="table">
            <thead><tr><th>Started</th><th>Status</th><th>Size</th><th>Check</th><th><span class="sr-only">Actions</span></th></tr></thead>
            <tbody>
            @forelse($backups as $b)
                <tr>
                    <td>{{ $b->created_at->format('M j, Y') }} {{ ampm($b->created_at->format('H:i')) }}<div class="text-xs text-slate-500">{{ $b->starter?->name ?? 'Automatic' }}</div></td>
                    <td>@if($b->status === 'ok') Done @elseif($b->status === 'failed')<span class="font-semibold text-rose-700">Failed</span><div class="text-xs text-slate-500">{{ $b->error }}</div>@else Running @endif</td>
                    <td>{{ $b->size ? number_format($b->size / 1048576, 2).' MB' : '–' }}</td>
                    <td>@if($b->status === 'ok') @if($b->intact())<span class="text-emerald-700">Intact</span>@else<span class="font-semibold text-rose-700">Damaged or missing</span>@endif @endif</td>
                    <td class="whitespace-nowrap text-right">
                        @if($b->status === 'ok')<a class="link inline-flex min-h-11 items-center px-2" href="{{ route('backups.download', $b) }}">Download</a>@endif
                        <form class="inline" method="post" action="{{ route('backups.destroy', $b) }}" x-data x-on:submit="if (!confirm('Delete this backup? The file cannot be recovered.')) $event.preventDefault()">@csrf @method('delete')
                            <button class="btn btn-danger btn-sm min-h-11">Delete</button>
                        </form>
                    </td>
                </tr>
            @empty
                <tr><td colspan="5"><x-empty icon="database" title="No backups yet" text="Click “Back up now” to make the first one." /></td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
    <div class="mt-4">{{ $backups->links() }}</div>
</x-layouts.app>
