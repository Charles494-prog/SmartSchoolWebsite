<?php

namespace App\Support;

use App\Models\Setting;
use App\Models\User;
use App\Notifications\GeneralNotice;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Notification;

/**
 * Section 1.8: what the Superadmin is told about, on which channel, instantly or in a daily summary.
 * Other recipients of the same notice (cashier, registrar, bookstore) are never affected.
 */
class AdminAlerts
{
    /** event => [label, default channel, default delivery]. Defaults are a minimal set: offices handle their own work. */
    public const EVENTS = [
        'payment_proof' => ['A family sent proof of an online payment', 'off', 'digest'],
        'shop_order' => ['A new bookstore order was placed', 'off', 'digest'],
        'fee_paid' => ['A bookstore order or document request was paid', 'off', 'digest'],
    ];

    public const CHANNELS = ['off' => 'Off', 'in_app' => 'In E-Skwela', 'email' => 'In E-Skwela and email'];

    public const DELIVERY = ['instant' => 'Right away', 'digest' => 'Once a day, in one summary'];

    /** @return array{channel: string, delivery: string} */
    public static function pref(string $event): array
    {
        $saved = json_decode((string) Setting::get('admin_alerts'), true) ?: [];
        [, $channel, $delivery] = self::EVENTS[$event] ?? ['', 'off', 'digest'];

        return ['channel' => $saved[$event]['channel'] ?? $channel, 'delivery' => $saved[$event]['delivery'] ?? $delivery];
    }

    public static function rules(): array
    {
        return [
            'alerts' => 'nullable|array',
            'alerts.*.channel' => 'required|in:'.implode(',', array_keys(self::CHANNELS)),
            'alerts.*.delivery' => 'required|in:'.implode(',', array_keys(self::DELIVERY)),
        ];
    }

    public static function save(array $alerts): void
    {
        $clean = [];
        foreach (self::EVENTS as $k => $_) {
            if (isset($alerts[$k])) {
                $clean[$k] = ['channel' => (string) $alerts[$k]['channel'], 'delivery' => (string) $alerts[$k]['delivery']];
            }
        }
        Setting::put('admin_alerts', json_encode($clean + (json_decode((string) Setting::get('admin_alerts'), true) ?: [])));
    }

    /** Sends $notice to $users, applying the Superadmin's preference to admins in the list. */
    public static function send(string $event, iterable $users, GeneralNotice $notice): void
    {
        [$admins, $others] = collect($users)->partition(fn ($u) => $u->role === Role::ADMIN);
        if ($others->isNotEmpty()) {
            Notification::send($others, $notice);
        }
        $pref = self::pref($event);
        if ($admins->isEmpty() || $pref['channel'] === 'off') {
            return;
        }
        if ($pref['delivery'] === 'digest') {
            self::queue($event, $notice->title);

            return;
        }
        Notification::send($admins, new GeneralNotice($notice->title, $notice->body, $notice->url, $pref['channel'] === 'email'));
    }

    private static function queue(string $event, string $title): void
    {
        $q = json_decode((string) Setting::get('admin_digest_queue'), true) ?: [];
        $q[] = ['event' => $event, 'title' => $title, 'at' => now()->toDateTimeString()];
        Setting::put('admin_digest_queue', json_encode(array_slice($q, -500)));
    }

    /** Sends one summary to every active admin and empties the queue. Returns how many items were summarised. */
    public static function sendDigest(): int
    {
        $q = json_decode((string) Setting::get('admin_digest_queue'), true) ?: [];
        if (! $q) {
            return 0;
        }
        $counts = collect($q)->countBy('event');
        $lines = $counts->map(fn ($n, $e) => $n.' × '.(self::EVENTS[$e][0] ?? $e))->values()->implode('; ');
        $mail = $counts->keys()->contains(fn ($e) => self::pref($e)['channel'] === 'email');
        $admins = User::where('role', Role::ADMIN)->where('is_active', true)->get();
        Notification::send($admins, new GeneralNotice('Daily summary', $lines, '/notifications', $mail));
        Setting::put('admin_digest_queue', '');

        return count($q);
    }

    /** @return Collection<string, array{label: string, channel: string, delivery: string}> */
    public static function all(): Collection
    {
        return collect(self::EVENTS)->map(fn ($e, $k) => ['label' => $e[0]] + self::pref($k));
    }
}
