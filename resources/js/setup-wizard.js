// Setup wizard helpers: typewriter intros, server-side drafts, unsaved-changes dialog.
// No inline handlers (strict CSP); everything is wired through Alpine.data.

const csrf = () => document.querySelector('meta[name="csrf-token"]')?.content ?? document.querySelector('input[name="_token"]')?.value ?? '';

/**
 * Types the given lines once per key per browser session. Screen readers get the
 * full text through a visually hidden copy; the visible copy is aria-hidden.
 */
export function typewriter(lines, key) {
    return {
        lines,
        shown: lines.map(() => ''),
        typing: false,
        timer: null,
        init() {
            let seen = false;
            try {
                seen = sessionStorage.getItem('typed:' + key) === '1';
                sessionStorage.setItem('typed:' + key, '1');
            } catch (e) { /* storage blocked: just type */ }
            const reduce = window.matchMedia?.('(prefers-reduced-motion: reduce)').matches;
            if (seen || reduce) {
                this.finish();
                return;
            }
            this.typing = true;
            let line = 0;
            let ch = 0;
            const step = () => {
                if (!this.typing) return;
                if (line >= this.lines.length) {
                    this.typing = false;
                    return;
                }
                ch++;
                this.shown[line] = this.lines[line].slice(0, ch);
                if (ch >= this.lines[line].length) {
                    line++;
                    ch = 0;
                    this.timer = setTimeout(step, 320);
                    return;
                }
                this.timer = setTimeout(step, 25 + Math.random() * 10); // 25-35 ms per character
            };
            step();
        },
        finish() {
            clearTimeout(this.timer);
            this.typing = false;
            this.shown = [...this.lines];
        },
        destroy() {
            clearTimeout(this.timer);
        },
    };
}

/** Collects named form fields into a plain object (files and passwords left out). */
function formData(form) {
    const out = {};
    for (const el of form.elements) {
        if (!el.name || el.disabled || el.type === 'file' || el.type === 'password' || el.name.startsWith('_')) continue;
        if ((el.type === 'checkbox' || el.type === 'radio') && !el.checked) continue;
        if (el.name.endsWith('[]')) {
            (out[el.name] ??= []).push(el.value);
        } else {
            out[el.name] = el.value;
        }
    }
    return out;
}

function restore(form, data) {
    for (const el of form.elements) {
        if (!el.name || !(el.name in data) || el.type === 'file' || el.type === 'password') continue;
        const v = data[el.name];
        if (el.type === 'checkbox' || el.type === 'radio') {
            el.checked = Array.isArray(v) ? v.includes(el.value) : v === el.value;
        } else if (!Array.isArray(v)) {
            el.value = v;
        }
        el.dispatchEvent(new Event('input', { bubbles: true }));
    }
}

/**
 * Wraps the whole wizard. Keeps a draft on the server while the admin types, and
 * asks before leaving a part with unsaved answers. The dialog is self-contained so it
 * can be swapped for the app-wide ConfirmDialog later.
 */
export function setupWizard({ draftUrl, draft }) {
    return {
        dirty: false,
        leaving: false,
        dialog: false,
        pendingHref: null,
        draftState: '',
        restored: false,
        t: null,
        get form() {
            return document.getElementById('wizard-form');
        },
        init() {
            const form = this.form;
            if (draft && form && draftUrl) {
                restore(form, draft);
                this.dirty = true;
                this.restored = true;
            }
            // Links inside the part's content open in a new tab so the wizard is never lost.
            this.$el.querySelectorAll('[data-wizard-content] a[href]').forEach((a) => {
                if (!a.href.includes('/setup-wizard') && !a.hasAttribute('target')) {
                    a.target = '_blank';
                    a.rel = 'noopener';
                }
            });
            window.addEventListener('beforeunload', (e) => {
                if (this.dirty && !this.leaving) {
                    e.preventDefault();
                    e.returnValue = '';
                }
            });
        },
        changed(e) {
            if (!draftUrl || !e.target.closest('#wizard-form')) return;
            this.dirty = true;
            clearTimeout(this.t);
            this.t = setTimeout(() => this.keepDraft(), 1000);
        },
        async keepDraft() {
            if (!this.form || !draftUrl) return;
            this.draftState = 'Saving draft…';
            try {
                const r = await fetch(draftUrl, {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': csrf() },
                    body: JSON.stringify({ data: formData(this.form) }),
                });
                this.draftState = r.ok ? 'Draft saved' : 'Draft not saved';
            } catch (err) {
                this.draftState = 'Draft not saved, no connection';
            }
        },
        clicked(e) {
            const a = e.target.closest('a[href]');
            if (!a || a.target === '_blank' || e.ctrlKey || e.metaKey || e.shiftKey) return;
            if (this.dirty) {
                e.preventDefault();
                this.pendingHref = a.href;
                this.dialog = true;
                this.$nextTick(() => this.$refs.keep?.focus());
                return;
            }
            this.leaving = true;
        },
        submitted() {
            this.leaving = true;
            this.dirty = false;
        },
        saveAndClose() {
            const form = this.form;
            if (!form) return;
            const close = document.createElement('input');
            close.type = 'hidden';
            close.name = 'close';
            close.value = '1';
            form.appendChild(close);
            this.dialog = false;
            this.submitted();
            form.requestSubmit ? form.requestSubmit() : form.submit();
        },
        async discard() {
            this.dialog = false;
            this.dirty = false;
            this.leaving = true;
            if (draftUrl) {
                try {
                    await fetch(draftUrl, { method: 'DELETE', headers: { Accept: 'application/json', 'X-CSRF-TOKEN': csrf() } });
                } catch (err) { /* draft stays; harmless */ }
            }
            window.location.href = this.pendingHref ?? '/';
        },
        keepEditing() {
            this.dialog = false;
            this.pendingHref = null;
        },
    };
}

export function initSetupWizard(Alpine) {
    Alpine.data('typewriter', typewriter);
    Alpine.data('setupWizard', setupWizard);
}
