<?php

namespace App\Http\Controllers;

use App\Models\MobileDevice;
use App\Models\MobileLinkCode;
use App\Models\Setting;
use App\Services\MobileConnect;
use App\Services\MobileHealth;
use App\Support\PhoneAddress;
use App\Support\Qr;
use App\Support\School;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class MobileInviteController extends Controller
{
    public function index()
    {
        return view('admin.mobile-invites', [
            'phone' => PhoneAddress::status(),
            'codes' => $this->waitingCodes()->count(),
            'devices' => $this->connectedPhones()->count(),
        ]);
    }

    public function notice()
    {
        if (! PhoneAddress::canShowQr()) {
            return $this->notReady();
        }

        return Pdf::loadView('pdf.phone-notice', [
            'school' => School::name() ?: 'E-Skwela',
            'address' => School::publicUrl(),
            'qr' => Qr::dataUri(PhoneAddress::appUrl(), 600),
            'wifiOnly' => PhoneAddress::wifiOnly(),
            'audience' => PhoneAddress::audience(),
        ])->setPaper('a4')->stream('e-skwela-on-phones.pdf');
    }

    public function picture()
    {
        if (! PhoneAddress::canShowQr()) {
            return $this->notReady();
        }

        return response(Qr::png(PhoneAddress::appUrl()), 200, [
            'Content-Type' => 'image/png',
            'Content-Disposition' => 'attachment; filename="e-skwela-phone-qr.png"',
            'Cache-Control' => 'no-store',
        ]);
    }

    public function hideCard(Request $request)
    {
        $request->user()->update(['preferences' => ['phone_card_hidden' => true] + ($request->user()->preferences ?? [])]);

        return back()->with('ok', __('mobile.card_hidden'));
    }

    public function useAddress()
    {
        $address = PhoneAddress::suggestion();
        if ($address === null) {
            return back()->with('error', __('mobile.fix_none'));
        }
        $this->saveAddress($address);

        return back()->with('ok', __('mobile.fixed', ['address' => $address]));
    }

    public function settings(Request $request)
    {
        $d = $request->validate(['public_url' => 'nullable|string|max:255'], ['public_url.*' => __('mobile.public_url_wrong')]);
        $address = '';
        if (trim($d['public_url'] ?? '') !== '') {
            ['problem' => $problem, 'address' => $address] = PhoneAddress::read($d['public_url']);
            if ($problem) {
                throw ValidationException::withMessages(['public_url' => __('mobile.public_url_'.$problem)]);
            }
        }
        $this->saveAddress($address);

        return back()->with('ok', __(PhoneAddress::canShowQr() ? 'mobile.saved' : 'mobile.saved_not_ready'));
    }

    public function check()
    {
        return back()->with('mobile_health', MobileHealth::run());
    }

    public function cancelInvites()
    {
        $this->waitingCodes()->get()->each->update(['revoked_at' => now()]);

        return back()->with('ok', __('mobile.cancelled_all'));
    }

    public function disconnectPhones()
    {
        $this->connectedPhones()->get()->each(fn (MobileDevice $device) => MobileConnect::revoke($device, 'admin'));

        return back()->with('ok', __('mobile.disconnected_all'));
    }

    public function link(Request $request)
    {
        abort_unless($request->hasValidSignature(false), 403);

        return view('public.mobile-link', ['school' => School::name() ?: 'E-Skwela']);
    }

    private function saveAddress(string $address): void
    {
        Setting::put('public_url', '');
        if ($address !== '' && School::publicUrl() !== $address) {
            Setting::put('public_url', $address);
        }
    }

    private function notReady()
    {
        return redirect()->route('mobile.invites.index')->with('error', __('mobile.print_blocked'));
    }

    private function waitingCodes(): Builder
    {
        return MobileLinkCode::whereNull('used_at')->whereNull('revoked_at')->where('expires_at', '>', now());
    }

    private function connectedPhones(): Builder
    {
        return MobileDevice::whereNull('revoked_at');
    }
}
