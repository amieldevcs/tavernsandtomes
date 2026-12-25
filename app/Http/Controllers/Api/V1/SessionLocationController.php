<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\AttachSessionNamedThingRequest;
use App\Http\Resources\SessionNamedThingResource;
use App\Models\GameSession;
use App\Models\Location;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/**
 * In-game locations visited on a session. Same shape as SessionNpcController; kept as a
 * separate class (instead of a clever shared base) so each one reads top to bottom.
 */
class SessionLocationController extends Controller
{
    // GET /game-sessions/{game_session}/locations
    public function index(GameSession $gameSession): AnonymousResourceCollection
    {
        Gate::authorize('view', $gameSession->campaign);

        return SessionNamedThingResource::collection($gameSession->locations()->get());
    }

    // POST /game-sessions/{game_session}/locations   {"name": "Waterdeep", "type": "city"}
    public function store(AttachSessionNamedThingRequest $request, GameSession $gameSession): JsonResponse
    {
        $location = DB::transaction(function () use ($request, $gameSession): Location {
            $location = Location::query()
                ->where('campaign_id', $gameSession->campaign_id)
                ->whereRaw('LOWER(name) = ?', [mb_strtolower($request->name())])
                ->first();

            if ($location === null) {
                $location = new Location([
                    'name' => $request->name(),
                    'type' => $request->validated('type'),
                ]);
                $location->campaign_id = $gameSession->campaign_id;
                $location->save();
            }

            $gameSession->locations()->syncWithoutDetaching([
                $location->getKey() => ['notes' => $request->validated('notes')],
            ]);

            return $location;
        });

        return (new SessionNamedThingResource($gameSession->locations()->findOrFail($location->getKey())))
            ->response()
            ->setStatusCode(Response::HTTP_CREATED);
    }

    // DELETE /game-sessions/{game_session}/locations/{location}
    public function destroy(GameSession $gameSession, Location $location): Response
    {
        // Locked once the session is done (admins excepted), see CampaignPolicy::editSession.
        Gate::authorize('editSession', [$gameSession->campaign, $gameSession]);

        $gameSession->locations()->detach($location->getKey());

        return response()->noContent();
    }
}
