<?php

declare(strict_types=1);

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class GameSessionResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'session_id' => $this->session_id,
            'campaign_id' => $this->campaign_id,
            'session_number' => $this->session_number,
            'title' => $this->title,
            // in_progress | done. "done" = finished and locked (only admins can still edit).
            'status' => $this->status->value,
            'session_date' => $this->session_date?->toDateString(),
            'real_world_location' => $this->real_world_location,

            // In gold pieces (12.5 = 12 gp 5 sp). Added up from the ledger, never stored.
            'session_gold' => $this->sessionCopper() / 100, // this session's own change (+/-)
            'party_gold' => $this->partyCopper() / 100,     // running total at the end of this session
            // Only when the log is loaded; otherwise we'd query it just for this.
            'loot' => $this->whenLoaded('events', fn () => $this->lootTotals()),
            'events_count' => $this->whenLoaded('events', fn () => $this->events->count()),

            'in_game_location' => SessionNamedThingResource::collection($this->whenLoaded('locations')),
            'npcs' => SessionNamedThingResource::collection($this->whenLoaded('npcs')),
            // Still a placeholder until character sheets exist.
            'session_participants' => [],

            'session_summary' => $this->session_summary,
            'ai_summary' => $this->ai_summary,
            'notes' => $this->notes,
        ];
    }
}
