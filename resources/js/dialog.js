/**
 * One dialog + feedback system for the whole app (replaces native confirm/alert/prompt).
 *
 *   await confirmDialog({ title, body, verb: 'Delete section', tone: 'danger'|'neutral', input: { label, name, required } })
 *     -> true/false, or the typed text (null when cancelled) when `input` is given.
 *   feedback.success('Saved.', { action: { label: 'Undo', run() {} } })   centered, ~2s, aria-live polite
 *   feedback.error('Could not save.', { retry() {}, reference: 'abc123' })  centered, stays until dismissed
 *
 * Declarative: <form data-confirm="Delete this draft?" data-confirm-verb="Delete draft"> (or on a button/link).
 * Optional data-confirm-title, data-confirm-tone="neutral", data-confirm-input="Why?" + data-confirm-input-name="reason".
 * Conditional confirms from Alpine: x-on:submit="cond && confirmEvent($event, { body: '…', verb: '…' })".
 * Markup lives in resources/views/components/feedback.blade.php (localized strings in data-* attributes).
 */
const $ = (id) => document.getElementById(id);
const t = (k, fallback) => $('app-feedback')?.dataset[k] || fallback;
const reduced = () => window.matchMedia('(prefers-reduced-motion: reduce)').matches;

let open = null; // { resolve, input, lastFocus }

function focusables(root) {
    return [...root.querySelectorAll('button, [href], input, textarea, select, [tabindex]:not([tabindex="-1"])')].filter((el) => !el.disabled && !el.closest('[hidden]'));
}

function close(value) {
    const wrap = $('app-dialog');
    if (!open || !wrap) return;
    const { resolve, lastFocus } = open;
    open = null;
    wrap.hidden = true;
    document.documentElement.classList.remove('overflow-hidden');
    lastFocus?.focus?.();
    resolve(value);
}

export function confirmDialog(opts = {}) {
    const wrap = $('app-dialog');
    if (!wrap) return Promise.resolve(opts.input ? null : false);
    if (open) close(opts.input ? null : false);
    const danger = (opts.tone || 'danger') === 'danger';
    $('app-dialog-title').textContent = opts.title || t('confirmTitle', 'Are you sure?');
    $('app-dialog-body').textContent = opts.body || '';
    $('app-dialog-body').hidden = !opts.body;
    const ok = wrap.querySelector('[data-dialog-confirm]');
    ok.textContent = opts.verb || t('continue', 'Continue');
    ok.className = 'btn min-h-11 ' + (danger ? 'btn-danger' : 'btn-primary');
    wrap.querySelector('[data-dialog-cancel]').textContent = opts.cancel || t('cancel', 'Cancel');
    const inWrap = wrap.querySelector('[data-dialog-input]');
    const field = inWrap.querySelector('textarea');
    const err = inWrap.querySelector('[data-dialog-input-error]');
    inWrap.hidden = !opts.input;
    err.hidden = true;
    field.value = '';
    if (opts.input) inWrap.querySelector('span').textContent = opts.input.label || '';
    wrap.hidden = false;
    document.documentElement.classList.add('overflow-hidden');
    return new Promise((resolve) => {
        open = { resolve, input: opts.input, lastFocus: document.activeElement };
        // Safe default: focus Cancel for destructive actions, the field when typing is needed.
        (opts.input ? field : (danger ? wrap.querySelector('[data-dialog-cancel]') : ok)).focus();
    });
}

function accept() {
    if (!open) return;
    if (open.input) {
        const field = $('app-dialog').querySelector('[data-dialog-input] textarea');
        const v = field.value.trim();
        const min = open.input.minlength ?? 3;
        if ((open.input.required ?? true) && v.length < min) {
            const err = $('app-dialog').querySelector('[data-dialog-input-error]');
            err.textContent = t('inputRequired', 'Please type a short reason.');
            err.hidden = false;
            field.focus();
            return;
        }
        close(v);
        return;
    }
    close(true);
}

/** Use from submit or click handlers. Lets the event through once it was confirmed. */
export function confirmEvent(e, opts = {}) {
    const el = opts.el || (e.type === 'submit' ? e.target : e.currentTarget || e.target);
    if (el.dataset.confirmed === '1') { delete el.dataset.confirmed; return true; }
    e.preventDefault();
    e.stopImmediatePropagation();
    const submitter = e.submitter;
    confirmDialog(opts).then((res) => {
        if (res === false || res === null || res === undefined) return;
        if (opts.input?.name) {
            const form = el instanceof HTMLFormElement ? el : el.form;
            const target = form?.elements[opts.input.name];
            if (target) target.value = res;
        }
        el.dataset.confirmed = '1';
        if (el instanceof HTMLFormElement) el.requestSubmit(submitter || undefined);
        else if (el instanceof HTMLAnchorElement) { delete el.dataset.confirmed; location.assign(el.href); }
        else el.click();
    });
    return false;
}

function optsFrom(el) {
    const d = el.dataset;
    return {
        title: d.confirmTitle,
        body: d.confirm,
        verb: d.confirmVerb,
        // Red button only for actions that remove or undo something; everything else is the calm accent.
        tone: d.confirmTone || (/delete|remove|revoke|discard|reset|cancel|void|revers|withdraw|clear|end now|sign out|archive|undo|reshuffle|turn down/i.test(d.confirmVerb || d.confirm || '') ? 'danger' : 'neutral'),
        input: d.confirmInput ? { label: d.confirmInput, name: d.confirmInputName } : null,
    };
}

/* ---------- centered success / error messages ---------- */
let successTimer;
export const feedback = {
    success(text, { action, duration } = {}) {
        const box = $('app-success');
        if (!box || !text) return;
        box.querySelector('[data-text]').textContent = text;
        const btn = box.querySelector('[data-action]');
        btn.hidden = !action;
        btn.onclick = null;
        if (action) {
            btn.textContent = action.label;
            btn.onclick = () => { action.run(); hide(); };
        }
        box.hidden = false;
        box.classList.toggle('feedback-anim', !reduced());
        clearTimeout(successTimer);
        const hide = () => { box.hidden = true; };
        successTimer = setTimeout(hide, duration ?? (action ? 8000 : 2000));
    },
    error(text, { retry, reference } = {}) {
        const box = $('app-error');
        if (!box || !text) return;
        box.querySelector('[data-text]').textContent = text;
        const ref = box.querySelector('[data-reference]');
        ref.hidden = !reference;
        ref.querySelector('code').textContent = reference || '';
        const btn = box.querySelector('[data-retry]');
        btn.hidden = !retry;
        btn.onclick = retry ? () => { box.hidden = true; retry(); } : null;
        box.hidden = false;
        (retry ? btn : box.querySelector('[data-dismiss]')).focus({ preventScroll: true });
    },
    /** Human message for a failed request (status 0 = network). */
    http(status, { retry, reference } = {}) {
        const key = status === 0 ? 'errNetwork' : ({ 403: 'err403', 404: 'err404', 419: 'err419', 429: 'err429', 503: 'err503' }[status] || (status >= 500 ? 'err500' : 'err4xx'));
        feedback.error(t(key, 'Something went wrong. Please try again.'), { retry, reference });
    },
};

/** Shows the server's flash messages (session ok/status/success/error) from #app-flash. */
export function showFlash(root = document) {
    const flash = root.getElementById ? root.getElementById('app-flash') : null;
    if (!flash) return;
    if (flash.dataset.ok) feedback.success(flash.dataset.ok, { duration: flash.dataset.ok.length > 90 ? 6000 : 2000 });
    if (flash.dataset.error) feedback.error(flash.dataset.error);
}

export function initDialog() {
    window.confirmDialog = confirmDialog;
    window.confirmEvent = confirmEvent;
    window.feedback = feedback;

    document.addEventListener('click', (e) => {
        const wrap = $('app-dialog');
        if (wrap && !wrap.hidden) {
            if (e.target.closest('[data-dialog-confirm]')) accept();
            else if (e.target.closest('[data-dialog-cancel]') || e.target.matches('[data-dialog-backdrop]')) close(open?.input ? null : false);
            return;
        }
        if (e.target.closest('#app-error [data-dismiss]')) { $('app-error').hidden = true; return; }
        if (e.target.closest('#app-error [data-copy]')) { navigator.clipboard?.writeText($('app-error').querySelector('[data-reference] code').textContent); return; }
        const el = e.target.closest('button[data-confirm], a[data-confirm], input[type=submit][data-confirm]');
        if (el) confirmEvent(e, { ...optsFrom(el), el });
    }, true);

    // Capture phase: runs before the stay-on-page and double-submit handlers, which skip prevented events.
    document.addEventListener('submit', (e) => {
        const form = e.target;
        if (form instanceof HTMLFormElement && form.hasAttribute('data-confirm')) confirmEvent(e, optsFrom(form));
    }, true);

    document.addEventListener('keydown', (e) => {
        const wrap = $('app-dialog');
        if (!wrap || wrap.hidden) {
            if (e.key === 'Escape' && $('app-error') && !$('app-error').hidden) $('app-error').hidden = true;
            return;
        }
        e.stopPropagation(); // no page shortcuts while the dialog is open
        if (e.key === 'Escape') { e.preventDefault(); e.stopImmediatePropagation(); close(open?.input ? null : false); return; }
        if (e.key === 'Enter' && e.target.tagName === 'TEXTAREA' && !e.shiftKey) { e.preventDefault(); accept(); return; }
        if (e.key === 'Tab') {
            const f = focusables(wrap.querySelector('[role=alertdialog]'));
            if (!f.length) return;
            const first = f[0], last = f[f.length - 1];
            if (e.shiftKey && document.activeElement === first) { e.preventDefault(); last.focus(); }
            else if (!e.shiftKey && document.activeElement === last) { e.preventDefault(); first.focus(); }
        }
    }, true); // capture: page shortcuts (e.g. Esc in Sign mode) must not fire behind the dialog

    showFlash(document);
}
