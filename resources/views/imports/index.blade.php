<x-layouts.app title="Bulk import">
    <x-page-header title="Bulk import" subtitle="Add many students, staff, sections or subjects at once from a spreadsheet. Nothing is saved until you check the preview." />

    <ol class="mb-6 grid gap-2 text-sm sm:grid-cols-4" aria-label="Steps">
        @foreach(['Upload a CSV or Excel file', 'Match the columns', 'Check the preview', 'Save (undo any time)'] as $i => $s)
            <li class="rounded-xl border border-slate-200 px-3 py-2 dark:border-slate-800"><span class="font-semibold">{{ $i + 1 }}.</span> {{ $s }}</li>
        @endforeach
    </ol>

    <div class="grid gap-6 lg:grid-cols-[minmax(0,380px)_minmax(0,1fr)]">
        <form method="post" action="{{ route('imports.store') }}" enctype="multipart/form-data" class="card space-y-4" x-data="{ busy: false }" x-on:submit="busy = true">@csrf
            <h2 class="font-semibold">New import</h2>
            <x-field name="type" label="What are you importing?" type="select" :options="collect($types)->map(fn ($t) => $t['label'])->all()" required />
            <x-field name="file" label="File (.csv or .xlsx, up to 5 MB, {{ number_format(\App\Services\Importer::MAX_ROWS) }} rows)" type="file" accept=".csv,.xlsx,text/csv" required />
            <button class="btn btn-primary min-h-11 w-full" x-bind:disabled="busy"><span x-show="!busy">Upload and continue</span><span x-show="busy" x-cloak>Reading file…</span></button>
            <div class="text-sm text-slate-500">
                <p class="mb-1">Blank templates:</p>
                <ul class="flex flex-wrap gap-x-4 gap-y-1">
                    @foreach($types as $key => $t)<li><a class="inline-flex min-h-11 items-center font-medium text-brand-700 hover:underline dark:text-brand-300" href="{{ route('imports.template', $key) }}">{{ $t['label'] }}</a></li>@endforeach
                </ul>
            </div>
        </form>

        <div class="card overflow-hidden p-0">
            <h2 class="px-5 pt-5 font-semibold">Recent imports</h2>
            @if($batches->isEmpty())
                <x-empty icon="file" title="No imports yet" text="Uploads you make appear here, with an Undo button once saved." />
            @else
                <div class="overflow-x-auto">
                    <table class="table w-full text-sm">
                        <thead><tr><th>File</th><th>Type</th><th>Rows</th><th>Status</th><th>By</th><th><span class="sr-only">Actions</span></th></tr></thead>
                        <tbody>
                        @foreach($batches as $b)
                            <tr>
                                <td class="max-w-48 truncate">{{ $b->filename }}<div class="text-xs text-slate-500">{{ $b->created_at->format('M j, Y') }} {{ ampm($b->created_at->format('H:i')) }}</div></td>
                                <td>{{ \App\Services\Importer::types()[$b->type]['label'] ?? $b->type }}</td>
                                <td>{{ $b->status === 'committed' || $b->status === 'rolled_back' ? count($b->created_ids ?? []).' saved' : $b->row_count }}@if($b->error_count)<div class="text-xs text-rose-700 dark:text-rose-300">{{ $b->error_count }} with problems</div>@endif</td>
                                <td>{{ ['uploaded' => 'Needs column matching', 'mapped' => 'Ready to check', 'committed' => 'Saved', 'rolled_back' => 'Undone'][$b->status] ?? $b->status }}</td>
                                <td>{{ $b->user?->name }}</td>
                                <td class="text-right">
                                    @if(in_array($b->status, ['uploaded', 'mapped']))
                                        <a href="{{ route('imports.show', $b) }}" class="btn btn-sm">Continue</a>
                                    @elseif($b->status === 'committed')
                                        <form method="post" action="{{ route('imports.rollback', $b) }}" x-data x-on:submit="if (!confirm('Undo this import? Records it created are deleted unless they are already in use.')) $event.preventDefault()">@csrf
                                            <button class="btn btn-sm text-rose-700 dark:text-rose-300">Undo</button>
                                        </form>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                        </tbody>
                    </table>
                </div>
                <div class="p-4">{{ $batches->links() }}</div>
            @endif
        </div>
    </div>
</x-layouts.app>
