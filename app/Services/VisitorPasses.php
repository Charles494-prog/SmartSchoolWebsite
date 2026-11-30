<?php

namespace App\Services;

use App\Models\Setting;
use App\Models\User;
use App\Models\VisitorPass;
use App\Models\VisitorPassScan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * Visitor passes: a QR token (only its SHA-256 hash is stored).
 * One-time passes: first scan = IN, the next scan = OUT, then the pass is spent.
 * Timed passes: IN/OUT alternate as often as needed until expires_at.
 * Every movement is appended to visitor_pass_scans; used_at = first IN,
 * checked_out_at = latest OUT (cleared while the visitor is back inside).
 */
class VisitorPasses
{
    public const PREFIX = 'VP-';

    public static function hash(string $token): string
    {
        return hash('sha256', $token);
    }

    /** @return array{0: VisitorPass, 1: string} the pass and the plain QR text (shown once) */
    public static function issue(array $data, User $by): array
    {
        $token = Str::random(40);
        $hours = max(1, min(self::maxHours(), (int) ($data['hours'] ?? Setting::get('visitor_pass_hours', 8))));
        $mode = ($data['mode'] ?? 'once') === 'timed' ? 'timed' : 'once';
        $pass = VisitorPass::create([
            'visitor_name' => $data['visitor_name'],
            'purpose' => $data['purpose'],
            'visiting' => $data['visiting'] ?? null,
            'id_presented' => $data['id_presented'] ?? null,
            'mode' => $mode,
            'token_hash' => self::hash($token),
            'expires_at' => now()->addHours($hours),
            'issued_by' => $by->id,
        ]);

        return [$pass, self::PREFIX.$token];
    }

    /** Longest validity a guard may choose (settings, never above 72 hours). */
    public static function maxHours(): int
    {
        return max(1, min(72, (int) Setting::get('visitor_pass_max_hours', 24)));
    }

    private static function record(VisitorPass $pass, string $direction, User $by): void
    {
        VisitorPassScan::create(['visitor_pass_id' => $pass->id, 'direction' => $direction, 'guard_id' => $by->id, 'scanned_at' => now()]);
    }

    private static function expiredMessage(VisitorPass $pass): string
    {
        return 'This pass expired on '.$pass->expires_at->format('M j, Y').' at '.ampm($pass->expires_at->format('H:i')).'. Issue a new one.';
    }

    /** New token for a pass not yet used; the old QR stops working. */
    public static function reissue(VisitorPass $pass): string
    {
        $token = Str::random(40);
        $pass->update(['token_hash' => self::hash($token)]);

        return self::PREFIX.$token;
    }

    public static function isPassCode(string $code): bool
    {
        return str_starts_with(trim($code), self::PREFIX);
    }

    /** @return array{ok: bool, status: string, message: string, pass: ?VisitorPass} */
    public static function scan(string $code, User $by): array
    {
        $code = trim($code);
        $hash = self::isPassCode($code) ? self::hash(substr($code, strlen(self::PREFIX))) : null;

        return DB::transaction(function () use ($hash, $by) {
            $pass = $hash ? VisitorPass::where('token_hash', $hash)->lockForUpdate()->first() : null;
            $fail = fn (string $status, string $msg) => ['ok' => false, 'status' => $status, 'message' => $msg, 'pass' => $pass];

            if (! $pass) {
                Log::warning('visitor_pass.unknown', ['user_id' => $by->id]);

                return $fail('unknown', 'This visitor pass is not recognized.');
            }
            if ($pass->revoked_at) {
                return $fail('revoked', 'This pass was cancelled. Do not let the visitor in.');
            }
            $now = now();
            $ok = fn (string $status, string $msg) => ['ok' => true, 'status' => $status, 'message' => $msg, 'pass' => $pass];
            $inside = $pass->used_at && ! $pass->checked_out_at;

            if (! $pass->isTimed()) {
                if ($pass->checked_out_at) {
                    return $fail('used', 'This one-time pass was already used to enter and leave.');
                }
                if (! $pass->used_at) {
                    if ($pass->expires_at->isPast()) {
                        return $fail('expired', self::expiredMessage($pass));
                    }
                    $pass->update(['used_at' => $now, 'checked_in_by' => $by->id]);
                    self::record($pass, 'in', $by);

                    return $ok('present', 'Visitor IN at '.ampm($now->format('H:i')).'.');
                }
                if ($pass->used_at->diffInSeconds($now) < 60) {
                    return $ok('already', 'Already checked in a moment ago.');
                }
                $pass->update(['checked_out_at' => $now, 'checked_out_by' => $by->id]);
                self::record($pass, 'out', $by);

                return $ok('out', 'Visitor OUT at '.ampm($now->format('H:i')).'. This one-time pass is now used up.');
            }

            // Timed pass
            if ($inside) {
                $lastIn = $pass->scans()->where('direction', 'in')->latest('scanned_at')->value('scanned_at');
                if ($lastIn && $now->diffInSeconds($lastIn, true) < 60 && ! $pass->expires_at->isPast()) {
                    return $ok('already', 'Already checked in a moment ago.');
                }
                $late = $pass->expires_at->isPast();
                $pass->update(['checked_out_at' => $now, 'checked_out_by' => $by->id]);
                self::record($pass, 'out', $by);

                // Leaving is always recorded, even after expiry, so overstays close properly.
                return $ok($late ? 'overstayed_out' : 'out', $late
                    ? 'Guest overstayed. Visitor OUT at '.ampm($now->format('H:i')).' – overstayed; the pass expired at '.ampm($pass->expires_at->format('H:i')).'.'
                    : 'Visitor OUT at '.ampm($now->format('H:i')).'. Pass works again until '.ampm($pass->expires_at->format('H:i')).'.');
            }
            if ($pass->expires_at->isPast()) {
                return $fail('expired', self::expiredMessage($pass));
            }
            $pass->update(['used_at' => $pass->used_at ?? $now, 'checked_in_by' => $pass->checked_in_by ?? $by->id, 'checked_out_at' => null, 'checked_out_by' => null]);
            self::record($pass, 'in', $by);
            $n = $pass->scans()->where('direction', 'in')->count();

            return $ok('present', 'Visitor IN at '.ampm($now->format('H:i')).($n > 1 ? " (entry {$n})" : '').'. Valid until '.ampm($pass->expires_at->format('H:i')).'.');
        });
    }

    /** Manual check-out from the logbook (visitor left without scanning). */
    public static function checkOut(VisitorPass $pass, User $by): bool
    {
        if (! $pass->used_at || $pass->checked_out_at || $pass->revoked_at) {
            return false;
        }

        return DB::transaction(function () use ($pass, $by) {
            $pass->update(['checked_out_at' => now(), 'checked_out_by' => $by->id]);
            self::record($pass, 'out', $by);

            return true;
        });
    }
}
