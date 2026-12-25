@php($inApp = \App\Support\PhoneApp::isOpen())
<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}" class="h-full bg-slate-50 dark:bg-slate-950">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ __($inApp ? 'modes.app_title' : 'modes.school_only_title') }} · {{ $school }}</title>
    <script nonce="{{ \Illuminate\Support\Facades\Vite::cspNonce() }}">try { var t = localStorage.theme; if (t === 'dark' || (t !== 'light' && matchMedia('(prefers-color-scheme: dark)').matches)) document.documentElement.classList.add('dark'); } catch (e) {}</script>
    @include('components.layouts._favicon', ['logo' => \App\Models\Setting::logoUrl()])
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    <x-brand-style />
</head>
<body class="min-h-full bg-slate-50 font-sans text-slate-800 antialiased dark:bg-slate-950 dark:text-slate-200">
<main class="mx-auto max-w-md space-y-5 px-4 py-6 sm:py-10">
    @if(! $inApp || auth()->guest())
    <div class="flex justify-end gap-1 text-sm" role="group" aria-label="{{ __('mobile.language') }}">
        @foreach(config('smartschool.locales') as $code => $name)
            <a href="{{ $inApp ? route('login', ['lang' => $code], false) : route('phone.app', ['lang' => $code], false) }}" lang="{{ $code }}" @if(app()->getLocale() === $code) aria-current="true" @endif class="flex min-h-11 items-center rounded-lg px-3 {{ app()->getLocale() === $code ? 'font-semibold text-slate-900 underline underline-offset-4 dark:text-white' : 'text-slate-600 dark:text-slate-400' }}">{{ $name }}</a>
        @endforeach
    </div>
    @endif
    <section class="card space-y-4 text-center" data-testid="school-only">
        @if($logo = \App\Models\Setting::logoUrl())
            <img src="{{ $logo }}" alt="" class="mx-auto h-16 w-16 rounded-xl object-contain">
        @else
            <div class="mx-auto flex h-16 w-16 items-center justify-center rounded-xl bg-brand-600 text-white dark:text-slate-950"><x-icon name="cap" class="h-8 w-8" /></div>
        @endif
        <h1 class="h1">{{ __($inApp ? 'modes.app_title' : 'modes.school_only_title') }}</h1>
        <p class="break-words">{{ __($inApp ? 'modes.app_text' : 'modes.school_only_text', ['school' => $school]) }}</p>
        <p class="text-slate-600 dark:text-slate-400">{{ __('modes.school_only_help') }}</p>
        @if($inApp)
            <a href="{{ route('login', [], false) }}" class="btn btn-primary min-h-11 w-full justify-center">{{ __('modes.app_try_again') }}</a>
            <a href="{{ \App\Support\PhoneApp::CHANGE_SCHOOL }}" class="btn min-h-11 w-full justify-center">{{ __('mobile.change_school') }}</a>
        @endif
        @if($computer)<a href="{{ route('login', ['lang' => app()->getLocale()], false) }}" class="btn btn-primary min-h-11 w-full justify-center">{{ __('modes.school_only_login') }}</a>@endif
    </section>
</main>
</body>
</html>
