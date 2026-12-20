<?php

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
            // NULL = same spellcasting as the class; set for third casters (Eldritch Knight...).
            'caster_type' => $this->caster_type,
        ];
    }
}
