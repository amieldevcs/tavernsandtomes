<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class GameSessionEventResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'event_id' => $this->game_session_event_id,
            'session_id' => $this->session_id,
            'log_type' => $this->log_type,
            'action' => $this->log_action,
            'note' => $this->note,
            'round' => $this->round,
            'details' => $this->details,
            'logged_at' => $this->logged_at,
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
