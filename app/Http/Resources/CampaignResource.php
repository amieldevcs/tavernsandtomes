<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class CampaignResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $user = $request->user();

        return [
            'campaign_id' => $this->campaign_id,
            'campaign_name' => $this->campaign_name,
            'description' => $this->description,
            'ruleset' => $this->ruleset,

            // who created the campaign and if that person is the creator
            'created_by' => $this->created_by,
            'is_creator' => (int) $this->created_by === (int) $user->id,

            // null until we start the campaign and picks the dungeon master
            'assigned_dungeon_master' => $this->assigned_dungeon_master,

            'campaign_start_date' => $this->campaign_start_date?->toDateString(),
            'campaign_end_date' => $this->campaign_end_date?->toDateString(),
            'is_started' => $this->isStarted(),

            'is_admin' => $this->pivot ? (bool) $this->pivot->is_admin: $this->isAdmin($user),
            'is_dm' => $this->isDm($request->user()),
            'is_current' => $request->user()->current_campaign_id == $this->campaign_id,
            'members_count' => $this->whenCounted('members'),

            // The logged-in user's character in THIS campaign, or null if they have none yet.
            // Vue uses it to show the "create your character" panel and to decide where the
            // sidebar's Characters link goes. It's per user, so it can't be a column on campaigns.
            // value('id') runs one small indexed query (characters has an index on
            // campaign_id + user_id); fine for the handful of campaigns a user belongs to.
            'my_character_id' => $this->characters()
                ->where('user_id', $user->id)
                ->value('id'),
        ];
    }
}
