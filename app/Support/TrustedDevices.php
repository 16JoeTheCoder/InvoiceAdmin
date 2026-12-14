<?php

namespace App\Support;

use App\Models\TrustedDevice;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Str;

/**
 * "Trust this device": a random token in an encrypted, httpOnly cookie, stored only as a SHA-256 hash.
 * A trusted browser signs its user in without password or 2FA for 90 days. IP is logged, never used as the gate.
 */
final class TrustedDevices
{
    public const COOKIE = 'kairos_td';

    /** Set on logout so the next visit shows the normal sign-in instead of signing straight back in. */
    public const SKIP_COOKIE = 'kairos_td_skip';

    /** Session key: this session was opened by a trusted device, so sensitive pages ask for the password. */
    public const SESSION = 'auth.trusted_device_id';

    public const DAYS = 90;

    public static function trust(User $user, string $name, Request $request): TrustedDevice
    {
        self::current($request)?->delete(); // re-trusting this browser replaces its old entry
        $token = Str::random(64);

        $device = $user->trustedDevices()->create([
            'name' => Str::limit(trim($name) ?: self::guessName($request), 60, ''),
            'token_hash' => hash('sha256', $token),
            'user_agent' => Str::limit((string) $request->userAgent(), 255, ''),
            'last_ip' => $request->ip(),
            'last_used_at' => now(),
            'expires_at' => now()->addDays(self::DAYS),
        ]);

        Cookie::queue(Cookie::make(self::COOKIE, $token, self::DAYS * 24 * 60, '/', null, $request->isSecure() ?: null, true, false, 'lax'));
        Cookie::queue(Cookie::forget(self::SKIP_COOKIE));

        return $device;
    }

    public static function current(Request $request): ?TrustedDevice
    {
        $token = $request->cookie(self::COOKIE);
        if (! is_string($token) || strlen($token) !== 64) {
            return null;
        }

        return TrustedDevice::query()->with('user')->where('token_hash', hash('sha256', $token))->where('expires_at', '>', now())->first();
    }

    /** The user this browser is trusted for, marking it used; null if none or expired. */
    public static function attempt(Request $request): ?TrustedDevice
    {
        $device = self::current($request);
        if (! $device || ! $device->user) {
            return null;
        }
        $device->forceFill(['last_used_at' => now(), 'last_ip' => $request->ip()])->save();

        return $device;
    }

    public static function revokeAll(User $user): void
    {
        $user->trustedDevices()->delete();
    }

    public static function guessName(Request $request): string
    {
        $ua = (string) $request->userAgent();
        $os = collect(['Windows' => 'Windows', 'Android' => 'Android', 'iPhone' => 'iPhone', 'iPad' => 'iPad', 'Mac OS' => 'Mac', 'Linux' => 'Linux'])
            ->first(fn ($label, $needle) => str_contains($ua, $needle)) ?? 'Device';
        $browser = collect(['Edg/' => 'Edge', 'Firefox/' => 'Firefox', 'Chrome/' => 'Chrome', 'Safari/' => 'Safari'])
            ->first(fn ($label, $needle) => str_contains($ua, $needle)) ?? 'browser';

        return "{$os} · {$browser}";
    }
}
