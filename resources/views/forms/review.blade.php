<x-layouts.app :title="'Forms to review'">
    <x-page-header :title="'Forms to review'" :subtitle="'Approve to lock a form, or return it to the adviser with a comment.'" />

    <div class="card">
        <h2 class="h2 mb-3">Waiting for you</h2>
        @if($pending->isEmpty())
            <p class="muted">Nothing to review. Submitted forms from advisers show up here.</p>
        @else
            <ul class="divide-y divide-slate-100 dark:divide-white/5">
                @foreach($pending as $g)
                    <li class="py-3" x-data="{ returning: false }">
                        <div class="flex flex-wrap items-center gap-3">
                            <div class="min-w-0 flex-1">
                                <div class="font-semibold">{{ $g->definition->name }} <span class="font-normal text-slate-500">· {{ $g->periodLabel() }}</span></div>
                                <div class="text-xs text-slate-500">{{ $g->section?->label() }}{{ $g->classSubject ? ' · '.$g->classSubject->subject?->name : '' }} · by {{ $g->generator?->name ?? '—' }} · submitted {{ $g->submitted_at?->format('M j, Y') }}</div>
                            </div>
                            @if($g->extension() === 'pdf')
                                <a href="{{ route('forms.download', [$g, 'preview' => 1]) }}" target="_blank" rel="noopener" class="btn min-h-11">Preview</a>
                            @endif
                            <a href="{{ route('forms.download', $g) }}" class="btn min-h-11"><x-icon name="download" class="h-4 w-4" /> Download</a>
                            <form method="post" action="{{ route('forms.review.decide', $g) }}">@csrf<input type="hidden" name="action" value="approve"><button class="btn btn-primary min-h-11">Approve</button></form>
                            <button type="button" class="btn min-h-11" x-on:click="returning = ! returning" x-bind:aria-expanded="returning">Return</button>
                        </div>
                        <form method="post" action="{{ route('forms.review.decide', $g) }}" class="mt-3 flex flex-col gap-2 sm:flex-row" x-show="returning" x-cloak>
                            @csrf<input type="hidden" name="action" value="return">
                            <label class="sr-only" for="remarks-{{ $g->id }}">Comment for the adviser</label>
                            <input id="remarks-{{ $g->id }}" name="remarks" required maxlength="500" class="input min-h-11 flex-1" placeholder="What should the adviser fix?">
                            <button class="btn min-h-11">Send back</button>
                        </form>
                    </li>
                @endforeach
            </ul>
            <div class="mt-3">{{ $pending->links() }}</div>
        @endif
        @error('remarks')<p class="mt-2 text-sm text-red-700 dark:text-red-300">{{ $message }}</p>@enderror
        @error('status')<p class="mt-2 text-sm text-red-700 dark:text-red-300">{{ $message }}</p>@enderror
    </div>

    <div class="card mt-6">
        <h2 class="h2 mb-3">Approved and locked</h2>
        @if($locked->isEmpty())
            <p class="muted">No approved forms yet.</p>
        @else
            <ul class="divide-y divide-slate-100 dark:divide-white/5">
                @foreach($locked as $g)
                    <li class="py-3" x-data="{ open: false }">
                        <div class="flex flex-wrap items-center gap-3">
                            <div class="min-w-0 flex-1">
                                <div class="font-semibold">{{ $g->definition->name }} <span class="font-normal text-slate-500">· {{ $g->periodLabel() }}</span></div>
                                <div class="text-xs text-slate-500">{{ $g->section?->label() }} · approved {{ $g->approved_at?->format('M j, Y') }} by {{ $g->reviewer?->name ?? '—' }}</div>
                            </div>
                            <a href="{{ route('forms.download', $g) }}" class="btn min-h-11"><x-icon name="download" class="h-4 w-4" /> Download</a>
                            <button type="button" class="btn min-h-11" x-on:click="open = ! open" x-bind:aria-expanded="open">Unlock</button>
                        </div>
                        <form method="post" action="{{ route('forms.unlock', $g) }}" class="mt-3 flex flex-col gap-2 sm:flex-row" x-show="open" x-cloak
                            x-on:submit="if (! confirm('Unlock this approved form? The reason is kept in the audit log.')) $event.preventDefault()">
                            @csrf
                            <label class="sr-only" for="reason-{{ $g->id }}">Reason for unlocking</label>
                            <input id="reason-{{ $g->id }}" name="reason" required minlength="5" maxlength="300" class="input min-h-11 flex-1" placeholder="Why does it need to change?">
                            <button class="btn min-h-11">Unlock</button>
                        </form>
                    </li>
                @endforeach
            </ul>
            <div class="mt-3">{{ $locked->links() }}</div>
        @endif
        @error('reason')<p class="mt-2 text-sm text-red-700 dark:text-red-300">{{ $message }}</p>@enderror
    </div>
</x-layouts.app>
