{{-- Section 1.7: role tree with presets, department editor (partials/departments-editor), policies. Needs $departments, $people. --}}
@php
    $preset = \App\Support\Hierarchy::preset();
    $titles = \App\Support\Hierarchy::levels();
    $presets = collect(\App\Support\Hierarchy::PRESETS)->map(fn ($p) => $p['levels']);
@endphp
<div class="space-y-6" x-data="{ preset: @js($preset), titles: @js($titles), presets: @js($presets),
        pick(p) { this.preset = p; this.titles = [...this.presets[p]]; } }">
    <section class="space-y-3">
        <h3 class="text-sm font-semibold text-slate-900">{{ __('departments.tree_title') }}</h3>
        <div class="flex flex-wrap gap-2" role="radiogroup" aria-label="{{ __('departments.tree_start_from') }}">
            @foreach(\App\Support\Hierarchy::PRESETS as $k => $p)
                <label class="flex min-h-11 cursor-pointer items-center gap-2 rounded-lg border border-slate-200 px-3 text-sm has-[:checked]:border-brand-600 dark:border-white/10">
                    <input type="radio" name="hierarchy_preset" value="{{ $k }}" :checked="preset === '{{ $k }}'" x-on:change="pick('{{ $k }}')"> {{ $p['name'] }}
                </label>
            @endforeach
        </div>
        <ol class="space-y-0" aria-label="{{ __('departments.tree_aria') }}">
            <template x-for="(t, i) in titles" :key="i">
                <li class="flex flex-col items-center">
                    <span x-show="i > 0" class="h-4 w-px bg-slate-300 dark:bg-white/20" aria-hidden="true"></span>
                    <input class="input w-full max-w-sm text-center text-sm" :class="i === 0 && 'font-semibold'" :name="'titles[' + i + ']'" x-model="titles[i]" :aria-label="@js(__('departments.tree_level')) + ' ' + (i + 1)" maxlength="100" required>
                </li>
            </template>
        </ol>
        <p class="text-xs text-slate-500">{{ __('departments.tree_hint') }}</p>
    </section>

    <section class="space-y-3 border-t border-slate-100 pt-5 dark:border-white/10">
        <h3 class="text-sm font-semibold text-slate-900">{{ __('departments.heads_title') }}</h3>
        <label class="flex min-h-11 cursor-pointer items-center gap-3"><input type="hidden" name="seed_departments" value="0"><input type="checkbox" name="seed_departments" value="1" @checked($departments->isEmpty()) class="h-5 w-5 rounded border-slate-300"> <span class="text-sm">{{ __('departments.seed_label') }} <span class="text-slate-500">{{ __('departments.seed_kept') }}</span></span></label>
        @php
            $presetDepts = \App\Support\Hierarchy::PRESETS[$preset]['departments'] ?? [];
            $have = $departments->pluck('name')->all();
        @endphp
        @if($presetDepts)
            <details class="text-sm" data-testid="preset-departments">
                <summary class="min-h-11 cursor-pointer py-2 text-slate-600">{{ __('departments.preview') }}</summary>
                <ul class="mt-1 grid gap-1 sm:grid-cols-2">
                    @foreach($presetDepts as $n)
                        <li>{{ $n }} <span class="text-slate-500">· {{ in_array($n, $have, true) ? __('departments.kept') : __('departments.will_add') }}</span></li>
                    @endforeach
                </ul>
            </details>
        @endif
        @include('partials.departments-editor')
    </section>

    <section class="space-y-3 border-t border-slate-100 pt-5 dark:border-white/10">
        <h3 class="text-sm font-semibold text-slate-900">{{ __('departments.rules_title') }}</h3>
        <x-field name="teacher_assign_by" :label="__('departments.rule_assign')" type="select" required :value="\App\Models\Setting::get('teacher_assign_by') ?: 'heads'" :options="\App\Support\Hierarchy::TEACHER_ASSIGN" />
        <x-toggle name="heads_approve_first" :label="__('departments.rule_heads_first')" :help="__('departments.recommended')" :checked="\App\Models\Setting::get('heads_approve_first', '1') === '1'" />
        @if(\App\Support\School::module('finance'))<p class="text-xs text-slate-500">{{ __('departments.discount_note') }} <a class="link" href="{{ route('finance-settings.edit') }}">{{ __('departments.finance_settings') }}</a>.</p>@endif
    </section>
</div>
