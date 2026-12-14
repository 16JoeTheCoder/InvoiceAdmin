<?php

namespace App\Http\Middleware;

use App\Models\User;
use App\Support\CloudflareAccess;
use Closure;
use Filament\Facades\Filament;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Google sign-in through Cloudflare Access: a valid, signed Access token whose email belongs to an active ERP user
 * signs that user straight in (no ERP password or 2FA; Google + Access is the gate). No token, or a bad one,
 * leaves the normal password sign-in untouched. A valid token for an unknown email gets a "not allowed" page.
 */
class SignInWithCloudflareAccess
{
    public const SESSION = 'auth.cf_access_email';

    public function handle(Request $request, Closure $next): Response
    {
        $email = CloudflareAccess::emailFrom($request);
        if ($email === null) {
            return $next($request);
        }

        $auth = Filament::auth();
        $sessionEmail = $request->session()->get(self::SESSION);

        // The Access identity changed under an SSO session (another Google account): start over as the new person.
        if ($auth->check() && $sessionEmail !== null && $sessionEmail !== $email) {
            $auth->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();
        }

        if (! $auth->check()) {
            $user = User::query()->whereRaw('LOWER(email) = ?', [$email])->first();
            if (! $user || ! $user->active) {
                return response()->view('auth.access-denied', ['email' => $email], 403);
            }

            $auth->login($user);
            $request->session()->regenerate();
            $request->session()->put(self::SESSION, $email);

            if ($request->routeIs('filament.admin.auth.login')) {
                return redirect()->intended(Filament::getUrl());
            }
        }

        return $next($request);
    }
}
