<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Login of the admin panel. The same accounts and the same session as the web app; the only extra is
 * that the account must be a dev user.
 */
class AuthController extends Controller
{
    private const MAX_ATTEMPTS = 5; // per minute, the same as the web app's login

    public function show(Request $request): Response|RedirectResponse
    {
        if ($request->user()?->is_dev_user) {
            return redirect()->route('admin.dashboard');
        }

        return Inertia::render('Login', [
            // Locally the cookie is shared with the web app, so somebody can arrive here logged in as a
            // normal player. Tell them why they see a login page.
            'signedInAs' => $request->user()?->email,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $credentials = $request->validate([
            'email' => ['required', 'string', 'email'],
            'password' => ['required', 'string'],
        ]);
        // Emails are stored in lower case (Fortify's lowercase_usernames).
        $credentials['email'] = Str::lower($credentials['email']);

        // Counted here and not with the "throttle" middleware, so the message shows up in the form
        // instead of an error page.
        $key = 'admin-login:'.$credentials['email'].'|'.$request->ip();
        if (RateLimiter::tooManyAttempts($key, self::MAX_ATTEMPTS)) {
            throw ValidationException::withMessages([
                'email' => __('auth.throttle', ['seconds' => RateLimiter::availableIn($key)]),
            ]);
        }

        // attemptWhen: a correct password alone doesn't log anybody in here. A player gets the same
        // message as for a wrong password, so this page never tells which accounts are dev users.
        $ok = Auth::attemptWhen($credentials, fn (User $user): bool => $user->is_dev_user, $request->boolean('remember'));

        if (! $ok) {
            RateLimiter::hit($key);

            throw ValidationException::withMessages(['email' => __('auth.failed')]);
        }

        RateLimiter::clear($key);
        // A new session id after logging in, so an id somebody planted before is worthless.
        $request->session()->regenerate();

        return redirect()->intended(route('admin.dashboard'));
    }

    public function destroy(Request $request): RedirectResponse
    {
        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('admin.login');
    }
}
