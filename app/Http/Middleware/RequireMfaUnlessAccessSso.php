<?php

namespace App\Http\Middleware;

use Closure;
use Filament\Auth\MultiFactor\Http\Middleware\EnsureMultiFactorAuthenticationIsEnabled;
use Illuminate\Http\Request;

/** Required 2FA setup applies to password sign-ins only: a Google sign-in through Cloudflare Access is the second factor. */
class RequireMfaUnlessAccessSso extends EnsureMultiFactorAuthenticationIsEnabled
{
    public function handle(Request $request, Closure $next): mixed
    {
        return $request->session()->has(SignInWithCloudflareAccess::SESSION) ? $next($request) : parent::handle($request, $next);
    }
}
