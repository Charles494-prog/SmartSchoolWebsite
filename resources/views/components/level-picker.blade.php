@props(['name' => 'levels', 'selected' => null, 'label' => 'Grade levels', 'help' => null])
{{-- Tick several grade levels at once, with Select all / Clear and one-click groups (Elementary, High school, College…). --}}
@php
    $levels = \App\Models\GradeLevel::orderBy('sort_order')->get(['id', 'name', 'department']);
    $sel = collect($selected ?? $levels->pluck('id'))->map(fn ($v) => (string) $v)->values();
    $groups = $levels->groupBy('department')->map(fn ($g) => $g->pluck('id')->map(fn ($v) => (string) $v)->values());
    $deptNames = \App\Models\GradeLevel::DEPARTMENTS;
@endphp
<div x-data="{ picked: @js($sel), all: @js($levels->pluck('id')->map(fn ($v) => (string) $v)->values()),
        toggleGroup(ids) { const on = ids.every(i => this.picked.includes(i)); this.picked = on ? this.picked.filter(i => !ids.includes(i)) : [...new Set([...this.picked, ...ids])] } }" {{ $attributes->merge(['class' => 'space-y-2']) }}>
    <div class="flex flex-wrap items-center justify-between gap-2">
        <span class="label mb-0">{{ $label }}</span>
        <span class="flex flex-wrap gap-1.5 text-sm">
            <button type="button" class="btn btn-sm" x-on:click="picked = [...all]">Select all</button>
            <button type="button" class="btn btn-sm" x-on:click="picked = []">Clear</button>
        </span>
    </div>
    @if($groups->count() > 1)
        <div class="flex flex-wrap gap-1.5">
            @foreach($groups as $dept => $ids)
                <button type="button" class="inline-flex h-9 items-center rounded-full px-3 text-xs font-semibold" x-on:click="toggleGroup(@js($ids))"
                        :class="@js($ids).every(i => picked.includes(i)) ? 'bg-brand-600 text-white' : 'bg-slate-100 text-slate-700 hover:bg-slate-200 dark:bg-white/5 dark:text-slate-200'">{{ $deptNames[$dept] ?? 'Other' }}</button>
            @endforeach
        </div>
    @endif
    <div class="flex flex-wrap gap-2">
        @foreach($levels as $gl)
            <label class="flex min-h-11 cursor-pointer items-center gap-1.5 rounded-lg border px-2.5 text-sm" :class="picked.includes('{{ $gl->id }}') ? 'border-brand-600 bg-brand-50/60 dark:bg-brand-500/10' : 'border-slate-200 dark:border-white/10'">
                <input type="checkbox" name="{{ $name }}[]" value="{{ $gl->id }}" x-model="picked" class="h-4 w-4 rounded"> {{ $gl->name }}
            </label>
        @endforeach
    </div>
    <p class="text-xs text-slate-500"><span x-text="picked.length === all.length ? 'All grade levels' : picked.length + ' of ' + all.length + ' selected'"></span>@if($help) · {{ $help }}@endif</p>
</div>
