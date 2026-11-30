@props(['prefix' => '', 'model' => null, 'required' => true, 'maiden' => false])
{{-- First / middle / last / suffix, used for every person. "No middle name" makes a blank middle name intentional. --}}
@php
    $v = fn ($k) => old($prefix.$k, $model?->{$k});
@endphp
<fieldset {{ $attributes->merge(['class' => 'grid gap-3 sm:grid-cols-2 lg:grid-cols-4']) }} x-data="{ noMiddle: @js((bool) $v('no_middle_name')) }">
    <legend class="sr-only">Name</legend>
    <x-field :name="$prefix.'first_name'" label="First name" :value="$model?->first_name" :required="$required" autocomplete="given-name" help="All given names, e.g. Maria Cristina" />
    <div>
        <x-field :name="$prefix.'middle_name'" label="Middle name" :value="$model?->middle_name" autocomplete="additional-name" x-bind:disabled="noMiddle" />
        <input type="hidden" name="{{ $prefix }}no_middle_name" value="0">
        <label class="mt-1 flex min-h-11 items-center gap-2 text-xs text-slate-600 dark:text-slate-300">
            <input type="checkbox" name="{{ $prefix }}no_middle_name" value="1" x-model="noMiddle" class="h-4 w-4 rounded border-slate-300"> No middle name
        </label>
    </div>
    <x-field :name="$prefix.'last_name'" label="Last name" :value="$model?->last_name" :required="$required" autocomplete="family-name" help="Include dela, de los, etc." />
    <x-field :name="$prefix.'suffix'" label="Suffix" :value="$model?->suffix" placeholder="Jr., Sr., III" />
    @if($maiden)
        <x-field :name="$prefix.'maiden_name'" label="Maiden name (optional)" :value="$model?->maiden_name" />
    @endif
</fieldset>
