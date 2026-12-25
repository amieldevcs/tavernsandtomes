<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\AttachSessionNamedThingRequest;
use App\Http\Resources\SessionNamedThingResource;
use App\Models\GameSession;
use App\Models\Npc;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/**
 * "NPCs met" on a session. Minimal on purpose: list, attach by name, detach.
 * Editing an NPC's own description will come with a proper NPC page later.
 */
class SessionNpcController extends Controller
{
    // GET /game-sessions/{game_session}/npcs
    public function index(GameSession $gameSession): AnonymousResourceCollection
    {
        Gate::authorize('view', $gameSession->campaign);

        return SessionNamedThingResource::collection($gameSession->npcs()->get());
    }

    // POST /game-sessions/{game_session}/npcs   {"name": "Elminster", "notes": "..."}
    public function store(AttachSessionNamedThingRequest $request, GameSession $gameSession): JsonResponse
    {
        $npc = DB::transaction(function () use ($request, $gameSession): Npc {
            // Re-use the campaign's NPC if it already exists. Case-insensitive, so
            // "elminster" doesn't create a second Elminster.
            $npc = Npc::query()
                ->where('campaign_id', $gameSession->campaign_id)
                ->whereRaw('LOWER(name) = ?', [mb_strtolower($request->name())])
                ->first();

            if ($npc === null) {
                $npc = new Npc(['name' => $request->name()]);
                $npc->campaign_id = $gameSession->campaign_id; // server-set, never from input
                $npc->save();
            }

            // syncWithoutDetaching = attach if missing, update the note if already attached.
            // Calling it twice never creates a duplicate row.
            $gameSession->npcs()->syncWithoutDetaching([
                $npc->getKey() => ['notes' => $request->validated('notes')],
            ]);

            return $npc;
        });

        // Re-read through the relation so the response includes the pivot note.
        return (new SessionNamedThingResource($gameSession->npcs()->findOrFail($npc->getKey())))
            ->response()
            ->setStatusCode(Response::HTTP_CREATED);
    }

    // DELETE /game-sessions/{game_session}/npcs/{npc}
    // Removes the NPC from THIS session only; the campaign keeps the NPC.
    public function destroy(GameSession $gameSession, Npc $npc): Response
    {
        // Locked once the session is done (admins excepted), see CampaignPolicy::editSession.
        Gate::authorize('editSession', [$gameSession->campaign, $gameSession]);

        $gameSession->npcs()->detach($npc->getKey());

        return response()->noContent();
    }
}
