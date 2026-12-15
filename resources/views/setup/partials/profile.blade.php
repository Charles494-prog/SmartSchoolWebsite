{{-- Section 1.9: school profile. Shared details once; head, ID, permit and signatures per division. --}}
@php
    $S = fn ($k) => \App\Models\Setting::get($k);
    $ph = \App\Support\CountryPack::current() === 'ph';
    $divs = \App\Support\School::divisions();
    $multi = count($divs) > 1;
    $blocked = \App\Support\SchoolProfile::blockedForms();
@endphp
<div class="space-y-5">
    <x-field name="school_name" label="School name" :value="$S('school_name') === 'My School' ? '' : $S('school_name')" required />
    @if($ph)
        <div class="grid gap-5 sm:grid-cols-3">
            <x-field name="school_region" label="Region" :value="$S('school_region')" placeholder="e.g. Region IV-A" />
            <x-field name="school_division" label="Division" :value="$S('school_division')" />
            <x-field name="school_district" label="District" :value="$S('school_district')" />
        </div>
    @endif
    <x-field name="school_address" label="Full address" :value="$S('school_address')" />
    <div class="grid gap-5 sm:grid-cols-2">
        <x-field name="school_phone" label="Contact number" :value="$S('school_phone')" />
        <x-field name="school_email" label="School email" type="email" :value="$S('school_email')" />
    </div>

    @foreach($divs as $div)
        @php $k = \App\Support\SchoolProfile::DIVISION_KEYS[$div]; $L = \App\Support\SchoolProfile::labels($div); $private = \App\Support\School::sector($div) === 'private'; @endphp
        <fieldset class="space-y-4 rounded-xl border border-slate-200 p-4 dark:border-white/10">
            <legend class="px-1 text-sm font-semibold text-slate-900">{{ $multi ? explode(' (', \App\Support\School::DIVISIONS[$div][0])[0] : 'School head and ID' }}</legend>
            <div class="grid gap-5 sm:grid-cols-2">
                <x-field :name="$k['head']" :label="$L['head']" :value="$S($k['head'])" />
                <x-field :name="$k['head_position']" :label="$L['head_position']" :value="$S($k['head_position'])" :placeholder="$div === 'tertiary' ? 'e.g. Dean, College President or VP for Academics' : 'e.g. School Principal II'" />
                <x-field :name="$k['school_id']" :label="$L['school_id']" :value="$S($k['school_id'])" :placeholder="$ph && $div === 'basic' ? '6 digits, e.g. 301234' : ''" />
                @if($private)<x-field :name="$k['permit_no']" :label="$L['permit_no']" :value="$S($k['permit_no'])" />@endif
            </div>
            <div class="grid gap-3 sm:grid-cols-2">
                @foreach(array_filter([$k['sig_head'] => $L['sig_head'], $k['sig_registrar'] => ($div === 'basic' || $multi) ? ($div === 'basic' && $multi ? 'Signature of the basic education registrar' : $L['sig_registrar']) : null]) as $sk => $sl)
                    <div>
                        <label for="f_{{ $sk }}" class="label">{{ $sl }}</label>
                        <input id="f_{{ $sk }}" type="file" name="{{ $sk }}" accept="image/png,image/jpeg" class="block min-h-11 w-full text-sm">
                        <p class="mt-1.5 text-xs text-slate-500">{{ \App\Support\SchoolProfile::has($sk) ? 'Saved. Upload again to replace.' : ($sk === 'sig_tertiary_registrar' ? 'Optional. Leave empty to use the basic education registrar.' : 'PNG or JPG on white, up to 1 MB.') }}</p>
                        @error($sk)<p class="field-error">{{ $message }}</p>@enderror
                    </div>
                @endforeach
            </div>
        </fieldset>
    @endforeach
    @if(! in_array('basic', $divs, true))
        {{-- College-only installs have one registrar: stored under the shared registrar key. --}}
        <div>
            <label for="f_sig_registrar" class="label">Signature of the registrar</label>
            <input id="f_sig_registrar" type="file" name="sig_registrar" accept="image/png,image/jpeg" class="block min-h-11 w-full text-sm">
            <p class="mt-1.5 text-xs text-slate-500">{{ \App\Support\SchoolProfile::has('sig_registrar') ? 'Saved. Upload again to replace.' : 'PNG or JPG on white, up to 1 MB.' }}</p>
        </div>
    @endif
    <fieldset class="space-y-3 rounded-xl border border-slate-200 p-4 dark:border-white/10" data-wizard-brand>
        <legend class="px-1 text-sm font-semibold text-slate-900">{{ __('settings.brand_title') }}</legend>
        <p class="text-xs text-slate-500">{{ __('settings.brand_desc') }}</p>
        <x-brand-picker />
    </fieldset>
    <p class="text-xs text-slate-500">Signatures are kept private and printed only on generated forms.</p>

    @if($blocked)
        <div class="rounded-xl border border-amber-300 bg-amber-50 p-4 text-sm text-amber-900 dark:bg-amber-500/10 dark:text-amber-200" role="status">
            <p class="font-semibold">These forms cannot be made yet</p>
            @foreach($blocked as $div => $forms)
                @if($multi)<p class="mt-2 font-medium">{{ explode(' (', \App\Support\School::DIVISIONS[$div][0])[0] }}</p>@endif
                <ul class="mt-1 space-y-1">
                    @foreach($forms as $form => $missing)<li><b>{{ $form }}</b>: needs {{ implode(', ', $missing) }}</li>@endforeach
                </ul>
            @endforeach
        </div>
    @endif
</div>
