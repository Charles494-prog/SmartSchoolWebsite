<?php

namespace App\Services;

use App\Models\ServiceRequest;
use App\Models\User;
use App\Notifications\GeneralNotice;
use App\Support\Role;
use App\Support\RowLock;
use App\Support\School;
use Illuminate\Support\Facades\Notification;
use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * The document request steps and who may move them:
 * requested (waiting for payment) → paid (finance confirmed, or free) → processing → ready → released.
 * Finance confirms or returns the payment step; the registrar does the rest. Any open step can be declined with a reason;
 * the registrar can send a step back one place (with a reason).
 */
class DocumentRequests
{
    /** action => [from statuses, to status, roles allowed] */
    public const ACTIONS = [
        'confirm_payment' => [['requested'], 'paid', [Role::CASHIER, Role::ADMIN]],
        'start' => [['paid'], 'processing', [Role::REGISTRAR, Role::ADMIN]],
        'ready' => [['processing'], 'ready', [Role::REGISTRAR, Role::ADMIN]],
        'complete' => [['ready'], 'released', [Role::REGISTRAR, Role::ADMIN]],
        'send_back' => [['processing', 'ready'], null, [Role::REGISTRAR, Role::ADMIN]],
        'decline' => [['requested', 'paid', 'processing', 'ready'], 'declined', [Role::CASHIER, Role::REGISTRAR, Role::ADMIN]],
    ];

    /** Who may decline at which step: finance only at the payment step, the registrar after it. */
    private const DECLINE_BY = ['requested' => [Role::CASHIER, Role::ADMIN], 'paid' => [Role::REGISTRAR, Role::ADMIN], 'processing' => [Role::REGISTRAR, Role::ADMIN], 'ready' => [Role::REGISTRAR, Role::ADMIN]];

    public static function allowed(ServiceRequest $r, User $u, string $action): bool
    {
        [$from, , $roles] = self::ACTIONS[$action] ?? [[], null, []];
        if (! in_array($r->status, $from, true) || ! in_array($u->role, $roles, true)) {
            return false;
        }

        return $action !== 'decline' || in_array($u->role, self::DECLINE_BY[$r->status], true);
    }

    /** Move the request one step. Throws 403 for the wrong role, 422 for the wrong order. Returns the flash message. */
    public static function apply(ServiceRequest $r, User $u, string $action, ?string $reason = null): string
    {
        if (! array_key_exists($action, self::ACTIONS)) {
            throw new HttpException(404);
        }
        [$from, , $roles] = self::ACTIONS[$action];
        if (! in_array($u->role, $roles, true) || ($action === 'decline' && isset(self::DECLINE_BY[$r->status]) && ! in_array($u->role, self::DECLINE_BY[$r->status], true))) {
            throw new HttpException(403, __('requests.err.role'));
        }
        if (in_array($action, ['send_back', 'decline'], true) && trim((string) $reason) === '') {
            throw new HttpException(422, __('requests.err.reason'));
        }
        $r->loadMissing('service', 'student', 'charge.account');

        $account = $r->charge?->account;

        return RowLock::transaction(function () use ($r, $account, $u, $action, $reason, $from) {
            RowLock::take($account, $r);
            if (! in_array($r->status, $from, true)) {
                throw new HttpException(422, __('requests.err.order'));
            }
            if ($action === 'decline' && ! in_array($u->role, self::DECLINE_BY[$r->status], true)) {
                throw new HttpException(403, __('requests.err.role'));
            }
            $now = now();
            switch ($action) {
                case 'confirm_payment':
                    if (! $r->charge || ! $r->isPaid()) {
                        throw new HttpException(422, __('requests.err.unpaid'));
                    }
                    $r->moveTo('paid', ['paid_at' => $now, 'paid_by' => $u->id, 'note' => null]);
                    self::tellRegistrar($r, __('requests.notify.paid_staff', ['doc' => $r->service->name, 'name' => $r->student->full_name]));
                    break;
                case 'start':
                    $r->moveTo('processing', ['processing_at' => $now, 'note' => null]);
                    break;
                case 'ready':
                    $r->moveTo('ready', ['ready_at' => $now, 'note' => null]);
                    break;
                case 'complete':
                    $r->moveTo('released', ['released_at' => $now, 'released_by' => $u->id, 'note' => null]);
                    break;
                case 'send_back':
                    [$to, $clear] = $r->status === 'ready' ? ['processing', 'ready_at'] : ['paid', 'processing_at'];
                    $r->moveTo($to, [$clear => null, 'note' => $reason, 'returned_at' => $now]);
                    break;
                case 'decline':
                    if ($r->charge && $r->charge->paid() > 0) {
                        throw new HttpException(422, __('requests.err.refund_first'));
                    }
                    $r->charge?->update(['is_void' => true]);
                    $r->moveTo('declined', ['declined_step' => $r->status, 'declined_at' => $now, 'note' => $reason]);
                    break;
            }
            self::tellFamily($r, $action);

            return __('requests.done.'.$action);
        });
    }

    /** Tell the student and parents what changed and what to do next. */
    public static function tellFamily(ServiceRequest $r, string $action): void
    {
        $doc = $r->service->name;
        $body = __('requests.notify.'.$action, ['doc' => $doc, 'reason' => (string) $r->note]);
        Notification::send($r->family(), new GeneralNotice(__('requests.notify.title', ['doc' => $doc]), $body, route('portal.requests', [], false)));
    }

    public static function tellRegistrar(ServiceRequest $r, string $body): void
    {
        Notification::send(User::whereIn('role', [Role::REGISTRAR, Role::ADMIN])->where('is_active', true)->get(),
            new GeneralNotice(__('requests.notify.staff_title'), $body, route('services.manage', ['status' => $r->status], false)));
    }

    /**
     * The steps for the x-steps component: [label, state, time, note].
     * state is done | current | upcoming | skipped | stopped.
     */
    public static function steps(ServiceRequest $r): array
    {
        $order = ['requested' => 0, 'paid' => 2, 'processing' => 2, 'ready' => 3, 'released' => 5];
        $at = $r->status === 'declined' ? null : $order[$r->status] ?? 0;
        $stoppedAt = $r->status === 'declined' ? ['requested' => 1, 'paid' => 2, 'processing' => 2, 'ready' => 3][$r->declined_step] ?? 1 : null;
        $free = ! $r->account_charge_id;
        $t = fn ($d) => $d ? $d->format('M j, Y').', '.ampm($d->format('H:i')) : null;

        $defs = [
            [__('requests.step.requested'), $r->created_at, null],
            [__('requests.step.payment'), $r->paid_at, $free ? __('requests.no_payment') : null],
            [__('requests.step.processing'), $r->processing_at, null],
            [__('requests.step.ready'), $r->ready_at, null],
            [__('requests.step.released'), $r->released_at, null],
        ];
        $out = [];
        foreach ($defs as $i => [$label, $time, $note]) {
            if ($stoppedAt !== null) {
                $state = $i < $stoppedAt ? 'done' : ($i === $stoppedAt ? 'stopped' : 'upcoming');
            } else {
                $state = $i < $at ? 'done' : ($i === $at ? 'current' : 'upcoming');
            }
            if ($i === 1 && $free && $state === 'done') {
                $state = 'skipped';
            }
            if ($i === 4 && $r->status === 'released') {
                $state = 'done';
            }
            if ($state === 'stopped' || ($state === 'current' && $r->note)) {
                $note = $r->note;
            }
            $out[] = ['label' => $label, 'state' => $state, 'time' => $state === 'done' || $i === 0 ? $t($time) : null, 'note' => $note];
        }

        return $out;
    }

    /** One plain sentence: what the family should do now. */
    public static function nextStep(ServiceRequest $r): string
    {
        return match ($r->status) {
            'requested' => $r->isPaid() ? __('requests.next.wait_finance') : __(School::payText('requests.next.pay'), ['amount' => Billing::peso($r->charge?->remaining() ?? 0)]),
            'paid' => __('requests.next.wait_registrar'),
            'processing' => __('requests.next.processing'),
            'ready' => __('requests.next.pickup'),
            'released' => __('requests.next.done'),
            default => __('requests.next.declined'),
        };
    }
}
