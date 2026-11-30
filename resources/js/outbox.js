// Offline draft queue. A POST form marked data-offline-queue is kept on this device when the
// server cannot be reached (Alpine.store('net') from connection.js), then sent again as soon as
// the connection check reports 'ok'. The form's one-time key (_idem) travels with it, so a
// resend that already reached the server never saves twice.
const KEY = 'eschool.outbox';

function load() {
    try { return JSON.parse(localStorage.getItem(KEY) || '[]'); } catch { return []; }
}
function save(items) {
    try { localStorage.setItem(KEY, JSON.stringify(items)); } catch { /* storage blocked: nothing to keep */ }
}

export function initOutbox(Alpine) {
    const store = Alpine.reactive({ count: load().length, sending: false, message: '' });
    Alpine.store('outbox', store);
    const net = Alpine.store('net');

    const offline = () => !navigator.onLine || net.state !== 'ok';

    function queue(form) {
        const items = load();
        items.push({ url: form.action, label: form.dataset.offlineQueue || 'Form', fields: [...new FormData(form).entries()].filter(([, v]) => typeof v === 'string'), at: Date.now() });
        save(items);
        store.count = items.length;
        store.message = 'No connection. Saved on this device and will be sent when the connection returns.';
    }

    async function flush() {
        if (store.sending || offline()) return;
        let items = load();
        if (!items.length) return;
        store.sending = true;
        const left = [];
        let sent = 0;
        for (const item of items) {
            try {
                const body = new URLSearchParams(item.fields);
                const r = await fetch(item.url, { method: 'POST', body, credentials: 'same-origin', headers: { Accept: 'text/html' } });
                if (r.ok) sent++;
                else if (r.status === 419 || r.status >= 500) left.push(item); // signed out or server trouble: try later
                // 4xx (closed session, invalid data) cannot succeed by retrying: drop it.
            } catch {
                left.push(item);
                break;
            }
        }
        items = left.concat(load().slice(items.length));
        save(items);
        store.count = items.length;
        store.sending = false;
        store.message = items.length ? 'Some saved attendance could not be sent yet. It will try again.' : (sent ? 'Saved attendance was sent.' : '');
    }

    // Capture phase, after idempotency.js added _idem: stop the page submit while offline.
    document.addEventListener('submit', (e) => {
        const form = e.target;
        if (!(form instanceof HTMLFormElement) || !form.hasAttribute('data-offline-queue') || !offline()) return;
        e.preventDefault();
        e.stopImmediatePropagation();
        queue(form);
    }, true);

    Alpine.effect(() => { if (net.state === 'ok') flush(); });
    window.addEventListener('online', () => setTimeout(flush, 1000));
    store.flush = flush;
}
