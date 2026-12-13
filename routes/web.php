<?php

use Illuminate\Support\Facades\Route;

// Public front: explains what the site is. Everything under /admin stays private (robots.txt + X-Robots-Tag).
Route::view('/', 'landing')->name('landing');
