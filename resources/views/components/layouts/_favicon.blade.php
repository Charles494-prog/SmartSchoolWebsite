{{-- Browser-tab icon: the school's own logo when one is set, otherwise the default icon. --}}
@if($logo)
    <link rel="icon" href="{{ $logo }}">
    <link rel="apple-touch-icon" href="{{ $logo }}">
@else
    <link rel="icon" href="{{ asset('favicon.ico') }}">
@endif
<link rel="manifest" href="{{ route('pwa.manifest', ($homeScreenName ?? null) ? ['name' => 'app'] : []) }}">
<meta name="mobile-web-app-capable" content="yes">
<meta name="apple-mobile-web-app-capable" content="yes">
<meta name="apple-mobile-web-app-status-bar-style" content="default">
<meta name="apple-mobile-web-app-title" content="{{ $homeScreenName ?? (\App\Models\Setting::get('school_name') ?: 'E-Skwela') }}">
@unless($logo)<link rel="apple-touch-icon" href="{{ asset('images/icon-192.png') }}">@endunless
<script nonce="{{ \Illuminate\Support\Facades\Vite::cspNonce() }}">if ('serviceWorker' in navigator) addEventListener('load', () => navigator.serviceWorker.register('/sw.js?lang={{ app()->getLocale() === 'fil' ? 'fil' : 'en' }}').catch(() => {}))</script>
