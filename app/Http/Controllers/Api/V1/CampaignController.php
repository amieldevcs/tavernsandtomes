<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreCampaignRequest;
use App\Http\Requests\UpdateCampaignRequest;
use App\Http\Resources\CampaignResource;
use App\Models\Campaign;
use App\Enums\CampaignRole;
use Illuminate\Support\Facades\Gate; // the facade; Illuminate\Auth\Access\Gate is the class and has no static authorize()
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;

class CampaignController extends Controller
{
    /**
     * Display a listing of the resource.
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        // Settle the current campaign first so is_current matches /campaigns/current.
        $request->user()->resolveCurrentCampaign();

        return CampaignResource::collection(
            $request->user()->campaigns()->withCount('members')->orderBy('campaign_name')->get()
        );
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(StoreCampaignRequest $request): JsonResponse
    {
        $user = $request->user();

        // Create a database transaction and return the value of what was set
        $campaign = DB::transaction(function () use ($request, $user): Campaign {

            $campaign = new Campaign($request->validated());

            // Who created the campaign: set by the server
            $campaign->created_by = $user->id;
            $campaign->save();

            // The creator is the first member and the admin. Still a plain player.
            // The 'DM' role is given when the campaign is started
            $campaign->members()->attach($user->id, [
                'role' => CampaignRole::Player->value,
                'is_admin' => true, // whoever sets it up is the admin.
                'joined_at' => now()
            ]);

            // A campaign you just created becomes the one you are working in.
            if( $user->current_campaign_id === null ) {
                $user->forceFill(['current_campaign_id' => $campaign->getKey()])->save();
            }

            return $campaign;

        });
        
        $campaign->refresh();


        return (new CampaignResource($campaign))
            ->response()
            ->setStatusCode(201);
    }

    /**
     * GET /campaigns/{campaign} show one campaign
     * Laravel's "route model binding"
     */
    public function show(Campaign $campaign): CampaignResource
    {
        // Throws 403 automatically if the policy's view() returns false (non-members)
        Gate::authorize('view', $campaign);

        return new CampaignResource($campaign->loadCount('members'));
    }

    /**
     * PUT /campaigns/{campaign}: edit a campaign
     */
    public function update(UpdateCampaignRequest $request, Campaign $campaign): CampaignResource
    {
        // Authorization (admin + not started) already ran in UpdateCampaignRequest::authorize().
        $campaign->update($request->validated());

        return new CampaignResource($campaign->loadCount('members'));
    }

    /**
     * Delete /campaigns/{campaign}
     */
    public function destroy(Campaign $campaign): Response
    {
        Gate::authorize('delete', $campaign); // admins only
        $campaign->delete();            // soft delete: row stays, deleted_at is set

        return response()->noContent(); // 204: success, nothing to send back
    }
}
