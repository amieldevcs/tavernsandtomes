<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Guards every page of the admin panel. The flag is read from the database on each request, so taking
 * the access away works at once, also for somebody who is logged in right now.
 */
class EnsureDevUser
{
    /**
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        // The commands page asks for JSON. A redirect to a login page would be no use to it.
        abort_if($request->expectsJson() && ! $request->user()?->is_dev_user, 401);

        // Not Laravel's own "auth" middleware: that one sends guests to the login of the web app.
        if (! $request->user()?->is_dev_user) {
            return redirect()->guest(route('admin.login'));
        }

        return $next($request);
    }
}
