<x-layouts.app title="Class schedules per grade">
    <x-page-header title="Class schedules per grade" subtitle="Pick the school day each grade level follows, and change break times for one grade without making a new schedule." />

    <form method="post" action="{{ route('schedules.update') }}" class="card max-w-4xl space-y-5" x-data="{ busy: false }" x-on:submit="busy = true">
        @csrf
        @include('partials.session-templates')
        <div class="flex flex-wrap items-center gap-3">
            <button class="btn btn-primary min-h-11" :disabled="busy"><span x-text="busy ? 'Saving…' : 'Save schedules'">Save schedules</span></button>
            <a href="{{ route('crud.index', 'session-templates') }}" class="btn min-h-11">Edit the schedules themselves</a>
        </div>
    </form>
</x-layouts.app>
