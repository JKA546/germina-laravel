<?php

use Illuminate\Support\Facades\Route;

/**
 * Web Root Route
 *
 * When a user opens http://localhost:8000 in their mobile or desktop browser,
 * Laravel renders `welcome.blade.php`, which immediately redirects into the
 * Progressive Web App (`/index.html`) served statically from `public/`.
 */
Route::get('/', function () {
    return view('welcome');
});