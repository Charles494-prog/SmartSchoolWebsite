/**
 * Class card outline: drag posts between sections (and drag sections) with the mouse or touch,
 * or use the Move up / Move down buttons (keyboard and screen-reader friendly). "Save order" posts
 * the whole layout as JSON. Markup contract:
 *   [data-outline-group][data-section-id]  one group per section ("" = not in a section), in order
 *   [data-outline-items]                   the list inside a group that holds items
 *   [data-outline-item][data-id]           one post
 */
export default function cardOutline() {
    // Kept outside Alpine state so the DOM node is never wrapped in a reactive proxy; nested x-data scopes
    // (each section has its own) would otherwise see their own element as $root.
    let root = null;

    return {
        init() {
            root = this.$el;
        },

        dirty: false,
        saving: false,
        error: '',
        dragging: null,

        groups() {
            return [...root.querySelectorAll('[data-outline-group]')];
        },

        layout() {
            return this.groups().map((g) => ({
                section: g.dataset.sectionId || null,
                items: [...g.querySelectorAll('[data-outline-item]')].map((i) => Number(i.dataset.id)),
            }));
        },

        start(event) {
            const el = event.target.closest('[data-outline-item],[data-outline-group]');
            if (!el) return;
            this.dragging = el;
            el.classList.add('opacity-50');
            event.dataTransfer.effectAllowed = 'move';
            event.dataTransfer.setData('text/plain', el.dataset.id || el.dataset.sectionId || '');
        },

        over(event) {
            if (!this.dragging) return;
            event.preventDefault();
            const isGroup = this.dragging.hasAttribute('data-outline-group');
            if (isGroup) {
                const target = event.target.closest('[data-outline-group]');
                if (!target || target === this.dragging || !target.dataset.sectionId) return;
                const after = event.clientY > target.getBoundingClientRect().top + target.offsetHeight / 2;
                target.parentNode.insertBefore(this.dragging, after ? target.nextSibling : target);
            } else {
                const list = event.target.closest('[data-outline-group]')?.querySelector('[data-outline-items]');
                if (!list) return;
                const target = event.target.closest('[data-outline-item]');
                if (target && target !== this.dragging) {
                    const after = event.clientY > target.getBoundingClientRect().top + target.offsetHeight / 2;
                    list.insertBefore(this.dragging, after ? target.nextSibling : target);
                } else if (!target) {
                    list.appendChild(this.dragging);
                }
            }
            this.dirty = true;
        },

        end() {
            this.dragging?.classList.remove('opacity-50');
            this.dragging = null;
        },

        /** Keyboard alternative: move a post one step, crossing into the next/previous section at the edges. */
        move(button, dir) {
            const item = button.closest('[data-outline-item]');
            const list = item.parentNode;
            const sibling = dir < 0 ? item.previousElementSibling : item.nextElementSibling;
            if (sibling) {
                list.insertBefore(item, dir < 0 ? sibling : sibling.nextSibling);
            } else {
                const groups = this.groups();
                const next = groups[groups.indexOf(item.closest('[data-outline-group]')) + dir];
                const nextList = next?.querySelector('[data-outline-items]');
                if (!nextList) return;
                dir < 0 ? nextList.appendChild(item) : nextList.prepend(item);
            }
            this.dirty = true;
            this.$nextTick(() => button.focus());
        },

        async save(url, token) {
            this.saving = true;
            this.error = '';
            try {
                const res = await fetch(url, {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': token },
                    body: JSON.stringify({ layout: JSON.stringify(this.layout()) }),
                });
                if (!res.ok) throw new Error(String(res.status));
                this.dirty = false;
            } catch {
                this.error = 'The order was not saved. Check your connection and try again.';
            } finally {
                this.saving = false;
            }
        },
    };
}
