<?php

declare(strict_types=1);

namespace App\Http\Resources\Rules;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class DndRaceResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->race_id,
            'slug' => $this->slug,
            'name' => $this->race_name,
            // Lets the UI group subraces under their race later ("Dwarf" -> Hill, Mountain...).
            'parent_id' => $this->parent_race_id,
        ];
    }
}
