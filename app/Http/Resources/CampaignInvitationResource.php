<?php

declare(strict_types=1);

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class CampaignInvitationResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'invitation_id' => $this->invitation_id,
            'email' => $this->email,
            'status' => $this->status(), // pending | accepted | declined | revoked | expired
            'invited_by' => $this->whenLoaded('inviter', fn () => $this->inviter?->name),
            'expires_at' => $this->expires_at->toIso8601String(),
            'accepted_at' => $this->accepted_at?->toIso8601String(),
            // Set by CampaignInvitationController::index; false anywhere it wasn't computed.
            'has_character' => (bool) $this->resource->getAttribute('has_character'),
            'created_at' => $this->created_at->toIso8601String(),
        ];
    }
}
