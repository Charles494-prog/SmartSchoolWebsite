<x-layouts.app title="Bulk import">
    <x-page-header :title="'Import '.strtolower($def['label'])" :subtitle="$batch->filename.' · '.$batch->row_count.' row(s)'" :back="route('imports.index')" back-label="All imports" />

    @if($batch->status === 'uploaded')
        {{-- Step 2: column mapping --}}
        <form method="post" action="{{ route('imports.map', $batch) }}" class="card space-y-5" x-data="{ busy: false }" x-on:submit="busy = true">@csrf
            <div>
                <h2 class="font-semibold">Step 2 of 4 · Match the columns</h2>
                <p class="muted text-sm">For each field, pick the column in your file that holds it. Leave a field on "Not in my file" to skip it.</p>
            </div>
            <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                @foreach($def['fields'] as $key => [$label, $rules])
                    @php $sel = old("map.$key", $batch->mapping[$key] ?? ''); @endphp
                    <div>
                        <label for="map_{{ $key }}" class="label">{{ $label }}@if(str_contains($rules, 'required'))<span class="text-red-600"> *</span>@endif</label>
                        <select id="map_{{ $key }}" name="map[{{ $key }}]" class="input min-h-11">
                            <option value="">Not in my file</option>
                            @foreach($headers as $i => $h)
                                <option value="{{ $i }}" @selected((string) $sel === (string) $i)>{{ $h !== '' ? $h : 'Column '.($i + 1) }}</option>
                            @endforeach
                        </select>
                    </div>
                @endforeach
            </div>
            @if($sample)
                <details class="text-sm">
                    <summary class="min-h-11 cursor-pointer py-2 font-medium">First rows of your file</summary>
                    <div class="overflow-x-auto">
                        <table class="table w-full text-xs">
                            <thead><tr>@foreach($headers as $h)<th>{{ $h }}</th>@endforeach</tr></thead>
                            <tbody>@foreach($sample as $r)<tr>@foreach($headers as $i => $_)<td>{{ $r[$i] ?? '' }}</td>@endforeach</tr>@endforeach</tbody>
                        </table>
                    </div>
                </details>
            @endif
            <div class="flex flex-wrap gap-2">
                <button class="btn btn-primary min-h-11" x-bind:disabled="busy"><span x-show="!busy">Check the rows</span><span x-show="busy" x-cloak>Checking…</span></button>
            </div>
        </form>
        <form method="post" action="{{ route('imports.destroy', $batch) }}" class="mt-4" x-data data-confirm="Discard this upload? Nothing has been saved yet." data-confirm-verb="Discard upload">@csrf @method('DELETE')
            <button class="btn min-h-11 text-rose-700 dark:text-rose-300">Discard upload</button>
        </form>
    @elseif($batch->status === 'mapped' && $preview)
        {{-- Step 3: preview (dry-run) --}}
        @php $ok = count($preview['rows']) - $preview['errors']; @endphp
        <div class="mb-4 grid gap-3 sm:grid-cols-3">
            <x-stat label="Rows in file" :value="count($preview['rows'])" />
            <x-stat label="Ready to save" :value="$ok" />
            <x-stat label="With problems (skipped)" :value="$preview['errors']" />
        </div>
        @if($preview['errors'])
            <x-alert type="warning" class="mb-4">Rows with problems are skipped. Fix them in your file and upload it again, or save the good rows now.</x-alert>
        @else
            <x-alert type="success" class="mb-4">Dry-run passed: every row can be saved.</x-alert>
        @endif

        <div class="mb-3 flex flex-wrap items-center gap-2 text-sm">
            <a href="{{ route('imports.show', $batch) }}" class="btn btn-sm {{ request('show') !== 'errors' ? 'btn-primary' : '' }}">All rows</a>
            <a href="{{ route('imports.show', [$batch, 'show' => 'errors']) }}" class="btn btn-sm {{ request('show') === 'errors' ? 'btn-primary' : '' }}">Only problems</a>
        </div>
        <div class="card overflow-hidden p-0">
            <div class="overflow-x-auto">
                <table class="table w-full text-sm">
                    <thead><tr><th>Row</th>@foreach($def['fields'] as [$label])<th>{{ $label }}</th>@endforeach<th>Result</th></tr></thead>
                    <tbody>
                    @forelse($rows as $r)
                        <tr class="{{ $r['errors'] ? 'bg-rose-50/60 dark:bg-rose-500/5' : '' }}">
                            <td>{{ $r['line'] }}</td>
                            @foreach($def['fields'] as $key => $_)<td>{{ is_scalar($r['values'][$key] ?? null) ? $r['values'][$key] : '' }}</td>@endforeach
                            <td>
                                @if($r['errors'])
                                    <ul class="list-disc pl-4 text-rose-800 dark:text-rose-200">@foreach($r['errors'] as $e)<li>{{ $e }}</li>@endforeach</ul>
                                @else
                                    <span class="inline-flex items-center gap-1 text-emerald-800 dark:text-emerald-200"><x-icon name="check" class="h-4 w-4" /> OK</span>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="99" class="text-slate-500">No rows to show.</td></tr>
                    @endforelse
                    </tbody>
                </table>
            </div>
        </div>
        @if($pages > 1)
            <nav class="mt-3 flex flex-wrap gap-2" aria-label="Pages">
                @for($p = 1; $p <= $pages; $p++)<a href="{{ route('imports.show', [$batch, 'page' => $p, 'show' => request('show')]) }}" class="btn btn-sm min-h-11 {{ (int) request('page', 1) === $p ? 'btn-primary' : '' }}">{{ $p }}</a>@endfor
            </nav>
        @endif

        <div class="mt-6 flex flex-wrap gap-2">
            <form method="post" action="{{ route('imports.commit', $batch) }}" x-data="{ busy: false }" data-confirm="{{ "Save $ok record(s)? You can undo this import later." }}" data-confirm-verb="Save records" data-confirm-tone="neutral" x-on:submit="busy = true">@csrf
                <button class="btn btn-primary min-h-11" @disabled($ok === 0) x-bind:disabled="busy || {{ $ok === 0 ? 'true' : 'false' }}">Save {{ $ok }} record(s)</button>
            </form>
            <form method="post" action="{{ route('imports.remap', $batch) }}">@csrf<button class="btn min-h-11">Change column matching</button></form>
            <form method="post" action="{{ route('imports.destroy', $batch) }}" x-data data-confirm="Discard this upload? Nothing has been saved yet." data-confirm-verb="Discard">@csrf @method('DELETE')
                <button class="btn min-h-11 text-rose-700 dark:text-rose-300">Discard</button>
            </form>
        </div>
    @else
        <div class="card"><x-empty icon="check" title="This import is {{ $batch->status === 'committed' ? 'saved' : 'undone' }}" text="See it in the list of imports." /></div>
    @endif
</x-layouts.app>
