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

        return CampaignMemberResource::collection(
            $campaign->members()->orderBy('name')->get()
        );
    }


}
