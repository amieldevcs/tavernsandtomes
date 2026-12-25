<?php

declare(strict_types=1);

namespace App\Http\Resources\Rules;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class DndSubclassResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->subclass_id,
            'class_id' => $this->class_id,
            'slug' => $this->slug,
            'name' => $this->subclass_name,
            // Shown under the subclass dropdown once one is picked. Can be null.
            'description' => $this->description,
            // NULL = same spellcasting as the class; set for third casters (Eldritch Knight...).
            'caster_type' => $this->caster_type,
            'spellcasting_ability' => $this->spellcasting_ability,
            'spell_preparation' => $this->spell_preparation,
            'source' => $this->source,
        ];
    }
}
