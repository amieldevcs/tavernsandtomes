<?php

declare(strict_types=1);

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\Storage;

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

        // The logged-in user's character in THIS campaign, or null if they have none yet.
        // One small indexed query (characters has an index on campaign_id + user_id), only the
        // columns the header/sidebar need. Fine for the handful of campaigns a user belongs to.
        $myCharacter = $this->characters()
            ->where('user_id', $user->id)
            ->first(['id', 'character_name', 'profile_picture_path']);

        return [
            'campaign_id' => $this->campaign_id,
            'campaign_name' => $this->campaign_name,
            'description' => $this->description,
            'ruleset' => $this->ruleset,

            // The party's guild; both null until an admin or story writer adds one.
            'guild_name' => $this->guild_name,
            'guild_emblem_url' => $this->guild_emblem_path
                ? Storage::disk('public')->url($this->guild_emblem_path)
                : null,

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

            // Vue uses my_character_id to show the "create your character" panel and to decide
            // where the sidebar's Characters link goes. It's per user, so it can't be a column
            // on campaigns.
            'my_character_id' => $myCharacter?->id,

            // What the sidebar and top bar show once the character exists: the character's
            // name instead of the account name, and its profile picture as the avatar.
            // Riding along with the campaign means switching campaign switches them too.
            'my_character' => $myCharacter ? [
                'id' => $myCharacter->id,
                'character_name' => $myCharacter->character_name,
                'profile_picture_url' => $myCharacter->profile_picture_path
                    ? Storage::disk('public')->url($myCharacter->profile_picture_path)
                    : null,
            ] : null,
        ];
    }
}
