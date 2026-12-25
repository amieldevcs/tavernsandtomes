<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\CharacterSheetResource;
use App\Models\Character;
use App\Services\Dnd\StartingEquipment;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

// The items a character starts with. Everything after that: InventoryController.
class CharacterItemController extends Controller
{
    // POST /characters/{character}/starting-equipment - for a character made without choosing any.
    public function storeStarting(Request $request, Character $character): CharacterSheetResource
    {
        Gate::authorize('update', $character);
        $chosen = $request->validate([
            ...StartingEquipment::rules(),
            'starting_equipment' => ['required', 'array', 'max:20'],
        ])['starting_equipment'];

        DB::transaction(function () use ($character, $chosen): void {
            // Locked, so a double click can't hand everything out twice.
            $locked = Character::lockForUpdate()->findOrFail($character->id);
            if ($locked->items()->exists() || $locked->money_cp > 0) {
                throw ValidationException::withMessages([
                    'starting_equipment' => 'This character already has items.',
                ]);
            }
            $locked->giveStartingEquipment($chosen);
        });

        return CharacterSheetResource::for($character->refresh());
    }
}
