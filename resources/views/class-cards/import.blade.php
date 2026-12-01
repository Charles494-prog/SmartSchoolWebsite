<x-layouts.app :title="'Import · '.$import->title">
    <x-page-header :title="$import->title" :subtitle="'Into '.$import->classSubject->label().' · asked by '.($import->requester?->name ?? 'unknown').' on '.$import->created_at->format('M j, Y')" :back="route('card-imports.index')" backLabel="Class card imports" />
    <div class="grid gap-5 lg:grid-cols-[minmax(0,1fr)_320px]">
        <section class="card space-y-4">
            <h2 class="h2">What will be added ({{ $import->item_count }} posts)</h2>
            <p class="text-sm text-slate-500">Posts arrive without dates and don't count toward grades until the teacher sets that. Teacher-made page code runs only inside its own sandboxed box.</p>
            @foreach($import->payload['sections'] ?? [] as $sec)
                <div class="rounded-2xl border border-slate-200 dark:border-slate-700">
                    <p class="border-b border-slate-100 p-3 font-semibold dark:border-slate-800">{{ $sec['title'] ?? 'Not in a section' }}</p>
                    <ul class="divide-y divide-slate-100 text-sm dark:divide-slate-800">
                        @foreach($sec['items'] ?? [] as $it)
                            <li class="p-3">
                                <span class="font-medium">{{ $it['title'] }}</span>
                                <span class="text-slate-500">· {{ \App\Support\Classwork::TYPES[$it['type']][0] ?? $it['type'] }}{{ ! empty($it['questions']) ? ' · '.count($it['questions']).' questions' : '' }}</span>
                                @if(! empty($it['instructions']))<p class="mt-1 line-clamp-2 text-slate-600 dark:text-slate-300">{{ $it['instructions'] }}</p>@endif
                            </li>
                        @endforeach
                    </ul>
                </div>
            @endforeach
        </section>
        <aside>
            @if($canReview)
                <form method="post" action="{{ route('card-imports.decide', $import) }}" class="card space-y-3" x-data="{ decision: 'approve' }"
                      x-on:submit="decision === 'approve' && confirmEvent($event, { body: @js('Copy '.$import->item_count.' posts into '.$import->classSubject->label().'?'), verb: 'Copy posts', tone: 'neutral' })">@csrf
                    <h2 class="font-semibold">Your decision</h2>
                    <label class="flex min-h-11 items-center gap-2 text-sm"><input type="radio" name="decision" value="approve" x-model="decision"> Approve and copy it in</label>
                    <label class="flex min-h-11 items-center gap-2 text-sm"><input type="radio" name="decision" value="reject" x-model="decision"> Return to the teacher</label>
                    <x-field name="note" type="textarea" label="Note to the teacher" help="Needed when you return it." />
                    <button class="btn btn-primary min-h-11 w-full" x-text="decision === 'approve' ? 'Approve' : 'Return'">Approve</button>
                </form>
            @else
                <div class="card text-sm">Status: <b>{{ ['pending' => 'Waiting for approval', 'applied' => 'Approved', 'rejected' => 'Returned'][$import->status] ?? $import->status }}</b>@if($import->note)<p class="mt-2">{{ $import->note }}</p>@endif</div>
            @endif
        </aside>
    </div>
</x-layouts.app>
