<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use App\Models\Concerns\HasSteps;
use App\Notifications\GeneralNotice;
use App\Support\School;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Facades\Notification;

/**
 * A bookstore order. Steps: Ordered (placed) → Approved by the bookstore (approved) → Paid (online or at the cashier,
 * read from the order's charge) → Preparing (preparing) → Ready for release (ready) → Completed (released).
 * A new or unpaid order can be declined with a reason (cancelled).
 */
class ShopOrder extends Model
{
    use Auditable, HasSteps;

    public const TRANSITIONS = ['placed' => ['approved', 'cancelled'], 'approved' => ['preparing', 'cancelled', 'released'], 'preparing' => ['ready', 'released'], 'ready' => ['released'], 'released' => [], 'cancelled' => []];

    public const STEPS = ['ordered', 'approved', 'paid', 'preparing', 'ready', 'completed'];

    /** Short status labels (English; translated through bookstore.status.*). */
    public const STATUSES = ['placed' => 'Waiting for bookstore', 'approved' => 'Approved – please pay', 'preparing' => 'Preparing', 'ready' => 'Ready for release', 'paid' => 'Paid – being prepared', 'released' => 'Completed', 'cancelled' => 'Not accepted'];

    public const SHOWN = ['placed' => 'New', 'approved' => 'Approved – waiting for payment', 'awaiting' => 'Awaiting payment (walk-in)', 'preparing' => 'Preparing', 'ready' => 'Ready for release', 'paid' => 'Paid – prepare it', 'released' => 'Completed', 'cancelled' => 'Not accepted'];

    protected $guarded = ['id'];

    protected $casts = ['total' => 'float', 'walk_in' => 'boolean', 'approved_at' => 'datetime', 'paid_at' => 'datetime', 'preparing_at' => 'datetime',
        'ready_at' => 'datetime', 'completed_at' => 'datetime', 'cancelled_at' => 'datetime'];

    protected function allowsStep(string $from, string $to): bool
    {
        return in_array($to, self::TRANSITIONS[$from] ?? [], true) && ($to !== 'released' || $from === 'ready' || $this->walk_in);
    }

    public function isPaid(): bool
    {
        return $this->charge && $this->charge->remaining() <= 0;
    }

    /** Status as staff see it: an approved order that is paid reads "Paid – prepare it"; unpaid walk-ins read "Awaiting payment". */
    public function shownStatus(): string
    {
        if ($this->status === 'approved' && $this->isPaid()) {
            return 'paid';
        }

        return $this->walk_in && $this->status === 'approved' ? 'awaiting' : $this->status;
    }

    public function statusLabel(): string
    {
        $k = $this->shownStatus();

        return __('bookstore.status.'.$k);
    }

    /**
     * The order's steps for the x-steps component: [label, state (done|current|upcoming|failed), time, note].
     * Payment is read from the charge, so a payment at the cashier or online moves the order forward by itself.
     */
    public function steps(): array
    {
        $paid = $this->status !== 'placed' && $this->status !== 'cancelled' && $this->isPaid();
        $done = [
            'ordered' => true,
            'approved' => in_array($this->status, ['approved', 'preparing', 'ready', 'released'], true),
            'paid' => $paid || ($this->status === 'released'),
            'preparing' => in_array($this->status, ['ready', 'released'], true),
            'ready' => $this->status === 'released',
            'completed' => $this->status === 'released',
        ];
        $times = ['ordered' => $this->created_at, 'approved' => $this->approved_at, 'paid' => $this->paid_at, 'preparing' => $this->preparing_at, 'ready' => $this->ready_at, 'completed' => $this->completed_at];
        $current = $this->status === 'released' ? null : collect(self::STEPS)->first(fn ($s) => ! $done[$s]);
        $steps = [];
        foreach (self::STEPS as $s) {
            $state = $done[$s] ? 'done' : ($s === $current ? 'current' : 'upcoming');
            $note = null;
            if ($this->status === 'cancelled' && $s === $current) {
                $state = 'failed';
                $note = __('bookstore.declined_note', ['reason' => $this->note ?: '–']);
            } elseif ($state === 'current') {
                $note = __($s === 'paid' ? School::payText('bookstore.next.paid') : 'bookstore.next.'.$s);
            }
            $at = $times[$s] ?? null;
            if ($state === 'failed') {
                $at = $this->cancelled_at;
            }
            $steps[] = ['label' => __('bookstore.step.'.$s), 'state' => $state, 'time' => $at ? $at->timezone(config('app.timezone'))->format('M j, Y').' '.ampm($at->timezone(config('app.timezone'))->format('H:i')) : null, 'note' => $note];
        }

        return $steps;
    }

    /** What the family should do now (one plain sentence). */
    public function nextStep(): string
    {
        if ($this->status === 'cancelled') {
            return __('bookstore.next.cancelled');
        }
        if ($this->status === 'released') {
            return __('bookstore.next.done');
        }
        foreach ($this->steps() as $i => $s) {
            if ($s['state'] === 'current') {
                return __(self::STEPS[$i] === 'paid' ? School::payText('bookstore.next.paid') : 'bookstore.next.'.self::STEPS[$i]);
            }
        }

        return '';
    }

    public function lines(): HasMany
    {
        return $this->hasMany(ShopOrderLine::class);
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    public function account(): BelongsTo
    {
        return $this->belongsTo(StudentAccount::class, 'student_account_id');
    }

    public function charge(): HasOne
    {
        return $this->hasOne(AccountCharge::class);
    }

    public function summary(): string
    {
        return $this->lines->map(fn ($l) => $l->name.($l->size ? ' ('.$l->size.')' : '').($l->qty > 1 ? ' ×'.$l->qty : ''))->implode(', ');
    }

    /** The student's own account, their parents' accounts and whoever placed the order. */
    public function family()
    {
        return collect([$this->student->user, $this->ordered_by ? User::find($this->ordered_by) : null])
            ->merge($this->student->guardians()->with('user')->get()->pluck('user'))->filter()->unique('id')->values();
    }

    /** Tell the family about a step change. Returns how many accounts were told. */
    public function tellFamily(string $titleKey, string $bodyKey, array $extra = []): int
    {
        $people = $this->family();
        Notification::send($people, new GeneralNotice(__($titleKey), __($bodyKey, ['id' => $this->id, 'summary' => $this->summary()] + $extra), '/portal/shop'));

        return $people->count();
    }

    /** Paid and ready: tell the family to come get it. */
    public function tellFamilyReady(): int
    {
        return $this->tellFamily('bookstore.notify.ready_title', 'bookstore.notify.ready_body');
    }
}
