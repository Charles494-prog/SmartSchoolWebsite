@php
    $u = auth()->user();
    $nonce = \Illuminate\Support\Facades\Vite::cspNonce();
    $cfg = [
        'url' => route('guide.checklist'), 'token' => csrf_token(), 'done' => $done, 'total' => count($guides),
        'saved' => __('guides.checklist_saved'), 'error' => __('guides.checklist_error'),
    ];
    $byRole = collect($guides)->groupBy('role');
@endphp
<x-layouts.app :title="__('guides.title')">
    <style nonce="{{ $nonce }}">
        .guide-spot { position: relative; z-index: 60; box-shadow: 0 0 0 3px var(--color-brand-500, #0d9488), 0 0 0 9999px rgb(15 23 42 / .35); border-radius: .5rem; }
    </style>
    <div x-data="guidePage(@js($cfg))" x-on:keydown.escape.window="close()">
        <x-page-header :title="__('guides.title')" :subtitle="__('guides.subtitle')" />

        {{-- Spotlight bar: tells the person what is highlighted and how to close it. --}}
        <div x-show="spot || spotMissing" x-cloak role="status" aria-live="polite"
             class="fixed inset-x-4 bottom-20 z-[70] mx-auto flex max-w-md items-center gap-3 rounded-2xl bg-slate-900 px-4 py-3 text-sm text-white shadow-lg lg:bottom-6">
            <x-icon name="sparkles" class="h-5 w-5 shrink-0" />
            <span class="flex-1" x-text="spotMissing ? @js(__('guides.show_missing')) : @js(__('guides.show_hint'))"></span>
            <button type="button" class="min-h-11 rounded-lg px-3 font-semibold ring-1 ring-white/40 hover:bg-white/10" x-on:click="close()">{{ __('guides.close') }}</button>
        </div>

        <div class="grid gap-6 lg:grid-cols-[14rem_1fr]">
            {{-- Left in-page nav (top row on phones) --}}
            <nav aria-label="{{ __('guides.on_this_page') }}" class="lg:sticky lg:top-24 lg:self-start">
                <h2 class="mb-2 text-xs font-semibold text-slate-500">{{ __('guides.on_this_page') }}</h2>
                <ul class="flex gap-2 overflow-x-auto pb-2 lg:flex-col lg:gap-0.5 lg:overflow-visible">
                    <li><a href="#start" class="flex min-h-11 items-center whitespace-nowrap rounded-md px-3 text-sm hover:bg-slate-100 dark:hover:bg-white/5">{{ __('guides.start_here') }}</a></li>
                    @if($guides)<li><a href="#checklist" class="flex min-h-11 items-center whitespace-nowrap rounded-md px-3 text-sm hover:bg-slate-100 dark:hover:bg-white/5">{{ __('guides.checklist') }}</a></li>@endif
                    @if($map)<li><a href="#school-flow" class="flex min-h-11 items-center whitespace-nowrap rounded-md px-3 text-sm hover:bg-slate-100 dark:hover:bg-white/5">{{ __('guides.school_flow') }}</a></li>@endif
                    @foreach($byRole as $role => $items)
                        <li><a href="#role-{{ $role }}" class="flex min-h-11 items-center whitespace-nowrap rounded-md px-3 text-sm hover:bg-slate-100 dark:hover:bg-white/5">{{ __('guides.roles.'.$role) }}</a></li>
                    @endforeach
                    @if($menu)<li><a href="#your-menu" class="flex min-h-11 items-center whitespace-nowrap rounded-md px-3 text-sm hover:bg-slate-100 dark:hover:bg-white/5">{{ __('guides.your_menu') }}</a></li>@endif
                    @if($previewRoles)<li><a href="#see-as" class="flex min-h-11 items-center whitespace-nowrap rounded-md px-3 text-sm hover:bg-slate-100 dark:hover:bg-white/5">{{ __('guides.see_as') }}</a></li>@endif
                </ul>
            </nav>

            <div class="min-w-0 space-y-8">
                {{-- Start here --}}
                <section id="start" class="card scroll-mt-24" data-guide-start>
                    <h2 class="h2 flex items-center gap-2"><x-icon name="sparkles" class="h-5 w-5 text-brand-600" /> {{ __('guides.start_here') }}</h2>
                    <p class="mt-2 text-sm text-slate-600 dark:text-slate-300">{{ __('guides.start_here_text', ['role' => $u->roleLabel()]) }}</p>
                    @if($guides)
                        <a href="#guide-{{ Str::slug($guides[0]['key']) }}" class="btn btn-primary mt-4 min-h-11">{{ __('guides.start_first') }}</a>
                    @endif
                </section>

                {{-- First-week checklist --}}
                @if($guides)
                    <section id="checklist" class="card scroll-mt-24" data-checklist>
                        <div class="flex flex-wrap items-baseline justify-between gap-2">
                            <h2 class="h2">{{ __('guides.checklist') }}</h2>
                            <span class="text-sm text-slate-500" x-text="@js(__('guides.checklist_done', ['done' => '__D__', 'total' => count($guides)])).replace('__D__', done.length)"></span>
                        </div>
                        <p class="mt-1 text-sm text-slate-600 dark:text-slate-300">{{ __('guides.checklist_text') }}</p>
                        <ul class="mt-3 space-y-1">
                            @foreach($guides as $g)
                                <li>
                                    <label class="flex min-h-11 cursor-pointer items-center gap-3 rounded-md px-2 hover:bg-slate-50 dark:hover:bg-white/5">
                                        <input type="checkbox" class="h-5 w-5 rounded" value="{{ $g['key'] }}" @checked(in_array($g['key'], $done, true))
                                               :checked="isDone(@js($g['key']))" :disabled="busy === @js($g['key'])" x-on:change="toggle(@js($g['key']))">
                                        <span class="text-sm" :class="isDone(@js($g['key'])) && 'text-slate-500 line-through'">{{ $g['title'] }}</span>
                                    </label>
                                </li>
                            @endforeach
                        </ul>
                        <p class="mt-2 text-sm text-slate-600 dark:text-slate-300" role="status" aria-live="polite" x-text="status"></p>
                    </section>
                @endif

                {{-- Admin: school map --}}
                @if($map)
                    <section id="school-flow" class="scroll-mt-24" data-school-map>
                        <h2 class="h2">{{ __('guides.school_flow') }}</h2>
                        <p class="mt-1 mb-4 text-sm text-slate-600 dark:text-slate-300">{{ __('guides.school_flow_text') }}</p>
                        <div class="space-y-4">
                            @foreach($map as $lane)
                                <div class="card">
                                    <div class="mb-3 flex flex-wrap items-center gap-2">
                                        <h3 class="font-semibold">{{ __('guides.map.lanes.'.$lane['key']) }}</h3>
                                        <span class="badge bg-slate-100 text-slate-600 dark:bg-white/10 dark:text-slate-300">{{ \App\Support\Role::label($lane['who']) }}</span>
                                    </div>
                                    <ol class="grid gap-2 sm:grid-cols-2 xl:grid-cols-3">
                                        @foreach($lane['steps'] as $n => [$step, $count, $url, $blocker])
                                            <li>
                                                <a href="{{ $url ?? '#' }}" class="flex min-h-11 flex-col gap-1 rounded-xl p-3 ring-1 ring-slate-200 hover:bg-slate-50 dark:ring-white/10 dark:hover:bg-white/5">
                                                    <span class="flex items-center gap-2 text-sm font-semibold"><span class="flex h-6 w-6 shrink-0 items-center justify-center rounded-full bg-slate-100 text-xs dark:bg-white/10">{{ $n + 1 }}</span>{{ __('guides.map.steps.'.$step) }}</span>
                                                    @if($count !== null)<span class="text-sm text-slate-600 dark:text-slate-300"><b>{{ number_format($count) }}</b> {{ __('guides.map.counts.'.$step) }}</span>@endif
                                                    @if($blocker)<span class="flex items-center gap-1 text-sm font-medium text-rose-700 dark:text-rose-300" data-blocker><x-icon name="alert" class="h-4 w-4 shrink-0" /> {{ $blocker }}</span>@endif
                                                </a>
                                            </li>
                                        @endforeach
                                    </ol>
                                </div>
                            @endforeach
                        </div>
                    </section>
                @endif

                {{-- Guides --}}
                @if($guides)
                    <section aria-labelledby="guides-h">
                        <div class="mb-4 flex flex-wrap items-end justify-between gap-3">
                            <h2 id="guides-h" class="h2">{{ __('guides.guides') }}</h2>
                            <label class="w-full sm:w-80">
                                <span class="sr-only">{{ __('guides.search') }}</span>
                                <span class="relative block">
                                    <x-icon name="search" class="pointer-events-none absolute top-1/2 left-3 h-4 w-4 -translate-y-1/2 text-slate-400" />
                                    <input type="search" x-model="q" class="input min-h-11 w-full pl-9" placeholder="{{ __('guides.search_placeholder') }}" aria-label="{{ __('guides.search') }}">
                                </span>
                            </label>
                        </div>
                        <div x-show="q && visibleCount() === 0" x-cloak class="card text-sm">
                            {{ __('guides.no_match') }}
                            <button type="button" class="btn btn-sm ml-2 min-h-11" x-on:click="q = ''">{{ __('guides.clear') }}</button>
                        </div>
                        @foreach($byRole as $role => $items)
                            <div id="role-{{ $role }}" class="scroll-mt-24 space-y-4 pb-6">
                                @if($byRole->count() > 1)<h3 class="text-sm font-semibold text-slate-500">{{ __('guides.roles.'.$role) }}</h3>@endif
                                @foreach($items as $g)
                                    <article id="guide-{{ Str::slug($g['key']) }}" class="card scroll-mt-24" data-guide="{{ $g['key'] }}"
                                             data-search="{{ $g['title'].' '.$g['why'].' '.$g['where'].' '.implode(' ', $g['steps']) }}" x-show="matches($el)">
                                        <div class="flex items-start gap-3">
                                            <x-icon :name="$g['icon']" class="mt-0.5 h-5 w-5 shrink-0 text-brand-600" />
                                            <div class="min-w-0 flex-1">
                                                <h4 class="font-semibold">{{ $g['title'] }}</h4>
                                                <p class="mt-1 text-sm text-slate-600 dark:text-slate-300">{{ $g['why'] }}</p>
                                            </div>
                                        </div>
                                        <p class="mt-3 text-sm"><span class="font-medium">{{ __('guides.where') }}:</span> <span class="text-slate-600 dark:text-slate-300">{{ $g['where'] }}</span></p>
                                        <ol class="mt-3 list-decimal space-y-1 pl-5 text-sm">
                                            @foreach($g['steps'] as $s)<li>{{ $s }}</li>@endforeach
                                        </ol>
                                        <div class="mt-4 flex flex-wrap gap-2">
                                            <a href="{{ $g['url'] }}" class="btn btn-primary min-h-11">{{ __('guides.open') }} <x-icon name="chevron" class="h-4 w-4" /></a>
                                            <button type="button" class="btn min-h-11" x-on:click="show(@js($g['nav']))">{{ __('guides.show') }}</button>
                                        </div>
                                    </article>
                                @endforeach
                            </div>
                        @endforeach
                    </section>
                @endif

                {{-- Fallback: roles with no guide get their menu --}}
                @if($menu)
                    <section id="your-menu" class="scroll-mt-24" data-your-menu>
                        <h2 class="h2">{{ __('guides.your_menu') }}</h2>
                        <p class="mt-1 mb-4 text-sm text-slate-600 dark:text-slate-300">{{ __('guides.your_menu_text') }}</p>
                        <div class="space-y-4">
                            @foreach($menu as $group => $items)
                                <div class="card">
                                    <h3 class="mb-2 font-semibold">{{ $group }}</h3>
                                    <ul class="divide-y divide-slate-100 dark:divide-white/10">
                                        @foreach($items as $i)
                                            <li class="flex flex-wrap items-center gap-3 py-2">
                                                <x-icon :name="$i['icon']" class="h-5 w-5 shrink-0 text-slate-400" />
                                                <div class="min-w-0 flex-1"><a href="{{ $i['url'] }}" class="font-medium hover:underline">{{ $i['label'] }}</a><p class="text-sm text-slate-600 dark:text-slate-300">{{ $i['desc'] }}</p></div>
                                                <button type="button" class="btn btn-sm min-h-11" x-on:click="show(@js($i['key']))">{{ __('guides.show') }}</button>
                                            </li>
                                        @endforeach
                                    </ul>
                                </div>
                            @endforeach
                        </div>
                    </section>
                @endif

                {{-- Admin: See it as (read-only preview, no impersonation) --}}
                @if($previewRoles)
                    <section id="see-as" class="card scroll-mt-24" data-see-as>
                        <h2 class="h2">{{ __('guides.see_as') }}</h2>
                        <p class="mt-1 text-sm text-slate-600 dark:text-slate-300">{{ __('guides.see_as_text') }}</p>
                        <form method="get" action="{{ route('guide') }}#see-as" class="mt-3 flex flex-wrap gap-2">
                            <label class="sr-only" for="see-as-role">{{ __('guides.see_as_pick') }}</label>
                            <select id="see-as-role" name="as" class="input min-h-11 flex-1 sm:flex-none" x-on:change="$el.form.submit()">
                                <option value="">{{ __('guides.see_as_pick') }}</option>
                                @foreach($previewRoles as $role => $label)<option value="{{ $role }}" @selected($preview === $role)>{{ $label }}</option>@endforeach
                            </select>
                            <button class="btn min-h-11">{{ __('guides.see_as') }}</button>
                        </form>
                        @if($preview)
                            <h3 class="mt-5 mb-2 text-sm font-semibold">{{ __('guides.preview_of', ['role' => \App\Support\Role::label($preview)]) }}</h3>
                            @if($previewGuides)
                                <ul class="space-y-2" data-preview>
                                    @foreach($previewGuides as $g)
                                        <li class="rounded-xl p-3 ring-1 ring-slate-200 dark:ring-white/10">
                                            <p class="font-medium">{{ $g['title'] }}</p>
                                            <p class="text-sm text-slate-600 dark:text-slate-300">{{ __('guides.where') }}: {{ $g['where'] }}</p>
                                        </li>
                                    @endforeach
                                </ul>
                            @else
                                <p class="text-sm text-slate-600">{{ __('guides.see_as_none') }}</p>
                            @endif
                        @endif
                    </section>
                @endif
            </div>
        </div>
    </div>
</x-layouts.app>
