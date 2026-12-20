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
     * @param Campaign $campaign
     * @return Campaign
     */
    public function index(Campaign $campaign)
    {
        Gate::authorize('view', $campaign);

        // Which members already made their character in THIS campaign. One query for the
        // whole party (instead of one per member), flipped into a lookup keyed by user_id.
        $withCharacter = $campaign->characters()->pluck('user_id')->flip();

        $members = $campaign->members()->orderBy('name')->get();

        // Attach the answer to each member so CampaignMemberResource can expose it. It's a
        // plain attribute on the loaded model (never saved): the web app uses it to badge
        // players who still have to create their character.
        $members->each(fn ($member) => $member->setAttribute('has_character', $withCharacter->has($member->id)));

        return CampaignMemberResource::collection($members);
    }


}
