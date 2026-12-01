<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\MobileDevice;
use App\Models\MobileLinkCode;
use App\Models\MobileRefreshToken;
use App\Models\User;
use App\Support\School;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Laravel\Sanctum\PersonalAccessToken;

/**
 * Phase 13 mobile connect: short-lived access tokens, rotating refresh tokens (reuse revokes the
 * whole device family), and hashed one-time linking codes with expiry and an attempt limit.
 */
class MobileConnect
{
    public const ACCESS_MINUTES = 15;

    public const REFRESH_DAYS = 60;

    public const LINK_DAYS = 14;

    public const MAX_ATTEMPTS = 5;

    private const ALPHABET = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789'; // no 0/O/1/I

    public static function hash(string $secret): string
    {
        return hash_hmac('sha256', $secret, (string) config('app.key'));
    }

    /** New device + first token pair. */
    public static function issue(User $user, string $name, ?string $platform = null, ?string $version = null): array
    {
        $device = MobileDevice::create([
            'user_id' => $user->id,
            'name' => mb_substr(strip_tags($name), 0, 100) ?: 'Phone',
            'platform' => $platform ? mb_substr($platform, 0, 20) : null,
            'app_version' => $version ? mb_substr($version, 0, 20) : null,
            'last_seen_at' => now(),
        ]);

        return self::tokensFor($device);
    }

    private static function tokensFor(MobileDevice $device): array
    {
        if ($device->access_token_id) {
            PersonalAccessToken::whereKey($device->access_token_id)->delete();
        }
        $access = $device->user->createToken('device:'.$device->id, ['mobile'], now()->addMinutes(self::ACCESS_MINUTES));
        $refresh = Str::random(64);
        MobileRefreshToken::create(['mobile_device_id' => $device->id, 'token_hash' => self::hash($refresh), 'expires_at' => now()->addDays(self::REFRESH_DAYS)]);
        $device->updateQuietly(['access_token_id' => $access->accessToken->id, 'last_seen_at' => now()]);

        return [
            'token' => $access->plainTextToken,
            'token_type' => 'Bearer',
            'expires_in' => self::ACCESS_MINUTES * 60,
            'refresh_token' => $refresh,
            'device_id' => $device->id,
        ];
    }

    /** Swap a refresh token for a new pair. A refresh token used twice revokes the device. */
    public static function refresh(string $plain): array
    {
        // Revocation must survive the failure, so it is committed before the error is thrown.
        $result = DB::transaction(function () use ($plain) {
            $row = MobileRefreshToken::where('token_hash', self::hash($plain))->lockForUpdate()->with('device.user')->first();
            $fail = fn () => throw ValidationException::withMessages(['refresh_token' => 'Please connect the app again.']);
            if (! $row || ! $row->device || ! $row->device->isActive()) {
                $fail();
            }
            if ($row->used_at) {
                self::revoke($row->device, 'refresh_reuse');
                Log::warning('api.refresh_reuse', ['device_id' => $row->device->id, 'user_id' => $row->device->user_id]);

                return null;
            }
            if ($row->expires_at->isPast() || ! $row->device->user?->is_active) {
                $fail();
            }
            $row->update(['used_at' => now()]);

            return self::tokensFor($row->device);
        });

        return $result ?? throw ValidationException::withMessages(['refresh_token' => 'Please connect the app again.']);
    }

    public static function revoke(MobileDevice $device, string $reason = 'revoked'): void
    {
        if ($device->access_token_id) {
            PersonalAccessToken::whereKey($device->access_token_id)->delete();
        }
        MobileRefreshToken::where('mobile_device_id', $device->id)->whereNull('used_at')->update(['used_at' => now()]);
        if ($device->isActive()) {
            $device->update(['revoked_at' => now(), 'revoked_reason' => $reason, 'access_token_id' => null, 'push_token' => null]);
        }
    }

    /** The device the current bearer token belongs to. */
    public static function deviceForToken(?object $token): ?MobileDevice
    {
        return $token && isset($token->id) ? MobileDevice::where('access_token_id', $token->id)->whereNull('revoked_at')->first() : null;
    }

    /** @return array{0: MobileLinkCode, 1: string} the model and the plain code (shown/printed once). */
    public static function createLinkCode(User $user, ?User $by = null): array
    {
        $secret = '';
        for ($i = 0; $i < 10; $i++) {
            $secret .= self::ALPHABET[random_int(0, strlen(self::ALPHABET) - 1)];
        }
        $code = MobileLinkCode::create(['user_id' => $user->id, 'created_by' => $by?->id, 'code_hash' => self::hash($secret), 'expires_at' => now()->addDays(self::LINK_DAYS)]);

        return [$code, $code->id.'-'.substr($secret, 0, 5).'-'.substr($secret, 5)];
    }

    /** Redeem a linking code: single use, expires, and locks after MAX_ATTEMPTS wrong tries. */
    public static function redeem(string $plain, string $deviceName, ?string $platform = null, ?string $version = null): array
    {
        $fail = fn () => throw ValidationException::withMessages(['code' => 'This code does not work. Ask the school for a new one.']);
        $plain = strtoupper(preg_replace('/\s+/', '', $plain));
        if (! preg_match('/^(\d+)-([A-Z0-9]{5})-?([A-Z0-9]{5})$/', $plain, $m)) {
            $fail();
        }

        // A wrong guess must still count, so the attempt is committed before the error is thrown.
        $result = DB::transaction(function () use ($m, $fail, $deviceName, $platform, $version) {
            $code = MobileLinkCode::whereKey((int) $m[1])->lockForUpdate()->with('user')->first();
            if (! $code || ! $code->isUsable()) {
                $fail();
            }
            if (! hash_equals($code->code_hash, self::hash($m[2].$m[3]))) {
                $code->increment('attempts');

                return null;
            }
            if (! $code->user?->is_active) {
                $fail();
            }
            $tokens = self::issue($code->user, $deviceName, $platform, $version);
            $code->update(['used_at' => now(), 'used_device_id' => $tokens['device_id']]);
            AuditLog::record('login', $code->user, [], ['device' => $deviceName], 'Connected the mobile app with a linking code');

            return $tokens;
        });

        return $result ?? $fail();
    }

    /** Signed link printed as the QR; the app reads server + code from it. */
    public static function linkUrl(string $plain): string
    {
        $path = URL::temporarySignedRoute('mobile.link', now()->addDays(self::LINK_DAYS), ['code' => $plain], false);

        return rtrim(School::publicUrl(), '/').$path;
    }
}
