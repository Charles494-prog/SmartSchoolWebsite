@php
    $pushProvider = old('push_provider', \App\Models\Setting::get('push_provider') ?: 'disabled');
    $hasKey = (bool) \App\Models\Setting::get('push_relay_key');
@endphp
<form method="POST" action="{{ route('mobile.settings') }}" class="card space-y-4 p-4 sm:p-5" data-testid="mobile-settings" x-data="{ provider: @js($pushProvider) }">
    @csrf
    <div>
        <h2 class="text-base font-semibold">{{ __('mobile.settings_title') }}</h2>
        <p class="text-sm text-slate-600 dark:text-slate-400">{{ __('mobile.settings_help') }}</p>
    </div>
    <x-field name="public_url" type="url" :label="__('mobile.public_url')" :value="\App\Models\Setting::get('public_url')" placeholder="https://school.example.ph" :help="__('mobile.public_url_help')" />
    <fieldset class="text-sm"><legend class="label">{{ __('mobile.push_provider') }}</legend>
        <label class="flex min-h-11 items-center gap-2"><input type="radio" name="push_provider" value="disabled" x-model="provider"> {{ __('mobile.push_off') }}</label>
        <label class="flex min-h-11 items-center gap-2"><input type="radio" name="push_provider" value="relay" x-model="provider"> {{ __('mobile.push_relay') }}</label>
    </fieldset>
    <div x-show="provider === 'relay'" x-cloak class="space-y-4">
        <x-field name="push_relay_url" type="url" :label="__('mobile.push_relay_url')" :value="\App\Models\Setting::get('push_relay_url')" placeholder="https://" />
        <x-field name="push_relay_key" type="password" :label="__('mobile.push_relay_key')" autocomplete="off" :help="($hasKey ? __('mobile.push_relay_key_saved').' ' : '').__('mobile.push_relay_key_help')" />
    </div>
    <button class="btn btn-primary min-h-11">{{ __('mobile.save_settings') }}</button>
</form>
