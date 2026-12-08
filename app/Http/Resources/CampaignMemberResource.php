<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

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
            'is_story_writer' => (bool) $this->pivoot->is_story_writer
        ];
    }
}
