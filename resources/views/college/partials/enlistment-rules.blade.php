{{-- College enlistment rules: shared by College settings and the setup wizard. Needs $S (setting getter). --}}
<fieldset class="grid gap-4">
    <legend class="h2 mb-2">{{ __('college.enlistment_rules') }}</legend>
    <div class="grid gap-4 sm:grid-cols-2">
        <x-field name="college_min_units" :label="__('college.min_units')" type="number" step="0.5" min="0" max="60" :value="$S('college_min_units')" />
        <x-field name="college_max_units" :label="__('college.max_units')" type="number" step="0.5" min="0" max="60" :value="$S('college_max_units')" />
    </div>
    <p class="muted -mt-2 text-sm">{{ __('college.units_help') }}</p>
    <div class="grid gap-4 sm:grid-cols-2">
        <x-field name="college_enlistment_mode" :label="__('college.default_mode')" type="select" required :options="\App\Models\Program::MODES" :value="$S('college_enlistment_mode') ?: 'block'" />
        <x-field name="college_approval" :label="__('college.default_approval')" type="select" required :options="\App\Models\Program::APPROVALS" :value="$S('college_approval') ?: 'none'" />
    </div>
    <x-field name="apply_all" :label="__('college.apply_all')" type="checkbox" :value="false" />
</fieldset>
