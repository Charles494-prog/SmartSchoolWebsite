// Offline draft queue. A POST form marked data-offline-queue is kept on this device when the
// server cannot be reached (Alpine.store('net') from connection.js), then sent again as soon as
// the connection check reports 'ok'. The form's one-time key (_idem) travels with it, so a
// resend that already reached the server never saves twice.
//
// Privacy (RA 10173, student data of minors): every draft records the teacher who made it and
// is sent only while that teacher is signed in. Drafts are deleted from the device after 24 hours,
// and the teacher is reminded on every page (and before logging out) while drafts are waiting.
import { confirmEvent } from './dialog';

const KEY = 'eschool.outbox';
export const MAX_AGE_MS = 24 * 60 * 60 * 1000;
const WARN_MS = 2 * 60 * 60 * 1000;

function load() {
    try { return JSON.parse(localStorage.getItem(KEY) || '[]'); } catch { return []; }
}
function save(items) {
    try { localStorage.setItem(KEY, JSON.stringify(items)); } catch { /* storage blocked: nothing to keep */ }
}
function currentUser() {
    return document.querySelector('meta[name="user-id"]')?.content || '';
}
function clock(ms) {
    return new Date(ms).toLocaleString('en-US', { month: 'short', day: 'numeric', hour: 'numeric', minute: '2-digit', hour12: true, timeZone: 'Asia/Manila' });
}

// Drops drafts older than 24 hours (and old drafts with no owner). Returns how many were removed.
export function purgeExpired(now = Date.now()) {
    const items = load();
    const kept = items.filter((i) => i.user && now - i.at < MAX_AGE_MS);
    if (kept.length !== items.length) save(kept);
    return items.length - kept.length;
}

export function initOutbox(Alpine) {
    const store = Alpine.reactive({ count: 0, sending: false, message: '', deadline: '', urgent: false });
    Alpine.store('outbox', store);
    const net = Alpine.store('net');
    const me = currentUser();

    const offline = () => !navigator.onLine || net.state !== 'ok';
    const mine = () => load().filter((i) => i.user === me);

    function refresh() {
        const removed = purgeExpired();
        const own = mine();
        store.count = own.length;
        if (own.length) {
            const expires = Math.min(...own.map((i) => i.at)) + MAX_AGE_MS;
            store.deadline = clock(expires);
            store.urgent = expires - Date.now() < WARN_MS;
        } else {
            store.deadline = '';
            store.urgent = false;
        }
        if (removed && !own.length) store.message = 'Attendance saved on this device for more than 24 hours was deleted. Please take it again.';
    }

    function queue(form) {
        if (!me) return;
        const items = load();
        items.push({ url: new URL(form.getAttribute('action') || location.href, location.href).href, user: me, label: form.dataset.offlineQueue || 'Form', fields: [...new FormData(form).entries()].filter(([, v]) => typeof v === 'string'), at: Date.now() });
        save(items);
        refresh();
        store.message = 'No connection. Saved on this device and will be sent when the connection returns.';
    }

    async function flush() {
        refresh();
        if (store.sending || offline() || !me) return;
        const items = load();
        const own = items.filter((i) => i.user === me);
        if (!own.length) return;
        store.sending = true;
        const failed = new Set();
        let sent = 0;
        for (const item of own) {
            try {
                const body = new URLSearchParams(item.fields);
                const r = await fetch(item.url, { method: 'POST', body, credentials: 'same-origin', headers: { Accept: 'text/html' } });
                if (r.ok) sent++;
                else if (r.status === 419 || r.status >= 500) failed.add(item.at + item.url); // signed out or server trouble: try later
                // Other 4xx (closed session, invalid data, another day) cannot succeed by retrying: drop it.
            } catch {
                own.slice(own.indexOf(item)).forEach((i) => failed.add(i.at + i.url));
                break;
            }
        }
        // Keep other teachers' drafts untouched (they expire on their own), plus our failed ones.
        const sentKeys = new Set(own.map((i) => i.at + i.url).filter((k) => !failed.has(k)));
        save(load().filter((i) => !(i.user === me && sentKeys.has(i.at + i.url))));
        store.sending = false;
        refresh();
        store.message = store.count ? 'Some saved attendance could not be sent yet. It will try again.' : (sent ? 'Saved attendance was sent.' : '');
    }

    // Capture phase, after idempotency.js added _idem: stop the page submit while offline.
    document.addEventListener('submit', (e) => {
        const form = e.target;
        if (!(form instanceof HTMLFormElement)) return;
        // Reminder before logging out with unsent attendance.
        if (form.matches('[data-logout]') && store.count) {
            confirmEvent(e, {
                title: 'Log out with unsent attendance?',
                body: `You have ${store.count} unsent attendance ${store.count === 1 ? 'record' : 'records'} on this device. They can only be sent by you, and will be deleted after ${store.deadline}.`,
                verb: 'Log out anyway',
            });
            return;
        }
        if (!form.hasAttribute('data-offline-queue') || !offline()) return;
        e.preventDefault();
        e.stopImmediatePropagation();
        queue(form);
    }, true);

    refresh();
    Alpine.effect(() => { if (net.state === 'ok') flush(); });
    window.addEventListener('online', () => setTimeout(flush, 1000));
    setInterval(refresh, 60 * 1000);
    store.flush = flush;
    store.queue = queue;
}
