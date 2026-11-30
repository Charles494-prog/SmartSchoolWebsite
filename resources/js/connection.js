// Connection status: asks our own server (not just navigator.onLine) whether it can be reached.
// States: 'ok' | 'unreachable'. Checks every 30s while the tab is visible, and right away on online/offline events.
export function initConnection(Alpine) {
    const store = Alpine.reactive({ state: 'ok', checkedAt: null });
    Alpine.store('net', store);

    async function check() {
        const ctrl = new AbortController();
        const timer = setTimeout(() => ctrl.abort(), 6000);
        try {
            const r = await fetch('/up', { method: 'HEAD', cache: 'no-store', signal: ctrl.signal, credentials: 'same-origin' });
            store.state = r.ok ? 'ok' : 'unreachable';
        } catch {
            store.state = 'unreachable';
        } finally {
            clearTimeout(timer);
            store.checkedAt = new Date();
        }
    }

    window.addEventListener('offline', () => { store.state = 'unreachable'; });
    window.addEventListener('online', check);
    document.addEventListener('visibilitychange', () => { if (!document.hidden) check(); });
    setInterval(() => { if (!document.hidden) check(); }, 30000);
    store.retry = check;
}
