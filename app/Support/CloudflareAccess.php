<?php

namespace App\Support;

use App\Models\CompanySetting;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Cloudflare Access (Zero Trust) in front of the ERP:
 * - verifies the signed Cf-Access-Jwt-Assertion token (RS256 against the team's certs, aud, iss, exp/nbf);
 * - keeps the Access group "erp-users" equal to the emails of active ERP users.
 */
final class CloudflareAccess
{
    public const HEADER = 'Cf-Access-Jwt-Assertion';

    private const LEEWAY = 60;

    public static function ssoEnabled(): bool
    {
        return filled(config('services.cloudflare_access.team_domain')) && filled(config('services.cloudflare_access.aud'));
    }

    public static function syncEnabled(): bool
    {
        $c = config('services.cloudflare_access');

        return filled($c['api_token'] ?? null) && filled($c['account_id'] ?? null) && filled($c['group_id'] ?? null);
    }

    /** The verified email in the request's Access token, or null when there is no valid token. */
    public static function emailFrom(Request $request): ?string
    {
        if (! self::ssoEnabled()) {
            return null;
        }
        $jwt = $request->headers->get(self::HEADER);

        return is_string($jwt) && $jwt !== '' ? self::verify($jwt) : null;
    }

    /** Returns the lower-cased email claim of a valid token, null otherwise. */
    public static function verify(string $jwt): ?string
    {
        $parts = explode('.', $jwt);
        if (count($parts) !== 3) {
            return null;
        }
        [$h, $p, $s] = $parts;
        $header = json_decode(self::b64($h), true);
        $claims = json_decode(self::b64($p), true);
        if (! is_array($header) || ! is_array($claims) || ($header['alg'] ?? null) !== 'RS256' || ! is_string($header['kid'] ?? null)) {
            return null;
        }

        $pem = self::certs()[$header['kid']] ?? null;
        $key = $pem ? openssl_pkey_get_public($pem) : false;
        if (! $key || openssl_verify("$h.$p", self::b64($s), $key, OPENSSL_ALGO_SHA256) !== 1) {
            return null;
        }

        $now = time();
        $aud = (array) ($claims['aud'] ?? []);
        $email = $claims['email'] ?? null;
        if (! in_array(config('services.cloudflare_access.aud'), $aud, true)
            || ($claims['iss'] ?? null) !== 'https://'.config('services.cloudflare_access.team_domain')
            || ! is_int($claims['exp'] ?? null) || $claims['exp'] < $now - self::LEEWAY
            || (isset($claims['nbf']) && $claims['nbf'] > $now + self::LEEWAY)
            || (isset($claims['iat']) && $claims['iat'] > $now + self::LEEWAY)
            || ($claims['type'] ?? 'app') !== 'app'
            || ! is_string($email) || ! filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return null;
        }

        return strtolower($email);
    }

    /** kid => PEM certificate, cached for an hour; refetched once when an unknown kid shows up. */
    public static function certs(): array
    {
        $url = 'https://'.config('services.cloudflare_access.team_domain').'/cdn-cgi/access/certs';
        $fetch = function () use ($url): array {
            try {
                $body = Http::timeout(5)->retry(2, 300, throw: false)->get($url)->json();
            } catch (\Throwable) {
                return [];
            }

            return collect($body['public_certs'] ?? [])->filter(fn ($c) => isset($c['kid'], $c['cert']))->pluck('cert', 'kid')->all();
        };

        $certs = Cache::get('cf_access_certs');
        if (! is_array($certs) || $certs === []) {
            $certs = $fetch();
            if ($certs !== []) {
                Cache::put('cf_access_certs', $certs, 3600);
            }
        }

        return $certs;
    }

    /**
     * Replace the Access group's email list with the active ERP users. Never sends an empty list (that would lock
     * everyone out). Records the outcome on company settings so the Users page can show it.
     */
    public static function syncGroup(): bool
    {
        if (! self::syncEnabled()) {
            return false;
        }
        $c = config('services.cloudflare_access');
        $emails = User::query()->where('active', true)->pluck('email')->map(fn ($e) => strtolower(trim($e)))->filter()->unique()->sort()->values();

        $error = null;
        if ($emails->isEmpty()) {
            $error = 'No active users, so the Cloudflare list was left as it is.';
        } else {
            try {
                $res = Http::withToken($c['api_token'])->timeout(10)->retry(3, 500, throw: false)
                    ->put("https://api.cloudflare.com/client/v4/accounts/{$c['account_id']}/access/groups/{$c['group_id']}", [
                        'name' => $c['group_name'],
                        'include' => $emails->map(fn ($e) => ['email' => ['email' => $e]])->all(),
                    ]);
                if (! $res->successful() || ! $res->json('success')) {
                    $error = 'Cloudflare answered '.$res->status().': '.mb_strimwidth((string) ($res->json('errors.0.message') ?? $res->body()), 0, 180, '…');
                }
            } catch (\Throwable $e) {
                $error = 'Could not reach Cloudflare: '.mb_strimwidth($e->getMessage(), 0, 180, '…');
            }
        }

        if ($error) {
            Log::warning('Cloudflare Access sync failed', ['error' => $error]);
        }
        CompanySetting::current()->forceFill([
            'access_synced_at' => $error ? CompanySetting::current()->access_synced_at : now(),
            'access_sync_error' => $error,
        ])->save();

        return $error === null;
    }

    private static function b64(string $s): string
    {
        return (string) base64_decode(strtr($s, '-_', '+/'), true);
    }
}
