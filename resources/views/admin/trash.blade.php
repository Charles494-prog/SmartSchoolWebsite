<x-layouts.app title="Trash">
    <h1 class="h1 mb-2">Trash</h1>
    <p class="mb-4 text-sm text-slate-600 dark:text-slate-400">Deleted records stay here for {{ $days }} days, then they are removed for good. Restore puts a record back exactly as it was.</p>

    <form method="get" class="mb-4 flex flex-wrap items-end gap-2">
        <label class="text-sm font-medium" for="trash-type">Show</label>
        <select id="trash-type" name="type" class="input min-h-11 w-auto" x-on:change="$el.form.submit()">
            <option value="">Everything</option>
            @foreach($types as $t)
                <option value="{{ $t }}" @selected($type === $t)>{{ \App\Support\Trash::TYPES[$t][1] }}</option>
            @endforeach
        </select>
        <noscript><button class="btn min-h-11">Show</button></noscript>
    </form>

    @if($rows->isEmpty())
        <x-empty icon="trash" title="The trash is empty" text="Things you delete will appear here for {{ $days }} days." />
    @else
        <div class="card overflow-x-auto p-0">
            <table class="table">
                <thead><tr><th>Record</th><th>Type</th><th>Deleted</th><th>By</th><th><span class="sr-only">Actions</span></th></tr></thead>
                <tbody>
                @foreach($rows as $row)
                    @php $m = $row['model']; $kind = \App\Support\Trash::TYPES[$row['type']][1]; @endphp
                    <tr>
                        <td class="font-medium">{{ \App\Support\Trash::label($m) }}</td>
                        <td>{{ $kind }}</td>
                        <td class="whitespace-nowrap">{{ $m->deleted_at->format('M j, Y') }} {{ ampm($m->deleted_at->format('H:i')) }}</td>
                        <td>{{ $users[$m->deleted_by] ?? '—' }}</td>
                        <td class="text-right">
                            <div class="inline-flex flex-wrap justify-end gap-2">
                                <form method="post" action="{{ route('trash.restore', [$row['type'], $m->id]) }}" x-data="{ busy: false }" x-on:submit="busy = true">@csrf
                                    <button class="btn min-h-11" x-bind:disabled="busy">Restore</button>
                                </form>
                                <form method="post" action="{{ route('trash.destroy', [$row['type'], $m->id]) }}" x-data="{ busy: false }"
                                      x-on:submit="if (!confirm('Delete this {{ strtolower($kind) }} for good? This cannot be undone.')) { $event.preventDefault() } else { busy = true }">@csrf @method('delete')
                                    <button class="btn min-h-11 text-rose-700 dark:text-rose-400" x-bind:disabled="busy">Delete for good</button>
                                </form>
                            </div>
                        </td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>
        <div class="mt-4">{{ $rows->links() }}</div>
    @endif
</x-layouts.app>
