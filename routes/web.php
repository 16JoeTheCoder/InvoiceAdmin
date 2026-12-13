<?php

use Illuminate\Support\Facades\Route;

// Public front: explains what the site is. Everything under /admin stays private (robots.txt + X-Robots-Tag).
Route::get('/', fn () => response()->view('landing')
    ->header('Link', '</llms.txt>; rel="alternate"; type="text/plain"'))->name('landing');
