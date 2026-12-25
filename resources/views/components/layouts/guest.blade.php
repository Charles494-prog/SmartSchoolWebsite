<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}" class="h-full bg-white">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $title ?? 'Welcome' }} · {{ \App\Models\Setting::get('school_name') }}</title>
    @include('components.layouts._favicon', ['logo' => \App\Models\Setting::logoUrl()])
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    <x-brand-style />
</head>
<body class="min-h-full bg-slate-50 font-sans text-slate-800 antialiased">
@if(\App\Support\School::isSandbox())
    <div class="bg-amber-100 px-4 py-2 text-center text-sm font-medium text-amber-950" role="status" data-sandbox-banner>{{ __('nav.ui.sandbox_banner') }}</div>
@endif
    <header class="border-b border-slate-200 bg-white text-slate-900">
        <div class="mx-auto flex h-16 max-w-5xl items-center gap-3 px-4 sm:px-6">
            <a href="{{ url('/') }}" class="flex items-center gap-3">
                @if(\App\Models\Setting::get('logo_path'))
                    <img src="{{ \App\Models\Setting::logoUrl() }}" class="h-9 w-9 rounded-lg object-contain" alt="">
                @else
                    <div class="flex h-9 w-9 items-center justify-center rounded-lg bg-brand-600 text-white"><x-icon name="cap" class="h-5 w-5" /></div>
                @endif
                <span class="text-base font-bold text-slate-900">{{ \App\Models\Setting::get('school_name') }}</span>
            </a>
            <nav class="ml-auto flex items-center gap-1 text-sm whitespace-nowrap">
                @if(\App\Support\School::allows('online_application') || request()->routeIs('apply.*'))
                <a href="{{ route('apply.create') }}" class="rounded-lg px-3 py-2 {{ request()->routeIs('apply.create') ? 'font-semibold text-slate-900' : 'text-slate-600 hover:text-slate-900' }}">{{ __('accounts.nav_apply') }}</a>
                <a href="{{ route('apply.status') }}" class="hidden rounded-lg px-3 py-2 sm:block {{ request()->routeIs('apply.status') ? 'font-semibold text-slate-900' : 'text-slate-600 hover:text-slate-900' }}">{{ __('accounts.nav_status') }}</a>
                @endif
                <a href="{{ route('login') }}" class="ml-2 rounded-lg bg-brand-600 px-3.5 py-2 font-semibold text-white hover:bg-brand-700">{{ __('accounts.log_in') }}</a>
            </nav>
        </div>
    </header>
    <main class="mx-auto max-w-5xl px-4 py-10 sm:px-6 sm:py-14">
        {{ $slot }}
    </main>
    <footer class="border-t border-slate-200 bg-slate-100">
        <div class="mx-auto flex max-w-5xl flex-wrap justify-between gap-2 px-4 py-6 text-xs text-slate-500 sm:px-6">
            <span>© {{ date('Y') }} {{ \App\Models\Setting::get('school_name') }} · Powered by E-Skwela</span>
            <a href="{{ route('privacy') }}" class="hover:text-slate-900">{{ __('accounts.privacy') }}</a>
        </div>
    </footer>
<x-feedback />
</body>
</html>
