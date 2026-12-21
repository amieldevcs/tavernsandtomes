<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\CampaignMemberResource;
use App\Models\Campaign;
use Illuminate\Support\Facades\Gate;

class CampaignMemberController extends Controller
{
    /**
     * GET /api/v1/campaigns/{campaign}/members
     *
     * @return Campaign
     */
    public function index(Campaign $campaign)
    {
        Gate::authorize('view', $campaign);

        // Every character of THIS campaign, keyed by its player's user_id. Two queries for the
        // whole party (characters + their classes; two more for multiclassed characters), instead
        // of one per member. Only the
        // columns the party list and the session page need.
        $characters = $campaign->characters()
            ->with(['dndClass:class_id,class_name', 'multiclasses.dndClass:class_id,class_name'])
            ->get(['id', 'user_id', 'character_name', 'class_id', 'profile_picture_path'])
            ->keyBy('user_id');

        $members = $campaign->members()->orderBy('name')->get();

        // Attach each member's character to the loaded model (plain attributes, never saved)
        // so CampaignMemberResource can expose them. has_character badges players who still
        // have to make one; character gives the session page its name, class and picture.
        $members->each(function ($member) use ($characters): void {
            $character = $characters->get($member->id);
            $member->setAttribute('has_character', $character !== null);
            $member->setAttribute('character', $character);
        });

        return CampaignMemberResource::collection($members);
    }
}
