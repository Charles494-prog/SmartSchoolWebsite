<?php

namespace App\Services;

use App\Models\Setting;
use App\Models\User;
use App\Models\VisitorPass;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * Visitor passes: a one-time QR token (only its SHA-256 hash is stored).
 * First scan = IN, the next scan = OUT, then the pass is spent.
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
        $hours = max(1, min(72, (int) ($data['hours'] ?? Setting::get('visitor_pass_hours', 8))));
        $pass = VisitorPass::create([
            'visitor_name' => $data['visitor_name'],
            'purpose' => $data['purpose'],
            'visiting' => $data['visiting'] ?? null,
            'id_presented' => $data['id_presented'] ?? null,
            'token_hash' => self::hash($token),
            'expires_at' => now()->addHours($hours),
            'issued_by' => $by->id,
        ]);

        return [$pass, self::PREFIX.$token];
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
            if ($pass->checked_out_at) {
                return $fail('used', 'This pass was already used to enter and leave.');
            }
            if (! $pass->used_at) {
                if ($pass->expires_at->isPast()) {
                    return $fail('expired', 'This pass expired on '.$pass->expires_at->format('M j, Y').' at '.ampm($pass->expires_at->format('H:i')).'. Issue a new one.');
                }
                $pass->update(['used_at' => now(), 'checked_in_by' => $by->id]);

                return ['ok' => true, 'status' => 'present', 'message' => 'Visitor IN at '.ampm(now()->format('H:i')).'.', 'pass' => $pass];
            }
            if ($pass->used_at->diffInSeconds(now()) < 60) {
                return ['ok' => true, 'status' => 'already', 'message' => 'Already checked in a moment ago.', 'pass' => $pass];
            }
            $pass->update(['checked_out_at' => now(), 'checked_out_by' => $by->id]);

            return ['ok' => true, 'status' => 'out', 'message' => 'Visitor OUT at '.ampm(now()->format('H:i')).'.', 'pass' => $pass];
        });
    }

    /** Manual check-out from the logbook (visitor left without scanning). */
    public static function checkOut(VisitorPass $pass, User $by): bool
    {
        if (! $pass->used_at || $pass->checked_out_at || $pass->revoked_at) {
            return false;
        }

        return $pass->update(['checked_out_at' => now(), 'checked_out_by' => $by->id]);
    }
}
