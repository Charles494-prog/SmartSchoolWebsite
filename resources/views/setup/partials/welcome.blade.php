{{-- Welcome: one calm first page. No rail, no part list; the parts start at part 1. --}}
@php
    $greet = __('wizard.greeting.0');
    $first = explode(' ', trim(auth()->user()->name))[0];
    $resumeHere = $resume && $doneCount > 0 && $doneCount < $N;
@endphp
<div class="relative flex min-h-0 flex-1 flex-col overflow-y-auto" data-testid="wizard-welcome"
     x-data="{ presetOpen: @js($errors->has('preset')), file: '', busy: false, over: false }">
    <a href="{{ route('dashboard') }}" class="absolute top-3 right-3 flex h-11 w-11 items-center justify-center rounded-lg text-slate-500 hover:bg-slate-100 hover:text-slate-800 dark:hover:bg-white/10" aria-label="{{ __('wizard.close') }}"><x-icon name="x" /></a>

    <div class="m-auto w-full max-w-xl px-5 py-16 text-center sm:px-8">
        <div x-data="typewriter(@js([$greet]), 'wizard:welcome')" x-on:click="finish()" data-testid="wizard-typewriter">
            <h1 id="wizard-q" class="sr-only">{{ $greet }}</h1>
            <p aria-hidden="true" class="grid font-hand text-3xl leading-snug text-brand-700 sm:text-4xl dark:text-brand-100">
                <span class="invisible col-start-1 row-start-1">{{ $greet }}</span>
                <span class="col-start-1 row-start-1" x-text="shown[0]"></span>
            </p>
        </div>

        <p class="mt-8 text-xl font-semibold text-slate-900 dark:text-white">{{ __('wizard.welcome_hi', ['name' => $first]) }}</p>
        <p class="mt-2 text-[15px] leading-relaxed text-slate-700 dark:text-slate-300">{{ __('wizard.why') }}</p>
        <p class="mt-1 text-sm text-slate-500 dark:text-slate-400" data-testid="wizard-part-count">{{ __('wizard.welcome_time', ['n' => $N, 'm' => $minutes]) }}</p>

        <div class="mt-10 flex flex-col-reverse items-stretch justify-center gap-3 sm:flex-row sm:items-center">
            <a href="{{ route('dashboard') }}" class="btn min-h-11 justify-center">{{ __('wizard.later') }}</a>
            @if($resumeHere)
                <a href="{{ route('setup.wizard', $resume) }}" class="btn btn-primary min-h-11 justify-center">{{ __('wizard.continue_from', ['n' => array_search($resume, $parts, true) + 1]) }}</a>
            @else
                <a href="{{ $skip }}" class="btn btn-primary min-h-11 justify-center">{{ __('wizard.lets_start') }}</a>
            @endif
        </div>

        <button type="button" class="mt-6 inline-flex min-h-11 items-center text-sm text-slate-600 underline underline-offset-4 hover:text-slate-900 dark:text-slate-400 dark:hover:text-white"
                x-on:click="presetOpen = !presetOpen" :aria-expanded="presetOpen" aria-controls="preset-panel">{{ __('wizard.preset_link') }}</button>

        <div id="preset-panel" x-show="presetOpen" x-cloak class="mx-auto mt-2 max-w-sm rounded-lg border border-dashed border-slate-300 p-4 dark:border-white/15"
             x-on:dragover.prevent="over = true" x-on:dragleave="over = false"
             x-on:drop.prevent="over = false; if ($event.dataTransfer.files.length) { $refs.preset.files = $event.dataTransfer.files; file = $event.dataTransfer.files[0].name }"
             :class="over && 'border-brand-500 bg-brand-50 dark:bg-brand-500/10'" data-testid="preset-drop">
            @error('preset')<p class="mb-2 rounded-md bg-rose-50 px-3 py-2 text-sm text-rose-800 dark:bg-rose-500/10 dark:text-rose-200" role="alert">{{ $message }}</p>@enderror
            <form method="post" action="{{ route('setup.preset.preview') }}" enctype="multipart/form-data" class="flex flex-wrap items-center justify-center gap-2" x-on:submit="busy = true">
                @csrf
                <label class="btn min-h-11 cursor-pointer"><x-icon name="file" class="h-4 w-4" /> <span x-text="file || @js(__('wizard.preset_choose'))">{{ __('wizard.preset_choose') }}</span>
                    <input type="file" name="preset" x-ref="preset" accept="application/json,.json" class="sr-only" required x-on:change="file = $event.target.files[0]?.name ?? ''">
                </label>
                <button class="btn btn-primary min-h-11" x-show="file" x-cloak x-bind:disabled="busy"><span x-text="busy ? @js(__('wizard.checking')) : @js(__('wizard.preset_preview'))">{{ __('wizard.preset_preview') }}</span></button>
            </form>
        </div>
    </div>
</div>
