<?php

namespace App\Http\Middleware;

use App\Http\Controllers\GoogleAuthController;
use Closure;
use Filament\Auth\MultiFactor\Http\Middleware\EnsureMultiFactorAuthenticationIsEnabled;
use Filament\Facades\Filament;
use Illuminate\Http\Request;

/** Required 2FA set-up applies to password sign-ins only: with "Continue with Google", Google is the second factor. */
class RequireMfaUnlessGoogle extends EnsureMultiFactorAuthenticationIsEnabled
{
    public function handle(Request $request, Closure $next): mixed
    {
        // A Google sign-in restored from the remember cookie has a fresh session without the flag.
        if (Filament::auth()->viaRemember() && filled(Filament::auth()->user()?->google_id)) {
            $request->session()->put(GoogleAuthController::SESSION, true);
        }

        return $request->session()->has(GoogleAuthController::SESSION) ? $next($request) : parent::handle($request, $next);
    }
}
