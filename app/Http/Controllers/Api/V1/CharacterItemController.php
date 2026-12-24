<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\ItemKind;
use App\Http\Controllers\Controller;
use App\Http\Resources\CharacterSheetResource;
use App\Models\Character;
use App\Models\CharacterItem;
use App\Services\Dnd\StartingEquipment;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

// What a character owns. Both answer with the whole sheet, like CharacterController::update.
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

    // PATCH /characters/{character}/items/{item} - put it on or take it off.
    public function update(Request $request, Character $character, CharacterItem $item): CharacterSheetResource
    {
        Gate::authorize('update', $character);
        $equipped = $request->validate(['is_equipped' => ['required', 'boolean']])['is_equipped'];

        $kind = $item->item->kind;
        if ($equipped && $kind === ItemKind::Other) {
            throw ValidationException::withMessages(['is_equipped' => 'This item can\'t be equipped.']);
        }

        // No check on proficiency: the rules allow wearing it, only with penalties. The sheet warns.
        DB::transaction(function () use ($character, $item, $equipped, $kind): void {
            if ($equipped && $kind === ItemKind::Armor) {
                // One armor and one shield at a time: the new one replaces the old one.
                $isShield = $item->item->category->value === 'shield';
                $character->items()->where('is_equipped', true)
                    ->whereHas('item', fn ($q) => $q->where('kind', ItemKind::Armor)
                        ->where('category', $isShield ? '=' : '!=', 'shield'))
                    ->update(['is_equipped' => false]);
            }
            $item->update(['is_equipped' => $equipped]);
        });

        return CharacterSheetResource::for($character->refresh());
    }
}
