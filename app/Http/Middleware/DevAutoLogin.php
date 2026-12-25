<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class DevAutoLogin
{
    /**
     * Handle an incoming request.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        abort_unless(app()->environment('local'), 403);

        $userId = $request->header('X-Dev-User-Id', config('app.dev_auto_login_user_id'));

        $user = User::find($userId);
        abort_if($user === null, 500, "DevAutoLogin: no user with id {$userId}");

        Auth::setUser($user);

        return $next($request);
    }
}
