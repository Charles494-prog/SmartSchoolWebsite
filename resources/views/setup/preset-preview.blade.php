<x-layouts.app title="Check the preset">
    <x-page-header title="Check the preset before loading it" :subtitle="'From '.$name.'. Nothing has been saved yet.'" />

    <div class="max-w-3xl space-y-6">
        @if($changes === [])
            <x-empty icon="check-circle" title="Nothing would change" text="Your setup already matches this preset file." />
        @else
            <div class="card p-0">
                <div class="border-b border-slate-100 px-5 py-4 dark:border-white/10">
                    <h2 class="text-base font-semibold text-slate-900">{{ count($changes) }} {{ \Illuminate\Support\Str::plural('change', count($changes)) }}</h2>
                    <p class="mt-0.5 text-sm text-slate-600 dark:text-slate-400">Loading only adds and updates. Nothing you already have is deleted, and people's accounts and records are not touched.</p>
                </div>
                <ul class="divide-y divide-slate-100 dark:divide-white/5" data-testid="preset-diff">
                    @foreach($changes as $c)
                        <li class="grid gap-1 px-5 py-3 text-sm sm:grid-cols-[10rem_1fr]">
                            <span class="text-slate-500 dark:text-slate-400">{{ $c['area'] }}</span>
                            <span class="min-w-0 break-words">
                                <span class="font-medium text-slate-900">{{ $c['label'] }}</span>
                                @if($c['from'] !== null)
                                    <span class="block text-slate-600 dark:text-slate-400"><span class="sr-only">from </span><del class="decoration-slate-400">{{ $c['from'] }}</del> <x-icon name="chevron" class="inline h-3.5 w-3.5" /><span class="sr-only"> to </span> {{ $c['to'] }}</span>
                                @else
                                    <span class="block text-slate-600 dark:text-slate-400">{{ $c['to'] }}</span>
                                @endif
                            </span>
                        </li>
                    @endforeach
                </ul>
            </div>
        @endif

        <div class="flex flex-wrap items-center justify-end gap-2" x-data="{ busy: false }">
            <form method="post" action="{{ route('setup.preset.cancel') }}">@csrf<button class="btn">Cancel</button></form>
            <form method="post" action="{{ route('setup.preset.apply') }}" x-on:submit="busy = true">
                @csrf
                <input type="hidden" name="token" value="{{ $token }}">
                <button class="btn btn-primary" x-bind:disabled="busy"><span x-text="busy ? 'Loading…' : 'Load this preset'">Load this preset</span></button>
            </form>
        </div>
    </div>
</x-layouts.app>
