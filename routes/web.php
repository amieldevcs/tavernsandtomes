<?php

declare(strict_types=1);

use App\Http\Controllers\ProfileController;
use Illuminate\Foundation\Application;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;
use Illuminate\Http\Request;

// The Laravel app has no pages of its own now. Anyone who lands here goes to the Vue app.
Route::get('/', fn () => redirect(config('app.frontend_url')));

// The Laravel docs say apps without views should still define a route named
// "password.reset". We already point reset emails at Vue, so this is a safety
// net that forwards any request that does reach it.
Route::get('/reset-password/{token}', fn (Request $request, string $token) => redirect(
    config('app.frontend_url').'/reset-password?token='.$token.'&email='.urlencode((string) $request->query('email'))
))->name('password.reset');



// require __DIR__.'/auth.php';

require __DIR__.'/admin.php';
