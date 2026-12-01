@php
    $nonce = \Illuminate\Support\Facades\Vite::cspNonce();
    $rid = request()->attributes->get('request_id');
    $code = trim($__env->yieldContent('code'));
    // Retry makes sense for transient failures; for 403/404 it would just show the same page again.
    $canRetry = in_array($code, ['419', '429', '500', '503'], true);
    $debug = config('app.debug') && isset($exception) && $exception instanceof \Throwable;
@endphp
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="h-full">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>@yield('title') · E-Skwela</title>
    {{-- Self-contained on purpose: an error page must render even when the asset build or the database is down. --}}
    <script nonce="{{ $nonce }}">try { var t = localStorage.theme; if (t === 'dark' || (t !== 'light' && matchMedia('(prefers-color-scheme: dark)').matches)) document.documentElement.classList.add('dark'); } catch (e) {}</script>
    <style nonce="{{ $nonce }}">
        :root { color-scheme: light; --bg: #f7f7f5; --card: #ffffff; --text: #1f2328; --muted: #5b616b; --line: #e3e3df; --accent: #2f6f62; --accent-hover: #265a50; --on-accent: #ffffff; --soft: #efefec; }
        .dark { color-scheme: dark; --bg: #17191c; --card: #1f2227; --text: #e6e6e3; --muted: #9a9fa6; --line: #2e3238; --accent: #6fb3a3; --accent-hover: #8cc7b8; --on-accent: #17191c; --soft: #2a2d32; }
        * { box-sizing: border-box; }
        body { margin: 0; min-height: 100vh; display: grid; place-items: center; padding: 16px; background: var(--bg); color: var(--text); font: 16px/1.6 ui-sans-serif, system-ui, -apple-system, 'Segoe UI', sans-serif; }
        main { width: 100%; max-width: 480px; background: var(--card); border: 1px solid var(--line); border-radius: 12px; padding: 32px 24px; text-align: center; }
        .code { font-size: 13px; font-weight: 600; color: var(--accent); letter-spacing: .08em; text-transform: uppercase; margin: 0; }
        h1 { font-size: 26px; line-height: 1.25; margin: 8px 0; letter-spacing: -.01em; }
        .muted { color: var(--muted); margin: 0 0 24px; }
        .actions { display: flex; flex-wrap: wrap; gap: 8px; justify-content: center; }
        .btn { display: inline-flex; min-height: 44px; align-items: center; justify-content: center; padding: 0 18px; border-radius: 8px; border: 1px solid var(--line); background: var(--card); color: var(--text); font: inherit; font-size: 15px; font-weight: 600; text-decoration: none; cursor: pointer; }
        .btn:hover { background: var(--soft); }
        .btn-primary { background: var(--accent); border-color: var(--accent); color: var(--on-accent); }
        .btn-primary:hover { background: var(--accent-hover); border-color: var(--accent-hover); }
        .btn:focus-visible { outline: 2px solid var(--accent); outline-offset: 2px; }
        .rid { margin-top: 24px; padding-top: 16px; border-top: 1px solid var(--line); font-size: 13px; color: var(--muted); }
        .rid-row { display: flex; flex-wrap: wrap; gap: 8px; align-items: center; justify-content: center; margin-top: 4px; }
        .rid code { font-family: ui-monospace, SFMono-Regular, Menlo, monospace; color: var(--text); word-break: break-all; user-select: all; }
        .rid .btn { min-height: 44px; font-size: 13px; padding: 0 12px; }
        .status { min-height: 1.2em; margin: 4px 0 0; font-size: 13px; }
        details { margin-top: 20px; text-align: left; font-size: 13px; }
        summary { cursor: pointer; min-height: 44px; display: flex; align-items: center; color: var(--muted); }
        pre { white-space: pre-wrap; word-break: break-word; background: var(--soft); padding: 12px; border-radius: 8px; max-height: 320px; overflow: auto; }
        @media (prefers-reduced-motion: reduce) { * { transition: none !important; } }
    </style>
</head>
<body>
<main>
    <p class="code">{{ __('errors.error_code', ['code' => $code]) }}</p>
    <h1>@yield('title')</h1>
    <p class="muted">@yield('message')</p>
    <div class="actions">
        @if($canRetry)<button type="button" class="btn btn-primary" data-action="retry">{{ __('errors.try_again') }}</button>@endif
        <button type="button" class="btn" data-action="back">{{ __('errors.go_back') }}</button>
        <a class="btn {{ $canRetry ? '' : 'btn-primary' }}" href="{{ url('/') }}">{{ __('errors.go_home') }}</a>
    </div>
    @if($rid)
        <div class="rid">
            <div>{{ __('errors.reference') }}</div>
            <div class="rid-row">
                <code id="rid">{{ $rid }}</code>
                <button type="button" class="btn" data-action="copy" data-copied="{{ __('errors.copied') }}" data-failed="{{ __('errors.copy_failed') }}">{{ __('errors.copy') }}</button>
            </div>
            <p class="status" role="status" aria-live="polite" id="copy-status"></p>
        </div>
    @endif
    @if($debug)
        {{-- APP_DEBUG only (development). Never rendered in production. --}}
        <details>
            <summary>{{ __('errors.dev_details') }}</summary>
            <pre>{{ get_class($exception) }}: {{ $exception->getMessage() }}
{{ str_replace(base_path().'/', '', $exception->getFile()) }}:{{ $exception->getLine() }}

{{ $exception->getTraceAsString() }}</pre>
        </details>
    @endif
</main>
<script nonce="{{ $nonce }}">
document.addEventListener('click', function (e) {
    var b = e.target.closest('[data-action]');
    if (!b) return;
    var a = b.getAttribute('data-action');
    if (a === 'retry') location.reload();
    if (a === 'back') { if (history.length > 1) history.back(); else location.href = '{{ url('/') }}'; }
    if (a === 'copy') {
        var id = document.getElementById('rid').textContent.trim(), s = document.getElementById('copy-status');
        var ok = function () { s.textContent = b.getAttribute('data-copied'); };
        var fail = function () { s.textContent = b.getAttribute('data-failed'); };
        if (navigator.clipboard && window.isSecureContext) navigator.clipboard.writeText(id).then(ok, fail);
        else { var r = document.createRange(); r.selectNodeContents(document.getElementById('rid')); var sel = getSelection(); sel.removeAllRanges(); sel.addRange(r); try { document.execCommand('copy') ? ok() : fail(); } catch (x) { fail(); } }
    }
});
</script>
</body>
</html>
