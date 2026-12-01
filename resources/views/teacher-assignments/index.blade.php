<x-layouts.app title="Assign teachers">
    <x-page-header title="Assign teachers" subtitle="Choose who teaches each subject this school year. You see only the subjects the school lets you assign." />

    <form method="get" class="mb-4 flex flex-wrap items-end gap-3">
        <label class="min-w-0 flex-1"><span class="label">Subject</span><input name="q" value="{{ request('q') }}" class="input min-h-11" placeholder="Search a subject"></label>
        <label class="flex min-h-11 items-center gap-2"><input type="checkbox" name="unassigned" value="1" @checked(request('unassigned'))> No teacher yet</label>
        <button class="btn min-h-11">Filter</button>
    </form>

    <section class="card p-0" aria-label="Classes">
        <ul class="divide-y divide-slate-100 dark:divide-white/10">
            @forelse($classes as $c)
                <li class="flex flex-wrap items-center gap-3 px-6 py-3">
                    <div class="min-w-0 flex-1">
                        <div class="font-medium">{{ $c->subject->name }}</div>
                        <div class="text-xs text-slate-500">{{ $c->section->label() }} · {{ $c->teacher?->name ?? 'No teacher yet' }}</div>
                    </div>
                    <form method="post" action="{{ route('classes.update', $c) }}" class="flex flex-wrap items-center gap-2">
                        @csrf @method('put')
                        <label class="sr-only" for="t{{ $c->id }}">Teacher for {{ $c->subject->name }}, {{ $c->section->label() }}</label>
                        <select id="t{{ $c->id }}" name="teacher_id" class="input min-h-11">
                            <option value="">No teacher</option>
                            @foreach($teachers as $id => $name)<option value="{{ $id }}" @selected($c->teacher_id === $id)>{{ $name }}</option>@endforeach
                        </select>
                        <button class="btn btn-primary min-h-11">Save</button>
                    </form>
                </li>
            @empty
                <li class="px-6"><x-empty icon="users" title="No subjects to assign" text="Under the current policy you have no subjects to assign teachers to this school year." /></li>
            @endforelse
        </ul>
        <div class="px-6 pb-4">{{ $classes->links() }}</div>
    </section>
</x-layouts.app>
