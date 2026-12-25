<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use Illuminate\Http\Request;
use App\Http\Controllers\Controller;
use App\Http\Requests\SetCurrentCampaignRequest;
use App\Http\Resources\CampaignResource;
use Illuminate\Http\JsonResponse;

/**
 * GET /api/v1/campaigns/current -> the current campaign
 * PUT /api/v1/campaigns/current -> switch active campaign
 */
class CurrentCampaignController extends Controller
{
    public function show(Request $request): CampaignResource|JsonResponse
    {
        $campaign = $request->user()->resolveCurrentCampaign();

        // No campaigns is a normal state (new account), so answer 200 with null, not 404.
        // Vue uses null to point the sidebar link at /new-campaign.
        if ($campaign === null) {
            return response()->json(['data' => null]);
        }

        return new CampaignResource($campaign->loadCount('members'));
    }

    public function update(SetCurrentCampaignRequest $request): CampaignResource
    {
        $user = $request->user();

        // The request class already proved the campaign exists and the user belongs to it.
        $user->forceFill(['current_campaign_id' => $request->validated('campaign_id')])->save();

        return new CampaignResource($user->resolveCurrentCampaign()->loadCount('members'));
    }
}
