<?php

declare(strict_types=1);

namespace App\Http\Resources\Rules;

use App\Models\Rules\DndSpell;
use App\Models\Rules\DndSpellGrant;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin DndSpell */
class DndSpellResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->spell_id,
            'slug' => $this->slug,
            'name' => $this->spell_name,
            'level' => $this->level, // 0 = cantrip
            'school' => $this->school,
            'casting_time' => $this->casting_time,
            'range' => $this->range,
            'components' => $this->components,
            'material' => $this->material,
            'duration' => $this->duration,
            'concentration' => $this->concentration,
            'ritual' => $this->ritual,
            // The dice per level; the page picks the one for the character or the slot.
            'damage' => $this->damage ?? [],
            'save_ability' => $this->save_ability,
            'save_success' => $this->save_success,
            'attack_type' => $this->attack_type,
            'classes' => $this->classes->pluck('class_name')->sort()->values(),
            // "Fiend (Warlock)": the same name can exist for two classes.
            'subclasses' => $this->grants->whereNotNull('subclass_id')
                ->map(fn (DndSpellGrant $g) => "{$g->subclass->subclass_name} ({$g->subclass->dndClass->class_name})")
                ->unique()->sort()->values(),
            'description' => $this->description,
            'higher_level' => $this->higher_level,
            'source' => $this->source,
        ];
    }
}
