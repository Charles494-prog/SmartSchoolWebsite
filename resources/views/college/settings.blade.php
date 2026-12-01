<x-layouts.app :title="__('college.settings_title')">
    <x-page-header :title="__('college.settings_title')" :subtitle="__('college.settings_sub')" />

    <form method="post" action="{{ route('college.settings.save') }}" class="card grid max-w-2xl gap-4" x-data="{ perUnit: {{ $S('tuition_per_unit') === '1' ? 'true' : 'false' }} }">
        @csrf
        <x-field name="college_term_system" :label="__('college.term_system')" type="select" required
            :options="collect(\App\Services\Tertiary::TERM_SYSTEMS)->map(fn ($t) => $t[0].' ('.$t[1].')')->all()" :value="$S('college_term_system') ?: 'semester'" />
        <x-field name="college_summer" :label="__('college.summer')" type="checkbox" :value="$S('college_summer') === '1'" />
        <div>
            <input type="hidden" name="tuition_per_unit" value="0">
            <label class="flex min-h-11 items-center gap-2 text-sm font-medium">
                <input type="checkbox" name="tuition_per_unit" value="1" x-model="perUnit" @checked($S('tuition_per_unit') === '1') class="h-4 w-4 rounded border-slate-300 text-brand-600"> {{ __('college.per_unit') }}
            </label>
        </div>
        <div class="grid gap-4 sm:grid-cols-2" x-show="perUnit" x-cloak>
            <x-field name="tuition_lecture_rate" :label="__('college.lecture_rate')" type="number" step="0.01" min="0" :value="$S('tuition_lecture_rate')" />
            <x-field name="tuition_lab_rate" :label="__('college.lab_rate')" type="number" step="0.01" min="0" :value="$S('tuition_lab_rate')" />
        </div>
        @include('college.partials.enlistment-rules')
        <div><button class="btn btn-primary min-h-11">{{ __('college.save') }}</button></div>
    </form>
</x-layouts.app>
