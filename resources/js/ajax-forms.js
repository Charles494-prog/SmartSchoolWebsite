/**
 * Stay-on-page actions. Inside <main data-ajax-forms>, POST forms (approve, decline, notify, release…)
 * are sent in the background. The server still answers with its normal redirect; we fetch the page it
 * lands on and morph only the changed parts in place (main content, sidebar badges, toast), so open
 * panels, tabs, scroll position and filters stay as they were. If the action leads to another page,
 * we simply go there. Opt a form out with data-no-ajax.
 */
import { enhanceAll } from './combobox';
import { feedback, showFlash } from './dialog';

const REGIONS = ['app-main', 'app-nav'];

function eligible(form, submitter) {
    if (!(form instanceof HTMLFormElement) || !form.closest('[data-ajax-forms]')) return false;
    if (form.hasAttribute('data-no-ajax') || form.target || (submitter && submitter.formTarget)) return false;
    if ((submitter?.getAttribute('formmethod') || form.getAttribute('method') || 'get').toLowerCase() !== 'post') return false;
    return true;
}

async function send(form, submitter) {
    // read the attribute, not the action property: a field named "action" (used by many step buttons) shadows that property
    const action = new URL(submitter?.getAttribute('formaction') || form.getAttribute('action') || location.href, location.href).href;
    const body = new FormData(form, submitter || undefined);
    const buttons = [...form.querySelectorAll('button, input[type=submit]')];
    buttons.forEach((b) => { b.dataset.wasDisabled = b.disabled ? '1' : ''; b.disabled = true; });
    form.setAttribute('aria-busy', 'true');
    try {
        const res = await fetch(action, { method: 'POST', body, credentials: 'same-origin', headers: { 'X-Requested-With': 'XMLHttpRequest', Accept: 'text/html' } });
        const reference = res.headers.get('X-Request-Id') || '';
        // 422 comes back as a redirect to the form page (field errors render inline), so any error status here is real.
        if (!res.ok) { feedback.http(res.status, { retry: res.status >= 500 || res.status === 429 ? () => send(form, submitter) : null, reference }); return; }
        const type = res.headers.get('content-type') || '';
        const landed = new URL(res.url, location.href);
        if (!type.includes('text/html')) { location.assign(res.url); return; }
        if (landed.pathname !== location.pathname) { location.assign(landed.href); return; }
        const doc = new DOMParser().parseFromString(await res.text(), 'text/html');
        for (const id of REGIONS) {
            const now = document.getElementById(id);
            const next = doc.getElementById(id);
            if (now && next) window.Alpine.morph(now, next, { key: (el) => el.id || el.dataset?.key });
        }
        // The trash undo bar is replaced, not morphed: a morph would keep the old bar's hidden state.
        const toasts = document.getElementById('app-toasts');
        const newToasts = doc.getElementById('app-toasts');
        if (toasts && newToasts) toasts.innerHTML = newToasts.innerHTML;
        showFlash(doc);
        enhanceAll();
        // Forms that showed a "Saving…" state get their buttons back.
        document.querySelectorAll('[x-data]').forEach((el) => {
            const d = el._x_dataStack?.[0];
            if (d && Object.prototype.hasOwnProperty.call(d, 'busy')) d.busy = false;
        });
        // Parts drawn from JSON (e.g. the bookstore orders panel) refresh themselves on this event.
        window.dispatchEvent(new CustomEvent('ajax-done', { detail: { doc } }));
        if (landed.search !== location.search) history.replaceState(history.state, '', landed.href);
    } catch {
        // Network hiccup: nothing was saved. Say so in plain words and offer to send it again.
        feedback.http(0, { retry: () => send(form, submitter) });
        return;
    } finally {
        form.removeAttribute('aria-busy');
        buttons.forEach((b) => { if (b.isConnected) b.disabled = b.dataset.wasDisabled === '1'; });
    }
}

export function initAjaxForms() {
    // Bubble phase, so confirm dialogs (x-on:submit / data-confirm) that call preventDefault() win.
    document.addEventListener('submit', (e) => {
        if (e.defaultPrevented || !eligible(e.target, e.submitter)) return;
        e.preventDefault();
        send(e.target, e.submitter);
    });
}
