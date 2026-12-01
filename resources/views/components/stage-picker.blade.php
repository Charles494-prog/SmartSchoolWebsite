@props(['name' => 'levels', 'selected' => null, 'label' => null, 'help' => null])
{{-- Grade levels grouped by stage (Kindergarten, Elementary, Junior High, Senior High, College).
     A stage checkbox ticks the whole stage (shows "partial" when only some are ticked); expand to tick single grades.
     Posts the same {name}[] ids as x-level-picker. --}}
@php
    $levels = \App\Models\GradeLevel::orderBy('sort_order')->get(['id', 'name', 'department']);
    $sel = collect($selected ?? $levels->pluck('id'))->map(fn ($v) => (string) $v)->values();
    $stages = $levels->groupBy('department');
    $uid = 'sp-'.$name;
@endphp
<div x-data="{ picked: @js($sel), all: @js($levels->pluck('id')->map(fn ($v) => (string) $v)->values()), open: {},
        count(ids) { return ids.filter(i => this.picked.includes(i)).length },
        toggle(ids) { this.count(ids) === ids.length ? this.picked = this.picked.filter(i => !ids.includes(i)) : this.picked = [...new Set([...this.picked, ...ids])] } }"
     {{ $attributes->merge(['class' => 'space-y-2']) }}>
    <div class="flex flex-wrap items-center justify-between gap-2">
        <span class="label mb-0" id="{{ $uid }}-label">{{ $label ?? __('setup.levels') }}</span>
        <span class="flex flex-wrap gap-1.5 text-sm">
            <button type="button" class="btn btn-sm min-h-11" x-on:click="picked = [...all]">{{ __('setup.select_all') }}</button>
            <button type="button" class="btn btn-sm min-h-11" x-on:click="picked = []">{{ __('setup.clear') }}</button>
        </span>
    </div>
    <ul class="divide-y divide-slate-100 rounded-xl border border-slate-200 dark:divide-white/10 dark:border-white/10" aria-labelledby="{{ $uid }}-label">
        @foreach($stages as $dept => $group)
            @php $ids = $group->pluck('id')->map(fn ($v) => (string) $v)->values(); $key = $uid.'-'.$dept; @endphp
            <li>
                <div class="flex items-center gap-2 px-3">
                    <label class="flex min-h-11 flex-1 cursor-pointer items-center gap-2 text-sm font-medium">
                        <input type="checkbox" class="h-4 w-4 rounded" x-on:change="toggle(@js($ids))"
                               :checked="count(@js($ids)) === {{ $ids->count() }}" :indeterminate="count(@js($ids)) > 0 && count(@js($ids)) < {{ $ids->count() }}"
                               :aria-checked="count(@js($ids)) === {{ $ids->count() }} ? 'true' : (count(@js($ids)) > 0 ? 'mixed' : 'false')">
                        {{ __('setup.stage.'.$dept) }}
                    </label>
                    <span class="text-xs text-slate-500" x-text="@js(__('setup.n_of_m', ['n' => ':n', 'm' => $ids->count()])).replace(':n', count(@js($ids)))"></span>
                    <button type="button" class="btn btn-ghost h-11 w-11 p-0" x-on:click="open['{{ $dept }}'] = !open['{{ $dept }}']"
                            :aria-expanded="open['{{ $dept }}'] ? 'true' : 'false'" aria-controls="{{ $key }}" aria-label="{{ __('setup.show_grades', ['stage' => __('setup.stage.'.$dept)]) }}">
                        <x-icon name="chevron" class="h-4 w-4 transition" x-bind:style="{ transform: open['{{ $dept }}'] ? 'rotate(-90deg)' : 'rotate(90deg)' }" />
                    </button>
                </div>
                <div id="{{ $key }}" x-show="open['{{ $dept }}']" x-cloak class="flex flex-wrap gap-2 px-3 pb-3">
                    @foreach($group as $gl)
                        <label class="flex min-h-11 cursor-pointer items-center gap-1.5 rounded-lg border px-2.5 text-sm" :class="picked.includes('{{ $gl->id }}') ? 'border-brand-600 bg-brand-50/60 dark:bg-brand-500/10' : 'border-slate-200 dark:border-white/10'">
                            <input type="checkbox" name="{{ $name }}[]" value="{{ $gl->id }}" x-model="picked" class="h-4 w-4 rounded"> {{ $gl->name }}
                        </label>
                    @endforeach
                </div>
            </li>
        @endforeach
    </ul>
    @if($help)<p class="text-xs text-slate-500">{{ $help }}</p>@endif
</div>
