<?php

namespace App\Models;

use App\Notifications\GeneralNotice;
use App\Support\AdminAlerts;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PaymentAllocation extends Model
{
    public $timestamps = false;

    protected $guarded = ['id'];

    protected $casts = ['amount' => 'float'];

    /** When a payment finishes paying a document request that is already prepared, tell the registrar it can be released. */
    protected static function booted(): void
    {
        static::created(function (PaymentAllocation $a) {
            if (! $a->account_charge_id) {
                return;
            }
            $order = ShopOrder::with('student')->whereHas('charge', fn ($c) => $c->whereKey($a->account_charge_id))->whereIn('status', ['approved', 'ready'])->first();
            if ($order && $order->isPaid()) {
                AdminAlerts::send('fee_paid', User::whereIn('role', ['bookstore', 'admin'])->where('is_active', true)->get(),
                    new GeneralNotice('Paid – ready for releasing', 'Bookstore order #'.$order->id.' for '.$order->student->full_name.' is paid.', route('shop.manage', [], false)));
                if ($order->status === 'ready') {
                    $order->tellFamilyReady(); // prepared + paid: the family can come now
                }
            }
            $toConfirm = ServiceRequest::with('service', 'student', 'charge')->where('account_charge_id', $a->account_charge_id)->where('status', 'requested')->first();
            if ($toConfirm && $toConfirm->isPaid()) {
                AdminAlerts::send('fee_paid', User::whereIn('role', ['cashier', 'admin'])->where('is_active', true)->get(),
                    new GeneralNotice(__('requests.notify.confirm_title'), __('requests.notify.confirm_body', ['doc' => $toConfirm->service->name, 'name' => $toConfirm->student->full_name]), route('finance.requests', [], false)));
            }
            // Requests from before step tracking may already be with the registrar when they get paid.
            $req = ServiceRequest::with('service', 'student', 'charge')->where('account_charge_id', $a->account_charge_id)->whereIn('status', ['processing', 'ready'])->first();
            if ($req && $req->isPaid()) {
                AdminAlerts::send('fee_paid', User::whereIn('role', ['registrar', 'admin'])->where('is_active', true)->get(),
                    new GeneralNotice('Paid – ready for releasing', $req->service->name.' for '.$req->student->full_name.' is paid.', route('services.manage', ['status' => $req->status], false)));
                if ($req->status === 'ready') {
                    $req->tellFamilyReady(); // papers ready + paid: the family can come now
                }
            }
        });
    }

    public function payment(): BelongsTo
    {
        return $this->belongsTo(Payment::class);
    }
}
