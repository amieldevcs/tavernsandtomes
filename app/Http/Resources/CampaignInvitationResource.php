<?php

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
            'created_at' => $this->created_at->toIso8601String(),
        ];
    }
}
