<?php

use Illuminate\Support\Facades\Route;

// The admin panel is the only web UI here — the mobile app talks to /api.
// Send the root straight to it instead of Laravel's default welcome page.
Route::redirect('/', '/admin');

// public pages the App Store listing links to; the same text is built into the app
Route::view('privacy', 'legal.privacy');
Route::view('terms', 'legal.terms');
Route::view('support', 'legal.support');
