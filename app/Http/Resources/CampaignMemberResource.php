<?php

namespace App\Http\Resources;

use App\Models\Character;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\Storage;

class CampaignMemberResource extends JsonResource
{
    /**
     * Campaign member resource
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'role' => $this->pivot->role,
            'is_admin' => (bool) $this->pivot->is_admin,
            'is_story_writer' => (bool) $this->pivot->is_story_writer,
            // Set by CampaignMemberController::index (false when the resource is built elsewhere).
            // Drives the "no character yet" badge in the party list.
            'has_character' => (bool) ($this->resource->getAttribute('has_character') ?? false),
            // The member's character in this campaign, or null. Session pages show this
            // instead of the account name: name + class under "Characters present", the
            // name in the quick-log dropdowns, and the picture on their log lines.
            'character' => $this->characterSummary(),
        ];
    }

    /** @return array<string, mixed>|null */
    private function characterSummary(): ?array
    {
        $character = $this->resource->getAttribute('character');
        if (! $character instanceof Character) {
            return null;
        }

        return [
            'id' => $character->id,
            'character_name' => $character->character_name,
            // "Paladin", or "Paladin / Wizard" for a multiclassed character.
            'class_name' => collect([$character->dndClass])
                ->concat($character->multiclasses->map->dndClass)
                ->filter()->pluck('class_name')->implode(' / ') ?: null,
            // Full URL for <img src>; null = no picture uploaded.
            'profile_picture_url' => $character->profile_picture_path
                ? Storage::disk('public')->url($character->profile_picture_path)
                : null,
        ];
    }
}
