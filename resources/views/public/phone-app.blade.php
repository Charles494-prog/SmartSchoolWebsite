@php
    $link = fn (array $change) => route('phone.app', array_merge($chosen, $change), false);
    $logo = \App\Models\Setting::get('logo_path');
    $others = array_diff(\App\Http\Controllers\PhoneAppController::DEVICES, [$device]);
@endphp
<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}" class="h-full bg-slate-50 dark:bg-slate-950">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ __('mobile.page_title') }} · {{ $school }}</title>
    <script nonce="{{ \Illuminate\Support\Facades\Vite::cspNonce() }}">try { var t = localStorage.theme; if (t === 'dark' || (t !== 'light' && matchMedia('(prefers-color-scheme: dark)').matches)) document.documentElement.classList.add('dark'); } catch (e) {}</script>
    @include('components.layouts._favicon', ['logo' => \App\Models\Setting::logoUrl(), 'homeScreenName' => $device === 'iphone' ? 'E-Skwela' : null])
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    <x-brand-style />
</head>
<body class="min-h-full bg-slate-50 font-sans text-slate-800 antialiased dark:bg-slate-950 dark:text-slate-200">
<main class="mx-auto max-w-md space-y-5 px-4 py-6 sm:py-10">
    <div class="flex justify-end gap-1 text-sm" role="group" aria-label="{{ __('mobile.language') }}">
        @foreach(config('smartschool.locales') as $code => $name)
            <a href="{{ $link(['lang' => $code]) }}" lang="{{ $code }}" @if(app()->getLocale() === $code) aria-current="true" @endif class="flex min-h-11 items-center rounded-lg px-3 {{ app()->getLocale() === $code ? 'font-semibold text-slate-900 underline underline-offset-4 dark:text-white' : 'text-slate-600 dark:text-slate-400' }}">{{ $name }}</a>
        @endforeach
    </div>
    <header class="text-center">
        @if($logo)
            <img src="{{ \App\Models\Setting::logoUrl() }}" alt="" class="mx-auto h-16 w-16 rounded-xl object-contain">
        @else
            <div class="mx-auto flex h-16 w-16 items-center justify-center rounded-xl bg-brand-600 text-white dark:text-slate-950"><x-icon name="cap" class="h-8 w-8" /></div>
        @endif
        <p class="mt-3 font-semibold break-words text-slate-600 dark:text-slate-400" data-testid="school-name">{{ $school }}</p>
        <h1 class="h1 mt-1">{{ $device === 'computer' ? __('mobile.computer_title') : __('mobile.page_title') }}</h1>
    </header>

    @unless($ready)
        <x-alert type="warning">{{ __('mobile.not_ready') }}</x-alert>
    @endunless
    @if($wifiOnly)
        <x-alert type="info" data-testid="wifi-only">{{ __('mobile.page_wifi') }}</x-alert>
    @endif

    @if($device === 'android')
        <section class="card space-y-4" data-testid="device-android">
            <a href="{{ $apk }}" class="btn btn-primary min-h-12 w-full justify-center text-base"><x-icon name="download" class="h-5 w-5" /> {{ __('mobile.android_download') }}</a>
            @if($wifiOnly)<p class="text-sm text-slate-600 dark:text-slate-400">{{ __('mobile.android_internet') }}</p>@endif
            <h2 class="text-base font-semibold">{{ __('mobile.android_steps') }}</h2>
            <x-number-steps :steps="[__('mobile.android_1'), __('mobile.android_2'), __('mobile.android_3'), __('mobile.android_4')]" />
            @if($ready)
                <div class="border-t border-slate-100 pt-4 dark:border-white/10">
                    <p class="mb-2 text-sm">{{ __('mobile.android_installed') }}</p>
                    <a href="{{ $open }}" class="btn min-h-11 w-full justify-center">{{ __('mobile.open_app') }}</a>
                </div>
            @endif
        </section>
    @elseif($device === 'iphone')
        <section class="card space-y-4" data-testid="device-iphone">
            <h2 class="text-base font-semibold">{{ __('mobile.iphone_title') }}</h2>
            <x-number-steps :steps="[__('mobile.iphone_1'), __('mobile.iphone_2'), __('mobile.iphone_3'), __('mobile.iphone_4')]" />
        </section>
    @elseif($qr)
        <section class="card space-y-4 text-center" data-testid="device-computer">
            <p class="text-slate-600 dark:text-slate-400">{{ __('mobile.computer_text') }}</p>
            <div class="mx-auto w-full max-w-64 rounded-xl border border-slate-200 bg-[#fff] p-3 dark:border-white/10">
                <img src="{{ $qr }}" alt="{{ __('mobile.qr_alt', ['address' => $address.'/app']) }}" class="block h-auto w-full" data-testid="phone-qr">
            </div>
        </section>
    @endif

    <section class="card space-y-4">
        <a href="{{ route('login', ['lang' => app()->getLocale()], false) }}" class="btn min-h-11 w-full justify-center">{{ __('mobile.browser_instead') }}</a>
        @if($ready)<x-copy-address :address="$address" :label="__('mobile.school_address')" />@endif
        <ul class="space-y-1.5 text-sm text-slate-600 dark:text-slate-400" data-testid="phone-audience">
            @foreach($audience as $key)<li>{{ __($key) }}</li>@endforeach
        </ul>
    </section>

    <nav class="text-center text-sm" aria-label="{{ __('mobile.other_device') }}">
        <p class="text-slate-600 dark:text-slate-400">{{ __('mobile.other_device') }}</p>
        <div class="flex flex-wrap justify-center gap-x-4">
            @foreach($others as $other)<a href="{{ $link(['device' => $other]) }}" class="flex min-h-11 items-center underline underline-offset-4">{{ __('mobile.device_'.$other) }}</a>@endforeach
        </div>
    </nav>
</main>
<x-feedback />
</body>
</html>
