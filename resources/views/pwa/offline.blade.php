<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#F7F7F5">
    <title>{{ __('pwa.offline_title') }}</title>
    <style>
        :root { color-scheme: light dark; }
        body { margin: 0; min-height: 100vh; display: grid; place-items: center; font: 16px/1.5 -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif; background: #F7F7F5; color: #1e293b; }
        @media (prefers-color-scheme: dark) { body { background: #020617; color: #e2e8f0; } }
        main { max-width: 22rem; padding: 2rem; text-align: center; }
        img { width: 72px; height: 72px; border-radius: 18px; }
        h1 { font-size: 1.35rem; margin: 1rem 0 .5rem; }
        p { margin: 0 0 1.5rem; opacity: .8; }
        .btn { display: inline-block; text-decoration: none;  font: inherit; font-weight: 600; padding: .75rem 1.5rem; border: 0; border-radius: 999px; background: #0f172a; color: #fff; }
        @media (prefers-color-scheme: dark) { .btn { background: #e2e8f0; color: #0f172a; } }
    </style>
</head>
<body>
<main>
    <img src="{{ asset('images/icon-192.png') }}" alt="">
    <h1>{{ __('pwa.offline_title') }}</h1>
    <p>{{ __('pwa.offline_text') }}</p>
    <a class="btn" href="/">{{ __('pwa.try_again') }}</a>
</main>
</body>
</html>
