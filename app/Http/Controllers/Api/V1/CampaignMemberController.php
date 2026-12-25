<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\CampaignMemberResource;
use App\Models\Campaign;
use App\Models\User;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Gate;

class CampaignMemberController extends Controller
{
    /**
     * GET /api/v1/campaigns/{campaign}/members
     */
    public function index(Campaign $campaign): AnonymousResourceCollection
    {
        Gate::authorize('view', $campaign);

        // Every character of THIS campaign, keyed by its player's user_id. A fixed number of queries
        // for the whole party (characters, races, classes, multiclasses), instead of a few per
        // member. Only the columns the party cards and the session page need; constitution and
        // hit_die are there to work out the hit points.
        $characters = $campaign->characters()
            ->with([
                'dndClass:class_id,class_name,slug,hit_die',
                'multiclasses.dndClass:class_id,class_name,hit_die',
                'race:race_id,race_name',
            ])
            ->get([
                'id', 'user_id', 'character_name', 'class_id', 'race_id', 'level', 'constitution',
                'current_hit_points', 'max_hit_points', 'character_image_path', 'profile_picture_path',
            ])
            ->keyBy('user_id');

        $members = $campaign->members()->orderBy('name')->get();

        // Attach each member's character to the loaded model (plain attributes, never saved)
        // so CampaignMemberResource can expose them. has_character badges players who still
        // have to make one; character gives the session page its name, class and picture.
        $members->each(function (User $member) use ($characters): void {
            $character = $characters->get($member->id);
            $member->setAttribute('has_character', $character !== null);
            $member->setAttribute('character', $character);
        });

        return CampaignMemberResource::collection($members);
    }
}
