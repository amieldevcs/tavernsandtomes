<?php

declare(strict_types=1);

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Shared output for an NPC or a location attached to a session. Both are "a named thing
 * of the campaign + an optional per-session note", so the web app can use one type.
 */
class SessionNamedThingResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            // getKey() returns npc_id or location_id, whichever this model uses.
            'id' => $this->getKey(),
            'name' => $this->name,
            'type' => $this->type ?? null, // only locations have a type
            'description' => $this->description,
            // pivot is only there when loaded through a session.
            'notes' => $this->pivot?->notes,
        ];
    }
}
