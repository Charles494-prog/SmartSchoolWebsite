// Bookstore grid + bag (students, parents and bookstore staff share it).
// Quantities are capped at stock and at maxQty; the server re-checks both inside a transaction at checkout.
const load = (key) => { try { return JSON.parse(localStorage.getItem(key) || '[]') } catch { return [] } };

export default (items, opts = {}) => ({
    items,
    maxQty: opts.maxQty || 20,
    q: '', cat: '', sort: 'name',
    bag: [],
    pick: {},
    bagOpen: false, sizeFor: null, size: null, busy: false,
    init() {
        // The bag is emptied only after the server confirmed the order (never on submit: emptying it then
        // removed the hidden cart inputs before the browser sent the form, so checkout always failed).
        if (opts.placed) { this.clear(); return }
        if (opts.walkIn) return;
        // Drop items that are no longer sold and keep quantities within what is left.
        const kept = [];
        for (const b of load(opts.key || 'ss.cart')) {
            const it = this.item(b.id);
            const qty = Math.min(Math.floor(Number(b.qty) || 0), this.maxQty);
            if (!it || qty < 1) continue;
            kept.push({ ...b, name: it.name, price: it.price, qty });
            const over = this.left(b.id);
            if (over < 0) kept[kept.length - 1].qty = Math.max(0, qty + over);
        }
        this.bag = kept.filter((b) => b.qty > 0);
        this.save();
    },
    peso(v) { return '₱' + Number(v).toLocaleString('en-PH', { minimumFractionDigits: 2, maximumFractionDigits: 2 }) },
    get shown() {
        const q = this.q.trim().toLowerCase();
        const list = this.items.filter((i) => (!this.cat || i.category === this.cat) && (!q || i.name.toLowerCase().includes(q) || (i.description || '').toLowerCase().includes(q)));
        const by = { name: (a, b) => a.name.localeCompare(b.name), low: (a, b) => a.price - b.price, high: (a, b) => b.price - a.price }[this.sort];
        return list.sort(by);
    },
    item(id) { return this.items.find((i) => i.id === id) },
    inBag(id) { return this.bag.filter((b) => b.id === id).reduce((t, b) => t + b.qty, 0) },
    left(id) { const it = this.item(id); return it && it.stock !== null ? it.stock - this.inBag(id) : Infinity },
    /** How many more of this item can still go in the bag. */
    room(id) { return Math.max(0, Math.min(this.left(id), this.maxQty - this.inBag(id))) },
    pickOf(id) { return Math.max(1, Math.min(this.pick[id] || 1, this.room(id) || 1)) },
    setPick(id, v) { const n = Math.floor(Number(v)) || 1; this.pick[id] = Math.max(1, Math.min(n, this.room(id) || 1)) },
    stockChip(i) {
        if (i.stock === null) return '';
        if (i.stock <= 0) return 'Out of stock';
        return i.stock <= 5 ? 'Only ' + i.stock + ' left' : i.stock + ' in stock';
    },
    add(id, size = null) {
        const it = this.item(id); if (!it || this.room(id) <= 0) return;
        if (it.sizes && it.sizes.length && !size) { this.sizeFor = id; this.size = it.sizes[0]; return }
        const n = Math.min(this.pickOf(id), this.room(id));
        const same = this.bag.find((b) => b.id === id && b.size === size);
        same ? same.qty += n : this.bag.push({ id, name: it.name, price: it.price, size, qty: n });
        this.pick[id] = 1;
        this.sizeFor = null; this.save();
    },
    step(n, d) { const b = this.bag[n]; if (d > 0 && this.room(b.id) <= 0) return; b.qty += d; if (b.qty <= 0) this.bag.splice(n, 1); this.save() },
    remove(n) { this.bag.splice(n, 1); this.save() },
    get count() { return this.bag.reduce((t, b) => t + b.qty, 0) },
    get subtotal() { return this.bag.reduce((t, b) => t + b.qty * b.price, 0) },
    save() { if (opts.walkIn) return; try { localStorage.setItem(opts.key || 'ss.cart', JSON.stringify(this.bag)) } catch { /* private mode: the bag lives for this page only */ } },
    clear() { this.bag = []; this.save() },
});
