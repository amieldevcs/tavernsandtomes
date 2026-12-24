<?php

namespace App\Http\Resources;

use App\Models\Character;
use App\Models\CharacterItem;
use App\Models\Rules\DndRaceFeature;
use App\Models\Rules\DndSubclassFeature;
use App\Services\Dnd\EquipmentProficiencies;
use Illuminate\Http\Request;

/**
 * Everything CharacterResource sends, plus what only the sheet needs (traits and features,
 * which are long texts). Kept separate so creating a character doesn't return all of that.
 */
class CharacterSheetResource extends CharacterResource
{
    // The way to make one: loads what it reads first.
    public static function for(Character $character): self
    {
        // Load everything the sheet reads up front, so Character::raceTraits() and friends
        // don't trigger one query per relation. Ordered by id = the rules book's order.
        $character->load([
            'race.features' => fn ($q) => $q->orderBy('race_feature_id'),
            'race.parent.features' => fn ($q) => $q->orderBy('race_feature_id'),
            'dndClass.features' => fn ($q) => $q->orderBy('class_feature_id'),
            'subclass.features' => fn ($q) => $q->orderBy('subclass_feature_id'),
            'multiclasses.dndClass.features' => fn ($q) => $q->orderBy('class_feature_id'),
            'multiclasses.subclass.features' => fn ($q) => $q->orderBy('subclass_feature_id'),
            'race.toolGrants',
            'race.parent.toolGrants',
            'dndClass.toolGrants',
            'multiclasses.dndClass.toolGrants',
            'toolChoices',
            'items.item.armorStats',
            'items.item.weaponStats.damageType',
            'items.item.weaponProperties',
            'race.equipmentGrants',
            'race.parent.equipmentGrants',
            'dndClass.equipmentGrants',
            'subclass.equipmentGrants',
            'multiclasses.dndClass.equipmentGrants',
            'multiclasses.subclass.equipmentGrants',
        ]);

        return new self($character);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $proficiencies = new EquipmentProficiencies($this->resource);

        return [
            ...parent::toArray($request),

            // null when the rules data has no value; the sheet then shows a dash.
            'speed' => $this->resource->walkingSpeed(),

            // The player's own maximum, or the standard average until they enter one. "highest" is
            // the limit for entering it. Both null when the rules data has no hit die.
            'max_hit_points' => $this->resource->maxHitPoints(),
            'highest_hit_points' => $this->resource->highestHitPoints(),

            // All classes, the starting one first. "level" is the level in that class; the
            // character's own "level" (above) is the total.
            'classes' => $this->resource->classLevels()->map(fn (array $entry) => [
                'id' => $entry['class']?->class_id,
                'name' => $entry['class']?->class_name,
                'subclass' => $entry['subclass']
                    ? ['id' => $entry['subclass']->subclass_id, 'name' => $entry['subclass']->subclass_name]
                    : null,
                'level' => $entry['level'],
                'hit_die' => $entry['class']?->hit_die,
            ]),

            // Tools from race and class. choose = 0: "tools" is fixed. Otherwise the player picks
            // that many from "options", and "tools" has the picks so far.
            'tool_grants' => $this->resource->toolProficiencies()->map(fn (array $entry) => [
                'id' => $entry['grant']->tool_grant_id,
                'source' => $entry['source'],
                'choose' => $entry['grant']->choose,
                'tools' => $entry['tools'],
                'options' => $entry['options'],
            ]),

            // Armor, shields and weapons, each with the races and classes that give it.
            'equipment_proficiencies' => [
                'armor' => $proficiencies->armor(),
                'weapons' => $proficiencies->weapons(),
            ],

            // In gold pieces; stored in copper like item prices.
            'gold' => $this->resource->money_cp / 100,
            'items' => $this->resource->items->sortBy('item.item_name')->values()->map(fn (CharacterItem $owned) => [
                'id' => $owned->id,
                'name' => $owned->item->item_name,
                'kind' => $owned->item->kind,
                'category' => $owned->item->category,
                'description' => $owned->item->description,
                'quantity' => $owned->quantity,
                'is_equipped' => $owned->is_equipped,
                // null = proficiency doesn't apply (rope).
                'is_proficient' => $proficiencies->covers($owned->item),
                'armor' => ($armor = $owned->item->armorStats) ? [
                    'base_ac' => $armor->base_ac,
                    'max_dex_bonus' => $armor->max_dex_bonus,
                    'strength_required' => $armor->strength_required,
                    'stealth_disadvantage' => $armor->stealth_disadvantage,
                ] : null,
                'weapon' => ($weapon = $owned->item->weaponStats) ? [
                    'damage_dice' => $weapon->damage_dice,
                    'two_handed_damage_dice' => $weapon->two_handed_damage_dice,
                    'damage_type' => $weapon->damageType?->damage_type_name,
                    'properties' => $owned->item->weaponProperties->where('type', 'property')->pluck('property_name')->values(),
                ] : null,
            ]),

            'race_traits' => $this->resource->raceTraits()->map(fn (DndRaceFeature $trait) => [
                'name' => $trait->feature_name,
                'description' => $trait->description,
            ]),

            // Class by class, sorted by level. "source" says whether the class or the subclass gave it.
            'class_features' => $this->resource->featuresGained()->map(fn (array $gained) => [
                'name' => $gained['feature']->feature_name,
                'level' => $gained['feature']->class_level ?? $gained['feature']->subclass_level,
                'class_name' => $gained['class'],
                'source' => $gained['feature'] instanceof DndSubclassFeature ? 'subclass' : 'class',
                'description' => $gained['feature']->description,
            ]),
        ];
    }
}
