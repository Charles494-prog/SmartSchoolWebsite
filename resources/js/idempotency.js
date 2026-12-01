// Every POST form gets a one-time key on submit (see App\Http\Middleware\Idempotency),
// and its buttons are disabled while the page is saving, so double clicks never save twice.
function newKey() {
    return (crypto.randomUUID ? crypto.randomUUID() : Date.now().toString(36) + Math.random().toString(36).slice(2) + Math.random().toString(36).slice(2));
}

export function initIdempotency() {
    // Capture phase: runs before the stay-on-page (ajax) handler reads the form.
    document.addEventListener('submit', (e) => {
        const form = e.target;
        if (!(form instanceof HTMLFormElement) || (form.getAttribute('method') || 'get').toLowerCase() !== 'post') return;
        let input = form.querySelector('input[name="_idem"]');
        if (!input) {
            input = document.createElement('input');
            input.type = 'hidden';
            input.name = '_idem';
            input.value = newKey();
            form.appendChild(input);
        }
    }, true);
    // Bubble phase, after confirm dialogs had their say: lock buttons of normal (full page) submits.
    document.addEventListener('submit', (e) => {
        const form = e.target;
        if (e.defaultPrevented || !(form instanceof HTMLFormElement) || form.closest('[data-ajax-forms]') || form.target) return;
        form.setAttribute('aria-busy', 'true');
        if (e.submitter) e.submitter.dataset.loading = '1';
        setTimeout(() => form.querySelectorAll('button[type=submit], button:not([type]), input[type=submit]').forEach((b) => { b.disabled = true; }), 0);
    });
    // Coming back with the browser Back button restores the page from cache: unlock it.
    window.addEventListener('pageshow', (e) => {
        if (!e.persisted) return;
        document.querySelectorAll('form[aria-busy]').forEach((f) => f.removeAttribute('aria-busy'));
        document.querySelectorAll('[data-loading]').forEach((b) => delete b.dataset.loading);
        document.querySelectorAll('form button[disabled], form input[type=submit][disabled]').forEach((b) => { if (!b.dataset.keepDisabled) b.disabled = false; });
    });
}
