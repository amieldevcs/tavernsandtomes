<?php

declare(strict_types=1);

use App\Http\Controllers\Api\V1\CampaignController;
use App\Http\Controllers\Api\V1\CharacterController;
use App\Http\Controllers\Api\V1\CharacterItemController;
use App\Http\Controllers\Api\V1\CharacterNoteController;
use App\Http\Controllers\Api\V1\CharacterSpellController;
use App\Http\Controllers\Api\V1\GameSessionController;
use App\Http\Controllers\Api\V1\GameSessionEventController;
use App\Http\Controllers\Api\V1\CurrentCampaignController;
use App\Http\Controllers\Api\V1\CampaignGuildController;
use App\Http\Controllers\Api\V1\CampaignMemberController;
use App\Http\Controllers\Api\V1\StartCampaignController;
use App\Http\Controllers\Api\V1\CampaignInvitationController;
use App\Http\Controllers\Api\V1\CompendiumController;
use App\Http\Controllers\Api\V1\InventoryController;
use App\Http\Controllers\Api\V1\InvitationController;
use App\Http\Controllers\Api\V1\LedgerController;
use App\Http\Controllers\Api\V1\NotificationController;
use App\Http\Controllers\Api\V1\SessionLocationController;
use App\Http\Controllers\Api\V1\SessionNpcController;
use App\Http\Controllers\Api\V1\RulesController;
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

        // Guild name + emblem. POST, not PATCH: PHP only reads uploaded files from a POST request.
        Route::post('campaigns/{campaign}/guild', CampaignGuildController::class);

        // Global rules data (races, classes + subclasses) for pickers. ?ruleset=2014|2024
        Route::get('rules/races', [RulesController::class, 'races']);
        Route::get('rules/classes', [RulesController::class, 'classes']);
        Route::get('rules/starting-equipment', [RulesController::class, 'startingEquipment']);

        // Character creation (the step form). Nested under the campaign because a
        // character always plays in one campaign.
        Route::post('campaigns/{campaign}/characters', [CharacterController::class, 'store']);

        // Character sheet. Not nested: a character id is enough, CharacterPolicy checks access.
        Route::get('characters/{character}', [CharacterController::class, 'show']);
        Route::patch('characters/{character}', [CharacterController::class, 'update']);
        // POST, not PATCH: PHP only reads uploaded files from a POST request.
        Route::post('characters/{character}/pictures', [CharacterController::class, 'updatePictures']);

        // What the class gives at the start. Items after that: the inventory routes below.
        Route::post('characters/{character}/starting-equipment', [CharacterItemController::class, 'storeStarting']);

        // Spells: slots, save DC, and which spells the character knows or has prepared.
        Route::prefix('characters/{character}')->controller(CharacterSpellController::class)->group(function (): void {
            Route::get('spells', 'index');
            Route::put('spells/{spell}', 'update');
            Route::delete('spells/{spell}', 'destroy');
            Route::put('spell-variant', 'variant');
            Route::put('spell-slots', 'spendSlots');
            Route::delete('spell-slots', 'restoreSlots');
        });

        // Inventory: the party's items and those of every character.
        Route::get('campaigns/{campaign}/inventory', [InventoryController::class, 'index']);
        Route::post('campaigns/{campaign}/inventory', [InventoryController::class, 'store']);
        Route::prefix('inventory/{owned_item}')->controller(InventoryController::class)->group(function (): void {
            Route::patch('/', 'update');
            Route::delete('/', 'destroy');
            Route::put('slot', 'slot');
            Route::put('attunement', 'attune');
            Route::post('use', 'use');
            Route::post('move', 'move');
            Route::post('sell', 'sell');
        });

        // The compendium as one campaign sees it: shared items, its own versions and homebrew.
        Route::get('campaigns/{campaign}/compendium', [CompendiumController::class, 'index']);
        Route::post('campaigns/{campaign}/compendium', [CompendiumController::class, 'store']);
        Route::prefix('campaigns/{campaign}/compendium/{item}')->controller(CompendiumController::class)
            ->whereNumber('item')->group(function (): void {
                Route::get('/', 'show');
                Route::patch('/', 'update');
                Route::post('image', 'image');
                Route::delete('/', 'destroy');
            });

        // The money of the party and the characters.
        Route::get('campaigns/{campaign}/ledger', [LedgerController::class, 'index']);
        Route::post('campaigns/{campaign}/ledger', [LedgerController::class, 'store']);
        Route::post('campaigns/{campaign}/ledger/transfer', [LedgerController::class, 'transfer']);
        Route::post('campaigns/{campaign}/ledger/exchange', [LedgerController::class, 'exchange']);
        Route::delete('campaigns/{campaign}/ledger/{entry}', [LedgerController::class, 'destroy']);

        // Diary entries: private to the character's player.
        // scoped(): {note} is looked up INSIDE this character only, otherwise 404.
        Route::apiResource('characters.notes', CharacterNoteController::class)
            ->except('show')
            ->scoped();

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

        // Finish Session: marks it done (locked for everyone but admins).
        Route::post('game-sessions/{game_session}/finish', [GameSessionController::class, 'finish']);

        // Session log. Written by hand (not apiResource) because the contract has a
        // non-REST "order" endpoint and uses the short {event} parameter.
        Route::prefix('game-sessions/{game_session}/events')
            ->controller(GameSessionEventController::class)
            ->group(function (): void {
                Route::get('/', 'index');
                Route::post('/', 'store');
                // Registered before {event} so "order" is never mistaken for an event id.
                Route::put('order', 'reorder');
                // scopeBindings(): {event} must be a line of THIS session (looked up through
                // GameSession::events()), otherwise 404.
                Route::patch('{event}', 'update')->scopeBindings();
                Route::delete('{event}', 'destroy')->scopeBindings();
            });

        // NPCs met / in-game locations of a session: list, attach by name, detach.
        // scopeBindings(): {npc} / {location} must already be attached to THIS session
        // (looked up through GameSession::npcs() / locations()), otherwise 404.
        Route::get('game-sessions/{game_session}/npcs', [SessionNpcController::class, 'index']);
        Route::post('game-sessions/{game_session}/npcs', [SessionNpcController::class, 'store']);
        Route::delete('game-sessions/{game_session}/npcs/{npc}', [SessionNpcController::class, 'destroy'])
            ->scopeBindings();

        Route::get('game-sessions/{game_session}/locations', [SessionLocationController::class, 'index']);
        Route::post('game-sessions/{game_session}/locations', [SessionLocationController::class, 'store']);
        Route::delete('game-sessions/{game_session}/locations/{location}', [SessionLocationController::class, 'destroy'])
            ->scopeBindings();

    });
});
