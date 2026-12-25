<?php

namespace App\Http\Controllers;

use App\Models\AccountCharge;
use App\Models\ShopItem;
use App\Models\ShopOrder;
use App\Models\ShopOrderLine;
use App\Models\Student;
use App\Models\User;
use App\Notifications\GeneralNotice;
use App\Services\Billing;
use App\Support\AdminAlerts;
use App\Support\ParentAccess;
use App\Support\Role;
use App\Support\RowLock;
use App\Support\School;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Bookstore: the office posts books, uniforms, merch and souvenirs; families order online.
 * Steps: Ordered → Approved by the bookstore → Paid (online or at the cashier) → Preparing → Ready for release → Completed.
 * An approved order is added to the student's balance as its own line, so it can be paid with (or apart from) tuition.
 */
class ShopController extends Controller
{
    /** Most of one item in a single order line (the stock limit still applies). */
    public const MAX_QTY = 20;

    // ------------------------------------------------------------ office

    public function manage(Request $request)
    {
        return view('shop.manage', [
            'items' => ShopItem::where('is_active', true)->orderBy('category')->orderBy('name')->get(),
            'hidden' => ShopItem::where('is_active', false)->orderBy('name')->get(),
            'orderCounts' => $this->orderFeed()['counts'],
        ]);
    }

    /** Orders panel data (polled every few seconds – no outside services, works on LAN). */
    public function orders(Request $request)
    {
        return response()->json($this->orderFeed());
    }

    private function orderFeed(): array
    {
        $all = ShopOrder::with('lines', 'student', 'charge')->where(fn ($q) => $q->whereNotIn('status', ['released', 'cancelled'])->orWhere('updated_at', '>=', now()->subDays(14)))->latest()->limit(300)->get();
        $tab = fn ($o) => match ($o->shownStatus()) {
            'placed' => 'new', 'approved', 'awaiting' => 'payment', 'paid', 'preparing' => 'prepare', 'ready' => 'release', default => 'done'
        };

        return [
            'counts' => $all->groupBy($tab)->map->count()->all() + ['new' => 0, 'payment' => 0, 'prepare' => 0, 'release' => 0, 'done' => 0],
            'orders' => $all->map(fn ($o) => ['id' => $o->id, 'tab' => $tab($o), 'status' => $o->shownStatus(), 'label' => $o->statusLabel(), 'walk_in' => $o->walk_in,
                'student' => $o->student->full_name, 'summary' => $o->summary(), 'total' => $o->total, 'unpaid' => $o->charge?->remaining() ?? 0, 'note' => $o->note,
                'steps' => collect($o->steps())->map(fn ($s) => ['label' => $s['label'], 'state' => $s['state']])->all(),
                'when' => $o->created_at->format('M j, Y').' '.ampm($o->created_at->format('H:i')), 'canDecline' => in_array($o->status, ['placed', 'approved'], true) && (! $o->charge || $o->charge->paid() == 0)])->values()->all(),
        ];
    }

    public function saveItem(Request $request, ?ShopItem $item = null)
    {
        $d = $request->validate([
            'name' => 'required|max:120', 'category' => ['required', Rule::in(array_keys(ShopItem::CATEGORIES))], 'description' => 'nullable|max:2000',
            'price' => 'required|numeric|min:0|max:1000000', 'sizes' => 'nullable|max:200', 'stock' => 'nullable|integer|min:0', 'image' => 'nullable|image|max:6144', 'is_active' => 'boolean',
        ]);
        $d['sizes'] = filled($d['sizes'] ?? null) ? array_values(array_filter(array_map('trim', explode(',', $d['sizes'])))) : null;
        $d['is_active'] = $request->boolean('is_active', true);
        if ($request->hasFile('image')) {
            $d['image_path'] = $request->file('image')->store('shop', 'local');
        }
        unset($d['image']);
        $item ? $item->update($d) : ShopItem::create($d);

        return redirect()->route('shop.manage')->with('ok', 'Item saved.');
    }

    public function deleteItem(ShopItem $item)
    {
        if (ShopOrderLine::where('shop_item_id', $item->id)->exists()) {
            $item->update(['is_active' => false]);

            return back()->with('ok', $item->name.' is in past orders, so it was archived (hidden) instead of deleted.');
        }
        $item->delete();

        return back()->with('ok', $item->name.' deleted.');
    }

    /**
     * Move an order one step: approve (availability checked) → [family pays] → preparing → ready for release → completed.
     * A new or unpaid order can be declined with a reason. Every change tells the family.
     */
    public function setStatus(Request $request, ShopOrder $order)
    {
        $d = $request->validate(['status' => ['required', Rule::in(['approved', 'preparing', 'ready', 'released', 'cancelled'])], 'reason' => 'nullable|required_if:status,cancelled|max:255'],
            ['reason.required_if' => __('bookstore.err.reason')]);
        $fail = fn (string $key) => back()->with('error', __('bookstore.err.'.$key, ['id' => $order->id]));

        return match ($d['status']) {
            'approved' => $this->approve($order, $fail),
            'preparing' => $this->advance($order, $fail, 'preparing', 'preparing_at', 'preparing', 'not_approved'),
            'ready' => $this->advance($order, $fail, 'ready', 'ready_at', 'ready', 'not_preparing'),
            'released' => $this->advance($order, $fail, 'released', 'completed_at', 'completed', 'not_ready'),
            default => $this->decline($order, $d['reason'], $fail),
        };
    }

    private function approve(ShopOrder $order, callable $fail)
    {
        if ($order->status !== 'placed') {
            return $fail('not_new');
        }
        $en = $order->student->currentEnrollment();
        if (! $en) {
            return $fail('not_enrolled');
        }
        // Availability: every item must still be on sale (its stock was reserved when the order was placed).
        $gone = $order->lines->filter(fn ($l) => ! $l->shop_item_id || ! ShopItem::whereKey($l->shop_item_id)->where('is_active', true)->exists());
        if ($gone->isNotEmpty()) {
            return back()->with('error', __('bookstore.err.unavailable', ['items' => $gone->pluck('name')->implode(', ')]));
        }
        $account = Billing::accountFor($en);
        $approved = RowLock::transaction(function () use ($order, $account) {
            if (RowLock::take($account, $order)->status !== 'placed') {
                return false;
            }
            AccountCharge::create(['student_account_id' => $account->id, 'shop_order_id' => $order->id, 'description' => 'Bookstore order #'.$order->id, 'amount' => $order->total]);
            $order->moveTo('approved', ['approved_at' => now(), 'student_account_id' => $account->id]);

            return true;
        });
        if (! $approved) {
            return $fail('not_new');
        }
        $order->tellFamily('bookstore.notify.approved_title', School::payText('bookstore.notify.approved_body'), ['amount' => Billing::peso($order->total)]);

        return back()->with('ok', __('bookstore.ok.approved', ['id' => $order->id]));
    }

    private function advance(ShopOrder $order, callable $fail, string $to, string $stamp, string $step, string $wrongStep)
    {
        $account = $order->account;
        $problem = RowLock::transaction(function () use ($order, $account, $to, $stamp, $wrongStep) {
            RowLock::take($account, $order);
            if (! $order->canMoveTo($to)) {
                return $wrongStep;
            }
            if (! $order->isPaid()) {
                return 'not_paid';
            }
            $order->moveTo($to, [$stamp => now()]);

            return null;
        });
        if ($problem) {
            return $fail($problem);
        }
        $n = $order->tellFamily('bookstore.notify.'.$step.'_title', 'bookstore.notify.'.$step.'_body');

        return back()->with('ok', __('bookstore.ok.'.$step, ['id' => $order->id, 'n' => $n]));
    }

    private function decline(ShopOrder $order, string $reason, callable $fail)
    {
        $account = $order->account;
        $problem = RowLock::transaction(function () use ($order, $account, $reason) {
            RowLock::take($account, $order);
            if (! $order->canMoveTo('cancelled')) {
                return 'cannot_decline';
            }
            $order->load('charge', 'lines');
            if ($order->charge && $order->charge->paid() > 0) {
                return 'paid_refund';
            }
            $order->charge?->update(['is_void' => true]);   // the ledger posts the reversal; nothing is deleted
            foreach ($order->lines->whereNotNull('shop_item_id')->sortBy('shop_item_id') as $l) {
                ShopItem::whereKey($l->shop_item_id)->whereNotNull('stock')->increment('stock', $l->qty);
            }
            $order->moveTo('cancelled', ['note' => $reason, 'cancelled_at' => now()]);

            return null;
        });
        if ($problem) {
            return $fail($problem);
        }
        $order->tellFamily('bookstore.notify.declined_title', 'bookstore.notify.declined_body', ['reason' => $reason]);

        return back()->with('ok', __('bookstore.ok.declined', ['id' => $order->id]));
    }

    /** Remind the family: pay (if still unpaid) or come claim it (if ready). */
    public function notify(ShopOrder $order)
    {
        if (! in_array($order->status, ['approved', 'preparing', 'ready'], true)) {
            return back()->with('error', __('bookstore.err.cannot_notify', ['id' => $order->id]));
        }
        $n = match (true) {
            $order->status === 'ready' => $order->tellFamilyReady(),
            ! $order->isPaid() => $order->tellFamily('bookstore.notify.pay_title', School::payText('bookstore.notify.pay_body'), ['amount' => Billing::peso($order->charge?->remaining() ?? $order->total)]),
            default => $order->tellFamily('bookstore.notify.preparing_title', 'bookstore.notify.preparing_body'),
        };

        return back()->with('ok', __('bookstore.ok.notified', ['n' => $n]));
    }

    // ------------------------------------------------------------ shopping mode (staff shop for a student at the counter)

    /** As-you-type student picker: only what's needed to pick the right child. */
    public function studentLookup(Request $request)
    {
        $q = trim((string) $request->query('q'));
        if (mb_strlen($q) < 2) {
            return response()->json([]);
        }
        $students = Student::where('status', 'active')
            ->where(fn ($w) => $w->where('last_name', 'like', "%$q%")->orWhere('first_name', 'like', "%$q%")->orWhere('student_no', 'like', "%$q%"))
            ->orderBy('last_name')->orderBy('first_name')->limit(12)->get();

        return response()->json($students->map(function ($s) {
            $e = $s->currentEnrollment();

            return ['id' => $s->id, 'name' => $s->full_name, 'no' => $s->student_no, 'initials' => mb_substr($s->first_name, 0, 1).mb_substr($s->last_name, 0, 1),
                'class' => $e ? $e->gradeLevel->name.($e->section ? ' – '.$e->section->name : '') : 'Not enrolled this year', 'billable' => (bool) $e?->account];
        })->values());
    }

    /** Walk-in checkout: no approval step – the order goes straight to the balance; pay at Finance, then hand it over. */
    public function walkIn(Request $request)
    {
        $d = $request->validate(['student_id' => 'required|integer|exists:students,id'] + $this->cartRules(50),
            ['student_id.required' => 'Pick a student from the list first.', 'student_id.exists' => 'Pick a student from the list first.'] + $this->cartMessages());
        $student = Student::findOrFail($d['student_id']);
        $en = $student->currentEnrollment();
        $account = $en ? Billing::accountFor($en) : null;
        if (! $account) {
            return back()->with('error', $student->full_name.' is not enrolled this school year.');
        }
        $order = RowLock::transaction(function () use ($d, $student, $account, $request) {
            $order = $this->placeOrder($d['cart'], $student, $account, $request->user());
            AccountCharge::create(['student_account_id' => $account->id, 'shop_order_id' => $order->id, 'description' => 'Bookstore order #'.$order->id, 'amount' => $order->total]);
            $order->moveTo('approved', ['walk_in' => true, 'approved_at' => now()]);

            return $order;
        });
        Notification::send(User::whereIn('role', [Role::CASHIER])->where('is_active', true)->get(),
            new GeneralNotice('Bookstore order to pay', 'Walk-in order #'.$order->id.' · '.$student->full_name.' · '.Billing::peso($order->total), route('finance.bookstore', [], false)));

        return redirect()->route('shop.manage')->with('walkin', $order->id);
    }

    public function slip(ShopOrder $order)
    {
        $order->load('lines', 'student');

        return view('shop.slip', ['o' => $order, 'e' => $order->student->currentEnrollment()]);
    }

    /** Finance: bookstore orders billed and not yet paid (walk-ins first). */
    public function awaitingPayment(Request $request)
    {
        $orders = ShopOrder::with('lines', 'student', 'charge')->whereIn('status', ['approved', 'preparing', 'ready'])->latest()->get()
            ->filter(fn ($o) => $o->charge && $o->charge->remaining() > 0)->sortByDesc('walk_in')->values();
        if ($request->expectsJson()) {
            return response()->json(['count' => $orders->count(), 'ids' => $orders->pluck('id')]);
        }

        return view('shop.finance', ['orders' => $orders]);
    }

    public function image(ShopItem $item)
    {
        abort_unless($item->image_path, 404);

        return Storage::disk('local')->response($item->image_path);
    }

    // ------------------------------------------------------------ families

    private function canOrder(User $u, Student $s): bool
    {
        return $u->role === Role::STUDENT ? $s->user_id === $u->id && ParentAccess::studentMayPay($s) : ($u->role === Role::PARENT && ParentAccess::allows($u, $s, 'pay'));
    }

    public function store(Request $request)
    {
        $u = $request->user();
        $kids = $u->role === Role::STUDENT ? Student::where('user_id', $u->id)->get() : $u->children()->get();
        $child = $kids->firstWhere('id', (int) $request->query('child', session('child_id'))) ?? $kids->first();

        return view('shop.store', [
            'items' => ShopItem::where('is_active', true)->orderBy('category')->orderBy('name')->get(),
            'child' => $child, 'children' => $kids,
            'orders' => $child ? ShopOrder::with('lines', 'charge')->where('student_id', $child->id)->latest()->take(10)->get() : collect(),
            'canOrder' => $child && $this->canOrder($u, $child) && $child->currentEnrollment()?->account,
            'maxQty' => self::MAX_QTY,
        ]);
    }

    public function checkout(Request $request, Student $student)
    {
        $u = $request->user();
        abort_unless($this->canOrder($u, $student), 403);
        $account = $student->currentEnrollment()?->account;
        if (! $account) {
            return back()->with('error', __('bookstore.err.no_account'));
        }
        $cart = $request->validate($this->cartRules(30), $this->cartMessages())['cart'];

        $order = RowLock::transaction(fn () => $this->placeOrder($cart, $student, $account, $u));
        AdminAlerts::send('shop_order', User::whereIn('role', [Role::BOOKSTORE, Role::ADMIN])->where('is_active', true)->get(),
            new GeneralNotice('New bookstore order', $student->full_name.' · '.Billing::peso($order->total), route('shop.manage', [], false)));

        // "placed" tells the page to empty the saved bag (it is only emptied once the order really went through).
        return redirect()->route('portal.shop', ['child' => $student->id])->with('ok', __('bookstore.ok.placed', ['id' => $order->id]))->with('placed', $order->id);
    }

    private function cartRules(int $maxLines): array
    {
        return ['cart' => 'required|array|min:1|max:'.$maxLines, 'cart.*.id' => 'required|integer|exists:shop_items,id',
            'cart.*.qty' => 'required|integer|min:1|max:'.self::MAX_QTY, 'cart.*.size' => 'nullable|string|max:20'];
    }

    private function cartMessages(): array
    {
        return ['cart.required' => __('bookstore.err.empty_bag'), 'cart.*.qty.max' => __('bookstore.err.qty_max', ['max' => self::MAX_QTY]),
            'cart.*.qty.min' => __('bookstore.err.qty_min'), 'cart.*.id.exists' => __('bookstore.err.item_gone')];
    }

    private function placeOrder(array $cart, Student $student, $account, User $u): ShopOrder
    {
        $fail = fn ($m) => throw ValidationException::withMessages(['cart' => $m]);
        // The same item can be in the bag more than once (different sizes): the stock check is on the total.
        $wanted = [];
        foreach ($cart as $c) {
            $wanted[$c['id']] = ($wanted[$c['id']] ?? 0) + (int) $c['qty'];
        }
        ksort($wanted);
        foreach ($wanted as $id => $qty) {
            $taken = ShopItem::whereKey($id)->where('is_active', true)->where('stock', '>=', $qty)->decrement('stock', $qty);
            $items[$id] = $item = ShopItem::lockForUpdate()->findOrFail($id);
            if ($taken || ($item->is_active && $item->stock === null)) {
                continue;
            }
            $item->is_active || $fail(__('bookstore.err.inactive', ['item' => $item->name]));
            $fail($item->stock > 0 ? __('bookstore.err.only_left', ['n' => $item->stock, 'item' => $item->name]) : __('bookstore.err.sold_out', ['item' => $item->name]));
        }
        $lines = [];
        foreach ($cart as $c) {
            $item = $items[$c['id']];
            if ($item->sizes && ! in_array($c['size'] ?? null, $item->sizes, true)) {
                $fail(__('bookstore.err.size', ['item' => $item->name]));
            }
            $lines[] = ['shop_item_id' => $item->id, 'name' => $item->name, 'size' => $item->sizes ? $c['size'] : null, 'qty' => (int) $c['qty'], 'price' => $item->price];
        }
        $total = round(collect($lines)->sum(fn ($l) => $l['price'] * $l['qty']), 2);
        $order = ShopOrder::create(['student_id' => $student->id, 'student_account_id' => $account->id, 'ordered_by' => $u->id, 'total' => $total]);
        $order->lines()->createMany($lines);

        return $order;
    }
}
