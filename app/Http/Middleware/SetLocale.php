<?php

namespace App\Http\Middleware;

use App\Http\Controllers\PreferenceController;
use App\Models\UiPreference;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
use Symfony\Component\HttpFoundation\Response;

/** Interface language: the user's own choice, else the company default, else English. Documents never read this. */
class SetLocale
{
    public function handle(Request $request, Closure $next): Response
    {
        $locale = $request->user()?->locale;
        if (! $locale) {
            try {
                $locale = Schema::hasTable('ui_preferences') ? UiPreference::current()->locale : null;
            } catch (\Throwable) {
                $locale = null;
            }
        }
        app()->setLocale(in_array($locale, PreferenceController::LOCALES, true) ? $locale : 'en');

        return $next($request);
    }
}
