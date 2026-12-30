<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\Rules\DndSpellResource;
use App\Models\Character;
use App\Models\Rules\DndSpell;
use App\Services\Dnd\Spellcasting;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

/**
 * The spells of a character. Everyone at the table may look; only the player picks, like the rest
 * of the sheet.
 */
class CharacterSpellController extends Controller
{
    // GET /characters/{character}/spells - the numbers, the picks, and every spell the page can show.
    public function index(Character $character): JsonResponse
    {
        Gate::authorize('view', $character);
        $casting = new Spellcasting($character);

        return response()->json([
            'data' => $casting->toArray(),
            'spells' => DndSpellResource::collection($casting->spells()),
        ]);
    }

    // PUT /characters/{character}/spells/{spell} - learn or prepare. Changes answer without the
    // spells themselves: the page has those already, and they are most of the size.
    public function update(Request $request, Character $character, DndSpell $spell): JsonResponse
    {
        Gate::authorize('update', $character);
        $data = $request->validate([
            'class_id' => ['required', 'integer'],
            'is_prepared' => ['sometimes', 'boolean'],
        ]);
        Spellcasting::pick($character, $spell, (int) $data['class_id'], $request->boolean('is_prepared'));

        return $this->state($character);
    }

    // DELETE /characters/{character}/spells/{spell}?class_id=1 - forget, or no longer prepared.
    public function destroy(Request $request, Character $character, DndSpell $spell): JsonResponse
    {
        Gate::authorize('update', $character);
        $classId = $request->validate(['class_id' => ['required', 'integer']])['class_id'];
        $character->spells()->where(['class_id' => $classId, 'spell_id' => $spell->spell_id])->delete();

        return $this->state($character);
    }

    // PUT /characters/{character}/spell-variant - which list, where the subclass has several (the
    // land of a Circle of the Land druid). Brings other spells, so the page loads again after it.
    public function variant(Request $request, Character $character): JsonResponse
    {
        Gate::authorize('update', $character);
        $classId = (int) $request->validate(['class_id' => ['required', 'integer']])['class_id'];
        $casting = (new Spellcasting($character))->class($classId);
        $variant = $request->validate(['variant' => ['required', Rule::in($casting->variants())]])['variant'];

        // Not fillable: this is the only place that sets it, after checking the choice.
        $character->spell_variants = [...$character->spell_variants ?? [], $casting->subclass->slug => $variant];
        $character->save();

        return $this->state($character);
    }

    // PUT /characters/{character}/spell-slots - how many slots of a level are used now.
    public function spendSlots(Request $request, Character $character): JsonResponse
    {
        Gate::authorize('update', $character);
        $data = $request->validate([
            'level' => ['required', 'integer', 'between:1,9'],
            'pact' => ['sometimes', 'boolean'], // the Warlock's own slots
            'used' => ['required', 'integer', 'min:0'],
        ]);
        Spellcasting::spend($character, (int) $data['level'], $request->boolean('pact'), (int) $data['used']);

        return $this->state($character->refresh());
    }

    // DELETE /characters/{character}/spell-slots - every slot is back, as after a long rest.
    public function restoreSlots(Character $character): JsonResponse
    {
        Gate::authorize('update', $character);
        $character->spent_spell_slots = null;
        $character->save();

        return $this->state($character);
    }

    private function state(Character $character): JsonResponse
    {
        return response()->json(['data' => (new Spellcasting($character))->toArray()]);
    }
}
