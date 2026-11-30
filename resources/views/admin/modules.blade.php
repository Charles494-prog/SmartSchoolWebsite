<x-layouts.app title="Modules">
    <x-page-header title="Modules" subtitle="Turn on only what your school uses." />

    <form method="post" action="{{ route('modules.update') }}" class="card max-w-3xl space-y-4" x-data="{ busy: false }" x-on:submit="busy = true">
        @csrf
        @include('setup.partials.modules')
        <div class="flex flex-wrap items-center gap-3">
            <button class="btn btn-primary min-h-11" :disabled="busy"><span x-text="busy ? 'Saving…' : 'Save modules'">Save modules</span></button>
            <button name="recommended" value="1" class="btn min-h-11" :disabled="busy">Use the recommended set</button>
        </div>
    </form>
</x-layouts.app>
