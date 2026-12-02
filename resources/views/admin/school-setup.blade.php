<x-layouts.app :title="__('setup.school_setup_title')">
    <x-page-header :title="__('setup.school_setup_title')" :subtitle="__('setup.school_setup_subtitle')" />

    <div class="grid max-w-5xl gap-6 lg:grid-cols-[14rem_1fr]">
        <nav aria-label="Setup sections" class="-mx-4 overflow-x-auto px-4 lg:mx-0 lg:px-0">
            <ul class="flex gap-1 lg:flex-col">
                @foreach(\App\Services\SetupSections::SECTIONS as $k => $_s)
                    <li><a href="{{ route('school-setup.edit', $k) }}" @if($k === $section) aria-current="page" @endif
                           class="flex min-h-11 items-center rounded-lg px-3 text-sm whitespace-nowrap {{ $k === $section ? 'bg-slate-100 font-semibold text-slate-900 dark:bg-white/10' : 'text-slate-600 hover:bg-slate-50 dark:hover:bg-white/5' }}">{{ __('setup.sections.'.$k.'.title') }}</a></li>
                @endforeach
            </ul>
            @if(auth()->user()->isAdmin())
                <form method="post" action="{{ route('setup.rerun') }}" class="mt-4 hidden rounded-xl border border-slate-200 p-3 lg:block dark:border-white/10" data-testid="rerun-wizard">
                    @csrf
                    <p class="text-sm font-semibold text-slate-900">{{ __('settings.rerun_title') }}</p>
                    <p class="mt-1 text-xs text-slate-600">{{ __('settings.rerun_help') }}</p>
                    <button class="btn mt-2 min-h-11 w-full">{{ __('settings.rerun') }}</button>
                </form>
            @endif
        </nav>

        <form method="post" action="{{ route('school-setup.update', $section) }}" enctype="multipart/form-data" class="card min-w-0 space-y-5" x-data="{ busy: false }" x-on:submit="busy = true">
            @csrf
            <div>
                <h2 class="text-base font-semibold text-slate-900">{{ __('setup.sections.'.$section.'.title') }}</h2>
                <p class="text-sm text-slate-600">{{ __('setup.sections.'.$section.'.desc') }}</p>
            </div>
            @if($errors->any())<div class="rounded-lg border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-rose-800" role="alert">{{ $errors->first() }}</div>@endif
            @include('setup.partials.'.$section, $sectionData)
            <div class="flex flex-wrap gap-3 border-t border-slate-100 pt-4 dark:border-white/10">
                <button class="btn btn-primary min-h-11" :disabled="busy"><span x-text="busy ? 'Saving…' : 'Save'">Save</span></button>
                @if($section === 'modules')<button name="recommended" value="1" class="btn min-h-11" :disabled="busy">Use the recommended set</button>@endif
            </div>
        </form>
        @if(auth()->user()->isAdmin())
            <form method="post" action="{{ route('setup.rerun') }}" class="card lg:hidden">
                @csrf
                <p class="text-sm font-semibold text-slate-900">{{ __('settings.rerun_title') }}</p>
                <p class="mt-1 text-sm text-slate-600">{{ __('settings.rerun_help') }}</p>
                <button class="btn mt-2 min-h-11">{{ __('settings.rerun') }}</button>
            </form>
        @endif
    </div>
</x-layouts.app>
