<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\Rules\DndClassResource;
use App\Http\Resources\Rules\DndRaceResource;
use App\Models\Character;
use App\Models\Rules\DndClass;
use App\Models\Rules\DndRace;
use App\Services\Dnd\StartingEquipment;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Validation\Rule;

/**
 * Read-only lists of the global rules data, for pickers like character creation.
 *
 * Any logged-in user may read them (no policy): it's the same public rules for everyone.
 * Lists are small (under ~100 rows each), so they're sent whole, unpaginated, and the web app
 * searches them locally: no request per keystroke.
 */
class RulesController extends Controller
{
    // GET /rules/races?ruleset=2014 - only races a player can pick (not group rows like "Dwarf").
    public function races(Request $request): AnonymousResourceCollection
    {
        $ruleset = $this->ruleset($request);

        return DndRaceResource::collection(
            DndRace::query()
                ->where('ruleset', $ruleset)
                ->selectable()
                ->orderBy('race_name')
                ->get()
        );
    }

    // GET /rules/classes?ruleset=2014 - every class with its subclasses nested, so the web app
    // can filter subclasses by the chosen class without a second request. Also nests the
    // class's LEVEL 1 features: what a new character actually starts with, shown on the class
    // picker. Only level 1 keeps the list small (about 60 rows across all classes).
    public function classes(Request $request): AnonymousResourceCollection
    {
        $ruleset = $this->ruleset($request);

        return DndClassResource::collection(
            DndClass::query()
                ->where('ruleset', $ruleset)
                // with(): load all subclasses in one extra query instead of one per class.
                ->with([
                    'subclasses' => fn ($q) => $q->orderBy('subclass_name'),
                    // A constrained eager load: still one query for all classes, filtered to level 1.
                    // Ordered by id = the order the rules book (and the seeder) lists them.
                    'features' => fn ($q) => $q->where('class_level', 1)->orderBy('class_feature_id'),
                ])
                ->orderBy('class_name')
                ->get()
        );
    }

    // GET /rules/starting-equipment?class_id=1&race_id=2&subclass_id=3 - what a class starts with.
    // Race and subclass matter for "if proficient" options: a Dwarf Cleric may take a warhammer.
    public function startingEquipment(Request $request): JsonResponse
    {
        $ids = $request->validate([
            'class_id' => ['required', 'integer', Rule::exists('dnd_classes', 'class_id')],
            'race_id' => ['nullable', 'integer', Rule::exists('dnd_races', 'race_id')],
            'subclass_id' => ['nullable', 'integer', Rule::exists('dnd_subclasses', 'subclass_id')
                ->where('class_id', (int) $request->input('class_id'))],
        ]);

        // Never saved: it only carries the three ids to the rules.
        $starting = new StartingEquipment(new Character($ids));

        // pack_items: what a player can add when they change a pack's contents.
        return response()->json(['data' => $starting->choices(), 'pack_items' => $starting->packItems()]);
    }

    // Same choices as campaigns.ruleset. A bad value is a 422, not an empty list, so a typo
    // in the client is noticed.
    private function ruleset(Request $request): string
    {
        return $request->validate([
            'ruleset' => ['required', Rule::in(['2014', '2024'])],
        ])['ruleset'];
    }
}
