<?php

declare(strict_types=1);

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * One log line. Keys use the same names as the request fields (log_type, log_action...)
 * so the web app can send back exactly what it received when editing.
 */
class GameSessionEventResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->game_session_event_id,
            'session_id' => $this->session_id,
            'position' => $this->position,
            // ->value because log_type is cast to the SessionEventType enum.
            'log_type' => $this->log_type?->value,
            'log_action' => $this->log_action,
            'log_characters' => $this->log_characters,
            'note' => $this->note,
            'round' => $this->round,
            'details' => $this->details,
            'logged_at' => $this->logged_at?->toIso8601String(),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
