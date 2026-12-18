<?php

use App\Http\Controllers\GoogleAuthController;
use Illuminate\Support\Facades\Route;

// "/" is the Filament dashboard (see AdminPanelProvider). Everything is private: robots.txt + X-Robots-Tag.

// Google sign-in. Both 404 until GOOGLE_CLIENT_ID and GOOGLE_CLIENT_SECRET are set.
Route::middleware('throttle:20,1')->group(function () {
    Route::get('/auth/google/redirect', [GoogleAuthController::class, 'redirect'])->name('kairos.google.redirect');
    Route::get('/auth/google/callback', [GoogleAuthController::class, 'callback'])->name('kairos.google.callback');
});

// One-time first-admin sign-up (token issued by `php artisan kairos:admin-setup-link`).
Route::middleware('throttle:10,1')->group(function () {
    Route::get('/setup/{token}', [App\Http\Controllers\AdminSetupController::class, 'show'])->where('token', '[a-f0-9]{48}');
    Route::post('/setup/{token}', [App\Http\Controllers\AdminSetupController::class, 'store'])->where('token', '[a-f0-9]{48}');
});

// Signed-in printing: template previews and one-PDF print packs.
Route::post('/prefs', App\Http\Controllers\PreferenceController::class)->middleware(['auth', 'throttle:30,1'])->name('kairos.prefs');

Route::middleware(['auth', 'throttle:60,1'])->prefix('print')->group(function () {
    Route::get('templates/{template}', [App\Http\Controllers\DocumentController::class, 'preview'])->name('kairos.templates.preview');
    Route::get('invoices/{invoice}', [App\Http\Controllers\DocumentController::class, 'invoice'])->name('kairos.invoices.print');
});

// The panel used to live under /admin: keep old links and bookmarks working.
Route::get('/admin/{any?}', function (?string $any = null) {
    $query = request()->getQueryString();
    // Leading slashes are stripped so the target can never become "//another-host".
    $path = '/'.ltrim((string) $any, "/\\");

    return new Illuminate\Http\RedirectResponse($path.($query ? "?{$query}" : ''), 301);
})->where('any', '.*');
