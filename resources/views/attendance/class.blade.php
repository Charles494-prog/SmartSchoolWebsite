<x-layouts.app :title="'Attendance · '.$class->subject->name">
    <a href="{{ \App\Support\School::allows('classwork') ? route('assignments.class', $class) : route('gradebook.show', $class) }}" class="link"><x-icon name="arrow-left" class="mr-1 inline h-4 w-4" />{{ $class->subject->name }}</a>
    <div class="mt-2 mb-6">
        <h1 class="h1">Take attendance</h1>
        <p class="muted">{{ $class->subject->name }} · {{ $class->section->label() }} · {{ now()->format('l, M j, Y') }}</p>
    </div>

    <x-outbox />

    @if(! $session)
        <form method="post" action="{{ route('class-attendance.start', $class) }}" class="card max-w-2xl" x-data="{ mode: 'manual', busy: false }" x-on:submit="busy = true">@csrf
            <h2 class="h2">Start this class's attendance</h2>
            <p class="muted mt-1">Students who arrive within the grace period after you start are marked present, not late.</p>
            <div class="mt-4 grid gap-4 sm:grid-cols-2">
                <label class="block"><span class="label">Grace period (minutes)</span><input type="number" name="grace_minutes" min="0" max="60" value="{{ old('grace_minutes', $grace) }}" class="input min-h-11"></label>
                <fieldset><legend class="label">How</legend>
                    <div class="grid grid-cols-2 gap-2">
                        @foreach(['manual' => 'Checklist', 'qr' => 'QR scanning'] as $v => $l)
                            <label class="flex min-h-11 cursor-pointer items-center gap-2 rounded-md border px-3" :class="mode === '{{ $v }}' ? 'border-brand-600 ring-1 ring-brand-600' : 'border-slate-200 dark:border-white/10'"><input type="radio" name="mode" value="{{ $v }}" x-model="mode"> {{ $l }}</label>
                        @endforeach
                    </div>
                </fieldset>
            </div>
            <button class="btn btn-primary mt-5 min-h-11" :disabled="busy">Start now</button>
        </form>
    @else
        <form method="post" action="{{ route('class-attendance.save', $class) }}" class="card p-0" data-offline-queue="Class attendance" x-data="{ busy: false }" x-on:submit="busy = true">@csrf
            <input type="hidden" name="taken_on" value="{{ today()->toDateString() }}">
            <div class="flex flex-wrap items-center gap-3 border-b border-slate-200 px-6 py-4 dark:border-white/10">
                <p class="flex-1 text-sm">Started {{ ampm($session->started_at->format('H:i')) }} · late after <b>{{ ampm($session->lateAfter()->format('H:i')) }}</b> ({{ $session->grace_minutes }} min grace)</p>
                <a href="{{ route('attendance.scan', ['class' => $class->id]) }}" class="btn min-h-11"><x-icon name="qr" class="h-4 w-4" /> Open QR scanner</a>
            </div>
            <table class="table">
                <thead><tr><th>Student</th>@foreach($statuses as $l)<th class="text-center">{{ $l }}</th>@endforeach</tr></thead>
                <tbody>
                    @forelse($students as $st)
                        @php $cur = old('status.'.$st->id, $records[$st->id]->status ?? null); @endphp
                        <tr>
                            <td><span class="font-medium">{{ $st->full_name }}</span>@if(($records[$st->id]->method ?? null) === 'qr')<span class="ml-2 text-xs text-slate-500">scanned {{ ampm(substr($records[$st->id]->time_in, 0, 5)) }}</span>@endif</td>
                            @foreach($statuses as $v => $l)
                                <td class="text-center"><label class="inline-flex min-h-11 min-w-11 cursor-pointer items-center justify-center"><span class="sr-only">{{ $l }}: {{ $st->full_name }}</span><input type="radio" name="status[{{ $st->id }}]" value="{{ $v }}" @checked($cur === $v) class="h-5 w-5"></label></td>
                            @endforeach
                        </tr>
                    @empty
                        <tr><td colspan="5"><x-empty icon="users" title="No students in this section yet" text="Students appear here once they are enrolled in {{ $class->section->label() }}." /></td></tr>
                    @endforelse
                </tbody>
            </table>
            <div class="flex flex-wrap items-center gap-4 border-t border-slate-200 px-6 py-4 dark:border-white/10">
                <x-field name="blank_absent" type="checkbox" label="Mark students left blank as absent" />
                <x-field name="close" type="checkbox" label="Close the session" />
                <button class="btn btn-primary ml-auto min-h-11" :disabled="busy"><span x-text="busy ? 'Saving…' : 'Save attendance'">Save attendance</span></button>
            </div>
        </form>
    @endif

    @if($recent->isNotEmpty())
        <section class="mt-8 max-w-2xl">
            <h2 class="h2 mb-2">Recent sessions</h2>
            <ul class="divide-y divide-slate-200 rounded-lg border border-slate-200 bg-white text-sm dark:divide-white/10 dark:border-white/10">
                @foreach($recent as $r)
                    <li class="flex items-center gap-3 px-4 py-3"><span class="flex-1">{{ $r->date->format('M j, Y') }} · {{ ampm($r->started_at->format('H:i')) }} · {{ $r->mode === 'qr' ? 'QR' : 'Checklist' }}</span><span class="text-slate-600">{{ $r->absent_count }} absent · {{ $r->late_count }} late</span>@if($r->isOpen())<span class="rounded-sm bg-amber-100 px-1.5 text-xs font-semibold text-amber-900">Open</span>@endif</li>
                @endforeach
            </ul>
        </section>
    @endif
</x-layouts.app>
