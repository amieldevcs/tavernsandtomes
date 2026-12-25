<?php

declare(strict_types=1);

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\Storage;

class CharacterResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'user_id' => $this->user_id,
            'campaign_id' => $this->campaign_id,

            'character_name' => $this->character_name,
            // {id, name} pairs: the id for editing later, the name for display.
            'race' => ['id' => $this->race_id, 'name' => $this->race?->race_name],
            'alignment' => $this->alignment,
            // null = not set by the player: the web app then shows the race's own languages.
            'languages' => $this->languages,
            'character_biography' => $this->character_biography,
            'character_class' => ['id' => $this->class_id, 'name' => $this->dndClass?->class_name],
            'subclass' => $this->subclass_id
                ? ['id' => $this->subclass_id, 'name' => $this->subclass?->subclass_name]
                : null,

            // "?? 1": a character that was only just created hasn't read the column default back.
            'level' => $this->level ?? 1,

            // Scores grouped under their short keys (str, dex...) so the web app can loop
            // over them with the same keys it uses for saving throws.
            'abilities' => [
                'str' => $this->strength,
                'dex' => $this->dexterity,
                'con' => $this->constitution,
                'int' => $this->intelligence,
                'wis' => $this->wisdom,
                'cha' => $this->charisma,
            ],
            'proficiency_bonus' => $this->resource->proficiencyBonus(), // computed from the level
            'saving_throw_proficiencies' => $this->saving_throw_proficiencies,
            'saving_throw_expertise' => $this->saving_throw_expertise,
            'skill_proficiencies' => $this->skill_proficiencies,
            'skill_expertise' => $this->skill_expertise,

            // Full URLs the web app can put straight into <img src>. null = no picture.
            'character_image_url' => $this->imageUrl($this->character_image_path),
            'profile_picture_url' => $this->imageUrl($this->profile_picture_path),

            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }

    private function imageUrl(?string $path): ?string
    {
        return $path ? Storage::disk('public')->url($path) : null;
    }
}
