<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Character;
use App\Models\Rules\DndClass;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response;

class CharacterController extends Controller
{
    use ListsRecords;

    public function index(Request $request): Response
    {
        $search = $this->text($request, 'search');
        // By name, not id: Fighter exists once per edition, and the filter means both.
        $classes = DndClass::query()->distinct()->orderBy('class_name')->pluck('class_name')->all();
        $class = $this->choice($request, 'class', $classes);

        $query = Character::query()
            // multiclasses: without them a Paladin 3 / Wizard 2 would look like a Paladin 5.
            ->with(['race', 'dndClass', 'subclass', 'multiclasses.dndClass', 'multiclasses.subclass', 'user:id,name', 'campaign' => fn ($q) => $q->withTrashed()])
            // Diary entries are private to the player. The panel only gets how many there are.
            ->withCount(['items', 'spells', 'notes'])
            ->when($search !== '', fn ($q) => $q->where(fn ($q) => $q
                ->whereLike('character_name', $this->like($search))
                ->orWhereHas('user', fn ($q) => $q->whereLike('name', $this->like($search)))))
            ->when($class !== '', fn ($q) => $q->where(fn ($q) => $q
                ->whereHas('dndClass', fn ($q) => $q->where('class_name', $class))
                ->orWhereHas('multiclasses.dndClass', fn ($q) => $q->where('class_name', $class))));

        return Inertia::render('Characters/Index', [
            ...$this->listing($request, $query, ['created_at', 'character_name', 'level'], 'desc', fn (Character $c) => [
                'id' => $c->id,
                'name' => $c->character_name,
                'picture_url' => $c->profile_picture_path ? Storage::disk('public')->url($c->profile_picture_path) : null,
                'level' => $c->level,
                'race' => $c->race?->race_name,
                'classes' => $c->classLevels()->map(fn (array $e) => [
                    'name' => $e['class']?->class_name, 'subclass' => $e['subclass']?->subclass_name, 'level' => $e['level'],
                ]),
                'alignment' => $c->alignment,
                'abilities' => $c->only(['strength', 'dexterity', 'constitution', 'intelligence', 'wisdom', 'charisma']),
                'hit_points' => ['current' => $c->currentHitPoints(), 'max' => $c->maxHitPoints()],
                'items' => $c->items_count,
                'spells' => $c->spells_count,
                'notes' => $c->notes_count,
                'player' => ['id' => $c->user_id, 'name' => $c->user?->name],
                'campaign' => ['id' => $c->campaign_id, 'name' => $c->campaign?->campaign_name],
                'created_at' => $c->created_at,
            ], ['class' => $class]),
            'classes' => $classes,
        ]);
    }
}
