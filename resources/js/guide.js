// "How it works": search, first-week checklist (saved per user) and the "Show me" sidebar spotlight.
export default function guidePage(cfg = {}) {
    return {
        q: '',
        done: cfg.done || [],
        total: cfg.total || 0,
        status: '',
        busy: null,
        spot: null,
        spotMissing: false,
        matches(el) {
            const q = this.q.trim().toLowerCase();
            return !q || (el.dataset.search || '').toLowerCase().includes(q);
        },
        visibleCount() {
            return [...this.$root.querySelectorAll('[data-guide]')].filter((el) => this.matches(el)).length;
        },
        isDone(key) {
            return this.done.includes(key);
        },
        async toggle(key) {
            const next = !this.isDone(key);
            const before = [...this.done];
            this.done = next ? [...this.done, key] : this.done.filter((k) => k !== key);
            this.busy = key;
            try {
                const res = await fetch(cfg.url, {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': cfg.token },
                    body: JSON.stringify({ item: key, done: next }),
                });
                if (!res.ok) throw new Error(String(res.status));
                this.done = (await res.json()).done;
                this.status = cfg.saved;
            } catch {
                this.done = before;
                this.status = cfg.error;
            } finally {
                this.busy = null;
            }
        },
        show(key) {
            this.close();
            const link = document.querySelector(`#app-nav [data-nav-key="${CSS.escape(key)}"]`);
            if (!link) {
                this.spotMissing = true;
                return;
            }
            // Mobile: open the off-canvas menu. Collapsed group: open it.
            const body = document.body;
            if (window.Alpine && body._x_dataStack) window.Alpine.$data(body).menu = true;
            const group = link.closest('[x-data]');
            if (group && group !== body && link.offsetParent === null) {
                group.querySelector('button[aria-expanded]')?.click();
            }
            this.$nextTick(() => {
                link.scrollIntoView({ block: 'center', behavior: 'smooth' });
                link.classList.add('guide-spot');
                link.focus({ preventScroll: true });
                this.spot = link;
            });
        },
        close() {
            this.spotMissing = false;
            if (this.spot) {
                this.spot.classList.remove('guide-spot');
                this.spot = null;
            }
        },
    };
}
