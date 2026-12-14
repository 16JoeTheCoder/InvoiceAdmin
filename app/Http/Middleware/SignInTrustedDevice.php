<?php

namespace App\Http\Middleware;

use App\Support\TrustedDevices;
use Closure;
use Filament\Facades\Filament;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/**
 * Signs a trusted browser straight in on a page visit, and makes sensitive pages ask for the password
 * when the session was opened that way (no password typed) and it wasn't confirmed in the last 15 minutes.
 */
class SignInTrustedDevice
{
    /** Route names (wildcards allowed) that always need a typed password. */
    public const SENSITIVE = [
        'filament.admin.auth.profile',
        'filament.admin.auth.multi-factor-authentication.*',
        'filament.admin.pages.settings.trusted-devices',
        'filament.admin.pages.settings.modules',
        'filament.admin.pages.backup-manager-page',
        'filament.admin.resources.api-keys.*',
        'filament.admin.resources.users.*',
        'filament.admin.resources.roles.*',
    ];

    public function handle(Request $request, Closure $next): Response
    {
        $auth = Filament::auth();

        if (! $auth->check() && $request->isMethod('GET') && ! $request->cookie(TrustedDevices::SKIP_COOKIE)
            && ($device = TrustedDevices::attempt($request))) {
            $auth->login($device->user);
            $request->session()->regenerate();
            $request->session()->put(TrustedDevices::SESSION, $device->getKey());

            if ($request->routeIs('filament.admin.auth.login')) {
                return redirect()->intended(Filament::getUrl());
            }
        }

        if ($auth->check() && $request->session()->has(TrustedDevices::SESSION) && $request->isMethod('GET')
            && $request->routeIs(...self::SENSITIVE)
            && time() - (int) $request->session()->get('auth.password_confirmed_at', 0) > 900) {
            return redirect()->route('filament.admin.pages.confirm-password', ['return' => Str::after($request->fullUrl(), $request->getSchemeAndHttpHost())]);
        }

        return $next($request);
    }
}
