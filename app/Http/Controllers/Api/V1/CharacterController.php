<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreCharacterRequest;
use App\Http\Resources\CharacterResource;
use App\Models\Campaign;
use App\Models\Character;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;

/**
 * Characters inside a campaign. Only "create" for now (the step form);
 * viewing/editing a sheet comes with the character page.
 */
class CharacterController extends Controller
{
    // POST /campaigns/{campaign}/characters
    public function store(StoreCharacterRequest $request, Campaign $campaign): JsonResponse
    {
        $character = new Character($request->validated());

        // Ownership comes from the session and the URL, never from the body.
        $character->user_id = $request->user()->id;
        $character->campaign_id = $campaign->campaign_id;
        $character->save();
        // Load the names for the response in one go (instead of three lazy queries).
        $character->load(['race', 'dndClass', 'subclass']);

        return (new CharacterResource($character))
            ->response()
            ->setStatusCode(Response::HTTP_CREATED);
    }
}
