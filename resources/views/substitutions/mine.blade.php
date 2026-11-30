<x-layouts.app title="My substitute classes">
    <x-page-header title="My substitute classes" subtitle="Classes you cover for an absent teacher. On the day, open the class to take its attendance." />

    <section class="card p-0" aria-label="Substitute classes">
        <ul class="divide-y divide-slate-100 dark:divide-white/10">
            @forelse($subs as $s)
                <li class="flex flex-wrap items-center gap-3 px-6 py-3">
                    <div class="min-w-0 flex-1">
                        <div class="font-medium">{{ $s->date->format('M j, Y') }} · {{ ampm($s->slot->starts_at) }}–{{ ampm($s->slot->ends_at) }} · {{ $s->classSubject->subject->name }}</div>
                        <div class="text-xs text-slate-500">{{ $s->classSubject->section->label() }}{{ $s->slot->room ? ' · '.$s->slot->room : '' }} · for {{ $s->absence->teacher->name }}{{ $s->note ? ' · '.$s->note : '' }}</div>
                    </div>
                    @if($s->date->isToday())
                        <a href="{{ route('class-attendance.show', $s->class_subject_id) }}" class="btn btn-primary btn-sm min-h-11">Take attendance</a>
                    @endif
                </li>
            @empty
                <li class="px-6"><x-empty icon="repeat" title="No substitute classes" text="When you are asked to cover a class, it shows here and you get a notification." /></li>
            @endforelse
        </ul>
        <div class="px-6 pb-4">{{ $subs->links() }}</div>
    </section>
</x-layouts.app>
