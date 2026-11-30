<x-layouts.app title="Modules">
    <x-page-header title="Modules" subtitle="Turn on only what your school uses. A module that is off disappears from menus and pages. Its records are kept and come back when you turn it on again." />

    <form method="post" action="{{ route('modules.update') }}" class="card max-w-3xl p-0" x-data="{ busy: false }" x-on:submit="busy = true">
        @csrf
        <ul class="divide-y divide-slate-200 dark:divide-white/10">
            @foreach($modules as $key => [$label, $desc])
                <li>
                    <label class="flex min-h-14 cursor-pointer items-center gap-4 px-6 py-3">
                        <input type="checkbox" name="modules[]" value="{{ $key }}" @checked(in_array($key, $on, true)) class="h-5 w-5 rounded border-slate-300 text-brand-600">
                        <span class="min-w-0 flex-1"><span class="block text-sm font-semibold text-slate-900">{{ $label }}</span><span class="block text-sm text-slate-600">{{ $desc }}</span></span>
                        @if(in_array($key, \App\Support\School::MODULE_DEFAULTS[$type] ?? [], true))<span class="text-xs text-slate-500">Recommended</span>@endif
                    </label>
                </li>
            @endforeach
        </ul>
        <div class="flex flex-wrap items-center gap-3 border-t border-slate-200 px-6 py-4 dark:border-white/10">
            <button class="btn btn-primary min-h-11" :disabled="busy"><span x-text="busy ? 'Saving…' : 'Save modules'">Save modules</span></button>
            <button name="recommended" value="{{ $type }}" class="btn min-h-11" :disabled="busy">Use the recommended set</button>
        </div>
    </form>
</x-layouts.app>
