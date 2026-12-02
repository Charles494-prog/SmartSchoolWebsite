<?php

namespace App\Services;

use App\Models\Setting;
use App\Support\School;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

/**
 * Google sign-in for students (OpenID Connect, authorization code + PKCE + state).
 * The id_token comes straight from Google's token endpoint over TLS, so (OIDC Core 3.1.3.7)
 * its claims iss, aud, exp and email_verified are checked without fetching signing keys.
 */
class GoogleSignIn
{
    public const AUTH_URL = 'https://accounts.google.com/o/oauth2/v2/auth';

    public const TOKEN_URL = 'https://oauth2.googleapis.com/token';

    public const PLACEHOLDER_SUFFIX = '@no-email.invalid';

    public static function enabled(): bool
    {
        return School::allows('google_signin') && Setting::get('google_signin') === '1'
            && (string) Setting::get('google_client_id') !== '' && (string) Setting::get('google_client_secret') !== '';
    }

    public static function redirectUri(): string
    {
        return route('google.callback');
    }

    public static function clientId(): string
    {
        return (string) Setting::get('google_client_id');
    }

    /** @return list<string> */
    public static function domains(): array
    {
        return array_values(array_filter(explode(',', strtolower((string) Setting::get('google_domains')))));
    }

    /** The Google URL plus the state and PKCE verifier to keep in the session. @return array{url:string,state:string,verifier:string} */
    public static function start(): array
    {
        $state = Str::random(40);
        $verifier = Str::random(64);
        $challenge = rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '=');
        $q = [
            'client_id' => self::clientId(), 'redirect_uri' => self::redirectUri(), 'response_type' => 'code',
            'scope' => 'openid email', 'state' => $state, 'code_challenge' => $challenge,
            'code_challenge_method' => 'S256', 'prompt' => 'select_account',
        ];
        if (count(self::domains()) === 1) {
            $q['hd'] = self::domains()[0]; // only a hint; the domain is checked again after sign-in
        }

        return ['url' => self::AUTH_URL.'?'.http_build_query($q), 'state' => $state, 'verifier' => $verifier];
    }

    /**
     * Swaps the code for tokens and checks the id_token.
     *
     * @return array{sub:string,email:string}|string verified claims, or an error key from lang/google.php
     */
    public static function finish(string $code, string $verifier): array|string
    {
        try {
            $secret = Crypt::decryptString((string) Setting::get('google_client_secret'));
        } catch (DecryptException $e) {
            report($e);

            return 'secret'; // e.g. APP_KEY changed: the admin must re-enter the secret
        }
        try {
            $res = Http::asForm()->timeout(10)->post(self::TOKEN_URL, [
                'code' => $code, 'client_id' => self::clientId(), 'client_secret' => $secret,
                'redirect_uri' => self::redirectUri(), 'grant_type' => 'authorization_code', 'code_verifier' => $verifier,
            ]);
        } catch (\Throwable $e) {
            report($e);

            return 'unreachable';
        }
        if (! $res->successful() || ! is_string($res->json('id_token'))) {
            return 'failed';
        }
        $c = self::claims($res->json('id_token'));
        $ok = $c
            && in_array($c['iss'] ?? null, ['https://accounts.google.com', 'accounts.google.com'], true)
            && ($c['aud'] ?? null) === self::clientId()
            && is_numeric($c['exp'] ?? null) && (int) $c['exp'] > time()
            && in_array($c['email_verified'] ?? false, [true, 'true'], true)
            && is_string($c['sub'] ?? null) && $c['sub'] !== '' && is_string($c['email'] ?? null);
        if (! $ok) {
            return 'failed';
        }
        $email = strtolower($c['email']);
        // Email + email_verified alone does not prove Google owns a non-Gmail address; the hd claim does.
        if (self::domains() && (! in_array(Str::after($email, '@'), self::domains(), true)
            || ! in_array(strtolower((string) ($c['hd'] ?? '')), self::domains(), true))) {
            return 'domain';
        }

        return ['sub' => $c['sub'], 'email' => $email];
    }

    private static function claims(string $jwt): ?array
    {
        $parts = explode('.', $jwt);
        if (count($parts) !== 3) {
            return null;
        }
        $json = json_decode((string) base64_decode(strtr($parts[1], '-_', '+/'), true), true);

        return is_array($json) ? $json : null;
    }
}
