<?php

use Illuminate\Support\Facades\Route;

// Public front: explains what the site is. Everything under /admin stays private (robots.txt + X-Robots-Tag).
Route::get('/', fn () => response()->view('landing')
    ->header('Link', '</llms.txt>; rel="alternate"; type="text/plain"'))->name('landing');

// One-time first-admin sign-up (token issued by `php artisan kairos:admin-setup-link`).
Route::middleware('throttle:10,1')->group(function () {
    Route::get('/setup/{token}', [App\Http\Controllers\AdminSetupController::class, 'show'])->where('token', '[a-f0-9]{48}');
    Route::post('/setup/{token}', [App\Http\Controllers\AdminSetupController::class, 'store'])->where('token', '[a-f0-9]{48}');
});

// Signed-in printing: template previews and one-PDF print packs.
Route::post('/admin/prefs', App\Http\Controllers\PreferenceController::class)->middleware(['auth', 'throttle:30,1'])->name('kairos.prefs');

Route::middleware(['auth', 'throttle:60,1'])->prefix('admin/print')->group(function () {
    Route::get('templates/{template}', [App\Http\Controllers\DocumentController::class, 'preview'])->name('kairos.templates.preview');
    Route::get('invoices/{invoice}', [App\Http\Controllers\DocumentController::class, 'invoice'])->name('kairos.invoices.print');
});
