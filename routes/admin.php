<?php

declare(strict_types=1);

use App\Http\Controllers\Admin\AuthController;
use App\Http\Controllers\Admin\CampaignController;
use App\Http\Controllers\Admin\CharacterController;
use App\Http\Controllers\Admin\CommandController;
use App\Http\Controllers\Admin\CompendiumController;
use App\Http\Controllers\Admin\DashboardController;
use App\Http\Controllers\Admin\GameSessionController;
use App\Http\Controllers\Admin\HomebrewController;
use App\Http\Controllers\Admin\UserController;
use App\Http\Middleware\EnsureDevUser;
use App\Services\Dnd\GlobalCompendium;
use Illuminate\Support\Facades\Route;

// The admin panel. Loaded from web.php, because it needs the session and CSRF protection.
Route::prefix('dev_admin')->name('admin.')->group(function (): void {
    Route::get('login', [AuthController::class, 'show'])->name('login');
    Route::post('login', [AuthController::class, 'store']);

    // What people made in the web app is read only. Only the global compendium can be changed.
    Route::middleware(EnsureDevUser::class)->group(function (): void {
        Route::get('/', DashboardController::class)->name('dashboard');
        Route::get('users', [UserController::class, 'index'])->name('users.index');
        // At most 18 digits: a longer number doesn't fit the column and would be an error, not a 404.
        Route::get('users/{user}', [UserController::class, 'show'])->where('user', '[0-9]{1,18}')->name('users.show');
        Route::get('campaigns', [CampaignController::class, 'index'])->name('campaigns.index');
        // withTrashed: a deleted campaign can still be opened.
        Route::get('campaigns/{campaign}', [CampaignController::class, 'show'])->withTrashed()->name('campaigns.show');
        Route::get('characters', [CharacterController::class, 'index'])->name('characters.index');
        Route::get('sessions', [GameSessionController::class, 'index'])->name('sessions.index');
        Route::get('homebrew', [HomebrewController::class, 'index'])->name('homebrew.index');

        // items, spells or conditions; anything else is a 404.
        Route::prefix('compendium/{type}')->name('compendium.')->controller(CompendiumController::class)
            // One where() for both: on a group, a second one replaces the first.
            ->where(['type' => implode('|', array_keys(GlobalCompendium::TYPES)), 'id' => '[0-9]{1,18}'])->group(function (): void {
                Route::get('/', 'index')->name('index');
                Route::patch('{id}', 'update')->name('update');
                Route::post('{id}/reset', 'reset')->name('reset');
                Route::delete('{id}', 'destroy')->name('destroy');
            });
        Route::delete('compendium/deleted/{override}', [CompendiumController::class, 'restore'])->whereNumber('override')->name('compendium.restore');
        Route::get('commands', [CommandController::class, 'index'])->name('commands.index');
        Route::post('commands', [CommandController::class, 'run'])->name('commands.run');

        Route::post('logout', [AuthController::class, 'destroy'])->name('logout');
    });
});
