<x-layouts.app title="Assign substitutes">
    <x-page-header :title="$absence->teacher->name.' – absent'" :subtitle="$absence->date->format('D, M j, Y').($absence->reason ? ' · '.$absence->reason : '')" :back="route('substitutions.index', ['date' => $absence->date->toDateString()])" backLabel="All absences">
        <form method="post" action="{{ route('substitutions.destroy', $absence) }}" x-data x-on:submit="if (!confirm('Remove this absence and all its substitutes?')) $event.preventDefault()">
            @csrf @method('DELETE')
            <button class="btn min-h-11"><x-icon name="trash" class="h-4 w-4" /> Remove absence</button>
        </form>
    </x-page-header>

    @error('substitute_id')<x-alert type="error">{{ $message }}</x-alert>@enderror
    @error('slot')<x-alert type="error">{{ $message }}</x-alert>@enderror

    <div class="grid gap-4">
        @forelse($slots as $slot)
            @php($cur = $assigned->get($slot->id))
            @php($list = $candidates->get($slot->id))
            <section class="card" aria-labelledby="slot-{{ $slot->id }}">
                <div class="flex flex-wrap items-start gap-3">
                    <div class="min-w-0 flex-1">
                        <h2 id="slot-{{ $slot->id }}" class="h2">{{ ampm($slot->starts_at) }}–{{ ampm($slot->ends_at) }} · {{ $slot->classSubject->subject->name }}</h2>
                        <p class="text-sm text-slate-500">{{ $slot->classSubject->section->label() }}{{ $slot->room ? ' · '.$slot->room : '' }}</p>
                    </div>
                    @if($cur)
                        <div class="flex items-center gap-2">
                            <span class="badge bg-green-100 text-green-800">Covered by {{ $cur->substitute->name }}</span>
                            <form method="post" action="{{ route('substitutions.unassign', $cur) }}" x-data x-on:submit="if (!confirm(@js('Remove '.$cur->substitute->name.' as substitute?'))) $event.preventDefault()">
                                @csrf @method('DELETE')
                                <button class="btn btn-sm min-h-11">Remove</button>
                            </form>
                        </div>
                    @endif
                </div>
                @if($list->isEmpty())
                    <p class="mt-3 text-sm text-slate-500">No teacher is free at this time.</p>
                @else
                    <form method="post" action="{{ route('substitutions.assign', [$absence, $slot]) }}" class="mt-3 flex flex-wrap items-end gap-3">
                        @csrf
                        <div class="min-w-0 flex-1">
                            <label class="label" for="sub-{{ $slot->id }}">{{ $cur ? 'Change substitute' : 'Substitute' }}</label>
                            <select id="sub-{{ $slot->id }}" name="substitute_id" class="input min-h-11" required>
                                @foreach($list as $c)
                                    <option value="{{ $c['user']->id }}" @selected($cur?->substitute_id === $c['user']->id)>{{ $c['user']->name }} – {{ $c['why'] }}{{ $c['qualified'] ? ' (suggested)' : '' }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="min-w-0 flex-1">
                            <label class="label" for="note-{{ $slot->id }}">Note for the substitute (optional)</label>
                            <input id="note-{{ $slot->id }}" name="note" maxlength="200" class="input min-h-11" value="{{ $cur?->note }}" placeholder="Lesson plan is on the desk">
                        </div>
                        <button class="btn btn-primary min-h-11">{{ $cur ? 'Change' : 'Assign' }}</button>
                    </form>
                @endif
            </section>
        @empty
            <div class="card"><x-empty icon="clock" title="No classes that day" text="This teacher has no scheduled classes on {{ $absence->date->format('l') }}s." /></div>
        @endforelse
    </div>
</x-layouts.app>
