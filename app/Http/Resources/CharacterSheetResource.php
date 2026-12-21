<?php

namespace App\Http\Resources;

use App\Models\Rules\DndRaceFeature;
use App\Models\Rules\DndSubclassFeature;
use Illuminate\Http\Request;

/**
 * Everything CharacterResource sends, plus what only the sheet needs (traits and features,
 * which are long texts). Kept separate so creating a character doesn't return all of that.
 */
class CharacterSheetResource extends CharacterResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            ...parent::toArray($request),

            // Both can be null when the rules data has no value; the sheet then shows a dash.
            'speed' => $this->resource->walkingSpeed(),
            'hit_die' => $this->dndClass?->hit_die,

            'race_traits' => $this->resource->raceTraits()->map(fn (DndRaceFeature $trait) => [
                'name' => $trait->feature_name,
                'description' => $trait->description,
            ]),

            // One list, sorted by level. "source" says whether the class or the subclass gave it.
            'class_features' => $this->resource->featuresGained()->map(fn ($feature) => [
                'name' => $feature->feature_name,
                'level' => $feature->class_level ?? $feature->subclass_level,
                'source' => $feature instanceof DndSubclassFeature ? 'subclass' : 'class',
                'description' => $feature->description,
            ]),
        ];
    }
}
