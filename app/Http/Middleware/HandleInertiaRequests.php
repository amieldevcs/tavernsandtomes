<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Illuminate\Http\Request;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    /**
     * The root template that is loaded on the first page visit.
     *
     * @var string
     */
    protected $rootView = 'admin';

    /**
     * Determine the current asset version.
     */
    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * Define the props that are shared by default.
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        return [
            ...parent::share($request),
            // "Longsword is saved.": shown once, after a change.
            'status' => fn () => $request->hasSession() ? $request->session()->get('status') : null,
            // Only what the panel's header shows, not the whole user. Everything here is readable in
            // the page's source.
            'auth' => [
                'user' => fn () => $request->user()?->only('id', 'name', 'email'),
            ],
        ];
    }
}
