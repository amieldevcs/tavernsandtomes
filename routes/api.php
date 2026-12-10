<?php

use App\Http\Controllers\Api\V1\CampaignController;
use App\Http\Controllers\Api\V1\GameSessionController;
use App\Http\Controllers\Api\V1\GameSessionEventController;
use App\Http\Controllers\Api\V1\CurrentCampaignController;
use App\Http\Controllers\Api\V1\CampaignMemberController;
use App\Http\Controllers\Api\V1\StartCampaignController;
use App\Http\Controllers\Api\V1\CampaignInvitationController;
use App\Http\Controllers\Api\V1\InvitationController;
use App\Http\Controllers\Api\V1\NotificationController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use App\Http\Middleware\DevAutoLogin;


$authMiddleware = app()->environment('local') && config('app.dev_auto_login_user_id')
    ? DevAutoLogin::class
    : 'auth:sanctum';

// Route::get('/user', function (Request $request) {
//     return $request->user();
// })->middleware('auth:sanctum');

Route::prefix('v1')->group(function () use($authMiddleware): void {

    Route::get('invitations/{token}', [InvitationController::class, 'show'])
        ->middleware('throttle:30,1');

    Route::middleware($authMiddleware)->group(function (): void {

        // "Who am I?" The Vue app calls this on startup. 200 + JSON means
        // logged in, 401 means not. email_verified_at tells Vue whether to show
        // a "please verify your email" notice.
        Route::get('/user', fn (Request $request) => $request->user()
            ->only(['id', 'name', 'email', 'email_verified_at']));

        Route::get('campaigns/current', [CurrentCampaignController::class, 'show']);
        Route::put('campaigns/current', [CurrentCampaignController::class, 'update']);

        Route::apiResource('campaigns', CampaignController::class);
        Route::get('campaigns/{campaign}/members', [CampaignMemberController::class, 'index']);
        
        Route::post('campaigns/{campaign}/start', StartCampaignController::class);

        // Admin side
        Route::get('campaigns/{campaign}/invitations', [CampaignInvitationController::class, 'index']);
        Route::post('campaigns/{campaign}/invitations', [CampaignInvitationController::class, 'store'])
            ->middleware('throttle:20,60'); // max 20 invite requests per hour per user
        // scopeBindings(): {invitation} is looked up INSIDE this campaign only.
        Route::delete('campaigns/{campaign}/invitations/{invitation}', [CampaignInvitationController::class, 'destroy'])
            ->scopeBindings();

        // Invitee side
        Route::post('invitations/{token}/accept', [InvitationController::class, 'accept']);
        Route::post('invitations/{token}/decline', [InvitationController::class, 'decline']);

        // In-app notifications (Feature 3)
        Route::get('notifications', [NotificationController::class, 'index']);
        Route::post('notifications/read-all', [NotificationController::class, 'readAll']);
        Route::post('notifications/{id}/read', [NotificationController::class, 'read']);

        // shallow(): list/create nest under a campaign, but single-session
        // routes are just /game-sessions/{game_session}.
        Route::apiResource('campaigns.game-sessions', GameSessionController::class)
            ->shallow()
            ->parameters(['sessions' => 'game_session']);

        Route::apiResource('game-sessions.game-session-events', GameSessionEventController::class)
            ->shallow()
            ->parameters(['sessions' => 'game_session', 'events' => 'game_session_events'])
            ->scoped();

    });
});
