<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class GameSessionResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'session_id' => $this->session_id,
            'campaign_id' => $this->campaign_id,
            'session_number' => $this->session_number,
            'title' => $this->title,
            'session_date' => $this->session_date->toDateString(),
            'real_world_location' => $this->real_world_location,
            'in_game_location' => [],
            'npcs' => [],
            'session_participants' => [],
            'session_summary' => $this->session_summary,
            'ai_summary' => $this->ai_summary,
            'notes' => $this->notes,
        ];
    }
}
