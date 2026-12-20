<?php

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
            'hit_die' => $this->hit_die,
            // The level the subclass is picked at, so the UI can hint "chosen at level 3".
            'subclass_level' => $this->subclass_level,
            'caster_type' => $this->caster_type,
            'spellcasting_ability' => $this->spellcasting_ability,
            'spell_preparation' => $this->spell_preparation,
            // whenLoaded: only included when the controller eager-loaded them.
            'subclasses' => DndSubclassResource::collection($this->whenLoaded('subclasses')),
        ];
    }
}
