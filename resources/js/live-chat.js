// Live chat (Reverb or a Pusher-compatible service). Loaded only when the school turned it on;
// the chat box keeps polling as the fallback, so any failure here just means "simple refresh".
let echoPromise = null;

export function liveEcho(cfg) {
    if (!cfg || !cfg.key) return Promise.resolve(null);
    echoPromise ??= Promise.all([import('laravel-echo'), import('pusher-js')]).then(([{ default: Echo }, { default: Pusher }]) => {
        window.Pusher = Pusher;
        return new Echo({
            broadcaster: 'pusher',
            key: cfg.key,
            cluster: 'mt1',
            wsHost: cfg.host,
            wsPort: cfg.port,
            wssPort: cfg.port,
            forceTLS: !!cfg.tls,
            enabledTransports: ['ws', 'wss'],
            disableStats: true,
            authEndpoint: '/broadcasting/auth',
            auth: { headers: { 'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]')?.content } },
        });
    }).catch(() => null);
    return echoPromise;
}

window.liveEcho = liveEcho;
