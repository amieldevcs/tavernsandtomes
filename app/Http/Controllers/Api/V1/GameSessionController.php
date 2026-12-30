<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Enums\SessionStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\StoreGameSessionRequest;
use App\Http\Requests\UpdateGameSessionRequest;
use App\Http\Resources\GameSessionResource;
use App\Models\Campaign;
use App\Models\GameSession;
use App\Services\Inventory\Inventory;
use App\Services\Inventory\LogEffects;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

final class GameSessionController extends Controller
{
    /**
     * GET /campaigns/{campaign}/game-sessions   newest first
     */
    public function index(Campaign $campaign): AnonymousResourceCollection
    {
        // Any member can read. Outsiders get 403.
        Gate::authorize('view', $campaign);

        // with(...): every card needs the loot (from the log lines) and the gold (from the
        // ledger). Loading them for all sessions at once beats one query per session (the
        // "N+1" problem).
        // reorder() drops the relation's default sort so we sort exactly once, here.
        $sessions = $campaign->gameSessions()
            ->reorder('session_number', 'desc')
            ->with(['events', 'partyLedger', 'npcs', 'locations', 'participants'])
            ->get();

        // Every session points to the same campaign we already have in memory.
        $sessions->each(fn (GameSession $session) => $session->setRelation('campaign', $campaign));

        // Party gold is a running total across sessions. We already have every session's
        // entries, so walk them oldest -> newest once instead of one SUM query per session.
        // It starts with what changed outside any session (see GameSession::copperBefore()).
        $running = (int) $campaign->ledger()->whereNull('character_id')->whereNull('session_id')->sum('amount_cp');
        foreach ($sessions->sortBy('session_number') as $session) {
            $session->copperBefore = $running;
            $running += $session->sessionCopper();
        }

        return GameSessionResource::collection($sessions);
    }

    /**
     * POST /campaigns/{campaign}/game-sessions
     * Authorization happens in StoreGameSessionRequest (manageSessions).
     */
    public function store(StoreGameSessionRequest $request, Campaign $campaign): JsonResponse
    {
        try {
            $session = DB::transaction(function () use ($campaign, $request): GameSession {
                // Lock this campaign's row until the transaction ends, so two
                // simultaneous requests can't both calculate the same "next"
                // session number.
                Campaign::query()->whereKey($campaign->getKey())->lockForUpdate()->firstOrFail();

                // The session the party is coming from (highest number so far), if any.
                $previous = GameSession::query()
                    ->where('campaign_id', $campaign->getKey())
                    ->orderByDesc('session_number')
                    ->first();

                $session = new GameSession($request->sessionData());
                $session->campaign_id = $campaign->getKey();
                $session->session_number = $request->validated('session_number')
                    ?? (($previous?->session_number ?? 0) + 1);

                $session->save();
                $session->setParticipants($request->validated('participants', []));

                return $session;
            });
        } catch (UniqueConstraintViolationException) {
            // Last line of defence: the database's unique index caught a
            // duplicate that slipped past validation (a rare race).
            throw $this->sessionNumberTaken();
        }

        $session->setRelation('campaign', $campaign);
        $session->load(['events', 'npcs', 'locations', 'participants']);

        // 201 = "Created", the correct status for a successful POST.
        return (new GameSessionResource($session))
            ->response()
            ->setStatusCode(Response::HTTP_CREATED);
    }

    /**
     * GET /game-sessions/{game_session}
     */
    public function show(GameSession $gameSession): GameSessionResource
    {
        Gate::authorize('view', $gameSession->campaign);

        // events: loaded once here and reused by lootTotals() in the resource.
        $gameSession->load(['events', 'npcs', 'locations', 'participants']);

        return new GameSessionResource($gameSession);
    }

    /**
     * PUT|PATCH /game-sessions/{game_session}
     * Authorization already happened in UpdateGameSessionRequest.
     */
    public function update(UpdateGameSessionRequest $request, GameSession $gameSession): GameSessionResource
    {
        // Both or neither: a refused participant must not leave a half-saved session.
        DB::transaction(function () use ($request, $gameSession): void {
            $gameSession->fill($request->sessionData())->save();
            // Only when sent: renaming a session must not empty the list.
            if ($request->has('participants')) {
                $gameSession->setParticipants($request->validated('participants'));
            }
        });

        return new GameSessionResource($gameSession->refresh()->load(['events', 'npcs', 'locations', 'participants']));
    }

    /**
     * POST /game-sessions/{game_session}/finish
     *
     * "Finish Session": marks the session done, which locks it (CampaignPolicy::editSession).
     * Any writer (admin, story writer, DM) can finish. A dedicated endpoint instead of
     * PATCH {status: done}: status is not fillable, so no ordinary edit form can lock or
     * unlock a session by accident. Finishing twice is harmless (it stays done).
     */
    public function finish(GameSession $gameSession): GameSessionResource
    {
        Gate::authorize('manageSessions', $gameSession->campaign);

        if (! $gameSession->isDone()) {
            $gameSession->status = SessionStatus::Done;
            $gameSession->save();
        }

        return new GameSessionResource($gameSession->load(['events', 'npcs', 'locations', 'participants']));
    }

    /**
     * DELETE /game-sessions/{game_session}
     * Stricter than editing: only admins and story writers (not the DM alone). A finished
     * session is locked, so only an admin can delete that one.
     */
    public function destroy(GameSession $gameSession): Response
    {
        Gate::authorize('deleteSessions', $gameSession->campaign);
        Gate::authorize('editSession', [$gameSession->campaign, $gameSession]);

        DB::transaction(function () use ($gameSession): void {
            // What its lines did to the inventory and the money is undone first, last line first.
            // When that's impossible (the loot was sold or the gold spent later on), nothing is deleted.
            (new Inventory)->lock($gameSession->campaign);
            $effects = new LogEffects($gameSession->campaign);
            $effects->revert(...$gameSession->events()->reorder('position', 'desc')->get());

            // Log lines and pivot rows go with it (cascadeOnDelete in the migrations).
            $gameSession->delete();
        });

        // 204 = success, nothing to send back.
        return response()->noContent();
    }

    // Builds the same kind of 422 error that normal validation produces,
    // so the frontend handles it the same way.
    private function sessionNumberTaken(): ValidationException
    {
        return ValidationException::withMessages([
            'session_number' => 'That session number is already used in this campaign.',
        ]);
    }
}
