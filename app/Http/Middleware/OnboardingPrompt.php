<?php

namespace App\Http\Middleware;

use App\Filament\Pages\SetupGuidePage;
use App\Support\Onboarding;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Opens the setup guide once per session on the dashboard while company setup has gaps (admins only). */
class OnboardingPrompt
{
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->isMethod('GET') && $request->routeIs('filament.admin.pages.dashboard')
            && ! $request->session()->has('onboarding.prompted') && SetupGuidePage::canAccess() && ! Onboarding::complete()) {
            $request->session()->put('onboarding.prompted', true);

            return redirect(SetupGuidePage::getUrl());
        }

        return $next($request);
    }
}
