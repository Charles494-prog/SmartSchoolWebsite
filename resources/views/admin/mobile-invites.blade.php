@php($health = session('mobile_health'))
@php($port = \App\Support\PhoneAddress::port())
<x-layouts.app :title="__('mobile.title')" :noChat="true">
    <x-page-header :title="__('mobile.title')" :subtitle="__('mobile.intro')" />

    <div class="space-y-6">
        @include('admin._phone-setup')

        <div>
            <x-fold :title="__('mobile.trouble_title')" :open="(bool) $health" data-testid="phone-trouble">
                @if($phone['wifi_only'])
                    <ul class="list-disc space-y-1.5 pl-5">
                        <li>{{ __('mobile.trouble_wifi') }}</li>
                        <li>{{ __('mobile.trouble_stay') }}</li>
                        <li>{{ __('mobile.trouble_on') }}</li>
                        <li>{{ __('mobile.address_can_change') }}</li>
                        <li>{{ __('mobile.fix_wifi_only') }}</li>
                    </ul>
                @else
                    <p>{{ __('mobile.trouble_online') }}</p>
                @endif
                <div>
                    <p>{{ __('mobile.health_hint') }}</p>
                    <form method="POST" action="{{ route('mobile.check') }}" class="mt-2">@csrf<button class="btn min-h-11">{{ __('mobile.check_now') }}</button></form>
                    @if($health)
                        <ul class="mt-2 divide-y divide-slate-100 dark:divide-white/5" data-testid="phone-health">
                            @foreach($health as $row)
                                <li class="flex gap-3 py-3">
                                    <x-icon :name="$row['ok'] === true ? 'check' : ($row['ok'] === false ? 'alert' : 'info')" class="mt-0.5 h-4 w-4 shrink-0 {{ $row['ok'] === false ? 'text-rose-600' : ($row['ok'] ? 'text-emerald-600' : 'text-slate-500') }}" />
                                    <div class="min-w-0"><p class="font-medium">{{ $row['label'] }} <span class="font-normal text-slate-500">· {{ __($row['ok'] === true ? 'mobile.h_ok' : ($row['ok'] === false ? 'mobile.h_problem' : 'mobile.h_note')) }}</span></p><p class="break-words text-slate-600 dark:text-slate-400">{{ $row['detail'] }}</p></div>
                                </li>
                            @endforeach
                        </ul>
                    @endif
                </div>
                @if($phone['wifi_only'])
                    <div class="space-y-3">
                        <p>{{ __('mobile.trouble_firewall') }}</p>
                        <div>
                            <h3 class="font-semibold">{{ __('mobile.trouble_windows') }}</h3>
                            <p>{{ __('mobile.trouble_windows_1') }}</p>
                            <p class="mt-1">{{ __('mobile.trouble_windows_2') }}</p>
                            <code class="mt-1 block rounded-lg bg-slate-100 px-3 py-2 font-mono text-xs break-words select-all dark:bg-white/5">netsh advfirewall firewall add rule name="E-Skwela" dir=in action=allow protocol=TCP localport={{ $port }} profile=private,domain</code>
                        </div>
                        <div>
                            <h3 class="font-semibold">{{ __('mobile.trouble_linux') }}</h3>
                            <p>{{ __('mobile.trouble_linux_1') }}</p>
                            <code class="mt-1 block rounded-lg bg-slate-100 px-3 py-2 font-mono text-xs break-words select-all dark:bg-white/5">sudo ufw allow {{ $port }}/tcp</code>
                        </div>
                    </div>
                @endif
                <div data-testid="phone-audience">
                    <h3 class="font-semibold">{{ __('mobile.who_title') }}</h3>
                    @foreach($phone['audience'] as $key)<p>{{ __($key) }}</p>@endforeach
                    <p>{{ __('mobile.same_for_all') }}</p>
                </div>
                @if($phone['ready'])<x-copy-address class="max-w-lg" :address="$phone['address']" :label="__('mobile.school_address')" />@endif
            </x-fold>

            <x-fold :title="__('mobile.public_url')" :open="$errors->has('public_url') || ($phone['problem'] && ! $phone['ready'] && ! $phone['suggestion'])" data-testid="phone-web-address">
                <form method="POST" action="{{ route('mobile.settings') }}" class="max-w-lg space-y-3">
                    @csrf
                    <p id="public-url-help">{{ __('mobile.public_url_help') }}</p>
                    <x-field name="public_url" inputmode="url" autocapitalize="none" spellcheck="false" aria-describedby="public-url-help" :aria-label="__('mobile.public_url')" :value="$phone['address']" />
                    <button class="btn min-h-11">{{ __('mobile.save_settings') }}</button>
                </form>
            </x-fold>

            @if($codes)
                <x-fold :title="__('mobile.waiting', ['count' => $codes])" data-testid="phone-old-codes">
                    <form method="POST" action="{{ route('mobile.invites.cancel') }}" data-confirm="{{ __('mobile.cancel_all_confirm') }}" data-confirm-verb="{{ __('mobile.cancel_all') }}" data-confirm-tone="danger">@csrf<button class="btn min-h-11">{{ __('mobile.cancel_all') }}</button></form>
                </x-fold>
            @endif

            @if($devices)
                <x-fold :title="__('mobile.devices', ['count' => $devices])" data-testid="phone-devices">
                    <form method="POST" action="{{ route('mobile.devices.disconnect') }}" data-confirm="{{ __('mobile.disconnect_all_confirm') }}" data-confirm-verb="{{ __('mobile.disconnect_all') }}" data-confirm-tone="danger">@csrf<button class="btn min-h-11">{{ __('mobile.disconnect_all') }}</button></form>
                </x-fold>
            @endif
        </div>
    </div>
</x-layouts.app>
