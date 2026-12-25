<?php

declare(strict_types=1);

namespace App\Http\Resources\Rules;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class DndClassResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->class_id,
            'slug' => $this->slug,
            'name' => $this->class_name,
            // Can be null: not every seeded class has a description yet.
            'description' => $this->description,
            'hit_die' => $this->hit_die,
            // The level the subclass is picked at, so the UI can hint "chosen at level 3".
            'subclass_level' => $this->subclass_level,
            'caster_type' => $this->caster_type,
            'spellcasting_ability' => $this->spellcasting_ability,
            'spell_preparation' => $this->spell_preparation,
            'source' => $this->source,
            // Only the level 1 features (see RulesController::classes).
            'level_1_features' => DndClassFeatureResource::collection($this->whenLoaded('features')),
            // whenLoaded: only included when the controller eager-loaded them.
            'subclasses' => DndSubclassResource::collection($this->whenLoaded('subclasses')),
        ];
    }
}
